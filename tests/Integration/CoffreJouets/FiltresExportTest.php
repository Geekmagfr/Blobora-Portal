<?php

declare(strict_types=1);

namespace Blobora\Tests\Integration\CoffreJouets;

use Blobora\Core\Domain\Securite\Role;
use Blobora\Modules\Coffre_jouets\Module as ModuleCoffre;
use Blobora\Modules\Famille\Module as ModuleFamille;
use Blobora\Tests\Integration\Stock\StockInstalle;
use Blobora\Tests\Support\Navigateur;

/** JOU-03 — filtres ET / OU, fourchettes de prix, vues enregistrées, export CSV (SPECIFICATION §4.4, §4.9). */
final class FiltresExportTest extends StockInstalle
{
    private int $commun;

    private int $lea;

    /** @var array<string, int> */
    private array $occasions = [];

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
        $this->pdo->exec("INSERT INTO coffre_jouets_coffres (nom, couleur, ordre) VALUES ('Coffre de Léa', '#be185d', 10)");
        $this->lea = (int) $this->pdo->lastInsertId();
        foreach ($this->pdo->query("SELECT v.id, v.libelle FROM listes_valeurs v JOIN listes l ON l.id = v.liste_id WHERE l.code = 'coffre_jouets.occasion'")->fetchAll(\PDO::FETCH_ASSOC) as $v) {
            $this->occasions[(string) $v['libelle']] = (int) $v['id'];
        }
    }

    private function connecte(string $identifiant, string $ip): Navigateur
    {
        $nav = $this->navigateur(ip: $ip);
        $nav->connecter($identifiant, self::MOT_DE_PASSE);
        $nav->oublierJeton();
        $nav->get('/coffre-jouets/jouets');

        return $nav;
    }

    private function jouet(Navigateur $nav, string $nom, int $coffre, ?string $occasion, string $prix): void
    {
        $nav->get('/coffre-jouets/jouets/nouveau');
        $reponse = $nav->post('/coffre-jouets/jouets', ['nom' => $nom, 'coffre_id' => (string) $coffre, 'prix_acquisition' => $prix, 'achat_direct' => '1',
            'occasion_id' => null === $occasion ? '' : (string) $this->occasions[$occasion]], true, '/coffre-jouets/jouets/nouveau');
        self::assertSame(303, $reponse->statut(), self::texte($reponse->corps()));
    }

    /** @return list<string> noms des jouets listés, triés */
    private function noms(Navigateur $nav, string $adresse): array
    {
        $corps = $nav->get('/coffre-jouets/jouets?affichage=liste&'.$adresse)->corps();
        preg_match_all('#<a href="/coffre-jouets/jouets/[A-Za-z0-9]{10}">([^<]+)</a>#', $corps, $m);
        $noms = array_map('html_entity_decode', $m[1]);
        sort($noms);

        return $noms;
    }

    private function jeuDEssai(Navigateur $maman): void
    {
        $this->jouet($maman, 'Poupée', $this->lea, 'Noël', '30');
        $this->jouet($maman, 'Ballon', $this->lea, 'Anniversaire', '10');
        $this->jouet($maman, 'Toupie', $this->lea, 'Récompense', '5');
        $this->jouet($maman, 'Train', $this->commun, 'Noël', '80');
        $this->jouet($maman, 'Puzzle', $this->lea, null, '12');
    }

    public function testEnfantEtNoelOuAnniversaire(): void
    {
        $maman = $this->connecte('maman', '192.0.2.120');
        $this->jeuDEssai($maman);
        $adresse = 'coffre[]='.$this->lea.'&occasion[]='.$this->occasions['Noël'].'&occasion[]='.$this->occasions['Anniversaire'];
        self::assertSame(['Ballon', 'Poupée'], $this->noms($maman, $adresse));
        self::assertStringContainsString('2 jouet(s)', self::texte($maman->get('/coffre-jouets/jouets?'.$adresse)->corps()));
        self::assertSame(['Ballon', 'Poupée', 'Puzzle', 'Toupie', 'Train'], $this->noms($maman, ''), '« Réinitialiser » : aucun filtre');
        self::assertStringContainsString('href="/coffre-jouets/jouets"', $maman->get('/coffre-jouets/jouets?'.$adresse)->corps());

        // Fourchettes de prix, achat direct, statut.
        self::assertSame(['Poupée', 'Puzzle'], $this->noms($maman, 'prix_min=12&prix_max=30'));
        self::assertSame(['Ballon', 'Poupée', 'Puzzle', 'Toupie', 'Train'], $this->noms($maman, 'proche[]=direct'));
        self::assertSame([], $this->noms($maman, 'photo=1'));
        self::assertSame([], $this->noms($maman, 'statut[]=vendu'));
        self::assertSame(['Ballon', 'Poupée', 'Puzzle', 'Toupie', 'Train'], $this->noms($maman, 'statut[]=en_possession&coffre[]=abc&mode[]=pirate'), 'valeurs inconnues écartées');
    }

    public function testUnFiltreDePrixPasseParUnLecteurEstIgnore(): void
    {
        $this->jeuDEssai($this->connecte('maman', '192.0.2.121'));
        $lecteur = $this->connecte('lecteur', '192.0.2.122');
        self::assertSame(['Ballon', 'Poupée', 'Puzzle', 'Toupie', 'Train'], $this->noms($lecteur, 'prix_min=50'));
        $corps = $lecteur->get('/coffre-jouets/jouets?prix_min=50')->corps();
        self::assertStringNotContainsString('name="prix_min"', $corps);
        self::assertStringNotContainsString('Exporter en CSV', $corps);
        self::assertSame(403, $lecteur->get('/coffre-jouets/jouets/export')->statut());
    }

    public function testExportSuitLesFiltresEtLesDroits(): void
    {
        $maman = $this->connecte('maman', '192.0.2.123');
        $this->jeuDEssai($maman);
        $reponse = $maman->get('/coffre-jouets/jouets/export?occasion[]='.$this->occasions['Noël']);
        self::assertSame(200, $reponse->statut());
        self::assertStringStartsWith('text/csv', (string) $reponse->entete('Content-Type'));
        $lignes = array_values(array_filter(explode("\n", str_replace("\r", '', $reponse->corps()))));
        self::assertCount(3, $lignes, 'en-tête + Poupée + Train');
        self::assertStringStartsWith("\u{FEFF}Code;Nom;Coffre", $lignes[0]);
        self::assertStringContainsString('Prix d\'acquisition', $lignes[0]);
        self::assertStringContainsString('80,00', $reponse->corps());
        self::assertStringNotContainsString('Ballon', $reponse->corps());
        self::assertStringContainsString('Achat direct', $reponse->corps());
    }

    public function testVueEnregistreeEtPartagee(): void
    {
        $maman = $this->connecte('maman', '192.0.2.124');
        $this->jeuDEssai($maman);
        $filtres = 'occasion%5B0%5D='.$this->occasions['Noël'];
        $page = '/coffre-jouets/jouets?'.$filtres;
        self::assertStringContainsString('name="cible" value="coffre_jouets.jouets"', $maman->get($page)->corps());
        $reponse = $maman->post('/vues', ['cible' => 'coffre_jouets.jouets', 'nom' => 'Cadeaux de Noël', 'filtres' => $filtres, 'partagee' => '1', 'retour' => $page], true, $page);
        self::assertSame(303, $reponse->statut());
        self::assertStringContainsString('Cadeaux de Noël', self::texte($this->connecte('lecteur', '192.0.2.125')->get('/coffre-jouets/jouets')->corps()), 'vue partagée');
    }
}
