<?php

declare(strict_types=1);

namespace PortailAsso\Tests\Integration\Stock;

use PortailAsso\Core\Domain\Securite\Role;
use PortailAsso\Core\Service\GestionCorbeille;
use PortailAsso\Tests\Support\Images;
use PortailAsso\Tests\Support\Navigateur;

/**
 * ACCEPTANCE_TESTS phase 16 — corbeille : mise à la corbeille (bénévole),
 * restauration complète (photos, historique, références), suppression
 * définitive confirmée qui conserve le journal, rétention appliquée par la tâche
 * planifiée ; vues enregistrées personnelles et partagées.
 */
final class CorbeilleVuesTest extends StockInstalle
{
    private int $atelier;

    private int $marc;

    protected function setUp(): void
    {
        parent::setUp();
        $this->pdo->prepare('INSERT INTO stock_lieux (nom, type_id) VALUES (?, ?)')->execute(['Atelier', $this->valeurId('stock.type_lieu', 'atelier')]);
        $this->atelier = (int) $this->pdo->lastInsertId();
        $this->pdo->exec("INSERT INTO tiers (type, nom, prenom, consentement_le) VALUES ('personne', 'Durand', 'Marc', UTC_TIMESTAMP())");
        $this->marc = (int) $this->pdo->lastInsertId();
    }

    private function connecter(string $identifiant, Role $role, string $ip): Navigateur
    {
        if (0 === $this->nombre('SELECT COUNT(*) FROM utilisateurs WHERE identifiant = ?', [$identifiant])) {
            $this->creerCompte($identifiant, $role);
        }
        $nav = $this->navigateur(ip: $ip);
        $nav->connecter($identifiant, self::MOT_DE_PASSE);
        $nav->get('/objets');

        return $nav;
    }

    private function objet(Navigateur $nav, string $designation): string
    {
        $nav->get('/objets/nouveau?famille=velo');
        $reponse = $nav->post('/objets', [
            'famille' => 'velo',
            'categorie' => (string) $this->nombre("SELECT id FROM stock_categories WHERE code = 'ville'"),
            'designation' => $designation,
            'etat' => (string) $this->valeurId('stock.etat', 'bon'),
            'destination' => (string) $this->valeurId('stock.destination', 'pret'),
            'lieu' => (string) $this->atelier,
            'date_entree' => '2026-11-01',
            'mode_entree' => (string) $this->valeurId('stock.mode_entree', 'don'),
        ], true, '/objets/nouveau?famille=velo');
        self::assertSame(303, $reponse->statut(), self::texte($reponse->corps()));

        return substr((string) $reponse->entete('Location'), \strlen('/objets/'));
    }

    private function corbeille(Navigateur $nav, string $code): int
    {
        $nav->get('/objets/'.$code);

        return $nav->post('/objets/'.$code.'/corbeille', ['version' => (string) $this->nombre('SELECT version FROM stock_objets WHERE code = ?', [$code])], true, '/objets/'.$code)->statut();
    }

    private function idDeObjet(string $code): int
    {
        return $this->nombre('SELECT id FROM stock_objets WHERE code = ?', [$code]);
    }

    public function testCorbeilleRestaurationEtSuppressionDefinitive(): void
    {
        $benevole = $this->connecter('bernard', Role::Benevole, '192.0.2.171');
        $code = $this->objet($benevole, 'Vélo saisi en double');
        $id = $this->idDeObjet($code);
        $sources = $this->racine->chemin.'/sources';
        mkdir($sources);
        $benevole->get('/objets/'.$code);
        self::assertSame(303, $benevole->televerser('/objets/'.$code.'/photos', [], ['photo' => Images::jpeg($sources, 800, 600)], '/objets/'.$code)->statut());
        $uuid = (string) $this->ligne('SELECT f.uuid FROM photos p JOIN fichiers f ON f.id = p.fichier_id WHERE p.entite_id = ?', [$id])['uuid'];
        $chemin = $this->racine->chemin.'/var/uploads/'.$this->ligne('SELECT chemin FROM fichiers WHERE uuid = ?', [$uuid])['chemin'];
        self::assertFileExists($chemin);

        // Prêté : refusé ; après le retour, accepté.
        $jour = new \DateTimeImmutable('today');
        $benevole->get('/prets/nouveau');
        $pret = (int) substr((string) $benevole->post('/prets', ['objets' => [$code], 'emprunteur' => (string) $this->marc, 'date_debut' => $jour->format('Y-m-d'),
            'date_retour_prevue' => $jour->modify('+7 days')->format('Y-m-d')], true, '/prets/nouveau')->entete('Location'), \strlen('/prets/'));
        self::assertSame(409, $this->corbeille($benevole, $code));
        $ligne = $this->nombre('SELECT id FROM stock_prets_lignes WHERE pret_id = ?', [$pret]);
        $benevole->get('/prets/'.$pret);
        $benevole->post('/prets/'.$pret.'/retour', ['version' => (string) $this->nombre('SELECT version FROM stock_prets WHERE id = ?', [$pret]), 'lignes' => [(string) $ligne],
            'etat' => [$ligne => (string) $this->valeurId('stock.etat', 'bon')]], true, '/prets/'.$pret);
        self::assertSame('clos', $this->ligne('SELECT statut FROM stock_prets WHERE id = ?', [$pret])['statut']);

        self::assertSame(303, $this->corbeille($benevole, $code));
        self::assertSame('corbeille', $this->ligne('SELECT disponibilite_cache FROM stock_objets WHERE id = ?', [$id])['disponibilite_cache']);
        self::assertSame(404, $benevole->get('/objets/'.$code)->statut());
        self::assertStringNotContainsString($code, $benevole->get('/objets?vue=tous')->corps());
        self::assertSame(403, $benevole->get('/corbeille')->statut(), 'restauration réservée au gestionnaire');

        // Restauration complète.
        $gestion = $this->gestionnaire('/corbeille');
        $page = self::texte($gestion->get('/corbeille')->corps());
        self::assertStringContainsString($code.' Vélo saisi en double', $page);
        self::assertStringContainsString('supprimée définitivement le', $page, 'date de purge annoncée (30 jours par défaut)');
        $gestion->post('/corbeille/stock.objet/'.$id.'/restaurer', [], true, '/corbeille');
        $fiche = $gestion->get('/objets/'.$code);
        self::assertSame(200, $fiche->statut());
        self::assertStringContainsString('/media/'.$uuid, $fiche->corps(), 'photo restaurée');
        self::assertSame('disponible', $this->ligne('SELECT disponibilite_cache FROM stock_objets WHERE id = ?', [$id])['disponibilite_cache']);
        $historique = self::texte($gestion->get('/objets/'.$code.'/historique')->corps());
        self::assertStringContainsString('Mise à la corbeille', $historique);
        self::assertStringContainsString('Restauration', $historique);
        self::assertStringContainsString('Retour de prêt', $historique);

        // Une intervention ouverte bloque la corbeille ; une pièce consommée reste décomptée après la suppression.
        $benevole->get('/articles/nouveau');
        $article = substr((string) $benevole->post('/articles', ['designation' => 'Patins de frein', 'categorie' => (string) $this->valeurId('stock.categorie_article', 'chambres_a_air'),
            'unite' => (string) $this->valeurId('stock.unite', 'piece'), 'etat' => 'neuf', 'quantite_initiale' => '4', 'lieu_initial' => (string) $this->atelier], true, '/articles/nouveau')->entete('Location'), \strlen('/articles/'));
        $articleId = $this->nombre('SELECT id FROM stock_articles WHERE code = ?', [$article]);
        $benevole->get('/objets/'.$code.'/interventions/nouvelle');
        $intervention = (int) substr((string) $benevole->post('/objets/'.$code.'/interventions', ['description' => 'Freins usés', 'type' => (string) $this->valeurId('stock.type_intervention', 'reparation'),
            'priorite' => (string) $this->valeurId('stock.priorite', 'a_prevoir')], true, '/objets/'.$code.'/interventions/nouvelle')->entete('Location'), \strlen('/interventions/'));
        $benevole->get('/interventions/'.$intervention);
        $benevole->post('/interventions/'.$intervention.'/pieces', ['piece' => $articleId.':'.$this->atelier, 'quantite' => '2'], true, '/interventions/'.$intervention);
        self::assertSame(409, $this->corbeille($benevole, $code), 'intervention ouverte');
        $benevole->post('/interventions/'.$intervention.'/cloturer', ['version' => (string) $this->nombre('SELECT version FROM stock_interventions WHERE id = ?', [$intervention])], true, '/interventions/'.$intervention);

        // Suppression définitive : confirmation exigée, tout ce qui dépend de la fiche disparaît, le journal reste.
        self::assertSame(303, $this->corbeille($benevole, $code));
        $journalAvant = $this->nombre("SELECT COUNT(*) FROM journal WHERE entite_type = 'stock.objet' AND entite_id = ?", [$id]);
        $gestion->get('/corbeille');
        $gestion->post('/corbeille/stock.objet/'.$id.'/supprimer', [], true, '/corbeille');
        self::assertSame(1, $this->nombre('SELECT COUNT(*) FROM stock_objets WHERE id = ?', [$id]), 'sans confirmation : rien n\'est supprimé');
        $gestion->post('/corbeille/stock.objet/'.$id.'/supprimer', ['confirmer' => '1'], true, '/corbeille');
        foreach (['stock_objets WHERE id', 'stock_prets_lignes WHERE objet_id', 'stock_mouvements_objets WHERE objet_id', "photos WHERE entite_type = 'stock.objet' AND entite_id"] as $table) {
            self::assertSame(0, $this->nombre("SELECT COUNT(*) FROM {$table} = ?", [$id]), $table);
        }
        self::assertSame(0, $this->nombre('SELECT COUNT(*) FROM stock_prets WHERE id = ?', [$pret]), 'prêt sans autre ligne supprimé');
        self::assertSame(0, $this->nombre('SELECT COUNT(*) FROM stock_interventions WHERE id = ?', [$intervention]));
        self::assertSame('2.00', (string) $this->ligne('SELECT SUM(quantite) AS q FROM stock_articles_quantites WHERE article_id = ?', [$articleId])['q'], 'stock d\'articles inchangé');
        self::assertSame(1, $this->nombre("SELECT COUNT(*) FROM stock_mouvements_articles WHERE article_id = ? AND type = 'consommation' AND intervention_id IS NULL", [$articleId]));
        self::assertSame(0, $this->nombre('SELECT COUNT(*) FROM fichiers WHERE uuid = ?', [$uuid]));
        self::assertFileDoesNotExist($chemin);
        self::assertSame($journalAvant + 1, $this->nombre("SELECT COUNT(*) FROM journal WHERE entite_type = 'stock.objet' AND entite_id = ?", [$id]), 'journal conservé, suppression notée');
        self::assertSame($code, $this->ligne("SELECT entite_code FROM journal WHERE type_evenement = 'suppression_definitive' AND entite_id = ?", [$id])['entite_code']);
        self::assertStringContainsString('La corbeille est vide', self::texte($gestion->get('/corbeille')->corps()));
    }

    public function testArticlesKitsEtPurgeAutomatique(): void
    {
        $gestion = $this->gestionnaire('/objets');
        $benevole = $this->connecter('bernard', Role::Benevole, '192.0.2.172');

        // Article : caché à la corbeille, quantités restaurées avec lui, effacées par la purge.
        $benevole->get('/articles/nouveau');
        $article = substr((string) $benevole->post('/articles', ['designation' => 'Chambre à air 26"', 'categorie' => (string) $this->valeurId('stock.categorie_article', 'chambres_a_air'),
            'unite' => (string) $this->valeurId('stock.unite', 'piece'), 'etat' => 'neuf', 'quantite_initiale' => '5', 'lieu_initial' => (string) $this->atelier], true, '/articles/nouveau')->entete('Location'), \strlen('/articles/'));
        $articleId = $this->nombre('SELECT id FROM stock_articles WHERE code = ?', [$article]);
        $benevole->get('/articles/'.$article);
        self::assertSame(303, $benevole->post('/articles/'.$article.'/corbeille', ['version' => '1'], true, '/articles/'.$article)->statut());
        self::assertSame(404, $benevole->get('/articles/'.$article)->statut());
        self::assertStringNotContainsString($article, $benevole->get('/articles')->corps());

        // Ensemble : la corbeille libère ses objets ; la restauration est refusée si l'un a changé d'ensemble.
        $velo = $this->objet($gestion, 'Vélo du kit');
        $gestion->get('/regroupements/nouveau?type=ensemble');
        $kit = substr((string) $gestion->post('/regroupements', ['type' => 'ensemble', 'nom' => 'Kit A'], true, '/regroupements/nouveau?type=ensemble')->entete('Location'), \strlen('/regroupements/'));
        $gestion->post('/regroupements/'.$kit.'/objets', ['codes' => $velo], true, '/regroupements/'.$kit);
        $gestion->post('/regroupements/'.$kit.'/corbeille', ['version' => '1'], true, '/regroupements/'.$kit);
        self::assertSame(404, $gestion->get('/regroupements/'.$kit)->statut());
        $autre = substr((string) $gestion->post('/regroupements', ['type' => 'ensemble', 'nom' => 'Kit B'], true, '/regroupements/nouveau?type=ensemble')->entete('Location'), \strlen('/regroupements/'));
        $gestion->post('/regroupements/'.$autre.'/objets', ['codes' => $velo], true, '/regroupements/'.$autre);
        self::assertSame(1, $this->nombre('SELECT COUNT(*) FROM stock_regroupements_objets ro JOIN stock_regroupements r ON r.id = ro.regroupement_id WHERE r.code = ? AND ro.ensemble_objet_id IS NOT NULL', [$autre]));
        $kitId = $this->nombre('SELECT id FROM stock_regroupements WHERE code = ?', [$kit]);
        $gestion->get('/corbeille');
        $gestion->post('/corbeille/stock.regroupement/'.$kitId.'/restaurer', [], true, '/corbeille');
        self::assertStringContainsString('autre ensemble ('.$autre.')', self::texte($gestion->get('/corbeille')->corps()));

        // Purge : rétention réglée à 7 jours ; seules les fiches plus anciennes partent.
        $admin = $this->navigateur(ip: '192.0.2.173');
        $admin->connecter(self::ADMIN, self::MOT_DE_PASSE);
        $admin->get('/admin/parametres');
        self::assertStringContainsString('name="retention_corbeille"', $admin->get('/admin/parametres')->corps());
        $admin->post('/admin/parametres', ['association' => 'Léognan en transition', 'session_duree' => 'illimitee', 'separateur_csv' => 'point_virgule', 'retention_corbeille' => '7'], true, '/admin/parametres');
        self::assertSame('7', (string) json_decode((string) $this->ligne("SELECT valeur FROM parametres WHERE cle = 'corbeille.retention_jours'")['valeur']));
        $this->pdo->exec("UPDATE stock_articles SET supprime_le = UTC_TIMESTAMP() - INTERVAL 8 DAY WHERE code = '{$article}'");
        $corbeille = $this->navigateur()->kernel()->conteneur()->get(GestionCorbeille::class);
        self::assertSame(1, $corbeille->purger(new \DateTimeImmutable('now', new \DateTimeZone('UTC'))), 'article de 8 jours purgé, kit d\'aujourd\'hui gardé');
        foreach (['stock_articles WHERE id', 'stock_articles_quantites WHERE article_id', 'stock_mouvements_articles WHERE article_id'] as $table) {
            self::assertSame(0, $this->nombre("SELECT COUNT(*) FROM {$table} = ?", [$articleId]), $table);
        }
        self::assertSame(1, $this->nombre("SELECT COUNT(*) FROM journal WHERE type_evenement = 'suppression_definitive' AND entite_code = ? AND contexte LIKE ?", [$article, '%purge_automatique%']));
        self::assertSame(1, $this->nombre('SELECT COUNT(*) FROM stock_regroupements WHERE id = ?', [$kitId]));

        $admin->post('/admin/parametres', ['association' => 'Léognan en transition', 'session_duree' => 'illimitee', 'separateur_csv' => 'point_virgule', 'retention_corbeille' => '0'], true, '/admin/parametres');
        $this->pdo->exec("UPDATE stock_regroupements SET supprime_le = UTC_TIMESTAMP() - INTERVAL 400 DAY WHERE id = {$kitId}");
        self::assertSame(0, $this->navigateur()->kernel()->conteneur()->get(GestionCorbeille::class)->purger(new \DateTimeImmutable('now', new \DateTimeZone('UTC'))), 'rétention illimitée');

        // Suppression définitive d'un kit : un prêt qui le visait le perd de vue, sans autre effet.
        $gestion->post('/corbeille/stock.regroupement/'.$kitId.'/supprimer', ['confirmer' => '1'], true, '/corbeille');
        self::assertSame(0, $this->nombre('SELECT COUNT(*) FROM stock_regroupements WHERE id = ?', [$kitId]));
        self::assertSame(1, $this->nombre('SELECT COUNT(*) FROM stock_regroupements_objets ro JOIN stock_regroupements r ON r.id = ro.regroupement_id WHERE r.code = ?', [$autre]));
    }

    public function testVuesEnregistrees(): void
    {
        $bernard = $this->connecter('bernard', Role::Benevole, '192.0.2.174');
        $claire = $this->connecter('claire', Role::Benevole, '192.0.2.175');
        $etat = $this->valeurId('stock.etat', 'a_reparer');
        $filtres = '/objets?famille=velo&etat='.$etat.'&page=3';

        self::assertStringContainsString('Enregistrer ces filtres comme vue', $bernard->get($filtres)->corps());
        self::assertStringNotContainsString('Enregistrer ces filtres comme vue', $bernard->get('/objets')->corps(), 'rien à enregistrer sans filtre');
        $bernard->post('/vues', ['cible' => 'stock.objets', 'nom' => 'Vélos à réparer', 'filtres' => 'famille=velo&etat='.$etat.'&page=3&q=', 'partagee' => '1', 'retour' => $filtres], true, $filtres);
        $bernard->post('/vues', ['cible' => 'stock.objets', 'nom' => 'Mes vélos', 'filtres' => 'famille=velo', 'retour' => '/objets'], true, '/objets?famille=velo');
        self::assertSame(['famille=velo&etat='.$etat, 1], array_values($this->ligne("SELECT filtres, partagee FROM vues_enregistrees WHERE nom = 'Vélos à réparer'")), 'filtres nettoyés : sans page ni champ vide');
        $redirection = $bernard->post('/vues', ['cible' => 'stock.objets', 'nom' => 'Mes vélos', 'filtres' => 'famille=velo', 'retour' => 'https://ailleurs.example/'], true, '/objets');
        self::assertSame('/', $redirection->entete('Location'), 'pas de redirection hors du portail');
        self::assertSame(1, $this->nombre("SELECT COUNT(*) FROM vues_enregistrees WHERE nom = 'Mes vélos'"), 'nom déjà pris');

        $liste = $bernard->get('/objets')->corps();
        self::assertStringContainsString('href="/objets?famille=velo&amp;etat='.$etat.'"', $liste);
        self::assertStringContainsString('Mes vélos', $liste);
        $autre = $claire->get('/objets')->corps();
        self::assertStringContainsString('Vélos à réparer', $autre, 'vue partagée visible par toute l\'équipe');
        self::assertStringNotContainsString('Mes vélos', $autre, 'vue personnelle');
        self::assertStringNotContainsString('Mes vélos', $claire->get('/articles')->corps());

        $partagee = $this->nombre("SELECT id FROM vues_enregistrees WHERE nom = 'Vélos à réparer'");
        $claire->post('/vues/'.$partagee.'/supprimer', ['retour' => '/objets'], true, '/objets');
        self::assertSame(1, $this->nombre('SELECT COUNT(*) FROM vues_enregistrees WHERE id = ?', [$partagee]), 'un autre bénévole ne la retire pas');
        $this->gestionnaire('/objets')->post('/vues/'.$partagee.'/supprimer', ['retour' => '/objets'], true, '/objets');
        self::assertSame(0, $this->nombre('SELECT COUNT(*) FROM vues_enregistrees WHERE id = ?', [$partagee]), 'le gestionnaire retire une vue partagée');
    }
}
