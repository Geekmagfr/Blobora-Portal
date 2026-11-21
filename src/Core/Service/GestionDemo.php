<?php

declare(strict_types=1);

namespace PortailAsso\Core\Service;

use PortailAsso\Core\Domain\Demo\ContexteDemo;
use PortailAsso\Core\Domain\Demo\JeuDemoInterface;
use PortailAsso\Core\Domain\Securite\Role;
use PortailAsso\Core\Domain\Securite\Utilisateur;
use PortailAsso\Core\Infrastructure\Persistence\Connexion;
use PortailAsso\Core\Infrastructure\Persistence\JournalWriter;
use PortailAsso\Core\Infrastructure\Persistence\ListeDepot;
use PortailAsso\Core\Infrastructure\Persistence\ParametreDepot;
use PortailAsso\Core\Infrastructure\Persistence\UtilisateurDepot;

/**
 * Mode démonstration (SPECIFICATION.md §22.5, ADR 0021).
 *
 * - Chargement seulement sans donnée réelle (tiers, fiches des modules) ; quatre
 *   comptes de démo (un par rôle) aux mots de passe aléatoires, montrés une fois.
 * - Tout ce que crée un compte de démo est une donnée de démo (décision du 21/11/2026).
 * - Suppression : seulement les lignes `is_demo = 1`, refusée si une fiche réelle
 *   y est liée ; les comptes de démo sont anonymisés (le journal, en ajout seul,
 *   garde leurs lignes) ; le journal n'est jamais modifié.
 */
final class GestionDemo
{
    public const PARAMETRE = 'demo.actif';

    public const TYPE = 'demo';

    /** Identifiant des comptes de démo, par rôle. */
    public const COMPTES = [
        'lecteur' => ['demo-lecteur', 'Lecteur (démo)'],
        'benevole' => ['demo-benevole', 'Bénévole (démo)'],
        'gestionnaire' => ['demo-gestionnaire', 'Gestionnaire (démo)'],
        'admin' => ['demo-admin', 'Administrateur (démo)'],
    ];

    /** Tiers de démo : clé => [type, nom, prénom, e-mail, qualités]. Adresses en example.org (réservé). */
    private const TIERS = [
        'marc' => ['personne', 'Lefèvre', 'Marc', 'marc.lefevre@example.org', ['adherent', 'emprunteur']],
        'sophie' => ['personne', 'Garnier', 'Sophie', 'sophie.garnier@example.org', ['adherent', 'emprunteur']],
        'ahmed' => ['personne', 'Benali', 'Ahmed', 'ahmed.benali@example.org', ['adherent', 'emprunteur']],
        'julie' => ['personne', 'Martin', 'Julie', 'julie.martin@example.org', ['donateur']],
        'claire' => ['personne', 'Dubois', 'Claire', 'claire.dubois@example.org', ['acquereur']],
        'lucas' => ['personne', 'Petit', 'Lucas', 'lucas.petit@example.org', ['adherent']],
        'emma' => ['personne', 'Rousseau', 'Emma', 'emma.rousseau@example.org', ['benevole', 'adherent']],
        'mairie' => ['organisation', 'Mairie de Saint-Exemple', null, 'accueil@mairie.example.org', ['partenaire', 'donateur']],
        'cycles' => ['organisation', 'Cycles du Bourg', null, 'contact@cycles.example.org', ['fournisseur']],
        'recyclerie' => ['organisation', 'Recyclerie des Trois Chênes', null, 'bonjour@recyclerie.example.org', ['partenaire', 'donateur']],
    ];

    /** @param list<JeuDemoInterface> $jeux */
    public function __construct(
        private readonly Connexion $connexion,
        private readonly ParametreDepot $parametres,
        private readonly UtilisateurDepot $utilisateurs,
        private readonly GestionTiers $tiers,
        private readonly ListeDepot $listes,
        private readonly PhotoService $photos,
        private readonly JournalWriter $journal,
        private readonly array $jeux,
    ) {
    }

    public function actif(): bool
    {
        try {
            return true === $this->parametres->lire(self::PARAMETRE, false);
        } catch (\PDOException) {
            return false;
        }
    }

    /** Un module au moins fournit-il un jeu de démo ? */
    public function disponible(): bool
    {
        return [] !== $this->jeux;
    }

    /**
     * Données réelles qui interdisent le chargement.
     *
     * @return array<string, int> clé de traduction => nombre
     */
    public function donneesReelles(): array
    {
        $tiers = (int) $this->connexion->pdo()->query('SELECT COUNT(*) FROM tiers WHERE is_demo = 0')->fetchColumn();
        $reelles = ['core.demo.reelles.tiers' => $tiers];
        foreach ($this->jeux as $jeu) {
            $reelles += $jeu->donneesReelles();
        }

        return array_filter($reelles);
    }

    /**
     * Charge la démonstration : comptes, tiers, puis le jeu de chaque module, en une transaction.
     *
     * @return list<array{identifiant: string, mot_de_passe: string, role: string}> comptes de démo (mots de passe en clair, à montrer une seule fois)
     *
     * @throws OperationRefusee démo déjà chargée, indisponible ou base contenant des données réelles
     */
    public function charger(?Utilisateur $auteur): array
    {
        if (!$this->disponible()) {
            throw new OperationRefusee('core.demo.erreurs.indisponible');
        }
        if ($this->actif()) {
            throw new OperationRefusee('core.demo.erreurs.deja_chargee');
        }
        if ([] !== $this->donneesReelles()) {
            throw new OperationRefusee('core.demo.erreurs.donnees_reelles');
        }

        $comptes = [];
        $this->connexion->transaction(function () use ($auteur, &$comptes): void {
            $utilisateurs = [];
            foreach (self::COMPTES as $role => [$identifiant, $nom]) {
                $motDePasse = self::motDePasse();
                $identifiant = $this->identifiantLibre($identifiant);
                $id = $this->utilisateurs->creer($identifiant, $nom, null, Role::from($role), password_hash($motDePasse, PASSWORD_DEFAULT), false);
                $this->connexion->pdo()->prepare('UPDATE utilisateurs SET is_demo = 1 WHERE id = :id')->execute(['id' => $id]);
                $utilisateurs[$role] = $this->utilisateurs->parId($id) ?? throw new \LogicException('Compte de démo introuvable.');
                $comptes[] = ['identifiant' => $identifiant, 'mot_de_passe' => $motDePasse, 'role' => $role];
            }
            $tiers = $this->creerTiers($utilisateurs['gestionnaire']);
            $contexte = new ContexteDemo($utilisateurs, $tiers, new \DateTimeImmutable('today'));
            foreach ($this->jeux as $jeu) {
                $jeu->charger($contexte);
            }
            $this->marquer();
            $this->parametres->ecrire(self::PARAMETRE, true, $auteur);
            $this->journal->ecrire($auteur, self::TYPE, 'chargement', ['contexte' => ['comptes' => array_column($comptes, 'identifiant')]]);
        });

        return $comptes;
    }

    /**
     * Fiches réelles liées à la démo, qui empêchent sa suppression.
     *
     * @return list<array{cle: string, nombre: int}>
     */
    public function liens(): array
    {
        return $this->connexion->transaction(function (): array {
            $this->marquer();

            return $this->liensMarques();
        });
    }

    /**
     * Supprime la démonstration.
     *
     * @return array{comptes: int, tiers: int}
     *
     * @throws OperationRefusee démo absente, ou fiches réelles liées à la démo
     */
    public function supprimer(Utilisateur $auteur): array
    {
        if (!$this->actif()) {
            throw new OperationRefusee('core.demo.erreurs.absente');
        }
        $uuids = [];
        $bilan = $this->connexion->transaction(function () use ($auteur, &$uuids): array {
            $this->marquer();
            if ([] !== $this->liensMarques()) {
                throw new OperationRefusee('core.demo.erreurs.liens');
            }
            $comptes = $this->comptesDemo();
            $uuids = $this->photos->detacherDemo();
            foreach ($this->jeux as $jeu) {
                $jeu->supprimer();
            }
            $pdo = $this->connexion->pdo();
            $pdo->exec('DELETE q FROM tiers_qualites q JOIN tiers t ON t.id = q.tiers_id WHERE t.is_demo = 1');
            $tiers = $pdo->exec('DELETE FROM tiers WHERE is_demo = 1');
            foreach ($comptes as $id) {
                $pdo->prepare('DELETE FROM vues_enregistrees WHERE utilisateur_id = :id')->execute(['id' => $id]);
                $pdo->prepare('DELETE FROM sessions WHERE utilisateur_id = :id')->execute(['id' => $id]);
                $pdo->prepare('DELETE FROM groupes_membres WHERE utilisateur_id = :id')->execute(['id' => $id]);
                $pdo->prepare('UPDATE oidc_jetons SET revoque = 1 WHERE utilisateur_id = :id')->execute(['id' => $id]);
                $this->utilisateurs->anonymiser($id);
            }
            foreach ($this->jeux as $jeu) {
                $jeu->apresSuppression();
            }
            $this->parametres->ecrire(self::PARAMETRE, false, $auteur);
            $this->journal->ecrire($auteur, self::TYPE, 'suppression', ['contexte' => ['comptes' => \count($comptes), 'tiers' => (int) $tiers]]);

            return ['comptes' => \count($comptes), 'tiers' => (int) $tiers];
        });
        $this->photos->effacerOrphelins($uuids);

        return $bilan;
    }

    /** Marque les fiches créées par les comptes de démo (noyau, puis modules). */
    private function marquer(): void
    {
        $comptes = $this->comptesDemo();
        if ([] === $comptes) {
            return;
        }
        $marques = implode(', ', array_fill(0, \count($comptes), '?'));
        $this->connexion->pdo()->prepare("UPDATE tiers SET is_demo = 1 WHERE is_demo = 0 AND cree_par IN ({$marques}) AND utilisateur_id IS NULL")->execute($comptes);
        foreach ($this->jeux as $jeu) {
            $jeu->marquer($comptes);
        }
    }

    /** @return list<array{cle: string, nombre: int}> */
    private function liensMarques(): array
    {
        $pdo = $this->connexion->pdo();
        $tiersDemo = array_map('intval', $pdo->query('SELECT id FROM tiers WHERE is_demo = 1')->fetchAll(\PDO::FETCH_COLUMN));
        $liens = [];
        // Photo ajoutée par un compte réel sur une fiche de démo : son fichier serait effacé.
        $photos = (int) $pdo->query('SELECT COUNT(*) FROM photos p JOIN fichiers f ON f.id = p.fichier_id WHERE p.is_demo = 1 AND f.is_demo = 0')->fetchColumn();
        if ($photos > 0) {
            $liens[] = ['cle' => 'core.demo.liens.photos', 'nombre' => $photos];
        }
        foreach ($this->jeux as $jeu) {
            array_push($liens, ...$jeu->liens($tiersDemo));
        }

        return array_values(array_filter($liens, static fn (array $l): bool => $l['nombre'] > 0));
    }

    /** @return list<int> */
    private function comptesDemo(): array
    {
        return array_map('intval', $this->connexion->pdo()->query('SELECT id FROM utilisateurs WHERE is_demo = 1 AND anonymise_le IS NULL')->fetchAll(\PDO::FETCH_COLUMN));
    }

    /** @return array<string, int> */
    private function creerTiers(Utilisateur $auteur): array
    {
        $qualites = [];
        foreach ($this->listes->valeursActives(GestionTiers::LISTE_QUALITES) as $v) {
            $qualites[$v->code] = (string) $v->id;
        }
        $ids = [];
        foreach (self::TIERS as $cle => [$type, $nom, $prenom, $email, $codes]) {
            [$tiers, $erreurs] = $this->tiers->creer([
                'type' => $type, 'nom' => $nom, 'prenom' => $prenom ?? '', 'email' => $email, 'informee' => '1', 'confirmer_doublon' => '1',
                'qualites' => array_values(array_filter(array_map(static fn (string $c): ?string => $qualites[$c] ?? null, $codes))),
            ], $auteur);
            if (null === $tiers) {
                throw new \LogicException('Tiers de démo refusé : '.$cle.' '.json_encode($erreurs));
            }
            $ids[$cle] = $tiers->id;
        }

        return $ids;
    }

    private function identifiantLibre(string $identifiant): string
    {
        $candidat = $identifiant;
        for ($n = 2; $this->utilisateurs->identifiantExiste($candidat); ++$n) {
            $candidat = $identifiant.'-'.$n;
        }

        return $candidat;
    }

    /** Mot de passe aléatoire lisible : trois groupes de quatre caractères sans ambiguïté. */
    private static function motDePasse(): string
    {
        $alphabet = 'abcdefghjkmnpqrstuvwxyz23456789';
        $groupes = [];
        for ($g = 0; $g < 3; ++$g) {
            $groupe = '';
            for ($c = 0; $c < 4; ++$c) {
                $groupe .= $alphabet[random_int(0, \strlen($alphabet) - 1)];
            }
            $groupes[] = $groupe;
        }

        return implode('-', $groupes);
    }
}
