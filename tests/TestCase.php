<?php

namespace Tests;

use App\Services\SafeHttp;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Testler internete (DNS) bağlı olmasın: dış adresler herkese açık bir IP'ye çözülür.
        // İç ağ engelini deneyen testler (SafeHttpTest) bunu kendi çözücüleriyle değiştirir.
        SafeHttp::$resolver = fn (string $host) => ['93.184.216.34'];
    }

    protected function tearDown(): void
    {
        SafeHttp::$resolver = null;
        parent::tearDown();
    }
}
