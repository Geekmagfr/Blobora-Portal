<?php

declare(strict_types=1);

namespace Blobora\Modules\Vestiaire_enfants\Infrastructure;

use Blobora\Core\Infrastructure\Persistence\Connexion;
use Blobora\Modules\Vestiaire_enfants\Domain\ReglesPret;
use Blobora\Modules\Vestiaire_enfants\Service\PorteeEnfants;

/** Prêts (`vestiaire_enfants_prets`), un par vêtement, reliés par leur lot de prêt. */
final class PretDepot
{
    public const SELECT = 'SELECT p.*, v.code AS vetement_code, v.nom AS vetement_nom, v.statut AS vetement_statut, v.is_demo AS vetement_demo,
            cat.libelle AS categorie, e.prenom AS enfant_prenom, v.enfant_ref
        FROM vestiaire_enfants_prets p
        JOIN vestiaire_enfants_vetements v ON v.id = p.vetement_id
        JOIN vestiaire_enfants_valeurs cat ON cat.id = v.categorie_id
        LEFT JOIN vestiaire_enfants_enfants e ON e.id = v.enfant_id';

    /** La portée des enfants (VDE-03) filtre les prêts sur les vêtements des enfants que le compte voit. */
    public function __construct(private readonly Connexion $connexion, private readonly PorteeEnfants $portee)
    {
    }

    /** Début de requête : SELECT et condition de portée, à compléter par les conditions propres. */
    private function choisir(): string
    {
        return self::SELECT.' WHERE '.$this->portee->condition().' AND ';
    }

    public function creer(string $lot, int $vetementId, ?int $proprietaire, ?int $preteur, int $emprunteur, ?string $retourPrevu, ?string $commentaire, ?int $auteur, bool $demo): int
    {
        $this->connexion->pdo()->prepare('INSERT INTO vestiaire_enfants_prets (lot_pret, vetement_id, proprietaire_id, preteur_id, emprunteur_id, prete_le, retour_prevu, statut, commentaire, cree_par, is_demo)
            VALUES (:lot, :vetement, :proprietaire, :preteur, :emprunteur, UTC_TIMESTAMP(), :retour, \'actif\', :commentaire, :auteur, :demo)')
            ->execute(['lot' => $lot, 'vetement' => $vetementId, 'proprietaire' => $proprietaire, 'preteur' => $preteur, 'emprunteur' => $emprunteur,
                'retour' => $retourPrevu, 'commentaire' => $commentaire, 'auteur' => $auteur, 'demo' => $demo ? 1 : 0]);

        return (int) $this->connexion->pdo()->lastInsertId();
    }

    /** @return array<string, mixed>|null prêt actif du vêtement */
    public function actifDuVetement(int $vetementId, bool $verrouiller = false): ?array
    {
        $requete = $this->connexion->pdo()->prepare($this->choisir()."p.vetement_id = :id AND p.statut = 'actif'".($verrouiller ? ' FOR UPDATE' : ''));
        $requete->execute(['id' => $vetementId]);
        $l = $requete->fetch();

        return \is_array($l) ? $this->portee->nommerUne($l) : null;
    }

    /** @return array<string, mixed>|null */
    public function parId(int $id, bool $verrouiller = false): ?array
    {
        $requete = $this->connexion->pdo()->prepare($this->choisir().'p.id = :id'.($verrouiller ? ' FOR UPDATE' : ''));
        $requete->execute(['id' => $id]);
        $l = $requete->fetch();

        return \is_array($l) ? $this->portee->nommerUne($l) : null;
    }

    /** @return list<array<string, mixed>> prêts du vêtement, du plus récent au plus ancien */
    public function duVetement(int $vetementId): array
    {
        $requete = $this->connexion->pdo()->prepare($this->choisir().'p.vetement_id = :id ORDER BY p.prete_le DESC, p.id DESC');
        $requete->execute(['id' => $vetementId]);

        return $this->portee->nommer(array_values(array_filter($requete->fetchAll(), 'is_array')));
    }

    /** @return list<array<string, mixed>> prêts encore actifs d'un lot de prêt */
    public function actifsDuLot(string $lot): array
    {
        $requete = $this->connexion->pdo()->prepare($this->choisir()."p.lot_pret = :lot AND p.statut = 'actif' AND v.supprime_le IS NULL ORDER BY v.id");
        $requete->execute(['lot' => $lot]);

        return $this->portee->nommer(array_values(array_filter($requete->fetchAll(), 'is_array')));
    }

    public function lotExiste(string $lot): bool
    {
        $requete = $this->connexion->pdo()->prepare('SELECT COUNT(*) FROM vestiaire_enfants_prets WHERE lot_pret = :lot');
        $requete->execute(['lot' => $lot]);

        return (int) $requete->fetchColumn() > 0;
    }

    /**
     * Prêts en cours regroupés par lot (page Prêts). Filtre : tous, en_retard, a_valider.
     *
     * @return list<array{lot: string, emprunteur_id: int, preteur_id: ?int, prete_le: string, retour_prevu: ?string, commentaire: ?string, en_retard: bool, signales: int, prets: list<array<string, mixed>>}>
     */
    public function lotsActifs(string $filtre, string $aujourdhui): array
    {
        $ou = match ($filtre) {
            'en_retard' => ' AND p.retour_prevu < :jour AND p.retour_signale_le IS NULL',
            'a_valider' => ' AND p.retour_signale_le IS NOT NULL',
            default => '',
        };
        $requete = $this->connexion->pdo()->prepare($this->choisir()."p.statut = 'actif' AND v.supprime_le IS NULL".$ou.' ORDER BY p.prete_le DESC, p.lot_pret, v.id');
        $requete->execute('en_retard' === $filtre ? ['jour' => $aujourdhui] : []);
        $lots = [];
        foreach ($this->portee->nommer(array_values(array_filter($requete->fetchAll(), 'is_array'))) as $p) {
            $cle = (string) $p['lot_pret'];
            $lots[$cle] ??= ['lot' => $cle, 'emprunteur_id' => (int) $p['emprunteur_id'], 'preteur_id' => null !== $p['preteur_id'] ? (int) $p['preteur_id'] : null,
                'prete_le' => (string) $p['prete_le'], 'retour_prevu' => null !== $p['retour_prevu'] ? (string) $p['retour_prevu'] : null,
                'commentaire' => null !== $p['commentaire'] ? (string) $p['commentaire'] : null, 'en_retard' => false, 'signales' => 0, 'prets' => []];
            $lots[$cle]['en_retard'] = $lots[$cle]['en_retard'] || ReglesPret::enRetard('actif', $p['retour_prevu'], $p['retour_signale_le'], $aujourdhui);
            $lots[$cle]['signales'] += null === $p['retour_signale_le'] ? 0 : 1;
            $lots[$cle]['prets'][] = $p;
        }

        return array_values($lots);
    }

    /** @return array{tous: int, en_retard: int, a_valider: int} */
    public function compteurs(string $aujourdhui): array
    {
        $requete = $this->connexion->pdo()->prepare("SELECT COUNT(*) AS tous, SUM(p.retour_prevu < :jour AND p.retour_signale_le IS NULL) AS en_retard, SUM(p.retour_signale_le IS NOT NULL) AS a_valider
            FROM vestiaire_enfants_prets p JOIN vestiaire_enfants_vetements v ON v.id = p.vetement_id WHERE p.statut = 'actif' AND v.supprime_le IS NULL AND {$this->portee->condition()}");
        $requete->execute(['jour' => $aujourdhui]);
        $l = $requete->fetch();

        return ['tous' => (int) ($l['tous'] ?? 0), 'en_retard' => (int) ($l['en_retard'] ?? 0), 'a_valider' => (int) ($l['a_valider'] ?? 0)];
    }

    /** @return list<array<string, mixed>> prêts en retard d'un propriétaire (À faire), ou de tous (null) */
    public function enRetard(string $aujourdhui, ?int $proprietaire = null): array
    {
        $requete = $this->connexion->pdo()->prepare($this->choisir()."p.statut = 'actif' AND v.supprime_le IS NULL AND p.retour_prevu < :jour AND p.retour_signale_le IS NULL"
            .(null === $proprietaire ? '' : ' AND p.proprietaire_id = :proprietaire').' ORDER BY p.retour_prevu');
        $requete->execute(['jour' => $aujourdhui] + (null === $proprietaire ? [] : ['proprietaire' => $proprietaire]));

        return $this->portee->nommer(array_values(array_filter($requete->fetchAll(), 'is_array')));
    }

    /** @return list<array<string, mixed>> retours signalés à valider par un propriétaire, ou tous (null) */
    public function aValider(?int $proprietaire = null): array
    {
        $requete = $this->connexion->pdo()->prepare($this->choisir()."p.statut = 'actif' AND v.supprime_le IS NULL AND p.retour_signale_le IS NOT NULL"
            .(null === $proprietaire ? '' : ' AND p.proprietaire_id = :proprietaire').' ORDER BY p.retour_signale_le');
        $requete->execute(null === $proprietaire ? [] : ['proprietaire' => $proprietaire]);

        return $this->portee->nommer(array_values(array_filter($requete->fetchAll(), 'is_array')));
    }

    /** @return list<array<string, mixed>> prêts à rappeler (en retard, réels, pas rappelés depuis une semaine) */
    public function aRappeler(string $aujourdhui, string $limiteUtc): array
    {
        $requete = $this->connexion->pdo()->prepare($this->choisir()."p.statut = 'actif' AND v.supprime_le IS NULL AND p.retour_prevu < :jour AND p.is_demo = 0
            AND p.retour_signale_le IS NULL AND (p.rappele_le IS NULL OR p.rappele_le <= :limite) ORDER BY p.proprietaire_id, p.retour_prevu");
        $requete->execute(['jour' => $aujourdhui, 'limite' => $limiteUtc]);

        return $this->portee->nommer(array_values(array_filter($requete->fetchAll(), 'is_array')));
    }

    /** @param list<int> $ids */
    public function noterRappel(array $ids): void
    {
        if ([] !== $ids) {
            $this->connexion->pdo()->prepare('UPDATE vestiaire_enfants_prets SET rappele_le = UTC_TIMESTAMP() WHERE id IN ('.implode(', ', array_fill(0, \count($ids), '?')).')')->execute(array_values($ids));
        }
    }

    public function rendre(int $id, ?int $auteur): bool
    {
        $requete = $this->connexion->pdo()->prepare("UPDATE vestiaire_enfants_prets SET statut = 'rendu', rendu_le = UTC_TIMESTAMP(), rendu_par = :auteur WHERE id = :id AND statut = 'actif'");
        $requete->execute(['id' => $id, 'auteur' => $auteur]);

        return 1 === $requete->rowCount();
    }

    public function perdu(int $id): void
    {
        $this->connexion->pdo()->prepare("UPDATE vestiaire_enfants_prets SET statut = 'perdu' WHERE id = :id AND statut = 'actif'")->execute(['id' => $id]);
    }

    public function signaler(int $id, int $auteur, ?string $commentaire): bool
    {
        $requete = $this->connexion->pdo()->prepare("UPDATE vestiaire_enfants_prets SET retour_signale_le = UTC_TIMESTAMP(), retour_signale_par = :auteur, retour_commentaire = :commentaire
            WHERE id = :id AND statut = 'actif' AND retour_signale_le IS NULL");
        $requete->execute(['id' => $id, 'auteur' => $auteur, 'commentaire' => $commentaire]);

        return 1 === $requete->rowCount();
    }

    public function refuserSignalement(int $id): bool
    {
        $requete = $this->connexion->pdo()->prepare("UPDATE vestiaire_enfants_prets SET retour_signale_le = NULL, retour_signale_par = NULL, retour_commentaire = NULL
            WHERE id = :id AND statut = 'actif' AND retour_signale_le IS NOT NULL");
        $requete->execute(['id' => $id]);

        return 1 === $requete->rowCount();
    }
}
