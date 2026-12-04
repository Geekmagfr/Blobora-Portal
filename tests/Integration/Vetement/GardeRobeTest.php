<?php

declare(strict_types=1);

namespace Blobora\Tests\Integration\Vetement;

use Blobora\Core\Domain\Securite\Role;
use Blobora\Modules\Vetement\Domain\Palette;
use Blobora\Modules\Vetement\Module as ModuleVetement;
use Blobora\Tests\Integration\Stock\StockInstalle;
use Blobora\Tests\Support\Navigateur;

/**
 * ACCEPTANCE_TESTS phase 55 — module Blobora: vêtement (modules/vetement/SPECIFICATION.md) :
 * foyers et listes, vêtements, prêt et retour en deux temps, demandes entre foyers,
 * lots exclusifs, corbeille, consultation publique, droits, démonstration.
 */
final class GardeRobeTest extends StockInstalle
{
    private int $maman;

    private int $papa;

    private int $enfant;

    protected function modulesInstalles(): array
    {
        return [new ModuleVetement()];
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->maman = $this->creerCompte('maman', Role::Contributeur);
        $this->papa = $this->creerCompte('papa', Role::Contributeur);
        $this->creerCompte('lea', Role::Lecteur);
        $gestion = $this->gestionnaire('/admin/garde-robe');
        foreach ([$this->maman => Palette::COULEURS[0], $this->papa => Palette::COULEURS[1]] as $compte => $couleur) {
            self::assertSame(303, $gestion->post('/admin/garde-robe/foyers', ['utilisateur' => (string) $compte, 'couleur' => $couleur], true, '/admin/garde-robe')->statut());
        }
        self::assertSame(2, $this->nombre('SELECT COUNT(*) FROM vetement_foyers'));
        $gestion->post('/admin/garde-robe/enfants', ['prenom' => 'Lina', 'date_naissance' => '2022-03-14', 'foyers' => [(string) $this->maman, (string) $this->papa], 'actif' => '1'],
            true, '/admin/garde-robe/enfants/nouveau');
        $this->enfant = $this->nombre("SELECT id FROM vetement_enfants WHERE prenom = 'Lina'");
        $gestion->post('/admin/garde-robe/listes/categorie', ['valeurs' => 'T-shirts, Pantalons, t-shirts', 'grille' => 'vetements'], true, '/admin/garde-robe/listes/categorie');
        $gestion->post('/admin/garde-robe/listes/taille', ['valeurs' => '3 ans, 4 ans', 'grille' => 'vetements'], true, '/admin/garde-robe/listes/taille');
        self::assertSame(2, $this->nombre("SELECT COUNT(*) FROM vetement_valeurs WHERE liste = 'categorie'"), 'doublon ignoré');
    }

    private function connecte(string $identifiant, string $ip, string $page = '/garde-robe'): Navigateur
    {
        $nav = $this->navigateur(ip: $ip);
        $nav->connecter($identifiant, self::MOT_DE_PASSE);
        $nav->oublierJeton();
        $nav->get($page);

        return $nav;
    }

    private function valeur(string $liste, string $libelle): int
    {
        return $this->nombre('SELECT id FROM vetement_valeurs WHERE liste = ? AND libelle = ?', [$liste, $libelle]);
    }

    /** Crée un vêtement appartenant à $proprietaire et renvoie son code. */
    private function vetement(Navigateur $nav, string $nom, int $proprietaire): string
    {
        $reponse = $nav->post('/garde-robe/vetements', ['nom' => $nom, 'enfant_id' => (string) $this->enfant, 'categorie_id' => (string) $this->valeur('categorie', 'T-shirts'),
            'taille_id' => (string) $this->valeur('taille', '4 ans'), 'proprietaire_id' => (string) $proprietaire], true, '/garde-robe/vetements/nouveau');
        self::assertSame(303, $reponse->statut(), self::texte($reponse->corps()));

        return (string) $this->ligne('SELECT code FROM vetement_vetements WHERE nom = ?', [$nom])['code'];
    }

    private function localisation(string $code): int
    {
        return $this->nombre('SELECT localisation_id FROM vetement_vetements WHERE code = ?', [$code]);
    }

    public function testPretEtRetourEnDeuxTemps(): void
    {
        $maman = $this->connecte('maman', '192.0.2.150');
        $code = $this->vetement($maman, 'T-shirt dinosaure', $this->maman);
        self::assertSame($this->maman, $this->localisation($code), 'par défaut chez le propriétaire');
        self::assertStringContainsString('T-shirt dinosaure', self::texte($maman->get('/garde-robe/vetements/'.$code)->corps()));

        $reponse = $maman->post('/garde-robe/prets', ['v' => [$code], 'emprunteur' => (string) $this->papa, 'retour_prevu' => ''], true, '/garde-robe/prets/nouveau?v='.$code);
        self::assertSame(303, $reponse->statut(), self::texte($reponse->corps()));
        $lot = substr((string) $reponse->entete('Location'), \strlen('/garde-robe/prets/'));
        self::assertSame($this->papa, $this->localisation($code), 'chez l\'emprunteur pendant le prêt');
        self::assertSame(409, $maman->post('/garde-robe/prets', ['v' => [$code], 'emprunteur' => (string) $this->papa], true, '/garde-robe/prets/nouveau?v='.$code)->statut(), 'déjà prêté');
        $pret = $this->nombre("SELECT id FROM vetement_prets WHERE statut = 'actif'");

        // L'emprunteur signale, sans pouvoir valider lui-même.
        $papa = $this->connecte('papa', '192.0.2.151', '/garde-robe/prets/'.$lot);
        $papa->post('/garde-robe/prets/'.$lot.'/rendre', ['pret' => [(string) $pret]], true, '/garde-robe/prets/'.$lot);
        self::assertSame('actif', $this->ligne('SELECT statut FROM vetement_prets WHERE id = ?', [$pret])['statut'], 'l\'emprunteur ne valide pas');
        $papa->post('/garde-robe/prets/'.$lot.'/signaler', ['pret' => [(string) $pret]], true, '/garde-robe/prets/'.$lot);
        self::assertNotNull($this->ligne('SELECT retour_signale_le FROM vetement_prets WHERE id = ?', [$pret])['retour_signale_le']);

        // « Pas reçu » remet le prêt en cours ; puis le propriétaire valide.
        $maman->get('/garde-robe/prets/'.$lot);
        $maman->post('/garde-robe/prets/'.$lot.'/refuser', ['pret' => [(string) $pret]], true, '/garde-robe/prets/'.$lot);
        self::assertNull($this->ligne('SELECT retour_signale_le FROM vetement_prets WHERE id = ?', [$pret])['retour_signale_le']);
        $maman->post('/garde-robe/prets/'.$lot.'/rendre', ['pret' => [(string) $pret]], true, '/garde-robe/prets/'.$lot);
        self::assertSame('rendu', $this->ligne('SELECT statut FROM vetement_prets WHERE id = ?', [$pret])['statut']);
        self::assertSame($this->maman, $this->localisation($code), 'revenu chez le prêteur');
        self::assertSame(['pret', 'retour_signale', 'retour_conteste', 'retour'], array_column($this->pdo->query(
            "SELECT type_evenement FROM journal WHERE entite_type = 'vetement.vetement' AND type_evenement IN ('pret', 'retour_signale', 'retour_conteste', 'retour') ORDER BY id")->fetchAll(\PDO::FETCH_ASSOC), 'type_evenement'));
        self::assertSame(['creation', 'pret', 'retour'], array_column($this->pdo->query('SELECT type FROM vetement_mouvements ORDER BY id')->fetchAll(\PDO::FETCH_ASSOC), 'type'));
    }

    public function testDemandeEntreFoyersEtLotsExclusifs(): void
    {
        $maman = $this->connecte('maman', '192.0.2.152');
        $manteau = $this->vetement($maman, 'Manteau', $this->maman);
        $papa = $this->connecte('papa', '192.0.2.153', '/garde-robe/demandes/nouvelle?v='.$manteau);
        $reponse = $papa->post('/garde-robe/demandes', ['v' => [$manteau], 'date_souhaitee' => (new \DateTimeImmutable('+3 days'))->format('Y-m-d'), 'message' => 'Pour samedi'],
            true, '/garde-robe/demandes/nouvelle?v='.$manteau);
        self::assertSame(303, $reponse->statut(), self::texte($reponse->corps()));
        $demande = substr((string) $reponse->entete('Location'), \strlen('/garde-robe/demandes/'));
        self::assertSame(1, $this->nombre("SELECT COUNT(*) FROM vetement_demandes WHERE statut = 'attente'"));
        self::assertSame(403, $this->connecte('lea', '192.0.2.154')->get('/garde-robe/demandes/'.$demande)->statut(), 'un lecteur ne voit pas les demandes');

        $maman->get('/garde-robe/demandes/'.$demande);
        $maman->post('/garde-robe/demandes/'.$demande.'/accepter', [], true, '/garde-robe/demandes/'.$demande);
        $maman->post('/garde-robe/demandes/'.$demande.'/apporter', [], true, '/garde-robe/demandes/'.$demande);
        self::assertSame('apportee', $this->ligne('SELECT statut FROM vetement_demandes')['statut']);
        self::assertSame($this->papa, $this->localisation($manteau), 'apporté chez le demandeur');

        // Un vêtement n'est que dans un seul lot à la fois ; il peut être dans plusieurs ensembles.
        $maman->get('/garde-robe/regrouper?v='.$manteau);
        foreach (['lot' => 'Sac du week-end', 'ensemble' => 'Tenue d\'hiver'] as $type => $nom) {
            self::assertSame(303, $maman->post('/garde-robe/regrouper', ['v' => [$manteau], 'regroupement' => 'nouveau:'.$type, 'nom' => $nom], true, '/garde-robe/regrouper?v='.$manteau)->statut());
        }
        self::assertSame(303, $maman->post('/garde-robe/regrouper', ['v' => [$manteau], 'regroupement' => 'nouveau:lot', 'nom' => 'Valise'], true, '/garde-robe/regrouper?v='.$manteau)->statut());
        self::assertSame(['Tenue d\'hiver', 'Valise'], array_column($this->pdo->query(
            'SELECT r.nom FROM vetement_regroupements_vetements rv JOIN vetement_regroupements r ON r.id = rv.regroupement_id ORDER BY r.nom')->fetchAll(\PDO::FETCH_ASSOC), 'nom'), 'sorti du sac');
        self::assertSame(1, $this->nombre("SELECT COUNT(*) FROM journal WHERE type_evenement = 'lot_quitte'"));

        // Déplacer tout le lot.
        $valise = (string) $this->ligne("SELECT code FROM vetement_regroupements WHERE nom = 'Valise'")['code'];
        $maman->get('/garde-robe/lots/'.$valise);
        $maman->post('/garde-robe/lots/'.$valise.'/deplacer', ['foyer' => (string) $this->maman], true, '/garde-robe/lots/'.$valise);
        self::assertSame($this->maman, $this->localisation($manteau));
    }

    public function testDroitsCorbeilleEtConsultationPublique(): void
    {
        $lea = $this->connecte('lea', '192.0.2.155');
        foreach (['/garde-robe', '/garde-robe/vetements', '/garde-robe/prets', '/garde-robe/ensembles', '/garde-robe/lots'] as $page) {
            self::assertSame(200, $lea->get($page)->statut(), $page);
        }
        self::assertSame(403, $lea->get('/garde-robe/vetements/nouveau')->statut());
        self::assertSame(403, $lea->get('/admin/garde-robe')->statut());
        self::assertSame(403, $lea->post('/garde-robe/vetements', ['nom' => 'Interdit', 'enfant_id' => (string) $this->enfant], true, '/garde-robe')->statut(), 'vérifié côté serveur');
        self::assertSame(0, $this->nombre('SELECT COUNT(*) FROM vetement_vetements'));

        $maman = $this->connecte('maman', '192.0.2.156');
        $code = $this->vetement($maman, 'Pull rayé', $this->maman);
        // Rien n'est publié par défaut.
        $anonyme = $this->navigateur(ip: '192.0.2.157');
        self::assertNotSame(200, $anonyme->get('/public/garde-robe/vetements/'.$code)->statut());
        self::assertSame(302, $anonyme->get('/v/'.$code)->statut(), 'lien court : connexion demandée');

        $maman->post('/garde-robe/vetements/'.$code.'/corbeille', [], true, '/garde-robe/vetements/'.$code);
        self::assertNotNull($this->ligne('SELECT supprime_le FROM vetement_vetements WHERE code = ?', [$code])['supprime_le']);
        self::assertStringContainsString('0 vêtement(s)', self::texte($maman->get('/garde-robe/vetements')->corps()), 'retiré de la liste');
        $gestion = $this->gestionnaire('/corbeille');
        self::assertStringContainsString('Pull rayé', self::texte($gestion->get('/corbeille')->corps()));
    }

    public function testDemonstrationChargeeEtSupprimeeSansToucherAuReel(): void
    {
        $admin = $this->navigateur(ip: '192.0.2.158');
        $admin->connecter(self::ADMIN, self::MOT_DE_PASSE);
        $admin->oublierJeton();
        // La démo ne se charge que sur une base sans données réelles : on retire celles du setUp.
        foreach (['vetement_enfants_foyers', 'vetement_enfants', 'vetement_valeurs', 'vetement_foyers'] as $table) {
            $this->pdo->exec("DELETE FROM `{$table}`");
        }
        $charge = $admin->post('/admin/demo/charger', [], true, '/admin/demo');
        self::assertSame(200, $charge->statut(), self::texte($charge->corps()));
        self::assertSame(12, $this->nombre('SELECT COUNT(*) FROM vetement_vetements WHERE is_demo = 1'));
        self::assertGreaterThan(0, $this->nombre('SELECT COUNT(*) FROM vetement_prets WHERE is_demo = 1'));
        $tables = ['vetement_foyers', 'vetement_enfants', 'vetement_valeurs', 'vetement_vetements', 'vetement_prets', 'vetement_mouvements', 'vetement_regroupements', 'vetement_demandes'];
        foreach ($tables as $table) {
            self::assertSame(0, $this->nombre("SELECT COUNT(*) FROM `{$table}` WHERE is_demo = 0"), $table.' : rien de réel');
        }
        self::assertSame(200, $admin->get('/garde-robe')->statut());

        $admin->get('/admin/demo');
        $admin->post('/admin/demo/supprimer', ['confirmer' => '1'], true, '/admin/demo');
        foreach ($tables as $table) {
            self::assertSame(0, $this->nombre("SELECT COUNT(*) FROM `{$table}`"), $table.' : démo supprimée');
        }
    }
}
