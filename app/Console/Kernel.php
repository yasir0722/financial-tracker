<?php

namespace App\Console;

use Illuminate\Console\Events\CommandStarting;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;
use RuntimeException;

class Kernel extends ConsoleKernel
{
    /**
     * Commands that can erase data. See DATABASE_SAFETY.md.
     */
    private const BLOCKED_COMMANDS = [
        'migrate:fresh',
        'migrate:refresh',
        'migrate:reset',
        'migrate:rollback',
        'db:wipe',
    ];

    public function __construct(Application $app, Dispatcher $events)
    {
        parent::__construct($app, $events);

        // PHPUnit resets its own test database. Checking for PHPUnit itself, not
        // APP_ENV, means "--env=testing" can't be used to get around the block.
        if (defined('PHPUNIT_COMPOSER_INSTALL')) {
            return;
        }

        $app->booted(function () use ($events) {
            // Laravel skips these events when APP_ENV is "testing"; the block needs them.
            $this->rerouteSymfonyCommandEvents();
            $events->listen(CommandStarting::class, $this->blockDestructiveCommands(...));
        });
    }

    private function blockDestructiveCommands(CommandStarting $event): void
    {
        $seeding = $event->command === 'migrate' && $event->input->getOption('seed');

        if ($seeding || in_array($event->command, self::BLOCKED_COMMANDS, true)) {
            $name = $seeding ? 'migrate --seed' : $event->command;

            throw new RuntimeException("Blocked: \"{$name}\" can damage or erase your data. Nothing was changed. See DATABASE_SAFETY.md.");
        }
    }

    /**
     * Define the application's command schedule.
     */
    protected function schedule(Schedule $schedule): void
    {
        // $schedule->command('inspire')->hourly();
    }

    /**
     * Register the commands for the application.
     */
    protected function commands(): void
    {
        $this->load(__DIR__.'/Commands');

        require base_path('routes/console.php');
    }
}
