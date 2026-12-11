<?php

declare(strict_types=1);

namespace Blobora\Modules\Git\Service;

use Blobora\Core\Domain\Securite\Policy;
use Blobora\Core\Domain\Securite\Utilisateur;
use Blobora\Core\Infrastructure\Persistence\Connexion;
use Blobora\Core\Infrastructure\Persistence\JournalWriter;
use Blobora\Modules\Git\Domain\CodeErreurGit;
use Blobora\Modules\Git\Domain\ErreurGit;
use Blobora\Modules\Git\Domain\OperationGit;
use Blobora\Modules\Git\Domain\ReponseGit;
use Blobora\Modules\Git\Domain\RequeteGit;
use Blobora\Modules\Git\Infrastructure\VerrouDepot;
use Blobora\Modules\Git\Permissions;

/**
 * Porte d'entrée des consultations Git pour l'interface (GIT-01C, spécification §5).
 *
 * Dans l'ordre, pour chaque requête : permission vérifiée côté serveur (refus :
 * aucun processus Git ne démarre), configuration chargée, verrou partagé posé sur
 * le dépôt, lecture par ConsultationGit, puis une ligne de journal. Le journal ne
 * reçoit que l'identifiant logique, l'opération, le résultat, le code d'erreur et
 * la durée : jamais de chemin, de commande, de sortie ni de contenu.
 */
final class AccesGit
{
    /** Type d'entité des lignes de journal du module. */
    public const ENTITE = 'git.depot';

    public const EVENEMENT_CONSULTATION = 'git.consultation';

    public const EVENEMENT_DIAGNOSTIC = 'git.diagnostic';

    private ?ConsultationGit $consultation = null;

    private ?string $erreurConfiguration = null;

    /**
     * @param \Closure(): ConsultationGit $fabrique construit le service ; lève si la configuration serveur est absente ou invalide
     */
    public function __construct(
        private readonly Policy $policy,
        private readonly \Closure $fabrique,
        private readonly VerrouDepot $verrou,
        private readonly Connexion $connexion,
        private readonly JournalWriter $journal,
        private readonly string $environnement,
    ) {
    }

    /** Lecture demandée par l'interface ; toujours une réponse du contrat, jamais une exception. */
    public function consulter(?Utilisateur $utilisateur, RequeteGit $requete): ReponseGit
    {
        $reponse = $this->executer($utilisateur, Permissions::CONSULTER, $requete);
        $this->journaliser($utilisateur, self::EVENEMENT_CONSULTATION, $reponse);

        return $reponse;
    }

    /**
     * État de la configuration et disponibilité de chaque dépôt (git.diagnostiquer).
     *
     * @return array{reponse: ReponseGit, configuration: ?string} configuration : null si valide, sinon message sans chemin
     */
    public function diagnostiquer(?Utilisateur $utilisateur): array
    {
        $reponse = $this->executer($utilisateur, Permissions::DIAGNOSTIQUER, RequeteGit::nouvelle(OperationGit::ListerDepots));
        $this->journaliser($utilisateur, self::EVENEMENT_DIAGNOSTIC, $reponse);
        $autorise = CodeErreurGit::OperationInterdite !== $reponse->codeErreur();

        return ['reponse' => $reponse, 'configuration' => $autorise ? $this->erreurConfiguration : null];
    }

    private function executer(?Utilisateur $utilisateur, string $permission, RequeteGit $requete): ReponseGit
    {
        $debut = hrtime(true);
        if (!$this->policy->autorise($utilisateur, $permission)) {
            return $this->echec($requete, new ErreurGit(CodeErreurGit::OperationInterdite), $debut);
        }
        $consultation = $this->consultation();
        if (null === $consultation) {
            return $this->echec($requete, new ErreurGit(CodeErreurGit::GitIndisponible, null, ['reason' => 'configuration_invalid']), $debut);
        }
        if (!$requete->operation->exigeDepot() || null === $requete->depot) {
            return $consultation->traiter($requete);
        }
        try {
            return $this->verrou->enLecture($requete->depot, static fn (): ReponseGit => $consultation->traiter($requete));
        } catch (ErreurGit $erreur) {
            return $this->echec($requete, $erreur, $debut);
        }
    }

    private function consultation(): ?ConsultationGit
    {
        if (null === $this->consultation && null === $this->erreurConfiguration) {
            try {
                $this->consultation = ($this->fabrique)();
            } catch (\RuntimeException|\InvalidArgumentException $e) {
                // Messages de ConfigurationGit : fixes et sans chemin, montrés au seul diagnostic.
                $this->erreurConfiguration = $e->getMessage();
            }
        }

        return $this->consultation;
    }

    private function echec(RequeteGit $requete, ErreurGit $erreur, int|float $debut): ReponseGit
    {
        return ReponseGit::echec($requete->identifiant, $requete->operation->value, $requete->depot, $erreur, (int) ((hrtime(true) - $debut) / 1_000_000));
    }

    private function journaliser(?Utilisateur $utilisateur, string $evenement, ReponseGit $reponse): void
    {
        $contexte = [
            'request_id' => $reponse->identifiant,
            'operation' => $reponse->operation,
            'repository_id' => $reponse->depot,
            'environment' => $this->environnement,
            'status' => $reponse->statut,
            'duration_ms' => $reponse->dureeMs,
        ];
        $code = $reponse->codeErreur();
        if (null !== $code) {
            $contexte['error_code'] = $code->value;
            $raison = $reponse->erreur?->details()['reason'] ?? null;
            if (\is_string($raison)) {
                $contexte['reason'] = $raison;
            }
        }
        $this->connexion->transaction(fn () => $this->journal->ecrire($utilisateur, self::ENTITE, $evenement, [
            'entite_code' => $reponse->depot,
            'contexte' => $contexte,
        ]));
    }
}
