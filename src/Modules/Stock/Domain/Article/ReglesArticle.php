<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Stock\Domain\Article;

use PortailAsso\Modules\Stock\Domain\ReglesObjet;

/**
 * Règles d'un article et de ses quantités (SPECIFICATION.md §5). Les quantités
 * sont des décimaux à deux chiffres (1,5 m de gaine, 0,25 L d'huile, 3 chambres
 * à air), échangés avec la base en chaînes « 1.50 » et calculés en centièmes
 * entiers : pas de flottant, pas d'extension bcmath (absente de bien des
 * hébergements mutualisés).
 */
final class ReglesArticle
{
    /** 99 999 999,99 : borne de DECIMAL(10,2), en centièmes. */
    public const QUANTITE_MAX = 9_999_999_999;

    public const LONGUEUR_TEXTE = 2000;

    /**
     * @param array<string, mixed> $saisie designation, categorie, marque, reference, unite, etat, seuil_alerte, prix_unitaire, commentaire
     *
     * @return array{0: ?SaisieArticle, 1: array<string, string>}
     */
    public static function valider(array $saisie): array
    {
        $erreurs = [];
        $designation = preg_replace('/\s+/u', ' ', self::texte($saisie['designation'] ?? null)) ?? '';
        if ('' === $designation) {
            $erreurs['designation'] = 'stock.articles.erreurs.designation';
        } elseif (mb_strlen($designation) > 200) {
            $erreurs['designation'] = 'stock.articles.erreurs.trop_long';
        }
        $categorie = self::entier($saisie['categorie'] ?? null);
        if (0 === $categorie) {
            $erreurs['categorie'] = 'stock.articles.erreurs.categorie';
        }
        $unite = self::entier($saisie['unite'] ?? null);
        if (0 === $unite) {
            $erreurs['unite'] = 'stock.articles.erreurs.unite';
        }
        $etat = EtatArticle::tryFrom(self::texte($saisie['etat'] ?? null));
        if (null === $etat) {
            $erreurs['etat'] = 'stock.articles.erreurs.etat';
        }
        $courts = [];
        foreach (['marque', 'reference'] as $champ) {
            $courts[$champ] = self::texte($saisie[$champ] ?? null);
            if (mb_strlen($courts[$champ]) > 100) {
                $erreurs[$champ] = 'stock.articles.erreurs.trop_long';
            }
        }
        $seuil = null;
        if ('' !== self::texte($saisie['seuil_alerte'] ?? null)) {
            $seuil = self::quantite($saisie['seuil_alerte'], true);
            if (null === $seuil) {
                $erreurs['seuil_alerte'] = 'stock.articles.erreurs.quantite';
            }
        }
        $prix = null;
        if ('' !== self::texte($saisie['prix_unitaire'] ?? null)) {
            $prix = ReglesObjet::prix(self::texte($saisie['prix_unitaire']));
            if (null === $prix) {
                $erreurs['prix_unitaire'] = 'stock.articles.erreurs.prix';
            }
        }
        $commentaire = self::texte($saisie['commentaire'] ?? null);
        if (mb_strlen($commentaire) > self::LONGUEUR_TEXTE) {
            $erreurs['commentaire'] = 'stock.articles.erreurs.trop_long';
        }
        if ([] !== $erreurs || null === $etat) {
            return [null, $erreurs];
        }

        return [new SaisieArticle($designation, $categorie, '' === $courts['marque'] ? null : $courts['marque'], '' === $courts['reference'] ? null : $courts['reference'],
            $unite, $etat, $seuil, $prix, '' === $commentaire ? null : $commentaire), []];
    }

    /**
     * Quantité saisie (« 3 », « 1,5 », « 0.25 ») normalisée en « 1.50 » ; strictement positive sauf si `$zeroPermis`.
     */
    public static function quantite(mixed $saisie, bool $zeroPermis = false): ?string
    {
        $texte = str_replace([' ', "\u{00A0}", "\u{202F}", ','], ['', '', '', '.'], self::texte($saisie));
        if (1 !== preg_match('/^\d{1,8}(\.\d{1,2})?$/', $texte)) {
            return null;
        }
        $centiemes = self::centiemes($texte);
        if ($centiemes > self::QUANTITE_MAX || (!$zeroPermis && $centiemes <= 0)) {
            return null;
        }

        return self::decimal($centiemes);
    }

    /** « 1.5 », « -2.25 », « 3 » → centièmes entiers (150, −225, 300). */
    public static function centiemes(string $decimal): int
    {
        $negatif = str_starts_with($decimal, '-');
        [$entier, $fraction] = explode('.', ltrim($decimal, '+-').'.', 3) + [1 => ''];
        $valeur = (int) $entier * 100 + (int) str_pad(substr($fraction, 0, 2), 2, '0');

        return $negatif ? -$valeur : $valeur;
    }

    /** Centièmes → « 1.50 », « -2.25 » (format de la base). */
    public static function decimal(int $centiemes): string
    {
        $abs = abs($centiemes);

        return ($centiemes < 0 ? '-' : '').intdiv($abs, 100).'.'.str_pad((string) ($abs % 100), 2, '0', \STR_PAD_LEFT);
    }

    /** Écart d'un ajustement d'inventaire : quantité comptée − quantité enregistrée. */
    public static function ecart(string $comptee, string $enregistree): string
    {
        return self::decimal(self::centiemes($comptee) - self::centiemes($enregistree));
    }

    /** « 3 », « 1,5 », « 0,25 », « -2 » : sans zéros inutiles, virgule décimale. */
    public static function formater(?string $quantite): string
    {
        if (null === $quantite) {
            return '';
        }
        $texte = rtrim(rtrim(self::decimal(self::centiemes($quantite)), '0'), '.');

        return str_replace('.', ',', $texte);
    }

    public static function texte(mixed $valeur): string
    {
        return \is_string($valeur) ? trim(str_replace("\r\n", "\n", $valeur)) : '';
    }

    private static function entier(mixed $valeur): int
    {
        return \is_string($valeur) && ctype_digit($valeur) ? (int) $valeur : (\is_int($valeur) ? $valeur : 0);
    }
}
