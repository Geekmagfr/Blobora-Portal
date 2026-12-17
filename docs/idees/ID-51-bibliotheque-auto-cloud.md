# ID-51 — Bibliothèque serveur de ressources pour Auto Cloud (mode hybride)

> **Origine :** Eric, 14/12/2026.  
> **Adaptation :** mise en fiche le 17/12/2026 au format commun des idées ; le texte d'origine est conservé.  
> **Nature :** `MODULE` (Cloud). **Maturité :** `CLARIFY`. **Priorité :** non arbitrée.  
> **Cadrage du 14/12/2026 :** Eric, 14/12/2026 ; esquisse technique de l'assistant. **Nature :** `MODULE` (Cloud). **Dépôt concerné :** Blobora-Portal (aucun changement du Launcher). **Maturité :** `CLARIFY`. **Priorité :** `UNSET`. Aucune arborescence n'est modifiée pour l'instant (décision d'Eric du 14/12/2026). **Dépendances :** prépare ID-50 sans en dépendre.

---

## 1. Présentation et objectifs

Sur le serveur Blobora Portal, une **arborescence normée dans `var/uploads/`** alimente la version web Auto Cloud, pour prévisualiser sur le tableau de bord les widgets et leurs animations activées de manière simulée. L'APK Android garde son fonctionnement actuel (import local ou USB, stockage sur l'appareil). Le même fichier sert aux deux : un pack déposé sur le serveur est celui qu'on copie sur la clé USB, le serveur devenant un banc d'essai des packs.

## 2. Esquisse

`var/uploads/cloud/vehicules/<id>.zip` (pack format 1), `widgets/oel/<nom>.lkd`, `widgets/audio/<nom>`, `widgets/marques/<nom>`, puis `scenarios/` (séquences simulées rejouables : démarrage, ouvrant, accélération). Deux routes authentifiées avec contrôle des droits : liste JSON (type, nom, taille, empreinte SHA-256) et téléchargement d'un fichier (`Cache-Control: private`, `nosniff`) ; une permission dédiée, par exemple `cloud.bibliotheque.lire`. Le Launcher web étant servi par le même domaine, l'adaptateur Portal écrit les fichiers dans les mêmes bases IndexedDB que l'import manuel (`blobora-cloud-vehicle-packs`, `blobora-cloud-oel-clips`) puis prévient le Launcher par `postMessage` : la copie à l'identique de la référence Automotive est préservée.

## 3. Décisions à prendre

Dépôt des fichiers par FTP/SSH puis analyse du dossier (revalidation complète à la lecture : `finfo`, tailles, ZIP piégés, `pack.json`) ou écran d'envoi dans Paramètres Cloud (`FichierService`, journal) ; bibliothèque commune à l'instance ou propre à chaque utilisateur ; licences (les clips `.lkd`, de licence indéterminée, restent dans le `var/uploads` privé d'une instance, jamais dans le dépôt ni l'archive distribuée) ; révision de la règle de `modules/cloud/SPECIFICATION.md` « jamais envoyé à une route Portal » et ADR.
