<?php

declare(strict_types=1);

namespace PortailAsso\Core\Domain\Champ;

/**
 * Règles de saisie d'une définition de champ (SPECIFICATION.md §7.1).
 *
 * - libellé obligatoire (100 caractères) ; code technique facultatif, déduit du
 *   libellé s'il est vide, figé après la création (clé des valeurs) ;
 * - type parmi ceux que la cible accepte, **verrouillé dès qu'une valeur existe** ;
 * - liste et sélection multiple : au moins une valeur proposée, une par ligne ;
 * - nombre, montant : bornes facultatives (min ≤ max) ; unité pour le nombre ;
 * - « filtrable » seulement pour liste, nombre, montant, date et oui/non ;
 * - « visible en public » seulement si la cible est publiable.
 */
final class ReglesDefinition
{
    public const CODE = '/^[a-z][a-z0-9_]{0,39}$/';

    public const VALEURS_MAX = 100;

    /**
     * @param array<string, mixed> $saisie
     * @param list<TypeChamp> $types types acceptés par la cible
     * @param array<string, array{famille_id: ?int, categorie_id: ?int}> $portees portées proposées, par clé de formulaire
     * @param ?TypeChamp $typeImpose type existant quand il est verrouillé (des valeurs existent)
     *
     * @return array{0: ?array{code: ?string, libelle: string, aide: ?string, type: TypeChamp, famille_id: ?int, categorie_id: ?int, valeurs: list<string>, min: ?float, max: ?float, unite: ?string, obligatoire: bool, filtrable: bool, public: bool}, 1: array<string, string>}
     */
    public static function valider(array $saisie, array $types, array $portees, bool $publiable, bool $creation, ?TypeChamp $typeImpose = null): array
    {
        $texte = static fn (string $cle): string => \is_string($saisie[$cle] ?? null) ? trim($saisie[$cle]) : '';
        $coche = static fn (string $cle): bool => \in_array($saisie[$cle] ?? null, ['1', 'on', 1, true], true);
        $erreurs = [];

        $libelle = $texte('libelle');
        if ('' === $libelle) {
            $erreurs['libelle'] = 'core.champs.erreurs.libelle';
        } elseif (mb_strlen($libelle) > 100) {
            $erreurs['libelle'] = 'core.champs.erreurs.trop_long';
        }
        $code = null;
        if ($creation && '' !== $texte('code')) {
            $code = $texte('code');
            if (1 !== preg_match(self::CODE, $code)) {
                $erreurs['code'] = 'core.champs.erreurs.code';
            }
        }
        $aide = $texte('aide');
        if (mb_strlen($aide) > 255) {
            $erreurs['aide'] = 'core.champs.erreurs.trop_long';
        }

        $type = $typeImpose ?? TypeChamp::tryFrom($texte('type'));
        if (null === $type || !\in_array($type, $types, true)) {
            $erreurs['type'] = 'core.champs.erreurs.type';
            $type = TypeChamp::Texte;
        }

        $cle = $texte('portee');
        if (!\array_key_exists($cle, $portees)) {
            $erreurs['portee'] = 'core.champs.erreurs.portee';
        }
        $portee = $portees[$cle] ?? ['famille_id' => null, 'categorie_id' => null];

        $valeurs = [];
        if ($type->aDesValeurs()) {
            [$valeurs, $erreur] = self::valeurs($texte('valeurs'));
            if (null !== $erreur) {
                $erreurs['valeurs'] = $erreur;
            }
        }

        [$min, $max, $unite] = [null, null, null];
        if ($type->estNumerique()) {
            foreach (['min', 'max'] as $borne) {
                if ('' === $texte($borne)) {
                    continue;
                }
                $nombre = str_replace([' ', ','], ['', '.'], $texte($borne));
                if (1 !== preg_match('/^-?\d+(\.\d+)?$/', $nombre) || abs((float) $nombre) > Validateur::NOMBRE_MAX) {
                    $erreurs[$borne] = 'core.champs.erreurs.nombre';
                } elseif ('min' === $borne) {
                    $min = (float) $nombre;
                } else {
                    $max = (float) $nombre;
                }
            }
            if (null !== $min && null !== $max && $min > $max) {
                $erreurs['max'] = 'core.champs.erreurs.bornes';
            }
            if (TypeChamp::Nombre === $type && '' !== $texte('unite')) {
                $unite = $texte('unite');
                if (mb_strlen($unite) > 20) {
                    $erreurs['unite'] = 'core.champs.erreurs.trop_long';
                }
            }
        }

        $filtrable = $coche('filtrable');
        if ($filtrable && !$type->estFiltrable()) {
            $erreurs['filtrable'] = 'core.champs.erreurs.filtrable';
        }
        $public = $publiable && $coche('public');
        if ($public && !$type->estPubliable()) {
            $erreurs['public'] = 'core.champs.erreurs.public';
        }

        if ([] !== $erreurs) {
            return [null, $erreurs];
        }

        return [[
            'code' => $code,
            'libelle' => $libelle,
            'aide' => '' === $aide ? null : $aide,
            'type' => $type,
            'famille_id' => $portee['famille_id'],
            'categorie_id' => $portee['categorie_id'],
            'valeurs' => $valeurs,
            'min' => $min,
            'max' => $max,
            'unite' => $unite,
            'obligatoire' => $coche('obligatoire'),
            'filtrable' => $filtrable,
            'public' => $public,
        ], []];
    }

    /**
     * Valeurs proposées, une par ligne : rognées, sans doublon (casse ignorée).
     *
     * @return array{0: list<string>, 1: ?string}
     */
    public static function valeurs(string $texte): array
    {
        $valeurs = [];
        $vues = [];
        foreach (preg_split('/\R/u', $texte) ?: [] as $ligne) {
            $ligne = trim($ligne);
            if ('' === $ligne) {
                continue;
            }
            if (mb_strlen($ligne) > 100) {
                return [[], 'core.champs.erreurs.valeur_longue'];
            }
            $cle = mb_strtolower($ligne);
            if (isset($vues[$cle])) {
                return [[], 'core.champs.erreurs.valeur_double'];
            }
            $vues[$cle] = true;
            $valeurs[] = $ligne;
        }
        if ([] === $valeurs) {
            return [[], 'core.champs.erreurs.valeurs'];
        }
        if (\count($valeurs) > self::VALEURS_MAX) {
            return [[], 'core.champs.erreurs.valeurs_nombreuses'];
        }

        return [$valeurs, null];
    }
}
