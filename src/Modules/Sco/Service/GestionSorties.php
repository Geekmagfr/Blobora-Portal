<?php

declare(strict_types=1);

namespace Blobora\Modules\Sco\Service;

use Blobora\Core\Domain\Enfant\Enfant;
use Blobora\Core\Domain\Securite\Policy;
use Blobora\Core\Domain\Securite\Utilisateur;
use Blobora\Core\Infrastructure\Persistence\Connexion;
use Blobora\Core\Infrastructure\Persistence\JournalWriter;
use Blobora\Core\Infrastructure\Persistence\UtilisateurDepot;
use Blobora\Modules\Sco\Domain\AdresseLien;
use Blobora\Modules\Sco\Domain\CodePublic;
use Blobora\Modules\Sco\Domain\Horaire;
use Blobora\Modules\Sco\Domain\ReponseSortie;
use Blobora\Modules\Sco\Domain\StatutAccompagnement;
use Blobora\Modules\Sco\Infrastructure\InscriptionDepot;
use Blobora\Modules\Sco\Infrastructure\SortieDepot;
use Blobora\Modules\Sco\Permissions;

/**
 * Sorties scolaires et accompagnement (SPECIFICATION §9). Une sortie appartient à l'inscription d'un enfant.
 * Les réponses d'accompagnement ne sont montrées qu'aux parents rattachés à l'enfant (SCO-08.1).
 */
final class GestionSorties
{
    public const TYPE = 'sco.sortie';

    public function __construct(
        private readonly SortieDepot $sorties,
        private readonly InscriptionDepot $inscriptions,
        private readonly EnfantsSco $enfants,
        private readonly UtilisateurDepot $utilisateurs,
        private readonly Policy $policy,
        private readonly Connexion $connexion,
        private readonly JournalWriter $journal,
    ) {
    }

    /**
     * Sorties des enfants visibles entre deux dates, complétées pour ce compte.
     *
     * @return list<array<string, mixed>>
     */
    public function sorties(Utilisateur $compte, string $du, string $au): array
    {
        $enfants = $this->enfants->visibles($compte);

        return $this->completer($compte, $enfants, $this->sorties->desEnfants(array_keys($enfants), $du, $au));
    }

    /** @return array<string, mixed>|null sortie d'un enfant visible, complétée pour ce compte */
    public function sortie(Utilisateur $compte, string $code): ?array
    {
        $s = $this->sorties->parCode($code);
        $enfant = null === $s ? null : $this->enfants->enfant($compte, (int) $s['enfant_id']);

        return null === $s || null === $enfant ? null : $this->completer($compte, [$enfant->id => $enfant], [$s])[0];
    }

    /**
     * Prénom de l'enfant ; pour un parent rattaché, les réponses des parents de l'enfant, la sienne et s'il peut répondre.
     *
     * @param array<int, Enfant> $enfants
     * @param list<array<string, mixed>> $sorties
     *
     * @return list<array<string, mixed>>
     */
    public function completer(Utilisateur $compte, array $enfants, array $sorties): array
    {
        $reponses = $this->sorties->reponses(array_map(static fn (array $s): int => (int) $s['id'], $sorties));
        $aujourdhui = Saisie::aujourdhui()->format('Y-m-d');
        $repondre = $this->policy->autorise($compte, Permissions::MODIFIER);
        $complets = [];
        foreach ($sorties as $s) {
            $enfant = $enfants[(int) $s['enfant_id']] ?? null;
            $rattache = null !== $enfant && $enfant->estRattache($compte->id);
            $parents = [];
            if ($rattache) {
                foreach ($enfant->comptesRattaches as $parentId) {
                    $parent = $this->utilisateurs->parId($parentId);
                    if (null !== $parent && !$parent->estAnonymise()) {
                        $parents[] = ['nom' => $parent->nomAffiche, 'statut' => $reponses[(int) $s['id']][$parentId] ?? null, 'moi' => $parentId === $compte->id];
                    }
                }
            }
            $mienne = $rattache ? ($reponses[(int) $s['id']][$compte->id] ?? null) : null;
            $complets[] = $s + [
                'prenom' => null === $enfant ? '' : $enfant->prenom,
                'rattache' => $rattache,
                'accompagnement' => $parents,
                'ma_reponse' => $mienne,
                'peut_repondre' => $rattache && $repondre && ReponseSortie::ouverte((string) $s['jour'], $aujourdhui),
                'attendue' => $rattache && $repondre && ReponseSortie::attendue((string) $s['jour'], null === $s['reponse_avant'] ? null : (string) $s['reponse_avant'], null !== $mienne, $aujourdhui),
            ];
        }

        return $complets;
    }

    /**
     * @param array<string, mixed> $i inscription d'un enfant visible
     * @param array<string, mixed> $saisie
     *
     * @return array{0: array<string, string>, 1: ?string} erreurs, code de la sortie créée
     */
    public function creer(array $i, array $saisie, Utilisateur $auteur): array
    {
        $s = new Saisie($saisie);
        $d = $this->valider($s, $i);
        if ([] !== $s->erreurs) {
            return [$s->erreurs, null];
        }
        $code = CodePublic::generer();
        $this->connexion->transaction(function () use ($code, $i, $d, $auteur): void {
            $id = $this->sorties->creer($code, (int) $i['id'], $d, $auteur->id);
            $this->journal->ecrire($auteur, self::TYPE, 'creation', ['entite_id' => $id, 'entite_code' => $code, 'commentaire' => $d['jour'].' '.$d['titre']]);
        });

        return [[], $code];
    }

    /**
     * @param array<string, mixed> $sortie
     * @param array<string, mixed> $saisie
     *
     * @return array<string, string> erreurs
     *
     * @throws ConflitDeVersion
     */
    public function modifier(array $sortie, array $saisie, Utilisateur $auteur): array
    {
        $s = new Saisie($saisie);
        $d = $this->valider($s, $this->inscriptions->parId((int) $sortie['inscription_id']) ?? []);
        if ([] !== $s->erreurs) {
            return $s->erreurs;
        }
        $this->connexion->transaction(function () use ($sortie, $d, $s, $auteur): void {
            if (!$this->sorties->modifier((int) $sortie['id'], $s->version(), $d)) {
                throw new ConflitDeVersion();
            }
            $changements = [];
            foreach ($d as $champ => $nouvelle) {
                $changements[$champ] = [self::normaliser($champ, $sortie[$champ]), $nouvelle];
            }
            $this->journal->ecrireModifications($auteur, self::TYPE, (int) $sortie['id'], (string) $sortie['code'], $changements);
        });

        return [];
    }

    /** @param array<string, mixed> $sortie */
    public function corbeille(array $sortie, Utilisateur $auteur): void
    {
        $this->connexion->transaction(function () use ($sortie, $auteur): void {
            $this->sorties->definirCorbeille((int) $sortie['id'], true);
            $this->journal->ecrire($auteur, self::TYPE, 'corbeille', ['entite_id' => (int) $sortie['id'], 'entite_code' => (string) $sortie['code']]);
        });
    }

    /**
     * Réponse d'accompagnement du parent connecté. Le statut n'est pas écrit dans le journal :
     * il n'est destiné qu'aux parents de l'enfant (le journal est lu par d'autres comptes).
     *
     * @param array<string, mixed> $sortie sortie complétée pour ce compte
     */
    public function repondre(array $sortie, string $statut, Utilisateur $compte): bool
    {
        $choix = StatutAccompagnement::tryFrom($statut);
        if (null === $choix || true !== $sortie['peut_repondre']) {
            return false;
        }
        $this->connexion->transaction(function () use ($sortie, $choix, $compte): void {
            $this->sorties->repondre((int) $sortie['id'], $compte->id, $choix->value);
            $this->journal->ecrire($compte, self::TYPE, 'accompagnement', ['entite_id' => (int) $sortie['id'], 'entite_code' => (string) $sortie['code']]);
        });

        return true;
    }

    /**
     * @param array<string, mixed> $i inscription de la sortie : la date doit tomber dans son année scolaire,
     *                                sans quoi la sortie disparaîtrait du planning et du rappel
     *
     * @return array{titre: string, jour: string, depart: ?string, retour: ?string, lieu: ?string, lien: ?string, materiel: ?string, cout: ?string, reponse_avant: ?string, commentaire: ?string}
     */
    private function valider(Saisie $s, array $i): array
    {
        $d = [
            'titre' => $s->ligne('titre', 100, true) ?? '',
            'jour' => $s->date('jour', true) ?? '',
            'depart' => $s->heure('depart'),
            'retour' => $s->heure('retour'),
            'lieu' => $s->ligne('lieu', 200),
            'lien' => null,
            'materiel' => $s->ligne('materiel', 300),
            'cout' => null,
            'reponse_avant' => $s->date('reponse_avant'),
            'commentaire' => $s->ligne('commentaire', 500),
        ];
        if ('' !== $d['jour'] && ($d['jour'] < (string) ($i['annee_debut'] ?? '') || $d['jour'] > (string) ($i['annee_fin'] ?? ''))) {
            $s->erreurs['jour'] = 'sco.sorties.erreurs.annee';
        }
        if (null !== $d['depart'] && null !== $d['retour'] && '' !== $d['jour'] && Horaire::minutes($d['retour']) <= Horaire::minutes($d['depart'])) {
            $s->erreurs['retour'] = 'sco.erreurs.heures_inversees';
        }
        if ('' !== $s->brut('lien')) {
            $d['lien'] = AdresseLien::valider($s->brut('lien'));
            if (null === $d['lien']) {
                $s->erreurs['lien'] = 'sco.liens.erreurs.adresse';
            }
        }
        $cout = str_replace([' ', '€'], '', $s->brut('cout'));
        if ('' !== $cout) {
            if (1 === preg_match('/^\d{1,6}(?:[.,]\d{1,2})?$/', $cout)) {
                $d['cout'] = number_format((float) str_replace(',', '.', $cout), 2, '.', '');
            } else {
                $s->erreurs['cout'] = 'sco.sorties.erreurs.cout';
            }
        }
        if (null !== $d['reponse_avant'] && '' !== $d['jour'] && $d['reponse_avant'] > $d['jour']) {
            $s->erreurs['reponse_avant'] = 'sco.sorties.erreurs.reponse_avant';
        }

        return $d;
    }

    /** Valeur enregistrée au format de la saisie, pour ne journaliser que les vrais changements (« 08:00:00 » = « 08:00 »). */
    private static function normaliser(string $champ, mixed $valeur): ?string
    {
        if (null === $valeur) {
            return null;
        }

        return \in_array($champ, ['depart', 'retour'], true) ? substr((string) $valeur, 0, 5) : (string) $valeur;
    }
}
