<?php

namespace Tests\Feature;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Finder\SplFileInfo;
use Tests\TestCase;

/**
 * Every class a view uses must be defined somewhere, or it does nothing and nobody notices: a class left over
 * from an older Bootstrap, a typo, or one whose styles were deleted. The valid classes are read from what is
 * installed and built, not from a list: the installed Bootstrap's own CSS, the board's built themes (Vite's
 * manifest), and any <style> block in the view itself. Classes kept only for JavaScript are listed in ALLOWED.
 *
 * Bootstrap 5 also reads its data attributes only with a bs- prefix, so a data-toggle or data-placement left
 * from Bootstrap 4 does nothing either. Those names are read from the installed bootstrap.js.
 *
 * The test needs node_modules and a build: run `npm install` and `npm run build` first, as CI does.
 */
class ViewClassesAreDefinedTest extends TestCase
{
    /**
     * Classes with no styles that are still used, and why.
     *
     * @var array<string, string>
     */
    private const ALLOWED = [
        'cog-menu' => 'cogMenu.js shows and hides these with the page\'s Edit or Moderate switch',
    ];

    /**
     * The board's own data attributes that share a name with a Bootstrap option, and what reads them.
     *
     * @var array<string, string>
     */
    private const OWN_DATA_ATTRIBUTES = [
        'autofocus' => 'confirmToggles.js focuses the field marked with it when a panel opens',
    ];

    /**
     * Views that nothing renders, left out until they're deleted.
     *
     * @var array<string, string>
     */
    private const UNUSED_VIEWS = [
        'welcome.blade.php' => 'Laravel\'s default welcome page (Tailwind); no route shows it',
        'nexus/layouts/app.blade.php' => 'Laravel\'s old auth layout; no view extends it',
    ];

    /**
     * Where class names are written in a view. The first group is the list of classes.
     * Alpine's :class and x-bind:class hold JavaScript, not class names, so they're skipped.
     *
     * @var list<string>
     */
    private const CLASS_LISTS = [
        '/(?<![:\w-])class="([^"]*)"/',
        '/(?<![:\w-])class=\'([^\']*)\'/',
        '/[\'"]class[\'"]\s*=>\s*[\'"]([^\'"]*)[\'"]/',
    ];

    /**
     * @class([...]) and ->class([...]): the class names are the array's quoted values and keys.
     */
    private const CLASS_ARRAYS = '/(?:@class|->class)\(\[(.*?)\]\)/s';

    /**
     * The classes the views use, with the line each is on.
     *
     * @return list<array{string, int}>
     */
    private static function classesUsedIn(string $source): array
    {
        $used = [];
        $lineAt = fn (int $offset): int => substr_count($source, "\n", 0, $offset) + 1;

        $add = function (string $list, int $offset) use (&$used, $lineAt): void {
            // Blade echoes and directives build names as the page renders: what they hold can't be checked here
            $list = preg_replace('/\{\{.*?\}\}|\{!!.*?!!\}|@\w+(\s*\([^)]*\))?/s', ' ', $list);

            foreach (preg_split('/\s+/', $list, -1, PREG_SPLIT_NO_EMPTY) as $name) {
                // a name cut short by an echo ("alert-{{ $type }}") or holding PHP ("btn-{$variant}") is skipped
                if (preg_match('/^[A-Za-z_][\w-]*$/', $name) && ! str_ends_with($name, '-')) {
                    $used[] = [$name, $lineAt($offset)];
                }
            }
        };

        foreach (self::CLASS_LISTS as $pattern) {
            preg_match_all($pattern, $source, $matches, PREG_OFFSET_CAPTURE);
            foreach ($matches[1] as [$list, $offset]) {
                $add($list, $offset);
            }
        }

        preg_match_all(self::CLASS_ARRAYS, $source, $arrays, PREG_OFFSET_CAPTURE);
        foreach ($arrays[1] as [$array, $offset]) {
            // a quoted string that is an element or a key, not an argument to a call inside the condition
            preg_match_all('/(?:^|[\[,])\s*([\'"])(.*?)\1\s*(?==>|,|$)/s', $array, $strings);
            foreach ($strings[2] as $list) {
                $add($list, $offset);
            }
        }

        return $used;
    }

    /**
     * The class names a stylesheet defines.
     *
     * @return list<string>
     */
    private static function classesDefinedIn(string $css): array
    {
        $css = preg_replace('/\/\*.*?\*\//s', '', $css);
        preg_match_all('/([^{}]+)\{/', $css, $preludes);
        preg_match_all('/\.((?:\\\\.|[\w-])+)/', implode(' ', $preludes[1]), $names);

        return array_map(fn (string $name): string => stripslashes($name), $names[1]);
    }

    private static function bootstrapFile(string $path): string
    {
        $file = base_path('node_modules/bootstrap/dist/'.$path);
        if (! is_file($file)) {
            self::fail("{$file} is missing: run npm install.");
        }

        return File::get($file);
    }

    /**
     * Every class the installed Bootstrap and the board's built themes define.
     *
     * @return Collection<string, true>
     */
    private static function definedClasses(): Collection
    {
        $manifest = public_path('build/manifest.json');
        if (! is_file($manifest)) {
            self::fail("{$manifest} is missing: run npm run build.");
        }

        $themes = collect(json_decode(File::get($manifest), true))
            ->filter(fn (array $entry, string $source): bool => str_ends_with($source, '.scss'))
            ->map(fn (array $entry): string => File::get(public_path('build/'.$entry['file'])));

        return $themes->prepend(self::bootstrapFile('css/bootstrap.css'))
            ->flatMap(fn (string $css): array => self::classesDefinedIn($css))
            ->flip()
            ->map(fn (): bool => true);
    }

    /**
     * The data attribute names Bootstrap 5 reads with a bs- prefix: those it names itself (data-bs-toggle)
     * and every component option, which it reads from data-bs-{option} (data-bs-placement).
     *
     * @return list<string>
     */
    private static function bootstrapDataNames(): array
    {
        $script = self::bootstrapFile('js/bootstrap.js');

        preg_match_all('/data-bs-([a-z-]+)/', $script, $named);
        preg_match_all('/const Default(?:\$\d+)? = \{(.*?)\};/s', $script, $defaults);
        preg_match_all('/^\s*(\w+):/m', implode("\n", $defaults[1]), $options);

        return collect($named[1])
            ->merge(array_map(fn (string $option): string => Str::kebab($option), $options[1]))
            ->unique()->values()->all();
    }

    /**
     * The views to check: Laravel's own (vendor/) and the unused ones are left out.
     *
     * @return Collection<int, SplFileInfo>
     */
    private static function views(): Collection
    {
        return collect(File::allFiles(resource_path('views')))
            ->reject(fn (SplFileInfo $file): bool => str_starts_with($file->getRelativePath(), 'vendor')
                || array_key_exists($file->getRelativePathname(), self::UNUSED_VIEWS));
    }

    /**
     * @return array<string, array{string, list<string>}>
     */
    public static function markup(): array
    {
        return [
            'a class attribute' => ['<div class="card mb-3">', ['card', 'mb-3']],
            'across lines' => ["<div class=\"card\n    mb-3\">", ['card', 'mb-3']],
            'an echo is skipped' => ['<div class="card {{ $open ? \'show\' : \'\' }} mb-3">', ['card', 'mb-3']],
            'a name cut short by an echo is skipped' => ['<div class="alert alert-{{ $type }}">', ['alert']],
            '@class keys and values' => ["<div @class(['collapse', 'show' => \$open])>", ['collapse', 'show']],
            'a call inside @class is not a class' => ["<input @class(['form-control', 'is-invalid' => \$errors->has('title')])>", ['form-control', 'is-invalid']],
            '->class with PHP in a name' => ["\$attributes->class([\"btn\", \"btn-{\$variant}\", 'd-inline-flex gap-1'])", ['btn', 'd-inline-flex', 'gap-1']],
            'a class key' => ["\$attributes->merge(['class' => 'form-label'])", ['form-label']],
            'Alpine :class is skipped' => ['<ul :class="{ \'show d-block\': open }">', []],
            'x-bind:class is skipped' => ['<ul x-bind:class="open ? \'show\' : \'\'">', []],
            'text is not a class' => ['<p>Close the topic, then float left.</p>', []],
        ];
    }

    #[Test]
    #[DataProvider('markup')]
    public function the_class_names_are_read_from_a_view(string $source, array $expected): void
    {
        $this->assertSame($expected, array_column(self::classesUsedIn($source), 0));
    }

    #[Test]
    public function the_valid_names_come_from_the_installed_bootstrap_5(): void
    {
        $defined = self::definedClasses();

        foreach (['me-1', 'visually-hidden', 'text-break', 'form-select', 'btn-close', 'btn-add-bar', 'settings-fold-toggle'] as $class) {
            $this->assertTrue($defined->has($class), "{$class} should be defined");
        }
        foreach (['mr-1', 'sr-only', 'card-deck', 'custom-select', 'navbar-laravel'] as $class) {
            $this->assertFalse($defined->has($class), "{$class} should not be defined");
        }

        $this->assertContains('toggle', self::bootstrapDataNames());
        $this->assertContains('placement', self::bootstrapDataNames());
    }

    #[Test]
    public function every_class_in_the_views_is_defined(): void
    {
        $defined = self::definedClasses();
        $views = self::views();

        $undefined = $views->flatMap(function (SplFileInfo $view) use ($defined): array {
            $source = $view->getContents();

            // a view's own <style> block counts too (the error pages carry theirs)
            preg_match_all('/<style[^>]*>(.*?)<\/style>/s', $source, $styles);
            $ownClasses = array_flip(self::classesDefinedIn(implode("\n", $styles[1])));

            return collect(self::classesUsedIn($source))
                ->reject(fn (array $use): bool => $defined->has($use[0])
                    || isset($ownClasses[$use[0]])
                    || array_key_exists($use[0], self::ALLOWED))
                ->map(fn (array $use): string => "{$view->getRelativePathname()} line {$use[1]}: {$use[0]}")
                ->all();
        });

        $this->assertGreaterThan(50, $views->count(), 'The views were not found.');
        $this->assertSame([], $undefined->unique()->values()->all(), 'Classes no stylesheet defines');
    }

    #[Test]
    public function no_view_or_script_uses_a_data_attribute_bootstrap_5_reads_only_with_bs(): void
    {
        $bootstrapNames = array_diff(self::bootstrapDataNames(), array_keys(self::OWN_DATA_ATTRIBUTES));
        $names = implode('|', array_map('preg_quote', $bootstrapNames));
        $files = self::views()->merge(File::allFiles(resource_path('js')));

        $old = $files->flatMap(function (SplFileInfo $file) use ($names): array {
            preg_match_all("/(?<![\\w-])data-({$names})(?![\\w-])/", $file->getContents(), $matches, PREG_OFFSET_CAPTURE);

            return array_map(
                fn (array $match): string => $file->getRelativePathname().' line '
                    .(substr_count($file->getContents(), "\n", 0, $match[1]) + 1).": {$match[0]} (use data-bs-".substr($match[0], 5).')',
                $matches[0],
            );
        });

        $this->assertSame([], $old->all(), 'Data attributes Bootstrap 5 only reads with a bs- prefix');
    }
}
