<?php

declare(strict_types=1);

namespace Blobora\Core\Service\MiseAJour;

use Blobora\Core\Domain\Catalogue\CatalogueRefuse;
use Blobora\Core\Domain\Catalogue\CatalogueVersions;
use Blobora\Core\Domain\MiseAJour\EchecMiseAJour;
use Blobora\Core\Domain\MiseAJour\PlanMiseAJour;
use Blobora\Core\Infrastructure\Catalogue\LecteurCatalogue;
use Blobora\Core\Infrastructure\Http\ClientHttpInterface;
use Blobora\Core\Infrastructure\MiseAJour\PreparationComposant;
use Blobora\Core\Kernel\Kernel;
use Blobora\Core\Kernel\Module\ModuleRegistry;
use Blobora\Core\MiseAJour\Secours;

/**
 * Modules officiels téléchargés par l'assistant d'installation (docs/specifications/mises-a-jour.md
 * §11.2, §11.3) : le portail n'a pas encore de base ni de sauvegarde à faire, il suffit de vérifier
 * chaque archive (empreinte du catalogue signé, signature.json du projet) et de la ranger dans
 * src/Modules/. Sans accès au catalogue, l'assistant le dit et continue sans module.
 */
final class InstallationModules
{
    /**
     * @param list<string> $adresses adresses du catalogue officiel (noyau.json ou configuration)
     */
    public function __construct(
        private readonly string $racine,
        private readonly ClientHttpInterface $client,
        private readonly array $adresses,
        private readonly ?string $clePublique,
    ) {
    }

    /** @throws CatalogueRefuse */
    public function catalogue(): CatalogueVersions
    {
        [$raison, $catalogue] = (new LecteurCatalogue($this->client))->lire($this->adresses, $this->clePublique, new \DateTimeImmutable('now', new \DateTimeZone('UTC')));

        return $catalogue ?? throw new CatalogueRefuse($raison);
    }

    /**
     * Modules officiels du catalogue absents de src/Modules/, compatibles avec ce portail.
     *
     * @param list<string> $presents identifiants déjà sur le disque
     *
     * @return list<array{id: string, nom: string, description: ?string, version: string, dependances: list<string>}>
     */
    public static function proposes(CatalogueVersions $catalogue, array $presents): array
    {
        $liste = [];
        foreach ($catalogue->composants as $id => $c) {
            if ('core' === $id || !$c['officiel'] || \in_array($id, $presents, true) || !$catalogue->installable($id)
                || (null !== $c['noyau'] && !ModuleRegistry::satisfait(Kernel::VERSION, $c['noyau']))) {
                continue;
            }
            $liste[] = ['id' => $id, 'nom' => $c['nom'] ?? $id, 'description' => $c['description'], 'version' => $c['version'], 'dependances' => array_keys($c['dependances'])];
        }
        usort($liste, static fn (array $a, array $b): int => strcmp($a['nom'], $b['nom']));

        return $liste;
    }

    /**
     * Télécharge, vérifie et range les modules demandés (et ceux dont ils dépendent).
     *
     * @param list<string> $demandes
     * @param list<string> $presents identifiants déjà sur le disque
     *
     * @return list<string> identifiants installés
     *
     * @throws EchecMiseAJour
     */
    public function installer(CatalogueVersions $catalogue, array $demandes, array $presents): array
    {
        $installes = ['core' => ['version' => Kernel::VERSION, 'actif' => true, 'noyau' => null]];
        foreach ($presents as $id) {
            $installes[$id] = ['version' => '0.0.0', 'actif' => true, 'noyau' => null]; // déjà là : jamais remplacé ici
        }
        $plan = PlanMiseAJour::calculer($installes, array_map(static fn (array $c): array => [
            'version' => $c['version'], 'noyau' => $c['noyau'], 'installable' => null !== $c['archive'] && null !== $c['sha256'] && null !== $c['taille'],
            'officiel' => $c['officiel'], 'dependances' => $c['dependances'],
        ], $catalogue->composants), array_values(array_diff($demandes, $presents)));
        if ([] !== $plan['bloquants'] || isset($plan['composants']['core'])) {
            throw new EchecMiseAJour('Ces modules ne peuvent pas être installés avec ce portail : '.implode(', ', array_map(static fn (array $b): string => implode(' ', $b['parametres']), $plan['bloquants'])).'.');
        }
        if (!is_writable($this->racine.'/src/Modules')) {
            throw new EchecMiseAJour('Le serveur web ne peut pas écrire dans src/Modules/ : déposez les modules par FTP, ou donnez-lui ce droit.');
        }
        $travail = $this->racine.'/var/mises-a-jour/installation-'.bin2hex(random_bytes(6));
        $preparation = new PreparationComposant($this->client, $this->clePublique);
        $faits = [];
        try {
            foreach (array_keys($plan['composants']) as $id) {
                $c = $catalogue->composants[$id];
                $racine = $preparation->preparer($id, ['archive' => (string) $c['archive'], 'sha256' => (string) $c['sha256'], 'taille' => (int) $c['taille'], 'apres' => $c['version']], $travail.'/'.$id);
                $destination = $this->racine.'/src/Modules/'.basename($racine);
                if (file_exists($destination)) {
                    throw new EchecMiseAJour('src/Modules/'.basename($racine).' existe déjà.');
                }
                Secours::deplacer($racine, $destination);
                $faits[] = $id;
            }
        } finally {
            Secours::supprimer($travail);
        }

        return $faits;
    }
}
