<?php

declare(strict_types=1);

namespace PortailAsso\Tests\Integration\Stock;

use PortailAsso\Core\Domain\Securite\Role;
use PortailAsso\Tests\Support\Navigateur;

/**
 * ACCEPTANCE_TESTS 11.x — interventions : signaler un problème, bloquante ou non,
 * vue Atelier (tri, filtres, lecteur), prise en charge, correction, clôture avec
 * état, annulation, objets confiés (avancement automatique), retour de prêt dégradé.
 */
final class InterventionsTest extends StockInstalle
{
    private int $atelier;

    private int $cave;

    private int $marc;

    protected function setUp(): void
    {
        parent::setUp();
        $this->pdo->prepare('INSERT INTO stock_lieux (nom, type_id) VALUES (?, ?), (?, ?)')->execute(['Atelier', $this->valeurId('stock.type_lieu', 'atelier'), 'Cave', $this->valeurId('stock.type_lieu', 'local')]);
        $this->atelier = $this->nombre("SELECT id FROM stock_lieux WHERE nom = 'Atelier'");
        $this->cave = $this->nombre("SELECT id FROM stock_lieux WHERE nom = 'Cave'");
        $this->pdo->exec("INSERT INTO tiers (type, nom, prenom, consentement_le) VALUES ('personne', 'Lemoine', 'Marc', UTC_TIMESTAMP())");
        $this->marc = (int) $this->pdo->lastInsertId();
    }

    private function benevole(): Navigateur
    {
        if (0 === $this->nombre("SELECT COUNT(*) FROM utilisateurs WHERE identifiant = 'bernard'")) {
            $this->creerCompte('bernard', Role::Benevole);
        }
        $nav = $this->navigateur(ip: '192.0.2.130');
        $nav->connecter('bernard', self::MOT_DE_PASSE);
        $nav->get('/atelier');

        return $nav;
    }

    private function objet(Navigateur $nav, string $designation, string $mode = 'don', ?int $lieu = null): string
    {
        $nav->get('/objets/nouveau?famille=velo');
        $reponse = $nav->post('/objets', [
            'famille' => 'velo',
            'categorie' => (string) $this->nombre("SELECT c.id FROM stock_categories c JOIN stock_familles f ON f.id = c.famille_id WHERE f.code = 'velo' AND c.code = 'ville'"),
            'designation' => $designation,
            'etat' => (string) $this->valeurId('stock.etat', 'bon'),
            'destination' => (string) $this->valeurId('stock.destination', 'pret'),
            'lieu' => (string) ($lieu ?? $this->atelier),
            'date_entree' => '2026-11-01',
            'mode_entree' => (string) $this->valeurId('stock.mode_entree', $mode),
            'proprietaire' => 'confie' === $mode ? (string) $this->marc : '',
        ], true, '/objets/nouveau?famille=velo');
        self::assertSame(303, $reponse->statut(), self::texte($reponse->corps()));

        return substr((string) $reponse->entete('Location'), \strlen('/objets/'));
    }

    /** @param array<string, string> $autres */
    private function signaler(Navigateur $nav, string $code, string $description, array $autres = [], int $attendu = 303): int
    {
        $nav->get('/objets/'.$code.'/interventions/nouvelle');
        $reponse = $nav->post('/objets/'.$code.'/interventions', $autres + [
            'description' => $description,
            'type' => (string) $this->valeurId('stock.type_intervention', 'reparation'),
            'priorite' => (string) $this->valeurId('stock.priorite', 'a_prevoir'),
            'bloquante' => '1',
        ], true, '/objets/'.$code.'/interventions/nouvelle');
        self::assertSame($attendu, $reponse->statut(), self::texte($reponse->corps()));

        return 303 === $attendu ? (int) substr((string) $reponse->entete('Location'), \strlen('/interventions/')) : 0;
    }

    /** @param array<string, string> $donnees */
    private function action(Navigateur $nav, int $id, string $action, array $donnees = []): int
    {
        $version = (string) $this->nombre('SELECT version FROM stock_interventions WHERE id = ?', [$id]);
        $nav->get('/interventions/'.$id);

        return $nav->post('/interventions/'.$id.'/'.$action, $donnees + ['version' => $version], true, '/interventions/'.$id)->statut();
    }

    private function colonne(string $sql, int $id): mixed
    {
        $ligne = $this->ligne($sql, [$id]);

        return reset($ligne);
    }

    private function dispo(string $code): string
    {
        return (string) $this->ligne('SELECT disponibilite_cache FROM stock_objets WHERE code = ?', [$code])['disponibilite_cache'];
    }

    public function testSignalerBloquanteOuNon(): void
    {
        $nav = $this->benevole();
        $velo = $this->objet($nav, 'Vélo de ville');
        $fiche = $nav->get('/objets/'.$velo)->corps();
        self::assertStringContainsString('href="/objets/'.$velo.'/interventions/nouvelle"', $fiche);
        $formulaire = $nav->get('/objets/'.$velo.'/interventions/nouvelle')->corps();
        self::assertMatchesRegularExpression('/name="bloquante" value="1" checked/', $formulaire, 'bloquante par défaut (décision du 20/11/2026)');

        $this->signaler($nav, $velo, '', [], 422);
        self::assertSame(0, $this->nombre('SELECT COUNT(*) FROM stock_interventions'));

        $id = $this->signaler($nav, $velo, 'Frein arrière qui frotte');
        self::assertSame(['a_faire', 'en_intervention'], [$this->colonne('SELECT statut FROM stock_interventions WHERE id = ?', $id), $this->dispo($velo)]);
        self::assertSame(1, $this->nombre("SELECT COUNT(*) FROM journal WHERE entite_type = 'stock.intervention' AND type_evenement = 'creation' AND entite_code = ?", ['I-'.$id]));
        self::assertSame(1, $this->nombre("SELECT COUNT(*) FROM journal WHERE entite_type = 'stock.objet' AND type_evenement = 'intervention_ouverte' AND entite_code = ?", [$velo]));
        $fiche = self::texte($nav->get('/objets/'.$velo)->corps());
        self::assertStringContainsString('Frein arrière qui frotte', $fiche);
        self::assertStringContainsString('Objet immobilisé', $fiche);

        // Bloquante : prêt refusé.
        $nav->get('/prets/nouveau');
        $refus = $nav->post('/prets', ['objets' => [$velo], 'emprunteur' => (string) $this->marc, 'date_debut' => date('Y-m-d'), 'date_retour_prevue' => date('Y-m-d')], true, '/prets/nouveau');
        self::assertStringContainsString($velo.' : en réparation.', self::texte($refus->corps()));

        // Correction : l'intervention n'est plus bloquante, l'objet redevient disponible ; conflit de version 409.
        $nav->get('/interventions/'.$id.'/modifier');
        $saisie = ['description' => 'Frein arrière qui frotte un peu', 'type' => (string) $this->valeurId('stock.type_intervention', 'reparation'), 'priorite' => (string) $this->valeurId('stock.priorite', 'faible')];
        self::assertSame(409, $nav->post('/interventions/'.$id, $saisie + ['version' => '99'], true, '/interventions/'.$id.'/modifier')->statut());
        self::assertSame(303, $nav->post('/interventions/'.$id, $saisie + ['version' => '1'], true, '/interventions/'.$id.'/modifier')->statut());
        self::assertSame('disponible', $this->dispo($velo));
        $champs = $this->pdo->query("SELECT champ FROM journal WHERE entite_type = 'stock.intervention' AND type_evenement = 'modification' ORDER BY champ")->fetchAll(\PDO::FETCH_COLUMN);
        self::assertSame(['bloquante', 'description', 'priorite'], $champs);
    }

    public function testAtelierPriseEnChargeClotureEtLecteur(): void
    {
        $nav = $this->benevole();
        $a = $this->objet($nav, 'Vélo A');
        $b = $this->objet($nav, 'Vélo B', 'don', $this->cave);
        $c = $this->objet($nav, 'Vélo C');
        $faible = $this->signaler($nav, $a, 'Sonnette', ['priorite' => (string) $this->valeurId('stock.priorite', 'faible'), 'bloquante' => '']);
        $urgentTard = $this->signaler($nav, $b, 'Cadre fissuré', ['priorite' => (string) $this->valeurId('stock.priorite', 'urgent'), 'date_prevue' => '2026-12-20']);
        $urgentTot = $this->signaler($nav, $c, 'Plus de freins', ['priorite' => (string) $this->valeurId('stock.priorite', 'urgent'), 'date_prevue' => '2026-12-01']);

        $atelier = self::texte($nav->get('/atelier')->corps());
        $positions = array_map(static fn (int $id): int => (int) strpos($atelier, 'I-'.$id.' '), [$urgentTot, $urgentTard, $faible]);
        self::assertSame($positions, array_values(array_unique($positions)));
        self::assertTrue($positions[0] < $positions[1] && $positions[1] < $positions[2], 'tri par priorité puis date prévue');
        self::assertStringContainsString('Urgent : 2', $atelier);
        $cave = self::texte($nav->get('/atelier?lieu='.$this->cave)->corps());
        self::assertStringContainsString('Cadre fissuré', $cave);
        self::assertStringNotContainsString('Sonnette', $cave);

        // « Je m'en occupe » depuis l'atelier : on y reste ; une seconde fois : 409.
        $version = (string) $this->nombre('SELECT version FROM stock_interventions WHERE id = ?', [$urgentTot]);
        $prise = $nav->post('/interventions/'.$urgentTot.'/prendre', ['version' => $version, 'retour' => 'atelier'], true, '/atelier');
        self::assertSame('/atelier', $prise->entete('Location'));
        self::assertSame(['en_cours', $this->idDe('bernard')], [$this->colonne('SELECT statut FROM stock_interventions WHERE id = ?', $urgentTot), $this->nombre('SELECT intervenant_id FROM stock_interventions WHERE id = ?', [$urgentTot])]);
        self::assertSame(409, $this->action($nav, $urgentTot, 'prendre'));

        // Clôture : temps invalide refusé ; puis 1h30 et état après « Très bon » appliqué à l'objet.
        self::assertSame(422, $this->action($nav, $urgentTot, 'cloturer', ['temps_passe' => 'longtemps']));
        $tresBon = (string) $this->valeurId('stock.etat', 'tres_bon');
        self::assertSame(303, $this->action($nav, $urgentTot, 'cloturer', ['temps_passe' => '1h30', 'etat_apres' => $tresBon, 'commentaire_cloture' => 'Patins et câble changés']));
        $fin = $this->ligne('SELECT statut, temps_passe_min, date_realisation, etat_apres_id FROM stock_interventions WHERE id = ?', [$urgentTot]);
        self::assertSame(['terminee', 90, (int) $tresBon], [$fin['statut'], (int) $fin['temps_passe_min'], (int) $fin['etat_apres_id']]);
        self::assertNotNull($fin['date_realisation']);
        self::assertSame(['disponible', (int) $tresBon], [$this->dispo($c), $this->nombre('SELECT etat_id FROM stock_objets WHERE code = ?', [$c])]);
        $journal = $this->ligne("SELECT champ, ancienne_valeur, nouvelle_valeur FROM journal WHERE entite_type = 'stock.objet' AND type_evenement = 'intervention_cloturee'");
        self::assertSame(['etat', 'Bon', 'Très bon'], array_values($journal));
        self::assertSame(409, $this->action($nav, $urgentTot, 'cloturer'), 'déjà terminée');
        self::assertStringNotContainsString('Plus de freins', self::texte($nav->get('/atelier')->corps()), 'plus dans les ouvertes');
        self::assertStringContainsString('Plus de freins', self::texte($nav->get('/atelier?statut=terminee')->corps()));

        // Annulation : l'objet redevient disponible.
        self::assertSame(303, $this->action($nav, $urgentTard, 'annuler', ['commentaire_cloture' => 'Doublon']));
        self::assertSame(['annulee', 'disponible'], [$this->colonne('SELECT statut FROM stock_interventions WHERE id = ?', $urgentTard), $this->dispo($b)]);

        // Tableau de bord.
        self::assertStringContainsString('Faible : 1', self::texte($nav->get('/espaces/stock')->corps()));

        // Lecteur (tablette de l'atelier) : il consulte, sans aucune action.
        $this->creerCompte('lucie', Role::Lecteur);
        $lecteur = $this->navigateur(ip: '192.0.2.131');
        $lecteur->connecter('lucie', self::MOT_DE_PASSE);
        $vue = $lecteur->get('/atelier');
        self::assertSame(200, $vue->statut());
        self::assertStringContainsString('Sonnette', $vue->corps());
        self::assertStringNotContainsString('/prendre', $vue->corps());
        self::assertSame(200, $lecteur->get('/interventions/'.$faible)->statut());
        self::assertStringNotContainsString('/cloturer', $lecteur->get('/interventions/'.$faible)->corps());
        self::assertSame(403, $lecteur->get('/objets/'.$a.'/interventions/nouvelle')->statut());
        self::assertSame(403, $lecteur->post('/interventions/'.$faible.'/cloturer', ['version' => '1'], true, '/atelier')->statut());
        self::assertStringNotContainsString('/interventions/nouvelle', $lecteur->get('/objets/'.$a)->corps());
        self::assertStringContainsString('href="/atelier"', $lecteur->get('/espaces/stock')->corps(), 'entrée de menu Atelier');
    }

    public function testObjetConfieAvanceAvecSesInterventions(): void
    {
        $nav = $this->benevole();
        $velo = $this->objet($nav, 'Vélo de Marc', 'confie');
        $roue = $this->signaler($nav, $velo, 'Roue voilée');
        self::assertSame(['en_cours', 'confie_en_cours'], array_values($this->ligne('SELECT confie_etape, disponibilite_cache FROM stock_objets WHERE code = ?', [$velo])));
        self::assertSame($this->marc, $this->nombre('SELECT demandeur_id FROM stock_interventions WHERE id = ?', [$roue]), 'le propriétaire est le demandeur');
        $chaine = $this->signaler($nav, $velo, 'Chaîne rouillée', ['bloquante' => '']);

        self::assertSame(303, $this->action($nav, $roue, 'cloturer'));
        self::assertSame('en_cours', $this->ligne('SELECT confie_etape FROM stock_objets WHERE code = ?', [$velo])['confie_etape'], 'une intervention reste ouverte');
        $nav->get('/interventions/'.$chaine);
        $version = (string) $this->nombre('SELECT version FROM stock_interventions WHERE id = ?', [$chaine]);
        $nav->post('/interventions/'.$chaine.'/cloturer', ['version' => $version], true, '/interventions/'.$chaine);
        self::assertStringContainsString('prêt à être récupéré', self::texte($nav->get('/interventions/'.$chaine)->corps()));
        self::assertSame(['a_recuperer', 'confie_a_recuperer'], array_values($this->ligne('SELECT confie_etape, disponibilite_cache FROM stock_objets WHERE code = ?', [$velo])));
        $etapes = $this->pdo->query("SELECT CONCAT(ancienne_valeur, ' → ', nouvelle_valeur) FROM journal WHERE type_evenement = 'changement_etape' ORDER BY id")->fetchAll(\PDO::FETCH_COLUMN);
        self::assertSame(['Déposé → En cours', 'En cours → À récupérer'], $etapes);
        self::assertStringContainsString('href="/interventions/'.$roue.'"', $nav->get('/tiers/'.$this->marc)->corps());

        // Rendu (sorti) : plus d'intervention possible.
        $versionObjet = (string) $this->nombre('SELECT version FROM stock_objets WHERE code = ?', [$velo]);
        $nav->get('/objets/'.$velo);
        self::assertSame(303, $nav->post('/objets/'.$velo.'/confie/rendre', ['version' => $versionObjet], true, '/objets/'.$velo)->statut());
        self::assertStringNotContainsString('/interventions/nouvelle', $nav->get('/objets/'.$velo)->corps());
        $this->signaler($nav, $velo, 'Encore un souci', [], 409);
    }

    public function testRetourDePretDegradeProposeLIntervention(): void
    {
        $nav = $this->benevole();
        $velo = $this->objet($nav, 'Vélo prêté');
        $nav->get('/prets/nouveau');
        $pret = (int) substr((string) $nav->post('/prets', ['objets' => [$velo], 'emprunteur' => (string) $this->marc, 'date_debut' => date('Y-m-d'), 'date_retour_prevue' => date('Y-m-d')], true, '/prets/nouveau')->entete('Location'), \strlen('/prets/'));
        $ligne = $this->nombre('SELECT id FROM stock_prets_lignes WHERE pret_id = ?', [$pret]);
        $nav->get('/prets/'.$pret);
        $nav->post('/prets/'.$pret.'/retour', ['version' => (string) $this->nombre('SELECT version FROM stock_prets WHERE id = ?', [$pret]), 'lignes' => [(string) $ligne],
            'etat' => [$ligne => (string) $this->valeurId('stock.etat', 'a_reparer')], 'commentaire_retour' => [$ligne => 'Garde-boue cassé']], true, '/prets/'.$pret);

        $fiche = $nav->get('/prets/'.$pret)->corps();
        self::assertStringContainsString('href="/objets/'.$velo.'/interventions/nouvelle?ligne='.$ligne.'"', $fiche);
        $formulaire = $nav->get('/objets/'.$velo.'/interventions/nouvelle?ligne='.$ligne)->corps();
        self::assertStringContainsString('Garde-boue cassé</textarea>', $formulaire, 'description préremplie');
        self::assertStringContainsString('name="ligne" value="'.$ligne.'"', $formulaire);
        self::assertMatchesRegularExpression('/<option value="'.$this->valeurId('stock.priorite', 'important').'" selected/', $formulaire);

        $id = $this->signaler($nav, $velo, 'Garde-boue cassé', ['ligne' => (string) $ligne]);
        self::assertSame($id, $this->nombre('SELECT intervention_creee_id FROM stock_prets_lignes WHERE id = ?', [$ligne]));
        $fiche = $nav->get('/prets/'.$pret)->corps();
        self::assertStringContainsString('href="/interventions/'.$id.'"', $fiche);
        self::assertStringNotContainsString('?ligne='.$ligne, $fiche, 'plus de proposition');

        // Une ligne déjà traitée n'est plus rattachée une seconde fois.
        $autre = $this->signaler($nav, $velo, 'Autre chose', ['ligne' => (string) $ligne]);
        self::assertSame($id, $this->nombre('SELECT intervention_creee_id FROM stock_prets_lignes WHERE id = ?', [$ligne]));
        self::assertGreaterThan($id, $autre);
    }
}
