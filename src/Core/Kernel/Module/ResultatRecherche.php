<?php

declare(strict_types=1);

namespace PortailAsso\Core\Kernel\Module;

/**
 * Un résultat de la recherche globale (ADR 0026). `exact` signale que la saisie
 * désigne cette fiche sans ambiguïté (code complet) : s'il est le seul dans ce
 * cas, le portail y conduit directement.
 */
final readonly class ResultatRecherche
{
    public function __construct(
        public string $libelle,
        public string $detail,
        public string $url,
        public bool $exact = false,
    ) {
    }
}
