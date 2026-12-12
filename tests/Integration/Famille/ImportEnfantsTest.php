<?php

declare(strict_types=1);

namespace Blobora\Tests\Integration\Famille;

use Blobora\Core\Domain\Enfant\EnfantAImporter;
use Blobora\Core\Domain\Enfant\ImportEnfantsInterface;
use Blobora\Core\Domain\Enfant\ImportRefuse;
use Blobora\Core\Domain\Securite\Role;
use Blobora\Modules\Famille\Domain\Palette;
use Blobora\Modules\Famille\Module as ModuleFamille;
use Blobora\Tests\Integration\Stock\StockInstalle;

/**
 * CORE-66 — contrat d'import des enfants fourni par Famille (ADR 0057,
 * docs/specifications/reprise-enfants-vestiaire.md §2 et §3.2).
 */
final class ImportEnfantsTest extends StockInstalle
{
    private int $maman;

    private int $papa;

    private int $mamie;

    protected function modulesInstalles(): array
    {
        return [new ModuleFamille()];
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->maman = $this->creerCompte('maman', Role::Contributeur);
        $this->papa = $this->creerCompte('papa', Role::Contributeur);
        $this->mamie = $this->creerCompte('mamie', Role::Contributeur);
    }

    private function import(): ImportEnfantsInterface
    {
        return $this->navigateur()->kernel()->conteneur()->get(ImportEnfantsInterface::class);
    }

    /** @return list<int> */
    private function rattaches(int $id): array
    {
        return array_map('intval', $this->pdo->query("SELECT utilisateur_id FROM famille_rattachements WHERE enfant_id = {$id} ORDER BY utilisateur_id")->fetchAll(\PDO::FETCH_COLUMN));
    }

    public function testCreerRecopieEtatCorbeilleDemoEtComptesEtJournaliseSansPrenom(): void
    {
        $import = $this->import();
        self::assertTrue($import->disponible());
        $occupee = Palette::COULEURS[0];
        $this->pdo->exec("INSERT INTO famille_enfants (prenom, couleur) VALUES ('Déjà là', '{$occupee}')");
        $this->pdo->exec("UPDATE utilisateurs SET anonymise_le = UTC_TIMESTAMP() WHERE id = {$this->mamie}");

        $id = $import->creer(new EnfantAImporter('  Chloé ', '2021-05-02', null, false, new \DateTimeImmutable('2026-11-30 10:00:00', new \DateTimeZone('UTC')), true,
            [$this->maman, $this->papa, $this->mamie, 999999]), null);

        $ligne = $this->pdo->query("SELECT * FROM famille_enfants WHERE id = {$id}")->fetch(\PDO::FETCH_ASSOC);
        self::assertSame('Chloé', $ligne['prenom']);
        self::assertSame('2021-05-02', $ligne['date_naissance']);
        self::assertSame(Palette::COULEURS[1], $ligne['couleur'], 'première couleur libre');
        self::assertSame(0, (int) $ligne['actif']);
        self::assertSame(1, (int) $ligne['is_demo']);
        self::assertSame('2026-11-30 10:00:00', $ligne['supprime_le'], 'corbeille conservée');
        self::assertNull($ligne['cree_par'], 'tâche planifiée : pas d\'auteur');
        self::assertSame([$this->maman, $this->papa], $this->rattaches($id), 'comptes anonymisés ou inexistants ignorés');

        $journal = $this->pdo->query("SELECT type_evenement, entite_code, contexte FROM journal WHERE entite_type = 'famille.enfant' AND entite_id = {$id}")->fetchAll(\PDO::FETCH_ASSOC);
        self::assertCount(1, $journal);
        self::assertSame('import', $journal[0]['type_evenement']);
        self::assertSame('E-'.$id, $journal[0]['entite_code']);
        self::assertStringNotContainsString('Chlo', json_encode($journal, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE));
        self::assertStringNotContainsString('2021-05-02', (string) $journal[0]['contexte']);
    }

    public function testCreerRefuseUneSaisieInvalideSansRienEcrire(): void
    {
        $import = $this->import();
        foreach ([
            'famille.import.erreurs.prenom' => new EnfantAImporter('   ', null),
            'famille.import.erreurs.naissance' => new EnfantAImporter('Lina', '2999-01-01'),
            'famille.import.erreurs.couleur' => new EnfantAImporter('Lina', null, '#123456'),
        ] as $cle => $enfant) {
            try {
                $import->creer($enfant, null);
                self::fail('refus attendu : '.$cle);
            } catch (ImportRefuse $e) {
                self::assertSame($cle, $e->cle);
            }
        }
        self::assertSame(0, $this->nombre('SELECT COUNT(*) FROM famille_enfants'));
    }

    public function testChercherParPrenomDateEtCompteCommun(): void
    {
        $import = $this->import();
        $chloe = $import->creer(new EnfantAImporter('Chloé', '2021-05-02', comptes: [$this->maman]), null);
        $sansDate = $import->creer(new EnfantAImporter('Noé', null, comptes: [$this->papa]), null);
        $import->creer(new EnfantAImporter('Chloé', '2021-05-02', corbeille: new \DateTimeImmutable(), comptes: [$this->papa]), null);

        self::assertSame($chloe, $import->chercher('CHLOE', '2021-05-02', [$this->papa, $this->maman]), 'casse et accents ignorés');
        self::assertNull($import->chercher('Chloé', '2021-05-03', [$this->maman]), 'autre date');
        self::assertNull($import->chercher('Chloé', '2021-05-02', [$this->papa]), 'aucun compte commun (l\'enfant de la corbeille est ignoré)');
        self::assertNull($import->chercher('Chloé', '2021-05-02', []), 'sans compte, aucun rapprochement');
        self::assertSame($sansDate, $import->chercher(' noe ', null, [$this->papa]), 'toutes deux sans date');
        self::assertNull($import->chercher('Noé', '2020-01-01', [$this->papa]), 'une date d\'un côté seulement');
        self::assertNull($import->chercher('Noé', '2021-02-30', [$this->papa]), 'une date invalide n\'est pas une date inconnue');
        self::assertSame($sansDate, $import->chercher('Noé', '  ', [$this->papa]), 'une date vide est inconnue');
    }

    public function testRattacherAjouteSansRetirerEtJournalise(): void
    {
        $import = $this->import();
        $id = $import->creer(new EnfantAImporter('Lina', null, comptes: [$this->maman]), null);

        self::assertSame([$this->papa], $import->rattacher($id, [$this->maman, $this->papa], null));
        self::assertSame([$this->maman, $this->papa], $this->rattaches($id), 'maman garde la vue, papa l\'obtient');
        self::assertSame([], $import->rattacher($id, [$this->papa], null), 'rien de neuf : rien n\'est retiré');
        self::assertSame([$this->maman, $this->papa], $this->rattaches($id));
        self::assertSame(1, $this->nombre("SELECT COUNT(*) FROM journal WHERE entite_type = 'famille.enfant' AND entite_id = ? AND type_evenement = 'rattachements'", [$id]));

        $this->expectException(ImportRefuse::class);
        $import->rattacher(999999, [$this->papa], null);
    }
}
