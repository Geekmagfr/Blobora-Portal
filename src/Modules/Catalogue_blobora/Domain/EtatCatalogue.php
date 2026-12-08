<?php

declare(strict_types=1);

namespace Blobora\Modules\Catalogue_blobora\Domain;

/**
 * Ce que l'on sait d'un catalogue publié, lu à une adresse (catalogue-blobora.md §4.3) :
 * signature, séquence, dates et compte à rebours avant l'expiration. Règle pure, sans réseau.
 */
final class EtatCatalogue
{
    /** Le renouvellement commence 10 jours avant l'expiration (§4.5). */
    public const JOURS_RENOUVELLEMENT = 10;

    /** En dessous, l'« À faire » devient urgent. */
    public const JOURS_URGENT = 3;

    /**
     * @param 'ok'|'injoignable'|'signature'|'format' $lecture
     * @param array<string, string> $composants composant => version annoncée
     */
    public function __construct(
        public readonly string $adresse,
        public readonly string $lecture,
        public readonly ?int $sequence = null,
        public readonly ?\DateTimeImmutable $publieLe = null,
        public readonly ?\DateTimeImmutable $expireLe = null,
        public readonly array $composants = [],
        public readonly ?string $empreinte = null,
        public readonly ?string $contenu = null,
    ) {
    }

    /**
     * Lit un catalogue dont la signature a déjà été contrôlée. Tolérant : un catalogue expiré se lit
     * quand même, pour être affiché et renouvelé.
     */
    public static function depuisContenu(string $adresse, string $contenu): self
    {
        $donnees = json_decode($contenu, true);
        if (!\is_array($donnees) || 1 !== ($donnees['format'] ?? null) || !\is_int($donnees['sequence'] ?? null) || !\is_array($donnees['composants'] ?? null)) {
            return new self($adresse, 'format');
        }
        $date = static function (mixed $valeur): ?\DateTimeImmutable {
            if (!\is_string($valeur)) {
                return null;
            }
            try {
                return new \DateTimeImmutable($valeur);
            } catch (\Exception) {
                return null;
            }
        };
        $publie = $date($donnees['publie_le'] ?? null);
        $expire = $date($donnees['expire_le'] ?? null);
        if (null === $publie || null === $expire) {
            return new self($adresse, 'format');
        }
        $composants = [];
        foreach ($donnees['composants'] as $id => $entree) {
            if (\is_array($entree) && \is_string($entree['version'] ?? null)) {
                $composants[(string) $id] = $entree['version'];
            }
        }

        return new self($adresse, 'ok', $donnees['sequence'], $publie, $expire, $composants, hash('sha256', $contenu), $contenu);
    }

    public function lisible(): bool
    {
        return 'ok' === $this->lecture;
    }

    /** Jours entiers restants avant l'expiration (négatif une fois expiré), ou null si illisible. */
    public function joursRestants(\DateTimeImmutable $maintenant): ?int
    {
        if (null === $this->expireLe) {
            return null;
        }
        $secondes = $this->expireLe->getTimestamp() - $maintenant->getTimestamp();

        return (int) floor($secondes / 86400);
    }

    /** « ok » (vert), « bientot » (orange, à partir de J-10), « urgent » (rouge, à partir de J-3), « expire », ou « inconnu ». */
    public function niveau(\DateTimeImmutable $maintenant): string
    {
        $jours = $this->joursRestants($maintenant);
        if (null === $jours || null === $this->expireLe) {
            return 'inconnu';
        }

        return match (true) {
            $this->expireLe <= $maintenant => 'expire',
            $jours < self::JOURS_URGENT => 'urgent',
            $jours < self::JOURS_RENOUVELLEMENT => 'bientot',
            default => 'ok',
        };
    }

    /** Vrai quand il est temps de renouveler (moins de 10 jours avant l'expiration, ou déjà expiré). */
    public function aRenouveler(\DateTimeImmutable $maintenant): bool
    {
        return \in_array($this->niveau($maintenant), ['bientot', 'urgent', 'expire'], true);
    }

    /**
     * Les deux copies publiées sont-elles identiques (même séquence, même contenu) ?
     *
     * @param list<self> $etats
     */
    public static function coherents(array $etats): bool
    {
        $lisibles = array_values(array_filter($etats, static fn (self $e): bool => $e->lisible()));
        if (\count($lisibles) !== \count($etats) || [] === $lisibles) {
            return false;
        }
        foreach ($lisibles as $etat) {
            if ($etat->empreinte !== $lisibles[0]->empreinte) {
                return false;
            }
        }

        return true;
    }
}
