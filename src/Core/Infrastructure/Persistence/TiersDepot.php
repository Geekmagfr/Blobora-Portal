<?php

declare(strict_types=1);

namespace PortailAsso\Core\Infrastructure\Persistence;

use PortailAsso\Core\Domain\Tiers\SaisieTiers;
use PortailAsso\Core\Domain\Tiers\Tiers;
use PortailAsso\Core\Domain\Tiers\TypeTiers;

/** Tables `tiers` et `tiers_qualites`. Service du noyau utilisable par les modules (choix(), parId()). */
final class TiersDepot
{
    public const PAR_PAGE = 50;

    private const COLONNES = 'id, type, nom, prenom, email, telephone, adresse, identifiant_externe, utilisateur_id, notes, consentement_le, anonymise_le, version';

    public function __construct(private readonly Connexion $connexion)
    {
    }

    public function parId(int $id): ?Tiers
    {
        $requete = $this->connexion->pdo()->prepare('SELECT '.self::COLONNES.' FROM tiers WHERE id = :id AND supprime_le IS NULL');
        $requete->execute(['id' => $id]);
        $ligne = $requete->fetch();

        return \is_array($ligne) ? $this->hydrater($ligne) : null;
    }

    public function parUtilisateur(int $utilisateurId): ?Tiers
    {
        $requete = $this->connexion->pdo()->prepare('SELECT '.self::COLONNES.' FROM tiers WHERE utilisateur_id = :u');
        $requete->execute(['u' => $utilisateurId]);
        $ligne = $requete->fetch();

        return \is_array($ligne) ? $this->hydrater($ligne) : null;
    }

    /**
     * Tiers proposés dans les listes de choix des formulaires (non anonymisés), triés par nom.
     *
     * @return list<array{valeur: string, libelle: string}>
     */
    public function choix(?int $inclure = null): array
    {
        $requete = $this->connexion->pdo()->prepare('SELECT id, nom, prenom FROM tiers WHERE supprime_le IS NULL AND (anonymise_le IS NULL OR id = :inclure) ORDER BY nom, prenom, id');
        $requete->execute(['inclure' => $inclure ?? 0]);
        $choix = [];
        foreach ($requete->fetchAll(\PDO::FETCH_ASSOC) as $l) {
            $choix[] = ['valeur' => (string) $l['id'], 'libelle' => self::nom((string) $l['nom'], null === $l['prenom'] ? null : (string) $l['prenom'])];
        }

        return $choix;
    }

    /** Nom affiché d'un tiers, ou null s'il n'existe pas. */
    public function nomDe(int $id): ?string
    {
        $requete = $this->connexion->pdo()->prepare('SELECT nom, prenom FROM tiers WHERE id = :id');
        $requete->execute(['id' => $id]);
        $l = $requete->fetch(\PDO::FETCH_ASSOC);

        return \is_array($l) ? self::nom((string) $l['nom'], null === $l['prenom'] ? null : (string) $l['prenom']) : null;
    }

    /**
     * Doublons possibles : même e-mail, ou même nom et prénom (tiers non anonymisés).
     *
     * @return list<array{id: int, nom: string}>
     */
    public function doublons(SaisieTiers $s, int $saufId = 0): array
    {
        $requete = $this->connexion->pdo()->prepare('SELECT id, nom, prenom FROM tiers WHERE anonymise_le IS NULL AND supprime_le IS NULL AND id <> :sauf '
            .'AND ((:email IS NOT NULL AND email = :email2) OR (nom = :nom AND COALESCE(prenom, \'\') = :prenom)) LIMIT 5');
        $requete->execute(['sauf' => $saufId, 'email' => $s->email, 'email2' => $s->email, 'nom' => $s->nom, 'prenom' => (string) $s->prenom]);

        return array_map(static fn (array $l): array => ['id' => (int) $l['id'], 'nom' => self::nom((string) $l['nom'], null === $l['prenom'] ? null : (string) $l['prenom'])], $requete->fetchAll(\PDO::FETCH_ASSOC));
    }

    public function creer(SaisieTiers $s, int $auteurId): int
    {
        $pdo = $this->connexion->pdo();
        $pdo->prepare('INSERT INTO tiers (type, nom, prenom, email, telephone, adresse, identifiant_externe, notes, consentement_le, derniere_interaction_le, cree_par) '
            .'VALUES (:type, :nom, :prenom, :email, :telephone, :adresse, :externe, :notes, :consentement, UTC_TIMESTAMP(), :auteur)')
            ->execute(self::valeurs($s) + ['consentement' => $s->informee ? gmdate('Y-m-d H:i:s') : null, 'auteur' => $auteurId]);
        $id = (int) $pdo->lastInsertId();
        $this->remplacerQualites($id, $s->qualites);

        return $id;
    }

    /** @return bool false si la version a changé */
    public function modifier(Tiers $t, int $version, SaisieTiers $s): bool
    {
        $requete = $this->connexion->pdo()->prepare('UPDATE tiers SET type = :type, nom = :nom, prenom = :prenom, email = :email, telephone = :telephone, adresse = :adresse, '
            .'identifiant_externe = :externe, notes = :notes, consentement_le = COALESCE(consentement_le, :consentement), version = version + 1 '
            .'WHERE id = :id AND version = :version AND anonymise_le IS NULL');
        $requete->execute(self::valeurs($s) + ['consentement' => $s->informee ? gmdate('Y-m-d H:i:s') : null, 'id' => $t->id, 'version' => $version]);
        if (1 !== $requete->rowCount()) {
            return false;
        }
        $this->remplacerQualites($t->id, $s->qualites);

        return true;
    }

    public function lierCompte(int $id, ?int $utilisateurId): void
    {
        $this->connexion->pdo()->prepare('UPDATE tiers SET utilisateur_id = :u, version = version + 1 WHERE id = :id')->execute(['id' => $id, 'u' => $utilisateurId]);
    }

    /** Remplace les données identifiantes ; garde le type, les qualités et toutes les références. */
    public function anonymiser(int $id): void
    {
        $this->connexion->pdo()->prepare("UPDATE tiers SET nom = CONCAT('Tiers anonymisé #', id), prenom = NULL, email = NULL, telephone = NULL, adresse = NULL, "
            .'identifiant_externe = NULL, notes = NULL, utilisateur_id = NULL, anonymise_le = UTC_TIMESTAMP(), version = version + 1 WHERE id = :id AND anonymise_le IS NULL')
            ->execute(['id' => $id]);
    }

    /**
     * Tiers non anonymisés, avec ce qu'il faut pour la conservation (SPECIFICATION.md §21).
     *
     * @return list<array{id: int, nom: string, reference: \DateTimeImmutable, derniere_interaction: ?\DateTimeImmutable, compte_actif: bool, qualites: list<string>}>
     */
    public function pourConservation(): array
    {
        $requete = $this->connexion->pdo()->query('SELECT t.id, t.nom, t.prenom, t.cree_le, t.derniere_interaction_le, (u.id IS NOT NULL AND u.actif = 1 AND u.anonymise_le IS NULL) AS compte_actif, '
            .'(SELECT GROUP_CONCAT(v.code) FROM tiers_qualites tq JOIN listes_valeurs v ON v.id = tq.qualite_id WHERE tq.tiers_id = t.id) AS qualites '
            .'FROM tiers t LEFT JOIN utilisateurs u ON u.id = t.utilisateur_id WHERE t.anonymise_le IS NULL AND t.supprime_le IS NULL ORDER BY t.nom, t.prenom, t.id');
        $utc = new \DateTimeZone('UTC');

        return array_map(static fn (array $l): array => [
            'id' => (int) $l['id'],
            'nom' => self::nom((string) $l['nom'], null === $l['prenom'] ? null : (string) $l['prenom']),
            'reference' => new \DateTimeImmutable((string) ($l['derniere_interaction_le'] ?? $l['cree_le']), $utc),
            'derniere_interaction' => null === $l['derniere_interaction_le'] ? null : new \DateTimeImmutable((string) $l['derniere_interaction_le'], $utc),
            'compte_actif' => 1 === (int) $l['compte_actif'],
            'qualites' => null === $l['qualites'] ? [] : explode(',', (string) $l['qualites']),
        ], $requete ? $requete->fetchAll(\PDO::FETCH_ASSOC) : []);
    }

    public function noterInteraction(int $id): void
    {
        $this->connexion->pdo()->prepare('UPDATE tiers SET derniere_interaction_le = UTC_TIMESTAMP() WHERE id = :id')->execute(['id' => $id]);
    }

    /**
     * @param array<string, string> $filtres q, type, qualite, anonymises ('1' pour les inclure)
     *
     * @return array{0: list<array<string, mixed>>, 1: int}
     */
    public function rechercher(array $filtres, int $page): array
    {
        [$depuis, $parametres] = self::filtrer($filtres);
        $compte = $this->connexion->pdo()->prepare('SELECT COUNT(*)'.$depuis);
        $compte->execute($parametres);
        $total = (int) $compte->fetchColumn();
        $requete = $this->connexion->pdo()->prepare('SELECT t.id, t.type, t.nom, t.prenom, t.email, t.telephone, t.anonymise_le, '
            ."(SELECT GROUP_CONCAT(v.libelle ORDER BY v.ordre SEPARATOR ', ') FROM tiers_qualites tq JOIN listes_valeurs v ON v.id = tq.qualite_id WHERE tq.tiers_id = t.id) AS qualites"
            .$depuis.' ORDER BY t.anonymise_le IS NOT NULL, t.nom, t.prenom, t.id LIMIT '.self::PAR_PAGE.' OFFSET '.(max(1, $page) - 1) * self::PAR_PAGE);
        $requete->execute($parametres);

        return [array_values(array_filter($requete->fetchAll(), 'is_array')), $total];
    }

    /**
     * Toutes les colonnes utiles à l'export de la liste filtrée.
     *
     * @param array<string, string> $filtres
     *
     * @return \Generator<int, array<string, mixed>>
     */
    public function pourExport(array $filtres): \Generator
    {
        [$depuis, $parametres] = self::filtrer($filtres);
        $requete = $this->connexion->pdo()->prepare('SELECT t.id, t.type, t.nom, t.prenom, t.email, t.telephone, t.adresse, t.identifiant_externe, t.consentement_le, t.anonymise_le, t.cree_le, '
            ."(SELECT GROUP_CONCAT(v.libelle ORDER BY v.ordre SEPARATOR ', ') FROM tiers_qualites tq JOIN listes_valeurs v ON v.id = tq.qualite_id WHERE tq.tiers_id = t.id) AS qualites"
            .$depuis.' ORDER BY t.nom, t.prenom, t.id');
        $requete->execute($parametres);
        while (\is_array($ligne = $requete->fetch())) {
            yield $ligne;
        }
    }

    /** @return int nombre de tiers pour une qualité donnée */
    public function utilisationsQualite(int $qualiteId): int
    {
        $requete = $this->connexion->pdo()->prepare('SELECT COUNT(*) FROM tiers_qualites WHERE qualite_id = :q');
        $requete->execute(['q' => $qualiteId]);

        return (int) $requete->fetchColumn();
    }

    /** Fusion de deux qualités : un tiers qui avait les deux n'en garde qu'une. */
    public function remplacerQualite(int $ancienne, int $nouvelle): int
    {
        $pdo = $this->connexion->pdo();
        $requete = $pdo->prepare('UPDATE IGNORE tiers_qualites SET qualite_id = :nouvelle WHERE qualite_id = :ancienne');
        $requete->execute(['nouvelle' => $nouvelle, 'ancienne' => $ancienne]);
        $deplaces = $requete->rowCount();
        $doublons = $pdo->prepare('DELETE FROM tiers_qualites WHERE qualite_id = :ancienne');
        $doublons->execute(['ancienne' => $ancienne]);

        return $deplaces + $doublons->rowCount();
    }

    /**
     * @param array<string, string> $filtres
     *
     * @return array{0: string, 1: array<string, int|string>}
     */
    private static function filtrer(array $filtres): array
    {
        $conditions = ['t.supprime_le IS NULL'];
        $parametres = [];
        if ('1' !== ($filtres['anonymises'] ?? '')) {
            $conditions[] = 't.anonymise_le IS NULL';
        }
        $mots = preg_split('/\s+/u', trim($filtres['q'] ?? ''), -1, \PREG_SPLIT_NO_EMPTY) ?: [];
        foreach (\array_slice($mots, 0, 6) as $i => $mot) {
            $conditions[] = "CONCAT_WS(' ', t.nom, t.prenom, t.email, t.telephone, t.identifiant_externe) LIKE :mot{$i}";
            $parametres['mot'.$i] = '%'.addcslashes($mot, '%_\\').'%';
        }
        if (null !== TypeTiers::tryFrom($filtres['type'] ?? '')) {
            $conditions[] = 't.type = :type';
            $parametres['type'] = $filtres['type'];
        }
        if (ctype_digit($filtres['qualite'] ?? '')) {
            $conditions[] = 'EXISTS (SELECT 1 FROM tiers_qualites tq WHERE tq.tiers_id = t.id AND tq.qualite_id = :qualite)';
            $parametres['qualite'] = (int) $filtres['qualite'];
        }

        return [' FROM tiers t WHERE '.implode(' AND ', $conditions), $parametres];
    }

    /** Ajoute une qualité (code de la liste `core.qualite_tiers`) si le tiers ne l'a pas encore ; vrai si ajoutée. */
    public function ajouterQualite(int $tiersId, string $code): bool
    {
        $requete = $this->connexion->pdo()->prepare('INSERT IGNORE INTO tiers_qualites (tiers_id, qualite_id, depuis_le) '
            ."SELECT :tiers, v.id, CURDATE() FROM listes_valeurs v JOIN listes l ON l.id = v.liste_id WHERE l.code = 'core.qualite_tiers' AND v.code = :code");
        $requete->execute(['tiers' => $tiersId, 'code' => $code]);

        return 1 === $requete->rowCount();
    }

    /** @param list<int> $qualites */
    private function remplacerQualites(int $id, array $qualites): void
    {
        $pdo = $this->connexion->pdo();
        $lecture = $pdo->prepare('SELECT qualite_id FROM tiers_qualites WHERE tiers_id = :tiers');
        $lecture->execute(['tiers' => $id]);
        $actuelles = array_map('intval', $lecture->fetchAll(\PDO::FETCH_COLUMN));
        $retirer = array_diff($actuelles, $qualites);
        $ajouter = array_diff($qualites, $actuelles);
        $suppression = $pdo->prepare('DELETE FROM tiers_qualites WHERE tiers_id = :t AND qualite_id = :q');
        foreach ($retirer as $q) {
            $suppression->execute(['t' => $id, 'q' => $q]);
        }
        $ajout = $pdo->prepare('INSERT INTO tiers_qualites (tiers_id, qualite_id, depuis_le) VALUES (:t, :q, CURDATE())');
        foreach ($ajouter as $q) {
            $ajout->execute(['t' => $id, 'q' => $q]);
        }
    }

    /** @return array<string, ?string> */
    private static function valeurs(SaisieTiers $s): array
    {
        return [
            'type' => $s->type->value,
            'nom' => $s->nom,
            'prenom' => $s->prenom,
            'email' => $s->email,
            'telephone' => $s->telephone,
            'adresse' => $s->adresse,
            'externe' => $s->identifiantExterne,
            'notes' => $s->notes,
        ];
    }

    private static function nom(string $nom, ?string $prenom): string
    {
        return null === $prenom || '' === $prenom ? $nom : $prenom.' '.$nom;
    }

    /** @param array<string, mixed> $l */
    private function hydrater(array $l): Tiers
    {
        $texte = static fn (string $c): ?string => null === $l[$c] ? null : (string) $l[$c];
        $date = static fn (string $c): ?\DateTimeImmutable => null === $l[$c] ? null : new \DateTimeImmutable((string) $l[$c], new \DateTimeZone('UTC'));
        $qualites = $this->connexion->pdo()->prepare('SELECT qualite_id FROM tiers_qualites WHERE tiers_id = :id');
        $qualites->execute(['id' => $l['id']]);

        return new Tiers(
            (int) $l['id'],
            TypeTiers::from((string) $l['type']),
            (string) $l['nom'],
            $texte('prenom'),
            $texte('email'),
            $texte('telephone'),
            $texte('adresse'),
            $texte('identifiant_externe'),
            null === $l['utilisateur_id'] ? null : (int) $l['utilisateur_id'],
            $texte('notes'),
            $date('consentement_le'),
            $date('anonymise_le'),
            (int) $l['version'],
            array_map('intval', $qualites->fetchAll(\PDO::FETCH_COLUMN)),
        );
    }
}
