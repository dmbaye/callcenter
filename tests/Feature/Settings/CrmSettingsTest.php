<?php

use App\Models\User;

test('crm settings page is displayed', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('crm-settings.edit'))
        ->assertOk();
});
