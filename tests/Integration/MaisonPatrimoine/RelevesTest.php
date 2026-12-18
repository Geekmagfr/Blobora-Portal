<?php

declare(strict_types=1);

namespace Blobora\Tests\Integration\MaisonPatrimoine;

use Blobora\Core\Domain\Securite\Role;
use Blobora\Modules\Maison_patrimoine\Module as ModuleMaison;
use Blobora\Tests\Integration\Stock\StockInstalle;
use Blobora\Tests\Support\Navigateur;

/** MAI-09 — compteurs, relevés, import tout ou rien, tableau de bord, droits (SPECIFICATION §10.1). */
final class RelevesTest extends StockInstalle
{
    private const URL = '/maison-patrimoine/releves';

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
    private function compteur(Navigateur $nav, array $saisie): string
    {
        $nav->get(self::URL.'/compteurs/nouveau');
        $reponse = $nav->post(self::URL.'/compteurs', $saisie + ['fluide' => 'electricite', 'unite' => 'kwh', 'mode' => 'index', 'option_tarifaire' => 'base', 'actif' => '1'], true, self::URL.'/compteurs/nouveau');
        self::assertSame(303, $reponse->statut(), self::texte($reponse->corps()));

        return (string) $this->ligne('SELECT code FROM maison_patrimoine_compteurs ORDER BY id DESC LIMIT 1')['code'];
    }

    /** @param array<string, string> $saisie */
    private function releve(Navigateur $nav, string $code, string $date, string $valeur, int $attendu = 303, array $saisie = []): string
    {
        $nav->get(self::URL);
        $reponse = $nav->post(self::URL, ['compteur' => $code, 'date_releve' => $date, 'valeur' => $valeur] + $saisie, true, self::URL);
        self::assertSame($attendu, $reponse->statut(), self::texte($reponse->corps()));

        return self::texte($reponse->corps());
    }

    private static function jour(string $decalage, string $format = 'Y-m-d'): string
    {
        return (new \DateTimeImmutable($decalage))->format($format);
    }

    public function testIndexChangementEtTableauDeBord(): void
    {
        $gestion = $this->connecte('gestion', '192.0.2.10', self::URL);
        $linky = $this->compteur($gestion, ['nom' => 'Linky']);
        $parent = $this->connecte('parent', '192.0.2.11', self::URL);
        $this->releve($parent, $linky, self::jour('-2 days'), '1000');
        $this->releve($parent, $linky, self::jour('-1 day'), '1012,5');
        $this->releve($parent, $linky, self::jour('today'), '1020');
        self::assertStringContainsString('Un relevé existe déjà ce jour-là', $this->releve($parent, $linky, self::jour('today'), '900', 422));
        $this->pdo->exec('DELETE FROM maison_patrimoine_releves WHERE date_releve = CURDATE()');
        self::assertStringContainsString('inférieur au relevé précédent', $this->releve($parent, $linky, self::jour('today'), '900', 422));
        $this->releve($parent, $linky, self::jour('+1 day'), '2000', 422);
        $this->releve($parent, $linky, self::jour('today'), '5', 303, ['changement' => '1']);
        self::assertSame(3, $this->nombre('SELECT COUNT(*) FROM maison_patrimoine_releves'));

        $tableau = self::texte($parent->get(self::URL)->corps());
        // Hier : 12,5 kWh ; aujourd'hui : changement de compteur, consommation inconnue.
        self::assertMatchesRegularExpression('/Électricité\W*Pas de relevé\W*12,5 kWh/u', $tableau);
        self::assertStringNotContainsString('€', $tableau, 'pas d\'euros sans finances');
        self::assertStringContainsString('Pas de relevé', self::texte($parent->get(self::URL.'/compteurs/'.$linky)->corps()));
        self::assertStringContainsString('12,5', self::texte($parent->get(self::URL.'/compteurs/'.$linky)->corps()));
    }

    public function testEurosEtAutoconsommation(): void
    {
        $gestion = $this->connecte('gestion', '192.0.2.12', '/maison-patrimoine/tarifs/nouveau');
        $tarif = $gestion->post('/maison-patrimoine/tarifs', ['energie' => 'electricite', 'option_tarifaire' => 'base', 'date_effet' => self::jour('-400 days'), 'prix_unitaire' => '0,2000'], true, '/maison-patrimoine/tarifs/nouveau');
        self::assertSame(303, $tarif->statut(), self::texte($tarif->corps()));
        $linky = $this->compteur($gestion, ['nom' => 'Linky']);
        $production = $this->compteur($gestion, ['nom' => 'Onduleur', 'fluide' => 'solaire_production', 'mode' => 'consommation']);
        $injection = $this->compteur($gestion, ['nom' => 'Injection', 'fluide' => 'solaire_injection', 'mode' => 'consommation']);
        $this->releve($gestion, $linky, self::jour('-2 days'), '100');
        $this->releve($gestion, $linky, self::jour('-1 day'), '110');
        $this->releve($gestion, $production, self::jour('-1 day'), '8');
        $this->releve($gestion, $injection, self::jour('-1 day'), '3,25');

        $tableau = self::texte($gestion->get(self::URL)->corps());
        self::assertMatchesRegularExpression('/Électricité\W*Pas de relevé\W*10 kWh\W*2,00/u', $tableau, '10 kWh à 0,20 €');
        self::assertMatchesRegularExpression('/Autoconsommation\W*Pas de relevé\W*4,75 kWh/u', $tableau);

        $lecteur = $this->connecte('lecteur', '192.0.2.13', self::URL);
        $vu = self::texte($lecteur->get(self::URL)->corps());
        self::assertStringContainsString('10 kWh', $vu, 'les volumes sont visibles de tous');
        self::assertStringNotContainsString('2,00', $vu);
    }

    public function testImportToutOuRien(): void
    {
        $gestion = $this->connecte('gestion', '192.0.2.14', self::URL);
        $eau = $this->compteur($gestion, ['nom' => 'Eau', 'fluide' => 'eau', 'unite' => 'm3']);
        $this->releve($gestion, $eau, self::jour('-10 days'), '500');
        $import = self::URL.'/compteurs/'.$eau.'/import';
        $gestion->get($import);
        $texte = "Date;Index\n".self::jour('-20 days', 'd/m/Y').";480\n".self::jour('-10 days', 'd/m/Y').";500\n".self::jour('-5 days', 'd/m/Y').';505,5';
        $apercu = $gestion->post($import.'/apercu', ['texte' => $texte], true, $import);
        self::assertSame(200, $apercu->statut(), self::texte($apercu->corps()));
        $page = self::texte($apercu->corps());
        self::assertStringContainsString('2 relevé(s) prêt(s)', $page);
        self::assertStringContainsString('un relevé existe déjà le '.self::jour('-10 days', 'd/m/Y'), $page);
        self::assertSame(1, $this->nombre('SELECT COUNT(*) FROM maison_patrimoine_releves'), 'l\'aperçu n\'écrit rien');

        $colonnes = ['col_date' => '0', 'col_valeur' => '1', 'entete' => '1', 'colonnes_choisies' => '1'];
        $refus = $gestion->post($import, ['contenu' => base64_encode($texte)] + $colonnes, true, $import);
        self::assertSame(422, $refus->statut());
        self::assertSame(1, $this->nombre('SELECT COUNT(*) FROM maison_patrimoine_releves'), 'tout ou rien');

        $recule = "Date;Index\n".self::jour('-20 days', 'd/m/Y').";480\n".self::jour('-5 days', 'd/m/Y').';499';
        self::assertStringContainsString('inférieur au relevé précédent', self::texte($gestion->post($import, ['contenu' => base64_encode($recule)] + $colonnes, true, $import)->corps()));
        $bon = "Date;Index\n".self::jour('-20 days', 'd/m/Y').";480\n".self::jour('-5 days', 'd/m/Y').';505,5';
        $ok = $gestion->post($import, ['contenu' => base64_encode($bon)] + $colonnes, true, $import);
        self::assertSame(303, $ok->statut(), self::texte($ok->corps()));
        self::assertSame(3, $this->nombre('SELECT COUNT(*) FROM maison_patrimoine_releves'));
        self::assertSame(1, $this->nombre("SELECT COUNT(*) FROM journal WHERE entite_type = 'maison_patrimoine.compteur' AND type_evenement = 'releves_importes'"));
    }

    public function testUnChangementDeCompteurSuiviNeSeRetirePas(): void
    {
        $gestion = $this->connecte('gestion', '192.0.2.18', self::URL);
        $code = $this->compteur($gestion, ['nom' => 'Linky']);
        $this->releve($gestion, $code, self::jour('-3 days'), '1000');
        $this->releve($gestion, $code, self::jour('-2 days'), '0', 303, ['changement' => '1']);
        $this->releve($gestion, $code, self::jour('-1 day'), '10');
        $fiche = self::URL.'/compteurs/'.$code;
        $id = (int) $this->ligne('SELECT id FROM maison_patrimoine_releves WHERE changement = 1')['id'];
        $gestion->get($fiche);
        self::assertSame(303, $gestion->post($fiche.'/releves/'.$id.'/supprimer', [], true, $fiche)->statut());
        self::assertSame(3, $this->nombre('SELECT COUNT(*) FROM maison_patrimoine_releves'), 'les deux suites d\'index ne sont pas jointes');
        self::assertStringContainsString('retirez d\'abord ces relevés', self::texte($gestion->get($fiche)->corps()));
        $dernier = (int) $this->ligne('SELECT id FROM maison_patrimoine_releves ORDER BY date_releve DESC LIMIT 1')['id'];
        self::assertSame(303, $gestion->post($fiche.'/releves/'.$dernier.'/supprimer', [], true, $fiche)->statut());
        self::assertSame(303, $gestion->post($fiche.'/releves/'.$id.'/supprimer', [], true, $fiche)->statut());
        self::assertSame(1, $this->nombre('SELECT COUNT(*) FROM maison_patrimoine_releves'));
    }

    public function testDroits(): void
    {
        $gestion = $this->connecte('gestion', '192.0.2.15', self::URL);
        $code = $this->compteur($gestion, ['nom' => 'Linky']);
        $this->releve($gestion, $code, self::jour('-1 day'), '10');
        $id = (int) $this->ligne('SELECT id FROM maison_patrimoine_releves LIMIT 1')['id'];
        $fiche = self::URL.'/compteurs/'.$code;

        $lecteur = $this->connecte('lecteur', '192.0.2.16', self::URL);
        self::assertSame(200, $lecteur->get($fiche)->statut());
        self::assertSame(403, $lecteur->post(self::URL, ['compteur' => $code, 'date_releve' => self::jour('today'), 'valeur' => '11'], true, self::URL)->statut());
        self::assertSame(403, $lecteur->get($fiche.'/import')->statut());
        self::assertSame(403, $lecteur->post($fiche.'/releves/'.$id.'/supprimer', [], true, $fiche)->statut());
        $parent = $this->connecte('parent', '192.0.2.17', self::URL);
        self::assertSame(403, $parent->get(self::URL.'/compteurs/nouveau')->statut());
        self::assertSame(403, $parent->post($fiche.'/supprimer', [], true, $fiche)->statut());
        self::assertSame(303, $parent->post($fiche.'/releves/'.$id.'/supprimer', [], true, $fiche)->statut());
        self::assertSame(0, $this->nombre('SELECT COUNT(*) FROM maison_patrimoine_releves'));

        // Un compteur relevé ne se supprime pas et garde son type ; il s'archive.
        $this->releve($gestion, $code, self::jour('-1 day'), '10');
        $gestion->get($fiche);
        self::assertSame(303, $gestion->post($fiche.'/supprimer', [], true, $fiche)->statut());
        self::assertSame(1, $this->nombre('SELECT COUNT(*) FROM maison_patrimoine_compteurs'));
        $gestion->get($fiche.'/modifier');
        $version = (string) $this->ligne('SELECT version FROM maison_patrimoine_compteurs')['version'];
        $change = $gestion->post($fiche, ['nom' => 'Linky', 'fluide' => 'electricite', 'unite' => 'kwh', 'mode' => 'consommation', 'option_tarifaire' => 'base', 'version' => $version, 'actif' => '1'], true, $fiche.'/modifier');
        self::assertSame(422, $change->statut());
        self::assertSame(303, $gestion->post($fiche, ['nom' => 'Ancien Linky', 'fluide' => 'electricite', 'unite' => 'kwh', 'mode' => 'index', 'option_tarifaire' => 'base', 'version' => $version], true, $fiche.'/modifier')->statut());
        self::assertSame(0, (int) $this->ligne('SELECT actif FROM maison_patrimoine_compteurs')['actif']);
        self::assertStringContainsString('Relevés', $lecteur->get('/maison-patrimoine')->corps());
    }
}
