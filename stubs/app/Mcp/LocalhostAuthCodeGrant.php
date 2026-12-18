<?php

declare(strict_types=1);

namespace App\Mcp;

use League\OAuth2\Server\Entities\ClientEntityInterface;
use League\OAuth2\Server\Grant\AuthCodeGrant;
use League\OAuth2\Server\RedirectUriValidators\RedirectUriValidator;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Apps on the user's own machine (Claude Code, Gemini CLI) open a new port for each sign-in.
 * League ignores the port for 127.0.0.1 and [::1] but not for `localhost`, which they use.
 */
class LocalhostAuthCodeGrant extends AuthCodeGrant
{
    protected function validateRedirectUri(string $redirectUri, ClientEntityInterface $client, ServerRequestInterface $request): void
    {
        $asIp = fn (string $uri): string => (string) preg_replace('#^http://localhost(?=[:/]|$)#D', 'http://127.0.0.1', $uri);

        if ($asIp($redirectUri) !== $redirectUri
            && (new RedirectUriValidator(array_map($asIp, (array) $client->getRedirectUri())))->validateRedirectUri($asIp($redirectUri))) {
            return;
        }

        parent::validateRedirectUri($redirectUri, $client, $request);
    }
}
