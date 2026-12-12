<?php

declare(strict_types=1);

namespace Blobora\Modules\Coffre_jouets\Service;

use Blobora\Core\Domain\Securite\Utilisateur;
use Blobora\Core\Infrastructure\Persistence\TiersDepot;
use Blobora\Core\Service\GestionTiers;

/**
 * Proches (SPECIFICATION §2) : tiers du noyau de qualité « Proche », apportée par le
 * module (`qualites_tiers`, ADR 0055). Création rapide dans le formulaire du jouet,
 * avec la case d'information obligatoire et le signalement des doublons du noyau.
 */
final class Proches
{
    public const QUALITE = 'proche';

    public function __construct(
        private readonly TiersDepot $tiers,
        private readonly GestionTiers $gestionTiers,
    ) {
    }

    /** Identifiant de la qualité « Proche » dans la liste du noyau, ou null. */
    public function qualite(): ?int
    {
        foreach ($this->gestionTiers->qualitesProposees() as $valeur) {
            if (self::QUALITE === $valeur->code) {
                return $valeur->id;
            }
        }

        return null;
    }

    /**
     * Proches proposés : tiers de qualité « Proche » non anonymisés, plus ceux déjà choisis.
     *
     * @param list<int> $inclure
     *
     * @return list<array{id: int, nom: string}>
     */
    public function choix(array $inclure = []): array
    {
        $qualite = $this->qualite();
        $choix = [];
        if (null !== $qualite) {
            for ($page = 1; $page <= 10; ++$page) {
                [$lignes, $total] = $this->tiers->rechercher(['qualite' => (string) $qualite], $page);
                foreach ($lignes as $l) {
                    $prenom = null === $l['prenom'] ? '' : trim((string) $l['prenom']);
                    $choix[(int) $l['id']] = ['id' => (int) $l['id'], 'nom' => ('' === $prenom ? '' : $prenom.' ').$l['nom']];
                }
                if ($page * TiersDepot::PAR_PAGE >= $total) {
                    break;
                }
            }
        }
        foreach ($inclure as $id) {
            if (!isset($choix[$id]) && null !== ($nom = $this->tiers->nomDe($id))) {
                $choix[$id] = ['id' => $id, 'nom' => $nom];
            }
        }
        $choix = array_values($choix);
        usort($choix, static fn (array $a, array $b): int => strcasecmp($a['nom'], $b['nom']));

        return $choix;
    }

    /** Vrai si le tiers existe et n'est pas anonymisé (ou s'il est déjà lié au jouet). */
    public function utilisable(int $tiersId, bool $dejaLie): bool
    {
        $tiers = $this->tiers->parId($tiersId);

        return null !== $tiers && ($dejaLie || null === $tiers->anonymiseLe);
    }

    /**
     * Crée un proche depuis le formulaire (champs `proche_nom`, `proche_prenom`,
     * `proche_informee`, `proche_confirmer_doublon`).
     *
     * @param array<string, mixed> $saisie
     *
     * @return array{0: ?int, 1: array<string, string>, 2: list<array{id: int, nom: string}>} tiers créé, erreurs (préfixées proche_), doublons
     */
    public function creerRapide(array $saisie, Utilisateur $auteur): array
    {
        $qualite = $this->qualite();
        [$tiers, $erreurs, $doublons] = $this->gestionTiers->creer([
            'type' => 'personne',
            'nom' => $saisie['proche_nom'] ?? null,
            'prenom' => $saisie['proche_prenom'] ?? null,
            'informee' => $saisie['proche_informee'] ?? null,
            'confirmer_doublon' => $saisie['proche_confirmer_doublon'] ?? null,
            'qualites' => null === $qualite ? [] : [(string) $qualite],
        ], $auteur);
        if (null === $tiers) {
            $prefixees = [];
            foreach ($erreurs as $champ => $cle) {
                $prefixees['proche_'.$champ] = $cle;
            }

            return [null, $prefixees, $doublons];
        }

        return [$tiers->id, [], []];
    }

    public function nom(int $tiersId): ?string
    {
        return $this->tiers->nomDe($tiersId);
    }

    /**
     * Tiers proposés comme destinataire d'une sortie (tous les tiers non anonymisés).
     *
     * @return list<array{valeur: string, libelle: string}>
     */
    public function tousLesTiers(?int $inclure = null): array
    {
        return $this->tiers->choix($inclure);
    }
}
