<?php

declare(strict_types=1);

namespace PortailAsso\Tests\Integration\Stock;

use PortailAsso\Tests\Support\Images;
use PortailAsso\Tests\Support\Navigateur;

/**
 * ACCEPTANCE_TESTS phase 18 — consultation publique et API (SPECIFICATION.md §18) :
 * désactivée par défaut ; activée, seuls les objets de l'association,
 * disponibles, à destination publiée sont exposés, avec les seuls champs publics
 * et leurs photos. Aucune donnée de tiers, numéro de série ou de marquage,
 * lieu, commentaire ni champ non public dans les réponses HTML et JSON. Cache
 * HTTP, absence de cookie, CORS limité aux origines configurées.
 */
final class PublicTest extends StockInstalle
{
    /** Valeurs qui ne doivent jamais sortir d'une page ou d'une réponse publique. */
    private const SECRETS = ['SERIE-SECRETE', 'MARQUAGE-SECRET', 'Commentaire interne', 'Garage secret', 'Dupont', 'dupont@exemple.org', 'REF-SECRETE', 'T-'];

    private string $sources;

    /** @param array<string, int|string|null> $colonnes */
    private function objet(string $code, string $destination, string $disponibilite, string $designation, array $colonnes = []): void
    {
        $colonnes += ['detention' => 'association', 'proprietaire_id' => null, 'confie_etape' => null, 'supprime_le' => null, 'champs_perso' => null, 'provenance_id' => null];
        $this->pdo->prepare('INSERT INTO stock_objets (code, famille_id, categorie_id, designation, marque, couleur, taille, numero_serie, numero_marquage, etat_id, destination_id, detention, proprietaire_id, confie_etape,
                lieu_id, date_entree, mode_entree_id, provenance_id, prix_vente_envisage, commentaire, champs_perso, recherche_texte, disponibilite_cache, supprime_le, cree_par)
            SELECT ?, f.id, c.id, ?, \'Peugeot\', \'Vert\', \'M\', ?, \'MARQUAGE-SECRET\', ?, ?, ?, ?, ?, (SELECT id FROM stock_lieux LIMIT 1), \'2026-11-01\', ?, ?, 120, \'Commentaire interne : selle à changer\', ?, ?, ?, ?, 1
            FROM stock_familles f JOIN stock_categories c ON c.famille_id = f.id WHERE f.code = \'velo\' AND c.code = \'ville\'')
            ->execute([$code, $designation, 'SERIE-SECRETE-'.$code, $this->valeurId('stock.etat', 'bon'), $this->valeurId('stock.destination', $destination), $colonnes['detention'], $colonnes['proprietaire_id'], $colonnes['confie_etape'],
                $this->valeurId('stock.mode_entree', 'don'), $colonnes['provenance_id'], $colonnes['champs_perso'], strtolower($code), $disponibilite, $colonnes['supprime_le']]);
    }

    /** @param array<string, string> $entetes */
    private static function anonyme(Navigateur $nav, string $uri, array $entetes = []): \PortailAsso\Core\Kernel\Http\Response
    {
        return $nav->get($uri, $entetes);
    }

    private function sansSecret(string $contenu, string $contexte): void
    {
        foreach (self::SECRETS as $secret) {
            self::assertStringNotContainsString($secret, $contenu, $contexte.' : « '.$secret.' » ne doit pas être public');
        }
    }

    public function testConsultationEtApiPubliques(): void
    {
        $this->sources = $this->racine->chemin.'/sources';
        mkdir($this->sources);
        $this->pdo->prepare('INSERT INTO stock_lieux (nom, type_id) VALUES (?, ?)')->execute(['Garage secret de Léognan', $this->valeurId('stock.type_lieu', 'atelier')]);
        $this->pdo->exec("INSERT INTO tiers (type, nom, prenom, email, cree_le) VALUES ('personne', 'Dupont', 'Jeanne', 'dupont@exemple.org', UTC_TIMESTAMP())");
        $tiers = (int) $this->pdo->lastInsertId();
        // Défense en profondeur : un champ « tiers » marqué public directement en base reste masqué.
        $velo = $this->nombre("SELECT id FROM stock_familles WHERE code = 'velo'");
        $this->pdo->prepare("INSERT INTO champs_definitions (cible, famille_id, code, libelle, type, public, ordre) VALUES ('stock.objet', ?, 'donateur_cp', 'Donateur', 'tiers', 1, 300)")->execute([$velo]);
        $this->pdo->exec("UPDATE champs_definitions SET public = 1 WHERE cible = 'stock.objet' AND code = 'taille_roues'");
        $champs = json_encode(['taille_roues' => '26"', 'reference_fabricant' => 'REF-SECRETE', 'donateur_cp' => $tiers], JSON_THROW_ON_ERROR);

        // Les disponibilités ci-dessous sont posées directement (sans prêt ni intervention) :
        // la maintenance quotidienne, lancée à la connexion d'un administrateur, les corrigerait.
        $this->pdo->exec("INSERT INTO taches_executions (nom, declencheur, debut_le, fin_le, resultat, rapport) VALUES ('core.maintenance', 'cron', UTC_TIMESTAMP(), UTC_TIMESTAMP(), 'ok', 'test')");
        $this->objet('VELO-000001', 'vente', 'disponible', 'Vélo de ville vert', ['provenance_id' => $tiers, 'champs_perso' => $champs]);
        $this->objet('VELO-000002', 'pret', 'reserve', 'Vélo réservé');
        $this->objet('VELO-000003', 'don', 'disponible', 'Vélo à donner');
        $this->objet('VELO-000004', 'vente', 'disponible', 'Vélo confié', ['detention' => 'confie', 'proprietaire_id' => $tiers, 'confie_etape' => 'en_cours']);
        $this->objet('VELO-000005', 'vente', 'disponible', 'Vélo jeté', ['supprime_le' => '2026-11-15 10:00:00']);
        $this->objet('VELO-000006', 'pret', 'disponible', 'Vélo à prêter');

        // Désactivée par défaut : connexion exigée.
        $visiteur = $this->navigateur(ip: '192.0.2.181');
        $reponse = self::anonyme($visiteur, '/public/objets');
        self::assertSame(302, $reponse->statut());
        self::assertSame('/connexion?retour=%2Fpublic%2Fobjets', $reponse->entete('Location'));
        foreach (['/api/v1/public/objets', '/api/v1/public/objets/VELO-000001', '/api/v1/public/categories', '/api/v1/public/sante'] as $uri) {
            $reponse = self::anonyme($visiteur, $uri);
            self::assertSame(401, $reponse->statut(), $uri);
            self::assertSame('401', json_decode($reponse->corps(), true)['erreur']['code'] ?? null);
        }
        self::assertSame(302, self::anonyme($visiteur, '/public/objets/VELO-000001')->statut());
        self::assertStringNotContainsString('Voir le catalogue', $visiteur->get('/connexion')->corps());

        // Aperçu pour un compte connecté, jamais mis en cache.
        $admin = $this->navigateur(ip: '192.0.2.182');
        $admin->connecter(self::ADMIN, self::MOT_DE_PASSE);
        $apercu = $admin->get('/public/objets');
        self::assertSame(200, $apercu->statut());
        self::assertStringContainsString('Aperçu : la consultation publique est désactivée', $apercu->corps());
        self::assertSame('private, no-store', $apercu->entete('Cache-Control'));
        self::assertStringNotContainsString('Visible sur le catalogue public', $admin->get('/objets/VELO-000001')->corps());

        // Photos : une pour l'objet public, une pour l'objet réservé.
        foreach (['VELO-000001', 'VELO-000002'] as $code) {
            $admin->get('/objets/'.$code);
            self::assertSame(303, $admin->televerser('/objets/'.$code.'/photos', [], ['photo' => Images::jpeg($this->sources, 800, 600, $code.'.jpg')], '/objets/'.$code)->statut());
        }
        $photoPublique = (string) $this->ligne("SELECT f.uuid FROM photos p JOIN fichiers f ON f.id = p.fichier_id JOIN stock_objets o ON o.id = p.entite_id WHERE p.entite_type = 'stock.objet' AND o.code = 'VELO-000001'")['uuid'];
        $photoReservee = (string) $this->ligne("SELECT f.uuid FROM photos p JOIN fichiers f ON f.id = p.fichier_id JOIN stock_objets o ON o.id = p.entite_id WHERE p.entite_type = 'stock.objet' AND o.code = 'VELO-000002'")['uuid'];

        // Réglages : réservés à l'administrateur, adresses vérifiées.
        $page = $admin->get('/admin/public');
        self::assertSame(200, $page->statut());
        self::assertStringContainsString('2 fiche(s) publiée(s)', self::texte($page->corps()), 'Prêt et Vente par défaut : VELO-000001 et VELO-000006');
        $reglages = ['actif' => '1', 'contact' => "Atelier le samedi de 10 h à 12 h\n12 rue du Vélo", 'origines' => 'https://www.exemple.org/', 'choix' => ['stock.objets' => ['pret', 'vente']]];
        self::assertSame(422, $admin->post('/admin/public', ['origines' => 'https://www.exemple.org/catalogue'] + $reglages, true, '/admin/public')->statut());
        self::assertSame(303, $admin->post('/admin/public', $reglages, true, '/admin/public')->statut());
        self::assertSame(['https://www.exemple.org'], json_decode((string) $this->ligne("SELECT valeur FROM parametres WHERE cle = 'public.origines_cors'")['valeur'], true));
        self::assertSame(1, $this->nombre("SELECT COUNT(*) FROM journal WHERE entite_type = 'parametre' AND entite_code = 'public.actif'"));
        $this->creerCompte('gaston', \PortailAsso\Core\Domain\Securite\Role::Gestionnaire);
        $gestionnaire = $this->navigateur(ip: '192.0.2.183');
        $gestionnaire->connecter('gaston', self::MOT_DE_PASSE);
        self::assertSame(403, $gestionnaire->get('/admin/public')->statut());
        self::assertStringContainsString('Visible sur le catalogue public', $gestionnaire->get('/objets/VELO-000001')->corps());
        self::assertStringNotContainsString('Visible sur le catalogue public', $gestionnaire->get('/objets/VELO-000002')->corps());

        // Liste publique : seuls VELO-000001 et VELO-000006, sans secret, mise en cache, sans cookie.
        $visiteur = $this->navigateur(ip: '192.0.2.184');
        $liste = self::anonyme($visiteur, '/public/objets');
        self::assertSame(200, $liste->statut());
        $texte = self::texte($liste->corps());
        self::assertStringContainsString('Vélo de ville vert', $texte);
        self::assertStringContainsString('Vélo à prêter', $texte);
        foreach (['Vélo réservé', 'Vélo à donner', 'Vélo confié', 'Vélo jeté'] as $absent) {
            self::assertStringNotContainsString($absent, $texte);
        }
        self::assertStringContainsString('2 objet(s) disponible(s)', $texte);
        self::assertStringContainsString('12 rue du Vélo', $texte);
        $this->sansSecret($liste->corps(), 'liste HTML');
        self::assertSame('public, max-age=300', $liste->entete('Cache-Control'));
        self::assertSame([], $liste->cookies(), 'aucun cookie sur une réponse mise en cache');
        self::assertSame('noindex, nofollow', $liste->entete('X-Robots-Tag'));
        self::assertStringContainsString('<meta name="robots" content="noindex, nofollow">', $liste->corps());
        $etag = (string) $liste->entete('ETag');
        self::assertNotSame('', $etag);
        $nonModifie = self::anonyme($visiteur, '/public/objets', ['If-None-Match' => $etag]);
        self::assertSame(304, $nonModifie->statut());
        self::assertSame('', $nonModifie->corps());
        self::assertStringContainsString('Vélo à prêter', self::texte(self::anonyme($visiteur, '/public/objets?destination=pret')->corps()));
        self::assertStringNotContainsString('Vélo de ville vert', self::texte(self::anonyme($visiteur, '/public/objets?destination=pret')->corps()));
        self::assertStringContainsString('Voir le catalogue', $visiteur->get('/connexion')->corps());

        // Fiche publique.
        $fiche = self::anonyme($visiteur, '/public/objets/VELO-000001');
        self::assertSame(200, $fiche->statut());
        $texte = self::texte($fiche->corps());
        foreach (['Vélo de ville vert', 'Peugeot', 'Vert', 'Taille de roues', '26"', '120,00 €', 'Bon'] as $attendu) {
            self::assertStringContainsString($attendu, $texte);
        }
        self::assertStringNotContainsString('Donateur', $texte, 'un champ « tiers » n\'est jamais public');
        $this->sansSecret($fiche->corps(), 'fiche HTML');
        foreach (['VELO-000002', 'VELO-000003', 'VELO-000004', 'VELO-000005', 'VELO-999999'] as $code) {
            self::assertSame(404, self::anonyme($visiteur, '/public/objets/'.$code)->statut(), $code);
            self::assertSame(404, self::anonyme($visiteur, '/api/v1/public/objets/'.$code)->statut(), $code);
        }

        // API : liste, CORS limité aux origines configurées.
        $api = self::anonyme($visiteur, '/api/v1/public/objets?par_page=1', ['Origin' => 'https://www.exemple.org']);
        self::assertSame(200, $api->statut());
        self::assertSame('application/json; charset=utf-8', $api->entete('Content-Type'));
        self::assertSame('https://www.exemple.org', $api->entete('Access-Control-Allow-Origin'));
        self::assertSame('Origin', $api->entete('Vary'));
        self::assertSame('2', $api->entete('X-Total-Count'));
        self::assertStringContainsString('rel="next"', (string) $api->entete('Link'));
        self::assertSame('public, max-age=300', $api->entete('Cache-Control'));
        self::assertSame('noindex, nofollow', $api->entete('X-Robots-Tag'));
        $this->sansSecret($api->corps(), 'API liste');
        $json = json_decode($api->corps(), true);
        self::assertSame(['page' => 1, 'par_page' => 1, 'total' => 2, 'pages' => 2], $json['pagination']);
        self::assertNull(self::anonyme($visiteur, '/api/v1/public/objets', ['Origin' => 'https://pirate.example'])->entete('Access-Control-Allow-Origin'));

        $objet = json_decode(self::anonyme($visiteur, '/api/v1/public/objets/VELO-000001')->corps(), true)['donnees'];
        self::assertSame(['code', 'url', 'famille', 'categorie', 'destination', 'designation', 'marque', 'modele', 'couleur', 'taille', 'etat', 'prix_vente_envisage', 'caracteristiques', 'photos'], array_keys($objet));
        self::assertSame(['VELO-000001', 'Peugeot', null, '120.00', 'vente'], [$objet['code'], $objet['marque'], $objet['modele'], $objet['prix_vente_envisage'], $objet['destination']['code']]);
        self::assertSame([['code' => 'taille_roues', 'libelle' => 'Taille de roues', 'valeur' => '26"']], $objet['caracteristiques']);
        self::assertCount(1, $objet['photos']);
        self::assertStringEndsWith('/public/objets/VELO-000001/photos/'.$photoPublique, $objet['photos'][0]['url']);
        $this->sansSecret((string) json_encode($objet, JSON_UNESCAPED_UNICODE), 'API fiche');

        $categories = json_decode(self::anonyme($visiteur, '/api/v1/public/categories')->corps(), true)['donnees'];
        self::assertSame([['code' => 'pret', 'libelle' => 'Prêt'], ['code' => 'vente', 'libelle' => 'Vente']], $categories['destinations']);
        self::assertSame(2, $categories['categories'][0]['nombre']);
        self::assertSame(['M'], $categories['tailles']);
        self::assertSame('v1', json_decode(self::anonyme($visiteur, '/api/v1/public/sante')->corps(), true)['api']);

        // Photos : servies pour l'objet public seulement ; /media reste réservé aux comptes.
        $photo = self::anonyme($visiteur, '/public/objets/VELO-000001/photos/'.$photoPublique.'/miniature');
        self::assertSame(200, $photo->statut());
        self::assertSame('image/jpeg', $photo->entete('Content-Type'));
        self::assertSame('public, max-age=300', $photo->entete('Cache-Control'));
        self::assertSame(404, self::anonyme($visiteur, '/public/objets/VELO-000002/photos/'.$photoReservee)->statut());
        self::assertSame(404, self::anonyme($visiteur, '/public/objets/VELO-000001/photos/'.$photoReservee)->statut());
        self::assertSame(403, self::anonyme($visiteur, '/media/'.$photoPublique)->statut());

        // Un champ fixe rendu non public disparaît ; la destination « Don » publiée fait apparaître VELO-000003.
        $this->pdo->exec("UPDATE champs_definitions SET public = 0 WHERE cible = 'stock.objet' AND code = 'marque'");
        $objet = json_decode(self::anonyme($visiteur, '/api/v1/public/objets/VELO-000001')->corps(), true)['donnees'];
        self::assertArrayNotHasKey('marque', $objet);
        self::assertStringNotContainsString('Peugeot', self::anonyme($visiteur, '/public/objets/VELO-000001')->corps());
        self::assertSame(303, $admin->post('/admin/public', ['indexation' => '1', 'choix' => ['stock.objets' => ['pret', 'vente', 'don']]] + $reglages, true, '/admin/public')->statut());
        self::assertSame('3', self::anonyme($visiteur, '/api/v1/public/objets')->entete('X-Total-Count'));
        $liste = self::anonyme($visiteur, '/public/objets');
        self::assertNull($liste->entete('X-Robots-Tag'), 'indexation autorisée');
        self::assertStringNotContainsString('name="robots"', $liste->corps());

        // Désactivée à nouveau : tout se referme.
        self::assertSame(303, $admin->post('/admin/public', ['choix' => ['stock.objets' => ['pret', 'vente']]] + array_diff_key($reglages, ['actif' => 1]), true, '/admin/public')->statut());
        self::assertSame(401, self::anonyme($visiteur, '/api/v1/public/objets')->statut());
        self::assertSame(302, self::anonyme($visiteur, '/public/objets/VELO-000001/photos/'.$photoPublique)->statut());
    }
}
