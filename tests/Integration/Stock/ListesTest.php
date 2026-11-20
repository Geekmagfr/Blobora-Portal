<?php

declare(strict_types=1);

namespace PortailAsso\Tests\Integration\Stock;

/** ACCEPTANCE_TESTS 5.4 — administration des listes de valeurs par un gestionnaire. */
final class ListesTest extends StockInstalle
{
    public function testAjouterRenommerReordonnerDesactiver(): void
    {
        $nav = $this->gestionnaire('/admin/listes/stock.etat');
        $index = $nav->get('/admin/listes');
        self::assertSame(200, $index->statut());
        self::assertStringContainsString('Qualités des tiers', $index->corps());
        self::assertStringContainsString('7 valeur(s) active(s)', $index->corps());

        self::assertSame(422, $nav->post('/admin/listes/stock.etat/valeurs', ['libelle' => 'Bon'], true, '/admin/listes/stock.etat')->statut(), 'doublon');
        self::assertSame(422, $nav->post('/admin/listes/stock.etat/valeurs', ['libelle' => 'Rouillé', 'couleur' => 'rouge'], true, '/admin/listes/stock.etat')->statut());
        self::assertSame(303, $nav->post('/admin/listes/stock.etat/valeurs', ['libelle' => 'Rouillé', 'couleur' => '#8D6E63'], true, '/admin/listes/stock.etat')->statut());
        $id = $this->valeurId('stock.etat', 'rouille');
        self::assertSame(['Rouillé', '#8d6e63', 80], array_values(array_map(static fn ($v) => is_numeric($v) ? (int) $v : $v, $this->ligne('SELECT libelle, couleur, ordre FROM listes_valeurs WHERE id = ?', [$id]))));

        $nav->get('/admin/listes/stock.etat/valeurs/'.$id);
        self::assertSame(303, $nav->post('/admin/listes/stock.etat/valeurs/'.$id, ['libelle' => 'Très rouillé', 'couleur' => '', 'version' => '1'], true, '/admin/listes/stock.etat/valeurs/'.$id)->statut());
        self::assertSame(409, $nav->post('/admin/listes/stock.etat/valeurs/'.$id, ['libelle' => 'Autre', 'version' => '1'], true, '/admin/listes/stock.etat/valeurs/'.$id)->statut());

        $nav->post('/admin/listes/stock.etat/valeurs/'.$id.'/monter', [], true, '/admin/listes/stock.etat');
        $nav->post('/admin/listes/stock.etat/valeurs/'.$id.'/monter', [], true, '/admin/listes/stock.etat');
        self::assertSame(['a_reparer', 'rouille', 'pour_pieces', 'hors_service'], \array_slice($this->pdo->query("SELECT v.code FROM listes_valeurs v JOIN listes l ON l.id = v.liste_id WHERE l.code = 'stock.etat' ORDER BY v.ordre")->fetchAll(\PDO::FETCH_COLUMN), -4));

        self::assertSame(303, $nav->post('/admin/listes/stock.etat/valeurs/'.$id.'/desactiver', [], true, '/admin/listes/stock.etat')->statut());
        self::assertSame(0, (int) $this->ligne('SELECT actif FROM listes_valeurs WHERE id = ?', [$id])['actif']);
        self::assertSame(303, $nav->post('/admin/listes/stock.etat/valeurs/'.$id.'/reactiver', [], true, '/admin/listes/stock.etat')->statut());

        self::assertSame(
            ['creation', 'modification', 'modification', 'reordonnancement', 'reordonnancement', 'desactivation', 'reactivation'],
            $this->pdo->query("SELECT type_evenement FROM journal WHERE entite_type = 'liste_valeur' ORDER BY id")->fetchAll(\PDO::FETCH_COLUMN),
        );
        self::assertSame(404, $nav->get('/admin/listes/stock.etat/valeurs/'.$this->valeurId('stock.destination', 'vente'))->statut(), 'valeur d\'une autre liste');
        self::assertSame(404, $nav->get('/admin/listes/stock.inconnue')->statut());
    }

    public function testValeurSystemeProtegee(): void
    {
        $nav = $this->gestionnaire('/admin/listes/stock.etat');
        $hs = $this->valeurId('stock.etat', 'hors_service');
        $page = $nav->get('/admin/listes/stock.etat/valeurs/'.$hs);
        self::assertStringNotContainsString('/desactiver"', $page->corps());
        self::assertStringNotContainsString('/supprimer"', $page->corps());
        self::assertStringNotContainsString('/fusionner"', $page->corps());

        foreach (['desactiver', 'supprimer'] as $action) {
            $reponse = $nav->post('/admin/listes/stock.etat/valeurs/'.$hs.'/'.$action, [], true, '/admin/listes/stock.etat');
            self::assertSame(303, $reponse->statut());
            self::assertStringContainsString('Valeur système', html_entity_decode($nav->get('/admin/listes/stock.etat')->corps()));
        }
        $nav->post('/admin/listes/stock.etat/valeurs/'.$hs.'/fusionner', ['cible' => (string) $this->valeurId('stock.etat', 'pour_pieces')], true, '/admin/listes/stock.etat');
        self::assertSame(['1', null], array_map(static fn ($v) => null === $v ? null : (string) $v, array_values($this->ligne('SELECT actif, fusionne_dans_id FROM listes_valeurs WHERE id = ?', [$hs]))));

        // Renommer reste permis.
        self::assertSame(303, $nav->post('/admin/listes/stock.etat/valeurs/'.$hs, ['libelle' => 'HS', 'version' => '1'], true, '/admin/listes/stock.etat/valeurs/'.$hs)->statut());
    }

    public function testValeurUtiliseeNonSupprimableMaisFusionnable(): void
    {
        $nav = $this->gestionnaire('/stock/lieux/nouveau');
        $garage = $this->valeurId('stock.type_lieu', 'garage');
        $local = $this->valeurId('stock.type_lieu', 'local');
        $nav->post('/stock/lieux', ['nom' => 'Garage municipal', 'type' => (string) $garage], true, '/stock/lieux/nouveau');
        $nav->post('/stock/lieux', ['nom' => 'Box 4', 'type' => (string) $garage], true, '/stock/lieux/nouveau');

        $page = $nav->get('/admin/listes/stock.type_lieu/valeurs/'.$garage);
        self::assertStringContainsString('Utilisée 2 fois.', $page->corps());
        self::assertStringNotContainsString('/supprimer"', $page->corps());
        $nav->post('/admin/listes/stock.type_lieu/valeurs/'.$garage.'/supprimer', [], true, '/admin/listes/stock.type_lieu');
        self::assertSame(1, $this->nombre('SELECT COUNT(*) FROM listes_valeurs WHERE id = ?', [$garage]), 'refusée : valeur utilisée');
        self::assertStringContainsString('désactivez-la ou fusionnez-la', html_entity_decode($nav->get('/admin/listes/stock.type_lieu')->corps()));

        self::assertSame(303, $nav->post('/admin/listes/stock.type_lieu/valeurs/'.$garage.'/fusionner', ['cible' => (string) $local], true, '/admin/listes/stock.type_lieu')->statut());
        self::assertSame(2, $this->nombre('SELECT COUNT(*) FROM stock_lieux WHERE type_id = ?', [$local]));
        self::assertSame(['0', (string) $local], array_map('strval', array_values($this->ligne('SELECT actif, fusionne_dans_id FROM listes_valeurs WHERE id = ?', [$garage]))));
        self::assertStringContainsString('« Garage » fusionnée dans « Local » : 2 fiche(s) mise(s) à jour.', html_entity_decode($nav->get('/admin/listes/stock.type_lieu')->corps()));
        $fusion = $this->ligne("SELECT ancienne_valeur, nouvelle_valeur, contexte FROM journal WHERE type_evenement = 'fusion'");
        self::assertSame(['Garage', 'Local'], [$fusion['ancienne_valeur'], $fusion['nouvelle_valeur']]);
        self::assertSame(['vers' => $local, 'references' => 2], json_decode((string) $fusion['contexte'], true));

        // Valeur fusionnée : ni réactivable, ni proposée dans les formulaires.
        $nav->post('/admin/listes/stock.type_lieu/valeurs/'.$garage.'/reactiver', [], true, '/admin/listes/stock.type_lieu');
        self::assertSame(0, (int) $this->ligne('SELECT actif FROM listes_valeurs WHERE id = ?', [$garage])['actif']);
        self::assertStringNotContainsString('value="'.$garage.'"', $nav->get('/stock/lieux/nouveau')->corps());
        // La cible d'une fusion ne peut plus être supprimée (elle porte l'historique).
        self::assertSame(1, $this->nombre('SELECT COUNT(*) FROM listes_valeurs WHERE fusionne_dans_id = ?', [$local]));

        // Une valeur jamais utilisée se supprime.
        $vehicule = $this->valeurId('stock.type_lieu', 'vehicule');
        self::assertSame(303, $nav->post('/admin/listes/stock.type_lieu/valeurs/'.$vehicule.'/supprimer', [], true, '/admin/listes/stock.type_lieu')->statut());
        self::assertSame(0, $this->nombre('SELECT COUNT(*) FROM listes_valeurs WHERE id = ?', [$vehicule]));
    }
}
