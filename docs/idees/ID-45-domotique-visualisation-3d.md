# ID-45 — Pilotage domotique et visualisation 3D

> **Origine :** Eric, 09/12/2026.  
> **Adaptation :** mise en fiche le 17/12/2026 au format commun des idées ; le texte d'origine est conservé.  
> **Nature :** à qualifier. **Maturité :** brouillon / exploration. **Priorité :** non arbitrée.  
> **Indications de la fiche d'origine :** **Statut :** `Brouillon / Exploration` · **Contexte :** Portail applicatif web · **Périmètre :** Fonctionnel et exploratoire (sans choix d'implémentation définitifs).  
> **Numéro en double :** ID-45 désigne aussi l'idée [Gestion des utilisateurs, profils et droits d'accès](ID-45-utilisateurs-profils-droits.md). Renumérotation à arbitrer par Eric.  
> **Titre d'origine :** 💡 Idée : Pilotage domotique et visualisation 3D de l'exécution de scénarios

---

## 1. Intuition & Cas d'usage initial

L'idée est de pouvoir déclencher des équipements ou des scénarios domotiques, et de visualiser leur déroulement en temps réel dans une visionneuse 3D intégrée au portail web.

### Scénario de référence : « Mode Home Cinéma »
1. **Déclenchement** (ex. commande vocale *« Ok Alexa, mode home cinéma »* ou action depuis le portail).
2. **Exécution multi-équipements :**
   * Allumage de l'amplificateur audio ;
   * Descente de l'écran de projection motorisé ;
   * Descente de l'ascenseur du vidéoprojecteur ;
   * Fermeture du volet roulant ;
   * Extinction de l'éclairage.
3. **Retour visuel :** La visionneuse 3D représente la pièce et anime la réalisation de chaque action au fur et à mesure de l'exécution du scénario.

---

## 2. Problématique

* **Manque de visibilité spatiale :** Lorsqu'un scénario pilote plusieurs appareils en parallèle ou en séquence, il est difficile de savoir immédiatement ce qui est en cours d'exécution, ce qui est terminé ou ce qui a échoué—en particulier à distance ou hors de la pièce.
* **Séparation entre exécution et représentation :** Les systèmes domotiques gèrent l'orchestration des ordres, mais offrent rarement une représentation 3D interactive et fidèle du déroulement physique d'un scénario dans un portail web unifié.

---

## 3. Proposition de valeur

Ajouter au portail web un module de **jumeau visuel 3D** permettant de :
* **Observer** l'état de la pièce et des équipements connectés en temps réel, quelle que soit l'origine du déclenchement (assistant vocal, automatisation, action manuelle).
* **Piloter** directement un équipement unitaire ou lancer un scénario complet depuis l'interface.
* **Visualiser la dynamique** d'un scénario grâce à des animations 3D compréhensibles (mouvement des ouvrants/supports motorisés, changement d'état lumineux ou actif des appareils).

---

## 4. Revue des solutions existantes (Inspiration & État de l'art)

### Approches Open Source
* **Home Assistant** : moteur domotique open source orienté automatisations, scripts, ponts vocaux et exposition d'états (avec des cartes/intégrations communautaires de type *Floorplan* / 3D).
  * Site officiel : [home-assistant.io](https://www.home-assistant.io)
  * Dépôt Git : [github.com/home-assistant/core](https://github.com/home-assistant/core)
* **openHAB** : plateforme domotique open source modulaire basée sur des règles, scènes et interfaces personnalisables.
  * Site officiel : [openhab.org](https://www.openhab.org)
  * Dépôt Git : [github.com/openhab](https://github.com/openhab)
* **Three.js** : bibliothèque JavaScript 3D open source pour le rendu WebGL/WebGPU et l'animation de scènes dans le navigateur.
  * Site officiel : [threejs.org](https://threejs.org)
  * Dépôt Git : [github.com/mrdoob/three.js](https://github.com/mrdoob/three.js)
* **Babylon.js** : moteur 3D web open source complet permettant d'afficher et d'animer des scènes interactives dans un navigateur.
  * Site officiel : [babylonjs.com](https://www.babylonjs.com)
  * Dépôt Git : [github.com/BabylonJS/Babylon.js](https://github.com/BabylonJS/Babylon.js)
* **`<model-viewer>`** : composant web open source facilitant l'affichage et l'interaction avec des modèles 3D sur le web.
  * Site officiel : [modelviewer.dev](https://modelviewer.dev)
  * Dépôt Git : [github.com/google/model-viewer](https://github.com/google/model-viewer)
* **Domoticz** : solution domotique open source légère avec moteur de scénarios et API/WebSockets pour exposer les états d'équipements.
  * Site officiel : [domoticz.com](https://www.domoticz.com)
  * Dépôt Git : [github.com/domoticz/domoticz](https://github.com/domoticz/domoticz)

### Approches Propriétaires & Similaires
* **Jeedom** : solution domotique (avec cœur open source et écosystème de plugins/offres) très utilisée en francophonie pour l'orchestration de scénarios et l'exposition de commandes/états.
  * Site officiel : [jeedom.com](https://www.jeedom.com)
  * Dépôt Git : [github.com/jeedom/core](https://github.com/jeedom/core)
* **Amazon Alexa Routines & écosystèmes domotiques (Somfy, Philips Hue, etc.)** : très efficaces pour le déclenchement vocal et l'enchaînement d'actions, mais peu adaptées à une visualisation 3D personnalisée dans un portail web tiers.
  * Site officiel Alexa : [amazon.com/alexa](https://www.amazon.com/alexa)
* **Matterport** : solution de jumeau numérique et visite 3D d'intérieurs, orientée capture/visite spatiale plutôt que pilotage domotique temps réel léger dans un portail web.
  * Site officiel : [matterport.com](https://matterport.com/fr)

---

## 5. Remarques & Points de vigilance pour la suite

* **Synchronisation entre réalité physique et animation :** Certains équipements (volet roulant, ascenseur de projecteur, écran motorisé) ont une inertie de plusieurs secondes et ne remontent pas toujours leur position intermédiaire exacte. Il faudra réfléchir à la gestion des états transitoires (*en cours*, *estimé*, *confirmé*).
* **Bidirectionnalité des événements :** Le portail doit pouvoir refléter un scénario déclenché à l'extérieur (ex. via Alexa) et pas uniquement les actions initiées depuis l'interface web.
* **Granularité de la scène 3D :** Démarrer par une modélisation simplifiée d'une pièce pilote (objets clés animables) permettra de valider l'usage avant d'envisager un modèle complet plus lourd.
* **Sécurité & accès :** L'exposition des commandes et des retours d'état sur un portail web nécessitera une attention particulière sur l'authentification et le cloisonnement réseau.

---

## 6. Pistes de réflexion ouvertes (non figées)

* Quels sont les événements minimaux à recevoir côté portail pour animer un scénario de manière crédible ?
* Comment représenter visuellement un équipement en cours de mouvement ou en anomalie dans la scène 3D ?
* Faut-il privilégier une vue 3D globale de la pièce ou des points de vue focalisés selon le scénario lancé ?
