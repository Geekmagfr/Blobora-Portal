<?php

declare(strict_types=1);

namespace Blobora\Tests\Integration\Vestiaire_enfants;

use Blobora\Core\Domain\Enfant\EnfantAImporter;
use Blobora\Core\Domain\Enfant\ImportEnfantsInterface;
use Blobora\Core\Domain\Securite\Role;
use Blobora\Modules\Famille\Module as ModuleFamille;
use Blobora\Modules\Vestiaire_enfants\Domain\Palette;
use Blobora\Modules\Vestiaire_enfants\Module as ModuleVestiaire;
use Blobora\Modules\Vestiaire_enfants\Permissions;
use Blobora\Modules\Vestiaire_enfants\Service\RepriseEnfants;
use Blobora\Tests\Integration\Stock\StockInstalle;
use Blobora\Tests\Support\Navigateur;

/**
 * ACCEPTANCE_TESTS phase 55 — module Blobora: Vestiaire des enfants (modules/vestiaire_enfants/SPECIFICATION.md) :
 * foyers et listes, vêtements, prêt et retour en deux temps, demandes entre foyers,
 * lots exclusifs, corbeille, consultation publique, droits, démonstration. Depuis VDE-03,
 * les enfants viennent du module Famille et chacun ne voit que les vêtements des enfants qu'il voit.
 */
final class VestiaireEnfantsTest extends StockInstalle
{
    private int $maman;

    private int $papa;

    private int $enfant;

    protected function modulesInstalles(): array
    {
        return [new ModuleFamille(), new ModuleVestiaire()];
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
        // Installation neuve : la reprise (aucun ancien enfant) bascule aussitôt sur Famille.
        self::assertTrue($this->service(RepriseEnfants::class)->reprendre(null)['termine']);
        $this->enfant = $this->enfantFamille('Lina', [$this->maman, $this->papa], '2022-03-14');
        $gestion->post('/admin/vestiaire-enfants/listes/categorie', ['valeurs' => 'T-shirts, Pantalons, t-shirts', 'grille' => 'vetements'], true, '/admin/vestiaire-enfants/listes/categorie');
        $gestion->post('/admin/vestiaire-enfants/listes/taille', ['valeurs' => '3 ans, 4 ans', 'grille' => 'vetements'], true, '/admin/vestiaire-enfants/listes/taille');
        self::assertSame(2, $this->nombre("SELECT COUNT(*) FROM vestiaire_enfants_valeurs WHERE liste = 'categorie'"), 'doublon ignoré');
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $classe
     *
     * @return T
     */
    private function service(string $classe): object
    {
        return $this->navigateur()->kernel()->conteneur()->get($classe);
    }

    /** @param list<int> $comptes */
    private function enfantFamille(string $prenom, array $comptes, ?string $naissance = null): int
    {
        return $this->service(ImportEnfantsInterface::class)->creer(new EnfantAImporter($prenom, $naissance, comptes: $comptes), null);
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
    private function vetement(Navigateur $nav, string $nom, int $proprietaire, ?int $enfant = null): string
    {
        $reponse = $nav->post('/vestiaire-enfants/vetements', ['nom' => $nom, 'enfant_id' => (string) ($enfant ?? $this->enfant), 'categorie_id' => (string) $this->valeur('categorie', 'T-shirts'),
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

    public function testChacunNeVoitQueLesVetementsDesEnfantsQuIlVoit(): void
    {
        // Noé n'est rattaché qu'au papa (VDE-03, vêtements masqués).
        $noe = $this->enfantFamille('Noé', [$this->papa]);
        $papa = $this->connecte('papa', '192.0.2.160', '/vestiaire-enfants/vetements/nouveau');
        self::assertStringContainsString('Noé', self::texte($papa->get('/vestiaire-enfants/vetements/nouveau')->corps()), 'proposé au papa');
        $code = $this->vetement($papa, 'Bonnet de Noé', $this->papa, $noe);
        self::assertSame($noe, $this->nombre('SELECT enfant_ref FROM vestiaire_enfants_vetements WHERE code = ?', [$code]), 'enfant du référentiel');
        self::assertSame(0, $this->nombre('SELECT COUNT(*) FROM vestiaire_enfants_vetements WHERE code = ? AND enfant_id IS NOT NULL', [$code]));
        self::assertStringContainsString('Noé', self::texte($papa->get('/vestiaire-enfants/vetements/'.$code)->corps()), 'prénom lu dans Famille');

        $maman = $this->connecte('maman', '192.0.2.161', '/vestiaire-enfants/vetements');
        self::assertStringNotContainsString('Bonnet de Noé', self::texte($maman->get('/vestiaire-enfants/vetements')->corps()), 'hors de la liste');
        self::assertSame(404, $maman->get('/vestiaire-enfants/vetements/'.$code)->statut(), 'fiche introuvable');
        self::assertSame(404, $maman->get('/api/v1/vestiaire-enfants/vetements/'.$code)->statut(), 'ni par l\'API');
        self::assertStringNotContainsString('Noé', self::texte($maman->get('/vestiaire-enfants/vetements/nouveau')->corps()), 'pas proposé');
        $refus = $maman->post('/vestiaire-enfants/vetements', ['nom' => 'Intrus', 'enfant_id' => (string) $noe, 'categorie_id' => (string) $this->valeur('categorie', 'T-shirts'),
            'proprietaire_id' => (string) $this->maman], true, '/vestiaire-enfants/vetements/nouveau');
        self::assertSame(422, $refus->statut(), 'enfant non visible refusé');

        $gestion = $this->gestionnaire('/vestiaire-enfants/vetements');
        self::assertStringContainsString('Bonnet de Noé', self::texte($gestion->get('/vestiaire-enfants/vetements?statut=tous')->corps()), 'le gestionnaire voit tout');

        // Les anciens écrans des enfants mènent à Famille ; la permission a disparu.
        $redirection = $papa->get('/vestiaire-enfants/enfants');
        self::assertSame(302, $redirection->statut());
        self::assertStringStartsWith('/famille', (string) $redirection->entete('Location'));
        self::assertArrayNotHasKey('vestiaire_enfants.enfants', Permissions::toutes());
        self::assertStringContainsString('repris dans le module Famille', self::texte($gestion->get('/admin/vestiaire-enfants')->corps()));
    }

    public function testDemonstrationChargeeEtSupprimeeSansToucherAuReel(): void
    {
        $admin = $this->navigateur(ip: '192.0.2.158');
        $admin->connecter(self::ADMIN, self::MOT_DE_PASSE);
        $admin->oublierJeton();
        // La démo ne se charge que sur une base sans données réelles : on retire celles du setUp.
        foreach (['famille_rattachements', 'famille_enfants', 'vestiaire_enfants_valeurs', 'vestiaire_enfants_foyers'] as $table) {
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

        // Un vêtement réel attaché à un enfant de démo empêche de supprimer la démo.
        $this->pdo->exec("INSERT INTO vestiaire_enfants_valeurs (liste, libelle) VALUES ('categorie', 'Réelle')");
        $categorie = (int) $this->pdo->lastInsertId();
        $enfantDemo = $this->nombre('SELECT enfant_ref FROM vestiaire_enfants_vetements WHERE is_demo = 1 LIMIT 1');
        $this->pdo->exec("INSERT INTO vestiaire_enfants_vetements (code, nom, enfant_ref, categorie_id) VALUES ('REEL000001', 'Réel', {$enfantDemo}, {$categorie})");
        $liens = $this->navigateur()->kernel()->conteneur()->get(\Blobora\Modules\Vestiaire_enfants\Demo\JeuDemoVetement::class)->liens([]);
        self::assertSame(1, array_column($liens, 'nombre', 'cle')['vestiaire_enfants.demo.liens.vetements']);
        $this->pdo->exec("DELETE FROM vestiaire_enfants_vetements WHERE code = 'REEL000001'");
        $this->pdo->exec("DELETE FROM vestiaire_enfants_valeurs WHERE id = {$categorie}");

        $admin->get('/admin/demo');
        $admin->post('/admin/demo/supprimer', ['confirmer' => '1'], true, '/admin/demo');
        foreach ($tables as $table) {
            self::assertSame(0, $this->nombre("SELECT COUNT(*) FROM `{$table}`"), $table.' : démo supprimée');
        }
    }
}
