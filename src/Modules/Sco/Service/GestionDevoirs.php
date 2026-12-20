<?php

declare(strict_types=1);

namespace Blobora\Modules\Sco\Service;

use Blobora\Core\Domain\Securite\Utilisateur;
use Blobora\Core\Infrastructure\Persistence\Connexion;
use Blobora\Core\Infrastructure\Persistence\JournalWriter;
use Blobora\Core\Infrastructure\Persistence\ListeDepot;
use Blobora\Modules\Sco\Infrastructure\DevoirDepot;

/** Devoirs (SPECIFICATION §4.3) ; « Fait » est la seule écriture ouverte au compte personnel de l'enfant. */
final class GestionDevoirs
{
    public function __construct(
        private readonly DevoirDepot $devoirs,
        private readonly ListeDepot $listes,
        private readonly Connexion $connexion,
        private readonly JournalWriter $journal,
    ) {
    }

    /**
     * @param array<string, mixed> $i inscription
     * @param array<string, mixed> $saisie
     *
     * @return array<string, string> erreurs
     */
    public function creer(array $i, array $saisie, Utilisateur $auteur): array
    {
        $s = new Saisie($saisie);
        $d = $this->valider($s);
        if ([] !== $s->erreurs) {
            return $s->erreurs;
        }
        $this->connexion->transaction(function () use ($i, $d, $auteur): void {
            $this->devoirs->creer((int) $i['id'], $d, $auteur->id);
            $this->tracer($i, $auteur, 'devoir_ajoute', $d['consigne']);
        });

        return [];
    }

    /**
     * @param array<string, mixed> $i
     * @param array<string, mixed> $devoir
     * @param array<string, mixed> $saisie
     *
     * @return array<string, string> erreurs
     *
     * @throws ConflitDeVersion
     */
    public function modifier(array $i, array $devoir, array $saisie, Utilisateur $auteur): array
    {
        $s = new Saisie($saisie);
        $d = $this->valider($s);
        if ([] !== $s->erreurs) {
            return $s->erreurs;
        }
        $this->connexion->transaction(function () use ($i, $devoir, $d, $s, $auteur): void {
            if (!$this->devoirs->modifier((int) $devoir['id'], $s->version(), $d)) {
                throw new ConflitDeVersion();
            }
            $this->tracer($i, $auteur, 'devoir_modifie', $d['consigne']);
        });

        return [];
    }

    /**
     * @param array<string, mixed> $i
     * @param array<string, mixed> $devoir
     *
     * @throws ConflitDeVersion
     */
    public function cocher(array $i, array $devoir, bool $fait, int $version, Utilisateur $auteur): void
    {
        $this->connexion->transaction(function () use ($i, $devoir, $fait, $version, $auteur): void {
            if (!$this->devoirs->cocher((int) $devoir['id'], $version, $fait ? $auteur->id : null)) {
                throw new ConflitDeVersion();
            }
            $this->tracer($i, $auteur, $fait ? 'devoir_fait' : 'devoir_rouvert', (string) $devoir['consigne']);
        });
    }

    /**
     * @param array<string, mixed> $i
     * @param array<string, mixed> $devoir
     */
    public function supprimer(array $i, array $devoir, Utilisateur $auteur): void
    {
        $this->connexion->transaction(function () use ($i, $devoir, $auteur): void {
            $this->devoirs->supprimer((int) $devoir['id']);
            $this->tracer($i, $auteur, 'devoir_supprime', (string) $devoir['consigne']);
        });
    }

    /** @return array{matiere_id: ?int, consigne: string, echeance: string} */
    private function valider(Saisie $s): array
    {
        $matiere = $s->id('matiere_id');
        if (null !== $matiere && !GestionInscriptions::dansLaListe($this->listes->valeursActives(GestionInscriptions::MATIERES), $matiere)) {
            $s->erreurs['matiere_id'] = 'sco.erreurs.requis';
        }

        return ['matiere_id' => $matiere, 'consigne' => $s->ligne('consigne', 500, true) ?? '', 'echeance' => $s->date('echeance', true) ?? ''];
    }

    /** @param array<string, mixed> $i */
    private function tracer(array $i, Utilisateur $auteur, string $evenement, string $consigne): void
    {
        $this->journal->ecrire($auteur, GestionInscriptions::TYPE, $evenement, ['entite_id' => (int) $i['id'], 'entite_code' => (string) $i['code'], 'commentaire' => mb_substr($consigne, 0, 200)]);
    }
}
