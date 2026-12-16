<?php

declare(strict_types=1);

namespace Blobora\Modules\Cloud\Domain;

/** Read-only inventory of VanLiveConnect IDEN definitions and active JSON handlers (MIT). */
final class CatalogueVan
{
    /** @return list<array{iden: string, nom: string, domaine: string, amont: string, champs: string, launcher: string}> */
    public static function identifiantsDocumentes(): array
    {
        $selection = ['8A4', '564', '664', '4FC', '464', '4DC', '824'];

        return array_values(array_filter(
            self::identifiants(),
            static fn (array $identifiant): bool => \in_array($identifiant['iden'], $selection, true),
        ));
    }

    /** @return list<array{iden: string, nom: string, domaine: string, amont: string, champs: string, launcher: string}> */
    public static function identifiants(): array
    {
        $parse = 'Parseur VanLiveConnect';
        $idenOnly = 'IDEN déclaré · pas de parseur JSON actif';
        $notIntegrated = 'Décodage amont · Launcher à intégrer';
        $partial = 'Sous-ensemble décodé · reste à intégrer';
        return [
            ['iden' => 'E24', 'nom' => 'VIN', 'domaine' => 'Identification', 'amont' => $parse, 'champs' => 'vin; type de moteur déduit du VIN.', 'launcher' => 'Exclu : donnée identifiante.'],
            ['iden' => '8A4', 'nom' => 'ENGINE', 'domaine' => 'Combiné / moteur', 'amont' => $parse, 'champs' => 'Luminosité combiné, position de clé, moteur en marche, mode économie, marche arrière, remorque, température moteur, odomètre, température extérieure.', 'launcher' => $partial],
            ['iden' => '9C4', 'nom' => 'HEAD_UNIT_STALK', 'domaine' => 'Commandes sous volant', 'amont' => $parse, 'champs' => 'Boutons suivant/précédent, volume ±, source, molette et compteur de rotation.', 'launcher' => $notIntegrated],
            ['iden' => '4FC', 'nom' => 'LIGHTS_STATUS', 'domaine' => 'Combiné / éclairage', 'amont' => $parse, 'champs' => 'Porte ouverte (état global), feux, clignotants, warnings, préchauffage, échéance entretien, régulateur/limiteur et consigne, niveau carburant parfois, niveau et température d’huile selon version.', 'launcher' => $partial],
            ['iden' => '8C4', 'nom' => 'DEVICE_REPORT', 'domaine' => 'Équipements / écran', 'amont' => $parse, 'champs' => 'Annonces d’équipements, écrans, ordinateur de bord, changeur CD, navigation et fonctions MFD.', 'launcher' => $notIntegrated],
            ['iden' => '564', 'nom' => 'CAR_STATUS1', 'domaine' => 'Ouvrants / ordinateur de bord', 'amont' => $parse, 'champs' => '4 portes + coffre; trajets 1/2, consommations moyennes et instantanée, vitesses moyennes, autonomie, vitesse moyenne mobile, puissance/couple calculés.', 'launcher' => 'Ouvrants et mesures de trajet intégrés; 307 à confirmer.'],
            ['iden' => '524', 'nom' => 'CAR_STATUS2', 'domaine' => 'Alertes véhicule', 'amont' => $parse, 'champs' => 'Liste de messages d’alerte traduits selon la langue du MFD.', 'launcher' => $notIntegrated],
            ['iden' => '824', 'nom' => 'DASHBOARD', 'domaine' => 'Compteur', 'amont' => $parse, 'champs' => 'Régime moteur et vitesse véhicule.', 'launcher' => $partial],
            ['iden' => '664', 'nom' => 'DASHBOARD_BUTTONS', 'domaine' => 'Compteur / commandes', 'amont' => $parse, 'champs' => 'Bouton warnings, verrouillage, luminosité programmée, ESP, carburant filtré en litres.', 'launcher' => $partial],
            ['iden' => '554', 'nom' => 'HEAD_UNIT', 'domaine' => 'Radio / autoradio', 'amont' => $parse, 'champs' => 'États et écran radio selon le type de source : FM/RDS, cassette, CD et commandes reconnues.', 'launcher' => $notIntegrated],
            ['iden' => '984', 'nom' => 'MFD_LANGUAGE_UNITS', 'domaine' => 'Écran multifonction', 'amont' => $parse, 'champs' => 'Langue, unités température/distance/heure.', 'launcher' => $notIntegrated],
            ['iden' => '4D4', 'nom' => 'AUDIO_SETTINGS', 'domaine' => 'Radio / audio', 'amont' => $parse, 'champs' => 'Volume, balance, fader, basses/aigus, loudness et paramètres radio reconnus.', 'launcher' => $notIntegrated],
            ['iden' => '5E4', 'nom' => 'MFD_STATUS', 'domaine' => 'Écran multifonction', 'amont' => $parse, 'champs' => 'État marche/arrêt du MFD et mise à jour des données d’équipement.', 'launcher' => $notIntegrated],
            ['iden' => '464', 'nom' => 'AIRCON1', 'domaine' => 'Climatisation', 'amont' => $parse, 'champs' => 'Climatisation, recyclage, dégivrage arrière, vitesse ventilateur rapportée/consigne.', 'launcher' => $notIntegrated],
            ['iden' => '4DC', 'nom' => 'AIRCON2', 'domaine' => 'Climatisation', 'amont' => $parse, 'champs' => 'Pression de condenseur (bar/psi) et température évaporateur.', 'launcher' => $notIntegrated],
            ['iden' => '4EC', 'nom' => 'CDCHANGER', 'domaine' => 'Audio / changeur CD', 'amont' => $parse, 'champs' => 'Présence chargeur/cartouche et états du changeur.', 'launcher' => $notIntegrated],
            ['iden' => '54E', 'nom' => 'SATNAV_STATUS_1', 'domaine' => 'Navigation', 'amont' => $parse, 'champs' => 'État de navigation et de guidage.', 'launcher' => $notIntegrated],
            ['iden' => '7CE', 'nom' => 'SATNAV_STATUS_2', 'domaine' => 'Navigation', 'amont' => $parse, 'champs' => 'État du guidage, demandes et informations de trajet.', 'launcher' => $notIntegrated],
            ['iden' => '8CE', 'nom' => 'SATNAV_STATUS_3', 'domaine' => 'Navigation', 'amont' => $parse, 'champs' => 'Informations d’état navigation.', 'launcher' => $notIntegrated],
            ['iden' => '9CE', 'nom' => 'SATNAV_GUIDANCE_DATA', 'domaine' => 'Navigation', 'amont' => $parse, 'champs' => 'Instructions détaillées de guidage et icônes de manœuvre.', 'launcher' => $notIntegrated],
            ['iden' => '64E', 'nom' => 'SATNAV_GUIDANCE', 'domaine' => 'Navigation', 'amont' => $parse, 'champs' => 'Étapes et détails du guidage.', 'launcher' => $notIntegrated],
            ['iden' => '6CE', 'nom' => 'SATNAV_REPORT', 'domaine' => 'Navigation', 'amont' => $parse, 'champs' => 'Rapports navigation, rues, destinations et services.', 'launcher' => $notIntegrated],
            ['iden' => '94E', 'nom' => 'MFD_TO_SATNAV', 'domaine' => 'Commandes MFD → navigation', 'amont' => $parse, 'champs' => 'Choix et commandes utilisateur envoyés au système de navigation.', 'launcher' => $notIntegrated],
            ['iden' => '74E', 'nom' => 'SATNAV_TO_MFD', 'domaine' => 'Navigation → MFD', 'amont' => $parse, 'champs' => 'Données d’affichage de navigation envoyées au MFD.', 'launcher' => $notIntegrated],
            ['iden' => '6F4', 'nom' => 'SATNAV_DOWNLOADING', 'domaine' => 'Navigation', 'amont' => $parse, 'champs' => 'Progression de téléchargement/navigation.', 'launcher' => $notIntegrated],
            ['iden' => 'A44', 'nom' => 'SATNAV_DOWNLOADED1', 'domaine' => 'Navigation', 'amont' => $idenOnly, 'champs' => 'IDEN défini dans VanIden.h; aucun traitement dans la table handlers du parseur JSON.', 'launcher' => 'Non décodé.'],
            ['iden' => 'AC4', 'nom' => 'SATNAV_DOWNLOADED2', 'domaine' => 'Navigation', 'amont' => $idenOnly, 'champs' => 'IDEN défini dans VanIden.h; aucun traitement dans la table handlers du parseur JSON.', 'launcher' => 'Non décodé.'],
            ['iden' => '744', 'nom' => 'WHEEL_SPEED', 'domaine' => 'Roues', 'amont' => $parse, 'champs' => 'Vitesses et compteurs d’impulsions des roues arrière gauche/droite.', 'launcher' => $notIntegrated],
            ['iden' => '8FC', 'nom' => 'ODOMETER', 'domaine' => 'Kilométrage', 'amont' => $parse, 'champs' => 'Deuxième valeur d’odomètre indépendante de celle de 0x8A4.', 'launcher' => $notIntegrated],
            ['iden' => '450', 'nom' => 'COM2000', 'domaine' => 'Commodo', 'amont' => $parse, 'champs' => 'Commutateurs d’éclairage et commandes de commodo/essuie-glace.', 'launcher' => $notIntegrated],
            ['iden' => '8EC', 'nom' => 'CDCHANGER_COMMAND', 'domaine' => 'Audio / commandes', 'amont' => $parse, 'champs' => 'Commandes liées au changeur CD.', 'launcher' => $notIntegrated],
            ['iden' => '8D4', 'nom' => 'MFD_TO_HEAD_UNIT', 'domaine' => 'Commandes MFD → autoradio', 'amont' => $parse, 'champs' => 'Commandes écran multifonction vers autoradio.', 'launcher' => $notIntegrated],
            ['iden' => 'ADC', 'nom' => 'AIR_CONDITIONER_DIAG', 'domaine' => 'Diagnostic climatisation', 'amont' => $idenOnly, 'champs' => 'IDEN défini dans VanIden.h; aucun traitement dans la table handlers du parseur JSON.', 'launcher' => 'Non décodé.'],
            ['iden' => 'A5C', 'nom' => 'AIR_CONDITIONER_DIAG_COMMAND', 'domaine' => 'Diagnostic climatisation', 'amont' => $idenOnly, 'champs' => 'IDEN défini dans VanIden.h; aucun traitement dans la table handlers du parseur JSON.', 'launcher' => 'Non décodé.'],
            ['iden' => 'B0E', 'nom' => 'SATNAV_GPS_INFO', 'domaine' => 'Navigation / GPS', 'amont' => $idenOnly, 'champs' => 'IDEN défini dans VanIden.h; aucun traitement dans la table handlers du parseur JSON.', 'launcher' => 'Non décodé.'],
        ];
    }
}
