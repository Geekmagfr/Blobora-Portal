<?php

declare(strict_types=1);

namespace Blobora\Core\Domain\Environnement;

/**
 * Types d'effet hors du portail que la garde contrôle (environnements.md §5.1).
 * La liste n'est pas fermée : un nouvel effet s'ajoute ici, avec sa ligne dans
 * {@see Politique::modeParDefaut()} ; un module ne crée pas les siens.
 */
enum Effet: string
{
    /** Tout courriel envoyé par le service de courriel du noyau. */
    case Courriel = 'courriel';

    /** Toute écriture vers une application tierce : Paheko, Talk, futures synchronisations. */
    case ServiceExterne = 'service_externe';

    /** Pièce numérotée, reçu, attestation : document à valeur comptable, fiscale ou légale. */
    case DocumentOfficiel = 'document_officiel';

    /** Pages indexables par les moteurs de recherche. */
    case IndexationPublique = 'indexation_publique';

    public function libelle(): string
    {
        return 'core.environnement.effets.'.$this->value;
    }
}
