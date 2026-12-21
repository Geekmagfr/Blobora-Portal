<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Domain;

/**
 * Modèles de chantier (SPECIFICATION §4.2.1) : un type de travaux et des jalons, sans
 * date, montant ni conseil. Titres et jalons sont des clés de traduction, copiées en
 * texte à la création puis librement modifiables.
 */
enum ModeleChantier: string
{
    case PompeAChaleur = 'pompe_a_chaleur';
    case Combles = 'combles';
    case Domotique = 'domotique';
    case Photovoltaique = 'photovoltaique';
    case EauDePluie = 'eau_de_pluie';
    case AbriVelos = 'abri_velos';

    /** Code de la valeur dans la liste `maison_patrimoine.type_travaux`. */
    public function typeTravaux(): string
    {
        return match ($this) {
            self::PompeAChaleur => 'chauffage',
            self::Combles => 'isolation',
            self::Domotique => 'domotique',
            self::Photovoltaique => 'solaire',
            self::EauDePluie => 'eau_pluie',
            self::AbriVelos => 'exterieur',
        };
    }

    /** @return list<string> codes des jalons, dans l'ordre (`maison_patrimoine.modeles.jalons.*`) */
    public function jalons(): array
    {
        return match ($this) {
            self::PompeAChaleur => ['etude_devis', 'aides', 'commande', 'depose_pose', 'mise_en_service', 'reception'],
            self::Combles => ['etude_devis', 'aides', 'travaux', 'reception'],
            self::Domotique => ['choix_materiel', 'commande', 'installation', 'mise_en_service'],
            self::Photovoltaique => ['etude_devis', 'demarches_urbanisme', 'aides', 'commande', 'pose', 'raccordement', 'mise_en_service'],
            self::EauDePluie => ['etude_devis', 'demarches', 'terrassement', 'pose', 'raccordement', 'mise_en_service'],
            self::AbriVelos => ['conception', 'demarches_urbanisme', 'commande', 'fondations', 'ossature', 'toiture', 'facades', 'reception'],
        };
    }

    /** Plan paramétrable joint au cahier des charges, ouvert avec le chantier (§4.8). */
    public function plan(): ?PlanCahier
    {
        return self::AbriVelos === $this ? PlanCahier::Abri : null;
    }
}
