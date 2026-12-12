<?php

declare(strict_types=1);

namespace Blobora\Modules\Coffre_jouets\Infrastructure;

use Blobora\Modules\Coffre_jouets\Domain\Montant;
use Blobora\Modules\Coffre_jouets\Service\GestionJouets;

/**
 * Filtres des listes de jouets (SPECIFICATION §4.4) : ET entre critères
 * différents, OU entre les valeurs d'un même critère. Les jouets à la corbeille
 * n'apparaissent jamais. Les fourchettes de prix ne s'appliquent que pour qui
 * voit les montants : passées par un autre compte, elles sont ignorées.
 *
 * `lire()` nettoie l'adresse (toute valeur inconnue est écartée) ; `conditions()`
 * en fait des conditions SQL à paramètres nommés.
 */
final class FiltresJouets
{
    /** Vues de statut : possession (en possession et prêtés, par défaut), sortis, tous. */
    public const VUES = ['possession', 'sortis', 'tous'];

    public const STATUTS = ['en_possession', 'prete', 'donne', 'vendu', 'archive'];

    public const MODES = ['neuf', 'occasion'];

    /** Critères à plusieurs valeurs entières (OU) : nom dans l'adresse => colonne. */
    public const LISTES = ['coffre' => 'j.coffre_id', 'occasion' => 'j.occasion_id', 'categorie' => 'j.categorie_id', 'etat' => 'j.etat_id'];

    /** Fourchettes de montants : préfixe dans l'adresse (…_min, …_max) => colonne. */
    public const FOURCHETTES = ['prix' => 'j.prix_acquisition', 'indicatif' => 'j.prix_indicatif', 'valeur' => 'j.valeur_actuelle'];

    /** Valeur de « proche » pour « Achat direct ». */
    public const ACHAT_DIRECT = 'direct';

    /**
     * Filtres lus depuis l'adresse, nettoyés.
     *
     * @param \Closure(string, mixed=): mixed $query lecture d'un paramètre de l'adresse
     *
     * @return array<string, mixed>
     */
    public static function lire(\Closure $query, bool $montants): array
    {
        $texte = static function (string $nom, int $max) use ($query): string {
            $v = $query($nom, '');

            return \is_string($v) ? mb_substr(trim(preg_replace('/\s+/u', ' ', $v) ?? ''), 0, $max) : '';
        };
        $plusieurs = static function (string $nom) use ($query): array {
            $v = $query($nom, []);
            $v = \is_array($v) ? $v : [$v];

            return array_values(array_unique(array_filter(array_map(static fn (mixed $x): string => \is_string($x) ? trim($x) : '', $v), static fn (string $x): bool => '' !== $x)));
        };
        $entiers = static fn (string $nom): array => array_values(array_unique(array_map('intval', array_filter($plusieurs($nom), static fn (string $x): bool => 1 === preg_match('/^[1-9]\d{0,18}$/', $x)))));
        $annee = static function (string $nom) use ($query): ?int {
            $v = $query($nom, '');

            return \is_string($v) && 1 === preg_match('/^(19|20)\d{2}$/', trim($v)) ? (int) trim($v) : null;
        };
        $oui = static function (string $nom) use ($query): ?bool {
            $v = $query($nom, '');

            return match ($v) {
                '1' => true, '0' => false, default => null,
            };
        };
        $vue = $query('vue', 'possession');

        $f = [
            'q' => $texte('q', 100),
            'vue' => \is_string($vue) && \in_array($vue, self::VUES, true) ? $vue : 'possession',
            'proche' => array_values(array_filter($plusieurs('proche'), static fn (string $x): bool => self::ACHAT_DIRECT === $x || 1 === preg_match('/^[1-9]\d{0,18}$/', $x))),
            'mode' => array_values(array_intersect($plusieurs('mode'), self::MODES)),
            'statut' => array_values(array_intersect($plusieurs('statut'), self::STATUTS)),
            'marque' => array_slice(array_map(static fn (string $m): string => mb_substr($m, 0, 80), $plusieurs('marque')), 0, 50),
            'modele' => $texte('modele', 80),
            'reference' => $texte('reference', 50),
            'annee_min' => $annee('annee_min'),
            'annee_max' => $annee('annee_max'),
            'obtention' => array_values(array_unique(array_map('intval', array_filter($plusieurs('obtention'), static fn (string $x): bool => 1 === preg_match('/^(19|20)\d{2}$/', $x))))),
            'notice' => $oui('notice'),
            'photo' => $oui('photo'),
            'a_completer' => '1' === $query('a_completer', ''),
        ];
        foreach (array_keys(self::LISTES) as $nom) {
            $f[$nom] = $entiers($nom);
        }
        foreach (array_keys(self::FOURCHETTES) as $nom) {
            foreach (['min', 'max'] as $borne) {
                $v = $query($nom.'_'.$borne, '');
                $centimes = null;
                if ($montants && \is_string($v)) {
                    try {
                        $centimes = Montant::lire($v);
                    } catch (\InvalidArgumentException) {
                        $centimes = null;
                    }
                }
                $f[$nom.'_'.$borne] = $centimes;
            }
        }

        return $f;
    }

    /**
     * Paramètres d'adresse qui reproduisent ces filtres (vides omis).
     *
     * @param array<string, mixed> $f
     *
     * @return array<string, mixed>
     */
    public static function adresse(array $f): array
    {
        $p = [];
        foreach ($f as $nom => $valeur) {
            if (null === $valeur || '' === $valeur || [] === $valeur || false === $valeur || ('vue' === $nom && 'possession' === $valeur)) {
                if (\in_array($nom, ['notice', 'photo'], true) && false === $valeur) {
                    $p[$nom] = '0';
                }
                continue;
            }
            $p[$nom] = match (true) {
                true === $valeur => '1',
                \is_int($valeur) && preg_match('/_(min|max)$/', $nom) && !str_starts_with($nom, 'annee') => Montant::saisie($valeur),
                default => $valeur,
            };
        }

        return $p;
    }

    /**
     * Nombre de critères actifs (hors recherche et vue), pour le compteur du panneau.
     *
     * @param array<string, mixed> $f
     */
    public static function actifs(array $f): int
    {
        $n = 0;
        foreach ($f as $nom => $valeur) {
            if (\in_array($nom, ['q', 'vue'], true)) {
                continue;
            }
            if (null !== $valeur && '' !== $valeur && [] !== $valeur && false !== $valeur || (\in_array($nom, ['notice', 'photo'], true) && false === $valeur)) {
                ++$n;
            }
        }

        return $n;
    }

    /**
     * @param array<string, mixed> $f filtres lus par lire()
     *
     * @return array{0: list<string>, 1: array<string, mixed>}
     */
    public static function conditions(array $f): array
    {
        $where = ['j.supprime_le IS NULL'];
        $parametres = [];
        // Un filtre de statut explicite remplace l'onglet de vue.
        $where[] = [] !== ($f['statut'] ?? []) ? '1 = 1' : match ($f['vue'] ?? 'possession') {
            'sortis' => "j.statut_cache IN ('donne', 'vendu', 'archive')",
            'tous' => '1 = 1',
            default => "j.statut_cache IN ('en_possession', 'prete')",
        };
        $q = trim((string) ($f['q'] ?? ''));
        if ('' !== $q) {
            $where[] = '(j.nom LIKE :q1 OR j.marque LIKE :q2 OR j.modele LIKE :q3 OR j.reference LIKE :q4)';
            foreach (['q1', 'q2', 'q3', 'q4'] as $cle) {
                $parametres[$cle] = self::motif($q);
            }
        }
        foreach (self::LISTES as $nom => $colonne) {
            self::parmi($where, $parametres, $colonne, $nom, $f[$nom] ?? []);
        }
        self::textes($where, $parametres, 'j.statut_cache', 'statut', $f['statut'] ?? []);
        self::textes($where, $parametres, 'j.mode_acquisition', 'mode', $f['mode'] ?? []);
        self::textes($where, $parametres, 'j.marque', 'marque', $f['marque'] ?? []);

        $proches = \is_array($f['proche'] ?? null) ? $f['proche'] : [];
        if ([] !== $proches) {
            $ou = [];
            if (\in_array(self::ACHAT_DIRECT, $proches, true)) {
                $ou[] = 'j.achat_direct = 1';
            }
            $tiers = array_values(array_map('intval', array_filter($proches, static fn (mixed $p): bool => self::ACHAT_DIRECT !== $p)));
            if ([] !== $tiers) {
                $sous = [];
                self::parmi($sous, $parametres, 'pr.tiers_id', 'proche', $tiers);
                $ou[] = 'EXISTS (SELECT 1 FROM coffre_jouets_proches pr WHERE pr.jouet_id = j.id AND '.$sous[0].')';
            }
            $where[] = '('.implode(' OR ', $ou).')';
        }
        foreach (['modele', 'reference'] as $nom) {
            $texte = trim((string) ($f[$nom] ?? ''));
            if ('' !== $texte) {
                $where[] = 'j.'.$nom.' LIKE :'.$nom;
                $parametres[$nom] = self::motif($texte);
            }
        }
        if (\is_int($f['annee_min'] ?? null)) {
            $where[] = 'j.annee >= :annee_min';
            $parametres['annee_min'] = $f['annee_min'];
        }
        if (\is_int($f['annee_max'] ?? null)) {
            $where[] = 'j.annee <= :annee_max';
            $parametres['annee_max'] = $f['annee_max'];
        }
        self::parmi($where, $parametres, 'YEAR(j.obtention_date)', 'obtention', $f['obtention'] ?? []);
        foreach (self::FOURCHETTES as $nom => $colonne) {
            foreach (['min' => '>=', 'max' => '<='] as $borne => $operateur) {
                $valeur = $f[$nom.'_'.$borne] ?? null;
                if (\is_int($valeur)) {
                    $where[] = "{$colonne} {$operateur} :{$nom}_{$borne}";
                    $parametres[$nom.'_'.$borne] = Montant::versBase($valeur);
                }
            }
        }
        $notice = "(j.notice_url IS NOT NULL OR EXISTS (SELECT 1 FROM photos pn WHERE pn.entite_type = '".GestionJouets::TYPE_NOTICE."' AND pn.entite_id = j.id))";
        $photo = "EXISTS (SELECT 1 FROM photos pp WHERE pp.entite_type = '".GestionJouets::TYPE."' AND pp.entite_id = j.id)";
        foreach (['notice' => $notice, 'photo' => $photo] as $nom => $condition) {
            if (true === ($f[$nom] ?? null)) {
                $where[] = $condition;
            } elseif (false === ($f[$nom] ?? null)) {
                $where[] = 'NOT '.$condition;
            }
        }
        if (true === ($f['a_completer'] ?? false)) {
            $where[] = 'j.a_completer = 1';
        }

        return [$where, $parametres];
    }

    /**
     * Ajoute « colonne IN (…) » pour une liste d'entiers (OU entre les valeurs).
     *
     * @param list<string> $where
     * @param array<string, mixed> $parametres
     * @param mixed $valeurs list<int>
     */
    public static function parmi(array &$where, array &$parametres, string $colonne, string $prefixe, mixed $valeurs): void
    {
        $ids = \is_array($valeurs) ? array_values(array_filter($valeurs, 'is_int')) : [];
        self::dans($where, $parametres, $colonne, $prefixe, $ids);
    }

    /**
     * @param list<string> $where
     * @param array<string, mixed> $parametres
     * @param mixed $valeurs list<string>
     */
    private static function textes(array &$where, array &$parametres, string $colonne, string $prefixe, mixed $valeurs): void
    {
        $textes = \is_array($valeurs) ? array_values(array_filter($valeurs, 'is_string')) : [];
        self::dans($where, $parametres, $colonne, $prefixe, $textes);
    }

    /**
     * @param list<string> $where
     * @param array<string, mixed> $parametres
     * @param list<int|string> $valeurs
     */
    private static function dans(array &$where, array &$parametres, string $colonne, string $prefixe, array $valeurs): void
    {
        if ([] === $valeurs) {
            return;
        }
        $marques = [];
        foreach ($valeurs as $i => $valeur) {
            $marques[] = ':'.$prefixe.$i;
            $parametres[$prefixe.$i] = $valeur;
        }
        $where[] = $colonne.' IN ('.implode(', ', $marques).')';
    }

    private static function motif(string $texte): string
    {
        return '%'.addcslashes($texte, '%_\\').'%';
    }
}
