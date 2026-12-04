<?php

declare(strict_types=1);

namespace Blobora\Core\Http\Controller;

use Blobora\Core\Domain\Courriel\Courriel;
use Blobora\Core\Domain\Environnement\EnvironnementPortail;
use Blobora\Core\Domain\Securite\Role;
use Blobora\Core\Domain\Securite\Utilisateur;
use Blobora\Core\Infrastructure\Persistence\EtatModulesDepot;
use Blobora\Core\Infrastructure\Persistence\Migrateur;
use Blobora\Core\Infrastructure\Persistence\MigrationException;
use Blobora\Core\Infrastructure\Persistence\ParametreDepot;
use Blobora\Core\Infrastructure\Persistence\TentativeDepot;
use Blobora\Core\Infrastructure\Persistence\UtilisateurDepot;
use Blobora\Core\Install\FichierConfiguration;
use Blobora\Core\Kernel\GardeEnvironnement;
use Blobora\Core\Kernel\Http\Request;
use Blobora\Core\Kernel\Http\Response;
use Blobora\Core\Kernel\Kernel;
use Blobora\Core\Kernel\Module\ModuleRegistry;
use Blobora\Core\Kernel\Vues;
use Blobora\Core\Service\Authentification;
use Blobora\Core\Service\GestionEnvironnement;
use Psr\Log\LoggerInterface;

/**
 * Écran de mise à jour (ACCEPTANCE_TESTS 3.12), pour les hébergements sans accès
 * shell. Il demande l'identifiant et le mot de passe d'un administrateur à
 * chaque application, au lieu de s'appuyer sur la session : une mise à jour
 * peut justement créer ou modifier les tables de session, et redemander le mot
 * de passe avant une opération sensible est une protection supplémentaire.
 *
 * Sans authentification, la page n'indique que le nombre de migrations en attente.
 */
final class MiseAJourController extends ControleurAbstrait
{
    public function __construct(
        private readonly Vues $vues,
        private readonly Migrateur $migrateur,
        private readonly UtilisateurDepot $utilisateurs,
        private readonly TentativeDepot $tentatives,
        private readonly ParametreDepot $parametres,
        private readonly LoggerInterface $logger,
        private readonly EtatModulesDepot $etats,
        private readonly ModuleRegistry $modules,
        private readonly GestionEnvironnement $environnement,
        private readonly GardeEnvironnement $garde,
    ) {
    }

    public function afficher(Request $requete): Response
    {
        // Portail installé avant l'environnement (environnements.md §3.1) : la question est posée
        // une fois, avant les migrations ; « plus tard » seulement après un échec d'écriture.
        if ($this->environnement->aDeclarer() && 'plus-tard' !== $requete->query('environnement')) {
            return $this->etapeEnvironnement($requete, [], ['environnement' => '', 'courriel_controle' => '', 'identifiant' => '']);
        }

        return $this->vues->reponse('mise_a_jour/formulaire.html.twig', [
            'en_attente' => \count($this->migrateur->enAttente()),
            'erreur' => null,
            'identifiant' => '',
            'environnement_declare' => 'declare' === $requete->query('environnement') && $this->garde->declare() ? $this->garde->environnement() : null,
            'environnement_a_declarer' => $this->environnement->aDeclarer(),
        ], $requete);
    }

    /** Déclaration de l'environnement depuis l'écran de mise à jour (réauthentification d'un administrateur). */
    public function declarerEnvironnement(Request $requete): Response
    {
        if (!$this->environnement->aDeclarer()) {
            return Response::redirection('/mise-a-jour', 303);
        }
        $texte = static fn (string $cle, int $max): string => \is_string($requete->post($cle)) ? mb_substr(trim($requete->post($cle)), 0, $max) : '';
        $saisie = ['environnement' => $texte('environnement', 20), 'courriel_controle' => $texte('courriel_controle', 190), 'identifiant' => $texte('identifiant', 50)];
        $erreurs = [];
        $choix = EnvironnementPortail::tryFrom($saisie['environnement']);
        if (null === $choix) {
            $erreurs['environnement'] = 'core.environnement.erreurs.choix';
        }
        $controle = null !== $choix && !$choix->estProduction() && '' !== $saisie['courriel_controle'] ? $saisie['courriel_controle'] : null;
        if (null !== $controle && !Courriel::adresseValide($controle)) {
            $erreurs['courriel_controle'] = 'core.environnement.erreurs.courriel_controle';
        }
        $motDePasse = \is_string($requete->post('mot_de_passe')) ? $requete->post('mot_de_passe') : '';
        $administrateur = null;
        if ([] === $erreurs) {
            $administrateur = $this->administrateur($saisie['identifiant'], $motDePasse, (string) $requete->serveur('REMOTE_ADDR', '0.0.0.0'));
            if (null === $administrateur) {
                $erreurs['identification'] = 'core.mise_a_jour.erreurs.identification';
            }
        }
        if (null === $administrateur || null === $choix) {
            return $this->etapeEnvironnement($requete, $erreurs, $saisie, 422);
        }

        try {
            $this->environnement->declarer($choix, $controle, $administrateur, 'mise_a_jour');
        } catch (\RuntimeException $e) {
            // Repli (§3.1) : le portail reste considéré comme la production ; la ligne exacte est donnée à copier.
            $this->logger->warning('Déclaration de l\'environnement impossible : {message}', ['message' => $e->getMessage()]);

            return $this->vues->reponse('mise_a_jour/environnement_repli.html.twig', [
                'ligne' => FichierConfiguration::ligne($choix, $controle),
                'commande' => 'bin/console environnement:declarer '.$choix->value,
                'choix' => $choix,
            ], $requete);
        }
        $this->logger->info('Environnement du portail déclaré depuis l\'écran de mise à jour par {identifiant} : {environnement}.', ['identifiant' => $saisie['identifiant'], 'environnement' => $choix->value]);

        return Response::redirection('/mise-a-jour?environnement=declare', 303);
    }

    /**
     * @param array<string, string> $erreurs
     * @param array<string, string> $saisie
     */
    private function etapeEnvironnement(Request $requete, array $erreurs, array $saisie, int $statut = 200): Response
    {
        return $this->vues->reponse('mise_a_jour/environnement.html.twig', [
            'erreurs' => $erreurs,
            'saisie' => $saisie,
            'environnements' => array_map(static fn (EnvironnementPortail $e): string => $e->value, EnvironnementPortail::cases()),
            'en_attente' => \count($this->migrateur->enAttente()),
            'modifiable' => $this->environnement->modifiable(),
        ], $requete, $statut);
    }

    public function appliquer(Request $requete): Response
    {
        $enAttente = $this->migrateur->enAttente();
        if ([] === $enAttente) {
            return Response::redirection('/mise-a-jour', 303);
        }
        $identifiant = \is_string($requete->post('identifiant')) ? mb_substr(trim($requete->post('identifiant')), 0, 50) : '';
        $motDePasse = \is_string($requete->post('mot_de_passe')) ? $requete->post('mot_de_passe') : '';
        $ip = (string) $requete->serveur('REMOTE_ADDR', '0.0.0.0');

        $administrateur = $this->administrateur($identifiant, $motDePasse, $ip);
        if (null === $administrateur) {
            return $this->vues->reponse('mise_a_jour/formulaire.html.twig', [
                'en_attente' => \count($enAttente),
                'erreur' => 'core.mise_a_jour.erreurs.identification',
                'identifiant' => $identifiant,
            ], $requete, 422);
        }

        $appliquees = [];
        $erreur = null;
        try {
            $appliquees = $this->migrateur->appliquer();
            $this->parametres->ecrire('app.version_schema', Kernel::VERSION, $administrateur);
            $this->etats->synchroniserVersions($this->modules, $administrateur);
        } catch (MigrationException $e) {
            $erreur = $e->conseilReprise();
            $this->logger->error('Mise à jour web interrompue : {message}', ['message' => $e->getMessage(), 'exception' => $e]);
        }
        $this->logger->info('Mise à jour lancée depuis le web par {identifiant} : {nombre} migration(s) appliquée(s).', ['identifiant' => $identifiant, 'nombre' => \count($appliquees)]);

        return $this->vues->reponse('mise_a_jour/resultat.html.twig', [
            'appliquees' => $appliquees,
            'restantes' => $this->migrateur->enAttente(),
            'erreur' => $erreur,
        ], $requete, null === $erreur ? 200 : 500);
    }

    private function administrateur(string $identifiant, string $motDePasse, string $ip): ?Utilisateur
    {
        try {
            if ($this->tentatives->echecsRecentsIdentifiant($identifiant, 15) >= 10 || $this->tentatives->echecsRecentsIp($ip, 15) >= 10) {
                return null;
            }
        } catch (\PDOException) {
            // Table des tentatives pas encore créée (mise à jour depuis la phase 2) : on continue.
        }
        $trouve = '' === $identifiant ? null : $this->utilisateurs->avecEmpreinte($identifiant);
        $valide = password_verify($motDePasse, $trouve[1] ?? Authentification::empreinteFactice());
        $ok = $valide && null !== $trouve && $trouve[0]->actif && Role::Admin === $trouve[0]->role;
        try {
            $this->tentatives->enregistrer($identifiant, $ip, $ok);
        } catch (\PDOException) {
        }
        if (!$ok) {
            $this->logger->warning('Mise à jour web refusée pour {identifiant}.', ['identifiant' => $identifiant]);

            return null;
        }

        return $trouve[0];
    }
}
