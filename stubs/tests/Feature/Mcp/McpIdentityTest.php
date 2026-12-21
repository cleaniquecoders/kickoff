<?php

declare(strict_types=1);

use App\Concerns\ShowsAppIdentity;
use App\Livewire\Settings\McpTokens;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Transport\FakeTransporter;
use Livewire\Livewire;

class OwnServer extends Server
{
    use ShowsAppIdentity;
}

it('sends the title, description, website and logo of the app from its own server', function () {
    config(['app.name' => 'Kedai', 'app.url' => 'https://kedai.test', 'mcp-kit.server.description' => 'Sales and stock.']);

    $info = (new OwnServer(new FakeTransporter))->createContext()->implementation->toArray();

    expect($info)->toMatchArray(['title' => 'Kedai', 'description' => 'Sales and stock.', 'websiteUrl' => 'https://kedai.test'])
        ->and($info['icons'][0]['src'])->toBe(asset('app-icon-512.png'));
});

it('offers the name, address, description and logo to someone who connects an AI app', function () {
    Gate::define('mcp-kit.view-tasks', fn () => true);
    config(['app.name' => 'Kedai Kita', 'mcp-kit.server.description' => 'Sales and stock.', 'mcp-kit.web.oauth.enabled' => true]);

    $this->actingAs(User::factory()->create());

    Livewire::test(McpTokens::class)
        ->assertSee('modal=add-custom-connector&connectorName=Kedai%20Kita&connectorUrl='.rawurlencode(route('mcp-kit.tasks')))
        ->assertSee('Sales and stock.')
        ->assertSee(asset('app-icon-512.png'));
});
