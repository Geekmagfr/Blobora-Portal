<?php

declare(strict_types=1);

namespace PortailAsso\Core\Domain\Securite;

/**
 * Décide si un utilisateur détient une permission. Vérifiée côté serveur avant
 * toute action (SECURITY.md §2) ; masquer un bouton n'est jamais une protection.
 *
 * Règles : rôles hiérarchiques (une permission accordée à un rôle l'est aux
 * rôles supérieurs) ; l'administrateur détient toutes les permissions connues ;
 * une permission inconnue (module désactivé, faute de frappe) est refusée à tous.
 */
final class Policy
{
    /** @var array<string, list<string>> rôle => permissions effectives */
    private readonly array $effectives;

    /**
     * @param array<string, string> $permissions code => libellé, noyau et modules actifs
     * @param array<string, list<string>> $matrice rôle => permissions accordées à partir de ce rôle
     */
    public function __construct(private readonly array $permissions, array $matrice)
    {
        $effectives = [];
        foreach (Role::cases() as $role) {
            $accordees = [];
            foreach ($role->rolesInclus() as $inclus) {
                $accordees = [...$accordees, ...($matrice[$inclus->value] ?? [])];
            }
            if (Role::Admin === $role) {
                $accordees = array_keys($permissions);
            }
            $effectives[$role->value] = array_values(array_unique(array_filter(
                $accordees,
                fn (string $p): bool => isset($this->permissions[$p]),
            )));
        }
        $this->effectives = $effectives;
    }

    public function autorise(?Utilisateur $utilisateur, string $permission): bool
    {
        if (null === $utilisateur || !$utilisateur->actif || $utilisateur->estAnonymise()) {
            return false;
        }

        return $this->roleAutorise($utilisateur->role, $permission);
    }

    public function roleAutorise(Role $role, string $permission): bool
    {
        return \in_array($permission, $this->effectives[$role->value], true);
    }

    /** @return list<string> */
    public function permissionsDuRole(Role $role): array
    {
        return $this->effectives[$role->value];
    }

    public function existe(string $permission): bool
    {
        return isset($this->permissions[$permission]);
    }

    /** @return array<string, string> */
    public function permissions(): array
    {
        return $this->permissions;
    }
}
