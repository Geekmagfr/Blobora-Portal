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

    /** Nombre d'opérations quand plusieurs tables sont mélangées. */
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
            ['tables' => self::TABLES, 'nombres' => self::NOMBRES, 'secondes' => self::SECONDES], $requete);
    }
}
