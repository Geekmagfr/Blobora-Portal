<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Stock\Service;

use PortailAsso\Core\Domain\Securite\Utilisateur;
use PortailAsso\Core\Infrastructure\Persistence\ListeDepot;
use PortailAsso\Core\Kernel\Traducteur;
use PortailAsso\Modules\Stock\Domain\Famille;
use PortailAsso\Modules\Stock\Domain\ReglesObjet;
use PortailAsso\Modules\Stock\Infrastructure\CategorieDepot;
use PortailAsso\Modules\Stock\Infrastructure\LieuDepot;
use PortailAsso\Modules\Stock\Infrastructure\ObjetDepot;

/**
 * Ajout rapide (phase 29, ADR 0027) : aucun champ n'est obligatoire à l'ajout
 * d'un objet ou d'une pièce. Ce service remplit ce que le bénévole a laissé vide
 * par des valeurs qui disent la vérité — état « À vérifier », destination
 * « Indéterminée », catégorie « Autre » — et signale la fiche « à compléter ».
 * Les mêmes valeurs préremplissent le formulaire, pour qu'on les voie avant
 * d'enregistrer.
 *
 * Seule exception, vérifiée ensuite par GestionObjets : un objet confié exige
 * son propriétaire (on doit savoir à qui le rendre).
 */
final class SaisieRapide
{
    public const ETAT_A_VERIFIER = 'a_verifier';

    public function __construct(
        private readonly ListeDepot $listes,
        private readonly CategorieDepot $categories,
        private readonly LieuDepot $lieux,
        private readonly ObjetDepot $objets,
        private readonly Traducteur $traducteur,
    ) {
    }

    /**
     * Valeurs proposées dans le formulaire d'un nouvel objet.
     *
     * @return array<string, string>
     */
    public function valeursObjet(Utilisateur $auteur): array
    {
        return array_map(static fn (?int $id): string => null === $id ? '' : (string) $id, [
            'etat' => $this->valeur('stock.etat', self::ETAT_A_VERIFIER),
            'destination' => $this->valeur('stock.destination', 'indeterminee'),
            'mode_entree' => $this->valeur('stock.mode_entree', 'don'),
            'lieu' => $this->lieuParDefaut($auteur),
        ]) + ['date_entree' => (new \DateTimeImmutable('today'))->format('Y-m-d')];
    }

    /**
     * Complète la saisie d'un objet ; la catégorie reste choisie si elle l'a été.
     *
     * @param array<string, mixed> $saisie
     *
     * @return array{0: array<string, mixed>, 1: bool} saisie complétée, fiche à compléter
     */
    public function completerObjet(Famille $famille, array $saisie, Utilisateur $auteur, bool $nouveauLieu): array
    {
        $vide = static fn (string $champ): bool => !\is_string($saisie[$champ] ?? null) || '' === trim($saisie[$champ]);
        $aCompleter = false;
        if ($vide('categorie')) {
            $categorie = $this->categorieParDefaut($famille->id);
            $saisie['categorie'] = null === $categorie ? '' : (string) $categorie;
            $aCompleter = true;
        }
        foreach ($this->valeursObjet($auteur) as $champ => $valeur) {
            if ('lieu' === $champ && $nouveauLieu) {
                continue;
            }
            if ($vide($champ)) {
                $saisie[$champ] = $valeur;
                $aCompleter = $aCompleter || 'etat' === $champ;
            }
        }
        $etat = $this->listes->valeurParCode('stock.etat', self::ETAT_A_VERIFIER);
        $aCompleter = $aCompleter || (null !== $etat && (string) $etat->id === $saisie['etat']);
        if ($vide('designation')) {
            // Construite avec ce qu'on sait ; « à décrire » seulement si l'on ne sait rien.
            $saisie['designation'] = $this->designation($famille, $saisie);
            $aCompleter = $aCompleter || $saisie['designation'] === $this->traducteur->t('stock.ajout_rapide.a_decrire', ['famille' => $famille->libelle]);
        }

        return [$saisie, $aCompleter];
    }

    /**
     * Désignation d'un objet dont le champ est resté vide (création ou correction).
     *
     * @param array<string, mixed> $saisie
     */
    public function designation(Famille $famille, array $saisie): string
    {
        $categorie = \is_string($saisie['categorie'] ?? null) && ctype_digit($saisie['categorie']) ? $this->categories->parId((int) $saisie['categorie']) : null;
        $texte = static fn (string $c): ?string => \is_string($saisie[$c] ?? null) ? $saisie[$c] : null;

        return ReglesObjet::designationAuto($famille->libelle, null === $categorie || 'autre' === $categorie->code || $categorie->familleId !== $famille->id ? null : $categorie->libelle,
            $texte('marque'), $texte('modele'), $texte('couleur'), $this->traducteur->t('stock.ajout_rapide.a_decrire', ['famille' => $famille->libelle]));
    }

    /**
     * Valeurs proposées dans le formulaire d'une nouvelle pièce.
     *
     * @return array<string, string>
     */
    public function valeursArticle(Utilisateur $auteur): array
    {
        return array_map(static fn (?int $id): string => null === $id ? '' : (string) $id, [
            'categorie' => $this->valeur('stock.categorie_article', 'autre'),
            'unite' => $this->valeur('stock.unite', 'piece'),
            'lieu_initial' => $this->lieuParDefaut($auteur),
        ]) + ['etat' => 'neuf', 'quantite_initiale' => '1'];
    }

    /**
     * @param array<string, mixed> $saisie
     *
     * @return array{0: array<string, mixed>, 1: bool} saisie complétée, fiche à compléter
     */
    public function completerArticle(array $saisie, Utilisateur $auteur): array
    {
        $vide = static fn (string $champ): bool => !\is_string($saisie[$champ] ?? null) || '' === trim($saisie[$champ]);
        $aCompleter = false;
        foreach ($this->valeursArticle($auteur) as $champ => $valeur) {
            if ('quantite_initiale' === $champ || 'lieu_initial' === $champ) {
                continue; // Sans quantité saisie, la pièce est créée sans stock (comme avant).
            }
            if ($vide($champ)) {
                $saisie[$champ] = $valeur;
                $aCompleter = $aCompleter || 'categorie' === $champ;
            }
        }
        if (!$vide('quantite_initiale') && $vide('lieu_initial')) {
            $saisie['lieu_initial'] = $this->valeursArticle($auteur)['lieu_initial'];
        }
        if ($vide('designation')) {
            $categorie = \is_string($saisie['categorie'] ?? null) && ctype_digit($saisie['categorie']) ? $this->listes->valeur((int) $saisie['categorie']) : null;
            $morceaux = array_filter([
                null === $categorie || 'autre' === $categorie->code ? null : $categorie->libelle,
                \is_string($saisie['marque'] ?? null) ? trim($saisie['marque']) : null,
                \is_string($saisie['reference'] ?? null) ? trim($saisie['reference']) : null,
            ], static fn (?string $m): bool => null !== $m && '' !== $m);
            $saisie['designation'] = [] === $morceaux ? $this->traducteur->t('stock.ajout_rapide.piece_a_decrire') : mb_substr(implode(' ', $morceaux), 0, 200);
            $aCompleter = $aCompleter || [] === $morceaux;
        }

        return [$saisie, $aCompleter];
    }

    /**
     * Lieu proposé : celui du dernier objet enregistré par ce bénévole, sinon le
     * premier lieu actif de type « atelier », sinon le premier lieu actif.
     */
    public function lieuParDefaut(Utilisateur $auteur): ?int
    {
        $actifs = array_values(array_filter($this->lieux->tous(), static fn ($l): bool => $l->actif));
        $dernier = $this->objets->dernierLieuDe($auteur->id);
        foreach ($actifs as $lieu) {
            if ($lieu->id === $dernier) {
                return $lieu->id;
            }
        }
        $atelier = $this->valeur('stock.type_lieu', 'atelier');
        foreach ($actifs as $lieu) {
            if ($lieu->typeId === $atelier) {
                return $lieu->id;
            }
        }

        return $actifs[0]->id ?? null;
    }

    private function categorieParDefaut(int $familleId): ?int
    {
        $premiere = null;
        foreach ($this->categories->deLaFamille($familleId) as $categorie) {
            if (!$categorie->actif) {
                continue;
            }
            if ('autre' === $categorie->code) {
                return $categorie->id;
            }
            $premiere ??= $categorie->id;
        }

        return $premiere;
    }

    /** Valeur active d'une liste par son code ; à défaut (désactivée par un gestionnaire), la première valeur active. */
    private function valeur(string $liste, string $code): ?int
    {
        $valeur = $this->listes->valeurParCode($liste, $code);
        if (null !== $valeur && $valeur->actif) {
            return $valeur->id;
        }

        return $this->listes->valeursActives($liste)[0]->id ?? null;
    }
}
