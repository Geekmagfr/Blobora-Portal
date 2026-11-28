<?php

declare(strict_types=1);

namespace PortailAsso\Core\Taches;

/** Tâche planifiée ; les modules déclarent les leurs dans Module::taches(). */
interface TacheInterface
{
    /** Identifiant stable, préfixé par le composant : « core.purge_sessions ». */
    public function nom(): string;

    /** Clé de traduction du libellé. */
    public function libelle(): string;

    /** Icône affichée devant le libellé dans Maintenance (un émoji, comme les tuiles). */
    public function icone(): string;

    /** Intervalle minimal entre deux exécutions, en secondes. */
    public function intervalle(): int;

    /**
     * Exécute la tâche ; renvoie un compte rendu rédigé pour un bénévole
     * (sans donnée personnelle ni secret), éventuellement « à regarder ».
     */
    public function executer(): RapportTache;
}
