<?php

declare(strict_types=1);

namespace Blobora\Tests\Integration\Vestiaire_enfants;

use Blobora\Core\Domain\Enfant\EnfantAImporter;
use Blobora\Core\Domain\Enfant\ImportEnfantsInterface;
use Blobora\Core\Domain\Securite\Role;
use Blobora\Modules\Famille\Module as ModuleFamille;
use Blobora\Modules\Vestiaire_enfants\Console\ReprendreEnfants;
use Blobora\Modules\Vestiaire_enfants\Module as ModuleVestiaire;
use Blobora\Modules\Vestiaire_enfants\Service\RepriseEnfants;
use Blobora\Tests\Integration\Stock\StockInstalle;
use Blobora\Tests\Support\Navigateur;

/**
 * VDE-03 — reprise des enfants du Vestiaire dans le module Famille
 * (docs/specifications/reprise-enfants-vestiaire.md §3 et §5, ADR 0057).
 */
final class RepriseEnfantsTest extends StockInstalle
{
    private int $maman;

    private int $papa;

    private int $lina;

    private string $tshirt;

    private string $bonnet;

    protected function modulesInstalles(): array
    {
        return [new ModuleFamille(), new ModuleVestiaire()];
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->maman = $this->creerCompte('maman', Role::Contributeur);
        $this->papa = $this->creerCompte('papa', Role::Contributeur);
        $this->creerCompte('mamie', Role::Contributeur);
        // Données d'avant la mise à jour, dans les anciennes tables du Vestiaire.
        $this->pdo->exec("INSERT INTO vestiaire_enfants_foyers (utilisateur_id, couleur) VALUES ({$this->maman}, '#1d4b7a'), ({$this->papa}, '#be185d')");
        $this->pdo->exec("INSERT INTO vestiaire_enfants_valeurs (liste, libelle) VALUES ('categorie', 'T-shirts')");
        $categorie = (int) $this->pdo->lastInsertId();
        $this->pdo->exec("INSERT INTO vestiaire_enfants_enfants (prenom, date_naissance) VALUES ('Lina', '2022-03-14')");
        $lina = (int) $this->pdo->lastInsertId();
        $this->pdo->exec("INSERT INTO vestiaire_enfants_enfants (prenom, actif) VALUES ('Noé', 0)");
        $noe = (int) $this->pdo->lastInsertId();
        $this->pdo->exec("INSERT INTO vestiaire_enfants_enfants (prenom, date_naissance, supprime_le) VALUES ('Zoé', '2020-01-01', '2026-11-30 10:00:00')");
        $zoe = (int) $this->pdo->lastInsertId();
        $this->pdo->exec("INSERT INTO vestiaire_enfants_enfants_foyers (enfant_id, utilisateur_id) VALUES ({$lina}, {$this->maman}), ({$lina}, {$this->papa}), ({$noe}, {$this->papa}), ({$zoe}, {$this->maman})");
        $this->tshirt = 'AAAAAAAAA1';
        $this->bonnet = 'AAAAAAAAA2';
        $this->pdo->exec("INSERT INTO vestiaire_enfants_vetements (code, nom, enfant_id, proprietaire_id, localisation_id, categorie_id) VALUES
            ('{$this->tshirt}', 'T-shirt de Lina', {$lina}, {$this->maman}, {$this->maman}, {$categorie}), ('{$this->bonnet}', 'Bonnet de Noé', {$noe}, {$this->papa}, {$this->papa}, {$categorie})");
        // Lina existe déjà dans Famille, rattachée à la maman seule.
        $this->lina = $this->import()->creer(new EnfantAImporter('Lina', '2022-03-14', comptes: [$this->maman]), null);
    }

    private function import(): ImportEnfantsInterface
    {
        return $this->navigateur()->kernel()->conteneur()->get(ImportEnfantsInterface::class);
    }

    private function reprise(): RepriseEnfants
    {
        return $this->navigateur()->kernel()->conteneur()->get(RepriseEnfants::class);
    }

    private function connecte(string $identifiant, string $ip): Navigateur
    {
        $nav = $this->navigateur(ip: $ip);
        $nav->connecter($identifiant, self::MOT_DE_PASSE);
        $nav->oublierJeton();

        return $nav;
    }

    /** @return list<int> */
    private function rattaches(int $id): array
    {
        return array_map('intval', $this->pdo->query("SELECT utilisateur_id FROM famille_rattachements WHERE enfant_id = {$id} ORDER BY utilisateur_id")->fetchAll(\PDO::FETCH_COLUMN));
    }

    public function testRepriseRapprocheCreeBasculeEtVide(): void
    {
        // Avant la reprise : le Vestiaire lit encore ses enfants, tout le monde voit tout.
        $maman = $this->connecte('maman', '192.0.2.170');
        self::assertStringContainsString('Bonnet de Noé', self::texte($maman->get('/vestiaire-enfants/vetements')->corps()));
        self::assertSame(['total' => 3, 'repris' => 0, 'termine' => false], $this->reprise()->etat());

        $bilan = $this->reprise()->reprendre(null);
        self::assertSame(['traites' => 3, 'crees' => 2, 'rapproches' => 1, 'erreurs' => [], 'termine' => true, 'vides' => 3], $bilan);

        // Rapprochement : Lina garde son identifiant et reçoit le papa ; aucun compte retiré.
        self::assertSame(3, $this->nombre('SELECT COUNT(*) FROM famille_enfants'));
        self::assertSame([$this->maman, $this->papa], $this->rattaches($this->lina));
        $noe = $this->ligne("SELECT * FROM famille_enfants WHERE prenom = 'Noé'");
        $zoe = $this->ligne("SELECT * FROM famille_enfants WHERE prenom = 'Zoé'");
        self::assertSame(0, (int) $noe['actif'], 'archivé recopié');
        self::assertNull($noe['date_naissance']);
        self::assertNotNull($zoe['supprime_le'], 'corbeille recopiée');
        self::assertSame([$this->papa], $this->rattaches((int) $noe['id']));
        $couleurLina = (string) $this->ligne('SELECT couleur FROM famille_enfants WHERE id = ?', [$this->lina])['couleur'];
        self::assertNotSame($couleurLina, $noe['couleur'], 'première couleur libre (celle de Lina est prise)');

        // Vêtements : ils pointent l'enfant du référentiel ; anciennes tables vidées ; bascule.
        self::assertSame($this->lina, $this->nombre('SELECT enfant_ref FROM vestiaire_enfants_vetements WHERE code = ?', [$this->tshirt]));
        self::assertSame((int) $noe['id'], $this->nombre('SELECT enfant_ref FROM vestiaire_enfants_vetements WHERE code = ?', [$this->bonnet]));
        self::assertSame(0, $this->nombre('SELECT COUNT(*) FROM vestiaire_enfants_vetements WHERE enfant_id IS NOT NULL'));
        self::assertSame(0, $this->nombre('SELECT COUNT(*) FROM vestiaire_enfants_enfants'));
        self::assertSame(0, $this->nombre('SELECT COUNT(*) FROM vestiaire_enfants_enfants_foyers'));
        self::assertSame('1', (string) $this->ligne("SELECT JSON_UNQUOTE(valeur) AS v FROM parametres WHERE cle = 'vestiaire_enfants.enfants_repris'")['v']);

        // Journal : une ligne par enfant repris et une pour le vidage, sans prénom.
        self::assertSame(3, $this->nombre("SELECT COUNT(*) FROM journal WHERE entite_type = 'vestiaire_enfants.enfant' AND type_evenement = 'reprise'"));
        self::assertSame(1, $this->nombre("SELECT COUNT(*) FROM journal WHERE entite_type = 'vestiaire_enfants.enfant' AND type_evenement = 'vidage'"));
        $journal = json_encode($this->pdo->query("SELECT entite_code, contexte FROM journal WHERE entite_type IN ('vestiaire_enfants.enfant', 'famille.enfant')")->fetchAll(\PDO::FETCH_ASSOC), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        foreach (['Lina', 'Noé', 'Zoé'] as $prenom) {
            self::assertStringNotContainsString($prenom, $journal);
        }

        // Après : prénoms lus dans Famille ; chacun ne voit que les vêtements des enfants qu'il voit.
        $papa = $this->connecte('papa', '192.0.2.171');
        $fiche = self::texte($papa->get('/vestiaire-enfants/vetements/'.$this->tshirt)->corps());
        self::assertStringContainsString('Lina', $fiche, 'le papa, rattaché par la reprise, voit le vêtement de Lina');
        $maman = $this->connecte('maman', '192.0.2.172');
        self::assertStringNotContainsString('Bonnet de Noé', self::texte($maman->get('/vestiaire-enfants/vetements')->corps()), 'Noé n\'est rattaché qu\'au papa');
        self::assertSame(404, $this->connecte('mamie', '192.0.2.173')->get('/vestiaire-enfants/vetements/'.$this->tshirt)->statut());

        // Idempotente : relancer ne fait plus rien ; la commande le dit et sort en succès.
        self::assertSame(0, $this->reprise()->reprendre(null)['traites']);
        $sortie = [];
        $commande = $this->navigateur()->kernel()->conteneur()->get(ReprendreEnfants::class);
        self::assertSame(0, $commande->executer([], static function (string $ligne) use (&$sortie): void {
            $sortie[] = $ligne;
        }));
        self::assertStringContainsString('Reprise terminée', implode("\n", $sortie));
    }

    public function testEcranDAdministrationRelanceLaReprise(): void
    {
        $gestion = $this->gestionnaire('/admin/vestiaire-enfants');
        // La connexion d'un gestionnaire peut déjà avoir lancé la tâche planifiée.
        $page = self::texte($gestion->get('/admin/vestiaire-enfants')->corps());
        if (str_contains($page, 'Relancer la reprise')) {
            self::assertStringContainsString('0 sur 3 repris', $page);
            $reponse = $gestion->post('/admin/vestiaire-enfants/reprise', [], true, '/admin/vestiaire-enfants');
            self::assertSame(303, $reponse->statut());
        }
        self::assertStringContainsString('repris dans le module Famille', self::texte($gestion->get('/admin/vestiaire-enfants')->corps()));
        self::assertSame(0, $this->nombre('SELECT COUNT(*) FROM vestiaire_enfants_enfants'));
        self::assertSame(403, $this->connecte('maman', '192.0.2.174')->post('/admin/vestiaire-enfants/reprise', [], true, '/vestiaire-enfants')->statut());
    }

    public function testDeuxReprisesNeTournentJamaisEnMemeTemps(): void
    {
        // Une autre exécution (tâche, écran ou commande) tient le verrou : rien n'est repris.
        self::assertSame(1, (int) $this->pdo->query("SELECT GET_LOCK('vestiaire_enfants.reprise', 0)")->fetchColumn());
        try {
            $bilan = $this->reprise()->reprendre(null);
        } finally {
            $this->pdo->query("SELECT RELEASE_LOCK('vestiaire_enfants.reprise')")->fetchColumn();
        }
        self::assertSame(['vestiaire_enfants.reprise.erreurs.en_cours'], $bilan['erreurs']);
        self::assertSame(0, $bilan['traites']);
        self::assertSame(1, $this->nombre('SELECT COUNT(*) FROM famille_enfants'), 'aucune création');

        // Un enfant déjà repris entre-temps est sauté, sans doublon dans Famille.
        $this->pdo->exec("UPDATE vestiaire_enfants_enfants SET famille_enfant_id = {$this->lina} WHERE prenom = 'Lina'");
        $this->pdo->exec("UPDATE vestiaire_enfants_vetements SET enfant_ref = {$this->lina} WHERE code = '{$this->tshirt}'");
        $bilan = $this->reprise()->reprendre(null);
        self::assertSame(2, $bilan['traites']);
        self::assertSame(3, $this->nombre('SELECT COUNT(*) FROM famille_enfants'));
        self::assertTrue($bilan['termine']);
    }

    public function testErreurDImportLaisseLaRepriseInacheveeSansRienPerdre(): void
    {
        // Une date de naissance invraisemblable est refusée par Famille : l'enfant reste à reprendre, rien n'est vidé.
        $this->pdo->exec("UPDATE vestiaire_enfants_enfants SET date_naissance = '1980-01-01' WHERE prenom = 'Noé'");
        $bilan = $this->reprise()->reprendre(null);
        self::assertFalse($bilan['termine']);
        self::assertNotSame([], $bilan['erreurs']);
        self::assertSame(1, $this->nombre('SELECT COUNT(*) FROM vestiaire_enfants_enfants WHERE famille_enfant_id IS NULL'));
        self::assertSame(3, $this->nombre('SELECT COUNT(*) FROM vestiaire_enfants_enfants'), 'rien n\'est vidé');
        self::assertSame(0, $this->nombre("SELECT COUNT(*) FROM parametres WHERE cle = 'vestiaire_enfants.enfants_repris' AND JSON_UNQUOTE(valeur) = '1'"));
        $maman = $this->connecte('maman', '192.0.2.175');
        self::assertStringContainsString('Bonnet', self::texte($maman->get('/vestiaire-enfants/vetements')->corps()), 'le vestiaire fonctionne comme avant');
    }
}
