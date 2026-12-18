<?php

// Only what this app changes; laravel/mcp merges its own defaults for the rest.
return [

    // Which addresses an AI app may register to return to after sign-in. Any https address, because
    // ChatGPT's changes per connection and other apps do not publish theirs; plain http only back to
    // the user's own machine (Claude Code, Gemini CLI). The person still approves each app on the
    // consent page, which shows the address. Never use '*': it also allows plain http anywhere.
    'redirect_domains' => [
        'https://',
        'http://localhost',
    ],

    // Desktop apps with their own URL scheme, e.g. 'cursor', 'vscode'.
    'custom_schemes' => [],

    // The OAuth issuer. Null means this app's own URL, so APP_URL and TRUSTED_PROXIES must be right.
    'authorization_server' => null,

];
