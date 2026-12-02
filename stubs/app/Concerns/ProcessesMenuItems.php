<?php

declare(strict_types=1);

namespace App\Concerns;

use App\Actions\Builder\MenuItem;
use Illuminate\Support\Collection;

/**
 * Trait ProcessesMenuItems
 *
 * Provides common functionality for processing menu items in menu builders.
 */
trait ProcessesMenuItems
{
    /**
     * Process a collection of menu items by filtering visible items and converting to arrays.
     *
     * @param  Collection<int, MenuItem>  $menuItems
     * @return Collection<int, non-empty-array<string, mixed>>
     */
    protected function processMenuItems(Collection $menuItems): Collection
    {
        return $menuItems
            ->filter(fn (MenuItem $menu) => $menu->isVisible())
            ->map(fn (MenuItem $menu) => $menu->build()->toArray())
            ->reject(fn (array $menu) => $menu === []) // A group whose children were all hidden builds to []
            ->values(); // Re-index the collection
    }

    /**
     * Create and process menu items from an array configuration.
     *
     * @param  array<callable(): MenuItem>  $menuConfigs
     * @return Collection<int, non-empty-array<string, mixed>>
     */
    protected function createAndProcessMenuItems(array $menuConfigs): Collection
    {
        return $this->processMenuItems(
            collect($menuConfigs)->map(fn (callable $config) => $config())
        );
    }

    /**
     * Filter out empty menu items from a collection.
     *
     * @param  Collection<int, array<string, mixed>>  $menuItems
     * @return Collection<int, non-empty-array<string, mixed>>
     */
    protected function filterEmptyMenuItems(Collection $menuItems): Collection
    {
        return $menuItems->reject(fn (array $item) => $item === []);
    }
}
