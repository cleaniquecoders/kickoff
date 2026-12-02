<?php

use App\Exceptions\ThrowException;
use App\Models\User;

test('uuid2id and id2uuid resolve a real model both ways', function () {
    $user = User::factory()->create();

    expect(uuid2id($user->uuid, User::class))->toBe($user->id)
        ->and(id2uuid($user->id, User::class))->toBe($user->uuid);
});

test('uuid2id refuses a class that does not exist', function () {
    uuid2id('any', 'App\\Models\\Missing');
})->throws(ThrowException::class, 'App\\Models\\Missing did not exists');

test('throwIf throws only when the condition holds, throwUnless only when it does not', function () {
    ThrowException::throwIf(false, null, 'never');
    ThrowException::throwUnless(true, null, 'never');

    expect(fn () => ThrowException::throwIf(true, null, 'boom'))->toThrow(ThrowException::class, 'boom')
        ->and(fn () => ThrowException::throwUnless(false, null, 'boom'))->toThrow(ThrowException::class, 'boom');
});
