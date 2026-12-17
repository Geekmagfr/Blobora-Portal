<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Accueil;

use Blobora\Core\Domain\Securite\Policy;
use Blobora\Core\Domain\Securite\Utilisateur;
use Blobora\Core\Kernel\Module\AFaireInterface;
use Blobora\Core\Kernel\Module\ElementAFaire;
use Blobora\Core\Kernel\Module\Urgence;
use Blobora\Modules\Maison_patrimoine\Domain\EtatJalon;
use Blobora\Modules\Maison_patrimoine\Infrastructure\JalonDepot;
use Blobora\Modules\Maison_patrimoine\Permissions;
use Blobora\Modules\Maison_patrimoine\Service\Saisie;

/** « À faire » (SPECIFICATION §4.3) : jalons en retard ou prévus dans les 7 jours, pour qui peut modifier. */
final class AFaireMaison implements AFaireInterface
{
    public function __construct(
        private readonly JalonDepot $jalons,
        private readonly Policy $policy,
    ) {
    }

    public function id(): string
    {
        return 'maison_patrimoine.jalons';
    }

    public function permission(): string
    {
        return Permissions::MODIFIER;
    }

    public function elements(Utilisateur $utilisateur): array
    {
        if (!$this->policy->autorise($utilisateur, Permissions::MODIFIER)) {
            return [];
        }
        $jour = Saisie::aujourdhui();
        $elements = [];
        foreach ($this->jalons->prevusJusquAu($jour->modify('+'.EtatJalon::JOURS_PROCHES.' days')->format('Y-m-d')) as $j) {
            $retard = $j['date_prevue'] < $jour->format('Y-m-d');
            $elements[] = new ElementAFaire($retard ? Urgence::Urgent : Urgence::Attention, 'maison_patrimoine.a_faire.etiquette',
                $retard ? 'maison_patrimoine.a_faire.retard' : 'maison_patrimoine.a_faire.proche',
                ['jalon' => (string) $j['libelle'], 'chantier' => (string) $j['titre'], 'date' => (new \DateTimeImmutable((string) $j['date_prevue']))->format('d/m/Y')],
                '/maison-patrimoine/chantiers/'.$j['code'].'#jalon-'.$j['id'], 'maison_patrimoine.a_faire.ouvrir');
        }

        return $elements;
    }
}
