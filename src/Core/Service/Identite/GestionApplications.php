<?php

declare(strict_types=1);

namespace Blobora\Core\Service\Identite;

use Blobora\Core\Domain\Identite\Application;
use Blobora\Core\Domain\Identite\ReglesApplication;
use Blobora\Core\Domain\Securite\Utilisateur;
use Blobora\Core\Infrastructure\Identite\ApplicationDepot;
use Blobora\Core\Infrastructure\Persistence\Connexion;
use Blobora\Core\Infrastructure\Persistence\JournalWriter;

/**
 * Paramètres → Applications connectées (SPECIFICATION.md §17.1).
 *
 * Le secret est tiré au hasard, montré **une seule fois** à l'administrateur
 * et conservé haché ; le journal note les changements, jamais le secret.
 */
final class GestionApplications
{
    public const TYPE = 'core.application';

    public function __construct(
        private readonly ApplicationDepot $applications,
        private readonly Connexion $connexion,
        private readonly JournalWriter $journal,
        private readonly Emetteur $emetteur,
    ) {
    }

    /**
     * @param array<string, mixed> $saisie nom, adresses, role
     *
     * @return array{0: ?Application, 1: ?string, 2: array<string, string>} application, secret en clair, erreurs
     */
    public function creer(array $saisie, Utilisateur $auteur): array
    {
        [$nom, $adresses, $role, $erreurs, $deconnexion] = $this->valider($saisie);
        if ([] !== $erreurs) {
            return [null, null, $erreurs];
        }
        $secret = self::aleatoire(32);
        $clientId = bin2hex(random_bytes(16));
        $id = $this->connexion->transaction(function () use ($nom, $adresses, $role, $clientId, $secret, $auteur, $deconnexion): int {
            $id = $this->applications->creer($nom, $clientId, password_hash($secret, PASSWORD_DEFAULT), $adresses, $role, $deconnexion);
            $this->journal->ecrire($auteur, self::TYPE, 'creation', ['entite_id' => $id, 'entite_code' => $nom, 'contexte' => ['role_minimal' => $role->value, 'adresses' => $adresses]]);

            return $id;
        });

        return [$this->applications->parId($id), $secret, []];
    }

    /**
     * Application proposée par un module (ADR 0049), après validation de
     * l'administrateur sur l'écran du noyau : adresses tirées du profil et de
     * l'adresse de l'application, profil et module d'origine enregistrés.
     *
     * @param array{module: string, profil: \Blobora\Core\Domain\Identite\ProfilApplication} $declare
     * @param array<string, mixed> $saisie nom, adresse (de l'application), role
     *
     * @return array{0: ?Application, 1: ?string, 2: array<string, string>} application, secret en clair, erreurs
     */
    public function creerDepuisProfil(array $declare, array $saisie, Utilisateur $auteur): array
    {
        $profil = $declare['profil'];
        $adresse = rtrim(trim(\is_string($saisie['adresse'] ?? null) ? $saisie['adresse'] : ''), '/');
        $adresseValide = '' !== $adresse && ReglesApplication::adresseValide($adresse, $this->emetteur->httpAutorise()) && null === parse_url($adresse, PHP_URL_QUERY);
        [$nom, $adresses, $role, $erreurs, $deconnexion] = $this->valider([
            'nom' => $saisie['nom'] ?? '',
            'adresses' => $adresseValide ? $profil->adresseRetour($adresse) : '',
            'deconnexion' => $adresseValide ? ($profil->adresseDeconnexion($adresse) ?? '') : '',
            'role' => $saisie['role'] ?? null,
        ]);
        if (!$adresseValide) {
            $erreurs = ['adresse' => 'core.applications.proposee.erreurs.adresse'] + array_diff_key($erreurs, ['adresses' => true, 'deconnexion' => true]);
        }
        if ([] !== $erreurs) {
            return [null, null, $erreurs];
        }
        $secret = self::aleatoire(32);
        $clientId = bin2hex(random_bytes(16));
        $origine = ['profil' => $profil->code, 'module' => $declare['module']];
        $id = $this->connexion->transaction(function () use ($nom, $adresses, $role, $clientId, $secret, $auteur, $deconnexion, $origine): int {
            $id = $this->applications->creer($nom, $clientId, password_hash($secret, PASSWORD_DEFAULT), $adresses, $role, $deconnexion, $origine);
            $this->journal->ecrire($auteur, self::TYPE, 'creation', ['entite_id' => $id, 'entite_code' => $nom,
                'contexte' => ['role_minimal' => $role->value, 'adresses' => $adresses, 'profil' => $origine['profil'], 'module_origine' => $origine['module']]]);

            return $id;
        });

        return [$this->applications->parId($id), $secret, []];
    }

    /**
     * @param array<string, mixed> $saisie nom, adresses, role, active, version
     *
     * @return array<string, string> erreurs (vide si enregistré) ; clé « version » en cas de conflit
     */
    public function modifier(Application $application, array $saisie, Utilisateur $auteur): array
    {
        [$nom, $adresses, $role, $erreurs, $deconnexion] = $this->valider($saisie);
        if ([] !== $erreurs) {
            return $erreurs;
        }
        $active = '1' === ($saisie['active'] ?? null);
        $version = (int) ($saisie['version'] ?? 0);
        $changements = array_filter([
            'nom' => [$application->nom, $nom],
            'adresses_retour' => [implode(' ', $application->adressesRetour), implode(' ', $adresses)],
            'role_minimal' => [$application->roleMinimal->value, $role->value],
            'adresse_deconnexion' => [$application->adresseDeconnexion, $deconnexion],
            'active' => [$application->active, $active],
        ], static fn (array $c): bool => $c[0] !== $c[1]);

        $enregistre = $this->connexion->transaction(function () use ($application, $version, $nom, $adresses, $role, $active, $changements, $auteur, $deconnexion): bool {
            if (!$this->applications->modifier($application->id, $version, $nom, $adresses, $role, $active, $deconnexion)) {
                return false;
            }
            $this->journal->ecrireModifications($auteur, self::TYPE, $application->id, $nom, $changements);

            return true;
        });

        return $enregistre ? [] : ['version' => 'core.applications.erreurs.conflit'];
    }

    /** Nouveau secret (l'ancien cesse aussitôt de fonctionner), montré une seule fois. */
    public function renouvelerSecret(Application $application, Utilisateur $auteur): string
    {
        $secret = self::aleatoire(32);
        $this->connexion->transaction(function () use ($application, $secret, $auteur): void {
            $this->applications->remplacerSecret($application->id, password_hash($secret, PASSWORD_DEFAULT));
            $this->journal->ecrire($auteur, self::TYPE, 'secret_renouvele', ['entite_id' => $application->id, 'entite_code' => $application->nom]);
        });

        return $secret;
    }

    /**
     * Suppression définitive d'une application **suspendue** (confirmée par
     * l'administrateur). Le journal garde son nom, son identifiant et le nombre
     * de comptes qui s'y étaient connectés ; jamais son secret.
     */
    public function supprimer(Application $application, Utilisateur $auteur): bool
    {
        if ($application->active) {
            return false;
        }

        return $this->connexion->transaction(function () use ($application, $auteur): bool {
            $comptes = $this->applications->nombreComptes($application->id);
            if (!$this->applications->supprimer($application->id)) {
                return false;
            }
            $this->journal->ecrire($auteur, self::TYPE, 'suppression', [
                'entite_id' => $application->id,
                'entite_code' => $application->nom,
                'contexte' => ['client_id' => $application->clientId, 'comptes_connectes' => $comptes],
            ]);

            return true;
        });
    }

    /**
     * @param array<string, mixed> $saisie
     *
     * @return array{0: string, 1: list<string>, 2: \Blobora\Core\Domain\Securite\Role, 3: array<string, string>, 4: ?string}
     */
    private function valider(array $saisie): array
    {
        [$nom, $erreurNom] = ReglesApplication::nom(\is_string($saisie['nom'] ?? null) ? $saisie['nom'] : '');
        [$adresses, $erreurAdresses] = ReglesApplication::adressesRetour(\is_string($saisie['adresses'] ?? null) ? $saisie['adresses'] : '', $this->emetteur->httpAutorise());
        [$deconnexion, $erreurDeconnexion] = ReglesApplication::adresseDeconnexion(\is_string($saisie['deconnexion'] ?? null) ? $saisie['deconnexion'] : '', $this->emetteur->httpAutorise());

        return [$nom, $adresses, ReglesApplication::role($saisie['role'] ?? null), array_filter(['nom' => $erreurNom, 'adresses' => $erreurAdresses, 'deconnexion' => $erreurDeconnexion]), $deconnexion];
    }

    private static function aleatoire(int $octets): string
    {
        return rtrim(strtr(base64_encode(random_bytes($octets)), '+/', '-_'), '=');
    }
}
