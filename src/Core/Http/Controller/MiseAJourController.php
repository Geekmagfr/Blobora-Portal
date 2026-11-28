<?php

declare(strict_types=1);

namespace PortailAsso\Core\Http\Controller;

use PortailAsso\Core\Domain\Securite\Role;
use PortailAsso\Core\Domain\Securite\Utilisateur;
use PortailAsso\Core\Infrastructure\Persistence\EtatModulesDepot;
use PortailAsso\Core\Infrastructure\Persistence\Migrateur;
use PortailAsso\Core\Infrastructure\Persistence\MigrationException;
use PortailAsso\Core\Infrastructure\Persistence\ParametreDepot;
use PortailAsso\Core\Infrastructure\Persistence\TentativeDepot;
use PortailAsso\Core\Infrastructure\Persistence\UtilisateurDepot;
use PortailAsso\Core\Kernel\Http\Request;
use PortailAsso\Core\Kernel\Http\Response;
use PortailAsso\Core\Kernel\Kernel;
use PortailAsso\Core\Kernel\Module\ModuleRegistry;
use PortailAsso\Core\Kernel\Vues;
use PortailAsso\Core\Service\Authentification;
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
    ) {
    }

    public function afficher(Request $requete): Response
    {
        return $this->vues->reponse('mise_a_jour/formulaire.html.twig', [
            'en_attente' => \count($this->migrateur->enAttente()),
            'erreur' => null,
            'identifiant' => '',
        ], $requete);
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
