<?php

declare(strict_types=1);

namespace Blobora\Modules\Sco\Accueil;

use Blobora\Core\Domain\Securite\Policy;
use Blobora\Core\Domain\Securite\Utilisateur;
use Blobora\Core\Kernel\Module\AFaireInterface;
use Blobora\Core\Kernel\Module\ElementAFaire;
use Blobora\Core\Kernel\Module\Urgence;
use Blobora\Modules\Sco\Infrastructure\AnneeDepot;
use Blobora\Modules\Sco\Infrastructure\DevoirDepot;
use Blobora\Modules\Sco\Infrastructure\InscriptionDepot;
use Blobora\Modules\Sco\Permissions;
use Blobora\Modules\Sco\Service\EnfantsSco;
use Blobora\Modules\Sco\Service\GestionPhotosClasse;
use Blobora\Modules\Sco\Service\GestionSorties;
use Blobora\Modules\Sco\Service\Saisie;

/**
 * « À faire » (SPECIFICATION §4.6, §9) : devoirs non faits dus aujourd'hui ou demain ; enfant sans inscription pour l'année en cours ;
 * sorties qui attendent la réponse d'accompagnement du parent connecté ; photos de classe à identifier (§8), pour qui peut les modifier.
 */
final class AFaireSco implements AFaireInterface
{
    public function __construct(
        private readonly EnfantsSco $enfants,
        private readonly InscriptionDepot $inscriptions,
        private readonly DevoirDepot $devoirs,
        private readonly AnneeDepot $annees,
        private readonly Policy $policy,
        private readonly GestionSorties $sorties,
        private readonly GestionPhotosClasse $photosClasse,
    ) {
    }

    public function id(): string
    {
        return 'sco.devoirs';
    }

    public function permission(): string
    {
        return Permissions::CONSULTER;
    }

    public function elements(Utilisateur $utilisateur): array
    {
        $enfants = $this->enfants->visibles($utilisateur);
        $jour = Saisie::aujourdhui();
        [$aujourdhui, $demain] = [$jour->format('Y-m-d'), $jour->modify('+1 day')->format('Y-m-d')];
        $inscriptions = $this->inscriptions->duJour(array_keys($enfants), $aujourdhui) + $this->inscriptions->duJour(array_keys($enfants), $demain);
        $prenoms = [];
        foreach ($inscriptions as $enfantId => $i) {
            $prenoms[(int) $i['id']] = $enfants[$enfantId]->prenom;
        }
        $elements = [];
        foreach ($this->devoirs->entre(array_keys($prenoms), $aujourdhui, $demain, true) as $d) {
            $elements[] = new ElementAFaire($d['echeance'] === $aujourdhui ? Urgence::Urgent : Urgence::Attention, 'sco.a_faire.etiquette',
                $d['echeance'] === $aujourdhui ? 'sco.a_faire.devoir_aujourdhui' : 'sco.a_faire.devoir_demain',
                ['enfant' => $prenoms[(int) $d['inscription_id']], 'devoir' => mb_strimwidth((string) $d['consigne'], 0, 80, '…'), 'matiere' => (string) ($d['matiere'] ?? '')],
                '/vie-scolaire/devoirs', 'sco.a_faire.ouvrir');
        }
        // Toutes les sorties à venir : une sortie lointaine peut attendre une réponse très tôt.
        foreach ($this->sorties->sorties($utilisateur, $aujourdhui, '9999-12-31') as $s) {
            if (true === $s['attendue']) {
                $limite = (string) ($s['reponse_avant'] ?? $s['jour']);
                $elements[] = new ElementAFaire($limite <= $demain ? Urgence::Urgent : Urgence::Attention, 'sco.a_faire.etiquette', 'sco.a_faire.sortie',
                    ['enfant' => (string) $s['prenom'], 'sortie' => (string) $s['titre'], 'date' => (new \DateTimeImmutable((string) $s['jour']))->format('d/m')],
                    '/vie-scolaire/sorties/'.$s['code'], 'sco.a_faire.repondre');
            }
        }
        if ($this->policy->autorise($utilisateur, Permissions::MODIFIER)) {
            foreach ($this->photosClasse->aIdentifier($utilisateur) as $p) {
                $elements[] = new ElementAFaire(Urgence::Information, 'sco.a_faire.etiquette', 'sco.a_faire.photo_classe', ['titre' => (string) $p['titre']],
                    '/vie-scolaire/photos-classe/'.$p['code'].'/reperes', 'sco.a_faire.identifier');
            }
        }
        if ($this->policy->autorise($utilisateur, Permissions::CREER) && null !== $this->annees->duJour($aujourdhui)) {
            $inscrits = $this->inscriptions->duJour(array_keys($enfants), $aujourdhui);
            foreach ($enfants as $id => $enfant) {
                if (!isset($inscrits[$id])) {
                    $elements[] = new ElementAFaire(Urgence::Information, 'sco.a_faire.etiquette', 'sco.a_faire.inscription', ['enfant' => $enfant->prenom],
                        '/vie-scolaire/inscriptions/nouvelle?enfant='.$id, 'sco.a_faire.inscrire');
                }
            }
        }

        return $elements;
    }
}
