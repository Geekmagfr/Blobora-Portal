<?php

declare(strict_types=1);

namespace Blobora\Modules\Vestiaire_enfants\Service;

use Blobora\Core\Domain\Courriel\Courriel;
use Blobora\Core\Domain\Securite\Role;
use Blobora\Core\Infrastructure\Persistence\ParametreDepot;
use Blobora\Core\Infrastructure\Persistence\UtilisateurDepot;
use Blobora\Core\Kernel\Traducteur;
use Blobora\Core\Service\Courriels;
use Blobora\Core\Service\Identite\Emetteur;
use Blobora\Modules\Vestiaire_enfants\Infrastructure\VetementDepot;

/**
 * Courriels du module (modules/vestiaire_enfants/SPECIFICATION.md §6), programmés par le
 * noyau dans la transaction de l'opération (ADR 0042). Un courriel par compte
 * destinataire qui a une adresse ; jamais pour la démonstration.
 */
final class Notifications
{
    public function __construct(
        private readonly Courriels $courriels,
        private readonly Foyers $foyers,
        private readonly UtilisateurDepot $utilisateurs,
        private readonly Traducteur $traducteur,
        private readonly Emetteur $emetteur,
        private readonly ParametreDepot $parametres,
    ) {
    }

    /** L'envoi des courriels est-il activé ? (écrans : « … sera prévenu par courriel »). */
    public function actives(): bool
    {
        return $this->courriels->actif();
    }

    /**
     * @param array<string, mixed> $demande avec `vetements` et `destinataires`
     *
     * @return bool au moins un courriel programmé
     */
    public function demandeCreee(array $demande, bool $demo): bool
    {
        $texte = $this->t('nouvelle_demande.texte', ['demandeur' => $this->foyers->nom((int) $demande['demandeur_id']) ?? '', 'liste' => self::liste($demande['vetements'])])
            .(null !== $demande['date_souhaitee'] ? "\n".$this->t('pour_le', ['date' => self::date((string) $demande['date_souhaitee'])]) : '')
            .(null !== $demande['message'] && '' !== $demande['message'] ? "\n".$this->t('message', ['message' => (string) $demande['message']]) : '')
            ."\n\n".$this->t('nouvelle_demande.repondre')."\n".$this->lien('/vestiaire-enfants/demandes/'.$demande['code']);

        return $this->envoyer('vestiaire_enfants.demande.nouvelle', $demande['destinataires'], $this->t('nouvelle_demande.sujet', ['demandeur' => $this->foyers->nom((int) $demande['demandeur_id']) ?? '', 'nombre' => \count($demande['vetements'])]), $texte, $demo);
    }

    /**
     * @param array<string, mixed> $demande
     * @param list<string> $nonDeplaces
     */
    public function demandeRepondue(array $demande, string $statut, string $auteur, ?string $commentaire, array $nonDeplaces, bool $demo): bool
    {
        $texte = $this->t('demande_'.$statut.'.texte', ['auteur' => $auteur, 'liste' => self::liste($demande['vetements'])])
            .(null !== $commentaire && '' !== $commentaire ? "\n".$this->t('message', ['message' => $commentaire]) : '')
            .([] !== $nonDeplaces ? "\n".$this->t('non_deplaces', ['liste' => implode(', ', $nonDeplaces)]) : '')
            ."\n\n".$this->lien('/vestiaire-enfants/demandes/'.$demande['code']);

        return $this->envoyer('vestiaire_enfants.demande.'.$statut, [(int) $demande['demandeur_id']], $this->t('demande_'.$statut.'.sujet', ['auteur' => $auteur]), $texte, $demo);
    }

    /** @param array<string, mixed> $demande */
    public function demandeAnnulee(array $demande, bool $demo): bool
    {
        $demandeur = $this->foyers->nom((int) $demande['demandeur_id']) ?? '';
        $texte = $this->t('demande_annulee.texte', ['demandeur' => $demandeur, 'liste' => self::liste($demande['vetements'])]);

        return $this->envoyer('vestiaire_enfants.demande.annulee', $demande['destinataires'], $this->t('demande_annulee.sujet', ['demandeur' => $demandeur]), $texte, $demo);
    }

    /**
     * Retour signalé par l'emprunteur : chaque propriétaire est prévenu ; sans adresse, les gestionnaires.
     *
     * @param list<array<string, mixed>> $prets
     */
    public function retourSignale(array $prets, string $auteur, ?string $commentaire): bool
    {
        $parProprietaire = [];
        foreach ($prets as $p) {
            $parProprietaire[(int) ($p['proprietaire_id'] ?? 0)][] = $p;
        }
        $envoye = false;
        foreach ($parProprietaire as $proprietaire => $liste) {
            $emprunteur = $this->foyers->nom((int) $liste[0]['emprunteur_id']) ?? '';
            $sujet = $this->t('retour_signale.sujet', ['nombre' => \count($liste), 'emprunteur' => $emprunteur]);
            $texte = $this->t('retour_signale.texte', ['emprunteur' => $emprunteur, 'auteur' => $auteur, 'liste' => self::listePrets($liste)])
                .(null !== $commentaire && '' !== $commentaire ? "\n".$this->t('commentaire', ['commentaire' => $commentaire]) : '')
                ."\n\n".$this->t('retour_signale.valider')."\n".$this->lien('/vestiaire-enfants/prets/'.$liste[0]['lot_pret']);
            $destinataires = $proprietaire > 0 && null !== ($this->foyers->tous()[$proprietaire]['email'] ?? null) ? [$proprietaire] : $this->superviseurs();
            $envoye = $this->envoyer('vestiaire_enfants.pret.retour_signale', $destinataires, $sujet, $texte, self::demo($liste)) || $envoye;
        }

        return $envoye;
    }

    /** @param list<array<string, mixed>> $prets */
    public function retourRefuse(array $prets, string $auteur, ?string $commentaire): bool
    {
        $texte = $this->t('retour_refuse.texte', ['auteur' => $auteur, 'liste' => self::listePrets($prets)])
            .(null !== $commentaire && '' !== $commentaire ? "\n".$this->t('commentaire', ['commentaire' => $commentaire]) : '')
            ."\n\n".$this->t('retour_refuse.suite')."\n".$this->lien('/vestiaire-enfants/prets/'.$prets[0]['lot_pret']);

        return $this->envoyer('vestiaire_enfants.pret.retour_refuse', [(int) $prets[0]['emprunteur_id']], $this->t('retour_refuse.sujet', ['nombre' => \count($prets)]), $texte, self::demo($prets));
    }

    /**
     * Rappel quotidien : un courriel au propriétaire, listant ses prêts en retard.
     *
     * @param list<array<string, mixed>> $prets
     */
    public function rappel(int $proprietaire, array $prets): bool
    {
        $texte = $this->t('rappel.texte', ['liste' => self::listePrets($prets, true)])."\n\n".$this->lien('/vestiaire-enfants/prets?filtre=en_retard');

        return $this->envoyer('vestiaire_enfants.pret.rappel', [$proprietaire], $this->t('rappel.sujet', ['nombre' => \count($prets)]), $texte, false);
    }

    /** @param list<int> $foyers comptes destinataires */
    private function envoyer(string $origine, array $foyers, string $sujet, string $corps, bool $demo): bool
    {
        if ($demo || !$this->courriels->actif()) {
            return false;
        }
        $portail = (string) $this->parametres->lire('portail.nom', 'Blobora');
        $envoye = false;
        foreach (array_unique($foyers) as $id) {
            $compte = $this->utilisateurs->parId($id);
            if (null === $compte || !$compte->actif || null === $compte->email || !Courriel::adresseValide($compte->email)) {
                continue;
            }
            $texte = $this->t('bonjour', ['nom' => $compte->nomAffiche])."\n\n".$corps."\n\n— ".$portail."\n";
            $envoye = $this->courriels->programmer($origine, new Courriel($compte->email, $portail.' — '.$sujet, $texte)) || $envoye;
        }

        return $envoye;
    }

    /** @return list<int> gestionnaires et administrateurs actifs ayant une adresse */
    private function superviseurs(): array
    {
        $ids = [];
        foreach ($this->utilisateurs->tous() as $u) {
            if ($u->actif && !$u->estAnonymise() && null !== $u->email && $u->role->inclut(Role::Gestionnaire)) {
                $ids[] = $u->id;
            }
        }

        return $ids;
    }

    /** @param array<string, scalar> $parametres */
    private function t(string $cle, array $parametres = []): string
    {
        return $this->traducteur->t('vestiaire_enfants.courriels.'.$cle, $parametres);
    }

    private function lien(string $chemin): string
    {
        return rtrim($this->emetteur->adresse(), '/').$chemin;
    }

    /** @param list<array<string, mixed>> $vetements */
    private static function liste(array $vetements): string
    {
        return implode("\n", array_map(static fn (array $v): string => '- '.VetementDepot::titre(['nom' => $v['vetement_nom'], 'categorie' => $v['categorie']]).self::prenom($v), $vetements));
    }

    /** @param list<array<string, mixed>> $prets */
    private static function listePrets(array $prets, bool $avecDate = false): string
    {
        return implode("\n", array_map(static fn (array $p): string => '- '.VetementDepot::titre(['nom' => $p['vetement_nom'], 'categorie' => $p['categorie']]).self::prenom($p)
            .($avecDate && null !== $p['retour_prevu'] ? ' — '.self::date((string) $p['retour_prevu']) : ''), $prets));
    }

    /**
     * « (prénom) », ou rien si le prénom n'est pas connu (rappel planifié après la reprise dans Famille).
     *
     * @param array<string, mixed> $ligne
     */
    private static function prenom(array $ligne): string
    {
        $prenom = (string) ($ligne['enfant_prenom'] ?? '');

        return '' === $prenom ? '' : ' ('.$prenom.')';
    }

    /** @param list<array<string, mixed>> $prets */
    private static function demo(array $prets): bool
    {
        foreach ($prets as $p) {
            if (1 === (int) ($p['is_demo'] ?? 0)) {
                return true;
            }
        }

        return false;
    }

    private static function date(string $jour): string
    {
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $jour);

        return false === $d ? $jour : $d->format('d/m/Y');
    }
}
