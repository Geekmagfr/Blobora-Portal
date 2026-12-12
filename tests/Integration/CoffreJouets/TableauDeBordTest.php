<?php

declare(strict_types=1);

namespace Blobora\Tests\Integration\CoffreJouets;

use Blobora\Core\Domain\Securite\Role;
use Blobora\Modules\Coffre_jouets\Module as ModuleCoffre;
use Blobora\Modules\Famille\Module as ModuleFamille;
use Blobora\Tests\Integration\Stock\StockInstalle;
use Blobora\Tests\Support\Navigateur;

/** JOU-04 — tableau de bord et comparateur (SPECIFICATION §4.6). */
final class TableauDeBordTest extends StockInstalle
{
    private int $commun;

    protected function modulesInstalles(): array
    {
        return [new ModuleFamille(), new ModuleCoffre()];
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->creerCompte('maman', Role::Contributeur);
        $this->creerCompte('lecteur', Role::Lecteur);
        $this->commun = $this->nombre('SELECT id FROM coffre_jouets_coffres WHERE commun = 1');
    }

    private function connecte(string $identifiant, string $ip): Navigateur
    {
        $nav = $this->navigateur(ip: $ip);
        $nav->connecter($identifiant, self::MOT_DE_PASSE);
        $nav->oublierJeton();
        $nav->get('/coffre-jouets/jouets');

        return $nav;
    }

    /** @param array<string, mixed> $saisie */
    private function jouet(Navigateur $nav, array $saisie): void
    {
        $nav->get('/coffre-jouets/jouets/nouveau');
        $reponse = $nav->post('/coffre-jouets/jouets', $saisie + ['coffre_id' => (string) $this->commun], true, '/coffre-jouets/jouets/nouveau');
        self::assertSame(303, $reponse->statut(), self::texte($reponse->corps()));
    }

    private function jeu(Navigateur $maman): void
    {
        $this->jouet($maman, ['nom' => 'Garage', 'prix_acquisition' => '30', 'prix_indicatif' => '40', 'achat_direct' => '1', 'obtention' => '2025-12']);
        $this->jouet($maman, ['nom' => 'Robot', 'prix_acquisition' => '20', 'prix_indicatif' => '20', 'proche_prenom' => 'Mamie', 'proche_nom' => 'Duval', 'proche_informee' => '1', 'obtention' => '2024']);
        $this->jouet($maman, ['nom' => 'Toupie']);
    }

    public function testIndicateursEtGraphiquesPourUnParent(): void
    {
        $maman = $this->connecte('maman', '192.0.2.130');
        $this->jeu($maman);
        $texte = self::texte($maman->get('/coffre-jouets')->corps());
        self::assertStringContainsString('Tableau de bord des jouets', $texte, 'accueil de l\'espace = tableau de bord');
        self::assertStringContainsString('50,00 €', $texte, 'somme dépensée');
        self::assertStringContainsString('1 jouet(s) sans prix d\'acquisition', $texte);
        self::assertStringContainsString('+10,00 €', $texte, 'économie : 60 − 50');
        self::assertStringContainsString('Remise moyenne 17 %', $texte);
        self::assertStringContainsString('Mamie Duval : 20,00 €', $texte);
        self::assertStringContainsString('Tableau des valeurs', $texte);

        // Critères : année 2024 seulement ; même résultat sans script (adresse).
        $annee = self::texte($maman->get('/coffre-jouets/tableau-de-bord?annee[]=2024')->corps());
        self::assertStringContainsString('20,00 €', $annee);
        self::assertStringNotContainsString('50,00 €', $annee);

        $csv = $maman->get('/coffre-jouets/tableau-de-bord/export?graphique=proches');
        self::assertSame(200, $csv->statut());
        self::assertStringContainsString('Mamie Duval', $csv->corps());
        self::assertStringContainsString('Achat direct;"30,00"', $csv->corps());
        self::assertSame(404, $maman->get('/coffre-jouets/tableau-de-bord/export?graphique=inconnu')->statut());
    }

    public function testUnLecteurRecoit403(): void
    {
        $this->jeu($this->connecte('maman', '192.0.2.131'));
        $lecteur = $this->connecte('lecteur', '192.0.2.132');
        self::assertSame(403, $lecteur->get('/coffre-jouets/tableau-de-bord')->statut());
        self::assertSame(403, $lecteur->get('/coffre-jouets/tableau-de-bord?annee[]=2024')->statut());
        self::assertSame(403, $lecteur->get('/coffre-jouets/tableau-de-bord/export?graphique=proches')->statut());
        $accueil = self::texte($lecteur->get('/coffre-jouets')->corps());
        self::assertStringNotContainsString('Tableau de bord', $accueil);
        self::assertStringNotContainsString('€', $accueil);
    }
}
