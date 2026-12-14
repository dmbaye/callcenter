<?php

use App\Models\User;

test('it grants platform admin access to an existing user', function () {
    $user = User::factory()->create(['is_platform_admin' => false]);

    $this->artisan('platform:admin', ['email' => $user->email])
        ->expectsOutput("{$user->email} is now a platform admin.")
        ->assertSuccessful();

    expect($user->refresh()->is_platform_admin)->toBeTrue();
});

test('it revokes platform admin access from an existing user', function () {
    $user = User::factory()->create(['is_platform_admin' => true]);

    $this->artisan('platform:admin', ['email' => $user->email, '--revoke' => true])
        ->expectsOutput("{$user->email} is no longer a platform admin.")
        ->assertSuccessful();

    expect($user->refresh()->is_platform_admin)->toBeFalse();
});

test('it creates a platform admin when the email is not registered', function () {
    $this->artisan('platform:admin', ['email' => 'new-admin@example.com'])
        ->expectsQuestion('Name for the new platform admin', 'New Admin')
        ->expectsQuestion('Password for the new platform admin', 'password123')
        ->expectsQuestion('Confirm password', 'password123')
        ->expectsOutput('new-admin@example.com created and granted platform admin access.')
        ->assertSuccessful();

    $user = User::query()->where('email', 'new-admin@example.com')->firstOrFail();

    expect($user->name)->toBe('New Admin')
        ->and($user->is_platform_admin)->toBeTrue()
        ->and($user->email_verified_at)->not->toBeNull()
        ->and(password_verify('password123', $user->password))->toBeTrue();
});

test('it does not create a platform admin when password confirmation does not match', function () {
    $this->artisan('platform:admin', ['email' => 'new-admin@example.com'])
        ->expectsQuestion('Name for the new platform admin', 'New Admin')
        ->expectsQuestion('Password for the new platform admin', 'password123')
        ->expectsQuestion('Confirm password', 'wrong-password')
        ->assertFailed();

    expect(User::query()->where('email', 'new-admin@example.com')->exists())->toBeFalse();
});

test('it fails to revoke an unknown user', function () {
    $this->artisan('platform:admin', ['email' => 'missing@example.com', '--revoke' => true])
        ->expectsOutput('No user with this email.')
        ->assertFailed();
});
