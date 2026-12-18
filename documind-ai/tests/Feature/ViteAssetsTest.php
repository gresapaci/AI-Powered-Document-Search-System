<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Vite;
use Tests\TestCase;

/**
 * Guards against shipping a Blade template that asks @vite for an asset the
 * production manifest cannot contain. A local Vite dev server (public/hot)
 * serves any file, which hides this class of bug until deployment.
 */
class ViteAssetsTest extends TestCase
{
    /** @return array<string, list<string>> blade file => @vite entries */
    private function viteEntries(): array
    {
        $found = [];

        foreach (File::allFiles(resource_path('views')) as $file) {
            if (! str_ends_with($file->getFilename(), '.blade.php')) {
                continue;
            }

            preg_match_all('/@vite\(\s*(\[[^\]]*\]|\'[^\']*\'|"[^"]*")\s*\)/', $file->getContents(), $directives);

            foreach ($directives[1] as $directive) {
                preg_match_all('/[\'"]([^\'"]+)[\'"]/', $directive, $entries);
                $found[$file->getRelativePathname()] = array_merge(
                    $found[$file->getRelativePathname()] ?? [],
                    $entries[1]
                );
            }
        }

        return $found;
    }

    /** @return list<string> */
    private function configuredInputs(): array
    {
        // Ignore commented-out configuration at the top of the file.
        $config = preg_replace('#^\s*//.*$#m', '', file_get_contents(base_path('vite.config.js')));
        preg_match('/input:\s*\[(.*?)\]/s', $config, $block);
        preg_match_all('/[\'"]([^\'"]+)[\'"]/', $block[1] ?? '', $inputs);

        return $inputs[1];
    }

    public function test_every_vite_entry_used_by_a_template_is_a_configured_input(): void
    {
        $views = $this->viteEntries();
        $this->assertNotEmpty($views, 'No @vite directives found.');
        $inputs = $this->configuredInputs();
        $this->assertNotEmpty($inputs);

        foreach ($views as $view => $entries) {
            foreach ($entries as $entry) {
                $this->assertContains(
                    $entry,
                    $inputs,
                    "{$view} uses @vite('{$entry}') but it is not an input in vite.config.js. ".
                    'CSS imported from a JS entry is not a manifest key; reference the JS entry instead.'
                );
            }
        }
    }

    public function test_the_landing_page_requests_only_its_script_entry(): void
    {
        $this->assertSame(
            ['resources/js/landing.js'],
            $this->viteEntries()['landing.blade.php']
        );
        $this->assertStringContainsString("import '../css/landing.css'", file_get_contents(resource_path('js/landing.js')));
    }

    public function test_compiled_manifest_contains_every_template_entry_and_file(): void
    {
        $manifestPath = public_path('build/manifest.json');

        if (! is_file($manifestPath)) {
            $this->markTestSkipped('No production build present (run npm run build).');
        }

        $manifest = json_decode(file_get_contents($manifestPath), true);

        foreach ($this->viteEntries() as $view => $entries) {
            foreach ($entries as $entry) {
                $this->assertArrayHasKey($entry, $manifest, "{$view}: '{$entry}' missing from the Vite manifest.");
            }
        }

        foreach ($manifest as $key => $chunk) {
            foreach ([$chunk['file'], ...($chunk['css'] ?? [])] as $asset) {
                $this->assertFileExists(public_path('build/'.$asset), "{$key} -> {$asset}");
            }
        }
    }

    public function test_pages_render_from_the_compiled_manifest_without_the_dev_server(): void
    {
        if (! is_file(public_path('build/manifest.json'))) {
            $this->markTestSkipped('No production build present (run npm run build).');
        }

        // Ignore any local dev server so the real manifest is exercised.
        Vite::useHotFile(storage_path('framework/no-such-hot-file'));

        $landing = $this->get('/')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('#<link rel="stylesheet" href="[^"]*/build/assets/landing-[^"]+\.css"#', $landing);
        $this->assertMatchesRegularExpression('#<script type="module" src="[^"]*/build/assets/landing-[^"]+\.js"#', $landing);
        $this->assertStringNotContainsString('@vite/client', $landing);

        $this->get('/login')->assertOk()->assertSee('/build/assets/app-', false);
    }
}
