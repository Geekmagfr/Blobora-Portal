<?php

declare(strict_types=1);

namespace PortailAsso\Tests\Integration\Adherents;

use PortailAsso\Core\Domain\Securite\Role;
use PortailAsso\Modules\Adherents\Module as ModuleAdherents;
use PortailAsso\Modules\Caisse\Module as ModuleCaisse;
use PortailAsso\Modules\Messagerie\Module as ModuleMessagerie;
use PortailAsso\Modules\Stock\Module as ModuleStock;
use PortailAsso\Tests\Integration\Stock\StockInstalle;
use PortailAsso\Tests\Support\Navigateur;

/**
 * ACCEPTANCE_TESTS phase 33 — module Adhérents (modules/adherents/SPECIFICATION.md §4) :
 * adhérer et renouveler (12 mois glissants), cotisation encaissée par la Caisse,
 * annulation et recalcul, listes, alerte dans le prêt, droits ; barre du bas.
 */
final class AdherentsTest extends StockInstalle
{
    private int $caisse;

    private int $marc;

    private int $tarif;

    protected function modulesInstalles(): array
    {
        return [new ModuleStock(), new ModuleCaisse(), new ModuleAdherents(), new ModuleMessagerie()];
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->caisse = $this->nombre("SELECT id FROM caisse_caisses WHERE libelle = 'Caisse atelier'");
        $this->tarif = $this->nombre("SELECT id FROM adherents_tarifs WHERE libelle = 'Adhésion individuelle'");
        $this->pdo->exec("INSERT INTO tiers (type, nom, prenom, consentement_le) VALUES ('personne', 'Lemoine', 'Marc', UTC_TIMESTAMP())");
        $this->marc = (int) $this->pdo->lastInsertId();
        $this->creerCompte('bernard', Role::Benevole);
        $this->creerCompte('lea', Role::Lecteur);
    }

    private function connecte(string $identifiant, string $ip): Navigateur
    {
        $nav = $this->navigateur(ip: $ip);
        $nav->connecter($identifiant, self::MOT_DE_PASSE);
        $nav->get('/');

        return $nav;
    }

    /** @param array<string, string> $saisie */
    private function adherer(Navigateur $nav, array $saisie): \PortailAsso\Core\Kernel\Http\Response
    {
        return $nav->post('/adherents/adhesions', $saisie + ['tiers' => (string) $this->marc, 'tarif' => (string) $this->tarif, 'moyen' => 'especes', 'caisse' => (string) $this->caisse],
            true, '/adherents/adherer');
    }

    private static function jour(string $modification = 'today'): string
    {
        return (new \DateTimeImmutable($modification))->format('Y-m-d');
    }

    public function testAdhererRenouvelerEtAnnuler(): void
    {
        $bernard = $this->connecte('bernard', '192.0.2.130');
        $page = $bernard->get('/adherents/adherer?tiers='.$this->marc);
        self::assertSame(200, $page->statut());
        self::assertStringContainsString('Première adhésion : valable jusqu', self::texte($page->corps()));
        // Tarif sans montant (à régler à l'activation) : le montant est demandé.
        self::assertSame(422, $this->adherer($bernard, ['montant' => ''])->statut());
        $this->pdo->prepare('UPDATE adherents_tarifs SET montant_centimes = 1000 WHERE id = ?')->execute([$this->tarif]);

        $reponse = $this->adherer($bernard, ['montant' => '']);
        self::assertSame(303, $reponse->statut(), self::texte($reponse->corps()));
        self::assertSame('/adherents/'.$this->marc, $reponse->entete('Location'));
        $fin = (new \DateTimeImmutable('today'))->modify('+1 year')->modify('-1 day');
        $premiere = $this->ligne('SELECT id, debut, fin, montant_centimes, encaissement_numero FROM adherents_adhesions WHERE tiers_id = ?', [$this->marc]);
        self::assertSame([self::jour(), $fin->format('Y-m-d'), 1000], [$premiere['debut'], $premiere['fin'], (int) $premiere['montant_centimes']]);
        $encaissement = $this->ligne('SELECT e.numero, e.montant_centimes, e.tiers_id, e.entite_type, e.entite_id, n.code FROM caisse_encaissements e JOIN caisse_natures n ON n.id = e.nature_id WHERE e.numero = ?',
            [$premiere['encaissement_numero']]);
        self::assertSame([1000, $this->marc, 'adherents.adhesion', (int) $premiere['id'], 'cotisation'],
            [(int) $encaissement['montant_centimes'], (int) $encaissement['tiers_id'], $encaissement['entite_type'], (int) $encaissement['entite_id'], $encaissement['code']]);
        self::assertSame(1, $this->nombre("SELECT COUNT(*) FROM tiers_qualites tq JOIN listes_valeurs v ON v.id = tq.qualite_id WHERE tq.tiers_id = ? AND v.code = 'adherent'", [$this->marc]));
        $fiche = self::texte($bernard->get('/adherents/'.$this->marc)->corps());
        self::assertStringContainsString('À jour jusqu\'au '.$fin->format('d/m/Y'), $fiche);
        self::assertStringContainsString('Adhésion enregistrée, valable jusqu\'au '.$fin->format('d/m/Y'), $fiche);

        // Renouvellement anticipé : la nouvelle commence le lendemain de la fin, et le montant peut changer.
        self::assertStringContainsString('Le renouvellement commencera le lendemain', self::texte($bernard->get('/adherents/adherer?tiers='.$this->marc)->corps()));
        self::assertSame(303, $this->adherer($bernard, ['montant' => '5'])->statut());
        $seconde = $this->ligne('SELECT id, debut, fin, montant_centimes FROM adherents_adhesions WHERE tiers_id = ? ORDER BY id DESC LIMIT 1', [$this->marc]);
        self::assertSame([$fin->modify('+1 day')->format('Y-m-d'), $fin->modify('+1 year')->format('Y-m-d'), 500], [$seconde['debut'], $seconde['fin'], (int) $seconde['montant_centimes']]);

        // La cotisation ne se rattache pas à une adhésion depuis le formulaire libre de la caisse.
        $bernard->post('/caisse/encaissements', ['montant' => '1', 'nature' => (string) $this->nombre("SELECT id FROM caisse_natures WHERE code = 'don'"), 'moyen' => 'especes',
            'caisse' => (string) $this->caisse, 'entite_type' => 'adherents.adhesion', 'entite_id' => (string) $premiere['id']], true, '/caisse/encaisser');
        self::assertSame(0, $this->nombre('SELECT COUNT(*) FROM caisse_encaissements WHERE montant_centimes = 100 AND entite_type IS NOT NULL'));

        // Annuler la cotisation dans la caisse annule l'adhésion ; la suivante est redatée.
        $gaelle = $this->gestionnaire('/caisse');
        $numero = (string) $premiere['encaissement_numero'];
        self::assertSame(303, $gaelle->post('/caisse/encaissements/'.$numero.'/annuler', ['motif' => 'Erreur de personne'], true, '/caisse/encaissements/'.$numero)->statut());
        self::assertNotNull($this->ligne('SELECT annule_le FROM adherents_adhesions WHERE id = ?', [$premiere['id']])['annule_le']);
        $redatee = $this->ligne('SELECT debut, fin FROM adherents_adhesions WHERE id = ?', [$seconde['id']]);
        self::assertSame([self::jour(), $fin->format('Y-m-d')], [$redatee['debut'], $redatee['fin']]);
        self::assertSame(1, $this->nombre("SELECT COUNT(*) FROM journal WHERE entite_type = 'adherents.adhesion' AND type_evenement = 'redatee'"));
        self::assertStringContainsString('Annulée', self::texte($gaelle->get('/adherents/'.$this->marc)->corps()));
    }

    public function testListesAFaireEtExport(): void
    {
        $this->pdo->prepare('UPDATE adherents_tarifs SET montant_centimes = 1000 WHERE id = ?')->execute([$this->tarif]);
        $auteur = $this->idDe(self::ADMIN);
        $inserer = function (string $nom, string $fin) use ($auteur): void {
            $this->pdo->prepare("INSERT INTO tiers (type, nom, prenom, consentement_le) VALUES ('personne', ?, 'Test', UTC_TIMESTAMP())")->execute([$nom]);
            $id = (int) $this->pdo->lastInsertId();
            $debut = (new \DateTimeImmutable($fin))->modify('+1 day')->modify('-1 year')->format('Y-m-d');
            $this->pdo->prepare('INSERT INTO adherents_adhesions (tiers_id, tarif_id, montant_centimes, paye_le, debut, fin, cree_par, cree_le) VALUES (?, ?, 1000, ?, ?, ?, ?, UTC_TIMESTAMP())')
                ->execute([$id, $this->tarif, $debut, $debut, $fin, $auteur]);
        };
        $inserer('Ajour', self::jour('+200 days'));
        $inserer('Bientot', self::jour('+10 days'));
        $inserer('Recente', self::jour('-20 days'));
        $inserer('Ancienne', self::jour('-200 days'));
        $bernard = $this->connecte('bernard', '192.0.2.131');
        $tous = self::texte($bernard->get('/adherents')->corps());
        self::assertStringContainsString('4 adhérent(s)', $tous);
        self::assertStringContainsString('2 à jour', $tous);
        $renouveler = self::texte($bernard->get('/adherents?statut=a_renouveler')->corps());
        self::assertStringContainsString('Test Bientot', $renouveler);
        self::assertStringContainsString('Test Recente', $renouveler);
        self::assertStringNotContainsString('Test Ancienne', $renouveler);
        self::assertStringNotContainsString('Test Ajour', $renouveler);
        self::assertStringContainsString('Expire bientôt', $renouveler);
        self::assertStringContainsString('Test Ancienne', self::texte($bernard->get('/adherents?statut=expiree')->corps()));
        // « À renouveler » sur l'accueil des gestionnaires seulement.
        self::assertStringNotContainsString('personnes à relancer', self::texte($bernard->get('/')->corps()));
        $gaelle = $this->gestionnaire('/');
        self::assertStringContainsString('2 adhésion(s) à renouveler : personnes à relancer', self::texte($gaelle->get('/')->corps()));
        $csv = $gaelle->get('/adherents/export?statut=a_jour');
        self::assertSame('text/csv; charset=utf-8', $csv->entete('Content-Type'));
        self::assertStringContainsString('Test Ajour', $csv->corps());
        self::assertStringNotContainsString('Test Ancienne', $csv->corps());
        self::assertSame(403, $bernard->get('/adherents/export')->statut());
        self::assertSame(403, $bernard->get('/admin/adherents')->statut());
        $lea = $this->connecte('lea', '192.0.2.132');
        self::assertSame(403, $lea->get('/adherents')->statut());
        self::assertSame(403, $lea->post('/adherents/adhesions', ['tiers' => (string) $this->marc], true, '/')->statut());
    }

    public function testAlerteDansLePret(): void
    {
        $gaelle = $this->gestionnaire('/objets/nouveau?famille=velo');
        $this->pdo->prepare('INSERT INTO stock_lieux (nom, type_id) VALUES (?, ?)')->execute(['Atelier', $this->valeurId('stock.type_lieu', 'atelier')]);
        $lieu = (int) $this->pdo->lastInsertId();
        $reponse = $gaelle->post('/objets', [
            'famille' => 'velo', 'categorie' => (string) $this->nombre("SELECT c.id FROM stock_categories c JOIN stock_familles f ON f.id = c.famille_id WHERE f.code = 'velo' AND c.code = 'ville'"),
            'designation' => 'Vélo de prêt', 'etat' => (string) $this->valeurId('stock.etat', 'bon'), 'destination' => (string) $this->valeurId('stock.destination', 'pret'),
            'lieu' => (string) $lieu, 'date_entree' => self::jour(), 'mode_entree' => (string) $this->valeurId('stock.mode_entree', 'don'),
        ], true, '/objets/nouveau?famille=velo');
        self::assertSame(303, $reponse->statut(), self::texte($reponse->corps()));
        $velo = substr((string) $reponse->entete('Location'), \strlen('/objets/'));
        $bernard = $this->connecte('bernard', '192.0.2.133');
        $formulaire = $bernard->get('/prets/nouveau?objet='.$velo.'&emprunteur='.$this->marc)->corps();
        self::assertStringContainsString('data-alerte-adhesion="'.$this->marc.'"', $formulaire);
        self::assertStringContainsString('Pas encore adhérent : le prêt reste possible.', self::texte($formulaire));
        self::assertStringContainsString('/adherents/adherer?tiers='.$this->marc.'&amp;retour=%2Fprets%2Fnouveau%3Femprunteur%3D'.$this->marc, $formulaire);
        // Le prêt reste possible ; le journal garde la trace.
        $pret = $bernard->post('/prets', ['objets' => [$velo], 'emprunteur' => (string) $this->marc, 'date_debut' => self::jour(), 'date_retour_prevue' => self::jour('+14 days')], true, '/prets/nouveau');
        self::assertSame(303, $pret->statut(), self::texte($pret->corps()));
        self::assertSame(1, $this->nombre("SELECT COUNT(*) FROM journal WHERE entite_type = 'stock.pret' AND type_evenement = 'creation' AND contexte LIKE '%non_a_jour%'"));
        self::assertStringContainsString('Pas encore adhérent', self::texte($bernard->get((string) $pret->entete('Location'))->corps()));
        // « Adhérer maintenant » revient au prêt.
        $this->pdo->prepare('UPDATE adherents_tarifs SET montant_centimes = 1000 WHERE id = ?')->execute([$this->tarif]);
        $retour = '/prets/nouveau?emprunteur='.$this->marc.'&objet='.$velo;
        $adhesion = $this->adherer($bernard, ['retour' => $retour]);
        self::assertSame($retour, $adhesion->entete('Location'));
        self::assertSame(303, $this->adherer($bernard, ['retour' => 'https://exemple.org/piege'])->statut());
        self::assertStringNotContainsString('data-alerte-adhesion="'.$this->marc.'"', $bernard->get($retour)->corps());
    }

    public function testReglagesEtBarreDuBas(): void
    {
        $admin = $this->navigateur(ip: '192.0.2.42');
        $admin->connecter(self::ADMIN, self::MOT_DE_PASSE);
        $admin->get('/admin/adherents');
        self::assertSame(303, $admin->post('/admin/adherents/tarifs/'.$this->tarif, ['libelle' => 'Adhésion individuelle', 'montant' => '12', 'actif' => '1', 'version' => '1'], true, '/admin/adherents')->statut());
        self::assertSame(1200, $this->nombre('SELECT montant_centimes FROM adherents_tarifs WHERE id = ?', [$this->tarif]));
        self::assertSame(422, $admin->post('/admin/adherents/tarifs', ['libelle' => 'Solidaire', 'montant' => '0'], true, '/admin/adherents')->statut());
        self::assertSame(303, $admin->post('/admin/adherents/tarifs', ['libelle' => 'Solidaire', 'montant' => '2'], true, '/admin/adherents')->statut());
        $solidaire = $this->nombre("SELECT id FROM adherents_tarifs WHERE libelle = 'Solidaire'");
        self::assertSame(303, $admin->post('/admin/adherents/tarifs/'.$solidaire, ['libelle' => 'Solidaire', 'montant' => '2', 'version' => '1'], true, '/admin/adherents')->statut());
        // Le dernier tarif actif reste actif.
        self::assertSame(409, $admin->post('/admin/adherents/tarifs/'.$this->tarif, ['libelle' => 'Adhésion individuelle', 'montant' => '12', 'version' => '2'], true, '/admin/adherents')->statut());
        self::assertSame(422, $admin->post('/admin/adherents/seuil', ['seuil' => '0'], true, '/admin/adherents')->statut());
        self::assertSame(303, $admin->post('/admin/adherents/seuil', ['seuil' => '45'], true, '/admin/adherents')->statut());

        // Barre du bas (décision du 27/11/2026) : Stock et Messagerie ; Caisse et Adhérents dans « Plus ».
        $accueil = $admin->get('/')->corps();
        self::assertSame(1, preg_match('#<nav class="barre-basse".*?</nav>#s', $accueil, $m));
        self::assertStringContainsString('href="/espaces/stock"', $m[0]);
        self::assertStringContainsString('class="icone-module"', $m[0], 'icône dessinée du module (phase 41), plus d\'émoji');
        self::assertStringContainsString('href="/messagerie"', $m[0]);
        self::assertStringNotContainsString('href="/caisse"', $m[0]);
        self::assertStringNotContainsString('href="/adherents"', $m[0]);
        $plus = $admin->get('/menu')->corps();
        self::assertStringContainsString('href="/caisse"', $plus);
        self::assertStringContainsString('href="/adherents"', $plus);
    }
}
