<?php

declare(strict_types=1);

namespace PortailAsso\Core\Http\Controller;

use PortailAsso\Core\Infrastructure\Persistence\JournalLecteur;
use PortailAsso\Core\Infrastructure\Persistence\UtilisateurDepot;
use PortailAsso\Core\Kernel\Http\Request;
use PortailAsso\Core\Kernel\Http\Response;
use PortailAsso\Core\Kernel\Vues;

/** Journal d'administration et historique d'une entité (ACCEPTANCE_TESTS 4.3, 4.4). */
final class JournalController extends ControleurAbstrait
{
    public function __construct(
        private readonly Vues $vues,
        private readonly JournalLecteur $journal,
        private readonly UtilisateurDepot $utilisateurs,
    ) {
    }

    public function liste(Request $requete): Response
    {
        $texte = static fn (string $cle): string => \is_string($requete->query($cle)) ? trim($requete->query($cle)) : '';
        $date = static fn (string $cle): ?string => 1 === preg_match('/^\d{4}-\d{2}-\d{2}$/', $texte($cle)) ? $texte($cle) : null;
        $filtres = [
            'utilisateur' => ctype_digit($texte('utilisateur')) ? (int) $texte('utilisateur') : null,
            'type' => '' === $texte('type') ? null : $texte('type'),
            'entite' => '' === $texte('entite') ? null : $texte('entite'),
            'du' => $date('du'),
            'au' => $date('au'),
        ];
        $page = max(1, (int) $texte('page'));
        [$evenements, $total] = $this->journal->rechercher($filtres, $page);
        $pages = max(1, (int) ceil($total / JournalLecteur::PAR_PAGE));

        return $this->vues->reponse('journal/liste.html.twig', [
            'evenements' => $evenements,
            'total' => $total,
            'page' => min($page, $pages),
            'pages' => $pages,
            'filtres' => $filtres,
            'requete_filtres' => http_build_query(array_filter($filtres, static fn ($v): bool => null !== $v)),
            'types' => $this->journal->typesEvenements(),
            'entites' => $this->journal->typesEntites(),
            'comptes' => $this->utilisateurs->tous(),
        ], $requete);
    }

    public function historique(Request $requete, string $type, string $id): Response
    {
        return $this->vues->reponse('journal/historique.html.twig', [
            'entite_type' => $type,
            'entite_id' => (int) $id,
            'evenements' => $this->journal->historique($type, (int) $id),
        ], $requete);
    }
}
