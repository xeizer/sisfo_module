<?php

namespace Tests\Feature;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class TrustProxiesTest extends TestCase
{
    private const string URL_UJI = 'http://sisfo.test/uji-proxy';

    protected function setUp(): void
    {
        parent::setUp();

        Route::domain('sisfo.test')->get('/uji-proxy', fn (Request $request): array => [
            'ip' => $request->ip(),
            'https' => $request->secure(),
            'host' => $request->getHost(),
        ]);
    }

    public function test_daftar_proxy_dibaca_dari_config_dengan_default_localhost(): void
    {
        $this->assertSame(['127.0.0.1', '::1'], config('sisfo.proxy_tepercaya'));
    }

    public function test_header_dari_proxy_tepercaya_dipakai(): void
    {
        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->withHeaders(['X-Forwarded-For' => '203.0.113.5', 'X-Forwarded-Proto' => 'https'])
            ->get(self::URL_UJI)
            ->assertExactJson(['ip' => '203.0.113.5', 'https' => true, 'host' => 'sisfo.test']);
    }

    public function test_header_dari_alamat_lain_diabaikan(): void
    {
        $this->withServerVariables(['REMOTE_ADDR' => '15.15.15.50'])
            ->withHeaders(['X-Forwarded-For' => '203.0.113.5', 'X-Forwarded-Proto' => 'https'])
            ->get(self::URL_UJI)
            ->assertExactJson(['ip' => '15.15.15.50', 'https' => false, 'host' => 'sisfo.test']);
    }

    public function test_x_forwarded_host_tidak_dipercaya(): void
    {
        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->withHeaders(['X-Forwarded-Host' => 'jahat.example.com'])
            ->get(self::URL_UJI)
            ->assertJsonPath('host', 'sisfo.test');
    }
}
