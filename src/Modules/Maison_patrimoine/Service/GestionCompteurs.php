<?php

declare(strict_types=1);

namespace Blobora\Modules\Maison_patrimoine\Service;

use Blobora\Core\Domain\Securite\Utilisateur;
use Blobora\Core\Infrastructure\Persistence\Connexion;
use Blobora\Core\Infrastructure\Persistence\JournalWriter;
use Blobora\Core\Service\OperationRefusee;
use Blobora\Modules\Maison_patrimoine\Domain\CodePublic;
use Blobora\Modules\Maison_patrimoine\Domain\Fluide;
use Blobora\Modules\Maison_patrimoine\Domain\ModeReleve;
use Blobora\Modules\Maison_patrimoine\Domain\OptionTarifaire;
use Blobora\Modules\Maison_patrimoine\Infrastructure\CompteurDepot;

/**
 * Compteurs de la maison (SPECIFICATION §10.1), gérés avec la permission `gerer`. Un compteur
 * qui a des relevés ne se supprime pas : il s'archive. Son mode (index ou consommation) ne change
 * plus après le premier relevé, pour ne pas changer le sens des valeurs enregistrées.
 */
final class GestionCompteurs
{
    public const TYPE = 'maison_patrimoine.compteur';

    private const NOM_MAX = 100;

    public function __construct(
        private readonly CompteurDepot $compteurs,
        private readonly Connexion $connexion,
        private readonly JournalWriter $journal,
    ) {
    }

    /**
     * @param array<string, mixed> $saisie nom, fluide, unite, mode, option_tarifaire, ordre, actif
     *
     * @return array{0: ?string, 1: array<string, string>} code, erreurs
     */
    public function creer(array $saisie, Utilisateur $auteur): array
    {
        $s = new Saisie($saisie);
        $d = self::valider($s);
        if ([] !== $s->erreurs) {
            return [null, $s->erreurs];
        }
        $code = CodePublic::generer();
        $this->connexion->transaction(function () use ($code, $d, $auteur): void {
            $id = $this->compteurs->creer($code, $d, $auteur->id);
            $this->journal->ecrire($auteur, self::TYPE, 'creation', ['entite_id' => $id, 'entite_code' => $code, 'commentaire' => $d['nom']]);
        });

        return [$code, []];
    }

    /**
     * @param array<string, mixed> $c
     * @param array<string, mixed> $saisie
     *
     * @return array<string, string> erreurs
     *
     * @throws ConflitDeVersion
     */
    public function modifier(array $c, array $saisie, Utilisateur $auteur): array
    {
        $s = new Saisie($saisie);
        $d = self::valider($s);
        if ([] !== $s->erreurs) {
            return $s->erreurs;
        }
        $id = (int) $c['id'];

        return $this->connexion->transaction(function () use ($c, $d, $s, $id, $auteur): array {
            $this->compteurs->parId($id, true);
            if ($this->compteurs->nombreDeReleves($id) > 0) {
                foreach (['mode', 'unite', 'fluide'] as $champ) {
                    if ($d[$champ] !== (string) $c[$champ]) {
                        return [$champ => 'maison_patrimoine.releves.erreurs.fige'];
                    }
                }
            }
            if (!$this->compteurs->modifier($id, $s->version(), $d)) {
                throw new ConflitDeVersion();
            }
            $this->journal->ecrireModifications($auteur, self::TYPE, $id, (string) $c['code'], [
                'nom' => [$c['nom'], $d['nom']], 'fluide' => [$c['fluide'], $d['fluide']], 'unite' => [$c['unite'], $d['unite']], 'mode' => [$c['mode'], $d['mode']],
                'option' => [$c['option_tarifaire'], $d['option_tarifaire']], 'ordre' => [(string) $c['ordre'], (string) $d['ordre']], 'actif' => [(string) $c['actif'], (string) $d['actif']],
            ]);

            return [];
        });
    }

    /**
     * @param array<string, mixed> $c
     *
     * @throws OperationRefusee compteur qui a des relevés
     */
    public function supprimer(array $c, Utilisateur $auteur): void
    {
        $this->connexion->transaction(function () use ($c, $auteur): void {
            $this->compteurs->parId((int) $c['id'], true) ?? throw new OperationRefusee('maison_patrimoine.erreurs.introuvable');
            if ($this->compteurs->nombreDeReleves((int) $c['id']) > 0) {
                throw new OperationRefusee('maison_patrimoine.releves.erreurs.compteur_utilise');
            }
            $this->compteurs->supprimer((int) $c['id']);
            $this->journal->ecrire($auteur, self::TYPE, 'suppression', ['entite_id' => (int) $c['id'], 'entite_code' => (string) $c['code'], 'commentaire' => (string) $c['nom']]);
        });
    }

    /** @return array{nom: string, fluide: string, unite: string, mode: string, option_tarifaire: string, ordre: int, actif: int} */
    private static function valider(Saisie $s): array
    {
        $fluide = Fluide::tryFrom($s->brut('fluide'));
        $mode = ModeReleve::tryFrom($s->brut('mode'));
        $option = OptionTarifaire::tryFrom($s->brut('option_tarifaire')) ?? OptionTarifaire::Base;
        $unite = $s->brut('unite');
        $d = ['nom' => $s->ligne('nom', self::NOM_MAX, true) ?? '', 'fluide' => $fluide->value ?? '', 'unite' => $unite, 'mode' => $mode->value ?? '',
            'option_tarifaire' => $option->value, 'ordre' => max(0, min(999, (int) $s->brut('ordre'))), 'actif' => $s->coche('actif') ? 1 : 0];
        if (null === $fluide) {
            $s->erreurs['fluide'] = 'maison_patrimoine.erreurs.valeur';
        } elseif (!\in_array($unite, $fluide->unites(), true)) {
            $s->erreurs['unite'] = 'maison_patrimoine.releves.erreurs.unite';
        }
        if (null === $mode) {
            $s->erreurs['mode'] = 'maison_patrimoine.erreurs.valeur';
        }
        if (OptionTarifaire::Base !== $option && Fluide::Electricite !== $fluide) {
            $s->erreurs['option_tarifaire'] = 'maison_patrimoine.tarifs.erreurs.option';
        }

        return $d;
    }
}
