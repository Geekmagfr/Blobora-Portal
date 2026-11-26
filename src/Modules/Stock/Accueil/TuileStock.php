<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Stock\Accueil;

use PortailAsso\Core\Domain\Securite\Policy;
use PortailAsso\Core\Domain\Securite\Utilisateur;
use PortailAsso\Core\Kernel\Module\WidgetInterface;
use PortailAsso\Modules\Stock\Infrastructure\PretDepot;
use PortailAsso\Modules\Stock\Infrastructure\TableauDeBordDepot;
use PortailAsso\Modules\Stock\Permissions;

/**
 * Tuile de l'espace Stock sur l'accueil du portail (ADR 0026) : disponibles par
 * famille, prêts en cours et objets à l'atelier. Le détail reste sur le tableau
 * de bord de l'espace ; les prêts ne sont comptés que pour qui peut les voir.
 */
final class TuileStock implements WidgetInterface
{
    public function __construct(
        private readonly TableauDeBordDepot $depot,
        private readonly PretDepot $prets,
        private readonly Policy $policy,
    ) {
    }

    public function id(): string
    {
        return 'stock.resume';
    }

    public function titre(): string
    {
        return 'stock.espace.libelle';
    }

    public function gabarit(): string
    {
        return '@stock/widgets/tuile.html.twig';
    }

    public function permission(): string
    {
        return Permissions::OBJET_CONSULTER;
    }

    public function ordre(): int
    {
        return 10;
    }

    public function donnees(Utilisateur $utilisateur): array
    {
        $familles = $this->depot->disponibilitesParFamille();
        $chiffres = [];
        foreach ($familles as $famille) {
            if ($famille['total'] > 0) {
                $chiffres[] = ['nombre' => $famille['par_disponibilite']['disponible'] ?? 0, 'libelle' => 'stock.tuile.disponibles', 'parametres' => ['famille' => $famille['libelle']],
                    'url' => '/objets?famille='.rawurlencode($famille['code'])];
            }
        }
        $chiffres = \array_slice($chiffres, 0, 2);
        if ($this->policy->autorise($utilisateur, Permissions::PRET_CONSULTER)) {
            $chiffres[] = ['nombre' => $this->prets->compteurs(new \DateTimeImmutable('today'))['en_cours'], 'libelle' => 'stock.tuile.prets', 'parametres' => [], 'url' => '/prets?filtre=en_cours'];
        }
        $atelier = 0;
        foreach ($familles as $famille) {
            $atelier += $famille['par_disponibilite']['en_intervention'] ?? 0;
        }
        $chiffres[] = ['nombre' => $atelier, 'libelle' => 'stock.tuile.atelier', 'parametres' => [], 'url' => '/atelier'];

        return ['chiffres' => $chiffres, 'vide' => [] === array_filter($familles, static fn (array $f): bool => $f['total'] > 0)];
    }
}
