<?php

declare(strict_types=1);

namespace Blobora\Core\Infrastructure\Persistence;

use Blobora\Core\Domain\Securite\Utilisateur;

/**
 * Historique des opérations de mise à jour (table `mises_a_jour`, DATABASE.md, ADR 0040).
 * Une ligne et sa ligne de journal par opération terminée, écrites ensemble ; l'opération en cours
 * vit dans var/mises-a-jour/<uuid>/etat.json.
 */
final class MisesAJourDepot
{
    public const TYPE_JOURNAL = 'mise_a_jour';

    public function __construct(
        private readonly Connexion $connexion,
        private readonly JournalWriter $journal,
        private readonly UtilisateurDepot $utilisateurs,
    ) {
    }

    public function disponible(): bool
    {
        return $this->connexion->tableExiste('mises_a_jour');
    }

    public function existe(string $uuid): bool
    {
        $requete = $this->connexion->pdo()->prepare('SELECT 1 FROM mises_a_jour WHERE uuid = ?');
        $requete->execute([$uuid]);

        return false !== $requete->fetchColumn();
    }

    /**
     * Enregistre une opération terminée (une seule fois par uuid).
     *
     * @param array<string, mixed> $etat contenu de etat.json, statut final
     */
    public function enregistrer(array $etat, ?string $sauvegarde): bool
    {
        $uuid = (string) ($etat['uuid'] ?? '');
        $statut = (string) ($etat['statut'] ?? '');
        if (!\in_array($statut, ['terminee', 'echouee', 'annulee', 'revenue'], true) || $this->existe($uuid)) {
            return false;
        }
        $lanceePar = \is_int($etat['lancee_par']['id'] ?? null) ? $etat['lancee_par']['id'] : null;
        $auteur = null === $lanceePar ? null : $this->utilisateurs->parId($lanceePar);
        $termine = self::date($etat['termine_le'] ?? null) ?? gmdate('Y-m-d H:i:s');
        $plan = \is_array($etat['plan'] ?? null) ? $etat['plan'] : [];

        return $this->connexion->transaction(function () use ($etat, $uuid, $statut, $auteur, $termine, $plan, $sauvegarde): bool {
            $this->connexion->pdo()->prepare(
                'INSERT INTO mises_a_jour (uuid, type, statut, plan, lancee_par, lancee_le, terminee_le, sauvegarde, retour_possible_jusqu_au, erreur) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            )->execute([
                $uuid,
                (string) ($etat['type'] ?? 'mise_a_jour'),
                $statut,
                json_encode($plan, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                $auteur?->id,
                self::date($etat['lancee_le'] ?? null) ?? $termine,
                $termine,
                $sauvegarde,
                // Un retour à la version précédente ne se défait pas : un seul niveau (mises-a-jour.md §9.2).
                'terminee' === $statut && null !== $sauvegarde && 'retour' !== ($etat['type'] ?? null) ? gmdate('Y-m-d H:i:s', strtotime($termine.' UTC') + 7 * 86400) : null,
                \is_string($etat['erreur'] ?? null) ? mb_substr($etat['erreur'], 0, 2000) : null,
            ]);
            $evenement = match (true) {
                'retour' === ($etat['type'] ?? null) => match ($statut) {
                    'terminee' => 'retour_version_precedente',
                    default => 'retour_version_precedente_echoue',
                },
                default => match ($statut) {
                    'terminee' => 'mise_a_jour_terminee',
                    'echouee' => 'mise_a_jour_echouee',
                    'annulee' => 'mise_a_jour_annulee',
                    default => 'mise_a_jour_revenue',
                },
            };
            // Une ligne par composant : « portail 1.19.0 → 1.20.0 », « stock (nouveau) → 1.10.0 »…
            foreach ($plan as $composant => $versions) {
                $this->journal->ecrire($auteur, self::TYPE_JOURNAL, $evenement, [
                    'entite_code' => $uuid,
                    'champ' => 'core' === $composant ? 'version' : 'version.'.$composant,
                    'ancienne' => \is_array($versions) ? ($versions['avant'] ?? null) : null,
                    'nouvelle' => \is_array($versions) ? ($versions['apres'] ?? null) : null,
                    'commentaire' => \is_string($etat['erreur'] ?? null) ? mb_substr($etat['erreur'], 0, 500) : null,
                ]);
            }

            return true;
        });
    }

    /**
     * Dernières opérations, de la plus récente à la plus ancienne.
     *
     * @return list<array<string, mixed>>
     */
    public function dernieres(int $nombre = 5): array
    {
        if (!$this->disponible()) {
            return [];
        }

        return $this->connexion->pdo()->query('SELECT id, uuid, type, statut, plan, lancee_le, terminee_le, sauvegarde, retour_possible_jusqu_au, erreur FROM mises_a_jour ORDER BY terminee_le DESC, id DESC LIMIT '.max(1, $nombre))->fetchAll(\PDO::FETCH_ASSOC);
    }

    /** @return array<string, mixed>|null */
    public function parUuid(string $uuid): ?array
    {
        if (!$this->disponible()) {
            return null;
        }
        $requete = $this->connexion->pdo()->prepare('SELECT id, uuid, type, statut, plan, lancee_le, terminee_le, sauvegarde, retour_possible_jusqu_au, erreur FROM mises_a_jour WHERE uuid = ?');
        $requete->execute([$uuid]);
        $ligne = $requete->fetch(\PDO::FETCH_ASSOC);

        return false === $ligne ? null : $ligne;
    }

    /**
     * Après un retour à la version précédente (mises-a-jour.md §9.2) : l'opération défaite passe en
     * « revenue », sans sauvegarde ni nouveau retour possible. Dans la transaction de l'appelant.
     */
    public function marquerRevenue(string $uuid): void
    {
        $this->connexion->pdo()->prepare("UPDATE mises_a_jour SET statut = 'revenue', sauvegarde = NULL, retour_possible_jusqu_au = NULL WHERE uuid = ?")->execute([$uuid]);
    }

    /**
     * Sauvegarde de mise à jour supprimée (à la main, ou par l'entretien quotidien sans auteur) : plus de
     * retour possible pour cette opération. Journalisé quand un administrateur l'a demandé.
     */
    public function sauvegardeSupprimee(string $uuid, ?Utilisateur $auteur, bool $journaliser): void
    {
        if (!$this->disponible()) {
            return;
        }
        $this->connexion->transaction(function () use ($uuid, $auteur, $journaliser): void {
            $this->connexion->pdo()->prepare('UPDATE mises_a_jour SET sauvegarde = NULL, retour_possible_jusqu_au = NULL WHERE uuid = ?')->execute([$uuid]);
            if ($journaliser) {
                $this->journal->ecrire($auteur, self::TYPE_JOURNAL, 'sauvegarde_supprimee', ['entite_code' => $uuid]);
            }
        });
    }

    /** Base d'une sauvegarde de mise à jour téléchargée (mises-a-jour.md §9.1, §14). */
    public function sauvegardeTelechargee(string $uuid, Utilisateur $auteur): void
    {
        $this->connexion->transaction(function () use ($uuid, $auteur): void {
            $this->journal->ecrire($auteur, self::TYPE_JOURNAL, 'sauvegarde_telechargee', ['entite_code' => $uuid]);
        });
    }

    private static function date(mixed $iso): ?string
    {
        if (!\is_string($iso)) {
            return null;
        }
        $date = date_create_immutable($iso);

        return false === $date ? null : $date->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }
}
