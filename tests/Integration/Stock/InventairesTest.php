<?php

declare(strict_types=1);

namespace PortailAsso\Tests\Integration\Stock;

use PortailAsso\Core\Domain\Securite\Role;
use PortailAsso\Tests\Support\Navigateur;

/**
 * ACCEPTANCE_TESTS phase 17 — inventaire d'un lieu : objets attendus (hors
 * prêtés), pointage par code ou adresse scannée, objets d'un autre lieu, comptage
 * des pièces ; clôture par un gestionnaire avec décision par écart (perdu,
 * déplacé, rangé ici, laissé) et ajustement des pièces ; un seul inventaire en
 * cours par lieu ; annulation.
 */
final class InventairesTest extends StockInstalle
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
        $this->pdo->exec("INSERT INTO tiers (type, nom, prenom, consentement_le) VALUES ('personne', 'Durand', 'Marc', UTC_TIMESTAMP())");
        $this->marc = (int) $this->pdo->lastInsertId();
    }

    private function benevole(): Navigateur
    {
        if (0 === $this->nombre("SELECT COUNT(*) FROM utilisateurs WHERE identifiant = 'bernard'")) {
            $this->creerCompte('bernard', Role::Benevole);
        }
        $nav = $this->navigateur(ip: '192.0.2.181');
        $nav->connecter('bernard', self::MOT_DE_PASSE);
        $nav->get('/inventaires');

        return $nav;
    }

    /** @param array<string, string> $autres */
    private function objet(Navigateur $nav, string $designation, int $lieu, array $autres = []): string
    {
        $nav->get('/objets/nouveau?famille=velo');
        $reponse = $nav->post('/objets', $autres + [
            'famille' => 'velo',
            'categorie' => (string) $this->nombre("SELECT id FROM stock_categories WHERE code = 'ville'"),
            'designation' => $designation,
            'etat' => (string) $this->valeurId('stock.etat', 'bon'),
            'destination' => (string) $this->valeurId('stock.destination', 'pret'),
            'lieu' => (string) $lieu,
            'date_entree' => '2026-11-01',
            'mode_entree' => (string) $this->valeurId('stock.mode_entree', 'don'),
        ], true, '/objets/nouveau?famille=velo');
        self::assertSame(303, $reponse->statut(), self::texte($reponse->corps()));

        return substr((string) $reponse->entete('Location'), \strlen('/objets/'));
    }

    private function ouvrir(Navigateur $nav, int $lieu, int $attendu = 303): int
    {
        $nav->get('/inventaires');
        $reponse = $nav->post('/inventaires', ['lieu' => (string) $lieu], true, '/inventaires');
        self::assertSame($attendu, $reponse->statut(), self::texte($reponse->corps()));

        return 303 === $attendu ? (int) substr((string) $reponse->entete('Location'), \strlen('/inventaires/')) : 0;
    }

    private function pointer(Navigateur $nav, int $inventaire, string $code): string
    {
        $nav->get('/inventaires/'.$inventaire);
        $nav->post('/inventaires/'.$inventaire.'/pointer', ['code' => $code], true, '/inventaires/'.$inventaire);

        return self::texte($nav->get('/inventaires/'.$inventaire)->corps());
    }

    private function lieuDe(string $code): int
    {
        return $this->nombre('SELECT lieu_id FROM stock_objets WHERE code = ?', [$code]);
    }

    public function testInventaireCompletAvecEcarts(): void
    {
        $gestion = $this->gestionnaire('/objets');
        $a = $this->objet($gestion, 'Vélo A', $this->atelier);
        $b = $this->objet($gestion, 'Vélo B', $this->atelier);
        $perdu = $this->objet($gestion, 'Vélo C', $this->atelier);
        $deCave = $this->objet($gestion, 'Vélo D', $this->cave);
        $prete = $this->objet($gestion, 'Vélo prêté', $this->atelier);
        $confie = $this->objet($gestion, 'Vélo de Marc', $this->atelier, ['mode_entree' => (string) $this->valeurId('stock.mode_entree', 'confie'), 'proprietaire' => (string) $this->marc]);
        $jour = new \DateTimeImmutable('today');
        $gestion->get('/prets/nouveau');
        $gestion->post('/prets', ['objets' => [$prete], 'emprunteur' => (string) $this->marc, 'date_debut' => $jour->format('Y-m-d'), 'date_retour_prevue' => $jour->modify('+7 days')->format('Y-m-d')], true, '/prets/nouveau');
        $gestion->get('/articles/nouveau');
        $article = substr((string) $gestion->post('/articles', ['designation' => 'Chambre à air 26"', 'categorie' => (string) $this->valeurId('stock.categorie_article', 'chambres_a_air'),
            'unite' => (string) $this->valeurId('stock.unite', 'piece'), 'etat' => 'neuf', 'quantite_initiale' => '5', 'lieu_initial' => (string) $this->atelier], true, '/articles/nouveau')->entete('Location'), \strlen('/articles/'));
        $articleId = $this->nombre('SELECT id FROM stock_articles WHERE code = ?', [$article]);

        // Ouverture par un bénévole : objets attendus figés, hors objet prêté.
        $benevole = $this->benevole();
        $inventaire = $this->ouvrir($benevole, $this->atelier);
        self::assertSame(4, $this->nombre('SELECT COUNT(*) FROM stock_inventaires_objets WHERE inventaire_id = ? AND attendu = 1', [$inventaire]));
        self::assertSame(0, $this->nombre('SELECT COUNT(*) FROM stock_inventaires_objets io JOIN stock_objets o ON o.id = io.objet_id WHERE io.inventaire_id = ? AND o.code = ?', [$inventaire, $prete]));
        self::assertSame('5.00', (string) $this->ligne('SELECT quantite_attendue FROM stock_inventaires_articles WHERE inventaire_id = ?', [$inventaire])['quantite_attendue']);
        self::assertSame(0, $this->ouvrir($benevole, $this->atelier, 422), 'un seul inventaire en cours par lieu');
        self::assertStringContainsString('data-scan', $benevole->get('/inventaires/'.$inventaire)->corps());

        // Pointage : code, adresse scannée, objet d'un autre lieu, doublon, inconnu, pièce.
        self::assertStringContainsString($a.' pointé', $this->pointer($benevole, $inventaire, strtolower($a)));
        self::assertStringContainsString($b.' pointé', $this->pointer($benevole, $inventaire, 'https://portail.exemple/objets/'.$b));
        self::assertStringContainsString('enregistré à « Cave »', $this->pointer($benevole, $inventaire, $deCave));
        self::assertStringContainsString('déjà pointé', $this->pointer($benevole, $inventaire, $a));
        self::assertStringContainsString('Aucun objet ne porte le code VELO-999999', $this->pointer($benevole, $inventaire, 'VELO-999999'));
        self::assertStringContainsString('est une pièce', $this->pointer($benevole, $inventaire, $article));
        $page = self::texte($benevole->get('/inventaires/'.$inventaire)->corps());
        self::assertStringContainsString('2 / 4 objet(s) pointé(s)', $page);
        self::assertStringContainsString('À trouver (2)', $page);
        $bId = $this->nombre('SELECT id FROM stock_objets WHERE code = ?', [$b]);
        $benevole->post('/inventaires/'.$inventaire.'/objets/'.$bId.'/depointer', [], true, '/inventaires/'.$inventaire);
        self::assertStringContainsString('1 / 4 objet(s) pointé(s)', self::texte($benevole->get('/inventaires/'.$inventaire)->corps()));
        $this->pointer($benevole, $inventaire, $b);

        // Comptage des pièces.
        self::assertSame(422, $benevole->post('/inventaires/'.$inventaire.'/compter', ['quantites' => [$articleId => 'trois']], true, '/inventaires/'.$inventaire)->statut());
        self::assertSame(303, $benevole->post('/inventaires/'.$inventaire.'/compter', ['quantites' => [$articleId => '3']], true, '/inventaires/'.$inventaire)->statut());
        self::assertSame('3.00', (string) $this->ligne('SELECT quantite_comptee FROM stock_inventaires_articles WHERE inventaire_id = ?', [$inventaire])['quantite_comptee']);

        // Clôture : réservée au gestionnaire, décision par écart.
        self::assertSame(403, $benevole->get('/inventaires/'.$inventaire.'/cloture')->statut());
        $recap = self::texte($gestion->get('/inventaires/'.$inventaire.'/cloture')->corps());
        self::assertStringContainsString('Objets non trouvés (2)', $recap);
        self::assertStringContainsString('Chambre à air 26" : 5 → 3', $recap);
        $c = $this->nombre('SELECT id FROM stock_objets WHERE code = ?', [$perdu]);
        $f = $this->nombre('SELECT id FROM stock_objets WHERE code = ?', [$confie]);
        $d = $this->nombre('SELECT id FROM stock_objets WHERE code = ?', [$deCave]);
        $version = fn (): string => (string) $this->nombre('SELECT version FROM stock_inventaires WHERE id = ?', [$inventaire]);
        $refus = $gestion->post('/inventaires/'.$inventaire.'/cloturer', ['version' => $version(), 'decisions' => [$c => 'perdu', $f => 'perdu', $d => 'ramene']], true, '/inventaires/'.$inventaire.'/cloture');
        self::assertSame(422, $refus->statut(), 'un objet confié ne passe pas en perdu');
        $refus = $gestion->post('/inventaires/'.$inventaire.'/cloturer', ['version' => $version(), 'decisions' => [$c => 'perdu', $f => 'deplace', $d => 'ramene']], true, '/inventaires/'.$inventaire.'/cloture');
        self::assertSame(422, $refus->statut(), 'déplacement sans lieu');
        $reponse = $gestion->post('/inventaires/'.$inventaire.'/cloturer', ['version' => $version(), 'decisions' => [$c => 'perdu', $f => 'laisse', $d => 'ramene']], true, '/inventaires/'.$inventaire.'/cloture');
        self::assertSame(303, $reponse->statut(), self::texte($reponse->corps()));
        self::assertStringContainsString('1 perdu(s), 0 déplacé(s), 1 rangé(s) ici, 1 ajustement(s)', self::texte($gestion->get('/inventaires/'.$inventaire)->corps()));

        self::assertSame('sorti', $this->ligne('SELECT disponibilite_cache FROM stock_objets WHERE id = ?', [$c])['disponibilite_cache']);
        self::assertSame(['perdu_vole', 'Inventaire INV-000001'], array_values($this->ligne('SELECT v.code, m.commentaire FROM stock_mouvements_objets m JOIN listes_valeurs v ON v.id = m.type_sortie_id WHERE m.objet_id = ?', [$c])));
        self::assertSame($this->atelier, $this->lieuDe($deCave), 'objet trouvé ici rangé ici');
        self::assertSame($this->atelier, $this->lieuDe($confie));
        self::assertSame('3.00', (string) $this->ligne('SELECT quantite FROM stock_articles_quantites WHERE article_id = ? AND lieu_id = ?', [$articleId, $this->atelier])['quantite']);
        self::assertSame('Inventaire INV-000001', $this->ligne("SELECT motif FROM stock_mouvements_articles WHERE article_id = ? AND type = 'ajustement'", [$articleId])['motif']);
        self::assertSame(['clos', null], array_values($this->ligne('SELECT statut, lieu_en_cours_id FROM stock_inventaires WHERE id = ?', [$inventaire])));
        self::assertSame(1, $this->nombre("SELECT COUNT(*) FROM journal WHERE entite_type = 'stock.inventaire' AND type_evenement = 'cloture' AND entite_id = ?", [$inventaire]));
        self::assertStringContainsString('Cet inventaire est terminé', self::texte($this->suivre($benevole, '/inventaires/'.$inventaire.'/pointer', ['code' => $a], '/inventaires/'.$inventaire)));

        // Nouvel inventaire : un manquant déplacé ; puis un inventaire annulé.
        $deuxieme = $this->ouvrir($benevole, $this->atelier);
        foreach ([$b, $deCave] as $code) {
            $this->pointer($benevole, $deuxieme, $code);
        }
        $aId = $this->nombre('SELECT id FROM stock_objets WHERE code = ?', [$a]);
        $reponse = $gestion->post('/inventaires/'.$deuxieme.'/cloturer', ['version' => (string) $this->nombre('SELECT version FROM stock_inventaires WHERE id = ?', [$deuxieme]),
            'decisions' => [$aId => 'deplace', $f => 'laisse'], 'destinations' => [$aId => (string) $this->cave]], true, '/inventaires/'.$deuxieme.'/cloture');
        self::assertSame(303, $reponse->statut(), self::texte($reponse->corps()));
        self::assertSame($this->cave, $this->lieuDe($a));
        $troisieme = $this->ouvrir($benevole, $this->cave);
        $gestion->get('/inventaires/'.$troisieme);
        $gestion->post('/inventaires/'.$troisieme.'/annuler', ['version' => '1'], true, '/inventaires/'.$troisieme);
        self::assertSame('annule', $this->ligne('SELECT statut FROM stock_inventaires WHERE id = ?', [$troisieme])['statut']);
        self::assertSame($this->cave, $this->lieuDe($a), 'annuler ne change rien');

        $this->creerCompte('lea', Role::Lecteur);
        $lecteur = $this->navigateur(ip: '192.0.2.182');
        $lecteur->connecter('lea', self::MOT_DE_PASSE);
        self::assertSame(403, $lecteur->get('/inventaires')->statut());
    }

    /** @param array<string, mixed> $donnees */
    private function suivre(Navigateur $nav, string $uri, array $donnees, string $page): string
    {
        $nav->get($page);
        $reponse = $nav->post($uri, $donnees, true, $page);

        return $nav->get((string) $reponse->entete('Location'))->corps();
    }
}
