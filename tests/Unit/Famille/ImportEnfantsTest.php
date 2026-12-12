<?php

declare(strict_types=1);

namespace Blobora\Tests\Unit\Famille;

use Blobora\Core\Domain\Enfant\AucunImportEnfants;
use Blobora\Core\Domain\Enfant\EnfantAImporter;
use Blobora\Core\Domain\Enfant\ImportRefuse;
use Blobora\Modules\Famille\Service\ImportEnfantsFamille;
use PHPUnit\Framework\TestCase;

/** CORE-66 : contrat d'import des enfants, implémentation neutre et comparaison des prénoms. */
final class ImportEnfantsTest extends TestCase
{
    public function testSansReferentielChaqueOperationRefuseAvecUnMessageClair(): void
    {
        $neutre = new AucunImportEnfants();
        self::assertFalse($neutre->disponible());
        foreach ([
            static fn () => $neutre->chercher('Lina', null, [1]),
            static fn () => $neutre->creer(new EnfantAImporter('Lina', null), null),
            static fn () => $neutre->rattacher(1, [1], null),
        ] as $operation) {
            try {
                $operation();
                self::fail('refus attendu');
            } catch (ImportRefuse $e) {
                self::assertSame('core.referentiel.import_indisponible', $e->cle);
            }
        }
    }

    public function testPrenomsComparesSansCasseNiAccentsNiEspaces(): void
    {
        self::assertSame(ImportEnfantsFamille::normaliser('Chloé'), ImportEnfantsFamille::normaliser('  CHLOE '));
        self::assertSame(ImportEnfantsFamille::normaliser('Anne  Sophie'), ImportEnfantsFamille::normaliser('anne sophie'));
        self::assertNotSame(ImportEnfantsFamille::normaliser('Léo'), ImportEnfantsFamille::normaliser('Léa'));
    }
}
