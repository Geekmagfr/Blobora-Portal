<?php

declare(strict_types=1);

namespace Blobora\Tests\Integration\Sco;

use Blobora\Core\Domain\Enfant\EnfantAImporter;
use Blobora\Core\Domain\Enfant\HebergementEnfantsInterface;
use Blobora\Core\Domain\Enfant\HebergementJour;
use Blobora\Core\Domain\Enfant\ImportEnfantsInterface;
use Blobora\Core\Domain\Securite\Role;
use Blobora\Core\Domain\Securite\Utilisateur;
use Blobora\Core\Infrastructure\Persistence\UtilisateurDepot;
use Blobora\Core\Kernel\Module\ElementAFaire;
use Blobora\Core\Kernel\Vues;
use Blobora\Modules\Famille\Module as ModuleFamille;
use Blobora\Modules\Sco\Accueil\AFaireSco;
use Blobora\Modules\Sco\Domain\SemaineAlternee;
use Blobora\Modules\Sco\Module as ModuleSco;
use Blobora\Modules\Sco\Service\Planning;
use Blobora\Modules\Sco\Service\Rappels;
use Blobora\Tests\Integration\Stock\StockInstalle;
use Blobora\Tests\Support\Images;
use Blobora\Tests\Support\Navigateur;

/**
 * SCO-02 — Vie scolaire 1.0.0 (modules/sco/SPECIFICATION.md §16) : visibilité des enfants,
 * inscription unique par année, créneaux sans chevauchement, heures effectives, devoirs et
 * compte de l'enfant, rappel de la veille, accès de l'enfant, conflits, invitation sans
 * Famille, démonstration.
 */
final class VieScolaireTest extends StockInstalle
{
    private int $maman;

    private int $papa;

    private int $lina;

    private int $tom;

    private int $annee;

    protected function modulesInstalles(): array
    {
        return [new ModuleFamille(), new ModuleSco()];
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->maman = $this->creerCompte('maman', Role::Contributeur);
        $this->papa = $this->creerCompte('papa', Role::Contributeur);
        $compteLina = $this->creerCompte('lina', Role::Lecteur);
        $this->pdo->exec("UPDATE utilisateurs SET email = CONCAT(identifiant, '@exemple.fr')");
        $this->lina = $this->enfant('Lina', [$this->maman]);
        $this->tom = $this->enfant('Tom', [$this->papa]);
        $this->pdo->prepare('UPDATE famille_enfants SET compte_id = ? WHERE id = ?')->execute([$compteLina, $this->lina]);

        $aujourdhui = new \DateTimeImmutable('today');
        $gestion = $this->gestionnaire('/admin/vie-scolaire');
        $reponse = $gestion->post('/admin/vie-scolaire/annees', ['libelle' => 'Année test', 'debut' => $aujourdhui->modify('-60 days')->format('Y-m-d'),
            'fin' => $aujourdhui->modify('+200 days')->format('Y-m-d')], true, '/admin/vie-scolaire');
        self::assertSame(303, $reponse->statut(), self::texte($reponse->corps()));
        $this->annee = $this->nombre("SELECT id FROM sco_annees WHERE libelle = 'Année test'");
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $classe
     *
     * @return T
     */
    private function service(string $classe): object
    {
        return $this->navigateur()->kernel()->conteneur()->get($classe);
    }

    /** @return list<string> libellés « À faire » du module pour ce compte */
    private function aFaire(int $compteId): array
    {
        $compte = $this->service(UtilisateurDepot::class)->parId($compteId) ?? throw new \LogicException('compte');

        return array_map(static fn (ElementAFaire $e): string => $e->libelle, $this->service(AFaireSco::class)->elements($compte));
    }

    /** @param list<int> $comptes */
    private function enfant(string $prenom, array $comptes): int
    {
        return $this->service(ImportEnfantsInterface::class)->creer(new EnfantAImporter($prenom, '2016-05-02', comptes: $comptes), null);
    }

    private function connecte(string $identifiant, string $ip, string $page = '/vie-scolaire/aujourdhui'): Navigateur
    {
        $nav = $this->navigateur(ip: $ip);
        $nav->connecter($identifiant, self::MOT_DE_PASSE);
        $nav->oublierJeton();
        $nav->get($page);

        return $nav;
    }

    /** @param array<string, string> $donnees */
    private function inscrire(Navigateur $nav, int $enfant, array $donnees = []): string
    {
        $reponse = $nav->post('/vie-scolaire/inscriptions', $donnees + ['enfant_id' => (string) $enfant, 'annee_id' => (string) $this->annee,
            'niveau_id' => (string) $this->valeurId('sco.niveaux', '5e'), 'classe' => '5e B'], true, '/vie-scolaire/inscriptions/nouvelle');
        self::assertSame(303, $reponse->statut(), self::texte($reponse->corps()));

        return substr((string) $reponse->entete('Location'), \strlen('/vie-scolaire/inscriptions/'));
    }

    /** @param array<string, string> $donnees */
    private function creneau(Navigateur $nav, string $code, int $jour, string $debut, string $fin, array $donnees = []): int
    {
        return $nav->post('/vie-scolaire/inscriptions/'.$code.'/creneaux', $donnees + ['jour' => (string) $jour, 'debut' => $debut, 'fin' => $fin,
            'matiere_id' => (string) $this->valeurId('sco.matieres', 'mathematiques')], true, '/vie-scolaire/inscriptions/'.$code)->statut();
    }

    public function testInscriptionUniqueEtCreneauxSansChevauchement(): void
    {
        $maman = $this->connecte('maman', '192.0.2.160');
        $code = $this->inscrire($maman, $this->lina);
        $double = $maman->post('/vie-scolaire/inscriptions', ['enfant_id' => (string) $this->lina, 'annee_id' => (string) $this->annee,
            'niveau_id' => (string) $this->valeurId('sco.niveaux', '5e')], true, '/vie-scolaire/inscriptions/nouvelle');
        self::assertSame(422, $double->statut());
        self::assertStringContainsString('déjà inscrit', self::texte($double->corps()));
        self::assertSame(1, $this->nombre('SELECT COUNT(*) FROM sco_inscriptions'));

        self::assertSame(303, $this->creneau($maman, $code, 1, '08:00', '09:00'));
        self::assertSame(422, $this->creneau($maman, $code, 1, '08:30', '09:30'), 'chevauchement refusé');
        self::assertSame(303, $this->creneau($maman, $code, 1, '09:00', '10:00'), 'créneaux bout à bout');
        self::assertSame(422, $this->creneau($maman, $code, 1, '10:00', '09:30'), 'heures inversées');

        // Avec l'alternance, un créneau A et un créneau B partagent la même heure.
        $i = $this->ligne('SELECT version FROM sco_inscriptions WHERE code = ?', [$code]);
        $maman->get('/vie-scolaire/inscriptions/'.$code.'/modifier');
        $reponse = $maman->post('/vie-scolaire/inscriptions/'.$code, ['annee_id' => (string) $this->annee, 'niveau_id' => (string) $this->valeurId('sco.niveaux', '5e'),
            'alternance' => '1', 'semaine_a' => '2026-01-07', 'version' => (string) $i['version']], true, '/vie-scolaire/inscriptions/'.$code.'/modifier');
        self::assertSame(303, $reponse->statut(), self::texte($reponse->corps()));
        self::assertSame('2026-01-05', $this->ligne('SELECT semaine_a FROM sco_inscriptions WHERE code = ?', [$code])['semaine_a'], 'ramenée au lundi');
        self::assertSame(303, $this->creneau($maman, $code, 2, '14:00', '15:00', ['semaine' => 'A']));
        self::assertSame(303, $this->creneau($maman, $code, 2, '14:00', '15:00', ['semaine' => 'B']));
        self::assertSame(422, $this->creneau($maman, $code, 2, '14:30', '15:30', ['semaine' => 'toutes']));

        // Désactiver l'alternance est refusé tant que des créneaux A ou B existent : ils auraient lieu en même temps.
        $actuelle = $this->ligne('SELECT version FROM sco_inscriptions WHERE code = ?', [$code]);
        $sansAlternance = $maman->post('/vie-scolaire/inscriptions/'.$code, ['annee_id' => (string) $this->annee, 'niveau_id' => (string) $this->valeurId('sco.niveaux', '5e'),
            'version' => (string) $actuelle['version']], true, '/vie-scolaire/inscriptions/'.$code.'/modifier');
        self::assertSame(422, $sansAlternance->statut());
        self::assertStringContainsString('désactiver l\'alternance', self::texte($sansAlternance->corps()));
        self::assertSame(1, (int) $this->ligne('SELECT alternance FROM sco_inscriptions WHERE code = ?', [$code])['alternance']);

        // Conflit : une modification sur une version dépassée → 409.
        $perime = $maman->post('/vie-scolaire/inscriptions/'.$code, ['annee_id' => (string) $this->annee, 'niveau_id' => (string) $this->valeurId('sco.niveaux', '4e'),
            'alternance' => '1', 'semaine_a' => '2026-01-07', 'version' => (string) $i['version']], true, '/vie-scolaire/inscriptions/'.$code.'/modifier');
        self::assertSame(409, $perime->statut());
        self::assertStringContainsString('modifiée par quelqu', self::texte($perime->corps()));
        self::assertGreaterThanOrEqual(5, $this->nombre("SELECT COUNT(*) FROM journal WHERE entite_type = 'sco.inscription'"));
    }

    public function testEnfantNonVisibleIntrouvablePartout(): void
    {
        $maman = $this->connecte('maman', '192.0.2.161');
        $code = $this->inscrire($maman, $this->lina, ['classe' => 'Classe-des-lynx']);
        $maman->post('/vie-scolaire/devoirs', ['inscription' => $code, 'echeance' => (new \DateTimeImmutable('tomorrow'))->format('Y-m-d'), 'consigne' => 'Poésie secrète'], true, '/vie-scolaire/devoirs/nouveau');
        self::assertSame(1, $this->nombre('SELECT COUNT(*) FROM sco_devoirs'));
        self::assertStringContainsString('Lina', self::texte($maman->get('/vie-scolaire/aujourdhui')->corps()));

        $papa = $this->connecte('papa', '192.0.2.162');
        foreach (['/vie-scolaire/aujourdhui', '/vie-scolaire/demain', '/vie-scolaire/semaine', '/vie-scolaire/devoirs', '/vie-scolaire/inscriptions', '/', '/recherche?q=lynx', '/recherche?q=secrète'] as $page) {
            $texte = self::texte($papa->get($page)->corps());
            self::assertStringNotContainsString('Lina', $texte, $page);
            self::assertStringNotContainsString('Poésie secrète', $texte, $page);
            self::assertStringNotContainsString('Classe-des-lynx', $texte, $page);
        }
        self::assertSame(404, $papa->get('/vie-scolaire/inscriptions/'.$code)->statut());
        self::assertSame(404, $papa->post('/vie-scolaire/inscriptions/'.$code.'/creneaux', ['jour' => '1', 'debut' => '08:00', 'fin' => '09:00',
            'matiere_id' => (string) $this->valeurId('sco.matieres', 'francais')], true, '/vie-scolaire/aujourdhui')->statut());
        self::assertSame(404, $papa->get('/vie-scolaire/enfants/'.$this->lina.'/acces')->statut());
        $devoir = $this->nombre('SELECT id FROM sco_devoirs');
        self::assertSame(404, $papa->post('/vie-scolaire/devoirs/'.$devoir.'/fait', ['fait' => '1', 'version' => '1'], true, '/vie-scolaire/aujourdhui')->statut());
        self::assertSame(404, $papa->post('/vie-scolaire/devoirs', ['inscription' => $code, 'echeance' => '2027-01-04', 'consigne' => 'Intrusion'], true, '/vie-scolaire/aujourdhui')->statut());
        self::assertSame(0, $this->nombre("SELECT COUNT(*) FROM sco_devoirs WHERE consigne = 'Intrusion'"));

        // Le gestionnaire voit tous les enfants.
        self::assertStringContainsString('Lina', self::texte($this->gestionnaire('/vie-scolaire/inscriptions')->get('/vie-scolaire/inscriptions')->corps()));
    }

    public function testHeuresEffectivesAvecProfesseurAbsent(): void
    {
        $maman = $this->connecte('maman', '192.0.2.163');
        $code = $this->inscrire($maman, $this->lina);
        $demain = new \DateTimeImmutable('tomorrow');
        $jour = (int) $demain->format('N');
        if ($jour > 6) {
            self::markTestSkipped('demain est un dimanche : pas de créneau possible');
        }
        foreach ([['08:00', '09:00'], ['09:00', '10:00'], ['10:15', '12:15'], ['14:00', '16:00']] as [$debut, $fin]) {
            self::assertSame(303, $this->creneau($maman, $code, $jour, $debut, $fin));
        }
        self::assertStringContainsString('Arrivée 08:00 · sortie 16:00', self::texte($maman->get('/vie-scolaire/demain')->corps()));

        foreach ([['08:00', '09:00'], ['14:00', '16:00']] as [$debut, $fin]) {
            $reponse = $maman->post('/vie-scolaire/signalements', ['inscription' => $code, 'jour' => $demain->format('Y-m-d'), 'type' => 'absent', 'debut' => $debut, 'fin' => $fin],
                true, '/vie-scolaire/signalements/nouveau');
            self::assertSame(303, $reponse->statut(), self::texte($reponse->corps()));
        }
        $texte = self::texte($maman->get('/vie-scolaire/demain')->corps());
        self::assertStringContainsString('Arrivée 09:00 · sortie 12:15', $texte, 'absent en première et en dernière heure');
        self::assertStringContainsString('Professeur absent', $texte);
        // Les boutons d'ajout et de suppression s'affichent sur la carte du jour (permission lue dans le gabarit inclus).
        $page = $maman->get('/vie-scolaire/demain')->corps();
        self::assertStringContainsString('/vie-scolaire/signalements/nouveau?inscription='.$code, $page);
        self::assertStringContainsString('/vie-scolaire/inscriptions/'.$code.'/signalements/', $page);

        // Plage incomplète refusée ; nouvelle heure d'arrivée annoncée prioritaire.
        self::assertSame(422, $maman->post('/vie-scolaire/signalements', ['inscription' => $code, 'jour' => $demain->format('Y-m-d'), 'type' => 'annule', 'debut' => '10:15'],
            true, '/vie-scolaire/signalements/nouveau')->statut());
        $maman->post('/vie-scolaire/signalements', ['inscription' => $code, 'jour' => $demain->format('Y-m-d'), 'type' => 'deplace', 'debut' => '10:15', 'fin' => '12:15', 'arrivee' => '10:00'],
            true, '/vie-scolaire/signalements/nouveau');
        self::assertStringContainsString('Arrivée 10:00 · sortie 12:15', self::texte($maman->get('/vie-scolaire/demain')->corps()));
        self::assertSame(3, $this->nombre("SELECT COUNT(*) FROM journal WHERE type_evenement = 'signalement_ajoute'"));
    }

    public function testSemaineAEtBCalculee(): void
    {
        $maman = $this->connecte('maman', '192.0.2.164');
        $code = $this->inscrire($maman, $this->lina, ['alternance' => '1', 'semaine_a' => (new \DateTimeImmutable('today'))->format('Y-m-d')]);
        $lundi = SemaineAlternee::lundi(new \DateTimeImmutable('today'));
        self::assertStringContainsString('Semaine A', self::texte($maman->get('/vie-scolaire/semaine?date='.$lundi->format('Y-m-d'))->corps()));
        self::assertStringContainsString('Semaine B', self::texte($maman->get('/vie-scolaire/semaine?date='.$lundi->modify('+7 days')->format('Y-m-d'))->corps()));
        self::assertStringContainsString('Semaine A', self::texte($maman->get('/vie-scolaire/semaine?date='.$lundi->modify('+14 days')->format('Y-m-d'))->corps()));
        self::assertNotSame('', $code);
    }

    public function testSemaineAChevalSurDeuxAnnees(): void
    {
        // L'année test finit un lundi ; la suivante commence le mardi.
        $lundi = SemaineAlternee::lundi((new \DateTimeImmutable('today'))->modify('+150 days'));
        $this->pdo->prepare('UPDATE sco_annees SET fin = ? WHERE id = ?')->execute([$lundi->format('Y-m-d'), $this->annee]);
        $reponse = $this->gestionnaire('/admin/vie-scolaire')->post('/admin/vie-scolaire/annees', ['libelle' => 'Année suivante',
            'debut' => $lundi->modify('+1 day')->format('Y-m-d'), 'fin' => $lundi->modify('+300 days')->format('Y-m-d')], true, '/admin/vie-scolaire');
        self::assertSame(303, $reponse->statut(), self::texte($reponse->corps()));
        $suivante = $this->nombre("SELECT id FROM sco_annees WHERE libelle = 'Année suivante'");

        $maman = $this->connecte('maman', '192.0.2.170');
        $this->inscrire($maman, $this->lina);
        $code = $this->inscrire($maman, $this->lina, ['annee_id' => (string) $suivante, 'classe' => '4e A', 'niveau_id' => (string) $this->valeurId('sco.niveaux', '4e')]);
        $maman->post('/vie-scolaire/devoirs', ['inscription' => $code, 'echeance' => $lundi->modify('+2 days')->format('Y-m-d'), 'consigne' => 'Rédaction de rentrée'],
            true, '/vie-scolaire/devoirs/nouveau');

        $texte = self::texte($maman->get('/vie-scolaire/semaine?date='.$lundi->format('Y-m-d'))->corps());
        self::assertStringContainsString('1 devoir(s) à rendre', $texte, 'le mercredi relève de la nouvelle année');
        self::assertStringContainsString('4e A', $texte);
    }

    public function testHebergementDuJour(): void
    {
        $maman = $this->connecte('maman', '192.0.2.171');
        $this->inscrire($maman, $this->lina);
        $demain = new \DateTimeImmutable('tomorrow');

        // Sans fournisseur (implémentation neutre du noyau) : aucune ligne, aucun message.
        self::assertStringNotContainsString('Nuit :', self::texte($maman->get('/vie-scolaire/demain')->corps()));

        // Avec un fournisseur : « chez Papa » sur la carte du jour, la semaine et la tuile.
        $fournisseur = new class($this->lina, $demain) implements HebergementEnfantsInterface {
            public function __construct(private readonly int $enfant, private readonly \DateTimeImmutable $jour)
            {
            }

            public function disponible(): bool
            {
                return true;
            }

            public function hebergements(Utilisateur $compte, int $enfantId, \DateTimeImmutable $du, \DateTimeImmutable $au): array
            {
                return $enfantId === $this->enfant && $this->jour >= $du && $this->jour <= $au ? [new HebergementJour($this->jour, 'chez Papa')] : [];
            }
        };
        $carte = $this->carteDeLina($fournisseur, $demain);
        self::assertSame('chez Papa', $carte['hebergement']);
        $html = $this->navigateur()->kernel()->conteneur()->get(Vues::class)->rendre('@sco/_carte_jour.html.twig', ['carte' => $carte, 'retour' => '/vie-scolaire/demain', 'cartable' => true, 'csrf' => null]);
        self::assertStringContainsString('Nuit : chez Papa', self::texte($html));

        // Un fournisseur en erreur n'empêche pas l'affichage : la ligne est omise.
        $enPanne = new class implements HebergementEnfantsInterface {
            public function disponible(): bool
            {
                return true;
            }

            public function hebergements(Utilisateur $compte, int $enfantId, \DateTimeImmutable $du, \DateTimeImmutable $au): array
            {
                throw new \RuntimeException('calendrier injoignable');
            }
        };
        $carte = $this->carteDeLina($enPanne, $demain);
        self::assertNull($carte['hebergement']);
        self::assertTrue($carte['inscrit']);
    }

    /** @return array<string, mixed> */
    private function carteDeLina(HebergementEnfantsInterface $fournisseur, \DateTimeImmutable $jour): array
    {
        $conteneur = $this->navigateur()->kernel()->conteneur();
        $conteneur->instance(HebergementEnfantsInterface::class, $fournisseur);
        $compte = $conteneur->get(UtilisateurDepot::class)->parId($this->maman);
        self::assertNotNull($compte);
        foreach ($conteneur->get(Planning::class)->jour($compte, $jour) as $carte) {
            if ($carte['enfant']->id === $this->lina) {
                return $carte;
            }
        }
        self::fail('Lina absente du planning');
    }

    public function testCompteDeLEnfantCocheSesDevoirsEtRienDAutre(): void
    {
        $maman = $this->connecte('maman', '192.0.2.165');
        $code = $this->inscrire($maman, $this->lina);
        $papa = $this->connecte('papa', '192.0.2.166');
        $codeTom = $this->inscrire($papa, $this->tom);
        $echeance = (new \DateTimeImmutable('tomorrow'))->format('Y-m-d');
        $maman->post('/vie-scolaire/devoirs', ['inscription' => $code, 'echeance' => $echeance, 'consigne' => 'Exercice 4'], true, '/vie-scolaire/devoirs/nouveau');
        $devoir = $this->nombre("SELECT id FROM sco_devoirs WHERE consigne = 'Exercice 4'");

        $lina = $this->connecte('lina', '192.0.2.167', '/vie-scolaire/devoirs?semaine='.$echeance);
        self::assertStringContainsString('Exercice 4', self::texte($lina->get('/vie-scolaire/devoirs?semaine='.$echeance)->corps()));
        self::assertStringNotContainsString('/vie-scolaire/signalements/nouveau', $lina->get('/vie-scolaire/demain')->corps(), 'pas de bouton d\'ajout pour le compte de l\'enfant');
        $reponse = $lina->post('/vie-scolaire/devoirs/'.$devoir.'/fait', ['fait' => '1', 'version' => '1', 'retour' => '/vie-scolaire/devoirs'], true, '/vie-scolaire/devoirs');
        self::assertSame(303, $reponse->statut());
        $ligne = $this->ligne('SELECT fait_le, fait_par FROM sco_devoirs WHERE id = ?', [$devoir]);
        self::assertNotNull($ligne['fait_le']);
        self::assertSame($this->idDe('lina'), (int) $ligne['fait_par']);
        self::assertSame(1, $this->nombre("SELECT COUNT(*) FROM journal WHERE type_evenement = 'devoir_fait'"));

        // Toute autre écriture d'un Lecteur → 403.
        foreach ([['/vie-scolaire/devoirs', ['inscription' => $code, 'echeance' => $echeance, 'consigne' => 'Non']],
            ['/vie-scolaire/devoirs/'.$devoir, ['consigne' => 'Non', 'echeance' => $echeance, 'version' => '2']],
            ['/vie-scolaire/devoirs/'.$devoir.'/supprimer', []],
            ['/vie-scolaire/fournitures', ['inscription' => $code, 'jour' => $echeance, 'libelle' => 'Non']],
            ['/vie-scolaire/signalements', ['inscription' => $code, 'jour' => $echeance, 'type' => 'absent']],
            ['/vie-scolaire/inscriptions/'.$code.'/creneaux', ['jour' => '1', 'debut' => '08:00', 'fin' => '09:00']],
            ['/vie-scolaire/inscriptions/'.$code.'/corbeille', []],
            ['/vie-scolaire/enfants/'.$this->lina.'/acces', ['liens' => '1', 'version' => '0']],
            ['/admin/vie-scolaire/annees', ['libelle' => 'X', 'debut' => '2030-01-01', 'fin' => '2030-06-01']]] as [$url, $donnees]) {
            self::assertSame(403, $lina->post($url, $donnees, true, '/vie-scolaire/devoirs')->statut(), $url);
        }
        // Un autre Lecteur (non enfant) ne coche pas.
        $this->creerCompte('mamie', Role::Lecteur);
        $this->pdo->prepare('INSERT INTO famille_rattachements (enfant_id, utilisateur_id) VALUES (?, ?)')->execute([$this->lina, $this->idDe('mamie')]);
        $mamie = $this->connecte('mamie', '192.0.2.168', '/vie-scolaire/devoirs');
        self::assertSame(403, $mamie->post('/vie-scolaire/devoirs/'.$devoir.'/fait', ['fait' => '0', 'version' => '2'], true, '/vie-scolaire/devoirs')->statut());
        self::assertNotSame('', $codeTom);
    }

    public function testRappelDeLaVeilleUneSeuleFois(): void
    {
        $admin = $this->navigateur(ip: '192.0.2.169');
        $admin->connecter(self::ADMIN, self::MOT_DE_PASSE);
        $admin->get('/admin/parametres/courriels');
        $admin->post('/admin/parametres/courriels', ['actif' => '1', 'expediteur' => 'portail@exemple.fr', 'mode' => 'php'], true, '/admin/parametres/courriels');

        $maman = $this->connecte('maman', '192.0.2.170');
        $code = $this->inscrire($maman, $this->lina, ['classe' => 'Classe-des-lynx']);
        $papa = $this->connecte('papa', '192.0.2.171');
        $this->inscrire($papa, $this->tom);
        $rappels = $this->service(Rappels::class);
        $soir = new \DateTimeImmutable('today 18:30');

        $rappels->preparer($soir);
        self::assertSame(0, $this->nombre("SELECT COUNT(*) FROM courriels_sortants WHERE origine = 'sco.rappel.veille'"), 'rien à prévoir : aucun courriel');

        $demain = $soir->modify('+1 day')->format('Y-m-d');
        $reponse = $maman->post('/vie-scolaire/fournitures', ['inscription' => $code, 'jour' => $demain, 'fournitures' => [(string) $this->valeurId('sco.fournitures', 'compas')],
            'libelle' => 'Photo d\'identité'], true, '/vie-scolaire/fournitures/nouvelle');
        self::assertSame(303, $reponse->statut(), self::texte($reponse->corps()));

        self::assertFalse($rappels->preparer(new \DateTimeImmutable('today 17:59'))['du'], 'avant l\'heure réglée');
        self::assertSame(0, $this->nombre("SELECT COUNT(*) FROM courriels_sortants WHERE origine = 'sco.rappel.veille'"));
        $rappels->preparer($soir);
        $rappels->preparer($soir->modify('+15 minutes'));
        $rappels->preparer($soir->modify('+2 hours'));
        $courriels = $this->pdo->query("SELECT destinataire, sujet, corps FROM courriels_sortants WHERE origine = 'sco.rappel.veille'")->fetchAll(\PDO::FETCH_ASSOC);
        self::assertCount(1, $courriels, 'un seul courriel, à la mère seulement (ni le père, ni le compte de l\'enfant)');
        self::assertSame('maman@exemple.fr', $courriels[0]['destinataire']);
        self::assertStringContainsString('Compas', (string) $courriels[0]['corps']);
        self::assertStringContainsString('Photo d\'identité', (string) $courriels[0]['corps']);
        self::assertStringContainsString('Lina', (string) $courriels[0]['corps']);
        self::assertStringNotContainsString('lynx', (string) $courriels[0]['corps'], 'ni classe ni établissement');

        // Un parent qui a coupé le rappel ne reçoit rien le lendemain.
        $this->pdo->exec('DELETE FROM courriels_sortants');
        $maman->get('/vie-scolaire/demain');
        $maman->post('/vie-scolaire/rappel', ['couper' => '1'], true, '/vie-scolaire/demain');
        $maman->post('/vie-scolaire/fournitures', ['inscription' => $code, 'jour' => $soir->modify('+2 days')->format('Y-m-d'), 'libelle' => 'Gourde'], true, '/vie-scolaire/fournitures/nouvelle');
        $rappels->preparer($soir->modify('+1 day'));
        self::assertSame(0, $this->nombre("SELECT COUNT(*) FROM courriels_sortants WHERE origine = 'sco.rappel.veille'"));
    }

    public function testAccesDeLEnfantFermeParDefautEtJournalise(): void
    {
        $maman = $this->connecte('maman', '192.0.2.172', '/vie-scolaire/enfants/'.$this->lina.'/acces');
        $page = $maman->get('/vie-scolaire/enfants/'.$this->lina.'/acces');
        self::assertSame(200, $page->statut());
        self::assertStringNotContainsString('checked', $page->corps(), 'tout fermé par défaut');
        self::assertSame(303, $maman->post('/vie-scolaire/enfants/'.$this->lina.'/acces', ['liens' => '1', 'version' => '0'], true, '/vie-scolaire/enfants/'.$this->lina.'/acces')->statut());
        self::assertSame(['liens' => 1, 'documents' => 0, 'notes' => 0], array_map('intval', array_intersect_key($this->ligne('SELECT * FROM sco_acces_enfants WHERE enfant_id = ?', [$this->lina]), ['liens' => 1, 'documents' => 1, 'notes' => 1])));
        self::assertSame(1, $this->nombre("SELECT COUNT(*) FROM journal WHERE entite_type = 'sco.acces' AND champ = 'liens'"));
        self::assertSame(409, $maman->post('/vie-scolaire/enfants/'.$this->lina.'/acces', ['notes' => '1', 'version' => '0'], true, '/vie-scolaire/enfants/'.$this->lina.'/acces')->statut());
        // Un parent non rattaché ne règle pas l'accès (enfant invisible → 404).
        $papa = $this->connecte('papa', '192.0.2.173');
        self::assertSame(404, $papa->get('/vie-scolaire/enfants/'.$this->lina.'/acces')->statut());
    }

    public function testLiensScolairesEtRenvoisKeePass(): void
    {
        $maman = $this->connecte('maman', '192.0.2.180', '/vie-scolaire/liens/nouveau');
        $lien = static fn (string $adresse, array $autres = []): array => $autres + ['titre' => 'ENT du collège', 'adresse' => $adresse, 'renvoi' => 'Scolarité/ENT collège'];
        foreach (['http://ent.example.org', 'javascript:alert(1)', 'https://eleve:secret@ent.example.org'] as $refusee) {
            self::assertSame(422, $maman->post('/vie-scolaire/liens', $lien($refusee), true, '/vie-scolaire/liens/nouveau')->statut(), $refusee);
        }
        self::assertSame(422, $maman->post('/vie-scolaire/liens', $lien('https://ent.example.org', ['enfants' => [(string) $this->tom]]), true, '/vie-scolaire/liens/nouveau')->statut(),
            'enfant que la maman ne voit pas');
        self::assertSame(303, $maman->post('/vie-scolaire/liens', $lien('https://ent.example.org', ['enfants' => [(string) $this->lina]]), true, '/vie-scolaire/liens/nouveau')->statut());
        $code = (string) $this->ligne("SELECT code FROM sco_liens WHERE titre = 'ENT du collège'")['code'];
        self::assertSame(1, $this->nombre("SELECT COUNT(*) FROM journal WHERE entite_type = 'sco.lien' AND type_evenement = 'creation'"));

        $page = $maman->get('/vie-scolaire/liens')->corps();
        self::assertStringContainsString('href="https://ent.example.org"', $page);
        self::assertStringContainsString('rel="noopener noreferrer"', $page);
        self::assertStringContainsString('Scolarité/ENT collège', self::texte($page));

        // Lien réservé à Tom (créé par papa) : invisible pour la maman, qui ne voit pas Tom.
        $papa = $this->connecte('papa', '192.0.2.181', '/vie-scolaire/liens/nouveau');
        $papa->post('/vie-scolaire/liens', ['titre' => 'Rallye Lecture', 'adresse' => 'https://rallye.example.org', 'enfants' => [(string) $this->tom]], true, '/vie-scolaire/liens/nouveau');
        $codeTom = (string) $this->ligne("SELECT code FROM sco_liens WHERE titre = 'Rallye Lecture'")['code'];
        self::assertStringNotContainsString('Rallye Lecture', self::texte($maman->get('/vie-scolaire/liens')->corps()));
        self::assertSame(404, $maman->get('/vie-scolaire/liens/'.$codeTom)->statut());

        // Compte de l'enfant (Lecteur) : rien tant que l'interrupteur est fermé, y compris dans la recherche.
        $lina = $this->connecte('lina', '192.0.2.182', '/vie-scolaire/liens');
        self::assertStringNotContainsString('ENT du collège', self::texte($lina->get('/vie-scolaire/liens')->corps()));
        self::assertStringNotContainsString('Scolarité/ENT', $lina->get('/vie-scolaire/liens')->corps());
        self::assertStringNotContainsString('ENT du collège', self::texte($lina->get('/recherche?q=ENT')->corps()));
        self::assertSame(403, $lina->get('/vie-scolaire/liens/'.$code)->statut(), 'aucune modification pour un Lecteur');

        $maman->get('/vie-scolaire/enfants/'.$this->lina.'/acces');
        $maman->post('/vie-scolaire/enfants/'.$this->lina.'/acces', ['liens' => '1', 'version' => '0'], true, '/vie-scolaire/enfants/'.$this->lina.'/acces');
        $texte = self::texte($lina->get('/vie-scolaire/liens')->corps());
        self::assertStringContainsString('ENT du collège', $texte);
        self::assertStringContainsString('Scolarité/ENT collège', $texte);
        self::assertStringNotContainsString('Rallye Lecture', $texte, 'lien de Tom');
        self::assertStringContainsString('ENT du collège', self::texte($lina->get('/recherche?q=ENT')->corps()));

        // Modification avec verrou optimiste, puis corbeille et restauration.
        $maman->get('/vie-scolaire/liens/'.$code);
        $champs = $lien('https://ent.example.org/v2', ['enfants' => [(string) $this->lina], 'version' => '1']);
        self::assertSame(303, $maman->post('/vie-scolaire/liens/'.$code, $champs, true, '/vie-scolaire/liens/'.$code)->statut());
        self::assertSame(409, $maman->post('/vie-scolaire/liens/'.$code, $champs, true, '/vie-scolaire/liens/'.$code)->statut());
        self::assertSame(303, $maman->post('/vie-scolaire/liens/'.$code.'/corbeille', [], true, '/vie-scolaire/liens')->statut());
        self::assertStringNotContainsString('ENT du collège', self::texte($lina->get('/vie-scolaire/liens')->corps()));
        $id = $this->nombre('SELECT id FROM sco_liens WHERE code = ?', [$code]);
        $this->gestionnaire('/corbeille')->post('/corbeille/sco.lien/'.$id.'/restaurer', [], true, '/corbeille');
        self::assertNull($this->ligne('SELECT supprime_le FROM sco_liens WHERE id = ?', [$id])['supprime_le']);
        self::assertGreaterThanOrEqual(4, $this->nombre("SELECT COUNT(*) FROM journal WHERE entite_type = 'sco.lien' AND entite_id = ?", [$id]));
    }

    public function testNiveauDesactiveGardeLaRestrictionDuLien(): void
    {
        $maman = $this->connecte('maman', '192.0.2.183', '/vie-scolaire/liens/nouveau');
        $cinquieme = $this->valeurId('sco.niveaux', '5e');
        $maman->post('/vie-scolaire/liens', ['titre' => 'ENT', 'adresse' => 'https://ent.example.org', 'niveaux' => [(string) $cinquieme]], true, '/vie-scolaire/liens/nouveau');
        $code = (string) $this->ligne("SELECT code FROM sco_liens WHERE titre = 'ENT'")['code'];
        $this->pdo->prepare('UPDATE listes_valeurs SET actif = 0 WHERE id = ?')->execute([$cinquieme]);

        // Le niveau désactivé reste proposé et coché : enregistrer sans y toucher garde la restriction.
        $page = $maman->get('/vie-scolaire/liens/'.$code)->corps();
        self::assertMatchesRegularExpression('/value="'.$cinquieme.'" checked/', $page);
        self::assertSame(303, $maman->post('/vie-scolaire/liens/'.$code, ['titre' => 'ENT du collège', 'adresse' => 'https://ent.example.org', 'niveaux' => [(string) $cinquieme], 'version' => (string) $this->nombre('SELECT version FROM sco_liens WHERE code = ?', [$code])], true, '/vie-scolaire/liens/'.$code)->statut());
        self::assertSame(1, $this->nombre('SELECT COUNT(*) FROM sco_liens_niveaux WHERE niveau_id = ?', [$cinquieme]));
        // Un nouveau lien ne peut pas viser un niveau désactivé.
        $maman->get('/vie-scolaire/liens/nouveau');
        self::assertSame(422, $maman->post('/vie-scolaire/liens', ['titre' => 'Autre', 'adresse' => 'https://autre.example.org', 'niveaux' => [(string) $cinquieme]], true, '/vie-scolaire/liens/nouveau')->statut());
    }

    public function testSortieEtAccompagnementVisiblesDesSeulsParents(): void
    {
        $zoe = $this->enfant('Zoé', [$this->maman, $this->papa]);
        $maman = $this->connecte('maman', '192.0.2.190', '/vie-scolaire/sorties/nouvelle');
        $code = $this->inscrire($maman, $zoe);
        // La vue de la semaine va du lundi au samedi : une sortie fixée un dimanche n'y paraîtrait pas.
        $date = (new \DateTimeImmutable('today'))->modify('+5 days');
        $jour = ('7' === $date->format('N') ? $date->modify('+1 day') : $date)->format('Y-m-d');
        $sortie = static fn (array $autres = []): array => $autres + ['inscription' => $code, 'titre' => 'Musée des Beaux-Arts', 'jour' => $jour, 'depart' => '08:30', 'retour' => '16:00',
            'lieu' => '20 quai Émile Zola, Rennes', 'materiel' => 'Pique-nique et casquette', 'cout' => '12,50'];
        $maman->get('/vie-scolaire/sorties/nouvelle');
        foreach ([['cout' => 'gratuit'], ['retour' => '08:00'], ['lien' => 'http://musee.example.org'], ['reponse_avant' => (new \DateTimeImmutable($jour))->modify('+1 day')->format('Y-m-d')]] as $erreur) {
            self::assertSame(422, $maman->post('/vie-scolaire/sorties', $sortie($erreur), true, '/vie-scolaire/sorties/nouvelle')->statut(), (string) json_encode($erreur));
        }
        $reponse = $maman->post('/vie-scolaire/sorties', $sortie(), true, '/vie-scolaire/sorties/nouvelle');
        self::assertSame(303, $reponse->statut(), self::texte($reponse->corps()));
        $codeSortie = substr((string) $reponse->entete('Location'), \strlen('/vie-scolaire/sorties/'));
        self::assertSame('12.50', (string) $this->ligne('SELECT cout FROM sco_sorties WHERE code = ?', [$codeSortie])['cout']);
        self::assertSame(1, $this->nombre("SELECT COUNT(*) FROM journal WHERE entite_type = 'sco.sortie' AND type_evenement = 'creation'"));

        // Dans les vues du jour et dans « À faire » tant que la maman n'a pas répondu.
        self::assertStringContainsString('Musée des Beaux-Arts', self::texte($maman->get('/vie-scolaire/semaine?date='.$jour)->corps()));
        self::assertContains('sco.a_faire.sortie', $this->aFaire($this->maman));

        $maman->get('/vie-scolaire/sorties/'.$codeSortie);
        self::assertSame(303, $maman->post('/vie-scolaire/sorties/'.$codeSortie.'/accompagnement', ['statut' => 'disponible'], true, '/vie-scolaire/sorties/'.$codeSortie)->statut());
        self::assertSame('disponible', (string) $this->ligne('SELECT statut FROM sco_sorties_accompagnement WHERE utilisateur_id = ?', [$this->maman])['statut']);
        self::assertNotContains('sco.a_faire.sortie', $this->aFaire($this->maman));
        self::assertSame(0, $this->nombre("SELECT COUNT(*) FROM journal WHERE entite_type = 'sco.sortie' AND (nouvelle_valeur = 'disponible' OR commentaire LIKE '%disponible%' OR contexte LIKE '%disponible%')"), 'le statut ne va pas au journal');

        // L'autre parent de Zoé voit la réponse ; le gestionnaire voit la sortie, pas les réponses.
        $papa = $this->connecte('papa', '192.0.2.191', '/vie-scolaire/sorties/'.$codeSortie);
        $page = self::texte($papa->get('/vie-scolaire/sorties/'.$codeSortie)->corps());
        self::assertStringContainsString('Disponible', $page);
        $gestion = $this->gestionnaire('/vie-scolaire/sorties/'.$codeSortie);
        $page = $gestion->get('/vie-scolaire/sorties/'.$codeSortie);
        self::assertSame(200, $page->statut());
        self::assertStringNotContainsString('Disponible', self::texte($page->corps()));
        self::assertSame(403, $gestion->post('/vie-scolaire/sorties/'.$codeSortie.'/accompagnement', ['statut' => 'confirme'], true, '/vie-scolaire/sorties/'.$codeSortie)->statut());

        // Le compte de Lina ne voit pas la sortie de Zoé (enfant invisible) ; ni le statut d'aucune sortie.
        $lina = $this->connecte('lina', '192.0.2.192', '/vie-scolaire/sorties');
        self::assertSame(404, $lina->get('/vie-scolaire/sorties/'.$codeSortie)->statut());

        // Modification (verrou optimiste) puis corbeille et restauration.
        $maman->get('/vie-scolaire/sorties/'.$codeSortie.'/modifier');
        $champs = $sortie(['version' => '1', 'titre' => 'Musée et jardin']);
        self::assertSame(303, $maman->post('/vie-scolaire/sorties/'.$codeSortie.'/modifier', $champs, true, '/vie-scolaire/sorties/'.$codeSortie.'/modifier')->statut());
        self::assertSame(409, $maman->post('/vie-scolaire/sorties/'.$codeSortie.'/modifier', $champs, true, '/vie-scolaire/sorties/'.$codeSortie.'/modifier')->statut());
        self::assertSame(1, $this->nombre("SELECT COUNT(*) FROM journal WHERE entite_type = 'sco.sortie' AND type_evenement = 'modification'"), 'seul le titre a changé');
        self::assertSame(303, $maman->post('/vie-scolaire/sorties/'.$codeSortie.'/corbeille', [], true, '/vie-scolaire/sorties/'.$codeSortie)->statut());
        self::assertSame(404, $maman->get('/vie-scolaire/sorties/'.$codeSortie)->statut());
        $id = $this->nombre('SELECT id FROM sco_sorties WHERE code = ?', [$codeSortie]);
        $this->gestionnaire('/corbeille')->post('/corbeille/sco.sortie/'.$id.'/restaurer', [], true, '/corbeille');
        self::assertSame(200, $maman->get('/vie-scolaire/sorties/'.$codeSortie)->statut());
    }

    public function testSortieLointaineEtDateHorsDeLAnnee(): void
    {
        $maman = $this->connecte('maman', '192.0.2.195', '/vie-scolaire/sorties/nouvelle');
        $code = $this->inscrire($maman, $this->lina);
        $aujourdhui = new \DateTimeImmutable('today');
        $maman->get('/vie-scolaire/sorties/nouvelle');
        // Hors de l'année scolaire de l'inscription (elle finit dans 200 jours) : refusé.
        self::assertSame(422, $maman->post('/vie-scolaire/sorties', ['inscription' => $code, 'titre' => 'Voyage', 'jour' => $aujourdhui->modify('+250 days')->format('Y-m-d')], true, '/vie-scolaire/sorties/nouvelle')->statut());
        // Sortie dans cinq mois, réponse attendue demain : dans « À faire » dès aujourd'hui.
        $reponse = $maman->post('/vie-scolaire/sorties', ['inscription' => $code, 'titre' => 'Voyage', 'jour' => $aujourdhui->modify('+150 days')->format('Y-m-d'),
            'reponse_avant' => $aujourdhui->modify('+1 day')->format('Y-m-d')], true, '/vie-scolaire/sorties/nouvelle');
        self::assertSame(303, $reponse->statut(), self::texte($reponse->corps()));
        self::assertContains('sco.a_faire.sortie', $this->aFaire($this->maman));
        $codeSortie = substr((string) $reponse->entete('Location'), \strlen('/vie-scolaire/sorties/'));
        $maman->get('/vie-scolaire/sorties/'.$codeSortie.'/modifier');
        self::assertSame(422, $maman->post('/vie-scolaire/sorties/'.$codeSortie.'/modifier', ['titre' => 'Voyage', 'jour' => $aujourdhui->modify('+250 days')->format('Y-m-d'), 'version' => '1'],
            true, '/vie-scolaire/sorties/'.$codeSortie.'/modifier')->statut(), 'modification hors de l\'année refusée');
    }

    public function testSouvenirPhotosServiesSelonLaVisibiliteDeLEnfant(): void
    {
        $maman = $this->connecte('maman', '192.0.2.196', '/vie-scolaire/sorties/nouvelle');
        $code = $this->inscrire($maman, $this->lina);
        $aujourdhui = new \DateTimeImmutable('today');
        $creer = static fn (string $titre, string $jour): string => substr((string) $maman->post('/vie-scolaire/sorties', ['inscription' => $code, 'titre' => $titre, 'jour' => $jour],
            true, '/vie-scolaire/sorties/nouvelle')->entete('Location'), \strlen('/vie-scolaire/sorties/'));
        $maman->get('/vie-scolaire/sorties/nouvelle');
        $avenir = $creer('Piscine', $aujourdhui->modify('+3 days')->format('Y-m-d'));
        $passee = $creer('Musée', $aujourdhui->format('Y-m-d'));
        self::assertSame(404, $maman->get('/vie-scolaire/sorties/'.$avenir.'/souvenir')->statut(), 'pas de souvenir avant le jour de la sortie');

        $sources = $this->racine->chemin.'/sources';
        mkdir($sources);
        $page = '/vie-scolaire/sorties/'.$passee.'/souvenir';
        self::assertSame(200, $maman->get($page)->statut());
        $reponse = $maman->televerserPlusieurs('/vie-scolaire/sorties/'.$passee.'/photos', [], 'photos', [Images::png($sources, 400, 300, 'a.png'), Images::png($sources, 300, 400, 'b.png')], $page);
        self::assertSame(303, $reponse->statut());
        $photos = $this->pdo->query("SELECT p.id, f.uuid FROM photos p JOIN fichiers f ON f.id = p.fichier_id WHERE p.entite_type = 'sco.sortie' ORDER BY p.ordre")->fetchAll(\PDO::FETCH_ASSOC);
        self::assertCount(2, $photos);
        $url = '/vie-scolaire/sorties/'.$passee.'/photos/'.$photos[0]['id'];

        // Servie au parent et au compte de l'enfant, jamais en cache partagé ; l'adresse publique n'apparaît pas.
        $image = $maman->get($url.'/miniature');
        self::assertSame(200, $image->statut());
        self::assertSame('private, no-store', $image->entete('Cache-Control'));
        $fiche = $maman->get('/vie-scolaire/sorties/'.$passee)->corps();
        self::assertStringContainsString($url.'/miniature', $fiche);
        self::assertStringNotContainsString((string) $photos[0]['uuid'], $fiche);
        $lina = $this->connecte('lina', '192.0.2.197', '/vie-scolaire/sorties');
        self::assertSame(200, $lina->get($url)->statut(), 'le compte de l\'enfant voit ses souvenirs');
        self::assertSame(403, $lina->get($page)->statut(), 'mais ne les modifie pas');
        // Un parent qui ne voit pas Lina : introuvable, même avec l'identifiant de la photo.
        $papa = $this->connecte('papa', '192.0.2.198');
        self::assertSame(404, $papa->get($url)->statut());
        self::assertSame(404, $papa->get('/vie-scolaire/sorties/'.$avenir.'/photos/'.$photos[0]['id'])->statut());
        self::assertSame(403, $papa->get('/media/'.$photos[0]['uuid'])->statut(), 'ni par l\'adresse générale des fichiers');
        self::assertSame(403, $papa->get('/media/'.$photos[0]['uuid'].'/miniature')->statut());
        // Une photo d'une autre sortie ne se sert pas sous cette adresse.
        self::assertSame(404, $maman->get('/vie-scolaire/sorties/'.$avenir.'/photos/'.$photos[0]['id'])->statut());
        // Sortie redevenue à venir (date modifiée) : ses photos ne sont plus servies.
        $this->pdo->exec("UPDATE sco_sorties SET jour = DATE_ADD(CURDATE(), INTERVAL 2 DAY) WHERE code = '{$passee}'");
        self::assertSame(404, $maman->get($url)->statut());
        self::assertSame(404, $maman->get($url.'/miniature')->statut());
        $this->pdo->exec("UPDATE sco_sorties SET jour = CURDATE() WHERE code = '{$passee}'");

        // Récit et mots d'enfants, verrou optimiste, carnet.
        $version = (string) $this->nombre('SELECT version FROM sco_sorties WHERE code = ?', [$passee]);
        $texte = ['recit' => "Visite guidée.\nPique-nique au parc.", 'mots_enfants' => '« Les momies, c\'est des vrais gens ? »', 'version' => $version];
        self::assertSame(303, $maman->post($page, $texte, true, $page)->statut());
        self::assertSame(409, $maman->post($page, $texte, true, $page)->statut());
        $carnet = self::texte($maman->get('/vie-scolaire/carnet')->corps());
        self::assertStringContainsString('Musée', $carnet);
        self::assertStringContainsString('Pique-nique au parc', $carnet);
        self::assertStringNotContainsString('Piscine', $carnet, 'sortie à venir : pas encore dans le carnet');
        self::assertStringNotContainsString('Musée', self::texte($papa->get('/vie-scolaire/carnet')->corps()));

        // Retrait d'une photo, puis suppression définitive : photos et fichiers effacés.
        $maman->post($url.'/retirer', [], true, $page);
        self::assertSame(1, $this->nombre("SELECT COUNT(*) FROM photos WHERE entite_type = 'sco.sortie'"));
        $maman->post('/vie-scolaire/sorties/'.$passee.'/corbeille', [], true, '/vie-scolaire/sorties/'.$passee);
        $id = $this->nombre('SELECT id FROM sco_sorties WHERE code = ?', [$passee]);
        $this->gestionnaire('/corbeille')->post('/corbeille/sco.sortie/'.$id.'/supprimer', ['confirmer' => '1'], true, '/corbeille');
        self::assertSame(0, $this->nombre('SELECT COUNT(*) FROM sco_sorties WHERE id = ?', [$id]));
        self::assertSame(0, $this->nombre("SELECT COUNT(*) FROM photos WHERE entite_type = 'sco.sortie'"));
        self::assertSame(0, $this->nombre('SELECT COUNT(*) FROM fichiers WHERE uuid IN (?, ?)', [$photos[0]['uuid'], $photos[1]['uuid']]), 'fichiers effacés');
    }

    public function testSuppressionDefinitiveDeLInscriptionEffaceLesPhotosDesSouvenirs(): void
    {
        $maman = $this->connecte('maman', '192.0.2.199', '/vie-scolaire/sorties/nouvelle');
        $code = $this->inscrire($maman, $this->lina);
        $sortie = substr((string) $maman->post('/vie-scolaire/sorties', ['inscription' => $code, 'titre' => 'Zoo', 'jour' => (new \DateTimeImmutable('today'))->format('Y-m-d')],
            true, '/vie-scolaire/sorties/nouvelle')->entete('Location'), \strlen('/vie-scolaire/sorties/'));
        $sources = $this->racine->chemin.'/sources';
        mkdir($sources);
        $maman->televerserPlusieurs('/vie-scolaire/sorties/'.$sortie.'/photos', [], 'photos', [Images::png($sources, 400, 300, 'zoo.png')], '/vie-scolaire/sorties/'.$sortie.'/souvenir');
        $uuid = (string) $this->ligne("SELECT f.uuid FROM photos p JOIN fichiers f ON f.id = p.fichier_id WHERE p.entite_type = 'sco.sortie'")['uuid'];
        $maman->get('/vie-scolaire/inscriptions/'.$code);
        $maman->post('/vie-scolaire/inscriptions/'.$code.'/corbeille', [], true, '/vie-scolaire/inscriptions/'.$code);
        $id = $this->nombre('SELECT id FROM sco_inscriptions WHERE code = ?', [$code]);
        $this->gestionnaire('/corbeille')->post('/corbeille/sco.inscription/'.$id.'/supprimer', ['confirmer' => '1'], true, '/corbeille');
        self::assertSame(0, $this->nombre('SELECT COUNT(*) FROM sco_sorties'));
        self::assertSame(0, $this->nombre("SELECT COUNT(*) FROM photos WHERE entite_type = 'sco.sortie'"), 'aucune photo orpheline');
        self::assertSame(0, $this->nombre('SELECT COUNT(*) FROM fichiers WHERE uuid = ?', [$uuid]));
    }

    public function testPhotoDeClasseIdentifieeEtServieSelonLaVisibilite(): void
    {
        $maman = $this->connecte('maman', '192.0.2.201', '/vie-scolaire/photos-classe/nouvelle');
        $code = $this->inscrire($maman, $this->lina);
        $sources = $this->racine->chemin.'/sources';
        mkdir($sources);
        $page = '/vie-scolaire/photos-classe/nouvelle';
        self::assertSame(422, $maman->televerser('/vie-scolaire/photos-classe', ['titre' => 'Sans enfant'], ['image' => Images::png($sources, 400, 300, 'vide.png')], $page)->statut());
        $reponse = $maman->televerser('/vie-scolaire/photos-classe', ['titre' => 'Photo officielle', 'jour' => '', 'inscriptions' => [$code]], ['image' => Images::png($sources, 400, 300, 'classe.png')], $page);
        self::assertSame(303, $reponse->statut(), self::texte($reponse->corps()));
        $photo = substr((string) $reponse->entete('Location'), \strlen('/vie-scolaire/photos-classe/'), 10);
        $reperes = '/vie-scolaire/photos-classe/'.$photo.'/reperes';
        self::assertSame(200, $maman->get($reperes)->statut());

        // Repères : l'enfant, un camarade, une ATSEM, un visage pas encore nommé.
        foreach ([['x' => '50', 'y' => '40', 'type' => 'enfant', 'enfant_id' => (string) $this->lina], ['x' => '25,5', 'y' => '40', 'type' => 'camarade', 'prenom' => 'Jules', 'nom' => 'Martin'],
            ['x' => '75', 'y' => '30', 'type' => 'adulte', 'prenom' => 'Sophie', 'nom' => 'Durand', 'role' => 'atsem'], ['x' => '60', 'y' => '70', 'type' => '']] as $repere) {
            self::assertSame(303, $maman->post($reperes, $repere, true, $reperes)->statut());
        }
        self::assertSame(422, $maman->post($reperes, ['x' => '120', 'y' => '40', 'type' => 'camarade'], true, $reperes)->statut(), 'position hors de la photo, prénom manquant');
        self::assertSame(422, $maman->post($reperes, ['x' => '10', 'y' => '10', 'type' => 'enfant', 'enfant_id' => (string) $this->tom], true, $reperes)->statut(), 'enfant non visible');
        self::assertSame(4, $this->nombre('SELECT COUNT(*) FROM sco_photos_classe_reperes'));
        self::assertContains('sco.a_faire.photo_classe', $this->aFaire($this->maman), 'repère sans nom : à identifier');

        // Les repères restent en place quelle que soit la taille : calque aux proportions de l'image, positions relatives.
        $fiche = $maman->get('/vie-scolaire/photos-classe/'.$photo)->corps();
        self::assertStringContainsString('viewBox="0 0 400 300"', $fiche);
        self::assertStringContainsString('cx="200"', $fiche);
        self::assertStringContainsString('cx="102"', $fiche);
        self::assertStringContainsString('Jules Martin', $fiche);
        self::assertStringContainsString('Sophie Durand', $fiche);
        $uuid = (string) $this->ligne("SELECT f.uuid FROM photos p JOIN fichiers f ON f.id = p.fichier_id WHERE p.entite_type = 'sco.photo_classe'")['uuid'];
        self::assertStringNotContainsString($uuid, $fiche);
        $individu = $maman->get('/vie-scolaire/photos-classe/'.$photo.'?repere='.$this->nombre("SELECT id FROM sco_photos_classe_reperes WHERE prenom = 'Jules'"))->corps();
        self::assertStringNotContainsString('Sophie Durand</text>', $individu, 'mode individu : une seule étiquette');
        self::assertStringContainsString('Jules Martin</text>', $individu);
        self::assertStringNotContainsString('<svg class="sco-photo__calque"', $maman->get('/vie-scolaire/photos-classe/'.$photo.'?mode=photo')->corps());

        // Image : parent et compte de l'enfant, jamais en cache partagé ; introuvable pour qui ne voit pas l'enfant.
        $image = $maman->get('/vie-scolaire/photos-classe/'.$photo.'/image');
        self::assertSame(200, $image->statut());
        self::assertSame('private, no-store', $image->entete('Cache-Control'));
        $lina = $this->connecte('lina', '192.0.2.202', '/vie-scolaire/photos-classe');
        self::assertSame(200, $lina->get('/vie-scolaire/photos-classe/'.$photo.'/miniature')->statut());
        self::assertSame(403, $lina->get($reperes)->statut());
        $papa = $this->connecte('papa', '192.0.2.203', '/vie-scolaire/photos-classe');
        foreach (['', '/image', '/miniature'] as $suffixe) {
            self::assertSame(404, $papa->get('/vie-scolaire/photos-classe/'.$photo.$suffixe)->statut());
        }
        // L'adresse générale des fichiers refuse la photo à tous, même avec son UUID et même au parent.
        foreach ([$papa, $maman] as $compte) {
            self::assertSame(403, $compte->get('/media/'.$uuid)->statut());
            self::assertSame(403, $compte->get('/media/'.$uuid.'/miniature')->statut());
        }
        self::assertStringNotContainsString('Photo officielle', $papa->get('/vie-scolaire/photos-classe')->corps());
        self::assertStringNotContainsString('Photo officielle', $papa->get('/recherche?q=Jules')->corps());

        // Filtres.
        self::assertStringContainsString('Photo officielle', $maman->get('/vie-scolaire/photos-classe?personne=jules')->corps());
        self::assertStringNotContainsString('Photo officielle', $maman->get('/vie-scolaire/photos-classe?personne=zo%C3%A9')->corps());
        self::assertStringContainsString('Photo officielle', $maman->get('/vie-scolaire/photos-classe?a_identifier=1')->corps());

        // « Prénom et initiale du nom » : masque camarades et adultes partout, recherche comprise ; pas l'enfant.
        $gestion = $this->gestionnaire('/admin/vie-scolaire');
        self::assertSame(303, $gestion->post('/admin/vie-scolaire/camarades', ['noms' => 'initiale'], true, '/admin/vie-scolaire')->statut());
        $fiche = self::texte($maman->get('/vie-scolaire/photos-classe/'.$photo)->corps());
        self::assertStringContainsString('Jules M.', $fiche);
        self::assertStringContainsString('Sophie D.', $fiche);
        self::assertStringNotContainsString('Martin', $fiche);
        self::assertStringNotContainsString('Durand', $fiche);
        self::assertStringContainsString('Lina', $fiche);
        self::assertStringNotContainsString('Photo officielle', $maman->get('/recherche?q=Martin')->corps());
        self::assertStringNotContainsString('Photo officielle', $maman->get('/vie-scolaire/photos-classe?personne=martin')->corps());
        self::assertStringContainsString('Jules M.', self::texte($maman->get('/recherche?q=Jules')->corps()));
        self::assertStringNotContainsString('Martin', self::texte($maman->get('/recherche?q=Jules')->corps()));

        // Nommer le dernier repère : plus rien à identifier ; verrou optimiste ; journal sans nom de camarade.
        $vide = $this->ligne('SELECT id, version FROM sco_photos_classe_reperes WHERE type IS NULL');
        $nommer = ['x' => '60', 'y' => '70', 'type' => 'camarade', 'prenom' => 'Zoé', 'version' => (string) $vide['version']];
        self::assertSame(303, $maman->post($reperes.'/'.$vide['id'], $nommer, true, $reperes)->statut());
        self::assertSame(409, $maman->post($reperes.'/'.$vide['id'], $nommer, true, $reperes)->statut());
        self::assertNotContains('sco.a_faire.photo_classe', $this->aFaire($this->maman));
        self::assertSame(0, $this->nombre("SELECT COUNT(*) FROM journal WHERE CONCAT_WS(' ', commentaire, ancienne_valeur, nouvelle_valeur, contexte) REGEXP 'Martin|Durand|Jules|Zoé'"));
    }

    public function testRepereDUnEnfantNonVisibleSeDeplaceSansPerdreSonNom(): void
    {
        $maman = $this->connecte('maman', '192.0.2.205', '/vie-scolaire/photos-classe/nouvelle');
        $code = $this->inscrire($maman, $this->lina);
        $sources = $this->racine->chemin.'/sources';
        mkdir($sources);
        $reponse = $maman->televerser('/vie-scolaire/photos-classe', ['titre' => 'Commune', 'inscriptions' => [$code]], ['image' => Images::png($sources, 400, 300, 'c.png')], '/vie-scolaire/photos-classe/nouvelle');
        $reperes = '/vie-scolaire/photos-classe/'.substr((string) $reponse->entete('Location'), \strlen('/vie-scolaire/photos-classe/'), 10).'/reperes';
        // Posé par quelqu'un qui voit Tom : Maman, elle, ne le voit pas.
        $photo = $this->nombre('SELECT id FROM sco_photos_classe');
        $this->pdo->exec("INSERT INTO sco_photos_classe_reperes (photo_id, x, y, type, enfant_id) VALUES ({$photo}, 0.5, 0.5, 'enfant', {$this->tom})");
        $r = $this->ligne('SELECT id, version FROM sco_photos_classe_reperes');

        $page = $maman->get($reperes)->corps();
        self::assertStringContainsString('<option value="conserver" selected>', $page);
        self::assertStringNotContainsString('<option value="'.$this->tom.'"', $page, 'ni nom ni identifiant de l\'enfant');
        self::assertStringNotContainsString('Tom', self::texte($page));

        $saisie = ['x' => '0,5', 'y' => '1', 'type' => 'enfant', 'enfant_id' => 'conserver', 'version' => (string) $r['version']];
        self::assertSame(303, $maman->post($reperes.'/'.$r['id'], $saisie, true, $reperes)->statut());
        $apres = $this->ligne('SELECT x, y, enfant_id FROM sco_photos_classe_reperes');
        self::assertSame([0.005, 0.01, $this->tom], [(float) $apres['x'], (float) $apres['y'], (int) $apres['enfant_id']], 'position en pourcentage, même près du bord');
        // « conserver » ne vaut que pour un repère qui porte déjà un enfant non visible.
        self::assertSame(422, $maman->post($reperes, ['x' => '10', 'y' => '10', 'type' => 'enfant', 'enfant_id' => 'conserver'], true, $reperes)->statut());
    }

    public function testPhotoDeClassePartageeEntreFreresEtSoeursEtEffacee(): void
    {
        $noe = $this->enfant('Noé', [$this->maman]);
        $maman = $this->connecte('maman', '192.0.2.204', '/vie-scolaire/photos-classe/nouvelle');
        $lina = $this->inscrire($maman, $this->lina);
        $frere = $this->inscrire($maman, $noe);
        $sources = $this->racine->chemin.'/sources';
        mkdir($sources);
        $creer = static fn (string $titre, array $inscriptions) => $maman->televerser('/vie-scolaire/photos-classe', ['titre' => $titre, 'inscriptions' => $inscriptions],
            ['image' => Images::png($sources, 400, 300, $titre.'.png')], '/vie-scolaire/photos-classe/nouvelle');
        self::assertSame(303, $creer('Commune', [$lina, $frere])->statut());
        self::assertSame(303, $creer('Seule', [$lina])->statut());
        $chemins = array_map(fn (array $l): string => $this->racine->chemin.'/var/uploads/'.$l['chemin'],
            $this->pdo->query("SELECT f.chemin FROM photos p JOIN fichiers f ON f.id = p.fichier_id WHERE p.entite_type = 'sco.photo_classe' ORDER BY p.entite_id")->fetchAll(\PDO::FETCH_ASSOC));
        self::assertCount(2, $chemins);

        // Suppression définitive de l'inscription de Lina : sa photo seule part, la photo commune reste à Noé.
        $maman->get('/vie-scolaire/inscriptions/'.$lina);
        $maman->post('/vie-scolaire/inscriptions/'.$lina.'/corbeille', [], true, '/vie-scolaire/inscriptions/'.$lina);
        $gestion = $this->gestionnaire('/corbeille');
        $gestion->post('/corbeille/sco.inscription/'.$this->nombre('SELECT id FROM sco_inscriptions WHERE code = ?', [$lina]).'/supprimer', ['confirmer' => '1'], true, '/corbeille');
        self::assertSame(['Commune'], $this->pdo->query('SELECT titre FROM sco_photos_classe')->fetchAll(\PDO::FETCH_COLUMN));
        self::assertFileExists($chemins[0]);
        self::assertFileDoesNotExist($chemins[1]);

        // Corbeille puis suppression définitive : image, repères et noms effacés.
        $commune = (string) $this->ligne('SELECT code FROM sco_photos_classe')['code'];
        $maman->post('/vie-scolaire/photos-classe/'.$commune.'/reperes', ['x' => '10', 'y' => '10', 'type' => 'camarade', 'prenom' => 'Jules'], true, '/vie-scolaire/photos-classe/'.$commune.'/reperes');
        $maman->post('/vie-scolaire/photos-classe/'.$commune.'/corbeille', [], true, '/vie-scolaire/photos-classe/'.$commune);
        self::assertSame(404, $maman->get('/vie-scolaire/photos-classe/'.$commune)->statut());
        $id = $this->nombre('SELECT id FROM sco_photos_classe');
        $gestion->post('/corbeille/sco.photo_classe/'.$id.'/supprimer', ['confirmer' => '1'], true, '/corbeille');
        self::assertSame(0, $this->nombre('SELECT COUNT(*) FROM sco_photos_classe'));
        self::assertSame(0, $this->nombre('SELECT COUNT(*) FROM sco_photos_classe_reperes'));
        self::assertSame(0, $this->nombre("SELECT COUNT(*) FROM photos WHERE entite_type = 'sco.photo_classe'"));
        self::assertFileDoesNotExist($chemins[0]);
    }

    public function testRappelDeLaVeilleAnnonceLaSortie(): void
    {
        $admin = $this->navigateur(ip: '192.0.2.194');
        $admin->connecter(self::ADMIN, self::MOT_DE_PASSE);
        $admin->get('/admin/parametres/courriels');
        $admin->post('/admin/parametres/courriels', ['actif' => '1', 'expediteur' => 'portail@exemple.fr', 'mode' => 'php'], true, '/admin/parametres/courriels');
        $maman = $this->connecte('maman', '192.0.2.193', '/vie-scolaire/sorties/nouvelle');
        $code = $this->inscrire($maman, $this->lina);
        $demain = (new \DateTimeImmutable('tomorrow'))->format('Y-m-d');
        $maman->get('/vie-scolaire/sorties/nouvelle');
        $maman->post('/vie-scolaire/sorties', ['inscription' => $code, 'titre' => 'Classe verte', 'jour' => $demain, 'materiel' => 'Bottes'], true, '/vie-scolaire/sorties/nouvelle');
        self::assertSame(1, $this->service(Rappels::class)->preparer(new \DateTimeImmutable('today 21:00'))['courriels']);
        $corps = (string) $this->pdo->query("SELECT corps FROM courriels_sortants WHERE origine = 'sco.rappel.veille'")->fetchColumn();
        self::assertStringContainsString('Sortie : Classe verte', $corps);
        self::assertStringContainsString('Bottes', $corps);
    }

    public function testSansModuleFamilleInvitation(): void
    {
        $nav = $this->navigateur([new ModuleSco()], '192.0.2.174');
        $nav->connecter('maman', self::MOT_DE_PASSE);
        foreach (['/vie-scolaire/aujourdhui', '/vie-scolaire/inscriptions', '/vie-scolaire/devoirs', '/'] as $page) {
            $reponse = $nav->get($page);
            self::assertSame(200, $reponse->statut(), $page);
        }
        self::assertStringContainsString('module Famille', self::texte($nav->get('/vie-scolaire/aujourdhui')->corps()));
    }

    /** Exercices (SCO-10) : ouverts au compte de l'enfant, sans module Famille, et sans aucune écriture. */
    public function testExercicesDeCalculMental(): void
    {
        $page = '/vie-scolaire/exercices/mathematiques/calcul-mental';
        self::assertSame('/connexion', parse_url((string) $this->navigateur(ip: '192.0.2.177')->get($page)->entete('Location'), \PHP_URL_PATH));

        $enfant = $this->connecte('lina', '192.0.2.178');
        $sommaire = $enfant->get('/vie-scolaire/exercices');
        self::assertSame(200, $sommaire->statut());
        self::assertStringContainsString('href="'.$page.'"', $sommaire->corps());
        self::assertStringContainsString('Mathématiques', $sommaire->corps());

        $jeu = $enfant->get($page);
        self::assertSame(200, $jeu->statut());
        self::assertSame(10, substr_count($jeu->corps(), 'name="tables"'));
        self::assertSame(4, substr_count($jeu->corps(), 'name="operations"'));
        self::assertSame(6, substr_count($jeu->corps(), 'name="niveau"'));
        self::assertStringNotContainsString('Bientôt', $jeu->corps());
        self::assertSame(4, substr_count($jeu->corps(), 'data-cm-choix'));
        self::assertSame(1, preg_match('/data-textes="([^"]+)"/', $jeu->corps(), $m));
        $textes = json_decode(html_entity_decode($m[1], \ENT_QUOTES | \ENT_HTML5), true, flags: \JSON_THROW_ON_ERROR);
        self::assertSame('Calcul {numero} sur {total}', $textes['avancee']);
        $competences = $textes['competences'];
        unset($textes['competences']);
        self::assertSame([], array_filter([...array_values($textes), ...array_values($competences)], static fn (string $t): bool => str_starts_with($t, 'sco.')), 'textes tous traduits');
        $moteur = (string) file_get_contents(\dirname(__DIR__, 3).'/public/assets/js/sco/calcul-mental-moteur.js');
        preg_match_all("/^        (\w+): \['(?:addition|soustraction|multiplication|division)', /m", $moteur, $m);
        self::assertSame($m[1], array_keys($competences), 'une compétence du moteur = un libellé');
        preg_match_all('/^        (\w+): \{ secondes: /m', $moteur, $m);
        preg_match_all('/name="niveau" value="(\w+)"/', $jeu->corps(), $n);
        self::assertSame($m[1], $n[1], 'mêmes classes dans le moteur et dans la page');
        self::assertSame(1, preg_match('/name="niveau" value="(\w+)" checked/', $jeu->corps(), $classe));
        self::assertSame(1, preg_match('/name="secondes" value="(\d+)" checked/', $jeu->corps(), $secondes));
        self::assertStringContainsString($classe[1].': { secondes: '.$secondes[1].',', $moteur, 'à l\'ouverture, le temps proposé est celui de la classe cochée');
        foreach (['reussite', 'ecrit', 'try_again'] as $palier) {
            foreach (['', '_fixe'] as $variante) {
                $image = '/assets/img/sco/blobby_'.$palier.$variante.'.webp';
                self::assertStringContainsString($image.'?v=', $jeu->corps());
                self::assertFileExists(\dirname(__DIR__, 3).'/public'.$image);
            }
        }

        $sansFamille = $this->navigateur([new ModuleSco()], '192.0.2.179');
        $sansFamille->connecter('maman', self::MOT_DE_PASSE);
        self::assertSame(200, $sansFamille->get($page)->statut());
    }

    public function testCorbeilleEtRestauration(): void
    {
        $maman = $this->connecte('maman', '192.0.2.175');
        $code = $this->inscrire($maman, $this->lina);
        $maman->get('/vie-scolaire/inscriptions/'.$code);
        self::assertSame(303, $maman->post('/vie-scolaire/inscriptions/'.$code.'/corbeille', [], true, '/vie-scolaire/inscriptions/'.$code)->statut());
        self::assertSame(404, $maman->get('/vie-scolaire/inscriptions/'.$code)->statut());
        $this->inscrire($maman, $this->lina);
        $id = $this->nombre('SELECT id FROM sco_inscriptions WHERE code = ?', [$code]);
        $gestion = $this->gestionnaire('/corbeille');
        $gestion->post('/corbeille/sco.inscription/'.$id.'/restaurer', [], true, '/corbeille');
        self::assertNotNull($this->ligne('SELECT supprime_le FROM sco_inscriptions WHERE id = ?', [$id])['supprime_le'], 'déjà réinscrit : restauration refusée');
    }

    public function testDemonstrationChargeeEtSupprimeeSansToucherAuReel(): void
    {
        $this->pdo->exec('DELETE FROM sco_annees');
        $this->pdo->exec('DELETE FROM famille_rattachements');
        $this->pdo->exec('DELETE FROM famille_enfants');
        $this->pdo->exec('DELETE FROM journal');
        $admin = $this->navigateur(ip: '192.0.2.176');
        $admin->connecter(self::ADMIN, self::MOT_DE_PASSE);
        $admin->oublierJeton();
        $admin->get('/admin/demo');
        $charge = $admin->post('/admin/demo/charger', [], true, '/admin/demo');
        self::assertSame(200, $charge->statut(), self::texte($charge->corps()));
        self::assertSame(2, $this->nombre('SELECT COUNT(*) FROM sco_inscriptions WHERE is_demo = 1'));
        self::assertSame(0, $this->nombre('SELECT COUNT(*) FROM sco_inscriptions WHERE is_demo = 0'));
        self::assertGreaterThan(25, $this->nombre('SELECT COUNT(*) FROM sco_creneaux WHERE is_demo = 1'));
        self::assertSame(6, $this->nombre('SELECT COUNT(*) FROM sco_devoirs WHERE is_demo = 1'));
        self::assertSame(2, $this->nombre('SELECT COUNT(*) FROM sco_devoirs WHERE fait_le IS NOT NULL'));
        self::assertSame(1, $this->nombre("SELECT COUNT(*) FROM sco_signalements WHERE type = 'absent' AND is_demo = 1"));
        self::assertSame(1, $this->nombre('SELECT COUNT(*) FROM sco_inscriptions WHERE alternance = 1'));
        self::assertSame(1, $this->nombre('SELECT COUNT(*) FROM sco_photos_classe WHERE is_demo = 1'));
        self::assertSame(5, $this->nombre('SELECT COUNT(*) FROM sco_photos_classe_reperes WHERE is_demo = 1'));
        self::assertSame(1, $this->nombre("SELECT COUNT(*) FROM photos WHERE entite_type = 'sco.photo_classe' AND is_demo = 1"));

        // Photo ajoutée au souvenir d'une sortie de démonstration : retirée avec la démo, fichier effacé après validation.
        $this->pdo->exec('UPDATE sco_sorties SET jour = CURDATE() WHERE is_demo = 1');
        $sortie = (string) $this->ligne('SELECT code FROM sco_sorties WHERE is_demo = 1')['code'];
        $sources = $this->racine->chemin.'/sources';
        mkdir($sources);
        $admin->get('/vie-scolaire/sorties/'.$sortie.'/souvenir');
        $admin->televerserPlusieurs('/vie-scolaire/sorties/'.$sortie.'/photos', [], 'photos', [Images::png($sources, 400, 300, 'demo.png')], '/vie-scolaire/sorties/'.$sortie.'/souvenir');
        $fichier = $this->ligne("SELECT f.uuid, f.chemin FROM photos p JOIN fichiers f ON f.id = p.fichier_id WHERE p.entite_type = 'sco.sortie'");
        $chemin = $this->racine->chemin.'/var/uploads/'.$fichier['chemin'];
        self::assertFileExists($chemin);

        $admin->get('/admin/demo');
        $admin->post('/admin/demo/supprimer', ['confirmer' => '1'], true, '/admin/demo');
        self::assertSame(0, $this->nombre("SELECT COUNT(*) FROM photos WHERE entite_type = 'sco.sortie'"));
        self::assertSame(0, $this->nombre('SELECT COUNT(*) FROM fichiers WHERE uuid = ?', [$fichier['uuid']]));
        self::assertFileDoesNotExist($chemin);
        self::assertSame(0, $this->nombre("SELECT COUNT(*) FROM photos WHERE entite_type = 'sco.photo_classe'"));
        foreach (['sco_inscriptions', 'sco_creneaux', 'sco_devoirs', 'sco_fournitures', 'sco_signalements', 'sco_photos_classe', 'sco_photos_classe_reperes', 'sco_annees'] as $table) {
            self::assertSame(0, $this->nombre('SELECT COUNT(*) FROM '.$table), $table);
        }
    }
}
