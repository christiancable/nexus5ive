<?php

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class CachePrefixTest extends TestCase
{
    /**
     * Evaluates config/cache.php's prefix with the given environment variables (null unsets one).
     *
     * @param  array<string, string|null>  $env
     */
    private function prefixWith(array $env): string
    {
        $previous = [];
        foreach ($env as $name => $value) {
            $previous[$name] = getenv($name);
            $this->setEnv($name, $value);
        }

        try {
            return (require base_path('config/cache.php'))['prefix'];
        } finally {
            foreach ($previous as $name => $value) {
                $this->setEnv($name, $value === false ? null : $value);
            }
        }
    }

    private function setEnv(string $name, ?string $value): void
    {
        if ($value === null) {
            putenv($name);
            unset($_ENV[$name], $_SERVER[$name]);
        } else {
            putenv("{$name}={$value}");
            $_ENV[$name] = $_SERVER[$name] = $value;
        }
    }

    #[Test]
    public function installs_with_different_databases_get_different_prefixes(): void
    {
        $live = $this->prefixWith(['CACHE_PREFIX' => null, 'APP_NAME' => 'Nexus5ive', 'DB_DATABASE' => 'nexus']);
        $archive = $this->prefixWith(['CACHE_PREFIX' => null, 'APP_NAME' => 'Nexus5ive', 'DB_DATABASE' => 'nexus2_archive']);

        $this->assertSame('nexus5ive_nexus_cache_', $live);
        $this->assertSame('nexus5ive_nexus2_archive_cache_', $archive);
    }

    #[Test]
    public function an_empty_cache_prefix_does_not_remove_the_prefix(): void
    {
        $this->assertSame(
            'nexus5ive_nexus_cache_',
            $this->prefixWith(['CACHE_PREFIX' => '', 'APP_NAME' => 'Nexus5ive', 'DB_DATABASE' => 'nexus'])
        );
    }

    #[Test]
    public function a_set_cache_prefix_is_used_as_it_is(): void
    {
        $this->assertSame(
            'custom_',
            $this->prefixWith(['CACHE_PREFIX' => 'custom_', 'APP_NAME' => 'Nexus5ive', 'DB_DATABASE' => 'nexus'])
        );
    }
}
