<?php

declare(strict_types=1);

namespace Blobora\Modules\Sco\Demo;

use Blobora\Core\Domain\Demo\ContexteDemo;
use Blobora\Core\Domain\Demo\JeuDemoInterface;
use Blobora\Core\Domain\Enfant\Enfant;
use Blobora\Core\Domain\Enfant\EnfantsInterface;
use Blobora\Core\Domain\Securite\Role;
use Blobora\Core\Domain\Securite\Utilisateur;
use Blobora\Core\Infrastructure\Persistence\Connexion;
use Blobora\Core\Infrastructure\Persistence\ListeDepot;
use Blobora\Core\Service\PhotoService;
use Blobora\Modules\Sco\Domain\CodePublic;
use Blobora\Modules\Sco\Domain\SemaineAlternee;
use Blobora\Modules\Sco\Infrastructure\AnneeDepot;
use Blobora\Modules\Sco\Infrastructure\CreneauDepot;
use Blobora\Modules\Sco\Infrastructure\DevoirDepot;
use Blobora\Modules\Sco\Infrastructure\InscriptionDepot;
use Blobora\Modules\Sco\Infrastructure\JourneeDepot;
use Blobora\Modules\Sco\Infrastructure\LienDepot;
use Blobora\Modules\Sco\Infrastructure\PhotoClasseDepot;
use Blobora\Modules\Sco\Infrastructure\SortieDepot;
use Blobora\Modules\Sco\Service\GestionInscriptions;
use Blobora\Modules\Sco\Service\GestionPhotosClasse;
use Blobora\Modules\Sco\Service\GestionSorties;

/**
 * Démonstration de Vie scolaire (SPECIFICATION §12) : avec les deux premiers enfants de
 * démonstration du module Famille, une inscription en CE2 sans alternance et une en 5e B
 * avec semaines A et B ; une semaine de cours, trois devoirs dont un fait, une fourniture
 * pour demain et un professeur absent.
 */
final class JeuDemoSco implements JeuDemoInterface
{
    /** Créneaux : jour, début, fin, matière (code), semaine. */
    private const CE2 = [
        [1, '08:30', '10:00', 'francais', 'toutes'], [1, '10:15', '11:45', 'mathematiques', 'toutes'], [1, '13:30', '16:30', 'sciences', 'toutes'],
        [2, '08:30', '10:00', 'mathematiques', 'toutes'], [2, '10:15', '11:45', 'anglais', 'toutes'], [2, '13:30', '16:30', 'eps', 'toutes'],
        [4, '08:30', '10:00', 'francais', 'toutes'], [4, '10:15', '11:45', 'histoire_geo', 'toutes'], [4, '13:30', '16:30', 'arts', 'toutes'],
        [5, '08:30', '10:00', 'mathematiques', 'toutes'], [5, '10:15', '11:45', 'francais', 'toutes'], [5, '13:30', '16:30', 'musique', 'toutes'],
    ];

    private const CINQUIEME = [
        [1, '08:00', '09:00', 'mathematiques', 'toutes'], [1, '09:00', '10:00', 'francais', 'toutes'], [1, '10:15', '12:15', 'eps', 'toutes'], [1, '14:00', '15:00', 'anglais', 'toutes'],
        [2, '08:00', '09:00', 'histoire_geo', 'toutes'], [2, '09:00', '10:00', 'sciences', 'A'], [2, '09:00', '10:00', 'technologie', 'B'], [2, '10:15', '11:15', 'francais', 'toutes'], [2, '14:00', '16:00', 'langue_2', 'toutes'],
        [3, '08:00', '10:00', 'mathematiques', 'toutes'], [3, '10:15', '11:15', 'musique', 'toutes'],
        [4, '08:00', '09:00', 'anglais', 'toutes'], [4, '09:00', '11:00', 'francais', 'toutes'], [4, '14:00', '16:00', 'arts', 'A'], [4, '14:00', '16:00', 'emc', 'B'],
        [5, '08:00', '09:00', 'sciences', 'toutes'], [5, '09:00', '10:00', 'mathematiques', 'toutes'], [5, '10:15', '12:15', 'histoire_geo', 'toutes'],
    ];

    public function __construct(
        private readonly EnfantsInterface $enfants,
        private readonly AnneeDepot $annees,
        private readonly InscriptionDepot $inscriptions,
        private readonly CreneauDepot $creneaux,
        private readonly DevoirDepot $devoirs,
        private readonly JourneeDepot $journee,
        private readonly ListeDepot $listes,
        private readonly LienDepot $liensScolaires,
        private readonly SortieDepot $sorties,
        private readonly PhotoService $photos,
        private readonly PhotoClasseDepot $photosClasse,
        private readonly Connexion $connexion,
    ) {
    }

    public function charger(ContexteDemo $c): void
    {
        if (!$this->enfants->disponible()) {
            return;
        }
        $gestionnaire = $c->compte(Role::Gestionnaire);
        $parent = $c->compte(Role::Contributeur);
        $enfants = array_values(array_filter($this->enfants->visibles($gestionnaire), static fn ($e): bool => $e->actif));
        if ([] === $enfants) {
            return;
        }
        $pdo = $this->connexion->pdo();
        $aujourdhui = $c->aujourdhui;
        $annee = $this->annees->duJour($aujourdhui->format('Y-m-d'));
        if (null === $annee) {
            // Année de démonstration du 25 août au 24 août suivant : elle contient toujours aujourd'hui.
            $debut = $aujourdhui->format('m-d') >= '08-25' ? (int) $aujourdhui->format('Y') : (int) $aujourdhui->format('Y') - 1;
            $annee = ['libelle' => $debut.'-'.($debut + 1), 'debut' => $debut.'-08-25', 'fin' => ($debut + 1).'-08-24'];
            if ($this->annees->chevauche($annee['debut'], $annee['fin'])) {
                return;
            }
            $id = $this->annees->creer($annee);
            $pdo->prepare('UPDATE sco_annees SET is_demo = 1 WHERE id = :id')->execute(['id' => $id]);
            $annee = ['id' => $id];
        }
        foreach ([[$enfants[0], 'ce2', 'CE2 B', false, self::CE2], [$enfants[1] ?? null, '5e', '5e B', true, self::CINQUIEME]] as [$enfant, $niveau, $classe, $alternance, $grille]) {
            if (null !== $enfant && !$this->inscriptions->existe($enfant->id, (int) $annee['id'])) {
                $this->inscrire($enfant->id, (int) $annee['id'], $parent->id, $niveau, $classe, $alternance, $grille, $aujourdhui);
            }
        }
        if (0 === (int) $pdo->query('SELECT COUNT(*) FROM sco_liens WHERE is_demo = 1')->fetchColumn()) {
            // Liens scolaires : adresses fictives (example.org) ; renvois vers des entrées KeePass, jamais de mot de passe.
            $cinquieme = $this->valeur(GestionInscriptions::NIVEAUX, '5e');
            foreach ([['ENT du collège', 'https://ent.example.org', 'Scolarité/ENT collège', 10, [$cinquieme]],
                ['Vie scolaire en ligne', 'https://notes.example.org', 'Scolarité/Notes et absences', 20, []],
                ['Menus de la cantine', 'https://cantine.example.org/menus', null, 30, []]] as [$titre, $adresse, $renvoi, $ordre, $niveaux]) {
                $this->liensScolaires->creer(CodePublic::generer(), ['titre' => $titre, 'adresse' => $adresse, 'renvoi' => $renvoi, 'ordre' => $ordre], $niveaux, [], $parent->id, true);
            }
        }
        $this->marquer([$parent->id]);
        $this->photoDeClasse($enfants[0], (int) $annee['id'], $parent, $aujourdhui);
        $this->marquer([$parent->id]);
    }

    /** Photo de classe de démonstration (CE2) : l'enfant, deux camarades, une ATSEM et un visage encore à identifier. */
    private function photoDeClasse(Enfant $enfant, int $anneeId, Utilisateur $auteur, \DateTimeImmutable $aujourdhui): void
    {
        $inscription = $this->inscriptions->duJour([$enfant->id], $aujourdhui->format('Y-m-d'))[$enfant->id] ?? null;
        if (null === $inscription || [] !== $this->photosClasse->idsDeDemonstration()) {
            return;
        }
        $code = CodePublic::generer();
        $id = $this->photosClasse->creer($code, $anneeId, ['titre' => 'Photo de classe '.$inscription['classe'], 'jour' => $aujourdhui->modify('-20 days')->format('Y-m-d')], $auteur->id, true);
        $this->photosClasse->lier($id, [(int) $inscription['id']], true);
        $chemin = ImagePhotoClasse::png();
        try {
            $this->photos->ajouter(GestionPhotosClasse::TYPE, $id, $code, ['tmp_name' => $chemin, 'name' => 'photo-de-classe.png', 'error' => UPLOAD_ERR_OK, 'size' => (int) filesize($chemin)], $auteur, false);
        } finally {
            @unlink($chemin);
        }
        $p = ImagePhotoClasse::POSITIONS;
        $vide = ['type' => null, 'enfant_id' => null, 'tiers_id' => null, 'prenom' => null, 'nom' => null, 'role' => null];
        foreach ([[$p[6], ['type' => 'enfant', 'enfant_id' => $enfant->id]], [$p[5], ['type' => 'camarade', 'prenom' => 'Jules', 'nom' => 'Martin']],
            [$p[7], ['type' => 'camarade', 'prenom' => 'Inès', 'nom' => 'Petit']], [$p[0], ['type' => 'adulte', 'prenom' => 'Sophie', 'nom' => 'Durand', 'role' => 'atsem']],
            [$p[11], []]] as [[$x, $y], $qui]) {
            $this->photosClasse->ajouterRepere($id, ['x' => $x, 'y' => $y] + $qui + $vide, true);
        }
    }

    public function donneesReelles(): array
    {
        return ['sco.demo.reelles.inscriptions' => (int) $this->connexion->pdo()->query('SELECT COUNT(*) FROM sco_inscriptions WHERE is_demo = 0')->fetchColumn(),
            'sco.demo.reelles.liens' => (int) $this->connexion->pdo()->query('SELECT COUNT(*) FROM sco_liens WHERE is_demo = 0')->fetchColumn()];
    }

    public function marquer(array $comptes): void
    {
        $in = [] === $comptes ? '0' : implode(', ', array_map('intval', $comptes));
        $pdo = $this->connexion->pdo();
        $pdo->exec("UPDATE sco_inscriptions SET is_demo = 1 WHERE is_demo = 0 AND cree_par IN ({$in})");
        $pdo->exec("UPDATE sco_liens SET is_demo = 1 WHERE is_demo = 0 AND cree_par IN ({$in})");
        foreach (['sco_creneaux', 'sco_devoirs', 'sco_fournitures', 'sco_signalements', 'sco_sorties'] as $table) {
            $pdo->exec("UPDATE `{$table}` x JOIN sco_inscriptions i ON i.id = x.inscription_id SET x.is_demo = 1 WHERE i.is_demo = 1");
        }
        // Photos des souvenirs de démonstration : GestionDemo les détache dans sa transaction et efface les fichiers après validation.
        $this->photos->marquerDemo(GestionSorties::TYPE, $this->sorties->idsDeDemonstration());
        // Photo de classe de démonstration : toutes ses inscriptions le sont (une photo qui porte aussi une inscription réelle reste réelle).
        $pdo->exec('UPDATE sco_photos_classe p SET p.is_demo = 1 WHERE EXISTS (SELECT 1 FROM sco_photos_classe_inscriptions pi JOIN sco_inscriptions i ON i.id = pi.inscription_id
            WHERE pi.photo_id = p.id AND i.is_demo = 1) AND NOT EXISTS (SELECT 1 FROM sco_photos_classe_inscriptions pi JOIN sco_inscriptions i ON i.id = pi.inscription_id
            WHERE pi.photo_id = p.id AND i.is_demo = 0)');
        $pdo->exec('UPDATE sco_photos_classe_inscriptions pi JOIN sco_photos_classe p ON p.id = pi.photo_id SET pi.is_demo = 1 WHERE p.is_demo = 1');
        $pdo->exec('UPDATE sco_photos_classe_reperes r JOIN sco_photos_classe p ON p.id = r.photo_id SET r.is_demo = 1 WHERE p.is_demo = 1');
        $this->photos->marquerDemo(GestionPhotosClasse::TYPE, $this->photosClasse->idsDeDemonstration());
    }

    public function liens(array $tiersDemo): array
    {
        $in = [] === $tiersDemo ? '0' : implode(', ', array_map('intval', $tiersDemo));

        return [
            // Une inscription réelle dans une année de démo, ou avec un établissement ou un enseignant de démo.
            ['cle' => 'sco.demo.liens.inscriptions', 'nombre' => (int) $this->connexion->pdo()->query("SELECT COUNT(*) FROM sco_inscriptions i JOIN sco_annees a ON a.id = i.annee_id
                WHERE i.is_demo = 0 AND (a.is_demo = 1 OR i.etablissement_id IN ({$in}) OR i.enseignant_id IN ({$in}))")->fetchColumn()],
        ];
    }

    public function supprimer(): void
    {
        $pdo = $this->connexion->pdo();
        $pdo->exec('DELETE FROM sco_photos_classe WHERE is_demo = 1');
        $pdo->exec('DELETE FROM sco_inscriptions WHERE is_demo = 1');
        $pdo->exec('DELETE FROM sco_liens WHERE is_demo = 1');
        foreach (['sco_sorties', 'sco_devoirs', 'sco_fournitures', 'sco_signalements', 'sco_creneaux', 'sco_acces_enfants'] as $table) {
            $pdo->exec("DELETE FROM `{$table}` WHERE is_demo = 1");
        }
        $pdo->exec('DELETE a FROM sco_annees a WHERE a.is_demo = 1 AND NOT EXISTS (SELECT 1 FROM sco_inscriptions i WHERE i.annee_id = a.id)');
    }

    public function apresSuppression(): void
    {
    }

    /**
     * Une inscription de démonstration, sa grille, trois devoirs, une fourniture ; en CE2 une sortie, en 5e un professeur absent demain.
     *
     * @param list<array{0: int, 1: string, 2: string, 3: string, 4: string}> $grille
     */
    private function inscrire(int $enfantId, int $anneeId, int $auteur, string $niveau, string $classe, bool $alternance, array $grille, \DateTimeImmutable $aujourdhui): void
    {
        $demain = $aujourdhui->modify('+1 day')->format('Y-m-d');
        $inscription = $this->inscriptions->creer(CodePublic::generer(), $enfantId, ['annee_id' => $anneeId, 'niveau_id' => $this->valeur(GestionInscriptions::NIVEAUX, $niveau),
            'classe' => $classe, 'etablissement_id' => null, 'enseignant_id' => null, 'alternance' => $alternance ? 1 : 0,
            'semaine_a' => $alternance ? SemaineAlternee::lundi($aujourdhui)->format('Y-m-d') : null], $auteur);
        foreach ($grille as [$jour, $debut, $fin, $matiere, $semaine]) {
            $this->creneaux->creer($inscription, ['jour' => $jour, 'debut' => $debut, 'fin' => $fin, 'matiere_id' => $this->valeur(GestionInscriptions::MATIERES, $matiere),
                'salle' => $alternance ? 'Salle '.(100 + $jour * 10) : null, 'enseignant_id' => null, 'semaine' => $semaine]);
        }
        $math = $this->valeur(GestionInscriptions::MATIERES, 'mathematiques');
        $francais = $this->valeur(GestionInscriptions::MATIERES, 'francais');
        $this->devoirs->creer($inscription, ['matiere_id' => $math, 'consigne' => 'Exercices 3 et 4 page 52', 'echeance' => $demain], $auteur);
        $fait = $this->devoirs->creer($inscription, ['matiere_id' => $francais, 'consigne' => 'Apprendre la poésie (deux strophes)', 'echeance' => $demain], $auteur);
        $this->devoirs->cocher($fait, 1, $auteur);
        $this->devoirs->creer($inscription, ['matiere_id' => $francais, 'consigne' => 'Lire le chapitre 4', 'echeance' => $aujourdhui->modify('+4 days')->format('Y-m-d')], $auteur);
        $this->journee->creerFourniture($inscription, ['jour' => $demain, 'fourniture_id' => $this->valeur(GestionInscriptions::FOURNITURES, $alternance ? 'compas' : 'eps'),
            'libelle' => null, 'commentaire' => null], $auteur);
        if (!$alternance) {
            // Sortie de démonstration : dans six jours, réponse attendue dans deux jours.
            $this->sorties->creer(CodePublic::generer(), $inscription, ['titre' => 'Ferme pédagogique', 'jour' => $aujourdhui->modify('+6 days')->format('Y-m-d'),
                'depart' => '08:30', 'retour' => '16:30', 'lieu' => 'Ferme de démonstration', 'lien' => null, 'materiel' => 'Pique-nique, casquette, bottes',
                'cout' => '8.00', 'reponse_avant' => $aujourdhui->modify('+2 days')->format('Y-m-d'), 'commentaire' => null], $auteur);
        }
        if ($alternance) {
            $this->journee->creerSignalement($inscription, ['jour' => $demain, 'type' => 'absent', 'debut' => '08:00', 'fin' => '09:00', 'arrivee' => null, 'sortie' => null,
                'commentaire' => 'Message du collège sur l\'ENT'], $auteur);
        }
    }

    private function valeur(string $liste, string $code): int
    {
        return $this->listes->valeurParCode($liste, $code)->id ?? throw new \LogicException('Valeur de démo absente : '.$liste.'.'.$code);
    }
}
