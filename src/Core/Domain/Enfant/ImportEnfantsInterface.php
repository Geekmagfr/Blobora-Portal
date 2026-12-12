<?php

declare(strict_types=1);

namespace Blobora\Core\Domain\Enfant;

use Blobora\Core\Domain\Securite\Utilisateur;

/**
 * Écriture étroite dans le référentiel commun des enfants (ADR 0057) : sert à un
 * module qui tenait ses propres enfants à les y reprendre (VDE-03). L'implémentation
 * neutre (AucunImportEnfants) refuse tout ; le module qui fournit le référentiel
 * (Famille) la remplace dans services().
 *
 * Le contrat ne vérifie aucune permission : l'appelant n'y recourt que depuis une
 * tâche, une commande ou un écran d'administration qu'il protège lui-même. Chaque
 * écriture est journalisée par le référentiel ; l'appelant l'enveloppe dans sa
 * propre transaction s'il écrit aussi de son côté (Connexion::transaction s'imbrique).
 */
interface ImportEnfantsInterface
{
    /** Un module fournit-il le référentiel ? */
    public function disponible(): bool;

    /**
     * Enfant existant (hors corbeille) qui correspond : même prénom, sans tenir compte
     * de la casse, des accents ni des espaces ; même date de naissance (ou toutes deux
     * inconnues ; une date fournie mais invalide ne correspond à rien) ; au moins un
     * compte en commun. Le plus ancien s'il y en a plusieurs.
     *
     * @param list<int> $comptes
     *
     * @throws ImportRefuse sans référentiel
     */
    public function chercher(string $prenom, ?string $dateNaissance, array $comptes): ?int;

    /**
     * Crée l'enfant avec ses comptes rattachés et rend son identifiant.
     *
     * @param ?Utilisateur $auteur null pour une tâche planifiée
     *
     * @throws ImportRefuse données invalides ou sans référentiel
     */
    public function creer(EnfantAImporter $enfant, ?Utilisateur $auteur): int;

    /**
     * Ajoute à un enfant existant les comptes qui lui manquent, sans en retirer aucun.
     *
     * @param list<int> $comptes
     * @param ?Utilisateur $auteur null pour une tâche planifiée
     *
     * @return list<int> comptes réellement ajoutés
     *
     * @throws ImportRefuse enfant introuvable ou sans référentiel
     */
    public function rattacher(int $id, array $comptes, ?Utilisateur $auteur): array;
}
