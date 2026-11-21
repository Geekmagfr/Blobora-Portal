<?php

/*
 * Scénario du test PluginWordpressTest, exécuté dans son propre processus PHP :
 * WordPress doit être chargé dans la portée globale. Arguments : copie de
 * WordPress, racine du portail de test. Les appels HTTP du plugin sont servis
 * par le portail en mémoire (Navigateur). Écrit sur la sortie un JSON :
 * { rendus: {nom: html}, appels: [{methode, url}], verifications: {nom: valeur} }.
 */

declare(strict_types=1);

use PortailAsso\Tests\Support\BaseDeTest;
use PortailAsso\Tests\Support\Navigateur;

[, $wordpress, $racine] = $argv;
require dirname(__DIR__, 3).'/vendor/autoload.php';

$portail = new Navigateur($racine, [new PortailAsso\Modules\Stock\Module()], '192.0.2.191');
$pdo = new PDO(BaseDeTest::dsn(), BaseDeTest::utilisateur(), BaseDeTest::motDePasse(), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$appels = [];
$enPanne = false;

preg_match('/dbname=([^;]+)/', BaseDeTest::dsn(), $base);
preg_match('/host=([^;]+)/', BaseDeTest::dsn(), $hote);
preg_match('/port=(\d+)/', BaseDeTest::dsn(), $port);
define('ABSPATH', $wordpress.'/');
define('DB_NAME', $base[1]);
define('DB_USER', BaseDeTest::utilisateur());
define('DB_PASSWORD', BaseDeTest::motDePasse());
define('DB_HOST', ($hote[1] ?? '127.0.0.1').':'.($port[1] ?? '3306'));
define('DB_CHARSET', 'utf8mb4');
define('DB_COLLATE', '');
define('WP_INSTALLING', true);
define('WP_DEBUG', false);
define('DISABLE_WP_CRON', true);
define('WP_CONTENT_DIR', $racine.'/wp-content');
$table_prefix = 'wpt_';
$_SERVER += ['HTTP_HOST' => 'asso.test', 'SERVER_NAME' => 'asso.test', 'REQUEST_METHOD' => 'GET', 'SERVER_PROTOCOL' => 'HTTP/1.1', 'REQUEST_URI' => '/'];

/** Pas d'e-mail d'installation (fonction « pluggable » de WordPress). */
function wp_new_blog_notification(): void
{
}

@mkdir(WP_CONTENT_DIR.'/plugins', 0o777, true);
@symlink(dirname(__DIR__, 3).'/wp-plugin/portail-asso-wp', WP_CONTENT_DIR.'/plugins/portail-asso-wp');

ob_start();
require ABSPATH.'wp-settings.php';
require_once ABSPATH.'wp-admin/includes/upgrade.php';
wp_install('Association de test', 'admin', 'admin@asso.test', false, '', 'motdepasse-de-test');
wp_installing(false);
require WP_CONTENT_DIR.'/plugins/portail-asso-wp/portail-asso-wp.php';
PortailAssoWp\Catalogue::enregistrer();
ob_end_clean();

add_filter('pre_http_request', static function ($pre, array $arguments, string $url) use ($portail, &$appels, &$enPanne): array {
    $appels[] = ['methode' => (string) ($arguments['method'] ?? 'GET'), 'url' => $url];
    if ($enPanne || !str_starts_with($url, 'http://portail.test/')) {
        return ['headers' => [], 'body' => 'Erreur', 'response' => ['code' => 503, 'message' => 'Service Unavailable'], 'cookies' => [], 'filename' => null];
    }
    $reponse = $portail->get(substr($url, strlen('http://portail.test')), ['Accept' => 'application/json']);

    return ['headers' => [], 'body' => $reponse->corps(), 'response' => ['code' => $reponse->statut(), 'message' => ''], 'cookies' => [], 'filename' => null];
}, 10, 3);

$rendus = [];
$verifications = [];
$rendre = static function (string $nom, string $shortcode, array $get = []) use (&$rendus): void {
    $_GET = $get;
    PortailAssoWp\Catalogue::reinitialiser();
    $rendus[$nom] = do_shortcode($shortcode);
};

update_option('portail_asso_wp', ['url' => 'http://portail.test', 'cache' => 5, 'texte_lien' => '']);
$verifications['url'] = PortailAssoWp\Reglages::normaliser_url(' https://portail.asso.fr/ ');
foreach (['javascript:alert(1)', 'ftp://portail.asso.fr', 'https://portail.asso.fr/?a=1', 'portail'] as $invalide) {
    $verifications['invalides'][] = PortailAssoWp\Reglages::normaliser_url($invalide);
}

$_SERVER['REQUEST_URI'] = '/velos/';
$rendre('page1', '[pa_stock liste="vente" par_page="1" colonnes="2"]');
$rendre('page2', '[pa_stock liste="vente" par_page="1"]', ['pa_page' => '2']);
$rendre('fiche', '[pa_stock liste="vente"]', ['pa_objet' => 'VELO-000002']);
$rendus['seconde_fiche'] = do_shortcode('[pa_stock liste="pret"]');
$rendre('inconnu', '[pa_stock]', ['pa_objet' => 'VELO-999999']);
$rendre('code_invalide', '[pa_stock]', ['pa_objet' => '../../admin']);
$avant = count($appels);
$rendre('filtres', '[pa_stock filtres="oui"]', ['pa_taille' => 'S', 'pa_categorie' => 'ville']);
$verifications['appels_filtres'] = array_column(array_slice($appels, $avant), 'url');
$rendre('sans_filtres', '[pa_stock]', ['pa_taille' => 'S']);

$avant = count($appels);
$rendre('cache', '[pa_stock liste="vente" par_page="1" colonnes="2"]');
$verifications['appels_cache'] = count($appels) - $avant;
PortailAssoWp\Reglages::vider_cache();
$enPanne = true;
$rendre('secours', '[pa_stock liste="vente" par_page="1" colonnes="2"]');
$rendre('panne', '[pa_stock liste="pret" par_page="7"]');
$enPanne = false;

$pdo->exec("UPDATE parametres SET valeur = 'false' WHERE cle = 'public.actif'");
PortailAssoWp\Reglages::vider_cache();
$rendre('desactive', '[pa_stock liste="pret" par_page="8"]');
$pdo->exec("UPDATE parametres SET valeur = 'true' WHERE cle = 'public.actif'");

$_GET = [];
PortailAssoWp\Catalogue::reinitialiser();
$rendus['bloc'] = do_blocks('<!-- wp:portail-asso/stock {"liste":"pret","colonnes":4} /-->');

echo json_encode(['rendus' => $rendus, 'appels' => $appels, 'verifications' => $verifications], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
