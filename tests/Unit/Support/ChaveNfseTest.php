<?php

declare(strict_types=1);

namespace PhpNfseNacional\Tests\Unit\Support;

use PhpNfseNacional\Support\ChaveNfse;
use PHPUnit\Framework\TestCase;

final class ChaveNfseTest extends TestCase
{
    public function test_valida_chaves_dos_dois_leiautes_sem_perder_letras(): void
    {
        $v101 = str_repeat('1', 50);
        $v102 = str_repeat('1', 9) . str_repeat('2', 14) . str_repeat('3', 22) . 'ABCD4';
        self::assertTrue(ChaveNfse::valida($v101));
        self::assertTrue(ChaveNfse::valida($v102));
        self::assertTrue(ChaveNfse::valida($v102, \PhpNfseNacional\Enums\LeiauteDps::V1_02));
        self::assertFalse(ChaveNfse::valida($v102, \PhpNfseNacional\Enums\LeiauteDps::V1_01));
        self::assertFalse(ChaveNfse::valida($v102, \PhpNfseNacional\Enums\LeiauteDps::V1_01_PRODREST));
        self::assertSame($v102, ChaveNfse::normalizar(strtolower($v102)));
        self::assertFalse(ChaveNfse::valida(substr($v102, 0, -1)));
    }
}
