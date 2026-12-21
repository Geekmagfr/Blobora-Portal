<?php

declare(strict_types=1);

namespace Blobora\Modules\Sco\Http;

use Blobora\Core\Http\Controller\ControleurAbstrait;
use Blobora\Core\Kernel\Http\Request;
use Blobora\Core\Kernel\Http\Response;
use Blobora\Core\Kernel\Vues;

/**
 * Exercices (SPECIFICATION §10 bis) : le jeu se déroule entièrement dans le navigateur. Aucune donnée
 * d'enfant n'est lue ni enregistrée, donc aucune écriture ni dépendance au référentiel des enfants.
 */
final class ExercicesController extends ControleurAbstrait
{
    /** Tables proposées, chacune de 0 à 10. */
    private const TABLES = [1, 2, 3, 4, 5, 6, 7, 8, 9, 10];

    /** Classes proposées, par cycle ; leurs compétences sont dans calcul-mental-moteur.js. */
    private const NIVEAUX = [2 => ['cp', 'ce1', 'ce2'], 3 => ['cm1', 'cm2', 'sixieme']];

    /** Compétences du moteur, dont le libellé est transmis à la page (parité vérifiée par VieScolaireTest). */
    private const COMPETENCES = [
        'tables_addition', 'plus_1_2', 'plus_dizaines_100', 'complement_dizaine', 'plus_unites_100', 'plus_9', 'plus_deux_nombres_100',
        'plus_dizaines_centaines', 'plus_9_19_29', 'plus_8_a_39', 'plus_8_a_99', 'plus_rang_decimal', 'plus_entier_decimal', 'plus_decimaux_10',
        'plus_decimaux', 'moins_1_2', 'tables_soustraction', 'moins_dizaines_100', 'moins_dizaines_centaines', 'moins_unites', 'moins_9', 'moins_9_a_39',
        'moins_8_a_39', 'moins_8_a_99', 'moins_rang_decimal', 'moins_entier_decimal', 'moins_decimaux', 'doubles_mots', 'tables_multiplication',
        'doubles_ce1', 'doubles_ce2', 'multiples_25', 'fois_10', 'fois_11_a_19', 'fois_10_100', 'fois_4_8', 'fois_dizaines', 'fois_11_a_99',
        'fois_10_100_1000', 'decimal_fois_10', 'fois_dizaines_centaines', 'fois_5', 'decimal_fois_10_100_1000', 'fois_grands_rangs', 'double_decimal',
        'decimal_fois_5_50', 'fois_dixieme', 'produit_decimaux', 'moities_mots', 'moitie_pair_100', 'moities_ce1', 'moitie_pair_1000', 'tables_a_trou',
        'tables_division', 'moities_ce2', 'faits_60_100', 'decimal_divise_10', 'decimal_divise_10_100_1000', 'divise_4_8', 'moities_impairs',
        'moitie_decimal', 'decimal_divise_chiffre',
    ];

    /** Nombre de calculs d'un exercice, sauf pour une seule table. */
    private const NOMBRES = [10, 20, 30, 50];

    /** Secondes par opération avec le chronomètre. */
    private const SECONDES = [5, 10, 15, 20, 30];

    public function __construct(private readonly Vues $vues)
    {
    }

    public function sommaire(Request $requete): Response
    {
        return $this->vues->reponse('@sco/exercices/sommaire.html.twig', [], $requete);
    }

    public function calculMental(Request $requete): Response
    {
        return $this->vues->reponse('@sco/exercices/calcul_mental.html.twig',
            ['niveaux' => self::NIVEAUX, 'competences' => self::COMPETENCES, 'tables' => self::TABLES, 'nombres' => self::NOMBRES, 'secondes' => self::SECONDES], $requete);
    }
}
