<?php

declare(strict_types=1);

namespace PortailAsso\Tests\Integration\Stock;

use PortailAsso\Core\Domain\Securite\Role;
use PortailAsso\Tests\Support\Navigateur;

/** ACCEPTANCE_TESTS 6.1 à 6.6, 6.9, 6.10, 6.13 — objets : création, fiche, édition, déplacement, recherche. */
final class ObjetsTest extends StockInstalle
{
    private int $atelier;

    private int $garage;

    protected function setUp(): void
    {
        parent::setUp();
        $insertion = $this->pdo->prepare('INSERT INTO stock_lieux (nom, type_id) VALUES (?, ?)');
        $insertion->execute(['Atelier', $this->valeurId('stock.type_lieu', 'atelier')]);
        $this->atelier = (int) $this->pdo->lastInsertId();
        $insertion->execute(['Garage de Marc', $this->valeurId('stock.type_lieu', 'chez_benevole')]);
        $this->garage = (int) $this->pdo->lastInsertId();
    }

    /**
     * @param array<string, int|string> $remplacements
     *
     * @return array<string, string>
     */
    private function saisie(array $remplacements = [], string $categorie = 'cargo', string $famille = 'velo'): array
    {
        $idCategorie = $this->nombre('SELECT c.id FROM stock_categories c JOIN stock_familles f ON f.id = c.famille_id WHERE f.code = ? AND c.code = ?', [$famille, $categorie]);

        return array_map('strval', $remplacements + [
            'famille' => $famille,
            'categorie' => $idCategorie,
            'designation' => 'Biporteur Bullitt vert',
            'marque' => 'Larry vs Harry',
            'modele' => 'Bullitt',
            'couleur' => 'vert',
            'numero_serie' => 'BLT-4521',
            'numero_marquage' => 'FC-1234-ABCD',
            'taille' => '',
            'etat' => $this->valeurId('stock.etat', 'a_reparer'),
            'destination' => $this->valeurId('stock.destination', 'pret'),
            'lieu' => $this->atelier,
            'date_entree' => '2026-11-02',
            'mode_entree' => $this->valeurId('stock.mode_entree', 'don'),
            'prix_vente_envisage' => '',
            'commentaire' => 'Freins à revoir, éclairage cassé.',
        ]);
    }

    private function benevole(): Navigateur
    {
        if (0 === $this->nombre("SELECT COUNT(*) FROM utilisateurs WHERE identifiant = 'bernard'")) {
            $this->creerCompte('bernard', Role::Benevole);
        }
        $nav = $this->navigateur(ip: '192.0.2.80');
        $nav->connecter('bernard', self::MOT_DE_PASSE);
        $nav->get('/objets/nouveau?famille=velo');

        return $nav;
    }

    /** @param array<string, int|string> $remplacements */
    private function creer(Navigateur $nav, array $remplacements = [], string $categorie = 'cargo', string $famille = 'velo'): string
    {
        $reponse = $nav->post('/objets', $this->saisie($remplacements, $categorie, $famille), true, '/objets/nouveau?famille='.$famille);
        self::assertSame(303, $reponse->statut(), $reponse->corps());

        return substr((string) $reponse->entete('Location'), \strlen('/objets/'));
    }

    public function testCreationEcritObjetMouvementEtJournal(): void
    {
        $nav = $this->benevole();
        $choix = $nav->get('/objets/nouveau');
        self::assertStringContainsString('href="/objets/nouveau?famille=velo"', $choix->corps());
        $formulaire = $nav->get('/objets/nouveau?famille=velo');
        self::assertStringContainsString('value="'.(new \DateTimeImmutable('today'))->format('Y-m-d').'"', $formulaire->corps(), 'date d\'entrée par défaut : aujourd\'hui');
        self::assertStringContainsString('>Confié par son propriétaire<', $formulaire->corps(), 'mode « Confié » proposé à la création (phase 9)');
        self::assertStringContainsString('name="proprietaire"', $formulaire->corps());

        self::assertSame('VELO-000001', $this->creer($nav));
        $objet = $this->ligne("SELECT * FROM stock_objets WHERE code = 'VELO-000001'");
        self::assertSame(['Biporteur Bullitt vert', 'association', 'disponible', '2026-11-02', 1], [$objet['designation'], $objet['detention'], $objet['disponibilite_cache'], $objet['date_entree'], (int) $objet['version']]);
        self::assertSame($this->idDe('bernard'), (int) $objet['cree_par']);
        self::assertSame(2, $this->nombre("SELECT prochain_numero FROM stock_familles WHERE code = 'velo'"));
        $mouvement = $this->ligne('SELECT type, lieu_avant_id, lieu_apres_id FROM stock_mouvements_objets WHERE objet_id = ?', [(int) $objet['id']]);
        self::assertSame(['entree', null, $this->atelier], [$mouvement['type'], $mouvement['lieu_avant_id'], (int) $mouvement['lieu_apres_id']]);
        $journal = $this->ligne("SELECT type_evenement, entite_code, nouvelle_valeur, contexte FROM journal WHERE entite_type = 'stock.objet'");
        self::assertSame(['creation', 'VELO-000001', 'Biporteur Bullitt vert'], [$journal['type_evenement'], $journal['entite_code'], $journal['nouvelle_valeur']]);
        self::assertSame(['lieu' => 'Atelier', 'mode_entree' => 'Don'], json_decode((string) $journal['contexte'], true));
        self::assertSame('ACC-000001', $this->creer($nav, ['designation' => 'Casque enfant'], 'casque', 'accessoire'));
    }

    public function testCreationRefuseeNEcritRien(): void
    {
        $nav = $this->benevole();
        $accessoire = $this->nombre("SELECT c.id FROM stock_categories c JOIN stock_familles f ON f.id = c.famille_id WHERE f.code = 'accessoire' AND c.code = 'casque'");
        $refus = $nav->post('/objets', $this->saisie([
            'categorie' => $accessoire,
            'date_entree' => (new \DateTimeImmutable('tomorrow'))->format('Y-m-d'),
            'mode_entree' => $this->valeurId('stock.mode_entree', 'confie'),
            'designation' => 'Vélo signalé',
        ]), true, '/objets/nouveau?famille=velo');
        self::assertSame(422, $refus->statut());
        $texte = self::texte($refus->corps());
        self::assertStringContainsString('Choisissez une catégorie de cette famille.', $texte);
        self::assertStringContainsString('La date d\'entrée ne peut pas être dans le futur.', $texte);
        self::assertStringContainsString('Choisissez le propriétaire : un objet confié en a forcément un.', $texte);
        self::assertStringContainsString('value="Vélo signalé"', html_entity_decode($refus->corps()), 'la saisie est conservée');
        self::assertSame(0, $this->nombre('SELECT COUNT(*) FROM stock_objets'));
        self::assertSame(1, $this->nombre("SELECT prochain_numero FROM stock_familles WHERE code = 'velo'"), 'aucun numéro consommé');
        self::assertSame(0, $this->nombre("SELECT COUNT(*) FROM journal WHERE entite_type = 'stock.objet'"));
    }

    public function testVingtCreationsSimultaneesDonnentVingtCodesConsecutifs(): void
    {
        $this->creerCompte('bernard', Role::Benevole);
        $saisie = json_encode($this->saisie(), JSON_THROW_ON_ERROR);
        $script = \dirname(__DIR__, 2).'/Support/creer_objet.php';
        $depart = (string) (microtime(true) + 2.0);
        $processus = [];
        for ($i = 0; $i < 20; ++$i) {
            $tuyaux = [];
            $processus[] = [proc_open([\PHP_BINARY, $script, $this->racine->chemin, (string) $this->idDe('bernard'), $saisie, $depart], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $tuyaux), $tuyaux];
        }
        $codes = [];
        foreach ($processus as [$p, $tuyaux]) {
            $codes[] = trim((string) stream_get_contents($tuyaux[1]));
            $erreur = (string) stream_get_contents($tuyaux[2]);
            self::assertSame(0, proc_close($p), $erreur);
        }
        sort($codes);
        self::assertSame(array_map(static fn (int $n): string => sprintf('VELO-%06d', $n), range(1, 20)), $codes);
        self::assertSame(20, $this->nombre("SELECT COUNT(*) FROM stock_mouvements_objets WHERE type = 'entree'"));
        self::assertSame(21, $this->nombre("SELECT prochain_numero FROM stock_familles WHERE code = 'velo'"));
    }

    public function testFicheEnConsultationPuisEditionAnnulationEtEnregistrement(): void
    {
        $nav = $this->benevole();
        $code = $this->creer($nav);

        $fiche = $nav->get('/objets/'.$code);
        self::assertSame(200, $fiche->statut());
        $principal = (string) preg_replace('#<header class="entete.*?</header>#s', '', $fiche->corps());
        self::assertDoesNotMatchRegularExpression('#<(input|select|textarea)(?![^>]*type="(hidden|file)")#', (string) preg_replace('#<form[^>]*/photos".*?</form>#s', '', $principal), 'mode consultation : aucun champ de saisie');
        self::assertStringContainsString('href="/objets/'.$code.'/modifier"', $fiche->corps());
        self::assertStringContainsString('Biporteur Bullitt vert', $fiche->corps());
        self::assertSame(301, $nav->get('/objets/'.strtolower($code))->statut(), 'adresse en minuscules : redirection');
        self::assertSame(404, $nav->get('/objets/VELO-999999')->statut());

        $this->creerCompte('lucie', Role::Lecteur);
        $lecteur = $this->navigateur(ip: '192.0.2.81');
        $lecteur->connecter('lucie', self::MOT_DE_PASSE);
        $vue = $lecteur->get('/objets/'.$code);
        self::assertSame(200, $vue->statut());
        self::assertStringNotContainsString('/modifier"', $vue->corps());
        self::assertStringNotContainsString('/deplacer"', $vue->corps());
        self::assertStringNotContainsString('name="photo"', $vue->corps());
        self::assertSame(403, $lecteur->get('/objets/'.$code.'/modifier')->statut());

        $edition = $nav->get('/objets/'.$code.'/modifier');
        self::assertStringContainsString('name="designation"', $edition->corps());
        self::assertStringContainsString('href="/objets/'.$code.'">', $edition->corps(), 'Annuler : simple lien vers la consultation');
        self::assertSame(0, $this->nombre("SELECT COUNT(*) FROM journal WHERE type_evenement = 'modification'"));

        $enregistre = $nav->post('/objets/'.$code, $this->saisie([
            'version' => '1', 'etat' => $this->valeurId('stock.etat', 'bon'), 'prix_vente_envisage' => '180', 'commentaire' => 'Freins refaits.',
        ]), true, '/objets/'.$code.'/modifier');
        self::assertSame(303, $enregistre->statut());
        self::assertSame('/objets/'.$code, $enregistre->entete('Location'));
        self::assertStringContainsString('Fiche enregistrée.', $nav->get('/objets/'.$code)->corps());
        $changements = $this->pdo->query("SELECT champ, ancienne_valeur, nouvelle_valeur FROM journal WHERE type_evenement = 'modification' ORDER BY id")->fetchAll(\PDO::FETCH_NUM);
        self::assertSame([['etat', 'À réparer', 'Bon'], ['prix_vente_envisage', null, '180.00'], ['commentaire', 'Freins à revoir, éclairage cassé.', 'Freins refaits.']], $changements);
        self::assertSame(2, $this->nombre('SELECT version FROM stock_objets WHERE code = ?', [$code]));
        self::assertStringContainsString('VELO-000001 Biporteur Bullitt vert', (string) $this->ligne('SELECT recherche_texte FROM stock_objets WHERE code = ?', [$code])['recherche_texte']);
    }

    public function testErreurDeValidationEtConflitDeVersion(): void
    {
        $nav = $this->benevole();
        $code = $this->creer($nav);
        $nav->get('/objets/'.$code.'/modifier');

        $erreur = $nav->post('/objets/'.$code, $this->saisie(['version' => '1', 'designation' => '', 'lieu' => '999']), true, '/objets/'.$code.'/modifier');
        self::assertSame(422, $erreur->statut());
        self::assertStringContainsString('aria-invalid="true"', $erreur->corps());
        self::assertStringContainsString('name="designation"', $erreur->corps(), 'reste en édition');
        self::assertSame(1, $this->nombre('SELECT version FROM stock_objets WHERE code = ?', [$code]));

        // Deux formulaires ouverts sur la même fiche (version 1) : le second perd.
        $autre = $this->navigateur(ip: '192.0.2.82');
        $autre->connecter('bernard', self::MOT_DE_PASSE);
        $autre->get('/objets/'.$code.'/modifier');
        self::assertSame(303, $nav->post('/objets/'.$code, $this->saisie(['version' => '1', 'couleur' => 'rouge']), true, '/objets/'.$code.'/modifier')->statut());
        $conflit = $autre->post('/objets/'.$code, $this->saisie(['version' => '1', 'couleur' => 'jaune']), true, '/objets/'.$code.'/modifier');
        self::assertSame(409, $conflit->statut());
        self::assertStringContainsString('href="/objets/'.$code.'/modifier"', $conflit->corps(), 'lien pour recharger');
        self::assertSame('rouge', $this->ligne('SELECT couleur FROM stock_objets WHERE code = ?', [$code])['couleur']);
    }

    public function testDeplacer(): void
    {
        $nav = $this->benevole();
        $code = $this->creer($nav);
        $formulaire = $nav->get('/objets/'.$code.'/deplacer');
        self::assertStringNotContainsString('<option value="'.$this->atelier.'"', $formulaire->corps(), 'le lieu actuel n\'est pas proposé');
        self::assertStringContainsString('<option value="'.$this->garage.'"', $formulaire->corps());

        self::assertSame(422, $nav->post('/objets/'.$code.'/deplacer', ['lieu' => (string) $this->atelier, 'version' => '1'], true, '/objets/'.$code.'/deplacer')->statut());
        $reponse = $nav->post('/objets/'.$code.'/deplacer', ['lieu' => (string) $this->garage, 'commentaire' => 'Pour réparer chez Marc', 'version' => '1'], true, '/objets/'.$code.'/deplacer');
        self::assertSame(303, $reponse->statut());
        self::assertSame($this->garage, $this->nombre('SELECT lieu_id FROM stock_objets WHERE code = ?', [$code]));
        $mouvement = $this->ligne("SELECT lieu_avant_id, lieu_apres_id, commentaire FROM stock_mouvements_objets WHERE type = 'changement_lieu'");
        self::assertSame([$this->atelier, $this->garage, 'Pour réparer chez Marc'], [(int) $mouvement['lieu_avant_id'], (int) $mouvement['lieu_apres_id'], $mouvement['commentaire']]);
        $journal = $this->ligne("SELECT champ, ancienne_valeur, nouvelle_valeur, commentaire FROM journal WHERE type_evenement = 'deplacement'");
        self::assertSame(['lieu', 'Atelier', 'Garage de Marc', 'Pour réparer chez Marc'], array_values($journal));
        self::assertSame(409, $nav->post('/objets/'.$code.'/deplacer', ['lieu' => (string) $this->atelier, 'version' => '1'], true, '/objets/'.$code.'/deplacer')->statut(), 'version périmée');

        $historique = self::texte($nav->get('/objets/'.$code.'/historique')->corps());
        self::assertStringContainsString('Déplacement · Atelier → Garage de Marc — Pour réparer chez Marc', $historique);
        self::assertStringContainsString('Entrée · Atelier', $historique);
        self::assertStringContainsString('Bernard — Création', $historique);

        // Un lieu qui a vu passer un objet n'est plus supprimable.
        self::assertSame(1, $this->nombre('SELECT COUNT(*) FROM stock_mouvements_objets WHERE lieu_avant_id = ?', [$this->atelier]));
    }

    public function testRechercheFiltresEtPagination(): void
    {
        $nav = $this->benevole();
        $this->creer($nav);
        $this->creer($nav, ['designation' => 'Vélo de ville Peugeot', 'marque' => 'Peugeot', 'modele' => 'Légende', 'numero_serie' => 'PGT-77', 'numero_marquage' => '', 'commentaire' => 'Pneus neufs', 'date_entree' => '2026-10-15', 'etat' => $this->valeurId('stock.etat', 'bon'), 'lieu' => $this->garage], 'ville');
        $this->creer($nav, ['designation' => 'Casque rouge', 'marque' => '', 'modele' => '', 'numero_serie' => '', 'numero_marquage' => '', 'commentaire' => ''], 'casque', 'accessoire');

        $trouves = function (string $requete) use ($nav): array {
            preg_match_all('#<span class="code-objet">([A-Z]+-\d{6})</span>#', $nav->get('/objets?'.$requete)->corps(), $m);

            return $m[1];
        };
        self::assertSame(['VELO-000002'], $trouves('q=VELO-000002'));
        self::assertSame(['VELO-000001', 'VELO-000002'], $trouves('q=velo-00000'), 'code partiel, sans casse ; entrées les plus récentes d\'abord');
        self::assertSame(['VELO-000002'], $trouves('q=legende'), 'sans accent');
        self::assertSame(['VELO-000002'], $trouves('q=PEUGEOT+pgt-77'), 'tous les mots');
        self::assertSame(['VELO-000001'], $trouves('q=fc-1234'), 'numéro de marquage');
        self::assertSame(['VELO-000002'], $trouves('q=pneus+neufs'), 'commentaire');
        self::assertSame(['VELO-000001'], $trouves('q=bullitt'), 'modèle');
        self::assertSame([], $trouves('q=%25'), 'joker SQL échappé');

        self::assertSame(['ACC-000001'], $trouves('famille=accessoire'));
        self::assertSame(['VELO-000002'], $trouves('famille=velo&etat='.$this->valeurId('stock.etat', 'bon')));
        self::assertSame(['VELO-000002'], $trouves('lieu='.$this->garage));
        self::assertSame(['VELO-000002'], $trouves('du=2026-10-01&au=2026-10-31'));
        $page = $nav->get('/objets?famille=velo&destination='.$this->valeurId('stock.destination', 'pret'));
        self::assertStringContainsString('2 objet(s).', $page->corps());
        self::assertStringContainsString('<details class="carte filtres-objets" open>', $page->corps());

        // 52 objets de plus : pagination par 50, filtres conservés.
        $insertion = $this->pdo->prepare("INSERT INTO stock_objets (code, famille_id, categorie_id, designation, etat_id, destination_id, lieu_id, date_entree, mode_entree_id, recherche_texte) SELECT ?, famille_id, categorie_id, 'Lot', etat_id, destination_id, lieu_id, '2026-01-01', mode_entree_id, 'lot' FROM stock_objets WHERE code = 'VELO-000001'");
        for ($i = 100; $i < 152; ++$i) {
            $insertion->execute([sprintf('VELO-%06d', $i)]);
        }
        $page1 = $nav->get('/objets?famille=velo');
        self::assertStringContainsString('54 objet(s).', $page1->corps());
        self::assertSame(50, substr_count($page1->corps(), 'class="objet-ligne"'));
        self::assertStringContainsString('href="/objets?famille=velo&amp;page=2"', $page1->corps());
        self::assertSame(4, substr_count($nav->get('/objets?famille=velo&page=2')->corps(), 'class="objet-ligne"'));
    }

    public function testNouvelleFamilleUtilisableSansCode(): void
    {
        $this->pdo->exec("INSERT INTO stock_familles (code, libelle, prefixe_code, ordre) VALUES ('trottinette', 'Trottinette', 'TROT', 30)");
        $this->pdo->exec("INSERT INTO stock_categories (famille_id, code, libelle) SELECT id, 'electrique', 'Électrique' FROM stock_familles WHERE code = 'trottinette'");
        $nav = $this->benevole();
        self::assertStringContainsString('famille=trottinette', $nav->get('/objets/nouveau')->corps());
        self::assertSame('TROT-000001', $this->creer($nav, ['designation' => 'Trottinette Xiaomi'], 'electrique', 'trottinette'));
    }
}
