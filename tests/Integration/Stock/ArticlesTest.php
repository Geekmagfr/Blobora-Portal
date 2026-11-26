<?php

declare(strict_types=1);

namespace PortailAsso\Tests\Integration\Stock;

use PortailAsso\Core\Domain\Securite\Role;
use PortailAsso\Core\Kernel\Console\Console;
use PortailAsso\Tests\Support\Navigateur;

/**
 * ACCEPTANCE_TESTS 12.x — articles : création avec stock de départ, mouvements
 * (entrée, sortie, ajustement, transfert), quantités jamais négatives, seuil
 * « à recommander », pièces utilisées par une intervention (et retirées),
 * pièces récupérées sur un vélo, recalcul des quantités, droits.
 */
final class ArticlesTest extends StockInstalle
{
    private int $atelier;

    private int $cave;

    protected function setUp(): void
    {
        parent::setUp();
        $this->pdo->prepare('INSERT INTO stock_lieux (nom, type_id) VALUES (?, ?), (?, ?)')->execute(['Atelier', $this->valeurId('stock.type_lieu', 'atelier'), 'Cave', $this->valeurId('stock.type_lieu', 'local')]);
        $this->atelier = $this->nombre("SELECT id FROM stock_lieux WHERE nom = 'Atelier'");
        $this->cave = $this->nombre("SELECT id FROM stock_lieux WHERE nom = 'Cave'");
    }

    private function benevole(): Navigateur
    {
        if (0 === $this->nombre("SELECT COUNT(*) FROM utilisateurs WHERE identifiant = 'bernard'")) {
            $this->creerCompte('bernard', Role::Benevole);
        }
        $nav = $this->navigateur(ip: '192.0.2.140');
        $nav->connecter('bernard', self::MOT_DE_PASSE);
        $nav->get('/articles/nouveau');

        return $nav;
    }

    /** @param array<string, string> $autres */
    private function creerArticle(Navigateur $nav, string $designation, array $autres = [], int $attendu = 303): string
    {
        $nav->get('/articles/nouveau');
        $reponse = $nav->post('/articles', $autres + [
            'designation' => $designation,
            'categorie' => (string) $this->valeurId('stock.categorie_article', 'chambres_a_air'),
            'unite' => (string) $this->valeurId('stock.unite', 'piece'),
            'etat' => 'neuf',
        ], true, '/articles/nouveau');
        self::assertSame($attendu, $reponse->statut(), self::texte($reponse->corps()));

        return 303 === $attendu ? substr((string) $reponse->entete('Location'), \strlen('/articles/')) : '';
    }

    /** @param array<string, string> $donnees */
    private function mouvement(Navigateur $nav, string $code, string $type, array $donnees): int
    {
        $nav->get('/articles/'.$code);

        return $nav->post('/articles/'.$code.'/mouvements/'.$type, $donnees, true, '/articles/'.$code)->statut();
    }

    private function quantite(string $code, int $lieu): string
    {
        $ligne = $this->ligne('SELECT q.quantite FROM stock_articles_quantites q JOIN stock_articles a ON a.id = q.article_id WHERE a.code = ? AND q.lieu_id = ?', [$code, $lieu]);

        return (string) ($ligne['quantite'] ?? '0.00');
    }

    /** @return array{0: int, 1: string} code de sortie, texte affiché */
    private function console(string ...$arguments): array
    {
        $sortie = fopen('php://memory', 'w+');
        self::assertIsResource($sortie);
        $code = (new Console($this->navigateur()->kernel(), $sortie, $sortie))->executer($arguments);
        rewind($sortie);

        return [$code, (string) stream_get_contents($sortie)];
    }

    public function testCreationEtMouvements(): void
    {
        $nav = $this->benevole();
        // Ajout rapide (phase 29) : rien n'est obligatoire, mais une saisie invalide reste refusée.
        $this->creerArticle($nav, '', ['quantite_initiale' => 'beaucoup'], 422);
        $this->creerArticle($nav, 'Chambre 26', ['prix_unitaire' => 'cher'], 422);
        self::assertSame(0, $this->nombre('SELECT COUNT(*) FROM stock_articles'), 'saisie invalide : rien de créé');

        $code = $this->creerArticle($nav, 'Chambre à air 26', ['quantite_initiale' => '5', 'lieu_initial' => (string) $this->atelier, 'seuil_alerte' => '4']);
        self::assertSame('ART-000001', $code);
        self::assertSame('5.00', $this->quantite($code, $this->atelier));
        self::assertSame(['creation', 'entree'], $this->pdo->query("SELECT type_evenement FROM journal WHERE entite_type = 'stock.article' ORDER BY id")->fetchAll(\PDO::FETCH_COLUMN));

        // Entrée avec fournisseur et prix ; sortie (don) ; sortie trop grande refusée sans rien changer.
        $this->pdo->exec("INSERT INTO tiers (type, nom) VALUES ('organisation', 'Cycles du Sud')");
        $fournisseur = (string) $this->pdo->lastInsertId();
        self::assertSame(303, $this->mouvement($nav, $code, 'entree', ['lieu' => (string) $this->atelier, 'quantite' => '3', 'tiers' => $fournisseur, 'prix_total' => '13,50']));
        self::assertSame(303, $this->mouvement($nav, $code, 'sortie', ['lieu' => (string) $this->atelier, 'quantite' => '2', 'type_sortie' => (string) $this->valeurId('stock.type_sortie', 'donne')]));
        self::assertSame('6.00', $this->quantite($code, $this->atelier));
        self::assertSame(409, $this->mouvement($nav, $code, 'sortie', ['lieu' => (string) $this->atelier, 'quantite' => '7', 'type_sortie' => (string) $this->valeurId('stock.type_sortie', 'detruit')]));
        self::assertSame('6.00', $this->quantite($code, $this->atelier));
        self::assertSame(422, $this->mouvement($nav, $code, 'sortie', ['lieu' => (string) $this->atelier, 'quantite' => '1', 'type_sortie' => (string) $this->valeurId('stock.type_sortie', 'rendu_proprietaire')]), 'type réservé aux objets');

        // Transfert (décimal) puis ajustement d'inventaire avec motif.
        self::assertSame(422, $this->mouvement($nav, $code, 'transfert', ['lieu' => (string) $this->atelier, 'destination' => (string) $this->atelier, 'quantite' => '1']));
        self::assertSame(303, $this->mouvement($nav, $code, 'transfert', ['lieu' => (string) $this->atelier, 'destination' => (string) $this->cave, 'quantite' => '2,5']));
        self::assertSame(['3.50', '2.50'], [$this->quantite($code, $this->atelier), $this->quantite($code, $this->cave)]);
        self::assertSame(422, $this->mouvement($nav, $code, 'ajustement', ['lieu' => (string) $this->atelier, 'quantite' => '3']), 'motif obligatoire');
        self::assertSame(409, $this->mouvement($nav, $code, 'ajustement', ['lieu' => (string) $this->atelier, 'quantite' => '3,5', 'motif' => 'Comptage']), 'rien à ajuster');
        self::assertSame(303, $this->mouvement($nav, $code, 'ajustement', ['lieu' => (string) $this->atelier, 'quantite' => '0', 'motif' => 'Comptage de novembre']));
        self::assertSame('0.00', $this->quantite($code, $this->atelier));
        $ajustement = $this->ligne("SELECT quantite, motif FROM stock_mouvements_articles WHERE type = 'ajustement'");
        self::assertSame(['-3.50', 'Comptage de novembre'], [$ajustement['quantite'], $ajustement['motif']]);
        $journal = $this->ligne("SELECT ancienne_valeur, nouvelle_valeur, commentaire FROM journal WHERE type_evenement = 'ajustement'");
        self::assertSame(['3,5', '0', 'Comptage de novembre'], array_values($journal));

        // Seuil : 2,5 < 4 → à recommander, sur la liste et le tableau de bord.
        $fiche = self::texte($nav->get('/articles/'.$code)->corps());
        self::assertStringContainsString('2,5 pièce en stock', $fiche);
        self::assertStringContainsString('À recommander', $fiche);
        self::assertStringContainsString('Chambre à air 26', self::texte($nav->get('/articles?a_recommander=1')->corps()));
        self::assertStringContainsString('1 à recommander', self::texte($nav->get('/espaces/stock')->corps()));
        self::assertStringContainsString('1 pièce(s) sous le seuil', self::texte($nav->get('/')->corps()), 'À faire de l\'accueil');

        // La base refuse elle-même une quantité négative.
        try {
            $this->pdo->exec('UPDATE stock_articles_quantites SET quantite = -1 WHERE lieu_id = '.$this->cave);
            self::fail('Une quantité négative aurait dû être refusée.');
        } catch (\PDOException) {
            self::assertSame('2.50', $this->quantite($code, $this->cave));
        }

        // Recalcul : aucun écart ; une quantité faussée est signalée puis corrigée et journalisée.
        self::assertSame(0, $this->console('stock:recalculer-quantites')[0]);
        $this->pdo->exec('UPDATE stock_articles_quantites SET quantite = 9 WHERE lieu_id = '.$this->cave);
        [$retour, $sortie] = $this->console('stock:recalculer-quantites');
        self::assertSame(1, $retour);
        self::assertStringContainsString($code.' — Cave : enregistrée 9, d\'après les mouvements 2,5', $sortie);
        self::assertSame(0, $this->console('stock:recalculer-quantites', '--corriger')[0]);
        self::assertSame('2.50', $this->quantite($code, $this->cave));
        self::assertSame(1, $this->nombre("SELECT COUNT(*) FROM journal WHERE type_evenement = 'recalcul'"));
    }

    public function testPiecesUtiliseesParUneIntervention(): void
    {
        $nav = $this->benevole();
        $code = $this->creerArticle($nav, 'Patins de frein', ['quantite_initiale' => '4', 'lieu_initial' => (string) $this->atelier]);
        $articleId = $this->nombre('SELECT id FROM stock_articles WHERE code = ?', [$code]);
        $this->pdo->exec("INSERT INTO stock_objets (code, famille_id, categorie_id, designation, etat_id, destination_id, lieu_id, date_entree, mode_entree_id, recherche_texte, disponibilite_cache, cree_par)
            SELECT 'VELO-000001', f.id, c.id, 'Vélo à réparer', {$this->valeurId('stock.etat', 'bon')}, {$this->valeurId('stock.destination', 'pret')}, {$this->atelier}, '2026-11-01',
            {$this->valeurId('stock.mode_entree', 'don')}, 'velo-000001', 'disponible', {$this->idDe('bernard')} FROM stock_familles f JOIN stock_categories c ON c.famille_id = f.id WHERE f.code = 'velo' LIMIT 1");
        $nav->get('/objets/VELO-000001/interventions/nouvelle');
        $creation = $nav->post('/objets/VELO-000001/interventions', ['description' => 'Freins usés', 'type' => (string) $this->valeurId('stock.type_intervention', 'reparation'),
            'priorite' => (string) $this->valeurId('stock.priorite', 'a_prevoir'), 'bloquante' => '1'], true, '/objets/VELO-000001/interventions/nouvelle');
        $intervention = (int) substr((string) $creation->entete('Location'), \strlen('/interventions/'));

        $fiche = $nav->get('/interventions/'.$intervention)->corps();
        self::assertStringContainsString('value="'.$articleId.':'.$this->atelier.'"', $fiche, 'pièce proposée avec son lieu');
        $nav->post('/interventions/'.$intervention.'/pieces', ['piece' => $articleId.':'.$this->atelier, 'quantite' => '2'], true, '/interventions/'.$intervention);
        self::assertSame('2.00', $this->quantite($code, $this->atelier), 'stock diminué dans la même opération');
        $mouvement = $this->ligne("SELECT quantite, intervention_id FROM stock_mouvements_articles WHERE type = 'consommation'");
        self::assertSame(['-2.00', $intervention], [$mouvement['quantite'], (int) $mouvement['intervention_id']]);
        self::assertSame(1, $this->nombre("SELECT COUNT(*) FROM journal WHERE entite_type = 'stock.intervention' AND type_evenement = 'piece_ajoutee'"));
        self::assertStringContainsString('2 pièce — Patins de frein', self::texte($nav->get('/interventions/'.$intervention)->corps()));

        // Plus que le stock : refusé, rien ne bouge.
        $refus = $nav->post('/interventions/'.$intervention.'/pieces', ['piece' => $articleId.':'.$this->atelier, 'quantite' => '3'], true, '/interventions/'.$intervention);
        self::assertSame(303, $refus->statut());
        self::assertStringContainsString('Stock insuffisant', self::texte($nav->get('/interventions/'.$intervention)->corps()));
        self::assertSame('2.00', $this->quantite($code, $this->atelier));
        self::assertSame(1, $this->nombre('SELECT COUNT(*) FROM stock_interventions_articles'));

        // Retrait d'une pièce saisie par erreur : le stock remonte, une seule fois.
        $piece = $this->nombre('SELECT id FROM stock_interventions_articles');
        $nav->post('/interventions/'.$intervention.'/pieces/'.$piece.'/retirer', [], true, '/interventions/'.$intervention);
        self::assertSame('4.00', $this->quantite($code, $this->atelier));
        self::assertNotNull($this->ligne('SELECT retire_le FROM stock_interventions_articles WHERE id = ?', [$piece])['retire_le']);
        $nav->post('/interventions/'.$intervention.'/pieces/'.$piece.'/retirer', [], true, '/interventions/'.$intervention);
        self::assertSame('4.00', $this->quantite($code, $this->atelier));
        self::assertSame(0, $this->console('stock:recalculer-quantites')[0], 'mouvements et quantités concordent');

        // Intervention clôturée : plus de pièce ajoutée.
        $nav->post('/interventions/'.$intervention.'/pieces', ['piece' => $articleId.':'.$this->atelier, 'quantite' => '1'], true, '/interventions/'.$intervention);
        $version = (string) $this->nombre('SELECT version FROM stock_interventions WHERE id = ?', [$intervention]);
        $nav->post('/interventions/'.$intervention.'/cloturer', ['version' => $version], true, '/interventions/'.$intervention);
        $nav->post('/interventions/'.$intervention.'/pieces', ['piece' => $articleId.':'.$this->atelier, 'quantite' => '1'], true, '/interventions/'.$intervention);
        self::assertSame('3.00', $this->quantite($code, $this->atelier));
        self::assertStringNotContainsString('/pieces"', $nav->get('/interventions/'.$intervention)->corps());
    }

    public function testRecuperationSurUnVeloEtDroits(): void
    {
        $nav = $this->benevole();
        $this->pdo->exec("INSERT INTO stock_objets (code, famille_id, categorie_id, designation, etat_id, destination_id, lieu_id, date_entree, mode_entree_id, recherche_texte, disponibilite_cache, cree_par)
            SELECT 'VELO-000001', f.id, c.id, 'Épave', {$this->valeurId('stock.etat', 'hors_service')}, {$this->valeurId('stock.destination', 'pieces')}, {$this->cave}, '2026-11-01',
            {$this->valeurId('stock.mode_entree', 'don')}, 'velo-000001', 'disponible', {$this->idDe('bernard')} FROM stock_familles f JOIN stock_categories c ON c.famille_id = f.id WHERE f.code = 'velo' LIMIT 1");
        self::assertStringContainsString('href="/objets/VELO-000001/pieces/recuperer"', $nav->get('/objets/VELO-000001')->corps());

        // Nouvel article créé sur place, à l'état « récupération », entré dans le lieu du vélo.
        $nav->get('/objets/VELO-000001/pieces/recuperer');
        $nouvel = ['article' => 'nouveau', 'designation' => 'Dérailleur arrière 7 v.', 'categorie' => (string) $this->valeurId('stock.categorie_article', 'transmission'),
            'unite' => (string) $this->valeurId('stock.unite', 'piece'), 'quantite' => '1', 'lieu' => (string) $this->cave];
        self::assertSame(422, $nav->post('/objets/VELO-000001/pieces', ['designation' => ''] + $nouvel, true, '/objets/VELO-000001/pieces/recuperer')->statut());
        self::assertSame(303, $nav->post('/objets/VELO-000001/pieces', $nouvel, true, '/objets/VELO-000001/pieces/recuperer')->statut());
        $article = $this->ligne("SELECT id, code, etat FROM stock_articles WHERE designation = 'Dérailleur arrière 7 v.'");
        self::assertSame('recuperation', $article['etat']);
        self::assertSame('1.00', $this->quantite((string) $article['code'], $this->cave));
        self::assertSame($this->nombre("SELECT id FROM stock_objets WHERE code = 'VELO-000001'"), $this->nombre('SELECT objet_source_id FROM stock_mouvements_articles WHERE article_id = ?', [(int) $article['id']]));
        // Article existant : deux de plus.
        self::assertSame(303, $nav->post('/objets/VELO-000001/pieces', ['article' => (string) $article['id'], 'quantite' => '2', 'lieu' => (string) $this->cave], true, '/objets/VELO-000001/pieces/recuperer')->statut());
        self::assertSame('3.00', $this->quantite((string) $article['code'], $this->cave));
        self::assertSame(2, $this->nombre("SELECT COUNT(*) FROM journal WHERE entite_type = 'stock.objet' AND type_evenement = 'piece_recuperee'"));
        self::assertStringContainsString('Pièces récupérées sur cet objet', self::texte($nav->get('/objets/VELO-000001')->corps()));
        self::assertStringContainsString('récupérée sur VELO-000001', self::texte($nav->get('/articles/'.$article['code'])->corps()));

        // Vélo confié : pas de récupération.
        $this->pdo->exec("INSERT INTO tiers (type, nom) VALUES ('personne', 'Lemoine')");
        $this->pdo->exec('UPDATE stock_objets SET detention = \'confie\', proprietaire_id = '.(int) $this->pdo->lastInsertId().", confie_etape = 'depose', disponibilite_cache = 'confie_depose'");
        self::assertStringNotContainsString('/pieces/recuperer', $nav->get('/objets/VELO-000001')->corps());
        self::assertSame(409, $nav->post('/objets/VELO-000001/pieces', ['article' => (string) $article['id'], 'quantite' => '1', 'lieu' => (string) $this->cave], true, '/objets/VELO-000001')->statut());

        // Lecteur : consulte, sans aucune action.
        $this->creerCompte('lucie', Role::Lecteur);
        $lecteur = $this->navigateur(ip: '192.0.2.141');
        $lecteur->connecter('lucie', self::MOT_DE_PASSE);
        self::assertSame(200, $lecteur->get('/articles')->statut());
        $fiche = $lecteur->get('/articles/'.$article['code']);
        self::assertSame(200, $fiche->statut());
        self::assertStringNotContainsString('/mouvements/', $fiche->corps());
        self::assertSame(403, $lecteur->get('/articles/nouveau')->statut());
        self::assertSame(403, $lecteur->post('/articles/'.$article['code'].'/mouvements/entree', ['lieu' => (string) $this->cave, 'quantite' => '1'], true, '/articles')->statut());
        self::assertSame(403, $lecteur->get('/objets/VELO-000001/pieces/recuperer')->statut());
        self::assertStringContainsString('href="/articles"', $lecteur->get('/espaces/stock')->corps(), 'entrée de menu de l\'espace');
    }
}
