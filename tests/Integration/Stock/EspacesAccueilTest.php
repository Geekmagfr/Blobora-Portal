<?php

declare(strict_types=1);

namespace Blobora\Tests\Integration\Stock;

use Blobora\Core\Domain\Securite\Role;
use Blobora\Tests\Support\Navigateur;

/**
 * ACCEPTANCE_TESTS 9 — espaces et accueil du portail (phase 27, ADR 0026) :
 * navigation par espaces, accueil (À faire, actions rapides, tuiles, activité),
 * tableau de bord de l'espace Stock, Administration regroupée, recherche
 * globale, pages Ajouter et Plus du téléphone ; tout selon les droits.
 */
final class EspacesAccueilTest extends StockInstalle
{
    private function connecte(string $identifiant, Role $role, string $ip): Navigateur
    {
        $this->creerCompte($identifiant, $role);
        $nav = $this->navigateur(ip: $ip);
        $nav->connecter($identifiant, self::MOT_DE_PASSE);

        return $nav;
    }

    private function admin(): Navigateur
    {
        $nav = $this->navigateur(ip: '192.0.2.200');
        $nav->connecter(self::ADMIN, self::MOT_DE_PASSE);

        return $nav;
    }

    private function chargerDemo(): void
    {
        $admin = $this->admin();
        $admin->get('/admin/demo');
        self::assertSame(200, $admin->post('/admin/demo/charger', [], true, '/admin/demo')->statut());
    }

    public function testAccueilDuPortailSelonLeRole(): void
    {
        $this->chargerDemo();

        $benevole = $this->connecte('bernard', Role::Contributeur, '192.0.2.201');
        $accueil = $benevole->get('/');
        self::assertSame(200, $accueil->statut());
        $texte = self::texte($accueil->corps());
        self::assertStringContainsString('Bonjour Bernard', $texte);
        // Actions rapides, déclarées par le Stock et le noyau.
        self::assertStringContainsString('href="/objets/nouveau"', $accueil->corps());
        self::assertStringContainsString('href="/prets/nouveau"', $accueil->corps());
        // À faire : réunit les espaces, le plus urgent d'abord.
        self::assertMatchesRegularExpression('/À faire · \d+ En retard Prêt P-\d+ · /u', $texte);
        self::assertStringContainsString('Urgent Atelier · VELO-000015 Vélo de route Lapierre', $texte);
        self::assertStringContainsString('À commander', $texte);
        self::assertLessThan(strpos($texte, 'À commander'), strpos($texte, 'En retard'), 'urgent avant attention');
        // Toutes les interventions ouvertes (décision du 26/11/2026) : une intervention ni urgente ni bloquante y figure aussi.
        $this->pdo->exec('UPDATE stock_interventions SET bloquante = 0');
        self::assertMatchesRegularExpression('/Atelier Atelier · VELO-0000\d\d Randonneuse Motobécane/u', self::texte($benevole->get('/')->corps()));
        // Tuile du Stock ; le tableau de bord détaillé n'est plus sur l'accueil.
        self::assertStringContainsString('id="tuile-stock-resume"', $accueil->corps());
        self::assertStringNotContainsString('Derniers déplacements', $texte);
        // Pas d'activité (journal réservé aux administrateurs), pas d'Administration.
        self::assertStringNotContainsString('Activité récente', $texte);
        self::assertStringNotContainsString('href="/admin"', $accueil->corps());

        $admin = $this->admin();
        $texteAdmin = self::texte($admin->get('/')->corps());
        self::assertStringContainsString('Activité récente', $texteAdmin);
        self::assertStringContainsString('href="/admin"', $admin->get('/')->corps());

        // Lecteur : ni prêts, ni pièces dans « À faire », pas de compte des prêts, aucune action rapide.
        $lecteur = $this->connecte('lucie', Role::Lecteur, '192.0.2.202');
        $page = $lecteur->get('/')->corps();
        $texteLecteur = self::texte($page);
        self::assertStringNotContainsString('En retard', $texteLecteur);
        self::assertStringNotContainsString('Sophie', $texteLecteur);
        self::assertStringNotContainsString('prêt(s) en cours', $texteLecteur);
        self::assertStringNotContainsString('href="/objets/nouveau"', $page);
        self::assertStringNotContainsString('href="/ajouter"', $page, 'pas de bouton Ajouter sans rien à ajouter');
        self::assertStringContainsString('Ouvrir le tableau de bord du stock', $texteLecteur);
    }

    public function testNavigationParEspacesEtFilDAriane(): void
    {
        $this->chargerDemo();
        $nav = $this->connecte('bernard', Role::Contributeur, '192.0.2.210');

        // Sur l'accueil, l'espace Stock est replié : pas de sous-entrées.
        $accueil = $nav->get('/')->corps();
        self::assertStringContainsString('href="/espaces/stock"', $accueil);
        self::assertStringNotContainsString('class="navigation__sous"', $accueil);
        self::assertStringNotContainsString('class="fil-ariane"', $accueil, 'pas de fil d\'Ariane sur l\'accueil');

        // Dans l'espace : sous-entrées, page courante, fil d'Ariane.
        $prets = $nav->get('/prets')->corps();
        self::assertMatchesRegularExpression('#<a class="navigation__lien navigation__lien--actif" href="/espaces/stock" aria-current="true">#', $prets);
        self::assertStringContainsString('<a href="/prets" aria-current="page">Prêts</a>', $prets);
        self::assertStringContainsString('<a href="/atelier">Atelier</a>', $prets);
        self::assertSame('Accueil Stock et atelier Prêts', trim(self::texte((string) preg_replace('#^.*<nav class="fil-ariane"[^>]*>(.*?)</nav>.*$#s', '$1', $prets))));
        self::assertStringContainsString('<span aria-current="page">Prêts</span>', $prets);

        // Fiche d'une sous-page sans entrée propre : l'espace reste actif (composant de la route).
        $fiche = $nav->get('/objets/VELO-000015')->corps();
        self::assertStringContainsString('href="/espaces/stock" aria-current="true"', $fiche);

        // Tableau de bord de l'espace : les widgets d'avant.
        $tableau = $nav->get('/espaces/stock');
        self::assertSame(200, $tableau->statut());
        self::assertStringContainsString('Derniers déplacements', self::texte($tableau->corps()));
        self::assertStringContainsString('href="/espaces/stock" aria-current="page"', $tableau->corps());
        self::assertSame(404, $nav->get('/espaces/inconnu')->statut());

        // Barre du bas (téléphone) et page Plus : tout l'espace déplié, le compte.
        self::assertStringContainsString('class="barre-basse"', $accueil);
        // Bouton « Ajouter » : signe + dessiné (SVG blanc sur disque vert), plus d'émoji gris illisible.
        self::assertMatchesRegularExpression('#class="barre-basse__ajouter"[^>]*><span class="barre-basse__plus" aria-hidden="true"><svg #', $accueil);
        $plus = $nav->get('/menu')->corps();
        self::assertStringContainsString('href="/atelier"', $plus);
        self::assertStringContainsString('href="/prets"', $plus);
        self::assertStringContainsString('action="/deconnexion"', $plus);
        $ajouter = $nav->get('/ajouter')->corps();
        self::assertStringContainsString('href="/objets/nouveau"', $ajouter);
        self::assertStringContainsString('href="/tiers/nouveau"', $ajouter);
    }

    public function testAdministrationRegroupeeSelonLesDroits(): void
    {
        $gestion = $this->gestionnaire('/');
        self::assertStringContainsString('href="/admin"', $gestion->get('/')->corps());
        $page = $gestion->get('/admin');
        self::assertSame(200, $page->statut());
        $corps = $page->corps();
        foreach (['/admin/listes', '/corbeille', '/stock/referentiels', '/tiers/a-anonymiser'] as $lien) {
            self::assertStringContainsString('href="'.$lien.'"', $corps, $lien);
        }
        foreach (['/admin/utilisateurs', '/admin/parametres', '/admin/journal', '/admin/applications'] as $lien) {
            self::assertStringNotContainsString('href="'.$lien.'"', $corps, $lien.' réservé à l\'administrateur');
        }
        // Une page de réglage se situe dans Administration.
        $listes = $gestion->get('/admin/listes')->corps();
        self::assertStringContainsString('href="/admin" aria-current="true"', $listes);
        self::assertStringContainsString('<span aria-current="page">Listes de valeurs</span>', $listes);

        $admin = $this->admin()->get('/admin')->corps();
        foreach (['/admin/utilisateurs', '/admin/groupes', '/admin/applications', '/admin/parametres', '/admin/public', '/admin/journal', '/admin/maintenance', '/admin/demo', '/admin/champs'] as $lien) {
            self::assertStringContainsString('href="'.$lien.'"', $admin, $lien);
        }

        $benevole = $this->connecte('bernard', Role::Contributeur, '192.0.2.220');
        self::assertSame(403, $benevole->get('/admin')->statut());
    }

    public function testRechercheGlobale(): void
    {
        $this->chargerDemo();
        $nav = $this->connecte('bernard', Role::Contributeur, '192.0.2.230');
        self::assertStringContainsString('action="/recherche"', $nav->get('/')->corps());

        // Un code complet mène à la fiche, majuscules ou non.
        $code = $nav->get('/recherche?q=velo-000015');
        self::assertSame(303, $code->statut());
        self::assertSame('/objets/VELO-000015', $code->entete('Location'));

        $texte = self::texte($nav->get('/recherche?q=Lapierre')->corps());
        self::assertStringContainsString('Objets VELO-000015 Vélo de route Lapierre', $texte);
        $tiers = self::texte($nav->get('/recherche?q=Garnier')->corps());
        self::assertStringContainsString('Tiers Sophie Garnier', $tiers);
        self::assertStringContainsString('Saisissez au moins deux caractères.', self::texte($nav->get('/recherche?q=a')->corps()));
        self::assertStringContainsString('Aucun résultat pour « zzzqqq ».', self::texte($nav->get('/recherche?q=zzzqqq')->corps()));
        self::assertSame(200, $nav->get('/recherche?q[]=x')->statut(), 'saisie mal formée ignorée');

        // Lecteur : les objets, pas les tiers.
        $lecteur = $this->connecte('lucie', Role::Lecteur, '192.0.2.231');
        $resultats = self::texte($lecteur->get('/recherche?q=Garnier')->corps());
        self::assertStringNotContainsString('Sophie Garnier', $resultats);
        self::assertStringContainsString('Aucun résultat', $resultats);
    }
}
