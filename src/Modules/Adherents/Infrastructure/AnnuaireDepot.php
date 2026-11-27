<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Adherents\Infrastructure;

use PortailAsso\Core\Infrastructure\Persistence\Connexion;
use PortailAsso\Modules\Adherents\Domain\FicheAnnuaire;

/**
 * Table `adherents_annuaire`. Une fiche est **visible** si l'accord est donné,
 * le tiers non anonymisé, et s'il est adhérent à jour ou a un compte actif (§5.1).
 */
final class AnnuaireDepot
{
    private const VISIBLE = 't.anonymise_le IS NULL AND (EXISTS (SELECT 1 FROM adherents_adhesions a WHERE a.tiers_id = t.id AND a.annule_le IS NULL AND a.fin >= :jour) '
        .'OR EXISTS (SELECT 1 FROM utilisateurs u WHERE u.id = t.utilisateur_id AND u.actif = 1 AND u.anonymise_le IS NULL))';

    public function __construct(private readonly Connexion $connexion)
    {
    }

    public function fiche(int $tiersId): ?FicheAnnuaire
    {
        $requete = $this->connexion->pdo()->prepare('SELECT * FROM adherents_annuaire WHERE tiers_id = :t');
        $requete->execute(['t' => $tiersId]);
        $l = $requete->fetch(\PDO::FETCH_ASSOC);

        return \is_array($l) ? self::hydrater($l) : null;
    }

    public function estVisible(int $tiersId, \DateTimeImmutable $jour): bool
    {
        $requete = $this->connexion->pdo()->prepare('SELECT COUNT(*) FROM adherents_annuaire n JOIN tiers t ON t.id = n.tiers_id WHERE n.tiers_id = :t AND '.self::VISIBLE);
        $requete->execute(['t' => $tiersId, 'jour' => $jour->format('Y-m-d')]);

        return (int) $requete->fetchColumn() > 0;
    }

    /**
     * Fiches visibles, par prénom.
     *
     * @return list<array{fiche: FicheAnnuaire, nom: string, prenom: ?string, email: ?string, telephone: ?string, utilisateur_id: ?int}>
     */
    public function visibles(\DateTimeImmutable $jour, string $q = ''): array
    {
        $sql = 'SELECT n.*, t.nom, t.prenom, t.email, t.telephone, t.utilisateur_id FROM adherents_annuaire n JOIN tiers t ON t.id = n.tiers_id WHERE '.self::VISIBLE;
        $parametres = ['jour' => $jour->format('Y-m-d')];
        if ('' !== $q) {
            $sql .= " AND CONCAT_WS(' ', t.prenom, t.nom, n.texte) LIKE :q";
            $parametres['q'] = '%'.addcslashes($q, '%_\\').'%';
        }
        $requete = $this->connexion->pdo()->prepare($sql.' ORDER BY COALESCE(t.prenom, t.nom), t.nom, t.id');
        $requete->execute($parametres);

        return array_map(static fn (array $l): array => [
            'fiche' => self::hydrater($l),
            'nom' => (string) $l['nom'],
            'prenom' => null === $l['prenom'] ? null : (string) $l['prenom'],
            'email' => null === $l['email'] ? null : (string) $l['email'],
            'telephone' => null === $l['telephone'] ? null : (string) $l['telephone'],
            'utilisateur_id' => null === $l['utilisateur_id'] ? null : (int) $l['utilisateur_id'],
        ], $requete->fetchAll(\PDO::FETCH_ASSOC));
    }

    /**
     * @param array{accord_le: string, accord_par: string, accord_moyen: ?string, texte: ?string, nom_abrege: bool, montrer_groupes: bool, montrer_email: bool, montrer_telephone: bool} $d
     */
    public function enregistrer(int $tiersId, array $d, ?int $version, int $auteur): bool
    {
        $valeurs = ['t' => $tiersId, 'accord_le' => $d['accord_le'], 'accord_par' => $d['accord_par'], 'accord_moyen' => $d['accord_moyen'], 'saisi_par' => $auteur,
            'texte' => $d['texte'], 'nom_abrege' => (int) $d['nom_abrege'], 'groupes' => (int) $d['montrer_groupes'], 'email' => (int) $d['montrer_email'], 'telephone' => (int) $d['montrer_telephone']];
        if (null === $version) {
            $this->connexion->pdo()->prepare('INSERT INTO adherents_annuaire (tiers_id, accord_le, accord_par, accord_moyen, saisi_par, texte, nom_abrege, montrer_groupes, montrer_email, montrer_telephone, modifie_le) '
                .'VALUES (:t, :accord_le, :accord_par, :accord_moyen, :saisi_par, :texte, :nom_abrege, :groupes, :email, :telephone, UTC_TIMESTAMP())')->execute($valeurs);

            return true;
        }
        $requete = $this->connexion->pdo()->prepare('UPDATE adherents_annuaire SET accord_le = :accord_le, accord_par = :accord_par, accord_moyen = :accord_moyen, saisi_par = :saisi_par, '
            .'texte = :texte, nom_abrege = :nom_abrege, montrer_groupes = :groupes, montrer_email = :email, montrer_telephone = :telephone, version = version + 1, modifie_le = UTC_TIMESTAMP() '
            .'WHERE tiers_id = :t AND version = :version');
        $requete->execute($valeurs + ['version' => $version]);

        return 1 === $requete->rowCount();
    }

    public function supprimer(int $tiersId): bool
    {
        $requete = $this->connexion->pdo()->prepare('DELETE FROM adherents_annuaire WHERE tiers_id = :t');
        $requete->execute(['t' => $tiersId]);

        return 1 === $requete->rowCount();
    }

    /** @return list<int> fiches de tiers anonymisés (à retirer) */
    public function anonymises(): array
    {
        return array_map('intval', $this->connexion->pdo()->query('SELECT n.tiers_id FROM adherents_annuaire n JOIN tiers t ON t.id = n.tiers_id WHERE t.anonymise_le IS NOT NULL')
            ->fetchAll(\PDO::FETCH_COLUMN));
    }

    /** @param array<string, mixed> $l */
    private static function hydrater(array $l): FicheAnnuaire
    {
        return new FicheAnnuaire((int) $l['tiers_id'], new \DateTimeImmutable((string) $l['accord_le']), (string) $l['accord_par'],
            null === $l['accord_moyen'] ? null : (string) $l['accord_moyen'], null === $l['texte'] ? null : (string) $l['texte'],
            1 === (int) $l['nom_abrege'], 1 === (int) $l['montrer_groupes'], 1 === (int) $l['montrer_email'], 1 === (int) $l['montrer_telephone'], (int) $l['version']);
    }
}
