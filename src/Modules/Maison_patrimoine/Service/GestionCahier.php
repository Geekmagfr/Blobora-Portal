<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Service;

use Blobora\Core\Domain\Securite\Utilisateur;
use Blobora\Core\Infrastructure\Persistence\Connexion;
use Blobora\Core\Infrastructure\Persistence\JournalWriter;
use Blobora\Core\Kernel\Traducteur;
use Blobora\Core\Service\OperationRefusee;
use Blobora\Modules\Maison_patrimoine\Domain\Plan\CalculAbri;
use Blobora\Modules\Maison_patrimoine\Domain\Plan\ParametresAbri;
use Blobora\Modules\Maison_patrimoine\Domain\Plan\PlanImpossible;
use Blobora\Modules\Maison_patrimoine\Domain\PlanCahier;
use Blobora\Modules\Maison_patrimoine\Infrastructure\CahierDepot;
use Blobora\Modules\Maison_patrimoine\Infrastructure\PhotoChantierDepot;
use Blobora\Modules\Maison_patrimoine\Infrastructure\Rangement;

/**
 * Cahier des charges d'un chantier (SPECIFICATION §4.8) : rubriques libres et plan
 * paramétrable, journalisés sur la fiche du chantier. Il est lu par tous les membres :
 * il ne porte donc aucun montant.
 */
final class GestionCahier
{
    public const RUBRIQUES_MAX = 40;

    public const TITRE_MAX = 150;

    public const CONTENU_MAX = 10_000;

    /** Rubriques ouvertes avec un cahier (`maison_patrimoine.cahier.modeles.<plan>.<rubrique>`). */
    private const RUBRIQUES = [
        'libre' => ['besoins', 'contraintes', 'description', 'fournitures', 'deroulement', 'securite', 'verifications'],
        'abri' => ['besoins', 'choix', 'demarches', 'securite', 'entretien'],
    ];

    public function __construct(
        private readonly CahierDepot $cahiers,
        private readonly PhotoChantierDepot $photos,
        private readonly Connexion $connexion,
        private readonly JournalWriter $journal,
        private readonly Traducteur $traducteur,
    ) {
    }

    /**
     * @param array<string, mixed> $c chantier
     *
     * @throws OperationRefusee ce chantier a déjà un cahier
     */
    public function creer(array $c, ?PlanCahier $plan, Utilisateur $auteur): void
    {
        $this->connexion->transaction(fn () => $this->ouvrir((int) $c['id'], (string) $c['code'], $plan, $auteur));
    }

    /**
     * Ouvre le cahier et ses rubriques de départ, dans la transaction de l'appelant.
     *
     * @throws OperationRefusee
     */
    public function ouvrir(int $chantierId, string $code, ?PlanCahier $plan, Utilisateur $auteur): void
    {
        if (!$this->cahiers->creer($chantierId, $plan?->value, null === $plan ? null : ParametresAbri::parDefaut()->valeurs(), $auteur->id)) {
            throw new OperationRefusee('maison_patrimoine.cahier.erreurs.deja');
        }
        if ([] === $this->cahiers->rubriques($chantierId)) {
            $modele = $plan->value ?? 'libre';
            foreach (self::RUBRIQUES[$modele] as $rubrique) {
                $cle = 'maison_patrimoine.cahier.modeles.'.$modele.'.'.$rubrique;
                $this->cahiers->ajouterRubrique($chantierId, ['titre' => $this->traducteur->t($cle.'.titre'), 'photo_id' => null,
                    'contenu' => $this->traducteur->existe($cle.'.contenu') ? $this->traducteur->t($cle.'.contenu') : null]);
            }
        }
        $this->journal->ecrire($auteur, GestionChantiers::TYPE, 'cahier_ouvert', ['entite_id' => $chantierId, 'entite_code' => $code]);
    }

    /**
     * Calcul du plan enregistré ; null sans plan.
     *
     * @param array<string, mixed>|null $cahier
     *
     * @throws PlanImpossible
     */
    public static function calcul(?array $cahier): ?CalculAbri
    {
        return PlanCahier::Abri->value === ($cahier['plan'] ?? null) ? new CalculAbri(ParametresAbri::lire($cahier['parametres'])[0]) : null;
    }

    /**
     * Enregistre les réglages du plan ; en ajoute un au cahier qui n'en a pas.
     *
     * @param array<string, mixed> $c
     * @param array<string, mixed> $cahier
     * @param array<string, mixed> $saisie
     *
     * @return array<string, array{cle: string, parametres: array<string, scalar>}> erreurs par champ
     *
     * @throws ConflitDeVersion
     */
    public function definirPlan(array $c, array $cahier, array $saisie, Utilisateur $auteur): array
    {
        [$parametres, $fautes] = ParametresAbri::lire($saisie);
        $erreurs = [];
        foreach ($fautes as $champ => $faute) {
            $bornes = ParametresAbri::NOMBRES[$champ] ?? null;
            $erreurs[$champ] = ['cle' => 'maison_patrimoine.cahier.erreurs.'.$faute, 'parametres' => null === $bornes ? [] : ['min' => ParametresAbri::ecrire($bornes[1]), 'max' => ParametresAbri::ecrire($bornes[2])]];
        }
        if ([] === $erreurs) {
            try {
                new CalculAbri($parametres);
            } catch (PlanImpossible $e) {
                $erreurs[$e->champ] = ['cle' => 'maison_patrimoine.cahier.impossible.'.$e->motif, 'parametres' => $e->parametres];
            }
        }
        if ([] !== $erreurs) {
            return $erreurs;
        }
        $nouveau = null === $cahier['plan'];
        $anciens = ParametresAbri::lire($cahier['parametres'])[0]->valeurs();
        $this->connexion->transaction(function () use ($c, $cahier, $saisie, $parametres, $nouveau, $anciens, $auteur): void {
            if (!$this->cahiers->definirPlan((int) $cahier['id'], (new Saisie($saisie))->version(), PlanCahier::Abri->value, $parametres->valeurs())) {
                throw new ConflitDeVersion();
            }
            if ($nouveau) {
                $this->tracer($c, $auteur, 'plan_ajoute');

                return;
            }
            foreach ($parametres->valeurs() as $champ => $valeur) {
                if ($anciens[$champ] !== $valeur) {
                    $this->journal->ecrire($auteur, GestionChantiers::TYPE, 'plan_modifie', ['entite_id' => (int) $c['id'], 'entite_code' => (string) $c['code'],
                        'champ' => 'plan_'.$champ, 'ancienne' => $this->montrer($champ, $anciens[$champ]), 'nouvelle' => $this->montrer($champ, $valeur)]);
                }
            }
        });

        return [];
    }

    /**
     * @param array<string, mixed> $c
     * @param array<string, mixed> $cahier
     *
     * @throws ConflitDeVersion
     */
    public function retirerPlan(array $c, array $cahier, int $version, Utilisateur $auteur): void
    {
        $this->connexion->transaction(function () use ($c, $cahier, $version, $auteur): void {
            if (!$this->cahiers->definirPlan((int) $cahier['id'], $version, null, null)) {
                throw new ConflitDeVersion();
            }
            $this->tracer($c, $auteur, 'plan_retire');
        });
    }

    /**
     * @param array<string, mixed> $c
     * @param array<string, mixed> $saisie
     *
     * @return array<string, string> erreurs
     *
     * @throws OperationRefusee trop de rubriques
     */
    public function ajouter(array $c, array $saisie, Utilisateur $auteur): array
    {
        if (\count($this->cahiers->rubriques((int) $c['id'])) >= self::RUBRIQUES_MAX) {
            throw new OperationRefusee('maison_patrimoine.cahier.erreurs.trop', ['maximum' => self::RUBRIQUES_MAX]);
        }
        [$d, $erreurs] = $this->valider($c, new Saisie($saisie));
        if ([] === $erreurs) {
            $this->connexion->transaction(function () use ($c, $d, $auteur): void {
                $this->cahiers->ajouterRubrique((int) $c['id'], $d);
                $this->tracer($c, $auteur, 'rubrique_ajoutee', $d['titre']);
            });
        }

        return $erreurs;
    }

    /**
     * @param array<string, mixed> $c
     * @param array<string, mixed> $r rubrique enregistrée
     * @param array<string, mixed> $saisie
     *
     * @return array<string, string> erreurs
     *
     * @throws ConflitDeVersion
     */
    public function modifier(array $c, array $r, array $saisie, Utilisateur $auteur): array
    {
        $s = new Saisie($saisie);
        [$d, $erreurs] = $this->valider($c, $s);
        if ([] !== $erreurs) {
            return $erreurs;
        }
        $this->connexion->transaction(function () use ($c, $r, $d, $s, $auteur): void {
            if (!$this->cahiers->modifierRubrique((int) $r['id'], $s->version(), $d)) {
                throw new ConflitDeVersion();
            }
            $ancienne = null === $r['photo_id'] ? null : (int) $r['photo_id'];
            foreach (['titre' => [$r['titre'], $d['titre']], 'contenu' => [$r['contenu'], $d['contenu']], 'photo' => [$ancienne, $d['photo_id']]] as $champ => [$avant, $apres]) {
                if ($avant !== $apres) {
                    $this->journal->ecrire($auteur, GestionChantiers::TYPE, 'rubrique_modifiee', ['entite_id' => (int) $c['id'], 'entite_code' => (string) $c['code'],
                        'champ' => 'rubrique_'.$champ, 'ancienne' => $avant, 'nouvelle' => $apres, 'commentaire' => $d['titre']]);
                }
            }
        });

        return [];
    }

    /** @param array<string, mixed> $c */
    public function deplacer(array $c, int $id, int $sens, Utilisateur $auteur): void
    {
        $this->connexion->transaction(function () use ($c, $id, $sens, $auteur): void {
            $r = $this->cahiers->rubrique($id, (int) $c['id']);
            if (null !== $r && Rangement::deplacer($this->connexion, Rangement::RUBRIQUES, (int) $c['id'], $id, $sens)) {
                $this->tracer($c, $auteur, 'rubrique_deplacee', (string) $r['titre']);
            }
        });
    }

    /**
     * @param array<string, mixed> $c
     * @param array<string, mixed> $r
     */
    public function supprimer(array $c, array $r, Utilisateur $auteur): void
    {
        $this->connexion->transaction(function () use ($c, $r, $auteur): void {
            $this->cahiers->supprimerRubrique((int) $r['id']);
            $this->tracer($c, $auteur, 'rubrique_supprimee', (string) $r['titre']);
        });
    }

    /**
     * @param array<string, mixed> $c
     *
     * @return array{0: array{titre: string, contenu: ?string, photo_id: ?int}, 1: array<string, string>}
     */
    private function valider(array $c, Saisie $s): array
    {
        $d = ['titre' => $s->ligne('titre', self::TITRE_MAX, true) ?? '', 'contenu' => $s->texte('contenu', self::CONTENU_MAX), 'photo_id' => $s->id('photo_id')];
        // Une photo d'un autre chantier n'est jamais acceptée : elle deviendrait visible ici.
        if ('' !== $s->brut('photo_id') && (null === $d['photo_id'] || null === $this->photos->parId($d['photo_id'], (int) $c['id']))) {
            $s->erreurs['photo_id'] = 'maison_patrimoine.erreurs.valeur';
        }

        return [$d, $s->erreurs];
    }

    private function montrer(string $champ, float|string $valeur): string
    {
        return \is_string($valeur) ? $this->traducteur->t('maison_patrimoine.cahier.'.ParametresAbri::cleChoix($champ, $valeur)) : ParametresAbri::ecrire($valeur);
    }

    /** @param array<string, mixed> $c */
    private function tracer(array $c, Utilisateur $auteur, string $evenement, ?string $commentaire = null): void
    {
        $this->journal->ecrire($auteur, GestionChantiers::TYPE, $evenement, ['entite_id' => (int) $c['id'], 'entite_code' => (string) $c['code'], 'commentaire' => $commentaire]);
    }
}
