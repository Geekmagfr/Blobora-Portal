<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Stock\Domain;

/**
 * Saisie d'un objet validée et normalisée par ReglesObjet (textes rognés, vides
 * en null, prix « 120.50 »). Les identifiants restent à contrôler contre les
 * référentiels par le service.
 */
final readonly class SaisieObjet
{
    public function __construct(
        public int $categorieId,
        public string $designation,
        public ?string $marque,
        public ?string $modele,
        public ?string $couleur,
        public ?string $numeroSerie,
        public ?string $numeroMarquage,
        public ?string $taille,
        public int $etatId,
        public int $destinationId,
        public int $lieuId,
        public \DateTimeImmutable $dateEntree,
        public int $modeEntreeId,
        public ?string $prixVenteEnvisage,
        public ?string $commentaire,
        public ?int $provenanceId = null,
        public ?int $proprietaireId = null,
        /** @var array<string, mixed> valeurs des champs personnalisés, validées par le noyau */
        public array $champsPerso = [],
        /** Valeurs textuelles des champs personnalisés, ajoutées à la recherche. */
        public string $texteChamps = '',
    ) {
    }

    /** @param array<string, mixed> $valeurs */
    public function avecChamps(array $valeurs, string $texte): self
    {
        return new self($this->categorieId, $this->designation, $this->marque, $this->modele, $this->couleur, $this->numeroSerie, $this->numeroMarquage,
            $this->taille, $this->etatId, $this->destinationId, $this->lieuId, $this->dateEntree, $this->modeEntreeId, $this->prixVenteEnvisage, $this->commentaire, $this->provenanceId, $this->proprietaireId, $valeurs, $texte);
    }

    public function avecLieu(int $lieuId): self
    {
        return new self($this->categorieId, $this->designation, $this->marque, $this->modele, $this->couleur, $this->numeroSerie, $this->numeroMarquage,
            $this->taille, $this->etatId, $this->destinationId, $lieuId, $this->dateEntree, $this->modeEntreeId, $this->prixVenteEnvisage, $this->commentaire, $this->provenanceId, $this->proprietaireId, $this->champsPerso, $this->texteChamps);
    }

    /** Le propriétaire n'a de sens que pour un objet confié : le service l'efface sinon. */
    public function avecProprietaire(?int $proprietaireId): self
    {
        return new self($this->categorieId, $this->designation, $this->marque, $this->modele, $this->couleur, $this->numeroSerie, $this->numeroMarquage,
            $this->taille, $this->etatId, $this->destinationId, $this->lieuId, $this->dateEntree, $this->modeEntreeId, $this->prixVenteEnvisage, $this->commentaire, $this->provenanceId, $proprietaireId, $this->champsPerso, $this->texteChamps);
    }

    /** Texte sur lequel porte la recherche (code compris), recalculé à chaque enregistrement. */
    public function texteRecherche(string $code): string
    {
        return implode(' ', array_filter([$code, $this->designation, $this->marque, $this->modele, $this->couleur, $this->numeroSerie, $this->numeroMarquage, $this->taille, $this->commentaire, $this->texteChamps], static fn (?string $v): bool => null !== $v && '' !== $v));
    }
}
