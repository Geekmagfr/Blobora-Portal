<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Stock\Accueil;

use PortailAsso\Core\Domain\Securite\Policy;
use PortailAsso\Core\Domain\Securite\Utilisateur;
use PortailAsso\Core\Kernel\Module\AFaireInterface;
use PortailAsso\Core\Kernel\Module\ElementAFaire;
use PortailAsso\Core\Kernel\Module\Urgence;
use PortailAsso\Modules\Stock\Infrastructure\ArticleDepot;
use PortailAsso\Modules\Stock\Infrastructure\InterventionDepot;
use PortailAsso\Modules\Stock\Infrastructure\ObjetDepot;
use PortailAsso\Modules\Stock\Infrastructure\PretDepot;
use PortailAsso\Modules\Stock\Permissions;

/**
 * Ce que le Stock met dans « À faire » de l'accueil (ADR 0026) : prêts en
 * retard, réservations à remettre, interventions ouvertes, pièces
 * à recommander. Chaque source a la permission de la liste qu'elle résume : les
 * noms des emprunteurs ne sont montrés qu'à qui peut voir les prêts.
 */
final class AFaireStock implements AFaireInterface
{
    public const RETARDS = 'stock.prets_en_retard';

    public const A_REMETTRE = 'stock.prets_a_remettre';

    public const REPARATIONS = 'stock.reparations_urgentes';

    public const PIECES = 'stock.pieces_a_recommander';

    public const A_COMPLETER = 'stock.a_completer';

    private const NOMBRE = 3;

    private function __construct(
        private readonly string $id,
        private readonly PretDepot $prets,
        private readonly InterventionDepot $interventions,
        private readonly ArticleDepot $articles,
        private readonly ObjetDepot $objets,
        private readonly Policy $policy,
    ) {
    }

    /** @return list<self> */
    public static function toutes(PretDepot $prets, InterventionDepot $interventions, ArticleDepot $articles, ObjetDepot $objets, Policy $policy): array
    {
        return array_map(static fn (string $id): self => new self($id, $prets, $interventions, $articles, $objets, $policy),
            [self::RETARDS, self::REPARATIONS, self::A_REMETTRE, self::PIECES, self::A_COMPLETER]);
    }

    public function id(): string
    {
        return $this->id;
    }

    public function permission(): string
    {
        return match ($this->id) {
            self::RETARDS, self::A_REMETTRE => Permissions::PRET_CONSULTER,
            self::REPARATIONS => Permissions::INTERVENTION_CONSULTER,
            // Qui peut compléter : corriger un objet (les pièces sont vérifiées dans elements()).
            self::A_COMPLETER => Permissions::OBJET_MODIFIER,
            default => Permissions::ARTICLE_CONSULTER,
        };
    }

    public function elements(Utilisateur $utilisateur): array
    {
        $jour = new \DateTimeImmutable('today');

        return match ($this->id) {
            self::RETARDS => $this->prets('en_retard', $jour, Urgence::Urgent, 'stock.a_faire.etiquettes.en_retard', 'stock.a_faire.pret_en_retard', 'stock.a_faire.actions.voir'),
            self::A_REMETTRE => $this->prets('a_remettre', $jour, Urgence::Attention, 'stock.a_faire.etiquettes.a_remettre', 'stock.a_faire.pret_a_remettre', 'stock.a_faire.actions.remettre'),
            self::REPARATIONS => $this->reparations(),
            self::A_COMPLETER => $this->aCompleter($utilisateur),
            default => $this->pieces(),
        };
    }

    /** @return list<ElementAFaire> */
    private function prets(string $filtre, \DateTimeImmutable $jour, Urgence $urgence, string $etiquette, string $libelle, string $action): array
    {
        [$lignes] = $this->prets->rechercher(['filtre' => $filtre], 1, $jour);

        return array_map(static fn (array $l): ElementAFaire => new ElementAFaire($urgence, $etiquette, $libelle, [
            'code' => $l['pret']->code(),
            'emprunteur' => (string) $l['emprunteur'],
            'objets' => (string) $l['codes'],
            'date' => ('en_retard' === $filtre ? $l['pret']->dateRetourPrevue : $l['pret']->dateDebut)->format('d/m/Y'),
        ], '/prets/'.$l['pret']->id, $action), \array_slice($lignes, 0, self::NOMBRE));
    }

    /**
     * Toutes les interventions ouvertes (décision du 26/11/2026), par priorité :
     * urgentes ou bloquantes en « Urgent », les autres en « Atelier ».
     *
     * @return list<ElementAFaire>
     */
    private function reparations(): array
    {
        $elements = [];
        foreach ($this->interventions->atelier(['statut' => 'ouvertes'], 50) as $l) {
            $urgente = 'urgent' === $l['priorite_code'];
            $bloquante = $l['intervention']->bloquante;
            $description = $l['intervention']->description;
            $elements[] = new ElementAFaire($urgente || $bloquante ? Urgence::Urgent : Urgence::Attention,
                $urgente ? 'stock.a_faire.etiquettes.urgent' : ($bloquante ? 'stock.a_faire.etiquettes.bloquante' : 'stock.a_faire.etiquettes.atelier'),
                'stock.a_faire.reparation', ['code' => $l['code'], 'designation' => $l['designation'],
                    'description' => mb_strlen($description) > 60 ? mb_substr($description, 0, 57).'…' : $description],
                '/interventions/'.$l['intervention']->id, 'stock.a_faire.actions.voir');
        }

        // Urgentes et bloquantes d'abord, puis l'ordre des priorités de l'atelier.
        usort($elements, static fn (ElementAFaire $a, ElementAFaire $b): int => $a->urgence->rang() <=> $b->urgence->rang());

        return $elements;
    }

    /** @return list<ElementAFaire> fiches ajoutées rapidement, à relire (ADR 0027) */
    private function aCompleter(Utilisateur $utilisateur): array
    {
        $elements = [];
        $objets = $this->objets->nombreACompleter();
        if ($objets > 0) {
            $elements[] = new ElementAFaire(Urgence::Information, 'stock.a_faire.etiquettes.a_completer', 'stock.a_faire.objets_a_completer', ['nombre' => $objets],
                '/objets?a_completer=1', 'stock.a_faire.actions.completer');
        }
        $pieces = $this->policy->autorise($utilisateur, Permissions::ARTICLE_GERER) ? $this->articles->nombreACompleter() : 0;
        if ($pieces > 0) {
            $elements[] = new ElementAFaire(Urgence::Information, 'stock.a_faire.etiquettes.a_completer', 'stock.a_faire.pieces_a_completer', ['nombre' => $pieces],
                '/articles?a_completer=1', 'stock.a_faire.actions.completer');
        }

        return $elements;
    }

    /** @return list<ElementAFaire> une seule ligne qui résume les pièces sous leur seuil */
    private function pieces(): array
    {
        $nombre = $this->articles->nombreARecommander();
        if (0 === $nombre) {
            return [];
        }
        $noms = array_map(static fn (array $l): string => $l['article']->designation, $this->articles->aRecommander(self::NOMBRE));

        return [new ElementAFaire(Urgence::Attention, 'stock.a_faire.etiquettes.a_commander', 'stock.a_faire.pieces',
            ['nombre' => $nombre, 'pieces' => implode(', ', $noms).($nombre > \count($noms) ? '…' : '')], '/articles?a_recommander=1', 'stock.a_faire.actions.voir')];
    }
}
