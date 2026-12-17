<?php

declare(strict_types=1);

namespace Blobora\Tests\Integration\MaisonPatrimoine;

use Blobora\Core\Domain\Securite\Role;
use Blobora\Core\Infrastructure\Persistence\UtilisateurDepot;
use Blobora\Core\Service\OperationRefusee;
use Blobora\Modules\Maison_patrimoine\Domain\Echeance;
use Blobora\Modules\Maison_patrimoine\Domain\Rattachement;
use Blobora\Modules\Maison_patrimoine\Module as ModuleMaison;
use Blobora\Modules\Maison_patrimoine\Service\GestionInterventions;
use Blobora\Tests\Integration\Stock\StockInstalle;
use Blobora\Tests\Support\Images;
use Blobora\Tests\Support\Navigateur;

/** MAI-04 — équipements, garanties, entretien préventif et interventions (SPECIFICATION §6, §13, §15). */
final class EquipementsTest extends StockInstalle
{
    private const URL = '/maison-patrimoine/equipements';

    private const CHANTIERS = '/maison-patrimoine/chantiers';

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

    private function connecte(string $identifiant, string $ip): Navigateur
    {
        $nav = $this->navigateur(ip: $ip);
        $nav->connecter($identifiant, self::MOT_DE_PASSE);
        $nav->oublierJeton();
        $nav->get(self::URL);

        return $nav;
    }

    /** @param array<string, mixed> $saisie */
    private function equipement(Navigateur $nav, array $saisie): string
    {
        $reponse = $nav->post(self::URL, $saisie, true, self::URL.'/nouveau');
        self::assertSame(303, $reponse->statut(), self::texte($reponse->corps()));

        return self::URL.'/'.$this->ligne('SELECT code FROM maison_patrimoine_equipements ORDER BY id DESC LIMIT 1')['code'];
    }

    /** @param array<string, string> $saisie */
    private function poster(Navigateur $nav, string $fiche, string $suite, array $saisie = [], int $attendu = 303): void
    {
        $reponse = $nav->post($fiche.$suite, $saisie, true, $fiche);
        self::assertSame($attendu, $reponse->statut(), $suite.' : '.self::texte($reponse->corps()));
    }

    private function dernier(string $table): string
    {
        return (string) $this->nombre('SELECT MAX(id) FROM maison_patrimoine_'.$table);
    }

    private static function jour(string $decalage = ''): string
    {
        return (new \DateTimeImmutable('today '.$decalage))->format('Y-m-d');
    }

    private static function affichee(string $date): string
    {
        return (new \DateTimeImmutable($date))->format('d/m/Y');
    }

    public function testFinDeGarantieEtProchaineDateCalculeesFinsDeMoisComprises(): void
    {
        $parent = $this->connecte('parent', '192.0.2.10');
        $url = $this->equipement($parent, ['nom' => 'Chaudière', 'marque' => 'Thermo', 'date_pose' => '2024-02-29']);
        $this->poster($parent, $url, '/garanties', ['nature' => 'constructeur', 'debut' => '2024-08-31', 'duree_mois' => '6']);
        $this->poster($parent, $url, '/entretiens', ['operation' => 'Vidange', 'frequence_mois' => '12', 'derniere_realisation' => '']);
        $fiche = self::texte($parent->get($url)->corps());
        self::assertStringContainsString('Du 31/08/2024 au 28/02/2025 (6 mois)', $fiche);
        self::assertStringContainsString('Expirée', $fiche);
        self::assertStringContainsString('Prochaine date : 28/02/2025', $fiche, 'sans réalisation : à partir de la pose');

        $this->poster($parent, $url, '/garanties', ['nature' => 'inconnue', 'debut' => '2024-08-31', 'duree_mois' => '6'], 422);
        $this->poster($parent, $url, '/garanties', ['nature' => 'autre', 'debut' => '', 'duree_mois' => '6'], 422);
        foreach (['0', '601', '-1', '2,5', ''] as $mois) {
            $this->poster($parent, $url, '/garanties', ['nature' => 'autre', 'debut' => '2024-08-31', 'duree_mois' => $mois], 422);
        }
        $sansPose = $this->equipement($parent, ['nom' => 'Adoucisseur']);
        $this->poster($parent, $sansPose, '/entretiens', ['operation' => 'Sel', 'frequence_mois' => '2', 'derniere_realisation' => ''], 422);
        $this->poster($parent, $sansPose, '/entretiens', ['operation' => 'Sel', 'frequence_mois' => '2', 'derniere_realisation' => self::jour('+1 day')], 422);
        self::assertSame(1, $this->nombre('SELECT COUNT(*) FROM maison_patrimoine_entretiens'));
    }

    public function testFaitCreeLInterventionEtReplanifie(): void
    {
        $parent = $this->connecte('parent', '192.0.2.11');
        $url = $this->equipement($parent, ['nom' => 'Poêle à bois']);
        $this->poster($parent, $url, '/entretiens', ['operation' => 'Ramonage', 'frequence_mois' => '12', 'derniere_realisation' => self::jour('-400 days')]);
        $id = $this->dernier('entretiens');
        self::assertStringContainsString('En retard', self::texte($parent->get($url)->corps()));
        self::assertStringContainsString('« Ramonage » devait être fait', self::texte($parent->get('/')->corps()));

        $parent->get($url);
        $this->poster($parent, $url, '/entretiens/'.$id.'/fait', ['version' => '1']);
        $intervention = $this->ligne('SELECT * FROM maison_patrimoine_interventions');
        self::assertSame([self::jour(), 'Ramonage', $id], [$intervention['date_intervention'], $intervention['description'], (string) $intervention['entretien_id']]);
        $prochaine = Echeance::ajouterMois(self::jour(), 12);
        self::assertStringContainsString('Prochaine date : '.self::affichee($prochaine), self::texte($parent->get($url)->corps()));
        self::assertStringNotContainsString('Ramonage', self::texte($parent->get('/')->corps()));

        // Un second envoi de la même page ne compte pas deux fois.
        $parent->post($url.'/entretiens/'.$id.'/fait', ['version' => '1'], true, $url);
        self::assertSame(1, $this->nombre('SELECT COUNT(*) FROM maison_patrimoine_interventions'));

        // Corriger la date replanifie à partir de la réalisation réelle ; retirer l'intervention rend l'ancienne date.
        $reelle = self::jour('-40 days');
        $this->poster($parent, $url, '/interventions/'.$intervention['id'], ['date_intervention' => $reelle, 'entretien_id' => $id, 'description' => 'Ramonage', 'version' => '1']);
        self::assertStringContainsString('Dernière réalisation le '.self::affichee($reelle), self::texte($parent->get($url)->corps()));
        $this->poster($parent, $url, '/interventions/'.$intervention['id'].'/supprimer');
        self::assertStringContainsString('Dernière réalisation le '.self::affichee(self::jour('-400 days')), self::texte($parent->get($url)->corps()));

        // Arrêter l'entretien garde les interventions.
        $this->poster($parent, $url, '/interventions', ['date_intervention' => self::jour('-3 days'), 'entretien_id' => $id, 'description' => 'Conduit nettoyé']);
        $this->poster($parent, $url, '/entretiens/'.$id.'/supprimer');
        self::assertSame(1, $this->nombre('SELECT COUNT(*) FROM maison_patrimoine_interventions WHERE entretien_id IS NULL'));
    }

    public function testAFaireQuinzeEtSoixanteJours(): void
    {
        $parent = $this->connecte('parent', '192.0.2.12');
        $url = $this->equipement($parent, ['nom' => 'Ventilation']);
        // 24 mois valent 730 ou 731 jours : la fin tombe dans 39 à 41 jours.
        $this->poster($parent, $url, '/garanties', ['nature' => 'conformite', 'debut' => self::jour('-690 days'), 'duree_mois' => '24']);
        $this->poster($parent, $url, '/garanties', ['nature' => 'decennale', 'debut' => self::jour('-30 days'), 'duree_mois' => '120']);
        $this->poster($parent, $url, '/entretiens', ['operation' => 'Nettoyer les filtres', 'frequence_mois' => '1', 'derniere_realisation' => self::jour('-25 days')]);
        $this->poster($parent, $url, '/entretiens', ['operation' => 'Changer le moteur', 'frequence_mois' => '3', 'derniere_realisation' => self::jour('-25 days')]);
        $accueil = self::texte($parent->get('/')->corps());
        self::assertStringContainsString('« Nettoyer les filtres » est à faire', $accueil);
        self::assertStringNotContainsString('Changer le moteur', $accueil);
        self::assertStringContainsString('Une garantie finit le', $accueil);
        // Le texte est répété dans le lien pour les lecteurs d'écran : on compte les liens.
        self::assertSame(1, substr_count($parent->get('/')->corps(), 'href="'.$url.'#garanties"'), 'la décennale, lointaine, n\'est pas rappelée');
        self::assertStringNotContainsString('Nettoyer les filtres', self::texte($this->connecte('lecteur', '192.0.2.13')->get('/')->corps()), '« À faire » : seulement pour qui peut modifier');
        foreach (['/maison-patrimoine', self::URL] as $page) {
            self::assertStringContainsString('à prévoir', self::texte($parent->get($page)->corps()), $page);
        }

        $this->poster($parent, $url, '/corbeille');
        self::assertStringNotContainsString('Nettoyer les filtres', self::texte($parent->get('/')->corps()), 'à la corbeille : plus de rappel');
        self::assertSame(404, $parent->get($url)->statut());
    }

    public function testAucunCoutSansFinances(): void
    {
        $gestion = $this->connecte('gestion', '192.0.2.20');
        $equipement = $this->equipement($gestion, ['nom' => 'Portail motorisé', 'numero_serie' => 'SERIE-42']);
        self::assertSame(303, $gestion->post(self::CHANTIERS, ['titre' => 'Portail'], true, self::CHANTIERS.'/nouveau')->statut());
        $chantier = self::CHANTIERS.'/'.$this->ligne('SELECT code FROM maison_patrimoine_chantiers')['code'];
        $this->pdo->exec("INSERT INTO tiers (type, nom) VALUES ('organisation', 'Dupont Dépannage')");
        $tiers = (string) $this->pdo->lastInsertId();

        foreach ([$equipement => '192.0.2.21', $chantier => '192.0.2.24'] as $fiche => $ip) {
            $gestion->get($fiche);
            $this->poster($gestion, $fiche, '/interventions', ['date_intervention' => self::jour('-2 days'), 'description' => 'Moteur remplacé', 'tiers_id' => $tiers, 'cout' => '-5'], 422);
            $this->poster($gestion, $fiche, '/interventions', ['date_intervention' => self::jour('-2 days'), 'description' => 'Moteur remplacé', 'tiers_id' => $tiers, 'cout' => '4 777,77']);
            $id = $this->dernier('interventions');
            self::assertMatchesRegularExpression('/4\s777,77/u', self::texte($gestion->get($fiche)->corps()));
            self::assertStringContainsString('4777,77', $gestion->get($fiche.'/interventions/'.$id.'/modifier')->corps());

            $lecteur = $this->connecte('lecteur', $ip);
            $html = $lecteur->get($fiche)->corps();
            self::assertStringContainsString('Moteur remplacé', $html);
            self::assertDoesNotMatchRegularExpression('/4\D{0,8}777|Coût de l|Dupont/u', $html, 'ni montant, ni intervenant pour un Lecteur');

            $parent = $this->connecte('parent', substr($ip, 0, -1).((int) substr($ip, -1) + 1));
            foreach ([$fiche, $fiche.'/interventions/'.$id.'/modifier', self::URL, '/maison-patrimoine', '/', '/recherche?q=Portail'] as $page) {
                $reponse = $parent->get($page);
                self::assertSame(200, $reponse->statut(), $page);
                self::assertDoesNotMatchRegularExpression('/4\D{0,8}777|Coût de l|name="cout"/u', $reponse->corps(), $page);
            }
            self::assertStringContainsString('Dupont Dépannage', $parent->get($fiche)->corps());
            $this->poster($parent, $fiche, '/interventions', ['date_intervention' => self::jour(), 'description' => 'X', 'cout' => '1'], 403);
            $this->poster($parent, $fiche, '/interventions/'.$id, ['date_intervention' => self::jour(), 'description' => 'X', 'cout' => '', 'version' => '1'], 403);
            // Modifier sans le droit ne touche pas au coût caché.
            $this->poster($parent, $fiche, '/interventions/'.$id, ['date_intervention' => self::jour(), 'description' => 'Moteur et carte remplacés', 'tiers_id' => $tiers, 'version' => '1']);
            self::assertSame('4777.77', $this->ligne('SELECT cout FROM maison_patrimoine_interventions WHERE id = '.$id)['cout']);
            $parent->post($fiche.'/interventions/'.$id.'/supprimer', [], true, $fiche);
            $parent->post($fiche.'/corbeille', [], true, $fiche);
            self::assertSame(1, $this->nombre('SELECT COUNT(*) FROM maison_patrimoine_interventions WHERE id = ?', [$id]));
            self::assertSame(200, $parent->get($fiche)->statut(), 'fiche avec un coût : gestionnaires seulement');
        }
        self::assertSame(0, $this->nombre("SELECT COUNT(*) FROM journal WHERE entite_type IN ('maison_patrimoine.equipement', 'maison_patrimoine.chantier') AND CONCAT_WS(' ', ancienne_valeur, nouvelle_valeur, commentaire) REGEXP '4777|Dupont'"));
        self::assertStringContainsString('SERIE-42', (string) json_encode($this->ligne('SELECT numero_serie FROM maison_patrimoine_equipements')));
        self::assertStringContainsString('Portail motorisé', self::texte($this->connecte('lecteur', '192.0.2.29')->get('/recherche?q=SERIE-42')->corps()));
        $fiche = self::texte($gestion->get('/tiers/'.$tiers)->corps());
        self::assertStringContainsString('Équipements de la maison', $fiche);
        self::assertStringContainsString('Chantiers de la maison', $fiche);
    }

    /** Page ouverte avant la mise à la corbeille : la fiche est relue sous verrou, aucun coût ne s'y ajoute. */
    public function testFicheRetireeEntreTempsRefuseToutCout(): void
    {
        $gestion = $this->connecte('gestion', '192.0.2.60');
        $this->equipement($gestion, ['nom' => 'Volet']);
        self::assertSame(303, $gestion->post(self::CHANTIERS, ['titre' => 'Volets'], true, self::CHANTIERS.'/nouveau')->statut());
        $fiches = [
            'maison_patrimoine_equipements' => Rattachement::equipement($this->ligne('SELECT * FROM maison_patrimoine_equipements')),
            'maison_patrimoine_chantiers' => Rattachement::chantier($this->ligne('SELECT * FROM maison_patrimoine_chantiers')),
        ];
        $kernel = $this->navigateur(ip: '192.0.2.61')->kernel();
        $kernel->demarrer();
        $service = $kernel->conteneur()->get(GestionInterventions::class);
        $auteur = $kernel->conteneur()->get(UtilisateurDepot::class)->parId($this->idDe('gestion'));
        self::assertNotNull($auteur);
        $saisie = ['date_intervention' => self::jour(), 'description' => 'Moteur', 'version' => '1'];
        foreach ($fiches as $table => $r) {
            [$id] = $service->creer($r, $saisie, $auteur, true);
            $i = $this->ligne('SELECT i.*, NULL AS operation FROM maison_patrimoine_interventions i WHERE i.id = '.$id);
            $this->pdo->exec("UPDATE {$table} SET supprime_le = UTC_TIMESTAMP()");
            $ecritures = [
                'modifier' => static fn () => $service->modifier($r, $i, ['cout' => '90'] + $saisie, $auteur, true),
                'creer' => static fn () => $service->creer($r, ['cout' => '90'] + $saisie, $auteur, true),
                'supprimer' => static fn () => $service->supprimer($r, $i, $auteur, true),
            ];
            foreach ($ecritures as $nom => $ecriture) {
                try {
                    $ecriture();
                    self::fail($table.' : '.$nom);
                } catch (OperationRefusee $e) {
                    self::assertSame('maison_patrimoine.erreurs.introuvable', $e->cleMessage, $nom);
                }
            }
            self::assertSame(1, $this->nombre('SELECT COUNT(*) FROM maison_patrimoine_interventions WHERE cout IS NULL AND '.$r->colonne().' = '.$r->id), $table);
        }
        self::assertSame(2, $this->nombre('SELECT COUNT(*) FROM maison_patrimoine_interventions'));
    }

    public function testDroitsSurChaqueRoute(): void
    {
        $parent = $this->connecte('parent', '192.0.2.30');
        $url = $this->equipement($parent, ['nom' => 'Alarme', 'date_pose' => '2025-01-01']);
        $autre = $this->equipement($parent, ['nom' => 'Store']);
        $this->poster($parent, $url, '/garanties', ['nature' => 'autre', 'debut' => '2025-01-01', 'duree_mois' => '12']);
        $this->poster($parent, $url, '/entretiens', ['operation' => 'Piles', 'frequence_mois' => '12']);
        $this->poster($parent, $url, '/interventions', ['date_intervention' => '2025-06-01', 'description' => 'Réglage']);
        $g = '/garanties/'.$this->dernier('garanties');
        $m = '/entretiens/'.$this->dernier('entretiens');
        $i = '/interventions/'.$this->dernier('interventions');
        $pages = ['/modifier', '/garanties/nouvelle', $g.'/modifier', '/entretiens/nouveau', $m.'/modifier', '/interventions/nouvelle', $i.'/modifier'];
        $ecritures = ['', '/corbeille', '/garanties', $g, $g.'/supprimer', '/entretiens', $m, $m.'/fait', $m.'/supprimer', '/interventions', $i, $i.'/supprimer', $i.'/photos', $i.'/photos/1/supprimer'];

        $lecteur = $this->connecte('lecteur', '192.0.2.31');
        self::assertSame(200, $lecteur->get($url)->statut());
        foreach ([self::URL.'/nouveau', ...array_map(static fn (string $p): string => $url.$p, $pages)] as $page) {
            self::assertSame(403, $lecteur->get($page)->statut(), $page);
        }
        $lecteur->get($url);
        foreach ([self::URL, ...array_map(static fn (string $p): string => $url.$p, $ecritures)] as $page) {
            self::assertSame(403, $lecteur->post($page, ['nom' => 'X'], true, $url)->statut(), 'POST '.$page);
        }
        $anonyme = $this->navigateur(ip: '192.0.2.32');
        foreach ([self::URL, $url, $url.'/modifier'] as $page) {
            self::assertSame(302, $anonyme->get($page)->statut(), $page);
        }
        foreach ($pages as $page) {
            self::assertSame(200, $parent->get($url.$page)->statut(), $page);
        }
        // Une garantie, un entretien ou une intervention ne se trouve que sur son propre équipement.
        foreach ([$g, $m, $i] as $element) {
            self::assertSame(404, $parent->get($autre.$element.'/modifier')->statut(), $element);
        }
        $this->poster($parent, $autre, '/interventions', ['date_intervention' => '2025-06-01', 'description' => 'X', 'entretien_id' => $this->dernier('entretiens')], 422);
        self::assertSame(403, $parent->post($url, ['nom' => 'X', 'version' => '1', '_csrf' => 'faux'], false)->statut());

        $parent->get($url);
        $this->poster($parent, $url, '', ['nom' => 'Alarme sans fil', 'date_pose' => '2025-01-01', 'version' => '1']);
        $this->poster($parent, $url, '', ['nom' => 'Alarme filaire', 'version' => '1'], 409);
    }

    public function testPhotosDUneInterventionEtSuppressionDefinitive(): void
    {
        $gestion = $this->connecte('gestion', '192.0.2.40');
        self::assertSame(303, $gestion->post('/admin/maison-patrimoine/pieces', ['nom' => 'Buanderie', 'niveau' => 'sous_sol'], true, '/admin/maison-patrimoine')->statut());
        $piece = (string) $this->nombre('SELECT id FROM maison_patrimoine_pieces');
        $url = $this->equipement($gestion, ['nom' => 'Lave-linge', 'piece_id' => $piece]);
        $gestion->post('/admin/maison-patrimoine/pieces/'.$piece.'/supprimer', [], true, '/admin/maison-patrimoine');
        self::assertSame(1, $this->nombre('SELECT COUNT(*) FROM maison_patrimoine_pieces'), 'pièce utilisée par un équipement');

        $gestion->get($url);
        $this->poster($gestion, $url, '/interventions', ['date_intervention' => self::jour(), 'description' => 'Courroie']);
        $i = $url.'/interventions/'.$this->dernier('interventions');
        $this->poster($gestion, $url, '/interventions', ['date_intervention' => self::jour(), 'description' => 'Autre']);
        $autre = $url.'/interventions/'.$this->dernier('interventions');
        $dossier = sys_get_temp_dir().'/maison-'.bin2hex(random_bytes(4));
        mkdir($dossier);
        self::assertSame(422, $gestion->post($i.'/photos', [], true, $i.'/modifier')->statut());
        $envoi = $gestion->televerserPlusieurs($i.'/photos', [], 'photos', [Images::jpegAvecGps($dossier, 1200, 900)], $i.'/modifier');
        self::assertSame(303, $envoi->statut(), self::texte($envoi->corps()));
        $uuid = (string) $this->ligne("SELECT f.uuid FROM photos p JOIN fichiers f ON f.id = p.fichier_id WHERE p.entite_type = 'maison_patrimoine.intervention'")['uuid'];
        $lecteur = $this->connecte('lecteur', '192.0.2.41');
        self::assertStringContainsString($i.'/images/'.$uuid, $lecteur->get($url)->corps());
        $image = $lecteur->get($i.'/images/'.$uuid);
        self::assertSame(200, $image->statut());
        self::assertStringNotContainsString('GPS', $image->corps());
        self::assertSame(200, $lecteur->get($i.'/images/'.$uuid.'/miniature')->statut());
        self::assertSame(404, $lecteur->get($autre.'/images/'.$uuid)->statut());
        self::assertNotSame(200, $this->navigateur(ip: '192.0.2.42')->get($i.'/images/'.$uuid)->statut());

        $id = $this->nombre('SELECT id FROM maison_patrimoine_equipements');
        $gestion->get($url);
        $this->poster($gestion, $url, '/corbeille');
        self::assertSame(404, $lecteur->get($i.'/images/'.$uuid)->statut(), 'à la corbeille : image non servie');
        self::assertStringContainsString('Lave-linge', self::texte($gestion->get('/corbeille')->corps()));
        self::assertSame(303, $gestion->post('/corbeille/maison_patrimoine.equipement/'.$id.'/restaurer', [], true, '/corbeille')->statut());
        $gestion->get($url);
        $this->poster($gestion, $url, '/corbeille');
        self::assertContains($gestion->post('/corbeille/maison_patrimoine.equipement/'.$id.'/supprimer', ['confirmer' => '1'], true, '/corbeille')->statut(), [302, 303]);
        foreach (['maison_patrimoine_equipements', 'maison_patrimoine_interventions', 'photos', 'fichiers'] as $table) {
            self::assertSame(0, $this->nombre('SELECT COUNT(*) FROM '.$table), $table);
        }
    }

    public function testChantierSupprimeLaisseSesEquipements(): void
    {
        $gestion = $this->connecte('gestion', '192.0.2.50');
        self::assertSame(303, $gestion->post(self::CHANTIERS, ['titre' => 'Cuisine'], true, self::CHANTIERS.'/nouveau')->statut());
        $c = $this->ligne('SELECT id, code FROM maison_patrimoine_chantiers');
        $chantier = self::CHANTIERS.'/'.$c['code'];
        self::assertStringContainsString('selected>Cuisine', $gestion->get(self::URL.'/nouveau?chantier='.$c['code'])->corps());
        $url = $this->equipement($gestion, ['nom' => 'Hotte', 'chantier_id' => (string) $c['id']]);
        $gestion->get($chantier);
        $this->poster($gestion, $chantier, '/interventions', ['date_intervention' => self::jour(), 'description' => 'Pose']);
        self::assertStringContainsString('Hotte', self::texte($gestion->get($chantier)->corps()));
        self::assertStringContainsString('Cuisine', self::texte($gestion->get($url)->corps()));
        $this->poster($gestion, $chantier, '/corbeille');
        self::assertStringNotContainsString($chantier, $gestion->get($url)->corps());
        // L'équipement reste modifiable, et garde son origine tant que le chantier est à la corbeille.
        $this->poster($gestion, $url, '', ['nom' => 'Hotte aspirante', 'chantier_id' => (string) $c['id'], 'version' => '1']);
        $gestion->post('/corbeille/maison_patrimoine.chantier/'.$c['id'].'/supprimer', ['confirmer' => '1'], true, '/corbeille');
        self::assertSame(0, $this->nombre('SELECT COUNT(*) FROM maison_patrimoine_interventions'));
        self::assertNull($this->ligne('SELECT chantier_id FROM maison_patrimoine_equipements')['chantier_id']);
        self::assertSame(200, $gestion->get($url)->statut());
    }
}
