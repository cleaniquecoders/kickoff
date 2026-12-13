<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    /**
     * Null = "not set in the UI": TURNSTILE_* env stays in charge until an admin
     * saves Admin > Settings > Bot protection.
     */
    public function up(): void
    {
        $this->migrator->add('turnstile.enabled', null);
        $this->migrator->add('turnstile.site_key', null);
        $this->migrator->add('turnstile.secret_key', null, true);
    }

    public function down(): void
    {
        $this->migrator->deleteIfExists('turnstile.enabled');
        $this->migrator->deleteIfExists('turnstile.site_key');
        $this->migrator->deleteIfExists('turnstile.secret_key');
    }
};
