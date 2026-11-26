<?php

declare(strict_types=1);

namespace PortailAsso\Tests\Integration\Stock;

use PortailAsso\Core\Domain\Securite\Role;

/**
 * ACCEPTANCE_TESTS phase 22 — statistiques simples (SPECIFICATION.md §20) sur le
 * jeu de démonstration, daté en 2025 : entrées, sorties, ventes, taux de
 * réemploi (vendus + donnés / sortis), prêts, interventions, pièces consommées ;
 * export CSV ; réservées aux gestionnaires.
 */
final class StatistiquesTest extends StockInstalle
{
    /** Texte de la page, une espace entre deux cellules. */
    private static function cellules(string $html): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags((string) preg_replace('/<(\/t[dh]|\/li|br)[^>]*>/', ' $0', $html)), ENT_QUOTES | ENT_HTML5)));
    }

    public function testStatistiquesDUneAnnee(): void
    {
        $admin = $this->navigateur(ip: '192.0.2.231');
        $admin->connecter(self::ADMIN, self::MOT_DE_PASSE);
        $admin->get('/admin/demo');
        self::assertSame(200, $admin->post('/admin/demo/charger', [], true, '/admin/demo')->statut());
        $this->pdo->exec("UPDATE stock_objets SET date_entree = '2025-03-15'");
        $this->pdo->exec("UPDATE stock_mouvements_objets m JOIN listes_valeurs v ON v.id = m.type_sortie_id SET m.date_effet = IF(v.code = 'detruit', '2025-05-02', '2025-04-10') WHERE m.type = 'sortie'");
        $this->pdo->exec("UPDATE stock_prets SET date_debut = '2025-06-01'");
        $this->pdo->exec("UPDATE stock_interventions SET date_realisation = '2025-07-03' WHERE statut = 'terminee'");
        $this->pdo->exec("UPDATE stock_mouvements_articles SET date = '2025-07-03 10:00:00' WHERE type = 'consommation'");

        $this->creerCompte('gaston', Role::Gestionnaire);
        $gestion = $this->navigateur(ip: '192.0.2.232');
        $gestion->connecter('gaston', self::MOT_DE_PASSE);
        $page = $gestion->get('/statistiques?annee=2025');
        self::assertSame(200, $page->statut());
        $texte = self::cellules($page->corps());
        foreach (['35 Objets entrés', '4 Objets sortis', '2 vente(s) · 100,00 €', '75,0 % Taux de réemploi', '5 Prêts commencés', '1 Interventions terminées'] as $attendu) {
            self::assertStringContainsString($attendu, $texte);
        }
        self::assertStringContainsString('Avril 0 3 2 1 0 100,00 € 100,0 %', $texte, 'avril : deux ventes et un don');
        self::assertStringContainsString('Mai 0 1 0 0 1 0,00 € 0,0 %', $texte, 'mai : un objet détruit');
        self::assertStringContainsString('Total 35 4 2 1 1 100,00 € 75,0 % 5 1 3', $texte);
        self::assertStringContainsString('Chambre à air 700 × 35 — 2 Pièce', $texte);
        self::assertStringContainsString('<option value="2025" selected>', $page->corps());

        $csv = $gestion->get('/statistiques.csv?annee=2025');
        self::assertSame('text/csv; charset=utf-8', $csv->entete('Content-Type'));
        self::assertStringContainsString('2025-04;0;3;2;1;0;"100,00";"100,0";0;0;0', $csv->corps());
        self::assertStringContainsString('Total;35;4;2;1;1;"100,00";"75,0";5;1;3', $csv->corps());

        // Année en cours, sans sortie : le taux n'est pas calculé ; une année inconnue revient à la plus récente.
        self::assertStringContainsString('Total 0 0 0 0 0 0,00 € —', self::cellules($gestion->get('/statistiques?annee='.date('Y'))->corps()));
        self::assertStringContainsString('<option value="'.date('Y').'" selected>', $gestion->get('/statistiques?annee=1999')->corps());

        $this->creerCompte('bernard', Role::Benevole);
        $benevole = $this->navigateur(ip: '192.0.2.233');
        $benevole->connecter('bernard', self::MOT_DE_PASSE);
        self::assertSame(403, $benevole->get('/statistiques')->statut());
        self::assertSame(403, $benevole->get('/statistiques.csv')->statut());
        self::assertStringNotContainsString('href="/statistiques"', $benevole->get('/menu')->corps());
        self::assertStringContainsString('href="/statistiques"', $gestion->get('/menu')->corps());
    }
}
