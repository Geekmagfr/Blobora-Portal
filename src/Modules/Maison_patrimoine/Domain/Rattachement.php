<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Domain;

/** Fiche qui porte une intervention : un équipement ou un chantier, jamais les deux (SPECIFICATION §6). */
final readonly class Rattachement
{
    private function __construct(
        private bool $equipement,
        public int $id,
        public string $code,
        public string $nom,
    ) {
    }

    /** @param array<string, mixed> $e */
    public static function equipement(array $e): self
    {
        return new self(true, (int) $e['id'], (string) $e['code'], (string) $e['nom']);
    }

    /** @param array<string, mixed> $c */
    public static function chantier(array $c): self
    {
        return new self(false, (int) $c['id'], (string) $c['code'], (string) $c['titre']);
    }

    public function estEquipement(): bool
    {
        return $this->equipement;
    }

    public function colonne(): string
    {
        return $this->equipement ? 'equipement_id' : 'chantier_id';
    }

    public function adresse(string $suite = ''): string
    {
        return '/maison-patrimoine/'.($this->equipement ? 'equipements' : 'chantiers').'/'.$this->code.$suite;
    }
}
