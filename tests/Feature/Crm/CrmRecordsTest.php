<?php

use App\Models\CrmObject;
use App\Models\CrmRecord;
use App\Models\CrmRecordRelation;
use App\Models\CrmRelationship;
use App\Models\User;

test('crm index creates default contacts object for team', function () {
    $user = User::factory()->create();
    $team = $user->fresh()->currentTeam;

    $this->actingAs($user)
        ->get(route('crm.records.index', ['current_team' => $team->slug]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('crm/Index')
            ->where('object.slug', 'contacts'));

    expect(CrmObject::query()->where('team_id', $team->id)->where('slug', 'contacts')->exists())->toBeTrue();
});

test('team member can create a crm record', function () {
    $user = User::factory()->create();
    $team = $user->fresh()->currentTeam;

    $this->actingAs($user)->get(route('crm.records.index', ['current_team' => $team->slug]))->assertOk();

    $response = $this->actingAs($user)->post(route('crm.records.store', ['current_team' => $team->slug]), [
        'object' => 'contacts',
        'values' => [
            'name' => 'Awa Diallo',
            'phone' => '+22376000001',
            'email' => 'awa@example.com',
            'notes' => 'Cliente VIP',
        ],
    ]);

    $response->assertRedirect(route('crm.objects.show', ['current_team' => $team->slug, 'objectSlug' => 'contacts']));

    $record = CrmRecord::query()->where('team_id', $team->id)->firstOrFail();
    expect($record->display_name)->toBe('Awa Diallo')
        ->and($record->primary_phone)->toBe('+22376000001')
        ->and($record->primary_email)->toBe('awa@example.com');
});

test('crm records are isolated by team', function () {
    $userA = User::factory()->create();
    $teamA = $userA->fresh()->currentTeam;
    $this->actingAs($userA)->get(route('crm.records.index', ['current_team' => $teamA->slug]))->assertOk();
    $this->actingAs($userA)->post(route('crm.records.store', ['current_team' => $teamA->slug]), [
        'object' => 'contacts',
        'values' => ['name' => 'Team A Contact', 'phone' => '70000001'],
    ])->assertRedirect();

    $userB = User::factory()->create();
    $teamB = $userB->fresh()->currentTeam;

    $this->actingAs($userB)
        ->get(route('crm.records.index', ['current_team' => $teamB->slug]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('crm/Index')
            ->where('records.total', 0));

    expect(CrmRecord::query()->where('team_id', $teamB->id)->count())->toBe(0)
        ->and(CrmRecord::query()->where('team_id', $teamA->id)->count())->toBe(1);
});

test('crm record profile shows record and is team scoped', function () {
    $userA = User::factory()->create();
    $teamA = $userA->fresh()->currentTeam;
    $this->actingAs($userA)->get(route('crm.records.index', ['current_team' => $teamA->slug]))->assertOk();
    $this->actingAs($userA)->post(route('crm.records.store', ['current_team' => $teamA->slug]), [
        'object' => 'contacts',
        'values' => ['name' => 'Profil Contact', 'phone' => '70000099'],
    ])->assertRedirect();

    $record = CrmRecord::query()->where('team_id', $teamA->id)->firstOrFail();

    $this->actingAs($userA)
        ->get(route('crm.records.show', ['current_team' => $teamA->slug, 'record' => $record->id]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('crm/Show')
            ->where('record.display_name', 'Profil Contact'));

    $userB = User::factory()->create();
    $teamB = $userB->fresh()->currentTeam;

    $this->actingAs($userB)
        ->get(route('crm.records.show', ['current_team' => $teamB->slug, 'record' => $record->id]))
        ->assertNotFound();
});

test('crm records can be linked through relationships', function () {
    $user = User::factory()->create();
    $team = $user->fresh()->currentTeam;
    $this->actingAs($user)->get(route('crm.records.index', ['current_team' => $team->slug]))->assertOk();

    $this->actingAs($user)->post(route('crm.objects.store', ['current_team' => $team->slug]), [
        'name' => 'Contrats',
    ])->assertRedirect();

    $contacts = CrmObject::query()->where('team_id', $team->id)->where('slug', 'contacts')->firstOrFail();
    $contracts = CrmObject::query()->where('team_id', $team->id)->where('slug', 'contrats')->firstOrFail();

    $this->actingAs($user)->post(route('crm.relationships.store', ['current_team' => $team->slug]), [
        'from_object_id' => $contacts->id,
        'to_object_id' => $contracts->id,
        'name' => 'Contrats',
    ])->assertRedirect();

    $this->actingAs($user)->post(route('crm.records.store', ['current_team' => $team->slug]), [
        'object' => 'contacts',
        'values' => ['name' => 'Awa', 'phone' => '70001'],
    ])->assertRedirect();
    $this->actingAs($user)->post(route('crm.records.store', ['current_team' => $team->slug]), [
        'object' => 'contrats',
        'values' => ['name' => 'Contrat #1'],
    ])->assertRedirect();

    $contact = CrmRecord::query()->where('team_id', $team->id)->where('crm_object_id', $contacts->id)->firstOrFail();
    $contract = CrmRecord::query()->where('team_id', $team->id)->where('crm_object_id', $contracts->id)->firstOrFail();
    $relationship = CrmRelationship::query()->where('team_id', $team->id)->firstOrFail();

    $this->actingAs($user)->post(route('crm.records.relations.store', ['current_team' => $team->slug, 'record' => $contact->id]), [
        'relationship_id' => $relationship->id,
        'to_record_id' => $contract->id,
    ])->assertRedirect();

    expect(CrmRecordRelation::query()->where('team_id', $team->id)->count())->toBe(1);

    $this->actingAs($user)
        ->get(route('crm.records.show', ['current_team' => $team->slug, 'record' => $contact->id]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('crm/Show')
            ->has('related', 1));
});

test('crm lookup finds record by phone for the team', function () {
    $user = User::factory()->create();
    $team = $user->fresh()->currentTeam;
    $this->actingAs($user)->get(route('crm.records.index', ['current_team' => $team->slug]))->assertOk();
    $this->actingAs($user)->post(route('crm.records.store', ['current_team' => $team->slug]), [
        'object' => 'contacts',
        'values' => ['name' => 'Lookup Contact', 'phone' => '+22370000055'],
    ])->assertRedirect();

    $this->actingAs($user)
        ->getJson(route('crm.lookup', ['current_team' => $team->slug, 'phone' => '+22370000055']))
        ->assertOk()
        ->assertJsonPath('record.display_name', 'Lookup Contact');
});

test('crm object full creation is atomic and review does not persist', function () {
    $user = User::factory()->create();
    $team = $user->fresh()->currentTeam;

    $this->actingAs($user)
        ->get(route('crm.objects.create', ['current_team' => $team->slug]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('settings/crm/ObjectCreate'));

    expect(CrmObject::query()->where('team_id', $team->id)->where('slug', 'contrats')->exists())->toBeFalse();

    $response = $this->actingAs($user)->post(route('crm.objects.store-full', ['current_team' => $team->slug]), [
        'name' => 'Contrats',
        'icon' => 'FileText',
        'description' => 'Suivi des contrats',
        'fields' => [
            ['label' => 'Nom', 'name' => 'nom', 'type' => 'text', 'is_required' => true, 'is_unique' => false, 'options' => []],
            ['label' => 'Montant', 'name' => 'montant', 'type' => 'currency', 'is_required' => false, 'is_unique' => false, 'options' => [], 'config' => ['currency' => 'XOF']],
        ],
    ]);

    $response->assertRedirect(route('crm.objects.show', ['current_team' => $team->slug, 'objectSlug' => 'contrats']));

    $object = CrmObject::query()->where('team_id', $team->id)->where('slug', 'contrats')->firstOrFail();
    expect($object->icon)->toBe('FileText')
        ->and($object->fields()->count())->toBe(2)
        ->and($object->fields()->where('slug', 'nom')->exists())->toBeTrue();
});

test('crm object full creation validates duplicate internal names', function () {
    $user = User::factory()->create();
    $team = $user->fresh()->currentTeam;

    $this->actingAs($user)->post(route('crm.objects.store-full', ['current_team' => $team->slug]), [
        'name' => 'Doublon',
        'icon' => 'Database',
        'fields' => [
            ['label' => 'Nom', 'name' => 'nom', 'type' => 'text', 'options' => []],
            ['label' => 'Nom 2', 'name' => 'nom', 'type' => 'text', 'options' => []],
        ],
    ])->assertSessionHasErrors('fields.1.name');

    expect(CrmObject::query()->where('team_id', $team->id)->where('name', 'Doublon')->exists())->toBeFalse();
});
