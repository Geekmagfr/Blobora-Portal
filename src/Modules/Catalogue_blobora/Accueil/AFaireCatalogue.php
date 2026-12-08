<?php

declare(strict_types=1);

namespace Blobora\Modules\Catalogue_blobora\Accueil;

use Blobora\Core\Domain\Securite\Utilisateur;
use Blobora\Core\Kernel\Module\AFaireInterface;
use Blobora\Core\Kernel\Module\ElementAFaire;
use Blobora\Core\Kernel\Module\Urgence;
use Blobora\Modules\Catalogue_blobora\Domain\EtatCatalogue;
use Blobora\Modules\Catalogue_blobora\Infrastructure\OperationDepot;
use Blobora\Modules\Catalogue_blobora\Permissions;
use Blobora\Modules\Catalogue_blobora\Service\LectureCatalogue;

/**
 * « À faire » des administrateurs (catalogue-blobora.md §4.5, §4.8), d'après la dernière lecture
 * mémorisée (aucune requête réseau à l'affichage de l'accueil) :
 * - renouveler le catalogue à partir de 10 jours avant son expiration (urgent à 3 jours) ;
 * - renouvellement automatique échoué.
 */
final class AFaireCatalogue implements AFaireInterface
{
    public function __construct(
        private readonly LectureCatalogue $lecture,
        private readonly OperationDepot $operations,
    ) {
    }

    public function id(): string
    {
        return 'catalogue_blobora.catalogue';
    }

    public function permission(): string
    {
        return Permissions::PUBLIER;
    }

    public function elements(Utilisateur $utilisateur): array
    {
        $elements = [];
        $maintenant = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $lecture = $this->lecture->derniereLecture();
        if (null !== $lecture && null !== $lecture['expire_le']) {
            $etat = new EtatCatalogue('', 'ok', $lecture['sequence'], null, new \DateTimeImmutable($lecture['expire_le']));
            if ($etat->aRenouveler($maintenant)) {
                $urgent = \in_array($etat->niveau($maintenant), ['urgent', 'expire'], true);
                $elements[] = new ElementAFaire($urgent ? Urgence::Urgent : Urgence::Attention, 'catalogue_blobora.a_faire.etiquette',
                    'expire' === $etat->niveau($maintenant) ? 'catalogue_blobora.a_faire.expire' : 'catalogue_blobora.a_faire.renouveler',
                    ['date' => (new \DateTimeImmutable($lecture['expire_le']))->setTimezone(new \DateTimeZone('Europe/Paris'))->format('d/m/Y')],
                    '/admin/catalogue#renouveler', 'catalogue_blobora.a_faire.action');
            }
        }
        $automatique = $this->operations->dernierRenouvellementAutomatique();
        if (null !== $automatique && 'echouee' === $automatique['statut']) {
            $elements[] = new ElementAFaire(Urgence::Attention, 'catalogue_blobora.a_faire.etiquette', 'catalogue_blobora.a_faire.echec', [],
                '/admin/catalogue/operations/'.$automatique['uuid'], 'core.a_faire.actions.voir');
        }

        return $elements;
    }
}
