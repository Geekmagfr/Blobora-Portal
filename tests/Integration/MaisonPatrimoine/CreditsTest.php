<?php

declare(strict_types=1);

namespace Blobora\Tests\Integration\MaisonPatrimoine;

use Blobora\Core\Domain\Securite\Role;
use Blobora\Modules\Maison_patrimoine\Module as ModuleMaison;
use Blobora\Tests\Integration\Stock\StockInstalle;
use Blobora\Tests\Support\Navigateur;

/** MAI-07 — crédit immobilier : import avec aperçu, contrôles, renégociation, indicateurs, droits (SPECIFICATION §9). */
final class CreditsTest extends StockInstalle
{
    private const LISTE = '/maison-patrimoine/credits';

    private const COLONNES = ['col_numero' => '0', 'col_date' => '1', 'col_capital' => '2', 'col_interets' => '3', 'col_assurance' => '4', 'col_restant_du' => '5', 'entete' => '1', 'colonnes_choisies' => '1'];

    protected function modulesInstalles(): array
    {
        return [new ModuleMaison()];
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->creerCompte('parent', Role::Contributeur);
        $this->creerCompte('lecteur', Role::Lecteur);
        $this->creerCompte('gestion', Role::Gestionnaire);
    }

    private function connecte(string $identifiant, string $ip, string $page = '/'): Navigateur
    {
        $nav = $this->navigateur(ip: $ip);
        $nav->connecter($identifiant, self::MOT_DE_PASSE);
        $nav->oublierJeton();
        $nav->get($page);

        return $nav;
    }

    /** @param array<string, string> $saisie */
    private function credit(Navigateur $nav, array $saisie = []): string
    {
        $nav->get(self::LISTE.'/nouveau');
        $reponse = $nav->post(self::LISTE, $saisie + ['libelle' => 'Prêt principal', 'capital' => '1000', 'date_debut' => '2020-01-01', 'assurance' => 'comprise'], true, self::LISTE.'/nouveau');
        self::assertSame(303, $reponse->statut(), self::texte($reponse->corps()));

        return self::LISTE.'/'.$this->ligne('SELECT code FROM maison_patrimoine_credits ORDER BY id DESC LIMIT 1')['code'];
    }

    private static function jour(string $decalage): string
    {
        return (new \DateTimeImmutable($decalage))->format('d/m/Y');
    }

    /** Quatre mensualités de 250 € de capital et 10 € d'intérêts : deux passées, deux à venir. */
    private static function tableau(): string
    {
        $lignes = ['N°;Date;Capital amorti;Intérêts;Assurance;Capital restant dû'];
        foreach (['-60 days', '-30 days', '+30 days', '+60 days'] as $i => $d) {
            $lignes[] = ($i + 1).';'.self::jour($d).';250,00;10,00;2,00;'.number_format(1000 - 250 * ($i + 1), 2, ',', ' ');
        }

        return implode("\n", $lignes);
    }

    /** @param array<string, string> $plus */
    private function envoyer(Navigateur $nav, string $url, string $texte, array $plus = [], int $attendu = 303): string
    {
        $reponse = $nav->post($url.'/import', ['contenu' => base64_encode($texte), 'nature' => 'pret'] + $plus + self::COLONNES, true, $url.'/import');
        self::assertSame($attendu, $reponse->statut(), self::texte($reponse->corps()));

        return self::texte($reponse->corps());
    }

    public function testImportAvecApercuEtIndicateurs(): void
    {
        $gestion = $this->connecte('gestion', '192.0.2.10', self::LISTE);
        $url = $this->credit($gestion);
        $gestion->get($url.'/import');
        $apercu = $gestion->post($url.'/import/apercu', ['nature' => 'pret', 'texte' => self::tableau()], true, $url.'/import');
        self::assertSame(200, $apercu->statut(), self::texte($apercu->corps()));
        self::assertStringContainsString('4 échéance(s) à partir du '.self::jour('-60 days'), self::texte($apercu->corps()));
        self::assertMatchesRegularExpression('#name="col_capital".*?<option value="2" selected#s', $apercu->corps(), 'colonnes devinées');
        self::assertSame(0, $this->nombre('SELECT COUNT(*) FROM maison_patrimoine_echeanciers'), 'rien avant la validation');

        $this->envoyer($gestion, $url, self::tableau());
        self::assertSame(4, $this->nombre('SELECT COUNT(*) FROM maison_patrimoine_echeances'));
        $fiche = self::texte($gestion->get($url)->corps());
        self::assertMatchesRegularExpression('/Déjà remboursé\W+500,00\W+20,00\W+4,00\W+524,00\W+2/u', $fiche);
        self::assertMatchesRegularExpression('/Encore dû\W+500,00\W+20,00\W+4,00\W+524,00\W+2/u', $fiche);
        self::assertStringContainsString('le décompte de votre banque fait foi', $fiche);
        self::assertStringContainsString('jusqu\'à la dernière échéance, le '.self::jour('+60 days'), $fiche);
        self::assertSame(1, $this->nombre("SELECT COUNT(*) FROM journal WHERE entite_type = 'maison_patrimoine.credit' AND type_evenement = 'echeancier_importe'"));

        // Même date d'effet : refusé.
        self::assertStringContainsString('commence déjà à cette date', $this->envoyer($gestion, $url, self::tableau(), [], 422));
    }

    public function testRefusEtEcartAConfirmer(): void
    {
        $gestion = $this->connecte('gestion', '192.0.2.11', self::LISTE);
        $url = $this->credit($gestion);
        $desordre = "Date;Capital\n05/02/2026;500\n05/01/2026;500";
        $texte = $this->envoyer($gestion, $url, $desordre, ['col_date' => '0', 'col_capital' => '1', 'col_numero' => '', 'col_interets' => '', 'col_assurance' => '', 'col_restant_du' => ''], 422);
        self::assertStringContainsString('Ligne 3 : les dates doivent être croissantes', $texte);
        self::assertStringContainsString('Choisissez la colonne des dates', $this->envoyer($gestion, $url, self::tableau(), ['col_date' => ''], 422));
        $gestion->get($url.'/import');
        self::assertSame(422, $gestion->post($url.'/import/apercu', ['nature' => 'pret', 'texte' => ''], true, $url.'/import')->statut());
        self::assertSame(422, $gestion->post($url.'/import/apercu', ['nature' => 'pret', 'texte' => str_repeat("1;2\n", 1001)], true, $url.'/import')->statut());
        self::assertSame(0, $this->nombre('SELECT COUNT(*) FROM maison_patrimoine_echeanciers'));

        // 900 € de capital amorti pour 1 000 € empruntés : écart montré, enregistré seulement s'il est confirmé.
        $court = "Date;Capital\n05/01/2026;450\n05/02/2026;450";
        $colonnes = ['col_date' => '0', 'col_capital' => '1', 'col_numero' => '', 'col_interets' => '', 'col_assurance' => '', 'col_restant_du' => ''];
        self::assertStringContainsString('le capital amorti totalise 900,00', $this->envoyer($gestion, $url, $court, $colonnes, 422));
        self::assertSame(0, $this->nombre('SELECT COUNT(*) FROM maison_patrimoine_echeanciers'));
        $this->envoyer($gestion, $url, $court, $colonnes + ['confirmer_ecart' => '1']);
        self::assertSame(1, $this->nombre('SELECT ecart_confirme FROM maison_patrimoine_echeanciers'));

        // Assurance séparée refusée tant que le crédit la déclare comprise.
        self::assertStringContainsString('comprise dans l\'échéancier du prêt', $this->envoyer($gestion, $url, self::tableau(), ['nature' => 'assurance', 'date_effet' => '2030-01-01'], 422));
    }

    public function testRenegociationEtAssuranceSeparee(): void
    {
        $gestion = $this->connecte('gestion', '192.0.2.12', self::LISTE);
        $url = $this->credit($gestion, ['assurance' => 'separee', 'capital' => '1200']);
        $colonnes = ['col_numero' => '', 'col_interets' => '2', 'col_assurance' => '', 'col_restant_du' => '', 'col_date' => '0', 'col_capital' => '1'];
        $this->envoyer($gestion, $url, "Date;Capital;Intérêts\n05/01/2026;300;30\n05/02/2026;300;30\n05/03/2026;300;30\n05/04/2026;300;30", $colonnes);
        // Remboursement anticipé de 200 € en février : 400 € restent, sur deux échéances ; la banque donne le capital restant dû.
        $this->envoyer($gestion, $url, "Date;Capital;Intérêts;Restant\n05/03/2026;200;5;200\n05/04/2026;200;5;0", ['col_restant_du' => '3'] + $colonnes + ['date_effet' => '2026-03-01']);
        self::assertStringContainsString('le capital amorti totalise 500,00', $this->envoyer($gestion, $url, "Date;Capital\n05/04/2026;500", $colonnes + ['date_effet' => '2026-04-01', 'col_interets' => ''], 422));
        $this->envoyer($gestion, $url, "Date;Assurance\n05/01/2026;3\n05/02/2026;3\n05/03/2026;3\n05/04/2026;3", ['nature' => 'assurance', 'col_date' => '0', 'col_assurance' => '1', 'col_capital' => '', 'col_interets' => '', 'col_restant_du' => '', 'col_numero' => '']);
        $fiche = self::texte($gestion->get($url)->corps());
        self::assertStringContainsString('Crédit terminé', $fiche);
        self::assertMatchesRegularExpression('/Déjà remboursé\W+1\D?000,00\W+70,00\W+12,00\W+1\D?082,00\W+4/u', $fiche, '300 + 300 + 200 + 200 de capital, assurance additionnée par date');

        // L'assurance ne redevient pas « comprise » tant que son échéancier existe ; retirer la renégociation rend l'ancien échéancier.
        $gestion->get($url.'/modifier');
        $saisie = ['libelle' => 'Prêt principal', 'capital' => '1200', 'date_debut' => '2020-01-01', 'assurance' => 'comprise', 'version' => '1'];
        self::assertSame(422, $gestion->post($url, $saisie, true, $url.'/modifier')->statut());
        $renegociation = $this->nombre("SELECT id FROM maison_patrimoine_echeanciers WHERE date_effet = '2026-03-01'");
        self::assertSame(303, $gestion->post($url.'/echeanciers/'.$renegociation.'/supprimer', [], true, $url)->statut());
        self::assertMatchesRegularExpression('/Déjà remboursé\W+1\D?200,00\W+120,00/u', self::texte($gestion->get($url)->corps()));
        self::assertSame(404, $gestion->post($url.'/echeanciers/'.$renegociation.'/supprimer', [], true, $url)->statut());
        self::assertSame(409, $gestion->post($url, ['assurance' => 'separee', 'version' => '0'] + $saisie, true, $url.'/modifier')->statut());
    }

    public function testFichierEnvoye(): void
    {
        $gestion = $this->connecte('gestion', '192.0.2.13', self::LISTE);
        $url = $this->credit($gestion);
        $fichier = tempnam(sys_get_temp_dir(), 'echeancier');
        file_put_contents($fichier, mb_convert_encoding(self::tableau(), 'Windows-1252', 'UTF-8'));
        try {
            $reponse = $gestion->televerser($url.'/import/apercu', ['nature' => 'pret'], ['fichier' => (string) $fichier], $url.'/import');
        } finally {
            unlink((string) $fichier);
        }
        self::assertSame(200, $reponse->statut(), self::texte($reponse->corps()));
        self::assertStringContainsString('Intérêts', self::texte($reponse->corps()), 'Windows-1252 relu');
        self::assertStringContainsString('4 échéance(s)', self::texte($reponse->corps()));
    }

    public function testToutEstReserveAFinancesEtCorbeille(): void
    {
        $gestion = $this->connecte('gestion', '192.0.2.20', self::LISTE);
        $this->pdo->exec("INSERT INTO tiers (type, nom) VALUES ('organisation', 'Banque Discrète')");
        $tiers = (string) $this->pdo->lastInsertId();
        $url = $this->credit($gestion, ['libelle' => 'Prêt secret', 'tiers_id' => $tiers, 'capital' => '4321']);
        $this->envoyer($gestion, $url, "Date;Capital\n05/01/2026;4321", ['col_date' => '0', 'col_capital' => '1', 'col_numero' => '', 'col_interets' => '', 'col_assurance' => '', 'col_restant_du' => '']);
        $echeancier = $this->nombre('SELECT id FROM maison_patrimoine_echeanciers');
        $pages = [self::LISTE, self::LISTE.'/nouveau', $url, $url.'/modifier', $url.'/import'];
        $ecritures = [self::LISTE, $url, $url.'/import/apercu', $url.'/import', $url.'/echeanciers/'.$echeancier.'/supprimer', $url.'/corbeille'];
        foreach (['lecteur' => '192.0.2.21', 'parent' => '192.0.2.22'] as $compte => $ip) {
            $nav = $this->connecte($compte, $ip);
            foreach ($pages as $page) {
                self::assertSame(403, $nav->get($page)->statut(), $compte.' '.$page);
            }
            foreach ($ecritures as $page) {
                self::assertSame(403, $nav->post($page, ['libelle' => 'X', 'texte' => 'a;b'], true, '/')->statut(), $compte.' POST '.$page);
            }
            foreach (['/', '/maison-patrimoine', '/recherche?q=secret', '/tiers/'.$tiers] as $page) {
                self::assertDoesNotMatchRegularExpression('/Prêt secret|4.321,00|Crédit immobilier/u', $nav->get($page)->corps(), $compte.' '.$page);
            }
        }
        foreach ([self::LISTE, $url] as $page) {
            self::assertSame(302, $this->navigateur(ip: '192.0.2.23')->get($page)->statut(), $page);
        }
        self::assertStringContainsString('Crédit immobilier', $gestion->get('/maison-patrimoine')->corps());

        $id = $this->nombre('SELECT id FROM maison_patrimoine_credits');
        $gestion->get($url);
        self::assertSame(303, $gestion->post($url.'/corbeille', [], true, $url)->statut());
        self::assertSame(404, $gestion->get($url)->statut());
        self::assertStringContainsString('Prêt secret', self::texte($gestion->get('/corbeille')->corps()));
        self::assertSame(303, $gestion->post('/corbeille/maison_patrimoine.credit/'.$id.'/restaurer', [], true, '/corbeille')->statut());
        $gestion->get($url);
        self::assertSame(303, $gestion->post($url.'/corbeille', [], true, $url)->statut());
        self::assertContains($gestion->post('/corbeille/maison_patrimoine.credit/'.$id.'/supprimer', ['confirmer' => '1'], true, '/corbeille')->statut(), [302, 303]);
        self::assertSame(0, $this->nombre('SELECT COUNT(*) FROM maison_patrimoine_echeances'));
    }
}
