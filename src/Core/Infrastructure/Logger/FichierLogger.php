<?php

declare(strict_types=1);

namespace PortailAsso\Core\Infrastructure\Logger;

use Psr\Log\AbstractLogger;
use Psr\Log\LogLevel;

/**
 * Journal technique : un fichier par jour dans var/logs/, une ligne par entrée.
 * Les secrets connus (mot de passe SQL, clé d'application…) sont masqués avant
 * écriture, où qu'ils apparaissent (message, contexte, trace d'exception).
 */
final class FichierLogger extends AbstractLogger
{
    private const NIVEAUX = [
        LogLevel::DEBUG => 0,
        LogLevel::INFO => 1,
        LogLevel::NOTICE => 2,
        LogLevel::WARNING => 3,
        LogLevel::ERROR => 4,
        LogLevel::CRITICAL => 5,
        LogLevel::ALERT => 6,
        LogLevel::EMERGENCY => 7,
    ];

    /** @var list<string> */
    private array $secrets;

    /**
     * @param list<string> $secrets
     */
    public function __construct(
        private readonly string $dossier,
        array $secrets = [],
        private readonly string $niveauMinimal = LogLevel::DEBUG,
        private readonly string $idRequete = '-',
        private readonly string $prefixeFichier = 'app',
    ) {
        $this->secrets = array_values(array_filter($secrets, static fn (string $s): bool => \strlen($s) >= 4));
    }

    public function ajouterSecret(string $secret): void
    {
        if (\strlen($secret) >= 4) {
            $this->secrets[] = $secret;
        }
    }

    /**
     * @param array<mixed> $context
     */
    public function log($level, string|\Stringable $message, array $context = []): void
    {
        $level = (string) $level;
        if ((self::NIVEAUX[$level] ?? 0) < (self::NIVEAUX[$this->niveauMinimal] ?? 0)) {
            return;
        }
        $texte = $this->interpoler((string) $message, $context);
        $exception = $context['exception'] ?? null;
        unset($context['exception']);

        $ligne = sprintf(
            '[%s] %s %s %s%s',
            (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Y-m-d\TH:i:s.vP'),
            strtoupper($level),
            $this->idRequete,
            $texte,
            [] === $context ? '' : ' '.json_encode($context, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR),
        );
        if ($exception instanceof \Throwable) {
            $ligne .= sprintf(
                "\n  %s: %s dans %s:%d\n  %s",
                $exception::class,
                $exception->getMessage(),
                $exception->getFile(),
                $exception->getLine(),
                str_replace("\n", "\n  ", $exception->getTraceAsString()),
            );
        }

        $this->ecrire($this->masquer($ligne)."\n");
    }

    public function masquer(string $texte): string
    {
        foreach ($this->secrets as $secret) {
            $texte = str_replace($secret, '***', $texte);
        }

        return $texte;
    }

    public function cheminDuJour(): string
    {
        return rtrim($this->dossier, '/').'/'.$this->prefixeFichier.'-'.date('Y-m-d').'.log';
    }

    private function ecrire(string $ligne): void
    {
        if (!is_dir($this->dossier) && !@mkdir($this->dossier, 0o750, true) && !is_dir($this->dossier)) {
            error_log($ligne);

            return;
        }
        $fichier = $this->cheminDuJour();
        $nouveau = !is_file($fichier);
        if (false === @file_put_contents($fichier, $ligne, FILE_APPEND | LOCK_EX)) {
            error_log($ligne);

            return;
        }
        if ($nouveau) {
            // Serveur web et console (deploy.sh) écrivent dans les mêmes fichiers via leur groupe commun.
            @chmod($fichier, 0o660);
        }
    }

    /** @param array<mixed> $context */
    private function interpoler(string $message, array $context): string
    {
        $remplacements = [];
        foreach ($context as $cle => $valeur) {
            if (\is_scalar($valeur) || $valeur instanceof \Stringable || null === $valeur) {
                $remplacements['{'.$cle.'}'] = (string) $valeur;
            }
        }

        return strtr($message, $remplacements);
    }
}
