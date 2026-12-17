# ID-46 — Portail web de gestion pour Apple Containers

> **Origine :** Eric, 09/12/2026.  
> **Adaptation :** mise en fiche le 17/12/2026 au format commun des idées ; le texte d'origine est conservé.  
> **Nature :** à qualifier. **Maturité :** exploration. **Priorité :** non arbitrée.  
> **Titre d'origine :** 💡 Boîte à idées : Portail Web de gestion pour Apple Containers

---

## 1. Objectif du projet
Concevoir une interface web légère (locale ou auto-hébergée) permettant de piloter et superviser l'écosystème **Apple Container** (micro-VMs Linux natives sur Apple Silicon) depuis un navigateur, en s'inspirant des fonctionnalités d'interfaces natives existantes.

---

## 2. Ressources & Dépôts de référence
* **[Apple Container (Projet officiel)](https://opensource.apple.com/projects/container)** : CLI et framework Swift natifs utilisant `Virtualization.framework` (compatibilité OCI).
* **[Guide d'initiation Apple Container (IT-Connect)](https://www.it-connect.fr/conteneurs-macos-apple-container/)** : Référentiel des commandes CLI de base et prérequis système (macOS 26 / Apple Silicon).
* **[Davit](https://davit.app/)** : Interface graphique macOS open source (MIT) servant de référence fonctionnelle (stats, logs, terminal, import Compose).
* **[Colima](https://www.stephane-robert.info/post/colima/)** : Alternative open source (via Lima) utile comme point de comparaison pour la gestion de runtimes et de réseaux sur macOS.
* *Projets communautaires à surveiller* : **Container-Compose** et **Orchard** (pour l'inspiration sur l'orchestration multi-conteneurs).

---

## 3. Fonctionnalités cibles (MVP)

### 3.1. Tableau de bord & Supervision
- [ ] Lister les conteneurs actifs et arrêtés (état, image OCI, IP attribuée à la micro-VM, ports).
- [ ] Afficher la consommation des ressources en temps réel (CPU, RAM par micro-VM).

### 3.2. Cycle de vie des conteneurs
- [ ] Démarrer, arrêter, redémarrer et supprimer un conteneur en un clic.
- [ ] Lancer un nouveau conteneur depuis une image OCI (formulaire simple : image, ports, variables d'environnement, volumes).

### 3.3. Débogage & Interaction
- [ ] **Visualiseur de logs** en temps réel (streaming dans le navigateur).
- [ ] **Terminal Web interactif** (`exec` dans le conteneur via WebSockets + xterm.js).

### 3.4. Gestion des images & Stacks (V2)
- [ ] Lister, télécharger (`pull`) et supprimer les images locales.
- [ ] Support basique d'import de fichiers `docker-compose.yml` (traduction vers les commandes `container` ou intégration type *Container-Compose*).

---

## 4. Pistes d'architecture technique
* **Backend (Pont avec la CLI/Framework)** :
  * *Option A (Swift)* : Serveur HTTP/WebSocket léger (ex. Vapor ou Hummingbird) interagissant directement avec le framework Apple `Container` ou exécutant les commandes CLI.
  * *Option B (Go / Node / Python)* : Wrapper léger autour de la CLI `container` (parsing des sorties JSON si disponibles) + WebSockets pour les logs et le PTY.
* **Frontend** : SPA légère (Vue, React, Svelte ou HTMX) accessible sur `http://localhost:<port>`.
* **Sécurité** : Authentification par token local ou restriction stricte sur `127.0.0.1` (puisque l'outil pilote des micro-VMs sur l'hôte).

---

## 5. Questions ouvertes / Points à explorer
- [ ] La CLI Apple Container expose-t-elle une sortie structurée (`--format json`) ou une API XPC/Swift réutilisable directement ?
- [ ] Comment gérer proprement le flux TTY interactif entre la micro-VM et le navigateur ?
- [ ] Faut-il prévoir un mode multi-hôtes (piloter plusieurs Mac Silicon sur un réseau local) ?
