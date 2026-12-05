<?php

declare(strict_types=1);

namespace Blobora\Modules\Catalogue_blobora\Http;

use Blobora\Core\Http\Controller\ControleurAbstrait;
use Blobora\Core\Infrastructure\Catalogue\SignatureCatalogue;
use Blobora\Core\Infrastructure\Persistence\Connexion;
use Blobora\Core\Infrastructure\Persistence\JournalWriter;
use Blobora\Core\Kernel\Http\HttpException;
use Blobora\Core\Kernel\Http\Request;
use Blobora\Core\Kernel\Http\Response;
use Blobora\Core\Kernel\Vues;
use Blobora\Core\Service\Reauthentification;
use Blobora\Modules\Catalogue_blobora\Domain\CleSsh;
use Blobora\Modules\Catalogue_blobora\Domain\ElementSecret;
use Blobora\Modules\Catalogue_blobora\Domain\EtatCatalogue;
use Blobora\Modules\Catalogue_blobora\Infrastructure\CoffreCles;
use Blobora\Modules\Catalogue_blobora\Infrastructure\OperationDepot;
use Blobora\Modules\Catalogue_blobora\Infrastructure\TransportSftpInterface;
use Blobora\Modules\Catalogue_blobora\Service\EchecPublication;
use Blobora\Modules\Catalogue_blobora\Service\LectureCatalogue;
use Blobora\Modules\Catalogue_blobora\Service\PublicationCatalogue;
use Blobora\Modules\Catalogue_blobora\Service\ReglagesCatalogue;
use Blobora\Modules\Catalogue_blobora\Service\Secrets;

/**
 * Écrans de la Gestion du catalogue (catalogue-blobora.md §4) : tableau de bord, publication d'une
 * version, renouvellement, opérations, Paramètres (clés et accès). Les secrets saisis ne servent que
 * pendant la requête ; aucune page ne les réaffiche.
 */
final class CatalogueController extends ControleurAbstrait
{
    public function __construct(
        private readonly Vues $vues,
        private readonly LectureCatalogue $lecture,
        private readonly PublicationCatalogue $publication,
        private readonly OperationDepot $operations,
        private readonly ReglagesCatalogue $reglages,
        private readonly CoffreCles $coffre,
        private readonly Reauthentification $reauthentification,
        private readonly Connexion $connexion,
        private readonly JournalWriter $journal,
        private readonly TransportSftpInterface $sftp,
    ) {
    }

    // ------------------------------------------------------------------ Tableau de bord

    public function tableau(Request $requete): Response
    {
        $maintenant = self::maintenant();
        $lecture = $this->lecture->derniereLecture();
        $adresses = [];
        foreach (null === $lecture ? [] : $lecture['adresses'] as $a) {
            $etat = new EtatCatalogue((string) ($a['adresse'] ?? ''), (string) ($a['lecture'] ?? 'injoignable'), $a['sequence'] ?? null,
                isset($a['publie_le']) ? new \DateTimeImmutable((string) $a['publie_le']) : null, isset($a['expire_le']) ? new \DateTimeImmutable((string) $a['expire_le']) : null);
            $adresses[] = $a + ['niveau' => $etat->niveau($maintenant), 'jours' => $etat->joursRestants($maintenant)];
        }

        return $this->vues->reponse('@catalogue_blobora/tableau.html.twig', [
            'lecture' => $lecture,
            'adresses' => $adresses,
            'adresses_noyau' => $this->lecture->adresses(),
            'choix_fait' => $this->reglages->stockageChoisi(),
            'operations' => $this->operations->dernieres(),
            'en_cours' => $this->operations->enCours(),
            'a_saisir' => $this->publication->aSaisir(),
            'depots_reels' => $this->publication->depotsReels(),
            'automatique' => $this->publication->automatiquePossible(),
            'cle_projet' => null !== $this->coffre->cleDeSignature(ElementSecret::CleProjet),
        ], $requete);
    }

    public function actualiser(Request $requete): Response
    {
        $etats = $this->lecture->actualiser(self::maintenant());
        $lisibles = \count(array_filter($etats, static fn (EtatCatalogue $e): bool => $e->lisible()));

        return $this->rediriger($requete, '/admin/catalogue', 'catalogue_blobora.messages.actualise', $lisibles === \count($etats) ? 'succes' : 'erreur',
            ['lisibles' => $lisibles, 'total' => \count($etats)]);
    }

    // ------------------------------------------------------------------ Publier, renouveler, reprendre

    public function formulairePublication(Request $requete): Response
    {
        return $this->vues->reponse('@catalogue_blobora/publier.html.twig', ['depot' => $this->reglages->depot(), 'en_cours' => $this->operations->enCours()], $requete);
    }

    public function preparer(Request $requete): Response
    {
        $etiquette = trim((string) $requete->post('etiquette'));
        try {
            $uuid = $this->publication->preparerPublication($this->utilisateur($requete), $etiquette);
        } catch (EchecPublication $e) {
            $derniere = $this->operations->dernieres(1)[0] ?? null;
            if (null !== $derniere && 'publication' === $derniere['type'] && $derniere['etiquette'] === $etiquette && 'echouee' === $derniere['statut']) {
                return Response::redirection('/admin/catalogue/operations/'.$derniere['uuid'], 303);
            }

            return $this->rediriger($requete, '/admin/catalogue/publier', $e->cle, 'erreur', $e->parametres);
        }

        return Response::redirection('/admin/catalogue/operations/'.$uuid, 303);
    }

    public function renouveler(Request $requete): Response
    {
        try {
            $uuid = $this->publication->renouveler($this->utilisateur($requete), $this->secretsSaisis($requete));
        } catch (EchecPublication $e) {
            $derniere = $this->operations->dernieres(1)[0] ?? null;
            if (null !== $derniere && 'renouvellement' === $derniere['type'] && 'echouee' === $derniere['statut']) {
                return Response::redirection('/admin/catalogue/operations/'.$derniere['uuid'], 303);
            }

            return $this->rediriger($requete, '/admin/catalogue#renouveler', $e->cle, 'erreur', $e->parametres);
        }

        return $this->rediriger($requete, '/admin/catalogue/operations/'.$uuid, 'catalogue_blobora.messages.renouvele');
    }

    public function operation(Request $requete, string $uuid): Response
    {
        return $this->pageOperation($requete, $uuid, null, 200);
    }

    /** Confirme une publication préparée, ou reprend une opération interrompue. */
    public function poursuivre(Request $requete, string $uuid): Response
    {
        $operation = $this->operations->parUuid($uuid) ?? throw HttpException::introuvable();
        // Publier signe des archives installées par tous les portails : mot de passe exigé (§4.2).
        if ('publication' === $operation['type'] && !$this->reauthentifie($requete)) {
            return $this->pageOperation($requete, $uuid, 'catalogue_blobora.erreurs.mot_de_passe', 422);
        }
        try {
            $this->publication->poursuivre($uuid, $this->secretsSaisis($requete));
        } catch (EchecPublication $e) {
            return Response::redirection('/admin/catalogue/operations/'.$uuid, 303);
        }

        return $this->rediriger($requete, '/admin/catalogue/operations/'.$uuid, 'publication' === $operation['type'] ? 'catalogue_blobora.messages.publie' : 'catalogue_blobora.messages.renouvele');
    }

    public function abandonner(Request $requete, string $uuid): Response
    {
        try {
            $this->publication->abandonner($uuid, $this->utilisateur($requete));
        } catch (EchecPublication $e) {
            return $this->rediriger($requete, '/admin/catalogue/operations/'.$uuid, $e->cle, 'erreur');
        }

        return $this->rediriger($requete, '/admin/catalogue', 'catalogue_blobora.messages.abandonnee');
    }

    /** Fichier signé, pour un dépôt manuel quand la publication n'est pas réelle dans cet environnement. */
    public function fichier(Request $requete, string $uuid, string $nom): Response
    {
        $chemin = $this->publication->fichier($uuid, $nom) ?? throw HttpException::introuvable();

        return Response::fichier($chemin, str_ends_with($nom, '.zip') ? 'application/zip' : 'application/octet-stream', $nom)->avecEntete('Cache-Control', 'no-store');
    }

    // ------------------------------------------------------------------ Paramètres : clés et accès

    public function reglages(Request $requete): Response
    {
        return $this->pageReglages($requete, [], 200);
    }

    public function enregistrerReglages(Request $requete): Response
    {
        if (!$this->reauthentifie($requete)) {
            return $this->pageReglages($requete, ['mot_de_passe' => 'catalogue_blobora.erreurs.mot_de_passe'], 422);
        }
        $saisie = [];
        foreach (['hote', 'port', 'utilisateur', 'dossier', 'cle_hote', 'depot'] as $champ) {
            $saisie[$champ] = trim((string) $requete->post($champ));
        }
        $erreurs = $this->reglages->enregistrer($saisie, $this->utilisateur($requete));

        return [] === $erreurs ? $this->rediriger($requete, '/admin/catalogue/reglages', 'catalogue_blobora.messages.reglages') : $this->pageReglages($requete, $erreurs, 422, $saisie);
    }

    /**
     * Importe les clés et, pour chaque élément coché, mémorise son secret. Rien n'est réaffiché ni journalisé
     * en clair : le journal dit seulement quel élément a changé.
     */
    public function enregistrerSecrets(Request $requete): Response
    {
        $utilisateur = $this->utilisateur($requete);
        if (!$this->reauthentifie($requete)) {
            return $this->pageReglages($requete, ['secrets' => 'catalogue_blobora.erreurs.mot_de_passe'], 422);
        }
        $evenements = [];
        try {
            foreach ([ElementSecret::CleProjet, ElementSecret::CleRevue] as $element) {
                $fichier = self::texteOuFichier($requete, $element->value.'_fichier');
                if ('' !== $fichier) {
                    $this->coffre->importerCleDeSignature($element, $fichier);
                    $evenements[] = ['cle_importee', $element];
                }
            }
            $cleSsh = self::texteOuFichier($requete, 'sftp_cle');
            if ('' !== $cleSsh) {
                $gardee = $this->coffre->importerCleSsh($cleSsh, '1' === $requete->post('sftp_cle_memoriser'));
                $evenements[] = [$gardee ? 'cle_importee' : 'cle_non_gardee', ElementSecret::Sftp];
            }
            foreach ([ElementSecret::CleProjet->value => 'phrase_projet', ElementSecret::CleRevue->value => 'phrase_revue', ElementSecret::Sftp->value => 'phrase_ssh', ElementSecret::Github->value => 'jeton_github'] as $element => $champ) {
                $secret = (string) $requete->post($champ);
                if ('' !== $secret && '1' === $requete->post($champ.'_memoriser')) {
                    $this->verifierSecret(ElementSecret::from($element), $secret);
                    $this->coffre->memoriser(ElementSecret::from($element), $secret);
                    $evenements[] = ['secret_memorise', ElementSecret::from($element)];
                }
            }
        } catch (\InvalidArgumentException $e) {
            return $this->pageReglages($requete, ['secrets' => $e->getMessage()], 422);
        }
        $this->connexion->transaction(function () use ($evenements, $utilisateur): void {
            foreach ($evenements as [$type, $element]) {
                $this->journal->ecrire($utilisateur, 'catalogue_blobora.cle', $type, ['entite_code' => $element->value]);
            }
        });
        $this->reglages->noterChoix($utilisateur);

        return $this->rediriger($requete, '/admin/catalogue/reglages#cles', 'catalogue_blobora.messages.secrets');
    }

    public function oublier(Request $requete, string $element): Response
    {
        $choisi = ElementSecret::tryFrom($element) ?? throw HttpException::introuvable();
        if (!$this->reauthentifie($requete)) {
            return $this->pageReglages($requete, ['secrets' => 'catalogue_blobora.erreurs.mot_de_passe'], 422);
        }
        $aussiLaCle = '1' === $requete->post('cle');
        $this->coffre->oublier($choisi, $aussiLaCle);
        $utilisateur = $this->utilisateur($requete);
        $this->connexion->transaction(fn () => $this->journal->ecrire($utilisateur, 'catalogue_blobora.cle', 'secret_oublie',
            ['entite_code' => $choisi->value, 'contexte' => ['cle' => $aussiLaCle]]));

        return $this->rediriger($requete, '/admin/catalogue/reglages#cles', 'catalogue_blobora.messages.oublie');
    }

    /**
     * Génère la clé SSH dédiée au serveur du catalogue, sans phrase, et la garde (décision du
     * 05/12/2026) ; la clé publique s'affiche, la clé privée se télécharge une seule fois.
     */
    public function genererCleSsh(Request $requete): Response
    {
        if (!$this->reauthentifie($requete)) {
            return $this->pageReglages($requete, ['ssh' => 'catalogue_blobora.erreurs.mot_de_passe'], 422);
        }
        $utilisateur = $this->utilisateur($requete);
        $remplacee = null !== $this->coffre->cleSsh();
        $this->coffre->genererCleSsh('blobora-catalogue '.gmdate('Y-m-d'));
        $this->connexion->transaction(fn () => $this->journal->ecrire($utilisateur, 'catalogue_blobora.cle', 'cle_ssh_generee',
            ['entite_code' => ElementSecret::Sftp->value, 'contexte' => ['remplace' => $remplacee]]));
        $this->reglages->noterChoix($utilisateur);

        return $this->rediriger($requete, '/admin/catalogue/reglages#ssh', $remplacee ? 'catalogue_blobora.messages.ssh_remplacee' : 'catalogue_blobora.messages.ssh_generee');
    }

    /** Clé privée générée, une seule fois (mot de passe exigé), pour la ranger dans un coffre-fort de mots de passe. */
    public function telechargerCleSsh(Request $requete): Response
    {
        if (!$this->reauthentifie($requete)) {
            return $this->pageReglages($requete, ['ssh' => 'catalogue_blobora.erreurs.mot_de_passe'], 422);
        }
        $cle = $this->coffre->telechargerCleSshUneFois();
        if (null === $cle) {
            return $this->rediriger($requete, '/admin/catalogue/reglages#ssh', 'catalogue_blobora.erreurs.ssh_deja_telechargee', 'erreur');
        }
        $utilisateur = $this->utilisateur($requete);
        $this->connexion->transaction(fn () => $this->journal->ecrire($utilisateur, 'catalogue_blobora.cle', 'cle_telechargee', ['entite_code' => ElementSecret::Sftp->value]));

        return (new Response($cle, 200, ['Content-Type' => 'application/octet-stream',
            'Content-Disposition' => 'attachment; filename="blobora-catalogue-ssh"']))->avecEntete('Cache-Control', 'no-store');
    }

    /** Se connecte au serveur du catalogue et liste son dossier : rien n'est écrit. */
    public function testerConnexion(Request $requete): Response
    {
        $cle = $this->coffre->cleSsh();
        if (null === $cle || !$this->reglages->sftpComplet()) {
            return $this->rediriger($requete, '/admin/catalogue/reglages#ssh', 'catalogue_blobora.erreurs.sftp_reglages', 'erreur');
        }
        $phrase = '' !== ($saisie = (string) $requete->post('phrase_ssh')) ? $saisie : $this->coffre->secret(ElementSecret::Sftp);
        try {
            $fichiers = $this->sftp->tester($this->reglages->sftp(), $cle, $this->coffre->cleSshProtegee() ? $phrase : null);
        } catch (EchecPublication $e) {
            return $this->rediriger($requete, '/admin/catalogue/reglages#ssh', $e->cle, 'erreur', $e->parametres);
        }

        return $this->rediriger($requete, '/admin/catalogue/reglages#ssh', \in_array('catalogue.json', $fichiers, true)
            ? 'catalogue_blobora.messages.connexion_catalogue' : 'catalogue_blobora.messages.connexion_vide', 'succes', ['nombre' => \count($fichiers)]);
    }

    /** Fichier chiffré d'une clé de signature, pour une sauvegarde hors ligne (mot de passe exigé). */
    public function telechargerCle(Request $requete, string $element): Response
    {
        $choisi = ElementSecret::tryFrom($element);
        if (null === $choisi || !$choisi->estCleDeSignature()) {
            throw HttpException::introuvable();
        }
        $contenu = $this->coffre->cleDeSignature($choisi) ?? throw HttpException::introuvable();
        if (!$this->reauthentifie($requete)) {
            return $this->pageReglages($requete, ['secrets' => 'catalogue_blobora.erreurs.mot_de_passe'], 422);
        }
        $utilisateur = $this->utilisateur($requete);
        $this->connexion->transaction(fn () => $this->journal->ecrire($utilisateur, 'catalogue_blobora.cle', 'cle_telechargee', ['entite_code' => $choisi->value]));

        return (new Response($contenu, 200, ['Content-Type' => 'application/json; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="blobora-'.str_replace('_', '-', $choisi->value).'.json"']))->avecEntete('Cache-Control', 'no-store');
    }

    // ------------------------------------------------------------------ Outils

    /**
     * @param array<string, string> $erreurs
     * @param array<string, string>|null $saisie
     */
    private function pageReglages(Request $requete, array $erreurs, int $statut, ?array $saisie = null): Response
    {
        $sftp = $this->reglages->sftp();

        return $this->vues->reponse('@catalogue_blobora/reglages.html.twig', [
            'erreurs' => $erreurs,
            'sftp' => $saisie ?? $sftp + ['depot' => $this->reglages->depot()],
            'empreinte_hote' => '' === $sftp['cle_hote'] ? null : CleSsh::empreinte($sftp['cle_hote']),
            'coffre' => $this->coffre->etat(),
            'cle_ssh_protegee' => $this->coffre->cleSshProtegee(),
            'ssh' => [
                'publique' => $cleSsh = $this->coffre->clePubliqueSsh(),
                // Ligne à coller dans ~/.ssh/authorized_keys : « restrict » interdit shell, redirections et terminal.
                'authorized_keys' => null === $cleSsh ? null : 'restrict '.$cleSsh.' blobora-catalogue',
                'telechargement' => $this->coffre->telechargementSshPossible(),
                'phrase_requise' => $this->coffre->cleSshProtegee() && !$this->coffre->memorise(ElementSecret::Sftp),
                'compte' => '' === $sftp['utilisateur'] ? '<compte>' : $sftp['utilisateur'],
            ],
            'cles_attendues' => [
                'cle_projet' => self::empreinteAttendue($this->coffre->clePubliqueAttendue(ElementSecret::CleProjet)),
                'cle_revue' => self::empreinteAttendue($this->coffre->clePubliqueAttendue(ElementSecret::CleRevue)),
            ],
            'choix_fait' => $this->reglages->stockageChoisi(),
        ], $requete, $statut);
    }

    private function pageOperation(Request $requete, string $uuid, ?string $erreur, int $statut): Response
    {
        $operation = $this->operations->parUuid($uuid) ?? throw HttpException::introuvable();
        $echec = null === $operation['erreur'] ? null : json_decode($operation['erreur'], true);
        $etapes = PublicationCatalogue::ETAPES[$operation['type']] ?? [];
        $attente = 'en_cours' === $operation['statut'] && 'publication' === $operation['type'] && 'signer' === $operation['etape'];
        $reprise = 'echouee' === $operation['statut'] && !\in_array($operation['etape'], ['recuperer', 'controler'], true);

        return $this->vues->reponse('@catalogue_blobora/operation.html.twig', [
            'operation' => $operation,
            'etapes' => $etapes,
            'echec' => \is_array($echec) ? $echec : null,
            'confirmation' => $attente,
            'reprise' => $reprise,
            'a_saisir' => $this->publication->aSaisir(),
            'mot_de_passe' => 'publication' === $operation['type'],
            'erreur' => $erreur,
            'adresse_master' => $this->lecture->adresses()[0] ?? null,
            'commandes' => self::commandesManuelles($operation, $this->reglages->depot(), $this->reglages->sftp()),
        ], $requete, $statut);
    }

    /**
     * Commandes à lancer soi-même quand la publication n'est pas réelle (garde, ADR 0047).
     *
     * @param array{etiquette: ?string, etat: array<string, mixed>} $operation
     * @param array{hote: string, port: int, utilisateur: string, dossier: string, cle_hote: string} $sftp
     */
    private static function commandesManuelles(array $operation, string $depot, array $sftp): string
    {
        $fichiers = array_values(array_filter((array) ($operation['etat']['fichiers'] ?? []), 'is_string'));
        $etiquette = \is_string($operation['etat']['github'] ?? null) ? $operation['etat']['github'] : ($operation['etiquette'] ?? '<étiquette>');

        return 'gh release upload '.$etiquette.' '.implode(' ', [...$fichiers, 'catalogue.json.sig']).' --clobber --repo '.$depot."\n"
            .'scp catalogue.json catalogue.json.sig '.('' === $sftp['utilisateur'] ? '<compte>' : $sftp['utilisateur']).'@'.('' === $sftp['hote'] ? '<serveur>' : $sftp['hote']).':'.$sftp['dossier'].'/';
    }

    private function reauthentifie(Request $requete): bool
    {
        $motDePasse = \is_string($requete->post('mot_de_passe')) ? $requete->post('mot_de_passe') : '';

        return $this->reauthentification->verifier($this->utilisateur($requete), $motDePasse, (string) $requete->serveur('REMOTE_ADDR', '0.0.0.0'));
    }

    /** Secrets saisis dans le formulaire (vides : on prendra ceux qui sont mémorisés). */
    private function secretsSaisis(Request $requete): Secrets
    {
        $valeur = static fn (string $champ): ?string => '' === ($texte = (string) $requete->post($champ)) ? null : $texte;
        $cle = self::texteOuFichier($requete, 'cle_ssh');

        return new Secrets($valeur('phrase_projet'), '' === $cle ? null : str_replace("\r\n", "\n", trim($cle))."\n", $valeur('phrase_ssh'), $valeur('jeton_github'));
    }

    /** Contrôle une phrase de clé de signature avant de la mémoriser : une phrase fausse ne doit pas être gardée. */
    private function verifierSecret(ElementSecret $element, string $secret): void
    {
        if (!$element->estCleDeSignature()) {
            return;
        }
        $cle = $this->coffre->cleDeSignature($element) ?? throw new \InvalidArgumentException('catalogue_blobora.erreurs.cle_absente');
        try {
            SignatureCatalogue::signer('controle', $cle, $secret);
        } catch (\Throwable) {
            throw new \InvalidArgumentException('catalogue_blobora.erreurs.phrase_projet');
        }
    }

    /** Contenu collé dans un champ texte (fichier de clé, clé SSH). */
    private static function texteOuFichier(Request $requete, string $champ): string
    {
        return trim((string) $requete->post($champ));
    }

    private static function empreinteAttendue(?string $cle): ?string
    {
        return null === $cle ? null : SignatureCatalogue::empreinte($cle);
    }

    private static function maintenant(): \DateTimeImmutable
    {
        return new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
    }
}
