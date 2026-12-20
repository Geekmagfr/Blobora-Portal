<?php

declare(strict_types=1);

namespace Blobora\Modules\Sco\Service;

use Blobora\Core\Domain\Enfant\Enfant;
use Blobora\Core\Domain\Securite\Utilisateur;
use Blobora\Core\Infrastructure\Persistence\Connexion;
use Blobora\Core\Infrastructure\Persistence\JournalWriter;
use Blobora\Core\Infrastructure\Persistence\ListeDepot;
use Blobora\Core\Infrastructure\Persistence\TiersDepot;
use Blobora\Modules\Sco\Domain\CodePublic;
use Blobora\Modules\Sco\Domain\Semaine;
use Blobora\Modules\Sco\Domain\SemaineAlternee;
use Blobora\Modules\Sco\Infrastructure\AnneeDepot;
use Blobora\Modules\Sco\Infrastructure\CreneauDepot;
use Blobora\Modules\Sco\Infrastructure\InscriptionDepot;

/** Inscriptions annuelles d'un enfant (SPECIFICATION §4.1), journalisées sur la fiche de l'inscription. */
final class GestionInscriptions
{
    public const TYPE = 'sco.inscription';

    public const NIVEAUX = 'sco.niveaux';

    public const MATIERES = 'sco.matieres';

    public const FOURNITURES = 'sco.fournitures';

    public function __construct(
        private readonly InscriptionDepot $inscriptions,
        private readonly CreneauDepot $creneaux,
        private readonly AnneeDepot $annees,
        private readonly ListeDepot $listes,
        private readonly TiersDepot $tiers,
        private readonly Connexion $connexion,
        private readonly JournalWriter $journal,
    ) {
    }

    /**
     * Valeurs proposées pour une nouvelle inscription : l'année en cours (ou la prochaine), et à
     * partir de l'inscription la plus récente, le niveau suivant et le même établissement.
     *
     * @return array<string, string>
     */
    public function propositions(Enfant $enfant): array
    {
        $aujourdhui = Saisie::aujourdhui()->format('Y-m-d');
        $annees = $this->annees->toutes();
        $annee = $this->annees->duJour($aujourdhui);
        foreach (array_reverse($annees) as $a) {
            if (null === $annee && $a['debut'] > $aujourdhui) {
                $annee = $a;
            }
        }
        $valeurs = ['enfant_id' => (string) $enfant->id, 'annee_id' => null === $annee ? '' : (string) $annee['id']];
        $derniere = $this->inscriptions->desEnfants([$enfant->id])[0] ?? null;
        if (null !== $derniere) {
            $niveaux = $this->listes->valeursActives(self::NIVEAUX);
            foreach ($niveaux as $rang => $n) {
                if ($n->id === (int) $derniere['niveau_id'] && isset($niveaux[$rang + 1])) {
                    $valeurs['niveau_id'] = (string) $niveaux[$rang + 1]->id;
                }
            }
            $valeurs['etablissement_id'] = (string) ($derniere['etablissement_id'] ?? '');
        }

        return $valeurs;
    }

    /**
     * @param array<string, mixed> $saisie
     *
     * @return array{0: array<string, string>, 1: ?string} erreurs, code de l'inscription créée
     */
    public function creer(Enfant $enfant, array $saisie, Utilisateur $auteur): array
    {
        $s = new Saisie($saisie);
        $d = $this->valider($s, $enfant->id, 0);
        if ([] !== $s->erreurs) {
            return [$s->erreurs, null];
        }
        $code = CodePublic::generer();
        $erreurs = $this->connexion->transaction(function () use ($enfant, $d, $code, $auteur): array {
            if ($this->inscriptions->existe($enfant->id, $d['annee_id'])) {
                return ['annee_id' => 'sco.inscriptions.erreurs.deja'];
            }
            $id = $this->inscriptions->creer($code, $enfant->id, $d, $auteur->id);
            $this->journal->ecrire($auteur, self::TYPE, 'creation', ['entite_id' => $id, 'entite_code' => $code, 'commentaire' => $enfant->prenom]);

            return [];
        });

        return [$erreurs, [] === $erreurs ? $code : null];
    }

    /**
     * @param array<string, mixed> $i
     * @param array<string, mixed> $saisie
     *
     * @return array<string, string> erreurs
     *
     * @throws ConflitDeVersion
     */
    public function modifier(array $i, array $saisie, Utilisateur $auteur): array
    {
        $s = new Saisie($saisie);
        $d = $this->valider($s, (int) $i['enfant_id'], (int) $i['id']);
        if ([] !== $s->erreurs) {
            return $s->erreurs;
        }

        return $this->connexion->transaction(function () use ($i, $d, $s, $auteur): array {
            if ($this->inscriptions->existe((int) $i['enfant_id'], $d['annee_id'], (int) $i['id'])) {
                return ['annee_id' => 'sco.inscriptions.erreurs.deja'];
            }
            // Sans alternance, un créneau de semaine A ou B aurait lieu chaque semaine et pourrait en chevaucher un autre.
            if (0 === $d['alternance'] && $this->aDesCreneauxAlternes((int) $i['id'])) {
                return ['alternance' => 'sco.inscriptions.erreurs.creneaux_alternes'];
            }
            if (!$this->inscriptions->modifier((int) $i['id'], $s->version(), $d)) {
                throw new ConflitDeVersion();
            }
            $changements = [];
            foreach ($d as $champ => $nouvelle) {
                $changements[$champ] = [null === $i[$champ] ? null : (string) $i[$champ], null === $nouvelle ? null : (string) $nouvelle];
            }
            $this->journal->ecrireModifications($auteur, self::TYPE, (int) $i['id'], (string) $i['code'], $changements);

            return [];
        });
    }

    /** @param array<string, mixed> $i */
    public function corbeille(array $i, Utilisateur $auteur): void
    {
        $this->connexion->transaction(function () use ($i, $auteur): void {
            $this->inscriptions->definirCorbeille((int) $i['id'], true);
            $this->journal->ecrire($auteur, self::TYPE, 'corbeille', ['entite_id' => (int) $i['id'], 'entite_code' => (string) $i['code']]);
        });
    }

    /** @return array<string, mixed> */
    private function valider(Saisie $s, int $enfantId, int $saufId): array
    {
        $anneeId = $s->id('annee_id');
        if (null === $anneeId || null === $this->annees->parId($anneeId)) {
            $s->erreurs['annee_id'] = 'sco.erreurs.requis';
        }
        $niveauId = $s->id('niveau_id');
        if (null === $niveauId || !self::dansLaListe($this->listes->valeursActives(self::NIVEAUX), $niveauId)) {
            $s->erreurs['niveau_id'] = 'sco.erreurs.requis';
        }
        $tiers = [];
        foreach (['etablissement_id', 'enseignant_id'] as $champ) {
            $tiers[$champ] = $s->id($champ);
            if (null !== $tiers[$champ] && null === $this->tiers->parId($tiers[$champ])) {
                $s->erreurs[$champ] = 'sco.erreurs.tiers';
            }
        }
        $alternance = $s->coche('alternance');
        $semaineA = $alternance ? $s->date('semaine_a', true) : null;

        return ['annee_id' => (int) $anneeId, 'niveau_id' => (int) $niveauId, 'classe' => $s->ligne('classe', 40), 'etablissement_id' => $tiers['etablissement_id'],
            'enseignant_id' => $tiers['enseignant_id'], 'alternance' => $alternance ? 1 : 0,
            'semaine_a' => null === $semaineA ? null : SemaineAlternee::lundi(new \DateTimeImmutable($semaineA))->format('Y-m-d')];
    }

    private function aDesCreneauxAlternes(int $inscriptionId): bool
    {
        foreach ($this->creneaux->desInscriptions([$inscriptionId])[$inscriptionId] ?? [] as $c) {
            if (Semaine::Toutes !== Semaine::from((string) $c['semaine'])) {
                return true;
            }
        }

        return false;
    }

    /** @param list<\Blobora\Core\Domain\Listes\ValeurListe> $valeurs */
    public static function dansLaListe(array $valeurs, int $id): bool
    {
        foreach ($valeurs as $v) {
            if ($v->id === $id) {
                return true;
            }
        }

        return false;
    }
}
