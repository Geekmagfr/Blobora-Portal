<?php

declare(strict_types=1);

namespace Blobora\Core\Service;

use Blobora\Core\Domain\Environnement\Effet;
use Blobora\Core\Domain\Evenements\DestinationInterface;
use Blobora\Core\Domain\Evenements\EvenementDiffuse;
use Blobora\Core\Infrastructure\Persistence\Connexion;
use Blobora\Core\Kernel\Container;
use Blobora\Core\Kernel\GardeEnvironnement;
use Blobora\Core\Kernel\Module\ModuleRegistry;
use Blobora\Core\Kernel\Traducteur;
use Blobora\Core\Service\Identite\Emetteur;
use Psr\Log\LoggerInterface;

/**
 * Événements diffusés par une boîte d'envoi (SPECIFICATION.md §17.3, ADR 0024).
 *
 * - `emettre()` écrit une ligne par destination abonnée, **dans la transaction
 *   de l'écriture métier** : rien ne part si elle est annulée ;
 * - le noyau tente l'envoi juste après la réponse (`Kernel::terminer()`), puis
 *   la tâche planifiée réessaie avec un intervalle croissant pendant 24 h ;
 * - rien n'est émis pour une donnée de démonstration ; purge après 30 jours.
 */
final class EvenementsDiffuses
{
    public const DUREE_ESSAIS_HEURES = 24;

    public const PURGE_JOURS = 30;

    private bool $aEnvoyer = false;

    /** @var array<string, DestinationInterface>|null */
    private ?array $destinations = null;

    public function __construct(
        private readonly Connexion $connexion,
        private readonly ModuleRegistry $modules,
        private readonly Container $conteneur,
        private readonly Traducteur $traducteur,
        private readonly Emetteur $emetteur,
        private readonly LoggerInterface $logger,
        private readonly GardeEnvironnement $garde,
    ) {
    }

    /**
     * @param array{code?: string, designation?: string, lien?: string} $donnees jamais de donnée personnelle
     *
     * @return int lignes créées dans la boîte d'envoi
     */
    public function emettre(string $evenement, array $donnees, bool $demo = false): int
    {
        if (!isset($this->modules->evenements()[$evenement])) {
            throw new \LogicException('Événement non déclaré par un module actif : '.$evenement);
        }
        if ($demo) {
            return 0;
        }
        $insertion = $this->connexion->pdo()->prepare(
            'INSERT INTO evenements_sortants (evenement, destination, cible, donnees, statut, prochain_essai, cree_le) '
            .'VALUES (:evenement, :destination, :cible, :donnees, \'attente\', UTC_TIMESTAMP(), UTC_TIMESTAMP())',
        );
        $lignes = 0;
        foreach ($this->destinations() as $destination) {
            foreach (array_unique($destination->cibles($evenement)) as $cible) {
                $insertion->execute([
                    'evenement' => $evenement,
                    'destination' => $destination->id(),
                    'cible' => $cible,
                    'donnees' => json_encode($donnees, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
                ]);
                ++$lignes;
            }
        }
        $this->aEnvoyer = $this->aEnvoyer || $lignes > 0;

        return $lignes;
    }

    /** Des lignes ont été émises pendant cette requête (envoi après la réponse). */
    public function aEnvoyer(): bool
    {
        return $this->aEnvoyer;
    }

    /** @return array{envoyes: int, echecs: int, abandons: int, retenus: int} */
    public function envoyerEnAttente(int $limite = 20): array
    {
        $this->aEnvoyer = false;
        $bilan = ['envoyes' => 0, 'echecs' => 0, 'abandons' => 0, 'retenus' => 0];
        // Hors production (ADR 0043) : rien ne part vers Talk, Paheko… ; toutes les lignes en attente
        // (y compris celles d'une base restaurée de la production) sont retenues, jamais envoyées d'ici.
        if (!$this->garde->autorise(Effet::ServiceExterne)) {
            $retenus = $this->connexion->pdo()->prepare("UPDATE evenements_sortants SET statut = 'retenu', derniere_erreur = :raison WHERE statut = 'attente'");
            $retenus->execute(['raison' => 'retenu : environnement '.$this->garde->environnement()->value]);
            $bilan['retenus'] = $retenus->rowCount();
            if ($bilan['retenus'] > 0) {
                $this->logger->info('{nombre} événement(s) retenu(s) : environnement {environnement}.', ['nombre' => $bilan['retenus'], 'environnement' => $this->garde->environnement()->value]);
            }

            return $bilan;
        }
        $selection = $this->connexion->pdo()->prepare(
            "SELECT id, evenement, destination, cible, donnees, tentatives, cree_le < UTC_TIMESTAMP() - INTERVAL :heures HOUR AS perime FROM evenements_sortants WHERE statut = 'attente' AND prochain_essai <= UTC_TIMESTAMP() ORDER BY id LIMIT ".max(1, $limite),
        );
        $selection->execute(['heures' => self::DUREE_ESSAIS_HEURES]);
        foreach ($selection->fetchAll() as $ligne) {
            $id = (int) $ligne['id'];
            // Réservation : deux exécutions simultanées n'envoient pas deux fois.
            $reserve = $this->connexion->pdo()->prepare("UPDATE evenements_sortants SET prochain_essai = UTC_TIMESTAMP() + INTERVAL 5 MINUTE WHERE id = :id AND statut = 'attente' AND prochain_essai <= UTC_TIMESTAMP()");
            $reserve->execute(['id' => $id]);
            if (1 !== $reserve->rowCount()) {
                continue;
            }
            $donnees = json_decode((string) $ligne['donnees'], true);
            $evenement = new EvenementDiffuse($id, (string) $ligne['evenement'], \is_array($donnees) ? $donnees : [], (int) $ligne['tentatives']);
            $destination = $this->destinations()[(string) $ligne['destination']] ?? null;
            $erreur = null === $destination ? 'destination absente (module désactivé ?)' : $this->envoyerUn($destination, $evenement, (string) $ligne['cible']);
            if (null === $erreur) {
                $this->connexion->pdo()->prepare("UPDATE evenements_sortants SET statut = 'envoye', tentatives = tentatives + 1, envoye_le = UTC_TIMESTAMP(), derniere_erreur = NULL WHERE id = :id")->execute(['id' => $id]);
                ++$bilan['envoyes'];
                continue;
            }
            $abandon = null === $destination || 1 === (int) $ligne['perime'];
            $attente = min(21600, 60 * (2 ** min(10, (int) $ligne['tentatives'])));
            $this->connexion->pdo()->prepare(
                'UPDATE evenements_sortants SET tentatives = tentatives + 1, derniere_erreur = :erreur, statut = :statut, prochain_essai = UTC_TIMESTAMP() + INTERVAL :attente SECOND WHERE id = :id',
            )->execute(['id' => $id, 'erreur' => mb_substr($erreur, 0, 255), 'statut' => $abandon ? 'abandonne' : 'attente', 'attente' => $attente]);
            ++$bilan[$abandon ? 'abandons' : 'echecs'];
            $this->logger->warning('Événement {evenement} vers {destination} : {erreur}{abandon}', ['evenement' => $evenement->evenement, 'destination' => $ligne['destination'], 'erreur' => $erreur, 'abandon' => $abandon ? ' — abandonné' : '']);
        }

        return $bilan;
    }

    /** Remet un envoi abandonné ou en échec dans la file. */
    public function renvoyer(int $id): bool
    {
        $requete = $this->connexion->pdo()->prepare("UPDATE evenements_sortants SET statut = 'attente', tentatives = 0, prochain_essai = UTC_TIMESTAMP(), cree_le = UTC_TIMESTAMP(), derniere_erreur = NULL WHERE id = :id AND statut <> 'envoye'");
        $requete->execute(['id' => $id]);
        $this->aEnvoyer = $this->aEnvoyer || 1 === $requete->rowCount();

        return 1 === $requete->rowCount();
    }

    /**
     * Derniers envois vers une destination (écran de réglages du module).
     *
     * Dates en UTC (DateTimeImmutable) : Twig les affiche dans le fuseau du portail.
     *
     * @return list<array{id: int, evenement: string, cible: string, code: string, statut: string, tentatives: int, derniere_erreur: ?string, cree_le: \DateTimeImmutable, envoye_le: ?\DateTimeImmutable}>
     */
    public function recents(string $destination, int $limite = 20): array
    {
        $requete = $this->connexion->pdo()->prepare('SELECT id, evenement, cible, donnees, statut, tentatives, derniere_erreur, cree_le, envoye_le FROM evenements_sortants WHERE destination = :destination ORDER BY id DESC LIMIT '.max(1, $limite));
        $requete->execute(['destination' => $destination]);
        $utc = new \DateTimeZone('UTC');
        $lignes = [];
        foreach ($requete->fetchAll() as $l) {
            $donnees = json_decode((string) $l['donnees'], true);
            $lignes[] = [
                'id' => (int) $l['id'],
                'evenement' => (string) $l['evenement'],
                'cible' => (string) $l['cible'],
                'code' => \is_array($donnees) && \is_string($donnees['code'] ?? null) ? $donnees['code'] : '',
                'statut' => (string) $l['statut'],
                'tentatives' => (int) $l['tentatives'],
                'derniere_erreur' => null !== $l['derniere_erreur'] ? (string) $l['derniere_erreur'] : null,
                'cree_le' => new \DateTimeImmutable((string) $l['cree_le'], $utc),
                'envoye_le' => null !== $l['envoye_le'] ? new \DateTimeImmutable((string) $l['envoye_le'], $utc) : null,
            ];
        }

        return $lignes;
    }

    /** @return int lignes supprimées (envoyées ou abandonnées depuis plus de 30 jours) */
    public function purger(): int
    {
        return (int) $this->connexion->pdo()->exec("DELETE FROM evenements_sortants WHERE statut <> 'attente' AND cree_le < UTC_TIMESTAMP() - INTERVAL ".self::PURGE_JOURS.' DAY');
    }

    /** Texte du message, dans la langue du portail, avec un lien absolu vers la fiche. */
    public function message(EvenementDiffuse $evenement): string
    {
        $declaration = $this->modules->evenements()[$evenement->evenement] ?? null;
        $lien = (string) ($evenement->donnees['lien'] ?? '');
        $parametres = [
            'code' => (string) ($evenement->donnees['code'] ?? ''),
            'designation' => (string) ($evenement->donnees['designation'] ?? ''),
            'lien' => str_starts_with($lien, '/') ? $this->emetteur->adresse().$lien : $lien,
        ];

        return null === $declaration ? $evenement->evenement : $this->traducteur->t($declaration['message'], $parametres);
    }

    private function envoyerUn(DestinationInterface $destination, EvenementDiffuse $evenement, string $cible): ?string
    {
        try {
            return $destination->envoyer($evenement, $cible, $this->message($evenement));
        } catch (\Throwable $e) {
            return 'erreur : '.$e->getMessage();
        }
    }

    /** @return array<string, DestinationInterface> */
    private function destinations(): array
    {
        if (null === $this->destinations) {
            $this->destinations = [];
            foreach ($this->modules->destinations($this->conteneur) as $destination) {
                $this->destinations[$destination->id()] = $destination;
            }
        }

        return $this->destinations;
    }
}
