<?php

declare(strict_types=1);

namespace Blobora\Modules\Git\Domain;

/**
 * Transforme les sorties machine de Git en résultats du contrat Git Core v1.
 *
 * Fonctions pures, sans processus ni système de fichiers : les formats utilisés
 * sont ceux demandés par ConsultationGit (porcelain v2, for-each-ref, log et
 * numstat séparés par des octets nuls). Toute donnée textuelle passe par TexteGit.
 */
final class AnalyseurSortieGit
{
    /**
     * `git status --porcelain=v2 --branch -z`.
     *
     * @return array{branch: ?string, head: ?string, detached: bool, upstream: ?string, ahead: ?int, behind: ?int, worktree: string, changes: array{staged: int, unstaged: int, untracked: int, conflicted: int}}
     */
    public static function statut(string $sortie): array
    {
        $resultat = [
            'branch' => null,
            'head' => null,
            'detached' => false,
            'upstream' => null,
            'ahead' => null,
            'behind' => null,
            'worktree' => 'clean',
            'changes' => ['staged' => 0, 'unstaged' => 0, 'untracked' => 0, 'conflicted' => 0],
        ];

        $elements = explode("\0", $sortie);
        $nombre = \count($elements);
        for ($i = 0; $i < $nombre; ++$i) {
            $ligne = $elements[$i];
            if ('' === $ligne) {
                continue;
            }
            if (str_starts_with($ligne, '# ')) {
                self::entete(substr($ligne, 2), $resultat);
                continue;
            }
            $type = $ligne[0];
            if ('1' === $type || '2' === $type) {
                $etat = substr($ligne, 2, 2);
                if ('.' !== ($etat[0] ?? '.')) {
                    ++$resultat['changes']['staged'];
                }
                if ('.' !== ($etat[1] ?? '.')) {
                    ++$resultat['changes']['unstaged'];
                }
                if ('2' === $type) {
                    ++$i; // Le chemin d'origine d'un renommage suit dans l'élément suivant.
                }
            } elseif ('u' === $type) {
                ++$resultat['changes']['conflicted'];
            } elseif ('?' === $type) {
                ++$resultat['changes']['untracked'];
            }
        }

        if (array_sum($resultat['changes']) > 0) {
            $resultat['worktree'] = 'dirty';
        }

        return $resultat;
    }

    /**
     * `git for-each-ref --format=%(refname)%00%(objectname)%00%(upstream)%00%(HEAD) refs/heads/`.
     *
     * @return array{branches: list<array{name: string, head: ?string, upstream: ?string, current: bool}>, truncated: bool}
     */
    public static function branches(string $sortie, int $maximum): array
    {
        $branches = [];
        $tronque = false;
        foreach (explode("\n", $sortie) as $ligne) {
            if ('' === $ligne) {
                continue;
            }
            $champs = explode("\0", $ligne);
            if (4 !== \count($champs) || !str_starts_with($champs[0], 'refs/heads/')) {
                continue;
            }
            if (\count($branches) >= $maximum) {
                $tronque = true;
                break;
            }
            $branches[] = [
                'name' => TexteGit::nettoyer(substr($champs[0], \strlen('refs/heads/')), TexteGit::MAX_NOM),
                'head' => TexteGit::empreinte($champs[1]),
                'upstream' => self::amont($champs[2]),
                'current' => '*' === $champs[3],
            ];
        }

        return ['branches' => $branches, 'truncated' => $tronque];
    }

    /**
     * `git log --format=%H%x00%an%x00%aI%x00%s%x00` : quatre champs par commit.
     *
     * @return array{commits: list<array{hash: string, short_hash: string, author: string, date: string, subject: string}>, has_more: bool}
     */
    public static function historique(string $sortie, int $maximum): array
    {
        $champs = explode("\0", $sortie);
        $commits = [];
        $plus = false;
        for ($i = 0; $i + 3 < \count($champs); $i += 4) {
            $empreinte = TexteGit::empreinte(ltrim($champs[$i], "\n"));
            if (null === $empreinte) {
                continue;
            }
            if (\count($commits) >= $maximum) {
                $plus = true;
                break;
            }
            $commits[] = [
                'hash' => $empreinte,
                'short_hash' => substr($empreinte, 0, 12),
                'author' => TexteGit::nettoyer($champs[$i + 1], TexteGit::MAX_NOM),
                'date' => 1 === preg_match('/^\d{4}-\d{2}-\d{2}T[0-9:+\-Z]+$/', $champs[$i + 2]) ? $champs[$i + 2] : '',
                'subject' => TexteGit::nettoyer($champs[$i + 3], TexteGit::MAX_MESSAGE),
            ];
        }

        return ['commits' => $commits, 'has_more' => $plus];
    }

    /**
     * `git diff --numstat -z --no-renames` : « ajouts\tsuppressions\tchemin\0 ».
     *
     * Les totaux portent sur tous les fichiers lus ; la liste est bornée.
     *
     * @return array{files: list<array{path: string, added: ?int, deleted: ?int, binary: bool}>, totals: array{files: int, added: int, deleted: int}, truncated: bool}
     */
    public static function differences(string $sortie, int $maximum): array
    {
        $fichiers = [];
        $totaux = ['files' => 0, 'added' => 0, 'deleted' => 0];
        foreach (explode("\0", $sortie) as $element) {
            $parties = explode("\t", $element, 3);
            if (3 !== \count($parties)) {
                continue;
            }
            [$ajouts, $suppressions, $chemin] = $parties;
            $binaire = '-' === $ajouts && '-' === $suppressions;
            $ajoutes = ctype_digit($ajouts) ? (int) $ajouts : null;
            $supprimes = ctype_digit($suppressions) ? (int) $suppressions : null;
            ++$totaux['files'];
            $totaux['added'] += $ajoutes ?? 0;
            $totaux['deleted'] += $supprimes ?? 0;
            if (\count($fichiers) < $maximum) {
                $fichiers[] = [
                    'path' => TexteGit::nettoyer($chemin, TexteGit::MAX_CHEMIN),
                    'added' => $ajoutes,
                    'deleted' => $supprimes,
                    'binary' => $binaire,
                ];
            }
        }

        return ['files' => $fichiers, 'totals' => $totaux, 'truncated' => $totaux['files'] > \count($fichiers)];
    }

    /** @param array<string, mixed> $resultat */
    private static function entete(string $entete, array &$resultat): void
    {
        [$cle, $valeur] = array_pad(explode(' ', $entete, 2), 2, '');
        switch ($cle) {
            case 'branch.oid':
                $resultat['head'] = TexteGit::empreinte($valeur);
                break;
            case 'branch.head':
                if ('(detached)' === $valeur) {
                    $resultat['detached'] = true;
                } else {
                    $resultat['branch'] = TexteGit::nettoyer($valeur, TexteGit::MAX_NOM);
                }
                break;
            case 'branch.upstream':
                $resultat['upstream'] = TexteGit::nettoyer($valeur, TexteGit::MAX_NOM);
                break;
            case 'branch.ab':
                if (1 === preg_match('/^\+(\d+) -(\d+)$/', $valeur, $m)) {
                    $resultat['ahead'] = (int) $m[1];
                    $resultat['behind'] = (int) $m[2];
                }
                break;
        }
    }

    private static function amont(string $reference): ?string
    {
        foreach (['refs/remotes/', 'refs/heads/'] as $prefixe) {
            if (str_starts_with($reference, $prefixe)) {
                return TexteGit::nettoyer(substr($reference, \strlen($prefixe)), TexteGit::MAX_NOM);
            }
        }

        return null;
    }
}
