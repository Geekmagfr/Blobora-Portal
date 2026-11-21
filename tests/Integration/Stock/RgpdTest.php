<?php

declare(strict_types=1);

namespace PortailAsso\Tests\Integration\Stock;

use PortailAsso\Core\Domain\Securite\Role;

/**
 * ACCEPTANCE_TESTS phase 17 — RGPD (SPECIFICATION.md §21) : durées de
 * conservation par qualité (la plus longue s'applique), liste « à anonymiser »
 * avec les tiers encore engagés mis à part, anonymisation confirmée, rappel sur
 * le tableau de bord, export des données d'un tiers.
 */
final class RgpdTest extends StockInstalle
{
    private function tiers(string $nom, ?string $interaction, string ...$qualites): int
    {
        $this->pdo->prepare("INSERT INTO tiers (type, nom, prenom, email, consentement_le, derniere_interaction_le, cree_le) VALUES ('personne', ?, 'Test', ?, UTC_TIMESTAMP(), ?, UTC_TIMESTAMP() - INTERVAL 6 YEAR)")
            ->execute([$nom, strtolower($nom).'@exemple.org', $interaction]);
        $id = (int) $this->pdo->lastInsertId();
        foreach ($qualites as $q) {
            $this->pdo->prepare('INSERT INTO tiers_qualites (tiers_id, qualite_id) VALUES (?, ?)')->execute([$id, $this->valeurId('core.qualite_tiers', $q)]);
        }

        return $id;
    }

    private function ilYA(int $annees): string
    {
        return (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->modify('-'.$annees.' years')->format('Y-m-d H:i:s');
    }

    public function testConservationAnonymisationEtExport(): void
    {
        $ancien = $this->tiers('Ancien', $this->ilYA(4), 'adherent');
        $recent = $this->tiers('Recent', $this->ilYA(1), 'adherent');
        $donateur = $this->tiers('Donateur', $this->ilYA(4), 'adherent', 'donateur');
        $sansInteraction = $this->tiers('Oublie', null);
        $emprunteur = $this->tiers('Emprunteur', $this->ilYA(4), 'emprunteur');
        $benevoleTiers = $this->tiers('Benevole', $this->ilYA(4), 'benevole');

        // Paramètres : le donateur garde ses données 10 ans (reçus fiscaux).
        $admin = $this->navigateur(ip: '192.0.2.191');
        $admin->connecter(self::ADMIN, self::MOT_DE_PASSE);
        self::assertStringContainsString('name="conservation[donateur]"', $admin->get('/admin/parametres')->corps());
        $reponse = $admin->post('/admin/parametres', ['association' => 'Léognan en transition', 'session_duree' => 'illimitee', 'separateur_csv' => 'point_virgule', 'retention_corbeille' => '30',
            'conservation' => ['donateur' => '10']], true, '/admin/parametres');
        self::assertSame(303, $reponse->statut());
        $durees = json_decode((string) $this->ligne("SELECT valeur FROM parametres WHERE cle = 'rgpd.retention_jours_par_qualite'")['valeur'], true);
        self::assertIsArray($durees);
        self::assertSame([3650, 1095], [$durees['donateur'], $durees['adherent']]);
        self::assertSame(422, $admin->post('/admin/parametres', ['association' => 'Léognan en transition', 'session_duree' => 'illimitee', 'separateur_csv' => 'point_virgule', 'retention_corbeille' => '30',
            'conservation' => ['donateur' => '4']], true, '/admin/parametres')->statut());

        // Engagements : un prêt en cours, un compte bénévole actif.
        $gestion = $this->gestionnaire('/');
        $this->pdo->prepare('INSERT INTO stock_lieux (nom, type_id) VALUES (?, ?)')->execute(['Atelier', $this->valeurId('stock.type_lieu', 'atelier')]);
        $this->pdo->exec("INSERT INTO stock_objets (code, famille_id, categorie_id, designation, etat_id, destination_id, lieu_id, date_entree, mode_entree_id, recherche_texte, disponibilite_cache, cree_par)
            SELECT 'VELO-000001', f.id, c.id, 'Vélo', {$this->valeurId('stock.etat', 'bon')}, {$this->valeurId('stock.destination', 'pret')}, (SELECT id FROM stock_lieux LIMIT 1), '2026-11-01',
            {$this->valeurId('stock.mode_entree', 'don')}, 'velo-000001', 'disponible', 1 FROM stock_familles f JOIN stock_categories c ON c.famille_id = f.id WHERE f.code = 'velo' LIMIT 1");
        $jour = new \DateTimeImmutable('today');
        $gestion->get('/prets/nouveau');
        $gestion->post('/prets', ['objets' => ['VELO-000001'], 'emprunteur' => (string) $emprunteur, 'date_debut' => $jour->format('Y-m-d'), 'date_retour_prevue' => $jour->modify('+7 days')->format('Y-m-d')], true, '/prets/nouveau');
        $this->pdo->prepare('UPDATE tiers SET derniere_interaction_le = ? WHERE id = ?')->execute([$this->ilYA(4), $emprunteur]);
        $compte = $this->creerCompte('paul', Role::Benevole);
        $this->pdo->prepare('UPDATE tiers SET utilisateur_id = ? WHERE id = ?')->execute([$compte, $benevoleTiers]);

        $page = self::texte($gestion->get('/tiers/a-anonymiser')->corps());
        self::assertStringContainsString('Durée écoulée (2)', $page, 'Ancien et Oublie (créé il y a 6 ans, sans interaction)');
        self::assertStringContainsString('Test Ancien', $page);
        self::assertStringContainsString('Test Oublie', $page);
        self::assertStringNotContainsString('Test Recent', $page);
        self::assertStringNotContainsString('Test Donateur', $page, 'la durée la plus longue de ses qualités');
        self::assertStringContainsString('encore engagés (2)', $page);
        self::assertStringContainsString('prêt ou réservation en cours', $page);
        self::assertStringContainsString('compte utilisateur actif', $page);
        self::assertStringContainsString('2 tiers ont dépassé leur durée de conservation', self::texte($gestion->get('/')->corps()));

        $this->creerCompte('bernard', Role::Benevole);
        $benevole = $this->navigateur(ip: '192.0.2.192');
        $benevole->connecter('bernard', self::MOT_DE_PASSE);
        self::assertStringNotContainsString('durée de conservation', self::texte($benevole->get('/')->corps()));
        self::assertSame(403, $benevole->get('/tiers/a-anonymiser')->statut());
        self::assertSame(403, $benevole->get('/tiers/'.$ancien.'/donnees')->statut());

        // Anonymisation : confirmation exigée ; seuls les tiers éligibles sont traités.
        $gestion->post('/tiers/a-anonymiser', ['tiers' => [(string) $ancien]], true, '/tiers/a-anonymiser');
        self::assertNull($this->ligne('SELECT anonymise_le FROM tiers WHERE id = ?', [$ancien])['anonymise_le']);
        $gestion->post('/tiers/a-anonymiser', ['tiers' => [(string) $ancien, (string) $recent, (string) $emprunteur], 'confirmer' => '1'], true, '/tiers/a-anonymiser');
        self::assertNotNull($this->ligne('SELECT anonymise_le FROM tiers WHERE id = ?', [$ancien])['anonymise_le']);
        self::assertNull($this->ligne('SELECT anonymise_le FROM tiers WHERE id = ?', [$recent])['anonymise_le']);
        self::assertNull($this->ligne('SELECT anonymise_le FROM tiers WHERE id = ?', [$emprunteur])['anonymise_le'], 'encore engagé');
        self::assertSame(1, $this->nombre("SELECT COUNT(*) FROM journal WHERE entite_type = 'tiers' AND type_evenement = 'anonymisation' AND entite_id = ?", [$ancien]));

        // Droit d'accès : export JSON des données du tiers.
        $reponse = $gestion->get('/tiers/'.$emprunteur.'/donnees');
        self::assertSame(200, $reponse->statut());
        self::assertSame('application/json; charset=utf-8', $reponse->entete('Content-Type'));
        self::assertSame('attachment; filename="donnees-T-'.$emprunteur.'.json"', $reponse->entete('Content-Disposition'));
        $donnees = json_decode($reponse->corps(), true);
        self::assertIsArray($donnees);
        self::assertSame(['T-'.$emprunteur, 'Emprunteur', 'emprunteur@exemple.org', ['Emprunteur']], [$donnees['tiers']['numero'], $donnees['tiers']['nom'], $donnees['tiers']['email'], $donnees['tiers']['qualites']]);
        $rubriques = array_column($donnees['liens'], 'elements', 'rubrique');
        self::assertStringContainsString('VELO-000001', (string) json_encode($rubriques, JSON_UNESCAPED_UNICODE));
        self::assertSame(1, $this->nombre("SELECT COUNT(*) FROM journal WHERE entite_type = 'tiers' AND type_evenement = 'export_donnees' AND entite_id = ?", [$emprunteur]));
        self::assertSame(0, $this->nombre("SELECT COUNT(*) FROM journal WHERE type_evenement = 'export_donnees' AND (contexte LIKE '%exemple.org%' OR nouvelle_valeur LIKE '%exemple.org%')"), 'aucune donnée personnelle au journal');
    }
}
