<?php

declare(strict_types=1);

namespace PortailAsso\Core\Service\Maintenance;

use PortailAsso\Core\Domain\Securite\Utilisateur;
use PortailAsso\Core\Infrastructure\Persistence\Connexion;
use PortailAsso\Core\Infrastructure\Persistence\JournalWriter;
use PortailAsso\Core\Infrastructure\Persistence\ParametreDepot;
use PortailAsso\Core\Service\FichierService;

/**
 * Fichiers orphelins (SPECIFICATION.md §16, SECURITY.md) : détectés par la tâche
 * de maintenance, listés avec leur date de détection, supprimés seulement après
 * un délai de grâce de 7 jours, par un administrateur, avec journalisation
 * (décision du 21/11/2026). Chaque suppression revérifie que le fichier est
 * toujours orphelin.
 */
final class GestionOrphelins
{
    public const DELAI_GRACE_JOURS = 7;

    /** Une ligne `fichiers` toute neuve peut attendre sa photo (téléversement en cours). */
    private const AGE_MINIMUM_SECONDES = 3600;

    public function __construct(
        private readonly Connexion $connexion,
        private readonly FichierService $fichiers,
        private readonly ParametreDepot $parametres,
        private readonly JournalWriter $journal,
        private readonly string $dossier,
    ) {
    }

    /**
     * Recherche les orphelins et met la liste à jour : ajoute les nouveaux, retire
     * ceux qui ne le sont plus (fichier de nouveau référencé, ou disparu).
     *
     * @return int nombre d'orphelins en attente après la recherche
     */
    public function detecter(\DateTimeImmutable $maintenant): int
    {
        $trouves = $this->rechercher($maintenant);
        $pdo = $this->connexion->pdo();
        $this->connexion->transaction(function () use ($pdo, $trouves, $maintenant): void {
            $ajout = $pdo->prepare('INSERT IGNORE INTO fichiers_orphelins (chemin, fichier_uuid, taille_octets, detecte_le) VALUES (:chemin, :uuid, :taille, :le)');
            foreach ($trouves as $chemin => [$uuid, $taille]) {
                $ajout->execute(['chemin' => $chemin, 'uuid' => $uuid, 'taille' => $taille, 'le' => $maintenant->format('Y-m-d H:i:s')]);
            }
            $retrait = $pdo->prepare('DELETE FROM fichiers_orphelins WHERE chemin = :chemin AND supprime_le IS NULL');
            foreach ($pdo->query('SELECT chemin FROM fichiers_orphelins WHERE supprime_le IS NULL')->fetchAll(\PDO::FETCH_COLUMN) as $chemin) {
                if (!isset($trouves[(string) $chemin])) {
                    $retrait->execute(['chemin' => $chemin]);
                }
            }
        });

        return (int) $pdo->query('SELECT COUNT(*) FROM fichiers_orphelins WHERE supprime_le IS NULL')->fetchColumn();
    }

    /**
     * @return list<array{chemin: string, fichier_uuid: ?string, taille_octets: int, detecte_le: \DateTimeImmutable, supprimable_le: \DateTimeImmutable, supprimable: bool}>
     */
    public function liste(\DateTimeImmutable $maintenant): array
    {
        $liste = [];
        foreach ($this->connexion->pdo()->query('SELECT chemin, fichier_uuid, taille_octets, detecte_le FROM fichiers_orphelins WHERE supprime_le IS NULL ORDER BY detecte_le, chemin')->fetchAll() as $l) {
            $detecte = new \DateTimeImmutable((string) $l['detecte_le'], new \DateTimeZone('UTC'));
            $supprimable = $detecte->modify('+'.self::DELAI_GRACE_JOURS.' days');
            $liste[] = [
                'chemin' => (string) $l['chemin'], 'fichier_uuid' => null === $l['fichier_uuid'] ? null : (string) $l['fichier_uuid'],
                'taille_octets' => (int) $l['taille_octets'], 'detecte_le' => $detecte, 'supprimable_le' => $supprimable, 'supprimable' => $supprimable <= $maintenant,
            ];
        }

        return $liste;
    }

    /**
     * Supprime les orphelins dont le délai de grâce est écoulé, après avoir vérifié
     * qu'ils le sont toujours.
     *
     * @return array{nombre: int, octets: int}
     */
    public function purger(Utilisateur $auteur, \DateTimeImmutable $maintenant): array
    {
        $this->detecter($maintenant);
        $supprimes = 0;
        $octets = 0;
        $encore = $this->rechercher($maintenant);
        foreach ($this->liste($maintenant) as $o) {
            if (!$o['supprimable'] || !isset($encore[$o['chemin']])) {
                continue;
            }
            if (null !== $o['fichier_uuid']) {
                $fichier = $this->fichiers->parUuid($o['fichier_uuid']);
                if (null !== $fichier) {
                    // Compteur remis à zéro : rechercher() vient de constater qu'aucune photo ni le logo ne l'utilise.
                    $this->connexion->pdo()->prepare('UPDATE fichiers SET nb_references = 0 WHERE id = :id')->execute(['id' => $fichier->id]);
                    $this->fichiers->supprimer($fichier);
                }
            } else {
                $absolu = $this->absolu($o['chemin']);
                if (null !== $absolu) {
                    @unlink($absolu);
                }
            }
            $this->connexion->pdo()->prepare('UPDATE fichiers_orphelins SET supprime_le = :le WHERE chemin = :chemin')
                ->execute(['le' => $maintenant->format('Y-m-d H:i:s'), 'chemin' => $o['chemin']]);
            ++$supprimes;
            $octets += $o['taille_octets'];
        }
        if ($supprimes > 0) {
            $this->connexion->transaction(fn () => $this->journal->ecrire($auteur, GestionMaintenance::TYPE, 'purge_orphelins', ['contexte' => ['nombre' => $supprimes, 'octets' => $octets]]));
        }

        return ['nombre' => $supprimes, 'octets' => $octets];
    }

    /** @return array{fichiers: int, octets: int} contenu de var/uploads */
    public function occupation(): array
    {
        $fichiers = 0;
        $octets = 0;
        foreach ($this->fichiersDuDisque() as $taille) {
            ++$fichiers;
            $octets += $taille;
        }

        return ['fichiers' => $fichiers, 'octets' => $octets];
    }

    /**
     * Orphelins à cet instant : chemin relatif => [uuid de la ligne `fichiers` ou null, taille].
     *
     * @return array<string, array{0: ?string, 1: int}>
     */
    private function rechercher(\DateTimeImmutable $maintenant): array
    {
        $pdo = $this->connexion->pdo();
        $connus = [];
        foreach ($pdo->query('SELECT chemin, chemin_miniature FROM fichiers')->fetchAll() as $l) {
            $connus[(string) $l['chemin']] = true;
            if (null !== $l['chemin_miniature']) {
                $connus[(string) $l['chemin_miniature']] = true;
            }
        }
        $trouves = [];
        foreach ($this->fichiersDuDisque() as $chemin => $taille) {
            if (!isset($connus[$chemin])) {
                $trouves[$chemin] = [null, $taille];
            }
        }

        $logo = $this->parametres->lire('association.logo');
        $requete = $pdo->prepare('SELECT f.uuid, f.chemin, f.taille_octets FROM fichiers f WHERE NOT EXISTS (SELECT 1 FROM photos p WHERE p.fichier_id = f.id) AND f.cree_le < :limite');
        $requete->execute(['limite' => $maintenant->modify('-'.self::AGE_MINIMUM_SECONDES.' seconds')->format('Y-m-d H:i:s')]);
        foreach ($requete->fetchAll() as $l) {
            if ($logo !== $l['uuid']) {
                $trouves[(string) $l['chemin']] = [(string) $l['uuid'], (int) $l['taille_octets']];
            }
        }

        return $trouves;
    }

    /** @return \Generator<string, int> chemin relatif => taille, fichiers cachés exclus */
    private function fichiersDuDisque(): \Generator
    {
        if (!is_dir($this->dossier)) {
            return;
        }
        $racine = rtrim((string) realpath($this->dossier), '/').'/';
        $parcours = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($racine, \FilesystemIterator::SKIP_DOTS));
        foreach ($parcours as $fichier) {
            /** @var \SplFileInfo $fichier */
            if (!$fichier->isFile() || str_starts_with($fichier->getFilename(), '.')) {
                continue;
            }
            yield substr($fichier->getPathname(), \strlen($racine)) => (int) $fichier->getSize();
        }
    }

    /** Chemin absolu d'un fichier de var/uploads, ou null s'il sort du dossier. */
    private function absolu(string $relatif): ?string
    {
        $racine = realpath($this->dossier);
        $absolu = realpath($this->dossier.'/'.$relatif);
        if (false === $racine || false === $absolu || !str_starts_with($absolu, $racine.'/') || !is_file($absolu)) {
            return null;
        }

        return $absolu;
    }
}
