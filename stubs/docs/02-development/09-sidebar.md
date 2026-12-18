# Sidebar System

This document explains the sidebar system implementation, including menu builders, authorization, and how to create and manage sidebar menus.

## Overview

The sidebar system provides a flexible, modular approach to building navigation menus with proper authorization checks. It uses a builder pattern to create menu items with consistent structure and authorization.

## Architecture

### Layout

The active sidebar layout is located at:

```
resources/views/components/layouts/app/sidebar.blade.php
```

This layout is wrapped by `resources/views/components/layouts/app.blade.php` which simply renders:

```blade
<x-layouts.app.sidebar :title="$title ?? null">
    <flux:main>
        {{ $slot }}
    </flux:main>
</x-layouts.app.sidebar>
```

The sidebar layout includes:
- Flux sidebar component with sticky/stashable configuration
- The rail + panel (`<x-nav.rail>`, built by `NavRail::resolve()`) for every signed-in user
- Desktop and mobile user menu dropdowns
- Toast notification system
- Session message to toast conversion
- `@auth` / `@else` guard for unauthenticated users

### Sidebar composition — `config/menu.php`

`config/menu.php` is the **single source of truth** for how the sidebar is
composed. Every value is a menu-builder key (resolved by `app/Actions/Builder/Menu.php`):

```php
return [
    'globals'  => ['sidebar'],         // each page a labelled rail area at the top
    'sections' => ['administration'],  // rail areas below, with a panel
    'footer'   => ['sidebar-footer'],  // the rail's Help menu
];
```

The layout renders `<x-nav.rail :nav="NavRail::resolve()" />` and never lists builders itself.

The breadcrumb builder (`app/Actions/Builder/Breadcrumb.php`) reads this **same**
list, so navigation and breadcrumbs can never drift.

### Sections

`App\Actions\Builder\Menu\SectionResolver` builds the sections. For each key in
`config('menu.sections')` it:

- drops the section if the user can't see it (unauthorized or empty);
- takes its **label / icon / landing** from the builder heading
  (`getHeadingLabel` / `getHeadingIcon` / `getHeadingUrl`) — no duplicated
  metadata — falling back to the first item's URL for the landing;
- marks the **active** section by longest URL-prefix match, so a sub-page like
  `/admin/roles/42/edit` keeps Administration selected even though no menu item
  matches that exact URL.

### Menu builder classes

Located in `app/Actions/Builder/Menu/`:

| Class | Builder key | Role | Heading |
|-------|-------------|------|---------|
| `Base.php` | — | Abstract base class | — |
| `Sidebar.php` | `sidebar` | Global (pinned top) | *(none)* — Dashboard, Notifications |
| `Administration.php` | `administration` | Section | Administration → `admin.index` |
| `SidebarFooter.php` | `sidebar-footer` | Footer (pinned bottom) | Resources |
| `SectionResolver.php` | — | Resolves sections for the rail and breadcrumbs | — |
| `NavRail.php` | — | Resolves the rail: areas, foot icons, Help, Cmd-K pages | — |

### Rail + panel

Every signed-in user gets the rail + panel (`resources/views/components/nav/rail.blade.php`),
whatever sections they can see. `NavRail::resolve()` builds it:

| Part | Comes from |
|---|---|
| Rail areas, top | Leaf pages of `globals`, labelled, no panel, `current` on their own URL. Dashboard is left out (the logo links to it), and so is Notifications |
| Rail areas, below | `sections`, using `setRailLabel()` for the short label under the icon; a panel when the section holds more than one page |
| Logo | Links to the dashboard |
| Rail foot | Search, Notifications, `footer` items in a Help menu, the account menu |
| Panel | The current section. Docked from 1280px, an overlay from 1024px, pinned with `[` |
| Below 1024px | The same areas in Flux's stashable drawer |

Cmd/Ctrl-K opens a palette of every page the user may open, built from the same builders.

**Hidden is never a gate.** A row a user cannot see is presentation only: every route keeps
its own `can:` middleware or policy, and `setVisible()` must mirror that gate, not replace it.

Keep menus at three levels at most: rail, disclosure, row. Put a page in `globals` when every
user needs it one click away; group pages into a section when they belong to one area.

### Menu router

`app/Actions/Builder/Menu.php` maps builder keys to classes. An unknown key throws
`InvalidArgumentException`, so a typo in `config/menu.php` fails loudly:

```php
public const BUILDERS = [
    'sidebar' => Sidebar::class,
    'administration' => Administration::class,
    'sidebar-footer' => SidebarFooter::class,
];
```

## Base Menu Builder

The `Base` class provides core functionality for all menu builders:

```php
abstract class Base implements AuthorizedMenuBuilder, Builder, HeadingMenuBuilder, Menu
{
    use ProcessesMenuItems;

    protected Collection $menus;
    protected ?string $headingLabel = null;
    protected ?string $headingIcon = null;
    protected $authorization = null;

    public function setHeadingLabel(string $label): self;
    public function setHeadingIcon(string $icon): self;
    public function setAuthorization(callable|string|bool $authorization): self;
    public function isAuthorized(): bool;
    public function getAuthorizationForBlade(): ?string;
    public function menus(): Collection;

    abstract public function build(): self;
    abstract protected function getMenuConfiguration(): array;
}
```

## Menu Item Structure

Individual menu items are created using the `MenuItem` class:

```php
(new MenuItem)
    ->setLabel(__('Users'))
    ->setUrl(route('security.users.index'))
    ->setVisible(fn () => Gate::allows('manage.users'))
    ->setTooltip(__('Manage users'))
    ->setDescription(__('View and manage user accounts'))
    ->setIcon('user')
    ->setTarget('_blank')    // Optional: open in new tab
    ->setType('form')        // Optional: render as form submission
```

### MenuItem Properties

- `label` — Display text
- `url` — Route or URL
- `visible` — Closure or boolean for visibility
- `tooltip` — Tooltip text on hover
- `description` — Longer description for accessibility
- `icon` — Icon name (Lucide icons via Flux)
- `target` — Link target (`_blank` for new window)
- `type` — `'link'` (default) or `'form'` (for logout, etc.)

## Authorization System

Authorization works at two levels:

### Section-Level Authorization

Set via `setAuthorization()` in the builder's `build()` method:

```php
// Gate string
$this->setAuthorization('access.user-management');

// Closure
$this->setAuthorization(fn () => Auth::check());

// Boolean
$this->setAuthorization(true);
```

### Item-Level Authorization

Set via `setVisible()` on individual `MenuItem` instances:

```php
->setVisible(fn () => Gate::allows('manage.users'))
```

`NavRail` checks both levels — the section must be authorized, then individual items are filtered by visibility.

## Menu Helper Function

The `menu()` helper function is defined in `support/menu.php`:

```php
function menu(string $builder): Builder|Menu
{
    return Action::make()->build($builder);
}
```

Usage:

```php
$menu = menu('user-management');
$menu->menus();              // Collection of menu items
$menu->getHeadingLabel();    // "User Management"
$menu->getHeadingIcon();     // "users"
$menu->isAuthorized();       // bool
```

## Customizing Menus

### Adding Items to an Existing Menu

Add a new factory method and reference it in `getMenuConfiguration()`:

```php
class UserManagement extends Base
{
    protected function getMenuConfiguration(): array
    {
        return [
            fn () => $this->createUsersMenuItem(),
            fn () => $this->createRolesMenuItem(),
            fn () => $this->createNewFeatureMenuItem(), // Add here
        ];
    }

    private function createNewFeatureMenuItem(): MenuItem
    {
        return (new MenuItem)
            ->setLabel(__('Permissions'))
            ->setUrl(route('admin.permissions.index'))
            ->setVisible(fn () => Gate::allows('manage.permissions'))
            ->setTooltip(__('Manage permissions'))
            ->setIcon('key');
    }
}
```

### Creating a New Menu Section

1. Create a new class extending `Base`:

```php
namespace App\Actions\Builder\Menu;

use App\Actions\Builder\MenuItem;
use Illuminate\Support\Facades\Gate;

class Reports extends Base
{
    public function build(): self
    {
        $this->setHeadingLabel(__('Reports'))
            ->setHeadingIcon('chart-bar')
            ->setAuthorization('access.reports');

        $menuItems = $this->createAndProcessMenuItems($this->getMenuConfiguration());
        $this->setMenus($menuItems);

        return $this;
    }

    protected function getMenuConfiguration(): array
    {
        return [
            fn () => (new MenuItem)
                ->setLabel(__('Analytics'))
                ->setUrl(route('reports.analytics'))
                ->setVisible(fn () => Gate::allows('view.analytics'))
                ->setIcon('trending-up'),
        ];
    }
}
```

2. Register in `app/Actions/Builder/Menu.php`:

```php
'reports' => Reports::class,
```

3. Add the key to `config/menu.php` — as a `sections` entry (a rail area with a
   panel) or a `globals`/`footer` entry. Set `setHeadingUrl()` on the builder so the
   rail area and breadcrumb use the right landing page:

```php
'sections' => ['administration', 'reports'],
```

That's the only wiring step — the sidebar and breadcrumbs both read `config/menu.php`.

### Always Set a Heading Icon

Menu builders **must** call `setHeadingIcon()` — the heading icon becomes the section's rail
icon. Without it, the rail falls back to a generic `circle` icon.

## Best Practices

1. **Authorization** — Always use gates for menu authorization at both section and item levels
2. **Menu Organization** — Group related items in logical sections with clear headings
3. **Icons** — Use Lucide icon names consistently (via Flux/Blade Lucide Icons)
4. **Internationalization** — Always wrap labels with `__()`
5. **Performance** — Minimize database queries in menu builders; cache when appropriate

## Troubleshooting

### Menu Not Showing

1. Check section authorization gate exists and user has permission
2. Verify individual item `setVisible()` conditions
3. Ensure routes referenced in `setUrl()` exist
4. Check the builder key is registered in `Menu.php`

### Adding Menu to Sidebar

Register the builder in `app/Actions/Builder/Menu.php`, then add its key to
`config/menu.php` (`sections`, `globals`, or `footer`). Do **not** hand-edit the
sidebar layout — it renders whatever `config/menu.php` lists.

### Section Not Selectable / Wrong Section Highlighted

1. Confirm the key is in `config('menu.sections')` and the builder is authorized.
2. The rail area's landing comes from the builder's `setHeadingUrl()`, falling
   back to its first item — a section whose items are all sub-groups (url `#`)
   needs a heading URL or a first real leaf, or it will land on `#`.
3. Active detection is longest URL-prefix — ensure the section's item URLs share
   a distinct path segment from other sections.
