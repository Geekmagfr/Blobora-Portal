# ID-40 — Installation par fichier déclencheur et téléchargement automatique

> **Origine :** Eric, au cours d'un échange avec l'assistant, 09/12/2026 ; compléments d'architecture co-construits pendant la discussion.  
> **Adaptation :** mise en fiche le 17/12/2026 au format commun des idées ; le texte d'origine est conservé.  
> **Nature :** à qualifier. **Maturité :** non qualifiée. **Priorité :** non arbitrée.  
> **Titre d'origine :** Préparation simplifiée par un fichier déclencheur et téléchargement automatique.  
> **Idées liées :** [ID-39](ID-39-multilingue.md), [ID-40](ID-40-installation-fichier-declencheur.md), [ID-41](ID-41-installation-archive-complete.md) et [ID-42](ID-42-packs-distributions.md) forment un même ensemble. Les principes communs aux voies d'installation sont dans la fiche ID-42.

---

## 1. Présentation et objectifs

*Simplifier radicalement la première installation tout en conservant une voie autonome hors ligne et en permettant à la communauté de fabriquer ses propres distributions. Ces propositions restent en réflexion : elles ne constituent ni une spécification validée ni une autorisation de commencer leur développement.*

Permettre à l'utilisateur de déposer un seul fichier de préparation sur son hébergement. Ce fichier déclenche un parcours guidé dans lequel l'installateur identifie les composants nécessaires, télécharge les fichiers requis, les décompresse et prépare l'installation. Afficher une progression compréhensible (étapes, avancement et éventuellement volume transféré) afin que l'utilisateur sache que le processus avance. Prévoir la gestion des erreurs et la reprise lorsque cela est possible. Étudier les garanties de sécurité indispensables : catalogue de sources de confiance, versions explicites, vérification d'intégrité et authenticité des composants, contrôle des dépendances et absence d'exécution de contenu arbitraire.

## 2. Principes communs

Voir la fiche [ID-42](ID-42-packs-distributions.md), §3 « Principes à préserver et questions à étudier ».
