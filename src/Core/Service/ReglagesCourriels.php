<?php

declare(strict_types=1);

namespace Blobora\Core\Service;

use Blobora\Core\Domain\Courriel\ReglagesEnvoi;
use Blobora\Core\Domain\Securite\Utilisateur;
use Blobora\Core\Infrastructure\Persistence\Connexion;
use Blobora\Core\Infrastructure\Persistence\ParametreDepot;
use Blobora\Core\Infrastructure\Securite\Chiffreur;
use Blobora\Core\Kernel\Config;

/**
 * Paramètres → Courriels (ADR 0042). Deux sources, dans cet ordre :
 *
 * 1. la configuration du serveur (`courriel.*` de var/config.php ou variables
 *    PORTAIL_COURRIEL_*) : l'écran l'affiche alors en lecture seule ;
 * 2. les paramètres saisis par l'administrateur, le mot de passe SMTP étant
 *    chiffré par le Chiffreur (clé dérivée de app.cle) et jamais réaffiché ni
 *    journalisé (clé « courriel.smtp_secret », masquée par ParametreDepot).
 */
final class ReglagesCourriels
{
    public const PARAMETRE = 'courriel.reglages';

    public const SECRET = 'courriel.smtp_secret';

    public const USAGE = 'courriel.smtp';

    public function __construct(
        private readonly ParametreDepot $parametres,
        private readonly Chiffreur $chiffreur,
        private readonly Config $config,
        private readonly Connexion $connexion,
    ) {
    }

    /** Les réglages viennent-ils de la configuration du serveur ? */
    public function parLaConfiguration(): bool
    {
        $valeur = $this->config->get('courriel');

        return \is_array($valeur) && [] !== $valeur;
    }

    public function reglages(): ReglagesEnvoi
    {
        if ($this->parLaConfiguration()) {
            $config = $this->config->get('courriel');
            [$reglages] = ReglagesEnvoi::depuisSaisie(['actif' => $config['actif'] ?? true] + (\is_array($config) ? $config : []));

            return $reglages ?? ReglagesEnvoi::inactif();
        }
        $enregistres = $this->parametres->lire(self::PARAMETRE);
        if (!\is_array($enregistres)) {
            return ReglagesEnvoi::inactif();
        }
        [$reglages] = ReglagesEnvoi::depuisSaisie($enregistres);

        return $reglages ?? ReglagesEnvoi::inactif();
    }

    public function motDePasseDefini(): bool
    {
        return $this->parLaConfiguration()
            ? '' !== $this->config->chaine('courriel.mot_de_passe')
            : \is_string($this->parametres->lire(self::SECRET)) && '' !== $this->parametres->lire(self::SECRET);
    }

    /** Mot de passe SMTP en clair, au moment d'envoyer seulement. */
    public function motDePasse(): ?string
    {
        if ($this->parLaConfiguration()) {
            $motDePasse = $this->config->chaine('courriel.mot_de_passe');

            return '' === $motDePasse ? null : $motDePasse;
        }
        $chiffre = $this->parametres->lire(self::SECRET);

        return \is_string($chiffre) && '' !== $chiffre ? $this->chiffreur->dechiffrer($chiffre, self::USAGE) : null;
    }

    /**
     * @param array<string, mixed> $saisie champs du formulaire ; `mot_de_passe` vide garde l'actuel,
     *                                     `oublier_mot_de_passe` = '1' l'efface
     *
     * @return array<string, string> erreurs (champ => clé de traduction)
     */
    public function enregistrer(array $saisie, Utilisateur $auteur): array
    {
        if ($this->parLaConfiguration()) {
            return ['general' => 'core.courriels.erreurs.configuration'];
        }
        [$reglages, $erreurs] = ReglagesEnvoi::depuisSaisie($saisie);
        $motDePasse = \is_string($saisie['mot_de_passe'] ?? null) ? $saisie['mot_de_passe'] : '';
        if (mb_strlen($motDePasse) > 255) {
            $erreurs['mot_de_passe'] = 'core.courriels.erreurs.mot_de_passe';
        }
        if (null === $reglages || [] !== $erreurs) {
            return $erreurs;
        }
        $oublier = '1' === ($saisie['oublier_mot_de_passe'] ?? null);
        $this->connexion->transaction(function () use ($reglages, $motDePasse, $oublier, $auteur): void {
            $this->parametres->ecrire(self::PARAMETRE, $reglages->enTableau(), $auteur);
            if ($oublier) {
                $this->parametres->ecrire(self::SECRET, null, $auteur);
            } elseif ('' !== $motDePasse) {
                $this->parametres->ecrire(self::SECRET, $this->chiffreur->chiffrer($motDePasse, self::USAGE), $auteur);
            }
        });

        return [];
    }
}
