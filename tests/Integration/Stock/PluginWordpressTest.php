<?php

declare(strict_types=1);

namespace PortailAsso\Tests\Integration\Stock;

/**
 * ACCEPTANCE_TESTS phase 19 — plugin WordPress `wp-plugin/portail-asso-wp`, de
 * bout en bout : un vrai WordPress (chemin dans PORTAIL_TEST_WP, test ignoré
 * sinon) charge le plugin, dont les appels HTTP sont servis par le portail en
 * mémoire (filtre `pre_http_request`). Vérifie la grille, la fiche sur la même
 * page, les filtres, la pagination, l'échappement des données reçues, le cache
 * et la copie de secours, l'absence de toute écriture vers le portail.
 *
 * WordPress tourne dans un processus PHP séparé (tests/Support/wordpress/scenario.php) :
 * il doit être chargé dans la portée globale et modifie l'environnement PHP.
 */
final class PluginWordpressTest extends StockInstalle
{
    public function testCatalogueSurWordpress(): void
    {
        $wordpress = (string) getenv('PORTAIL_TEST_WP');
        if ('' === $wordpress || !is_file($wordpress.'/wp-settings.php')) {
            self::markTestSkipped('PORTAIL_TEST_WP : chemin d\'une copie de WordPress (git clone https://github.com/WordPress/WordPress).');
        }

        // Portail : deux vélos à vendre (dont un aux valeurs hostiles), un à prêter, consultation active.
        $this->pdo->prepare('INSERT INTO stock_lieux (nom, type_id) VALUES (?, ?)')->execute(['Atelier', $this->valeurId('stock.type_lieu', 'atelier')]);
        $this->pdo->exec("UPDATE champs_definitions SET public = 1 WHERE cible = 'stock.objet' AND code = 'taille_roues'");
        $objets = [
            ['VELO-000001', 'vente', 'Vélo de ville vert', 'M', '{"taille_roues": "26\""}'],
            ['VELO-000002', 'vente', '<script>alert("pirate")</script> Vélo', 'L', '{"taille_roues": "\"><img src=x onerror=alert(1)>"}'],
            ['VELO-000003', 'pret', 'Vélo à prêter', 'S', null],
        ];
        foreach ($objets as [$code, $destination, $designation, $taille, $champs]) {
            $this->pdo->prepare('INSERT INTO stock_objets (code, famille_id, categorie_id, designation, taille, numero_serie, etat_id, destination_id, detention, lieu_id, date_entree, mode_entree_id,
                    prix_vente_envisage, champs_perso, recherche_texte, disponibilite_cache, cree_par)
                SELECT ?, f.id, c.id, ?, ?, \'SERIE-SECRETE\', ?, ?, \'association\', (SELECT id FROM stock_lieux LIMIT 1), \'2026-11-01\', ?, 80, ?, ?, \'disponible\', 1
                FROM stock_familles f JOIN stock_categories c ON c.famille_id = f.id WHERE f.code = \'velo\' AND c.code = \'ville\'')
                ->execute([$code, $designation, $taille, $this->valeurId('stock.etat', 'bon'), $this->valeurId('stock.destination', $destination), $this->valeurId('stock.mode_entree', 'don'), $champs, strtolower($code)]);
        }
        $this->pdo->exec("UPDATE parametres SET valeur = 'true' WHERE cle = 'public.actif'");
        $commande = [\PHP_BINARY, '-d', 'memory_limit=512M', \dirname(__DIR__, 2).'/Support/wordpress/scenario.php', $wordpress, $this->racine->chemin];
        $processus = proc_open($commande, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $tubes);
        self::assertIsResource($processus);
        $sortie = (string) stream_get_contents($tubes[1]);
        $erreurs = (string) stream_get_contents($tubes[2]);
        self::assertSame(0, proc_close($processus), $erreurs.$sortie);
        $resultat = json_decode($sortie, true, 512, \JSON_THROW_ON_ERROR);
        $r = $resultat['rendus'];
        $v = $resultat['verifications'];

        // Réglages : adresse normalisée, adresses non valables refusées.
        self::assertSame('https://portail.asso.fr', $v['url']);
        self::assertSame([null, null, null, null], $v['invalides']);

        // Grille des vélos à vendre, un par page.
        self::assertStringContainsString('class="pa-catalogue__grille" style="--pa-colonnes:2"', $r['page1']);
        self::assertSame(1, substr_count($r['page1'], 'class="pa-carte"'));
        self::assertStringContainsString('Page 1 sur 2', $r['page1']);
        self::assertStringContainsString('href="/velos/?pa_page=2"', $r['page1']);
        self::assertStringNotContainsString('Vélo à prêter', $r['page1']);
        self::assertSame('http://portail.test/api/v1/public/objets?destination=vente&par_page=1', $resultat['appels'][0]['url']);

        // Le plus récent d'abord : le vélo aux valeurs hostiles, échappées ; puis la page 2.
        self::assertStringNotContainsString('<script>', $r['page1']);
        self::assertStringContainsString('&lt;script&gt;alert(&quot;pirate&quot;)&lt;/script&gt; Vélo', $r['page1']);
        self::assertStringContainsString('href="/velos/?pa_objet=VELO-000002"', $r['page1']);
        self::assertStringContainsString('href="/velos/?pa_objet=VELO-000001"', $r['page2']);
        self::assertStringContainsString('<a href="/velos/">← Précédent</a>', $r['page2']);

        // Fiche sur la même page, une seule par page.
        self::assertStringContainsString('class="pa-fiche"', $r['fiche']);
        self::assertStringContainsString('Taille de roues', $r['fiche']);
        self::assertStringNotContainsString('<img src=x', $r['fiche']);
        self::assertStringContainsString('&quot;&gt;&lt;img src=x onerror=alert(1)&gt;', $r['fiche']);
        self::assertStringContainsString('href="http://portail.test/public/objets/VELO-000002"', $r['fiche']);
        self::assertStringContainsString('href="/velos/"', $r['fiche'], 'retour à la liste');
        self::assertSame('', $r['seconde_fiche']);
        foreach ($r as $nom => $html) {
            self::assertStringNotContainsString('SERIE-SECRETE', $html, $nom);
        }

        // Objet inconnu ; code invalide ignoré.
        self::assertStringContainsString('Cet objet n’est plus disponible.', $r['inconnu']);
        self::assertStringContainsString('class="pa-catalogue__grille"', $r['code_invalide']);

        // Filtres du visiteur, seulement avec filtres="oui".
        self::assertStringContainsString('<select id="pa-1-taille" name="pa_taille">', $r['filtres']);
        self::assertStringContainsString("<option value=\"S\" selected='selected'>S</option>", $r['filtres']);
        self::assertStringContainsString('Vélo à prêter', $r['filtres']);
        self::assertSame(1, substr_count($r['filtres'], 'class="pa-carte"'));
        self::assertContains('http://portail.test/api/v1/public/objets?categorie=ville&par_page=12&taille=S', $v['appels_filtres']);
        self::assertSame(3, substr_count($r['sans_filtres'], 'class="pa-carte"'));

        // Cache, copie de secours, portail en panne ou consultation désactivée.
        self::assertSame(0, $v['appels_cache']);
        self::assertStringContainsString('pa_objet=VELO-000002', $r['secours']);
        self::assertStringContainsString('Le catalogue est momentanément indisponible.', $r['panne']);
        self::assertStringContainsString('Le catalogue est momentanément indisponible.', $r['desactive']);

        // Bloc : même rendu que le shortcode.
        self::assertStringContainsString('--pa-colonnes:4', $r['bloc']);
        self::assertStringContainsString('Vélo à prêter', $r['bloc']);

        // Lecture seule.
        self::assertSame(['GET'], array_values(array_unique(array_column($resultat['appels'], 'methode'))));
    }
}
