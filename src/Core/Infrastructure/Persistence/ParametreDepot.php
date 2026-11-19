<?php

declare(strict_types=1);

namespace PortailAsso\Core\Infrastructure\Persistence;

/**
 * Paramètres applicatifs non secrets (table `parametres`, valeurs JSON).
 * Cache par requête ; les secrets restent dans var/config.php.
 */
final class ParametreDepot
{
    /** @var array<string, mixed>|null */
    private ?array $cache = null;

    public function __construct(private readonly Connexion $connexion)
    {
    }

    public function lire(string $cle, mixed $defaut = null): mixed
    {
        $this->charger();

        return \array_key_exists($cle, $this->cache ?? []) ? $this->cache[$cle] : $defaut;
    }

    public function ecrire(string $cle, mixed $valeur, ?int $utilisateurId): void
    {
        $this->connexion->pdo()->prepare(
            'INSERT INTO parametres (cle, valeur, modifie_par) VALUES (:cle, :valeur, :par) '
            .'ON DUPLICATE KEY UPDATE valeur = VALUES(valeur), modifie_par = VALUES(modifie_par)',
        )->execute([
            'cle' => $cle,
            'valeur' => json_encode($valeur, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            'par' => $utilisateurId,
        ]);
        $this->cache = null;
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
