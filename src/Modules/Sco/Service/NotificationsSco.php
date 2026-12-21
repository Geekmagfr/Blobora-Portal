<?php

declare(strict_types=1);

namespace Blobora\Modules\Sco\Service;

use Blobora\Core\Domain\Courriel\Courriel;
use Blobora\Core\Domain\Securite\Utilisateur;
use Blobora\Core\Infrastructure\Persistence\ParametreDepot;
use Blobora\Core\Kernel\Traducteur;
use Blobora\Core\Service\Courriels;
use Blobora\Core\Service\Identite\Emetteur;

/**
 * Courriel de la veille (SPECIFICATION §4.5, ADR 0042) : prénoms, date et fournitures ;
 * ni classe, ni établissement, ni enseignant.
 */
final class NotificationsSco
{
    public function __construct(
        private readonly Courriels $courriels,
        private readonly Traducteur $traducteur,
        private readonly Emetteur $emetteur,
        private readonly ParametreDepot $parametres,
    ) {
    }

    /** @param array<string, list<string>> $parEnfant prénom => fournitures */
    public function rappel(Utilisateur $compte, string $jour, array $parEnfant): bool
    {
        if (null === $compte->email || !Courriel::adresseValide($compte->email)) {
            return false;
        }
        $date = (new \DateTimeImmutable($jour))->format('d/m/Y');
        $liste = '';
        foreach ($parEnfant as $prenom => $fournitures) {
            $liste .= $prenom." :\n".implode("\n", array_map(static fn (string $f): string => '- '.$f, $fournitures))."\n\n";
        }
        $portail = (string) $this->parametres->lire('portail.nom', 'Blobora');
        $texte = $this->t('bonjour', ['nom' => $compte->nomAffiche])."\n\n".$this->t('rappel.texte', ['date' => $date])."\n\n".$liste
            .rtrim($this->emetteur->adresse(), '/').'/vie-scolaire/demain'."\n\n".$this->t('rappel.couper')."\n\n— ".$portail."\n";

        return $this->courriels->programmer('sco.rappel.veille', new Courriel($compte->email, $portail.' — '.$this->t('rappel.sujet', ['date' => $date]), $texte), $compte->estDemo);
    }

    /** @param array<string, scalar> $parametres */
    private function t(string $cle, array $parametres = []): string
    {
        return $this->traducteur->t('sco.courriels.'.$cle, $parametres);
    }
}
