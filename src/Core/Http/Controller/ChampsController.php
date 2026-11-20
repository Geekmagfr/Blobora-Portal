<?php

declare(strict_types=1);

namespace PortailAsso\Core\Http\Controller;

use PortailAsso\Core\Domain\Champ\CibleChampsInterface;
use PortailAsso\Core\Domain\Champ\DefinitionChamp;
use PortailAsso\Core\Domain\Champ\TypeChamp;
use PortailAsso\Core\Infrastructure\Persistence\ChampDepot;
use PortailAsso\Core\Infrastructure\Persistence\JournalLecteur;
use PortailAsso\Core\Kernel\Http\HttpException;
use PortailAsso\Core\Kernel\Http\Request;
use PortailAsso\Core\Kernel\Http\Response;
use PortailAsso\Core\Kernel\Vues;
use PortailAsso\Core\Service\GestionChamps;
use PortailAsso\Core\Service\OperationRefusee;

/**
 * Administration des champs personnalisés (permission core.champ.gerer,
 * administrateur, vérifiée par le noyau). Seules les cibles des modules actifs
 * sont proposées.
 */
final class ChampsController extends ControleurAbstrait
{
    public function __construct(
        private readonly Vues $vues,
        private readonly ChampDepot $depot,
        private readonly GestionChamps $gestion,
        private readonly JournalLecteur $journal,
    ) {
    }

    public function index(Request $requete): Response
    {
        $groupes = [];
        foreach ($this->gestion->cibles() as $cible) {
            $champs = [];
            foreach ($this->depot->tous($cible->code()) as $champ) {
                $champs[] = [
                    'champ' => $champ,
                    'portee' => $this->gestion->libellePortee($cible, $champ->familleId, $champ->categorieId),
                    'valeurs' => $this->gestion->nombreValeurs($cible, $champ),
                ];
            }
            $groupes[] = ['cible' => $cible, 'champs' => $champs];
        }

        return $this->vues->reponse('admin/champs/index.html.twig', ['groupes' => $groupes], $requete);
    }

    public function nouveau(Request $requete, string $cible): Response
    {
        return $this->formulaire($requete, $this->trouverCible($cible), null, [], ['type' => TypeChamp::Texte->value, 'public' => '1']);
    }

    public function creer(Request $requete, string $cible): Response
    {
        $c = $this->trouverCible($cible);
        [$id, $erreurs] = $this->gestion->creer($c, $requete->toutPost(), $this->utilisateur($requete));
        if (null === $id) {
            return $this->formulaire($requete, $c, null, $erreurs, $requete->toutPost(), 422);
        }

        return $this->rediriger($requete, '/admin/champs#champ-'.$id, 'core.champs.messages.cree');
    }

    public function fiche(Request $requete, string $id): Response
    {
        [$cible, $champ] = $this->trouverChamp($id);

        return $this->formulaire($requete, $cible, $champ);
    }

    public function modifier(Request $requete, string $id): Response
    {
        [$cible, $champ] = $this->trouverChamp($id);
        try {
            $erreurs = $this->gestion->modifier($cible, $champ, $requete->toutPost(), $this->utilisateur($requete));
        } catch (OperationRefusee $e) {
            [$cible, $champ] = $this->trouverChamp($id);

            return $this->formulaire($requete, $cible, $champ, ['general' => $e->cleMessage], [], 409);
        }
        if ([] !== $erreurs) {
            return $this->formulaire($requete, $cible, $champ, $erreurs, $requete->toutPost(), 422);
        }

        return $this->rediriger($requete, '/admin/champs#champ-'.$champ->id, 'core.champs.messages.modifie');
    }

    public function monter(Request $requete, string $id): Response
    {
        return $this->action($requete, $id, fn (CibleChampsInterface $c, DefinitionChamp $d) => $this->gestion->deplacer($c, $d, -1, $this->utilisateur($requete)), null);
    }

    public function descendre(Request $requete, string $id): Response
    {
        return $this->action($requete, $id, fn (CibleChampsInterface $c, DefinitionChamp $d) => $this->gestion->deplacer($c, $d, 1, $this->utilisateur($requete)), null);
    }

    public function desactiver(Request $requete, string $id): Response
    {
        return $this->action($requete, $id, fn (CibleChampsInterface $c, DefinitionChamp $d) => $this->gestion->desactiver($c, $d, $this->utilisateur($requete)), 'core.champs.messages.desactive');
    }

    public function reactiver(Request $requete, string $id): Response
    {
        return $this->action($requete, $id, fn (CibleChampsInterface $c, DefinitionChamp $d) => $this->gestion->reactiver($c, $d, $this->utilisateur($requete)), 'core.champs.messages.reactive');
    }

    public function supprimer(Request $requete, string $id): Response
    {
        [$cible, $champ] = $this->trouverChamp($id);
        try {
            $this->gestion->supprimer($cible, $champ, $this->utilisateur($requete));
        } catch (OperationRefusee $e) {
            return $this->rediriger($requete, '/admin/champs/'.$champ->id, $e->cleMessage, 'erreur');
        }

        return $this->rediriger($requete, '/admin/champs', 'core.champs.messages.supprime', 'succes', ['libelle' => $champ->libelle]);
    }

    /** @param \Closure(CibleChampsInterface, DefinitionChamp): void $operation */
    private function action(Request $requete, string $id, \Closure $operation, ?string $message): Response
    {
        [$cible, $champ] = $this->trouverChamp($id);
        try {
            $operation($cible, $champ);
        } catch (OperationRefusee $e) {
            return $this->rediriger($requete, '/admin/champs#champ-'.$champ->id, $e->cleMessage, 'erreur');
        }

        return $this->rediriger($requete, '/admin/champs#champ-'.$champ->id, $message);
    }

    private function trouverCible(string $code): CibleChampsInterface
    {
        return $this->gestion->cible($code) ?? throw HttpException::introuvable();
    }

    /** @return array{0: CibleChampsInterface, 1: DefinitionChamp} */
    private function trouverChamp(string $id): array
    {
        $champ = $this->depot->parId((int) $id);
        $cible = null === $champ ? null : $this->gestion->cible($champ->cible);
        if (null === $champ || null === $cible) {
            throw HttpException::introuvable();
        }

        return [$cible, $champ];
    }

    /**
     * @param array<string, string> $erreurs
     * @param array<string, mixed> $saisie
     */
    private function formulaire(Request $requete, CibleChampsInterface $cible, ?DefinitionChamp $champ, array $erreurs = [], array $saisie = [], int $statut = 200): Response
    {
        $texte = static fn (string $cle, string $defaut = ''): string => \is_string($saisie[$cle] ?? null) ? $saisie[$cle] : $defaut;
        $coche = static fn (string $cle, bool $defaut): bool => [] === $saisie ? $defaut : \in_array($saisie[$cle] ?? null, ['1', 'on'], true);
        $borne = static fn (?float $b): string => null === $b ? '' : str_replace('.', ',', rtrim(rtrim(number_format($b, 4, '.', ''), '0'), '.'));
        $nombre = null === $champ ? 0 : $this->gestion->nombreValeurs($cible, $champ);
        $types = [];
        foreach ($cible->types() as $type) {
            $types[] = ['valeur' => $type->value, 'libelle' => $type->libelle()];
        }
        $portees = [];
        foreach ($cible->portees() as $cle => $portee) {
            $portees[] = ['valeur' => (string) $cle, 'libelle' => $portee['libelle']];
        }

        return $this->vues->reponse('admin/champs/formulaire.html.twig', [
            'cible' => $cible,
            'champ' => $champ,
            'nombre_valeurs' => $nombre,
            'type_verrouille' => $nombre > 0,
            'types' => $types,
            'portees' => $portees,
            'filtrables' => array_values(array_map(static fn (TypeChamp $t): string => $t->value, array_filter(TypeChamp::cases(), static fn (TypeChamp $t): bool => $t->estFiltrable()))),
            'valeurs' => [
                'libelle' => $texte('libelle', $champ->libelle ?? ''),
                'code' => $texte('code', $champ->code ?? ''),
                'aide' => $texte('aide', $champ->aide ?? ''),
                'type' => $texte('type', $champ?->type->value ?? TypeChamp::Texte->value),
                'portee' => $texte('portee', null === $champ ? '' : $this->gestion->clePortee($cible, $champ)),
                'valeurs' => $texte('valeurs', implode("\n", $champ->valeurs ?? [])),
                'min' => $texte('min', $borne($champ?->min)),
                'max' => $texte('max', $borne($champ?->max)),
                'unite' => $texte('unite', $champ->unite ?? ''),
                'obligatoire' => $coche('obligatoire', $champ->obligatoire ?? false),
                'filtrable' => $coche('filtrable', $champ->filtrable ?? false),
                'public' => $coche('public', $champ->public ?? false),
                'version' => (string) ($champ->version ?? 0),
            ],
            'erreurs' => $erreurs,
            'historique' => null === $champ ? [] : $this->journal->historique(GestionChamps::TYPE, $champ->id, 20),
        ], $requete, $statut);
    }
}
