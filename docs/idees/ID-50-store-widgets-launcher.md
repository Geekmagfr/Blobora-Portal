# ID-50 — Store de widgets pour le Launcher Automotive

> **Origine :** Eric, 14/12/2026.  
> **Adaptation :** mise en fiche le 17/12/2026 au format commun des idées ; le texte d'origine est conservé.  
> **Nature :** `CROSS` (Launcher Automotive, module Cloud, catalogue). **Maturité :** `STUDY`. **Priorité :** non arbitrée.  
> **Cadrage du 14/12/2026 :** Eric, 14/12/2026 ; faisabilité étudiée en conversation avec l'assistant. **Nature :** `CROSS` (Launcher Automotive, module Cloud de Portal, catalogue). **Dépôts concernés :** Blobora-Automotive, Blobora-Portal. **Maturité :** `STUDY`. **Priorité :** `UNSET`.

---

## 1. Présentation et objectifs

Proposer, sur le modèle des modules de Blobora Portal, un **store de widgets téléchargeables** pour le Launcher Automotive. Le Launcher vérifie périodiquement la présence de nouveaux widgets ou de mises à jour ; l'utilisateur peut aussi importer ses packs de widgets depuis une clé USB branchée sur l'autoradio, comme les packs voiture.

## 2. Briques existantes réutilisables

Manifeste `module.json` (ADR 0036) → un manifeste `widget.json` (identifiant, version, auteur, version minimale du Launcher, signaux lus, licence) ; catalogue signé Ed25519 et clé publique livrée avec le logiciel (ADR 0037) ; contresignature des auteurs tiers (ADR 0046) ; vérification périodique et mises à jour depuis l'interface (ADR 0040) ; format de pack voiture ZIP format 1, à généraliser en un format commun portant un champ `type` (`vehicle`, `widget`, `oel-clips`…). La signature se vérifie hors ligne : un pack importé par clé USB est aussi sûr qu'un pack téléchargé.

## 3. Démarche suggérée par paliers

1) format de pack commun signé et import local/USB de **widgets déclaratifs** (manifeste, images, animations, liaisons vers des signaux ; moteurs de rendu intégrés au Launcher, aucun code téléchargé) ; 2) catalogue signé consulté périodiquement par le Launcher ; 3) widgets avec code exécutés dans une iframe ou WebView isolée (sans réseau ni fichiers, signaux en lecture seule par `postMessage`, aucune commande véhicule, signature obligatoire, contresignature pour les auteurs tiers).

## 4. Points à étudier

Règles Google Play sur le code téléchargé si le Launcher y est un jour publié ; restrictions de distraction au volant (Android Automotive OS) et mode « en roulant » des widgets ; accès à une clé USB selon l'autoradio (sélecteur de fichiers Android, AAOS constructeur) ; versionnage d'une API des signaux pour qu'un Launcher plus ancien refuse proprement un widget trop récent ; hébergement du store par Portal (module dérivé de `Catalogue_blobora`) et révision de la règle Cloud « rien n'est envoyé au Portal » (ADR à écrire).
