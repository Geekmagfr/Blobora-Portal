<?php

declare(strict_types=1);

namespace Blobora\Core\Infrastructure\Http;

/**
 * En environnement de test seulement : les requêtes sortantes sont écrites
 * dans un fichier (une ligne JSON par requête) au lieu de partir sur le réseau.
 */
final class ClientHttpEnregistre implements ClientHttpInterface
{
    /**
     * Serveur simulé par un test (même processus) : reçoit méthode, URL, champs,
     * en-têtes et rend [statut, corps]. Sans simulateur : 200 et « {} ».
     *
     * @var (\Closure(string, string, array<string, string>, array<string, string>): array{0: int, 1: string})|null
     */
    public static ?\Closure $simulateur = null;

    public function __construct(private readonly string $fichier)
    {
    }

    public function requete(string $methode, string $url, array $champs = [], array $entetes = [], int $delaiSecondes = 10): array
    {
        // Jamais de secret dans la trace : les en-têtes Basic et Token sont masqués.
        $trace = array_map(static fn (string $v): string => match (true) {
            str_starts_with($v, 'Basic ') => 'Basic ***',
            str_starts_with($v, 'Token ') => 'Token ***',
            default => $v,
        }, $entetes);
        file_put_contents($this->fichier, json_encode(['url' => $url, 'methode' => strtoupper($methode), 'champs' => $champs, 'entetes' => $trace],
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)."\n", FILE_APPEND | LOCK_EX);
        if (null === self::$simulateur) {
            return ['statut' => 200, 'corps' => '{}'];
        }
        [$statut, $corps] = (self::$simulateur)(strtoupper($methode), $url, $champs, $entetes);

        return ['statut' => $statut, 'corps' => $corps];
    }

    /**
     * Fichiers servis aux tests : adresse => chemin d'un fichier local, copié vers la destination.
     *
     * @var array<string, string>
     */
    public static array $fichiers = [];

    public function telechargerFichier(string $url, string $destination, int $octetsMax, int $delaiSecondes = 300): int
    {
        file_put_contents($this->fichier, json_encode(['url' => $url, 'methode' => 'GET', 'fichier' => basename($destination)], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n", FILE_APPEND | LOCK_EX);
        $source = self::$fichiers[$url] ?? null;
        if ('https' !== strtolower((string) parse_url($url, PHP_URL_SCHEME)) || null === $source || !is_file($source)) {
            return null === $source ? 404 : 0;
        }
        if ((int) filesize($source) > $octetsMax) {
            return 0;
        }
        copy($source, $destination);

        return 200;
    }

    /** Téléchargement simulé par le même simulateur que requete() (GET) ; HTTPS exigé comme en vrai. */
    public function telecharger(string $url, int $octetsMax = 262144, int $delaiSecondes = 10): array
    {
        $reponse = $this->requete('GET', $url);
        if ('https' !== strtolower((string) parse_url($url, PHP_URL_SCHEME)) || \strlen($reponse['corps']) > $octetsMax) {
            return ['statut' => 0, 'corps' => ''];
        }

        return $reponse;
    }

    public function posterFormulaire(string $url, array $champs, int $delaiSecondes = 5): int
    {
        file_put_contents($this->fichier, json_encode(['url' => $url, 'champs' => $champs], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n", FILE_APPEND | LOCK_EX);

        return 200;
    }

    /** En-têtes simulés : contenu JSON du fichier « <fichier>.entetes » ({"statut": 200, "entetes": {…}}), sinon injoignable. */
    public function lireEntetes(string $url, int $delaiSecondes = 5): array
    {
        file_put_contents($this->fichier, json_encode(['url' => $url, 'methode' => 'GET'], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n", FILE_APPEND | LOCK_EX);
        $simule = is_file($this->fichier.'.entetes') ? json_decode((string) file_get_contents($this->fichier.'.entetes'), true) : null;
        if (!\is_array($simule)) {
            return ['statut' => 0, 'entetes' => []];
        }
        $entetes = [];
        foreach (\is_array($simule['entetes'] ?? null) ? $simule['entetes'] : [] as $nom => $valeur) {
            $entetes[strtolower((string) $nom)] = (string) $valeur;
        }

        return ['statut' => (int) ($simule['statut'] ?? 200), 'entetes' => $entetes];
    }

    /** Statut simulé : 201, ou le contenu du fichier « <fichier>.statut » pour essayer les échecs. */
    public function posterJson(string $url, array $corps, array $entetes = [], int $delaiSecondes = 5): int
    {
        file_put_contents($this->fichier, json_encode(['url' => $url, 'json' => $corps, 'entetes' => $entetes], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)."\n", FILE_APPEND | LOCK_EX);
        $statut = is_file($this->fichier.'.statut') ? (int) file_get_contents($this->fichier.'.statut') : 201;

        return $statut;
    }

    /**
     * Envoi simulé par le même simulateur que requete() ; le fichier envoyé est tracé par son nom,
     * sa taille et son empreinte. Les en-têtes d'authentification sont masqués.
     */
    public function envoyer(string $methode, string $url, ?string $fichier = null, array $entetes = [], int $delaiSecondes = 60): array
    {
        $trace = [];
        foreach ($entetes as $nom => $valeur) {
            $trace[$nom] = 'authorization' === strtolower($nom) ? '***' : $valeur;
        }
        file_put_contents($this->fichier, json_encode(['url' => $url, 'methode' => strtoupper($methode), 'entetes' => $trace,
            'fichier' => null === $fichier ? null : ['nom' => basename($fichier), 'taille' => (int) @filesize($fichier), 'sha256' => (string) @hash_file('sha256', $fichier)]],
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)."\n", FILE_APPEND | LOCK_EX);
        if ('https' !== strtolower((string) parse_url($url, PHP_URL_SCHEME))) {
            return ['statut' => 0, 'corps' => ''];
        }
        if (null === self::$simulateur) {
            return ['statut' => 200, 'corps' => '{}'];
        }
        [$statut, $corps] = (self::$simulateur)(strtoupper($methode), $url, null === $fichier ? [] : ['fichier' => $fichier], $entetes);

        return ['statut' => $statut, 'corps' => $corps];
    }
}
