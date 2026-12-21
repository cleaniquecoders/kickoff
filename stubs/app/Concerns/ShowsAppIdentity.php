<?php

declare(strict_types=1);

namespace App\Concerns;

use Laravel\Mcp\Schema\Icon;
use Laravel\Mcp\Schema\Implementation;
use Laravel\Mcp\Server\ServerContext;

/**
 * For this app's own MCP server: sends its title, description, website and logo to the AI app.
 * The kit does this for its own TaskServer only; laravel/mcp alone sends just a name and version.
 */
trait ShowsAppIdentity
{
    public function createContext(): ServerContext
    {
        $context = parent::createContext();

        $context->implementation = new Implementation(
            name: $context->implementation->name,
            version: $context->implementation->version,
            title: config('mcp-kit.server.title') ?: config('app.name'),
            description: config('mcp-kit.server.description') ?: null,
            icons: $context->implementation->icons ?: $this->appIcons(),
            websiteUrl: config('mcp-kit.server.website_url') ?: config('app.url'),
        );

        return $context;
    }

    /** @return list<Icon> the logo files that exist in public/ */
    private function appIcons(): array
    {
        $icons = config('mcp-kit.server.icons') ?? [
            ['src' => 'app-icon-512.png', 'mimeType' => 'image/png', 'sizes' => ['512x512']],
            ['src' => 'apple-touch-icon.png', 'mimeType' => 'image/png', 'sizes' => ['180x180']],
            ['src' => 'favicon.svg', 'mimeType' => 'image/svg+xml', 'sizes' => ['any']],
        ];

        return array_values(array_map(
            fn (array $icon): Icon => Icon::from($icon['src'], $icon['mimeType'] ?? null, $icon['sizes'] ?? []),
            array_filter($icons, fn (array $icon): bool => str_contains($icon['src'], '://') || is_file(public_path($icon['src']))),
        ));
    }
}
