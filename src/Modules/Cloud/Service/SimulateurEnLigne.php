<?php

declare(strict_types=1);

namespace Blobora\Modules\Cloud\Service;

use Blobora\Core\Infrastructure\Persistence\Connexion;

/** Persistance isolée du simulateur CLD-04 ; aucune valeur n'est transmise au Data Hub. */
final class SimulateurEnLigne
{
    public function __construct(private readonly Connexion $connexion)
    {
    }

    /** @return array<string, mixed> */
    public function creer(int $proprietaireId): array
    {
        $pdo = $this->connexion->pdo();
        $pdo->exec('DELETE FROM cloud_simulator_sessions WHERE expires_at < DATE_SUB(UTC_TIMESTAMP(), INTERVAL 1 DAY)');
        $id = 'sim_'.bin2hex(random_bytes(16));
        $etat = ['origin' => 'SIMULATED', 'speedKph' => 0, 'rpm' => 800, 'fuelPercent' => 65];
        $requete = $pdo->prepare(
            'INSERT INTO cloud_simulator_sessions (session_id, owner_id, revision, state_json, created_at, last_activity_at, expires_at) '
            .'VALUES (:id, :owner, 0, :state, UTC_TIMESTAMP(), UTC_TIMESTAMP(), DATE_ADD(UTC_TIMESTAMP(), INTERVAL 15 MINUTE))',
        );
        $requete->execute(['id' => $id, 'owner' => $proprietaireId, 'state' => json_encode($etat, JSON_THROW_ON_ERROR)]);
        $lecture = $pdo->prepare('SELECT expires_at FROM cloud_simulator_sessions WHERE session_id = :id');
        $lecture->execute(['id' => $id]);

        return $this->instantane($id, 0, $etat, new \DateTimeImmutable((string) $lecture->fetchColumn(), new \DateTimeZone('UTC')));
    }

    /** @return array<string, mixed>|null */
    public function lire(int $proprietaireId, string $id): ?array
    {
        if (1 !== preg_match('/^sim_[A-Za-z0-9_-]{20,64}$/', $id)) {
            return null;
        }
        $pdo = $this->connexion->pdo();
        $requete = $pdo->prepare(
            'SELECT session_id, revision, state_json, expires_at FROM cloud_simulator_sessions '
            .'WHERE session_id = :id AND owner_id = :owner AND expires_at > UTC_TIMESTAMP()',
        );
        $requete->execute(['id' => $id, 'owner' => $proprietaireId]);
        $ligne = $requete->fetch();
        if (!\is_array($ligne)) {
            return null;
        }
        $pdo->prepare(
            'UPDATE cloud_simulator_sessions SET last_activity_at = UTC_TIMESTAMP(), '
            .'expires_at = LEAST(DATE_ADD(created_at, INTERVAL 4 HOUR), DATE_ADD(UTC_TIMESTAMP(), INTERVAL 15 MINUTE)) '
            .'WHERE session_id = :id AND last_activity_at < DATE_SUB(UTC_TIMESTAMP(), INTERVAL 1 MINUTE)',
        )->execute(['id' => $id]);
        $expirationLecture = $pdo->prepare('SELECT expires_at FROM cloud_simulator_sessions WHERE session_id = :id');
        $expirationLecture->execute(['id' => $id]);
        $etat = json_decode((string) $ligne['state_json'], true, 16, JSON_THROW_ON_ERROR);
        if (!\is_array($etat)) {
            return null;
        }
        /** @var array<string, mixed> $etat */

        return $this->instantane($id, (int) $ligne['revision'], $etat, new \DateTimeImmutable((string) $expirationLecture->fetchColumn(), new \DateTimeZone('UTC')));
    }

    /** @param array{commandId: string, baseRevision: int, type: string, value?: int|float, drive?: array{speedKph: int|float, rpm: int|float|null, gear: string|int, gearMode: string, driveStatus?: string}} $commande
     * @return array{status: int, body: array<string, mixed>}
     */
    public function executer(int $proprietaireId, string $id, array $commande): array
    {
        $pdo = $this->connexion->pdo();
        $pdo->beginTransaction();
        try {
            $requete = $pdo->prepare(
                'SELECT revision, state_json FROM cloud_simulator_sessions '
                .'WHERE session_id = :id AND owner_id = :owner AND expires_at > UTC_TIMESTAMP() FOR UPDATE',
            );
            $requete->execute(['id' => $id, 'owner' => $proprietaireId]);
            $ligne = $requete->fetch();
            if (!\is_array($ligne)) {
                $pdo->commit();

                return ['status' => 404, 'body' => $this->erreur('ACCESS_DENIED')];
            }
            $precedent = $pdo->prepare('SELECT result_json FROM cloud_simulator_commands WHERE session_id = :id AND command_id = :command');
            $precedent->execute(['id' => $id, 'command' => $commande['commandId']]);
            $resultatPrecedent = $precedent->fetchColumn();
            if (\is_string($resultatPrecedent)) {
                $pdo->commit();

                /** @var array<string, mixed> $body */
                $body = json_decode($resultatPrecedent, true, 16, JSON_THROW_ON_ERROR);

                return ['status' => 200, 'body' => $body];
            }
            $limite = $pdo->prepare(
                'SELECT COUNT(*) FROM cloud_simulator_commands WHERE session_id = :id AND created_at > DATE_SUB(UTC_TIMESTAMP(), INTERVAL 1 SECOND)',
            );
            $limite->execute(['id' => $id]);
            if ((int) $limite->fetchColumn() >= 10) {
                $pdo->commit();

                return ['status' => 429, 'body' => $this->erreur('UNAVAILABLE')];
            }
            $revision = (int) $ligne['revision'];
            if ($revision !== $commande['baseRevision']) {
                $pdo->commit();

                return ['status' => 409, 'body' => $this->erreur('CONFLICT')];
            }
            $etat = json_decode((string) $ligne['state_json'], true, 16, JSON_THROW_ON_ERROR);
            if (!\is_array($etat)) {
                throw new \UnexpectedValueException('État synthétique illisible.');
            }
            /** @var array<string, mixed> $etat */
            if ('reset' === $commande['type']) {
                $etat = ['origin' => 'SIMULATED', 'speedKph' => 0, 'rpm' => 800, 'fuelPercent' => 65];
            } elseif ('setSpeed' === $commande['type'] && isset($commande['value'])) {
                $etat['speedKph'] = $commande['value'];
            } elseif ('setRpm' === $commande['type'] && isset($commande['value'])) {
                $etat['rpm'] = $commande['value'];
            } elseif ('setDrive' === $commande['type'] && isset($commande['drive'])) {
                // CLD-24 : état lié vitesse/régime/rapport, toujours synthétique.
                unset($etat['driveStatus']);
                $etat = [...$etat, ...$commande['drive']];
            } else {
                throw new \InvalidArgumentException('Commande synthétique non conforme.');
            }
            $nouvelleRevision = $revision + 1;
            $miseAJour = $pdo->prepare(
                'UPDATE cloud_simulator_sessions SET revision = :revision, state_json = :state, last_activity_at = UTC_TIMESTAMP(), '
                .'expires_at = LEAST(DATE_ADD(created_at, INTERVAL 4 HOUR), DATE_ADD(UTC_TIMESTAMP(), INTERVAL 15 MINUTE)) '
                .'WHERE session_id = :id',
            );
            $miseAJour->execute([
                'revision' => $nouvelleRevision,
                'state' => json_encode($etat, JSON_THROW_ON_ERROR),
                'id' => $id,
            ]);
            $lecture = $pdo->prepare('SELECT expires_at FROM cloud_simulator_sessions WHERE session_id = :id');
            $lecture->execute(['id' => $id]);
            $expiration = new \DateTimeImmutable((string) $lecture->fetchColumn(), new \DateTimeZone('UTC'));
            $body = $this->instantane($id, $nouvelleRevision, $etat, $expiration);
            $memoriser = $pdo->prepare(
                'INSERT INTO cloud_simulator_commands (session_id, command_id, result_json, created_at) '
                .'VALUES (:id, :command, :result, UTC_TIMESTAMP())',
            );
            $memoriser->execute([
                'id' => $id,
                'command' => $commande['commandId'],
                'result' => json_encode($body, JSON_THROW_ON_ERROR),
            ]);
            $pdo->commit();

            return ['status' => 200, 'body' => $body];
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /** @param array<string, mixed> $etat
     * @return array<string, mixed>
     */
    private function instantane(string $id, int $revision, array $etat, \DateTimeImmutable $expiration): array
    {
        return [
            'protocolVersion' => 1,
            'sessionId' => $id,
            'revision' => $revision,
            'expiresAt' => $expiration->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z'),
            'state' => $etat,
        ];
    }

    /** @return array{errorSchemaVersion: int, code: string} */
    private function erreur(string $code): array
    {
        return ['errorSchemaVersion' => 1, 'code' => $code];
    }
}
