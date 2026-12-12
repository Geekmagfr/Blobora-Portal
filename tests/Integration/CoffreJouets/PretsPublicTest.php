<?php

declare(strict_types=1);

namespace Blobora\Tests\Integration\CoffreJouets;

use Blobora\Core\Domain\Securite\Role;
use Blobora\Modules\Coffre_jouets\Module as ModuleCoffre;
use Blobora\Modules\Coffre_jouets\Taches\RappelsPrets;
use Blobora\Modules\Famille\Module as ModuleFamille;
use Blobora\Tests\Integration\Stock\StockInstalle;
use Blobora\Tests\Support\Navigateur;

/** JOU-05 — prêts, rappels et consultation publique minimale (SPECIFICATION §4.5, §4.8). */
final class PretsPublicTest extends StockInstalle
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
        $this->creerCompte('gestion', Role::Gestionnaire);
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
    private function jouet(Navigateur $nav, array $saisie): string
    {
        $nav->get('/coffre-jouets/jouets/nouveau');
        $reponse = $nav->post('/coffre-jouets/jouets', $saisie + ['coffre_id' => (string) $this->commun], true, '/coffre-jouets/jouets/nouveau');
        self::assertSame(303, $reponse->statut(), self::texte($reponse->corps()));

        return (string) $this->pdo->query('SELECT code FROM coffre_jouets_jouets ORDER BY id DESC LIMIT 1')->fetchColumn();
    }

    private function emprunteur(): int
    {
        $this->pdo->exec("INSERT INTO tiers (type, nom, prenom) VALUES ('personne', 'Martin', 'Paul')");

        return (int) $this->pdo->lastInsertId();
    }

    public function testPreterRendreProlongerEtRefus(): void
    {
        $maman = $this->connecte('maman', '192.0.2.140');
        $train = $this->jouet($maman, ['nom' => 'Train en bois']);
        $puzzle = $this->jouet($maman, ['nom' => 'Puzzle']);
        $paul = $this->emprunteur();

        // Date future refusée (pas de réservation).
        $maman->get('/coffre-jouets/prets/nouveau');
        $futur = (new \DateTimeImmutable('+2 days'))->format('Y-m-d');
        self::assertSame(422, $maman->post('/coffre-jouets/prets', ['j' => [$train], 'tiers_id' => (string) $paul, 'date_debut' => $futur], true, '/coffre-jouets/prets/nouveau')->statut());

        // Prêt des deux, durée proposée par défaut : 30 jours.
        $reponse = $maman->post('/coffre-jouets/prets', ['j' => [$train, $puzzle], 'tiers_id' => (string) $paul], true, '/coffre-jouets/prets/nouveau');
        self::assertSame(303, $reponse->statut(), self::texte($reponse->corps()));
        self::assertSame(2, $this->nombre('SELECT COUNT(*) FROM coffre_jouets_prets WHERE en_cours = 1'));
        self::assertSame((new \DateTimeImmutable('+30 days'))->format('Y-m-d'), (string) $this->pdo->query('SELECT MAX(retour_prevu) FROM coffre_jouets_prets')->fetchColumn());
        self::assertSame(2, $this->nombre("SELECT COUNT(*) FROM coffre_jouets_jouets WHERE statut_cache = 'prete'"));
        self::assertSame(2, $this->nombre("SELECT COUNT(*) FROM journal WHERE entite_type = 'coffre_jouets.pret' AND type_evenement = 'creation' AND contexte LIKE '%T-".$paul."%' AND contexte NOT LIKE '%Martin%'"), 'journal : identifiant seulement');

        // Second prêt du même jouet refusé, tout ou rien.
        $cube = $this->jouet($maman, ['nom' => 'Cube']);
        $maman->get('/coffre-jouets/prets/nouveau');
        self::assertSame(409, $maman->post('/coffre-jouets/prets', ['j' => [$cube, $train], 'tiers_id' => (string) $paul], true, '/coffre-jouets/prets/nouveau')->statut());
        self::assertSame(0, $this->nombre("SELECT COUNT(*) FROM coffre_jouets_prets p JOIN coffre_jouets_jouets j ON j.id = p.jouet_id WHERE j.code = '".$cube."'"));
        // Même en contournant le service : l'index unique refuse.
        $idTrain = $this->nombre("SELECT id FROM coffre_jouets_jouets WHERE code = '".$train."'");
        try {
            $this->pdo->exec("INSERT INTO coffre_jouets_prets (jouet_id, tiers_id, date_debut, retour_prevu, en_cours) VALUES ($idTrain, $paul, CURDATE(), CURDATE(), 1)");
            self::fail('second prêt en cours accepté');
        } catch (\PDOException $e) {
            self::assertSame('23000', $e->getCode());
        }

        // Le Lecteur voit « Prêté », jamais l'emprunteur, et n'a pas accès aux prêts.
        $lecteur = $this->connecte('lecteur', '192.0.2.141');
        $fiche = self::texte($lecteur->get('/coffre-jouets/jouets/'.$train)->corps());
        self::assertStringContainsString('Ce jouet est prêté.', $fiche);
        self::assertStringNotContainsString('Martin', $fiche);
        self::assertSame(403, $lecteur->get('/coffre-jouets/prets')->statut());

        // Retour avec état : il devient l'état du jouet ; prolongation journalisée.
        $pret = $this->nombre('SELECT id FROM coffre_jouets_prets WHERE jouet_id = '.$idTrain.' AND en_cours = 1');
        $etat = $this->nombre("SELECT v.id FROM listes_valeurs v JOIN listes l ON l.id = v.liste_id WHERE l.code = 'coffre_jouets.etat' ORDER BY v.ordre DESC LIMIT 1");
        $maman->get('/coffre-jouets/prets');
        self::assertSame(403, $lecteur->post('/coffre-jouets/prets/'.$pret.'/retour', [], true, '/coffre-jouets/jouets/'.$train)->statut());
        $prevu = (new \DateTimeImmutable('+45 days'))->format('Y-m-d');
        self::assertSame(303, $maman->post('/coffre-jouets/prets/'.$pret.'/prolonger', ['retour_prevu' => $prevu], true, '/coffre-jouets/prets')->statut());
        self::assertSame($prevu, (string) $this->pdo->query('SELECT retour_prevu FROM coffre_jouets_prets WHERE id = '.$pret)->fetchColumn());
        self::assertSame(303, $maman->post('/coffre-jouets/prets/'.$pret.'/retour', ['etat_id' => (string) $etat, 'retour' => 'fiche'], true, '/coffre-jouets/prets')->statut());
        self::assertSame($etat, $this->nombre('SELECT etat_id FROM coffre_jouets_jouets WHERE id = '.$idTrain));
        self::assertSame('en_possession', (string) $this->pdo->query('SELECT statut_cache FROM coffre_jouets_jouets WHERE id = '.$idTrain)->fetchColumn());
        self::assertSame(1, $this->nombre("SELECT COUNT(*) FROM journal WHERE entite_type = 'coffre_jouets.pret' AND type_evenement = 'prolongation'"));
        self::assertStringContainsString('Rendus (1)', self::texte($maman->get('/coffre-jouets/prets?onglet=rendus')->corps()));
    }

    public function testRetardAFaireEtRappelHebdomadaire(): void
    {
        $maman = $this->connecte('maman', '192.0.2.142');
        $this->pdo->exec("UPDATE utilisateurs SET email = 'maman@exemple.fr' WHERE identifiant = 'maman'");
        $code = $this->jouet($maman, ['nom' => 'Garage']);
        $paul = $this->emprunteur();
        $debut = (new \DateTimeImmutable('-20 days'))->format('Y-m-d');
        $prevu = (new \DateTimeImmutable('-3 days'))->format('Y-m-d');
        $maman->get('/coffre-jouets/prets/nouveau');
        self::assertSame(303, $maman->post('/coffre-jouets/prets', ['j' => [$code], 'tiers_id' => (string) $paul, 'date_debut' => $debut, 'retour_prevu' => $prevu], true, '/coffre-jouets/prets/nouveau')->statut());

        self::assertStringContainsString('1 prêt(s) de jouet en retard', self::texte($maman->get('/')->corps()), 'À faire');
        self::assertStringContainsString('En retard (1)', self::texte($maman->get('/coffre-jouets/prets?onglet=en_retard')->corps()));

        $tache = $this->navigateur()->kernel()->conteneur()->get(RappelsPrets::class);
        self::assertStringContainsString('1 prêt sans rappel', $tache->executer()->texte, 'courriels désactivés');
        $reglages = json_encode(['actif' => true, 'mode' => 'smtp', 'hote' => 'smtp.exemple.fr', 'port' => 25, 'securite' => 'tls', 'identifiant' => '', 'expediteur' => 'portail@exemple.fr', 'expediteur_nom' => 'Le portail'], \JSON_THROW_ON_ERROR);
        $this->pdo->prepare("INSERT INTO parametres (cle, valeur) VALUES ('courriel.reglages', ?) ON DUPLICATE KEY UPDATE valeur = VALUES(valeur)")->execute([$reglages]);
        $tache = $this->navigateur()->kernel()->conteneur()->get(RappelsPrets::class);
        self::assertStringContainsString('1 rappel programmé', $tache->executer()->texte);
        self::assertSame(1, $this->nombre("SELECT COUNT(*) FROM courriels_sortants WHERE origine = 'coffre_jouets.pret.rappel' AND destinataire = 'maman@exemple.fr' AND corps LIKE '%Garage%'"));
        // Une seule fois par semaine.
        self::assertStringContainsString('Aucun prêt en retard à rappeler', $tache->executer()->texte);
        $this->pdo->exec('UPDATE coffre_jouets_prets SET dernier_rappel = DATE_SUB(CURDATE(), INTERVAL 7 DAY)');
        self::assertStringContainsString('1 rappel programmé', $tache->executer()->texte);
        self::assertSame(0, $this->nombre("SELECT COUNT(*) FROM courriels_sortants WHERE destinataire NOT IN ('maman@exemple.fr')"), 'l\'emprunteur ne reçoit rien');
    }

    public function testConsultationPubliqueMinimale(): void
    {
        $maman = $this->connecte('maman', '192.0.2.143');
        $code = $this->jouet($maman, ['nom' => 'Poupée Lina', 'prix_acquisition' => '42,50', 'prix_indicatif' => '60', 'notes' => 'Note privée', 'achat_direct' => '1']);
        $anonyme = $this->navigateur(ip: '192.0.2.144');

        // Fermée par défaut : lien court et fiche publique mènent à la connexion.
        self::assertStringStartsWith('/connexion', (string) $anonyme->get('/cj/j/'.$code)->entete('Location'));
        self::assertStringStartsWith('/connexion', (string) $anonyme->get('/public/coffre-jouets/'.$code)->entete('Location'));
        self::assertSame('/coffre-jouets/jouets/'.$code, $maman->get('/cj/j/'.$code)->entete('Location'));

        // Proposer au public : réservé à qui peut modifier.
        $lecteur = $this->connecte('lecteur', '192.0.2.145');
        self::assertSame(403, $lecteur->post('/coffre-jouets/jouets/'.$code.'/public', ['public' => '1'], true, '/coffre-jouets/jouets/'.$code)->statut());
        $maman->get('/coffre-jouets/jouets/'.$code);
        self::assertSame(303, $maman->post('/coffre-jouets/jouets/'.$code.'/public', ['public' => '1'], true, '/coffre-jouets/jouets/'.$code)->statut());

        // Consultation du portail ouverte mais publication non cochée : rien.
        $this->pdo->exec("UPDATE parametres SET valeur = 'true' WHERE cle = 'public.actif'");
        self::assertSame(404, $anonyme->get('/public/coffre-jouets/'.$code)->statut());
        self::assertStringStartsWith('/connexion', (string) $anonyme->get('/cj/j/'.$code)->entete('Location'));

        // Publication cochée : liste blanche, jamais de montant ni de note.
        $this->pdo->prepare("INSERT INTO parametres (cle, valeur) VALUES ('public.publications', ?) ON DUPLICATE KEY UPDATE valeur = VALUES(valeur)")
            ->execute([json_encode(['coffre_jouets.coffre' => ['proposes']], \JSON_THROW_ON_ERROR)]);
        self::assertSame('/public/coffre-jouets/'.$code, $anonyme->get('/cj/j/'.$code)->entete('Location'));
        $fiche = $anonyme->get('/public/coffre-jouets/'.$code);
        self::assertSame(200, $fiche->statut());
        $texte = self::texte($fiche->corps());
        self::assertStringContainsString('Poupée Lina', $texte);
        foreach (['42', '60', '€', 'Note privée', 'Commun', 'Achat direct'] as $interdit) {
            self::assertStringNotContainsString($interdit, $texte, $interdit);
        }
        self::assertStringContainsString('Poupée Lina', self::texte($anonyme->get('/public/coffre-jouets')->corps()));
        self::assertStringContainsString('noindex', (string) $fiche->entete('X-Robots-Tag'));

        // Un jouet prêté n'est plus public.
        $paul = $this->emprunteur();
        $maman->get('/coffre-jouets/jouets/'.$code);
        self::assertSame(303, $maman->post('/coffre-jouets/prets', ['j' => [$code], 'tiers_id' => (string) $paul, 'retour' => 'fiche'], true, '/coffre-jouets/jouets/'.$code)->statut());
        self::assertSame(404, $anonyme->get('/public/coffre-jouets/'.$code)->statut());
        self::assertSame(0, $this->nombre("SELECT public FROM coffre_jouets_jouets WHERE code = '".$code."'"));
    }

    public function testReglageDeLaDuree(): void
    {
        $gestion = $this->connecte('gestion', '192.0.2.146');
        $gestion->get('/admin/coffre-jouets');
        self::assertSame(422, $gestion->post('/admin/coffre-jouets/prets', ['duree' => '0'], true, '/admin/coffre-jouets')->statut());
        self::assertSame(303, $gestion->post('/admin/coffre-jouets/prets', ['duree' => '14'], true, '/admin/coffre-jouets')->statut());
        self::assertSame(1, $this->nombre("SELECT COUNT(*) FROM journal WHERE entite_type = 'parametre' AND entite_code = 'coffre_jouets.pret_duree'"));
        $maman = $this->connecte('maman', '192.0.2.147');
        $this->jouet($maman, ['nom' => 'Ballon']);
        $page = $maman->get('/coffre-jouets/prets/nouveau')->corps();
        self::assertStringContainsString((new \DateTimeImmutable('+14 days'))->format('Y-m-d'), $page);
        self::assertSame(403, $maman->post('/admin/coffre-jouets/prets', ['duree' => '20'], true, '/coffre-jouets/prets/nouveau')->statut());
    }
}
