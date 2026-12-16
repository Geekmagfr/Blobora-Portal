<?php

declare(strict_types=1);

namespace Blobora\Modules\Cloud\Domain;

/** Read-only inventory of VanLiveConnect IDEN definitions and active JSON handlers (MIT). */
final class CatalogueVan
{
    /** @return list<array{iden: string, nom: string, domaine: string, amont: string, champs: string, launcher: string, longueur: string, detail: string}> */
    public static function identifiantsDocumentes(): array
    {
        return self::identifiants();
    }

    /** @return list<array{iden: string, nom: string, domaine: string, amont: string, champs: string, launcher: string, longueur: string, detail: string}> */
    public static function identifiants(): array
    {
        $parse = 'Parseur VanLiveConnect';
        $idenOnly = 'IDEN déclaré · pas de parseur JSON actif';
        $notIntegrated = 'Champs JSON VanLiveConnect acceptés localement · transport à raccorder';
        $partial = 'Sous-ensemble décodé · reste à intégrer';
        $launcherSupported = ['E24', '8A4', '9C4', '4FC', '8C4', '564', '524', '824', '664', '554', '984', '4D4', '5E4', '464', '4DC', '4EC', '744', '8FC', '450', '8EC', '8D4'];
        $items = [
            ['iden' => 'E24', 'nom' => 'VIN', 'domaine' => 'Identification', 'amont' => $parse, 'champs' => 'VIN de 17 caractères ; le caractère 7 sert aussi à déduire une famille de carburant.', 'launcher' => 'Décodé et conservé localement ; jamais journalisé ni transmis.'],
            ['iden' => '8A4', 'nom' => 'ENGINE', 'domaine' => 'Combiné / moteur', 'amont' => $parse, 'champs' => 'Luminosité combiné, position de clé, moteur en marche, mode économie, marche arrière, remorque, température moteur, odomètre, température extérieure.', 'launcher' => $partial],
            ['iden' => '9C4', 'nom' => 'HEAD_UNIT_STALK', 'domaine' => 'Commandes sous volant', 'amont' => $parse, 'champs' => 'Boutons suivant/précédent, volume ±, source, position de molette et compteur de rotation.', 'launcher' => $notIntegrated],
            ['iden' => '4FC', 'nom' => 'LIGHTS_STATUS', 'domaine' => 'Combiné / éclairage', 'amont' => $parse, 'champs' => 'Porte ouverte (état global), feux, clignotants, warnings, préchauffage, échéance entretien, régulateur/limiteur et consigne, niveau carburant parfois, niveau et température d’huile selon version.', 'launcher' => $partial],
            ['iden' => '8C4', 'nom' => 'DEVICE_REPORT', 'domaine' => 'Équipements / écran', 'amont' => $parse, 'champs' => 'Annonces de l’autoradio et des équipements : tuner, cassette, CD, touches annoncées et présence de périphériques.', 'launcher' => $notIntegrated],
            ['iden' => '564', 'nom' => 'CAR_STATUS1', 'domaine' => 'Ouvrants / ordinateur de bord', 'amont' => $parse, 'champs' => '4 portes + coffre; trajets 1/2, consommations moyennes et instantanée, vitesses moyennes, autonomie, vitesse moyenne mobile, puissance/couple calculés.', 'launcher' => 'Ouvrants et mesures de trajet intégrés; 307 à confirmer.'],
            ['iden' => '524', 'nom' => 'CAR_STATUS2', 'domaine' => 'Alertes véhicule', 'amont' => $parse, 'champs' => 'Bits d’alertes traduits selon la langue du MFD, message courant et icône de notification ; état séparé du verrouillage des portes.', 'launcher' => $notIntegrated],
            ['iden' => '824', 'nom' => 'DASHBOARD', 'domaine' => 'Compteur', 'amont' => $parse, 'champs' => 'Régime moteur et vitesse véhicule.', 'launcher' => $partial],
            ['iden' => '664', 'nom' => 'DASHBOARD_BUTTONS', 'domaine' => 'Compteur / commandes', 'amont' => $parse, 'champs' => 'Bouton warnings, verrouillage, luminosité programmée, ESP, carburant filtré en litres.', 'launcher' => $partial],
            ['iden' => '554', 'nom' => 'HEAD_UNIT', 'domaine' => 'Radio / autoradio', 'amont' => $parse, 'champs' => 'États détaillés selon la source : tuner/fréquence/recherche, cassette, présélections, CD interne et changeur CD.', 'launcher' => $notIntegrated],
            ['iden' => '984', 'nom' => 'MFD_LANGUAGE_UNITS', 'domaine' => 'Écran multifonction', 'amont' => $parse, 'champs' => 'Langue, unités température/distance/heure.', 'launcher' => $notIntegrated],
            ['iden' => '4D4', 'nom' => 'AUDIO_SETTINGS', 'domaine' => 'Radio / audio', 'amont' => $parse, 'champs' => 'Alimentation radio, source, mute, volume, basses/aigus, loudness, balance, fader, auto-volume et état de l’afficheur.', 'launcher' => $notIntegrated],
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
            ['iden' => '744', 'nom' => 'WHEEL_SPEED', 'domaine' => 'Roues', 'amont' => $parse, 'champs' => 'Vitesses et compteurs d’impulsions des roues arrière gauche et droite.', 'launcher' => $notIntegrated],
            ['iden' => '8FC', 'nom' => 'ODOMETER', 'domaine' => 'Kilométrage', 'amont' => $parse, 'champs' => 'Deuxième valeur d’odomètre indépendante de celle de 0x8A4.', 'launcher' => $notIntegrated],
            ['iden' => '450', 'nom' => 'COM2000', 'domaine' => 'Commodo', 'amont' => $parse, 'champs' => 'Feux, clignotants, essuie-glaces/lave-glaces, bouton trip et commandes audio (source, volume, recherche, molette).', 'launcher' => $notIntegrated],
            ['iden' => '8EC', 'nom' => 'CDCHANGER_COMMAND', 'domaine' => 'Audio / commandes', 'amont' => $parse, 'champs' => 'Commandes liées au changeur CD.', 'launcher' => $notIntegrated],
            ['iden' => '8D4', 'nom' => 'MFD_TO_HEAD_UNIT', 'domaine' => 'Commandes MFD → autoradio', 'amont' => $parse, 'champs' => 'Commandes du MFD destinées à l’autoradio, interprétées selon leur commande et leur contenu.', 'launcher' => $notIntegrated],
            ['iden' => 'ADC', 'nom' => 'AIR_CONDITIONER_DIAG', 'domaine' => 'Diagnostic climatisation', 'amont' => $idenOnly, 'champs' => 'IDEN défini dans VanIden.h; aucun traitement dans la table handlers du parseur JSON.', 'launcher' => 'Non décodé.'],
            ['iden' => 'A5C', 'nom' => 'AIR_CONDITIONER_DIAG_COMMAND', 'domaine' => 'Diagnostic climatisation', 'amont' => $idenOnly, 'champs' => 'IDEN défini dans VanIden.h; aucun traitement dans la table handlers du parseur JSON.', 'launcher' => 'Non décodé.'],
            ['iden' => 'B0E', 'nom' => 'SATNAV_GPS_INFO', 'domaine' => 'Navigation / GPS', 'amont' => $idenOnly, 'champs' => 'IDEN défini dans VanIden.h; aucun traitement dans la table handlers du parseur JSON.', 'launcher' => 'Non décodé.'],
        ];

        $longueurs = [
            'E24' => '17 octets', '8A4' => '7 octets', '9C4' => '2 octets', '4FC' => '11 ou 14 octets',
            '8C4' => '1 à 3 octets', '564' => '27 octets', '524' => '14 ou 16 octets', '824' => '7 octets',
            '664' => '11 ou 12 octets', '554' => 'variable selon le type d’information', '984' => '5 octets',
            '4D4' => '11 octets', '5E4' => '2 octets', '464' => '5 octets', '4DC' => '7 octets',
            '4EC' => 'variable selon la cartouche et le lecteur', '54E' => '6 octets', '7CE' => 'variable',
            '8CE' => 'variable', '9CE' => '16 octets', '64E' => 'variable', '6CE' => 'variable',
            '94E' => 'variable', '74E' => '27 octets', '6F4' => '0 octet', 'A44' => 'inconnue · non parsée',
            'AC4' => 'inconnue · non parsée', '744' => '5 octets déclarés · 8 octets lus par le parseur', '8FC' => '5 octets', '450' => '10 octets',
            '8EC' => '2 octets', '8D4' => 'variable', 'ADC' => 'inconnue · non parsée',
            'A5C' => 'inconnue · non parsée', 'B0E' => 'inconnue · non parsée',
        ];
        $details = [
            'E24' => 'Le parseur valide une chaîne VIN alphanumérique de 17 caractères et examine le caractère 7 pour une famille de carburant. Cette donnée est identifiante : le Launcher la garde locale, sans journal ni synchronisation.',
            '8A4' => 'Octet 0 : luminosité et éclairage du combiné. Octet 1 : position de clé, moteur en marche, mode économie, marche arrière et remorque. Octet 2 : température moteur (brut − 38 °C, 0xFF invalide). Octets 3–5 : odomètre grand-boutiste ÷ 10. Octet 6 : température extérieure (brut ÷ 2 − 40 °C, 0xFF invalide).',
            '9C4' => 'Octet 0 : bits 7/6 = suivant/précédent, bit 3/2 = volume +/−, bit 1 = source ; bits 4–5 = compteur de débordement de la molette. Octet 1 − 0x80 donne la position de molette. Les appuis et relâchements restent des événements distincts pour le Launcher.',
            '4FC' => 'Longueur 11 ou 14. Octet 1 bit 0 : porte ouverte globale ; octets 2–3 : distance entretien par pas de 20 km et bit de retard ; octet 5 : feux/antibrouillards. La variante longue ajoute les champs régulateur/limiteur. Température et niveau d’huile sont conditionnels ; niveau d’huile ne signifie pas pression.',
            '8C4' => 'Rapport d’équipement de 1 à 3 octets. Le sous-type 0x8A annonce tuner, cassette, CD, états audio ou appuis de touches ; le parseur associe certains codes aux boutons (volume, recherche, source, présélection). Les autres formes dépendent du type d’équipement.',
            '564' => 'Octet 7 : états des quatre portes et du coffre (bits 7 à 3). Octets 11–13 : vitesses moyennes/mobile. Octets 14–25 : trajets, consommations et autonomie ; les marqueurs 0xFFFF sont invalides. Puissance/couple sont calculés par VanLiveConnect, pas mesurés directement.',
            '524' => 'Les bits des octets décrivent une liste d’alertes traduite dans la langue active du MFD. L’octet 9 identifie le message actuellement affiché ; octets 8 et 9 contribuent aussi à l’état de verrouillage et à la notification. Les longueurs 14/16 représentent les variantes amont.',
            '824' => 'Octets 0–1 : régime moteur grand-boutiste ÷ 8. Octets 2–3 : vitesse grand-boutiste ÷ 100 en km/h. Les valeurs 0xFFFF sont absentes/invalides ; les autres octets portent des états de combiné.',
            '664' => 'Variantes de 11/12 octets. Les bits de l’octet 0 indiquent notamment le bouton warnings ; l’octet 2 transporte verrouillage et luminosité programmée ; l’octet 3 l’ESP ; l’octet 4 un niveau de carburant par demi-litre. Les autres positions dépendent de la variante.',
            '554' => 'Le deuxième octet sélectionne la famille (tuner, cassette, présélection, changeur ou CD). Les tailles et champs changent selon la source : tuner/fréquence/RDS/recherche, informations de piste, cassette ou CD. Les variantes non reconnues ne doivent pas être interprétées comme une valeur connue.',
            '984' => 'Octet 3 : langue (français, anglais, allemand, espagnol, italien, néerlandais). Dans l’octet 4, les bits 1/2/3 indiquent respectivement Fahrenheit, miles et format horaire 24 h ; sans ces bits, le parseur annonce Celsius, km et 12 h.',
            '4D4' => 'Octet 2 bit 0 : autoradio allumé. Octet 4 : source (tuner, cassette/CD, changeur ou audio navigation), présence cassette/CD et mute. Octet 5 : volume ; octets 6–7 : balance/fader ; les octets suivants décrivent basses, aigus, loudness et états d’affichage.',
            '5E4' => 'Les deux octets forment un état grand-boutiste : écran MFD éteint/allumé ou remise à zéro du trajet 1/2. Les remises à zéro sont des événements ; l’allumage/arrêt est un état. VanLiveConnect utilise aussi ces transitions pour synchroniser l’interface MFD.',
            '464' => 'Octet 0 : icône climatisation, recyclage et dégivrage arrière. Octet 4 : vitesse de soufflerie rapportée ; VanLiveConnect calcule une consigne en tenant compte des options chauffage arrière et icône AC. Garder la valeur mesurée séparée de la valeur calculée.',
            '4DC' => 'Octet 0 : contact, climatisation activée, chauffage arrière et compresseur. Octet 1 : transition de contact. Octet 2 : pression condenseur ÷ 4 bar. Octets 3–4 : évaporateur grand-boutiste ÷ 10 − 40 °C. Les octets restants complètent l’état.',
            '4EC' => 'Messages de présence, cartouche et état du changeur ; la longueur varie avec le sous-type. Le parseur publie les états reconnus, sans que cela signifie que le Launcher commande le changeur.',
            '54E' => 'État de navigation, de guidage et de disponibilité du système. La longueur active déclarée est six octets ; les champs précis sont propres au format de navigation amont.',
            '7CE' => 'Message de statut de navigation à longueur variable. Le parseur suit les demandes et l’état de guidage ; il peut contenir plusieurs variantes et fragments.',
            '8CE' => 'Troisième famille d’état de navigation. Les données sont interprétées par le parseur amont selon les indicateurs présents ; la longueur est variable.',
            '9CE' => 'Bloc de 16 octets lié aux données d’instruction de guidage et aux icônes de manœuvre. Ce n’est pas une mesure de vitesse ou de position à afficher sans son contexte de navigation.',
            '64E' => 'Message de guidage à longueur variable : détails de manœuvre, étapes et informations associées au parcours.',
            '6CE' => 'Rapports de navigation : rues, destinations, listes de services et informations de guidage ; le format varie avec le sous-type.',
            '94E' => 'Commandes utilisateur du MFD adressées au système de navigation. C’est un flux de commande observé, pas une autorisation pour le Launcher d’émettre sur le VAN.',
            '74E' => 'Message de 27 octets de navigation vers MFD, destiné à l’affichage des informations de guidage.',
            '6F4' => 'Événement sans payload : indique le début d’un téléchargement de données de navigation.',
            'A44' => 'IDEN présent dans VanIden.h mais absent de la table des parseurs JSON actifs. VanLiveConnect ne documente donc ni longueur ni champs décodés.',
            'AC4' => 'IDEN présent dans VanIden.h mais absent de la table des parseurs JSON actifs. VanLiveConnect ne documente donc ni longueur ni champs décodés.',
            '744' => 'Écart à vérifier dans la source amont : la table des handlers déclare cinq octets, mais `ParseWheelSpeedPkt` lit les octets 0 à 7 pour produire les vitesses et compteurs des roues arrière. Il ne faut donc pas supposer que cinq octets suffisent ; sécuriser et vérifier la longueur réelle sur la voiture avant de reprendre ce décodeur.',
            '8FC' => 'Bloc de cinq octets portant une valeur d’odomètre distincte de celle de 0x8A4. L’odomètre reste une donnée cumulative ; comparer les deux sources sans les fusionner silencieusement.',
            '450' => 'Payload de dix octets. Octet 1 : positions du commutateur d’éclairage (auto, antibrouillard, appel/plein phare, arrêt, veilleuses, codes). Octet 2 : essuie-glaces/lave-glaces et modes avant/arrière. Octet 3 : clignotants. Octets 5–6 : touches radio et position molette. Ces événements recoupent parfois 0x9C4.',
            '8EC' => 'Deux octets forment un code de commande changeur CD (par exemple mise sous/hors tension, changement de disque ou de piste). Il est décodé en événement observé ; le Launcher n’émet pas de commande.',
            '8D4' => 'Commandes de l’écran multifonction dirigées vers l’autoradio. Longueur variable et interprétation selon le sous-type ; conserver le sens « MFD vers autoradio » sans les rejouer sur le bus.',
            'ADC' => 'IDEN défini dans VanIden.h mais sans entrée dans la table handlers : longueur et format non décodés par VanLiveConnect.',
            'A5C' => 'IDEN défini dans VanIden.h mais sans entrée dans la table handlers : longueur et format non décodés par VanLiveConnect.',
            'B0E' => 'IDEN défini dans VanIden.h mais sans entrée dans la table handlers : longueur et format non décodés par VanLiveConnect.',
        ];

        return array_map(static function (array $item) use ($longueurs, $details, $launcherSupported, $notIntegrated): array {
            if (\in_array($item['iden'], $launcherSupported, true) && !\in_array($item['iden'], ['8A4', '564', '664', '4FC', '464', '4DC', '824'], true)) {
                $item['launcher'] = $item['iden'] === 'E24'
                    ? 'Décodé et conservé localement ; jamais journalisé ni transmis.'
                    : $notIntegrated;
            } elseif (\in_array($item['iden'], ['8A4', '564', '664', '4FC', '464', '4DC', '824'], true)) {
                $item['launcher'] = 'Signaux de base décodés ; champs détaillés à compléter.';
            }
            $item['longueur'] = $longueurs[$item['iden']] ?? 'non documentée';
            $item['detail'] = $details[$item['iden']] ?? $item['champs'];
            return $item;
        }, $items);
    }
}
