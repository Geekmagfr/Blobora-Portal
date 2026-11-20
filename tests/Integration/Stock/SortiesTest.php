<?php

declare(strict_types=1);

namespace PortailAsso\Tests\Integration\Stock;

use PortailAsso\Core\Domain\Securite\Role;
use PortailAsso\Core\Kernel\Console\Console;
use PortailAsso\Tests\Support\Navigateur;

/**
 * ACCEPTANCE_TESTS 13.x — sorties définitives et ventes : vente avec prix et
 * acquéreur, archives (liste, filtres, total, export), fiche archivée non
 * modifiable par un bénévole, blocages (prêt, objet confié), interventions
 * annulées, annulation d'une sortie, vérification des disponibilités.
 */
final class SortiesTest extends StockInstalle
{
    private int $atelier;

    private int $acheteur;

    protected function setUp(): void
    {
        parent::setUp();
        $this->pdo->prepare('INSERT INTO stock_lieux (nom, type_id) VALUES (?, ?)')->execute(['Atelier', $this->valeurId('stock.type_lieu', 'atelier')]);
        $this->atelier = (int) $this->pdo->lastInsertId();
        $this->pdo->exec("INSERT INTO tiers (type, nom, prenom, consentement_le) VALUES ('personne', 'Garnier', 'Sophie', UTC_TIMESTAMP())");
        $this->acheteur = (int) $this->pdo->lastInsertId();
    }

    private function objet(Navigateur $nav, string $designation, string $prix = '50'): string
    {
        $nav->get('/objets/nouveau?famille=velo');
        $reponse = $nav->post('/objets', [
            'famille' => 'velo',
            'categorie' => (string) $this->nombre("SELECT c.id FROM stock_categories c JOIN stock_familles f ON f.id = c.famille_id WHERE f.code = 'velo' AND c.code = 'ville'"),
            'designation' => $designation,
            'etat' => (string) $this->valeurId('stock.etat', 'bon'),
            'destination' => (string) $this->valeurId('stock.destination', 'vente'),
            'lieu' => (string) $this->atelier,
            'date_entree' => '2026-11-01',
            'mode_entree' => (string) $this->valeurId('stock.mode_entree', 'don'),
            'prix_vente_envisage' => $prix,
        ], true, '/objets/nouveau?famille=velo');
        self::assertSame(303, $reponse->statut(), self::texte($reponse->corps()));

        return substr((string) $reponse->entete('Location'), \strlen('/objets/'));
    }

    /** @param array<string, string> $saisie */
    private function sortir(Navigateur $nav, string $code, array $saisie): int
    {
        $nav->get('/objets/'.$code.'/sortie');

        return $nav->post('/objets/'.$code.'/sortie', $saisie + ['version' => (string) $this->nombre('SELECT version FROM stock_objets WHERE code = ?', [$code]), 'date' => date('Y-m-d')], true, '/objets/'.$code.'/sortie')->statut();
    }

    /** @return array{0: int, 1: string} */
    private function console(string ...$arguments): array
    {
        $sortie = fopen('php://memory', 'w+');
        self::assertIsResource($sortie);
        $code = (new Console($this->navigateur()->kernel(), $sortie, $sortie))->executer($arguments);
        rewind($sortie);

        return [$code, (string) stream_get_contents($sortie)];
    }

    public function testVenteArchivesEtExport(): void
    {
        $gestion = $this->gestionnaire('/objets');
        $velo = $this->objet($gestion, 'Vélo de ville bleu');
        $autre = $this->objet($gestion, 'Vélo rouge');
        $vendu = (string) $this->valeurId('stock.type_sortie', 'vendu');

        $formulaire = $gestion->get('/objets/'.$velo.'/sortie')->corps();
        self::assertStringContainsString('value="50,00"', $formulaire, 'prix envisagé proposé');
        self::assertStringNotContainsString('>Rendu au propriétaire<', $formulaire);
        self::assertSame(422, $this->sortir($gestion, $velo, ['type_sortie' => $vendu, 'prix' => '45']), 'acquéreur obligatoire');
        self::assertSame(422, $this->sortir($gestion, $velo, ['type_sortie' => $vendu, 'tiers' => (string) $this->acheteur, 'prix' => '']), 'prix obligatoire');
        self::assertSame(422, $this->sortir($gestion, $velo, ['type_sortie' => $vendu, 'tiers' => (string) $this->acheteur, 'prix' => '45', 'date' => '2099-01-01']), 'date future');
        self::assertSame(409, $gestion->post('/objets/'.$velo.'/sortie', ['type_sortie' => $vendu, 'tiers' => (string) $this->acheteur, 'prix' => '45', 'date' => date('Y-m-d'), 'version' => '99'], true, '/objets/'.$velo.'/sortie')->statut());
        self::assertNull($this->ligne('SELECT sortie_id FROM stock_objets WHERE code = ?', [$velo])['sortie_id']);

        self::assertSame(303, $this->sortir($gestion, $velo, ['type_sortie' => $vendu, 'tiers' => (string) $this->acheteur, 'prix' => '45', 'date' => '2026-11-14', 'commentaire' => 'Bourse aux vélos']));
        $objet = $this->ligne('SELECT o.disponibilite_cache, m.type, m.prix, m.tiers_id, m.date_effet, m.lieu_avant_id FROM stock_objets o JOIN stock_mouvements_objets m ON m.id = o.sortie_id WHERE o.code = ?', [$velo]);
        self::assertSame(['sorti', 'sortie', '45.00', $this->acheteur, '2026-11-14', $this->atelier], [$objet['disponibilite_cache'], $objet['type'], $objet['prix'], (int) $objet['tiers_id'], $objet['date_effet'], (int) $objet['lieu_avant_id']]);
        $journal = json_decode((string) $this->ligne("SELECT contexte FROM journal WHERE entite_type = 'stock.objet' AND type_evenement = 'sortie'")['contexte'], true);
        self::assertSame(['Vendu', '45.00', '50.00', 'T-'.$this->acheteur], [$journal['type'], $journal['prix'], $journal['prix_envisage'], $journal['tiers']], 'prix envisagé et réel conservés');

        $fiche = self::texte($gestion->get('/objets/'.$velo)->corps());
        self::assertStringContainsString('Vendu le 14/11/2026', $fiche);
        self::assertStringContainsString('45,00 €', $fiche);
        self::assertStringContainsString('Sophie Garnier', $fiche);
        self::assertSame(409, $this->sortir($gestion, $velo, ['type_sortie' => $vendu]), 'déjà sorti');

        // Archives : la liste du stock masque l'objet ; la vue Archives l'affiche avec le total des ventes.
        self::assertStringNotContainsString($velo, $gestion->get('/objets')->corps());
        $archives = self::texte($gestion->get('/objets?vue=archives')->corps());
        self::assertStringContainsString($velo, $archives);
        self::assertStringNotContainsString($autre, $archives);
        self::assertStringContainsString('1 vente(s) pour 45,00 €', $archives);
        self::assertStringContainsString($velo, $gestion->get('/objets?vue=archives&type_sortie='.$vendu.'&du=2026-11-01&au=2026-11-30')->corps());
        self::assertStringNotContainsString($velo, $gestion->get('/objets?vue=archives&du=2026-11-15')->corps(), 'période sur la date de sortie');
        self::assertStringContainsString(';Vendu;2026-11-14;"45,00"', $gestion->get('/objets/export?vue=archives')->corps());

        // Destruction : pas de destinataire exigé.
        self::assertSame(303, $this->sortir($gestion, $autre, ['type_sortie' => (string) $this->valeurId('stock.type_sortie', 'detruit')]));
        self::assertSame(0, $this->console('stock:verifier-disponibilites')[0]);
    }

    public function testFicheArchiveeEtDroitsDuBenevole(): void
    {
        $gestion = $this->gestionnaire('/objets');
        $velo = $this->objet($gestion, 'Vélo donné');
        self::assertSame(303, $this->sortir($gestion, $velo, ['type_sortie' => (string) $this->valeurId('stock.type_sortie', 'donne'), 'tiers' => (string) $this->acheteur]));

        $this->creerCompte('bernard', Role::Benevole);
        $benevole = $this->navigateur(ip: '192.0.2.150');
        $benevole->connecter('bernard', self::MOT_DE_PASSE);
        $fiche = $benevole->get('/objets/'.$velo)->corps();
        self::assertSame(200, $benevole->get('/objets/'.$velo)->statut(), 'archives consultables');
        self::assertStringNotContainsString('/modifier"', $fiche);
        self::assertStringNotContainsString('/sortie/annuler', $fiche);
        self::assertStringNotContainsString('/deplacer"', $fiche);
        self::assertStringNotContainsString('ajouter-photo', $fiche, 'pas de photo ajoutée sur une fiche archivée');
        self::assertSame(403, $benevole->post('/objets/'.$velo.'/photos', [], true, '/objets/'.$velo)->statut());
        self::assertSame(403, $benevole->get('/objets/'.$velo.'/modifier')->statut());
        self::assertSame(403, $benevole->post('/objets/'.$velo, ['designation' => 'x'], true, '/objets/'.$velo)->statut());
        $benevole->get('/objets/'.$velo.'/deplacer');
        self::assertSame(422, $benevole->post('/objets/'.$velo.'/deplacer', ['lieu' => (string) $this->atelier, 'version' => '2'], true, '/objets/'.$velo.'/deplacer')->statut());

        $autre = $this->objet($benevole, 'Vélo du bénévole');
        self::assertStringNotContainsString('/sortie"', $benevole->get('/objets/'.$autre)->corps(), 'pas de bouton Vendre / Sortir');
        self::assertSame(403, $benevole->get('/objets/'.$autre.'/sortie')->statut());
        self::assertSame(403, $benevole->post('/objets/'.$autre.'/sortie', ['type_sortie' => '1'], true, '/objets/'.$autre)->statut());

        // Le gestionnaire corrige une fiche archivée.
        self::assertSame(200, $gestion->get('/objets/'.$velo.'/modifier')->statut());
    }

    public function testBlocagesInterventionsEtAnnulation(): void
    {
        $gestion = $this->gestionnaire('/objets');
        $velo = $this->objet($gestion, 'Vélo prêté');
        $detruit = (string) $this->valeurId('stock.type_sortie', 'detruit');

        // Prêt en cours : refusé.
        $gestion->get('/prets/nouveau');
        $pret = (int) substr((string) $gestion->post('/prets', ['objets' => [$velo], 'emprunteur' => (string) $this->acheteur, 'date_debut' => date('Y-m-d'), 'date_retour_prevue' => date('Y-m-d')], true, '/prets/nouveau')->entete('Location'), \strlen('/prets/'));
        self::assertGreaterThan(0, $pret);
        self::assertSame(409, $this->sortir($gestion, $velo, ['type_sortie' => $detruit]));
        self::assertStringNotContainsString('/sortie"', $gestion->get('/objets/'.$velo)->corps(), 'pas de bouton pendant le prêt');
        $ligne = $this->nombre('SELECT id FROM stock_prets_lignes WHERE pret_id = ?', [$pret]);
        $gestion->get('/prets/'.$pret);
        $gestion->post('/prets/'.$pret.'/retour', ['version' => (string) $this->nombre('SELECT version FROM stock_prets WHERE id = ?', [$pret]), 'lignes' => [(string) $ligne], 'etat' => [$ligne => (string) $this->valeurId('stock.etat', 'hors_service')]], true, '/prets/'.$pret);

        // Intervention ouverte : annulée avec le motif « Objet sorti ».
        $gestion->get('/objets/'.$velo.'/interventions/nouvelle');
        $gestion->post('/objets/'.$velo.'/interventions', ['description' => 'Cadre fendu', 'type' => (string) $this->valeurId('stock.type_intervention', 'reparation'),
            'priorite' => (string) $this->valeurId('stock.priorite', 'urgent'), 'bloquante' => '1'], true, '/objets/'.$velo.'/interventions/nouvelle');
        self::assertStringContainsString('1 intervention(s) ouverte(s)', self::texte($gestion->get('/objets/'.$velo.'/sortie')->corps()));
        self::assertSame(303, $this->sortir($gestion, $velo, ['type_sortie' => $detruit]));
        self::assertSame(['annulee', 'Objet sorti'], array_values($this->ligne('SELECT statut, commentaire_cloture FROM stock_interventions')));

        // Annulation de la sortie : motif exigé, puis retour en stock dans son lieu.
        $version = (string) $this->nombre('SELECT version FROM stock_objets WHERE code = ?', [$velo]);
        self::assertSame(409, $gestion->post('/objets/'.$velo.'/sortie/annuler', ['version' => $version, 'motif' => ''], true, '/objets/'.$velo)->statut());
        self::assertSame(303, $gestion->post('/objets/'.$velo.'/sortie/annuler', ['version' => $version, 'motif' => 'Détruit par erreur'], true, '/objets/'.$velo)->statut());
        $objet = $this->ligne('SELECT sortie_id, disponibilite_cache, lieu_id FROM stock_objets WHERE code = ?', [$velo]);
        self::assertSame([null, 'disponible', $this->atelier], [$objet['sortie_id'], $objet['disponibilite_cache'], (int) $objet['lieu_id']]);
        self::assertSame(1, $this->nombre("SELECT COUNT(*) FROM stock_mouvements_objets WHERE type = 'annulation_sortie' AND commentaire = 'Détruit par erreur'"));
        self::assertSame(1, $this->nombre("SELECT COUNT(*) FROM journal WHERE type_evenement = 'annulation_sortie'"));
        self::assertStringContainsString($velo, $gestion->get('/objets')->corps(), 'de retour dans la liste');

        // Objet confié : il se rend ou devient un don, il ne « sort » pas.
        $this->pdo->exec("UPDATE stock_objets SET detention = 'confie', proprietaire_id = {$this->acheteur}, confie_etape = 'depose', disponibilite_cache = 'confie_depose' WHERE code = '{$velo}'");
        self::assertSame(409, $gestion->get('/objets/'.$velo.'/sortie')->statut());

        // Vérification des disponibilités : un cache faussé est signalé puis corrigé.
        self::assertSame(0, $this->console('stock:verifier-disponibilites')[0]);
        $this->pdo->exec("UPDATE stock_objets SET disponibilite_cache = 'disponible' WHERE code = '{$velo}'");
        [$retour, $texte] = $this->console('stock:verifier-disponibilites');
        self::assertSame(1, $retour);
        self::assertStringContainsString($velo.' : mémorisée « disponible », calculée « confie_depose »', $texte);
        self::assertSame(0, $this->console('stock:verifier-disponibilites', '--corriger')[0]);
        self::assertSame(0, $this->console('stock:verifier-disponibilites')[0]);
    }
}
