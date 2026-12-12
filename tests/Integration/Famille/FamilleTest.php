<?php

declare(strict_types=1);

namespace Blobora\Tests\Integration\Famille;

use Blobora\Core\Domain\Enfant\EnfantsInterface;
use Blobora\Core\Domain\Securite\Role;
use Blobora\Core\Infrastructure\Persistence\UtilisateurDepot;
use Blobora\Modules\Famille\Domain\Palette;
use Blobora\Modules\Famille\Module as ModuleFamille;
use Blobora\Tests\Fixtures\ModuleUtiliseEnfants\Module as ModuleUtiliseEnfants;
use Blobora\Tests\Integration\Stock\StockInstalle;
use Blobora\Tests\Support\Images;
use Blobora\Tests\Support\Navigateur;

/**
 * FAM-01 — module Blobora: Famille et contrat du noyau des enfants
 * (modules/famille/SPECIFICATION.md §9, docs/specifications/referentiel-enfants.md, ADR 0056).
 */
final class FamilleTest extends StockInstalle
{
    private int $maman;

    private int $papa;

    private int $mamie;

    private int $lea;

    protected function modulesInstalles(): array
    {
        return [new ModuleFamille(), new ModuleUtiliseEnfants()];
    }

    protected function setUp(): void
    {
        parent::setUp();
        ModuleUtiliseEnfants::$utilises = [];
        $this->maman = $this->creerCompte('maman', Role::Contributeur);
        $this->papa = $this->creerCompte('papa', Role::Contributeur);
        $this->mamie = $this->creerCompte('mamie', Role::Contributeur);
        $this->lea = $this->creerCompte('lea', Role::Lecteur);
    }

    private function connecte(string $identifiant, string $ip, string $page = '/famille'): Navigateur
    {
        $nav = $this->navigateur(ip: $ip);
        $nav->connecter($identifiant, self::MOT_DE_PASSE);
        $nav->oublierJeton();
        $nav->get($page);

        return $nav;
    }

    /** Lina, créée par maman et rattachée à papa. */
    private function lina(Navigateur $maman): int
    {
        $reponse = $maman->post('/famille/enfants', ['prenom' => 'Lina', 'date_naissance' => '2022-03-14', 'couleur' => Palette::COULEURS[4], 'ordre' => '1',
            'comptes' => [(string) $this->papa]], true, '/famille/enfants/nouveau');
        self::assertSame(303, $reponse->statut(), self::texte($reponse->corps()));

        return $this->nombre("SELECT id FROM famille_enfants WHERE prenom = 'Lina'");
    }

    private function version(int $id): int
    {
        return $this->nombre('SELECT version FROM famille_enfants WHERE id = ?', [$id]);
    }

    public function testUnParentGereSesEnfantsEtNeVoitPasCeuxDesAutres(): void
    {
        $maman = $this->connecte('maman', '192.0.2.150');
        $lina = $this->lina($maman);
        self::assertSame([$this->maman, $this->papa], array_map('intval', $this->pdo->query("SELECT utilisateur_id FROM famille_rattachements WHERE enfant_id = {$lina} ORDER BY utilisateur_id")->fetchAll(\PDO::FETCH_COLUMN)), 'la créatrice rattachée d\'office');
        self::assertStringContainsString('Lina', self::texte($maman->get('/famille')->corps()));
        self::assertStringContainsString('4 ans', self::texte($maman->get('/famille/enfants/'.$lina)->corps()));

        // Le journal ne contient aucun prénom ni date de naissance.
        $journal = implode(' ', array_map('json_encode', $this->pdo->query("SELECT * FROM journal WHERE entite_type = 'famille.enfant'")->fetchAll(\PDO::FETCH_ASSOC)));
        self::assertStringContainsString('E-'.$lina, $journal);
        self::assertStringNotContainsString('Lina', $journal);
        self::assertStringNotContainsString('2022-03-14', $journal);

        // Le papa rattaché la voit et la modifie ; la maman ne peut pas se retirer elle-même.
        $papa = $this->connecte('papa', '192.0.2.151', '/famille/enfants/'.$lina.'/modifier');
        self::assertSame(303, $papa->post('/famille/enfants/'.$lina, ['prenom' => 'Lina', 'date_naissance' => '2022-03-14', 'couleur' => Palette::COULEURS[4], 'ordre' => '2',
            'actif' => '1', 'comptes' => [(string) $this->papa, (string) $this->maman], 'version' => (string) $this->version($lina)], true, '/famille/enfants/'.$lina.'/modifier')->statut());
        $maman->get('/famille/enfants/'.$lina.'/modifier');
        self::assertSame(422, $maman->post('/famille/enfants/'.$lina, ['prenom' => 'Lina', 'couleur' => Palette::COULEURS[4], 'actif' => '1',
            'comptes' => [(string) $this->papa], 'version' => (string) $this->version($lina)], true, '/famille/enfants/'.$lina.'/modifier')->statut());
        self::assertSame(409, $maman->post('/famille/enfants/'.$lina, ['prenom' => 'Lina', 'couleur' => Palette::COULEURS[4], 'actif' => '1',
            'comptes' => [(string) $this->maman], 'version' => '1'], true, '/famille/enfants/'.$lina.'/modifier')->statut(), 'verrouillage optimiste');

        // Mamie (autre foyer) : ni dans la liste, ni par adresse, ni par la recherche, ni par le contrat.
        $mamie = $this->connecte('mamie', '192.0.2.152');
        self::assertStringNotContainsString('Lina', self::texte($mamie->get('/famille')->corps()));
        self::assertSame(404, $mamie->get('/famille/enfants/'.$lina)->statut());
        self::assertSame(404, $mamie->get('/famille/enfants/'.$lina.'/modifier')->statut());
        self::assertSame(404, $mamie->post('/famille/enfants/'.$lina.'/corbeille', ['version' => (string) $this->version($lina)], true, '/famille')->statut());
        self::assertStringNotContainsString('Lina', self::texte($mamie->get('/recherche?q=Lin')->corps()));
        self::assertStringContainsString('href="/famille/enfants/'.$lina.'"', $maman->get('/recherche?q=Lin')->corps());
        self::assertSame('/famille/enfants/'.$lina, $maman->get('/recherche?q=lina')->entete('Location'), 'prénom exact : fiche directe');

        $kernel = $maman->kernel();
        $contrat = $kernel->conteneur()->get(EnfantsInterface::class);
        $comptes = $kernel->conteneur()->get(UtilisateurDepot::class);
        $compteMamie = $comptes->parId($this->mamie);
        $compteMaman = $comptes->parId($this->maman);
        self::assertNotNull($compteMamie);
        self::assertNotNull($compteMaman);
        self::assertTrue($contrat->disponible());
        self::assertSame([], $contrat->visibles($compteMamie));
        self::assertNull($contrat->enfant($compteMamie, $lina));
        self::assertSame(['Lina'], array_map(static fn ($e): string => $e->prenom, $contrat->visibles($compteMaman)));
        self::assertTrue($contrat->estRattache($lina, $this->papa));
        self::assertSame('/famille', $contrat->adresseGestion());

        // Un lecteur ne crée pas d'enfant.
        self::assertSame(403, $this->connecte('lea', '192.0.2.153')->get('/famille/enfants/nouveau')->statut());
    }

    public function testLeGestionnaireVoitToutEtChoisitLeCompteDeLEnfant(): void
    {
        $lina = $this->lina($this->connecte('maman', '192.0.2.160'));
        self::assertSame(303, $this->connecte('mamie', '192.0.2.161')->post('/famille/enfants', ['prenom' => 'Noé'], true, '/famille/enfants/nouveau')->statut());
        $noe = $this->nombre("SELECT id FROM famille_enfants WHERE prenom = 'Noé'");

        $gestion = $this->gestionnaire('/admin/famille');
        $page = self::texte($gestion->get('/admin/famille')->corps());
        self::assertStringContainsString('Lina', $page);
        self::assertStringContainsString('Noé', $page);
        self::assertSame(303, $gestion->post('/admin/famille/enfants/'.$lina.'/compte', ['compte' => (string) $this->lea, 'version' => (string) $this->version($lina)], true, '/admin/famille')->statut());
        self::assertSame($this->lea, $this->nombre('SELECT compte_id FROM famille_enfants WHERE id = ?', [$lina]));
        // Un compte n'est celui que d'un seul enfant.
        $gestion->post('/admin/famille/enfants/'.$noe.'/compte', ['compte' => (string) $this->lea, 'version' => (string) $this->version($noe)], true, '/admin/famille');
        self::assertSame(0, $this->nombre('SELECT COUNT(*) FROM famille_enfants WHERE id = ? AND compte_id IS NOT NULL', [$noe]));

        // L'enfant voit sa propre fiche, sans la modifier ; un parent n'accède pas à l'administration.
        $lea = $this->connecte('lea', '192.0.2.162');
        self::assertSame(200, $lea->get('/famille/enfants/'.$lina)->statut());
        self::assertSame(403, $lea->get('/famille/enfants/'.$lina.'/modifier')->statut());
        self::assertSame(404, $lea->get('/famille/enfants/'.$noe)->statut());
        self::assertSame(403, $this->connecte('maman', '192.0.2.163')->get('/admin/famille')->statut());
    }

    public function testCorbeilleRefuseeTantQuUnModuleUtiliseLEnfant(): void
    {
        $maman = $this->connecte('maman', '192.0.2.170');
        $lina = $this->lina($maman);
        ModuleUtiliseEnfants::$utilises = [$lina];
        self::assertStringContainsString('Coffre de test', self::texte($maman->get('/famille/enfants/'.$lina)->corps()), 'liens des modules sur la fiche');
        $maman->get('/famille/enfants/'.$lina.'/modifier');
        $maman->post('/famille/enfants/'.$lina.'/corbeille', ['version' => (string) $this->version($lina)], true, '/famille/enfants/'.$lina.'/modifier');
        self::assertNull($this->ligne('SELECT supprime_le FROM famille_enfants WHERE id = ?', [$lina])['supprime_le'], 'refusée : un module l\'utilise');

        ModuleUtiliseEnfants::$utilises = [];
        $maman->post('/famille/enfants/'.$lina.'/corbeille', ['version' => (string) $this->version($lina)], true, '/famille/enfants/'.$lina.'/modifier');
        self::assertNotNull($this->ligne('SELECT supprime_le FROM famille_enfants WHERE id = ?', [$lina])['supprime_le']);
        self::assertStringNotContainsString('href="/famille/enfants/'.$lina.'"', $maman->get('/famille')->corps(), 'sortie de la liste');

        $gestion = $this->gestionnaire('/corbeille');
        self::assertStringContainsString('Lina', self::texte($gestion->get('/corbeille')->corps()));
        $gestion->post('/corbeille/famille.enfant/'.$lina.'/restaurer', [], true, '/corbeille');
        self::assertNull($this->ligne('SELECT supprime_le FROM famille_enfants WHERE id = ?', [$lina])['supprime_le'], 'restaurée');
        $maman->get('/famille/enfants/'.$lina.'/modifier');
        $maman->post('/famille/enfants/'.$lina.'/corbeille', ['version' => (string) $this->version($lina)], true, '/famille/enfants/'.$lina.'/modifier');
        $gestion->get('/corbeille');
        $gestion->post('/corbeille/famille.enfant/'.$lina.'/supprimer', ['confirmer' => '1'], true, '/corbeille');
        self::assertSame(0, $this->nombre('SELECT COUNT(*) FROM famille_enfants WHERE id = ?', [$lina]), 'supprimée définitivement');
        self::assertSame(0, $this->nombre('SELECT COUNT(*) FROM famille_rattachements WHERE enfant_id = ?', [$lina]));
        self::assertSame(['creation', 'rattachements', 'corbeille', 'restauration', 'corbeille', 'suppression_definitive'], array_column($this->pdo->query(
            "SELECT type_evenement FROM journal WHERE entite_type = 'famille.enfant' AND entite_id = {$lina} ORDER BY id")->fetchAll(\PDO::FETCH_ASSOC), 'type_evenement'));
    }

    public function testLAnonymisationDUnCompteRetireSesRattachements(): void
    {
        $lina = $this->lina($this->connecte('maman', '192.0.2.180'));
        $admin = $this->navigateur(ip: '192.0.2.181');
        $admin->connecter(self::ADMIN, self::MOT_DE_PASSE);
        $admin->get('/admin/utilisateurs/'.$this->papa);
        $admin->post('/admin/utilisateurs/'.$this->papa.'/anonymiser', ['confirmation' => 'ANONYMISER'], true, '/admin/utilisateurs/'.$this->papa);
        self::assertNotNull($this->ligne('SELECT anonymise_le FROM utilisateurs WHERE id = ?', [$this->papa])['anonymise_le']);
        self::assertSame([$this->maman], array_map('intval', $this->pdo->query("SELECT utilisateur_id FROM famille_rattachements WHERE enfant_id = {$lina}")->fetchAll(\PDO::FETCH_COLUMN)));
        self::assertSame(1, $this->nombre("SELECT COUNT(*) FROM journal WHERE entite_type = 'famille.enfant' AND type_evenement = 'rattachements' AND contexte LIKE '%anonymisation%'"));
    }

    public function testUnCompteAnonymiseModuleDesactiveEstDetacheEnsuite(): void
    {
        $lina = $this->lina($this->connecte('maman', '192.0.2.185'));
        // Anonymisation pendant que Famille est désactivé : la suite du module n'est pas appelée.
        $this->pdo->prepare('UPDATE utilisateurs SET anonymise_le = UTC_TIMESTAMP(), actif = 0 WHERE id = ?')->execute([$this->papa]);
        $kernel = $this->navigateur(ip: '192.0.2.186')->kernel();
        $contrat = $kernel->conteneur()->get(EnfantsInterface::class);
        self::assertFalse($contrat->estRattache($lina, $this->papa), 'ignoré à la lecture');
        $tache = $kernel->conteneur()->get(\Blobora\Modules\Famille\Taches\RattrapageAnonymisations::class);
        self::assertStringContainsString('1 compte anonymisé', $tache->executer()->texte);
        self::assertSame([$this->maman], array_map('intval', $this->pdo->query("SELECT utilisateur_id FROM famille_rattachements WHERE enfant_id = {$lina}")->fetchAll(\PDO::FETCH_COLUMN)));
        self::assertStringContainsString('Aucun', $tache->executer()->texte);
    }

    public function testLaPhotoNEstServieQuAuxComptesQuiVoientLEnfant(): void
    {
        $maman = $this->connecte('maman', '192.0.2.190');
        $lina = $this->lina($maman);
        $sources = $this->racine->chemin.'/sources';
        mkdir($sources);
        $maman->get('/famille/enfants/'.$lina.'/modifier');
        $reponse = $maman->televerser('/famille/enfants/'.$lina, ['prenom' => 'Lina', 'couleur' => Palette::COULEURS[4], 'actif' => '1', 'comptes' => [(string) $this->maman, (string) $this->papa],
            'version' => (string) $this->version($lina)], ['photo' => Images::jpegAvecGps($sources, 1200, 900)], '/famille/enfants/'.$lina.'/modifier');
        self::assertSame(303, $reponse->statut(), self::texte($reponse->corps()));
        $miniature = $maman->get('/famille/enfants/'.$lina.'/miniature');
        self::assertSame(200, $miniature->statut());
        self::assertStringStartsWith('image/', (string) $miniature->entete('Content-Type'));
        self::assertStringNotContainsString('GPS', $maman->get('/famille/enfants/'.$lina.'/photo')->corps(), 'métadonnées retirées');
        self::assertStringNotContainsString('/media/', $maman->get('/famille/enfants/'.$lina)->corps(), 'l\'adresse du fichier n\'est jamais montrée');
        self::assertSame(404, $this->connecte('mamie', '192.0.2.191')->get('/famille/enfants/'.$lina.'/miniature')->statut());
        self::assertNotSame(200, $this->navigateur(ip: '192.0.2.192')->get('/famille/enfants/'.$lina.'/miniature')->statut(), 'jamais publique');
    }

    public function testSansModuleFamilleLeContratEstVide(): void
    {
        $nav = $this->navigateur([], '192.0.2.195');
        $contrat = $nav->kernel()->conteneur()->get(EnfantsInterface::class);
        self::assertFalse($contrat->disponible());
        self::assertNull($contrat->adresseGestion());
    }

    public function testDemonstrationChargeeEtSupprimeeSansToucherAuReel(): void
    {
        $admin = $this->navigateur(ip: '192.0.2.198');
        $admin->connecter(self::ADMIN, self::MOT_DE_PASSE);
        $admin->oublierJeton();
        $charge = $admin->post('/admin/demo/charger', [], true, '/admin/demo');
        self::assertSame(200, $charge->statut(), self::texte($charge->corps()));
        self::assertSame(2, $this->nombre('SELECT COUNT(*) FROM famille_enfants WHERE is_demo = 1'));
        self::assertSame(0, $this->nombre('SELECT COUNT(*) FROM famille_enfants WHERE is_demo = 0'));
        self::assertSame(4, $this->nombre('SELECT COUNT(*) FROM famille_rattachements'));
        $admin->get('/admin/demo');
        $admin->post('/admin/demo/supprimer', ['confirmer' => '1'], true, '/admin/demo');
        self::assertSame(0, $this->nombre('SELECT COUNT(*) FROM famille_enfants'));
        self::assertSame(0, $this->nombre('SELECT COUNT(*) FROM famille_rattachements'));
    }
}
