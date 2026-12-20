<?php

declare(strict_types=1);

namespace Blobora\Modules\Sco\Service;

use Blobora\Core\Domain\Enfant\Enfant;
use Blobora\Core\Domain\Securite\Utilisateur;
use Blobora\Core\Infrastructure\Persistence\Connexion;
use Blobora\Core\Infrastructure\Persistence\JournalWriter;
use Blobora\Modules\Sco\Infrastructure\AccesDepot;

/** Accès d'un enfant (SPECIFICATION §3.3) : trois interrupteurs fermés par défaut, chaque changement journalisé. */
final class GestionAcces
{
    public const TYPE = 'sco.acces';

    public function __construct(
        private readonly AccesDepot $acces,
        private readonly Connexion $connexion,
        private readonly JournalWriter $journal,
    ) {
    }

    /**
     * @param array<string, mixed> $saisie
     *
     * @throws ConflitDeVersion
     */
    public function enregistrer(Enfant $enfant, array $saisie, Utilisateur $auteur): void
    {
        $s = new Saisie($saisie);
        $valeurs = [];
        foreach (AccesDepot::INTERRUPTEURS as $champ) {
            $valeurs[$champ] = $s->coche($champ);
        }
        $this->connexion->transaction(function () use ($enfant, $valeurs, $s, $auteur): void {
            $avant = $this->acces->de($enfant->id);
            if ($avant['version'] !== $s->version() || !$this->acces->enregistrer($enfant->id, $avant['version'], $valeurs)) {
                throw new ConflitDeVersion();
            }
            $changements = [];
            foreach ($valeurs as $champ => $ouvert) {
                $changements[$champ] = [$avant[$champ] ? '1' : '0', $ouvert ? '1' : '0'];
            }
            $this->journal->ecrireModifications($auteur, self::TYPE, $enfant->id, null, $changements);
        });
    }
}
