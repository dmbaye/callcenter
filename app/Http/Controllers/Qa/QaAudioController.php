<?php

namespace App\Http\Controllers\Qa;

use App\Http\Controllers\Controller;
use App\Models\QaEvaluation;
use App\Models\Team;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class QaAudioController extends Controller
{
    public function show(Request $request, Team $currentTeam, QaEvaluation $evaluation): StreamedResponse
    {
        $this->assertTeam($currentTeam, $evaluation);
        Gate::authorize('view', $evaluation);

        $recording = $evaluation->callRecording;
        abort_unless($recording !== null, 404);

        // Team members may only listen when they can view the evaluation (policy) and are team members.
        $user = $request->user();
        abort_unless($user->belongsToTeam($currentTeam), 404);

        // Extra safety: ensure this recording belongs to same team.
        abort_unless((int) $recording->team_id === (int) $currentTeam->id, 404);

        $disk = Storage::disk($recording->disk);
        abort_unless($disk->exists($recording->path), 404);

        $extension = strtolower(pathinfo($recording->path, PATHINFO_EXTENSION) ?: 'wav');
        $contentType = match ($extension) {
            'mp3' => 'audio/mpeg',
            'ogg', 'oga' => 'audio/ogg',
            'm4a' => 'audio/mp4',
            default => 'audio/wav',
        };

        // Local disks: stream with Range support. Remote disks: delegate to adapter.
        try {
            $path = $disk->path($recording->path);
        } catch (\Throwable) {
            return $disk->response($recording->path, null, [
                'Content-Type' => $contentType,
                'Accept-Ranges' => 'bytes',
                'Cache-Control' => 'private, max-age=600',
            ]);
        }

        $size = filesize($path);
        $start = 0;
        $end = $size > 0 ? $size - 1 : 0;
        $status = 200;
        $headers = [
            'Content-Type' => $contentType,
            'Accept-Ranges' => 'bytes',
            'Content-Length' => (string) $size,
            'Cache-Control' => 'private, max-age=600',
        ];

        $range = $request->header('Range');
        if (is_string($range) && preg_match('/bytes=(\d*)-(\d*)/', $range, $matches)) {
            if ($matches[1] !== '') {
                $start = (int) $matches[1];
            }
            if ($matches[2] !== '') {
                $end = (int) $matches[2];
            }

            $end = min($end, $size - 1);
            if ($start > $end || $start >= $size) {
                abort(response('', 416, ['Content-Range' => 'bytes */'.$size]));
            }

            $length = $end - $start + 1;
            $status = 206;
            $headers['Content-Length'] = (string) $length;
            $headers['Content-Range'] = "bytes {$start}-{$end}/{$size}";
        } else {
            $length = $size;
        }

        return response()->stream(function () use ($path, $start, $length): void {
            $handle = fopen($path, 'rb');
            if ($handle === false) {
                return;
            }

            try {
                fseek($handle, $start);
                $remaining = $length;
                while ($remaining > 0 && ! feof($handle)) {
                    $chunk = fread($handle, min(8192, $remaining));
                    if ($chunk === false || $chunk === '') {
                        break;
                    }

                    echo $chunk;
                    $remaining -= strlen($chunk);
                    if (ob_get_level() > 0) {
                        ob_flush();
                    }
                    flush();
                }
            } finally {
                fclose($handle);
            }
        }, $status, $headers);
    }

    private function assertTeam(Team $currentTeam, QaEvaluation $evaluation): void
    {
        abort_unless($evaluation->team_id === $currentTeam->id, 404);
    }
}
