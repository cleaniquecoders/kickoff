<?php

declare(strict_types=1);

namespace App\Console\Commands\Seed;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Description('Seed Development Data')]
#[Signature('seed:dev {--force : Run without the production confirmation prompt}')]
class DevCommand extends Command
{
    /**
     * Execute the console command.
     *
     * Unlike seed:prepare this is NOT a production path, so --force is opt-in.
     * The exit code is returned rather than swallowed: without a TTY the
     * underlying prompt cancels and would otherwise report success.
     */
    public function handle(): int
    {
        return $this->call('db:seed', [
            '--class' => '\Database\Seeders\DevSeeder',
            '--force' => (bool) $this->option('force'),
            '--quiet' => true,
        ]);
    }
}
