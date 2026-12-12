<?php

declare(strict_types=1);

namespace Blobora\Modules\Famille\Service;

use Blobora\Core\Domain\Enfant\EnfantAImporter;
use Blobora\Core\Domain\Enfant\ImportEnfantsInterface;
use Blobora\Core\Domain\Enfant\ImportRefuse;
use Blobora\Core\Domain\Securite\Utilisateur;
use Blobora\Core\Infrastructure\Persistence\Connexion;
use Blobora\Core\Infrastructure\Persistence\JournalWriter;
use Blobora\Core\Infrastructure\Persistence\UtilisateurDepot;
use Blobora\Modules\Famille\Domain\Palette;
use Blobora\Modules\Famille\Domain\Visibilite;
use Blobora\Modules\Famille\Infrastructure\EnfantDepot;

/**
 * Reprise d'enfants tenus par un autre module (ADR 0057, CORE-66) : Famille remplace
 * l'implémentation neutre du noyau. Mêmes règles de saisie que la fiche (prénom,
 * date de naissance, palette) ; les comptes inexistants ou anonymisés sont ignorés.
 * Le journal désigne l'enfant par « E-12 », sans prénom ni date de naissance.
 */
final class ImportEnfantsFamille implements ImportEnfantsInterface
{
    public function __construct(
        private readonly EnfantDepot $enfants,
        private readonly UtilisateurDepot $utilisateurs,
        private readonly Connexion $connexion,
        private readonly JournalWriter $journal,
    ) {
    }

    public function disponible(): bool
    {
        return true;
    }

    public function chercher(string $prenom, ?string $dateNaissance, array $comptes): ?int
    {
        $cle = self::normaliser($prenom);
        $naissance = self::date($dateNaissance);
        // Une date fournie mais invalide n'est pas une date inconnue : aucun rapprochement.
        if ('' === $cle || [] === $comptes || (null === $naissance && !self::absente($dateNaissance))) {
            return null;
        }
        foreach ($this->enfants->memeNaissance($naissance) as $candidat) {
            if (self::normaliser($candidat['prenom']) === $cle && [] !== array_intersect($comptes, $this->enfants->rattaches($candidat['id']))) {
                return $candidat['id'];
            }
        }

        return null;
    }

    public function creer(EnfantAImporter $enfant, ?Utilisateur $auteur): int
    {
        $prenom = trim(preg_replace('/\s+/u', ' ', $enfant->prenom) ?? '');
        if ('' === $prenom || mb_strlen($prenom) > GestionEnfants::PRENOM_MAX) {
            throw new ImportRefuse('famille.import.erreurs.prenom');
        }
        $naissance = self::date($enfant->dateNaissance);
        if (null === $naissance && !self::absente($enfant->dateNaissance)) {
            throw new ImportRefuse('famille.import.erreurs.naissance');
        }
        $couleur = null === $enfant->couleur ? null : strtolower(trim($enfant->couleur));
        if (null !== $couleur && !Palette::valide($couleur)) {
            throw new ImportRefuse('famille.import.erreurs.couleur');
        }

        return $this->connexion->transaction(function () use ($enfant, $auteur, $prenom, $naissance, $couleur): int {
            $couleur ??= Palette::suggerer($this->enfants->couleursUtilisees());
            $comptes = $this->comptesValides($enfant->comptes);
            $id = $this->enfants->importer($prenom, $naissance, $couleur, $enfant->actif, $enfant->corbeille, $enfant->isDemo, $auteur?->id);
            $this->enfants->definirRattachements($id, $comptes);
            $this->journal->ecrire($auteur, GestionEnfants::TYPE, 'import', ['entite_id' => $id, 'entite_code' => Visibilite::code($id),
                'contexte' => ['comptes' => $comptes, 'corbeille' => null !== $enfant->corbeille]]);

            return $id;
        });
    }

    public function rattacher(int $id, array $comptes, ?Utilisateur $auteur): array
    {
        return $this->connexion->transaction(function () use ($id, $comptes, $auteur): array {
            $actuels = $this->enfants->parId($id)['rattaches'] ?? throw new ImportRefuse('famille.import.erreurs.introuvable');
            $ajoutes = array_values(array_diff($this->comptesValides($comptes), $actuels));
            if ([] === $ajoutes) {
                return [];
            }
            $this->enfants->definirRattachements($id, [...$actuels, ...$ajoutes]);
            $this->journal->ecrire($auteur, GestionEnfants::TYPE, 'rattachements', ['entite_id' => $id, 'entite_code' => Visibilite::code($id),
                'contexte' => ['ajoutes' => $ajoutes, 'retires' => []]]);

            return $ajoutes;
        });
    }

    /** Prénom comparable : minuscules, sans accents, espaces réduits. */
    public static function normaliser(string $prenom): string
    {
        $texte = mb_strtolower(trim(preg_replace('/\s+/u', ' ', $prenom) ?? ''));
        $decompose = class_exists(\Normalizer::class) ? \Normalizer::normalize($texte, \Normalizer::FORM_D) : $texte;

        return (string) preg_replace('/\p{Mn}/u', '', false === $decompose ? $texte : $decompose);
    }

    private static function absente(?string $valeur): bool
    {
        return null === $valeur || '' === trim($valeur);
    }

    /** Date AAAA-MM-JJ valide, pas dans le futur et pas avant 1990 (règles de la fiche), sinon null. */
    private static function date(?string $valeur): ?string
    {
        $valeur = null === $valeur ? '' : trim($valeur);
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $valeur);
        if ('' === $valeur || false === $date || $date->format('Y-m-d') !== $valeur || $valeur > (new \DateTimeImmutable('today'))->format('Y-m-d') || $valeur < '1990-01-01') {
            return null;
        }

        return $valeur;
    }

    /**
     * @param list<int> $comptes
     *
     * @return list<int> comptes existants et non anonymisés, sans doublon
     */
    private function comptesValides(array $comptes): array
    {
        $valides = [];
        foreach (array_unique($comptes) as $compte) {
            $u = $this->utilisateurs->parId($compte);
            if (null !== $u && !$u->estAnonymise()) {
                $valides[] = $compte;
            }
        }

        return $valides;
    }
}
