<?php

declare(strict_types=1);

namespace App\Actions\Builder\Menu;

use Illuminate\Support\Str;

/**
 * The sidebar rail, resolved for one request. Every signed-in user gets the rail.
 *
 * Rail areas, top to bottom: the leaf pages of `menu.globals` (labelled, no panel)
 * then the `menu.sections` (a panel when they hold more than one page). Dashboard
 * has no area because the logo links to it; Notifications stays an icon at the foot.
 *
 * Nothing here decides access. The builders have already dropped every page the
 * user may not open, and routes keep their own gates: hiding a row is presentation,
 * never authorization.
 */
class NavRail
{
    /**
     * @return array{
     *     areas: array<int, array<string, mixed>>,
     *     current: array<string, mixed>|null,
     *     globals: array<int, array<string, mixed>>,
     *     help: array<int, array<string, mixed>>,
     *     pages: array<int, array<string, mixed>>
     * }
     */
    public static function resolve(): array
    {
        $sections = SectionResolver::resolve()['sections'];
        $owner = collect($sections)->where('matchLen', '>', 0)->sortByDesc('matchLen')->first();

        $globals = self::leaves(self::items('menu.globals'));
        $help = self::leaves(self::items('menu.footer'));

        // The logo is the way home, so the dashboard needs no area of its own.
        $pageLeaves = array_filter($globals, fn (array $page): bool => ! in_array($page['url'], [route('dashboard'), route('notifications.index')], true));
        $pageAreas = array_map(fn (array $page): array => [
            'key' => 'page-'.Str::slug((string) parse_url((string) $page['url'], PHP_URL_PATH)),
            'label' => $page['label'],
            'heading' => $page['label'],
            'icon' => $page['icon'] ?? 'circle',
            'landing' => $page['url'],
            'current' => (bool) ($page['active'] ?? false),
            'items' => [],
            'hasPanel' => false,
        ], array_values($pageLeaves));
        $onPage = collect($pageAreas)->contains('current', true);

        $sectionAreas = array_map(fn (array $section): array => [
            'key' => $section['key'],
            'label' => $section['railLabel'],
            'heading' => $section['label'],
            'icon' => $section['icon'],
            'landing' => $section['landing'],
            'current' => ! $onPage && $owner !== null && $owner['key'] === $section['key'],
            'items' => $section['items']->all(),
            'hasPanel' => $section['items']->count() > 1,
        ], $sections);

        $areas = [...$pageAreas, ...$sectionAreas];

        return [
            'areas' => $areas,
            'current' => collect($areas)->firstWhere('current', true),
            // Foot icons: Notifications only; every other global page is a rail area.
            'globals' => array_values(array_filter($globals, fn (array $page): bool => $page['url'] === route('notifications.index'))),
            'help' => $help,
            'pages' => self::pages($areas, $globals, $help),
        ];
    }

    /**
     * Every linkable page under the given items, with the group it sits in.
     *
     * @param  array<int, array<string, mixed>>  $items
     * @return array<int, array<string, mixed>>
     */
    public static function leaves(array $items, ?string $group = null): array
    {
        $leaves = [];

        foreach ($items as $item) {
            if (! empty($item['children'])) {
                $leaves = array_merge($leaves, self::leaves($item['children'], (string) $item['label']));

                continue;
            }

            if (! in_array($item['url'] ?? '', ['', '#'], true)) {
                $leaves[] = ['group' => $group] + $item;
            }
        }

        return $leaves;
    }

    /**
     * Built items of every builder listed under a config key.
     *
     * @return array<int, array<string, mixed>>
     */
    private static function items(string $configKey): array
    {
        $items = [];

        foreach ((array) config($configKey, []) as $key) {
            $menu = menu($key);

            if ($menu->isAuthorized()) {
                $items = array_merge($items, $menu->menus()->all());
            }
        }

        return $items;
    }

    /**
     * The Cmd-K list: every page this user may open, in both sidebars.
     *
     * @param  array<int, array<string, mixed>>  $areas
     * @param  array<int, array<string, mixed>>  $globals
     * @param  array<int, array<string, mixed>>  $help
     * @return array<int, array<string, mixed>>
     */
    private static function pages(array $areas, array $globals, array $help): array
    {
        $page = fn (array $leaf, string $context): array => [
            'label' => $leaf['label'],
            'url' => $leaf['url'],
            'context' => $context,
            'external' => ($leaf['target'] ?? '_self') === '_blank',
        ];

        $pages = array_map(fn (array $leaf): array => $page($leaf, ''), $globals);

        foreach ($areas as $area) {
            foreach (self::leaves($area['items']) as $leaf) {
                $pages[] = $page($leaf, $area['heading'].($leaf['group'] ? ' › '.$leaf['group'] : ''));
            }
        }

        foreach ($help as $leaf) {
            $pages[] = $page($leaf, __('Help'));
        }

        return collect($pages)->unique('url')->values()->all();
    }
}
