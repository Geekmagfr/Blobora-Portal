<?php

declare(strict_types=1);

namespace PortailAsso\Core\Service;

use PortailAsso\Core\Domain\Securite\Utilisateur;
use PortailAsso\Core\Http\Middleware\ConsultationPubliqueMiddleware;
use PortailAsso\Core\Infrastructure\Persistence\ParametreDepot;
use PortailAsso\Core\Kernel\Http\Request;

/**
 * Réglages de la consultation publique (SPECIFICATION.md §18), lus et écrits
 * dans `parametres` (chaque changement est journalisé par ParametreDepot).
 * Désactivée par défaut : rien n'est public tant qu'un administrateur ne l'a pas activée.
 */
final class ConsultationPublique
{
    public const ACTIF = 'public.actif';

    public const ORIGINES = 'public.origines_cors';

    public const CONTACT = 'public.texte_contact';

    public const INDEXATION = 'public.indexation';

    public const PUBLICATIONS = 'public.publications';

    public function __construct(private readonly ParametreDepot $parametres)
    {
    }

    public function actif(): bool
    {
        try {
            return true === $this->parametres->lire(self::ACTIF, false);
        } catch (\PDOException) {
            return false;
        }
    }

    public function texteContact(): string
    {
        $texte = $this->parametres->lire(self::CONTACT, '');

        return \is_string($texte) ? $texte : '';
    }

    /** Les moteurs de recherche peuvent-ils indexer les pages publiques ? Non par défaut. */
    public function indexation(): bool
    {
        return true === $this->parametres->lire(self::INDEXATION, false);
    }

    /** @return list<string> origines autorisées par le CORS de l'API publique */
    public function origines(): array
    {
        $origines = $this->parametres->lire(self::ORIGINES, []);

        return \is_array($origines) ? array_values(array_filter($origines, 'is_string')) : [];
    }

    public function origineAutorisee(string $origine): bool
    {
        return '' !== $origine && \in_array(strtolower(rtrim($origine, '/')), $this->origines(), true);
    }

    /**
     * Choix enregistrés d'une publication (ex. destinations publiées), ou ceux par défaut.
     *
     * @param list<string> $parDefaut
     *
     * @return list<string>
     */
    public function choix(string $publication, array $parDefaut): array
    {
        $tous = $this->parametres->lire(self::PUBLICATIONS, []);
        if (!\is_array($tous) || !isset($tous[$publication]) || !\is_array($tous[$publication])) {
            return $parDefaut;
        }

        return array_values(array_filter($tous[$publication], 'is_string'));
    }

    /**
     * @param list<string> $origines
     * @param array<string, list<string>> $choix publication => choix retenus
     */
    public function enregistrer(bool $actif, string $contact, bool $indexation, array $origines, array $choix, Utilisateur $auteur): void
    {
        $this->parametres->ecrire(self::ACTIF, $actif, $auteur);
        $this->parametres->ecrire(self::CONTACT, $contact, $auteur);
        $this->parametres->ecrire(self::INDEXATION, $indexation, $auteur);
        $this->parametres->ecrire(self::ORIGINES, $origines, $auteur);
        $actuels = $this->parametres->lire(self::PUBLICATIONS, []);
        $this->parametres->ecrire(self::PUBLICATIONS, array_merge(\is_array($actuels) ? $actuels : [], $choix), $auteur);
    }

    /**
     * Variable `public` des gabarits qui étendent `public/base.html.twig`.
     *
     * @return array{contact: string, indexation: bool, apercu: bool}
     */
    public function contexteGabarit(Request $requete): array
    {
        return [
            'contact' => $this->texteContact(),
            'indexation' => $this->indexation(),
            'apercu' => true === $requete->attribut(ConsultationPubliqueMiddleware::ATTRIBUT_APERCU),
        ];
    }
}
