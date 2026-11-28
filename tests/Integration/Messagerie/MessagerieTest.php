<?php

declare(strict_types=1);

namespace PortailAsso\Tests\Integration\Messagerie;

use PortailAsso\Core\Domain\Securite\Role;
use PortailAsso\Modules\Messagerie\Module as ModuleMessagerie;
use PortailAsso\Modules\Stock\Module as ModuleStock;
use PortailAsso\Tests\Integration\Stock\StockInstalle;
use PortailAsso\Tests\Support\Navigateur;

/**
 * ACCEPTANCE_TESTS phase 26 — module Messagerie (modules/messagerie/SPECIFICATION.md)
 * et événements diffusés par la boîte d'envoi (SPECIFICATION.md §17.3, ADR 0024).
 * Aucune requête ne part sur le réseau : le client HTTP de test les écrit dans
 * var/http-sortant.jsonl.
 */
final class MessagerieTest extends StockInstalle
{
    private const NEXTCLOUD = 'https://cloud.example.org';

    private int $atelier;

    private int $marc;

    protected function modulesInstalles(): array
    {
        return [new ModuleStock(), new ModuleMessagerie()];
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->pdo->prepare('INSERT INTO stock_lieux (nom, type_id) VALUES (?, ?)')->execute(['Atelier', $this->valeurId('stock.type_lieu', 'atelier')]);
        $this->atelier = (int) $this->pdo->lastInsertId();
        $this->pdo->exec("INSERT INTO tiers (type, nom, prenom, consentement_le) VALUES ('personne', 'Lemoine', 'Marc', UTC_TIMESTAMP())");
        $this->marc = (int) $this->pdo->lastInsertId();
        $this->creerCompte('bernard', Role::Benevole);
        $this->creerCompte('lea', Role::Lecteur);
    }

    private function admin(): Navigateur
    {
        $admin = $this->navigateur(ip: '192.0.2.40');
        $admin->connecter(self::ADMIN, self::MOT_DE_PASSE);
        $admin->get('/admin/messagerie');

        return $admin;
    }

    private function benevole(): Navigateur
    {
        $nav = $this->navigateur(ip: '192.0.2.110');
        $nav->connecter('bernard', self::MOT_DE_PASSE);
        $nav->get('/objets/nouveau?famille=velo');

        return $nav;
    }

    /** Adresse, robot, secret et diffusion des objets confiés vers la conversation abc123de. */
    private function configurer(Navigateur $admin): string
    {
        self::assertSame(303, $admin->post('/admin/messagerie/nextcloud', ['adresse' => self::NEXTCLOUD.'/', 'robot_nom' => 'Portail LET'])->statut());
        // Premier secret : la page envoie « confirmer » d'office (rien à écraser).
        $page = $admin->post('/admin/messagerie/secret', ['confirmer' => '1']);
        self::assertSame(1, preg_match('/talk:bot:install &quot;Portail LET&quot; &quot;([a-f0-9]{64})&quot; &quot;http:\/\/portail\.test\/messagerie&quot;/', $page->corps(), $m), $page->corps());
        $admin->get('/admin/messagerie');
        self::assertSame(303, $admin->post('/admin/messagerie/diffusions', ['diffusions' => [ModuleStock::EVENEMENT_OBJET_CONFIE => ['actif' => '1', 'conversation' => self::NEXTCLOUD.'/call/abc123de']]])->statut());

        return $m[1];
    }

    private function deposer(Navigateur $nav, string $designation = 'Biporteur rouge'): string
    {
        $reponse = $nav->post('/objets', [
            'famille' => 'velo',
            'categorie' => (string) $this->nombre("SELECT c.id FROM stock_categories c JOIN stock_familles f ON f.id = c.famille_id WHERE f.code = 'velo' AND c.code = 'cargo'"),
            'designation' => $designation,
            'etat' => (string) $this->valeurId('stock.etat', 'a_reparer'),
            'destination' => (string) $this->valeurId('stock.destination', 'indeterminee'),
            'lieu' => (string) $this->atelier,
            'date_entree' => '2026-11-20',
            'mode_entree' => (string) $this->valeurId('stock.mode_entree', 'confie'),
            'proprietaire' => (string) $this->marc,
        ], true, '/objets/nouveau?famille=velo');
        self::assertSame(303, $reponse->statut(), self::texte($reponse->corps()));

        return substr((string) $reponse->entete('Location'), \strlen('/objets/'));
    }

    /** @return list<array<string, mixed>> */
    private function envois(): array
    {
        $fichier = $this->racine->chemin.'/var/http-sortant.jsonl';

        return is_file($fichier) ? array_map(static fn (string $l): array => json_decode($l, true), array_values(array_filter(explode("\n", (string) file_get_contents($fichier))))) : [];
    }

    private function statutSimule(?int $statut): void
    {
        $fichier = $this->racine->chemin.'/var/http-sortant.jsonl.statut';
        null === $statut ? @unlink($fichier) : file_put_contents($fichier, (string) $statut);
    }

    /** Phase 27 (ADR 0026) : espace externe, tuile de l'accueil, réglages en Administration, À faire des administrateurs. */
    public function testEspaceTuileEtAdministration(): void
    {
        $admin = $this->admin();
        $accueil = $admin->get('/')->corps();
        self::assertStringContainsString('La messagerie n&#039;est pas encore reliée à Nextcloud Talk.', $accueil);
        self::assertMatchesRegularExpression('#href="/messagerie"[^>]*>\s*<span class="navigation__icone" aria-hidden="true"><svg class="icone-module"[^>]*>.*?</svg></span> Messagerie\s*</a>#us', $accueil, 'Talk s\'ouvre dans le portail (phase 30) : plus de mention « externe »');
        self::assertStringContainsString('href="/admin/messagerie"', $admin->get('/admin')->corps(), 'réglages dans Administration');

        $this->configurer($admin);
        $code = $this->deposer($this->benevole());
        $texte = self::texte($admin->get('/')->corps());
        self::assertStringContainsString('Dernières notifications publiées Objet confié à l\'atelier · '.$code, $texte);
        self::assertStringNotContainsString('non publiée', $texte);

        $this->pdo->exec("UPDATE evenements_sortants SET statut = 'abandonne'");
        self::assertStringContainsString('Messagerie 1 notification(s) non publiée(s) dans Talk Renvoyer', self::texte($admin->get('/')->corps()));
        // Le bénévole voit la tuile, pas l'alerte d'administration.
        $benevole = self::texte($this->benevole()->get('/')->corps());
        self::assertStringContainsString('Ouvrir Talk', $benevole);
        self::assertStringNotContainsString('non publiée', $benevole);
        // Le lecteur n'a pas la messagerie.
        $lecteur = $this->navigateur(ip: '192.0.2.130');
        $lecteur->connecter('lea', self::MOT_DE_PASSE);
        self::assertStringNotContainsString('href="/messagerie"', $lecteur->get('/')->corps());
    }

    public function testObjetConfiePublieDansTalkSansDonneePersonnelle(): void
    {
        $secret = $this->configurer($this->admin());
        $nav = $this->benevole();

        // Objet de l'association : pas de notification.
        $nav->post('/objets', ['famille' => 'velo', 'designation' => 'Vélo donné', 'mode_entree' => (string) $this->valeurId('stock.mode_entree', 'don')] + [
            'categorie' => (string) $this->nombre("SELECT c.id FROM stock_categories c JOIN stock_familles f ON f.id = c.famille_id WHERE f.code = 'velo' AND c.code = 'cargo'"),
            'etat' => (string) $this->valeurId('stock.etat', 'a_reparer'), 'destination' => (string) $this->valeurId('stock.destination', 'indeterminee'),
            'lieu' => (string) $this->atelier, 'date_entree' => '2026-11-20',
        ], true, '/objets/nouveau?famille=velo');
        self::assertSame(0, $this->nombre('SELECT COUNT(*) FROM evenements_sortants'));

        $code = $this->deposer($nav);
        // Écrit dans la transaction, envoyé juste après la réponse.
        self::assertSame(['envoye', 1], array_values($this->ligne('SELECT statut, tentatives FROM evenements_sortants')));
        $envois = $this->envois();
        self::assertCount(1, $envois);
        self::assertSame(self::NEXTCLOUD.'/ocs/v2.php/apps/spreed/api/v1/bot/abc123de/message', $envois[0]['url']);
        $message = $envois[0]['json']['message'];
        self::assertSame('🚲 Nouvel objet confié à l\'atelier : '.$code.' — Biporteur rouge. Fiche : http://portail.test/objets/'.$code, $message);
        foreach (['Lemoine', 'Marc', 'T-'.$this->marc] as $personnel) {
            self::assertStringNotContainsString($personnel, json_encode($envois[0], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
            self::assertStringNotContainsString($personnel, (string) $this->pdo->query('SELECT donnees FROM evenements_sortants')->fetchColumn());
        }
        // Signature Talk : HMAC-SHA256 du secret sur (aléa ‖ message).
        $entetes = $envois[0]['entetes'];
        self::assertSame('true', $entetes['OCS-APIRequest']);
        self::assertSame(hash_hmac('sha256', $entetes['X-Nextcloud-Talk-Bot-Random'].$message, $secret), $entetes['X-Nextcloud-Talk-Bot-Signature']);
        self::assertSame(64, \strlen($entetes['X-Nextcloud-Talk-Bot-Random']));
    }

    public function testEchecReessayePuisAbandonneEtRenvoye(): void
    {
        $admin = $this->admin();
        $this->configurer($admin);
        $this->statutSimule(401);
        $this->deposer($this->benevole());
        $ligne = $this->ligne('SELECT id, statut, tentatives, derniere_erreur FROM evenements_sortants');
        self::assertSame(['attente', 1], [$ligne['statut'], (int) $ligne['tentatives']]);
        self::assertStringContainsString('robot non activé', (string) $ligne['derniere_erreur']);
        $page = self::texte($admin->get('/admin/messagerie')->corps());
        self::assertStringContainsString('En attente (1 essai(s))', $page);

        // Nextcloud répond de nouveau : la tâche planifiée publie.
        $this->statutSimule(null);
        $this->pdo->exec('UPDATE evenements_sortants SET prochain_essai = UTC_TIMESTAMP() - INTERVAL 1 SECOND');
        $admin->get('/admin/maintenance');
        $admin->post('/admin/maintenance/taches', [], true, '/admin/maintenance');
        self::assertSame('envoye', $this->ligne('SELECT statut FROM evenements_sortants')['statut']);

        // Au-delà de 24 h d'essais : abandon, visible, puis « Renvoyer ».
        $this->statutSimule(0);
        $this->deposer($this->benevole(), 'Remorque');
        $id = (int) $this->pdo->query("SELECT id FROM evenements_sortants WHERE statut = 'attente'")->fetchColumn();
        $this->pdo->exec('UPDATE evenements_sortants SET cree_le = UTC_TIMESTAMP() - INTERVAL 25 HOUR, prochain_essai = UTC_TIMESTAMP() - INTERVAL 1 SECOND WHERE id = '.$id);
        $admin->get('/admin/maintenance');
        $admin->post('/admin/maintenance/taches', [], true, '/admin/maintenance');
        self::assertSame(['abandonne', 'Nextcloud injoignable'], array_values($this->ligne('SELECT statut, derniere_erreur FROM evenements_sortants WHERE id = ?', [$id])));
        self::assertStringContainsString('Abandonnée après 2 essai(s)', self::texte($admin->get('/admin/messagerie')->corps()));

        $this->statutSimule(null);
        self::assertSame(303, $admin->post('/admin/messagerie/envois/'.$id.'/renvoyer', [])->statut());
        self::assertSame('envoye', $this->ligne('SELECT statut FROM evenements_sortants WHERE id = ?', [$id])['statut']);
    }

    public function testRienPourLaDemoNiSansDiffusion(): void
    {
        $admin = $this->admin();
        $this->deposer($this->benevole());
        self::assertSame(0, $this->nombre('SELECT COUNT(*) FROM evenements_sortants'), 'aucune diffusion réglée');

        $this->configurer($admin);
        $this->pdo->exec("UPDATE utilisateurs SET is_demo = 1 WHERE identifiant = 'bernard'");
        $this->deposer($this->benevole(), 'Vélo de démonstration');
        self::assertSame(0, $this->nombre('SELECT COUNT(*) FROM evenements_sortants'), 'jamais pour une donnée de démonstration');
        self::assertSame([], $this->envois());
    }

    public function testSecretChiffreJamaisReafficheNiJournalise(): void
    {
        $admin = $this->admin();
        $secret = $this->configurer($admin);
        $stocke = (string) json_decode((string) $this->pdo->query("SELECT valeur FROM parametres WHERE cle = 'messagerie.robot_secret'")->fetchColumn(), true);
        self::assertStringStartsWith('v1:', $stocke);
        self::assertStringNotContainsString($secret, $admin->get('/admin/messagerie')->corps());
        $journal = (string) json_encode($this->pdo->query('SELECT * FROM journal')->fetchAll());
        self::assertStringNotContainsString($secret, $journal);
        self::assertStringNotContainsString(substr($stocke, 3, 20), $journal);

        // Nouveau secret : confirmation exigée.
        self::assertSame(303, $admin->post('/admin/messagerie/secret', [])->statut());
        self::assertSame($stocke, (string) json_decode((string) $this->pdo->query("SELECT valeur FROM parametres WHERE cle = 'messagerie.robot_secret'")->fetchColumn(), true));
        $admin->get('/admin/messagerie');
        self::assertSame(200, $admin->post('/admin/messagerie/secret', ['confirmer' => '1'])->statut());
        self::assertNotSame($stocke, (string) json_decode((string) $this->pdo->query("SELECT valeur FROM parametres WHERE cle = 'messagerie.robot_secret'")->fetchColumn(), true));
    }

    public function testReglagesValidesEssaiEtPrefixe(): void
    {
        $admin = $this->admin();
        foreach (['cloud.example.org', 'https://cloud.example.org/?a=1', 'https://moi:pass@cloud.example.org', 'javascript:alert(1)'] as $adresse) {
            self::assertSame(422, $admin->post('/admin/messagerie/nextcloud', ['adresse' => $adresse, 'robot_nom' => 'Portail'])->statut(), $adresse);
        }
        self::assertSame(422, $admin->post('/admin/messagerie/diffusions', ['diffusions' => [ModuleStock::EVENEMENT_OBJET_CONFIE => ['actif' => '1', 'conversation' => 'pas une conversation !']]])->statut());
        self::assertSame(422, $admin->post('/admin/messagerie/diffusions', ['diffusions' => [ModuleStock::EVENEMENT_OBJET_CONFIE => ['actif' => '1', 'conversation' => '']]])->statut(), 'active sans conversation');

        // Message d'essai : non configurée, puis publié.
        $admin->post('/admin/messagerie/essai', ['conversation' => 'abc123de']);
        self::assertStringContainsString('Indiquez d\'abord l\'adresse de Nextcloud', self::texte($admin->get('/admin/messagerie')->corps()));
        $this->configurer($admin);
        $admin->post('/admin/messagerie/essai', ['conversation' => self::NEXTCLOUD.'/call/xyz789ab']);
        self::assertStringContainsString('Message d\'essai publié', self::texte($admin->get('/admin/messagerie')->corps()));
        self::assertStringEndsWith('/bot/xyz789ab/message', $this->envois()[0]['url']);
        self::assertSame(0, $this->nombre('SELECT COUNT(*) FROM evenements_sortants'), 'l\'essai ne passe pas par la boîte d\'envoi');

        // Le préfixe des groupes se règle aussi ici (décision du 21/11/2026).
        $admin->get('/admin/messagerie');
        self::assertSame(303, $admin->post('/admin/messagerie/prefixe', ['prefixe' => 'LET · '])->statut());
        self::assertStringContainsString('« LET · Bénévoles »', self::texte($admin->get('/admin/messagerie')->corps()));
        self::assertSame(422, $admin->post('/admin/messagerie/prefixe', ['prefixe' => ''])->statut());
    }

    /** Phase 30 : le portail lit les en-têtes de Nextcloud et dit s'il accepte d'être affiché. */
    public function testVerifierLAffichageDansLePortail(): void
    {
        $admin = $this->admin();
        $this->configurer($admin);
        $page = self::texte($admin->get('/admin/messagerie')->corps());
        self::assertStringContainsString("Header edit Content-Security-Policy \"frame-ancestors 'self'\" \"frame-ancestors 'self' http://portail.test\"", html_entity_decode($page), 'lignes Apache avec l\'origine du portail');

        $fichier = $this->racine->chemin.'/var/http-sortant.jsonl.entetes';
        // Nextcloud tel qu'installé : frame-ancestors 'self' → refusé.
        file_put_contents($fichier, json_encode(['statut' => 200, 'entetes' => ['Content-Security-Policy' => "default-src 'self'; frame-ancestors 'self'; form-action 'self'", 'X-Frame-Options' => 'SAMEORIGIN']]));
        $ko = self::texte($admin->post('/admin/messagerie/affichage/verifier', [])->corps());
        self::assertStringContainsString('refuse encore d\'être affiché dans le portail (http://portail.test)', $ko);
        self::assertStringContainsString("frame-ancestors : 'self' ; X-Frame-Options : SAMEORIGIN", $ko);
        self::assertSame(self::NEXTCLOUD.'/index.php/login', array_values(array_filter($this->envois(), static fn (array $e): bool => 'GET' === ($e['methode'] ?? '')))[0]['url']);

        // Après les lignes Apache : le portail est cité → accepté (X-Frame-Options ignoré).
        file_put_contents($fichier, json_encode(['statut' => 200, 'entetes' => ['Content-Security-Policy' => "default-src 'self'; frame-ancestors 'self' http://portail.test; form-action 'self'", 'X-Frame-Options' => 'SAMEORIGIN']]));
        $admin->get('/admin/messagerie');
        self::assertStringContainsString('accepte d\'être affiché dans le portail', self::texte($admin->post('/admin/messagerie/affichage/verifier', [])->corps()));

        unlink($fichier);
        $admin->get('/admin/messagerie');
        self::assertStringContainsString('n\'a pas répondu', self::texte($admin->post('/admin/messagerie/affichage/verifier', [])->corps()));
        self::assertSame(403, $this->benevole()->post('/admin/messagerie/affichage/verifier', [], true, '/')->statut());
    }

    public function testMenuEtDroits(): void
    {
        $benevole = $this->benevole();
        self::assertStringContainsString('href="/messagerie"', $benevole->get('/')->corps());
        $avant = $benevole->get('/messagerie');
        self::assertSame(200, $avant->statut());
        self::assertStringContainsString('pas encore réglée', self::texte($avant->corps()));
        self::assertSame(403, $benevole->get('/admin/messagerie')->statut());

        $admin = $this->admin();
        $this->configurer($admin);
        // Phase 30 (ADR 0028) : Talk s'affiche dans le portail, barre du bas comprise.
        $apres = $benevole->get('/messagerie');
        self::assertSame(200, $apres->statut());
        $page = $apres->corps();
        self::assertStringContainsString('<iframe class="messagerie-integree__cadre" src="'.self::NEXTCLOUD.'/index.php/apps/spreed"', $page);
        self::assertStringContainsString('allow="camera; microphone; display-capture; fullscreen; autoplay; clipboard-write"', $page);
        self::assertStringContainsString('class="barre-basse"', $page);
        self::assertStringContainsString('class="cadre cadre--navigation cadre--plein"', $page);
        self::assertStringContainsString('href="'.self::NEXTCLOUD.'/index.php/apps/spreed" target="_blank" rel="noopener"', $page, 'secours : nouvel onglet');
        $csp = (string) $apres->entete('Content-Security-Policy');
        self::assertStringContainsString("frame-src 'self' ".self::NEXTCLOUD, $csp, 'seule l\'origine de Nextcloud est admise dans le cadre');
        self::assertStringContainsString("frame-ancestors 'none'", $csp, 'le portail reste non encadrable');
        self::assertSame('DENY', $apres->entete('X-Frame-Options'));
        self::assertStringContainsString('microphone=("'.self::NEXTCLOUD.'")', (string) $apres->entete('Permissions-Policy'), 'appels Talk : micro délégué au seul Nextcloud');
        self::assertNull($apres->entete(\PortailAsso\Core\Kernel\Http\SecurityHeadersMiddleware::CADRE), 'en-tête interne jamais envoyé');
        self::assertStringContainsString("frame-src 'self';", (string) $benevole->get('/')->entete('Content-Security-Policy'), 'ailleurs, aucun cadre extérieur');

        // Connexion directe par le portail avec le numéro du fournisseur ; ou ouverture de Nextcloud à la place de la page.
        $admin->get('/admin/messagerie');
        self::assertSame(422, $admin->post('/admin/messagerie/affichage', ['affichage' => 'integre', 'fournisseur' => 'abc'])->statut());
        self::assertSame(303, $admin->post('/admin/messagerie/affichage', ['affichage' => 'integre', 'fournisseur' => '3'])->statut());
        self::assertStringContainsString('src="'.self::NEXTCLOUD.'/index.php/apps/user_oidc/login/3?redirectUrl=%2Findex.php%2Fapps%2Fspreed"', $benevole->get('/messagerie')->corps());
        $admin->get('/admin/messagerie');
        self::assertSame(303, $admin->post('/admin/messagerie/affichage', ['affichage' => 'onglet', 'fournisseur' => ''])->statut());
        $onglet = $benevole->get('/messagerie');
        self::assertSame(302, $onglet->statut());
        self::assertSame(self::NEXTCLOUD.'/index.php/apps/spreed', $onglet->entete('Location'));

        $lectrice = $this->navigateur(ip: '192.0.2.111');
        $lectrice->connecter('lea', self::MOT_DE_PASSE);
        self::assertStringNotContainsString('href="/messagerie"', $lectrice->get('/')->corps());
        self::assertSame(403, $lectrice->get('/messagerie')->statut());
        self::assertStringContainsString('href="/admin/messagerie"', $this->admin()->get('/admin/parametres/modules')->corps(), 'lien depuis Paramètres › Modules');
    }
}
