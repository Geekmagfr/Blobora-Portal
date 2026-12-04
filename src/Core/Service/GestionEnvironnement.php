<?php

declare(strict_types=1);

namespace Blobora\Core\Service;

use Blobora\Core\Domain\Environnement\EnvironnementPortail;
use Blobora\Core\Domain\Securite\Utilisateur;
use Blobora\Core\Infrastructure\Persistence\Connexion;
use Blobora\Core\Infrastructure\Persistence\JournalWriter;
use Blobora\Core\Install\FichierConfiguration;
use Blobora\Core\Kernel\GardeEnvironnement;
use Blobora\Core\Kernel\Kernel;

/**
 * Environnement du portail (docs/specifications/environnements.md, ADR 0043) :
 * déclaration dans var/config.php, suivi des changements, envois retenus hors production.
 */
final class GestionEnvironnement
{
    public const TYPE = 'environnement';

    /** Dernier environnement constaté par le noyau (journal « environnement_change »). */
    private const DERNIER = 'environnement.dernier';

    public function __construct(
        private readonly Kernel $kernel,
        private readonly GardeEnvironnement $garde,
        private readonly Connexion $connexion,
        private readonly JournalWriter $journal,
    ) {
    }

    private function dossierVar(): string
    {
        return $this->kernel->racine().'/var';
    }

    /**
     * Faut-il demander l'environnement (écran Mettre à jour, « À faire », Maintenance) ?
     * Vrai pour un portail réel dont la configuration ne dit rien.
     */
    public function aDeclarer(): bool
    {
        return !$this->garde->declare();
    }

    /** Le portail peut-il écrire la déclaration lui-même ? Sinon, la ligne est donnée à copier. */
    public function modifiable(): bool
    {
        return FichierConfiguration::modifiable($this->dossierVar());
    }

    /**
     * Écrit la clé `environnement` dans var/config.php et le journalise. L'environnement
     * déclaré s'applique à la requête suivante (la configuration est lue au démarrage).
     *
     * @param string $origine « mise_a_jour » ou « console »
     *
     * @throws \RuntimeException écriture impossible : rien n'a changé
     */
    public function declarer(EnvironnementPortail $environnement, ?string $courrielControle, ?Utilisateur $auteur, string $origine, bool $forcer = false): void
    {
        FichierConfiguration::declarerEnvironnement($this->dossierVar(), $environnement, $courrielControle, $forcer);
        $this->connexion->transaction(function () use ($environnement, $courrielControle, $auteur, $origine): void {
            $this->journal->ecrire($auteur, self::TYPE, 'environnement_declare', [
                'entite_code' => $environnement->value,
                'nouvelle' => $environnement->value,
                'contexte' => ['origine' => $origine, 'adresse_controle' => null !== $courrielControle && '' !== $courrielControle],
            ]);
            $this->memoriser($environnement);
        });
    }

    /**
     * Après la réponse : journalise un environnement différent du dernier connu de la base
     * (base restaurée d'une autre installation, configuration modifiée à la main).
     */
    public function constater(): void
    {
        if (!$this->garde->declare()) {
            return;
        }
        $requete = $this->connexion->pdo()->prepare('SELECT valeur FROM parametres WHERE cle = :cle');
        $requete->execute(['cle' => self::DERNIER]);
        $lu = $requete->fetchColumn();
        $dernier = \is_string($lu) ? json_decode($lu, true) : null;
        $actuel = $this->garde->environnement();
        if ($dernier === $actuel->value) {
            return;
        }
        $this->connexion->transaction(function () use ($dernier, $actuel): void {
            if (\is_string($dernier)) {
                $this->journal->ecrire(null, self::TYPE, 'environnement_change', [
                    'entite_code' => $actuel->value,
                    'ancienne' => $dernier,
                    'nouvelle' => $actuel->value,
                ]);
            }
            $this->memoriser($actuel);
        });
    }

    private function memoriser(EnvironnementPortail $environnement): void
    {
        $this->connexion->pdo()->prepare(
            'INSERT INTO parametres (cle, valeur) VALUES (:cle, :valeur) ON DUPLICATE KEY UPDATE valeur = VALUES(valeur)',
        )->execute(['cle' => self::DERNIER, 'valeur' => json_encode($environnement->value, JSON_THROW_ON_ERROR)]);
    }

    /**
     * Envois retenus hors production (environnements.md §6) : courriels sans adresse de contrôle
     * et événements vers Talk, Paheko… ; jamais envoyés depuis cet environnement.
     *
     * @return array{courriels: int, evenements: int, liste: list<array{type: string, origine: string, cree_le: \DateTimeImmutable}>}
     */
    public function retenus(int $limite = 20): array
    {
        $pdo = $this->connexion->pdo();
        $courriels = (int) $pdo->query("SELECT COUNT(*) FROM courriels_sortants WHERE statut = 'retenu'")->fetchColumn();
        $evenements = (int) $pdo->query("SELECT COUNT(*) FROM evenements_sortants WHERE statut = 'retenu'")->fetchColumn();
        $lignes = $pdo->query(
            "(SELECT 'courriel' AS type, origine, cree_le FROM courriels_sortants WHERE statut = 'retenu') "
            ."UNION ALL (SELECT 'evenement' AS type, CONCAT(evenement, ' → ', destination) AS origine, cree_le FROM evenements_sortants WHERE statut = 'retenu') "
            .'ORDER BY cree_le DESC LIMIT '.max(1, $limite),
        )->fetchAll();
        $utc = new \DateTimeZone('UTC');

        return [
            'courriels' => $courriels,
            'evenements' => $evenements,
            'liste' => array_map(static fn (array $l): array => [
                'type' => (string) $l['type'],
                'origine' => (string) $l['origine'],
                'cree_le' => new \DateTimeImmutable((string) $l['cree_le'], $utc),
            ], $lignes),
        ];
    }

    /** Abandonne tous les envois retenus ; ils ne partiront jamais. */
    public function abandonnerRetenus(Utilisateur $auteur): int
    {
        return $this->connexion->transaction(function () use ($auteur): int {
            $pdo = $this->connexion->pdo();
            $nombre = (int) $pdo->exec("UPDATE courriels_sortants SET statut = 'abandonne', derniere_erreur = 'retenu puis abandonné (environnement hors production)' WHERE statut = 'retenu'");
            $nombre += (int) $pdo->exec("UPDATE evenements_sortants SET statut = 'abandonne', derniere_erreur = 'retenu puis abandonné (environnement hors production)' WHERE statut = 'retenu'");
            if ($nombre > 0) {
                $this->journal->ecrire($auteur, self::TYPE, 'envois_retenus_abandonnes', [
                    'entite_code' => $this->garde->environnement()->value,
                    'contexte' => ['nombre' => $nombre],
                ]);
            }

            return $nombre;
        });
    }
}
