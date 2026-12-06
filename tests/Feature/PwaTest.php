<?php

namespace Tests\Feature;

use Tests\TestCase;

class PwaTest extends TestCase
{
    public function test_service_worker_e_servido_na_raiz_sem_cache(): void
    {
        $response = $this->get('/sw.js');

        $response->assertOk();
        $this->assertStringStartsWith('application/javascript', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('no-cache', $response->headers->get('Cache-Control'));
        $response->assertHeader('Service-Worker-Allowed', '/');

        $script = $response->getContent();
        $this->assertStringNotContainsString('__VERSION__', $script);
        $this->assertStringNotContainsString('__PRECACHE__', $script);
        $this->assertStringContainsString('/offline.html', $script);
    }

    public function test_versao_do_service_worker_e_estavel_entre_pedidos(): void
    {
        $first = $this->get('/sw.js')->getContent();
        $second = $this->get('/sw.js')->getContent();

        $this->assertSame($first, $second);
    }

    public function test_pagina_inclui_manifest_e_icones(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('rel="manifest" href="/manifest.webmanifest"', false)
            ->assertSee('apple-touch-icon', false);
    }

    public function test_manifest_e_valido(): void
    {
        $manifest = json_decode((string) file_get_contents(public_path('manifest.webmanifest')), true);

        $this->assertSame('Truco', $manifest['short_name']);
        $this->assertSame('standalone', $manifest['display']);
        foreach ($manifest['icons'] as $icon) {
            $this->assertFileExists(public_path(ltrim($icon['src'], '/')));
        }
        $this->assertFileExists(public_path('offline.html'));
    }
}
