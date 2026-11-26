<?php

declare(strict_types=1);

namespace PortailAsso\Core\Kernel\Module;

/**
 * Une ligne « À faire » de l'accueil (ADR 0026) : une pastille (étiquette),
 * un texte (clé de traduction et paramètres, déjà échappés par Twig) et un lien
 * vers la page où agir.
 */
final readonly class ElementAFaire
{
    /** @param array<string, string|int> $parametres */
    public function __construct(
        public Urgence $urgence,
        public string $etiquette,
        public string $libelle,
        public array $parametres,
        public string $url,
        public string $action,
    ) {
    }
}
