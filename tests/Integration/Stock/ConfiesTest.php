<?php

declare(strict_types=1);

namespace PortailAsso\Tests\Integration\Stock;

use PortailAsso\Core\Domain\Securite\Role;
use PortailAsso\Tests\Support\Navigateur;

/**
 * ACCEPTANCE_TESTS 9.x — objets confiés : dépôt avec propriétaire obligatoire,
 * avancement manuel, restitution, nouveau dépôt, don proposé puis accepté ou
 * refusé, droits, journal sans donnée personnelle.
 */
final class ConfiesTest extends StockInstalle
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
        $nav = $this->navigateur(ip: '192.0.2.110');
        $nav->connecter('bernard', self::MOT_DE_PASSE);
        $nav->get('/objets/nouveau?famille=velo');

        return $nav;
    }

    /**
     * @param array<string, string> $remplacements
     *
     * @return array<string, string>
     */
    private function saisie(array $remplacements = []): array
    {
        return $remplacements + [
            'famille' => 'velo',
            'categorie' => (string) $this->nombre("SELECT c.id FROM stock_categories c JOIN stock_familles f ON f.id = c.famille_id WHERE f.code = 'velo' AND c.code = 'cargo'"),
            'designation' => 'Biporteur de Marc',
            'etat' => (string) $this->valeurId('stock.etat', 'a_reparer'),
            'destination' => (string) $this->valeurId('stock.destination', 'indeterminee'),
            'lieu' => (string) $this->atelier,
            'date_entree' => '2026-11-20',
            'mode_entree' => (string) $this->valeurId('stock.mode_entree', 'confie'),
            'proprietaire' => (string) $this->marc,
        ];
    }

    private function deposer(Navigateur $nav): string
    {
        $reponse = $nav->post('/objets', $this->saisie(), true, '/objets/nouveau?famille=velo');
        self::assertSame(303, $reponse->statut(), self::texte($reponse->corps()));

        return substr((string) $reponse->entete('Location'), \strlen('/objets/'));
    }

    /** @param array<string, string> $donnees */
    private function action(Navigateur $nav, string $code, string $chemin, array $donnees = []): int
    {
        $version = (string) $this->nombre('SELECT version FROM stock_objets WHERE code = ?', [$code]);
        $nav->get('/objets/'.$code);

        return $nav->post('/objets/'.$code.'/'.$chemin, $donnees + ['version' => $version], true, '/objets/'.$code)->statut();
    }

    /** @return array<string, mixed> */
    private function objet(string $code): array
    {
        return $this->ligne('SELECT * FROM stock_objets WHERE code = ?', [$code]);
    }

    public function testDepotAvecProprietaireObligatoire(): void
    {
        $nav = $this->benevole();
        $refus = $nav->post('/objets', $this->saisie(['proprietaire' => '']), true, '/objets/nouveau?famille=velo');
        self::assertSame(422, $refus->statut());
        self::assertStringContainsString('Choisissez le propriétaire', self::texte($refus->corps()));
        self::assertSame(0, $this->nombre('SELECT COUNT(*) FROM stock_objets'));

        $code = $this->deposer($nav);
        $objet = $this->objet($code);
        self::assertSame(['confie', $this->marc, 'depose', 'confie_depose'], [$objet['detention'], (int) $objet['proprietaire_id'], $objet['confie_etape'], $objet['disponibilite_cache']]);
        $mouvement = $this->ligne('SELECT type, tiers_id, lieu_apres_id FROM stock_mouvements_objets WHERE objet_id = ?', [(int) $objet['id']]);
        self::assertSame(['depot_confie', $this->marc, $this->atelier], [$mouvement['type'], (int) $mouvement['tiers_id'], (int) $mouvement['lieu_apres_id']]);
        $journal = $this->ligne("SELECT contexte FROM journal WHERE entite_type = 'stock.objet' AND type_evenement = 'creation'");
        self::assertSame('T-'.$this->marc, json_decode((string) $journal['contexte'], true)['proprietaire']);

        // Un objet de l'association ignore le propriétaire saisi.
        $reponse = $nav->post('/objets', $this->saisie(['mode_entree' => (string) $this->valeurId('stock.mode_entree', 'don'), 'designation' => 'Vélo donné']), true, '/objets/nouveau?famille=velo');
        self::assertSame(303, $reponse->statut());
        self::assertSame(['association', null, null], array_values(array_intersect_key($this->ligne("SELECT detention, proprietaire_id, confie_etape FROM stock_objets WHERE designation = 'Vélo donné'"), array_flip(['detention', 'proprietaire_id', 'confie_etape']))));

        // Fiche : propriétaire mis en avant, actions du cycle, sur la fiche du tiers.
        $fiche = $nav->get('/objets/'.$code)->corps();
        self::assertStringContainsString('Confié par', $fiche);
        self::assertStringContainsString('href="/tiers/'.$this->marc.'"', $fiche);
        self::assertStringContainsString('action="/objets/'.$code.'/confie/commencer"', $fiche);
        self::assertStringContainsString('action="/objets/'.$code.'/don/proposer"', $fiche);
        self::assertStringNotContainsString('action="/objets/'.$code.'/don/accepter"', $fiche, 'le bénévole propose, il n\'accepte pas');
        self::assertStringContainsString('href="/objets/'.$code.'"', $nav->get('/tiers/'.$this->marc)->corps());

        // Correction : le mode « Confié » est figé, le propriétaire reste obligatoire.
        $edition = $nav->get('/objets/'.$code.'/modifier')->corps();
        self::assertSame(1, preg_match('#<select id="champ-mode_entree".*?</select>#s', $edition, $select));
        self::assertSame(1, substr_count($select[0], '<option value="'.$this->valeurId('stock.mode_entree', 'confie').'"'));
        self::assertStringNotContainsString('<option value="'.$this->valeurId('stock.mode_entree', 'don').'"', $select[0]);
        $nav->post('/objets/'.$code, $this->saisie(['mode_entree' => (string) $this->valeurId('stock.mode_entree', 'don'), 'version' => '1']), true, '/objets/'.$code.'/modifier');
        self::assertSame('confie', $this->objet($code)['detention']);
        self::assertSame(422, $nav->post('/objets/'.$code, $this->saisie(['proprietaire' => '', 'version' => '1']), true, '/objets/'.$code.'/modifier')->statut());
    }

    public function testCycleRestitutionEtNouveauDepot(): void
    {
        $nav = $this->benevole();
        $code = $this->deposer($nav);

        self::assertSame(303, $this->action($nav, $code, 'confie/commencer'));
        self::assertSame(['en_cours', 'confie_en_cours'], [$this->objet($code)['confie_etape'], $this->objet($code)['disponibilite_cache']]);

        // Version périmée : 409, fiche réaffichée avec le message, rien ne change.
        $nav->get('/objets/'.$code);
        $conflit = $nav->post('/objets/'.$code.'/confie/terminer', ['version' => '1'], true, '/objets/'.$code);
        self::assertSame(409, $conflit->statut());
        self::assertStringContainsString('vos changements n\'ont pas été enregistrés', html_entity_decode($conflit->corps(), \ENT_QUOTES));
        self::assertSame('en_cours', $this->objet($code)['confie_etape']);
        // Action impossible à cette étape.
        self::assertSame(409, $this->action($nav, $code, 'confie/nouveau-depot', ['lieu' => (string) $this->atelier]));

        self::assertSame(303, $this->action($nav, $code, 'confie/terminer'));
        self::assertSame('confie_a_recuperer', $this->objet($code)['disponibilite_cache']);

        self::assertSame(303, $this->action($nav, $code, 'confie/rendre', ['commentaire' => 'Freins réglés']));
        $objet = $this->objet($code);
        self::assertSame(['rendu', 'sorti'], [$objet['confie_etape'], $objet['disponibilite_cache']]);
        $retour = $this->ligne("SELECT tiers_id, type_sortie_id, lieu_avant_id, commentaire FROM stock_mouvements_objets WHERE type = 'retour_proprietaire'");
        self::assertSame([$this->marc, $this->valeurId('stock.type_sortie', 'rendu_proprietaire'), $this->atelier, 'Freins réglés'], [(int) $retour['tiers_id'], (int) $retour['type_sortie_id'], (int) $retour['lieu_avant_id'], $retour['commentaire']]);

        // Rendu : plus de déplacement ; nouveau dépôt sur la même fiche, lieu exigé.
        $fiche = $nav->get('/objets/'.$code)->corps();
        self::assertStringNotContainsString('href="/objets/'.$code.'/deplacer"', $fiche);
        self::assertStringNotContainsString('/don/proposer', $fiche, 'plus de don une fois rendu');
        $nav->get('/objets/'.$code.'/deplacer');
        self::assertSame(422, $nav->post('/objets/'.$code.'/deplacer', ['lieu' => '999', 'version' => (string) $objet['version']], true, '/objets/'.$code.'/deplacer')->statut());
        self::assertSame(422, $this->action($nav, $code, 'confie/nouveau-depot', ['lieu' => '']));
        self::assertSame(303, $this->action($nav, $code, 'confie/nouveau-depot', ['lieu' => (string) $this->atelier]));
        self::assertSame(['depose', 'confie_depose'], [$this->objet($code)['confie_etape'], $this->objet($code)['disponibilite_cache']]);
        self::assertSame(2, $this->nombre("SELECT COUNT(*) FROM stock_mouvements_objets WHERE type = 'depot_confie' AND tiers_id = ?", [$this->marc]));

        $journal = $this->pdo->query("SELECT CONCAT_WS('|', type_evenement, ancienne_valeur, nouvelle_valeur, contexte) FROM journal WHERE entite_type = 'stock.objet' ORDER BY id")->fetchAll(\PDO::FETCH_COLUMN);
        self::assertStringStartsWith('changement_etape|Déposé|En cours', (string) $journal[1]);
        self::assertStringStartsWith('restitution|À récupérer|Rendu', (string) $journal[3]);
        self::assertStringStartsWith('depot_confie|Rendu|Déposé', (string) $journal[4]);
        self::assertStringNotContainsString('Lemoine', implode("\n", $journal));
        self::assertStringContainsString('Rendu au propriétaire', self::texte($nav->get('/objets/'.$code.'/historique')->corps()));
    }

    public function testDonProposeParLeBenevolePuisDecideParLeGestionnaire(): void
    {
        $nav = $this->benevole();
        $code = $this->deposer($nav);
        $modeConfie = $this->valeurId('stock.mode_entree', 'confie');

        self::assertSame(403, $this->action($nav, $code, 'don/accepter'));
        self::assertSame(303, $this->action($nav, $code, 'don/proposer'));
        self::assertNotNull($this->objet($code)['don_propose_le']);
        self::assertSame($this->idDe('bernard'), (int) $this->objet($code)['don_propose_par']);
        self::assertSame(409, $this->action($nav, $code, 'don/proposer'), 'déjà proposé');
        self::assertStringContainsString('Don proposé le', self::texte($nav->get('/objets/'.$code)->corps()));

        $gestion = $this->gestionnaire('/objets/'.$code);
        $fiche = $gestion->get('/objets/'.$code)->corps();
        self::assertStringContainsString('action="/objets/'.$code.'/don/accepter"', $fiche);
        self::assertStringContainsString('Bernard', $fiche, 'qui a proposé');
        self::assertSame(303, $this->action($gestion, $code, 'don/refuser'));
        self::assertNull($this->objet($code)['don_propose_le']);
        self::assertSame('confie', $this->objet($code)['detention']);

        self::assertSame(303, $this->action($nav, $code, 'don/proposer'));
        self::assertSame(303, $this->action($nav, $code, 'confie/commencer'), 'la proposition n\'empêche pas d\'avancer');
        self::assertSame(303, $this->action($gestion, $code, 'don/accepter', ['commentaire' => 'Marc préfère le donner']));
        $objet = $this->objet($code);
        self::assertSame(['association', null, null, null, $this->marc, $this->valeurId('stock.mode_entree', 'don'), (new \DateTimeImmutable('today'))->format('Y-m-d'), 'disponible'],
            [$objet['detention'], $objet['proprietaire_id'], $objet['confie_etape'], $objet['don_propose_le'], (int) $objet['provenance_id'], (int) $objet['mode_entree_id'], $objet['date_entree'], $objet['disponibilite_cache']]);
        self::assertNotSame($modeConfie, (int) $objet['mode_entree_id']);
        $don = $this->ligne("SELECT ancienne_valeur, nouvelle_valeur, contexte FROM journal WHERE type_evenement = 'don_accepte'");
        self::assertSame(['Confié', 'Propriété de l\'association'], [$don['ancienne_valeur'], $don['nouvelle_valeur']]);
        self::assertTrue(json_decode((string) $don['contexte'], true)['propose']);
        self::assertSame(3, $this->nombre("SELECT COUNT(*) FROM journal WHERE type_evenement IN ('don_propose', 'don_refuse') AND entite_code = ?", [$code]));
        self::assertSame(409, $this->action($gestion, $code, 'don/accepter'), 'plus confié');
        self::assertStringNotContainsString('id="confie"', $gestion->get('/objets/'.$code)->corps());
    }

    public function testDroitsEtProprietaireAnonymise(): void
    {
        $nav = $this->benevole();
        $code = $this->deposer($nav);
        $this->creerCompte('lucie', Role::Lecteur);
        $lecteur = $this->navigateur(ip: '192.0.2.111');
        $lecteur->connecter('lucie', self::MOT_DE_PASSE);
        foreach (['confie/commencer', 'confie/rendre', 'don/proposer', 'don/accepter'] as $chemin) {
            self::assertSame(403, $this->action($lecteur, $code, $chemin), $chemin);
        }
        $fiche = $lecteur->get('/objets/'.$code)->corps();
        self::assertStringContainsString('id="confie"', $fiche, 'le lecteur voit le panneau');
        self::assertStringNotContainsString('/confie/commencer', $fiche);

        // Un tiers anonymisé n'est plus proposé comme propriétaire d'un nouveau dépôt.
        $this->pdo->exec("INSERT INTO tiers (type, nom, anonymise_le) VALUES ('personne', 'Tiers anonymisé', UTC_TIMESTAMP())");
        $anonyme = (int) $this->pdo->lastInsertId();
        self::assertSame(422, $nav->post('/objets', $this->saisie(['proprietaire' => (string) $anonyme]), true, '/objets/nouveau?famille=velo')->statut());
        self::assertSame(404, $nav->post('/objets/'.$code.'/confie/inconnue', ['version' => '1'], true, '/objets/'.$code)->statut());
    }
}
