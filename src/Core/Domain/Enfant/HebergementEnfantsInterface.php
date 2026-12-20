<?php

declare(strict_types=1);

namespace Blobora\Core\Domain\Enfant;

use Blobora\Core\Domain\Securite\Utilisateur;

/**
 * Hébergement de l'enfant jour par jour (ADR 0061) : contrat du noyau en lecture
 * seule. L'implémentation neutre (AucunHebergementEnfants) ne connaît aucun jour ;
 * un module (garde alternée…) la remplace dans services(). Le contrat expose un
 * résultat par jour, jamais les règles de garde qui le produisent.
 *
 * Visibilité identique à EnfantsInterface : un enfant non visible du compte
 * donne une liste vide. Le consommateur n'affiche rien quand disponible() est
 * faux et ignore une erreur du fournisseur.
 */
interface HebergementEnfantsInterface
{
    /** Un module fournit-il l'hébergement ? */
    public function disponible(): bool;

    /**
     * Jours connus entre $du et $au inclus, triés par date, au plus un par jour.
     * Les jours inconnus sont absents.
     *
     * @return list<HebergementJour>
     */
    public function hebergements(Utilisateur $compte, int $enfantId, \DateTimeImmutable $du, \DateTimeImmutable $au): array;
}
