<?php

declare(strict_types=1);

namespace Blobora\Modules\Sco\Service;

use Blobora\Core\Domain\Securite\Policy;
use Blobora\Core\Domain\Securite\Utilisateur;
use Blobora\Core\Infrastructure\Persistence\Connexion;
use Blobora\Core\Infrastructure\Persistence\JournalWriter;
use Blobora\Core\Infrastructure\Persistence\ListeDepot;
use Blobora\Modules\Sco\Domain\AdresseLien;
use Blobora\Modules\Sco\Domain\CodePublic;
use Blobora\Modules\Sco\Domain\PorteeLien;
use Blobora\Modules\Sco\Infrastructure\AccesDepot;
use Blobora\Modules\Sco\Infrastructure\InscriptionDepot;
use Blobora\Modules\Sco\Infrastructure\LienDepot;
use Blobora\Modules\Sco\Permissions;

/**
 * Liens scolaires et renvois KeePass (SPECIFICATION §6). Aucun mot de passe n'est saisi
 * ni stocké : le renvoi dit seulement où trouver l'entrée dans le fichier KeePass de la
 * famille. Un Lecteur ne voit un lien que si l'interrupteur « Liens scolaires » d'un
 * enfant concerné est ouvert (§3.3).
 */
final class GestionLiens
{
    public const TYPE = 'sco.lien';

    public const LONGUEUR_TITRE = 100;

    public const LONGUEUR_RENVOI = 150;

    public function __construct(
        private readonly LienDepot $liens,
        private readonly EnfantsSco $enfants,
        private readonly InscriptionDepot $inscriptions,
        private readonly AccesDepot $acces,
        private readonly ListeDepot $listes,
        private readonly Policy $policy,
        private readonly Connexion $connexion,
        private readonly JournalWriter $journal,
    ) {
    }

    /**
     * Liens montrés à ce compte, avec les prénoms des enfants visibles concernés et les niveaux visés.
     *
     * @return list<array<string, mixed>>
     */
    public function visibles(Utilisateur $compte): array
    {
        $enfants = $this->enfants->visibles($compte);
        $niveauDe = array_fill_keys(array_keys($enfants), null);
        foreach ($this->inscriptions->duJour(array_keys($enfants), Saisie::aujourdhui()->format('Y-m-d')) as $enfantId => $i) {
            $niveauDe[$enfantId] = (int) $i['niveau_id'];
        }
        $ouverts = $this->acces->liensOuverts(array_keys($enfants));
        $gestionnaire = $this->policy->autorise($compte, Permissions::GERER);
        $redacteur = $this->policy->autorise($compte, Permissions::CREER);
        $tous = $this->liens->tous();
        $libellesNiveaux = $this->niveaux(array_merge([], ...array_column($tous, 'niveaux')));

        $visibles = [];
        foreach ($tous as $l) {
            if (!PorteeLien::visible($l['enfants'], $l['niveaux'], $niveauDe, $ouverts, $gestionnaire, $redacteur)) {
                continue;
            }
            $prenoms = [];
            foreach ($l['enfants'] as $id) {
                if (isset($enfants[$id])) {
                    $prenoms[] = $enfants[$id]->prenom;
                }
            }
            $visibles[] = $l + ['prenoms' => $prenoms, 'niveaux_libelles' => array_values(array_filter(array_map(static fn (int $n): ?string => $libellesNiveaux[$n] ?? null, $l['niveaux'])))];
        }

        return $visibles;
    }

    /**
     * Un lien visible du compte, ou null.
     *
     * @return array<string, mixed>|null
     */
    public function lien(Utilisateur $compte, string $code): ?array
    {
        foreach ($this->visibles($compte) as $l) {
            if ($l['code'] === $code) {
                return $l;
            }
        }

        return null;
    }

    /**
     * Niveaux proposés : les actifs, plus ceux déjà visés par le lien même s'ils ont été désactivés depuis,
     * pour qu'une modification ne supprime pas en silence une restriction (le lien s'ouvrirait à tous les niveaux).
     *
     * @param list<int> $garder niveaux déjà visés
     *
     * @return array<int, string> niveau => libellé, dans l'ordre de la liste
     */
    public function niveaux(array $garder = []): array
    {
        $liste = $this->listes->liste(GestionInscriptions::NIVEAUX);
        $niveaux = [];
        foreach (null === $liste ? [] : $this->listes->valeurs($liste->id) as $v) {
            if ($v->actif || \in_array($v->id, $garder, true)) {
                $niveaux[$v->id] = $v->libelle;
            }
        }

        return $niveaux;
    }

    /**
     * @param array<string, mixed> $saisie
     *
     * @return array{0: array<string, string>, 1: ?string} erreurs, code du lien créé
     */
    public function creer(array $saisie, Utilisateur $auteur): array
    {
        $s = new Saisie($saisie);
        [$d, $niveaux, $enfants] = $this->valider($s, $saisie, $auteur, [], []);
        if ([] !== $s->erreurs) {
            return [$s->erreurs, null];
        }
        $code = CodePublic::generer();
        $this->connexion->transaction(function () use ($code, $d, $niveaux, $enfants, $auteur): void {
            $id = $this->liens->creer($code, $d, $niveaux, $enfants, $auteur->id);
            $this->journal->ecrire($auteur, self::TYPE, 'creation', ['entite_id' => $id, 'entite_code' => $code, 'commentaire' => $d['titre']]);
        });

        return [[], $code];
    }

    /**
     * @param array<string, mixed> $lien
     * @param array<string, mixed> $saisie
     *
     * @return array<string, string> erreurs
     *
     * @throws ConflitDeVersion
     */
    public function modifier(array $lien, array $saisie, Utilisateur $auteur): array
    {
        $s = new Saisie($saisie);
        [$d, $niveaux, $enfants] = $this->valider($s, $saisie, $auteur, $lien['enfants'], $lien['niveaux']);
        if ([] !== $s->erreurs) {
            return $s->erreurs;
        }
        $this->connexion->transaction(function () use ($lien, $d, $niveaux, $enfants, $s, $auteur): void {
            if (!$this->liens->modifier((int) $lien['id'], $s->version(), $d, $niveaux, $enfants)) {
                throw new ConflitDeVersion();
            }
            $changements = [];
            foreach ($d as $champ => $nouvelle) {
                $changements[$champ] = [null === $lien[$champ] ? null : (string) $lien[$champ], null === $nouvelle ? null : (string) $nouvelle];
            }
            $changements['niveaux'] = [self::liste($lien['niveaux']), self::liste($niveaux)];
            $changements['enfants'] = [self::liste($lien['enfants']), self::liste($enfants)];
            $this->journal->ecrireModifications($auteur, self::TYPE, (int) $lien['id'], (string) $lien['code'], $changements);
        });

        return [];
    }

    /** @param array<string, mixed> $lien */
    public function corbeille(array $lien, Utilisateur $auteur): void
    {
        $this->connexion->transaction(function () use ($lien, $auteur): void {
            $this->liens->definirCorbeille((int) $lien['id'], true);
            $this->journal->ecrire($auteur, self::TYPE, 'corbeille', ['entite_id' => (int) $lien['id'], 'entite_code' => (string) $lien['code']]);
        });
    }

    /**
     * @param array<string, mixed> $saisie
     * @param list<int> $anciensEnfants enfants déjà visés : ceux que l'auteur ne voit pas sont conservés
     * @param list<int> $anciensNiveaux niveaux déjà visés : restent acceptés même désactivés
     *
     * @return array{0: array{titre: string, adresse: string, renvoi: ?string, ordre: int}, 1: list<int>, 2: list<int>}
     */
    private function valider(Saisie $s, array $saisie, Utilisateur $auteur, array $anciensEnfants, array $anciensNiveaux): array
    {
        $titre = $s->ligne('titre', self::LONGUEUR_TITRE, true) ?? '';
        $adresse = AdresseLien::valider($s->brut('adresse'));
        if (null === $adresse) {
            $s->erreurs['adresse'] = '' === $s->brut('adresse') ? 'sco.erreurs.requis' : 'sco.liens.erreurs.adresse';
        }
        $renvoi = $s->ligne('renvoi', self::LONGUEUR_RENVOI);
        $ordre = $s->brut('ordre');
        if ('' !== $ordre && 1 !== preg_match('/^-?\d{1,4}$/', $ordre)) {
            $s->erreurs['ordre'] = 'sco.liens.erreurs.ordre';
        }

        $niveaux = self::ids($saisie['niveaux'] ?? []);
        if ([] !== array_diff($niveaux, array_keys($this->niveaux($anciensNiveaux)))) {
            $s->erreurs['niveaux'] = 'sco.erreurs.requis';
        }
        $visibles = $this->enfants->visibles($auteur);
        $enfants = self::ids($saisie['enfants'] ?? []);
        if ([] !== array_diff($enfants, array_keys($visibles))) {
            $s->erreurs['enfants'] = 'sco.liens.erreurs.enfant';
        }
        $conserves = array_values(array_diff($anciensEnfants, array_keys($visibles)));
        $enfants = array_values(array_unique(array_merge($enfants, $conserves)));
        sort($enfants);

        return [['titre' => $titre, 'adresse' => $adresse ?? '', 'renvoi' => $renvoi, 'ordre' => '' === $ordre ? 0 : (int) $ordre], $niveaux, $enfants];
    }

    /** @return list<int> */
    private static function ids(mixed $valeurs): array
    {
        $ids = [];
        foreach (\is_array($valeurs) ? $valeurs : [] as $v) {
            if (\is_string($v) && 1 === preg_match('/^[1-9]\d{0,18}$/', $v)) {
                $ids[] = (int) $v;
            }
        }
        $ids = array_values(array_unique($ids));
        sort($ids);

        return $ids;
    }

    /** @param list<int> $ids */
    private static function liste(array $ids): ?string
    {
        return [] === $ids ? null : implode(', ', $ids);
    }
}
