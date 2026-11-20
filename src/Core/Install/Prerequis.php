<?php

declare(strict_types=1);

namespace PortailAsso\Core\Install;

/**
 * Contrôles d'environnement de l'assistant (INSTALLATION.md §1, ACCEPTANCE_TESTS 2.2).
 * Les sondes sont injectables pour les tests ; par défaut elles interrogent PHP.
 */
final class Prerequis
{
    public const PHP_MINIMUM = '8.2.0';

    /** Extensions obligatoires : l'absence de l'une d'elles bloque l'installation. */
    public const EXTENSIONS = ['pdo_mysql', 'mbstring', 'fileinfo', 'json', 'intl', 'openssl', 'iconv'];

    /** @var \Closure(string): bool */
    private readonly \Closure $extensionChargee;

    /**
     * @param ?\Closure(string): bool $extensionChargee
     * @param ?bool $modRewrite null : impossible à déterminer (PHP-FPM, CGI…)
     * @param ?bool $varAccessibleWeb null : test non réalisable depuis le serveur
     */
    public function __construct(
        private readonly string $dossierVar,
        private readonly string $versionPhp = PHP_VERSION,
        ?\Closure $extensionChargee = null,
        private readonly bool $https = false,
        private readonly ?bool $modRewrite = null,
        private readonly ?bool $varAccessibleWeb = null,
    ) {
        $this->extensionChargee = $extensionChargee ?? static fn (string $e): bool => \extension_loaded($e);
    }

    public static function detecterModRewrite(): ?bool
    {
        if (\function_exists('apache_get_modules')) {
            return \in_array('mod_rewrite', apache_get_modules(), true);
        }

        return null;
    }

    /** @return list<Verification> */
    public function verifier(): array
    {
        $resultats = [];

        $resultats[] = new Verification(
            'php',
            version_compare($this->versionPhp, self::PHP_MINIMUM, '>=') ? StatutVerification::Ok : StatutVerification::Bloquant,
            ['version' => $this->versionPhp, 'minimum' => self::PHP_MINIMUM],
        );

        foreach (self::EXTENSIONS as $extension) {
            $resultats[] = new Verification(
                'extension',
                ($this->extensionChargee)($extension) ? StatutVerification::Ok : StatutVerification::Bloquant,
                ['extension' => $extension],
            );
        }

        $image = ($this->extensionChargee)('gd') || ($this->extensionChargee)('imagick');
        $resultats[] = new Verification('image', $image ? StatutVerification::Ok : StatutVerification::Bloquant);

        $resultats[] = new Verification(
            'var_ecriture',
            is_dir($this->dossierVar) && is_writable($this->dossierVar) ? StatutVerification::Ok : StatutVerification::Bloquant,
            ['dossier' => $this->dossierVar],
        );

        $resultats[] = new Verification('mod_rewrite', match ($this->modRewrite) {
            true => StatutVerification::Ok,
            false => StatutVerification::Bloquant,
            null => StatutVerification::Avertissement,
        });

        $resultats[] = new Verification('https', $this->https ? StatutVerification::Ok : StatutVerification::Avertissement);

        // Indéterminé côté serveur : c'est alors le navigateur qui vérifie (installation.js).
        if (null !== $this->varAccessibleWeb) {
            $resultats[] = new Verification('var_web', $this->varAccessibleWeb ? StatutVerification::Bloquant : StatutVerification::Ok);
        }

        return $resultats;
    }

    /** @param list<Verification> $verifications */
    public static function bloque(array $verifications): bool
    {
        foreach ($verifications as $verification) {
            if ($verification->estBloquante()) {
                return true;
            }
        }

        return false;
    }
}
