<?php

declare(strict_types=1);

namespace PortailAsso\Core\Infrastructure\Persistence;

use PortailAsso\Core\Domain\Securite\Session;

/**
 * Sessions persistantes. Le jeton du cookie n'est jamais stocké : seulement son
 * empreinte SHA-256 (une fuite de la base ne permet pas d'usurper une session).
 */
final class SessionDepot
{
    public function __construct(private readonly Connexion $connexion)
    {
    }

    /** @return array{0: string, 1: Session} jeton à mettre dans le cookie, session créée */
    public function creer(int $utilisateurId, ?string $agent): array
    {
        $jeton = bin2hex(random_bytes(32));
        $csrf = bin2hex(random_bytes(32));
        $requete = $this->connexion->pdo()->prepare(
            'INSERT INTO sessions (jeton_hash, utilisateur_id, jeton_csrf, agent, cree_le, derniere_activite_le) '
            .'VALUES (:hash, :utilisateur, :csrf, :agent, UTC_TIMESTAMP(), UTC_TIMESTAMP())',
        );
        $requete->execute([
            'hash' => hash('sha256', $jeton),
            'utilisateur' => $utilisateurId,
            'csrf' => $csrf,
            'agent' => null === $agent ? null : mb_substr($agent, 0, 255),
        ]);
        $id = (int) $this->connexion->pdo()->lastInsertId();

        return [$jeton, new Session($id, $utilisateurId, $csrf, [], new \DateTimeImmutable('now', new \DateTimeZone('UTC')))];
    }

    public function parJeton(string $jeton): ?Session
    {
        if (1 !== preg_match('/^[a-f0-9]{64}$/', $jeton)) {
            return null;
        }
        $requete = $this->connexion->pdo()->prepare(
            'SELECT id, utilisateur_id, jeton_csrf, donnees, derniere_activite_le FROM sessions WHERE jeton_hash = :hash AND revoquee_le IS NULL',
        );
        $requete->execute(['hash' => hash('sha256', $jeton)]);
        $ligne = $requete->fetch();
        if (!\is_array($ligne)) {
            return null;
        }
        $donnees = \is_string($ligne['donnees']) ? json_decode($ligne['donnees'], true) : [];

        return new Session(
            (int) $ligne['id'],
            (int) $ligne['utilisateur_id'],
            (string) $ligne['jeton_csrf'],
            \is_array($donnees) ? $donnees : [],
            new \DateTimeImmutable((string) $ligne['derniere_activite_le'], new \DateTimeZone('UTC')),
        );
    }

    public function toucher(int $id): void
    {
        $this->connexion->pdo()->prepare('UPDATE sessions SET derniere_activite_le = UTC_TIMESTAMP() WHERE id = :id')->execute(['id' => $id]);
    }

    /** @param array<string, mixed> $donnees */
    public function enregistrerDonnees(int $id, array $donnees): void
    {
        $this->connexion->pdo()->prepare('UPDATE sessions SET donnees = :donnees WHERE id = :id')->execute([
            'donnees' => [] === $donnees ? null : json_encode($donnees, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            'id' => $id,
        ]);
    }

    public function revoquer(int $id): void
    {
        $this->connexion->pdo()->prepare('UPDATE sessions SET revoquee_le = UTC_TIMESTAMP() WHERE id = :id AND revoquee_le IS NULL')->execute(['id' => $id]);
    }

    /** @return int nombre de sessions fermées */
    public function revoquerPourUtilisateur(int $utilisateurId, ?int $saufSessionId = null): int
    {
        $requete = $this->connexion->pdo()->prepare(
            'UPDATE sessions SET revoquee_le = UTC_TIMESTAMP() WHERE utilisateur_id = :utilisateur AND revoquee_le IS NULL AND id <> :sauf',
        );
        $requete->execute(['utilisateur' => $utilisateurId, 'sauf' => $saufSessionId ?? 0]);

        return $requete->rowCount();
    }

    public function nombreOuvertes(int $utilisateurId): int
    {
        $requete = $this->connexion->pdo()->prepare('SELECT COUNT(*) FROM sessions WHERE utilisateur_id = :utilisateur AND revoquee_le IS NULL');
        $requete->execute(['utilisateur' => $utilisateurId]);

        return (int) $requete->fetchColumn();
    }
}
