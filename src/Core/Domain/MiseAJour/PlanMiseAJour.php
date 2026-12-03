<?php

declare(strict_types=1);

namespace Blobora\Core\Domain\MiseAJour;

use Blobora\Core\Kernel\Module\ModuleRegistry;

/**
 * Plan d'une opération de mise à jour (docs/specifications/mises-a-jour.md §10, §11.1) : quels
 * composants installer ou remplacer, et dans quelle version, pour que tout reste compatible.
 *
 * - Mettre à jour le portail ajoute chaque module **actif** qui ne l'accepterait plus, dans sa
 *   dernière version si elle l'accepte ; sinon l'opération est bloquée. Un module **inactif**
 *   incompatible ne bloque pas : il est mis à jour si possible, sinon signalé « incompatible ».
 * - Mettre à jour (ou installer) un module qui demande un portail plus récent ajoute le portail.
 * - Installer un module ajoute les modules dont il dépend et qui manquent.
 * - Jamais de version plus ancienne que celle installée ; seulement des modules officiels.
 *
 * Règles pures : ni HTTP, ni base, ni disque.
 */
final class PlanMiseAJour
{
    /**
     * @param array<string, array{version: string, actif: bool, noyau: ?string}> $installes 'core' et chaque module officiel installé
     * @param array<string, array{version: string, noyau: ?string, installable: bool, officiel: bool, dependances: array<string, string>}> $catalogue dernières versions annoncées
     * @param list<string> $demandes composants à mettre à jour ou à installer
     *
     * @return array{
     *     composants: array<string, array{avant: ?string, apres: string, raison: string}>,
     *     bloquants: list<array{cle: string, parametres: array<string, string>}>,
     *     incompatibles: list<string>
     * }
     */
    public static function calculer(array $installes, array $catalogue, array $demandes): array
    {
        $plan = [];
        $bloquants = [];
        $bloquer = static function (string $cle, array $parametres) use (&$bloquants): void {
            $bloquants[] = ['cle' => $cle, 'parametres' => array_map('strval', $parametres)];
        };
        $ajouter = static function (string $id, string $raison) use (&$plan, $installes, $catalogue, $bloquer): bool {
            if (isset($plan[$id])) {
                return true;
            }
            $annonce = $catalogue[$id] ?? null;
            $installee = $installes[$id]['version'] ?? null;
            if (null === $annonce || ('core' !== $id && !$annonce['officiel'])) {
                $bloquer('absent', ['composant' => $id]);

                return false;
            }
            if (null !== $installee && !version_compare($annonce['version'], $installee, '>')) {
                if ('demande' === $raison) {
                    $bloquer('a_jour', ['composant' => $id, 'version' => $installee]);
                }

                return false; // déjà à jour : rien à faire
            }
            if (!$annonce['installable']) {
                $bloquer('non_installable', ['composant' => $id, 'version' => $annonce['version']]);

                return false;
            }
            $plan[$id] = ['avant' => $installee, 'apres' => $annonce['version'], 'raison' => $raison];

            return true;
        };

        foreach (array_values(array_unique($demandes)) as $id) {
            $ajouter($id, 'demande');
        }

        // Jusqu'à stabilité : chaque ajout peut en appeler d'autres (portail ↔ modules, dépendances).
        for ($tour = 0; $tour < 10; ++$tour) {
            $avant = \count($plan);
            $noyau = $plan['core']['apres'] ?? ($installes['core']['version'] ?? '0.0.0');

            foreach ($plan as $id => $ligne) {
                if ('core' === $id) {
                    continue;
                }
                $exige = $catalogue[$id]['noyau'] ?? null;
                if (null !== $exige && !ModuleRegistry::satisfait($noyau, $exige)) {
                    $annonceNoyau = $catalogue['core']['version'] ?? null;
                    if (!isset($plan['core']) && null !== $annonceNoyau && ModuleRegistry::satisfait($annonceNoyau, $exige)) {
                        $ajouter('core', 'compatibilite');
                    } elseif (!isset($plan['core']) || !ModuleRegistry::satisfait($plan['core']['apres'], $exige)) {
                        $bloquer('module_exige_noyau', ['module' => $id, 'version' => $ligne['apres'], 'noyau' => $exige]);
                        unset($plan[$id]);
                    }
                }
                foreach (array_keys($catalogue[$id]['dependances'] ?? []) as $dependance) {
                    if ('core' !== $dependance && !isset($installes[$dependance]) && !isset($plan[$dependance])) {
                        $ajouter($dependance, 'dependance');
                    }
                }
            }

            if (isset($plan['core'])) {
                foreach ($installes as $id => $installe) {
                    if ('core' === $id || isset($plan[$id]) || null === $installe['noyau'] || ModuleRegistry::satisfait($noyau, $installe['noyau'])) {
                        continue;
                    }
                    $annonce = $catalogue[$id] ?? null;
                    if (null !== $annonce && $annonce['installable'] && version_compare($annonce['version'], $installe['version'], '>')
                        && (null === $annonce['noyau'] || ModuleRegistry::satisfait($noyau, $annonce['noyau']))) {
                        $ajouter($id, 'compatibilite');
                    } elseif ($installe['actif']) {
                        $bloquer('module_incompatible', ['module' => $id, 'version' => $installe['version'], 'noyau' => $noyau]);
                    }
                }
            }
            if (\count($plan) === $avant) {
                break;
            }
        }

        $incompatibles = [];
        $noyau = $plan['core']['apres'] ?? ($installes['core']['version'] ?? '0.0.0');
        foreach ($installes as $id => $installe) {
            if ('core' !== $id && !isset($plan[$id]) && !$installe['actif'] && null !== $installe['noyau'] && !ModuleRegistry::satisfait($noyau, $installe['noyau'])) {
                $incompatibles[] = $id;
            }
        }
        // Le noyau d'abord, puis les modules (l'ordre d'application des migrations suit les dépendances).
        uksort($plan, static fn (string $a, string $b): int => ('core' === $b) <=> ('core' === $a) ?: strcmp($a, $b));

        return ['composants' => $plan, 'bloquants' => array_values(array_unique($bloquants, \SORT_REGULAR)), 'incompatibles' => $incompatibles];
    }
}
