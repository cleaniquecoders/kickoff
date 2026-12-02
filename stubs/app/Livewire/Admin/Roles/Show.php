<?php

declare(strict_types=1);

namespace App\Livewire\Admin\Roles;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Collection;
use Illuminate\View\View;
use Livewire\Attributes\Computed;
use Livewire\Component;

/**
 * @property-read Collection<int|string, \Illuminate\Database\Eloquent\Collection<int, Permission>> $permissions
 */
class Show extends Component
{
    use AuthorizesRequests;

    public Role $role;

    /** @var array<int, int> */
    public array $selectedPermissions = [];

    public function mount(string $uuid): void
    {
        $this->role = Role::with('permissions')->where('uuid', $uuid)->firstOrFail();
        $this->selectedPermissions = $this->role->permissions->pluck('id')->toArray();
    }

    /** @return Collection<int|string, \Illuminate\Database\Eloquent\Collection<int, Permission>> */
    #[Computed]
    public function permissions(): Collection
    {
        return Permission::where('is_enabled', true)
            ->orderBy('module')
            ->orderBy('function')
            ->get()
            ->groupBy('module');
    }

    public function updatePermissions(): void
    {
        $this->authorize('update', $this->role);

        $permissions = Permission::whereIn('id', $this->selectedPermissions)->get();

        $this->role->syncPermissions($permissions);

        $this->dispatch('toast',
            type: 'success',
            message: 'Permissions updated successfully!',
            duration: 3000
        );
    }

    public function render(): View
    {
        return view('livewire.admin.roles.show');
    }
}
