<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Every Sass partial must be loaded by a theme. A partial nothing loads still looks as if its rules apply,
 * but none of them reach the page: _extras.scss sat unused for two years, and the class it defined for
 * wrapping long words in comments did nothing. The themes are the Sass entry points in vite.config.js;
 * a partial counts as used when one of them, or a partial they load, names it in @use, @forward or @import.
 */
class SassPartialsAreUsedTest extends TestCase
{
    private const SASS_DIRECTORY = 'resources/sass';

    /**
     * The partials a stylesheet loads, by name as written: '_type' or 'type'. Commented-out lines,
     * CSS url() imports and packages such as bootstrap/scss/... are left out.
     *
     * @return list<string>
     */
    private static function partialsLoadedBy(string $scss): array
    {
        $code = preg_replace(['#/\*.*?\*/#s', '#(?<!:)//[^\n]*#', '/url\([^)]*\)/'], '', $scss);
        preg_match_all('/@(?:use|forward|import)\s+((?:[\'"][^\'"]*[\'"]\s*,?\s*)+)/', $code, $rules);

        $names = [];
        foreach ($rules[1] as $rule) {
            preg_match_all('/[\'"]([^\'"]+)[\'"]/', $rule, $quoted);
            foreach ($quoted[1] as $name) {
                if (! str_contains($name, '/') && ! str_contains($name, ':')) {
                    $names[] = $name;
                }
            }
        }

        return $names;
    }

    /**
     * The file a loaded name refers to, beside the stylesheet that loads it, or null if there's none.
     */
    private static function fileFor(string $name, string $directory): ?string
    {
        $base = ltrim($name, '_');
        foreach (["_{$base}.scss", "{$base}.scss"] as $candidate) {
            if (File::exists("{$directory}/{$candidate}")) {
                return "{$directory}/{$candidate}";
            }
        }

        return null;
    }

    /**
     * The Sass entry points Vite builds: the board's themes.
     *
     * @return list<string>
     */
    private static function themes(): array
    {
        preg_match_all('#[\'"](resources/sass/[^\'"]+\.scss)[\'"]#', File::get(base_path('vite.config.js')), $inputs);

        return array_map(base_path(...), $inputs[1]);
    }

    /**
     * @return array<string, array{string, list<string>}>
     */
    public static function stylesheets(): array
    {
        return [
            '@use with a namespace' => ["@use '_livewire' as *;", ['_livewire']],
            '@import with double quotes' => ['@import "_nexus_variables";', ['_nexus_variables']],
            '@forward' => ["@forward 'type';", ['type']],
            'several imports in one rule' => ["@import '_chat', '_links';", ['_chat', '_links']],
            'a package' => ['@import "bootstrap/scss/bootstrap";', []],
            'a font url' => ["@import url('https://fonts.googleapis.com/css?family=Michroma');", []],
            'a font url with semicolons' => ["@import url('https://fonts.googleapis.com/css2?family=Nunito:wght@400;600;700');\n\$font: 'Segoe UI';", []],
            'a line comment' => ["// @import '_nexus_variables';", []],
            'a block comment' => ["/* @import '_extras'; */", []],
            'a rule after a comment' => ["// theme\n@import '_switches';", ['_switches']],
        ];
    }

    #[Test]
    #[DataProvider('stylesheets')]
    public function it_finds_the_partials_a_stylesheet_loads(string $scss, array $expected): void
    {
        $this->assertSame($expected, self::partialsLoadedBy($scss));
    }

    #[Test]
    public function the_themes_are_the_sass_entry_points_in_the_vite_config(): void
    {
        $themes = array_map(basename(...), self::themes());

        $this->assertContains('app.scss', $themes);
        $this->assertContains('additional.scss', $themes);
        $this->assertGreaterThanOrEqual(5, count($themes));
    }

    #[Test]
    public function every_partial_is_loaded_by_a_theme(): void
    {
        $loaded = [];
        $missing = [];
        $queue = self::themes();

        while ($queue !== []) {
            $stylesheet = array_shift($queue);
            if (isset($loaded[$stylesheet])) {
                continue;
            }
            $loaded[$stylesheet] = true;

            foreach (self::partialsLoadedBy(File::get($stylesheet)) as $name) {
                $file = self::fileFor($name, dirname($stylesheet));
                if ($file === null) {
                    $missing[] = basename($stylesheet).": {$name}";
                } else {
                    $queue[] = $file;
                }
            }
        }

        $this->assertSame([], $missing, 'These stylesheets load partials that do not exist.');

        $unused = collect(File::allFiles(base_path(self::SASS_DIRECTORY)))
            ->filter(fn ($file): bool => str_starts_with($file->getFilename(), '_') && $file->getExtension() === 'scss')
            ->reject(fn ($file): bool => isset($loaded[$file->getPathname()]))
            ->map(fn ($file): string => $file->getRelativePathname())
            ->sort()
            ->values()
            ->all();

        $this->assertSame([], $unused, 'No theme loads these partials, so their rules never reach the page. Load them from a theme in resources/sass, or delete them.');
    }
}
