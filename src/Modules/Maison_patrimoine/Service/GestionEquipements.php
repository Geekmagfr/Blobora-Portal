<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Service;

use Blobora\Core\Domain\Securite\Utilisateur;
use Blobora\Core\Infrastructure\Persistence\Connexion;
use Blobora\Core\Infrastructure\Persistence\JournalWriter;
use Blobora\Core\Kernel\Traducteur;
use Blobora\Core\Service\OperationRefusee;
use Blobora\Modules\Maison_patrimoine\Domain\CodePublic;
use Blobora\Modules\Maison_patrimoine\Domain\NatureGarantie;
use Blobora\Modules\Maison_patrimoine\Domain\Rattachement;
use Blobora\Modules\Maison_patrimoine\Infrastructure\ChantierDepot;
use Blobora\Modules\Maison_patrimoine\Infrastructure\EntretienDepot;
use Blobora\Modules\Maison_patrimoine\Infrastructure\EquipementDepot;
use Blobora\Modules\Maison_patrimoine\Infrastructure\GarantieDepot;
use Blobora\Modules\Maison_patrimoine\Infrastructure\InterventionDepot;
use Blobora\Modules\Maison_patrimoine\Infrastructure\PieceDepot;

/** Équipements, garanties et entretiens préventifs (SPECIFICATION §6), journalisés sur la fiche de l'équipement. */
final class GestionEquipements
{
    public const TYPE = 'maison_patrimoine.equipement';

    /** Coûts des interventions d'un équipement : montrés seulement avec `finances`. */
    public const TYPE_FINANCE = 'maison_patrimoine.finance_equipement';

    private const NOM_MAX = 150;

    private const TEXTE_MAX = 80;

    public function __construct(
        private readonly EquipementDepot $equipements,
        private readonly GarantieDepot $garanties,
        private readonly EntretienDepot $entretiens,
        private readonly InterventionDepot $interventions,
        private readonly PieceDepot $pieces,
        private readonly ChantierDepot $chantiers,
        private readonly Connexion $connexion,
        private readonly JournalWriter $journal,
        private readonly Traducteur $traducteur,
    ) {
    }

    /**
     * @param array<string, mixed> $saisie
     *
     * @return array{0: ?string, 1: array<string, string>} code, erreurs
     */
    public function creer(array $saisie, Utilisateur $auteur): array
    {
        $s = new Saisie($saisie);
        $d = $this->valider($s, null);
        if ([] !== $s->erreurs) {
            return [null, $s->erreurs];
        }
        $code = CodePublic::generer();
        $this->connexion->transaction(function () use ($code, $d, $auteur): void {
            $id = $this->equipements->creer($code, $d, $auteur->id);
            $this->journal->ecrire($auteur, self::TYPE, 'creation', ['entite_id' => $id, 'entite_code' => $code]);
        });

        return [$code, []];
    }

    /**
     * @param array<string, mixed> $e équipement enregistré
     * @param array<string, mixed> $saisie
     *
     * @return array<string, string> erreurs
     *
     * @throws ConflitDeVersion
     */
    public function modifier(array $e, array $saisie, Utilisateur $auteur): array
    {
        $s = new Saisie($saisie);
        $d = $this->valider($s, $e);
        if ([] !== $s->erreurs) {
            return $s->erreurs;
        }
        $id = (int) $e['id'];
        $this->connexion->transaction(function () use ($e, $d, $s, $id, $auteur): void {
            if (!$this->equipements->modifier($id, $s->version(), $d)) {
                throw new ConflitDeVersion();
            }
            $changements = ['piece' => [$e['piece'], null === $d['piece_id'] ? null : ($this->pieces->parId($d['piece_id'])['nom'] ?? null)],
                'chantier' => [$this->titreChantier($e['chantier_id']), $this->titreChantier($d['chantier_id'])]];
            foreach (['nom', 'marque', 'modele', 'numero_serie', 'date_pose'] as $champ) {
                $changements[$champ] = [$e[$champ], $d[$champ]];
            }
            $this->journal->ecrireModifications($auteur, self::TYPE, $id, (string) $e['code'], $changements);
        });

        return [];
    }

    /**
     * Met à la corbeille. Si une intervention porte un coût, `finances` est aussi demandée (§13).
     *
     * @param array<string, mixed> $e
     *
     * @throws OperationRefusee
     */
    public function mettreALaCorbeille(array $e, Utilisateur $auteur, bool $finances): void
    {
        $this->connexion->transaction(function () use ($e, $auteur, $finances): void {
            $this->verrouiller($e);
            if (!$finances && $this->interventions->porteUnCout(Rattachement::equipement($e))) {
                throw new OperationRefusee('maison_patrimoine.equipements.erreurs.corbeille_finances');
            }
            $this->equipements->definirCorbeille((int) $e['id'], true);
            $this->journal->ecrire($auteur, self::TYPE, 'corbeille', ['entite_id' => (int) $e['id'], 'entite_code' => (string) $e['code']]);
        });
    }

    /**
     * Ajoute ou modifie une garantie.
     *
     * @param array<string, mixed> $e
     * @param array<string, mixed>|null $g
     * @param array<string, mixed> $saisie nature, debut, duree_mois, version
     *
     * @return array<string, string> erreurs
     *
     * @throws ConflitDeVersion
     */
    public function garantir(array $e, ?array $g, array $saisie, Utilisateur $auteur): array
    {
        $s = new Saisie($saisie);
        $nature = NatureGarantie::tryFrom($s->brut('nature'));
        if (null === $nature) {
            $s->erreurs['nature'] = 'maison_patrimoine.erreurs.valeur';
        }
        $debut = $s->date('debut');
        if (null === $debut && !isset($s->erreurs['debut'])) {
            $s->erreurs['debut'] = 'maison_patrimoine.erreurs.requis';
        }
        $duree = $s->mois('duree_mois');
        if ([] !== $s->erreurs || null === $nature || null === $debut || null === $duree) {
            return $s->erreurs;
        }
        $d = ['nature' => $nature->value, 'debut' => $debut, 'duree_mois' => $duree];
        $this->connexion->transaction(function () use ($e, $g, $d, $s, $auteur): void {
            $this->verrouiller($e);
            $nom = $this->nature($d['nature']);
            if (null === $g) {
                $this->garanties->creer((int) $e['id'], $d);
                $this->tracer($e, $auteur, 'garantie_ajoutee', $nom);

                return;
            }
            if (!$this->garanties->modifier((int) $g['id'], $s->version(), $d)) {
                throw new ConflitDeVersion();
            }
            $this->tracerChangements($e, $auteur, 'garantie_modifiee', $nom, [
                'garantie_nature' => [$this->nature((string) $g['nature']), $nom],
                'garantie_debut' => [$g['debut'], $d['debut']],
                'garantie_duree' => [(string) $g['duree_mois'], (string) $d['duree_mois']],
            ]);
        });

        return [];
    }

    /**
     * @param array<string, mixed> $e
     * @param array<string, mixed> $g
     */
    public function supprimerGarantie(array $e, array $g, Utilisateur $auteur): void
    {
        $this->connexion->transaction(function () use ($e, $g, $auteur): void {
            $this->garanties->supprimer((int) $g['id']);
            $this->tracer($e, $auteur, 'garantie_supprimee', $this->nature((string) $g['nature']));
        });
    }

    /**
     * Ajoute ou modifie un entretien préventif. Sans date de pose ni réalisation connue, la
     * prochaine date ne se calcule pas : la dernière réalisation est alors demandée.
     *
     * @param array<string, mixed> $e
     * @param array<string, mixed>|null $m
     * @param array<string, mixed> $saisie operation, frequence_mois, derniere_realisation, version
     *
     * @return array<string, string> erreurs
     *
     * @throws ConflitDeVersion
     */
    public function planifier(array $e, ?array $m, array $saisie, Utilisateur $auteur): array
    {
        $s = new Saisie($saisie);
        $operation = $s->ligne('operation', self::NOM_MAX, true);
        $frequence = $s->mois('frequence_mois');
        $derniere = $s->date('derniere_realisation', true);
        if (null === $derniere && !isset($s->erreurs['derniere_realisation']) && null === $e['date_pose'] && (null === $m || $m['derniere'] === $m['derniere_realisation'])) {
            $s->erreurs['derniere_realisation'] = 'maison_patrimoine.entretiens.erreurs.derniere_requise';
        }
        if ([] !== $s->erreurs || null === $operation || null === $frequence) {
            return $s->erreurs;
        }
        $d = ['operation' => $operation, 'frequence_mois' => $frequence, 'derniere_realisation' => $derniere];
        $this->connexion->transaction(function () use ($e, $m, $d, $s, $auteur): void {
            $this->verrouiller($e);
            if (null === $m) {
                $this->entretiens->creer((int) $e['id'], $d);
                $this->tracer($e, $auteur, 'entretien_ajoute', $d['operation']);

                return;
            }
            if (!$this->entretiens->modifier((int) $m['id'], $s->version(), $d)) {
                throw new ConflitDeVersion();
            }
            $this->tracerChangements($e, $auteur, 'entretien_modifie', $d['operation'], [
                'entretien_operation' => [$m['operation'], $d['operation']],
                'entretien_frequence' => [(string) $m['frequence_mois'], (string) $d['frequence_mois']],
                'entretien_derniere' => [$m['derniere_realisation'], $d['derniere_realisation']],
            ]);
        });

        return [];
    }

    /**
     * Arrête un entretien ; ses interventions restent dans l'historique de l'équipement.
     *
     * @param array<string, mixed> $e
     * @param array<string, mixed> $m
     */
    public function supprimerEntretien(array $e, array $m, Utilisateur $auteur): void
    {
        $this->connexion->transaction(function () use ($e, $m, $auteur): void {
            $this->entretiens->supprimer((int) $m['id']);
            $this->tracer($e, $auteur, 'entretien_supprime', (string) $m['operation']);
        });
    }

    /**
     * @param array<string, mixed>|null $actuel
     *
     * @return array{nom: string, piece_id: ?int, chantier_id: ?int, marque: ?string, modele: ?string, numero_serie: ?string, date_pose: ?string}
     */
    private function valider(Saisie $s, ?array $actuel): array
    {
        $d = ['nom' => $s->ligne('nom', self::NOM_MAX, true) ?? '', 'piece_id' => $s->id('piece_id'), 'chantier_id' => $s->id('chantier_id'), 'marque' => $s->ligne('marque', self::TEXTE_MAX),
            'modele' => $s->ligne('modele', self::TEXTE_MAX), 'numero_serie' => $s->ligne('numero_serie', self::TEXTE_MAX), 'date_pose' => $s->date('date_pose', true)];
        if ('' !== $s->brut('piece_id')) {
            $piece = null === $d['piece_id'] ? null : $this->pieces->parId($d['piece_id']);
            if (null === $piece || (!$piece['actif'] && $d['piece_id'] !== (int) ($actuel['piece_id'] ?? 0))) {
                $s->erreurs['piece_id'] = 'maison_patrimoine.erreurs.valeur';
            }
        }
        if ('' !== $s->brut('chantier_id') && (null === $d['chantier_id'] || (null === $this->chantiers->parId($d['chantier_id']) && $d['chantier_id'] !== (int) ($actuel['chantier_id'] ?? 0)))) {
            $s->erreurs['chantier_id'] = 'maison_patrimoine.erreurs.valeur';
        }

        return $d;
    }

    /** @param array<string, mixed> $e */
    private function verrouiller(array $e): void
    {
        $this->equipements->parId((int) $e['id'], false, true) ?? throw new OperationRefusee('maison_patrimoine.erreurs.introuvable');
    }

    private function nature(string $nature): string
    {
        return $this->traducteur->t('maison_patrimoine.natures_garanties.'.$nature);
    }

    private function titreChantier(mixed $id): ?string
    {
        $c = null === $id ? null : $this->chantiers->parId((int) $id, true);

        return null === $c ? null : (string) $c['titre'];
    }

    /** @param array<string, mixed> $e */
    private function tracer(array $e, Utilisateur $auteur, string $evenement, string $commentaire): void
    {
        $this->journal->ecrire($auteur, self::TYPE, $evenement, ['entite_id' => (int) $e['id'], 'entite_code' => (string) $e['code'], 'commentaire' => $commentaire]);
    }

    /**
     * @param array<string, mixed> $e
     * @param array<string, array{0: mixed, 1: mixed}> $changements
     */
    private function tracerChangements(array $e, Utilisateur $auteur, string $evenement, string $commentaire, array $changements): void
    {
        foreach ($changements as $champ => [$ancienne, $nouvelle]) {
            if ($ancienne !== $nouvelle) {
                $this->journal->ecrire($auteur, self::TYPE, $evenement, ['entite_id' => (int) $e['id'], 'entite_code' => (string) $e['code'], 'champ' => $champ, 'ancienne' => $ancienne, 'nouvelle' => $nouvelle, 'commentaire' => $commentaire]);
            }
        }
    }
}
