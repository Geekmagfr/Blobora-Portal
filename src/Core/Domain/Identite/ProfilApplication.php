<?php

declare(strict_types=1);

namespace Blobora\Core\Domain\Identite;

/**
 * Profil d'application connectée déclaré par un module (ADR 0049) : décrit
 * l'application qu'il relie, sans code exécuté pendant le flux OpenID Connect.
 * Le noyau garde tout ce qui touche à la sécurité (clés, flux, PKCE, rôles,
 * fin d'accès, secret) ; le profil ne fait que choisir parmi ce qu'il offre.
 */
final class ProfilApplication
{
    /** Portées que le fournisseur d'identité sait servir. */
    public const PORTEES = ['openid', 'profile', 'email', 'groups'];

    /** Marqueurs remplacés par le noyau dans le bloc de configuration (le secret n'est connu que du noyau). */
    public const MARQUEURS = ['{emetteur}', '{client_id}', '{secret}', '{portail}', '{application}', '{portees_sans_openid}'];

    /**
     * @param string $code identifiant qualifié par le module (« wiki.bookstack »)
     * @param string $libelle clé de traduction : nom de l'application (« BookStack »)
     * @param string $description clé de traduction : ce que fait l'application, montré à l'administrateur
     * @param string $cheminRetour chemin de l'adresse de retour, ajouté à l'adresse de l'application (« /oidc/callback »)
     * @param list<string> $portees portées demandées, parmi PORTEES (« openid » toujours compris)
     * @param ?string $cheminDeconnexion chemin de l'adresse de déconnexion back-channel, null si l'application ne la gère pas
     * @param string $configuration bloc à recopier côté application, avec les MARQUEURS
     */
    public function __construct(
        public readonly string $code,
        public readonly string $libelle,
        public readonly string $description,
        public readonly string $cheminRetour,
        public readonly array $portees,
        public readonly FormatGroupes $formatGroupes = FormatGroupes::Objets,
        public readonly ?string $cheminDeconnexion = null,
        public readonly string $configuration = '',
    ) {
    }

    /**
     * Erreurs de déclaration (« code », « chemin », « portees »), vides si le profil est valable pour ce module.
     *
     * @return list<string>
     */
    public function erreurs(string $module): array
    {
        $erreurs = [];
        if (1 !== preg_match('/^[a-z][a-z0-9_]*\.[a-z][a-z0-9_]*$/', $this->code) || !str_starts_with($this->code, $module.'.')) {
            $erreurs[] = 'code';
        }
        foreach ([$this->cheminRetour, $this->cheminDeconnexion] as $chemin) {
            if (null !== $chemin && 1 !== preg_match('#^/[A-Za-z0-9._~/-]*$#', $chemin)) {
                $erreurs[] = 'chemin';
            }
        }
        if (!\in_array('openid', $this->portees, true) || [] !== array_diff($this->portees, self::PORTEES)) {
            $erreurs[] = 'portees';
        }

        return $erreurs;
    }

    /** Adresse de retour pour une application installée à cette adresse (« https://wiki.exemple.fr » + « /oidc/callback »). */
    public function adresseRetour(string $application): string
    {
        return rtrim($application, '/').$this->cheminRetour;
    }

    public function adresseDeconnexion(string $application): ?string
    {
        return null === $this->cheminDeconnexion ? null : rtrim($application, '/').$this->cheminDeconnexion;
    }

    public function deconnexionGeree(): bool
    {
        return null !== $this->cheminDeconnexion;
    }

    /**
     * Bloc de configuration rempli par le noyau, montré une seule fois avec le secret.
     *
     * @param array{emetteur: string, client_id: string, secret: string, portail: string, application: string} $valeurs
     */
    public function configurationRemplie(array $valeurs): string
    {
        $portees = implode(',', array_values(array_diff($this->portees, ['openid'])));

        return strtr($this->configuration, [
            '{emetteur}' => $valeurs['emetteur'],
            '{client_id}' => $valeurs['client_id'],
            '{secret}' => $valeurs['secret'],
            '{portail}' => $valeurs['portail'],
            '{application}' => rtrim($valeurs['application'], '/'),
            '{portees_sans_openid}' => $portees,
        ]);
    }
}
