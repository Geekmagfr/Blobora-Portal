<?php

declare(strict_types=1);

namespace PortailAsso\Tests\Support;

/**
 * Paheko simulé pour les tests d'intégration (même processus que le portail) :
 * l'API utile à la passerelle (`accounting/years`, `accounting/transaction`, `sql`),
 * avec le comportement observé sur un vrai Paheko 1.3.19 (sens des écritures,
 * erreurs 400 en JSON, 403 pour un mauvais identifiant).
 */
final class PahekoSimule
{
    /** @var list<array<string, string>> écritures créées */
    public array $ecritures = [];

    public bool $arrete = false;

    /** @param list<string> $comptes plan comptable */
    public function __construct(
        public string $identifiant = 'portail',
        public string $secret = 'secret-api-paheko',
        public array $comptes = ['512', '530', '5112', '754', '756', '706', '707'],
        public string $debut = '2026-01-01',
        public string $fin = '2026-12-31',
    ) {
    }

    /**
     * @param array<string, string> $champs
     * @param array<string, string> $entetes
     *
     * @return array{0: int, 1: string}
     */
    public function __invoke(string $methode, string $url, array $champs, array $entetes): array
    {
        if ($this->arrete) {
            return [0, ''];
        }
        if (($entetes['Authorization'] ?? '') !== 'Basic '.base64_encode($this->identifiant.':'.$this->secret)) {
            return [403, '{"error":"Invalid username or password"}'];
        }
        $chemin = (string) parse_url($url, PHP_URL_PATH);
        if (str_ends_with($chemin, '/api/accounting/years')) {
            return [200, (string) json_encode([['id' => 1, 'label' => 'Exercice 2026', 'start_date' => $this->debut, 'end_date' => $this->fin, 'status' => 0, 'id_chart' => 1]])];
        }
        if (str_ends_with($chemin, '/api/sql')) {
            $sql = $champs['sql'] ?? '';
            if (1 === preg_match("/reference = '([^']+)'/", $sql, $m)) {
                $trouvees = array_keys(array_filter($this->ecritures, static fn (array $e): bool => $e['reference'] === $m[1]));

                return [200, (string) json_encode(['count' => \count($trouvees), 'results' => array_map(static fn (int $i): array => ['id' => $i + 1], $trouvees)])];
            }
            if (1 === preg_match("/code IN \\('([^)]*)'\\)/", $sql, $m)) {
                $demandes = explode("','", $m[1]);

                return [200, (string) json_encode(['results' => array_map(static fn (string $c): array => ['code' => $c], array_values(array_intersect($demandes, $this->comptes)))])];
            }

            return [400, '{"error":"requête non simulée"}'];
        }
        if (str_ends_with($chemin, '/api/accounting/transaction') && 'POST' === $methode) {
            foreach (['debit', 'credit'] as $cote) {
                if (!\in_array($champs[$cote] ?? '', $this->comptes, true)) {
                    return [400, (string) json_encode(['error' => sprintf('Le compte avec le code "%s" sur la ligne 2 n\'existe pas.', $champs[$cote] ?? '')])];
                }
            }
            if (($champs['date'] ?? '') < $this->debut || ($champs['date'] ?? '') > $this->fin) {
                return [400, '{"error":"La date de l\'écriture ne correspond pas à l\'exercice"}'];
            }
            $this->ecritures[] = $champs;

            return [200, (string) json_encode(['id' => \count($this->ecritures), 'reference' => $champs['reference'] ?? null])];
        }

        return [404, '{"error":"Not found"}'];
    }
}
