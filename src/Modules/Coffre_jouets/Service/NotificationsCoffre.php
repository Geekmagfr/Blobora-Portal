<?php

declare(strict_types=1);

namespace Blobora\Modules\Coffre_jouets\Service;

use Blobora\Core\Domain\Courriel\Courriel;
use Blobora\Core\Infrastructure\Persistence\ParametreDepot;
use Blobora\Core\Infrastructure\Persistence\UtilisateurDepot;
use Blobora\Core\Kernel\Traducteur;
use Blobora\Core\Service\Courriels;
use Blobora\Core\Service\Identite\Emetteur;

/**
 * Courriels du module (SPECIFICATION §6, ADR 0042) : programmés dans la transaction par la
 * boîte d'envoi du noyau, seulement si l'envoi est activé, jamais pour la démonstration.
 */
final class NotificationsCoffre
{
    public function __construct(
        private readonly Courriels $courriels,
        private readonly UtilisateurDepot $utilisateurs,
        private readonly Traducteur $traducteur,
        private readonly Emetteur $emetteur,
        private readonly ParametreDepot $parametres,
    ) {
    }

    /**
     * Rappel des prêts en retard au compte qui les a enregistrés ; sans adresse, aucun envoi.
     *
     * @param list<array<string, mixed>> $prets
     */
    public function rappel(int $compteId, array $prets): bool
    {
        if (!$this->courriels->actif()) {
            return false;
        }
        $compte = $this->utilisateurs->parId($compteId);
        if (null === $compte || !$compte->actif || null === $compte->email || !Courriel::adresseValide($compte->email)) {
            return false;
        }
        $liste = implode("\n", array_map(fn (array $p): string => '- '.$p['jouet_nom'].' — '.$p['emprunteur'].' — '.$this->t('prevu_le', ['date' => self::date((string) $p['retour_prevu'])]), $prets));
        $portail = (string) $this->parametres->lire('portail.nom', 'Blobora');
        $texte = $this->t('bonjour', ['nom' => $compte->nomAffiche])."\n\n".$this->t('rappel.texte', ['liste' => $liste])."\n\n"
            .rtrim($this->emetteur->adresse(), '/').'/coffre-jouets/prets?onglet=en_retard'."\n\n— ".$portail."\n";

        return $this->courriels->programmer('coffre_jouets.pret.rappel', new Courriel($compte->email, $portail.' — '.$this->t('rappel.sujet', ['nombre' => \count($prets)]), $texte));
    }

    /** @param array<string, scalar> $parametres */
    private function t(string $cle, array $parametres = []): string
    {
        return $this->traducteur->t('coffre_jouets.courriels.'.$cle, $parametres);
    }

    private static function date(string $jour): string
    {
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $jour);

        return false === $d ? $jour : $d->format('d/m/Y');
    }
}
