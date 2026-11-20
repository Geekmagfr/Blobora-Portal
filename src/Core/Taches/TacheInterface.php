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

    /** Intervalle minimal entre deux exécutions, en secondes. */
    public function intervalle(): int;

    /** Exécute la tâche ; renvoie un court rapport (sans donnée personnelle ni secret). */
    public function executer(): string;
}
