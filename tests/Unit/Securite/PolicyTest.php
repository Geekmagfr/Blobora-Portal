<?php

declare(strict_types=1);

namespace PortailAsso\Tests\Unit\Securite;

use PHPUnit\Framework\TestCase;
use PortailAsso\Core\Domain\Securite\DureeSession;
use PortailAsso\Core\Domain\Securite\PermissionsNoyau;
use PortailAsso\Core\Domain\Securite\Policy;
use PortailAsso\Core\Domain\Securite\Role;
use PortailAsso\Core\Domain\Securite\Utilisateur;

final class PolicyTest extends TestCase
{
    private function policy(): Policy
    {
        return new Policy(
            PermissionsNoyau::toutes() + ['stock.objet.voir' => 'x', 'stock.objet.modifier' => 'x', 'stock.vente' => 'x'],
            [
                'lecteur' => [PermissionsNoyau::COMPTE_PERSONNEL, 'stock.objet.voir', 'permission.inconnue'],
                'benevole' => ['stock.objet.modifier'],
                'gestionnaire' => ['stock.vente'],
            ],
        );
    }

    private static function utilisateur(Role $role, bool $actif = true, bool $anonymise = false): Utilisateur
    {
        return new Utilisateur(1, 'x', 'X', null, $role, $actif, false, null, $anonymise ? new \DateTimeImmutable() : null, 1);
    }

    public function testLesRolesSontHierarchiques(): void
    {
        $policy = $this->policy();

        self::assertSame([PermissionsNoyau::COMPTE_PERSONNEL, 'stock.objet.voir'], $policy->permissionsDuRole(Role::Lecteur));
        self::assertTrue($policy->roleAutorise(Role::Benevole, 'stock.objet.voir'), 'hérité du lecteur');
        self::assertTrue($policy->roleAutorise(Role::Benevole, 'stock.objet.modifier'));
        self::assertFalse($policy->roleAutorise(Role::Benevole, 'stock.vente'));
        self::assertTrue($policy->roleAutorise(Role::Gestionnaire, 'stock.vente'));
        self::assertFalse($policy->roleAutorise(Role::Gestionnaire, PermissionsNoyau::UTILISATEURS_GERER));
    }

    public function testLAdministrateurDetientToutesLesPermissionsConnues(): void
    {
        $policy = $this->policy();
        foreach (array_keys($policy->permissions()) as $permission) {
            self::assertTrue($policy->roleAutorise(Role::Admin, $permission), $permission);
        }
    }

    public function testUnePermissionInconnueEstRefuseeATous(): void
    {
        $policy = $this->policy();
        foreach (Role::cases() as $role) {
            self::assertFalse($policy->roleAutorise($role, 'permission.inconnue'), $role->value);
        }
        self::assertFalse($policy->existe('permission.inconnue'));
    }

    public function testAnonymeInactifOuAnonymiseSansDroit(): void
    {
        $policy = $this->policy();

        self::assertFalse($policy->autorise(null, PermissionsNoyau::COMPTE_PERSONNEL));
        self::assertFalse($policy->autorise(self::utilisateur(Role::Admin, false), PermissionsNoyau::COMPTE_PERSONNEL));
        self::assertFalse($policy->autorise(self::utilisateur(Role::Admin, true, true), PermissionsNoyau::COMPTE_PERSONNEL));
        self::assertTrue($policy->autorise(self::utilisateur(Role::Lecteur), PermissionsNoyau::COMPTE_PERSONNEL));
    }

    public function testDureesDeSession(): void
    {
        self::assertNull(DureeSession::Illimitee->secondes());
        self::assertSame(400 * 86400, DureeSession::Illimitee->vieCookie());
        self::assertSame(43200, DureeSession::DouzeHeures->secondes());
        self::assertSame(7 * 86400, DureeSession::SeptJours->vieCookie());
        self::assertSame(['illimitee', '12h', '7j', '30j'], array_map(static fn (DureeSession $d): string => $d->value, DureeSession::cases()));
    }
}
