<?php

declare(strict_types=1);

namespace Blobora\Modules\Cloud\Service;

use Blobora\Core\Service\StockageModuleService;
use ZipArchive;

/** Catalogue privé de packs Auto Cloud, conservé dans l'installation du portail. */
final class GaragePacks
{
    public function __construct(private readonly StockageModuleService $stockage)
    {
    }

    /** @return list<array<string, mixed>> */
    public function lister(): array
    {
        $dossier = $this->stockage->dossier('cloud', 'vehicle-packs');
        if (!class_exists(ZipArchive::class) || null === $dossier) {
            return [];
        }
        $elements = [];
        foreach (glob($dossier.'/*.zip') ?: [] as $chemin) {
            $id = basename($chemin, '.zip');
            if (!self::uuidValide($id)) {
                continue;
            }
            $chemin = $this->stockage->chemin('cloud', 'cloud/vehicle-packs/'.$id.'.zip');
            if (null === $chemin) {
                continue;
            }
            $zip = new ZipArchive();
            if (true !== $zip->open($chemin)) {
                continue;
            }
            $manifest = $this->manifest($zip);
            if (null !== $manifest) {
                $config = is_array($manifest['config'] ?? null) ? $manifest['config'] : [];
                $voiture = is_array($config['car'] ?? null) ? $config['car'] : [];
                $ficheVoiture = $this->jsonDansArchive($zip, 'vehicle.json');
                $fabricant = (string) ($ficheVoiture['brand'] ?? $manifest['brand'] ?? $manifest['manufacturer'] ?? $manifest['marque'] ?? $voiture['brand'] ?? $voiture['make'] ?? $voiture['manufacturer'] ?? '');
                $modele = (string) ($ficheVoiture['model'] ?? $voiture['name'] ?? $voiture['model'] ?? $manifest['model'] ?? $manifest['name'] ?? '');
                $annee = $this->texteMetadata($ficheVoiture['years'] ?? $ficheVoiture['yearRange'] ?? $ficheVoiture['year'] ?? null);
                if ('' === $annee) {
                    $debut = $this->texteMetadata($ficheVoiture['yearStart'] ?? $ficheVoiture['startYear'] ?? null);
                    $fin = $this->texteMetadata($ficheVoiture['yearEnd'] ?? $ficheVoiture['endYear'] ?? null);
                    $annee = '' !== $debut && '' !== $fin ? $debut.'-'.$fin : ($debut ?: $fin);
                }
                $motorisation = $this->texteMetadata($ficheVoiture['motorization'] ?? $ficheVoiture['motorisation'] ?? $ficheVoiture['engine'] ?? $ficheVoiture['powertrain'] ?? $voiture['motorization'] ?? $voiture['motorisation'] ?? null);
                $heroStat = $zip->statName('img/car/hero_00.webp');
                $hero = is_array($heroStat) && ($heroStat['size'] ?? PHP_INT_MAX) <= 12 * 1024 * 1024
                    ? $zip->getFromName('img/car/hero_00.webp') : false;
                $logo = $this->possedeLogo($zip);
                $bus = is_array($config['bus'] ?? null) ? $config['bus'] : [];
                $busManifeste = is_array($manifest['bus'] ?? null) ? $manifest['bus'] : [];
                $elements[] = [
                    'id' => $id,
                    'marque' => $fabricant,
                    'modele' => $modele,
                    'annee' => $annee,
                    'motorisation' => $motorisation,
                    'rendu3d' => false !== $hero && (int) ($config['frames'] ?? 0) > 0,
                    'logo' => $logo,
                    'bus' => (string) ($bus['type'] ?? $config['busType'] ?? $config['bus_type'] ?? $busManifeste['type'] ?? $manifest['busType'] ?? $manifest['bus_type'] ?? ''),
                    'miniature' => false === $hero ? null : 'data:image/webp;base64,'.base64_encode($hero),
                ];
            }
            $zip->close();
        }

        return $elements;
    }

    /** @param array<string, mixed> $televersement */
    public function ajouter(array $televersement): string
    {
        if (!class_exists(ZipArchive::class)) {
            throw new \RuntimeException('L’extension ZIP de PHP est requise pour le Garage.');
        }
        if (UPLOAD_ERR_OK !== (int) ($televersement['error'] ?? UPLOAD_ERR_NO_FILE) || !is_uploaded_file((string) ($televersement['tmp_name'] ?? ''))) {
            throw new \InvalidArgumentException('Sélectionnez une archive ZIP valide.');
        }
        if ((int) ($televersement['size'] ?? 0) < 1 || (int) $televersement['size'] > 100 * 1024 * 1024) {
            throw new \InvalidArgumentException('L’archive doit peser au plus 100 Mio.');
        }
        $cheminRelatif = $this->stockage->enregistrer($televersement, 'cloud', 'vehicle-packs', 'zip', 100 * 1024 * 1024);
        $id = basename($cheminRelatif, '.zip');
        $destination = $this->stockage->chemin('cloud', $cheminRelatif);
        if (null === $destination) {
            $this->stockage->supprimer('cloud', $cheminRelatif);
            throw new \RuntimeException('Le portail n’a pas pu ouvrir le pack stocké.');
        }
        $zip = new ZipArchive();
        $ouvert = $zip->open($destination);
        if (true !== $ouvert || null === $this->manifest($zip)) {
            if (true === $ouvert) {
                $zip->close();
            }
            $this->stockage->supprimer('cloud', $cheminRelatif);
            throw new \InvalidArgumentException('Cette archive ne contient pas un pack.json valide.');
        }
        $zip->close();

        return $id;
    }

    public function chemin(string $id): ?string
    {
        if (!self::uuidValide($id)) {
            return null;
        }

        return $this->stockage->chemin('cloud', 'cloud/vehicle-packs/'.$id.'.zip');
    }

    /** @return array<string, mixed>|null */
    private function manifest(ZipArchive $zip): ?array
    {
        $data = $this->jsonDansArchive($zip, 'pack.json');

        return null !== $data && 1 === (int) ($data['format'] ?? 0) && is_array($data['config'] ?? null) ? $data : null;
    }

    /** @return array<string, mixed>|null */
    private function jsonDansArchive(ZipArchive $zip, string $nom): ?array
    {
        if ($zip->numFiles > 1200) {
            return null;
        }
        $stat = $zip->statName($nom);
        if (!is_array($stat) || ($stat['size'] ?? PHP_INT_MAX) > 1_000_000) {
            return null;
        }
        $json = $zip->getFromName($nom);
        if (!is_string($json)) {
            return null;
        }
        try {
            $data = json_decode($json, true, 32, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return null;
        }

        return is_array($data) ? $data : null;
    }

    private function texteMetadata(mixed $valeur): string
    {
        if (is_string($valeur) || is_int($valeur) || is_float($valeur)) {
            return trim((string) $valeur);
        }
        if (!is_array($valeur)) {
            return '';
        }
        if (isset($valeur['from']) || isset($valeur['to'])) {
            $debut = $this->texteMetadata($valeur['from'] ?? '');
            $fin = $this->texteMetadata($valeur['to'] ?? '');

            return '' !== $debut && '' !== $fin ? $debut.'-'.$fin : ($debut ?: $fin);
        }
        foreach (['name', 'label', 'model', 'description', 'value'] as $cle) {
            $texte = $this->texteMetadata($valeur[$cle] ?? null);
            if ('' !== $texte) {
                return $texte;
            }
        }
        $parts = [];
        foreach (['type', 'fuel', 'displacement', 'power', 'horsepower'] as $cle) {
            $part = $this->texteMetadata($valeur[$cle] ?? null);
            if ('' !== $part) {
                $parts[] = $part;
            }
        }
        if ([] !== $parts) {
            return implode(' · ', $parts);
        }

        return '';
    }

    private function possedeLogo(ZipArchive $zip): bool
    {
        for ($i = 0; $i < $zip->numFiles; ++$i) {
            $nom = strtolower((string) $zip->getNameIndex($i));
            if (preg_match('~(?:^|/)(?:logo|manufacturer-logo|brand-logo)\.(?:png|webp|jpe?g|svg)$~', $nom)) {
                return true;
            }
        }

        return false;
    }

    private static function uuidValide(string $id): bool
    {
        return 1 === preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/', $id);
    }
}
