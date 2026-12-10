<?php

declare(strict_types=1);

namespace Blobora\Core\Service;

use Blobora\Core\Domain\Securite\JetonUnique;
use Blobora\Core\Domain\Securite\NatureJeton;
use Blobora\Core\Domain\Securite\Utilisateur;
use Blobora\Core\Infrastructure\Persistence\Connexion;
use Blobora\Core\Infrastructure\Persistence\JetonReinitialisationDepot;
use Blobora\Core\Infrastructure\Persistence\JournalWriter;
use Blobora\Core\Infrastructure\Persistence\SessionDepot;
use Blobora\Core\Infrastructure\Persistence\TentativeDepot;
use Blobora\Core\Infrastructure\Persistence\UtilisateurDepot;
use Blobora\Core\Kernel\Config;
use Blobora\Core\Kernel\GardeEnvironnement;
use Blobora\Core\Service\Identite\FinAcces;
use Psr\Log\LoggerInterface;

/**
 * « Mot de passe oublié » (CORE-43, docs/specifications/mot-de-passe-oublie.md, ADR 0044).
 *
 * - Demande : même réponse et même suite d'opérations visibles que le compte existe ou non ;
 *   le courriel part après la réponse, par la boîte d'envoi.
 * - Limites : 3 liens par compte et par heure, 10 demandes par adresse IP et par heure,
 *   comptées à part des tentatives de connexion.
 * - Lien : jeton de 256 bits dont seule l'empreinte est conservée, valable 1 heure, usage
 *   unique réclamé atomiquement dans la transaction qui change le mot de passe.
 * - Le jeton n'est jamais écrit dans le journal ni dans les logs techniques.
 */
final class ReinitialisationMotDePasse
{
    public const LIENS_PAR_COMPTE_ET_PAR_HEURE = 3;

    public const DEMANDES_PAR_IP_ET_PAR_HEURE = 10;

    public const CHEMIN_LIEN = '/mot-de-passe/nouveau/';

    /** Raisons pour lesquelles la fonction est indisponible (Maintenance, mot-de-passe-oublie.md §3.1). */
    public const INDISPONIBLE_COURRIELS = 'courriels';

    public const INDISPONIBLE_ADRESSE = 'adresse';

    public const INDISPONIBLE_HTTPS = 'https';

    public function __construct(
        private readonly Courriels $courriels,
        private readonly Config $config,
        private readonly GardeEnvironnement $garde,
        private readonly UtilisateurDepot $utilisateurs,
        private readonly JetonReinitialisationDepot $jetons,
        private readonly TentativeDepot $tentatives,
        private readonly SessionDepot $sessions,
        private readonly Connexion $connexion,
        private readonly JournalWriter $journal,
        private readonly AlertesMotDePasse $alertes,
        private readonly FinAcces $finAcces,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function disponible(): bool
    {
        return null === $this->raisonIndisponible();
    }

    /**
     * Pourquoi le lien « Mot de passe oublié ? » est masqué ; null s'il est proposé.
     *
     * L'adresse du portail (`app.url`) est exigée partout : le lien n'est jamais construit à partir
     * de l'en-tête Host de la requête, qu'un tiers peut choisir. En production, elle doit être en
     * HTTPS : sinon le lien circulerait en clair.
     *
     * @return self::INDISPONIBLE_*|null
     */
    public function raisonIndisponible(): ?string
    {
        if (!$this->courriels->actif()) {
            return self::INDISPONIBLE_COURRIELS;
        }
        $schema = parse_url($this->adressePortail(), PHP_URL_SCHEME);
        if (!\in_array($schema, ['http', 'https'], true)) {
            return self::INDISPONIBLE_ADRESSE;
        }
        if ('https' !== $schema && $this->garde->environnement()->estProduction()) {
            return self::INDISPONIBLE_HTTPS;
        }

        return null;
    }

    /**
     * Demande d'un lien. Ne renvoie rien : la page affiche toujours la même réponse.
     *
     * @param string $saisie identifiant ou adresse de courriel
     */
    public function demander(string $saisie, string $ip): void
    {
        if (!$this->disponible()) {
            return;
        }
        $saisie = mb_substr(trim($saisie), 0, 255);
        if ($this->tentatives->demandesLienRecentesIp($ip, 60) >= self::DEMANDES_PAR_IP_ET_PAR_HEURE) {
            $this->logger->notice('Demande de lien « Mot de passe oublié » ignorée : trop de demandes depuis cette adresse IP.');

            return;
        }
        $this->tentatives->enregistrerDemandeLien($ip);
        $utilisateur = '' === $saisie ? null : $this->utilisateurs->parIdentifiantOuEmail($saisie);
        // Aucune trace d'une saisie sans compte correspondant (mot-de-passe-oublie.md §9).
        if (null === $utilisateur || !$utilisateur->peutRecevoirUnLien()) {
            return;
        }
        if ($this->jetons->nombreRecents($utilisateur->id, NatureJeton::Reinitialisation, 60) >= self::LIENS_PAR_COMPTE_ET_PAR_HEURE) {
            $this->logger->notice('Demande de lien « Mot de passe oublié » ignorée pour le compte #{id} : trop de liens dans l\'heure.', ['id' => $utilisateur->id]);

            return;
        }
        $jeton = JetonUnique::generer();
        $this->connexion->transaction(function () use ($utilisateur, $jeton, $ip): void {
            $this->jetons->creer($utilisateur->id, NatureJeton::Reinitialisation, $jeton->empreinte(), $ip);
            $this->journal->ecrire(null, GestionComptes::TYPE, 'lien_mot_de_passe_envoye', ['entite_id' => $utilisateur->id]);
            $this->alertes->programmerLien($utilisateur, $this->adresseDuLien($jeton));
        });
        $this->logger->info('Lien « Mot de passe oublié » programmé pour le compte #{id}.', ['id' => $utilisateur->id]);
    }

    /** Adresse complète d'un lien à usage unique, construite depuis `app.url` (jamais depuis l'en-tête Host). */
    public function adresseDuLien(JetonUnique $jeton): string
    {
        return $this->adressePortail().self::CHEMIN_LIEN.$jeton->valeur;
    }

    /**
     * Compte et nature d'un lien encore valable (réinitialisation ou invitation, CORE-44),
     * sans le consommer ; null pour tout lien inutilisable.
     *
     * @return array{0: Utilisateur, 1: NatureJeton}|null
     */
    public function lienValable(string $jeton): ?array
    {
        $empreinte = JetonUnique::empreinteSiValide($jeton);
        $trouve = null === $empreinte ? null : $this->jetons->valide($empreinte);
        if (null === $trouve) {
            return null;
        }
        $utilisateur = $this->utilisateurs->parId($trouve['utilisateur_id']);

        return null !== $utilisateur && $utilisateur->actif && !$utilisateur->estAnonymise() ? [$utilisateur, $trouve['nature']] : null;
    }

    /**
     * Nouveau mot de passe choisi par le lien (mot-de-passe-oublie.md §3.5), dans une seule
     * transaction : jeton consommé, autres jetons annulés, mot de passe changé, toutes les
     * sessions fermées, journal, alerte, puis nouvelle session pour cet appareil. La fin
     * d'accès aux applications connectées suit la transaction.
     *
     * Une invitation (CORE-44, §5) suit le même chemin, mais le journal note
     * `invitation_acceptee` et aucune alerte ne part : c'est le premier mot de passe.
     */
    public function reinitialiser(string $jeton, string $nouveau, string $confirmation, ?string $agent): ResultatReinitialisation
    {
        $empreinte = JetonUnique::empreinteSiValide($jeton);
        if (null === $empreinte || !$this->disponible()) {
            return ResultatReinitialisation::lienInvalide();
        }
        $erreurs = Authentification::validerNouveau($nouveau, $confirmation);
        if ([] !== $erreurs) {
            return ResultatReinitialisation::saisieRefusee($erreurs);
        }
        $empreinteMotDePasse = password_hash($nouveau, PASSWORD_DEFAULT);
        try {
            /** @var array{0: Utilisateur, 1: string, 2: \Blobora\Core\Domain\Securite\Session, 3: NatureJeton} $ouvert */
            $ouvert = $this->connexion->transaction(function () use ($empreinte, $empreinteMotDePasse, $agent): array {
                $reclame = $this->jetons->reclamer($empreinte);
                $utilisateur = null === $reclame ? null : $this->utilisateurs->parId($reclame['utilisateur_id']);
                if (null === $reclame || null === $utilisateur || !$utilisateur->actif || $utilisateur->estAnonymise()) {
                    throw new OperationRefusee('core.mot_de_passe_oublie.lien_invalide');
                }
                $invitation = NatureJeton::Invitation === $reclame['nature'];
                $this->jetons->annulerPourUtilisateur($utilisateur->id);
                $this->utilisateurs->definirMotDePasse($utilisateur->id, $empreinteMotDePasse, false);
                $this->sessions->revoquerPourUtilisateur($utilisateur->id);
                $this->journal->ecrire($utilisateur, GestionComptes::TYPE, $invitation ? 'invitation_acceptee' : 'mot_de_passe_reinitialise', ['entite_id' => $utilisateur->id]);
                if (!$invitation) {
                    $this->alertes->programmerAlerte($utilisateur, AlertesMotDePasse::PAR_LIEN);
                }
                // Connexion directe sur cet appareil, comme une connexion réussie : session neuve.
                $this->utilisateurs->noterConnexion($utilisateur->id);
                [$jetonSession, $session] = $this->sessions->creer($utilisateur->id, $agent);
                $this->journal->ecrire($utilisateur, GestionComptes::TYPE, 'connexion', ['entite_id' => $utilisateur->id]);

                return [$utilisateur, $jetonSession, $session, $reclame['nature']];
            });
        } catch (OperationRefusee) {
            return ResultatReinitialisation::lienInvalide();
        }
        [$utilisateur, $jetonSession, $session, $nature] = $ouvert;
        $this->logger->info(NatureJeton::Invitation === $nature ? 'Invitation acceptée par {identifiant}.' : 'Mot de passe réinitialisé par le lien pour {identifiant}.', ['identifiant' => $utilisateur->identifiant]);
        $this->finAcces->couper($utilisateur->id);

        return ResultatReinitialisation::reussie($this->utilisateurs->parId($utilisateur->id) ?? $utilisateur, $session, $jetonSession, $nature);
    }

    private function adressePortail(): string
    {
        return rtrim($this->config->chaine('app.url'), '/');
    }
}
