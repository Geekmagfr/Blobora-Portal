<?php

declare(strict_types=1);

namespace Blobora\Modules\Coffre_jouets\Http;

use Blobora\Core\Domain\Securite\Policy;
use Blobora\Core\Http\Controller\ControleurAbstrait;
use Blobora\Core\Kernel\Http\HttpException;
use Blobora\Core\Kernel\Http\Request;
use Blobora\Core\Service\PhotoService;
use Blobora\Modules\Coffre_jouets\Domain\CodePublic;
use Blobora\Modules\Coffre_jouets\Infrastructure\JouetDepot;
use Blobora\Modules\Coffre_jouets\Permissions;
use Blobora\Modules\Coffre_jouets\Service\GestionJouets;

/** Outils communs des écrans du Coffre à jouets : montants visibles, sélection, miniatures. */
abstract class ControleurCoffre extends ControleurAbstrait
{
    public function __construct(
        protected readonly Policy $policy,
        protected readonly PhotoService $photos,
        protected readonly JouetDepot $jouets,
    ) {
    }

    /** Sans `coffre_jouets.montants`, aucun montant ne sort du serveur (SPECIFICATION §5). */
    protected function montants(Request $requete): bool
    {
        return $this->policy->autorise($this->utilisateur($requete), Permissions::MONTANTS);
    }

    /** @return array<string, mixed> */
    protected function trouver(string $code): array
    {
        return $this->jouets->parCode($code) ?? throw HttpException::introuvable();
    }

    /**
     * Codes de jouets choisis (`j[]`).
     *
     * @return list<string>
     */
    protected static function codes(Request $requete): array
    {
        $brut = $requete->post('j', $requete->query('j', []));
        $codes = \is_array($brut) ? $brut : [];

        return array_values(array_unique(array_filter($codes, static fn (mixed $c): bool => \is_string($c) && CodePublic::valide($c))));
    }

    protected static function texte(Request $requete, string $champ, int $max = 500): ?string
    {
        $valeur = $requete->post($champ);

        return \is_string($valeur) && '' !== trim($valeur) ? mb_substr(trim($valeur), 0, $max) : null;
    }

    /**
     * Miniatures principales des jouets listés.
     *
     * @param list<array<string, mixed>> $jouets
     *
     * @return array<int, string> identifiant => uuid
     */
    protected function miniatures(array $jouets): array
    {
        return $this->photos->principales(GestionJouets::TYPE, array_map(static fn (array $j): int => (int) $j['id'], $jouets));
    }
}
