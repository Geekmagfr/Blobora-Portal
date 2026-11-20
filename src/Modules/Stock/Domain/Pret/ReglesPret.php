<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Stock\Domain\Pret;

use PortailAsso\Modules\Stock\Domain\ReglesObjet;

/**
 * Règles d'un prêt (SPECIFICATION.md §9) : dates, caution, commentaire, codes
 * d'objets, prolongation, retour dégradé. Pures : la date du jour est fournie.
 */
final class ReglesPret
{
    public const DUREE_PAR_DEFAUT = 14;

    public const LONGUEUR_COMMENTAIRE = 2000;

    /**
     * @param array<string, mixed> $saisie date_debut, date_retour_prevue (AAAA-MM-JJ), caution_montant, caution_mode, commentaire
     *
     * @return array{0: ?SaisiePret, 1: array<string, string>}
     */
    public static function valider(array $saisie, \DateTimeImmutable $aujourdhui): array
    {
        $erreurs = [];
        $jour = $aujourdhui->setTime(0, 0);
        $debut = self::date($saisie['date_debut'] ?? null);
        if (null === $debut) {
            $erreurs['date_debut'] = 'stock.prets.erreurs.date';
        } elseif ($debut < $jour) {
            $erreurs['date_debut'] = 'stock.prets.erreurs.debut_passe';
        }
        $retour = self::date($saisie['date_retour_prevue'] ?? null);
        if (null === $retour) {
            $erreurs['date_retour_prevue'] = 'stock.prets.erreurs.date';
        } elseif (null !== $debut && $retour < $debut) {
            $erreurs['date_retour_prevue'] = 'stock.prets.erreurs.retour_avant_debut';
        }
        $montant = null;
        $texteMontant = self::texte($saisie['caution_montant'] ?? null);
        if ('' !== $texteMontant) {
            $montant = ReglesObjet::prix($texteMontant);
            if (null === $montant) {
                $erreurs['caution_montant'] = 'stock.prets.erreurs.montant';
            }
        }
        $mode = (int) (\is_scalar($saisie['caution_mode'] ?? null) ? $saisie['caution_mode'] : 0);
        if (null !== $montant && 0 === $mode) {
            $erreurs['caution_mode'] = 'stock.prets.erreurs.caution_mode';
        }
        $commentaire = self::texte($saisie['commentaire'] ?? null);
        if (mb_strlen($commentaire) > self::LONGUEUR_COMMENTAIRE) {
            $erreurs['commentaire'] = 'stock.prets.erreurs.trop_long';
        }
        if ([] !== $erreurs || null === $debut || null === $retour) {
            return [null, $erreurs];
        }

        return [new SaisiePret($debut, $retour, $montant, null === $montant ? null : $mode, '' === $commentaire ? null : $commentaire), []];
    }

    /**
     * Codes d'objets saisis (un par champ), nettoyés, en majuscules, sans doublon.
     *
     * @return list<string>
     */
    public static function codes(mixed $saisie): array
    {
        $codes = [];
        foreach (\is_array($saisie) ? $saisie : [$saisie] as $valeur) {
            if (\is_string($valeur)) {
                // « VELO-000001 — Biporteur » (choix de la liste) ou « velo-000001 ».
                $code = mb_strtoupper(trim(explode(' ', trim($valeur))[0]));
                if ('' !== $code && !\in_array($code, $codes, true)) {
                    $codes[] = $code;
                }
            }
        }

        return $codes;
    }

    /**
     * Nouvelle date de retour prévue : au plus tôt aujourd'hui et le jour du début, différente de l'actuelle.
     *
     * @return array{0: ?\DateTimeImmutable, 1: ?string} date, ou clé d'erreur
     */
    public static function prolongation(mixed $saisie, Pret $pret, \DateTimeImmutable $aujourdhui): array
    {
        $date = self::date($saisie);
        if (null === $date) {
            return [null, 'stock.prets.erreurs.date'];
        }
        if ($date < $aujourdhui->setTime(0, 0) || $date < $pret->dateDebut) {
            return [null, 'stock.prets.erreurs.prolongation_passee'];
        }
        if ($date->format('Y-m-d') === $pret->dateRetourPrevue->format('Y-m-d')) {
            return [null, 'stock.prets.erreurs.prolongation_identique'];
        }

        return [$date, null];
    }

    /** Un état de rang (ordre de la liste) plus élevé au retour qu'au départ est une dégradation. */
    public static function degrade(?int $ordreDepart, int $ordreRetour): bool
    {
        return null !== $ordreDepart && $ordreRetour > $ordreDepart;
    }

    public static function date(mixed $saisie): ?\DateTimeImmutable
    {
        if (!\is_string($saisie) || 1 !== preg_match('/^\d{4}-\d{2}-\d{2}$/', $saisie)) {
            return null;
        }
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $saisie);

        return false === $date || $date->format('Y-m-d') !== $saisie ? null : $date;
    }

    private static function texte(mixed $valeur): string
    {
        return \is_string($valeur) ? trim(str_replace("\r\n", "\n", $valeur)) : '';
    }
}
