<?php

declare(strict_types=1);

namespace Blobora\Core\Kernel;

use Blobora\Core\Domain\Courriel\Courriel;
use Blobora\Core\Domain\Environnement\Effet;
use Blobora\Core\Domain\Environnement\EnvironnementPortail;
use Blobora\Core\Domain\Environnement\ModeEffet;

/**
 * Garde des effets hors du portail (docs/specifications/environnements.md §5, ADR 0043).
 *
 * Les services du noyau (courriels, boîte d'envoi des événements, en-têtes) l'appliquent
 * eux-mêmes ; un module ne la consulte que pour un effet qu'il produit sans eux.
 * Ne jamais tester le nom de l'environnement pour décider d'un effet : demander le mode.
 *
 * Lue une fois par requête dans var/config.php (clé `environnement`) ou les variables
 * PORTAIL_ENVIRONNEMENT*. Clé absente : production (portail installé avant cette fonction),
 * sauf en mode d'exécution `dev` (développement) et `test` (production, pour que les tests
 * gardent leur comportement ; ils fixent l'environnement dont ils ont besoin).
 */
final class GardeEnvironnement
{
    /**
     * @param array<string, ModeEffet> $surcharges effet => mode imposé par la configuration
     */
    private function __construct(
        private readonly EnvironnementPortail $environnement,
        private readonly bool $declare,
        private readonly array $surcharges,
        private readonly ?string $courrielControle,
        private readonly Environnement $modeExecution,
    ) {
    }

    /** @throws \RuntimeException configuration invalide : le portail ne doit pas démarrer */
    public static function depuisConfig(Config $config): self
    {
        $mode = $config->environnement();
        $nom = $config->get('environnement.nom');
        $declare = \is_string($nom) && '' !== $nom;
        if ($declare) {
            $environnement = EnvironnementPortail::depuisConfiguration($nom)
                ?? throw new \RuntimeException(sprintf(
                    'Environnement inconnu dans var/config.php : « %s ». Valeurs possibles, sans accent : %s.',
                    $nom,
                    implode(', ', array_map(static fn (EnvironnementPortail $e): string => $e->value, EnvironnementPortail::cases())),
                ));
        } else {
            $environnement = Environnement::Developpement === $mode ? EnvironnementPortail::Developpement : EnvironnementPortail::Production;
            // Un poste de développement ou une suite de tests n'a rien à déclarer.
            $declare = Environnement::Production !== $mode;
        }

        $surcharges = [];
        $effets = $config->get('environnement.effets', []);
        foreach (\is_array($effets) ? $effets : [] as $cle => $valeur) {
            $effet = \is_string($cle) ? Effet::tryFrom($cle) : null;
            $modeEffet = \is_string($valeur) ? ModeEffet::tryFrom($valeur) : null;
            if (null === $effet || null === $modeEffet) {
                throw new \RuntimeException(sprintf(
                    'Surcharge d\'effet invalide dans var/config.php (environnement.effets) : « %s » => « %s ». Effets : %s ; modes : reel, simule, bloque.',
                    \is_scalar($cle) ? (string) $cle : '?',
                    \is_scalar($valeur) ? (string) $valeur : '?',
                    implode(', ', array_map(static fn (Effet $e): string => $e->value, Effet::cases())),
                ));
            }
            $surcharges[$effet->value] = $modeEffet;
        }

        $controle = trim($config->chaine('environnement.courriel_controle'));
        if ('' !== $controle && !Courriel::adresseValide($controle)) {
            throw new \RuntimeException('Adresse de contrôle des courriels invalide dans var/config.php (environnement.courriel_controle).');
        }

        return new self($environnement, $declare, $surcharges, '' === $controle ? null : $controle, $mode);
    }

    public function environnement(): EnvironnementPortail
    {
        return $this->environnement;
    }

    /** Faux quand la configuration d'un portail réel ne dit rien (portail considéré comme production). */
    public function declare(): bool
    {
        return $this->declare;
    }

    public function mode(Effet $effet): ModeEffet
    {
        return $this->surcharges[$effet->value] ?? $this->environnement->politique()->modeParDefaut($effet);
    }

    public function autorise(Effet $effet): bool
    {
        return ModeEffet::Reel === $this->mode($effet);
    }

    public function courrielControle(): ?string
    {
        return $this->courrielControle;
    }

    /**
     * Surcharges de la configuration qui changent le mode par défaut.
     *
     * @return array<string, array{effet: Effet, mode: ModeEffet, defaut: ModeEffet, relache: bool}>
     */
    public function surcharges(): array
    {
        $liste = [];
        foreach ($this->surcharges as $cle => $mode) {
            $effet = Effet::from($cle);
            $defaut = $this->environnement->politique()->modeParDefaut($effet);
            if ($defaut === $mode) {
                continue;
            }
            $liste[$cle] = ['effet' => $effet, 'mode' => $mode, 'defaut' => $defaut, 'relache' => $mode->rang() > $defaut->rang()];
        }

        return $liste;
    }

    /**
     * Effets qu'une surcharge laisse passer davantage que la politique, hors production
     * (rappelés dans le bandeau et signalés dans Maintenance).
     *
     * @return list<Effet>
     */
    public function relachements(): array
    {
        if ($this->environnement->estProduction()) {
            return [];
        }

        return array_values(array_map(
            static fn (array $s): Effet => $s['effet'],
            array_filter($this->surcharges(), static fn (array $s): bool => $s['relache']),
        ));
    }

    /** Traces d'erreur affichées (mode `dev`) sur le portail réel : signalé dans Maintenance. */
    public function tracesEnProduction(): bool
    {
        return $this->environnement->estProduction() && Environnement::Developpement === $this->modeExecution;
    }

    /** Préfixe des titres et des objets de courriel hors production (« [Recette] »), vide en production. */
    public function prefixe(string $libelle): string
    {
        return $this->environnement->estProduction() ? '' : '['.$libelle.'] ';
    }
}
