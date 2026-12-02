<?php

declare(strict_types=1);

namespace App\Console\Commands\Reload;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Description('Reload all caches and database.')]
#[Signature('reload:all
                                {--m|demo : Seed demo data}
                                {--d|dev : Seed development data}')]
class AllCommand extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(): void
    {
        $this->call('reload:cache');
        $this->call('reload:db');
        $this->call('reload:media');

        if ($this->option('dev')) {
            $this->call('seed:dev');
        }

        if ($this->option('demo')) {
            $this->call('seed:demo');
        }

        $this->call('storage:link', [
            '--force' => true,
        ]);

        $this->components->info('Successfully reload caches and database.');
    }
}
