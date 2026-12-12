<?php

declare(strict_types=1);

namespace Blobora\Modules\Vestiaire_enfants\Demo;

use Blobora\Core\Domain\Demo\ContexteDemo;
use Blobora\Core\Domain\Demo\JeuDemoInterface;
use Blobora\Core\Domain\Enfant\EnfantAImporter;
use Blobora\Core\Domain\Enfant\EnfantsInterface;
use Blobora\Core\Domain\Enfant\ImportEnfantsInterface;
use Blobora\Core\Domain\Securite\Role;
use Blobora\Core\Domain\Securite\Utilisateur;
use Blobora\Core\Infrastructure\Persistence\Connexion;
use Blobora\Core\Service\PhotoService;
use Blobora\Modules\Vestiaire_enfants\Domain\TypeRegroupement;
use Blobora\Modules\Vestiaire_enfants\Infrastructure\RegroupementDepot;
use Blobora\Modules\Vestiaire_enfants\Infrastructure\ValeurDepot;
use Blobora\Modules\Vestiaire_enfants\Infrastructure\VetementDepot;
use Blobora\Modules\Vestiaire_enfants\Service\Foyers;
use Blobora\Modules\Vestiaire_enfants\Service\GestionDemandes;
use Blobora\Modules\Vestiaire_enfants\Service\GestionListes;
use Blobora\Modules\Vestiaire_enfants\Service\GestionPrets;
use Blobora\Modules\Vestiaire_enfants\Service\GestionRegroupements;
use Blobora\Modules\Vestiaire_enfants\Service\GestionVetements;
use Blobora\Modules\Vestiaire_enfants\Service\PorteeEnfants;
use Blobora\Modules\Vestiaire_enfants\Service\RepriseEnfants;

/**
 * Démonstration de la garde-robe (Garde-Robe, phase 9 : SPECIFICATION §22) : trois
 * foyers (les comptes de démonstration), trois enfants (ceux de Famille, VDE-03), les listes, douze vêtements
 * illustrés, des prêts en cours (dont un en retard et un retour signalé) et rendus,
 * une perte, un archivage, deux ensembles, deux lots, un vêtement à la corbeille et
 * une demande. Tout passe par les services du module, au nom des comptes de démo.
 */
final class JeuDemoVetement implements JeuDemoInterface
{
    private const LISTES = [
        'categorie' => ['vetements' => 'T-shirts, Pulls, Pantalons, Robes, Manteaux, Pyjamas', 'pointures' => 'Chaussures, Bottes', 'aucune' => 'Bonnets, Écharpes'],
        'taille' => ['vetements' => '6 mois, 12 mois, 18 mois, 2 ans, 3 ans, 4 ans, 6 ans, 8 ans', 'pointures' => '20, 22, 24, 26, 28, 30, 32'],
        'age' => ['' => '0-6 mois, 6-12 mois, 1-2 ans, 3-4 ans, 5-6 ans, 7-8 ans'],
        'marque' => ['' => 'Petit Bateau, Kiabi, Okaïdi, Decathlon, Vertbaudet'],
        'couleur' => ['' => 'Bleu marine, Rose, Blanc, Rouge, Vert, Jaune, Gris'],
        'etat' => ['' => 'Neuf, Bon état, Usé'],
    ];

    /** clé => [nom, enfant, catégorie, taille, âge, marque, couleur, état, propriétaire, illustration, teinte] */
    private const VETEMENTS = [
        'marinière' => ['Marinière', 'lea', 'T-shirts', '6 ans', '5-6 ans', 'Petit Bateau', 'Bleu marine', 'Bon état', 'contributeur', 'haut', '#1d4b7a'],
        'pull_rose' => ['Pull rose', 'lea', 'Pulls', '6 ans', '5-6 ans', 'Okaïdi', 'Rose', 'Neuf', 'gestionnaire', 'manches', '#be185d'],
        'jean' => ['Jean', 'lea', 'Pantalons', '6 ans', '5-6 ans', 'Kiabi', 'Bleu marine', 'Usé', 'contributeur', 'pantalon', '#1d4b7a'],
        'robe' => ['Robe à fleurs', 'lea', 'Robes', '6 ans', '5-6 ans', 'Vertbaudet', 'Jaune', 'Bon état', 'gestionnaire', 'robe', '#c69a00'],
        'doudoune' => ['Doudoune', 'tom', 'Manteaux', '3 ans', '3-4 ans', 'Decathlon', 'Rouge', 'Bon état', 'contributeur', 'manches', '#b42318'],
        'pyjama' => ['Pyjama dinosaures', 'tom', 'Pyjamas', '3 ans', '3-4 ans', 'Petit Bateau', 'Vert', 'Bon état', 'gestionnaire', 'manches', '#2f6f5e'],
        'baskets' => ['Baskets', 'tom', 'Chaussures', '26', '3-4 ans', 'Decathlon', 'Blanc', 'Bon état', 'contributeur', 'chaussure', '#4b5563'],
        'bottes' => ['Bottes de pluie', 'tom', 'Bottes', '26', '3-4 ans', '', 'Jaune', 'Neuf', 'gestionnaire', 'chaussure', '#c69a00'],
        'bonnet' => ['Bonnet', 'tom', 'Bonnets', '', '3-4 ans', '', 'Gris', 'Bon état', 'contributeur', 'bonnet', '#4b5563'],
        'body' => ['T-shirt manches courtes', 'jade', 'T-shirts', '12 mois', '6-12 mois', 'Petit Bateau', 'Blanc', 'Neuf', 'admin', 'haut', '#6d28d9'],
        'combinaison' => ['Combinaison de ski', 'lea', 'Manteaux', '6 ans', '5-6 ans', 'Decathlon', 'Bleu marine', 'Bon état', 'contributeur', 'manches', '#0e7490'],
        'echarpe' => ['Écharpe', 'lea', 'Écharpes', '', '5-6 ans', '', 'Rouge', 'Usé', 'gestionnaire', 'echarpe', '#b42318'],
    ];

    /** @var array<string, int> */
    private array $valeurs = [];

    /** @var array<string, int> */
    private array $enfants = [];

    /** @var array<string, array<string, mixed>> */
    private array $vetements = [];

    public function __construct(
        private readonly Foyers $foyers,
        private readonly GestionListes $listes,
        private readonly EnfantsInterface $referentiel,
        private readonly ImportEnfantsInterface $import,
        private readonly RepriseEnfants $reprise,
        private readonly PorteeEnfants $portee,
        private readonly GestionVetements $gestionVetements,
        private readonly GestionPrets $prets,
        private readonly GestionRegroupements $regroupements,
        private readonly GestionDemandes $demandes,
        private readonly ValeurDepot $valeurDepot,
        private readonly VetementDepot $vetementDepot,
        private readonly RegroupementDepot $regroupementDepot,
        private readonly PhotoService $photos,
        private readonly Connexion $connexion,
    ) {
    }

    public function charger(ContexteDemo $c): void
    {
        $parent = $c->compte(Role::Contributeur);
        $gestionnaire = $c->compte(Role::Gestionnaire);
        $admin = $c->compte(Role::Admin);
        $foyers = ['contributeur' => $parent, 'gestionnaire' => $gestionnaire, 'admin' => $admin];
        foreach (array_values($foyers) as $n => $compte) {
            $this->foyers->inscrire($compte->id, ['#1d4b7a', '#be185d', '#2f6f5e'][$n], $gestionnaire);
        }
        $this->creerListes($gestionnaire);
        // Base sans données réelles : la reprise (sans ancien enfant) bascule aussitôt sur Famille.
        $this->reprise->reprendre(null);
        $this->portee->fixer($gestionnaire);
        $this->creerEnfants($c, $gestionnaire, $parent, $admin);
        $this->creerVetements($foyers);
        $this->creerRegroupements($parent, $gestionnaire);
        $this->creerPrets($c, $parent, $gestionnaire, $admin);
        $this->gestionVetements->declarerPerdu($this->id('echarpe'), 'Oubliée au parc, sûrement.', $gestionnaire);
        $this->gestionVetements->archiver($this->id('body'), 'trop_petit', null, $admin);
        $this->gestionVetements->mettreALaCorbeille($this->id('bonnet'), $parent);
        $this->demandes->creer($admin, [$this->fiche('pull_rose'), $this->fiche('robe')], $c->jour('+5 days'), 'Pour la fête de l\'école samedi.');
    }

    public function donneesReelles(): array
    {
        $reelles = [];
        foreach ([
            'vestiaire_enfants.demo.reelles.vetements' => 'vestiaire_enfants_vetements',
            'vestiaire_enfants.demo.reelles.valeurs' => 'vestiaire_enfants_valeurs',
            'vestiaire_enfants.demo.reelles.regroupements' => 'vestiaire_enfants_regroupements',
        ] as $cle => $table) {
            $reelles[$cle] = (int) $this->connexion->pdo()->query("SELECT COUNT(*) FROM `{$table}` WHERE is_demo = 0")->fetchColumn();
        }

        return $reelles;
    }

    public function marquer(array $comptes): void
    {
        $pdo = $this->connexion->pdo();
        $in = [] === $comptes ? '0' : implode(', ', array_map('intval', $comptes));
        $pdo->exec("UPDATE vestiaire_enfants_foyers SET is_demo = 1 WHERE is_demo = 0 AND utilisateur_id IN ({$in})");
        $pdo->exec("UPDATE vestiaire_enfants_vetements SET is_demo = 1 WHERE is_demo = 0 AND cree_par IN ({$in})");
        $pdo->exec("UPDATE vestiaire_enfants_prets p JOIN vestiaire_enfants_vetements v ON v.id = p.vetement_id SET p.is_demo = 1 WHERE p.is_demo = 0 AND (p.cree_par IN ({$in}) OR v.is_demo = 1)");
        $pdo->exec("UPDATE vestiaire_enfants_mouvements m JOIN vestiaire_enfants_vetements v ON v.id = m.vetement_id SET m.is_demo = 1 WHERE m.is_demo = 0 AND (m.cree_par IN ({$in}) OR v.is_demo = 1)");
        $pdo->exec("UPDATE vestiaire_enfants_regroupements SET is_demo = 1 WHERE is_demo = 0 AND cree_par IN ({$in})");
        $pdo->exec("UPDATE vestiaire_enfants_demandes SET is_demo = 1 WHERE is_demo = 0 AND demandeur_id IN ({$in})");
        foreach (['vestiaire_enfants.vetement' => 'vestiaire_enfants_vetements', 'vestiaire_enfants.regroupement' => 'vestiaire_enfants_regroupements'] as $type => $table) {
            $this->photos->marquerDemo($type, array_map('intval', $pdo->query("SELECT id FROM `{$table}` WHERE is_demo = 1")->fetchAll(\PDO::FETCH_COLUMN)));
        }
    }

    public function liens(array $tiersDemo): array
    {
        $requetes = [
            // Fiches réelles qui pointent vers une fiche de démo. Enfant de démo (module Famille, dont les
            // tables ne se lisent pas ici) : reconnu à ce qu'il porte des vêtements de démo, ce qui est le cas
            // des trois enfants du jeu ; sinon la suppression de la démo laisserait un vêtement réel sans enfant.
            'vestiaire_enfants.demo.liens.vetements' => 'SELECT COUNT(*) FROM vestiaire_enfants_vetements v
                LEFT JOIN vestiaire_enfants_foyers fp ON fp.utilisateur_id = v.proprietaire_id LEFT JOIN vestiaire_enfants_foyers fl ON fl.utilisateur_id = v.localisation_id
                WHERE v.is_demo = 0 AND (fp.is_demo = 1
                    OR v.enfant_ref IN (SELECT d.enfant_ref FROM vestiaire_enfants_vetements d WHERE d.is_demo = 1 AND d.enfant_ref IS NOT NULL) OR fl.is_demo = 1
                    OR EXISTS (SELECT 1 FROM vestiaire_enfants_valeurs x WHERE x.is_demo = 1 AND x.id IN (v.categorie_id, v.taille_id, v.age_id, v.marque_id, v.couleur_id, v.etat_id)))',
            'vestiaire_enfants.demo.liens.prets' => 'SELECT COUNT(*) FROM vestiaire_enfants_prets p JOIN vestiaire_enfants_vetements v ON v.id = p.vetement_id WHERE p.is_demo <> v.is_demo',
            'vestiaire_enfants.demo.liens.regroupements' => 'SELECT COUNT(*) FROM vestiaire_enfants_regroupements_vetements x JOIN vestiaire_enfants_regroupements g ON g.id = x.regroupement_id JOIN vestiaire_enfants_vetements v ON v.id = x.vetement_id WHERE g.is_demo <> v.is_demo',
            'vestiaire_enfants.demo.liens.demandes' => 'SELECT COUNT(*) FROM vestiaire_enfants_demandes_vetements x JOIN vestiaire_enfants_demandes d ON d.id = x.demande_id JOIN vestiaire_enfants_vetements v ON v.id = x.vetement_id WHERE d.is_demo <> v.is_demo',
            'vestiaire_enfants.demo.liens.mouvements' => 'SELECT COUNT(*) FROM vestiaire_enfants_mouvements m JOIN vestiaire_enfants_vetements v ON v.id = m.vetement_id WHERE m.is_demo <> v.is_demo',
        ];
        $liens = [];
        foreach ($requetes as $cle => $sql) {
            $liens[] = ['cle' => $cle, 'nombre' => (int) $this->connexion->pdo()->query($sql)->fetchColumn()];
        }

        return $liens;
    }

    public function supprimer(): void
    {
        $pdo = $this->connexion->pdo();
        foreach ([
            'DELETE x FROM vestiaire_enfants_demandes_vetements x JOIN vestiaire_enfants_demandes d ON d.id = x.demande_id WHERE d.is_demo = 1',
            'DELETE FROM vestiaire_enfants_demandes WHERE is_demo = 1',
            'DELETE x FROM vestiaire_enfants_regroupements_vetements x JOIN vestiaire_enfants_regroupements g ON g.id = x.regroupement_id WHERE g.is_demo = 1',
            'DELETE FROM vestiaire_enfants_regroupements WHERE is_demo = 1',
            'DELETE FROM vestiaire_enfants_prets WHERE is_demo = 1',
            'DELETE FROM vestiaire_enfants_mouvements WHERE is_demo = 1',
            'DELETE FROM vestiaire_enfants_vetements WHERE is_demo = 1',
            'DELETE FROM vestiaire_enfants_valeurs WHERE is_demo = 1',
            'DELETE FROM vestiaire_enfants_foyers WHERE is_demo = 1',
        ] as $sql) {
            $pdo->exec($sql);
        }
    }

    public function apresSuppression(): void
    {
    }

    private function creerListes(Utilisateur $auteur): void
    {
        foreach (self::LISTES as $liste => $parGrille) {
            foreach ($parGrille as $grille => $saisie) {
                $this->listes->ajouter($liste, $saisie, '' === $grille ? null : $grille, $auteur);
            }
            foreach ($this->valeurDepot->deLaListe($liste) as $v) {
                $this->valeurs[$liste.'|'.$v['libelle']] = $v['id'];
            }
        }
        // Les valeurs n'ont pas d'auteur : elles sont marquées dès leur création.
        $this->connexion->pdo()->exec('UPDATE vestiaire_enfants_valeurs SET is_demo = 1');
    }

    /**
     * Enfants de la démonstration de Famille (Léa, Tom, chargés avant) ; Jade, propre au
     * vestiaire, est créée dans Famille par le contrat d'import (VDE-03, §3.6).
     */
    private function creerEnfants(ContexteDemo $c, Utilisateur $gestionnaire, Utilisateur $parent, Utilisateur $admin): void
    {
        foreach ($this->referentiel->visibles($gestionnaire) as $enfant) {
            $cle = ['Léa' => 'lea', 'Tom' => 'tom'][$enfant->prenom] ?? null;
            if (null !== $cle) {
                $this->enfants[$cle] = $enfant->id;
            }
        }
        $this->enfants['jade'] = $this->import->creer(new EnfantAImporter('Jade', $c->jour('-10 months'), null, true, null, true, [$gestionnaire->id, $admin->id]), $gestionnaire);
        foreach (['lea', 'tom'] as $cle) {
            if (!isset($this->enfants[$cle])) {
                throw new \LogicException('Enfant de démo de Famille introuvable : '.$cle);
            }
        }
        $this->portee->fixer($gestionnaire);
    }

    /** @param array<string, Utilisateur> $foyers */
    private function creerVetements(array $foyers): void
    {
        foreach (self::VETEMENTS as $cle => [$nom, $enfant, $categorie, $taille, $age, $marque, $couleur, $etat, $proprietaire, $image, $teinte]) {
            $auteur = $foyers[$proprietaire];
            [$code, $erreurs] = $this->gestionVetements->creer([
                'nom' => $nom, 'enfant_id' => (string) $this->enfants[$enfant], 'categorie_id' => $this->valeur('categorie', $categorie), 'taille_id' => $this->valeur('taille', $taille),
                'age_id' => $this->valeur('age', $age), 'marque_id' => $this->valeur('marque', $marque), 'couleur_id' => $this->valeur('couleur', $couleur),
                'etat_id' => $this->valeur('etat', $etat), 'proprietaire_id' => (string) $auteur->id, 'description' => 'Vêtement de démonstration.',
            ], $auteur);
            if (null === $code) {
                throw new \LogicException('Vêtement de démo refusé : '.$cle.' '.json_encode($erreurs));
            }
            $fiche = $this->vetementDepot->parCode($code) ?? throw new \LogicException('Vêtement de démo introuvable : '.$cle);
            $chemin = ImagesVetements::png($image, $teinte);
            try {
                $this->photos->ajouter(GestionVetements::TYPE, (int) $fiche['id'], $code, ['tmp_name' => $chemin, 'name' => $cle.'.png', 'error' => UPLOAD_ERR_OK, 'size' => (int) filesize($chemin)], $auteur, false);
            } finally {
                @unlink($chemin);
            }
            $this->vetements[$cle] = $fiche;
        }
    }

    private function creerRegroupements(Utilisateur $parent, Utilisateur $gestionnaire): void
    {
        foreach ([
            ['ensemble', 'Tenue de ski', 'Pour les vacances à la montagne.', ['combinaison', 'bonnet', 'echarpe'], $parent, 'cintre', '#0e7490'],
            ['ensemble', 'Tenue de rentrée', null, ['marinière', 'jean', 'baskets'], $gestionnaire, 'cintre', '#be185d'],
            ['lot', 'Sac du week-end', 'Ce qui part chez l\'autre parent le vendredi.', ['pyjama', 'doudoune'], $parent, 'sac', '#2f6f5e'],
            ['lot', 'Carton 4 ans', 'Vêtements à ressortir l\'an prochain.', ['bottes'], $gestionnaire, 'carton', '#9a4d00'],
        ] as [$type, $nom, $description, $contenu, $auteur, $image, $teinte]) {
            [$code] = $this->regroupements->creer(TypeRegroupement::from($type), ['nom' => $nom, 'description' => $description], $auteur);
            $groupe = $this->regroupementDepot->parCode((string) $code) ?? throw new \LogicException('Regroupement de démo introuvable.');
            $this->regroupements->ajouter((int) $groupe['id'], array_map(fn (string $c): int => $this->id($c), $contenu), $auteur);
            $chemin = ImagesVetements::png($image, $teinte);
            try {
                $this->regroupements->remplacerPhoto($groupe, ['tmp_name' => $chemin, 'name' => $image.'.png', 'error' => UPLOAD_ERR_OK, 'size' => (int) filesize($chemin)], $auteur, false);
            } finally {
                @unlink($chemin);
            }
        }
    }

    private function creerPrets(ContexteDemo $c, Utilisateur $parent, Utilisateur $gestionnaire, Utilisateur $admin): void
    {
        // En cours, chez l'autre parent, retour dans une semaine.
        $this->prets->preter([$this->id('marinière'), $this->id('jean')], $gestionnaire->id, $c->jour('+7 days'), 'Pour la semaine de garde.', $parent);
        // En retard.
        $lot = $this->prets->preter([$this->id('doudoune')], $admin->id, $c->jour('-3 days'), null, $parent);
        $this->connexion->pdo()->prepare('UPDATE vestiaire_enfants_prets SET prete_le = UTC_TIMESTAMP() - INTERVAL 20 DAY WHERE lot_pret = :lot')->execute(['lot' => $lot]);
        // Rendu.
        $rendu = $this->prets->preter([$this->id('pull_rose')], $parent->id, $c->jour('-10 days'), null, $gestionnaire);
        $pret = (int) $this->connexion->pdo()->query("SELECT id FROM vestiaire_enfants_prets WHERE lot_pret = '{$rendu}'")->fetchColumn();
        $this->prets->rendre([$pret], $gestionnaire, false);
        // Retour signalé par l'emprunteur, à valider par le propriétaire.
        $signale = $this->prets->preter([$this->id('pyjama')], $parent->id, $c->jour('+2 days'), null, $gestionnaire);
        $pret = (int) $this->connexion->pdo()->query("SELECT id FROM vestiaire_enfants_prets WHERE lot_pret = '{$signale}'")->fetchColumn();
        $this->prets->signalerRetour([$pret], 'Rendu dans le sac du week-end.', $parent, false);
    }

    private function valeur(string $liste, string $libelle): string
    {
        return '' === $libelle ? '' : (string) ($this->valeurs[$liste.'|'.$libelle] ?? throw new \LogicException('Valeur de démo absente : '.$liste.' '.$libelle));
    }

    private function id(string $cle): int
    {
        return (int) $this->vetements[$cle]['id'];
    }

    /** @return array<string, mixed> */
    private function fiche(string $cle): array
    {
        return $this->vetementDepot->parId($this->id($cle)) ?? throw new \LogicException('Vêtement de démo introuvable : '.$cle);
    }
}
