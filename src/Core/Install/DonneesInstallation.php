<?php

declare(strict_types=1);

namespace Blobora\Core\Install;

use Blobora\Core\Domain\Environnement\EnvironnementPortail;
use Blobora\Core\Infrastructure\Persistence\Connexion;

/**
 * Données saisies dans l'assistant, validées côté serveur. Les erreurs sont des
 * clés de traduction indexées par nom de champ.
 */
final class DonneesInstallation
{
    public const MOT_DE_PASSE_MINIMUM = 12;

    /**
     * @param list<string> $modules
     */
    private function __construct(
        public readonly string $dbHote,
        public readonly int $dbPort,
        public readonly string $dbBase,
        public readonly string $dbUtilisateur,
        public readonly string $dbMotDePasse,
        public readonly string $nomPortail,
        public readonly string $fuseau,
        public readonly string $adminIdentifiant,
        public readonly string $adminNom,
        public readonly string $adminMotDePasse,
        public readonly array $modules,
        public readonly bool $demo,
        public readonly EnvironnementPortail $environnement,
    ) {
    }

    /**
     * Valide les champs ; renvoie les données ou les erreurs.
     *
     * @param array<string, mixed> $saisie champs du formulaire
     * @param list<string> $modulesConnus identifiants des modules disponibles
     *
     * @return array{0: ?self, 1: array<string, string>}
     */
    public static function valider(array $saisie, array $modulesConnus, bool $avecAdministrateur = true): array
    {
        $texte = static fn (string $cle): string => trim(\is_scalar($saisie[$cle] ?? null) ? (string) $saisie[$cle] : '');
        $erreurs = self::validerBase($saisie);

        $nomPortail = $texte('nom_portail');
        if ('' === $nomPortail) {
            $erreurs['nom_portail'] = 'core.installation.erreurs.nom_portail_vide';
        } elseif (mb_strlen($nomPortail) > 150) {
            $erreurs['nom_portail'] = 'core.installation.erreurs.nom_portail_long';
        }

        $fuseau = $texte('fuseau') ?: 'Europe/Paris';
        if (!\in_array($fuseau, \DateTimeZone::listIdentifiers(), true)) {
            $erreurs['fuseau'] = 'core.installation.erreurs.fuseau_inconnu';
        }

        // Environnement du portail (ADR 0043) : choix explicite, jamais présélectionné.
        $environnement = EnvironnementPortail::tryFrom($texte('environnement'));
        if (null === $environnement) {
            $erreurs['environnement'] = 'core.installation.erreurs.environnement';
        }

        $identifiant = $texte('admin_identifiant');
        $nom = $texte('admin_nom');
        $motDePasse = \is_string($saisie['admin_mot_de_passe'] ?? null) ? $saisie['admin_mot_de_passe'] : '';
        if ($avecAdministrateur) {
            if (1 !== preg_match('/^[a-zA-Z0-9._-]{3,50}$/', $identifiant)) {
                $erreurs['admin_identifiant'] = 'core.installation.erreurs.identifiant_invalide';
            }
            if (mb_strlen($nom) > 100) {
                $erreurs['admin_nom'] = 'core.installation.erreurs.nom_long';
            }
            if (mb_strlen($motDePasse) < self::MOT_DE_PASSE_MINIMUM) {
                $erreurs['admin_mot_de_passe'] = 'core.installation.erreurs.mot_de_passe_court';
            } elseif ($motDePasse !== ($saisie['admin_confirmation'] ?? null)) {
                $erreurs['admin_confirmation'] = 'core.installation.erreurs.confirmation_differente';
            }
        }

        $modules = [];
        foreach ((array) ($saisie['modules'] ?? []) as $module) {
            if (\is_string($module) && \in_array($module, $modulesConnus, true)) {
                $modules[] = $module;
            } else {
                $erreurs['modules'] = 'core.installation.erreurs.module_inconnu';
            }
        }

        if ([] !== $erreurs || null === $environnement) {
            return [null, $erreurs];
        }

        return [new self(
            $texte('db_hote'),
            (int) $texte('db_port'),
            $texte('db_base'),
            $texte('db_utilisateur'),
            \is_string($saisie['db_mot_de_passe'] ?? null) ? $saisie['db_mot_de_passe'] : '',
            $nomPortail,
            $fuseau,
            $identifiant,
            '' === $nom ? $identifiant : $nom,
            $motDePasse,
            array_values(array_unique($modules)),
            \in_array($saisie['demo'] ?? null, ['1', 'on', true], true),
            $environnement,
        ), []];
    }

    /**
     * Seuls les champs de connexion à la base (bouton « Tester la connexion »).
     *
     * @param array<string, mixed> $saisie
     *
     * @return array<string, string>
     */
    public static function validerBase(array $saisie): array
    {
        $texte = static fn (string $cle): string => trim(\is_scalar($saisie[$cle] ?? null) ? (string) $saisie[$cle] : '');
        $erreurs = [];
        if (1 !== preg_match('/^[a-zA-Z0-9.\-:\[\]]{1,255}$/', $texte('db_hote'))) {
            $erreurs['db_hote'] = 'core.installation.erreurs.hote_invalide';
        }
        $port = $texte('db_port');
        if (1 !== preg_match('/^\d{1,5}$/', $port) || (int) $port < 1 || (int) $port > 65535) {
            $erreurs['db_port'] = 'core.installation.erreurs.port_invalide';
        }
        // Le nom de base entre dans le DSN : caractères sûrs uniquement.
        if (1 !== preg_match('/^[a-zA-Z0-9_$-]{1,64}$/', $texte('db_base'))) {
            $erreurs['db_base'] = 'core.installation.erreurs.base_invalide';
        }
        if ('' === $texte('db_utilisateur') || mb_strlen($texte('db_utilisateur')) > 80) {
            $erreurs['db_utilisateur'] = 'core.installation.erreurs.utilisateur_invalide';
        }

        return $erreurs;
    }

    /** @param array<string, mixed> $saisie */
    public static function dsnDepuisSaisie(array $saisie): string
    {
        return Connexion::dsn(trim((string) ($saisie['db_hote'] ?? '')), (int) ($saisie['db_port'] ?? 3306), trim((string) ($saisie['db_base'] ?? '')));
    }

    public function dsn(): string
    {
        return Connexion::dsn($this->dbHote, $this->dbPort, $this->dbBase);
    }

    /**
     * Champs de connexion extraits d'un DSN MySQL (ligne de commande, Docker) :
     * la console passe ensuite par la même validation que le formulaire.
     *
     * @return array{db_hote: string, db_port: string, db_base: string}
     */
    public static function champsDepuisDsn(string $dsn): array
    {
        $parties = [];
        foreach (explode(';', (string) preg_replace('/^mysql:/', '', $dsn)) as $morceau) {
            [$cle, $valeur] = array_pad(explode('=', $morceau, 2), 2, '');
            $parties[trim($cle)] = trim($valeur);
        }

        return [
            'db_hote' => $parties['host'] ?? 'localhost',
            'db_port' => $parties['port'] ?? '3306',
            'db_base' => $parties['dbname'] ?? '',
        ];
    }
}
