<?php

declare(strict_types=1);

namespace Blobora\Core\Infrastructure\Http;

/** Requêtes sortantes du portail (déconnexion back-channel, robots de messagerie…). */
interface ClientHttpInterface
{
    /**
     * Envoie un formulaire en POST ; jamais de redirection suivie.
     *
     * @param array<string, string> $champs
     *
     * @return int statut HTTP (0 si le serveur est injoignable)
     */
    public function posterFormulaire(string $url, array $champs, int $delaiSecondes = 5): int;

    /**
     * Envoie un corps JSON en POST, avec des en-têtes supplémentaires.
     *
     * @param array<string, mixed> $corps
     * @param array<string, string> $entetes
     *
     * @return int statut HTTP (0 si le serveur est injoignable)
     */
    public function posterJson(string $url, array $corps, array $entetes = [], int $delaiSecondes = 5): int;

    /**
     * Requête GET ou POST (formulaire) dont on lit la réponse ; jamais de redirection suivie.
     *
     * @param array<string, string> $champs corps du formulaire (POST), ou paramètres d'URL (GET)
     * @param array<string, string> $entetes
     *
     * @return array{statut: int, corps: string} statut 0 si le serveur est injoignable
     */
    public function requete(string $methode, string $url, array $champs = [], array $entetes = [], int $delaiSecondes = 10): array;

    /**
     * Lit les en-têtes d'une page en GET ; jamais de redirection suivie.
     *
     * @return array{statut: int, entetes: array<string, string>} noms d'en-têtes en minuscules ; statut 0 si injoignable
     */
    public function lireEntetes(string $url, int $delaiSecondes = 5): array;

    /**
     * Télécharge un petit fichier en GET (catalogue des versions) : HTTPS seulement,
     * trois redirections HTTPS au plus, taille bornée.
     *
     * @return array{statut: int, corps: string} statut 0 si injoignable, trop gros ou redirigé hors HTTPS
     */
    public function telecharger(string $url, int $octetsMax = 262144, int $delaiSecondes = 10): array;

    /**
     * Télécharge un gros fichier (archive d'une mise à jour) directement sur le disque : HTTPS
     * seulement, trois redirections HTTPS au plus, taille bornée. Le fichier n'est gardé que si
     * le statut final est 200 et la taille respectée.
     *
     * @return int statut HTTP final (0 si injoignable, trop gros ou redirigé hors HTTPS)
     */
    public function telechargerFichier(string $url, string $destination, int $octetsMax, int $delaiSecondes = 300): int;

    /**
     * Requête HTTPS quelconque (GET, POST, PUT, PATCH, DELETE) dont on lit la réponse, avec un corps
     * facultatif lu dans un fichier (envoi d'une archive) ; jamais de redirection suivie. Sert aux
     * API d'écriture (publication du catalogue, ADR 0047).
     *
     * @param array<string, string> $entetes
     *
     * @return array{statut: int, corps: string} statut 0 si injoignable ou adresse non HTTPS
     */
    public function envoyer(string $methode, string $url, ?string $fichier = null, array $entetes = [], int $delaiSecondes = 60): array;
}
