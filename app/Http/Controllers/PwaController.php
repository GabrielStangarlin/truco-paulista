<?php

namespace App\Http\Controllers;

use Illuminate\Http\Response;

/**
 * Serve o service worker na raiz do site (/sw.js), para que controle todas as
 * páginas. O build do Vite vai para public/build, por isso o ficheiro não pode
 * vir de lá diretamente.
 */
class PwaController extends Controller
{
    public function serviceWorker(): Response
    {
        $manifestPath = public_path('build/manifest.json');
        $manifest = is_file($manifestPath) ? (string) file_get_contents($manifestPath) : '';
        $template = (string) file_get_contents(resource_path('pwa/sw.js'));

        // A versão muda sempre que muda o build ou o próprio service worker;
        // é isso que faz aparecer o aviso "nova versão" no browser.
        $version = substr(md5($manifest.$template), 0, 12);
        $files = $this->entryFiles(json_decode($manifest, true) ?: []);

        $script = str_replace(
            ['__VERSION__', '__PRECACHE__'],
            [$version, json_encode($files, JSON_UNESCAPED_SLASHES)],
            $template,
        );

        return response($script, 200, [
            'Content-Type' => 'application/javascript; charset=utf-8',
            'Cache-Control' => 'no-cache, no-store, must-revalidate',
            'Service-Worker-Allowed' => '/',
        ]);
    }

    /**
     * Ficheiros JS/CSS necessários para abrir o site (entradas do Vite e o que
     * elas importam). O resto de /build é guardado à medida que é pedido.
     *
     * @param  array<string, array<string, mixed>>  $manifest
     * @return list<string>
     */
    private function entryFiles(array $manifest): array
    {
        $files = [];
        $visit = function (string $key) use (&$visit, &$files, $manifest): void {
            $chunk = $manifest[$key] ?? null;
            if (! is_array($chunk) || isset($files['/build/'.$chunk['file']])) {
                return;
            }
            $files['/build/'.$chunk['file']] = true;
            foreach ($chunk['css'] ?? [] as $css) {
                $files['/build/'.$css] = true;
            }
            foreach ($chunk['imports'] ?? [] as $import) {
                $visit($import);
            }
        };

        foreach ($manifest as $key => $chunk) {
            if (! empty($chunk['isEntry'])) {
                $visit($key);
            }
        }

        return array_keys($files);
    }
}
