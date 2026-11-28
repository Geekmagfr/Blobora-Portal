<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Messagerie\Service;

use PortailAsso\Core\Domain\Identite\ReglesApplication;
use PortailAsso\Core\Domain\Securite\Utilisateur;
use PortailAsso\Core\Infrastructure\Http\ClientHttpInterface;
use PortailAsso\Core\Infrastructure\Persistence\Connexion;
use PortailAsso\Core\Infrastructure\Persistence\JournalWriter;
use PortailAsso\Core\Infrastructure\Persistence\ParametreDepot;
use PortailAsso\Core\Infrastructure\Securite\Chiffreur;
use PortailAsso\Core\Kernel\Module\ModuleRegistry;
use PortailAsso\Core\Service\Identite\Emetteur;
use PortailAsso\Modules\Messagerie\Infrastructure\DiffusionDepot;
use PortailAsso\Modules\Messagerie\Talk\CadreNextcloud;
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

    /** Talk affiché dans le portail (« integre », par défaut) ou dans l'onglet de Nextcloud (« onglet »), ADR 0028. */
    public const AFFICHAGE = 'messagerie.affichage';

    /** Numéro du fournisseur `user_oidc` dans Nextcloud : connexion par le portail sans passer par la page de Nextcloud. */
    public const FOURNISSEUR = 'messagerie.fournisseur_oidc';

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
        private readonly ClientHttpInterface $http,
    ) {
    }

    public function affichage(): string
    {
        return CadreNextcloud::AFFICHAGE_ONGLET === $this->parametres->lire(self::AFFICHAGE) ? CadreNextcloud::AFFICHAGE_ONGLET : CadreNextcloud::AFFICHAGE_INTEGRE;
    }

    public function fournisseur(): ?int
    {
        $numero = $this->parametres->lire(self::FOURNISSEUR);

        return \is_int($numero) && $numero > 0 ? $numero : null;
    }

    /**
     * @param array<string, mixed> $saisie affichage, fournisseur
     *
     * @return array<string, string> erreurs
     */
    public function enregistrerAffichage(array $saisie, Utilisateur $auteur): array
    {
        $affichage = \is_string($saisie['affichage'] ?? null) ? $saisie['affichage'] : '';
        $fournisseur = \is_string($saisie['fournisseur'] ?? null) ? trim($saisie['fournisseur']) : '';
        $erreurs = [];
        if (!\in_array($affichage, [CadreNextcloud::AFFICHAGE_INTEGRE, CadreNextcloud::AFFICHAGE_ONGLET], true)) {
            $erreurs['affichage'] = 'messagerie.erreurs.affichage';
        }
        if ('' !== $fournisseur && 1 !== preg_match('/^[1-9]\d{0,8}$/', $fournisseur)) {
            $erreurs['fournisseur'] = 'messagerie.erreurs.fournisseur';
        }
        if ([] !== $erreurs) {
            return $erreurs;
        }
        $this->parametres->ecrire(self::AFFICHAGE, $affichage, $auteur);
        $this->parametres->ecrire(self::FOURNISSEUR, '' === $fournisseur ? null : (int) $fournisseur, $auteur);

        return [];
    }

    /**
     * Nextcloud accepte-t-il d'être affiché dans le portail ? Lit les en-têtes
     * de sa page de connexion (aucune session nécessaire).
     *
     * @return array{joignable: bool, autorise: bool, frame_ancestors: ?string, x_frame_options: ?string, portail: string, nextcloud: string}
     */
    public function verifierAffichage(string $portail): array
    {
        $nextcloud = (string) CadreNextcloud::origine($this->adresse());
        $portail = (string) CadreNextcloud::origine($portail);
        $reponse = $this->http->lireEntetes(rtrim($this->adresse(), '/').'/index.php/login');
        $lecture = CadreNextcloud::encadrable($reponse['entetes'], $portail);

        return ['joignable' => $reponse['statut'] > 0, 'autorise' => $reponse['statut'] > 0 && $lecture['autorise'],
            'frame_ancestors' => $lecture['frame_ancestors'], 'x_frame_options' => $lecture['x_frame_options'], 'portail' => $portail, 'nextcloud' => $nextcloud];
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
