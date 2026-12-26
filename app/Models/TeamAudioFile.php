<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

#[Fillable([
    'team_id',
    'kind',
    'name',
    'disk',
    'path',
    'asterisk_sound',
    'asterisk_path',
    'size',
    'duration_seconds',
    'uploaded_by',
])]
class TeamAudioFile extends Model
{
    protected function casts(): array
    {
        return [
            'size' => 'integer',
            'duration_seconds' => 'integer',
        ];
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function deleteStoredFiles(): void
    {
        Storage::disk($this->disk)->delete($this->path);

        $asteriskPath = $this->asterisk_path;
        if (is_string($asteriskPath) && $asteriskPath !== '' && is_file($asteriskPath)) {
            @unlink($asteriskPath);
        }
    }

    public function playSignature(): string
    {
        return substr(hash_hmac('sha256', 'team-audio:'.$this->id.':'.$this->path, (string) config('app.key')), 0, 40);
    }

    public function playUrl(): string
    {
        $base = rtrim((string) config('asterisk.moh.base_url', config('app.url')), '/');

        return $base.'/webhooks/asterisk/audio/'.$this->id.'/'.$this->playSignature().'.wav';
    }

    public function mohClassName(): string
    {
        return 'taudio_'.$this->id;
    }
}
