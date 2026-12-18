<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Domain;

/**
 * Transforme un tableau importé en échéances, d'après les colonnes choisies (SPECIFICATION §9.1) :
 * dates au format jj/mm/aaaa (ou « - », « . ») ou aaaa-mm-jj, montants « 1 234,56 », « 1234.56 »
 * ou « 1,234.56 ». Une cellule de montant vide vaut 0 ; un capital restant dû vide n'est pas contrôlé.
 * Les dates doivent être strictement croissantes. Les erreurs donnent le numéro de ligne du fichier.
 */
final class LectureEcheancier
{
    /** Erreurs rapportées au plus, pour un aperçu lisible. */
    private const ERREURS_MAX = 10;

    /**
     * @param array<string, int> $colonnes ColonneEcheance->value => index de colonne (à partir de 0)
     *
     * @return array{0: list<LigneEcheance>, 1: list<array{ligne: int, cle: string}>} échéances, erreurs
     */
    public static function lire(TableauCsv $tableau, array $colonnes, bool $entete, NatureEcheancier $nature): array
    {
        $erreurs = [];
        if (!isset($colonnes[ColonneEcheance::Date->value])) {
            return [[], [['ligne' => 0, 'cle' => 'colonne_date']]];
        }
        $montants = NatureEcheancier::Assurance === $nature ? [ColonneEcheance::Assurance] : [ColonneEcheance::Capital, ColonneEcheance::Interets, ColonneEcheance::Assurance];
        if ([] === array_filter($montants, static fn (ColonneEcheance $c): bool => isset($colonnes[$c->value]))) {
            return [[], [['ligne' => 0, 'cle' => NatureEcheancier::Assurance === $nature ? 'colonne_assurance' : 'colonne_montant']]];
        }
        $lignes = [];
        $precedente = null;
        foreach ($tableau->lignes as $i => $cellules) {
            if ($entete && 0 === $i) {
                continue;
            }
            $numeroLigne = $i + 1;
            $cellule = static fn (ColonneEcheance $c): string => isset($colonnes[$c->value]) ? ($cellules[$colonnes[$c->value]] ?? '') : '';
            $date = self::date($cellule(ColonneEcheance::Date));
            if (null === $date) {
                $erreurs[] = ['ligne' => $numeroLigne, 'cle' => 'date'];
                continue;
            }
            if (null !== $precedente && $date <= $precedente) {
                $erreurs[] = ['ligne' => $numeroLigne, 'cle' => 'ordre'];
            }
            $precedente = $date;
            try {
                $valeurs = [];
                foreach ($montants as $c) {
                    $valeurs[$c->value] = self::montant($cellule($c)) ?? 0;
                }
                $restant = NatureEcheancier::Pret === $nature ? self::montant($cellule(ColonneEcheance::RestantDu)) : null;
                $numero = '' === $cellule(ColonneEcheance::Numero) || !ctype_digit($cellule(ColonneEcheance::Numero)) ? null : (int) $cellule(ColonneEcheance::Numero);
            } catch (\InvalidArgumentException) {
                $erreurs[] = ['ligne' => $numeroLigne, 'cle' => 'montant'];
                continue;
            }
            $lignes[] = new LigneEcheance($date, $valeurs['capital'] ?? 0, $valeurs['interets'] ?? 0, $valeurs['assurance'] ?? 0, $restant, $numero);
        }
        if ([] === $lignes && [] === $erreurs) {
            $erreurs[] = ['ligne' => 0, 'cle' => 'vide'];
        }

        return [$lignes, \array_slice($erreurs, 0, self::ERREURS_MAX)];
    }

    /** aaaa-mm-jj ou null si la date n'existe pas. */
    public static function date(string $texte): ?string
    {
        $texte = trim($texte);
        if (1 === preg_match('/^(\d{1,2})[\/.\-](\d{1,2})[\/.\-](\d{4})$/', $texte, $m)) {
            [$j, $mois, $a] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        } elseif (1 === preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $texte, $m)) {
            [$a, $mois, $j] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        } else {
            return null;
        }

        return checkdate($mois, $j, $a) && $a >= 1900 && $a <= 2200 ? \sprintf('%04d-%02d-%02d', $a, $mois, $j) : null;
    }

    /**
     * Centimes d'une cellule ; null si vide. Zéro est permis (différé, prêt à taux zéro).
     *
     * @throws \InvalidArgumentException montant illisible ou négatif
     */
    public static function montant(string $texte): ?int
    {
        $t = str_replace(["\u{00A0}", "\u{202F}", ' ', '€', 'EUR'], '', trim($texte));
        if ('' === $t || '-' === $t) {
            return null;
        }
        $virgule = strrpos($t, ',');
        $point = strrpos($t, '.');
        if (false !== $virgule && false !== $point) {
            // Le dernier des deux est la marque décimale, l'autre sépare les milliers.
            $t = $virgule > $point ? str_replace('.', '', $t) : str_replace(',', '', $t);
        }
        $t = str_replace(',', '.', $t);
        if (1 !== preg_match('/^(\d{1,10})(?:\.(\d{1,2}))?$/', $t, $m)) {
            throw new \InvalidArgumentException('montant');
        }

        return (int) $m[1] * 100 + (int) str_pad($m[2] ?? '0', 2, '0');
    }
}
