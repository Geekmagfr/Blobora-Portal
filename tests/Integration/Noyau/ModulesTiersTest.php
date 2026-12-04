<?php

declare(strict_types=1);

namespace Blobora\Tests\Integration\Noyau;

use Blobora\Core\Infrastructure\Catalogue\SignatureCatalogue;
use Blobora\Core\Infrastructure\Catalogue\SignatureModule;
use Blobora\Core\Kernel\Console\Console;
use Blobora\Core\Kernel\Module\ModuleInterface;
use Blobora\Modules\Aide\Module as ModuleAide;
use Blobora\Modules\Caisse\Module as ModuleCaisse;
use Blobora\Modules\Stock\Module as ModuleStock;
use Blobora\Tests\Support\Navigateur;
use Blobora\Tests\Support\PortailInstalle;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;

/**
 * Phase 43 — modules d'autres auteurs (ADR 0037, docs/specifications/modules.md §4), panneau Détails (§6)
 * et actions par lot (§7.4). Le module d'exemple est tests/Fixtures/extensions/parrainage.
 */
final class ModulesTiersTest extends PortailInstalle
{
    private const PHRASE = 'phrase secrète des tests de modules';

    private string $extension;

    protected function setUp(): void
    {
        parent::setUp();
        $this->extension = $this->racine->chemin.'/extensions/parrainage';
        self::copier(\dirname(__DIR__, 2).'/Fixtures/extensions/parrainage', $this->extension);
    }

    /** @return list<ModuleInterface> */
    protected function modulesInstalles(): array
    {
        return [new ModuleStock(), new ModuleCaisse(), new ModuleAide()];
    }

    private static function copier(string $source, string $cible): void
    {
        mkdir($cible, 0o777, true);
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($source, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::SELF_FIRST) as $element) {
            $chemin = $cible.substr($element->getPathname(), \strlen($source));
            $element->isDir() ? mkdir($chemin) : copy($element->getPathname(), $chemin);
        }
    }

    private function admin(): Navigateur
    {
        $admin = $this->navigateur();
        $admin->connecter(self::ADMIN, self::MOT_DE_PASSE);

        return $admin;
    }

    private function carte(Navigateur $admin, string $id): string
    {
        $page = $admin->get('/admin/parametres/modules')->corps();
        self::assertSame(1, preg_match('#<li class="module[^"]*" id="module-'.$id.'">.*?</li>\s*(?=<li class="module|</ul>)#s', $page, $m), 'carte '.$id);

        return $m[0];
    }

    private function journal(string $type): int
    {
        $requete = $this->pdo->prepare("SELECT COUNT(*) FROM journal WHERE entite_type = 'module' AND type_evenement = ?");
        $requete->execute([$type]);

        return (int) $requete->fetchColumn();
    }

    private function accepter(Navigateur $admin): void
    {
        $admin->get('/admin/parametres/modules/parrainage/accepter');
        $reponse = $admin->post('/admin/parametres/modules/parrainage/accepter', ['comprends' => '1', 'mot_de_passe' => self::MOT_DE_PASSE], true, '/admin/parametres/modules/parrainage/accepter');
        self::assertSame('/admin/parametres/modules/parrainage/activer', $reponse->entete('Location'));
    }

    public function testUnModuleNonAccepteEstPresenteSansExecuterSonCode(): void
    {
        $admin = $this->admin();
        $carte = $this->carte($admin, 'parrainage');
        foreach (['Parrainage', 'Associer un nouvel adhérent à un parrain', 'La Rustine', 'Version 0.3.0', 'Non vérifié', 'pas encore accepté',
            'href="/admin/parametres/modules/parrainage/accepter"', '<svg class="icone-module"', 'href="https://larustine.example/parrainage"'] as $attendu) {
            self::assertStringContainsString($attendu, $carte, $attendu);
        }
        self::assertStringNotContainsString('Officiel', $carte);
        self::assertFalse(class_exists('Rustine\Parrainage\Module', false), 'aucun fichier PHP du module n\'a été lu');
        self::assertSame(404, $admin->get('/parrainage')->statut());
        self::assertSame(303, $admin->get('/admin/parametres/modules/parrainage/activer')->statut(), 'activer renvoie vers l\'acceptation');

        $details = $admin->get('/admin/parametres/modules/parrainage/details')->corps();
        self::assertStringContainsString('Module d&#039;exemple des tests', $details, 'description longue du manifeste');
        self::assertStringContainsString('pas encore été accepté', $details);
        self::assertStringContainsString('<strong>Version 0.2.0</strong> <span class="notes-version__date">(02/10/2026)</span>', $details, 'notes lues sans exécuter le module');

        $lot = $admin->get('/admin/parametres/modules/lot?action=activer&ids[]=parrainage')->statut();
        self::assertSame(303, $lot, 'lot vide : le module tiers non accepté est écarté');
    }

    public function testAcceptationAvecMotDePassePuisActivation(): void
    {
        $admin = $this->admin();
        $page = $admin->get('/admin/parametres/modules/parrainage/accepter')->corps();
        self::assertStringContainsString('tous les droits du portail', $page);
        self::assertSame(422, $admin->post('/admin/parametres/modules/parrainage/accepter', ['mot_de_passe' => self::MOT_DE_PASSE], true, '/admin/parametres/modules/parrainage/accepter')->statut(), 'case non cochée');
        self::assertSame(422, $admin->post('/admin/parametres/modules/parrainage/accepter', ['comprends' => '1', 'mot_de_passe' => 'faux'], true, '/admin/parametres/modules/parrainage/accepter')->statut(), 'mauvais mot de passe');
        self::assertSame(0, $this->journal('module_tiers_accepte'));

        $this->accepter($admin);
        self::assertSame(1, $this->journal('module_tiers_accepte'));
        $confirmation = $admin->get('/admin/parametres/modules/parrainage/activer')->corps();
        self::assertStringContainsString('ajoute des tables à la base', $confirmation);
        self::assertStringContainsString('Activer Parrainage ?', $confirmation, 'module accepté mais inactif : ses traductions sont chargées');
        self::assertSame('/mise-a-jour', $admin->post('/admin/parametres/modules/parrainage/activer', [], true, '/admin/parametres/modules/parrainage/activer')->entete('Location'));

        $sortie = fopen('php://memory', 'w+');
        self::assertIsResource($sortie);
        self::assertSame(0, (new Console($this->navigateur()->kernel(), $sortie, $sortie))->executer(['migrate']));
        self::assertTrue($this->pdo->query("SHOW TABLES LIKE 'parrainage_liens'")->rowCount() > 0, 'migration du module tiers, depuis son propre dossier');

        $accueil = $admin->get('/parrainage');
        self::assertSame(200, $accueil->statut());
        self::assertSame('Bienvenue dans le parrainage.', $accueil->corps(), 'traductions lues dans extensions/parrainage/translations');
        $carte = $this->carte($admin, 'parrainage');
        self::assertStringContainsString('Actif', $carte);
        self::assertStringContainsString('Gestionnaires et administrateurs', $carte, 'accès calculé depuis la matrice du module tiers');
    }

    public function testUneNouvelleVersionDoitEtreAccepteeDeNouveau(): void
    {
        $admin = $this->admin();
        $this->accepter($admin);
        $manifeste = (string) file_get_contents($this->extension.'/module.json');
        file_put_contents($this->extension.'/module.json', str_replace('"0.3.0"', '"0.4.0"', $manifeste));

        $carte = $this->carte($admin, 'parrainage');
        self::assertStringContainsString('Nouvelle version 0.4.0 (version acceptée : 0.3.0)', $carte);
        self::assertStringContainsString('href="/admin/parametres/modules/parrainage/accepter"', $carte);
        self::assertSame(404, $admin->get('/parrainage')->statut());
    }

    public function testSignatureEtAuteursDeConfiance(): void
    {
        $paire = SignatureCatalogue::generer(self::PHRASE);
        file_put_contents($this->extension.'/'.SignatureModule::FICHIER, SignatureModule::signer($this->extension, 'parrainage', '0.3.0', $paire['fichier'], self::PHRASE));
        $admin = $this->admin();
        self::assertStringContainsString('Non vérifié', $this->carte($admin, 'parrainage'));
        self::assertStringContainsString('clé que vous n&#039;avez pas approuvée', $admin->get('/admin/parametres/modules/parrainage/details')->corps());

        $admin->get('/admin/parametres/modules/auteurs');
        self::assertSame(422, $admin->post('/admin/parametres/modules/auteurs', ['nom' => 'La Rustine', 'cle_publique' => 'pas-une-cle'], true, '/admin/parametres/modules/auteurs')->statut());
        self::assertSame(303, $admin->post('/admin/parametres/modules/auteurs', ['nom' => 'La Rustine', 'cle_publique' => $paire['cle_publique']], true, '/admin/parametres/modules/auteurs')->statut());
        self::assertStringContainsString(SignatureCatalogue::empreinte($paire['cle_publique']), $admin->get('/admin/parametres/modules/auteurs')->corps());
        $carte = $this->carte($admin, 'parrainage');
        self::assertStringContainsString('Vérifié', $carte);
        self::assertStringNotContainsString('Non vérifié', $carte);
        self::assertStringContainsString('signés par La Rustine', $admin->get('/admin/parametres/modules/parrainage/accepter')->corps());

        // Un fichier modifié après la signature : la confiance tombe.
        file_put_contents($this->extension.'/src/Http/Accueil.php', "\n// ajout\n", FILE_APPEND);
        self::assertStringContainsString('Non vérifié', $this->carte($admin, 'parrainage'));

        $id = (int) $this->pdo->query('SELECT id FROM modules_auteurs_confiance')->fetchColumn();
        $admin->get('/admin/parametres/modules/auteurs');
        self::assertSame(303, $admin->post('/admin/parametres/modules/auteurs/'.$id.'/retirer', [], true, '/admin/parametres/modules/auteurs')->statut());
        self::assertSame(1, $this->journal('auteur_approuve'));
        self::assertSame(1, $this->journal('auteur_retire'));
    }

    public function testDetailsDUnModuleOfficiel(): void
    {
        $admin = $this->admin();
        $page = $admin->get('/admin/parametres/modules/caisse/details');
        self::assertSame(200, $page->statut());
        foreach (['Détails du module Caisse', 'AGPL-3.0-or-later', 'Officiel', 'Ce que le module ajoute', 'Encaisser', 'tables préfixées « caisse_ »',
            'appliquée(s), 0 en attente', 'Services extérieurs contactés : Paheko', '<th scope="col">Bénévole</th>'] as $attendu) {
            self::assertStringContainsString($attendu, $page->corps(), $attendu);
        }
        self::assertStringContainsString('Notes de version <span class="module-details__compte">(10)</span>', $page->corps(), 'notes de version propres au module (phase 44)');
        self::assertMatchesRegularExpression('#<strong>Version 1\.6\.0</strong> <span class="notes-version__date">\(28/11/2026\)</span> — Devient un module de Blobora#u', $page->corps());
        self::assertStringContainsString('<strong>Version 1.0.0</strong> <span class="notes-version__date">(27/11/2026)</span> — Encaissements numérotés', $page->corps());
        $fragment = $admin->get('/admin/parametres/modules/caisse/details?fragment=1')->corps();
        self::assertStringStartsWith('<div class="module-details">', trim($fragment), 'fragment pour la boîte de dialogue');
        self::assertStringContainsString('data-modules-details', $admin->get('/admin/parametres/modules')->corps());
    }

    public function testActionsParLot(): void
    {
        $admin = $this->admin();
        $confirmation = $admin->get('/admin/parametres/modules/lot?action=desactiver&ids[]=caisse&ids[]=stock');
        self::assertSame(200, $confirmation->statut());
        self::assertStringContainsString('Désactiver 2 module(s) ?', $confirmation->corps());
        self::assertStringContainsString('Encaisser', $confirmation->corps(), 'conséquences réunies');
        $reponse = $admin->post('/admin/parametres/modules/lot', ['action' => 'desactiver', 'ids' => ['caisse', 'stock']], true, '/admin/parametres/modules/lot?action=desactiver&ids[]=caisse&ids[]=stock');
        self::assertSame(303, $reponse->statut());
        self::assertSame(['aide'], json_decode((string) $this->pdo->query("SELECT valeur FROM parametres WHERE cle = 'modules.actifs'")->fetchColumn(), true));

        $admin->get('/admin/parametres/modules/lot?action=activer&ids[]=caisse&ids[]=stock');
        $admin->post('/admin/parametres/modules/lot', ['action' => 'activer', 'ids' => ['caisse', 'stock']], true, '/admin/parametres/modules/lot?action=activer&ids[]=caisse&ids[]=stock');
        self::assertEqualsCanonicalizing(['aide', 'caisse', 'stock'], json_decode((string) $this->pdo->query("SELECT valeur FROM parametres WHERE cle = 'modules.actifs'")->fetchColumn(), true));
    }

    /** Processus à part : la classe du module d'exemple, déjà chargée par un autre test, pointerait vers son dossier temporaire. */
    #[RunInSeparateProcess]
    public function testMiseAJourDepuisLeCatalogueDeLAuteur(): void
    {
        $admin = $this->admin();
        $this->accepter($admin);
        // Catalogue de l'auteur mémorisé par la tâche quotidienne (source = le module).
        $this->pdo->prepare('INSERT INTO catalogue_versions (composant, source, version, noyau, nouveautes, archive, sha256, taille, officiel, verifie_le) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 0, UTC_TIMESTAMP())')
            ->execute(['parrainage', 'parrainage', '0.4.0', '>=1.13 <2', 'Relances des parrains.', 'https://larustine.example/parrainage-0.4.0.zip', str_repeat('c', 64), 2000]);

        $carte = $this->carte($admin, 'parrainage');
        self::assertStringContainsString('/admin/parametres/modules/mise-a-jour?composants=parrainage', $carte, 'bouton Mettre à jour sur la carte du module accepté');

        $page = $admin->get('/admin/parametres/modules/mise-a-jour?composants=parrainage');
        self::assertSame(200, $page->statut());
        self::assertStringContainsString('en dehors du projet Blobora', $page->corps());
        // La clé du module n'est pas approuvée (manifeste sans clé) : la mise à jour est bloquée et expliquée.
        self::assertStringContainsString('n&#039;est plus approuvée', $page->corps());
        self::assertStringNotContainsString('name="comprends"', $page->corps());

        // Lancer sans la case : refusé, rien n'est lancé.
        $refus = $admin->post('/admin/parametres/modules/mise-a-jour', ['composants' => 'parrainage', 'mot_de_passe' => self::MOT_DE_PASSE], true, '/admin/parametres/modules/mise-a-jour?composants=parrainage');
        self::assertSame(422, $refus->statut());
        self::assertStringContainsString('Cochez la case', $refus->corps());
        self::assertFileDoesNotExist($this->racine->chemin.'/var/mises-a-jour/en-cours.json');
    }
}
