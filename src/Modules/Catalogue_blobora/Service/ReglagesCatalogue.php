<?php

declare(strict_types=1);

namespace Blobora\Modules\Catalogue_blobora\Service;

use Blobora\Core\Domain\Securite\Utilisateur;
use Blobora\Core\Infrastructure\Persistence\ParametreDepot;
use Blobora\Modules\Catalogue_blobora\Domain\CleSsh;

/**
 * Réglages **sans secret** de la Gestion du catalogue, dans `parametres` (catalogue-blobora.md §4.2) :
 * serveur SFTP, clé publique de l'hôte, dépôt GitHub, et si l'administrateur a choisi comment garder
 * ses clés. Les secrets vont dans le coffre (var/cles/), jamais ici. Chaque écriture est journalisée
 * par ParametreDepot.
 */
final class ReglagesCatalogue
{
    public const DEPOT_PAR_DEFAUT = 'Geekmagfr/Blobora-Portal';
    public const DOSSIER_PAR_DEFAUT = '/var/www/blobora-catalogue';

    public function __construct(private readonly ParametreDepot $parametres)
    {
    }

    /** @return array{hote: string, port: int, utilisateur: string, dossier: string, cle_hote: string} */
    public function sftp(): array
    {
        $valeur = $this->parametres->lire('catalogue_blobora.sftp', []);
        $valeur = \is_array($valeur) ? $valeur : [];

        return [
            'hote' => \is_string($valeur['hote'] ?? null) ? $valeur['hote'] : '',
            'port' => \is_int($valeur['port'] ?? null) ? $valeur['port'] : 22,
            'utilisateur' => \is_string($valeur['utilisateur'] ?? null) ? $valeur['utilisateur'] : '',
            'dossier' => \is_string($valeur['dossier'] ?? null) ? $valeur['dossier'] : self::DOSSIER_PAR_DEFAUT,
            'cle_hote' => \is_string($valeur['cle_hote'] ?? null) ? $valeur['cle_hote'] : '',
        ];
    }

    public function sftpComplet(): bool
    {
        $sftp = $this->sftp();

        return '' !== $sftp['hote'] && '' !== $sftp['utilisateur'] && '' !== $sftp['cle_hote'];
    }

    public function depot(): string
    {
        $depot = $this->parametres->lire('catalogue_blobora.github_depot', self::DEPOT_PAR_DEFAUT);

        return \is_string($depot) && '' !== $depot ? $depot : self::DEPOT_PAR_DEFAUT;
    }

    /** Vrai une fois les Paramètres enregistrés : le message d'information du tableau de bord disparaît. */
    public function stockageChoisi(): bool
    {
        return true === $this->parametres->lire('catalogue_blobora.stockage_choisi', false);
    }

    /**
     * Enregistre les réglages sans secret, après validation.
     *
     * @param array{hote: string, port: string, utilisateur: string, dossier: string, cle_hote: string, depot: string} $saisie
     *
     * @return array<string, string> erreurs par champ (clés de traduction)
     */
    public function enregistrer(array $saisie, Utilisateur $auteur): array
    {
        $erreurs = [];
        $hote = strtolower(trim($saisie['hote']));
        if ('' !== $hote && 1 !== preg_match('/^(?=.{1,253}$)[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)+$/', $hote)) {
            $erreurs['hote'] = 'catalogue_blobora.erreurs.hote';
        }
        $port = (int) $saisie['port'];
        if ($port < 1 || $port > 65535) {
            $erreurs['port'] = 'catalogue_blobora.erreurs.port';
        }
        $utilisateur = trim($saisie['utilisateur']);
        if ('' !== $utilisateur && 1 !== preg_match('/^[A-Za-z0-9._-]{1,64}$/', $utilisateur)) {
            $erreurs['utilisateur'] = 'catalogue_blobora.erreurs.utilisateur';
        }
        $dossier = rtrim(trim($saisie['dossier']), '/');
        if (1 !== preg_match('#^/[A-Za-z0-9._/-]{0,250}$#', $dossier) || str_contains($dossier, '..')) {
            $erreurs['dossier'] = 'catalogue_blobora.erreurs.dossier';
        }
        $cleHote = '';
        if ('' !== trim($saisie['cle_hote'])) {
            $cleHote = (string) CleSsh::cleHote($saisie['cle_hote']);
            if ('' === $cleHote) {
                $erreurs['cle_hote'] = 'catalogue_blobora.erreurs.cle_hote';
            }
        }
        $depot = trim($saisie['depot']);
        if (1 !== preg_match('#^[A-Za-z0-9_.-]{1,39}/[A-Za-z0-9_.-]{1,100}$#', $depot)) {
            $erreurs['depot'] = 'catalogue_blobora.erreurs.depot';
        }
        if ([] !== $erreurs) {
            return $erreurs;
        }
        $this->parametres->ecrire('catalogue_blobora.sftp', ['hote' => $hote, 'port' => $port, 'utilisateur' => $utilisateur, 'dossier' => $dossier, 'cle_hote' => $cleHote], $auteur);
        $this->parametres->ecrire('catalogue_blobora.github_depot', $depot, $auteur);
        $this->noterChoix($auteur);

        return [];
    }

    public function noterChoix(Utilisateur $auteur): void
    {
        $this->parametres->ecrire('catalogue_blobora.stockage_choisi', true, $auteur);
    }
}
