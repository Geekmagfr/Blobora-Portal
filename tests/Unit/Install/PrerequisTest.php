<?php

declare(strict_types=1);

namespace PortailAsso\Tests\Unit\Install;

use PHPUnit\Framework\TestCase;
use PortailAsso\Core\Install\Prerequis;
use PortailAsso\Core\Install\StatutVerification;
use PortailAsso\Core\Install\Verification;

/** ACCEPTANCE_TESTS 2.2 — prérequis bloquants et avertissements. */
final class PrerequisTest extends TestCase
{
    private string $var;

    protected function setUp(): void
    {
        $this->var = sys_get_temp_dir().'/prerequis-'.bin2hex(random_bytes(4));
        mkdir($this->var);
    }

    protected function tearDown(): void
    {
        @chmod($this->var, 0o755);
        @rmdir($this->var);
    }

    /** @param list<string> $absentes */
    private function prerequis(string $php = '8.4.1', array $absentes = [], bool $https = true, ?bool $reecriture = true, ?string $var = null): Prerequis
    {
        return new Prerequis($var ?? $this->var, $php, static fn (string $e): bool => !\in_array($e, $absentes, true), $https, $reecriture, false);
    }

    /**
     * @param list<Verification> $verifications
     *
     * @return array<string, StatutVerification>
     */
    private function parCode(array $verifications): array
    {
        $resultat = [];
        foreach ($verifications as $v) {
            $resultat[$v->code.(isset($v->parametres['extension']) ? ':'.$v->parametres['extension'] : '')] = $v->statut;
        }

        return $resultat;
    }

    public function testServeurConforme(): void
    {
        $verifications = $this->prerequis()->verifier();

        self::assertFalse(Prerequis::bloque($verifications));
        foreach ($this->parCode($verifications) as $code => $statut) {
            self::assertSame(StatutVerification::Ok, $statut, $code);
        }
        $codes = array_keys($this->parCode($verifications));
        foreach (['php', 'extension:pdo_mysql', 'extension:mbstring', 'extension:fileinfo', 'extension:json', 'extension:intl', 'extension:openssl', 'image', 'var_ecriture', 'mod_rewrite', 'https', 'var_web'] as $attendu) {
            self::assertContains($attendu, $codes);
        }
    }

    public function testPhpTropAncienBloque(): void
    {
        $verifications = $this->prerequis(php: '8.1.27')->verifier();

        self::assertTrue(Prerequis::bloque($verifications));
        self::assertSame(StatutVerification::Bloquant, $this->parCode($verifications)['php']);
    }

    public function testExtensionManquanteBloque(): void
    {
        $verifications = $this->prerequis(absentes: ['intl'])->verifier();

        self::assertTrue(Prerequis::bloque($verifications));
        self::assertSame(StatutVerification::Bloquant, $this->parCode($verifications)['extension:intl']);
    }

    public function testGdOuImagickSuffit(): void
    {
        self::assertSame(StatutVerification::Ok, $this->parCode($this->prerequis(absentes: ['gd'])->verifier())['image']);
        self::assertSame(StatutVerification::Bloquant, $this->parCode($this->prerequis(absentes: ['gd', 'imagick'])->verifier())['image']);
    }

    public function testVarNonInscriptibleBloque(): void
    {
        self::assertSame(StatutVerification::Bloquant, $this->parCode($this->prerequis(var: '/inexistant/var')->verifier())['var_ecriture']);
    }

    public function testHttpsAbsentNEstQuUnAvertissement(): void
    {
        $verifications = $this->prerequis(https: false)->verifier();

        self::assertSame(StatutVerification::Avertissement, $this->parCode($verifications)['https']);
        self::assertFalse(Prerequis::bloque($verifications));
    }

    public function testProtectionDesFichiersInternes(): void
    {
        $fuite = new Prerequis($this->var, '8.4.0', static fn (string $e): bool => true, true, true, true);
        self::assertSame(StatutVerification::Bloquant, $this->parCode($fuite->verifier())['var_web']);

        $indetermine = new Prerequis($this->var, '8.4.0', static fn (string $e): bool => true, true, true, null);
        self::assertArrayNotHasKey('var_web', $this->parCode($indetermine->verifier()), 'vérifiée alors par le navigateur, sans doublon');
    }

    public function testReecritureIndetermineeOuAbsente(): void
    {
        self::assertSame(StatutVerification::Avertissement, $this->parCode($this->prerequis(reecriture: null)->verifier())['mod_rewrite']);
        self::assertSame(StatutVerification::Bloquant, $this->parCode($this->prerequis(reecriture: false)->verifier())['mod_rewrite']);
    }
}
