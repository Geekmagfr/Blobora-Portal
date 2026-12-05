<?php

declare(strict_types=1);

namespace Blobora\Modules\Catalogue_blobora\Infrastructure;

use Blobora\Core\Infrastructure\Http\ClientHttpInterface;
use Blobora\Modules\Catalogue_blobora\Service\EchecPublication;

/**
 * Pages de version (« Releases ») de GitHub, par l'API REST (catalogue-blobora.md §4.4) : lire les
 * fichiers d'une version, les télécharger, et remplacer ceux qu'on a signés. Le jeton n'est jamais
 * écrit ailleurs que dans l'en-tête de la requête.
 */
final class DepotGithub
{
    public const API = 'https://api.github.com';
    public const TELEVERSEMENT = 'https://uploads.github.com';

    /** Une archive de module ou du portail ne dépasse pas 200 Mo (mises-a-jour.md §12.3). */
    private const TAILLE_MAX = 209715200;

    public function __construct(private readonly ClientHttpInterface $http)
    {
    }

    /**
     * Version publiée d'une étiquette (`vX.Y.Z`), ou la plus récente (`null`).
     *
     * @return array{id: int, etiquette: string, fichiers: array<string, array{id: int, adresse: string, taille: int}>}
     *
     * @throws EchecPublication
     */
    public function version(string $depot, ?string $etiquette, ?string $jeton = null): array
    {
        $url = self::API.'/repos/'.$depot.'/releases/'.(null === $etiquette ? 'latest' : 'tags/'.rawurlencode($etiquette));
        $reponse = $this->http->envoyer('GET', $url, null, $this->entetes($jeton), 20);
        $donnees = json_decode($reponse['corps'], true);
        if (200 !== $reponse['statut'] || !\is_array($donnees) || !\is_int($donnees['id'] ?? null)) {
            throw new EchecPublication('catalogue_blobora.erreurs.github_version', ['etiquette' => $etiquette ?? 'latest', 'statut' => (string) $reponse['statut']]);
        }
        $fichiers = [];
        foreach (\is_array($donnees['assets'] ?? null) ? $donnees['assets'] : [] as $asset) {
            if (\is_array($asset) && \is_string($asset['name'] ?? null) && \is_int($asset['id'] ?? null) && \is_string($asset['browser_download_url'] ?? null)) {
                $fichiers[$asset['name']] = ['id' => $asset['id'], 'adresse' => $asset['browser_download_url'], 'taille' => (int) ($asset['size'] ?? 0)];
            }
        }

        return ['id' => $donnees['id'], 'etiquette' => (string) ($donnees['tag_name'] ?? $etiquette), 'fichiers' => $fichiers];
    }

    /** @throws EchecPublication */
    public function telecharger(string $adresse, string $destination): void
    {
        $statut = $this->http->telechargerFichier($adresse, $destination, self::TAILLE_MAX);
        if (200 !== $statut) {
            throw new EchecPublication('catalogue_blobora.erreurs.github_telechargement', ['fichier' => basename($destination), 'statut' => (string) $statut]);
        }
    }

    /**
     * Remplace un fichier de la version (suppression de l'ancien, puis envoi du nouveau).
     *
     * @param array{id: int, fichiers: array<string, array{id: int, adresse: string, taille: int}>} $version
     *
     * @throws EchecPublication
     */
    public function remplacer(string $depot, array $version, string $fichier, string $jeton): void
    {
        $nom = basename($fichier);
        if (isset($version['fichiers'][$nom])) {
            $suppression = $this->http->envoyer('DELETE', self::API.'/repos/'.$depot.'/releases/assets/'.$version['fichiers'][$nom]['id'], null, $this->entetes($jeton), 30);
            if (!\in_array($suppression['statut'], [204, 404], true)) {
                throw new EchecPublication('catalogue_blobora.erreurs.github_depot', ['fichier' => $nom, 'statut' => (string) $suppression['statut']]);
            }
        }
        $envoi = $this->http->envoyer('POST', self::TELEVERSEMENT.'/repos/'.$depot.'/releases/'.$version['id'].'/assets?name='.rawurlencode($nom),
            $fichier, $this->entetes($jeton) + ['Content-Type' => 'application/octet-stream'], 600);
        if (201 !== $envoi['statut']) {
            throw new EchecPublication('catalogue_blobora.erreurs.github_depot', ['fichier' => $nom, 'statut' => (string) $envoi['statut']]);
        }
    }

    /** @return array<string, string> */
    private function entetes(?string $jeton): array
    {
        $entetes = ['Accept' => 'application/vnd.github+json', 'X-GitHub-Api-Version' => '2022-11-28'];
        if (null !== $jeton && '' !== $jeton) {
            $entetes['Authorization'] = 'Bearer '.$jeton;
        }

        return $entetes;
    }
}
