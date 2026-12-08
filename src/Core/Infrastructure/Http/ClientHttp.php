<?php

declare(strict_types=1);

namespace Blobora\Core\Infrastructure\Http;

/**
 * Client HTTP minimal, pour hébergement mutualisé : extension curl si elle est
 * là, sinon flux PHP (allow_url_fopen). Certificats toujours vérifiés, aucune
 * redirection suivie, délai court.
 */
final class ClientHttp implements ClientHttpInterface
{
    public function posterFormulaire(string $url, array $champs, int $delaiSecondes = 5): int
    {
        return $this->poster($url, http_build_query($champs), ['Content-Type' => 'application/x-www-form-urlencoded'], $delaiSecondes);
    }

    public function posterJson(string $url, array $corps, array $entetes = [], int $delaiSecondes = 5): int
    {
        return $this->poster($url, json_encode($corps, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), ['Content-Type' => 'application/json'] + $entetes, $delaiSecondes);
    }

    public function lireEntetes(string $url, int $delaiSecondes = 5): array
    {
        if (!\in_array(strtolower((string) parse_url($url, PHP_URL_SCHEME)), ['http', 'https'], true)) {
            return ['statut' => 0, 'entetes' => []];
        }
        $lignes = [];
        if (\function_exists('curl_init')) {
            $curl = curl_init($url);
            if (false === $curl) {
                return ['statut' => 0, 'entetes' => []];
            }
            curl_setopt_array($curl, [
                CURLOPT_HTTPGET => true,
                CURLOPT_HTTPHEADER => ['User-Agent: Blobora', 'Accept: text/html'],
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_CONNECTTIMEOUT => $delaiSecondes,
                CURLOPT_TIMEOUT => $delaiSecondes,
                CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
                CURLOPT_HEADERFUNCTION => static function ($c, string $ligne) use (&$lignes): int {
                    $lignes[] = $ligne;

                    return \strlen($ligne);
                },
            ]);
            curl_exec($curl);
            $statut = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        } else {
            $contexte = stream_context_create(['http' => ['method' => 'GET', 'header' => "User-Agent: Blobora\r\n", 'timeout' => $delaiSecondes, 'follow_location' => 0, 'ignore_errors' => true]]);
            $reponse = @file_get_contents($url, false, $contexte);
            if (false === $reponse) {
                return ['statut' => 0, 'entetes' => []];
            }
            $lignes = \function_exists('http_get_last_response_headers') ? (http_get_last_response_headers() ?? []) : $http_response_header;
            $statut = 1 === preg_match('#^HTTP/\S+\s+(\d{3})#', (string) ($lignes[0] ?? ''), $m) ? (int) $m[1] : 0;
        }
        $entetes = [];
        foreach ($lignes as $ligne) {
            if (str_contains($ligne, ':') && !str_starts_with($ligne, 'HTTP/')) {
                [$nom, $valeur] = explode(':', $ligne, 2);
                $nom = strtolower(trim($nom));
                // Un en-tête répété (deux CSP) : les valeurs sont gardées ensemble, séparées par une virgule.
                $entetes[$nom] = isset($entetes[$nom]) ? $entetes[$nom].', '.trim($valeur) : trim($valeur);
            }
        }

        return ['statut' => $statut, 'entetes' => $entetes];
    }

    /** @param array<string, string> $entetes */
    private function poster(string $url, string $corps, array $entetes, int $delaiSecondes): int
    {
        $lignes = [];
        foreach ($entetes + ['Accept' => 'application/json', 'User-Agent' => 'Blobora'] as $nom => $valeur) {
            $lignes[] = $nom.': '.str_replace(["\r", "\n"], '', $valeur);
        }
        if (\function_exists('curl_init')) {
            $curl = curl_init($url);
            if (false === $curl) {
                return 0;
            }
            curl_setopt_array($curl, [
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => $corps,
                CURLOPT_HTTPHEADER => $lignes,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_CONNECTTIMEOUT => $delaiSecondes,
                CURLOPT_TIMEOUT => $delaiSecondes,
                CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            ]);
            curl_exec($curl);
            $statut = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);

            return $statut;
        }
        if (!\in_array(strtolower((string) parse_url($url, PHP_URL_SCHEME)), ['http', 'https'], true)) {
            return 0;
        }
        $contexte = stream_context_create(['http' => [
            'method' => 'POST',
            'header' => implode("\r\n", $lignes)."\r\n",
            'content' => $corps,
            'timeout' => $delaiSecondes,
            'follow_location' => 0,
            'ignore_errors' => true,
        ]]);
        $reponse = @file_get_contents($url, false, $contexte);
        if (false === $reponse) {
            return 0;
        }
        // PHP 8.4 : http_get_last_response_headers() ; avant, variable locale créée par file_get_contents().
        $entetes = \function_exists('http_get_last_response_headers') ? (http_get_last_response_headers() ?? []) : $http_response_header;

        return 1 === preg_match('#^HTTP/\S+\s+(\d{3})#', (string) ($entetes[0] ?? ''), $m) ? (int) $m[1] : 0;
    }

    public function telecharger(string $url, int $octetsMax = 262144, int $delaiSecondes = 10): array
    {
        for ($sauts = 0; $sauts <= 3; ++$sauts) {
            if ('https' !== strtolower((string) parse_url($url, PHP_URL_SCHEME))) {
                return ['statut' => 0, 'corps' => ''];
            }
            [$statut, $corps, $suivante] = $this->obtenir($url, $octetsMax, $delaiSecondes);
            if (null === $suivante) {
                return ['statut' => $statut, 'corps' => $corps];
            }
            // Adresse relative : rattachée au même serveur.
            $url = str_starts_with($suivante, '/') ? 'https://'.parse_url($url, PHP_URL_HOST).$suivante : $suivante;
        }

        return ['statut' => 0, 'corps' => ''];
    }

    public function telechargerFichier(string $url, string $destination, int $octetsMax, int $delaiSecondes = 300): int
    {
        for ($sauts = 0; $sauts <= 3; ++$sauts) {
            if ('https' !== strtolower((string) parse_url($url, PHP_URL_SCHEME))) {
                break;
            }
            [$statut, $suivante] = $this->obtenirFichier($url, $destination, $octetsMax, $delaiSecondes);
            if (null === $suivante) {
                if (200 !== $statut) {
                    @unlink($destination);
                }

                return $statut;
            }
            $url = str_starts_with($suivante, '/') ? 'https://'.parse_url($url, PHP_URL_HOST).$suivante : $suivante;
        }
        @unlink($destination);

        return 0;
    }

    /** @return array{0: int, 1: ?string} statut, adresse de redirection éventuelle */
    private function obtenirFichier(string $url, string $destination, int $octetsMax, int $delaiSecondes): array
    {
        $sortie = fopen($destination, 'wb');
        if (false === $sortie) {
            return [0, null];
        }
        $ecrits = 0;
        try {
            if (\function_exists('curl_init')) {
                $curl = curl_init($url);
                if (false === $curl) {
                    return [0, null];
                }
                $location = null;
                curl_setopt_array($curl, [
                    CURLOPT_HTTPGET => true,
                    CURLOPT_HTTPHEADER => ['User-Agent: Blobora', 'Accept: application/octet-stream'],
                    CURLOPT_FOLLOWLOCATION => false,
                    CURLOPT_CONNECTTIMEOUT => 15,
                    CURLOPT_TIMEOUT => $delaiSecondes,
                    CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
                    CURLOPT_HEADERFUNCTION => static function ($c, string $ligne) use (&$location): int {
                        if (1 === preg_match('/^location:\s*(\S+)/i', $ligne, $m)) {
                            $location = $m[1];
                        }

                        return \strlen($ligne);
                    },
                    // Écrit au fil de l'eau ; interrompt au-delà de la taille permise.
                    CURLOPT_WRITEFUNCTION => static function ($c, string $morceau) use ($sortie, &$ecrits, $octetsMax): int {
                        $ecrits += \strlen($morceau);
                        if ($ecrits > $octetsMax) {
                            return 0;
                        }

                        return (int) fwrite($sortie, $morceau);
                    },
                ]);
                $ok = curl_exec($curl);
                $statut = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
                if (\in_array($statut, [301, 302, 303, 307, 308], true) && \is_string($location)) {
                    return [$statut, $location];
                }

                return [false === $ok || $ecrits > $octetsMax ? 0 : $statut, null];
            }
            $contexte = stream_context_create(['http' => ['method' => 'GET', 'header' => "User-Agent: Blobora\r\n", 'timeout' => $delaiSecondes, 'follow_location' => 0, 'ignore_errors' => true]]);
            $entree = @fopen($url, 'rb', false, $contexte);
            if (false === $entree) {
                return [0, null];
            }
            $recues = \function_exists('http_get_last_response_headers') ? (http_get_last_response_headers() ?? []) : $http_response_header;
            $statut = 1 === preg_match('#^HTTP/\S+\s+(\d{3})#', (string) ($recues[0] ?? ''), $m) ? (int) $m[1] : 0;
            foreach ($recues as $ligne) {
                if (\in_array($statut, [301, 302, 303, 307, 308], true) && 1 === preg_match('/^location:\s*(\S+)/i', (string) $ligne, $l)) {
                    fclose($entree);

                    return [$statut, $l[1]];
                }
            }
            $ecrits = (int) stream_copy_to_stream($entree, $sortie, $octetsMax + 1);
            fclose($entree);

            return [$ecrits > $octetsMax ? 0 : $statut, null];
        } finally {
            fclose($sortie);
        }
    }

    /** @return array{0: int, 1: string, 2: ?string} statut, corps, adresse de redirection éventuelle */
    private function obtenir(string $url, int $octetsMax, int $delaiSecondes): array
    {
        $entetes = ['User-Agent: Blobora', 'Accept: application/json, application/octet-stream'];
        if (\function_exists('curl_init')) {
            $curl = curl_init($url);
            if (false === $curl) {
                return [0, '', null];
            }
            $corps = '';
            $location = null;
            curl_setopt_array($curl, [
                CURLOPT_HTTPGET => true,
                CURLOPT_HTTPHEADER => $entetes,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_CONNECTTIMEOUT => $delaiSecondes,
                CURLOPT_TIMEOUT => $delaiSecondes,
                CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
                CURLOPT_HEADERFUNCTION => static function ($c, string $ligne) use (&$location): int {
                    if (1 === preg_match('/^location:\s*(\S+)/i', $ligne, $m)) {
                        $location = $m[1];
                    }

                    return \strlen($ligne);
                },
                // Interrompt le transfert au-delà de la taille permise.
                CURLOPT_WRITEFUNCTION => static function ($c, string $morceau) use (&$corps, $octetsMax): int {
                    $corps .= $morceau;

                    return \strlen($corps) > $octetsMax ? 0 : \strlen($morceau);
                },
            ]);
            $ok = curl_exec($curl);
            $statut = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
            if (false === $ok || \strlen($corps) > $octetsMax) {
                return [0, '', null];
            }

            return [$statut, $corps, \in_array($statut, [301, 302, 303, 307, 308], true) ? $location : null];
        }
        $contexte = stream_context_create(['http' => ['method' => 'GET', 'header' => implode("\r\n", $entetes)."\r\n", 'timeout' => $delaiSecondes, 'follow_location' => 0, 'ignore_errors' => true]]);
        $corps = @file_get_contents($url, false, $contexte, 0, $octetsMax + 1);
        if (false === $corps || \strlen($corps) > $octetsMax) {
            return [0, '', null];
        }
        $recues = \function_exists('http_get_last_response_headers') ? (http_get_last_response_headers() ?? []) : $http_response_header;
        $statut = 1 === preg_match('#^HTTP/\S+\s+(\d{3})#', (string) ($recues[0] ?? ''), $m) ? (int) $m[1] : 0;
        $location = null;
        foreach ($recues as $ligne) {
            if (1 === preg_match('/^location:\s*(\S+)/i', (string) $ligne, $l)) {
                $location = $l[1];
            }
        }

        return [$statut, $corps, \in_array($statut, [301, 302, 303, 307, 308], true) ? $location : null];
    }

    public function requete(string $methode, string $url, array $champs = [], array $entetes = [], int $delaiSecondes = 10): array
    {
        $post = 'POST' === strtoupper($methode);
        if (!$post && [] !== $champs) {
            $url .= (str_contains($url, '?') ? '&' : '?').http_build_query($champs);
        }
        if (!\in_array(strtolower((string) parse_url($url, PHP_URL_SCHEME)), ['http', 'https'], true)) {
            return ['statut' => 0, 'corps' => ''];
        }
        $lignes = [];
        foreach ($entetes + ['Accept' => 'application/json', 'User-Agent' => 'Blobora'] as $nom => $valeur) {
            $lignes[] = $nom.': '.str_replace(["\r", "\n"], '', $valeur);
        }
        if (\function_exists('curl_init')) {
            $curl = curl_init($url);
            if (false === $curl) {
                return ['statut' => 0, 'corps' => ''];
            }
            $options = [
                CURLOPT_HTTPHEADER => $lignes,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_CONNECTTIMEOUT => $delaiSecondes,
                CURLOPT_TIMEOUT => $delaiSecondes,
                CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            ];
            if ($post) {
                $options[CURLOPT_POST] = true;
                $options[CURLOPT_POSTFIELDS] = http_build_query($champs);
            }
            curl_setopt_array($curl, $options);
            $corps = curl_exec($curl);

            return ['statut' => (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE), 'corps' => \is_string($corps) ? $corps : ''];
        }
        $contexte = stream_context_create(['http' => [
            'method' => $post ? 'POST' : 'GET',
            'header' => implode("\r\n", [...$lignes, ...($post ? ['Content-Type: application/x-www-form-urlencoded'] : [])])."\r\n",
            'content' => $post ? http_build_query($champs) : '',
            'timeout' => $delaiSecondes,
            'follow_location' => 0,
            'ignore_errors' => true,
        ]]);
        $corps = @file_get_contents($url, false, $contexte);
        if (false === $corps) {
            return ['statut' => 0, 'corps' => ''];
        }
        $recues = \function_exists('http_get_last_response_headers') ? (http_get_last_response_headers() ?? []) : $http_response_header;

        return ['statut' => 1 === preg_match('#^HTTP/\S+\s+(\d{3})#', (string) ($recues[0] ?? ''), $m) ? (int) $m[1] : 0, 'corps' => $corps];
    }

    public function envoyer(string $methode, string $url, ?string $fichier = null, array $entetes = [], int $delaiSecondes = 60): array
    {
        $methode = strtoupper($methode);
        if ('https' !== strtolower((string) parse_url($url, PHP_URL_SCHEME)) || !\in_array($methode, ['GET', 'POST', 'PUT', 'PATCH', 'DELETE'], true)
            || !\function_exists('curl_init') || (null !== $fichier && !is_file($fichier))) {
            return ['statut' => 0, 'corps' => ''];
        }
        $lignes = [];
        foreach ($entetes + ['Accept' => 'application/json', 'User-Agent' => 'Blobora'] as $nom => $valeur) {
            $lignes[] = $nom.': '.str_replace(["\r", "\n"], '', $valeur);
        }
        $curl = curl_init($url);
        if (false === $curl) {
            return ['statut' => 0, 'corps' => ''];
        }
        $options = [
            CURLOPT_CUSTOMREQUEST => $methode,
            CURLOPT_HTTPHEADER => $lignes,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => 15,
            CURLOPT_TIMEOUT => $delaiSecondes,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
        ];
        $flux = null;
        if (null !== $fichier) {
            $flux = fopen($fichier, 'rb');
            if (false === $flux) {
                return ['statut' => 0, 'corps' => ''];
            }
            $options[CURLOPT_UPLOAD] = true;
            $options[CURLOPT_INFILE] = $flux;
            $options[CURLOPT_INFILESIZE] = (int) filesize($fichier);
            $options[CURLOPT_CUSTOMREQUEST] = $methode;
        }
        curl_setopt_array($curl, $options);
        $corps = curl_exec($curl);
        if (\is_resource($flux)) {
            fclose($flux);
        }

        return ['statut' => (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE), 'corps' => \is_string($corps) ? $corps : ''];
    }
}
