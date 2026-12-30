<?php

namespace Tests\Feature;

use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class DestructiveCommandsTest extends TestCase
{
    private string $database;

    protected function setUp(): void
    {
        parent::setUp();
        $this->database = tempnam(sys_get_temp_dir(), 'fintrack-guard-');
    }

    protected function tearDown(): void
    {
        unlink($this->database);
        parent::tearDown();
    }

    #[DataProvider('blockedCommands')]
    public function test_command_is_blocked(string ...$arguments): void
    {
        $process = $this->artisanProcess(...$arguments);

        $this->assertNotSame(0, $process->getExitCode());
        $this->assertStringContainsString('Blocked:', $process->getOutput().$process->getErrorOutput());
        $this->assertSame('', file_get_contents($this->database));
    }

    public static function blockedCommands(): array
    {
        return [
            'fresh' => ['migrate:fresh', '--force'],
            'refresh' => ['migrate:refresh', '--force'],
            'reset' => ['migrate:reset', '--force'],
            'rollback' => ['migrate:rollback', '--force'],
            'wipe' => ['db:wipe', '--force'],
            'seed' => ['migrate', '--force', '--seed'],
            'shortened name' => ['migrate:fre', '--force'],
            'testing environment' => ['migrate:fresh', '--force', '--env=testing'],
        ];
    }

    public function test_safe_command_still_runs(): void
    {
        $process = $this->artisanProcess('migrate:install');

        $this->assertSame(0, $process->getExitCode(), $process->getOutput().$process->getErrorOutput());
    }

    /**
     * Run a real artisan process against an empty temporary SQLite file, never the configured database.
     */
    private function artisanProcess(string ...$arguments): Process
    {
        $process = new Process([PHP_BINARY, 'artisan', ...$arguments], base_path(), [
            'APP_ENV' => 'local',
            'APP_CONFIG_CACHE' => sys_get_temp_dir().'/fintrack-no-config-cache.php',
            'DATABASE_URL' => '',
            'DB_CONNECTION' => 'sqlite',
            'DB_DATABASE' => $this->database,
        ]);
        $process->run();

        return $process;
    }
}
