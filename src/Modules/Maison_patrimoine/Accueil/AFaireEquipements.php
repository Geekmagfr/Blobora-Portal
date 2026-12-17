<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Accueil;

use Blobora\Core\Domain\Securite\Policy;
use Blobora\Core\Domain\Securite\Utilisateur;
use Blobora\Core\Kernel\Module\AFaireInterface;
use Blobora\Core\Kernel\Module\ElementAFaire;
use Blobora\Core\Kernel\Module\Urgence;
use Blobora\Modules\Maison_patrimoine\Domain\EtatEntretien;
use Blobora\Modules\Maison_patrimoine\Permissions;
use Blobora\Modules\Maison_patrimoine\Service\SuiviEquipements;

/** « À faire » (SPECIFICATION §6) : entretiens en retard ou dus dans les 15 jours, garanties qui finissent dans les 60 jours. */
final class AFaireEquipements implements AFaireInterface
{
    public function __construct(
        private readonly SuiviEquipements $suivi,
        private readonly Policy $policy,
    ) {
    }

    public function id(): string
    {
        return 'maison_patrimoine.equipements';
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
        ['entretiens' => $entretiens, 'garanties' => $garanties] = $this->suivi->aPrevoir();
        $elements = [];
        foreach ($entretiens as $m) {
            $retard = EtatEntretien::EnRetard->value === $m['etat'];
            $elements[] = self::element($retard ? Urgence::Urgent : Urgence::Attention, $retard ? 'entretien_retard' : 'entretien_proche', $m,
                ['operation' => (string) $m['operation'], 'date' => self::date((string) $m['prochaine'])], '#entretien-'.$m['id']);
        }
        foreach ($garanties as $g) {
            $elements[] = self::element(Urgence::Attention, 'garantie', $g, ['date' => self::date((string) $g['fin'])], '#garanties');
        }

        return $elements;
    }

    /**
     * @param array<string, mixed> $ligne
     * @param array<string, string> $parametres
     */
    private static function element(Urgence $urgence, string $cle, array $ligne, array $parametres, string $ancre): ElementAFaire
    {
        return new ElementAFaire($urgence, 'maison_patrimoine.a_faire.etiquette', 'maison_patrimoine.a_faire.'.$cle, ['equipement' => (string) $ligne['equipement']] + $parametres,
            '/maison-patrimoine/equipements/'.$ligne['code'].$ancre, 'maison_patrimoine.a_faire.ouvrir_equipement');
    }

    private static function date(string $date): string
    {
        return (new \DateTimeImmutable($date))->format('d/m/Y');
    }
}
