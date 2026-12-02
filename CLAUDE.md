# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Project Overview

**Kickoff** is a Symfony Console application distributed as a global Composer package that bootstraps new Laravel projects with opinionated conventions, packages, and project structure.

- **Package Type**: CLI tool (Composer global package)
- **Purpose**: Automate setup of fresh Laravel projects with pre-configured packages, stubs, and workflows
- **Entry Point**: `bin/kickoff` executable
- **Main Command**: `StartCommand` in `src/StartCommand.php`

## Common Commands

### Testing

```bash
# Run the suite (Xdebug pinned off)
composer test

# Fast loop — Pest 5 Test Impact Analysis, only tests impacted by your changes.
# Needs a coverage driver installed (pcov); see stubs/build/php-ini/README.md.
composer test-tia

# Run tests with coverage
vendor/bin/pest --coverage
```

### Code Quality

```bash
# Format code with Laravel Pint
composer lint

# Run static analysis with PHPStan
composer analyse

# Both lint and analyze
composer lint
```

### Development Workflow

```bash
# Test kickoff against a fresh Laravel project
bin/sandbox run

# Clean up sandbox after testing
bin/sandbox reset

# Inspect the generated sandbox project
cd test-output/sandbox
```

## Architecture & Key Concepts

### Package Structure vs. Stubs Structure

**CRITICAL DISTINCTION**: This package has two separate codebases:

1. **The Package Itself** (`src/`, `support/`, `bin/kickoff`):
   - Symfony Console application that does the bootstrapping
   - Helper functions for CLI operations (step, runCommand, copyRecursively)
   - Tests use **Pest** syntax

2. **The Stubs** (`stubs/` directory):
   - Complete Laravel project template that gets copied to target projects
   - Contains its own helpers, routes, models, configs, etc.
   - Generated projects use **Pest** for testing

### How Kickoff Works

When users run `kickoff start <owner> <project-name>`, the command:

1. Validates target is a Laravel project (checks for `artisan` file)
2. Copies entire `stubs/` directory to the target project
3. Modifies target project's `composer.json` (adds scripts, autoload rules)
4. Replaces placeholders (`${PROJECT_NAME}`, `${OWNER}`) in files
5. Installs 15+ Laravel packages (Spatie, Livewire Flux, Telescope, etc.)
6. Publishes vendor configs and migrations
7. Installs NPM dependencies (tippy.js)
8. Runs project setup (migrations, asset build)

### Placeholder System

Two placeholders are used throughout stubs and are replaced during setup:

- `${PROJECT_NAME}`: Replaced with the project name argument
- `${OWNER}`: Replaced with the owner argument

These appear in `stubs/README.md`, `stubs/.env.example`, `stubs/bin/*`, `stubs/.config/*` and
the deployment docs.

**Implementation**: `placeholderFiles()` scans `stubs/` for any file carrying a placeholder
(skipping `.claude/`, whose skills document them, and `.env.example`, which
`setupEnvironmentFile()` snake-cases first) and `updatePlaceholder()` rewrites each. Never go back
to a hand-written path list — one missed `.config/supervisord.ini` and shipped a literal
`${PROJECT_NAME}` Horizon path.

### Helper Functions (`support/helpers.php`)

These are CLI utilities for the kickoff package itself:

- `step()`: Wraps operations with loading indicators (⏳ → ✅/❌)
- `runCommand()`: Executes shell commands with optional output suppression
- `installPackages()`: Installs Composer dependencies
- `copyRecursively()`: Copies directory trees with optional verbose logging
- `ensureDir()`: Creates directory if not exists
- `putFile()`: Writes content to file

**Do NOT confuse with** `stubs/support/helpers.php` which contains Laravel application helpers for generated projects.

### Testing Strategy

Tests are located in `tests/` and use **Pest** syntax:

- `tests/StartCommandTest.php`: Tests command configuration and execution
- Uses mocking to test file-system heavy operations
- Focus on command configuration validation and method accessibility

**Important**: Both the package and generated projects use Pest syntax. `composer test`
runs the full suite with `XDEBUG_MODE` pinned off; `composer test-tia` is the opt-in fast
loop using Test Impact Analysis, which refuses to run PHPUnit-class-style tests — so never
add new tests as PHPUnit classes either way. CI always runs the full suite.

> **Gotcha:** TIA is **not** the zero-config default, and shipping it as one was a
> mistake corrected in this release. TIA has to *record* per-test coverage before it can
> skip anything, so it needs a coverage driver. Under Xdebug a cold record of a mid-sized
> suite runs to ~90 minutes and Composer's default 300-second process timeout kills it
> part way through, leaving `worker-edges-*.json` and no `graph.json` — an unusable graph,
> so the next run re-records from scratch and dies the same way, forever. Under pcov the
> same record is ~72s and a replay ~5s. Hence: `test` is plain, `test-tia` carries
> `disableProcessTimeout` + `PHP_INI_SCAN_DIR=build/php-ini`, and every test script pins
> `XDEBUG_MODE`. Use `@putenv` in an array script, never an inline `VAR=x` prefix, and
> never `php -d` — ParaTest spawns its workers without the parent's `-d` flags, so only an
> environment variable reaches them.

## Development Conventions

### Code Style

- **PHP Version**: 8.5+
- **Formatting**: Laravel Pint (`composer lint`)
- **Static Analysis**: PHPStan (`composer analyse`)
- **Testing**: Pest 5 (Pest syntax; TIA mode requires it)

### File Organization

- `src/`: Command classes (currently only `StartCommand`)
- `support/`: Helper functions auto-loaded via Composer
- `stubs/`: Complete project template structure copied to target projects
- `tests/`: PHPUnit tests for command functionality
- `bin/`: Executable entry points (`kickoff`, `sandbox`)

### Sandbox Testing Workflow

The `bin/sandbox` script provides automated testing:

```bash
# Create fresh Laravel app and apply kickoff
bin/sandbox run

# Inspect the generated project
cd test-output/sandbox

# Clean up when done
bin/sandbox reset
```

**Benefits**:

- Automated testing workflow (30 seconds vs 10 minutes manually)
- Git-safe (test-output/ is ignored)
- Repeatable testing cycles
- Isolated test environment

**Requirements**: Laravel installer must be globally installed (`composer global require laravel/installer`)

## Stubs Architecture

The `stubs/` directory contains a **complete Laravel project structure** that gets copied to target projects.

### Key Stub Components

**Configuration Files**:

- `stubs/rector.php`: PHP 8.5, Laravel 13 level set
- `stubs/pint.json`: Relaxed PHPDoc rules
- `stubs/phpunit.xml`: Test environment settings
- `stubs/tailwind.config.js`: TailwindCSS v4 configuration
- `stubs/docker-compose.yml`: MySQL, Redis, Mailpit, Meilisearch, MinIO services

**Project Scripts** (`stubs/bin/`):

- `install`: Creates database, updates .env, runs migrations
- `deploy`: Git-based deployment script
- `backup-app`, `backup-media`: Backup utilities
- `build-fe-assets`, `reinstall-npm`, `update-dependencies`: Build tools

**Custom Stubs** (`stubs/stubs/`):

- `model.stub`: Extends `App\Models\Base` (not Eloquent Model)
- `migration.create.stub`: Dual-key pattern (auto-increment `id` + `uuid` column)
- `pest.stub`: Pest syntax for tests
- `policy.stub`: Standard policy methods
- `enum.stub`: Enum with `InteractsWithEnum` trait and `Enum` contract
- `helper.stub`: Helper function template

**Helper Functions** (`stubs/support/`):

- Organized by domain: `user.php`, `flash.php`, `media.php`, `menu.php`, `toast.php`, etc.
- 16 domain-specific files auto-loaded via `support/helpers.php`

**AI Coding Instructions**:

- `stubs/CLAUDE.md`: Primary conventions guide for generated projects — models, enums, Livewire patterns, gotchas, DO/DON'T rules. This is the most critical file for AI-assisted development in generated projects.
- `stubs/.claude/settings.local.json`: Claude Code local settings for generated projects
- `stubs/.claude/agents/`, `skills/`, `commands/`: bundled Claude Toolkit dev roster (see below)
- `stubs/.github/copilot-instructions.md`: GitHub Copilot guide (models, Livewire, routes, testing)

**Claude Toolkit Assets** (bundled from [`nasrulhazim/claude`](https://github.com/nasrulhazim/claude), the source of truth):

- `stubs/.claude/`: ships into **every generated project** — 12 agents (api-engineer, code-reviewer, database-engineer, devops-engineer, laravel-developer, performance-engineer, qa-engineer, security-analyst, software-architect, tech-writer, ui-designer, upgrade-specialist), 18 skills (project-laravel, livewire-flux, kickoff-pest-testing, code-quality, php-best-practices, design-patterns, project-api, project-ddd, git-workflow, gh-workflow, ci-cd-pipeline, kickoff-patch, log-monitor, project-conventions, project-docs, project-roadmap, project-faq, deploy-app), and 3 commands (upgrade-laravel, upgrade-livewire, docs). Copied verbatim by `copyRecursively`, so they land in each scaffolded app automatically.
- `.claude/` (this package): dev roster for maintaining Kickoff itself — 5 agents (code-reviewer, qa-engineer, package-maintainer, devops-engineer, tech-writer), 8 skills (package-dev, code-quality, php-best-practices, kickoff-pest-testing, git-workflow, gh-workflow, project-conventions, project-docs), plus the local `sandbox-testing` skill.
- **These are snapshots.** To refresh from the toolkit source of truth: `bin/sync-claude-assets` (defaults to `~/Packages/claude`; override with `bin/sync-claude-assets /path/to/claude`). The two curated lists live at the top of that script — edit there to change what ships.
- A few bundled agents reference skills not in the bundled set (e.g. `web-design-guidelines`, `soc-analyst`, `repo-research`); those are optional "load first" hints that degrade gracefully when the skill is absent.
- **Laravel Boost owns some skill names, and a collision is silent.** `boost:install --skills` runs during scaffolding *after* the stub copy and writes `.claude/skills/` with its own package-named skills: `pest-testing`, `laravel-best-practices`, `livewire-development`, `fluxui-development`, `tailwindcss-development`, `configuring-horizon`. Same directory, same naming scheme — so a bundled toolkit skill sharing a name is overwritten in every generated project with nothing to say so. This already happened: Boost's `pest-testing` replaced the Kickoff one in a live product and the loss was only found by diffing the two. The toolkit skill is therefore named **`kickoff-pest-testing`**, and `bin/sync-claude-assets` now fails loudly if `STUBS_SKILLS` ever names something on Boost's list. Never resolve a collision by relying on copy order.

**GitHub Resources** (`stubs/.github/`):

- `workflows/`: CI pipelines (run-tests, lint, rector, update-changelog)
- `instructions/`: 7 coding instruction files (performance, backend, frontend, code-review, database, security, testing)
- `prompts/`: 8 Claude prompts (uat, setup-component, gen-docs, debug-issue, refactor-code, write-tests, code-review)
- `chatmodes/`: Claude chat modes (architect, reviewer, debugger)
- `ISSUE_TEMPLATE/`: Bug report and feature request templates
- `pull_request_template.md`: PR template

**Documentation** (`stubs/docs/`):

- `01-getting-started/`: Installation, setup, Docker
- `02-development/`: 13 development guides (database, Livewire, API, commands, datatable, access control, upload, secure files, sidebar, toast notifications)
- `03-architecture/`: Code quality guide
- `04-deployment/`: Deployment guide

## Modifying Kickoff Behavior

### Adding New Packages to Install

Edit `StartCommand::installPackages()`:

```php
$require = [
    'spatie/laravel-permission',
    // Add new packages here for composer require
];

$requireDev = [
    'barryvdh/laravel-debugbar',
    // Add dev packages here for composer require --dev
];
```

### Adding New Stubs

1. Create file in `stubs/` directory
2. Use placeholders: `${PROJECT_NAME}`, `${OWNER}` where needed
3. No code changes required - `copyRecursively()` handles it automatically

### Modifying Composer Scripts Injected into Projects

Edit `StartCommand::setupComposer()` method:

```php
$composer['scripts'] = [
    'dev' => [...],
    'new-script' => 'command here',
];
```

### Adding New Setup Steps

Add method and call it in `execute()`:

```php
private function myNewStep(OutputInterface $output, bool $verbose)
{
    step('Doing something new', function () use ($verbose) {
        // Your setup logic
        runCommand('some-command', $verbose);
    }, $output, $verbose);
}
```

## Failure Behavior & Debugging

### Error Handling

- `step()` wraps each phase with loading indicators. **Critical steps** (default) re-throw exceptions and halt execution. Non-critical steps log the error and continue.
- `runCommand()` checks exit codes — any non-zero exit throws `RuntimeException` with the failed command and output.
- `validateProject()` returns `false` if target is not a valid Laravel project (no `artisan` file), causing `Command::FAILURE`.

### Debugging Failed Runs

Use verbose flags to see full output from each step:

```bash
# Show command output
kickoff start owner project-name -v

# Show detailed debug info
kickoff start owner project-name -vvv
```

Common failure points:
- **Package installation**: Composer version conflicts — check output with `-v`
- **Laravel creation**: Missing `laravel` installer — `composer global require laravel/installer`
- **NPM install**: Node version mismatch or network issues
- **Vendor publish**: Package not installed or provider class changed

### Recovery

If a run fails midway, the project directory still exists with partial setup. You can:
1. Fix the issue (e.g., install missing dependency)
2. Re-run `kickoff start` — it will skip Laravel creation if `artisan` exists
3. Or delete the directory and start fresh

## Important Gotchas

1. **Testing Framework**: The package uses Pest (not PHPUnit syntax) — CI must use `vendor/bin/pest`, not `vendor/bin/phpunit`
2. **Path Handling**: Use absolute paths; `getcwd()` is default when path argument is omitted
3. **Database Naming**: Project names are converted to snake_case for DB_DATABASE
4. **Placeholder Format**: Must be exact: `${PROJECT_NAME}` and `${OWNER}`
5. **Composer Lock**: Gets deleted/regenerated during package installation
6. **Verbose Mode**: Use `-v`, `-vv`, or `-vvv` for debugging setup issues
7. **Validation**: Always validates target is a Laravel project (checks for `artisan` file)
8. **Laravel Boost**: `boost:install` is interactive and cannot be fully automated non-interactively. The step is marked non-critical — if it fails, setup continues. Users should run `php artisan boost:install` manually after project setup for full configuration.
9. **Unstable packages**: Always check if a package has a stable release before adding it to `$requireDev`. Use explicit version constraints (e.g., `package:dev-main`) for packages without stable releases.
10. **Always test with sandbox**: Before pushing changes that affect `StartCommand`, run `bin/sandbox run` locally to verify the full setup flow works end-to-end.
11. **Bootstrap artisan calls must not depend on Redis being up**: The stub `.env` ships with `CACHE_STORE=redis` and `SESSION_DRIVER=redis` (and `REDIS_PASSWORD=null` — see gotcha #15). During `runTasks()`, bootstrap commands run *before* the developer has had a chance to start Docker/Redis — any artisan command that boots **Spatie Laravel Data**'s structure cache (e.g. `operations:install`, which uses `OptionsData::from(...)` internally) will resolve `CACHE_STORE=redis` and crash (`RedisException` — connection refused if Redis isn't running, or `ERR AUTH ... called without any password configured` if the configured password doesn't match the server). `runTasks()` wraps these calls in `withSafeBootstrapEnv()` which `putenv()`s `CACHE_STORE=array`, `CACHE_DRIVER=array`, `SESSION_DRIVER=array` for the duration. **Always wrap new bootstrap artisan calls in `withSafeBootstrapEnv()`** when they might boot the application container.
12. **Stub `config/fortify.php` must keep `Features::passkeys()` enabled**: The Laravel Livewire starter kit (`laravel new --livewire`) ships passkey (WebAuthn) views — `login.blade.php` renders `<x-passkey-verify />`, plus `passkey-registration`, `confirm-password`, and the security settings page — along with the `passkeys` table migration and a `passkeys` rate limiter in `FortifyServiceProvider`. Fortify only registers the `passkey.*` routes (`passkey.login-options`, `passkey.login`, `passkey.store`, …) when `Features::passkeys()` is present in `config/fortify.php`. The kickoff stub **overwrites** the starter kit's `config/fortify.php`, so if that feature flag is dropped, `/login` throws `RouteNotFoundException: Route [passkey.login-options] not defined` while everything else looks fine. **Keep `Features::passkeys()` in the stub features array** (or remove the passkey views) — the two must stay in sync.
13. **The `audits` table needs a `uuid` column**: `App\Models\Audit` uses `InteractsWithUuid`, and the security audit-trail route/controller/view resolve audits by uuid (`route('security.audit-trail.show', $audit->uuid)`, `Audit::whereUuid(...)`). But owen-it/laravel-auditing publishes `create_audits_table` **without** a uuid column, and `InteractsWithUuid` guards its `creating` hook with `Schema::hasColumn(...)` — so it *silently skips* setting the uuid when the column is missing. Result: `$audit->uuid` is always null and the index view throws `UrlGenerationException: Missing parameter: uuid`. The stub migration `9999_12_31_000002_add_uuid_to_audits_table.php` adds the column; its `9999_*` prefix guarantees it runs *after* the published audits migration. `migrate:fresh` runs all migrations before seeding, so audits created during seeding get a uuid automatically.
14. **Never `Route::redirect()` Telescope/Horizon dashboards to their own path**: Telescope registers its dashboard as `->name('telescope')` (only when `TELESCOPE_ENABLED=true`) and Horizon as `->name('horizon.index')` (always). A stub line like `Route::redirect('/telescope', config('telescope.path', 'telescope'))->name('telescope')` is both a duplicate of the vendor route name **and** a self-redirect (source path === target path === `telescope`) → `ERR_TOO_MANY_REDIRECTS`, guaranteed when Telescope is disabled and its real route never registers. **Link the Audit & Monitoring menu directly to the vendor route names** (`route('telescope')`, `route('horizon.index')`) and guard the eager `setUrl(...)` call with `Route::has(...)` so menu construction doesn't throw when Telescope is off. The `access.telescope` gate also checks `config('telescope.enabled')` so the menu item hides when disabled.
15. **`REDIS_PASSWORD` ships as `null` in the stub `.env`**: The stub defaults `CACHE_STORE=redis` / `SESSION_DRIVER=redis` (Laravel 11+ reads `CACHE_STORE`; a `CACHE_DRIVER` line is silently ignored and the app falls back to the `database` store), so the very first request after `composer dev` opens a Redis connection. If `REDIS_PASSWORD` is a non-empty placeholder (e.g. `CHANGE_ME_BEFORE_DEPLOY`) but the developer's local Redis has no auth, PhpRedis sends `AUTH` and Redis replies `ERR AUTH <password> called without any password configured` → 500 on `GET /`. So the stub `.env.example` ships `REDIS_PASSWORD=null` (no auth) — passwordless local Redis works out of the box, and `docker-compose.yml` applies whatever value is set via `redis-server --requirepass "${REDIS_PASSWORD:-}"`. **Set a real password before deploying to production**; do not re-introduce a placeholder value as the stub default.
16. **Custom Spatie `Role`/`Permission` models must pin `guard_name` to `web`**: Browser routes authenticate via `auth:sanctum`. When that guard passes (via session fallback), Laravel's `Authenticate` middleware calls `Auth::shouldUse('sanctum')`, making `sanctum` the request's default guard for everything after auth. Laravel Sanctum registers its guard with `provider => null`, so a *guardless fresh* Spatie model instance — e.g. the one Eloquent builds for `Role::withCount('users')` — resolves its `guard_name` from the (now `sanctum`) default guard, and `getModelForGuard('sanctum')` returns null → `morphedByMany(null, …)` throws `Class name must be a valid object or a string` (500 on `/admin/roles`). Fix: pin the guard in the model constructor (`$attributes['guard_name'] ??= 'web';` before `parent::__construct()`) in **both** `App\Models\Role` and `App\Models\Permission`. Hydrated rows still get their real guard from the DB. **Do NOT instead give the sanctum guard a `users` provider** — that makes the User match the `sanctum` guard too, so once the default flips, `$user->can(...)` checks permissions under `sanctum` (where the user has none) and every gated page 403s.
17. **Never put Blade `@if` directives inside a Flux component's opening tag.** Flux re-parses the component's attribute string, so a conditional attribute like `<flux:navlist.item ... @if ($external) target="_blank" @else wire:navigate @endif>` gets mangled and leaks literal text into the HTML (e.g. `@if" external="external" target="_blank"`). To render a component differently by condition, wrap the **whole component tag** in `@if/@else` (duplicate the tag) instead of branching attributes inside it. (Conditional *values* are fine via binding, e.g. `:current="$x"`; it's bare conditional *attributes/directives* inside the tag that break.) The sidebar menu uses this pattern for `_blank` items — links with `target="_blank"` drop `wire:navigate` (you can't SPA-navigate into a new tab) and append an `arrow-top-right-on-square` icon after the label; render them as a separate `@if` branch.
18. **Admin sidebar settings items must deep-link to `admin.settings.show` with a `{section}` param, never `admin.settings.index`.** The stub exposes exactly three settings sections — `general`, `email`, `notifications` — all served by the single `admin.settings.show` route (`/admin/settings/{section}`); `admin.settings.index` is only the card-grid hub at `/admin/settings`. In `app/Actions/Builder/Menu/Administration.php`, the `child()` helper takes a `$routeParams` argument (7th positional), so each leaf must pass it: `child('General', 'admin.settings.show', …, ['section' => 'general'])`, `child('Settings'/*email*/, 'admin.settings.show', …, ['section' => 'email'])` under the Mail group, and `child('Notifications', 'admin.settings.show', …, ['section' => 'notifications'])`. Linking these to `admin.settings.index` sends every item to the hub page (`/admin/settings`) instead of the real section, and makes Mail→Settings and Settings→General collide on the same URL. Also: route names that don't exist in the stub (e.g. the old `admin.settings.authentication`) resolve to `#` and silently hide via the `Route::has(...)` guard — so a wrong/placeholder route name shows up as a *missing* menu item, not an error. When adding a settings section, register it as a section under `admin.settings.show` and link it the same way.
19. **Breadcrumbs are derived from the menu builder — never hand-write `<flux:breadcrumbs>` in a stub page.** The stubs ship a `Breadcrumb` builder (`stubs/app/Actions/Builder/Breadcrumb.php`) and a `<x-breadcrumbs>` component (`stubs/resources/views/components/breadcrumbs.blade.php`) that resolve the trail by matching the active URL against the SAME menu trees the sidebar renders (`administration`, `media-management`, `sidebar-footer`, `sidebar`), then walking ancestors and rooting at Dashboard. So a menu leaf page needs only `<x-breadcrumbs class="mb-6" />`; detail pages use `<x-breadcrumbs for="parent.route.index" leaf="…" />`; hubs/non-menu pages use `:items`. Consequences to respect: (a) **the menu is the single source of truth** — register a new section in `Administration.php` (etc.) and the breadcrumb follows automatically; (b) the heading crumb ("Administration") is clickable because `Menu\Base` now carries a `headingUrl` set via `setHeadingUrl(route('admin.index'))` in `Administration::build()` — keep that when editing the heading; (c) the **last crumb is always rendered as the current page** (no link), and group nodes (url `#`) render as plain text, so a leaf reused as a *parent* via `for()`+`push()` keeps its link; (d) the old global `@include('components.breadcrumbs')` (a dead `diglactic/laravel-breadcrumbs` call with no definitions) was removed from the layout and `diglactic/laravel-breadcrumbs` was dropped from `StartCommand` — do not re-introduce a route-file breadcrumb mechanism. When patching downstream apps, ship the builder + component + `Base::setHeadingUrl` and replace inline `<flux:breadcrumbs>` with `<x-breadcrumbs>`. **Vendor** full-page Livewire screens (config-backup, config-sso, config-webhook, media-manager) can't host `<x-breadcrumbs>` in their own view: media-manager uses the app-owned published `vendor/media-manager/browser.blade.php` (add the component there), and the other three render into a configurable host layout — the stub `config/config-{backup,sso,webhook}.php` `layout` keys all point at `components.layouts.app-breadcrumbs` (`stubs/resources/views/components/layouts/app-breadcrumbs.blade.php`), a thin wrapper around `x-layouts.app` that injects `<x-breadcrumbs />`. Keep those three config `layout` values and that wrapper layout in sync when patching.

20. **The starter kit's auth views are `resources/views/livewire/auth/*`, and Kickoff overrides only `login` and `register`.** Fortify renders `livewire.auth.login` / `livewire.auth.register` (registered by the starter kit's `FortifyServiceProvider`). Kickoff used to ship `stubs/resources/views/auth/*`, which nothing rendered — edits there (the registration toggle, SSO buttons) silently never reached a generated app. The stub `livewire/auth/login` and `register` add `@include('partials.sso')`, and `login` guards the "Sign up" link with `Route::has('register')`: turning public registration off removes that route, and an unguarded `route('register')` throws on `/login`. When the starter kit changes these two views, re-copy them from a fresh `laravel new` and re-apply both edits; don't add other auth view overrides without a reason.

21. **Bliptrace settings live in Kickoff, not in the SDK.** `bliptrace/laravel` ^2.0 (namespace `Bliptrace\\Laravel\\`, on `bliptrace/php` `Bliptrace\\Php\\`; config key `bliptrace`, env `BLIPTRACE_*`, falling back to the deprecated `G8SCOPE_*` until 3.0) has its own DB settings layer and page, both off by default (`bliptrace.settings.enabled`, `bliptrace.ui.enabled`). Keep them off: Kickoff's `BliptraceSettings` (group `bliptrace`, every field nullable so env keeps working) is the one source, applied over `config('bliptrace')` by `BliptraceSettings::apply()`, queued in `AppServiceProvider::register()` as a `booting` callback on `BliptraceServiceProvider` (not an app `booting()` callback: Eloquent is not ready then) so it runs just before the SDK provider boots (the SDK reads the breadcrumb toggles in its `boot()`). Turning the SDK layer on would give two stores for the same values — and since 2.0 the SDK's own settings group is *also* named `bliptrace`, so its migrations would collide with Kickoff's. Import the real `Bliptrace\\*` classes, never the deprecated `G8Scope\\*` aliases 2.0 keeps: Laravel keys providers by real class name, so `getProvider(G8ScopeServiceProvider::class)` returns null and the `?->booting(...)` silently drops `apply()` — UI settings stop applying with no error.
22. **A freshly generated app must pass `composer analyse` and `vendor/bin/rector --dry-run` with zero findings — check it in the sandbox, not just Pest.** The generated app's checks see files Kickoff does not own (starter-kit `config/*.php`, `app/Actions/Fortify/*`, vendor-published configs) and use the *latest* Rector/Larastan, so drift lands there silently: Rector 2.9 removed `RectorConfig::cacheClass()` and every new project's `composer rector` was fatal, and 104 PHPStan errors had piled up in the stubs. Fix stub code at the cause; for files Kickoff doesn't own, scope the tool instead — `stubs/rector.php` skips `SafeDeclareStrictTypesRector` (it would rewrite starter-kit/vendor files) and `RenameClassRector` on `config/sanctum.php`; `stubs/phpstan.neon` (which replaces the starter kit's) excludes `config/media-library.php` and `config/sanctum.php`. Never add a baseline or `@phpstan-ignore` to make it pass. Two Larastan traps: Livewire `#[Computed]` properties need a class `@property-read` (above any attributes), and a `Builder|Menu` union hides the concrete `Menu\Base` API — `menu()` returns `Base`.
23. **Generated apps run `composer test` in parallel, so `stubs/tests/Unit/.gitkeep` must stay.** Kickoff deletes the starter kit's `tests/Unit/ExampleTest.php`; the empty directory is untracked, so a fresh clone has no `tests/Unit` while `phpunit.xml` still lists it — ParaTest then aborts with *"Test directory … not found"* (a serial run doesn't care). Measured on a fresh sandbox (210 tests, 8 cores): serial ~27s, parallel ~15s; the per-test cost is app boot (~46ms of providers), not migrations — a file-backed SQLite was *slower*. `test-serial` is the one-process escape hatch.

## Generated Project Stack

Projects created with `kickoff start` receive:

**Backend**:

- Laravel 13+, PHP 8.5+ (generated `composer.json` requires `php ^8.5`; `package.json` `engines.node >=26`, `.nvmrc` 26)
- 15+ packages: Spatie (permission, media, settings, activity log), Laravel (Sanctum, Horizon, Telescope), Livewire Flux
- Custom Base model with dual-key pattern (id + uuid), auditing, media support, PHP attribute syntax
- Helper functions organized by domain

**Frontend**:

- Vite + TailwindCSS v4
- Livewire 4 + Alpine.js
- Blade Lucide Icons
- Tippy.js for tooltips

**Infrastructure**:

- GitHub Actions for lint, test, PHPStan, Rector
- Docker Compose for MySQL, Redis, Mailpit, Meilisearch, MinIO
- Deployment scripts in `bin/`
- Architecture tests using Pest Arch

**UI Requirements (enforced in generated projects)**:

- All pages MUST be fully responsive (mobile, tablet, desktop) using Tailwind `sm:`, `md:`, `lg:` breakpoints
- All pages MUST support dark mode (`dark:` variants for custom elements; Flux UI handles it automatically)
- Data tables: max 5 visible columns (excluding actions) — combine related columns if more
- Action buttons in tables: always use 3-dot dropdown menu (`<flux:dropdown>` with ellipsis icon), never inline buttons
- Icons: use Lucide icons (NOT Heroicons) — import with `php artisan flux:icon <name>`, use plain name in Flux components (e.g., `icon="pencil"`), `lucide-` prefix only for `@svg()` Blade directive

See `stubs/CLAUDE.md` for the complete generated project conventions (primary source of truth),
and `stubs/.github/copilot-instructions.md` for GitHub Copilot-specific guidance.

## Workflow Conventions

### Issue Tracking

All bugs, features, and improvements **must** have a GitHub issue created before work begins.
Use `gh issue create` to create issues with appropriate labels and descriptions.
Reference issues in commit messages and PRs.

**All task tracking lives on GitHub** — put task checklists in the issue body
(`- [ ]` task lists) and update them with `gh issue edit` as work progresses.
Do NOT create local tracking files like `tasks/todo.md`.

### Labels

- `bug`: Something broken or inconsistent
- `enhancement`: New feature or improvement
- `documentation`: Documentation gaps or corrections
- `stubs`: Issues specific to the generated project template
- `package`: Issues specific to the kickoff CLI tool itself

## Claude Operating Principles

### 1. Plan Mode Default

- Enter plan mode for ANY non-trivial task (3+ steps or architectural decisions)
- If something goes sideways, STOP and re-plan immediately — don't keep pushing
- Use plan mode for verification steps, not just building
- Write detailed specs upfront to reduce ambiguity

### 2. Subagent Strategy

- Use subagents liberally to keep main context window clean
- Offload research, exploration, and parallel analysis to subagents
- For complex problems, throw more compute at it via subagents
- One task per subagent for focused execution
- Only parallelize truly independent queries — avoid redundant searches

### 3. Self-Improvement Loop

- After ANY correction from the user: record the pattern in `CLAUDE.md` (gotcha/preference/DO-DON'T)
- Write rules for yourself that prevent the same mistake
- Ruthlessly iterate on these lessons until mistake rate drops
- Review lessons at session start for relevant project

### 4. Verification Before Done

- Never mark a task complete without proving it works
- Diff behavior between main and your changes when relevant
- Ask yourself: "Would a staff engineer approve this?"
- Run tests, check logs, demonstrate correctness

### 5. Demand Elegance (Balanced)

- For non-trivial changes: pause and ask "is there a more elegant way?"
- If a fix feels hacky: "Knowing everything I know now, implement the elegant solution"
- Skip this for simple, obvious fixes — don't over-engineer
- Challenge your own work before presenting it

### 6. Autonomous Bug Fixing

- When given a bug report: just fix it. Don't ask for hand-holding
- Point at logs, errors, failing tests — then resolve them
- Zero context switching required from the user
- Go fix failing CI tests without being told how

### Task Management

1. **Plan First**: Create a GitHub issue with a `- [ ]` task checklist in the body
2. **Verify Plan**: Check in before starting implementation
3. **Track Progress**: Tick checklist items via `gh issue edit` as you go
4. **Explain Changes**: High-level summary at each step
5. **Document Results**: Comment results/review on the issue, then close it
6. **Capture Lessons**: Record corrections in `CLAUDE.md` (gotchas/preferences), not local files

Scale process to task size — simple fixes skip steps 1–2.

### Core Principles

- **Simplicity First**: Make every change as simple as possible. Impact minimal code.
- **No Laziness**: Find root causes. No temporary fixes. Senior developer standards.
- **Match Effort to Impact**: Don't refactor surrounding code unless asked.
