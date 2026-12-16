<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Artisan;
use Laravel\Passport\Passport;

/**
 * Without keys, sign-in looks fine until the last step and then answers 500. Make them once, unless
 * they come from PASSPORT_* env or already exist.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (config('passport.private_key') || file_exists(Passport::keyPath('oauth-private.key'))) {
            return;
        }

        Artisan::call('passport:keys');
    }

    public function down(): void
    {
        // Nothing: deleting the keys would sign every connected app out.
    }
};
