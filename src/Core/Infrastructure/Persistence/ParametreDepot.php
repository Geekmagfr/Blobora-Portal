<?php

declare(strict_types=1);

namespace PortailAsso\Core\Infrastructure\Persistence;

use PortailAsso\Core\Domain\Securite\Utilisateur;

/**
 * Paramètres applicatifs non secrets (table `parametres`, valeurs JSON).
 * Cache par requête ; les secrets restent dans var/config.php.
 * Toute écriture est journalisée (entite_type « parametre ») dans la même transaction.
 */
final class ParametreDepot
{
    /** Clés dont la valeur n'est jamais recopiée dans le journal. */
    private const MASQUEES = ['cron.jeton_hash'];

    /** @var array<string, mixed>|null */
    private ?array $cache = null;

    public function __construct(
        private readonly Connexion $connexion,
        private readonly JournalWriter $journal,
    ) {
    }

    public function lire(string $cle, mixed $defaut = null): mixed
    {
        $this->charger();

        return \array_key_exists($cle, $this->cache ?? []) ? $this->cache[$cle] : $defaut;
    }

    /** N'écrit (et ne journalise) que si la valeur change. */
    public function ecrire(string $cle, mixed $valeur, ?Utilisateur $auteur): void
    {
        $ancienne = $this->lire($cle);
        if ($ancienne === $valeur) {
            return;
        }
        $this->connexion->transaction(function () use ($cle, $valeur, $ancienne, $auteur): void {
            $this->connexion->pdo()->prepare(
                'INSERT INTO parametres (cle, valeur, modifie_par) VALUES (:cle, :valeur, :par) '
                .'ON DUPLICATE KEY UPDATE valeur = VALUES(valeur), modifie_par = VALUES(modifie_par)',
            )->execute([
                'cle' => $cle,
                'valeur' => json_encode($valeur, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                'par' => $auteur?->id,
            ]);
            // Secrets (même chiffrés) jamais recopiés dans le journal : clés listées, ou dont le dernier
            // segment est « secret » ou finit par « _secret » (« caisse.paheko.secret », « messagerie.robot_secret »).
            $masquee = self::masquee($cle);
            $this->journal->ecrire($auteur, 'parametre', 'modification', [
                'entite_code' => $cle,
                'champ' => $cle,
                'ancienne' => $masquee ? null : $ancienne,
                'nouvelle' => $masquee ? null : $valeur,
            ]);
        });
        $this->cache = null;
    }

    public static function masquee(string $cle): bool
    {
        return \in_array($cle, self::MASQUEES, true) || 1 === preg_match('/(^|[._])secret$/', $cle);
    }

    private function charger(): void
    {
        if (null !== $this->cache) {
            return;
        }
        $this->cache = [];
        foreach ($this->connexion->pdo()->query('SELECT cle, valeur FROM parametres')->fetchAll() as $ligne) {
            if (\is_array($ligne)) {
                $this->cache[(string) $ligne['cle']] = json_decode((string) $ligne['valeur'], true);
            }
        }
    }
}
