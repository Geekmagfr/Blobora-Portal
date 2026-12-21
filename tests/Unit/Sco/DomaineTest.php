<?php

declare(strict_types=1);

namespace Blobora\Tests\Unit\Sco;

use Blobora\Modules\Sco\Domain\AdresseLien;
use Blobora\Modules\Sco\Domain\Horaire;
use Blobora\Modules\Sco\Domain\IdentificationPhoto;
use Blobora\Modules\Sco\Domain\JourneeScolaire;
use Blobora\Modules\Sco\Domain\PorteeLien;
use Blobora\Modules\Sco\Domain\RappelVeille;
use Blobora\Modules\Sco\Domain\ReponseSortie;
use Blobora\Modules\Sco\Domain\Semaine;
use Blobora\Modules\Sco\Domain\SemaineAlternee;
use PHPUnit\Framework\TestCase;

/** SCO-02 — règles du domaine de Vie scolaire (modules/sco/SPECIFICATION.md §4). */
final class DomaineTest extends TestCase
{
    private static function d(string $jour): \DateTimeImmutable
    {
        return new \DateTimeImmutable($jour);
    }

    public function testHorairesEtChevauchements(): void
    {
        self::assertSame('08:05', Horaire::lire('08:05:00'));
        self::assertNull(Horaire::lire(''));
        self::assertSame(485, Horaire::minutes('08:05'));
        self::assertTrue(Horaire::chevauchent('08:00', '09:00', '08:30', '09:30'));
        self::assertFalse(Horaire::chevauchent('08:00', '09:00', '09:00', '10:00'), 'des créneaux qui se touchent ne se chevauchent pas');
        $this->expectException(\InvalidArgumentException::class);
        Horaire::lire('24:00');
    }

    public function testSemaineAOuBDePartEtDAutreDuNouvelAn(): void
    {
        $a = self::d('2026-12-28'); // lundi, semaine A
        self::assertSame(Semaine::A, SemaineAlternee::lettre($a, self::d('2026-12-31')));
        self::assertSame(Semaine::B, SemaineAlternee::lettre($a, self::d('2027-01-04')));
        self::assertSame(Semaine::A, SemaineAlternee::lettre($a, self::d('2027-01-11')));
        self::assertSame(Semaine::B, SemaineAlternee::lettre($a, self::d('2026-12-27')), 'le dimanche d\'avant est dans la semaine précédente');
        self::assertSame(Semaine::A, SemaineAlternee::lettre(self::d('2026-12-30'), self::d('2027-01-13')), 'la référence peut être un autre jour que le lundi');
        self::assertSame('2026-12-28', SemaineAlternee::lundi(self::d('2027-01-03'))->format('Y-m-d'));
    }

    public function testSemainesQuiSeRencontrent(): void
    {
        self::assertTrue(Semaine::Toutes->rencontre(Semaine::B));
        self::assertTrue(Semaine::A->rencontre(Semaine::A));
        self::assertFalse(Semaine::A->rencontre(Semaine::B));
        self::assertTrue(Semaine::B->aLieu(null), 'sans alternance, tout créneau a lieu');
        self::assertFalse(Semaine::B->aLieu(Semaine::A));
    }

    /** @return list<array<string, mixed>> */
    private static function journee(): array
    {
        return [
            ['id' => 1, 'debut' => '08:00', 'fin' => '09:00'],
            ['id' => 2, 'debut' => '09:00', 'fin' => '10:00'],
            ['id' => 3, 'debut' => '14:00', 'fin' => '16:00'],
        ];
    }

    /** @return array<string, mixed> */
    private static function signalement(string $type, ?string $debut = null, ?string $fin = null, ?string $arrivee = null, ?string $sortie = null): array
    {
        return ['type' => $type, 'debut' => $debut, 'fin' => $fin, 'arrivee' => $arrivee, 'sortie' => $sortie];
    }

    public function testProfesseurAbsentEnPremiereEtEnDerniereHeure(): void
    {
        $sans = JourneeScolaire::calculer(self::journee(), []);
        self::assertSame(['08:00', '16:00', false], [$sans['arrivee'], $sans['sortie'], $sans['pas_de_cours']]);

        $premiere = JourneeScolaire::calculer(self::journee(), [self::signalement('absent', '08:00', '09:00')]);
        self::assertSame('09:00', $premiere['arrivee']);
        self::assertSame(JourneeScolaire::SUPPRIME, $premiere['creneaux'][0]['statut']);

        $derniere = JourneeScolaire::calculer(self::journee(), [self::signalement('annule', '14:00', '16:00')]);
        self::assertSame(['08:00', '10:00'], [$derniere['arrivee'], $derniere['sortie']]);
    }

    public function testCoursDeplaceEtHeuresAnnoncees(): void
    {
        $j = JourneeScolaire::calculer(self::journee(), [self::signalement('deplace', '09:00', '10:00', null, '17:00')]);
        self::assertSame(JourneeScolaire::DEPLACE, $j['creneaux'][1]['statut']);
        self::assertSame(['08:00', '17:00'], [$j['arrivee'], $j['sortie']], 'l\'heure de sortie annoncée l\'emporte');

        $journee = JourneeScolaire::calculer(self::journee(), [self::signalement('absent')]);
        self::assertSame([null, null], [$journee['arrivee'], $journee['sortie']], 'sans plage, toute la journée');
    }

    public function testPasDeCours(): void
    {
        $j = JourneeScolaire::calculer(self::journee(), [self::signalement('pas_de_cours', '08:00', '09:00', '10:00')]);
        self::assertTrue($j['pas_de_cours']);
        self::assertSame([null, null], [$j['arrivee'], $j['sortie']]);
        self::assertSame([JourneeScolaire::SUPPRIME], array_values(array_unique(array_column($j['creneaux'], 'statut'))));
    }

    public function testRappelDuAPartirDeLHeureReglee(): void
    {
        self::assertFalse(RappelVeille::estDu(self::d('2026-12-20 17:59'), '18:00'));
        self::assertTrue(RappelVeille::estDu(self::d('2026-12-20 18:00'), '18:00'));
        self::assertTrue(RappelVeille::estDu(self::d('2026-12-20 23:45'), '18:00'));
        self::assertSame('2026-12-21', RappelVeille::jourAnnonce(self::d('2026-12-20 18:30')));
        self::assertSame('2027-01-01', RappelVeille::jourAnnonce(self::d('2026-12-31 20:00')));
    }

    public function testAdresseDeLienHttpsSeulement(): void
    {
        self::assertSame('https://ent.example.org/accueil?x=1', AdresseLien::valider('  https://ent.example.org/accueil?x=1 '));
        foreach (['http://ent.example.org', 'javascript:alert(1)', 'ftp://example.org', 'https://', 'https://eleve:secret@ent.example.org', 'https://ent example.org', 'ent.example.org', '',
            'https://example.org/'.str_repeat('a', AdresseLien::LONGUEUR_MAX)] as $refusee) {
            self::assertNull(AdresseLien::valider($refusee), $refusee);
        }
    }

    public function testPorteeEtVisibiliteDUnLien(): void
    {
        self::assertTrue(PorteeLien::concerne([], [], 7, null), 'sans portée : tous');
        self::assertTrue(PorteeLien::concerne([7], [], 7, null));
        self::assertFalse(PorteeLien::concerne([8], [], 7, 3));
        self::assertTrue(PorteeLien::concerne([], [3], 7, 3));
        self::assertFalse(PorteeLien::concerne([], [3], 7, null), 'pas inscrit cette année : niveau inconnu');

        $visibles = [7 => 3, 9 => 4];
        // Lecteur : seulement par un enfant concerné dont l'interrupteur est ouvert.
        self::assertFalse(PorteeLien::visible([], [], $visibles, [7 => false, 9 => false], false, false), 'tout fermé');
        self::assertTrue(PorteeLien::visible([], [], $visibles, [7 => true], false, false));
        self::assertFalse(PorteeLien::visible([9], [], $visibles, [7 => true, 9 => false], false, false), 'ouvert pour un autre enfant');
        self::assertFalse(PorteeLien::visible([], [4], $visibles, [7 => true], false, false), 'niveau d\'un autre enfant');
        // Rédacteur : tout, sauf un lien qui ne vise que des enfants qu'il ne voit pas.
        self::assertTrue(PorteeLien::visible([], [5], $visibles, [], false, true));
        self::assertFalse(PorteeLien::visible([12], [], $visibles, [], false, true));
        self::assertTrue(PorteeLien::visible([12], [], $visibles, [], true, false), 'gestionnaire');
    }

    public function testNomMasquePositionEtPhotoAIdentifier(): void
    {
        self::assertSame('Jules Martin', IdentificationPhoto::nom('Jules', 'Martin', false));
        self::assertSame('Jules M.', IdentificationPhoto::nom('Jules', 'martin', true));
        self::assertSame('Élise É.', IdentificationPhoto::nom(' Élise ', 'éléonore', true));
        self::assertSame('Zoé', IdentificationPhoto::nom('Zoé', null, true));

        self::assertSame(0.255, IdentificationPhoto::position('25,5'));
        self::assertSame(0.005, IdentificationPhoto::position('0.5'), 'toujours un pourcentage, même sous 1');
        self::assertSame(0.01, IdentificationPhoto::position('1'));
        self::assertSame(1.0, IdentificationPhoto::position('100'));
        self::assertSame(0.0, IdentificationPhoto::position('0'));
        foreach (['', '-3', '101', 'abc', '1e2'] as $invalide) {
            self::assertNull(IdentificationPhoto::position($invalide), $invalide);
        }

        $aujourdhui = new \DateTimeImmutable('2026-12-21');
        self::assertTrue(IdentificationPhoto::aIdentifier([], new \DateTimeImmutable('2026-11-01'), $aujourdhui), 'sans repère, récente');
        self::assertFalse(IdentificationPhoto::aIdentifier([], new \DateTimeImmutable('2026-09-01'), $aujourdhui), 'sans repère depuis plus de 60 jours');
        self::assertTrue(IdentificationPhoto::aIdentifier(['enfant', null], new \DateTimeImmutable('2025-01-01'), $aujourdhui), 'repère sans nom, quelle que soit la date');
        self::assertFalse(IdentificationPhoto::aIdentifier(['enfant', 'camarade'], new \DateTimeImmutable('2026-12-20'), $aujourdhui));
    }

    public function testReponseDeSortieAttendueJusquALaDateLimite(): void
    {
        self::assertTrue(ReponseSortie::attendue('2026-12-20', '2026-12-15', false, '2026-12-15'), 'jour limite inclus');
        self::assertFalse(ReponseSortie::attendue('2026-12-20', '2026-12-15', false, '2026-12-16'), 'date limite passée');
        self::assertFalse(ReponseSortie::attendue('2026-12-20', '2026-12-15', true, '2026-12-10'), 'déjà répondu');
        self::assertTrue(ReponseSortie::attendue('2026-12-20', null, false, '2026-12-19'), 'sans date limite : jusqu\'à la veille');
        self::assertFalse(ReponseSortie::attendue('2026-12-20', null, false, '2026-12-20'));
        self::assertTrue(ReponseSortie::ouverte('2026-12-20', '2026-12-20'));
        self::assertFalse(ReponseSortie::ouverte('2026-12-20', '2026-12-21'));
    }
}
