<?php

declare(strict_types=1);

namespace PortailAsso\Tests\Integration\Stock;

use PortailAsso\Core\Domain\Securite\Role;
use PortailAsso\Tests\Support\BaseDeTest;
use PortailAsso\Tests\Support\Navigateur;

/**
 * ACCEPTANCE_TESTS 10.x — prêts : multi-lignes, réservation et remise, retours
 * partiels et dégradés, prolongation, annulation, caution, emprunteur créé sur
 * place, objets refusés, exclusivité (y compris en concurrence), retards,
 * droits, journal sans nom.
 */
final class PretsTest extends StockInstalle
{
    private int $atelier;

    private int $marc;

    protected function setUp(): void
    {
        parent::setUp();
        $this->pdo->prepare('INSERT INTO stock_lieux (nom, type_id) VALUES (?, ?)')->execute(['Atelier', $this->valeurId('stock.type_lieu', 'atelier')]);
        $this->atelier = (int) $this->pdo->lastInsertId();
        $this->pdo->exec("INSERT INTO tiers (type, nom, prenom, consentement_le) VALUES ('personne', 'Lemoine', 'Marc', UTC_TIMESTAMP())");
        $this->marc = (int) $this->pdo->lastInsertId();
    }

    private function benevole(): Navigateur
    {
        if (0 === $this->nombre("SELECT COUNT(*) FROM utilisateurs WHERE identifiant = 'bernard'")) {
            $this->creerCompte('bernard', Role::Benevole);
        }
        $nav = $this->navigateur(ip: '192.0.2.120');
        $nav->connecter('bernard', self::MOT_DE_PASSE);
        $nav->get('/prets/nouveau');

        return $nav;
    }

    /** Crée un objet de l'association (famille vélo par défaut) et renvoie son code. */
    private function objet(Navigateur $nav, string $designation, string $mode = 'don', string $famille = 'velo', string $categorie = 'ville'): string
    {
        $nav->get('/objets/nouveau?famille='.$famille);
        $saisie = [
            'famille' => $famille,
            'categorie' => (string) $this->nombre('SELECT c.id FROM stock_categories c JOIN stock_familles f ON f.id = c.famille_id WHERE f.code = ? AND c.code = ?', [$famille, $categorie]),
            'designation' => $designation,
            'etat' => (string) $this->valeurId('stock.etat', 'bon'),
            'destination' => (string) $this->valeurId('stock.destination', 'pret'),
            'lieu' => (string) $this->atelier,
            'date_entree' => '2026-11-01',
            'mode_entree' => (string) $this->valeurId('stock.mode_entree', $mode),
            'proprietaire' => 'confie' === $mode ? (string) $this->marc : '',
        ];
        $reponse = $nav->post('/objets', $saisie, true, '/objets/nouveau?famille='.$famille);
        self::assertSame(303, $reponse->statut(), self::texte($reponse->corps()));

        return substr((string) $reponse->entete('Location'), \strlen('/objets/'));
    }

    /**
     * @param list<string> $codes
     * @param array<string, string> $autres
     */
    private function preter(Navigateur $nav, array $codes, array $autres = [], int $attendu = 303): int
    {
        $jour = new \DateTimeImmutable('today');
        $nav->get('/prets/nouveau');
        $reponse = $nav->post('/prets', $autres + [
            'objets' => $codes,
            'emprunteur' => (string) $this->marc,
            'date_debut' => $jour->format('Y-m-d'),
            'date_retour_prevue' => $jour->modify('+14 days')->format('Y-m-d'),
        ], true, '/prets/nouveau');
        self::assertSame($attendu, $reponse->statut(), self::texte($reponse->corps()));

        return 303 === $attendu ? (int) substr((string) $reponse->entete('Location'), \strlen('/prets/')) : 0;
    }

    /** @param array<string, mixed> $donnees */
    private function action(Navigateur $nav, int $pret, string $action, array $donnees = []): int
    {
        $version = (string) $this->nombre('SELECT version FROM stock_prets WHERE id = ?', [$pret]);
        $nav->get('/prets/'.$pret);

        return $nav->post('/prets/'.$pret.'/'.$action, $donnees + ['version' => $version], true, '/prets/'.$pret)->statut();
    }

    private function dispo(string $code): string
    {
        return (string) $this->ligne('SELECT disponibilite_cache FROM stock_objets WHERE code = ?', [$code])['disponibilite_cache'];
    }

    public function testPretMultiLignesEtSecondPretRefuse(): void
    {
        $nav = $this->benevole();
        $velo = $this->objet($nav, 'Vélo enfant');
        $casque = $this->objet($nav, 'Casque enfant', 'don', 'accessoire', 'casque');

        $pret = $this->preter($nav, [strtolower($velo), $casque.' — Casque enfant', ''], ['caution_montant' => '30', 'caution_mode' => (string) $this->valeurId('stock.mode_caution', 'cheque')]);
        self::assertSame(['en_cours', 2], [$this->ligne('SELECT statut FROM stock_prets WHERE id = ?', [$pret])['statut'], $this->nombre('SELECT COUNT(*) FROM stock_prets_lignes WHERE pret_id = ? AND objet_actif_id = objet_id AND etat_depart_id IS NOT NULL', [$pret])]);
        self::assertSame(['prete', 'prete'], [$this->dispo($velo), $this->dispo($casque)]);
        self::assertNotNull($this->ligne('SELECT remis_le FROM stock_prets WHERE id = ?', [$pret])['remis_le']);

        // Journal : le prêt et chaque objet, l'emprunteur par son numéro seulement.
        $journal = $this->pdo->query("SELECT CONCAT_WS('|', entite_type, type_evenement, entite_code, contexte) FROM journal WHERE type_evenement IN ('creation', 'pret') AND entite_type IN ('stock.pret', 'stock.objet') AND (entite_type = 'stock.pret' OR contexte LIKE '%P-%')")->fetchAll(\PDO::FETCH_COLUMN);
        self::assertCount(3, $journal);
        self::assertStringContainsString('"emprunteur":"T-'.$this->marc.'"', implode("\n", $journal));
        self::assertStringNotContainsString('Lemoine', implode("\n", $journal));

        // Second prêt du même objet : refusé, rien d'écrit.
        $refus = $nav->post('/prets', ['objets' => [$velo], 'emprunteur' => (string) $this->marc, 'date_debut' => date('Y-m-d'), 'date_retour_prevue' => date('Y-m-d')], true, '/prets/nouveau');
        self::assertSame(422, $refus->statut());
        self::assertStringContainsString($velo.' : déjà prêté.', self::texte($refus->corps()));
        self::assertSame(1, $this->nombre('SELECT COUNT(*) FROM stock_prets'));

        // La base refuse elle-même une seconde ligne active (UNIQUE(objet_actif_id)).
        $objetId = $this->nombre('SELECT id FROM stock_objets WHERE code = ?', [$velo]);
        try {
            $this->pdo->prepare('INSERT INTO stock_prets_lignes (pret_id, objet_id, objet_actif_id) VALUES (?, ?, ?)')->execute([$pret, $objetId, $objetId]);
            self::fail('Une seconde ligne active aurait dû être refusée.');
        } catch (\PDOException $e) {
            self::assertSame('23000', $e->getCode());
        }

        // Fiches : objet (prêté, lien vers le prêt), tiers (ses prêts), liste.
        $fiche = $nav->get('/objets/'.$velo)->corps();
        self::assertStringContainsString('href="/prets/'.$pret.'"', $fiche);
        self::assertStringContainsString('href="/prets/'.$pret.'#retour"', $fiche);
        self::assertStringNotContainsString('/prets/nouveau?objet=', $fiche, 'plus de bouton Prêter');
        self::assertStringContainsString('href="/prets/'.$pret.'"', $nav->get('/tiers/'.$this->marc)->corps());
        $liste = self::texte($nav->get('/prets')->corps());
        self::assertStringContainsString('P-'.$pret.' Marc Lemoine', $liste);
        self::assertStringContainsString('Prêter', self::texte($nav->get('/objets/'.$this->objet($nav, 'Vélo libre'))->corps()));
    }

    public function testConcurrenceGarantieParLaBase(): void
    {
        $nav = $this->benevole();
        $velo = $this->objet($nav, 'Vélo très demandé');
        $objetId = $this->nombre('SELECT id FROM stock_objets WHERE code = ?', [$velo]);
        $auteur = $this->idDe('bernard');

        // Un autre processus prend l'objet dans une transaction encore ouverte : notre
        // vérification ne le voit pas, l'insertion attend le verrou de l'index unique,
        // puis échoue au COMMIT de l'autre : le prêt est refusé proprement (409).
        $script = sprintf(<<<'PHP'
            $pdo = new PDO(%s, %s, %s, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
            $pdo->beginTransaction();
            $pdo->exec("INSERT INTO stock_prets (tiers_id, statut, date_debut, date_retour_prevue, cree_par) VALUES (%d, 'en_cours', CURRENT_DATE, CURRENT_DATE, %d)");
            $pret = (int) $pdo->lastInsertId();
            $pdo->exec("INSERT INTO stock_prets_lignes (pret_id, objet_id, objet_actif_id) VALUES ($pret, %d, %d)");
            echo "pris\n";
            usleep(1500000);
            $pdo->commit();
            PHP, var_export(BaseDeTest::dsn(), true), var_export(BaseDeTest::utilisateur(), true), var_export(BaseDeTest::motDePasse(), true), $this->marc, $auteur, $objetId, $objetId);
        $processus = proc_open([\PHP_BINARY, '-r', $script], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $tubes);
        self::assertIsResource($processus);
        self::assertSame("pris\n", fgets($tubes[1]));

        $debut = microtime(true);
        $this->preter($nav, [$velo], [], 409);
        self::assertGreaterThan(0.5, microtime(true) - $debut, 'l\'insertion a attendu la fin de l\'autre transaction');
        stream_get_contents($tubes[2]);
        proc_close($processus);

        self::assertSame(1, $this->nombre('SELECT COUNT(*) FROM stock_prets'), 'seul le prêt concurrent existe');
        self::assertSame(1, $this->nombre('SELECT COUNT(*) FROM stock_prets_lignes WHERE objet_actif_id = ?', [$objetId]));
        self::assertSame(0, $this->nombre("SELECT COUNT(*) FROM journal WHERE entite_type = 'stock.pret'"), 'rien de journalisé pour le prêt refusé');
    }

    public function testReservationRemiseEtAnnulation(): void
    {
        $nav = $this->benevole();
        $velo = $this->objet($nav, 'Vélo cargo');
        $autre = $this->objet($nav, 'Vélo de ville');
        $jour = new \DateTimeImmutable('today');
        $pret = $this->preter($nav, [$velo], ['date_debut' => $jour->modify('+3 days')->format('Y-m-d'), 'date_retour_prevue' => $jour->modify('+10 days')->format('Y-m-d')]);
        self::assertSame(['reserve', 'reserve'], [$this->ligne('SELECT statut FROM stock_prets WHERE id = ?', [$pret])['statut'], $this->dispo($velo)]);
        self::assertNull($this->ligne('SELECT etat_depart_id FROM stock_prets_lignes WHERE pret_id = ?', [$pret])['etat_depart_id']);
        $this->preter($nav, [$velo], [], 422); // réservé = indisponible
        self::assertStringContainsString('action="/prets/'.$pret.'/remettre"', $nav->get('/prets/'.$pret)->corps());
        self::assertSame(409, $this->action($nav, $pret, 'retour', ['lignes' => ['1']]), 'pas de retour avant la remise');

        // Version périmée : 409 ; puis remise anticipée : le début devient aujourd'hui.
        $nav->get('/prets/'.$pret);
        self::assertSame(409, $nav->post('/prets/'.$pret.'/remettre', ['version' => '99'], true, '/prets/'.$pret)->statut());
        self::assertSame(303, $this->action($nav, $pret, 'remettre'));
        $ligne = $this->ligne('SELECT p.statut, p.date_debut, l.etat_depart_id FROM stock_prets p JOIN stock_prets_lignes l ON l.pret_id = p.id WHERE p.id = ?', [$pret]);
        self::assertSame(['en_cours', $jour->format('Y-m-d'), $this->valeurId('stock.etat', 'bon')], [$ligne['statut'], $ligne['date_debut'], (int) $ligne['etat_depart_id']]);
        self::assertSame('prete', $this->dispo($velo));
        self::assertSame(409, $this->action($nav, $pret, 'annuler'), 'un prêt parti ne s\'annule pas');

        // Annulation d'une réservation : l'objet redevient disponible.
        $reservation = $this->preter($nav, [$autre], ['date_debut' => $jour->modify('+1 day')->format('Y-m-d'), 'date_retour_prevue' => $jour->modify('+2 days')->format('Y-m-d')]);
        self::assertSame(303, $this->action($nav, $reservation, 'annuler'));
        self::assertSame(['annule', 'disponible'], [$this->ligne('SELECT statut FROM stock_prets WHERE id = ?', [$reservation])['statut'], $this->dispo($autre)]);
        self::assertSame(0, $this->nombre('SELECT COUNT(*) FROM stock_prets_lignes WHERE pret_id = ? AND objet_actif_id IS NOT NULL', [$reservation]));
        self::assertSame(1, $this->nombre("SELECT COUNT(*) FROM journal WHERE entite_type = 'stock.objet' AND type_evenement = 'reservation_annulee' AND entite_code = ?", [$autre]));
    }

    public function testRetoursPartielEtDegradeProlongationCaution(): void
    {
        $nav = $this->benevole();
        $velo = $this->objet($nav, 'Vélo adulte');
        $casque = $this->objet($nav, 'Casque', 'don', 'accessoire', 'casque');
        $pret = $this->preter($nav, [$velo, $casque], ['caution_montant' => '50', 'caution_mode' => (string) $this->valeurId('stock.mode_caution', 'especes')]);
        $lignes = $this->pdo->query("SELECT o.code, l.id FROM stock_prets_lignes l JOIN stock_objets o ON o.id = l.objet_id WHERE l.pret_id = {$pret}")->fetchAll(\PDO::FETCH_KEY_PAIR);

        // Prolongation : date passée refusée, nouvelle date journalisée.
        self::assertSame(422, $this->action($nav, $pret, 'prolonger', ['date_retour_prevue' => '2020-01-01']));
        $nouvelle = (new \DateTimeImmutable('today'))->modify('+21 days');
        self::assertSame(303, $this->action($nav, $pret, 'prolonger', ['date_retour_prevue' => $nouvelle->format('Y-m-d'), 'commentaire' => 'Vacances']));
        $journal = $this->ligne("SELECT champ, nouvelle_valeur, commentaire FROM journal WHERE type_evenement = 'prolongation'");
        self::assertSame(['date_retour_prevue', $nouvelle->format('d/m/Y'), 'Vacances'], [$journal['champ'], $journal['nouvelle_valeur'], $journal['commentaire']]);

        // Rien de coché : refusé. Retour du casque seulement, abîmé : avis de dégradation.
        self::assertSame(422, $this->action($nav, $pret, 'retour'));
        $abime = (string) $this->valeurId('stock.etat', 'a_reparer');
        self::assertSame(303, $this->action($nav, $pret, 'retour', ['lignes' => [(string) $lignes[$casque]], 'etat' => [$lignes[$casque] => $abime], 'commentaire_retour' => [$lignes[$casque] => 'Coque fendue']]));
        $page = self::texte($nav->get('/prets/'.$pret)->corps());
        self::assertStringContainsString('État dégradé pour '.$casque, $page);
        self::assertSame(['en_cours', 'disponible', 'prete'], [$this->ligne('SELECT statut FROM stock_prets WHERE id = ?', [$pret])['statut'], $this->dispo($casque), $this->dispo($velo)]);
        self::assertSame((int) $abime, $this->nombre('SELECT etat_id FROM stock_objets WHERE code = ?', [$casque]), 'l\'état de l\'objet suit le retour');
        $retour = $this->ligne("SELECT champ, ancienne_valeur, nouvelle_valeur, commentaire, contexte FROM journal WHERE entite_type = 'stock.objet' AND type_evenement = 'retour'");
        self::assertSame(['etat', 'Bon', 'À réparer', 'Coque fendue'], [$retour['champ'], $retour['ancienne_valeur'], $retour['nouvelle_valeur'], $retour['commentaire']]);
        self::assertTrue(json_decode((string) $retour['contexte'], true)['degrade']);
        self::assertSame(422, $this->action($nav, $pret, 'retour', ['lignes' => [(string) $lignes[$casque]], 'etat' => [$lignes[$casque] => $abime]]), 'déjà revenu');

        // Dernier retour : le prêt est clos ; la caution reste à rendre, puis est rendue.
        self::assertSame(303, $this->action($nav, $pret, 'retour', ['lignes' => [(string) $lignes[$velo]], 'etat' => [$lignes[$velo] => (string) $this->valeurId('stock.etat', 'bon')]]));
        $clos = $this->ligne('SELECT statut, date_cloture, caution_rendue_le FROM stock_prets WHERE id = ?', [$pret]);
        self::assertSame(['clos', null], [$clos['statut'], $clos['caution_rendue_le']]);
        self::assertNotNull($clos['date_cloture']);
        self::assertStringContainsString('à rendre', self::texte($nav->get('/prets/'.$pret)->corps()));
        self::assertSame(303, $this->action($nav, $pret, 'caution'));
        self::assertSame(date('Y-m-d'), $this->ligne('SELECT caution_rendue_le FROM stock_prets WHERE id = ?', [$pret])['caution_rendue_le']);
        self::assertSame(409, $this->action($nav, $pret, 'caution'), 'déjà rendue');
        self::assertSame('disponible', $this->dispo($velo));
    }

    public function testEmprunteurCreeSurPlaceEtObjetsRefuses(): void
    {
        $nav = $this->benevole();
        $velo = $this->objet($nav, 'Vélo pliant');
        $confie = $this->objet($nav, 'Vélo de Marc', 'confie');
        $this->pdo->exec("UPDATE stock_familles SET pretable = 0 WHERE code = 'accessoire'");
        $casque = $this->objet($nav, 'Casque', 'don', 'accessoire', 'casque');

        $refus = $nav->post('/prets', ['objets' => [$confie, $casque, 'XYZ-1', $velo], 'emprunteur' => '', 'date_debut' => date('Y-m-d'), 'date_retour_prevue' => date('Y-m-d')], true, '/prets/nouveau');
        self::assertSame(422, $refus->statut());
        $texte = self::texte($refus->corps());
        foreach ([$confie.' : objet confié par son propriétaire, non prêtable.', $casque.' : cette famille d\'objets ne se prête pas.', 'XYZ-1 : aucun objet ne porte ce code.', 'Choisissez l\'emprunteur'] as $attendu) {
            self::assertStringContainsString($attendu, $texte);
        }
        self::assertStringContainsString('value="'.$velo.'"', $refus->corps(), 'saisie conservée');

        // Nouvelle personne : la case d'information est exigée ; rien n'est créé sans elle.
        $sansCase = ['emprunteur' => 'nouveau', 'tiers_nom' => 'Garnier', 'tiers_prenom' => 'Sophie', 'tiers_telephone' => '06 00 00 00 00'];
        $this->preter($nav, [$velo], $sansCase, 422);
        self::assertSame(0, $this->nombre("SELECT COUNT(*) FROM tiers WHERE nom = 'Garnier'"));
        self::assertSame(0, $this->nombre('SELECT COUNT(*) FROM stock_prets'));
        $pret = $this->preter($nav, [$velo], $sansCase + ['tiers_informee' => '1']);
        $tiers = $this->ligne("SELECT id, consentement_le, cree_par FROM tiers WHERE nom = 'Garnier'");
        self::assertNotNull($tiers['consentement_le']);
        self::assertSame((int) $tiers['id'], $this->nombre('SELECT tiers_id FROM stock_prets WHERE id = ?', [$pret]));

        // Doublon : signalé, à confirmer.
        $autre = $this->objet($nav, 'Vélo bis');
        $this->preter($nav, [$autre], $sansCase + ['tiers_informee' => '1'], 422);
        self::assertSame(1, $this->nombre("SELECT COUNT(*) FROM tiers WHERE nom = 'Garnier'"));
    }

    public function testRetardsTableauDeBordEtDroits(): void
    {
        $nav = $this->benevole();
        $velo = $this->objet($nav, 'Vélo en retard');
        $pret = $this->preter($nav, [$velo]);
        $this->pdo->prepare('UPDATE stock_prets SET date_debut = ?, date_retour_prevue = ? WHERE id = ?')->execute([
            (new \DateTimeImmutable('-20 days'))->format('Y-m-d'), (new \DateTimeImmutable('-3 days'))->format('Y-m-d'), $pret,
        ]);

        self::assertStringContainsString('P-'.$pret, self::texte($nav->get('/prets?filtre=en_retard')->corps()));
        self::assertStringContainsString('ce prêt est en retard', self::texte($nav->get('/prets/'.$pret)->corps()));
        $tableau = self::texte($nav->get('/espaces/stock')->corps());
        self::assertStringContainsString('1 en retard', $tableau);
        self::assertStringContainsString('P-'.$pret.' Marc Lemoine', $tableau);
        self::assertStringContainsString('En retard Prêt P-'.$pret.' · Marc Lemoine', self::texte($nav->get('/')->corps()), 'À faire de l\'accueil');
        self::assertStringContainsString('En retard', self::texte($nav->get('/objets/'.$velo)->corps()));
        self::assertStringContainsString('href="/prets"', $nav->get('/espaces/stock')->corps(), 'entrée de menu');

        // Lecteur : ni prêts, ni emprunteur, ni widget ; il voit seulement que l'objet est prêté.
        $this->creerCompte('lucie', Role::Lecteur);
        $lecteur = $this->navigateur(ip: '192.0.2.121');
        $lecteur->connecter('lucie', self::MOT_DE_PASSE);
        self::assertSame(403, $lecteur->get('/prets')->statut());
        self::assertSame(403, $lecteur->get('/prets/'.$pret)->statut());
        self::assertSame(403, $lecteur->get('/prets/nouveau')->statut());
        self::assertSame(403, $lecteur->post('/prets/'.$pret.'/prolonger', ['date_retour_prevue' => '2030-01-01'], true, '/')->statut());
        $fiche = $lecteur->get('/objets/'.$velo)->corps();
        self::assertStringContainsString('Prêté', self::texte($fiche));
        self::assertStringNotContainsString('Lemoine', $fiche);
        self::assertStringNotContainsString('href="/prets/', $fiche);
        foreach (['/', '/espaces/stock', '/menu'] as $page) {
            $accueil = $lecteur->get($page)->corps();
            self::assertStringNotContainsString('Lemoine', $accueil, $page);
            self::assertStringNotContainsString('href="/prets"', $accueil, $page);
        }
    }
}
