<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Domain;

/** Nature d'une ligne financière : elle donne le sens du montant dans les calculs (SPECIFICATION §4.4.1). */
enum NatureLigne: string
{
    case Devis = 'devis';
    case Facture = 'facture';
    case Avoir = 'avoir';
    case Paiement = 'paiement';
    case Aide = 'aide';

    public const RECU = 'recu';

    public const RETENU = 'retenu';

    public const REFUSE = 'refuse';

    public const DEMANDEE = 'demandee';

    public const ACCORDEE = 'accordee';

    public const PERCUE = 'percue';

    public const REFUSEE = 'refusee';

    /** @return list<string> états possibles, le premier par défaut ; vide si la nature n'en a pas */
    public function etats(): array
    {
        return match ($this) {
            self::Devis => [self::RECU, self::RETENU, self::REFUSE],
            self::Aide => [self::DEMANDEE, self::ACCORDEE, self::PERCUE, self::REFUSEE],
            default => [],
        };
    }

    /** Une facture, un avoir ou un paiement peut se rattacher à un devis retenu. */
    public function accepteDevis(): bool
    {
        return \in_array($this, [self::Facture, self::Avoir, self::Paiement], true);
    }

    /** La date est obligatoire pour un paiement et pour une aide perçue. */
    public function exigeDate(?string $etat): bool
    {
        return self::Paiement === $this || (self::Aide === $this && self::PERCUE === $etat);
    }
}
