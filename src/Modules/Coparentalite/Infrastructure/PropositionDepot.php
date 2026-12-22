<?php

declare(strict_types=1);

namespace Blobora\Modules\Coparentalite\Infrastructure;

use Blobora\Core\Infrastructure\Persistence\Connexion;

/** Propositions versionnées, décisions append-only et exceptions acceptées. */
final class PropositionDepot
{
    public function __construct(private readonly Connexion $connexion)
    {
    }

    /** @return list<array<string, mixed>> */
    public function pourEnfant(int $enfantId, int $limite = 100): array
    {
        $requete = $this->connexion->pdo()->prepare('SELECT p.*, a.nom_affiche AS auteur_nom, d.nom_affiche AS destinataire_nom
            FROM coparentalite_propositions p
            JOIN utilisateurs a ON a.id = p.propose_par
            JOIN utilisateurs d ON d.id = p.destinataire_id
            WHERE p.enfant_id = :enfant ORDER BY p.cree_le DESC, p.id DESC LIMIT :limite');
        $requete->bindValue(':enfant', $enfantId, \PDO::PARAM_INT);
        $requete->bindValue(':limite', max(1, min(200, $limite)), \PDO::PARAM_INT);
        $requete->execute();

        return array_map(self::normaliser(...), $requete->fetchAll());
    }

    /** @return array<string, mixed>|null Verrouillée jusqu'à la fin de la transaction appelante. */
    public function verrouiller(int $propositionId): ?array
    {
        $requete = $this->connexion->pdo()->prepare('SELECT * FROM coparentalite_propositions WHERE id = :id FOR UPDATE');
        $requete->execute(['id' => $propositionId]);
        $ligne = $requete->fetch();

        return \is_array($ligne) ? self::normaliser($ligne) : null;
    }

    /** @param array<string, mixed> $valeurs */
    public function creer(array $valeurs): int
    {
        $requete = $this->connexion->pdo()->prepare('INSERT INTO coparentalite_propositions
            (enfant_id, proposition_parent_id, propose_par, destinataire_id, date_debut, date_fin, parent_garde, commentaire, version_planning, statut, is_demo)
            VALUES (:enfant, :parent, :auteur, :destinataire, :debut, :fin, :garde, :commentaire, :version, :statut, :demo)');
        $requete->execute(['enfant' => $valeurs['enfant_id'], 'parent' => $valeurs['proposition_parent_id'], 'auteur' => $valeurs['propose_par'],
            'destinataire' => $valeurs['destinataire_id'], 'debut' => $valeurs['date_debut'], 'fin' => $valeurs['date_fin'],
            'garde' => $valeurs['parent_garde'], 'commentaire' => $valeurs['commentaire'], 'version' => $valeurs['version_planning'],
            'statut' => $valeurs['statut'], 'demo' => $valeurs['is_demo'] ? 1 : 0]);

        return (int) $this->connexion->pdo()->lastInsertId();
    }

    public function changerStatut(int $id, string $ancien, string $nouveau): bool
    {
        $requete = $this->connexion->pdo()->prepare('UPDATE coparentalite_propositions SET statut = :nouveau, version = version + 1
            WHERE id = :id AND statut = :ancien');
        $requete->execute(['id' => $id, 'ancien' => $ancien, 'nouveau' => $nouveau]);

        return 1 === $requete->rowCount();
    }

    /** @param array<string, mixed> $details */
    public function decision(int $propositionId, int $acteurId, string $action, array $details, bool $demo): void
    {
        $requete = $this->connexion->pdo()->prepare('INSERT INTO coparentalite_decisions (proposition_id, acteur_id, action, details_json, is_demo)
            VALUES (:proposition, :acteur, :action, :details, :demo)');
        $requete->execute(['proposition' => $propositionId, 'acteur' => $acteurId, 'action' => $action,
            'details' => json_encode($details, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'demo' => $demo ? 1 : 0]);
    }

    /** @param list<string> $jours */
    public function remplacerExceptions(int $enfantId, array $jours, string $parent, int $propositionId, bool $demo): void
    {
        $requete = $this->connexion->pdo()->prepare('INSERT INTO coparentalite_exceptions (enfant_id, jour, parent_garde, proposition_id, is_demo)
            VALUES (:enfant, :jour, :parent, :proposition, :demo)
            ON DUPLICATE KEY UPDATE parent_garde = :parent_maj, proposition_id = :proposition_maj, version = version + 1');
        foreach ($jours as $jour) {
            $requete->execute(['enfant' => $enfantId, 'jour' => $jour, 'parent' => $parent, 'proposition' => $propositionId,
                'demo' => $demo ? 1 : 0, 'parent_maj' => $parent, 'proposition_maj' => $propositionId]);
        }
    }

    /** @return array<string, string> */
    public function exceptions(int $enfantId, \DateTimeImmutable $du, \DateTimeImmutable $au): array
    {
        $requete = $this->connexion->pdo()->prepare('SELECT jour, parent_garde FROM coparentalite_exceptions
            WHERE enfant_id = :enfant AND jour BETWEEN :du AND :au ORDER BY jour');
        $requete->execute(['enfant' => $enfantId, 'du' => $du->format('Y-m-d'), 'au' => $au->format('Y-m-d')]);
        $resultat = [];
        foreach ($requete->fetchAll() as $ligne) {
            $resultat[(string) $ligne['jour']] = (string) $ligne['parent_garde'];
        }

        return $resultat;
    }

    /**
     * @param array<string, mixed> $ligne
     *
     * @return array<string, mixed>
     */
    private static function normaliser(array $ligne): array
    {
        foreach (['id', 'enfant_id', 'propose_par', 'destinataire_id', 'version_planning', 'version'] as $champ) {
            $ligne[$champ] = (int) $ligne[$champ];
        }
        $ligne['proposition_parent_id'] = null === $ligne['proposition_parent_id'] ? null : (int) $ligne['proposition_parent_id'];
        $ligne['is_demo'] = (bool) $ligne['is_demo'];

        return $ligne;
    }
}
