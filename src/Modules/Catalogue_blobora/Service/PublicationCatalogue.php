<?php

declare(strict_types=1);

namespace Blobora\Modules\Catalogue_blobora\Service;

use Blobora\Core\Domain\Environnement\Effet;
use Blobora\Core\Domain\Securite\Utilisateur;
use Blobora\Core\Infrastructure\Catalogue\GenerateurCatalogue;
use Blobora\Core\Infrastructure\Catalogue\PublicationArchives;
use Blobora\Core\Infrastructure\Catalogue\SignatureCatalogue;
use Blobora\Core\Infrastructure\Persistence\Connexion;
use Blobora\Core\Infrastructure\Persistence\JournalWriter;
use Blobora\Core\Infrastructure\Persistence\UtilisateurDepot;
use Blobora\Core\Kernel\GardeEnvironnement;
use Blobora\Core\Kernel\Module\ModuleRegistry;
use Blobora\Modules\Catalogue_blobora\Domain\ElementSecret;
use Blobora\Modules\Catalogue_blobora\Domain\EtatCatalogue;
use Blobora\Modules\Catalogue_blobora\Infrastructure\CoffreCles;
use Blobora\Modules\Catalogue_blobora\Infrastructure\DepotGithub;
use Blobora\Modules\Catalogue_blobora\Infrastructure\OperationDepot;
use Blobora\Modules\Catalogue_blobora\Infrastructure\TransportSftpInterface;

/**
 * Publication d'une version et renouvellement du catalogue (catalogue-blobora.md §4.4 et §4.5,
 * ADR 0047), en étapes enregistrées dans `catalogue_blobora_operations` :
 *
 * - publication : récupérer (fichiers de la version GitHub) → contrôler → [confirmation] → signer →
 *   déposer sur GitHub → déposer sur le serveur du catalogue → vérifier ;
 * - renouvellement : lire le catalogue en ligne → signer → déposer → vérifier.
 *
 * Les secrets ne vivent que le temps de la requête : une opération interrompue se **reprend** en les
 * redonnant, à l'étape où elle s'est arrêtée (les étapes de dépôt se rejouent sans effet de bord).
 * Les dépôts passent par la garde (`publication_catalogue`) : si l'effet n'est pas réel, les fichiers
 * signés sont proposés au téléchargement, avec les commandes à lancer soi-même.
 */
final class PublicationCatalogue
{
    public const ETAPES = [
        'publication' => ['recuperer', 'controler', 'signer', 'github', 'sftp', 'verifier'],
        'renouvellement' => ['lire', 'signer', 'github', 'sftp', 'verifier'],
    ];

    /** Étapes faites avant la confirmation d'une publication. */
    private const AVANT_CONFIRMATION = ['recuperer', 'controler'];

    /** Opérations du journal (libellés : catalogue_blobora.journal.types.*). */
    public const JOURNAL_PUBLIE = 'catalogue_publie';
    public const JOURNAL_RENOUVELE = 'catalogue_renouvele';

    /** Fichiers de travail gardés 7 jours après la fin d'une opération. */
    public const JOURS_CONSERVATION = 7;

    public function __construct(
        private readonly OperationDepot $operations,
        private readonly DepotGithub $github,
        private readonly TransportSftpInterface $sftp,
        private readonly CoffreCles $coffre,
        private readonly ReglagesCatalogue $reglages,
        private readonly LectureCatalogue $lecture,
        private readonly GardeEnvironnement $garde,
        private readonly Connexion $connexion,
        private readonly JournalWriter $journal,
        private readonly UtilisateurDepot $utilisateurs,
        private readonly string $dossier,
    ) {
    }

    /** Secrets mémorisés dans le coffre (rien si l'administrateur n'a rien mémorisé). */
    public function memorises(): Secrets
    {
        return new Secrets(
            $this->coffre->secret(ElementSecret::CleProjet),
            $this->coffre->cleSsh(),
            $this->coffre->secret(ElementSecret::Sftp),
            $this->coffre->secret(ElementSecret::Github),
        );
    }

    /** La publication est-elle réelle dans cet environnement (garde, ADR 0047) ? */
    public function depotsReels(): bool
    {
        return $this->garde->autorise(Effet::PublicationCatalogue);
    }

    /**
     * Ce qu'il faut demander à l'administrateur pour aller au bout (ce qui n'est pas mémorisé).
     *
     * @return list<string> phrase_projet, jeton_github, cle_ssh, phrase_ssh
     */
    public function aSaisir(): array
    {
        $manque = [];
        if (!$this->coffre->memorise(ElementSecret::CleProjet)) {
            $manque[] = 'phrase_projet';
        }
        if ($this->depotsReels()) {
            if (!$this->coffre->memorise(ElementSecret::Github)) {
                $manque[] = 'jeton_github';
            }
            if (null === $this->coffre->cleSsh()) {
                $manque[] = 'cle_ssh';
            }
            if ((null === $this->coffre->cleSsh() || $this->coffre->cleSshProtegee()) && !$this->coffre->memorise(ElementSecret::Sftp)) {
                $manque[] = 'phrase_ssh';
            }
        }

        return $manque;
    }

    /** Tout est mémorisé : le renouvellement peut se faire sans personne (tâche planifiée). */
    public function automatiquePossible(): bool
    {
        return null !== $this->coffre->cleDeSignature(ElementSecret::CleProjet) && [] === $this->aSaisir()
            && (!$this->depotsReels() || $this->reglages->sftpComplet());
    }

    // ------------------------------------------------------------------ Publication d'une version

    /**
     * Récupère les fichiers de la version et les contrôle ; l'opération attend ensuite la confirmation.
     *
     * @throws EchecPublication
     */
    public function preparerPublication(Utilisateur $administrateur, string $etiquette): string
    {
        if (1 !== preg_match('/^(?:[a-z][a-z0-9_]{1,29}-)?v\d+\.\d+\.\d+$/', $etiquette)) {
            throw new EchecPublication('catalogue_blobora.erreurs.etiquette');
        }
        $uuid = $this->creer('publication', $etiquette, $administrateur);
        $this->avancer($uuid, new Secrets(), self::AVANT_CONFIRMATION);

        return $uuid;
    }

    /**
     * Confirme une publication préparée, ou reprend une opération interrompue, avec les secrets saisis.
     *
     * @throws EchecPublication
     */
    public function poursuivre(string $uuid, Secrets $saisis): void
    {
        $operation = $this->operations->parUuid($uuid) ?? throw new EchecPublication('catalogue_blobora.erreurs.operation');
        if (!\in_array($operation['statut'], ['en_cours', 'echouee'], true) || \in_array($operation['etape'], self::AVANT_CONFIRMATION, true)) {
            throw new EchecPublication('catalogue_blobora.erreurs.operation');
        }
        $this->verifierVerrou($uuid);
        $this->avancer($uuid, $saisis->completer($this->memorises()));
    }

    // ------------------------------------------------------------------ Renouvellement

    /**
     * Renouvelle le catalogue publié (nouvelles dates, même contenu), le signe, le dépose et le vérifie.
     *
     * @param Utilisateur|null $administrateur null : tâche planifiée
     *
     * @throws EchecPublication
     */
    public function renouveler(?Utilisateur $administrateur, Secrets $saisis): string
    {
        $uuid = $this->creer('renouvellement', null, $administrateur);
        $this->avancer($uuid, $saisis->completer($this->memorises()));

        return $uuid;
    }

    /** Abandonne une opération qui n'est pas terminée (préparée, ou interrompue). */
    public function abandonner(string $uuid, Utilisateur $administrateur): void
    {
        $operation = $this->operations->parUuid($uuid);
        if (null === $operation || !\in_array($operation['statut'], ['en_cours', 'echouee'], true)) {
            throw new EchecPublication('catalogue_blobora.erreurs.operation');
        }
        $this->connexion->transaction(function () use ($operation, $administrateur): void {
            $this->operations->enregistrer($operation['uuid'], $operation['etape'], $operation['etat'], 'abandonnee', $operation['erreur']);
            $this->journal->ecrire($administrateur, 'catalogue_blobora.operation', 'operation_abandonnee', ['entite_id' => $operation['id'], 'entite_code' => $operation['uuid']]);
        });
    }

    /** Fichier signé d'une opération, pour le téléchargement en dépôt manuel ; null s'il n'existe pas. */
    public function fichier(string $uuid, string $nom): ?string
    {
        if (1 !== preg_match('/^[0-9a-f-]{36}$/', $uuid) || 1 !== preg_match('/^(catalogue\.json(\.sig)?|blobora-[a-z0-9_.-]+\.zip)$/', $nom)) {
            return null;
        }
        $chemin = $this->dossier.'/'.$uuid.'/fichiers/'.$nom;

        return is_file($chemin) ? $chemin : null;
    }

    /** Supprime les fichiers de travail des opérations finies depuis plus de 7 jours. */
    public function nettoyer(\DateTimeImmutable $maintenant): int
    {
        $supprimes = 0;
        foreach (glob($this->dossier.'/*', GLOB_ONLYDIR) ?: [] as $chemin) {
            $operation = $this->operations->parUuid(basename($chemin));
            $fin = null === $operation ? null : $operation['terminee_le'];
            if (null === $operation || (null !== $fin && 'en_cours' !== $operation['statut'] && strtotime($fin.' UTC') < $maintenant->getTimestamp() - self::JOURS_CONSERVATION * 86400)) {
                self::supprimer($chemin);
                ++$supprimes;
            }
        }

        return $supprimes;
    }

    // ------------------------------------------------------------------ Déroulé

    private function creer(string $type, ?string $etiquette, ?Utilisateur $administrateur): string
    {
        $this->verifierVerrou(null);
        $uuid = self::uuid();
        if (!is_dir($this->dossier.'/'.$uuid.'/fichiers') && !mkdir($this->dossier.'/'.$uuid.'/fichiers', 0o700, true)) {
            throw new EchecPublication('catalogue_blobora.erreurs.ecriture');
        }
        $this->operations->creer($uuid, $type, $etiquette, self::ETAPES[$type][0], ['faites' => [], 'manuel' => []], $administrateur?->id);

        return $uuid;
    }

    /** Une seule opération à la fois. */
    private function verifierVerrou(?string $uuid): void
    {
        $enCours = $this->operations->enCours();
        if (null !== $enCours && $enCours['uuid'] !== $uuid) {
            throw new EchecPublication('catalogue_blobora.erreurs.en_cours', ['etiquette' => (string) ($enCours['etiquette'] ?? $enCours['type'])]);
        }
    }

    /**
     * Fait les étapes à partir de l'étape courante, jusqu'au bout ou jusqu'à la première de `$arret` qui
     * n'en fait plus partie.
     *
     * @param list<string>|null $seulement étapes autorisées dans cet appel (null : toutes)
     *
     * @throws EchecPublication
     */
    private function avancer(string $uuid, Secrets $secrets, ?array $seulement = null): void
    {
        @set_time_limit(0);
        $operation = $this->operations->parUuid($uuid) ?? throw new EchecPublication('catalogue_blobora.erreurs.operation');
        $etat = $operation['etat'];
        $etapes = self::ETAPES[$operation['type']];
        $etape = $operation['etape'];
        while (\in_array($etape, $etapes, true) && (null === $seulement || \in_array($etape, $seulement, true))) {
            try {
                $etat = $this->faire($etape, $operation, $etat, $secrets);
            } catch (\Throwable $e) {
                $echec = $e instanceof EchecPublication ? $e : new EchecPublication('catalogue_blobora.erreurs.inattendue', ['detail' => mb_substr($e->getMessage(), 0, 300)]);
                $this->echouer($operation, $etape, $etat, $echec);

                throw $echec;
            }
            $etat['faites'][] = $etape;
            $suivante = $etapes[array_search($etape, $etapes, true) + 1] ?? 'terminee';
            $this->operations->enregistrer($uuid, $suivante, $etat, 'en_cours', null, isset($etat['sequence']) ? (int) $etat['sequence'] : null);
            $etape = $suivante;
        }
        if ('terminee' === $etape) {
            $this->terminer($operation, $etat);
        }
    }

    /**
     * @param array{id: int, uuid: string, type: string, etiquette: ?string, etape: string} $operation
     * @param array<string, mixed> $etat
     *
     * @return array<string, mixed>
     */
    private function faire(string $etape, array $operation, array $etat, Secrets $secrets): array
    {
        $fichiers = $this->dossier.'/'.$operation['uuid'].'/fichiers';

        return match ($etape) {
            'recuperer' => $this->recuperer((string) $operation['etiquette'], $fichiers, $etat),
            'controler' => $this->controler($fichiers, $etat),
            'lire' => $this->lireEnLigne($fichiers, $etat),
            'signer' => $this->signer($operation['type'], $fichiers, $etat, $secrets),
            'github' => $this->deposerGithub($operation, $fichiers, $etat, $secrets),
            'sftp' => $this->deposerSftp($fichiers, $etat, $secrets),
            'verifier' => $this->verifier($fichiers, $etat),
            default => throw new EchecPublication('catalogue_blobora.erreurs.operation'),
        };
    }

    /**
     * @param array<string, mixed> $etat
     *
     * @return array<string, mixed>
     */
    private function recuperer(string $etiquette, string $fichiers, array $etat): array
    {
        $version = $this->github->version($this->reglages->depot(), $etiquette);
        $noms = array_values(array_filter(array_keys($version['fichiers']), static fn (string $n): bool => 'catalogue.json' === $n || 1 === preg_match('/^blobora-[a-z0-9_.-]+\.zip$/', $n)));
        if (!\in_array('catalogue.json', $noms, true) || [] === array_filter($noms, static fn (string $n): bool => str_ends_with($n, '.zip'))) {
            throw new EchecPublication('catalogue_blobora.erreurs.version_incomplete', ['etiquette' => $etiquette]);
        }
        sort($noms);
        foreach ($noms as $nom) {
            $this->github->telecharger($version['fichiers'][$nom]['adresse'], $fichiers.'/'.$nom);
        }
        $etat['fichiers'] = $noms;

        return $etat;
    }

    /**
     * Contrôles avant la confirmation (§4.4, étape 2) : catalogue lisible, archives présentes, modules
     * compatibles avec le portail publié, version plus récente que celle en ligne.
     *
     * @param array<string, mixed> $etat
     *
     * @return array<string, mixed>
     */
    private function controler(string $fichiers, array $etat): array
    {
        $catalogue = json_decode((string) @file_get_contents($fichiers.'/catalogue.json'), true);
        if (!\is_array($catalogue) || !\is_array($catalogue['composants'] ?? null)) {
            throw new EchecPublication('catalogue_blobora.erreurs.catalogue_illisible');
        }
        $noyau = (string) ($catalogue['composants']['core']['version'] ?? '');
        $composants = [];
        $erreurs = [];
        foreach ($catalogue['composants'] as $id => $entree) {
            if (!\is_array($entree) || !\is_string($entree['version'] ?? null)) {
                continue;
            }
            $composants[(string) $id] = $entree['version'];
            $archive = \is_string($entree['archive'] ?? null) ? basename((string) parse_url($entree['archive'], PHP_URL_PATH)) : '';
            if ('' === $archive || !is_file($fichiers.'/'.$archive)) {
                $erreurs[] = $id.' : archive absente';
            }
            if ('core' !== $id && \is_string($entree['noyau'] ?? null) && ('' === $noyau || !ModuleRegistry::satisfait($noyau, $entree['noyau']))) {
                $erreurs[] = sprintf('%s %s demande le portail %s (publié : %s)', $id, $entree['version'], $entree['noyau'], '' === $noyau ? '?' : $noyau);
            }
        }
        if ([] !== $erreurs) {
            throw new EchecPublication('catalogue_blobora.erreurs.controles', ['detail' => implode(' ; ', $erreurs)]);
        }
        $etat['composants'] = $composants;
        $etat['en_ligne'] = $this->sequenceEnLigne();

        return $etat;
    }

    /**
     * Renouvellement : part du catalogue **en ligne**, relu et vérifié, jamais d'une copie locale.
     *
     * @param array<string, mixed> $etat
     *
     * @return array<string, mixed>
     */
    private function lireEnLigne(string $fichiers, array $etat): array
    {
        foreach ($this->lecture->lire() as $enLigne) {
            if ($enLigne->lisible() && null !== $enLigne->contenu) {
                $nouveau = GenerateurCatalogue::renouveler($enLigne->contenu, self::maintenant());
                file_put_contents($fichiers.'/catalogue.json', $nouveau);
                $etat['source'] = $enLigne->adresse;
                $etat['composants'] = $enLigne->composants;
                $etat['en_ligne'] = $enLigne->sequence;
                $etat['fichiers'] = ['catalogue.json'];

                return $etat;
            }
        }

        throw new EchecPublication('catalogue_blobora.erreurs.lecture');
    }

    /**
     * @param array<string, mixed> $etat
     *
     * @return array<string, mixed>
     */
    private function signer(string $type, string $fichiers, array $etat, Secrets $secrets): array
    {
        $cle = $this->coffre->cleDeSignature(ElementSecret::CleProjet) ?? throw new EchecPublication('catalogue_blobora.erreurs.cle_absente');
        $phrase = $secrets->phraseProjet ?? throw new EchecPublication('catalogue_blobora.erreurs.phrase_projet');
        try {
            // Phrase fausse : arrêt avant de toucher aux archives.
            SignatureCatalogue::signer('controle', $cle, $phrase);
        } catch (\Throwable) {
            throw new EchecPublication('catalogue_blobora.erreurs.phrase_projet');
        }
        $catalogue = $fichiers.'/catalogue.json';
        if ('publication' === $type) {
            $publication = new PublicationArchives();
            $infos = [];
            foreach (glob($fichiers.'/blobora-*.zip') ?: [] as $zip) {
                $infos[basename($zip)] = $publication->signerArchive($zip, $cle, $phrase);
            }
            try {
                file_put_contents($catalogue, $publication->completerCatalogue((string) file_get_contents($catalogue), $infos, self::maintenant()));
            } catch (\RuntimeException|\InvalidArgumentException $e) {
                throw new EchecPublication('catalogue_blobora.erreurs.controles', ['detail' => mb_substr($e->getMessage(), 0, 500)]);
            }
            $etat['fichiers'] = array_values(array_unique([...array_keys($infos), 'catalogue.json']));
        }
        $contenu = (string) file_get_contents($catalogue);
        $donnees = json_decode($contenu, true);
        $sequence = \is_array($donnees) && \is_int($donnees['sequence'] ?? null) ? $donnees['sequence'] : 0;
        if (null !== ($etat['en_ligne'] ?? null) && $sequence <= (int) $etat['en_ligne']) {
            throw new EchecPublication('catalogue_blobora.erreurs.sequence', ['sequence' => (string) $sequence, 'en_ligne' => (string) $etat['en_ligne']]);
        }
        file_put_contents($catalogue.'.sig', SignatureCatalogue::signer($contenu, $cle, $phrase)."\n");
        $etat['sequence'] = $sequence;
        $etat['empreinte'] = hash('sha256', $contenu);
        $etat['expire_le'] = \is_array($donnees) ? ($donnees['expire_le'] ?? null) : null;

        return $etat;
    }

    /**
     * @param array{type: string, etiquette: ?string} $operation
     * @param array<string, mixed> $etat
     *
     * @return array<string, mixed>
     */
    private function deposerGithub(array $operation, string $fichiers, array $etat, Secrets $secrets): array
    {
        if (!$this->depotsReels()) {
            $etat['manuel'] = array_values(array_unique([...(array) ($etat['manuel'] ?? []), 'github']));

            return $etat;
        }
        $jeton = $secrets->jetonGithub ?? throw new EchecPublication('catalogue_blobora.erreurs.jeton');
        $depot = $this->reglages->depot();
        // Renouvellement : la version la plus récente porte le catalogue lu par l'adresse de secours.
        $version = $this->github->version($depot, 'publication' === $operation['type'] ? $operation['etiquette'] : null, $jeton);
        $noms = 'publication' === $operation['type'] ? array_values(array_filter((array) ($etat['fichiers'] ?? []), static fn ($n): bool => \is_string($n) && str_ends_with($n, '.zip'))) : [];
        // Archives d'abord, catalogue et signature à la fin : un portail ne lit jamais un catalogue qui annonce des archives absentes.
        foreach ([...$noms, 'catalogue.json', 'catalogue.json.sig'] as $nom) {
            $this->github->remplacer($depot, $version, $fichiers.'/'.$nom, $jeton);
        }
        $etat['github'] = $version['etiquette'];

        return $etat;
    }

    /**
     * @param array<string, mixed> $etat
     *
     * @return array<string, mixed>
     */
    private function deposerSftp(string $fichiers, array $etat, Secrets $secrets): array
    {
        if (!$this->depotsReels()) {
            $etat['manuel'] = array_values(array_unique([...(array) ($etat['manuel'] ?? []), 'sftp']));

            return $etat;
        }
        if (!$this->reglages->sftpComplet()) {
            throw new EchecPublication('catalogue_blobora.erreurs.sftp_reglages');
        }
        $cle = $secrets->cleSsh ?? throw new EchecPublication('catalogue_blobora.erreurs.cle_ssh');
        $this->sftp->deposer(
            ['catalogue.json.sig' => $fichiers.'/catalogue.json.sig', 'catalogue.json' => $fichiers.'/catalogue.json'],
            $this->reglages->sftp(),
            $cle,
            $secrets->phraseSsh,
        );

        return $etat;
    }

    /**
     * Relit les deux adresses comme un portail : signature, et contenu identique à celui qu'on a signé.
     *
     * @param array<string, mixed> $etat
     *
     * @return array<string, mixed>
     */
    private function verifier(string $fichiers, array $etat): array
    {
        if ([] !== ($etat['manuel'] ?? [])) {
            $etat['verification'] = 'manuelle';

            return $etat;
        }
        $differents = [];
        // Relecture mémorisée : l'« À faire » de l'accueil voit tout de suite la nouvelle échéance.
        foreach ($this->lecture->actualiser(self::maintenant()) as $enLigne) {
            if (!$enLigne->lisible() || $enLigne->empreinte !== ($etat['empreinte'] ?? null)) {
                $differents[] = $enLigne->adresse;
            }
        }
        if ([] !== $differents) {
            throw new EchecPublication('catalogue_blobora.erreurs.verification', ['adresses' => implode(', ', $differents)]);
        }
        $etat['verification'] = 'ok';

        return $etat;
    }

    /**
     * @param array{id: int, uuid: string, type: string, etiquette: ?string, lancee_par: ?int} $operation
     * @param array<string, mixed> $etat
     */
    private function terminer(array $operation, array $etat): void
    {
        $evenement = 'publication' === $operation['type'] ? self::JOURNAL_PUBLIE : self::JOURNAL_RENOUVELE;
        $this->connexion->transaction(function () use ($operation, $etat, $evenement): void {
            $this->operations->enregistrer($operation['uuid'], 'terminee', $etat, 'terminee', null, isset($etat['sequence']) ? (int) $etat['sequence'] : null);
            $this->journal->ecrire($this->auteur($operation), 'catalogue_blobora.operation', $evenement, [
                'entite_id' => $operation['id'], 'entite_code' => $operation['etiquette'] ?? $operation['uuid'],
                'contexte' => ['sequence' => $etat['sequence'] ?? null, 'composants' => $etat['composants'] ?? [], 'manuel' => $etat['manuel'] ?? [],
                    'automatique' => null === $operation['lancee_par']],
            ]);
        });
    }

    /**
     * @param array{id: int, uuid: string, type: string, etiquette: ?string, lancee_par: ?int} $operation
     * @param array<string, mixed> $etat
     */
    private function echouer(array $operation, string $etape, array $etat, EchecPublication $echec): void
    {
        $this->connexion->transaction(function () use ($operation, $etape, $etat, $echec): void {
            $this->operations->enregistrer($operation['uuid'], $etape, $etat, 'echouee', json_encode(['cle' => $echec->cle, 'parametres' => $echec->parametres], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
            if ('renouvellement' === $operation['type']) {
                $this->journal->ecrire($this->auteur($operation), 'catalogue_blobora.operation', 'renouvellement_echoue', [
                    'entite_id' => $operation['id'], 'entite_code' => $operation['uuid'], 'contexte' => ['etape' => $etape, 'raison' => $echec->cle],
                ]);
            }
        });
    }

    /** @param array{lancee_par: ?int} $operation */
    private function auteur(array $operation): ?Utilisateur
    {
        if (null === $operation['lancee_par']) {
            return null;
        }

        return $this->utilisateurs->parId($operation['lancee_par']);
    }

    private function sequenceEnLigne(): ?int
    {
        $sequences = array_filter(array_map(static fn (EtatCatalogue $e): ?int => $e->sequence, $this->lecture->lire()));

        return [] === $sequences ? null : max($sequences);
    }

    private static function maintenant(): \DateTimeImmutable
    {
        return new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
    }

    private static function uuid(): string
    {
        $octets = random_bytes(16);
        $octets[6] = \chr((\ord($octets[6]) & 0x0F) | 0x40);
        $octets[8] = \chr((\ord($octets[8]) & 0x3F) | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($octets), 4));
    }

    private static function supprimer(string $chemin): void
    {
        if (is_dir($chemin) && !is_link($chemin)) {
            foreach (scandir($chemin) ?: [] as $element) {
                if ('.' !== $element && '..' !== $element) {
                    self::supprimer($chemin.'/'.$element);
                }
            }
            rmdir($chemin);
        } elseif (file_exists($chemin) || is_link($chemin)) {
            unlink($chemin);
        }
    }
}
