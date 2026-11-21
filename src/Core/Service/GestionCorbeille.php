<?php

declare(strict_types=1);

namespace PortailAsso\Core\Service;

use PortailAsso\Core\Domain\Corbeille\CorbeilleInterface;
use PortailAsso\Core\Domain\Corbeille\ElementCorbeille;
use PortailAsso\Core\Domain\Securite\Utilisateur;
use PortailAsso\Core\Infrastructure\Persistence\ParametreDepot;

/**
 * Corbeille du portail (SPECIFICATION.md §19) : réunit les fiches supprimées de
 * tous les modules, les restaure ou les supprime définitivement (gestionnaire,
 * confirmation explicite), et applique la durée de rétention (tâche planifiée).
 * Le travail sur les données revient au module de chaque fiche.
 */
final class GestionCorbeille
{
    public const PARAMETRE = 'corbeille.retention_jours';

    /** Durées proposées, en jours ; 0 = illimitée. */
    public const RETENTIONS = [7, 30, 90, 0];

    public const RETENTION_PAR_DEFAUT = 30;

    /** @param array<string, CorbeilleInterface> $corbeilles */
    public function __construct(
        private readonly array $corbeilles,
        private readonly ParametreDepot $parametres,
    ) {
    }

    /** Durée de rétention en jours (0 : illimitée). */
    public static function retention(ParametreDepot $parametres): int
    {
        $jours = $parametres->lire(self::PARAMETRE, self::RETENTION_PAR_DEFAUT);
        $jours = \is_numeric($jours) ? (int) $jours : self::RETENTION_PAR_DEFAUT;

        return \in_array($jours, self::RETENTIONS, true) ? $jours : self::RETENTION_PAR_DEFAUT;
    }

    /** @return list<array{corbeille: CorbeilleInterface, elements: list<ElementCorbeille>}> groupes non vides */
    public function groupes(): array
    {
        $groupes = [];
        foreach ($this->corbeilles as $corbeille) {
            $elements = $corbeille->elements();
            if ([] !== $elements) {
                $groupes[] = ['corbeille' => $corbeille, 'elements' => $elements];
            }
        }

        return $groupes;
    }

    public function nombre(): int
    {
        return array_sum(array_map(static fn (CorbeilleInterface $c): int => \count($c->elements()), $this->corbeilles));
    }

    /** Date à laquelle une fiche sera purgée, ou null si la rétention est illimitée. */
    public function purgeLe(ElementCorbeille $element): ?\DateTimeImmutable
    {
        $jours = self::retention($this->parametres);

        return 0 === $jours ? null : $element->supprimeLe->modify('+'.$jours.' days');
    }

    /** @throws OperationRefusee type inconnu ou restauration impossible */
    public function restaurer(string $type, int $id, Utilisateur $auteur): void
    {
        $this->corbeille($type)->restaurer($id, $auteur);
    }

    /**
     * Suppression définitive : la confirmation explicite est exigée ici, côté serveur.
     *
     * @throws OperationRefusee type inconnu, confirmation absente
     */
    public function supprimerDefinitivement(string $type, int $id, bool $confirmee, Utilisateur $auteur): void
    {
        if (!$confirmee) {
            throw new OperationRefusee('core.corbeille.erreurs.confirmation');
        }
        $this->corbeille($type)->supprimerDefinitivement($id, $auteur);
    }

    /**
     * Purge automatique des fiches restées plus longtemps que la durée de rétention.
     *
     * @return int nombre de fiches supprimées définitivement
     */
    public function purger(\DateTimeImmutable $maintenant): int
    {
        $jours = self::retention($this->parametres);
        if (0 === $jours) {
            return 0;
        }
        $avant = $maintenant->modify('-'.$jours.' days');
        $nombre = 0;
        foreach ($this->corbeilles as $corbeille) {
            foreach ($corbeille->expirees($avant) as $id) {
                $corbeille->supprimerDefinitivement($id, null);
                ++$nombre;
            }
        }

        return $nombre;
    }

    private function corbeille(string $type): CorbeilleInterface
    {
        return $this->corbeilles[$type] ?? throw new OperationRefusee('core.corbeille.erreurs.introuvable');
    }
}
