<?php

declare(strict_types=1);

namespace Blobora\Tests\Integration\Stock;

use Blobora\Core\Domain\Securite\Role;
use Blobora\Tests\Support\Navigateur;

/**
 * ACCEPTANCE_TESTS 8.x — tiers : création (information RGPD), doublons,
 * modification sans valeur personnelle au journal, qualités, recherche,
 * liens depuis le module Stock, compte, anonymisation, export, droits.
 */
final class TiersTest extends StockInstalle
{
    private function benevole(string $page = '/tiers/nouveau'): Navigateur
    {
        if (0 === $this->nombre("SELECT COUNT(*) FROM utilisateurs WHERE identifiant = 'bernard'")) {
            $this->creerCompte('bernard', Role::Contributeur);
        }
        $nav = $this->navigateur(ip: '192.0.2.90');
        $nav->connecter('bernard', self::MOT_DE_PASSE);
        $nav->get($page);

        return $nav;
    }

    /** @param array<string, string|list<string>> $saisie */
    private function creer(Navigateur $nav, array $saisie): int
    {
        $reponse = $nav->post('/tiers', $saisie + ['type' => 'personne', 'informee' => '1'], true, '/tiers/nouveau');
        self::assertSame(303, $reponse->statut(), self::texte($reponse->corps()));

        return (int) substr((string) $reponse->entete('Location'), \strlen('/tiers/'));
    }

    public function testCreationAvecInformationObligatoirePourUnePersonne(): void
    {
        $nav = $this->benevole();
        $formulaire = $nav->get('/tiers/nouveau');
        self::assertSame(200, $formulaire->statut());
        self::assertStringContainsString('name="informee"', $formulaire->corps());

        $refus = $nav->post('/tiers', ['type' => 'personne', 'nom' => 'Martin', 'prenom' => 'Léa'], true, '/tiers/nouveau');
        self::assertSame(422, $refus->statut());
        self::assertStringContainsString('Cochez cette case après avoir informé la personne.', html_entity_decode($refus->corps()));
        self::assertSame(0, $this->nombre('SELECT COUNT(*) FROM tiers'));

        $id = $this->creer($nav, ['nom' => 'Martin', 'prenom' => 'Léa', 'email' => 'Lea@Exemple.fr', 'telephone' => '06 12 34 56 78',
            'qualites' => [(string) $this->valeurId('core.qualite_tiers', 'donateur')]]);
        $tiers = $this->ligne('SELECT * FROM tiers WHERE id = ?', [$id]);
        self::assertSame(['personne', 'Léa', 'lea@exemple.fr', 1], [$tiers['type'], $tiers['prenom'], $tiers['email'], (int) $tiers['version']]);
        self::assertNotNull($tiers['consentement_le'], 'date d\'information enregistrée');
        self::assertSame($this->idDe('bernard'), (int) $tiers['cree_par']);
        self::assertSame(1, $this->nombre('SELECT COUNT(*) FROM tiers_qualites WHERE tiers_id = ?', [$id]));

        // Organisation : la case n'est pas exigée.
        $organisation = $this->creer($nav, ['type' => 'organisation', 'nom' => 'Mairie de Léognan', 'informee' => '']);
        self::assertNull($this->ligne('SELECT consentement_le FROM tiers WHERE id = ?', [$organisation])['consentement_le']);

        $fiche = self::texte($nav->get('/tiers/'.$id)->corps());
        self::assertStringContainsString('Léa Martin', $fiche);
        self::assertStringContainsString('Donateur', $fiche);

        // Le journal identifie le tiers par son numéro, sans ses coordonnées.
        $journal = $this->pdo->query("SELECT CONCAT_WS('|', entite_code, ancienne_valeur, nouvelle_valeur, champ, contexte) FROM journal WHERE entite_type = 'tiers'")->fetchAll(\PDO::FETCH_COLUMN);
        self::assertCount(2, $journal);
        self::assertStringStartsWith('T-'.$id, (string) $journal[0]);
        foreach (['Martin', 'Léa', 'exemple', '06 12'] as $personnel) {
            self::assertStringNotContainsString($personnel, implode("\n", $journal));
        }
    }

    public function testDoublonSignaleEtConfirme(): void
    {
        $nav = $this->benevole();
        $premier = $this->creer($nav, ['nom' => 'Durand', 'prenom' => 'Paul']);
        $doublon = $nav->post('/tiers', ['type' => 'personne', 'nom' => 'Durand', 'prenom' => 'Paul', 'informee' => '1'], true, '/tiers/nouveau');
        self::assertSame(422, $doublon->statut());
        self::assertStringContainsString('href="/tiers/'.$premier.'"', $doublon->corps());
        self::assertStringContainsString('name="confirmer_doublon"', $doublon->corps());
        self::assertSame(1, $this->nombre('SELECT COUNT(*) FROM tiers'));

        $this->creer($nav, ['nom' => 'Durand', 'prenom' => 'Paul', 'confirmer_doublon' => '1']);
        self::assertSame(2, $this->nombre('SELECT COUNT(*) FROM tiers'));
    }

    public function testModificationJournalMasqueEtConflit(): void
    {
        $nav = $this->benevole();
        $id = $this->creer($nav, ['nom' => 'Bernard', 'prenom' => 'Anne', 'telephone' => '0556000000']);
        $edition = $nav->get('/tiers/'.$id.'/modifier');
        self::assertSame(200, $edition->statut());
        self::assertStringNotContainsString('name="informee"', $edition->corps(), 'déjà informée');

        $autre = $this->navigateur(ip: '192.0.2.91');
        $autre->connecter('bernard', self::MOT_DE_PASSE);
        $autre->get('/tiers/'.$id.'/modifier');

        $saisie = ['type' => 'personne', 'nom' => 'Bernard', 'prenom' => 'Anne', 'telephone' => '0556111111', 'version' => '1'];
        self::assertSame(303, $nav->post('/tiers/'.$id, $saisie, true, '/tiers/'.$id.'/modifier')->statut());
        self::assertSame(['0556111111', 2], array_values(array_map(static fn ($v) => is_numeric($v) && \strlen((string) $v) < 3 ? (int) $v : $v, $this->ligne('SELECT telephone, version FROM tiers WHERE id = ?', [$id]))));

        $ligne = $this->ligne("SELECT champ, ancienne_valeur, nouvelle_valeur FROM journal WHERE entite_type = 'tiers' AND type_evenement = 'modification'");
        self::assertSame('telephone', $ligne['champ']);
        self::assertStringNotContainsString('0556', (string) $ligne['ancienne_valeur'].$ligne['nouvelle_valeur'], 'valeurs personnelles masquées');

        $conflit = $autre->post('/tiers/'.$id, ['telephone' => '0000000000'] + $saisie, true, '/tiers/'.$id.'/modifier');
        self::assertSame(409, $conflit->statut());
        self::assertSame('0556111111', $this->ligne('SELECT telephone FROM tiers WHERE id = ?', [$id])['telephone']);
    }

    public function testRechercheFiltresEtDroitsDuLecteur(): void
    {
        $nav = $this->benevole();
        // Qualité apportée par le Stock (« bénévole » vient du module Adhérents, inactif ici : ADR 0055).
        $emprunteur = (string) $this->valeurId('core.qualite_tiers', 'emprunteur');
        $this->creer($nav, ['nom' => 'Lemoine', 'prenom' => 'Marc', 'qualites' => [$emprunteur]]);
        $this->creer($nav, ['nom' => 'Garnier', 'prenom' => 'Sophie', 'email' => 'sophie@exemple.fr']);
        $this->creer($nav, ['type' => 'organisation', 'nom' => 'Recyclerie du Sud', 'informee' => '']);

        $trouves = static fn (Navigateur $n, string $q): string => self::texte($n->get('/tiers?'.$q)->corps());
        self::assertStringContainsString('3 tiers', $trouves($nav, ''));
        self::assertStringContainsString('Marc Lemoine', $trouves($nav, 'q=lemoine'));
        self::assertStringNotContainsString('Sophie', $trouves($nav, 'q=lemoine'));
        self::assertStringContainsString('Sophie Garnier', $trouves($nav, 'q=sophie%40exemple'));
        $organisations = $trouves($nav, 'type=organisation');
        self::assertStringContainsString('Recyclerie du Sud', $organisations);
        self::assertStringNotContainsString('Lemoine', $organisations);
        $qualite = $trouves($nav, 'qualite='.$emprunteur);
        self::assertStringContainsString('Lemoine', $qualite);
        self::assertStringNotContainsString('Garnier', $qualite);
        self::assertStringContainsString('href="/tiers"', $nav->get('/')->corps(), 'entrée de menu');

        $this->creerCompte('lucie', Role::Lecteur);
        $lecteur = $this->navigateur(ip: '192.0.2.92');
        $lecteur->connecter('lucie', self::MOT_DE_PASSE);
        self::assertSame(403, $lecteur->get('/tiers')->statut());
        self::assertSame(403, $lecteur->get('/tiers/1')->statut());
        self::assertStringNotContainsString('href="/tiers"', $lecteur->get('/')->corps());
        self::assertSame(403, $lecteur->post('/tiers', ['type' => 'organisation', 'nom' => 'X'], true, '/')->statut());
    }

    public function testLiensDepuisLesLieuxEtLesObjets(): void
    {
        $nav = $this->benevole();
        $marc = $this->creer($nav, ['nom' => 'Lemoine', 'prenom' => 'Marc']);

        // Lieu « chez un bénévole » rattaché au tiers (gestionnaire).
        $gestion = $this->gestionnaire('/stock/lieux/nouveau');
        self::assertStringContainsString('Marc Lemoine', $gestion->get('/stock/lieux/nouveau')->corps());
        $type = (string) $this->valeurId('stock.type_lieu', 'chez_benevole');
        self::assertSame(422, $gestion->post('/stock/lieux', ['nom' => 'Garage', 'type' => $type, 'tiers' => '999'], true, '/stock/lieux/nouveau')->statut());
        self::assertSame(303, $gestion->post('/stock/lieux', ['nom' => 'Garage de Marc', 'type' => $type, 'tiers' => (string) $marc], true, '/stock/lieux/nouveau')->statut());
        $lieu = $this->ligne("SELECT id, tiers_id FROM stock_lieux WHERE nom = 'Garage de Marc'");
        self::assertSame($marc, (int) $lieu['tiers_id']);

        // Objet apporté par ce tiers.
        $nav->get('/objets/nouveau?famille=velo');
        $saisie = [
            'famille' => 'velo',
            'categorie' => (string) $this->nombre("SELECT c.id FROM stock_categories c JOIN stock_familles f ON f.id = c.famille_id WHERE f.code = 'velo' AND c.code = 'cargo'"),
            'designation' => 'Biporteur vert',
            'etat' => (string) $this->valeurId('stock.etat', 'bon'),
            'destination' => (string) $this->valeurId('stock.destination', 'pret'),
            'lieu' => (string) $lieu['id'],
            'date_entree' => '2026-11-20',
            'mode_entree' => (string) $this->valeurId('stock.mode_entree', 'don'),
        ];
        self::assertSame(422, $nav->post('/objets', $saisie + ['provenance' => '999'], true, '/objets/nouveau?famille=velo')->statut());
        $cree = $nav->post('/objets', $saisie + ['provenance' => (string) $marc], true, '/objets/nouveau?famille=velo');
        self::assertSame(303, $cree->statut());
        self::assertSame($marc, $this->nombre("SELECT provenance_id FROM stock_objets WHERE code = 'VELO-000001'"));
        $objet = $nav->get('/objets/VELO-000001')->corps();
        self::assertStringContainsString('href="/tiers/'.$marc.'"', $objet);

        $fiche = $nav->get('/tiers/'.$marc)->corps();
        self::assertStringContainsString('href="/objets/VELO-000001"', $fiche);
        self::assertStringContainsString('Garage de Marc', $fiche);
        self::assertStringContainsString('Objets qu\'il a apportés', html_entity_decode($fiche, \ENT_QUOTES));

        // Le changement de provenance est journalisé par numéro, sans nom.
        $nav->get('/objets/VELO-000001/modifier');
        self::assertSame(303, $nav->post('/objets/VELO-000001', $saisie + ['provenance' => '', 'version' => '1'], true, '/objets/VELO-000001/modifier')->statut());
        $ligne = $this->ligne("SELECT ancienne_valeur, nouvelle_valeur FROM journal WHERE entite_type = 'stock.objet' AND champ = 'provenance'");
        self::assertSame(['T-'.$marc, null], [$ligne['ancienne_valeur'], $ligne['nouvelle_valeur']]);
    }

    public function testCompteAnonymisationEtExport(): void
    {
        $nav = $this->benevole();
        $id = $this->creer($nav, ['nom' => 'Petit', 'prenom' => 'Jean', 'email' => 'jean@exemple.fr']);
        $type = (string) $this->valeurId('stock.type_lieu', 'chez_benevole');
        $this->pdo->prepare('INSERT INTO stock_lieux (nom, type_id, tiers_id) VALUES (?, ?, ?)')->execute(['Cave de Jean', $type, $id]);

        // Le bénévole ne peut ni lier un compte, ni anonymiser, ni exporter.
        self::assertSame(403, $nav->post('/tiers/'.$id.'/anonymiser', ['confirmation' => 'ANONYMISER'], true, '/tiers/'.$id)->statut());
        self::assertSame(403, $nav->get('/tiers/export')->statut());
        self::assertSame(403, $nav->post('/tiers/'.$id.'/compte', ['utilisateur' => (string) $this->idDe('bernard')], true, '/tiers/'.$id)->statut());

        // L'administrateur lie le compte de Bernard ; un second tiers ne peut pas le reprendre.
        $admin = $this->navigateur(ip: '192.0.2.93');
        $admin->connecter(self::ADMIN, self::MOT_DE_PASSE);
        $admin->get('/tiers/'.$id);
        self::assertSame(303, $admin->post('/tiers/'.$id.'/compte', ['utilisateur' => (string) $this->idDe('bernard')], true, '/tiers/'.$id)->statut());
        self::assertSame($this->idDe('bernard'), $this->nombre('SELECT utilisateur_id FROM tiers WHERE id = ?', [$id]));
        $autre = $this->creer($nav, ['type' => 'organisation', 'nom' => 'Atelier voisin', 'informee' => '']);
        $admin->get('/tiers/'.$autre);
        $admin->post('/tiers/'.$autre.'/compte', ['utilisateur' => (string) $this->idDe('bernard')], true, '/tiers/'.$autre);
        self::assertSame(0, $this->nombre('SELECT COUNT(*) FROM tiers WHERE id = ? AND utilisateur_id IS NOT NULL', [$autre]));

        // Export (gestionnaire), journalisé sans le texte recherché.
        $gestion = $this->gestionnaire('/tiers');
        $export = $gestion->get('/tiers/export?q=petit');
        self::assertSame(200, $export->statut());
        self::assertStringContainsString('text/csv', (string) $export->entete('Content-Type'));
        self::assertStringContainsString('jean@exemple.fr', $export->corps());
        self::assertStringNotContainsString('Atelier voisin', $export->corps());
        $journal = $this->ligne("SELECT contexte FROM journal WHERE entite_type = 'tiers' AND type_evenement = 'export'");
        self::assertStringNotContainsString('petit', (string) $journal['contexte']);
        self::assertSame(1, json_decode((string) $journal['contexte'], true)['nombre']);

        // Anonymisation : mot de confirmation exigé.
        $gestion->get('/tiers/'.$id);
        $gestion->post('/tiers/'.$id.'/anonymiser', ['confirmation' => 'oui'], true, '/tiers/'.$id);
        self::assertSame('Petit', $this->ligne('SELECT nom FROM tiers WHERE id = ?', [$id])['nom']);
        self::assertSame(303, $gestion->post('/tiers/'.$id.'/anonymiser', ['confirmation' => 'anonymiser'], true, '/tiers/'.$id)->statut());
        $tiers = $this->ligne('SELECT * FROM tiers WHERE id = ?', [$id]);
        self::assertSame('Tiers anonymisé #'.$id, $tiers['nom']);
        self::assertSame([null, null, null], [$tiers['prenom'], $tiers['email'], $tiers['utilisateur_id']]);
        self::assertNotNull($tiers['anonymise_le']);
        self::assertSame($id, $this->nombre("SELECT tiers_id FROM stock_lieux WHERE nom = 'Cave de Jean'"), 'références conservées');
        self::assertSame(1, $this->nombre("SELECT COUNT(*) FROM journal WHERE entite_type = 'tiers' AND entite_id = ? AND type_evenement = 'anonymisation'", [$id]));

        self::assertSame(404, $gestion->get('/tiers/'.$id.'/modifier')->statut());
        self::assertStringNotContainsString('anonymisé #'.$id, self::texte($gestion->get('/tiers')->corps()));
        self::assertStringContainsString('anonymisé #'.$id, self::texte($gestion->get('/tiers?anonymises=1')->corps()));
        self::assertStringNotContainsString('Tiers anonymisé #'.$id, $gestion->get('/stock/lieux/nouveau')->corps(), 'plus proposé dans les choix');
    }

    public function testFusionDeQualitesSansDoublon(): void
    {
        $nav = $this->benevole();
        $donateur = (string) $this->valeurId('core.qualite_tiers', 'donateur');
        $partenaire = (string) $this->valeurId('core.qualite_tiers', 'partenaire'); // qualité du noyau, toujours proposée
        $les2 = $this->creer($nav, ['nom' => 'Roux', 'prenom' => 'Eve', 'qualites' => [$donateur, $partenaire]]);
        $un = $this->creer($nav, ['nom' => 'Blanc', 'prenom' => 'Luc', 'qualites' => [$donateur]]);

        $gestion = $this->gestionnaire('/admin/listes/core.qualite_tiers');
        $page = $gestion->get('/admin/listes/core.qualite_tiers');
        self::assertSame(200, $page->statut());
        self::assertStringContainsString('Donateur', $page->corps());
        $fusion = $gestion->post('/admin/listes/core.qualite_tiers/valeurs/'.$donateur.'/fusionner', ['cible' => $partenaire, 'confirmation' => '1'], true, '/admin/listes/core.qualite_tiers');
        self::assertContains($fusion->statut(), [200, 303], self::texte($fusion->corps()));
        self::assertSame(0, $this->nombre('SELECT COUNT(*) FROM tiers_qualites WHERE qualite_id = ?', [(int) $donateur]));
        self::assertSame(1, $this->nombre('SELECT COUNT(*) FROM tiers_qualites WHERE tiers_id = ?', [$les2]));
        self::assertSame((int) $partenaire, $this->nombre('SELECT qualite_id FROM tiers_qualites WHERE tiers_id = ?', [$un]));
    }
}
