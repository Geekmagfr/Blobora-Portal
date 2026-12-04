<?php

declare(strict_types=1);

namespace Blobora\Core\Kernel;

/**
 * Configuration de l'instance : lue dans var/config.php (écrit par l'installateur),
 * surchargée par les variables d'environnement PORTAIL_* (Docker, CI).
 *
 * Le portail est « installé » quand var/installed.lock existe (ou, pour les
 * tests et la CI, quand PORTAIL_INSTALLEE=1) : la seule présence de config.php
 * ne suffit pas, l'assistant l'écrivant avant la fin de l'installation.
 *
 * Les secrets (mot de passe SQL, clé d'application) n'existent qu'ici ; ils ne
 * vont jamais dans la table `parametres`, les logs ou le journal.
 */
final class Config
{
    public const FICHIER = 'config.php';

    public const VERROU = 'installed.lock';

    /** @param array<string, mixed> $valeurs */
    private function __construct(
        private readonly array $valeurs,
        private readonly bool $installee,
    ) {
    }

    /**
     * @param array<string, string>|null $env variables d'environnement (défaut : getenv())
     */
    public static function charger(string $dossierVar, ?array $env = null): self
    {
        $env ??= self::environnementProcessus();
        $dossierVar = rtrim($dossierVar, '/');
        $fichier = $dossierVar.'/'.self::FICHIER;
        $valeurs = [];

        if (is_file($fichier)) {
            $lu = require $fichier;
            if (!\is_array($lu)) {
                throw new \RuntimeException(sprintf('Le fichier de configuration "%s" doit retourner un tableau.', $fichier));
            }
            $valeurs = $lu;
        }

        $valeurs = self::appliquerEnvironnement($valeurs, $env);
        $installee = is_file($dossierVar.'/'.self::VERROU)
            || \in_array($env['PORTAIL_INSTALLEE'] ?? '', ['1', 'true', 'oui'], true);

        return new self($valeurs, $installee);
    }

    /** @param array<string, mixed> $valeurs */
    public static function depuisTableau(array $valeurs, bool $installee = true): self
    {
        return new self($valeurs, $installee);
    }

    /** @return array<string, string> */
    private static function environnementProcessus(): array
    {
        $env = [];
        foreach (getenv() as $cle => $valeur) {
            if (str_starts_with($cle, 'PORTAIL_')) {
                $env[$cle] = (string) $valeur;
            }
        }

        return $env;
    }

    /**
     * @param array<string, mixed> $valeurs
     * @param array<string, string> $env
     *
     * @return array<string, mixed>
     */
    private static function appliquerEnvironnement(array $valeurs, array $env): array
    {
        $correspondances = [
            'PORTAIL_APP_ENV' => 'app.env',
            'PORTAIL_APP_URL' => 'app.url',
            'PORTAIL_APP_CLE' => 'app.cle',
            'PORTAIL_APP_FUSEAU' => 'app.fuseau',
            'PORTAIL_DB_DSN' => 'db.dsn',
            'PORTAIL_DB_UTILISATEUR' => 'db.utilisateur',
            'PORTAIL_DB_MOT_DE_PASSE' => 'db.mot_de_passe',
            'PORTAIL_MODULES_DEFAUT' => 'modules.defaut',
            'PORTAIL_MISES_A_JOUR_VERIFIER' => 'mises_a_jour.verifier',
            'PORTAIL_MISES_A_JOUR_INSTALLER' => 'mises_a_jour.installer',
            // Envoi des courriels (ADR 0042) : Mailpit en développement, SMTP de l'hébergeur ailleurs.
            'PORTAIL_COURRIEL_MODE' => 'courriel.mode',
            'PORTAIL_COURRIEL_HOTE' => 'courriel.hote',
            'PORTAIL_COURRIEL_PORT' => 'courriel.port',
            'PORTAIL_COURRIEL_SECURITE' => 'courriel.securite',
            'PORTAIL_COURRIEL_IDENTIFIANT' => 'courriel.identifiant',
            'PORTAIL_COURRIEL_MOT_DE_PASSE' => 'courriel.mot_de_passe',
            'PORTAIL_COURRIEL_EXPEDITEUR' => 'courriel.expediteur',
            'PORTAIL_COURRIEL_EXPEDITEUR_NOM' => 'courriel.expediteur_nom',
            // Environnement du portail (ADR 0043) : production, preproduction, recette, qualification, developpement.
            'PORTAIL_ENVIRONNEMENT' => 'environnement.nom',
            'PORTAIL_ENVIRONNEMENT_COURRIEL_CONTROLE' => 'environnement.courriel_controle',
        ];
        foreach ($correspondances as $variable => $chemin) {
            if (!isset($env[$variable]) || '' === $env[$variable]) {
                continue;
            }
            $valeur = $env[$variable];
            if ('modules.defaut' === $chemin) {
                $valeur = array_values(array_filter(array_map('trim', explode(',', $valeur))));
            }
            $valeurs = self::poser($valeurs, $chemin, $valeur);
        }

        return $valeurs;
    }

    /**
     * @param array<string, mixed> $tableau
     *
     * @return array<string, mixed>
     */
    private static function poser(array $tableau, string $chemin, mixed $valeur): array
    {
        $cles = explode('.', $chemin);
        $ref = &$tableau;
        foreach ($cles as $cle) {
            if (!isset($ref[$cle]) || !\is_array($ref[$cle])) {
                $ref[$cle] = [];
            }
            $ref = &$ref[$cle];
        }
        $ref = $valeur;

        return $tableau;
    }

    public function estInstallee(): bool
    {
        return $this->installee;
    }

    public function get(string $chemin, mixed $defaut = null): mixed
    {
        $valeur = $this->valeurs;
        foreach (explode('.', $chemin) as $cle) {
            if (!\is_array($valeur) || !\array_key_exists($cle, $valeur)) {
                return $defaut;
            }
            $valeur = $valeur[$cle];
        }

        return $valeur;
    }

    public function chaine(string $chemin, string $defaut = ''): string
    {
        $valeur = $this->get($chemin, $defaut);

        return \is_scalar($valeur) ? (string) $valeur : $defaut;
    }

    /**
     * Mode d'exécution technique (`app.env` : prod, dev, test). Ce n'est pas l'environnement
     * du portail (production, recette…), lu par {@see GardeEnvironnement}.
     */
    public function environnement(): Environnement
    {
        return Environnement::depuis($this->chaine('app.env', 'prod'));
    }

    /** @return list<string> */
    public function modulesParDefaut(): array
    {
        // Aucun module par défaut tant qu'il n'est pas choisi à l'installation
        // (ou fourni par PORTAIL_MODULES_DEFAUT en développement et en CI).
        $modules = $this->get('modules.defaut', []);

        return \is_array($modules) ? array_values(array_map('strval', $modules)) : [];
    }

    /**
     * Valeurs à masquer dans les logs.
     *
     * @return list<string>
     */
    public function secrets(): array
    {
        $secrets = [];
        foreach (['db.mot_de_passe', 'app.cle', 'cron.jeton', 'courriel.mot_de_passe'] as $chemin) {
            $valeur = $this->chaine($chemin);
            if ('' !== $valeur) {
                $secrets[] = $valeur;
            }
        }

        return $secrets;
    }
}
