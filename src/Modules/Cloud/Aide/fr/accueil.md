---
titre: Ouvrir Auto Cloud
resume: Tester la maquette Launcher avec le simulateur et parcourir les réglages attendus.
ordre: 10
role_min: contributeur
routes: [cloud.accueil, cloud.simulateur.web, cloud.autoradio, cloud.parametres, cloud.simulateur.etat, cloud.simulateur.controle, cloud.simulateur.autoradio]
mots_cles: [automobile, autoradio, cloud, simulateur]
---
Dans le menu latéral global, ouvrez **Auto Cloud**, puis choisissez **Poste de travail**, **Simuler l’ordinateur de bord**, **Interface de l’autoradio** ou **Paramètres Cloud**. Le poste de travail affiche la maquette Launcher sur toute la largeur de contenu au format 16:9 ; le simulateur suit sous l’aperçu et possède aussi sa page dédiée. Les valeurs sont synthétiques. Ajustez vitesse, régime moteur ou carburant pour observer la mise à jour de la maquette.

La **Console d’échanges** journalise les messages du navigateur ; le **Diagramme animé** en montre le chemin jusqu’à la maquette. Le mode web fonctionne entre les onglets Auto Cloud de même origine dans ce navigateur. Les connexions vers une application Android ou un autoradio réel ne sont pas encore implémentées.

**Interface de l’autoradio** ouvre la maquette de référence, avec les commandes web pour un nouvel onglet et le plein écran. **Paramètres Cloud** inventorie les options attendues et leur état. Les réglages, exports et synchronisations indiqués comme non implémentés ne sont pas encore enregistrés ni transférés.

### Légende des acronymes

- **BCM** : *Body Control Module*, calculateur de carrosserie.
- **UCH** : Unité Centrale d’Habitacle.
- **OBD-II** : *On-Board Diagnostics*, diagnostic embarqué normalisé.
- **API** : interface de programmation entre composants.
- **JSON** : format de données textuelles structurées.
- **GPX** : format d’échange de traces GPS.

L’accès exige une session Blobora Portal et la permission `cloud.acceder`. La maquette n’interroge ni le bus CAN/VAN, ni OBD-II, et ne commande pas le véhicule.
