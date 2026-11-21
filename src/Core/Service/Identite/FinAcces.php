<?php

declare(strict_types=1);

namespace PortailAsso\Core\Service\Identite;

use PortailAsso\Core\Domain\Securite\Role;
use PortailAsso\Core\Infrastructure\Http\ClientHttpInterface;
use PortailAsso\Core\Infrastructure\Identite\ApplicationDepot;
use PortailAsso\Core\Infrastructure\Persistence\Connexion;
use Psr\Log\LoggerInterface;

/**
 * Fin d'accès aux applications connectées (SPECIFICATION.md §17.1) : compte
 * désactivé, anonymisé, sessions fermées, mot de passe provisoire, ou rôle
 * devenu insuffisant. Les jetons d'accès du compte sont révoqués, puis chaque
 * application concernée qui a déclaré une adresse de déconnexion reçoit un
 * jeton de déconnexion « back-channel » signé, qui ferme ses sessions.
 *
 * Appelé **après** la transaction : un échec réseau n'annule jamais la
 * désactivation ; il est consigné dans le log.
 */
final class FinAcces
{
    public function __construct(
        private readonly Connexion $connexion,
        private readonly ApplicationDepot $applications,
        private readonly JetonIdentite $jetons,
        private readonly Emetteur $emetteur,
        private readonly ClientHttpInterface $http,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * @param Role|null $roleRestant null : fin d'accès à toutes les applications ;
     *                               sinon seulement à celles que ce rôle n'ouvre plus
     *
     * @return int applications prévenues avec succès
     */
    public function couper(int $utilisateurId, ?Role $roleRestant = null): int
    {
        $prevenues = 0;
        foreach ($this->applicationsDuCompte($utilisateurId) as $application) {
            if (null !== $roleRestant && $application->autorise($roleRestant)) {
                continue;
            }
            $this->connexion->pdo()->prepare('UPDATE oidc_jetons SET revoque = 1 WHERE utilisateur_id = :utilisateur AND application_id = :application AND revoque = 0')
                ->execute(['utilisateur' => $utilisateurId, 'application' => $application->id]);
            if (null === $application->adresseDeconnexion) {
                continue;
            }
            $emetteur = $this->emetteur->adresse();
            if ('' === $emetteur) {
                $this->logger->warning('Déconnexion de « {application} » impossible : adresse du portail (app.url) inconnue.', ['application' => $application->nom]);
                continue;
            }
            try {
                $jeton = $this->jetons->creerDeconnexion($emetteur, $application->clientId, $utilisateurId, new \DateTimeImmutable());
                $statut = $this->http->posterFormulaire($application->adresseDeconnexion, ['logout_token' => $jeton]);
            } catch (\Throwable $e) {
                $statut = 0;
                $this->logger->error('Déconnexion de « {application} » : {message}', ['application' => $application->nom, 'message' => $e->getMessage()]);
            }
            if ($statut >= 200 && $statut < 300) {
                ++$prevenues;
                $this->logger->info('Compte #{id} déconnecté de « {application} ».', ['id' => $utilisateurId, 'application' => $application->nom]);
            } else {
                $this->logger->warning('Déconnexion de « {application} » refusée ou injoignable (HTTP {statut}) pour le compte #{id}.', ['application' => $application->nom, 'statut' => $statut, 'id' => $utilisateurId]);
            }
        }

        return $prevenues;
    }

    /** @return list<\PortailAsso\Core\Domain\Identite\Application> */
    private function applicationsDuCompte(int $utilisateurId): array
    {
        $requete = $this->connexion->pdo()->prepare('SELECT application_id FROM applications_comptes WHERE utilisateur_id = :utilisateur');
        $requete->execute(['utilisateur' => $utilisateurId]);
        $applications = [];
        foreach ($requete->fetchAll(\PDO::FETCH_COLUMN) as $id) {
            $application = $this->applications->parId((int) $id);
            if (null !== $application) {
                $applications[] = $application;
            }
        }

        return $applications;
    }
}
