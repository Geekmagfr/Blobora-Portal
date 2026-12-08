<?php

declare(strict_types=1);

namespace Blobora\Modules\Wiki\BookStack;

/** Résultat de l'essai de connexion à l'API de BookStack, avec le message à afficher. */
enum ResultatEssai: string
{
    case Reussi = 'reussi';
    case JetonRefuse = 'jeton_refuse';
    case DroitsInsuffisants = 'droits_insuffisants';
    case PasBookStack = 'pas_bookstack';
    case Injoignable = 'injoignable';
    case Erreur = 'erreur';

    /**
     * 401 : jeton inconnu ou faux. 403 : jeton valable, mais son rôle n'a pas
     * la permission « Accéder à l'API du système ». 200 sans liste « data » :
     * autre chose que BookStack répond à cette adresse.
     */
    public static function depuisStatut(int $statut, string $corps): self
    {
        if (200 === $statut) {
            $donnees = json_decode($corps, true);

            return \is_array($donnees) && \array_key_exists('data', $donnees) && \is_array($donnees['data']) ? self::Reussi : self::PasBookStack;
        }

        return match (true) {
            0 === $statut => self::Injoignable,
            401 === $statut => self::JetonRefuse,
            403 === $statut => self::DroitsInsuffisants,
            404 === $statut => self::PasBookStack,
            default => self::Erreur,
        };
    }

    public function message(): string
    {
        return 'wiki.essai.'.$this->value;
    }
}
