<?php

namespace App\Http\Controllers\Asterisk;

use App\Http\Controllers\Controller;
use App\Models\TeamAudioFile;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Tenant audio files fetched by Asterisk (e.g. MOH playback).
 * No session: URL carries an HMAC of the file, so only app-generated URLs work.
 */
class AsteriskTeamAudioController extends Controller
{
    public function __invoke(string $audio, string $signature): StreamedResponse
    {
        $file = TeamAudioFile::query()->findOrFail((int) $audio);

        abort_unless(hash_equals($file->playSignature(), $signature), 404);
        abort_unless(Storage::disk($file->disk)->exists($file->path), 404);

        return Storage::disk($file->disk)->response($file->path, 'audio-'.$file->id.'.wav', [
            'Content-Type' => 'audio/wav',
            'Cache-Control' => 'public, max-age=86400',
        ]);
    }
}
