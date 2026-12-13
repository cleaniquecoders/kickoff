<?php

use App\Actions\Builder\Menu\NavRail;
use App\Models\User;
use Database\Seeders\AccessControlSeeder;
use Illuminate\Http\Request;

use function Pest\Laravel\actingAs;

beforeEach(function () {
    $this->seed(AccessControlSeeder::class);
    $this->admin = User::factory()->create();
    $this->admin->assignRole('superadmin');
});

it('gives the rail to a user who can see no section', function () {
    actingAs(User::factory()->create())->get(route('dashboard'))
        ->assertOk()
        ->assertSeeHtml('x-data="navShell"')
        ->assertDontSeeHtml('data-nav-area="administration"')
        ->assertSeeHtml('id="nav-palette-pages"');
});

it('gives the rail to an admin with a single section', function () {
    actingAs($this->admin)->get(route('dashboard'))
        ->assertOk()
        ->assertSeeHtml('data-nav-area="administration"');
});

it('makes global pages labelled rail areas before the sections, with no panel', function () {
    config(['menu.globals' => ['sidebar', 'sidebar-footer']]);
    actingAs($this->admin);

    $nav = NavRail::resolve();
    $landings = array_column($nav['areas'], 'landing');

    expect($landings)->toContain(route('documentation'))
        ->not->toContain(route('dashboard'))
        ->not->toContain(route('notifications.index'))
        ->and(end($landings))->toBe(route('admin.index'))
        ->and(collect($nav['areas'])->firstWhere('landing', route('documentation')))
        ->hasPanel->toBeFalse()
        ->label->toBe(__('Documentation'));
});

it('keeps notifications as the only foot icon', function () {
    actingAs($this->admin);

    expect(array_column(NavRail::resolve()['globals'], 'url'))->toBe([route('notifications.index')]);
});

it('marks a global page area current on its own page', function () {
    config(['menu.globals' => ['sidebar', 'sidebar-footer']]);
    actingAs($this->admin);
    app()->instance('request', Request::create(route('documentation')));

    $nav = NavRail::resolve();

    expect($nav['current']['landing'])->toBe(route('documentation'))
        ->and(collect($nav['areas'])->where('current', true))->toHaveCount(1);
});

it('marks the area that owns the current page', function () {
    actingAs($this->admin);
    app()->instance('request', Request::create(route('admin.index')));

    expect(NavRail::resolve()['current']['key'])->toBe('administration');
});

it('keeps the dashboard out of the rail but in the palette', function () {
    actingAs($this->admin);

    $nav = NavRail::resolve();

    expect(array_column($nav['globals'], 'url'))->not->toContain(route('dashboard'))
        ->and(array_column($nav['areas'], 'landing'))->not->toContain(route('dashboard'))
        ->and(array_column($nav['pages'], 'url'))->toContain(route('dashboard'));
});

it('lists no page in the palette twice', function () {
    actingAs($this->admin);

    $urls = array_column(NavRail::resolve()['pages'], 'url');

    expect($urls)->toBe(array_values(array_unique($urls)));
});
