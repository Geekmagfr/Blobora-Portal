<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Stock\Domain;

/**
 * Validation de la saisie d'un objet, sans accès aux données (testée
 * unitairement). Renvoie la saisie normalisée et les erreurs par champ (clés de
 * traduction).
 */
final class ReglesObjet
{
    /** Longueurs maximales, alignées sur les colonnes de `stock_objets`. */
    private const LONGUEURS = [
        'designation' => 200,
        'marque' => 100,
        'modele' => 100,
        'couleur' => 100,
        'numero_serie' => 100,
        'numero_marquage' => 50,
        'taille' => 30,
    ];

    private const COMMENTAIRE_MAX = 20000;

    public const PRIX_MAX = 999999.99;

    /**
     * @param array<string, mixed> $saisie
     * @param bool $lieuRequis false quand un nouveau lieu est créé avec l'objet (lieu attribué ensuite par avecLieu())
     *
     * @return array{0: ?SaisieObjet, 1: array<string, string>}
     */
    public static function valider(array $saisie, \DateTimeImmutable $aujourdhui, bool $lieuRequis = true): array
    {
        $erreurs = [];
        $textes = [];
        foreach (self::LONGUEURS as $champ => $max) {
            $valeur = self::ligne($saisie[$champ] ?? null);
            if (mb_strlen($valeur) > $max) {
                $erreurs[$champ] = 'stock.objets.erreurs.trop_long';
            }
            $textes[$champ] = '' === $valeur ? null : $valeur;
        }
        if (null === $textes['designation']) {
            $erreurs['designation'] = 'stock.objets.erreurs.designation';
        }
        $commentaire = \is_string($saisie['commentaire'] ?? null) ? trim(str_replace("\r\n", "\n", $saisie['commentaire'])) : '';
        if (mb_strlen($commentaire) > self::COMMENTAIRE_MAX) {
            $erreurs['commentaire'] = 'stock.objets.erreurs.trop_long';
        }

        $references = [];
        foreach (['categorie' => 'categorie', 'etat' => 'etat', 'destination' => 'destination', 'lieu' => 'lieu', 'mode_entree' => 'mode_entree'] as $champ => $cle) {
            $references[$champ] = 'lieu' === $champ && !$lieuRequis ? 0 : self::entier($saisie[$champ] ?? null);
            if (null === $references[$champ]) {
                $erreurs[$champ] = 'stock.objets.erreurs.'.$cle;
            }
        }

        $date = self::date($saisie['date_entree'] ?? null);
        if (null === $date) {
            $erreurs['date_entree'] = 'stock.objets.erreurs.date';
        } elseif ($date > $aujourdhui->setTime(0, 0)) {
            $erreurs['date_entree'] = 'stock.objets.erreurs.date_future';
        }

        $prix = null;
        $prixSaisi = self::ligne($saisie['prix_vente_envisage'] ?? null);
        if ('' !== $prixSaisi) {
            $prix = self::prix($prixSaisi);
            if (null === $prix) {
                $erreurs['prix_vente_envisage'] = 'stock.objets.erreurs.prix';
            }
        }

        if ([] !== $erreurs || null === $date || null === $textes['designation']) {
            return [null, $erreurs];
        }

        return [new SaisieObjet(
            (int) $references['categorie'],
            $textes['designation'],
            $textes['marque'],
            $textes['modele'],
            $textes['couleur'],
            $textes['numero_serie'],
            $textes['numero_marquage'],
            $textes['taille'],
            (int) $references['etat'],
            (int) $references['destination'],
            (int) $references['lieu'],
            $date,
            (int) $references['mode_entree'],
            $prix,
            '' === $commentaire ? null : $commentaire,
            self::entier($saisie['provenance'] ?? null),
            self::entier($saisie['proprietaire'] ?? null),
        ), []];
    }

    /**
     * Désignation construite quand le bénévole n'en saisit pas (phase 29, ADR 0027) :
     * famille, catégorie (sauf « Autre » ou si elle répète la famille), marque,
     * modèle, couleur — « Vélo ville Peugeot bleu », « Accessoire casque Abus ».
     * Sans aucun de ces éléments : « Vélo à décrire ». Jamais le code, déjà
     * affiché à côté de la désignation partout.
     */
    public static function designationAuto(string $famille, ?string $categorie, ?string $marque, ?string $modele, ?string $couleur, string $aDecrire): string
    {
        $morceaux = [];
        $categorie = null === $categorie ? '' : self::ligne($categorie);
        if ('' !== $categorie && !str_contains(mb_strtolower($categorie), mb_strtolower($famille))) {
            // « Ville » → « ville », mais « VTT » et « VAE » restent en capitales.
            $morceaux[] = mb_strtoupper($categorie) === $categorie ? $categorie : mb_strtolower(mb_substr($categorie, 0, 1)).mb_substr($categorie, 1);
        }
        foreach ([$marque, $modele, $couleur] as $morceau) {
            $morceau = self::ligne($morceau);
            if ('' !== $morceau) {
                $morceaux[] = $morceau;
            }
        }
        $designation = [] === $morceaux ? $aDecrire : $famille.' '.implode(' ', $morceaux);

        return mb_substr($designation, 0, self::LONGUEURS['designation']);
    }

    /** « 120 », « 120,5 », « 1 200,50 € » → « 120.00 », « 120.50 », « 1200.50 » ; null si invalide. */
    public static function prix(string $saisie): ?string
    {
        $normalise = str_replace([' ', "\u{00A0}", "\u{202F}", '€'], '', $saisie);
        $normalise = str_replace(',', '.', $normalise);
        if (1 !== preg_match('/^\d{1,6}(\.\d{1,2})?$/', $normalise) || (float) $normalise > self::PRIX_MAX) {
            return null;
        }

        return number_format((float) $normalise, 2, '.', '');
    }

    private static function date(mixed $saisie): ?\DateTimeImmutable
    {
        if (!\is_string($saisie) || 1 !== preg_match('/^\d{4}-\d{2}-\d{2}$/', $saisie)) {
            return null;
        }
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $saisie);
        if (false === $date || $date->format('Y-m-d') !== $saisie || (int) $date->format('Y') < 1900) {
            return null;
        }

        return $date;
    }

    private static function entier(mixed $saisie): ?int
    {
        return \is_string($saisie) && 1 === preg_match('/^[1-9]\d{0,18}$/', $saisie) ? (int) $saisie : null;
    }

    private static function ligne(mixed $saisie): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', \is_string($saisie) ? $saisie : ''));
    }
}
