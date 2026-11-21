<?php

declare(strict_types=1);

namespace PortailAsso\Modules\Stock\Service;

use PortailAsso\Core\Domain\Securite\Utilisateur;
use PortailAsso\Core\Infrastructure\Persistence\Connexion;
use PortailAsso\Core\Infrastructure\Persistence\JournalWriter;
use PortailAsso\Core\Infrastructure\Persistence\ListeDepot;
use PortailAsso\Core\Service\OperationRefusee;
use PortailAsso\Modules\Stock\Domain\Article\ReglesArticle;
use PortailAsso\Modules\Stock\Domain\Article\TypeMouvementArticle;
use PortailAsso\Modules\Stock\Domain\Inventaire\DecisionInventaire;
use PortailAsso\Modules\Stock\Domain\Inventaire\Inventaire;
use PortailAsso\Modules\Stock\Domain\Inventaire\StatutInventaire;
use PortailAsso\Modules\Stock\Domain\Regroupement\ReglesRegroupement;
use PortailAsso\Modules\Stock\Infrastructure\ArticleDepot;
use PortailAsso\Modules\Stock\Infrastructure\InventaireDepot;
use PortailAsso\Modules\Stock\Infrastructure\LieuDepot;
use PortailAsso\Modules\Stock\Infrastructure\ObjetDepot;

/**
 * Inventaire d'un lieu (SPECIFICATION.md §12.3 ; décisions du 20/11/2026, phase 17).
 *
 * - Ouverture (bénévole) : liste figée des objets attendus et des quantités
 *   d'articles du lieu ; un seul inventaire en cours par lieu.
 * - Pointage (bénévole) par scan du QR code, saisie du code ou bouton ; un objet
 *   d'un autre lieu trouvé ici est ajouté (« trouvé ailleurs »). Comptage des
 *   articles.
 * - Clôture (gestionnaire), tout ou rien : chaque manquant est déclaré perdu
 *   (sortie « Perdu ou volé »), déplacé ou laissé ; chaque objet trouvé ailleurs
 *   est rangé ici ou laissé ; chaque article compté dont la quantité diffère est
 *   ajusté (motif « Inventaire INV-… »). Tout est journalisé.
 */
final class GestionInventaires
{
    public const TYPE = 'stock.inventaire';

    public function __construct(
        private readonly InventaireDepot $inventaires,
        private readonly ObjetDepot $objets,
        private readonly ArticleDepot $articles,
        private readonly LieuDepot $lieux,
        private readonly ListeDepot $listes,
        private readonly GestionObjets $gestionObjets,
        private readonly GestionSorties $sorties,
        private readonly GestionArticles $gestionArticles,
        private readonly Connexion $connexion,
        private readonly JournalWriter $journal,
    ) {
    }

    /**
     * @param array<string, mixed> $saisie lieu, commentaire
     *
     * @return array{0: ?int, 1: array<string, string>} identifiant, erreurs
     */
    public function ouvrir(array $saisie, Utilisateur $auteur): array
    {
        $lieu = $this->lieux->parId((int) (\is_scalar($saisie['lieu'] ?? null) ? $saisie['lieu'] : 0));
        if (null === $lieu || !$lieu->actif) {
            return [null, ['lieu' => 'stock.inventaires.erreurs.lieu']];
        }
        $commentaire = trim(\is_string($saisie['commentaire'] ?? null) ? $saisie['commentaire'] : '');
        if (mb_strlen($commentaire) > 2000) {
            return [null, ['commentaire' => 'stock.inventaires.erreurs.trop_long']];
        }
        if (null !== $this->inventaires->enCoursPour($lieu->id)) {
            return [null, ['lieu' => 'stock.inventaires.erreurs.deja_en_cours']];
        }
        try {
            $id = $this->connexion->transaction(function () use ($lieu, $commentaire, $auteur): int {
                $id = $this->inventaires->ouvrir($lieu->id, '' === $commentaire ? null : $commentaire, $auteur->id);
                $this->journal->ecrire($auteur, self::TYPE, 'creation', ['entite_id' => $id, 'entite_code' => Inventaire::codeDe($id), 'contexte' => ['lieu' => $lieu->nom]]);

                return $id;
            });
        } catch (\PDOException $e) {
            if ('23000' === $e->getCode()) {
                return [null, ['lieu' => 'stock.inventaires.erreurs.deja_en_cours']];
            }
            throw $e;
        }

        return [$id, []];
    }

    /**
     * Pointe ce qui a été scanné ou saisi.
     *
     * @return array{0: string, 1: array<string, string>} clé du message, paramètres
     *
     * @throws OperationRefusee inventaire terminé
     */
    public function pointer(Inventaire $inventaire, mixed $saisie, Utilisateur $auteur): array
    {
        $this->exigerEnCours($inventaire);
        $code = ReglesRegroupement::codes($saisie)[0] ?? '';
        if ('' === $code) {
            return ['stock.inventaires.pointage.vide', []];
        }
        if (str_starts_with($code, 'ART-')) {
            return ['stock.inventaires.pointage.article', ['code' => $code]];
        }
        $objet = $this->objets->parCode($code);
        if (null === $objet || $objet->supprime) {
            return ['stock.inventaires.pointage.inconnu', ['code' => $code]];
        }
        $lignes = array_column($this->inventaires->objets($inventaire->id), null, 'objet_id');
        $ligne = $lignes[$objet->id] ?? null;
        if (null !== $ligne && $ligne['trouve']) {
            return ['stock.inventaires.pointage.deja', ['code' => $code]];
        }
        $this->connexion->transaction(function () use ($inventaire, $objet, $auteur): void {
            $this->inventaires->pointer($inventaire->id, $objet->id, $auteur->id);
            $this->inventaires->toucher($inventaire);
        });

        return null !== $ligne
            ? ['stock.inventaires.pointage.trouve', ['code' => $code, 'designation' => $objet->designation]]
            : ['stock.inventaires.pointage.ailleurs', ['code' => $code, 'designation' => $objet->designation, 'lieu' => (string) $this->lieux->parId($objet->lieuId)?->nom]];
    }

    /** @throws OperationRefusee inventaire terminé */
    public function depointer(Inventaire $inventaire, int $objetId): void
    {
        $this->exigerEnCours($inventaire);
        $this->connexion->transaction(function () use ($inventaire, $objetId): void {
            $this->inventaires->depointer($inventaire->id, $objetId);
            $this->inventaires->toucher($inventaire);
        });
    }

    /**
     * Quantités comptées (`quantites[article_id]`, vide = pas encore compté) et article
     * ajouté par son code (`nouvel_article`, `nouvelle_quantite`).
     *
     * @param array<string, mixed> $saisie
     *
     * @return array<string, string> erreurs (« quantites.<id> », « nouvel_article »)
     *
     * @throws OperationRefusee inventaire terminé
     */
    public function compter(Inventaire $inventaire, array $saisie, Utilisateur $auteur): array
    {
        $this->exigerEnCours($inventaire);
        $connus = array_column($this->inventaires->articles($inventaire->id, $inventaire->lieuId), 'comptee', 'article_id');
        $comptes = [];
        $erreurs = [];
        foreach (\is_array($saisie['quantites'] ?? null) ? $saisie['quantites'] : [] as $id => $brut) {
            $id = (int) $id;
            if (!\array_key_exists($id, $connus)) {
                continue;
            }
            $texte = ReglesArticle::texte($brut);
            $quantite = '' === $texte ? null : ReglesArticle::quantite($texte, true);
            if ('' !== $texte && null === $quantite) {
                $erreurs['quantites.'.$id] = 'stock.articles.erreurs.quantite';
            } elseif ($quantite !== $connus[$id]) {
                $comptes[$id] = $quantite;
            }
        }
        $codeNouveau = ReglesRegroupement::codes($saisie['nouvel_article'] ?? null)[0] ?? '';
        if ('' !== $codeNouveau) {
            $article = $this->articles->parCode($codeNouveau);
            $quantite = ReglesArticle::quantite($saisie['nouvelle_quantite'] ?? null, true);
            if (null === $article || $article->supprime) {
                $erreurs['nouvel_article'] = 'stock.inventaires.erreurs.article';
            } elseif (null === $quantite) {
                $erreurs['nouvelle_quantite'] = 'stock.articles.erreurs.quantite';
            } else {
                $comptes[$article->id] = $quantite;
            }
        }
        if ([] !== $erreurs) {
            return $erreurs;
        }
        if ([] !== $comptes) {
            $this->connexion->transaction(function () use ($inventaire, $comptes, $auteur): void {
                foreach ($comptes as $id => $quantite) {
                    $this->inventaires->compter($inventaire->id, $id, $quantite, $auteur->id);
                }
                $this->inventaires->toucher($inventaire);
            });
        }

        return [];
    }

    /**
     * Clôture : applique les décisions (`decisions[objet_id]`, `destinations[objet_id]`) et les ajustements.
     *
     * @param array<string, mixed> $saisie decisions, destinations, version
     *
     * @return array{0: array<string, string>, 1: array{perdus: int, deplaces: int, ramenes: int, ajustements: int}} erreurs, bilan
     *
     * @throws OperationRefusee inventaire terminé, conflit, opération refusée sur un objet
     */
    public function cloturer(Inventaire $inventaire, array $saisie, Utilisateur $auteur): array
    {
        $this->exigerEnCours($inventaire);
        $decisions = \is_array($saisie['decisions'] ?? null) ? $saisie['decisions'] : [];
        $destinations = \is_array($saisie['destinations'] ?? null) ? $saisie['destinations'] : [];
        $erreurs = [];
        $plan = [];
        foreach ($this->inventaires->objets($inventaire->id) as $ligne) {
            $manquant = $ligne['attendu'] && !$ligne['trouve'];
            $ailleurs = !$ligne['attendu'] && $ligne['lieu_actuel_id'] !== $inventaire->lieuId;
            if (!$manquant && !$ailleurs) {
                continue;
            }
            $permises = $manquant ? DecisionInventaire::pourManquant($ligne['confie']) : DecisionInventaire::pourTrouveAilleurs();
            $brut = $decisions[$ligne['objet_id']] ?? null;
            $decision = DecisionInventaire::tryFrom(\is_string($brut) ? $brut : '');
            if (null === $decision || !\in_array($decision, $permises, true)) {
                $erreurs['decisions.'.$ligne['objet_id']] = 'stock.inventaires.erreurs.decision';
                continue;
            }
            $lieu = null;
            if (DecisionInventaire::Deplace === $decision) {
                $lieu = $this->lieux->parId((int) (\is_scalar($destinations[$ligne['objet_id']] ?? null) ? $destinations[$ligne['objet_id']] : 0));
                if (null === $lieu || !$lieu->actif || $lieu->id === $inventaire->lieuId) {
                    $erreurs['destinations.'.$ligne['objet_id']] = 'stock.inventaires.erreurs.destination';
                    continue;
                }
            }
            $plan[] = [$ligne, $decision, $lieu?->id];
        }
        $bilan = ['perdus' => 0, 'deplaces' => 0, 'ramenes' => 0, 'ajustements' => 0];
        if ([] !== $erreurs) {
            return [$erreurs, $bilan];
        }
        $version = (int) (\is_scalar($saisie['version'] ?? null) ? $saisie['version'] : 0);
        $code = $inventaire->code();
        $perdu = $this->listes->valeurParCode('stock.type_sortie', 'perdu_vole');
        $this->connexion->transaction(function () use ($inventaire, $version, $plan, $code, $perdu, $auteur, &$bilan): void {
            if (!$this->inventaires->terminer($inventaire, $version, StatutInventaire::Clos, $auteur->id)) {
                throw new OperationRefusee('stock.inventaires.erreurs.conflit');
            }
            $commentaire = 'Inventaire '.$code;
            foreach ($plan as [$ligne, $decision, $lieuId]) {
                $this->inventaires->noterDecision($inventaire->id, $ligne['objet_id'], $decision, $lieuId);
                $objet = $this->objets->parId($ligne['objet_id']);
                if (null === $objet || DecisionInventaire::Laisse === $decision) {
                    continue;
                }
                $erreurs = match ($decision) {
                    DecisionInventaire::Perdu => $this->sorties->sortir($objet, ['type_sortie' => (string) $perdu?->id, 'date' => (new \DateTimeImmutable('today'))->format('Y-m-d'),
                        'commentaire' => $commentaire, 'version' => (string) $objet->version], $auteur),
                    DecisionInventaire::Deplace => $this->gestionObjets->deplacer($objet, ['lieu' => (string) $lieuId, 'commentaire' => $commentaire, 'version' => (string) $objet->version], $auteur),
                    DecisionInventaire::Ramene => $objet->lieuId === $inventaire->lieuId ? [] : $this->gestionObjets->deplacer($objet, ['lieu' => (string) $inventaire->lieuId, 'commentaire' => $commentaire, 'version' => (string) $objet->version], $auteur),
                };
                if ([] !== $erreurs) {
                    throw new OperationRefusee('stock.inventaires.erreurs.objet', ['code' => $objet->code]);
                }
                ++$bilan[match ($decision) {
                    DecisionInventaire::Perdu => 'perdus', DecisionInventaire::Deplace => 'deplaces', default => 'ramenes'
                }];
            }
            foreach ($this->inventaires->articles($inventaire->id, $inventaire->lieuId) as $a) {
                if (null === $a['comptee'] || ReglesArticle::centiemes($a['comptee']) === ReglesArticle::centiemes($a['actuelle'])) {
                    continue;
                }
                $article = $this->articles->parId($a['article_id']);
                if (null === $article) {
                    continue;
                }
                $erreurs = $this->gestionArticles->mouvement($article, TypeMouvementArticle::Ajustement, ['lieu' => (string) $inventaire->lieuId, 'quantite' => $a['comptee'], 'motif' => $commentaire], $auteur);
                if ([] !== $erreurs) {
                    throw new OperationRefusee('stock.inventaires.erreurs.article_ajustement', ['code' => $a['code']]);
                }
                ++$bilan['ajustements'];
            }
            $this->journal->ecrire($auteur, self::TYPE, 'cloture', ['entite_id' => $inventaire->id, 'entite_code' => $code, 'contexte' => $bilan]);
        });

        return [[], $bilan];
    }

    /** @throws OperationRefusee inventaire terminé, conflit */
    public function annuler(Inventaire $inventaire, mixed $version, Utilisateur $auteur): void
    {
        $this->exigerEnCours($inventaire);
        $this->connexion->transaction(function () use ($inventaire, $version, $auteur): void {
            if (!$this->inventaires->terminer($inventaire, (int) (\is_scalar($version) ? $version : 0), StatutInventaire::Annule, $auteur->id)) {
                throw new OperationRefusee('stock.inventaires.erreurs.conflit');
            }
            $this->journal->ecrire($auteur, self::TYPE, 'annulation', ['entite_id' => $inventaire->id, 'entite_code' => $inventaire->code()]);
        });
    }

    private function exigerEnCours(Inventaire $inventaire): void
    {
        if (!$inventaire->estEnCours()) {
            throw new OperationRefusee('stock.inventaires.erreurs.termine');
        }
    }
}
