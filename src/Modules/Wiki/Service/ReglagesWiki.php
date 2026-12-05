<?php

declare(strict_types=1);

namespace Blobora\Modules\Wiki\Service;

use Blobora\Core\Domain\Identite\ReglesApplication;
use Blobora\Core\Domain\Securite\Utilisateur;
use Blobora\Core\Infrastructure\Persistence\Connexion;
use Blobora\Core\Infrastructure\Persistence\ParametreDepot;
use Blobora\Core\Infrastructure\Securite\Chiffreur;
use Blobora\Core\Service\Identite\Emetteur;
use Blobora\Modules\Wiki\BookStack\CadreBookStack;
use Blobora\Modules\Wiki\BookStack\ClientBookStack;
use Blobora\Modules\Wiki\BookStack\ResultatEssai;

/**
 * Administration › Wiki (modules/wiki/SPECIFICATION.md §3.2) : adresse de
 * BookStack, jeton d'API (secret chiffré, jamais réaffiché ni journalisé) et
 * mode d'affichage. Chaque changement est journalisé par le dépôt des paramètres.
 */
final class ReglagesWiki
{
    public const ADRESSE = 'wiki.adresse';

    public const JETON_ID = 'wiki.jeton_id';

    /** Finit par « _secret » : jamais recopié dans le journal (ParametreDepot::masquee). */
    public const JETON_SECRET = 'wiki.jeton_secret';

    /** BookStack affiché dans le portail (« integre », par défaut) ou à la place de la page (« onglet »). */
    public const AFFICHAGE = 'wiki.affichage';

    public const USAGE_SECRET = 'wiki.jeton';

    /** Identifiant de jeton BookStack : 32 caractères alphanumériques ; on tolère 16 à 64. */
    private const MOTIF_JETON = '/^[A-Za-z0-9]{16,64}$/';

    public function __construct(
        private readonly ParametreDepot $parametres,
        private readonly Chiffreur $chiffreur,
        private readonly Emetteur $emetteur,
        private readonly Connexion $connexion,
        private readonly ClientBookStack $client,
    ) {
    }

    public function adresse(): string
    {
        $adresse = $this->parametres->lire(self::ADRESSE, '');

        return \is_string($adresse) ? $adresse : '';
    }

    public function configure(): bool
    {
        return '' !== $this->adresse();
    }

    public function jetonId(): string
    {
        $id = $this->parametres->lire(self::JETON_ID, '');

        return \is_string($id) ? $id : '';
    }

    public function secretDefini(): bool
    {
        return '' !== (string) $this->parametres->lire(self::JETON_SECRET, '');
    }

    public function affichage(): string
    {
        return CadreBookStack::AFFICHAGE_ONGLET === $this->parametres->lire(self::AFFICHAGE) ? CadreBookStack::AFFICHAGE_ONGLET : CadreBookStack::AFFICHAGE_INTEGRE;
    }

    /**
     * Un secret laissé vide garde le secret enregistré ; « effacer » retire le jeton.
     *
     * @param array{adresse?: string, jeton_id?: string, jeton_secret?: string, effacer_jeton?: bool, affichage?: string} $saisie
     *
     * @return array<string, string> erreurs, par champ
     */
    public function enregistrer(array $saisie, Utilisateur $auteur): array
    {
        $adresse = rtrim(trim($saisie['adresse'] ?? ''), '/');
        $jetonId = trim($saisie['jeton_id'] ?? '');
        $secret = trim($saisie['jeton_secret'] ?? '');
        $effacer = $saisie['effacer_jeton'] ?? false;
        $affichage = $saisie['affichage'] ?? CadreBookStack::AFFICHAGE_INTEGRE;

        $erreurs = [];
        if ('' !== $adresse && (!ReglesApplication::adresseValide($adresse, $this->emetteur->httpAutorise()) || null !== parse_url($adresse, PHP_URL_QUERY))) {
            $erreurs['adresse'] = 'wiki.erreurs.adresse';
        }
        if (!$effacer) {
            if ('' !== $jetonId && 1 !== preg_match(self::MOTIF_JETON, $jetonId)) {
                $erreurs['jeton_id'] = 'wiki.erreurs.jeton_id';
            }
            if ('' !== $secret && 1 !== preg_match(self::MOTIF_JETON, $secret)) {
                $erreurs['jeton_secret'] = 'wiki.erreurs.jeton_secret';
            }
            if ('' !== $secret && '' === $jetonId) {
                $erreurs['jeton_id'] = 'wiki.erreurs.jeton_incomplet';
            }
            if ('' !== $jetonId && '' === $secret && !$this->secretDefini()) {
                $erreurs['jeton_secret'] = 'wiki.erreurs.jeton_incomplet';
            }
        }
        if (!\in_array($affichage, [CadreBookStack::AFFICHAGE_INTEGRE, CadreBookStack::AFFICHAGE_ONGLET], true)) {
            $erreurs['affichage'] = 'wiki.erreurs.affichage';
        }
        if ([] !== $erreurs) {
            return $erreurs;
        }

        $this->connexion->transaction(function () use ($adresse, $jetonId, $secret, $effacer, $affichage, $auteur): void {
            $this->parametres->ecrire(self::ADRESSE, $adresse, $auteur);
            $this->parametres->ecrire(self::AFFICHAGE, $affichage, $auteur);
            if ($effacer) {
                $this->parametres->ecrire(self::JETON_ID, '', $auteur);
                $this->parametres->ecrire(self::JETON_SECRET, '', $auteur);

                return;
            }
            $this->parametres->ecrire(self::JETON_ID, $jetonId, $auteur);
            if ('' !== $secret) {
                $this->parametres->ecrire(self::JETON_SECRET, $this->chiffreur->chiffrer($secret, self::USAGE_SECRET), $auteur);
            }
        });

        return [];
    }

    /** Essai de connexion à l'API de BookStack avec les réglages enregistrés ; null si rien n'est réglé. */
    public function essayer(): ?ResultatEssai
    {
        $secret = $this->secret();
        if (!$this->configure() || '' === $this->jetonId() || null === $secret) {
            return null;
        }

        return $this->client->essayer($this->adresse(), $this->jetonId(), $secret);
    }

    private function secret(): ?string
    {
        $chiffre = $this->parametres->lire(self::JETON_SECRET, '');

        return \is_string($chiffre) && '' !== $chiffre ? $this->chiffreur->dechiffrer($chiffre, self::USAGE_SECRET) : null;
    }
}
