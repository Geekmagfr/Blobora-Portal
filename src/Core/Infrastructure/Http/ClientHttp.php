<?php

declare(strict_types=1);

namespace PortailAsso\Core\Infrastructure\Http;

/**
 * Client HTTP minimal, pour hébergement mutualisé : extension curl si elle est
 * là, sinon flux PHP (allow_url_fopen). Certificats toujours vérifiés, aucune
 * redirection suivie, délai court.
 */
final class ClientHttp implements ClientHttpInterface
{
    public function posterFormulaire(string $url, array $champs, int $delaiSecondes = 5): int
    {
        $corps = http_build_query($champs);
        if (\function_exists('curl_init')) {
            $curl = curl_init($url);
            if (false === $curl) {
                return 0;
            }
            curl_setopt_array($curl, [
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => $corps,
                CURLOPT_HTTPHEADER => ['Content-Type: application/x-www-form-urlencoded', 'Accept: application/json'],
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_CONNECTTIMEOUT => $delaiSecondes,
                CURLOPT_TIMEOUT => $delaiSecondes,
                CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
                CURLOPT_USERAGENT => 'portail-asso',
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
            'header' => "Content-Type: application/x-www-form-urlencoded\r\nAccept: application/json\r\nUser-Agent: portail-asso\r\n",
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
}
