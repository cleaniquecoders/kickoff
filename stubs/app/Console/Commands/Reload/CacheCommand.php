<?php

declare(strict_types=1);

namespace App\Console\Commands\Reload;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Description('Reload all caches')]
#[Signature('reload:cache')]
class CacheCommand extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(): void
    {
        $this->call('event:clear');
        $this->call('optimize:clear');
        $this->call('route:clear');
        $this->call('view:clear');
        $this->call('config:clear');
        $this->call('cache:clear');

        $this->components->info('Successfully reload caches.');
    }
}
