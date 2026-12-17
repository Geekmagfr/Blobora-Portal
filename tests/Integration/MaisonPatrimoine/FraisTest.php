<?php

declare(strict_types=1);

namespace Blobora\Tests\Integration\MaisonPatrimoine;

use Blobora\Core\Domain\Securite\Role;
use Blobora\Core\Infrastructure\Persistence\Connexion;
use Blobora\Modules\Maison_patrimoine\Module as ModuleMaison;
use Blobora\Modules\Maison_patrimoine\Service\ReferencesListesMaison;
use Blobora\Tests\Integration\Stock\StockInstalle;
use Blobora\Tests\Support\Navigateur;

/** MAI-06 — frais fixes, tarifs de l'énergie et leurs taxes, réservés à `finances` (SPECIFICATION §8, §13, §15). */
final class FraisTest extends StockInstalle
{
    private const FRAIS = '/maison-patrimoine/frais';

    private const TARIFS = '/maison-patrimoine/tarifs';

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

    private function categorie(string $code): string
    {
        return (string) $this->ligne("SELECT v.id FROM listes_valeurs v JOIN listes l ON l.id = v.liste_id WHERE l.code = 'maison_patrimoine.categorie_frais' AND v.code = ?", [$code])['id'];
    }

    /** @param array<string, string> $saisie */
    private function frais(Navigateur $nav, array $saisie): string
    {
        $reponse = $nav->post(self::FRAIS, $saisie + ['categorie_id' => $this->categorie('assurance'), 'periodicite' => 'mensuelle'], true, self::FRAIS.'/nouveau');
        self::assertSame(303, $reponse->statut(), self::texte($reponse->corps()));

        return self::FRAIS.'/'.$this->ligne('SELECT code FROM maison_patrimoine_frais ORDER BY id DESC LIMIT 1')['code'];
    }

    /** @param array<string, string> $saisie */
    private function poster(Navigateur $nav, string $url, array $saisie, int $attendu = 303, string $depuis = ''): string
    {
        $reponse = $nav->post($url, $saisie, true, '' === $depuis ? $url : $depuis);
        self::assertSame($attendu, $reponse->statut(), $url.' : '.self::texte($reponse->corps()));

        return $reponse->corps();
    }

    public function testUnNouveauMontantNeChangeAucunTotalPasse(): void
    {
        $gestion = $this->connecte('gestion', '192.0.2.10', self::FRAIS);
        $url = $this->frais($gestion, ['libelle' => 'Box internet', 'premiere_echeance' => '2025-01-31', 'montant' => '30']);
        self::assertSame(['2025-01-31', '30.00'], array_values($this->ligne('SELECT date_effet, montant FROM maison_patrimoine_frais_montants')));
        $fiche2025 = self::texte($gestion->get($url.'?annee=2025')->corps());
        self::assertStringContainsString('28/02/2025', $fiche2025, 'fin de mois');
        self::assertStringContainsString('360,00', $fiche2025);

        $gestion->get($url);
        $this->poster($gestion, $url.'/montants', ['date_effet' => '2026-04-01', 'montant' => '32,50'], 303, $url);
        self::assertStringContainsString('360,00', self::texte($gestion->get(self::FRAIS.'?annee=2025')->corps()), 'année passée inchangée');
        self::assertStringContainsString('382,50', self::texte($gestion->get(self::FRAIS.'?annee=2026')->corps()), '3 × 30 + 9 × 32,50');

        $gestion->get($url);
        $this->poster($gestion, $url.'/montants', ['date_effet' => '2026-04-01', 'montant' => '40'], 422, $url);
        $this->poster($gestion, $url.'/montants', ['date_effet' => '2026-05-01', 'montant' => '0'], 422, $url);
        $this->poster($gestion, $url.'/montants', ['date_effet' => '', 'montant' => '40'], 422, $url);
        $ids = array_map('intval', $this->pdo->query('SELECT id FROM maison_patrimoine_frais_montants ORDER BY date_effet')->fetchAll(\PDO::FETCH_COLUMN));
        $this->poster($gestion, $url.'/montants/'.$ids[0].'/supprimer', [], 303, $url);
        self::assertSame(2, $this->nombre('SELECT COUNT(*) FROM maison_patrimoine_frais_montants'), 'le montant initial reste');
        $this->poster($gestion, $url.'/montants/'.$ids[1].'/supprimer', [], 303, $url);
        self::assertSame(1, $this->nombre('SELECT COUNT(*) FROM maison_patrimoine_frais_montants'));
        $this->poster($gestion, $url.'/montants/999999/supprimer', [], 404, $url);

        // La première échéance ne passe pas avant le montant initial ; la résiliation arrête les échéances.
        $gestion->get($url.'/modifier');
        $base = ['libelle' => 'Box internet', 'categorie_id' => $this->categorie('abonnement'), 'periodicite' => 'mensuelle'];
        $this->poster($gestion, $url, $base + ['premiere_echeance' => '2024-12-31', 'version' => '1'], 422, $url.'/modifier');
        $this->poster($gestion, $url, $base + ['premiere_echeance' => '2025-01-31', 'fin' => '2025-01-01', 'version' => '1'], 422, $url.'/modifier');
        $this->poster($gestion, $url, $base + ['premiere_echeance' => '2025-01-31', 'fin' => '2025-06-30', 'version' => '1'], 303, $url.'/modifier');
        $this->poster($gestion, $url, $base + ['premiere_echeance' => '2025-01-31', 'version' => '1'], 409, $url.'/modifier');
        self::assertStringContainsString('180,00', self::texte($gestion->get(self::FRAIS.'?annee=2025')->corps()), 'six échéances, du 31 janvier au 30 juin');
        self::assertStringContainsString('Résilié', self::texte($gestion->get(self::FRAIS)->corps()));
        self::assertSame(1, $this->nombre("SELECT COUNT(*) FROM journal WHERE entite_type = 'maison_patrimoine.frais' AND champ = 'fin'"));
    }

    public function testUnMontantAntidateNePrendPasLaPlaceDuMontantInitial(): void
    {
        $gestion = $this->connecte('gestion', '192.0.2.13', self::FRAIS);
        $url = $this->frais($gestion, ['libelle' => 'Assurance', 'periodicite' => 'annuelle', 'premiere_echeance' => '2025-03-01', 'montant' => '300']);
        $initial = $this->nombre('SELECT id FROM maison_patrimoine_frais_montants');
        $gestion->get($url);
        $this->poster($gestion, $url.'/montants', ['date_effet' => '2025-01-01', 'montant' => '280'], 303, $url);
        $antidate = $this->nombre('SELECT MAX(id) FROM maison_patrimoine_frais_montants');
        $this->poster($gestion, $url.'/montants/'.$initial.'/supprimer', [], 303, $url);
        self::assertSame(2, $this->nombre('SELECT COUNT(*) FROM maison_patrimoine_frais_montants'), 'le montant initial reste, même antidaté par un autre');

        // La première échéance avancée sur le montant antidaté : il ne se retire plus.
        $gestion->get($url.'/modifier');
        $this->poster($gestion, $url, ['libelle' => 'Assurance', 'categorie_id' => $this->categorie('assurance'), 'periodicite' => 'annuelle', 'premiere_echeance' => '2025-01-01', 'version' => '1'], 303, $url.'/modifier');
        $gestion->get($url);
        $this->poster($gestion, $url.'/montants/'.$antidate.'/supprimer', [], 303, $url);
        self::assertSame(2, $this->nombre('SELECT COUNT(*) FROM maison_patrimoine_frais_montants'), 'la première échéance garde un montant');
    }

    public function testLeMontantActuelEstCeluiDuJour(): void
    {
        $gestion = $this->connecte('gestion', '192.0.2.14', self::FRAIS);
        $jour = static fn (string $decalage): string => (new \DateTimeImmutable($decalage))->format('Y-m-d');
        $url = $this->frais($gestion, ['libelle' => 'Assurance', 'periodicite' => 'annuelle', 'premiere_echeance' => $jour('-330 days'), 'montant' => '300']);
        $gestion->get($url);
        $this->poster($gestion, $url.'/montants', ['date_effet' => $jour('+20 days'), 'montant' => '400'], 303, $url);
        // La colonne « Montant actuel » précède celle de la prochaine échéance ; le total de l'année dépend de la date du jour.
        self::assertSame(1, preg_match('#<td class="mp-montant">([^<]*)</td>\s*<td>#', $gestion->get(self::FRAIS)->corps(), $colonne));
        self::assertStringContainsString('300,00', $colonne[1], 'une hausse à venir n\'est pas le montant actuel');
    }

    public function testSaisieRefusee(): void
    {
        $gestion = $this->connecte('gestion', '192.0.2.11', self::FRAIS.'/nouveau');
        $bon = ['libelle' => 'Taxe foncière', 'categorie_id' => $this->categorie('impots'), 'periodicite' => 'annuelle', 'premiere_echeance' => '2026-10-15', 'montant' => '1180'];
        foreach (['libelle' => '', 'categorie_id' => '999999', 'periodicite' => 'hebdomadaire', 'premiere_echeance' => '2026-02-30', 'montant' => '-3', 'tiers_id' => '999999'] as $champ => $faux) {
            $this->poster($gestion, self::FRAIS, [$champ => $faux] + $bon, 422, self::FRAIS.'/nouveau');
        }
        $typeTravaux = (string) $this->ligne("SELECT v.id FROM listes_valeurs v JOIN listes l ON l.id = v.liste_id WHERE l.code = 'maison_patrimoine.type_travaux' LIMIT 1")['id'];
        $this->poster($gestion, self::FRAIS, ['categorie_id' => $typeTravaux] + $bon, 422, self::FRAIS.'/nouveau');
        self::assertSame(0, $this->nombre('SELECT COUNT(*) FROM maison_patrimoine_frais'));
    }

    public function testUnTarifCourtJusquAuSuivant(): void
    {
        $gestion = $this->connecte('gestion', '192.0.2.12', self::TARIFS.'/nouveau');
        $hc = ['energie' => 'electricite', 'option_tarifaire' => 'heures_creuses'];
        $this->poster($gestion, self::TARIFS, $hc + ['date_effet' => '2026-02-01', 'prix_unitaire' => '0,2068', 'abonnement_mensuel' => '15,47', 'taxe_tva_prix' => '0,0345', 'taxe_cta_abonnement' => '2,11'], 303, self::TARIFS.'/nouveau');
        $premier = (string) $this->nombre('SELECT MAX(id) FROM maison_patrimoine_tarifs');
        $this->poster($gestion, self::TARIFS, $hc + ['date_effet' => '2026-08-01', 'prix_unitaire' => '0,2146'], 303, self::TARIFS.'/nouveau');
        $second = (string) $this->nombre('SELECT MAX(id) FROM maison_patrimoine_tarifs');
        self::assertSame('0.20680', $this->ligne('SELECT prix_unitaire FROM maison_patrimoine_tarifs WHERE id = ?', [$premier])['prix_unitaire']);
        $page = self::texte($gestion->get(self::TARIFS)->corps());
        self::assertStringContainsString('Du 01/02/2026 au 31/07/2026', $page);
        self::assertStringContainsString('Depuis le 01/08/2026', $page);
        self::assertStringContainsString('0,0345', $page);

        foreach ([
            ['energie' => 'gaz', 'option_tarifaire' => 'heures_creuses', 'date_effet' => '2026-01-01', 'prix_unitaire' => '0,11'],
            $hc + ['date_effet' => '2026-08-01', 'prix_unitaire' => '0,30'],
            $hc + ['date_effet' => '2026-09-01', 'prix_unitaire' => '0,123456'],
            $hc + ['date_effet' => '2026-09-01', 'prix_unitaire' => '0,10', 'taxe_accise_prix' => '0,06', 'taxe_tva_prix' => '0,05'],
            $hc + ['date_effet' => '2026-09-01', 'prix_unitaire' => '0,10', 'taxe_cta_abonnement' => '1'],
            $hc + ['date_effet' => '2026-09-01', 'prix_unitaire' => '0,10', 'abonnement_mensuel' => '2', 'taxe_cta_abonnement' => '2,01'],
            ['energie' => 'fioul', 'option_tarifaire' => 'base', 'date_effet' => '2026-09-01', 'prix_unitaire' => '0,10'],
        ] as $faux) {
            $this->poster($gestion, self::TARIFS, $faux, 422, self::TARIFS.'/nouveau');
        }
        self::assertSame(2, $this->nombre('SELECT COUNT(*) FROM maison_patrimoine_tarifs'));

        // Corriger : version contrôlée, taxes remplacées ; supprimer le second prolonge le premier.
        $gestion->get(self::TARIFS.'/'.$premier.'/modifier');
        $this->poster($gestion, self::TARIFS.'/'.$premier, $hc + ['date_effet' => '2026-02-01', 'prix_unitaire' => '0,2070', 'abonnement_mensuel' => '15,47', 'version' => '1'], 303, self::TARIFS.'/'.$premier.'/modifier');
        $this->poster($gestion, self::TARIFS.'/'.$premier, $hc + ['date_effet' => '2026-02-01', 'prix_unitaire' => '0,2071', 'version' => '1'], 409, self::TARIFS.'/'.$premier.'/modifier');
        self::assertSame(0, $this->nombre('SELECT COUNT(*) FROM maison_patrimoine_tarifs_taxes'));
        $this->poster($gestion, self::TARIFS.'/'.$second.'/supprimer', [], 303, self::TARIFS.'/'.$second.'/modifier');
        self::assertStringContainsString('Depuis le 01/02/2026', self::texte($gestion->get(self::TARIFS)->corps()));
        self::assertSame(404, $gestion->get(self::TARIFS.'/'.$second.'/modifier')->statut());
        self::assertSame(3, $this->nombre("SELECT COUNT(*) FROM journal WHERE entite_type = 'maison_patrimoine.tarif' AND type_evenement IN ('creation', 'suppression')"));
    }

    public function testToutEstReserveAFinances(): void
    {
        $gestion = $this->connecte('gestion', '192.0.2.20', self::FRAIS);
        $this->pdo->exec("INSERT INTO tiers (type, nom) VALUES ('organisation', 'Mutuelle Discrète')");
        $tiers = (string) $this->pdo->lastInsertId();
        $url = $this->frais($gestion, ['libelle' => 'Assurance secrète', 'tiers_id' => $tiers, 'premiere_echeance' => '2026-01-10', 'montant' => '4321']);
        $gestion->get(self::TARIFS.'/nouveau');
        $this->poster($gestion, self::TARIFS, ['energie' => 'gaz', 'option_tarifaire' => 'base', 'date_effet' => '2026-01-01', 'prix_unitaire' => '0,1111', 'tiers_id' => $tiers], 303, self::TARIFS.'/nouveau');
        $tarif = self::TARIFS.'/'.$this->nombre('SELECT MAX(id) FROM maison_patrimoine_tarifs');
        $montant = (string) $this->nombre('SELECT id FROM maison_patrimoine_frais_montants');
        $pages = [self::FRAIS, self::FRAIS.'/nouveau', $url, $url.'/modifier', self::TARIFS, self::TARIFS.'/nouveau', $tarif.'/modifier'];
        $ecritures = [self::FRAIS, $url, $url.'/montants', $url.'/montants/'.$montant.'/supprimer', $url.'/corbeille', self::TARIFS, $tarif, $tarif.'/supprimer'];
        foreach ($pages as $page) {
            self::assertSame(200, $gestion->get($page)->statut(), $page);
        }

        foreach (['lecteur' => '192.0.2.21', 'parent' => '192.0.2.22'] as $compte => $ip) {
            $nav = $this->connecte($compte, $ip);
            foreach ($pages as $page) {
                self::assertSame(403, $nav->get($page)->statut(), $compte.' '.$page);
            }
            foreach ($ecritures as $page) {
                self::assertSame(403, $nav->post($page, ['libelle' => 'X', 'montant' => '1'], true, '/')->statut(), $compte.' POST '.$page);
            }
            foreach (['/', '/maison-patrimoine', '/recherche?q=secr%C3%A8te', '/tiers/'.$tiers] as $page) {
                $corps = $nav->get($page)->corps();
                self::assertDoesNotMatchRegularExpression('/Assurance secrète|4.321,00|0,1111|Frais fixes/u', $corps, $compte.' '.$page);
            }
        }
        $anonyme = $this->navigateur(ip: '192.0.2.23');
        foreach ([self::FRAIS, $url, self::TARIFS] as $page) {
            self::assertSame(302, $anonyme->get($page)->statut(), $page);
        }
        self::assertSame(403, $gestion->post($url.'/montants', ['date_effet' => '2026-05-01', 'montant' => '1', '_csrf' => 'faux'], false)->statut());
        self::assertStringContainsString('Frais fixes', $gestion->get('/maison-patrimoine')->corps(), 'menu pour les gestionnaires');
        self::assertSame(0, $this->nombre('SELECT COUNT(*) FROM maison_patrimoine_frais_montants WHERE montant = 1'));
    }

    public function testCorbeilleEtListes(): void
    {
        $gestion = $this->connecte('gestion', '192.0.2.30', self::FRAIS);
        $url = $this->frais($gestion, ['libelle' => 'Assurance auto du garage', 'premiere_echeance' => '2026-03-01', 'montant' => '25']);
        $id = $this->nombre('SELECT id FROM maison_patrimoine_frais');
        $gestion->get($url);
        $this->poster($gestion, $url.'/corbeille', [], 303, $url);
        self::assertSame(404, $gestion->get($url)->statut());
        self::assertStringNotContainsString('Assurance auto du garage', $gestion->get(self::FRAIS)->corps());
        self::assertStringContainsString('Assurance auto du garage', self::texte($gestion->get('/corbeille')->corps()));
        self::assertSame(303, $gestion->post('/corbeille/maison_patrimoine.frais/'.$id.'/restaurer', [], true, '/corbeille')->statut());
        self::assertSame(200, $gestion->get($url)->statut());

        // Une catégorie utilisée ne se supprime pas : la liste compte les frais fixes.
        $references = $this->kernelReferences();
        self::assertSame(1, $references->utilisations((int) $this->categorie('assurance')));
        $references->remplacer((int) $this->categorie('assurance'), (int) $this->categorie('autre'));
        self::assertSame($this->categorie('autre'), (string) $this->ligne('SELECT categorie_id FROM maison_patrimoine_frais')['categorie_id']);

        $gestion->get($url);
        $this->poster($gestion, $url.'/corbeille', [], 303, $url);
        self::assertContains($gestion->post('/corbeille/maison_patrimoine.frais/'.$id.'/supprimer', ['confirmer' => '1'], true, '/corbeille')->statut(), [302, 303]);
        self::assertSame(0, $this->nombre('SELECT COUNT(*) FROM maison_patrimoine_frais_montants'));
        self::assertGreaterThan(0, $this->nombre("SELECT COUNT(*) FROM journal WHERE entite_type = 'maison_patrimoine.frais' AND type_evenement = 'suppression_definitive'"));
    }

    private function kernelReferences(): ReferencesListesMaison
    {
        $kernel = $this->navigateur(ip: '192.0.2.39')->kernel();
        $kernel->demarrer();

        return new ReferencesListesMaison($kernel->conteneur()->get(Connexion::class));
    }
}
