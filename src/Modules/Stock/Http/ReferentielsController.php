<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Stock\Http;

use PortailAsso\Core\Http\Controller\ControleurAbstrait;
use PortailAsso\Core\Infrastructure\Persistence\JournalLecteur;
use PortailAsso\Core\Infrastructure\Persistence\ListeDepot;
use PortailAsso\Core\Kernel\Http\HttpException;
use PortailAsso\Core\Kernel\Http\Request;
use PortailAsso\Core\Kernel\Http\Response;
use PortailAsso\Core\Kernel\Vues;
use PortailAsso\Core\Service\OperationRefusee;
use PortailAsso\Modules\Stock\Domain\Categorie;
use PortailAsso\Modules\Stock\Domain\Famille;
use PortailAsso\Modules\Stock\Infrastructure\CategorieDepot;
use PortailAsso\Modules\Stock\Infrastructure\FamilleDepot;
use PortailAsso\Modules\Stock\Infrastructure\LieuDepot;
use PortailAsso\Modules\Stock\Service\GestionReferentiels;

/** Familles et catégories, et page d'accueil des référentiels (permission stock.referentiel.gerer). */
final class ReferentielsController extends ControleurAbstrait
{
    public function __construct(
        private readonly Vues $vues,
        private readonly FamilleDepot $familles,
        private readonly CategorieDepot $categories,
        private readonly LieuDepot $lieux,
        private readonly ListeDepot $listes,
        private readonly GestionReferentiels $gestion,
        private readonly JournalLecteur $journal,
    ) {
    }

    public function index(Request $requete): Response
    {
        $lieux = $this->lieux->tous();

        return $this->vues->reponse('@stock/referentiels/index.html.twig', [
            'familles' => $this->familles->toutes(),
            'nombres_categories' => $this->categories->nombresActives(),
            'nombre_lieux' => \count(array_filter($lieux, static fn ($l): bool => $l->actif)),
            'listes' => $this->listes->listes(['stock']),
        ], $requete);
    }

    public function nouvelleFamille(Request $requete): Response
    {
        return $this->formulaireFamille($requete, ['libelle' => '', 'prefixe' => '', 'pretable' => '1'], []);
    }

    public function creerFamille(Request $requete): Response
    {
        [$famille, $erreurs] = $this->gestion->creerFamille($requete->toutPost(), $this->utilisateur($requete));
        if (null === $famille) {
            $saisie = $requete->toutPost();

            return $this->formulaireFamille($requete, [
                'libelle' => self::chaine($saisie, 'libelle'),
                'prefixe' => self::chaine($saisie, 'prefixe'),
                'pretable' => self::chaine($saisie, 'pretable'),
            ], $erreurs, 422);
        }

        return $this->rediriger($requete, '/stock/familles/'.$famille->code, 'stock.familles.messages.creee');
    }

    public function famille(Request $requete, string $famille): Response
    {
        return $this->afficherFamille($requete, $this->trouverFamille($famille));
    }

    public function modifierFamille(Request $requete, string $famille): Response
    {
        $cible = $this->trouverFamille($famille);
        try {
            $erreurs = $this->gestion->modifierFamille($cible, $requete->toutPost(), $this->utilisateur($requete));
        } catch (OperationRefusee $e) {
            return $this->afficherFamille($requete, $this->trouverFamille($famille), ['general' => $e->cleMessage], [], 409);
        }
        if ([] !== $erreurs) {
            return $this->afficherFamille($requete, $cible, $erreurs, $requete->toutPost(), 422);
        }

        return $this->rediriger($requete, '/stock/familles/'.$cible->code, 'stock.familles.messages.modifiee');
    }

    public function monterFamille(Request $requete, string $famille): Response
    {
        $this->gestion->deplacerFamille($this->trouverFamille($famille), -1, $this->utilisateur($requete));

        return $this->rediriger($requete, '/stock/referentiels#famille-'.$famille);
    }

    public function descendreFamille(Request $requete, string $famille): Response
    {
        $this->gestion->deplacerFamille($this->trouverFamille($famille), 1, $this->utilisateur($requete));

        return $this->rediriger($requete, '/stock/referentiels#famille-'.$famille);
    }

    public function desactiverFamille(Request $requete, string $famille): Response
    {
        $this->gestion->activerFamille($this->trouverFamille($famille), false, $this->utilisateur($requete));

        return $this->rediriger($requete, '/stock/familles/'.$famille, 'stock.familles.messages.desactivee');
    }

    public function reactiverFamille(Request $requete, string $famille): Response
    {
        $this->gestion->activerFamille($this->trouverFamille($famille), true, $this->utilisateur($requete));

        return $this->rediriger($requete, '/stock/familles/'.$famille, 'stock.familles.messages.reactivee');
    }

    public function creerCategorie(Request $requete, string $famille): Response
    {
        $cible = $this->trouverFamille($famille);
        [$id, $erreurs] = $this->gestion->creerCategorie($cible, $requete->toutPost(), $this->utilisateur($requete));
        if (null === $id) {
            return $this->afficherFamille($requete, $cible, [], [], 422, $erreurs, self::chaine($requete->toutPost(), 'libelle'));
        }

        return $this->rediriger($requete, '/stock/familles/'.$cible->code.'#categories', 'stock.categories.messages.creee');
    }

    public function categorie(Request $requete, string $famille, string $id): Response
    {
        $cible = $this->trouverFamille($famille);

        return $this->afficherCategorie($requete, $cible, $this->trouverCategorie($cible, $id));
    }

    public function modifierCategorie(Request $requete, string $famille, string $id): Response
    {
        $cible = $this->trouverFamille($famille);
        $categorie = $this->trouverCategorie($cible, $id);
        try {
            $erreurs = $this->gestion->modifierCategorie($cible, $categorie, $requete->toutPost(), $this->utilisateur($requete));
        } catch (OperationRefusee $e) {
            return $this->afficherCategorie($requete, $cible, $this->trouverCategorie($cible, $id), ['general' => $e->cleMessage], [], 409);
        }
        if ([] !== $erreurs) {
            return $this->afficherCategorie($requete, $cible, $categorie, $erreurs, $requete->toutPost(), 422);
        }

        return $this->rediriger($requete, '/stock/familles/'.$cible->code.'#categories', 'stock.categories.messages.modifiee');
    }

    public function monterCategorie(Request $requete, string $famille, string $id): Response
    {
        return $this->actionCategorie($requete, $famille, $id, fn (Famille $f, Categorie $c) => $this->gestion->deplacerCategorie($f, $c, -1, $this->utilisateur($requete)), null, '#categorie-'.$id);
    }

    public function descendreCategorie(Request $requete, string $famille, string $id): Response
    {
        return $this->actionCategorie($requete, $famille, $id, fn (Famille $f, Categorie $c) => $this->gestion->deplacerCategorie($f, $c, 1, $this->utilisateur($requete)), null, '#categorie-'.$id);
    }

    public function desactiverCategorie(Request $requete, string $famille, string $id): Response
    {
        return $this->actionCategorie($requete, $famille, $id, fn (Famille $f, Categorie $c) => $this->gestion->activerCategorie($f, $c, false, $this->utilisateur($requete)), 'stock.categories.messages.desactivee');
    }

    public function reactiverCategorie(Request $requete, string $famille, string $id): Response
    {
        return $this->actionCategorie($requete, $famille, $id, fn (Famille $f, Categorie $c) => $this->gestion->activerCategorie($f, $c, true, $this->utilisateur($requete)), 'stock.categories.messages.reactivee');
    }

    public function supprimerCategorie(Request $requete, string $famille, string $id): Response
    {
        $cible = $this->trouverFamille($famille);
        $categorie = $this->trouverCategorie($cible, $id);
        try {
            $this->gestion->supprimerCategorie($cible, $categorie, $this->utilisateur($requete));
        } catch (OperationRefusee $e) {
            return $this->rediriger($requete, '/stock/familles/'.$cible->code.'/categories/'.$categorie->id, $e->cleMessage, 'erreur');
        }

        return $this->rediriger($requete, '/stock/familles/'.$cible->code.'#categories', 'stock.categories.messages.supprimee');
    }

    /** @param \Closure(Famille, Categorie): void $operation */
    private function actionCategorie(Request $requete, string $famille, string $id, \Closure $operation, ?string $message, string $ancre = '#categories'): Response
    {
        $cible = $this->trouverFamille($famille);
        $operation($cible, $this->trouverCategorie($cible, $id));

        return $this->rediriger($requete, '/stock/familles/'.$cible->code.$ancre, $message);
    }

    private function trouverFamille(string $code): Famille
    {
        return $this->familles->parCode($code) ?? throw HttpException::introuvable();
    }

    private function trouverCategorie(Famille $famille, string $id): Categorie
    {
        $categorie = $this->categories->parId((int) $id);
        if (null === $categorie || $categorie->familleId !== $famille->id) {
            throw HttpException::introuvable();
        }

        return $categorie;
    }

    /**
     * @param array<string, string> $valeurs
     * @param array<string, string> $erreurs
     */
    private function formulaireFamille(Request $requete, array $valeurs, array $erreurs, int $statut = 200): Response
    {
        return $this->vues->reponse('@stock/referentiels/famille_nouvelle.html.twig', ['valeurs' => $valeurs, 'erreurs' => $erreurs], $requete, $statut);
    }

    /**
     * @param array<string, string> $erreurs
     * @param array<string, mixed> $saisie
     * @param array<string, string> $erreursCategorie
     */
    private function afficherFamille(Request $requete, Famille $famille, array $erreurs = [], array $saisie = [], int $statut = 200, array $erreursCategorie = [], string $nouvelleCategorie = ''): Response
    {
        $valeurs = [
            'libelle' => $famille->libelle,
            'prefixe' => $famille->prefixeCode,
            'pretable' => $famille->pretable ? '1' : '',
            'version' => (string) $famille->version,
        ];
        if ([] !== $saisie) {
            $valeurs = ['libelle' => self::chaine($saisie, 'libelle'), 'prefixe' => self::chaine($saisie, 'prefixe') ?: $famille->prefixeCode, 'pretable' => self::chaine($saisie, 'pretable'), 'version' => self::chaine($saisie, 'version')];
        }

        return $this->vues->reponse('@stock/referentiels/famille.html.twig', [
            'famille' => $famille,
            'valeurs' => $valeurs,
            'erreurs' => $erreurs,
            'categories' => $this->categories->deLaFamille($famille->id),
            'erreurs_categorie' => $erreursCategorie,
            'nouvelle_categorie' => $nouvelleCategorie,
            'exemple_code' => $famille->codeObjet(max(1, $famille->prochainNumero)),
            'historique' => $this->journal->historique(GestionReferentiels::FAMILLE, $famille->id, 20),
        ], $requete, $statut);
    }

    /**
     * @param array<string, string> $erreurs
     * @param array<string, mixed> $saisie
     */
    private function afficherCategorie(Request $requete, Famille $famille, Categorie $categorie, array $erreurs = [], array $saisie = [], int $statut = 200): Response
    {
        return $this->vues->reponse('@stock/referentiels/categorie.html.twig', [
            'famille' => $famille,
            'categorie' => $categorie,
            'valeurs' => [
                'libelle' => [] === $saisie ? $categorie->libelle : self::chaine($saisie, 'libelle'),
                'version' => [] === $saisie || isset($erreurs['general']) ? (string) $categorie->version : self::chaine($saisie, 'version'),
            ],
            'erreurs' => $erreurs,
            'utilisations' => $this->gestion->utilisationsCategorie($categorie),
            'historique' => $this->journal->historique(GestionReferentiels::CATEGORIE, $categorie->id, 20),
        ], $requete, $statut);
    }

    /** @param array<string, mixed> $saisie */
    private static function chaine(array $saisie, string $cle): string
    {
        return \is_string($saisie[$cle] ?? null) ? $saisie[$cle] : '';
    }
}
