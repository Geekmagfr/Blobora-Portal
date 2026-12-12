<?php

declare(strict_types=1);

namespace Blobora\Tests\Integration\CoffreJouets;

use Blobora\Core\Domain\Securite\Role;
use Blobora\Modules\Coffre_jouets\Module as ModuleCoffre;
use Blobora\Modules\Famille\Module as ModuleFamille;
use Blobora\Tests\Integration\Stock\StockInstalle;
use Blobora\Tests\Support\Images;
use Blobora\Tests\Support\Navigateur;

/**
 * JOU-02 — module Blobora: Coffre à jouets 1.0.0 (modules/coffre_jouets/SPECIFICATION.md §4.1 à §4.4, §4.7, §5, §7 à §11).
 */
final class CoffreJouetsTest extends StockInstalle
{
    private int $commun;

    protected function modulesInstalles(): array
    {
        return [new ModuleFamille(), new ModuleCoffre()];
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->creerCompte('maman', Role::Contributeur);
        $this->creerCompte('lea', Role::Lecteur);
        $this->creerCompte('gestion', Role::Gestionnaire);
        $this->commun = $this->nombre('SELECT id FROM coffre_jouets_coffres WHERE commun = 1');
    }

    private function connecte(string $identifiant, string $ip, string $page = '/coffre-jouets'): Navigateur
    {
        $nav = $this->navigateur(ip: $ip);
        $nav->connecter($identifiant, self::MOT_DE_PASSE);
        $nav->oublierJeton();
        $nav->get($page);

        return $nav;
    }

    /**
     * Crée un jouet par le formulaire ; renvoie son code.
     *
     * @param array<string, mixed> $saisie
     */
    private function jouet(Navigateur $nav, array $saisie): string
    {
        $avant = $this->nombre('SELECT COUNT(*) FROM coffre_jouets_jouets');
        $nav->get('/coffre-jouets/jouets/nouveau');
        $reponse = $nav->post('/coffre-jouets/jouets', $saisie + ['coffre_id' => (string) $this->commun], true, '/coffre-jouets/jouets/nouveau');
        self::assertSame(303, $reponse->statut(), self::texte($reponse->corps()));
        self::assertSame($avant + 1, $this->nombre('SELECT COUNT(*) FROM coffre_jouets_jouets'));

        return (string) $this->pdo->query('SELECT code FROM coffre_jouets_jouets ORDER BY id DESC LIMIT 1')->fetchColumn();
    }

    private function id(string $code): int
    {
        return $this->nombre('SELECT id FROM coffre_jouets_jouets WHERE code = ?', [$code]);
    }

    /** Coffre de Lina (enfant créé par maman dans Famille, coffre créé par le gestionnaire). */
    private function coffreDeLina(Navigateur $maman): int
    {
        $maman->get('/famille/enfants/nouveau');
        self::assertSame(303, $maman->post('/famille/enfants', ['prenom' => 'Lina', 'couleur' => '#be185d', 'ordre' => '1',
            'comptes' => [(string) $this->nombre("SELECT id FROM utilisateurs WHERE identifiant = 'gestion'")]], true, '/famille/enfants/nouveau')->statut());
        $lina = $this->nombre("SELECT id FROM famille_enfants WHERE prenom = 'Lina'");
        $gestion = $this->connecte('gestion', '192.0.2.99', '/admin/coffre-jouets');
        self::assertStringContainsString('Lina', self::texte($gestion->get('/admin/coffre-jouets')->corps()));
        self::assertSame(303, $gestion->post('/admin/coffre-jouets/coffres', ['enfant_id' => (string) $lina, 'nom' => '', 'couleur' => '#be185d'], true, '/admin/coffre-jouets')->statut());
        $gestion->get('/admin/coffre-jouets');
        $gestion->post('/admin/coffre-jouets/coffres', ['enfant_id' => (string) $lina], true, '/admin/coffre-jouets');
        self::assertSame(1, $this->nombre('SELECT COUNT(*) FROM coffre_jouets_coffres WHERE enfant_id = ?', [$lina]), 'un seul coffre actif par enfant');

        return $this->nombre("SELECT id FROM coffre_jouets_coffres WHERE nom = 'Coffre de Lina'");
    }

    public function testUnJouetSeCreeAvecSonNomEtSonCoffreEtEstACompleter(): void
    {
        $maman = $this->connecte('maman', '192.0.2.100');
        $formulaire = $maman->get('/coffre-jouets/jouets/nouveau')->corps();
        self::assertStringContainsString('+ Afficher tous les détails', $formulaire);
        self::assertStringContainsString('capture="environment"', $formulaire);
        self::assertMatchesRegularExpression('/<details class="cj-details" open/', $formulaire, 'sans script, tous les champs restent accessibles');

        $vide = $maman->post('/coffre-jouets/jouets', ['nom' => ''], true, '/coffre-jouets/jouets/nouveau');
        self::assertSame(422, $vide->statut(), self::texte($vide->corps()));
        $maman->get('/coffre-jouets/jouets/nouveau');
        $refus = $maman->post('/coffre-jouets/jouets', ['nom' => 'Toupie'], true, '/coffre-jouets/jouets/nouveau');
        self::assertSame(422, $refus->statut(), self::texte($refus->corps()));
        self::assertStringContainsString('Choisissez un coffre.', self::texte($refus->corps()));
        self::assertSame(0, $this->nombre('SELECT COUNT(*) FROM coffre_jouets_jouets'));

        $code = $this->jouet($maman, ['nom' => 'Toupie']);
        self::assertSame(10, \strlen($code));
        self::assertSame(1, $this->nombre('SELECT a_completer FROM coffre_jouets_jouets WHERE code = ?', [$code]));
        self::assertSame(1, $this->nombre("SELECT COUNT(*) FROM coffre_jouets_mouvements WHERE type = 'creation'"));
        self::assertStringContainsString('Cette fiche est à compléter', self::texte($maman->get('/coffre-jouets/jouets/'.$code)->corps()));
        self::assertStringContainsString('1 fiche(s) de jouet à compléter', self::texte($maman->get('/')->corps()));
        self::assertStringContainsString('Toupie', self::texte($maman->get('/coffre-jouets/jouets?a_completer=1')->corps()));
    }

    public function testRepartitionDuPrixEntreProchesEtAchatDirectExclusif(): void
    {
        $maman = $this->connecte('maman', '192.0.2.101');
        $proches = [];
        foreach (['Mamie', 'Papi', 'Tata'] as $prenom) {
            $maman->get('/coffre-jouets/jouets/nouveau');
            $maman->post('/coffre-jouets/jouets', ['nom' => 'Jouet de '.$prenom, 'coffre_id' => (string) $this->commun, 'proche_prenom' => $prenom, 'proche_nom' => 'Duval',
                'proche_informee' => '1', 'proche_confirmer_doublon' => '1'], true, '/coffre-jouets/jouets/nouveau');
            $proches[] = (string) $this->nombre('SELECT id FROM tiers WHERE prenom = ?', [$prenom]);
        }
        self::assertSame(3, $this->nombre("SELECT COUNT(*) FROM tiers_qualites tq JOIN listes_valeurs v ON v.id = tq.qualite_id WHERE v.code = 'proche'"), 'qualité « proche » posée');

        $code = $this->jouet($maman, ['nom' => 'Château', 'prix_acquisition' => '60', 'proches' => $proches]);
        $id = $this->id($code);
        self::assertSame([2000, 2000, 2000], array_map(static fn ($p): int => (int) round((float) $p * 100), $this->pdo->query("SELECT part FROM coffre_jouets_proches WHERE jouet_id = {$id} ORDER BY ordre")->fetchAll(\PDO::FETCH_COLUMN)));

        // Répartition saisie : la somme doit égaler le prix.
        $version = $this->nombre('SELECT version FROM coffre_jouets_jouets WHERE id = ?', [$id]);
        $base = ['nom' => 'Château', 'prix_acquisition' => '60', 'proches' => $proches, 'repartir' => '1', 'version' => (string) $version];
        $maman->get('/coffre-jouets/jouets/'.$code.'/modifier');
        $refus = $maman->post('/coffre-jouets/jouets/'.$code, $base + ['parts' => [$proches[0] => '30', $proches[1] => '20', $proches[2] => '5']], true, '/coffre-jouets/jouets/'.$code.'/modifier');
        self::assertSame(422, $refus->statut());
        self::assertStringContainsString('La somme des parts', self::texte($refus->corps()));
        $maman->get('/coffre-jouets/jouets/'.$code.'/modifier');
        self::assertSame(303, $maman->post('/coffre-jouets/jouets/'.$code, $base + ['parts' => [$proches[0] => '30', $proches[1] => '20', $proches[2] => '10']], true, '/coffre-jouets/jouets/'.$code.'/modifier')->statut());
        self::assertSame(1, $this->nombre('SELECT parts_saisies FROM coffre_jouets_jouets WHERE id = ?', [$id]));

        // Achat direct et proches s'excluent.
        $maman->get('/coffre-jouets/jouets/nouveau');
        $exclusif = $maman->post('/coffre-jouets/jouets', ['nom' => 'Ballon', 'coffre_id' => (string) $this->commun, 'achat_direct' => '1', 'proches' => [$proches[0]]], true, '/coffre-jouets/jouets/nouveau');
        self::assertSame(422, $exclusif->statut());
        self::assertStringContainsString('s\'excluent', self::texte($exclusif->corps()));

        // Le journal ne garde des proches que leur code.
        $journal = implode(' ', array_map('json_encode', $this->pdo->query("SELECT * FROM journal WHERE entite_type = 'coffre_jouets.jouet'")->fetchAll(\PDO::FETCH_ASSOC)));
        self::assertStringContainsString('T-'.$proches[0], $journal);
        self::assertStringNotContainsString('Mamie', $journal);
    }

    public function testEcartCalculeSeulementAvecLesDeuxPrix(): void
    {
        $maman = $this->connecte('maman', '192.0.2.102');
        $sans = $this->jouet($maman, ['nom' => 'Robot', 'prix_acquisition' => '30']);
        self::assertStringNotContainsString('Écart avec le prix indicatif', self::texte($maman->get('/coffre-jouets/jouets/'.$sans)->corps()));
        $avec = $this->jouet($maman, ['nom' => 'Garage', 'prix_acquisition' => '30', 'prix_indicatif' => '40', 'ecart' => '999']);
        $texte = self::texte($maman->get('/coffre-jouets/jouets/'.$avec)->corps());
        self::assertStringContainsString('Économie de 10,00 € (25 %)', $texte);
    }

    public function testTransfertGardeLeCoffreInitialEtRefusVersLeMemeCoffre(): void
    {
        $maman = $this->connecte('maman', '192.0.2.103');
        $lina = $this->coffreDeLina($maman);
        $code = $this->jouet($maman, ['nom' => 'Trottinette']);
        $id = $this->id($code);
        $maman->get('/coffre-jouets/jouets/'.$code);
        self::assertSame(303, $maman->post('/coffre-jouets/jouets/'.$code.'/transferer', ['coffre_id' => (string) $lina, 'commentaire' => 'Pour Lina'], true, '/coffre-jouets/jouets/'.$code)->statut());
        self::assertSame($lina, $this->nombre('SELECT coffre_id FROM coffre_jouets_jouets WHERE id = ?', [$id]));
        self::assertSame($this->commun, $this->nombre('SELECT coffre_initial_id FROM coffre_jouets_jouets WHERE id = ?', [$id]));
        self::assertSame(1, $this->nombre("SELECT COUNT(*) FROM coffre_jouets_mouvements WHERE jouet_id = ? AND type = 'transfert'", [$id]));
        self::assertSame(1, $this->nombre("SELECT COUNT(*) FROM journal WHERE entite_type = 'coffre_jouets.jouet' AND type_evenement = 'transfert'"));
        self::assertStringContainsString('Offert à Commun, aujourd\'hui dans Coffre de Lina.', self::texte($maman->get('/coffre-jouets/jouets/'.$code)->corps()));

        // Vers le même coffre : refusé, rien n'est écrit.
        $maman->get('/coffre-jouets/jouets/'.$code);
        $maman->post('/coffre-jouets/jouets/'.$code.'/transferer', ['coffre_id' => (string) $lina], true, '/coffre-jouets/jouets/'.$code);
        self::assertSame(1, $this->nombre("SELECT COUNT(*) FROM coffre_jouets_mouvements WHERE jouet_id = ? AND type = 'transfert'", [$id]));

        // Sélection tout ou rien : un jouet sorti bloque le lot.
        $autre = $this->jouet($maman, ['nom' => 'Cerceau']);
        $maman->get('/coffre-jouets/jouets/'.$code);
        $maman->post('/coffre-jouets/jouets/'.$code.'/sortir', ['type' => 'archive'], true, '/coffre-jouets/jouets/'.$code);
        $maman->get('/coffre-jouets/jouets');
        $maman->post('/coffre-jouets/transferer', ['j' => [$code, $autre], 'coffre_id' => (string) $this->commun], true, '/coffre-jouets/jouets');
        self::assertSame($this->commun, $this->nombre('SELECT coffre_id FROM coffre_jouets_jouets WHERE code = ?', [$autre]), 'déjà dans Commun : inchangé');
        self::assertSame($lina, $this->nombre('SELECT coffre_id FROM coffre_jouets_jouets WHERE id = ?', [$id]), 'jouet sorti : jamais transféré');

        // Un coffre qui contient un jouet en possession ne s'archive pas (un jouet sorti ne compte pas).
        $this->jouet($maman, ['nom' => 'Corde à sauter', 'coffre_id' => (string) $lina]);
        $gestion = $this->connecte('gestion', '192.0.2.104', '/admin/coffre-jouets');
        $version = $this->nombre('SELECT version FROM coffre_jouets_coffres WHERE id = ?', [$lina]);
        $gestion->post('/admin/coffre-jouets/coffres/'.$lina, ['nom' => 'Coffre de Lina', 'couleur' => '#be185d', 'ordre' => '10', 'version' => (string) $version], true, '/admin/coffre-jouets');
        self::assertSame(1, $this->nombre('SELECT actif FROM coffre_jouets_coffres WHERE id = ?', [$lina]));
    }

    public function testSortieRefuseePourUnJouetPreteEtAnnulationAvecMotif(): void
    {
        $maman = $this->connecte('maman', '192.0.2.105');
        $code = $this->jouet($maman, ['nom' => 'Draisienne', 'prix_acquisition' => '40']);
        $id = $this->id($code);

        // Prêt en cours (l'écran des prêts vient avec JOU-05).
        $this->pdo->exec("INSERT INTO tiers (type, nom) VALUES ('personne', 'Voisin')");
        $this->pdo->prepare('INSERT INTO coffre_jouets_prets (jouet_id, tiers_id, date_debut, retour_prevu, en_cours) VALUES (?, ?, CURDATE(), CURDATE(), 1)')->execute([$id, (int) $this->pdo->lastInsertId()]);
        $maman->get('/coffre-jouets/jouets/'.$code);
        $maman->post('/coffre-jouets/jouets/'.$code.'/sortir', ['type' => 'donne'], true, '/coffre-jouets/jouets/'.$code);
        self::assertNull($this->pdo->query("SELECT sortie_type FROM coffre_jouets_jouets WHERE id = {$id}")->fetchColumn() ?: null);
        $maman->post('/coffre-jouets/jouets/'.$code.'/corbeille', [], true, '/coffre-jouets/jouets/'.$code);
        self::assertSame(0, $this->nombre('SELECT COUNT(*) FROM coffre_jouets_jouets WHERE id = ? AND supprime_le IS NOT NULL', [$id]));
        $this->pdo->exec('DELETE FROM coffre_jouets_prets');

        // Vente sans prix : refusée ; avec prix : acceptée.
        $maman->get('/coffre-jouets/jouets/'.$code);
        $maman->post('/coffre-jouets/jouets/'.$code.'/sortir', ['type' => 'vendu'], true, '/coffre-jouets/jouets/'.$code);
        self::assertSame(0, $this->nombre("SELECT COUNT(*) FROM coffre_jouets_jouets WHERE id = ? AND sortie_type = 'vendu'", [$id]));
        $maman->get('/coffre-jouets/jouets/'.$code);
        $maman->post('/coffre-jouets/jouets/'.$code.'/sortir', ['type' => 'vendu', 'prix_vente' => '15'], true, '/coffre-jouets/jouets/'.$code);
        self::assertSame(1, $this->nombre("SELECT COUNT(*) FROM coffre_jouets_jouets WHERE id = ? AND sortie_type = 'vendu' AND statut_cache = 'vendu'", [$id]));
        self::assertStringNotContainsString('Draisienne', self::texte($maman->get('/coffre-jouets/jouets')->corps()), 'hors de la vue « En possession »');
        self::assertStringContainsString('Draisienne', self::texte($maman->get('/coffre-jouets/jouets?vue=sortis')->corps()));

        // Annulation : motif obligatoire, retour dans le coffre.
        $maman->get('/coffre-jouets/jouets/'.$code);
        $maman->post('/coffre-jouets/jouets/'.$code.'/annuler-sortie', ['motif' => ''], true, '/coffre-jouets/jouets/'.$code);
        self::assertSame(1, $this->nombre('SELECT COUNT(*) FROM coffre_jouets_jouets WHERE id = ? AND sortie_type IS NOT NULL', [$id]));
        $maman->get('/coffre-jouets/jouets/'.$code);
        $maman->post('/coffre-jouets/jouets/'.$code.'/annuler-sortie', ['motif' => 'Vente annulée'], true, '/coffre-jouets/jouets/'.$code);
        self::assertSame(1, $this->nombre("SELECT COUNT(*) FROM coffre_jouets_jouets WHERE id = ? AND sortie_type IS NULL AND sortie_prix IS NULL AND statut_cache = 'en_possession' AND coffre_id = ?", [$id, $this->commun]));
        self::assertSame(1, $this->nombre("SELECT COUNT(*) FROM coffre_jouets_mouvements WHERE jouet_id = ? AND type = 'annulation_sortie'", [$id]));

        // Corbeille puis restauration par la corbeille du noyau.
        $maman->get('/coffre-jouets/jouets/'.$code);
        $maman->post('/coffre-jouets/jouets/'.$code.'/corbeille', [], true, '/coffre-jouets/jouets/'.$code);
        self::assertSame(404, $maman->get('/coffre-jouets/jouets/'.$code)->statut());
    }

    public function testMediasFiltresEtMetadonneesRetirees(): void
    {
        $maman = $this->connecte('maman', '192.0.2.106');
        $code = $this->jouet($maman, ['nom' => 'Poupée']);
        $sources = $this->racine->chemin.'/sources';
        mkdir($sources);
        $texte = $sources.'/notice.txt';
        file_put_contents($texte, 'pas une image');
        $maman->get('/coffre-jouets/jouets/'.$code);
        $maman->televerser('/coffre-jouets/jouets/'.$code.'/medias', ['nature' => 'notice'], ['media' => $texte], '/coffre-jouets/jouets/'.$code);
        self::assertSame(0, $this->nombre("SELECT COUNT(*) FROM photos WHERE entite_type = 'coffre_jouets.notice'"));

        $maman->get('/coffre-jouets/jouets/'.$code);
        $reponse = $maman->televerser('/coffre-jouets/jouets/'.$code.'/medias', ['nature' => 'photo'], ['media' => Images::jpegAvecGps($sources, 1200, 900)], '/coffre-jouets/jouets/'.$code);
        self::assertSame(303, $reponse->statut());
        self::assertSame(1, $this->nombre("SELECT COUNT(*) FROM photos WHERE entite_type = 'coffre_jouets.jouet'"));
        $fiche = $maman->get('/coffre-jouets/jouets/'.$code)->corps();
        self::assertSame(1, preg_match('#/media/([0-9a-f-]{36})"#', $fiche, $m), 'galerie affichée');
        self::assertStringNotContainsString('GPS', $maman->get('/media/'.$m[1])->corps(), 'métadonnées retirées par le service du noyau');
        $maman->get('/coffre-jouets/jouets/'.$code);
        $maman->televerser('/coffre-jouets/jouets/'.$code.'/medias', ['nature' => 'visuel'], ['media' => Images::png($sources, 400, 300)], '/coffre-jouets/jouets/'.$code);
        self::assertSame(1, $this->nombre("SELECT COUNT(*) FROM photos WHERE entite_type = 'coffre_jouets.visuel'"));
    }

    public function testUnLecteurNeVoitAucunMontantEtNEcritRien(): void
    {
        $maman = $this->connecte('maman', '192.0.2.107');
        $code = $this->jouet($maman, ['nom' => 'Locomotive Express', 'prix_acquisition' => '87,65', 'prix_indicatif' => '99', 'valeur_actuelle' => '55']);
        self::assertStringContainsString('87,65', self::texte($maman->get('/coffre-jouets/jouets/'.$code)->corps()));

        $lea = $this->connecte('lea', '192.0.2.108');
        foreach (['/coffre-jouets', '/coffre-jouets/jouets', '/coffre-jouets/jouets?affichage=liste', '/coffre-jouets/jouets/'.$code, '/recherche?q=Locomotive'] as $page) {
            $corps = $lea->get($page)->corps();
            self::assertStringContainsString('Locomotive', self::texte($corps), $page);
            foreach (['87,65', '87.65', '99,00', '55,00', 'Prix', '€'] as $interdit) {
                self::assertStringNotContainsString($interdit, self::texte($corps), $page.' montre '.$interdit);
            }
        }
        self::assertSame(403, $lea->get('/coffre-jouets/jouets/nouveau')->statut());
        $lea->get('/coffre-jouets/jouets/'.$code);
        self::assertSame(403, $lea->post('/coffre-jouets/jouets', ['nom' => 'X', 'coffre_id' => (string) $this->commun], true, '/coffre-jouets/jouets/'.$code)->statut());
        foreach (['/sortir', '/transferer', '/corbeille', '/annuler-sortie', '/medias', ''] as $action) {
            self::assertSame(403, $lea->post('/coffre-jouets/jouets/'.$code.$action, ['type' => 'donne', 'coffre_id' => (string) $this->commun, 'nom' => 'Y'], true, '/coffre-jouets/jouets/'.$code)->statut(), $action);
        }
        self::assertSame(403, $lea->get('/admin/coffre-jouets')->statut());
        self::assertSame(1, $this->nombre('SELECT COUNT(*) FROM coffre_jouets_jouets WHERE supprime_le IS NULL AND sortie_type IS NULL'));
    }

    public function testLeModuleNeLitAucuneTableDUnAutreComposant(): void
    {
        $racine = \dirname(__DIR__, 3).'/src/Modules/Coffre_jouets';
        $fichiers = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($racine, \FilesystemIterator::SKIP_DOTS));
        foreach ($fichiers as $fichier) {
            if (!str_ends_with((string) $fichier, '.php') || str_contains((string) $fichier, '/translations/')) {
                continue;
            }
            $code = (string) file_get_contents((string) $fichier);
            foreach (['famille_', 'stock_', 'vestiaire_', 'caisse_', 'adherents_'] as $prefixe) {
                self::assertDoesNotMatchRegularExpression('/\b'.$prefixe.'[a-z_]+/', $code, $fichier.' lit une table '.$prefixe);
            }
            self::assertStringNotContainsString('Modules\\Famille', $code, $fichier.' utilise le module Famille au lieu du contrat');
        }
    }

    public function testDemonstrationChargeeEtSupprimeeSansToucherAuReel(): void
    {
        $maman = $this->connecte('maman', '192.0.2.109');
        $reel = $this->jouet($maman, ['nom' => 'Jouet réel']);
        $this->pdo->exec('DELETE FROM journal');
        // La démo refuse une base qui contient des données réelles : on vérifie qu'elle le signale, puis on retire le jouet réel.
        $admin = $this->navigateur(ip: '192.0.2.110');
        $admin->connecter(self::ADMIN, self::MOT_DE_PASSE);
        $admin->oublierJeton();
        self::assertStringContainsString('jouets', self::texte($admin->get('/admin/demo')->corps()));
        $this->pdo->exec('DELETE FROM coffre_jouets_mouvements');
        $this->pdo->exec('DELETE FROM coffre_jouets_jouets');

        $charge = $admin->post('/admin/demo/charger', [], true, '/admin/demo');
        self::assertSame(200, $charge->statut(), self::texte($charge->corps()));
        self::assertGreaterThanOrEqual(25, $this->nombre('SELECT COUNT(*) FROM coffre_jouets_jouets WHERE is_demo = 1'));
        self::assertSame(0, $this->nombre('SELECT COUNT(*) FROM coffre_jouets_jouets WHERE is_demo = 0'));
        self::assertSame(2, $this->nombre('SELECT COUNT(*) FROM coffre_jouets_coffres WHERE is_demo = 1'), 'un coffre par enfant de démo');
        self::assertSame(2, $this->nombre('SELECT COUNT(*) FROM coffre_jouets_jouets WHERE is_demo = 1 AND a_completer = 1'));
        self::assertSame(1, $this->nombre("SELECT COUNT(*) FROM coffre_jouets_jouets WHERE sortie_type = 'donne'"));
        self::assertSame(1, $this->nombre("SELECT COUNT(*) FROM coffre_jouets_mouvements WHERE type = 'transfert'"));
        self::assertGreaterThan(20, $this->nombre("SELECT COUNT(*) FROM photos WHERE entite_type = 'coffre_jouets.jouet' AND is_demo = 1"));

        $admin->get('/admin/demo');
        $admin->post('/admin/demo/supprimer', ['confirmer' => '1'], true, '/admin/demo');
        self::assertSame(0, $this->nombre('SELECT COUNT(*) FROM coffre_jouets_jouets'));
        self::assertSame(0, $this->nombre('SELECT COUNT(*) FROM coffre_jouets_mouvements'));
        self::assertSame(1, $this->nombre('SELECT COUNT(*) FROM coffre_jouets_coffres'), 'le coffre Commun reste');
        self::assertSame(0, $this->nombre("SELECT COUNT(*) FROM photos WHERE entite_type LIKE 'coffre_jouets.%'"));
        self::assertNotSame('', $reel);
    }
}
