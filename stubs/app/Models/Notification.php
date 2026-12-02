<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Notifications\DatabaseNotification as Model;

class Notification extends Model
{
    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    #[Scope]
    protected function forUser(Builder $query, User $user): Builder
    {
        return $query
            ->where('notifiable_type', User::class)
            ->where('notifiable_id', $user->id)
            ->orderBy('read_at', 'asc');
    }
}
