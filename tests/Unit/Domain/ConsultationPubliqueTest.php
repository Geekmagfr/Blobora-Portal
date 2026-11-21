<?php

declare(strict_types=1);

namespace PortailAsso\Tests\Unit\Domain;

use PHPUnit\Framework\TestCase;
use PortailAsso\Core\Domain\Public\ReglesConsultationPublique;
use PortailAsso\Modules\Stock\Domain\Public\FichePublique;

/** Règles de la consultation publique (SPECIFICATION.md §18) et fiche publique d'un objet. */
final class ConsultationPubliqueTest extends TestCase
{
    public function testOrigines(): void
    {
        self::assertSame([['https://www.exemple.org', 'http://localhost:8080'], null], ReglesConsultationPublique::origines(" HTTPS://www.Exemple.org/\nhttp://localhost:8080, https://www.exemple.org"));
        self::assertSame([[], null], ReglesConsultationPublique::origines(''));
        foreach (['https://www.exemple.org/catalogue', 'www.exemple.org', 'javascript:alert(1)', 'https://*.exemple.org', 'ftp://exemple.org'] as $invalide) {
            self::assertSame('core.public.erreurs.origine', ReglesConsultationPublique::origines($invalide)[1], $invalide);
        }
        $trop = implode("\n", array_map(static fn (int $i): string => 'https://site'.$i.'.org', range(1, 11)));
        self::assertSame('core.public.erreurs.origines_max', ReglesConsultationPublique::origines($trop)[1]);
        self::assertSame(['pret'], ReglesConsultationPublique::choix(['pret', 'inconnue', 3], ['pret' => 'Prêt', 'vente' => 'Vente']));
        self::assertSame('core.public.erreurs.contact', ReglesConsultationPublique::contact(str_repeat('a', 2001))[1]);
    }

    public function testFichePubliqueNeGardeQueLesChampsPublics(): void
    {
        $ligne = ['id' => 9, 'code' => 'VELO-000009', 'famille_id' => 1, 'categorie_id' => 2, 'famille_code' => 'velo', 'famille' => 'Vélos', 'categorie_code' => 'ville',
            'categorie' => 'Ville', 'destination_code' => 'vente', 'destination' => 'Vente', 'designation' => 'Vélo', 'marque' => 'Gitane', 'modele' => '',
            'couleur' => null, 'taille' => 'L', 'etat' => 'Bon', 'prix_vente_envisage' => '85.5', 'champs_perso' => '{"secret": 1}'];
        $fiche = FichePublique::construire($ligne, ['designation' => true, 'marque' => false, 'modele' => true, 'prix_vente_envisage' => true], [], [], 'https://p/public/objets/VELO-000009');

        self::assertSame(['code', 'url', 'famille', 'categorie', 'destination', 'designation', 'modele', 'prix_vente_envisage', 'caracteristiques', 'photos'], array_keys($fiche));
        self::assertSame(['Vélo', null, '85.50'], [$fiche['designation'], $fiche['modele'], $fiche['prix_vente_envisage']]);
        self::assertStringNotContainsString('secret', (string) json_encode($fiche));
        self::assertArrayNotHasKey('id', $fiche);
    }
}
