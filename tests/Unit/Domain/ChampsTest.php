<?php

declare(strict_types=1);

namespace PortailAsso\Tests\Unit\Domain;

use PHPUnit\Framework\TestCase;
use PortailAsso\Core\Domain\Champ\DefinitionChamp;
use PortailAsso\Core\Domain\Champ\ReglesDefinition;
use PortailAsso\Core\Domain\Champ\Rendu;
use PortailAsso\Core\Domain\Champ\TypeChamp;
use PortailAsso\Core\Domain\Champ\Validateur;

/** Phase 14 — validation des valeurs par type, règles d'une définition, mise en forme. */
final class ChampsTest extends TestCase
{
    /** @param list<string> $valeurs */
    private static function champ(TypeChamp $type, string $code = 'c', array $valeurs = [], ?float $min = null, ?float $max = null, bool $obligatoire = false, ?string $unite = null): DefinitionChamp
    {
        return new DefinitionChamp(1, 'stock.objet', null, null, $code, 'Champ', null, $type, $valeurs, $min, $max, $unite, $obligatoire, false, false, 10, true, false, 0, 1);
    }

    /** @return array{0: mixed, 1: ?string} */
    private static function valeur(DefinitionChamp $d, mixed $brut, mixed $actuelle = null, bool $referenceValide = true): array
    {
        return Validateur::valeur($d, $brut, $actuelle, static fn (TypeChamp $t, int $id, bool $actuel): bool => $referenceValide || $actuel);
    }

    public function testValeursParType(): void
    {
        self::assertSame(['Bonjour', null], self::valeur(self::champ(TypeChamp::Texte), '  Bonjour '));
        self::assertSame([null, null], self::valeur(self::champ(TypeChamp::Texte), '   '), 'vide : non enregistré');
        self::assertSame([null, 'core.champs.erreurs.trop_long'], self::valeur(self::champ(TypeChamp::Texte), str_repeat('a', 256)));
        self::assertSame([null, 'core.champs.erreurs.trop_long'], self::valeur(self::champ(TypeChamp::Texte), "deux\nlignes"));
        self::assertSame(["deux\nlignes", null], self::valeur(self::champ(TypeChamp::TexteLong), "deux\r\nlignes"));

        $nombre = self::champ(TypeChamp::Nombre, min: 1, max: 40);
        self::assertSame([7, null], self::valeur($nombre, '7'));
        self::assertSame([12.5, null], self::valeur($nombre, '12,50'));
        self::assertSame([null, 'core.champs.erreurs.max'], self::valeur($nombre, '41'));
        self::assertSame([null, 'core.champs.erreurs.min'], self::valeur($nombre, '0'));
        self::assertSame([null, 'core.champs.erreurs.nombre'], self::valeur($nombre, 'sept'));
        self::assertSame([null, 'core.champs.erreurs.decimales'], self::valeur(self::champ(TypeChamp::Montant), '1,234'));
        self::assertSame([1234.5, null], self::valeur(self::champ(TypeChamp::Montant), '1 234,5'));

        self::assertSame(['2026-11-20', null], self::valeur(self::champ(TypeChamp::Date), '2026-11-20'));
        self::assertSame([null, 'core.champs.erreurs.date'], self::valeur(self::champ(TypeChamp::Date), '2026-02-30'));
        self::assertSame(['2026-11-20 14:30', null], self::valeur(self::champ(TypeChamp::DateHeure), '2026-11-20T14:30'));
        self::assertSame([null, 'core.champs.erreurs.datetime'], self::valeur(self::champ(TypeChamp::DateHeure), '2026-11-20T25:00'));

        self::assertSame([1, null], self::valeur(self::champ(TypeChamp::Booleen), '1'));
        self::assertSame([0, null], self::valeur(self::champ(TypeChamp::Booleen), '0'));
        self::assertSame([null, 'core.champs.erreurs.booleen'], self::valeur(self::champ(TypeChamp::Booleen), 'peut-être'));

        $liste = self::champ(TypeChamp::Liste, valeurs: ['Acier', 'Aluminium']);
        self::assertSame(['Acier', null], self::valeur($liste, 'Acier'));
        self::assertSame([null, 'core.champs.erreurs.liste'], self::valeur($liste, 'Titane'));
        self::assertSame(['Titane', null], self::valeur($liste, 'Titane', 'Titane'), 'valeur retirée des options, gardée par la fiche qui la porte');

        $multi = self::champ(TypeChamp::Multi, valeurs: ['A', 'B', 'C']);
        self::assertSame([['A', 'C'], null], self::valeur($multi, ['C', 'A', 'A', '']), 'ordre des options, sans doublon');
        self::assertSame([null, null], self::valeur($multi, []));
        self::assertSame([null, 'core.champs.erreurs.liste'], self::valeur($multi, ['D']));

        self::assertSame([12, null], self::valeur(self::champ(TypeChamp::Tiers), '12'));
        self::assertSame([null, 'core.champs.erreurs.reference'], self::valeur(self::champ(TypeChamp::Tiers), '12', null, false));
        self::assertSame([12, null], self::valeur(self::champ(TypeChamp::Lieu), '12', 12, false), 'lieu désactivé gardé s\'il est déjà la valeur');
        self::assertSame([null, 'core.champs.erreurs.reference'], self::valeur(self::champ(TypeChamp::Lieu), '0'));

        self::assertSame(['https://exemple.org/a', null], self::valeur(self::champ(TypeChamp::Url), 'https://exemple.org/a'));
        foreach (['javascript:alert(1)', 'ftp://exemple.org', 'exemple.org'] as $url) {
            self::assertSame([null, 'core.champs.erreurs.url'], self::valeur(self::champ(TypeChamp::Url), $url), $url);
        }
        self::assertSame([null, 'core.champs.erreurs.invalide'], self::valeur(self::champ(TypeChamp::Texte), ['tableau']));
    }

    public function testValiderFusionneEtExigeLesObligatoires(): void
    {
        $definitions = [self::champ(TypeChamp::Nombre, 'poids', obligatoire: true), self::champ(TypeChamp::Texte, 'note')];
        $reference = static fn (): bool => true;
        [$valeurs, $erreurs] = Validateur::valider($definitions, ['note' => 'ok'], ['ancien' => 'gardé', 'poids' => 3], $reference);
        self::assertSame(['poids' => 'core.champs.erreurs.obligatoire'], $erreurs);
        [$valeurs, $erreurs] = Validateur::valider($definitions, ['poids' => '4', 'note' => ''], ['ancien' => 'gardé', 'note' => 'x'], $reference);
        self::assertSame([], $erreurs);
        self::assertSame(['ancien' => 'gardé', 'poids' => 4], $valeurs, 'champ hors définitions conservé, champ vidé retiré');
    }

    public function testReglesDefinition(): void
    {
        $portees = ['' => ['famille_id' => null, 'categorie_id' => null], 'c3' => ['famille_id' => 1, 'categorie_id' => 3]];
        $types = TypeChamp::cases();
        [$d, $erreurs] = ReglesDefinition::valider(['libelle' => ' Cadre ', 'type' => 'liste', 'portee' => 'c3', 'valeurs' => "Acier\n\n Aluminium \n", 'filtrable' => '1', 'public' => '1'], $types, $portees, true, true);
        self::assertSame([], $erreurs);
        self::assertNotNull($d);
        self::assertSame(['Cadre', null, TypeChamp::Liste, 1, 3, ['Acier', 'Aluminium'], true, true], [$d['libelle'], $d['code'], $d['type'], $d['famille_id'], $d['categorie_id'], $d['valeurs'], $d['filtrable'], $d['public']]);

        $erreur = static fn (array $saisie, bool $publiable = true, ?TypeChamp $impose = null): array => ReglesDefinition::valider($saisie + ['libelle' => 'X', 'type' => 'texte', 'portee' => ''], $types, $portees, $publiable, true, $impose)[1];
        self::assertArrayHasKey('code', $erreur(['code' => 'Majuscule']));
        self::assertArrayHasKey('code', $erreur(['code' => '1abc']));
        self::assertArrayHasKey('portee', $erreur(['portee' => 'f9']));
        self::assertArrayHasKey('type', $erreur(['type' => 'image']));
        self::assertArrayHasKey('filtrable', $erreur(['filtrable' => '1']));
        self::assertArrayHasKey('valeurs', $erreur(['type' => 'multi', 'valeurs' => "A\na"]));
        self::assertArrayHasKey('max', $erreur(['type' => 'nombre', 'min' => '5', 'max' => '1']));
        self::assertSame([], $erreur(['type' => 'nombre', 'min' => '-5,5', 'max' => '1', 'unite' => 'km']));
        self::assertArrayHasKey('public', $erreur(['type' => 'tiers', 'public' => '1']), 'un tiers n\'est jamais public');
        self::assertArrayHasKey('public', $erreur(['type' => 'lieu', 'public' => '1']), 'un lieu n\'est jamais public');
        self::assertSame([], $erreur(['type' => 'tiers']));
        self::assertFalse(ReglesDefinition::valider(['libelle' => 'X', 'type' => 'texte', 'portee' => '', 'public' => '1'], $types, $portees, false, true)[0]['public'] ?? true, 'cible non publiable');
        self::assertSame(TypeChamp::Nombre, ReglesDefinition::valider(['libelle' => 'X', 'type' => 'texte', 'portee' => ''], $types, $portees, true, false, TypeChamp::Nombre)[0]['type'] ?? null, 'type imposé quand il est verrouillé');
    }

    public function testRendu(): void
    {
        $libelles = static fn (TypeChamp $t, int $id): string => TypeChamp::Lieu === $t ? 'Atelier' : 'Sophie Garnier';
        self::assertSame('14,5 kg', Rendu::texte(self::champ(TypeChamp::Nombre, unite: 'kg'), 14.5, $libelles));
        self::assertSame("1\u{202f}234,50 €", Rendu::texte(self::champ(TypeChamp::Montant), 1234.5, $libelles));
        self::assertSame('1234.50', Rendu::texte(self::champ(TypeChamp::Montant), 1234.5, $libelles, true));
        self::assertSame('20/11/2026', Rendu::texte(self::champ(TypeChamp::Date), '2026-11-20', $libelles));
        self::assertSame('oui', Rendu::texte(self::champ(TypeChamp::Booleen), 1, $libelles));
        self::assertSame('A, C', Rendu::texte(self::champ(TypeChamp::Multi), ['A', 'C'], $libelles));
        self::assertSame('Atelier', Rendu::texte(self::champ(TypeChamp::Lieu), 4, $libelles));
        self::assertSame('Sophie Garnier', Rendu::texte(self::champ(TypeChamp::Tiers), 4, $libelles));
        self::assertSame('T-4', Rendu::journal(self::champ(TypeChamp::Tiers), 4, $libelles), 'jamais de nom dans le journal');
        self::assertNull(Rendu::texte(self::champ(TypeChamp::Texte), null, $libelles));
        self::assertSame('Alu A B', Rendu::texteRecherche([self::champ(TypeChamp::Liste, 'l'), self::champ(TypeChamp::Multi, 'm'), self::champ(TypeChamp::Nombre, 'n')], ['l' => 'Alu', 'm' => ['A', 'B'], 'n' => 3]));
    }
}
