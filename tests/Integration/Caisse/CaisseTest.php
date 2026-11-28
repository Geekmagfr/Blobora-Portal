<?php

declare(strict_types=1);

namespace PortailAsso\Tests\Integration\Caisse;

use PortailAsso\Core\Domain\Securite\Role;
use PortailAsso\Modules\Caisse\Module as ModuleCaisse;
use PortailAsso\Modules\Stock\Module as ModuleStock;
use PortailAsso\Tests\Integration\Stock\StockInstalle;
use PortailAsso\Tests\Support\Navigateur;

/**
 * ACCEPTANCE_TESTS phase 32 — module Caisse (modules/adherents/SPECIFICATION.md §3,
 * ADR 0030) : encaisser, numéros sans trou, annulation, remises, soldes, vente du
 * Stock encaissée, export comptable, droits.
 */
final class CaisseTest extends StockInstalle
{
    private int $caisse;

    private int $marc;

    protected function modulesInstalles(): array
    {
        return [new ModuleStock(), new ModuleCaisse()];
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->caisse = $this->nombre("SELECT id FROM caisse_caisses WHERE libelle = 'Caisse atelier'");
        $this->pdo->exec("INSERT INTO tiers (type, nom, prenom, consentement_le) VALUES ('personne', 'Lemoine', 'Marc', UTC_TIMESTAMP())");
        $this->marc = (int) $this->pdo->lastInsertId();
        $this->creerCompte('bernard', Role::Benevole);
        $this->creerCompte('jeanne', Role::Benevole);
        $this->creerCompte('lea', Role::Lecteur);
    }

    private function connecte(string $identifiant, string $ip): Navigateur
    {
        $nav = $this->navigateur(ip: $ip);
        $nav->connecter($identifiant, self::MOT_DE_PASSE);
        $nav->get('/');

        return $nav;
    }

    private function nature(string $code): string
    {
        return (string) $this->nombre('SELECT id FROM caisse_natures WHERE code = ?', [$code]);
    }

    /**
     * @param array<string, string> $saisie
     *
     * @return array{0: int, 1: string} statut, numéro (ou corps de la page en cas d'erreur)
     */
    private function encaisser(Navigateur $nav, array $saisie): array
    {
        $reponse = $nav->post('/caisse/encaissements', $saisie + ['nature' => $this->nature('don'), 'moyen' => 'especes', 'caisse' => (string) $this->caisse], true, '/caisse/encaisser');
        $lieu = (string) $reponse->entete('Location');

        return [$reponse->statut(), 303 === $reponse->statut() ? substr($lieu, \strlen('/caisse/encaissements/')) : self::texte($reponse->corps())];
    }

    public function testEncaisserAuTelephoneEtNumerosSansTrou(): void
    {
        $bernard = $this->connecte('bernard', '192.0.2.120');
        $page = $bernard->get('/caisse/encaisser');
        self::assertSame(200, $page->statut());
        self::assertStringContainsString('name="montant"', $page->corps());
        self::assertStringContainsString('data-moyen', $page->corps());
        $annee = date('Y');

        [$statut, $numero] = $this->encaisser($bernard, ['montant' => '5']);
        self::assertSame(303, $statut, $numero);
        self::assertSame('ENC-'.$annee.'-0001', $numero);
        $ligne = $this->ligne('SELECT montant_centimes, moyen, caisse_id, tiers_id, encaisse_par FROM caisse_encaissements WHERE numero = ?', [$numero]);
        self::assertSame([500, 'especes', $this->caisse, null, $this->idDe('bernard')], [(int) $ligne['montant_centimes'], $ligne['moyen'], (int) $ligne['caisse_id'], $ligne['tiers_id'], (int) $ligne['encaisse_par']]);
        self::assertSame(1, $this->nombre("SELECT COUNT(*) FROM journal WHERE entite_type = 'caisse.encaissement' AND type_evenement = 'creation' AND entite_code = ?", [$numero]));
        $fiche = self::texte($bernard->get('/caisse/encaissements/'.$numero)->corps());
        self::assertStringContainsString("5,00\u{00A0}€", $fiche);
        self::assertStringContainsString('Encaisser un autre', $fiche);

        // Erreurs : rien n'est enregistré, et aucun numéro n'est perdu.
        self::assertSame(422, $this->encaisser($bernard, ['montant' => '0'])[0]);
        self::assertSame(422, $this->encaisser($bernard, ['montant' => '10', 'moyen' => 'cheque', 'caisse' => ''])[0]);
        self::assertSame(422, $this->encaisser($bernard, ['montant' => '10', 'date' => (new \DateTimeImmutable('tomorrow'))->format('Y-m-d')])[0]);
        self::assertSame(422, $this->encaisser($bernard, ['montant' => '10', 'date' => (new \DateTimeImmutable('-31 days'))->format('Y-m-d')])[0]);
        [$statut, $corps] = $this->encaisser($bernard, ['montant' => '30', 'nature' => $this->nature('vente')]);
        self::assertSame(422, $statut);
        self::assertStringContainsString('Indiquez qui paie', $corps);
        // La cotisation passe par le parcours « Adhérer » (phase 33), pas par ce formulaire.
        self::assertSame(422, $this->encaisser($bernard, ['montant' => '20', 'nature' => $this->nature('cotisation'), 'tiers' => (string) $this->marc])[0]);

        [, $deuxieme] = $this->encaisser($bernard, ['montant' => '12,50', 'moyen' => 'cheque', 'cheque_numero' => '1234567', 'cheque_banque' => 'Crédit agricole', 'tiers' => (string) $this->marc]);
        self::assertSame('ENC-'.$annee.'-0002', $deuxieme);
        [, $troisieme] = $this->encaisser($bernard, ['montant' => '8', 'moyen' => 'virement', 'caisse' => (string) $this->caisse, 'nature' => $this->nature('participation')]);
        self::assertSame('ENC-'.$annee.'-0003', $troisieme);
        self::assertNull($this->ligne('SELECT caisse_id FROM caisse_encaissements WHERE numero = ?', [$troisieme])['caisse_id'], 'un virement ne passe pas par la caisse');
        // Nouvelle personne créée en même temps.
        [$statut, $quatrieme] = $this->encaisser($bernard, ['montant' => '40', 'nature' => $this->nature('vente'), 'tiers' => 'nouveau', 'tiers_prenom' => 'Inès', 'tiers_nom' => 'Duval', 'tiers_informee' => '1']);
        self::assertSame(303, $statut, $quatrieme);
        self::assertSame(1, $this->nombre("SELECT COUNT(*) FROM caisse_encaissements e JOIN tiers t ON t.id = e.tiers_id WHERE e.numero = ? AND t.nom = 'Duval'", [$quatrieme]));
        self::assertSame(4, $this->nombre('SELECT dernier FROM caisse_sequences WHERE type = ? AND annee = ?', ['ENC', $annee]));

        // Le bénévole ne voit que ses encaissements ; un autre bénévole ne voit pas les siens.
        $jeanne = $this->connecte('jeanne', '192.0.2.121');
        self::assertSame(403, $jeanne->get('/caisse/encaissements/'.$numero)->statut());
        self::assertStringContainsString('Aucun encaissement', self::texte($jeanne->get('/caisse')->corps()));
        self::assertStringContainsString($numero, $bernard->get('/caisse')->corps());
        self::assertSame(403, $bernard->get('/caisse/export')->statut());
        self::assertSame(403, $bernard->get('/caisse/remises')->statut());
        self::assertSame(403, $bernard->get('/admin/caisse')->statut());
        // Fiche du tiers : ce qu'il a payé.
        self::assertStringContainsString($deuxieme, $this->gestionnaire('/tiers/'.$this->marc)->get('/tiers/'.$this->marc)->corps());
    }

    public function testLecteurRefuse(): void
    {
        $lea = $this->connecte('lea', '192.0.2.122');
        self::assertSame(403, $lea->get('/caisse')->statut());
        self::assertSame(403, $lea->get('/caisse/encaisser')->statut());
        self::assertSame(403, $lea->post('/caisse/encaissements', ['montant' => '5', 'nature' => $this->nature('don'), 'moyen' => 'especes', 'caisse' => (string) $this->caisse], true, '/')->statut());
        self::assertSame(0, $this->nombre('SELECT COUNT(*) FROM caisse_encaissements'));
    }

    public function testAnnulation(): void
    {
        $bernard = $this->connecte('bernard', '192.0.2.123');
        [, $numero] = $this->encaisser($bernard, ['montant' => '5']);
        [, $ancien] = $this->encaisser($bernard, ['montant' => '7']);
        // Pendant 15 minutes, le bénévole annule le sien (motif obligatoire).
        self::assertSame(409, $bernard->post('/caisse/encaissements/'.$numero.'/annuler', ['motif' => ''], true, '/caisse/encaissements/'.$numero)->statut());
        self::assertSame(303, $bernard->post('/caisse/encaissements/'.$numero.'/annuler', ['motif' => 'Faute de frappe'], true, '/caisse/encaissements/'.$numero)->statut());
        $ligne = $this->ligne('SELECT montant_centimes, motif_annulation, annule_le, lien_actif FROM caisse_encaissements WHERE numero = ?', [$numero]);
        self::assertSame([500, 'Faute de frappe'], [(int) $ligne['montant_centimes'], $ligne['motif_annulation']]);
        self::assertNotNull($ligne['annule_le']);
        self::assertStringContainsString('Annulé le', self::texte($bernard->get('/caisse/encaissements/'.$numero)->corps()));
        self::assertSame(409, $bernard->post('/caisse/encaissements/'.$numero.'/annuler', ['motif' => 'Encore'], true, '/caisse/encaissements/'.$numero)->statut());
        // Au-delà, c'est au gestionnaire.
        $this->pdo->prepare('UPDATE caisse_encaissements SET cree_le = UTC_TIMESTAMP() - INTERVAL 16 MINUTE WHERE numero = ?')->execute([$ancien]);
        $page = $bernard->get('/caisse/encaissements/'.$ancien)->corps();
        self::assertStringNotContainsString('/annuler', $page);
        $refus = $bernard->post('/caisse/encaissements/'.$ancien.'/annuler', ['motif' => 'Trop tard'], true, '/caisse/encaissements/'.$ancien);
        self::assertSame(409, $refus->statut());
        self::assertStringContainsString('seul un gestionnaire', self::texte($refus->corps()));
        $gaelle = $this->gestionnaire('/caisse/encaissements/'.$ancien);
        self::assertSame(303, $gaelle->post('/caisse/encaissements/'.$ancien.'/annuler', ['motif' => 'Doublon'], true, '/caisse/encaissements/'.$ancien)->statut());
        self::assertSame(2, $this->nombre("SELECT COUNT(*) FROM journal WHERE entite_type = 'caisse.encaissement' AND type_evenement = 'annulation'"));
        // Les deux lignes restent : rien n'est jamais supprimé.
        self::assertSame(2, $this->nombre('SELECT COUNT(*) FROM caisse_encaissements'));
        // L'annulation garde la pièce mais la sort du solde.
        self::assertStringContainsString('Espèces 0,00', self::texte($gaelle->get('/caisse')->corps()));
    }

    public function testRemiseEnBanqueEtSoldes(): void
    {
        $bernard = $this->connecte('bernard', '192.0.2.124');
        [, $a] = $this->encaisser($bernard, ['montant' => '150']);
        [, $b] = $this->encaisser($bernard, ['montant' => '120']);
        [, $c] = $this->encaisser($bernard, ['montant' => '45', 'moyen' => 'cheque', 'cheque_numero' => '42', 'tiers' => (string) $this->marc]);
        $gaelle = $this->gestionnaire('/caisse');
        $accueil = self::texte($gaelle->get('/caisse')->corps());
        self::assertStringContainsString("Espèces 270,00\u{00A0}€ · chèques 45,00\u{00A0}€ (1 chèque(s))", $accueil);
        // 315 € ≥ 300 € : « Remise en banque à faire » sur l'accueil du gestionnaire.
        self::assertStringContainsString('Remise en banque à faire', self::texte($gaelle->get('/')->corps()));
        self::assertStringNotContainsString('Remise en banque à faire', self::texte($bernard->get('/')->corps()));

        $formulaire = $gaelle->get('/caisse/remises/nouvelle?caisse='.$this->caisse)->corps();
        self::assertStringContainsString($a, $formulaire);
        $ids = fn (array $numeros): array => array_map(fn (string $n): string => (string) $this->nombre('SELECT id FROM caisse_encaissements WHERE numero = ?', [$n]), $numeros);
        self::assertSame(422, $gaelle->post('/caisse/remises', ['caisse' => (string) $this->caisse, 'date' => date('Y-m-d')], true, '/caisse/remises/nouvelle?caisse='.$this->caisse)->statut());
        $reponse = $gaelle->post('/caisse/remises', ['caisse' => (string) $this->caisse, 'encaissements' => $ids([$a, $c]), 'date' => date('Y-m-d'), 'reference' => 'B-0012'], true, '/caisse/remises/nouvelle?caisse='.$this->caisse);
        self::assertSame(303, $reponse->statut(), self::texte($reponse->corps()));
        $remise = substr((string) $reponse->entete('Location'), \strlen('/caisse/remises/'));
        self::assertSame('REM-'.date('Y').'-0001', $remise);
        self::assertSame([15000, 4500], array_map('intval', array_values($this->ligne('SELECT especes_centimes, cheques_centimes FROM caisse_remises WHERE numero = ?', [$remise]))));
        self::assertStringContainsString("Espèces 120,00\u{00A0}€ · chèques 0,00\u{00A0}€", self::texte($gaelle->get('/caisse')->corps()));
        self::assertStringNotContainsString('Remise en banque à faire', self::texte($gaelle->get('/')->corps()));
        // Remettre deux fois le même encaissement : refusé, rien n'est enregistré.
        self::assertSame(409, $gaelle->post('/caisse/remises', ['caisse' => (string) $this->caisse, 'encaissements' => $ids([$a, $b]), 'date' => date('Y-m-d')], true, '/caisse/remises/nouvelle?caisse='.$this->caisse)->statut());
        self::assertSame(1, $this->nombre('SELECT COUNT(*) FROM caisse_remises'));
        self::assertSame(1, $this->nombre('SELECT dernier FROM caisse_sequences WHERE type = ?', ['REM']));
        // Un encaissement remis ne s'annule pas : il faut d'abord annuler la remise.
        $refus = $gaelle->post('/caisse/encaissements/'.$a.'/annuler', ['motif' => 'Erreur'], true, '/caisse/encaissements/'.$a);
        self::assertSame(409, $refus->statut());
        self::assertStringContainsString('annulez d\'abord la remise', self::texte($refus->corps()));
        self::assertSame(303, $gaelle->post('/caisse/remises/'.$remise.'/annuler', ['motif' => 'Bordereau perdu'], true, '/caisse/remises/'.$remise)->statut());
        self::assertSame(0, $this->nombre('SELECT COUNT(*) FROM caisse_encaissements WHERE remise_id IS NOT NULL'));
        self::assertStringContainsString("Espèces 270,00\u{00A0}€ · chèques 45,00\u{00A0}€", self::texte($gaelle->get('/caisse')->corps()));
        self::assertSame(15000, $this->nombre('SELECT especes_centimes FROM caisse_remises WHERE numero = ?', [$remise]), 'les montants restent pour la contre-écriture');

        // Export comptable : encaissements, remise et contre-écriture de la remise.
        $csv = $gaelle->get('/caisse/export/comptable')->corps();
        self::assertStringContainsString($a.';REVENUE;Don;530;754;"150,00"', $csv);
        self::assertStringContainsString($c.';REVENUE;Don — Marc Lemoine;5112;754;"45,00"', $csv);
        self::assertStringContainsString($remise.'-ESP;TRANSFER;Remise '.$remise.' (B-0012);512;530;"150,00"', $csv);
        self::assertStringContainsString($remise.'-CHQ;TRANSFER;', $csv);
        self::assertStringContainsString($remise.'-ESP-ANNUL;TRANSFER;', $csv);
        $liste = $gaelle->get('/caisse/export?moyen=cheque');
        self::assertSame('text/csv; charset=utf-8', $liste->entete('Content-Type'));
        self::assertStringContainsString($c, $liste->corps());
        self::assertStringNotContainsString($a, $liste->corps());
    }

    public function testVenteDuStockEncaisseeEnMemeTemps(): void
    {
        $gaelle = $this->gestionnaire('/objets/nouveau?famille=velo');
        $this->pdo->prepare('INSERT INTO stock_lieux (nom, type_id) VALUES (?, ?)')->execute(['Atelier', $this->valeurId('stock.type_lieu', 'atelier')]);
        $lieu = (int) $this->pdo->lastInsertId();
        $creer = function (string $designation) use ($gaelle, $lieu): string {
            $reponse = $gaelle->post('/objets', [
                'famille' => 'velo',
                'categorie' => (string) $this->nombre("SELECT c.id FROM stock_categories c JOIN stock_familles f ON f.id = c.famille_id WHERE f.code = 'velo' AND c.code = 'ville'"),
                'designation' => $designation, 'etat' => (string) $this->valeurId('stock.etat', 'bon'), 'destination' => (string) $this->valeurId('stock.destination', 'vente'),
                'lieu' => (string) $lieu, 'date_entree' => date('Y-m-d'), 'mode_entree' => (string) $this->valeurId('stock.mode_entree', 'don'), 'prix_vente_envisage' => '30',
            ], true, '/objets/nouveau?famille=velo');
            self::assertSame(303, $reponse->statut(), self::texte($reponse->corps()));

            return substr((string) $reponse->entete('Location'), \strlen('/objets/'));
        };
        $velo = $creer('Vélo de ville bleu');
        $formulaire = $gaelle->get('/objets/'.$velo.'/sortie')->corps();
        self::assertStringContainsString('name="encaisser"', $formulaire);
        $vendu = (string) $this->valeurId('stock.type_sortie', 'vendu');
        $version = (string) $this->nombre('SELECT version FROM stock_objets WHERE code = ?', [$velo]);
        // Moyen invalide : ni la vente ni l'encaissement ne sont enregistrés.
        self::assertSame(422, $gaelle->post('/objets/'.$velo.'/sortie', ['type_sortie' => $vendu, 'tiers' => (string) $this->marc, 'prix' => '30', 'date' => date('Y-m-d'), 'version' => $version,
            'encaisser' => '1', 'encaissement_moyen' => 'cheque', 'encaissement_caisse' => ''], true, '/objets/'.$velo.'/sortie')->statut());
        $reponse = $gaelle->post('/objets/'.$velo.'/sortie', ['type_sortie' => $vendu, 'tiers' => (string) $this->marc, 'prix' => '30', 'date' => date('Y-m-d'), 'version' => $version,
            'encaisser' => '1', 'encaissement_moyen' => 'especes', 'encaissement_caisse' => (string) $this->caisse], true, '/objets/'.$velo.'/sortie');
        self::assertSame(303, $reponse->statut(), self::texte($reponse->corps()));
        $sortie = $this->nombre('SELECT sortie_id FROM stock_objets WHERE code = ?', [$velo]);
        $encaissement = $this->ligne("SELECT e.numero, e.montant_centimes, e.tiers_id, n.code FROM caisse_encaissements e JOIN caisse_natures n ON n.id = e.nature_id WHERE e.entite_type = 'stock.sortie' AND e.entite_id = ?", [$sortie]);
        self::assertSame([3000, $this->marc, 'vente'], [(int) $encaissement['montant_centimes'], (int) $encaissement['tiers_id'], $encaissement['code']]);
        $fiche = self::texte($gaelle->get('/objets/'.$velo)->corps());
        self::assertStringContainsString('encaissée ('.$encaissement['numero'].')', $fiche);
        self::assertStringContainsString($encaissement['numero'], $fiche);
        // La même vente ne s'encaisse pas deux fois.
        $doublon = $gaelle->post('/caisse/encaissements', ['montant' => '30', 'nature' => $this->nature('vente'), 'moyen' => 'especes', 'caisse' => (string) $this->caisse, 'tiers' => (string) $this->marc,
            'entite_type' => 'stock.sortie', 'entite_id' => (string) $sortie], true, '/caisse/encaisser');
        self::assertSame(409, $doublon->statut());
        self::assertSame(1, $this->nombre('SELECT COUNT(*) FROM caisse_encaissements'));
        // Annuler la vente : l'encaissement reste, et on le rappelle.
        $annulation = $gaelle->post('/objets/'.$velo.'/sortie/annuler', ['version' => (string) $this->nombre('SELECT version FROM stock_objets WHERE code = ?', [$velo]), 'motif' => 'Erreur'], true, '/objets/'.$velo);
        self::assertSame(303, $annulation->statut());
        self::assertStringContainsString('L\'encaissement '.$encaissement['numero'].' existe toujours', self::texte($gaelle->get('/objets/'.$velo)->corps()));
        self::assertSame(1, $this->nombre('SELECT COUNT(*) FROM caisse_encaissements WHERE annule_le IS NULL'));

        // Vente sans « Encaisser maintenant » : la fiche propose d'encaisser plus tard, prérempli.
        $autre = $creer('Vélo rouge');
        $gaelle->get('/objets/'.$autre.'/sortie');
        self::assertSame(303, $gaelle->post('/objets/'.$autre.'/sortie', ['type_sortie' => $vendu, 'tiers' => (string) $this->marc, 'prix' => '25', 'date' => date('Y-m-d'),
            'version' => (string) $this->nombre('SELECT version FROM stock_objets WHERE code = ?', [$autre])], true, '/objets/'.$autre.'/sortie')->statut());
        $fiche = $gaelle->get('/objets/'.$autre)->corps();
        self::assertStringContainsString('Pas encore encaissée', self::texte($fiche));
        $autreSortie = $this->nombre('SELECT sortie_id FROM stock_objets WHERE code = ?', [$autre]);
        self::assertStringContainsString('/caisse/encaisser?nature=vente&amp;montant=25%2C00&amp;tiers='.$this->marc.'&amp;entite_type=stock.sortie&amp;entite_id='.$autreSortie, $fiche);
        $prerempli = $gaelle->get('/caisse/encaisser?nature=vente&montant=25%2C00&tiers='.$this->marc.'&entite_type=stock.sortie&entite_id='.$autreSortie)->corps();
        self::assertStringContainsString('value="25,00"', $prerempli);
        self::assertStringContainsString('name="entite_id" value="'.$autreSortie.'"', $prerempli);
    }

    public function testReglages(): void
    {
        $admin = $this->navigateur(ip: '192.0.2.41');
        $admin->connecter(self::ADMIN, self::MOT_DE_PASSE);
        $page = self::texte($admin->get('/admin/caisse')->corps());
        self::assertStringContainsString('plan comptable associatif', $page);
        self::assertStringContainsString('Caisse', self::texte($admin->get('/admin')->corps()));
        self::assertSame(422, $admin->post('/admin/caisse/comptes', ['banque' => '512', 'cheque' => 'abc', 'virement' => '512', 'helloasso' => '', 'seuil' => '300'], true, '/admin/caisse')->statut());
        self::assertSame(303, $admin->post('/admin/caisse/comptes', ['banque' => '512', 'cheque' => '5112', 'virement' => '512', 'helloasso' => '5124', 'seuil' => '150'], true, '/admin/caisse')->statut());
        self::assertSame(15000, $this->nombre("SELECT JSON_EXTRACT(valeur, '$') FROM parametres WHERE cle = 'caisse.seuil_remise_centimes'"));
        self::assertSame(303, $admin->post('/admin/caisse/caisses', ['libelle' => 'Fête du vélo', 'compte' => '5302'], true, '/admin/caisse')->statut());
        self::assertSame(422, $admin->post('/admin/caisse/caisses', ['libelle' => 'Fête du vélo', 'compte' => ''], true, '/admin/caisse')->statut());
        $fete = $this->nombre("SELECT id FROM caisse_caisses WHERE libelle = 'Fête du vélo'");
        self::assertSame(303, $admin->post('/admin/caisse/caisses/'.$fete.'/defaut', [], true, '/admin/caisse')->statut());
        self::assertSame($fete, $this->nombre('SELECT id FROM caisse_caisses WHERE par_defaut = 1'));
        // La caisse proposée en premier reste active.
        self::assertSame(409, $admin->post('/admin/caisse/caisses/'.$fete, ['libelle' => 'Fête du vélo', 'compte' => '5302', 'version' => (string) $this->nombre('SELECT version FROM caisse_caisses WHERE id = ?', [$fete])], true, '/admin/caisse')->statut());
        $don = (int) $this->nature('don');
        self::assertSame(303, $admin->post('/admin/caisse/natures/'.$don, ['libelle' => 'Don manuel', 'compte' => '7541', 'version' => '1'], true, '/admin/caisse')->statut());
        self::assertSame(['Don manuel', '7541', 1], array_values(array_map(static fn ($v) => is_numeric($v) && !str_starts_with((string) $v, '7') ? (int) $v : $v, $this->ligne('SELECT libelle, compte, actif FROM caisse_natures WHERE id = ?', [$don]))));
        self::assertSame(409, $admin->post('/admin/caisse/natures/'.$don, ['libelle' => 'Don', 'compte' => '754', 'version' => '1'], true, '/admin/caisse')->statut());
        self::assertSame(4, $this->nombre("SELECT COUNT(*) FROM journal WHERE entite_type = 'caisse.reglages'"));
        $gaelle = $this->gestionnaire('/caisse');
        self::assertSame(403, $gaelle->get('/admin/caisse')->statut());
    }
}
