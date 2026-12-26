<?php

use App\Enums\TeamRole;
use App\Models\Team;
use App\Models\TeamAudioFile;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

function makeWav(string $name = 'test.wav'): UploadedFile
{
    $sampleRate = 8000;
    $channels = 1;
    $bits = 16;
    $data = str_repeat("\0\0", 800); // 0.1s silence
    $dataSize = strlen($data);
    $fmt = pack('v', 1).pack('v', $channels).pack('V', $sampleRate).pack('V', $sampleRate * $channels * ($bits / 8)).pack('v', $channels * ($bits / 8)).pack('v', $bits);
    $header = 'RIFF'.pack('V', 36 + $dataSize).'WAVEfmt '.pack('V', 16).$fmt.'data'.pack('V', $dataSize);
    $path = tempnam(sys_get_temp_dir(), 'wav').'.wav';
    file_put_contents($path, $header.$data);

    return new UploadedFile($path, $name, 'audio/wav', null, true);
}

beforeEach(function () {
    config()->set('asterisk.audio.disk', 'local');
    config()->set('asterisk.audio.sounds_dir', storage_path('framework/testing/asterisk-sounds'));
    config()->set('asterisk.audio.moh_dir', storage_path('framework/testing/asterisk-moh'));
    config()->set('asterisk.audio.sound_prefix', 'custom');
});

it('allows a team admin to upload a tenant-scoped audio file', function () {
    Storage::fake('local');

    $admin = User::factory()->create();
    $team = Team::factory()->create(['slug' => 'acme-support']);
    $team->refresh();
    $team->members()->attach($admin->id, ['role' => TeamRole::Admin->value]);
    $admin->forceFill(['current_team_id' => $team->id])->save();
    $admin->unsetRelation('currentTeam');

    $file = makeWav('welcome-message.wav');

    $response = $this->actingAs($admin)
        ->post(route('asterisk.audio.store'), [
            'kind' => 'ivr',
            'file' => $file,
        ]);

    $response->assertRedirect();

    $audio = TeamAudioFile::query()->first();

    expect($audio)->not->toBeNull();
    expect($audio->team_id)->toBe($team->id);
    expect($audio->kind)->toBe('ivr');
    expect($audio->disk)->toBe('local');
    expect($audio->path)->toStartWith("tenant-audio/{$team->id}/ivr/");
    Storage::disk('local')->assertExists($audio->path);

    // Copied to Asterisk sounds dir (tenant scoped by slug).
    expect($audio->asterisk_path)->toStartWith(storage_path('framework/testing/asterisk-sounds/'.$team->slug.'/'));
    expect($audio->asterisk_sound)->toStartWith('custom/'.$team->slug.'/');
    expect(is_file((string) $audio->asterisk_path))->toBeTrue();
});

it('stores moh files in the asterisk moh directory', function () {
    Storage::fake('local');

    $admin = User::factory()->create();
    $team = Team::factory()->create(['slug' => 'acme']);
    $team->refresh();
    $team->members()->attach($admin->id, ['role' => TeamRole::Admin->value]);
    $admin->forceFill(['current_team_id' => $team->id])->save();
    $admin->unsetRelation('currentTeam');

    $file = makeWav('hold.wav');

    $this->actingAs($admin)
        ->post(route('asterisk.audio.store'), [
            'kind' => 'moh',
            'file' => $file,
        ])->assertRedirect();

    $audio = TeamAudioFile::query()->firstOrFail();
    expect($audio->asterisk_path)->toStartWith(storage_path('framework/testing/asterisk-moh/'.$team->slug.'/'));
    expect(is_file((string) $audio->asterisk_path))->toBeTrue();
});
