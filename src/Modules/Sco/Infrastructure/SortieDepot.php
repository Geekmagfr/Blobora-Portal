<?php

declare(strict_types=1);

namespace Blobora\Modules\Sco\Infrastructure;

use Blobora\Core\Infrastructure\Persistence\Connexion;

/** Tables `sco_sorties` et `sco_sorties_accompagnement`. La visibilité (enfants visibles) est appliquée par le service. */
final class SortieDepot
{
    private const SELECT = 'SELECT s.*, i.enfant_id, i.code AS inscription_code FROM sco_sorties s JOIN sco_inscriptions i ON i.id = s.inscription_id';

    public function __construct(private readonly Connexion $connexion)
    {
    }

    /**
     * Sorties de ces enfants (inscriptions hors corbeille) entre deux dates incluses, dans l'ordre chronologique.
     *
     * @param list<int> $enfants
     *
     * @return list<array<string, mixed>>
     */
    public function desEnfants(array $enfants, string $du, string $au): array
    {
        if ([] === $enfants) {
            return [];
        }
        $requete = $this->connexion->pdo()->prepare(self::SELECT.' WHERE s.supprime_le IS NULL AND i.supprime_le IS NULL AND s.jour BETWEEN ? AND ?
            AND i.enfant_id IN ('.InscriptionDepot::marques($enfants).') ORDER BY s.jour, s.depart, s.id');
        $requete->execute([$du, $au, ...$enfants]);

        return $requete->fetchAll(\PDO::FETCH_ASSOC);
    }

    /**
     * @param list<int> $inscriptions
     *
     * @return list<array<string, mixed>> sorties de ces inscriptions sur la période, hors corbeille
     */
    public function desInscriptions(array $inscriptions, string $du, string $au): array
    {
        if ([] === $inscriptions) {
            return [];
        }
        $requete = $this->connexion->pdo()->prepare(self::SELECT.' WHERE s.supprime_le IS NULL AND s.jour BETWEEN ? AND ? AND s.inscription_id IN ('.InscriptionDepot::marques($inscriptions).') ORDER BY s.jour, s.depart, s.id');
        $requete->execute([$du, $au, ...$inscriptions]);

        return $requete->fetchAll(\PDO::FETCH_ASSOC);
    }

    /** @return array<string, mixed>|null hors corbeille, inscription hors corbeille */
    public function parCode(string $code): ?array
    {
        $requete = $this->connexion->pdo()->prepare(self::SELECT.' WHERE s.code = :code AND s.supprime_le IS NULL AND i.supprime_le IS NULL');
        $requete->execute(['code' => $code]);
        $ligne = $requete->fetch(\PDO::FETCH_ASSOC);

        return \is_array($ligne) ? $ligne : null;
    }

    /** @return array<string, mixed>|null corbeille comprise */
    public function parId(int $id): ?array
    {
        $requete = $this->connexion->pdo()->prepare(self::SELECT.' WHERE s.id = :id');
        $requete->execute(['id' => $id]);
        $ligne = $requete->fetch(\PDO::FETCH_ASSOC);

        return \is_array($ligne) ? $ligne : null;
    }

    /** @param array{titre: string, jour: string, depart: ?string, retour: ?string, lieu: ?string, lien: ?string, materiel: ?string, cout: ?string, reponse_avant: ?string, commentaire: ?string} $d */
    public function creer(string $code, int $inscriptionId, array $d, int $auteurId, bool $demo = false): int
    {
        $this->connexion->pdo()->prepare('INSERT INTO sco_sorties (code, inscription_id, titre, jour, depart, retour, lieu, lien, materiel, cout, reponse_avant, commentaire, cree_par, is_demo)
            VALUES (:code, :inscription, :titre, :jour, :depart, :retour, :lieu, :lien, :materiel, :cout, :reponse_avant, :commentaire, :auteur, :demo)')
            ->execute(['code' => $code, 'inscription' => $inscriptionId, 'auteur' => $auteurId, 'demo' => $demo ? 1 : 0] + $d);

        return (int) $this->connexion->pdo()->lastInsertId();
    }

    /** @param array{titre: string, jour: string, depart: ?string, retour: ?string, lieu: ?string, lien: ?string, materiel: ?string, cout: ?string, reponse_avant: ?string, commentaire: ?string} $d */
    public function modifier(int $id, int $version, array $d): bool
    {
        $requete = $this->connexion->pdo()->prepare('UPDATE sco_sorties SET titre = :titre, jour = :jour, depart = :depart, retour = :retour, lieu = :lieu, lien = :lien, materiel = :materiel,
            cout = :cout, reponse_avant = :reponse_avant, commentaire = :commentaire, version = version + 1 WHERE id = :id AND version = :version AND supprime_le IS NULL');
        $requete->execute(['id' => $id, 'version' => $version] + $d);

        return 1 === $requete->rowCount();
    }

    /** Récit et mots d'enfants de la fiche souvenir (SCO-09), avec verrou optimiste. */
    public function souvenir(int $id, int $version, ?string $recit, ?string $mots): bool
    {
        $requete = $this->connexion->pdo()->prepare('UPDATE sco_sorties SET recit = :recit, mots_enfants = :mots, version = version + 1 WHERE id = :id AND version = :version AND supprime_le IS NULL');
        $requete->execute(['id' => $id, 'version' => $version, 'recit' => $recit, 'mots' => $mots]);

        return 1 === $requete->rowCount();
    }

    /**
     * Identifiants des sorties de ces inscriptions, corbeille comprise : leurs photos sont détachées avant une suppression définitive.
     *
     * @param list<int> $inscriptions
     *
     * @return list<int>
     */
    public function idsDesInscriptions(array $inscriptions): array
    {
        if ([] === $inscriptions) {
            return [];
        }
        $requete = $this->connexion->pdo()->prepare('SELECT id FROM sco_sorties WHERE inscription_id IN ('.InscriptionDepot::marques($inscriptions).')');
        $requete->execute($inscriptions);

        return array_map('intval', $requete->fetchAll(\PDO::FETCH_COLUMN));
    }

    /** @return list<int> sorties de démonstration, ou rattachées à une inscription de démonstration */
    public function idsDeDemonstration(): array
    {
        return array_map('intval', $this->connexion->pdo()->query('SELECT s.id FROM sco_sorties s JOIN sco_inscriptions i ON i.id = s.inscription_id WHERE s.is_demo = 1 OR i.is_demo = 1')->fetchAll(\PDO::FETCH_COLUMN));
    }

    public function definirCorbeille(int $id, bool $dedans): void
    {
        $this->connexion->pdo()->prepare('UPDATE sco_sorties SET supprime_le = '.($dedans ? 'UTC_TIMESTAMP()' : 'NULL').', version = version + 1 WHERE id = :id')->execute(['id' => $id]);
    }

    public function supprimer(int $id): void
    {
        $this->connexion->pdo()->prepare('DELETE FROM sco_sorties WHERE id = :id')->execute(['id' => $id]);
    }

    /** @return list<array<string, mixed>> */
    public function dansLaCorbeille(): array
    {
        return $this->connexion->pdo()->query('SELECT * FROM sco_sorties WHERE supprime_le IS NOT NULL ORDER BY supprime_le DESC')->fetchAll(\PDO::FETCH_ASSOC);
    }

    /** @return list<int> */
    public function expires(\DateTimeImmutable $avant): array
    {
        $requete = $this->connexion->pdo()->prepare('SELECT id FROM sco_sorties WHERE supprime_le IS NOT NULL AND supprime_le < :avant');
        $requete->execute(['avant' => $avant->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s')]);

        return array_map('intval', $requete->fetchAll(\PDO::FETCH_COLUMN));
    }

    /**
     * @param list<int> $sorties
     *
     * @return array<int, array<int, string>> sortie => [compte => statut]
     */
    public function reponses(array $sorties): array
    {
        if ([] === $sorties) {
            return [];
        }
        $requete = $this->connexion->pdo()->prepare('SELECT sortie_id, utilisateur_id, statut FROM sco_sorties_accompagnement WHERE sortie_id IN ('.InscriptionDepot::marques($sorties).')');
        $requete->execute($sorties);
        $reponses = [];
        foreach ($requete->fetchAll(\PDO::FETCH_ASSOC) as $r) {
            $reponses[(int) $r['sortie_id']][(int) $r['utilisateur_id']] = (string) $r['statut'];
        }

        return $reponses;
    }

    public function repondre(int $sortieId, int $compteId, string $statut, bool $demo = false): void
    {
        $this->connexion->pdo()->prepare('INSERT INTO sco_sorties_accompagnement (sortie_id, utilisateur_id, statut, is_demo) VALUES (:sortie, :compte, :statut, :demo)
            ON DUPLICATE KEY UPDATE statut = VALUES(statut)')->execute(['sortie' => $sortieId, 'compte' => $compteId, 'statut' => $statut, 'demo' => $demo ? 1 : 0]);
    }
}
