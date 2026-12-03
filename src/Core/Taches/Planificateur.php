<?php

declare(strict_types=1);

namespace Blobora\Core\Taches;

use Blobora\Core\Infrastructure\Persistence\Connexion;
use Psr\Log\LoggerInterface;

/**
 * Exécute les tâches dues (ACCEPTANCE_TESTS 4.10). Déclencheurs : cron du serveur
 * (bin/console taches), adresse /cron/{jeton}, ou connexion d'un gestionnaire
 * quand rien n'a tourné depuis 24 h. Un verrou MySQL (GET_LOCK) empêche deux
 * exécutions simultanées ; chaque exécution est tracée dans taches_executions.
 */
final class Planificateur
{
    public const VERROU = 'blobora_taches';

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
                // Jamais de réseau pendant la connexion d'une personne : la tâche attend le cron.
                if ((!$forcer && !$this->estDue($tache)) || ('connexion' === $declencheur && $tache instanceof TacheReseauInterface)) {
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
            "SELECT COUNT(*) FROM taches_executions WHERE nom = :nom AND resultat IN ('ok', 'attention') AND debut_le > UTC_TIMESTAMP() - INTERVAL :secondes SECOND",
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

    /**
     * Dernière exécution de chaque tâche, dans l'ordre de déclaration (cartes de Maintenance).
     *
     * @return list<array{tache: TacheInterface, execution: ?array{nom: string, declencheur: string, debut_le: string, fin_le: ?string, resultat: ?string, rapport: ?string}}>
     */
    public function etatDesTaches(): array
    {
        $dernieres = [];
        $requete = $this->connexion->pdo()->query(
            'SELECT e.nom, e.declencheur, e.debut_le, e.fin_le, e.resultat, e.rapport FROM taches_executions e
             JOIN (SELECT nom, MAX(id) AS id FROM taches_executions GROUP BY nom) d ON d.id = e.id',
        );
        foreach ($requete->fetchAll() as $ligne) {
            if (\is_array($ligne)) {
                $dernieres[(string) $ligne['nom']] = $ligne;
            }
        }
        $etat = [];
        foreach ($this->taches as $tache) {
            /** @var array{nom: string, declencheur: string, debut_le: string, fin_le: ?string, resultat: ?string, rapport: ?string}|null $execution */
            $execution = $dernieres[$tache->nom()] ?? null;
            $etat[] = ['tache' => $tache, 'execution' => $execution];
        }

        return $etat;
    }

    /**
     * Résumé pour la page Paramètres : dernier passage et pire résultat des dernières exécutions.
     *
     * @return array{dernier: ?string, resultat: 'ok'|'attention'|'erreur'|'aucun'}
     */
    public function resume(): array
    {
        $dernier = null;
        $pire = 'aucun';
        $rang = ['aucun' => 0, 'ok' => 1, 'attention' => 2, 'erreur' => 3];
        foreach ($this->etatDesTaches() as $e) {
            if (null === $e['execution']) {
                continue;
            }
            $dernier = null === $dernier || $e['execution']['debut_le'] > $dernier ? $e['execution']['debut_le'] : $dernier;
            $resultat = $e['execution']['resultat'] ?? 'ok';
            $resultat = \in_array($resultat, ['ok', 'attention', 'erreur'], true) ? $resultat : 'ok';
            if ($rang[$resultat] > $rang[$pire]) {
                $pire = $resultat;
            }
        }

        return ['dernier' => $dernier, 'resultat' => $pire];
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
        $resultat = 'ok';
        try {
            $compteRendu = $tache->executer();
            $rapport = $compteRendu->texte;
            $resultat = $compteRendu->aRegarder ? 'attention' : 'ok';
            $statut = 'faite';
        } catch (\Throwable $e) {
            $rapport = 'La tâche a échoué : '.$e->getMessage();
            $statut = 'erreur';
            $resultat = 'erreur';
            $this->logger->error('Tâche {nom} en échec : {message}', ['nom' => $tache->nom(), 'message' => $e->getMessage(), 'exception' => $e]);
        }
        $pdo->prepare('UPDATE taches_executions SET fin_le = UTC_TIMESTAMP(), resultat = :resultat, rapport = :rapport WHERE id = :id')
            ->execute(['resultat' => $resultat, 'rapport' => mb_substr($rapport, 0, 2000), 'id' => $id]);
        $this->logger->info('Tâche {nom} ({declencheur}) : {rapport}', ['nom' => $tache->nom(), 'declencheur' => $declencheur, 'rapport' => $rapport]);

        return ['nom' => $tache->nom(), 'statut' => $statut, 'rapport' => $rapport];
    }
}
