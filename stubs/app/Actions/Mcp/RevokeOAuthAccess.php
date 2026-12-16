<?php

declare(strict_types=1);

namespace App\Actions\Mcp;

use App\Models\User;
use Laravel\Passport\AuthCode;
use Laravel\Passport\RefreshToken;
use Laravel\Passport\Token;

/**
 * Sign AI apps out of a user's account: one OAuth client, or all of them.
 */
class RevokeOAuthAccess
{
    public function handle(User $user, ?string $clientId = null): void
    {
        // OAuth switched off: its tables may not exist.
        if (! config('mcp-kit.web.oauth.enabled', false)) {
            return;
        }

        $owned = fn ($query) => $query
            ->where('user_id', $user->getKey())
            ->when($clientId !== null, fn ($query) => $query->where('client_id', $clientId));

        $tokenIds = Token::query()->tap($owned)->pluck('id');

        // Codes and refresh tokens too, or the app could get a new access token.
        AuthCode::query()->tap($owned)->update(['revoked' => true]);
        RefreshToken::query()->whereIn('access_token_id', $tokenIds)->update(['revoked' => true]);
        Token::query()->whereIn('id', $tokenIds)->update(['revoked' => true]);
    }
}
