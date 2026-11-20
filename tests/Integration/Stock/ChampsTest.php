<?php

declare(strict_types=1);

namespace PortailAsso\Tests\Integration\Stock;

use PortailAsso\Core\Domain\Securite\Role;
use PortailAsso\Core\Kernel\Console\Console;
use PortailAsso\Tests\Support\Navigateur;

/**
 * ACCEPTANCE_TESTS phase 14 — champs personnalisés : création par
 * l'administrateur, apparition sur les fiches ciblées (famille, catégorie),
 * validation par type, type verrouillé dès une valeur, suppression refusée si des
 * valeurs existent, filtrable avec index, exporté en CSV, visibilité publique,
 * champs système déclarés et non supprimables ; articles.
 */
final class ChampsTest extends StockInstalle
{
    private int $atelier;

    protected function setUp(): void
    {
        parent::setUp();
        $this->pdo->prepare('INSERT INTO stock_lieux (nom, type_id) VALUES (?, ?)')->execute(['Atelier', $this->valeurId('stock.type_lieu', 'atelier')]);
        $this->atelier = (int) $this->pdo->lastInsertId();
    }

    private function admin(): Navigateur
    {
        $nav = $this->navigateur(ip: '192.0.2.150');
        $nav->connecter(self::ADMIN, self::MOT_DE_PASSE);
        $nav->get('/admin/champs');

        return $nav;
    }

    private function benevole(): Navigateur
    {
        if (0 === $this->nombre("SELECT COUNT(*) FROM utilisateurs WHERE identifiant = 'bernard'")) {
            $this->creerCompte('bernard', Role::Benevole);
        }
        $nav = $this->navigateur(ip: '192.0.2.151');
        $nav->connecter('bernard', self::MOT_DE_PASSE);
        $nav->get('/objets');

        return $nav;
    }

    private function categorie(string $code): int
    {
        return $this->nombre("SELECT c.id FROM stock_categories c JOIN stock_familles f ON f.id = c.famille_id WHERE f.code = 'velo' AND c.code = ?", [$code]);
    }

    private function famille(string $code): int
    {
        return $this->nombre('SELECT id FROM stock_familles WHERE code = ?', [$code]);
    }

    /** @param array<string, mixed> $saisie */
    private function creerChamp(Navigateur $nav, array $saisie, int $attendu = 303, string $cible = 'stock.objet'): Navigateur
    {
        $nav->get('/admin/champs/nouveau/'.$cible);
        $reponse = $nav->post('/admin/champs/nouveau/'.$cible, $saisie, true, '/admin/champs/nouveau/'.$cible);
        self::assertSame($attendu, $reponse->statut(), self::texte($reponse->corps()));

        return $nav;
    }

    private function champId(string $code, string $cible = 'stock.objet'): int
    {
        return $this->nombre('SELECT id FROM champs_definitions WHERE cible = ? AND code = ?', [$cible, $code]);
    }

    /** @param array<string, mixed> $saisie */
    private function modifierChamp(Navigateur $nav, string $code, array $saisie): int
    {
        $id = $this->champId($code);
        $nav->get('/admin/champs/'.$id);

        return $nav->post('/admin/champs/'.$id, $saisie + ['version' => (string) $this->nombre('SELECT version FROM champs_definitions WHERE id = ?', [$id])], true, '/admin/champs/'.$id)->statut();
    }

    /** @param array<string, mixed> $cp */
    private function objet(Navigateur $nav, string $designation, array $cp, string $categorie = 'ville', int $attendu = 303): string
    {
        $nav->get('/objets/nouveau?famille=velo');
        $reponse = $nav->post('/objets', [
            'famille' => 'velo',
            'categorie' => (string) $this->categorie($categorie),
            'designation' => $designation,
            'etat' => (string) $this->valeurId('stock.etat', 'bon'),
            'destination' => (string) $this->valeurId('stock.destination', 'vente'),
            'lieu' => (string) $this->atelier,
            'date_entree' => '2026-11-01',
            'mode_entree' => (string) $this->valeurId('stock.mode_entree', 'don'),
            'cp' => $cp,
        ], true, '/objets/nouveau?famille=velo');
        self::assertSame($attendu, $reponse->statut(), self::texte($reponse->corps()));

        return 303 === $attendu ? substr((string) $reponse->entete('Location'), \strlen('/objets/')) : self::texte($reponse->corps());
    }

    /**
     * @param array<string, mixed> $cp
     * @param array<string, string> $autres
     */
    private function modifierObjet(Navigateur $nav, string $code, array $cp, array $autres = []): int
    {
        $o = $this->ligne('SELECT * FROM stock_objets WHERE code = ?', [$code]);
        $nav->get('/objets/'.$code.'/modifier');

        return $nav->post('/objets/'.$code, $autres + [
            'version' => (string) $o['version'],
            'categorie' => (string) $o['categorie_id'],
            'designation' => (string) $o['designation'],
            'etat' => (string) $o['etat_id'],
            'destination' => (string) $o['destination_id'],
            'lieu' => (string) $o['lieu_id'],
            'date_entree' => (string) $o['date_entree'],
            'mode_entree' => (string) $o['mode_entree_id'],
            'cp' => $cp,
        ], true, '/objets/'.$code.'/modifier')->statut();
    }

    /** @return array<string, mixed> */
    private function valeurs(string $code): array
    {
        $json = $this->ligne('SELECT champs_perso FROM stock_objets WHERE code = ?', [$code])['champs_perso'];
        $valeurs = \is_string($json) ? json_decode($json, true) : [];

        return \is_array($valeurs) ? $valeurs : [];
    }

    private function colonneExiste(string $table, string $colonne): bool
    {
        return 1 === $this->nombre('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?', [$table, $colonne]);
    }

    public function testChampsFournisEtChampsSysteme(): void
    {
        $page = $this->admin()->get('/admin/champs');
        self::assertSame(200, $page->statut());
        $texte = self::texte($page->corps());
        foreach (['Taille de roues', 'Nombre de vitesses', 'Freins', 'Capacité de la batterie', 'Chargeur fourni', 'Référence fabricant', 'Champs fixes de la fiche (7)'] as $attendu) {
            self::assertStringContainsString($attendu, $texte);
        }
        self::assertSame($this->categorie('vae'), $this->nombre("SELECT categorie_id FROM champs_definitions WHERE code = 'batterie_etat'"), 'champs batterie réservés aux VAE');
        self::assertTrue($this->colonneExiste('stock_objets', 'cp_taille_roues'), 'index des champs fournis filtrables');
        self::assertFalse($this->colonneExiste('stock_objets', 'cp_freins'));

        // Un champ système ne se supprime pas, ne se désactive pas ; seule sa visibilité publique se règle.
        $admin = $this->admin();
        $designation = $this->champId('designation');
        $admin->get('/admin/champs/'.$designation);
        $admin->post('/admin/champs/'.$designation.'/supprimer', [], true, '/admin/champs/'.$designation);
        $admin->post('/admin/champs/'.$designation.'/desactiver', [], true, '/admin/champs/'.$designation);
        self::assertSame(1, $this->nombre('SELECT actif FROM champs_definitions WHERE id = ?', [$designation]));
        self::assertSame(303, $this->modifierChamp($admin, 'designation', ['libelle' => 'Autre', 'type' => 'nombre']));
        self::assertSame(['Désignation', 'texte', 0], array_values($this->ligne('SELECT libelle, type, public FROM champs_definitions WHERE id = ?', [$designation])), 'public décoché, le reste inchangé');
        self::assertStringNotContainsString('name="libelle"', $admin->get('/admin/champs/'.$designation)->corps());

        // Réservé à l'administrateur.
        self::assertSame(403, $this->gestionnaire()->get('/admin/champs')->statut());
    }

    public function testCycleDeVieValidationFiltresExport(): void
    {
        $admin = $this->admin();
        $velo = 'f'.$this->famille('velo');
        $this->creerChamp($admin, ['libelle' => 'Cadre', 'type' => 'liste', 'portee' => $velo, 'valeurs' => "Acier\nAluminium\nCarbone", 'filtrable' => '1', 'public' => '1']);
        self::assertSame(['cadre', 'liste', 1, 1], array_values($this->ligne("SELECT code, type, filtrable, public FROM champs_definitions WHERE libelle = 'Cadre'")));
        self::assertTrue($this->colonneExiste('stock_objets', 'cp_cadre'), 'colonne virtuelle indexée créée');
        self::assertSame(1, $this->nombre("SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'stock_objets' AND COLUMN_NAME = 'cp_cadre'"));
        self::assertSame(1, $this->nombre("SELECT COUNT(*) FROM journal WHERE entite_type = 'champ' AND type_evenement = 'creation' AND entite_code = 'stock.objet/cadre'"));

        // Règles de la définition.
        $this->creerChamp($admin, ['libelle' => 'Autre cadre', 'code' => 'cadre', 'type' => 'texte', 'portee' => ''], 422);
        $this->creerChamp($admin, ['libelle' => 'Note', 'type' => 'texte', 'portee' => '', 'filtrable' => '1'], 422);
        $this->creerChamp($admin, ['libelle' => 'Vide', 'type' => 'liste', 'portee' => '', 'valeurs' => ''], 422);
        $this->creerChamp($admin, ['libelle' => 'Bornes', 'type' => 'nombre', 'portee' => '', 'min' => '10', 'max' => '2'], 422);

        // Saisie : validation par type ; le champ VAE est ignoré pour un vélo de ville.
        $benevole = $this->benevole();
        $formulaire = $benevole->get('/objets/nouveau?famille=velo')->corps();
        self::assertStringContainsString('name="cp[cadre]"', $formulaire);
        self::assertStringContainsString('data-categorie="'.$this->categorie('vae').'"', $formulaire, 'champs VAE marqués pour leur catégorie');
        self::assertStringContainsString('Valeur trop grande : 40 au maximum.', $this->objet($benevole, 'Vélo', ['nb_vitesses' => '99'], attendu: 422));
        self::assertStringContainsString('Choisissez une valeur proposée.', $this->objet($benevole, 'Vélo', ['cadre' => 'Titane'], attendu: 422));
        self::assertStringContainsString('Indiquez un nombre', $this->objet($benevole, 'Vélo', ['poids' => 'lourd'], attendu: 422));
        $code = $this->objet($benevole, 'Vélo de ville', ['cadre' => 'Aluminium', 'nb_vitesses' => '7', 'poids' => '14,5', 'chargeur_fourni' => '1', 'freins' => '']);
        self::assertSame(['cadre' => 'Aluminium', 'nb_vitesses' => 7, 'poids' => 14.5], $this->valeurs($code), 'normalisé, champ hors catégorie ignoré, vide non enregistré');
        $vae = $this->objet($benevole, 'VAE', ['chargeur_fourni' => '1', 'batterie_capacite' => '400'], 'vae');
        self::assertSame(['batterie_capacite' => 400, 'chargeur_fourni' => 1], $this->valeurs($vae));

        $fiche = self::texte($benevole->get('/objets/'.$code)->corps());
        self::assertStringContainsString('Cadre Aluminium', $fiche);
        self::assertStringContainsString('Poids 14,5 kg', $fiche);
        self::assertStringContainsString('Chargeur fourni Oui', self::texte($benevole->get('/objets/'.$vae)->corps()));

        // Filtres (colonne indexée ou JSON), recherche en texte intégral, export.
        self::assertStringContainsString('name="cp[cadre]"', $benevole->get('/objets?famille=velo')->corps());
        self::assertStringContainsString($code, $benevole->get('/objets?cp%5Bcadre%5D=Aluminium')->corps());
        self::assertStringNotContainsString($code, $benevole->get('/objets?cp%5Bcadre%5D=Carbone')->corps());
        self::assertStringContainsString($code, $benevole->get('/objets?cp%5Bnb_vitesses%5D%5Bmin%5D=5')->corps());
        self::assertStringNotContainsString($code, $benevole->get('/objets?cp%5Bnb_vitesses%5D%5Bmin%5D=8')->corps());
        $liste = $benevole->get('/objets?cp%5Bchargeur_fourni%5D=1')->corps();
        self::assertStringContainsString($vae, $liste);
        self::assertStringNotContainsString('/objets/'.$code.'"', $liste);
        self::assertStringContainsString('cp%5Bcadre%5D=Aluminium', $benevole->get('/objets?cp%5Bcadre%5D=Aluminium')->corps(), 'filtre conservé dans le lien d\'export');
        self::assertStringContainsString($code, $benevole->get('/objets?q=aluminium')->corps(), 'recherche dans les champs textuels');
        $export = $benevole->get('/objets/export?cp%5Bcadre%5D=Aluminium')->corps();
        self::assertStringContainsString(';Cadre', $export);
        self::assertStringContainsString(';Aluminium', $export);
        self::assertStringContainsString(';"14,5"', $export, 'nombre à la française');
        self::assertSame(1, substr_count($export, "\r\nVELO-"), 'filtre appliqué à l\'export');

        // Journal : ancienne et nouvelle valeur, libellé du champ.
        self::assertSame(303, $this->modifierObjet($benevole, $code, ['cadre' => 'Carbone', 'nb_vitesses' => '7', 'poids' => '14.5']));
        $ligne = $this->ligne("SELECT ancienne_valeur, nouvelle_valeur, contexte FROM journal WHERE entite_code = ? AND champ = 'cp.cadre'", [$code]);
        self::assertSame(['Aluminium', 'Carbone', ['champ_perso' => 'Cadre']], [$ligne['ancienne_valeur'], $ligne['nouvelle_valeur'], json_decode((string) $ligne['contexte'], true)]);
        self::assertSame(0, $this->nombre("SELECT COUNT(*) FROM journal WHERE entite_code = ? AND champ IN ('cp.poids', 'cp.nb_vitesses')", [$code]), 'valeurs inchangées non journalisées');
        self::assertStringContainsString('Cadre : Aluminium → Carbone', self::texte($benevole->get('/objets/'.$code.'/historique')->corps()));

        // Type verrouillé dès qu'une valeur existe ; suppression refusée ; désactivation conservatrice.
        self::assertSame(422, $this->modifierChamp($admin, 'cadre', ['libelle' => 'Cadre', 'type' => 'texte', 'portee' => $velo]));
        self::assertStringContainsString('Type verrouillé : 1 fiche(s)', self::texte($admin->get('/admin/champs/'.$this->champId('cadre'))->corps()));
        self::assertSame(303, $this->modifierChamp($admin, 'cadre', ['libelle' => 'Matériau du cadre', 'type' => 'liste', 'portee' => $velo, 'valeurs' => "Acier\nAluminium\nCarbone\nBambou", 'filtrable' => '1']));
        $admin->post('/admin/champs/'.$this->champId('cadre').'/supprimer', [], true, '/admin/champs/'.$this->champId('cadre'));
        self::assertSame(1, $this->nombre("SELECT COUNT(*) FROM champs_definitions WHERE code = 'cadre'"), 'suppression refusée : des valeurs existent');
        $admin->post('/admin/champs/'.$this->champId('cadre').'/desactiver', [], true, '/admin/champs');
        self::assertFalse($this->colonneExiste('stock_objets', 'cp_cadre'), 'index retiré avec le champ désactivé');
        self::assertStringNotContainsString('Matériau du cadre', $benevole->get('/objets/'.$code)->corps());
        self::assertStringNotContainsString('name="cp[cadre]"', $benevole->get('/objets/'.$code.'/modifier')->corps());
        self::assertSame(303, $this->modifierObjet($benevole, $code, ['nb_vitesses' => '8', 'poids' => '14.5']));
        self::assertSame('Carbone', $this->valeurs($code)['cadre'] ?? null, 'la valeur d\'un champ désactivé est conservée');
        $admin->post('/admin/champs/'.$this->champId('cadre').'/reactiver', [], true, '/admin/champs');
        self::assertTrue($this->colonneExiste('stock_objets', 'cp_cadre'));
        self::assertStringContainsString('Matériau du cadre Carbone', self::texte($benevole->get('/objets/'.$code)->corps()));

        // Sans valeur : le type change, puis le champ se supprime (et sa colonne avec).
        $this->creerChamp($admin, ['libelle' => 'Garantie', 'type' => 'date', 'portee' => '', 'filtrable' => '1']);
        self::assertSame('date', $this->ligne("SELECT DATA_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'stock_objets' AND COLUMN_NAME = 'cp_garantie'")['DATA_TYPE']);
        self::assertSame(303, $this->modifierChamp($admin, 'garantie', ['libelle' => 'Garantie', 'type' => 'nombre', 'portee' => '', 'filtrable' => '1', 'unite' => 'mois']));
        self::assertSame('decimal', $this->ligne("SELECT DATA_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'stock_objets' AND COLUMN_NAME = 'cp_garantie'")['DATA_TYPE'], 'colonne recréée au nouveau type');
        $admin->post('/admin/champs/'.$this->champId('garantie').'/supprimer', [], true, '/admin/champs/'.$this->champId('garantie'));
        self::assertSame(0, $this->nombre("SELECT COUNT(*) FROM champs_definitions WHERE code = 'garantie'"));
        self::assertFalse($this->colonneExiste('stock_objets', 'cp_garantie'));
        self::assertSame(1, $this->nombre("SELECT COUNT(*) FROM journal WHERE entite_type = 'champ' AND type_evenement = 'suppression' AND entite_code = 'stock.objet/garantie'"));

        // Réparation des index.
        $this->pdo->exec('ALTER TABLE stock_objets DROP COLUMN cp_cadre');
        $sortie = fopen('php://memory', 'w+');
        self::assertIsResource($sortie);
        self::assertSame(0, (new Console($this->navigateur()->kernel(), $sortie, $sortie))->executer(['stock:indexer-champs']));
        self::assertTrue($this->colonneExiste('stock_objets', 'cp_cadre'));
    }

    public function testObligatoireEtTypesDeReference(): void
    {
        $admin = $this->admin();
        $benevole = $this->benevole();
        $ancien = $this->objet($benevole, 'Vélo ancien', []);
        $this->pdo->exec("INSERT INTO tiers (type, nom, prenom, consentement_le) VALUES ('personne', 'Garnier', 'Sophie', UTC_TIMESTAMP())");
        $tiers = (int) $this->pdo->lastInsertId();
        $this->creerChamp($admin, ['libelle' => 'Révisé par', 'type' => 'tiers', 'portee' => '']);
        $this->creerChamp($admin, ['libelle' => 'Rangement', 'type' => 'lieu', 'portee' => '']);
        $this->creerChamp($admin, ['libelle' => 'Notice', 'type' => 'url', 'portee' => '']);
        $this->creerChamp($admin, ['libelle' => 'Accessoires inclus', 'type' => 'multi', 'portee' => '', 'valeurs' => "Antivol\nÉclairage\nPanier"]);
        self::assertSame(303, $this->modifierChamp($admin, 'poids', ['libelle' => 'Poids', 'type' => 'nombre', 'portee' => 'f'.$this->famille('velo'), 'min' => '0', 'max' => '100', 'unite' => 'kg', 'obligatoire' => '1', 'public' => '1']));

        // Une fiche incomplète reste consultable ; son prochain enregistrement exige le champ.
        self::assertSame(200, $benevole->get('/objets/'.$ancien)->statut());
        self::assertSame(422, $this->modifierObjet($benevole, $ancien, []));
        self::assertSame(422, $this->modifierObjet($benevole, $ancien, ['poids' => '12', 'notice' => 'javascript:alert(1)']), 'URL http(s) seulement');
        self::assertSame(422, $this->modifierObjet($benevole, $ancien, ['poids' => '12', 'revise_par' => '999999']), 'tiers inexistant');
        self::assertSame(422, $this->modifierObjet($benevole, $ancien, ['poids' => '12', 'accessoires_inclus' => ['Sacoche']]));
        self::assertSame(303, $this->modifierObjet($benevole, $ancien, ['poids' => '12', 'revise_par' => (string) $tiers, 'rangement' => (string) $this->atelier,
            'notice' => 'https://exemple.org/notice.pdf', 'accessoires_inclus' => ['Panier', 'Antivol']]));
        self::assertSame(['accessoires_inclus' => ['Antivol', 'Panier'], 'notice' => 'https://exemple.org/notice.pdf', 'poids' => 12, 'rangement' => $this->atelier, 'revise_par' => $tiers], $this->valeurs($ancien));
        $fiche = $benevole->get('/objets/'.$ancien)->corps();
        self::assertStringContainsString('<a href="/tiers/'.$tiers.'">Sophie Garnier</a>', $fiche);
        self::assertStringContainsString('Antivol, Panier', $fiche);
        self::assertStringContainsString('href="https://exemple.org/notice.pdf" rel="noopener noreferrer nofollow"', $fiche);
        self::assertSame('T-'.$tiers, $this->ligne("SELECT nouvelle_valeur FROM journal WHERE champ = 'cp.revise_par'")['nouvelle_valeur'], 'tiers noté par son numéro (ADR 0016)');

        // Le lecteur ne voit pas le nom du tiers.
        $this->creerCompte('lea', Role::Lecteur);
        $lecteur = $this->navigateur(ip: '192.0.2.152');
        $lecteur->connecter('lea', self::MOT_DE_PASSE);
        $vu = $lecteur->get('/objets/'.$ancien)->corps();
        self::assertStringNotContainsString('Garnier', $vu);
        self::assertStringContainsString('T-'.$tiers, $vu);
    }

    public function testChampsDesArticles(): void
    {
        $admin = $this->admin();
        $this->creerChamp($admin, ['libelle' => 'Diamètre', 'type' => 'nombre', 'portee' => '', 'unite' => 'mm', 'filtrable' => '1', 'public' => '1'], 303, 'stock.article');
        self::assertSame(0, $this->nombre("SELECT public FROM champs_definitions WHERE cible = 'stock.article' AND code = 'diametre'"), 'articles jamais publics');
        self::assertTrue($this->colonneExiste('stock_articles', 'cp_diametre'));

        $benevole = $this->benevole();
        $benevole->get('/articles/nouveau');
        self::assertStringContainsString('name="cp[diametre]"', $benevole->get('/articles/nouveau')->corps());
        $reponse = $benevole->post('/articles', [
            'designation' => 'Chambre à air 26"',
            'categorie' => (string) $this->valeurId('stock.categorie_article', 'chambres_a_air'),
            'unite' => (string) $this->valeurId('stock.unite', 'piece'),
            'etat' => 'neuf',
            'cp' => ['diametre' => '559'],
        ], true, '/articles/nouveau');
        self::assertSame(303, $reponse->statut(), self::texte($reponse->corps()));
        $code = substr((string) $reponse->entete('Location'), \strlen('/articles/'));
        self::assertSame(['diametre' => 559], json_decode((string) $this->ligne('SELECT champs_perso FROM stock_articles WHERE code = ?', [$code])['champs_perso'], true));
        self::assertStringContainsString('Diamètre 559 mm', self::texte($benevole->get('/articles/'.$code)->corps()));
        self::assertStringContainsString($code, $benevole->get('/articles?cp%5Bdiametre%5D%5Bmax%5D=600')->corps());
        self::assertStringNotContainsString($code, $benevole->get('/articles?cp%5Bdiametre%5D%5Bmin%5D=600')->corps());

        // Le champ a une valeur : il ne se supprime plus.
        $id = $this->champId('diametre', 'stock.article');
        $admin->get('/admin/champs/'.$id);
        self::assertStringContainsString('1 fiche(s) portent une valeur', self::texte($admin->get('/admin/champs/'.$id)->corps()));
        $admin->post('/admin/champs/'.$id.'/supprimer', [], true, '/admin/champs/'.$id);
        self::assertSame(1, $this->nombre('SELECT COUNT(*) FROM champs_definitions WHERE id = ?', [$id]));
    }
}
