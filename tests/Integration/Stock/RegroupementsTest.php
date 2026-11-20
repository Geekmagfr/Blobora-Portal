<?php

declare(strict_types=1);

namespace PortailAsso\Tests\Integration\Stock;

use PortailAsso\Core\Domain\Securite\Role;
use PortailAsso\Tests\Support\Navigateur;

/**
 * ACCEPTANCE_TESTS phase 15 — ensembles et lots : un seul ensemble actif par
 * objet, plusieurs lots possibles ; prêt d'un ensemble en une opération (objets
 * indisponibles signalés et laissés de côté) ; QR code vers l'adresse de la
 * fiche ; planche d'étiquettes ; droits (gestionnaire compose, tous consultent).
 */
final class RegroupementsTest extends StockInstalle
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

    private function objet(Navigateur $nav, string $designation, string $famille = 'velo', string $categorie = 'enfant'): string
    {
        $nav->get('/objets/nouveau?famille='.$famille);
        $reponse = $nav->post('/objets', [
            'famille' => $famille,
            'categorie' => (string) $this->nombre('SELECT c.id FROM stock_categories c JOIN stock_familles f ON f.id = c.famille_id WHERE f.code = ? AND c.code = ?', [$famille, $categorie]),
            'designation' => $designation,
            'etat' => (string) $this->valeurId('stock.etat', 'bon'),
            'destination' => (string) $this->valeurId('stock.destination', 'pret'),
            'lieu' => (string) $this->atelier,
            'date_entree' => '2026-11-01',
            'mode_entree' => (string) $this->valeurId('stock.mode_entree', 'don'),
        ], true, '/objets/nouveau?famille='.$famille);
        self::assertSame(303, $reponse->statut(), self::texte($reponse->corps()));

        return substr((string) $reponse->entete('Location'), \strlen('/objets/'));
    }

    private function regroupement(Navigateur $nav, string $type, string $nom): string
    {
        $nav->get('/regroupements/nouveau?type='.$type);
        $reponse = $nav->post('/regroupements', ['type' => $type, 'nom' => $nom], true, '/regroupements/nouveau?type='.$type);
        self::assertSame(303, $reponse->statut(), self::texte($reponse->corps()));

        return substr((string) $reponse->entete('Location'), \strlen('/regroupements/'));
    }

    private function ajouter(Navigateur $nav, string $code, string $codes): string
    {
        $nav->get('/regroupements/'.$code);
        $reponse = $nav->post('/regroupements/'.$code.'/objets', ['codes' => $codes], true, '/regroupements/'.$code);

        return 303 === $reponse->statut() ? 'ok' : self::texte($reponse->corps());
    }

    private function statut(Navigateur $nav, string $code, string $action): void
    {
        $nav->get('/regroupements/'.$code);
        $nav->post('/regroupements/'.$code.'/'.$action, ['version' => (string) $this->nombre('SELECT version FROM stock_regroupements WHERE code = ?', [$code])], true, '/regroupements/'.$code);
    }

    private function benevole(): Navigateur
    {
        $this->creerCompte('bernard', Role::Benevole);
        $nav = $this->navigateur(ip: '192.0.2.161');
        $nav->connecter('bernard', self::MOT_DE_PASSE);
        $nav->get('/prets/nouveau');

        return $nav;
    }

    public function testEnsemblesLotsEtPretDUnKit(): void
    {
        $gestion = $this->gestionnaire('/regroupements');
        $velo = $this->objet($gestion, 'Vélo enfant 16 pouces');
        $casque = $this->objet($gestion, 'Casque enfant', 'accessoire', 'casque');
        $antivol = $this->objet($gestion, 'Antivol en U', 'accessoire', 'antivol');

        $kit = $this->regroupement($gestion, 'ensemble', 'Kit vélo enfant n° 1');
        self::assertSame('ENS-000001', $kit);
        self::assertSame(1, $this->nombre("SELECT COUNT(*) FROM journal WHERE entite_type = 'stock.regroupement' AND type_evenement = 'creation' AND entite_code = ?", [$kit]));

        // Ajout par codes saisis ou scannés (adresse de fiche), refus détaillés.
        $page = $this->ajouter($gestion, $kit, strtolower($velo)."\nhttps://portail.exemple/objets/{$casque}, XYZ-000009");
        self::assertStringContainsString('2 objet(s) ajouté(s)', $page);
        self::assertStringContainsString('XYZ-000009 : aucun objet ne porte ce code', $page);
        self::assertSame('ok', $this->ajouter($gestion, $kit, $antivol));
        self::assertStringContainsString('déjà dans ce regroupement', $this->ajouter($gestion, $kit, $antivol));

        // Un seul ensemble actif par objet ; plusieurs lots possibles.
        $autreKit = $this->regroupement($gestion, 'ensemble', 'Kit balade');
        self::assertStringContainsString('déjà dans l\'ensemble '.$kit, $this->ajouter($gestion, $autreKit, $velo));
        $lot1 = $this->regroupement($gestion, 'lot', 'Remise en état de mars');
        $lot2 = $this->regroupement($gestion, 'lot', 'Bourse aux vélos');
        self::assertSame('LOT-000003', $lot1);
        self::assertSame('ok', $this->ajouter($gestion, $lot1, $velo));
        self::assertSame('ok', $this->ajouter($gestion, $lot2, $velo));
        $veloId = $this->nombre('SELECT id FROM stock_objets WHERE code = ?', [$velo]);
        try {
            $this->pdo->prepare('INSERT INTO stock_regroupements_objets (regroupement_id, objet_id, objet_present_id, ensemble_objet_id, ajoute_par) VALUES (2, ?, ?, ?, 1)')->execute([$veloId, $veloId, $veloId]);
            self::fail('index UNIQUE d\'ensemble attendu');
        } catch (\PDOException $e) {
            self::assertSame('23000', $e->getCode());
        }

        $fiche = self::texte($gestion->get('/objets/'.$velo)->corps());
        foreach ([$kit, $lot1, $lot2] as $code) {
            self::assertStringContainsString($code, $fiche);
        }
        self::assertSame(1, $this->nombre("SELECT COUNT(*) FROM journal WHERE entite_type = 'stock.objet' AND entite_code = ? AND type_evenement = 'regroupement_ajout' AND JSON_VALUE(contexte, '$.regroupement') = ?", [$velo, $kit]));

        // Droits : le bénévole consulte et prête, mais ne compose pas.
        $benevole = $this->benevole();
        self::assertSame(200, $benevole->get('/regroupements/'.$kit)->statut());
        self::assertSame(403, $benevole->get('/regroupements/nouveau?type=lot')->statut());
        self::assertSame(403, $benevole->post('/regroupements/'.$kit.'/objets', ['codes' => $velo], true, '/regroupements/'.$kit)->statut());

        // Prêt de l'ensemble : l'antivol déjà prêté reste de côté et est signalé.
        $jour = new \DateTimeImmutable('today');
        $benevole->post('/prets', ['objets' => [$antivol], 'emprunteur' => (string) $this->marc, 'date_debut' => $jour->format('Y-m-d'), 'date_retour_prevue' => $jour->modify('+7 days')->format('Y-m-d')], true, '/prets/nouveau');
        self::assertStringContainsString('Prêter l\'ensemble', self::texte($benevole->get('/regroupements/'.$kit)->corps()));
        $formulaire = $benevole->get('/prets/nouveau?ensemble='.$kit)->corps();
        self::assertStringContainsString('value="'.$velo.'"', $formulaire);
        self::assertStringContainsString('value="'.$casque.'"', $formulaire);
        self::assertStringNotContainsString('value="'.$antivol.'"', $formulaire);
        self::assertStringContainsString($antivol.' Antivol en U — Prêté', self::texte($formulaire));
        $reponse = $benevole->post('/prets', ['ensemble' => $kit, 'objets' => [$velo, $casque], 'emprunteur' => (string) $this->marc,
            'date_debut' => $jour->format('Y-m-d'), 'date_retour_prevue' => $jour->modify('+14 days')->format('Y-m-d')], true, '/prets/nouveau?ensemble='.$kit);
        self::assertSame(303, $reponse->statut(), self::texte($reponse->corps()));
        $pret = (int) substr((string) $reponse->entete('Location'), \strlen('/prets/'));
        self::assertSame(2, $this->nombre('SELECT COUNT(*) FROM stock_prets_lignes WHERE pret_id = ?', [$pret]), 'un seul prêt, une ligne par objet disponible');
        self::assertSame(1, $this->nombre('SELECT regroupement_id FROM stock_prets WHERE id = ?', [$pret]));
        self::assertStringContainsString('prêt de l\'ensemble '.$kit, self::texte($benevole->get('/prets/'.$pret)->corps()));
        self::assertSame($kit, $this->ligne("SELECT JSON_VALUE(contexte, '$.ensemble') AS e FROM journal WHERE entite_type = 'stock.pret' AND entite_id = ?", [$pret])['e']);
        self::assertStringNotContainsString('Prêter l\'ensemble', self::texte($benevole->get('/regroupements/'.$kit)->corps()), 'plus rien de disponible');

        // Retrait, clôture (libère les objets), réouverture refusée si un objet a changé d'ensemble.
        $gestion->get('/regroupements/'.$kit);
        self::assertSame(303, $gestion->post('/regroupements/'.$kit.'/objets/'.$antivol.'/retirer', [], true, '/regroupements/'.$kit)->statut());
        self::assertSame(1, $this->nombre('SELECT COUNT(*) FROM stock_regroupements_objets WHERE retire_le IS NOT NULL'), 'ligne retirée conservée');
        $this->statut($gestion, $kit, 'clore');
        self::assertSame('clos', $this->ligne('SELECT statut FROM stock_regroupements WHERE code = ?', [$kit])['statut']);
        self::assertStringContainsString('Ce regroupement est clos', $this->ajouter($gestion, $kit, $antivol));
        self::assertSame('ok', $this->ajouter($gestion, $autreKit, $velo), 'objet libéré par la clôture');
        $this->statut($gestion, $kit, 'rouvrir');
        self::assertSame('clos', $this->ligne('SELECT statut FROM stock_regroupements WHERE code = ?', [$kit])['statut']);
        self::assertStringContainsString('autre ensemble ('.$autreKit.')', self::texte($gestion->get('/regroupements/'.$kit)->corps()));

        // Liste : actifs par défaut, filtres.
        $liste = self::texte($gestion->get('/regroupements')->corps());
        self::assertStringNotContainsString($kit, $liste);
        self::assertStringContainsString($lot2, $liste);
        self::assertStringContainsString($kit, self::texte($gestion->get('/regroupements?statut=tous&type=ensemble')->corps()));
        self::assertStringNotContainsString($lot1, self::texte($gestion->get('/regroupements?statut=tous&type=ensemble')->corps()));
    }

    public function testQrCodesEtEtiquettes(): void
    {
        $gestion = $this->gestionnaire('/regroupements');
        $velo = $this->objet($gestion, 'Vélo enfant');
        $casque = $this->objet($gestion, 'Casque', 'accessoire', 'casque');
        $lot = $this->regroupement($gestion, 'lot', 'Bourse aux vélos');
        $this->ajouter($gestion, $lot, $velo.' '.$casque);

        $fiche = $gestion->get('/regroupements/'.$lot)->corps();
        self::assertSame(1, substr_count($fiche, '<svg class="qr" role="img" aria-label="QR code de '.$lot.'"'));
        $planche = $gestion->get('/regroupements/'.$lot.'/etiquettes')->corps();
        self::assertSame(3, substr_count($planche, '<svg class="qr"'), 'le lot puis ses deux objets');
        self::assertStringContainsString($casque, $planche);
        self::assertSame(1, substr_count($gestion->get('/regroupements/'.$lot.'/etiquettes?objets=0')->corps(), '<svg class="qr"'));
        self::assertSame(3, substr_count($gestion->get('/objets/'.$velo.'/etiquette?nombre=3')->corps(), '<svg class="qr"'));
        self::assertSame(48, substr_count($gestion->get('/objets/'.$velo.'/etiquette?nombre=500')->corps(), '<svg class="qr"'), 'nombre borné');
        self::assertStringContainsString('/objets/'.$velo.'/etiquette', $gestion->get('/objets/'.$velo)->corps());

        // Le lecteur consulte et imprime, sans pouvoir modifier.
        $this->creerCompte('lea', Role::Lecteur);
        $lecteur = $this->navigateur(ip: '192.0.2.162');
        $lecteur->connecter('lea', self::MOT_DE_PASSE);
        self::assertSame(200, $lecteur->get('/regroupements')->statut());
        self::assertSame(200, $lecteur->get('/regroupements/'.$lot.'/etiquettes')->statut());
        self::assertStringNotContainsString('/retirer', $lecteur->get('/regroupements/'.$lot)->corps());
        self::assertSame(403, $lecteur->post('/regroupements/'.$lot.'/clore', ['version' => '1'], true, '/regroupements/'.$lot)->statut());
    }
}
