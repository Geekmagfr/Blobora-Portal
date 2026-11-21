<?php

declare(strict_types=1);

namespace PortailAsso\Core\Service;

use PortailAsso\Core\Domain\Champ\CibleChampsInterface;
use PortailAsso\Core\Domain\Champ\DefinitionChamp;
use PortailAsso\Core\Domain\Champ\Rendu;
use PortailAsso\Core\Domain\Champ\TypeChamp;
use PortailAsso\Core\Domain\Champ\Validateur;
use PortailAsso\Core\Domain\Securite\Utilisateur;
use PortailAsso\Core\Infrastructure\Persistence\ChampDepot;
use PortailAsso\Core\Infrastructure\Persistence\JournalWriter;
use PortailAsso\Core\Infrastructure\Persistence\TiersDepot;

/**
 * Service offert aux modules pour les valeurs des champs personnalisés de leurs
 * fiches (SPECIFICATION.md §7.1) : validation, journal, consultation, formulaire,
 * export et recherche. Les valeurs restent dans la table du module ; ce service
 * ne lit que les définitions et les tiers.
 */
final class ChampsPersonnalises
{
    public function __construct(
        private readonly ChampDepot $definitions,
        private readonly TiersDepot $tiers,
        private readonly JournalWriter $journal,
    ) {
    }

    /** @return list<DefinitionChamp> champs actifs qui s'appliquent à une fiche */
    public function pour(CibleChampsInterface $cible, ?int $familleId = null, ?int $categorieId = null): array
    {
        return $this->definitions->pour($cible->code(), $familleId, $categorieId);
    }

    /** @return list<DefinitionChamp> champs actifs d'une famille, quelle que soit la catégorie */
    public function pourFamille(CibleChampsInterface $cible, ?int $familleId): array
    {
        return $this->definitions->pourFamille($cible->code(), $familleId);
    }

    /** @return list<DefinitionChamp> champs actifs filtrables (colonne `cp_<code>` à jour) */
    public function filtrables(CibleChampsInterface $cible, ?int $familleId = null): array
    {
        return array_values(array_filter($this->definitions->pourFamille($cible->code(), $familleId), static fn (DefinitionChamp $d): bool => $d->filtrable && $d->type->estFiltrable()));
    }

    /**
     * Champs personnalisés montrés en consultation publique : actifs, marqués
     * « visible en public », d'un type publiable (jamais tiers ni lieu). La
     * portée (famille, catégorie) reste à appliquer fiche par fiche (sAppliqueA).
     *
     * @return list<DefinitionChamp>
     */
    public function publics(CibleChampsInterface $cible): array
    {
        if (!$cible->publiable()) {
            return [];
        }

        return array_values(array_filter($this->definitions->personnalises($cible->code()), static fn (DefinitionChamp $d): bool => $d->actif && $d->public && $d->type->estPubliable()));
    }

    /**
     * Visibilité publique des champs fixes de la cible (champs système).
     *
     * @return array<string, bool> code => visible en public
     */
    public function systemesPublics(CibleChampsInterface $cible): array
    {
        $publics = [];
        foreach ($this->definitions->tous($cible->code()) as $d) {
            if ($d->systeme) {
                $publics[$d->code] = $cible->publiable() && $d->public;
            }
        }

        return $publics;
    }

    /**
     * Valeurs publiques d'une fiche, mises en forme comme à l'écran.
     *
     * @param list<DefinitionChamp> $definitions champs publics (publics())
     * @param array<string, mixed> $valeurs
     *
     * @return list<array{code: string, libelle: string, valeur: string}>
     */
    public static function valeursPubliques(array $definitions, ?int $familleId, ?int $categorieId, array $valeurs): array
    {
        $lignes = [];
        foreach ($definitions as $d) {
            if (!$d->type->estPubliable() || !$d->sAppliqueA($familleId, $categorieId)) {
                continue;
            }
            $texte = Rendu::texte($d, $valeurs[$d->code] ?? null, static fn (): ?string => null);
            if (null !== $texte) {
                $lignes[] = ['code' => $d->code, 'libelle' => $d->libelle, 'valeur' => $texte];
            }
        }

        return $lignes;
    }

    /** @return list<DefinitionChamp> champs actifs de la cible, pour l'export */
    public function actifs(CibleChampsInterface $cible): array
    {
        return array_values(array_filter($this->definitions->personnalises($cible->code()), static fn (DefinitionChamp $d): bool => $d->actif));
    }

    /**
     * Valide la saisie (`cp[code]` du formulaire) et la fusionne avec les valeurs enregistrées.
     *
     * @param list<DefinitionChamp> $definitions
     * @param array<string, mixed> $actuelles
     *
     * @return array{0: array<string, mixed>, 1: array<string, string>} valeurs, erreurs indexées « cp_<code> »
     */
    public function valider(CibleChampsInterface $cible, array $definitions, mixed $saisie, array $actuelles): array
    {
        $saisie = \is_array($saisie) ? array_filter($saisie, 'is_string', ARRAY_FILTER_USE_KEY) : [];
        [$valeurs, $erreurs] = Validateur::valider($definitions, $saisie, $actuelles, function (TypeChamp $type, int $id, bool $actuel) use ($cible): bool {
            if (TypeChamp::Lieu === $type) {
                return $cible->lieuValide($id, $actuel);
            }
            $tiers = $this->tiers->parId($id);

            return null !== $tiers && ($actuel || !$tiers->estAnonymise());
        });
        $cles = [];
        foreach ($erreurs as $code => $erreur) {
            $cles['cp_'.$code] = $erreur;
        }

        return [$valeurs, $cles];
    }

    /**
     * Journalise chaque champ personnalisé modifié (« cp.code », valeurs lisibles,
     * libellé du champ en contexte), dans la transaction de l'appelant.
     *
     * @param array<string, mixed> $anciennes
     * @param array<string, mixed> $nouvelles
     */
    public function journaliser(?Utilisateur $auteur, string $entiteType, int $entiteId, ?string $entiteCode, CibleChampsInterface $cible, array $anciennes, array $nouvelles): void
    {
        foreach ($this->definitions->personnalises($cible->code()) as $d) {
            $avant = $anciennes[$d->code] ?? null;
            $apres = $nouvelles[$d->code] ?? null;
            if ($avant === $apres) {
                continue;
            }
            $this->journal->ecrire($auteur, $entiteType, 'modification', [
                'entite_id' => $entiteId,
                'entite_code' => $entiteCode,
                'champ' => 'cp.'.$d->code,
                'ancienne' => Rendu::journal($d, $avant, $this->libelles($cible)),
                'nouvelle' => Rendu::journal($d, $apres, $this->libelles($cible)),
                'contexte' => ['champ_perso' => $d->libelle],
            ]);
        }
    }

    /**
     * Valeurs à montrer sur la fiche : champs actifs qui s'appliquent et sont renseignés.
     *
     * @param list<DefinitionChamp> $definitions
     * @param array<string, mixed> $valeurs
     *
     * @return list<array{definition: DefinitionChamp, texte: string, lien: ?string, code_tiers: ?string}>
     */
    public function affichage(CibleChampsInterface $cible, array $definitions, array $valeurs): array
    {
        $lignes = [];
        foreach ($definitions as $d) {
            $texte = Rendu::texte($d, $valeurs[$d->code] ?? null, $this->libelles($cible));
            if (null === $texte) {
                continue;
            }
            $valeur = $valeurs[$d->code];
            $lignes[] = [
                'definition' => $d,
                'texte' => $texte,
                'lien' => match (true) {
                    TypeChamp::Url === $d->type => $texte,
                    TypeChamp::Tiers === $d->type && \is_int($valeur) => '/tiers/'.$valeur,
                    default => null,
                },
                'code_tiers' => TypeChamp::Tiers === $d->type && \is_int($valeur) ? 'T-'.$valeur : null,
            ];
        }

        return $lignes;
    }

    /**
     * Valeurs telles qu'un formulaire les présente (chaînes, ou liste pour la sélection multiple).
     *
     * @param list<DefinitionChamp> $definitions
     * @param array<string, mixed> $valeurs valeurs enregistrées
     * @param mixed $saisie saisie renvoyée après une erreur (prioritaire)
     *
     * @return array<string, string|list<string>>
     */
    public function pourFormulaire(array $definitions, array $valeurs, mixed $saisie = null): array
    {
        $saisie = \is_array($saisie) ? $saisie : null;
        $resultat = [];
        foreach ($definitions as $d) {
            $brut = null === $saisie ? ($valeurs[$d->code] ?? null) : ($saisie[$d->code] ?? null);
            if (TypeChamp::Multi === $d->type) {
                $resultat[$d->code] = \is_array($brut) ? array_values(array_filter($brut, 'is_string')) : [];
                continue;
            }
            $texte = match (true) {
                null === $brut => '',
                null === $saisie && $d->type->estNumerique() => str_replace('.', ',', Rendu::texte($d, $brut, static fn (): ?string => null, true) ?? ''),
                null === $saisie && TypeChamp::DateHeure === $d->type && \is_string($brut) => str_replace(' ', 'T', $brut),
                \is_scalar($brut) => (string) $brut,
                default => '',
            };
            $resultat[$d->code] = $texte;
        }

        return $resultat;
    }

    /**
     * Colonnes d'export : libellé => texte, pour les champs donnés.
     *
     * @param list<DefinitionChamp> $definitions
     * @param array<string, mixed> $valeurs
     *
     * @return list<string>
     */
    public function export(CibleChampsInterface $cible, array $definitions, array $valeurs): array
    {
        return array_map(fn (DefinitionChamp $d): string => (string) Rendu::journal($d, $valeurs[$d->code] ?? null, $this->libelles($cible)), $definitions);
    }

    /**
     * @param list<DefinitionChamp> $definitions
     * @param array<string, mixed> $valeurs
     */
    public function texteRecherche(array $definitions, array $valeurs): string
    {
        return Rendu::texteRecherche($definitions, $valeurs);
    }

    /**
     * Valeurs JSON d'une colonne `champs_perso` lue en base.
     *
     * @return array<string, mixed>
     */
    public static function decoder(mixed $json): array
    {
        $valeurs = \is_string($json) && '' !== $json ? json_decode($json, true) : null;

        return \is_array($valeurs) ? array_filter($valeurs, 'is_string', ARRAY_FILTER_USE_KEY) : [];
    }

    /** @param array<string, mixed> $valeurs */
    public static function encoder(array $valeurs): ?string
    {
        return [] === $valeurs ? null : json_encode($valeurs, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION);
    }

    /** @return \Closure(TypeChamp, int): ?string */
    private function libelles(CibleChampsInterface $cible): \Closure
    {
        return fn (TypeChamp $type, int $id): ?string => TypeChamp::Lieu === $type ? $cible->libelleLieu($id) : $this->tiers->nomDe($id);
    }
}
