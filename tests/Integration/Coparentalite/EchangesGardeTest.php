<?php

declare(strict_types=1);

namespace Blobora\Tests\Integration\Coparentalite;

use Blobora\Core\Domain\Securite\Role;
use Blobora\Modules\Coparentalite\Module as ModuleCoparentalite;
use Blobora\Modules\Famille\Module as ModuleFamille;
use Blobora\Tests\Support\Navigateur;
use Blobora\Tests\Support\PortailInstalle;

final class EchangesGardeTest extends PortailInstalle
{
    private int $mere;

    private int $pere;

    private int $compteEnfant;

    private int $enfant;

    protected function modulesInstalles(): array
    {
        return [new ModuleFamille(), new ModuleCoparentalite()];
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->mere = $this->creerCompte('mere', Role::Contributeur);
        $this->pere = $this->creerCompte('pere', Role::Contributeur);
        $this->compteEnfant = $this->creerCompte('lea', Role::Lecteur);
        $this->enfant = $this->creerEnfant();
        $mere = $this->connecte('mere', '192.0.2.160', '/coparentalite/enfants/'.$this->enfant);
        $reponse = $mere->post('/coparentalite/enfants/'.$this->enfant, [
            'version' => '0', 'parent_a_compte_id' => (string) $this->mere, 'parent_a_libelle' => 'Mère',
            'parent_b_compte_id' => (string) $this->pere, 'parent_b_libelle' => 'Père', 'date_debut' => '2027-01-01',
            'heure_passage' => '16:45', 'lieu_passage' => 'École', 'zone_scolaire' => 'A', 'departement' => '',
            'rythme' => 'semaine_semaine', 'durees' => '', 'parent_debut' => 'a', 'vacances_mode' => 'aucun',
            'vacances_parent_debut' => 'a', 'vacances_dates' => '',
        ], true, '/coparentalite/enfants/'.$this->enfant);
        self::assertSame(303, $reponse->statut(), $reponse->corps());
    }

    public function testContrepropositionNeChangeRienAvantAcceptationEtGardeUneTrace(): void
    {
        $mere = $this->connecte('mere', '192.0.2.161', '/coparentalite/enfants/'.$this->enfant);
        $propose = $mere->post('/coparentalite/enfants/'.$this->enfant.'/propositions', [
            'date_debut' => '2027-01-10', 'date_fin' => '2027-01-11', 'parent_garde' => 'b', 'commentaire' => 'Échange demandé.',
        ], true, '/coparentalite/enfants/'.$this->enfant);
        self::assertSame(303, $propose->statut(), $propose->corps());
        self::assertSame(0, $this->nombre('SELECT COUNT(*) FROM coparentalite_exceptions WHERE enfant_id = ?', [$this->enfant]));

        $pere = $this->connecte('pere', '192.0.2.162', '/coparentalite/enfants/'.$this->enfant);
        $idInitial = $this->nombre('SELECT id FROM coparentalite_propositions WHERE enfant_id = ?', [$this->enfant]);
        $contre = $pere->post('/coparentalite/enfants/'.$this->enfant.'/propositions/'.$idInitial, [
            'action' => 'contreproposer', 'date_debut' => '2027-01-12', 'date_fin' => '2027-01-13', 'parent_garde' => 'a', 'commentaire' => 'Autres dates.',
        ], true, '/coparentalite/enfants/'.$this->enfant);
        self::assertSame(303, $contre->statut(), $contre->corps());
        self::assertSame(0, $this->nombre('SELECT COUNT(*) FROM coparentalite_exceptions WHERE enfant_id = ?', [$this->enfant]));
        self::assertSame('contre_proposee', $this->ligne('SELECT statut FROM coparentalite_propositions WHERE id = ?', [$idInitial])['statut']);

        $idContre = $this->nombre('SELECT id FROM coparentalite_propositions WHERE proposition_parent_id = ?', [$idInitial]);
        $mere->get('/coparentalite/enfants/'.$this->enfant);
        $accepte = $mere->post('/coparentalite/enfants/'.$this->enfant.'/propositions/'.$idContre, ['action' => 'accepter'], true, '/coparentalite/enfants/'.$this->enfant);
        self::assertSame(303, $accepte->statut(), $accepte->corps());
        self::assertSame(2, $this->nombre('SELECT COUNT(*) FROM coparentalite_exceptions WHERE enfant_id = ?', [$this->enfant]));
        self::assertSame('acceptee', $this->ligne('SELECT statut FROM coparentalite_propositions WHERE id = ?', [$idContre])['statut']);
        self::assertSame(['proposee', 'contreproposee', 'contreproposition_creee', 'accepter'], array_map('strval', $this->pdo->query('SELECT action FROM coparentalite_decisions ORDER BY id')->fetchAll(\PDO::FETCH_COLUMN)));
        $journal = json_encode($this->pdo->query("SELECT * FROM journal WHERE entite_type = 'coparentalite.proposition'")->fetchAll(\PDO::FETCH_ASSOC), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        self::assertStringNotContainsString('Échange demandé', $journal);
        self::assertStringNotContainsString('Autres dates', $journal);
    }

    public function testCompteEnfantEstFermeParDefautEtLePartageNExposePasLesEchanges(): void
    {
        $enfant = $this->connecte('lea', '192.0.2.163', '/coparentalite');
        self::assertSame(404, $enfant->get('/coparentalite/enfants/'.$this->enfant)->statut());
        self::assertSame(404, $enfant->get('/coparentalite/enfants/'.$this->enfant.'/export.ics?annee=2027')->statut());
        self::assertSame(404, $enfant->get('/coparentalite/enfants/'.$this->enfant.'/export.pdf?annee=2027')->statut());

        $mere = $this->connecte('mere', '192.0.2.164', '/coparentalite/enfants/'.$this->enfant);
        $maj = $mere->post('/coparentalite/enfants/'.$this->enfant, [
            'version' => '1', 'parent_a_compte_id' => (string) $this->mere, 'parent_a_libelle' => 'Mère',
            'parent_b_compte_id' => (string) $this->pere, 'parent_b_libelle' => 'Père', 'date_debut' => '2027-01-01',
            'heure_passage' => '16:45', 'lieu_passage' => 'École', 'zone_scolaire' => 'A', 'departement' => '',
            'rythme' => 'semaine_semaine', 'durees' => '', 'parent_debut' => 'a', 'vacances_mode' => 'aucun',
            'vacances_parent_debut' => 'a', 'vacances_dates' => '', 'partage_compte_enfant' => '1',
        ], true, '/coparentalite/enfants/'.$this->enfant);
        self::assertSame(303, $maj->statut(), $maj->corps());
        $mere->post('/coparentalite/enfants/'.$this->enfant.'/propositions', [
            'date_debut' => '2027-01-10', 'date_fin' => '2027-01-11', 'parent_garde' => 'b', 'commentaire' => 'Note privée.',
        ], true, '/coparentalite/enfants/'.$this->enfant);

        $page = $enfant->get('/coparentalite/enfants/'.$this->enfant);
        self::assertSame(200, $page->statut());
        self::assertStringContainsString('Répartition annuelle', $page->corps());
        self::assertStringNotContainsString('Note privée.', $page->corps());
        self::assertStringNotContainsString('Propositions d’échange', $page->corps());
        $export = $enfant->get('/coparentalite/enfants/'.$this->enfant.'/export.ics?annee=2027');
        self::assertSame(200, $export->statut());
        self::assertSame('text/calendar; charset=utf-8; method=PUBLISH', $export->entete('Content-Type'));
        self::assertStringNotContainsString('Lina', $export->corps());
        $pdf = $enfant->get('/coparentalite/enfants/'.$this->enfant.'/export.pdf?annee=2027');
        self::assertSame(200, $pdf->statut(), $pdf->corps());
        self::assertSame('application/pdf', $pdf->entete('Content-Type'));
        self::assertStringContainsString('attachment; filename="planning-garde-2027.pdf"', $pdf->entete('Content-Disposition'));
        self::assertStringStartsWith('%PDF-', $pdf->corps());
        self::assertStringContainsString('/StructTreeRoot', $pdf->corps());
        self::assertStringContainsString('/Lang', $pdf->corps());

        $pmd = $enfant->get('/coparentalite/enfants/'.$this->enfant.'/export.pmd?annee=2027');
        self::assertSame(200, $pmd->statut());
        self::assertSame('text/markdown; charset=utf-8', $pmd->entete('Content-Type'));
        self::assertStringContainsString('attachment; filename="planning-garde-2027.pmd"', $pmd->entete('Content-Disposition'));
        self::assertStringStartsWith("%PMD-0.1\n", $pmd->corps());
        self::assertStringEndsWith("%PMD:end\n", $pmd->corps());
        self::assertStringNotContainsString('Lina', $pmd->corps());
        $pmdAvecNom = $enfant->get('/coparentalite/enfants/'.$this->enfant.'/export.pmd?annee=2027&inclure_nom_enfant=1');
        self::assertSame(200, $pmdAvecNom->statut());
        self::assertStringContainsString('Lina', $pmdAvecNom->corps());
    }

    public function testLesFormulairesDEchangeReçoiventLeJetonEtLaValidationGardeSonContexte(): void
    {
        $mere = $this->connecte('mere', '192.0.2.165', '/coparentalite/enfants/'.$this->enfant);
        $page = $mere->get('/coparentalite/enfants/'.$this->enfant);
        self::assertSame(200, $page->statut());
        self::assertMatchesRegularExpression('/name="_csrf" value="[a-f0-9]{64}"/', $page->corps());
        self::assertGreaterThanOrEqual(2, substr_count($page->corps(), 'name="_csrf"'), 'le formulaire des échanges doit aussi recevoir le jeton');

        $invalide = $mere->post('/coparentalite/enfants/'.$this->enfant, [
            'version' => '1', 'parent_a_compte_id' => (string) $this->mere, 'parent_a_libelle' => 'Mère',
            'parent_b_compte_id' => (string) $this->pere, 'parent_b_libelle' => 'Père', 'date_debut' => '',
            'heure_passage' => '16:45', 'lieu_passage' => 'École', 'zone_scolaire' => 'A', 'departement' => '',
            'rythme' => 'semaine_semaine', 'durees' => '', 'parent_debut' => 'a', 'vacances_mode' => 'aucun',
            'vacances_parent_debut' => 'a', 'vacances_dates' => '',
        ], true, '/coparentalite/enfants/'.$this->enfant);
        self::assertSame(422, $invalide->statut(), $invalide->corps());
        self::assertStringContainsString('name="partage_compte_enfant"', $invalide->corps());
        self::assertMatchesRegularExpression('/name="_csrf" value="[a-f0-9]{64}"/', $invalide->corps());
        self::assertStringContainsString('Propositions d’échange', $invalide->corps());
    }

    private function creerEnfant(): int
    {
        $this->pdo->prepare('INSERT INTO famille_enfants (prenom, couleur, compte_id, cree_par) VALUES (?, ?, ?, ?)')->execute(['Lina', '#7B61A8', $this->compteEnfant, $this->mere]);
        $id = (int) $this->pdo->lastInsertId();
        $this->pdo->prepare('INSERT INTO famille_rattachements (enfant_id, utilisateur_id) VALUES (?, ?), (?, ?)')->execute([$id, $this->mere, $id, $this->pere]);

        return $id;
    }

    private function connecte(string $identifiant, string $ip, string $page = '/'): Navigateur
    {
        $nav = $this->navigateur(ip: $ip);
        $nav->connecter($identifiant, self::MOT_DE_PASSE);
        $nav->oublierJeton();
        $nav->get($page);

        return $nav;
    }

    /** @param list<mixed> $parametres */
    private function nombre(string $sql, array $parametres = []): int
    {
        $requete = $this->pdo->prepare($sql);
        $requete->execute($parametres);

        return (int) $requete->fetchColumn();
    }

    /**
     * @param list<mixed> $parametres
     *
     * @return array<string, mixed>
     */
    private function ligne(string $sql, array $parametres = []): array
    {
        $requete = $this->pdo->prepare($sql);
        $requete->execute($parametres);
        $ligne = $requete->fetch(\PDO::FETCH_ASSOC);

        return \is_array($ligne) ? $ligne : [];
    }
}
