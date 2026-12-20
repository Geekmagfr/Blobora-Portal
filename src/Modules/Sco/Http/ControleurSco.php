<?php

declare(strict_types=1);

namespace Blobora\Modules\Sco\Http;

use Blobora\Core\Domain\Enfant\Enfant;
use Blobora\Core\Http\Controller\ControleurAbstrait;
use Blobora\Core\Kernel\Http\HttpException;
use Blobora\Core\Kernel\Http\Request;
use Blobora\Core\Kernel\Http\Response;
use Blobora\Core\Kernel\Vues;
use Blobora\Modules\Sco\Infrastructure\InscriptionDepot;
use Blobora\Modules\Sco\Service\EnfantsSco;

/**
 * Outils communs des écrans du module : inscription d'un enfant visible (sinon 404, SPECIFICATION
 * §3.2), invitation quand le référentiel des enfants est absent, saisie à réafficher.
 */
abstract class ControleurSco extends ControleurAbstrait
{
    public function __construct(
        protected readonly Vues $vues,
        protected readonly EnfantsSco $enfants,
        protected readonly InscriptionDepot $inscriptions,
    ) {
    }

    /**
     * Inscription hors corbeille dont l'enfant est visible du compte.
     *
     * @return array{0: array<string, mixed>, 1: Enfant}
     */
    protected function inscription(Request $requete, string $code): array
    {
        $i = $this->inscriptions->parCode($code);
        $enfant = null === $i ? null : $this->enfants->enfant($this->utilisateur($requete), (int) $i['enfant_id']);

        return null === $i || null === $enfant ? throw HttpException::introuvable() : [$i, $enfant];
    }

    protected function enfant(Request $requete, int $id): Enfant
    {
        return $this->enfants->enfant($this->utilisateur($requete), $id) ?? throw HttpException::introuvable();
    }

    /** Sans module Famille (contrat des enfants indisponible), une invitation plutôt qu'une erreur. */
    protected function invitation(Request $requete): ?Response
    {
        return $this->enfants->disponible() ? null : $this->vues->reponse('@sco/invitation.html.twig', [], $requete);
    }

    /**
     * Inscriptions du jour des enfants visibles, pour les listes de choix « enfant ».
     *
     * @return array<string, string> code => « Prénom — niveau classe »
     */
    protected function choixInscriptions(Request $requete, ?string $jour = null): array
    {
        $enfants = $this->enfants->visibles($this->utilisateur($requete));
        $choix = [];
        foreach ($this->inscriptions->duJour(array_keys($enfants), $jour ?? (new \DateTimeImmutable('today'))->format('Y-m-d')) as $enfantId => $i) {
            $choix[(string) $i['code']] = $enfants[$enfantId]->prenom.' — '.self::classe((string) $i['niveau'], (string) ($i['classe'] ?? ''));
        }

        return $choix;
    }

    /** @return array<string, mixed> saisie réaffichée après une erreur */
    protected static function saisie(Request $requete): array
    {
        return array_map(static fn (mixed $v): mixed => \is_array($v) ? array_map(static fn (mixed $x): string => \is_scalar($x) ? (string) $x : '', $v) : (\is_scalar($v) ? (string) $v : ''), $requete->toutPost());
    }

    /**
     * @param array<string, mixed> $ligne
     *
     * @return array<string, string>
     */
    protected static function valeurs(array $ligne): array
    {
        return array_map(static fn (mixed $v): string => null === $v ? '' : (string) $v, $ligne);
    }

    protected static function dateSaisie(mixed $texte): ?\DateTimeImmutable
    {
        if (!\is_string($texte) || 1 !== preg_match('/^\d{4}-\d{2}-\d{2}$/', $texte)) {
            return null;
        }
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $texte);

        return false === $date || $date->format('Y-m-d') !== $texte ? null : $date;
    }

    /**
     * Niveau et classe sans répéter le niveau (« 5e B » plutôt que « 5e 5e B »), comme le gabarit _classe.
     */
    protected static function classe(string $niveau, string $classe): string
    {
        $classe = trim($classe);
        if ('' === $classe) {
            return $niveau;
        }

        return '' !== $niveau && str_starts_with(mb_strtolower($classe), mb_strtolower($niveau)) ? $classe : $niveau.' '.$classe;
    }
}
