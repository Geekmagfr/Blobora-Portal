<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Messagerie\Http;

use PortailAsso\Core\Domain\Identite\ReglesApplication;
use PortailAsso\Core\Http\Controller\ControleurAbstrait;
use PortailAsso\Core\Infrastructure\Identite\ApplicationDepot;
use PortailAsso\Core\Kernel\Http\Request;
use PortailAsso\Core\Kernel\Http\Response;
use PortailAsso\Core\Kernel\Http\SecurityHeadersMiddleware;
use PortailAsso\Core\Kernel\Module\ModuleRegistry;
use PortailAsso\Core\Kernel\Traducteur;
use PortailAsso\Core\Kernel\Vues;
use PortailAsso\Core\Service\EvenementsDiffuses;
use PortailAsso\Core\Service\Identite\Emetteur;
use PortailAsso\Core\Service\Identite\GestionGroupes;
use PortailAsso\Core\Service\Identite\GroupesTransmis;
use PortailAsso\Modules\Messagerie\Infrastructure\DiffusionDepot;
use PortailAsso\Modules\Messagerie\Service\ReglagesMessagerie;
use PortailAsso\Modules\Messagerie\Talk\CadreNextcloud;
use PortailAsso\Modules\Messagerie\Talk\ClientTalk;
use PortailAsso\Modules\Messagerie\Talk\ConversationTalk;
use PortailAsso\Modules\Messagerie\Talk\DestinationTalk;

/**
 * Lien « Messagerie » du menu, et Paramètres → Messagerie qui réunit toutes les
 * options (modules/messagerie/SPECIFICATION.md §3.1, décision du 21/11/2026).
 */
final class MessagerieController extends ControleurAbstrait
{
    public function __construct(
        private readonly Vues $vues,
        private readonly ReglagesMessagerie $reglages,
        private readonly DiffusionDepot $diffusions,
        private readonly EvenementsDiffuses $evenements,
        private readonly ModuleRegistry $modules,
        private readonly ApplicationDepot $applications,
        private readonly GroupesTransmis $groupes,
        private readonly GestionGroupes $gestionGroupes,
        private readonly ClientTalk $talk,
        private readonly Emetteur $emetteur,
        private readonly Traducteur $traducteur,
    ) {
    }

    /** Lien du menu : ouvre Talk dans Nextcloud, ou explique que la messagerie n'est pas encore réglée. */
    public function ouvrir(Request $requete): Response
    {
        $adresse = $this->reglages->adresse();
        if ('' === $adresse) {
            return $this->vues->reponse('@messagerie/non_configuree.html.twig', [], $requete);
        }
        $talk = CadreNextcloud::adresse($adresse, $this->reglages->fournisseur());
        $origine = CadreNextcloud::origine($adresse);
        if (CadreNextcloud::AFFICHAGE_ONGLET === $this->reglages->affichage() || null === $origine) {
            return Response::redirection($talk);
        }

        // Talk dans le portail (ADR 0028) : la barre du portail reste visible ; seule l'origine de Nextcloud est admise dans le cadre.
        return $this->vues->reponse('@messagerie/integree.html.twig', ['talk' => $talk, 'talk_direct' => CadreNextcloud::adresse($adresse, null), 'pleine_page' => true], $requete)
            ->avecEntete(SecurityHeadersMiddleware::CADRE, $origine);
    }

    public function reglages(Request $requete): Response
    {
        return $this->page($requete, [], 200);
    }

    public function affichage(Request $requete): Response
    {
        $saisie = ['affichage' => self::texte($requete, 'affichage'), 'fournisseur' => self::texte($requete, 'fournisseur')];
        $erreurs = $this->reglages->enregistrerAffichage($saisie, $this->utilisateur($requete));

        return [] === $erreurs ? $this->rediriger($requete, '/admin/messagerie#affichage', 'messagerie.messages.enregistre') : $this->page($requete, $erreurs, 422, $saisie);
    }

    /** Lit les en-têtes de Nextcloud et dit si le portail peut l'afficher, avec les lignes à ajouter sinon. */
    public function verifierAffichage(Request $requete): Response
    {
        if ('' === $this->reglages->adresse()) {
            return $this->rediriger($requete, '/admin/messagerie#affichage', 'messagerie.erreurs.non_configuree', 'erreur');
        }

        return $this->page($requete, [], 200, [], null, $this->reglages->verifierAffichage($this->emetteur->adresse($requete)));
    }

    public function nextcloud(Request $requete): Response
    {
        $erreurs = $this->reglages->enregistrerNextcloud(self::texte($requete, 'adresse'), self::texte($requete, 'robot_nom'), $this->utilisateur($requete));

        return [] === $erreurs ? $this->rediriger($requete, '/admin/messagerie', 'messagerie.messages.enregistre') : $this->page($requete, $erreurs, 422, ['adresse' => self::texte($requete, 'adresse'), 'robot_nom' => self::texte($requete, 'robot_nom')]);
    }

    public function prefixe(Request $requete): Response
    {
        $erreurs = $this->gestionGroupes->enregistrerPrefixe(self::texte($requete, 'prefixe'), $this->utilisateur($requete));

        return [] === $erreurs ? $this->rediriger($requete, '/admin/messagerie#groupes', 'core.groupes.prefixe_enregistre') : $this->page($requete, $erreurs, 422, ['prefixe' => self::texte($requete, 'prefixe')]);
    }

    public function secret(Request $requete): Response
    {
        if ('1' !== $requete->post('confirmer')) {
            return $this->rediriger($requete, '/admin/messagerie#robot', 'messagerie.erreurs.confirmer', 'erreur');
        }
        $secret = $this->reglages->genererSecret($this->utilisateur($requete));

        return $this->page($requete, [], 200, [], $secret)->avecEntete('Cache-Control', 'no-store');
    }

    public function diffusions(Request $requete): Response
    {
        $saisie = $requete->post('diffusions');
        $erreurs = $this->reglages->enregistrerDiffusions(\is_array($saisie) ? $saisie : [], $this->utilisateur($requete));

        return [] === $erreurs ? $this->rediriger($requete, '/admin/messagerie#diffusions', 'messagerie.messages.enregistre') : $this->page($requete, ['diffusions' => $erreurs], 422);
    }

    /** Message d'essai, envoyé tout de suite, résultat affiché (sans passer par la boîte d'envoi). */
    public function tester(Request $requete): Response
    {
        $jeton = ConversationTalk::jeton(self::texte($requete, 'conversation'));
        $secret = $this->reglages->secret();
        if (null === $jeton) {
            return $this->rediriger($requete, '/admin/messagerie#essai', 'messagerie.erreurs.conversation', 'erreur');
        }
        if ('' === $this->reglages->adresse() || null === $secret) {
            return $this->rediriger($requete, '/admin/messagerie#essai', 'messagerie.erreurs.non_configuree', 'erreur');
        }
        $statut = $this->talk->publier($this->reglages->adresse(), $secret, $jeton, $this->traducteur->t('messagerie.essai.message'), 'portail-essai-'.bin2hex(random_bytes(8)));
        $raison = DestinationTalk::raison($statut);

        return null === $raison
            ? $this->rediriger($requete, '/admin/messagerie#essai', 'messagerie.essai.reussi')
            : $this->rediriger($requete, '/admin/messagerie#essai', 'messagerie.essai.echec', 'erreur', ['raison' => $raison]);
    }

    public function renvoyer(Request $requete, string $id): Response
    {
        $this->evenements->renvoyer((int) $id);

        return $this->rediriger($requete, '/admin/messagerie#envois', 'messagerie.messages.renvoye');
    }

    /**
     * @param array<string, mixed> $erreurs
     * @param array<string, string> $saisie
     * @param ?array<string, mixed> $verification résultat de verifierAffichage()
     */
    private function page(Request $requete, array $erreurs, int $statut, array $saisie = [], ?string $secret = null, ?array $verification = null): Response
    {
        $adresse = $this->reglages->adresse();
        $origine = '' !== $adresse ? ReglesApplication::origineDe($adresse) : null;
        $application = null;
        foreach ($this->applications->toutes() as $candidate) {
            if (null !== $origine && \in_array($origine, $candidate->origines(), true)) {
                $application = $candidate;
                break;
            }
        }
        $diffusions = $this->diffusions->toutes();
        $evenements = [];
        foreach ($this->modules->evenementsDiffusables() as $code => $declaration) {
            $evenements[] = ['code' => $code, 'libelle' => $declaration['libelle'], 'conversation' => $diffusions[$code]['conversation'] ?? '', 'actif' => $diffusions[$code]['actif'] ?? false];
        }

        return $this->vues->reponse('@messagerie/reglages.html.twig', [
            'adresse' => $saisie['adresse'] ?? $adresse,
            'robot_nom' => $saisie['robot_nom'] ?? $this->reglages->nomRobot(),
            'secret_defini' => $this->reglages->secretDefini(),
            'secret' => $secret,
            'portail' => $this->emetteur->adresse($requete),
            'application' => $application,
            'prefixe' => $saisie['prefixe'] ?? $this->groupes->prefixe(),
            'prefixe_actuel' => $this->groupes->prefixe(),
            'groupe_exemple' => $this->groupes->prefixe().$this->groupes->nomDuRole(\PortailAsso\Core\Domain\Securite\Role::Benevole),
            'evenements' => $evenements,
            'envois' => $this->evenements->recents(DestinationTalk::ID),
            'erreurs' => $erreurs,
            'affichage' => $saisie['affichage'] ?? $this->reglages->affichage(),
            'fournisseur' => $saisie['fournisseur'] ?? (string) $this->reglages->fournisseur(),
            'verification' => $verification,
            'lignes_apache' => CadreNextcloud::lignesApache((string) CadreNextcloud::origine($this->emetteur->adresse($requete))),
        ], $requete, $statut);
    }

    private static function texte(Request $requete, string $champ): string
    {
        $valeur = $requete->post($champ);

        return \is_string($valeur) ? $valeur : '';
    }
}
