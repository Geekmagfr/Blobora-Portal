<?php

declare(strict_types=1);

namespace Blobora\Tests\Integration\Vestiaire_enfants;

use Blobora\Core\Domain\Securite\Role;
use Blobora\Modules\Vestiaire_enfants\Domain\Palette;
use Blobora\Modules\Vestiaire_enfants\Module as ModuleVestiaire;
use Blobora\Tests\Integration\Stock\StockInstalle;
use Blobora\Tests\Support\Navigateur;

/**
 * ACCEPTANCE_TESTS phase 55 — module Blobora: Vestiaire des enfants (modules/vestiaire_enfants/SPECIFICATION.md) :
 * foyers et listes, vêtements, prêt et retour en deux temps, demandes entre foyers,
 * lots exclusifs, corbeille, consultation publique, droits, démonstration.
 */
final class VestiaireEnfantsTest extends StockInstalle
{
    private int $maman;

    private int $papa;

    private int $enfant;

    protected function modulesInstalles(): array
    {
        return [new ModuleVestiaire()];
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->maman = $this->creerCompte('maman', Role::Contributeur);
        $this->papa = $this->creerCompte('papa', Role::Contributeur);
        $this->creerCompte('lea', Role::Lecteur);
        $gestion = $this->gestionnaire('/admin/vestiaire-enfants');
        foreach ([$this->maman => Palette::COULEURS[0], $this->papa => Palette::COULEURS[1]] as $compte => $couleur) {
            self::assertSame(303, $gestion->post('/admin/vestiaire-enfants/foyers', ['utilisateur' => (string) $compte, 'couleur' => $couleur], true, '/admin/vestiaire-enfants')->statut());
        }
        self::assertSame(2, $this->nombre('SELECT COUNT(*) FROM vestiaire_enfants_foyers'));
        $gestion->post('/vestiaire-enfants/enfants', ['prenom' => 'Lina', 'date_naissance' => '2022-03-14', 'foyers' => [(string) $this->maman, (string) $this->papa], 'actif' => '1'],
            true, '/vestiaire-enfants/enfants/nouveau');
        $this->enfant = $this->nombre("SELECT id FROM vestiaire_enfants_enfants WHERE prenom = 'Lina'");
        $gestion->post('/admin/vestiaire-enfants/listes/categorie', ['valeurs' => 'T-shirts, Pantalons, t-shirts', 'grille' => 'vetements'], true, '/admin/vestiaire-enfants/listes/categorie');
        $gestion->post('/admin/vestiaire-enfants/listes/taille', ['valeurs' => '3 ans, 4 ans', 'grille' => 'vetements'], true, '/admin/vestiaire-enfants/listes/taille');
        self::assertSame(2, $this->nombre("SELECT COUNT(*) FROM vestiaire_enfants_valeurs WHERE liste = 'categorie'"), 'doublon ignoré');
    }

    private function connecte(string $identifiant, string $ip, string $page = '/vestiaire-enfants'): Navigateur
    {
        $nav = $this->navigateur(ip: $ip);
        $nav->connecter($identifiant, self::MOT_DE_PASSE);
        $nav->oublierJeton();
        $nav->get($page);

        return $nav;
    }

    private function valeur(string $liste, string $libelle): int
    {
        return $this->nombre('SELECT id FROM vestiaire_enfants_valeurs WHERE liste = ? AND libelle = ?', [$liste, $libelle]);
    }

    /** Crée un vêtement appartenant à $proprietaire et renvoie son code. */
    private function vetement(Navigateur $nav, string $nom, int $proprietaire): string
    {
        $reponse = $nav->post('/vestiaire-enfants/vetements', ['nom' => $nom, 'enfant_id' => (string) $this->enfant, 'categorie_id' => (string) $this->valeur('categorie', 'T-shirts'),
            'taille_id' => (string) $this->valeur('taille', '4 ans'), 'proprietaire_id' => (string) $proprietaire], true, '/vestiaire-enfants/vetements/nouveau');
        self::assertSame(303, $reponse->statut(), self::texte($reponse->corps()));

        return (string) $this->ligne('SELECT code FROM vestiaire_enfants_vetements WHERE nom = ?', [$nom])['code'];
    }

    private function localisation(string $code): int
    {
        return $this->nombre('SELECT localisation_id FROM vestiaire_enfants_vetements WHERE code = ?', [$code]);
    }

    public function testPretEtRetourEnDeuxTemps(): void
    {
        $maman = $this->connecte('maman', '192.0.2.150');
        $code = $this->vetement($maman, 'T-shirt dinosaure', $this->maman);
        self::assertSame($this->maman, $this->localisation($code), 'par défaut chez le propriétaire');
        self::assertStringContainsString('T-shirt dinosaure', self::texte($maman->get('/vestiaire-enfants/vetements/'.$code)->corps()));

        $reponse = $maman->post('/vestiaire-enfants/prets', ['v' => [$code], 'emprunteur' => (string) $this->papa, 'retour_prevu' => ''], true, '/vestiaire-enfants/prets/nouveau?v='.$code);
        self::assertSame(303, $reponse->statut(), self::texte($reponse->corps()));
        $lot = substr((string) $reponse->entete('Location'), \strlen('/vestiaire-enfants/prets/'));
        self::assertSame($this->papa, $this->localisation($code), 'chez l\'emprunteur pendant le prêt');
        self::assertSame(409, $maman->post('/vestiaire-enfants/prets', ['v' => [$code], 'emprunteur' => (string) $this->papa], true, '/vestiaire-enfants/prets/nouveau?v='.$code)->statut(), 'déjà prêté');
        $pret = $this->nombre("SELECT id FROM vestiaire_enfants_prets WHERE statut = 'actif'");

        // L'emprunteur signale, sans pouvoir valider lui-même.
        $papa = $this->connecte('papa', '192.0.2.151', '/vestiaire-enfants/prets/'.$lot);
        $papa->post('/vestiaire-enfants/prets/'.$lot.'/rendre', ['pret' => [(string) $pret]], true, '/vestiaire-enfants/prets/'.$lot);
        self::assertSame('actif', $this->ligne('SELECT statut FROM vestiaire_enfants_prets WHERE id = ?', [$pret])['statut'], 'l\'emprunteur ne valide pas');
        $papa->post('/vestiaire-enfants/prets/'.$lot.'/signaler', ['pret' => [(string) $pret]], true, '/vestiaire-enfants/prets/'.$lot);
        self::assertNotNull($this->ligne('SELECT retour_signale_le FROM vestiaire_enfants_prets WHERE id = ?', [$pret])['retour_signale_le']);

        // « Pas reçu » remet le prêt en cours ; puis le propriétaire valide.
        $maman->get('/vestiaire-enfants/prets/'.$lot);
        $maman->post('/vestiaire-enfants/prets/'.$lot.'/refuser', ['pret' => [(string) $pret]], true, '/vestiaire-enfants/prets/'.$lot);
        self::assertNull($this->ligne('SELECT retour_signale_le FROM vestiaire_enfants_prets WHERE id = ?', [$pret])['retour_signale_le']);
        $maman->post('/vestiaire-enfants/prets/'.$lot.'/rendre', ['pret' => [(string) $pret]], true, '/vestiaire-enfants/prets/'.$lot);
        self::assertSame('rendu', $this->ligne('SELECT statut FROM vestiaire_enfants_prets WHERE id = ?', [$pret])['statut']);
        self::assertSame($this->maman, $this->localisation($code), 'revenu chez le prêteur');
        self::assertSame(['pret', 'retour_signale', 'retour_conteste', 'retour'], array_column($this->pdo->query(
            "SELECT type_evenement FROM journal WHERE entite_type = 'vestiaire_enfants.vetement' AND type_evenement IN ('pret', 'retour_signale', 'retour_conteste', 'retour') ORDER BY id")->fetchAll(\PDO::FETCH_ASSOC), 'type_evenement'));
        self::assertSame(['creation', 'pret', 'retour'], array_column($this->pdo->query('SELECT type FROM vestiaire_enfants_mouvements ORDER BY id')->fetchAll(\PDO::FETCH_ASSOC), 'type'));
    }

    public function testDemandeEntreFoyersEtLotsExclusifs(): void
    {
        $maman = $this->connecte('maman', '192.0.2.152');
        $manteau = $this->vetement($maman, 'Manteau', $this->maman);
        $papa = $this->connecte('papa', '192.0.2.153', '/vestiaire-enfants/demandes/nouvelle?v='.$manteau);
        $reponse = $papa->post('/vestiaire-enfants/demandes', ['v' => [$manteau], 'date_souhaitee' => (new \DateTimeImmutable('+3 days'))->format('Y-m-d'), 'message' => 'Pour samedi'],
            true, '/vestiaire-enfants/demandes/nouvelle?v='.$manteau);
        self::assertSame(303, $reponse->statut(), self::texte($reponse->corps()));
        $demande = substr((string) $reponse->entete('Location'), \strlen('/vestiaire-enfants/demandes/'));
        self::assertSame(1, $this->nombre("SELECT COUNT(*) FROM vestiaire_enfants_demandes WHERE statut = 'attente'"));
        self::assertSame(403, $this->connecte('lea', '192.0.2.154')->get('/vestiaire-enfants/demandes/'.$demande)->statut(), 'un lecteur ne voit pas les demandes');

        $maman->get('/vestiaire-enfants/demandes/'.$demande);
        $maman->post('/vestiaire-enfants/demandes/'.$demande.'/accepter', [], true, '/vestiaire-enfants/demandes/'.$demande);
        $maman->post('/vestiaire-enfants/demandes/'.$demande.'/apporter', [], true, '/vestiaire-enfants/demandes/'.$demande);
        self::assertSame('apportee', $this->ligne('SELECT statut FROM vestiaire_enfants_demandes')['statut']);
        self::assertSame($this->papa, $this->localisation($manteau), 'apporté chez le demandeur');

        // Un vêtement n'est que dans un seul lot à la fois ; il peut être dans plusieurs ensembles.
        $maman->get('/vestiaire-enfants/regrouper?v='.$manteau);
        foreach (['lot' => 'Sac du week-end', 'ensemble' => 'Tenue d\'hiver'] as $type => $nom) {
            self::assertSame(303, $maman->post('/vestiaire-enfants/regrouper', ['v' => [$manteau], 'regroupement' => 'nouveau:'.$type, 'nom' => $nom], true, '/vestiaire-enfants/regrouper?v='.$manteau)->statut());
        }
        self::assertSame(303, $maman->post('/vestiaire-enfants/regrouper', ['v' => [$manteau], 'regroupement' => 'nouveau:lot', 'nom' => 'Valise'], true, '/vestiaire-enfants/regrouper?v='.$manteau)->statut());
        self::assertSame(['Tenue d\'hiver', 'Valise'], array_column($this->pdo->query(
            'SELECT r.nom FROM vestiaire_enfants_regroupements_vetements rv JOIN vestiaire_enfants_regroupements r ON r.id = rv.regroupement_id ORDER BY r.nom')->fetchAll(\PDO::FETCH_ASSOC), 'nom'), 'sorti du sac');
        self::assertSame(1, $this->nombre("SELECT COUNT(*) FROM journal WHERE type_evenement = 'lot_quitte'"));

        // Déplacer tout le lot.
        $valise = (string) $this->ligne("SELECT code FROM vestiaire_enfants_regroupements WHERE nom = 'Valise'")['code'];
        $maman->get('/vestiaire-enfants/lots/'.$valise);
        $maman->post('/vestiaire-enfants/lots/'.$valise.'/deplacer', ['foyer' => (string) $this->maman], true, '/vestiaire-enfants/lots/'.$valise);
        self::assertSame($this->maman, $this->localisation($manteau));
    }

    public function testDroitsCorbeilleEtConsultationPublique(): void
    {
        $lea = $this->connecte('lea', '192.0.2.155');
        foreach (['/vestiaire-enfants', '/vestiaire-enfants/vetements', '/vestiaire-enfants/prets', '/vestiaire-enfants/ensembles', '/vestiaire-enfants/lots'] as $page) {
            self::assertSame(200, $lea->get($page)->statut(), $page);
        }
        self::assertSame(403, $lea->get('/vestiaire-enfants/vetements/nouveau')->statut());
        self::assertSame(403, $lea->get('/admin/vestiaire-enfants')->statut());
        self::assertSame(403, $lea->post('/vestiaire-enfants/vetements', ['nom' => 'Interdit', 'enfant_id' => (string) $this->enfant], true, '/vestiaire-enfants')->statut(), 'vérifié côté serveur');
        self::assertSame(0, $this->nombre('SELECT COUNT(*) FROM vestiaire_enfants_vetements'));

        $maman = $this->connecte('maman', '192.0.2.156');
        $code = $this->vetement($maman, 'Pull rayé', $this->maman);
        // Rien n'est publié par défaut.
        $anonyme = $this->navigateur(ip: '192.0.2.157');
        self::assertNotSame(200, $anonyme->get('/public/vestiaire-enfants/vetements/'.$code)->statut());
        self::assertSame(302, $anonyme->get('/ve/v/'.$code)->statut(), 'lien court : connexion demandée');

        $maman->post('/vestiaire-enfants/vetements/'.$code.'/corbeille', [], true, '/vestiaire-enfants/vetements/'.$code);
        self::assertNotNull($this->ligne('SELECT supprime_le FROM vestiaire_enfants_vetements WHERE code = ?', [$code])['supprime_le']);
        self::assertStringContainsString('0 vêtement(s)', self::texte($maman->get('/vestiaire-enfants/vetements')->corps()), 'retiré de la liste');
        $gestion = $this->gestionnaire('/corbeille');
        self::assertStringContainsString('Pull rayé', self::texte($gestion->get('/corbeille')->corps()));
    }

    public function testUnParentGereLesEnfantsDeSonFoyer(): void
    {
        $this->creerCompte('mamie', Role::Contributeur);
        $papa = $this->connecte('papa', '192.0.2.160', '/vestiaire-enfants/enfants');
        self::assertStringContainsString('Lina', self::texte($papa->get('/vestiaire-enfants/enfants')->corps()));

        // Ajout : son foyer doit rester coché.
        self::assertSame(422, $papa->post('/vestiaire-enfants/enfants', ['prenom' => 'Noé', 'foyers' => [(string) $this->maman]], true, '/vestiaire-enfants/enfants/nouveau')->statut());
        self::assertSame(303, $papa->post('/vestiaire-enfants/enfants', ['prenom' => 'Noé', 'foyers' => [(string) $this->papa]], true, '/vestiaire-enfants/enfants/nouveau')->statut());
        $noe = $this->nombre("SELECT id FROM vestiaire_enfants_enfants WHERE prenom = 'Noé'");
        self::assertSame(1, $this->nombre("SELECT COUNT(*) FROM journal WHERE entite_type = 'vestiaire_enfants.enfant' AND type_evenement = 'creation' AND entite_id = ?", [$noe]));

        // Un enfant d'un autre foyer n'existe pas pour lui ; la maman ne voit pas Noé.
        $maman = $this->connecte('maman', '192.0.2.161', '/vestiaire-enfants/enfants');
        self::assertStringNotContainsString('Noé', self::texte($maman->get('/vestiaire-enfants/enfants')->corps()));
        self::assertSame(404, $maman->get('/vestiaire-enfants/enfants/'.$noe)->statut());
        self::assertSame(404, $maman->post('/vestiaire-enfants/enfants/'.$noe.'/corbeille', ['version' => '1'], true, '/vestiaire-enfants/enfants')->statut());

        // Un contributeur qui n'est pas un foyer ne gère aucun enfant ; un lecteur n'a pas accès.
        $mamie = $this->connecte('mamie', '192.0.2.162', '/vestiaire-enfants/enfants');
        self::assertStringContainsString('pas un foyer du vestiaire', self::texte($mamie->get('/vestiaire-enfants/enfants')->corps()));
        self::assertSame(403, $mamie->get('/vestiaire-enfants/enfants/nouveau')->statut());
        self::assertSame(403, $this->connecte('lea', '192.0.2.163')->get('/vestiaire-enfants/enfants')->statut());

        // Archiver (un parent peut), puis corbeille seulement sans vêtement.
        $lina = $this->enfant;
        $this->vetement($papa, 'Bonnet', $this->papa);
        $version = $this->nombre('SELECT version FROM vestiaire_enfants_enfants WHERE id = ?', [$lina]);
        $refus = $papa->post('/vestiaire-enfants/enfants/'.$lina.'/corbeille', ['version' => (string) $version], true, '/vestiaire-enfants/enfants/'.$lina);
        self::assertSame(303, $refus->statut());
        self::assertNull($this->ligne('SELECT supprime_le FROM vestiaire_enfants_enfants WHERE id = ?', [$lina])['supprime_le'], 'un enfant avec vêtements ne va pas à la corbeille');
        self::assertSame(303, $papa->post('/vestiaire-enfants/enfants/'.$lina, ['prenom' => 'Lina', 'date_naissance' => '2022-03-14', 'foyers' => [(string) $this->maman, (string) $this->papa],
            'version' => (string) $version], true, '/vestiaire-enfants/enfants/'.$lina)->statut());
        self::assertSame(0, $this->nombre('SELECT actif FROM vestiaire_enfants_enfants WHERE id = ?', [$lina]), 'archivé');

        $version = $this->nombre('SELECT version FROM vestiaire_enfants_enfants WHERE id = ?', [$noe]);
        $papa->get('/vestiaire-enfants/enfants/'.$noe);
        self::assertSame(303, $papa->post('/vestiaire-enfants/enfants/'.$noe.'/corbeille', ['version' => (string) $version], true, '/vestiaire-enfants/enfants/'.$noe)->statut());
        self::assertNotNull($this->ligne('SELECT supprime_le FROM vestiaire_enfants_enfants WHERE id = ?', [$noe])['supprime_le']);
        self::assertStringNotContainsString('href="/vestiaire-enfants/enfants/'.$noe.'"', $papa->get('/vestiaire-enfants/enfants')->corps(), 'sorti de la liste');
        self::assertStringNotContainsString('Noé', self::texte($papa->get('/vestiaire-enfants/vetements/nouveau')->corps()), 'plus proposé dans les fiches');

        // Le gestionnaire le retrouve dans la corbeille du portail, le restaure puis le supprime.
        $gestion = $this->gestionnaire('/corbeille');
        self::assertStringContainsString('Noé', self::texte($gestion->get('/corbeille')->corps()));
        self::assertStringContainsString('Lina', self::texte($gestion->get('/vestiaire-enfants/enfants')->corps()), 'le gestionnaire voit tous les enfants');
        self::assertStringContainsString('href="/admin/vestiaire-enfants"', $gestion->get('/vestiaire-enfants')->corps(), 'raccourci Réglages');

        $gestion->post('/corbeille/vestiaire_enfants.enfant/'.$noe.'/restaurer', [], true, '/corbeille');
        self::assertNull($this->ligne('SELECT supprime_le FROM vestiaire_enfants_enfants WHERE id = ?', [$noe])['supprime_le'], 'restauré');
        $version = $this->nombre('SELECT version FROM vestiaire_enfants_enfants WHERE id = ?', [$noe]);
        $papa->post('/vestiaire-enfants/enfants/'.$noe.'/corbeille', ['version' => (string) $version], true, '/vestiaire-enfants/enfants/'.$noe);
        $gestion->get('/corbeille');
        $gestion->post('/corbeille/vestiaire_enfants.enfant/'.$noe.'/supprimer', ['confirmer' => '1'], true, '/corbeille');
        self::assertSame(0, $this->nombre('SELECT COUNT(*) FROM vestiaire_enfants_enfants WHERE id = ?', [$noe]), 'supprimé définitivement');
        self::assertSame(0, $this->nombre('SELECT COUNT(*) FROM vestiaire_enfants_enfants_foyers WHERE enfant_id = ?', [$noe]));
        self::assertSame(['creation', 'corbeille', 'restauration', 'corbeille', 'suppression_definitive'], array_column($this->pdo->query(
            "SELECT type_evenement FROM journal WHERE entite_type = 'vestiaire_enfants.enfant' AND entite_id = {$noe} ORDER BY id")->fetchAll(\PDO::FETCH_ASSOC), 'type_evenement'));
    }

    public function testDemonstrationChargeeEtSupprimeeSansToucherAuReel(): void
    {
        $admin = $this->navigateur(ip: '192.0.2.158');
        $admin->connecter(self::ADMIN, self::MOT_DE_PASSE);
        $admin->oublierJeton();
        // La démo ne se charge que sur une base sans données réelles : on retire celles du setUp.
        foreach (['vestiaire_enfants_enfants_foyers', 'vestiaire_enfants_enfants', 'vestiaire_enfants_valeurs', 'vestiaire_enfants_foyers'] as $table) {
            $this->pdo->exec("DELETE FROM `{$table}`");
        }
        $charge = $admin->post('/admin/demo/charger', [], true, '/admin/demo');
        self::assertSame(200, $charge->statut(), self::texte($charge->corps()));
        self::assertSame(12, $this->nombre('SELECT COUNT(*) FROM vestiaire_enfants_vetements WHERE is_demo = 1'));
        self::assertGreaterThan(0, $this->nombre('SELECT COUNT(*) FROM vestiaire_enfants_prets WHERE is_demo = 1'));
        $tables = ['vestiaire_enfants_foyers', 'vestiaire_enfants_enfants', 'vestiaire_enfants_valeurs', 'vestiaire_enfants_vetements', 'vestiaire_enfants_prets', 'vestiaire_enfants_mouvements', 'vestiaire_enfants_regroupements', 'vestiaire_enfants_demandes'];
        foreach ($tables as $table) {
            self::assertSame(0, $this->nombre("SELECT COUNT(*) FROM `{$table}` WHERE is_demo = 0"), $table.' : rien de réel');
        }
        self::assertSame(200, $admin->get('/vestiaire-enfants')->statut());

        $admin->get('/admin/demo');
        $admin->post('/admin/demo/supprimer', ['confirmer' => '1'], true, '/admin/demo');
        foreach ($tables as $table) {
            self::assertSame(0, $this->nombre("SELECT COUNT(*) FROM `{$table}`"), $table.' : démo supprimée');
        }
    }
}
