<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Http;

use Blobora\Core\Domain\Securite\Policy;
use Blobora\Core\Http\Controller\ControleurAbstrait;
use Blobora\Core\Kernel\Http\HttpException;
use Blobora\Core\Kernel\Http\Request;
use Blobora\Core\Service\OperationRefusee;
use Blobora\Modules\Maison_patrimoine\Infrastructure\ChantierDepot;
use Blobora\Modules\Maison_patrimoine\Permissions;

/** Outils communs des écrans du module : chantier de l'adresse, droit de voir les montants, saisie à réafficher. */
abstract class ControleurMaison extends ControleurAbstrait
{
    public function __construct(
        protected readonly Policy $policy,
        protected readonly ChantierDepot $chantiers,
    ) {
    }

    /** Sans `maison_patrimoine.finances`, aucun montant ne sort du serveur (SPECIFICATION §13). */
    protected function finances(Request $requete): bool
    {
        return $this->policy->autorise($this->utilisateur($requete), Permissions::FINANCES);
    }

    /** @return array<string, mixed> chantier hors corbeille */
    protected function chantier(string $code): array
    {
        return $this->chantiers->parCode($code) ?? throw HttpException::introuvable();
    }

    protected static function adresse(string $code, string $suite = ''): string
    {
        return '/maison-patrimoine/chantiers/'.$code.$suite;
    }

    /**
     * Écriture refusée parce que la fiche vient de partir à la corbeille : 404, comme si elle
     * l'était déjà à l'ouverture de la page.
     *
     * @template T
     *
     * @param callable(): T $ecriture
     *
     * @return T
     */
    protected static function surFiche(callable $ecriture): mixed
    {
        try {
            return $ecriture();
        } catch (OperationRefusee) {
            throw HttpException::introuvable();
        }
    }

    /** @return array<string, mixed> saisie réaffichée après une erreur */
    protected static function saisie(Request $requete): array
    {
        return array_map(static fn (mixed $v): mixed => \is_array($v) ? array_map(static fn (mixed $x): mixed => \is_scalar($x) ? (string) $x : $x, $v) : (\is_scalar($v) ? (string) $v : ''), $requete->toutPost());
    }
}
