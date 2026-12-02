<?php

declare(strict_types=1);

namespace App\Console\Commands\Reload;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Description('Reload Database')]
#[Signature('reload:db
                                {--m|demo : Seed demo data}
                                {--d|dev : Seed development data}')]
class DatabaseCommand extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        if (app()->environment() === 'production') {
            $this->comment('Nothing need to be done here. Bye.');

            return 0;
        }
        $this->call('migrate:fresh', ['--quiet' => true]);
        $this->call('seed:prepare', ['--quiet' => true]);

        if ($this->option('dev')) {
            $this->call('seed:dev');
        }

        // $this->call('db:schema');

        $this->components->info('Successfully reload database.');

        return Command::SUCCESS;
    }
}
