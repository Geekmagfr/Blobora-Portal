<?php

declare(strict_types=1);

namespace PortailAsso\Core\Taches;

use PortailAsso\Core\Infrastructure\Persistence\Connexion;
use Psr\Log\LoggerInterface;

/**
 * Exécute les tâches dues (ACCEPTANCE_TESTS 4.10). Déclencheurs : cron du serveur
 * (bin/console taches), adresse /cron/{jeton}, ou connexion d'un gestionnaire
 * quand rien n'a tourné depuis 24 h. Un verrou MySQL (GET_LOCK) empêche deux
 * exécutions simultanées ; chaque exécution est tracée dans taches_executions.
 */
final class Planificateur
{
    public const VERROU = 'portail_asso_taches';

    public const DELAI_PARESSEUX = 86400;

    /** @param list<TacheInterface> $taches */
    public function __construct(
        private readonly Connexion $connexion,
        private readonly array $taches,
        private readonly LoggerInterface $logger,
    ) {
    }

    /** @return list<TacheInterface> */
    public function taches(): array
    {
        return $this->taches;
    }

    /**
     * @return list<array{nom: string, statut: 'faite'|'pas_due'|'erreur', rapport: string}>|null null si une autre exécution est en cours
     */
    public function executer(string $declencheur, bool $forcer = false): ?array
    {
        $pdo = $this->connexion->pdo();
        $verrou = $pdo->prepare('SELECT GET_LOCK(:nom, 0)');
        $verrou->execute(['nom' => self::VERROU]);
        if (1 !== (int) $verrou->fetchColumn()) {
            $this->logger->notice('Tâches planifiées déjà en cours d\'exécution ({declencheur}) : ignoré.', ['declencheur' => $declencheur]);

            return null;
        }
        try {
            $resultats = [];
            foreach ($this->taches as $tache) {
                if (!$forcer && !$this->estDue($tache)) {
                    $resultats[] = ['nom' => $tache->nom(), 'statut' => 'pas_due', 'rapport' => ''];
                    continue;
                }
                $resultats[] = $this->lancer($tache, $declencheur);
            }

            return $resultats;
        } finally {
            $pdo->prepare('SELECT RELEASE_LOCK(:nom)')->execute(['nom' => self::VERROU]);
        }
    }

    public function estDue(TacheInterface $tache): bool
    {
        $requete = $this->connexion->pdo()->prepare(
            "SELECT COUNT(*) FROM taches_executions WHERE nom = :nom AND resultat = 'ok' AND debut_le > UTC_TIMESTAMP() - INTERVAL :secondes SECOND",
        );
        $requete->execute(['nom' => $tache->nom(), 'secondes' => max(60, $tache->intervalle() - 300)]);

        return 0 === (int) $requete->fetchColumn();
    }

    /** Mode « paresseux » : vrai si aucune exécution n'a eu lieu depuis 24 h. */
    public function enRetard(): bool
    {
        $requete = $this->connexion->pdo()->prepare('SELECT COUNT(*) FROM taches_executions WHERE debut_le > UTC_TIMESTAMP() - INTERVAL :secondes SECOND');
        $requete->execute(['secondes' => self::DELAI_PARESSEUX]);

        return 0 === (int) $requete->fetchColumn();
    }

    /** @return list<array{nom: string, declencheur: string, debut_le: string, fin_le: ?string, resultat: ?string, rapport: ?string}> */
    public function dernieresExecutions(int $limite = 20): array
    {
        $lignes = $this->connexion->pdo()->query('SELECT nom, declencheur, debut_le, fin_le, resultat, rapport FROM taches_executions ORDER BY id DESC LIMIT '.max(1, min(200, $limite)))->fetchAll();

        /** @var list<array{nom: string, declencheur: string, debut_le: string, fin_le: ?string, resultat: ?string, rapport: ?string}> */
        return array_values(array_filter($lignes, 'is_array'));
    }

    /** @return array{nom: string, statut: 'faite'|'erreur', rapport: string} */
    private function lancer(TacheInterface $tache, string $declencheur): array
    {
        $pdo = $this->connexion->pdo();
        $pdo->prepare('INSERT INTO taches_executions (nom, declencheur, debut_le) VALUES (:nom, :declencheur, UTC_TIMESTAMP())')
            ->execute(['nom' => $tache->nom(), 'declencheur' => mb_substr($declencheur, 0, 20)]);
        $id = (int) $pdo->lastInsertId();
        try {
            $rapport = $tache->executer();
            $statut = 'faite';
        } catch (\Throwable $e) {
            $rapport = 'Erreur : '.$e->getMessage();
            $statut = 'erreur';
            $this->logger->error('Tâche {nom} en échec : {message}', ['nom' => $tache->nom(), 'message' => $e->getMessage(), 'exception' => $e]);
        }
        $pdo->prepare('UPDATE taches_executions SET fin_le = UTC_TIMESTAMP(), resultat = :resultat, rapport = :rapport WHERE id = :id')
            ->execute(['resultat' => 'faite' === $statut ? 'ok' : 'erreur', 'rapport' => mb_substr($rapport, 0, 2000), 'id' => $id]);
        $this->logger->info('Tâche {nom} ({declencheur}) : {rapport}', ['nom' => $tache->nom(), 'declencheur' => $declencheur, 'rapport' => $rapport]);

        return ['nom' => $tache->nom(), 'statut' => $statut, 'rapport' => $rapport];
    }
}
