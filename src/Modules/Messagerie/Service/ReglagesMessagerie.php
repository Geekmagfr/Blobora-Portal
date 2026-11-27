<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Messagerie\Service;

use PortailAsso\Core\Domain\Identite\ReglesApplication;
use PortailAsso\Core\Domain\Securite\Utilisateur;
use PortailAsso\Core\Infrastructure\Persistence\Connexion;
use PortailAsso\Core\Infrastructure\Persistence\JournalWriter;
use PortailAsso\Core\Infrastructure\Persistence\ParametreDepot;
use PortailAsso\Core\Infrastructure\Securite\Chiffreur;
use PortailAsso\Core\Kernel\Module\ModuleRegistry;
use PortailAsso\Core\Service\Identite\Emetteur;
use PortailAsso\Modules\Messagerie\Infrastructure\DiffusionDepot;
use PortailAsso\Modules\Messagerie\Talk\ConversationTalk;

/**
 * Paramètres → Messagerie (modules/messagerie/SPECIFICATION.md §3.1) :
 * adresse de Nextcloud, robot Talk (secret chiffré, montré une seule fois),
 * diffusions des événements. Tout est journalisé, jamais le secret.
 */
final class ReglagesMessagerie
{
    public const ADRESSE = 'messagerie.adresse';

    public const ROBOT_NOM = 'messagerie.robot_nom';

    public const ROBOT_SECRET = 'messagerie.robot_secret';

    public const USAGE_SECRET = 'messagerie.robot';

    public const TYPE = 'messagerie.reglages';

    public function __construct(
        private readonly ParametreDepot $parametres,
        private readonly DiffusionDepot $diffusions,
        private readonly Chiffreur $chiffreur,
        private readonly Emetteur $emetteur,
        private readonly ModuleRegistry $modules,
        private readonly Connexion $connexion,
        private readonly JournalWriter $journal,
    ) {
    }

    public function adresse(): string
    {
        $adresse = $this->parametres->lire(self::ADRESSE, '');

        return \is_string($adresse) ? $adresse : '';
    }

    public function nomRobot(): string
    {
        $nom = $this->parametres->lire(self::ROBOT_NOM, '');

        return \is_string($nom) && '' !== $nom ? $nom : 'Portail';
    }

    public function secretDefini(): bool
    {
        return '' !== (string) $this->parametres->lire(self::ROBOT_SECRET, '');
    }

    public function secret(): ?string
    {
        $chiffre = $this->parametres->lire(self::ROBOT_SECRET, '');

        return \is_string($chiffre) && '' !== $chiffre ? $this->chiffreur->dechiffrer($chiffre, self::USAGE_SECRET) : null;
    }

    /** @return array<string, string> erreurs */
    public function enregistrerNextcloud(string $adresse, string $nomRobot, Utilisateur $auteur): array
    {
        $adresse = rtrim(trim($adresse), '/');
        $nomRobot = trim(preg_replace('/\s+/u', ' ', $nomRobot) ?? '');
        $erreurs = [];
        if ('' !== $adresse && (!ReglesApplication::adresseValide($adresse, $this->emetteur->httpAutorise()) || null !== parse_url($adresse, PHP_URL_QUERY))) {
            $erreurs['adresse'] = 'messagerie.erreurs.adresse';
        }
        if ('' === $nomRobot || mb_strlen($nomRobot) > 64) {
            $erreurs['robot_nom'] = 'messagerie.erreurs.robot_nom';
        }
        if ([] !== $erreurs) {
            return $erreurs;
        }
        $this->parametres->ecrire(self::ADRESSE, $adresse, $auteur);
        $this->parametres->ecrire(self::ROBOT_NOM, $nomRobot, $auteur);

        return [];
    }

    /** Nouveau secret du robot (64 caractères, Talk en exige au moins 40), montré une seule fois. */
    public function genererSecret(Utilisateur $auteur): string
    {
        $secret = bin2hex(random_bytes(32));
        $this->parametres->ecrire(self::ROBOT_SECRET, $this->chiffreur->chiffrer($secret, self::USAGE_SECRET), $auteur);

        return $secret;
    }

    /**
     * @param array<string, mixed> $saisie par événement : ['actif' => '1', 'conversation' => jeton ou adresse]
     *
     * @return array<string, string> erreurs, par événement
     */
    public function enregistrerDiffusions(array $saisie, Utilisateur $auteur): array
    {
        $erreurs = [];
        $retenues = [];
        foreach (array_keys($this->modules->evenementsDiffusables()) as $evenement) {
            $ligne = \is_array($saisie[$evenement] ?? null) ? $saisie[$evenement] : [];
            $actif = '1' === ($ligne['actif'] ?? null);
            $texte = \is_string($ligne['conversation'] ?? null) ? trim($ligne['conversation']) : '';
            $jeton = '' === $texte ? null : ConversationTalk::jeton($texte);
            if (('' !== $texte && null === $jeton) || ($actif && null === $jeton)) {
                $erreurs[$evenement] = 'messagerie.erreurs.conversation';
                continue;
            }
            $retenues[$evenement] = [$jeton, $actif];
        }
        if ([] !== $erreurs) {
            return $erreurs;
        }
        $avant = $this->diffusions->toutes();
        $this->connexion->transaction(function () use ($retenues, $avant, $auteur): void {
            foreach ($retenues as $evenement => [$jeton, $actif]) {
                $ancien = $avant[$evenement] ?? null;
                if (null === $jeton) {
                    if (null !== $ancien) {
                        $this->diffusions->supprimer($evenement);
                        $this->journal->ecrire($auteur, self::TYPE, 'diffusion_supprimee', ['entite_code' => $evenement]);
                    }
                    continue;
                }
                if (null === $ancien || $ancien['conversation'] !== $jeton || $ancien['actif'] !== $actif) {
                    $this->diffusions->enregistrer($evenement, $jeton, $actif);
                    $this->journal->ecrire($auteur, self::TYPE, 'diffusion', ['entite_code' => $evenement, 'ancienne' => $ancien['conversation'] ?? null, 'nouvelle' => $jeton, 'contexte' => ['actif' => $actif]]);
                }
            }
        });

        return [];
    }
}
