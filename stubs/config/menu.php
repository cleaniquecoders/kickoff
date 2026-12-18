<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Sidebar menu structure
|--------------------------------------------------------------------------
|
| Single source of truth for how the sidebar is composed. Each value is a
| menu-builder key resolved by App\Actions\Builder\Menu (see support/menu.php).
|
| - globals:  builders whose pages every signed-in user reaches from the rail,
|             e.g. Dashboard and Notifications. Each leaf page becomes a labelled
|             rail area at the top (no panel), except Dashboard (the logo links
|             to it) and Notifications (an icon at the rail foot).
| - sections: builders that become rail areas below the global pages. Each
|             supplies its label, icon and landing page through setHeadingLabel /
|             setHeadingIcon / setHeadingUrl — e.g. Administration (Identity,
|             Mail, Media Library, Backups, Settings, Developers) — and opens a
|             panel when it holds more than one page.
| - footer:   builders listed in the rail's Help menu (e.g. Resources).
|
| Every signed-in user gets the rail + panel (App\Actions\Builder\Menu\NavRail).
|
| The breadcrumb builder (App\Actions\Builder\Breadcrumb) reads this SAME list,
| so the sidebar and breadcrumbs can never drift. Add a section by creating its
| menu builder in app/Actions/Builder/Menu/ and appending its key to `sections`.
|
*/

return [
    'globals' => [
        'sidebar',
    ],

    'sections' => [
        'administration',
    ],

    'footer' => [
        'sidebar-footer',
    ],
];
