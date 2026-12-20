<?php

declare(strict_types=1);

namespace Blobora\Modules\Sco\Accueil;

use Blobora\Core\Domain\Securite\Utilisateur;
use Blobora\Core\Kernel\Module\RechercheInterface;
use Blobora\Core\Kernel\Module\ResultatRecherche;
use Blobora\Modules\Sco\Infrastructure\DevoirDepot;
use Blobora\Modules\Sco\Infrastructure\InscriptionDepot;
use Blobora\Modules\Sco\Permissions;
use Blobora\Modules\Sco\Service\EnfantsSco;

/** Recherche globale : consignes des devoirs et noms de classe, des seuls enfants visibles. */
final class RechercheSco implements RechercheInterface
{
    public function __construct(
        private readonly EnfantsSco $enfants,
        private readonly InscriptionDepot $inscriptions,
        private readonly DevoirDepot $devoirs,
    ) {
    }

    public function id(): string
    {
        return 'sco.vie_scolaire';
    }

    public function titre(): string
    {
        return 'sco.espace.libelle';
    }

    public function permission(): string
    {
        return Permissions::CONSULTER;
    }

    public function rechercher(string $texte, Utilisateur $utilisateur, int $limite): array
    {
        $enfants = $this->enfants->visibles($utilisateur);
        $inscriptions = $this->inscriptions->desEnfants(array_keys($enfants));
        $prenoms = [];
        foreach ($inscriptions as $i) {
            $prenoms[(int) $i['id']] = $enfants[(int) $i['enfant_id']]->prenom;
        }
        $resultats = [];
        foreach ($this->inscriptions->rechercher($texte, array_keys($enfants), $limite) as $i) {
            $resultats[] = new ResultatRecherche(trim($i['niveau'].' '.($i['classe'] ?? '')), $enfants[(int) $i['enfant_id']]->prenom.' · '.$i['annee'], '/vie-scolaire/inscriptions/'.$i['code']);
        }
        foreach ($this->devoirs->rechercher($texte, array_keys($prenoms), $limite) as $d) {
            $resultats[] = new ResultatRecherche(mb_strimwidth((string) $d['consigne'], 0, 100, '…'), $prenoms[(int) $d['inscription_id']].' · '.(new \DateTimeImmutable((string) $d['echeance']))->format('d/m/Y'),
                '/vie-scolaire/devoirs?semaine='.$d['echeance']);
        }

        return \array_slice($resultats, 0, max(1, $limite));
    }
}
