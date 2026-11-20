<?php

declare(strict_types=1);

namespace PortailAsso\Core\Http\Controller;

use PortailAsso\Core\Infrastructure\Persistence\ParametreDepot;
use PortailAsso\Core\Kernel\Http\HttpException;
use PortailAsso\Core\Kernel\Http\Request;
use PortailAsso\Core\Kernel\Http\Response;
use PortailAsso\Core\Taches\Planificateur;

/**
 * Déclenchement des tâches par une adresse secrète, pour les hébergements sans
 * cron (ACCEPTANCE_TESTS 4.10). Seule l'empreinte du jeton est conservée ; un
 * jeton absent ou faux répond 404, comme une adresse inexistante.
 */
final class CronController extends ControleurAbstrait
{
    public function __construct(
        private readonly ParametreDepot $parametres,
        private readonly Planificateur $planificateur,
    ) {
    }

    public function executer(Request $requete, string $jeton): Response
    {
        $empreinte = $this->parametres->lire('cron.jeton_hash');
        if (!\is_string($empreinte) || 64 !== \strlen($empreinte) || !hash_equals($empreinte, hash('sha256', $jeton))) {
            throw HttpException::introuvable();
        }
        $resultats = $this->planificateur->executer('web');
        if (null === $resultats) {
            return Response::texte("Exécution déjà en cours.\n", 409)->avecEntete('Cache-Control', 'no-store');
        }
        $lignes = array_map(static fn (array $r): string => sprintf('%s : %s %s', $r['nom'], $r['statut'], $r['rapport']), $resultats);

        return Response::texte(implode("\n", $lignes)."\n")->avecEntete('Cache-Control', 'no-store');
    }
}
