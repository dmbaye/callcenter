<?php

namespace App\Services;

use App\Models\Team;
use App\Models\TeamAudioFile;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\Process\Process;
use Throwable;

class TenantAudioService
{
    public function store(Team $team, UploadedFile $file, string $kind, ?User $user, ?string $name = null): TeamAudioFile
    {
        $kind = in_array($kind, ['ivr', 'moh', 'closed', 'holiday', 'announcement', 'general'], true) ? $kind : 'ivr';
        $disk = (string) config('asterisk.audio.disk', 'local');
        $slug = Str::slug((string) ($team->slug ?: $team->id));
        $base = Str::slug(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME));
        $base = $base !== '' ? $base : 'audio';
        $base = Str::limit($base, 60, '');

        $wav = $this->toAsteriskWav($file);
        $filename = $base.'-'.Str::lower(Str::random(6)).'.wav';
        $storagePath = 'tenant-audio/'.$team->id.'/'.$kind.'/'.$filename;

        Storage::disk($disk)->put($storagePath, $wav);

        $soundsDir = rtrim((string) config('asterisk.audio.sounds_dir', '/var/lib/asterisk/sounds/custom'), '/');
        $mohDir = rtrim((string) config('asterisk.audio.moh_dir', '/var/lib/asterisk/moh'), '/');
        $targetBase = $kind === 'moh' ? $mohDir : $soundsDir;

        // Tenant-scoped subdir (by slug/id) so teams cannot collide.
        $tenantDir = $targetBase.'/'.$slug;
        $asteriskPath = $tenantDir.'/'.$filename;
        $asteriskSound = null;

        try {
            $this->copyToAsterisk($wav, $tenantDir, $asteriskPath);

            // Asterisk sound name relative to sounds dir, without extension.
            $relative = $slug.'/'.pathinfo($filename, PATHINFO_FILENAME);
            if ($kind === 'moh') {
                // MOH files are referenced by path/class in Asterisk; keep a useful relative name.
                $asteriskSound = 'moh/'.$relative;
            } else {
                $prefix = trim((string) config('asterisk.audio.sound_prefix', 'custom'), '/');
                $asteriskSound = $prefix !== '' ? $prefix.'/'.$relative : $relative;
            }
        } catch (Throwable) {
            // Keep app-stored file; Asterisk copy may fail if dir not writable/reachable.
            $asteriskPath = null;
            $asteriskSound = null;
        }

        $displayName = is_string($name) && trim($name) !== ''
            ? trim($name)
            : pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME);

        return $team->audioFiles()->create([
            'kind' => $kind,
            'name' => Str::limit($displayName, 120, ''),
            'disk' => $disk,
            'path' => $storagePath,
            'asterisk_sound' => $asteriskSound,
            'asterisk_path' => $asteriskPath,
            'size' => strlen($wav),
            'duration_seconds' => (int) round(max(0, strlen($wav) - 44) / 16000),
            'uploaded_by' => $user?->id,
        ]);
    }

    public function delete(TeamAudioFile $file): void
    {
        $file->deleteStoredFiles();
        $this->deleteRemoteAsteriskFile($file->asterisk_path);
        $file->delete();
    }

    private function deleteRemoteAsteriskFile(?string $asteriskPath): void
    {
        if (! $asteriskPath || ! (bool) config('asterisk.audio.remote.enabled')) {
            return;
        }

        $host = (string) config('asterisk.audio.remote.host');
        $user = (string) config('asterisk.audio.remote.user', 'root');
        $port = (string) config('asterisk.audio.remote.port', 22);
        $key = (string) config('asterisk.audio.remote.ssh_key', '');
        $timeout = (int) config('asterisk.audio.remote.timeout', 20);

        if ($host === '') {
            return;
        }

        $target = $user !== '' ? $user.'@'.$host : $host;
        $ssh = ['ssh', '-p', $port, '-o', 'BatchMode=yes', '-o', 'StrictHostKeyChecking=accept-new'];
        if ($key !== '') {
            $ssh = [...$ssh, '-i', $key];
        }

        try {
            $rm = new Process([...$ssh, $target, 'rm -f '.escapeshellarg($asteriskPath)]);
            $rm->setTimeout($timeout);
            $rm->run();
        } catch (Throwable) {
            // Best effort.
        }
    }

    /**
     * Convert an uploaded file to 8 kHz mono 16-bit WAV (Asterisk-friendly).
     */
    private function toAsteriskWav(UploadedFile $file): string
    {
        $contents = (string) file_get_contents($file->getRealPath());

        if ($this->isAsteriskWav($contents)) {
            return $contents;
        }

        $ffmpeg = (string) config('asterisk.audio.ffmpeg', 'ffmpeg');
        $input = $file->getRealPath();
        $output = tempnam(sys_get_temp_dir(), 'asterisk-audio-').'.wav';

        $process = new Process([
            $ffmpeg,
            '-y',
            '-i', $input,
            '-ac', '1',
            '-ar', '8000',
            '-c:a', 'pcm_s16le',
            $output,
        ]);
        $process->setTimeout(60);
        $process->run();

        if (! $process->isSuccessful() || ! is_file($output) || filesize($output) === 0) {
            @unlink($output);
            throw ValidationException::withMessages([
                'file' => __('Audio conversion failed. Upload a WAV file (8kHz mono 16-bit) or install ffmpeg on the server.'),
            ]);
        }

        $wav = (string) file_get_contents($output);
        @unlink($output);

        if (! $this->isAsteriskWav($wav)) {
            throw new RuntimeException('Converted audio is not a valid WAV file.');
        }

        return $wav;
    }

    /**
     * Copy the WAV to the Asterisk server.
     *
     * Local mode: writes directly to the target path.
     * Remote mode: pushes the file over SSH/SCP to the configured Asterisk host.
     */
    private function copyToAsterisk(string $wav, string $tenantDir, string $asteriskPath): void
    {
        if ((bool) config('asterisk.audio.remote.enabled')) {
            $this->copyToRemoteAsterisk($wav, $tenantDir, $asteriskPath);

            return;
        }

        if (! is_dir($tenantDir) && ! @mkdir($tenantDir, 0775, true) && ! is_dir($tenantDir)) {
            throw new RuntimeException('Unable to create Asterisk audio directory.');
        }

        file_put_contents($asteriskPath, $wav);
        @chmod($asteriskPath, 0644);
    }

    private function copyToRemoteAsterisk(string $wav, string $tenantDir, string $asteriskPath): void
    {
        $host = (string) config('asterisk.audio.remote.host');
        $user = (string) config('asterisk.audio.remote.user', 'root');
        $port = (string) config('asterisk.audio.remote.port', 22);
        $key = (string) config('asterisk.audio.remote.ssh_key', '');
        $timeout = (int) config('asterisk.audio.remote.timeout', 20);

        if ($host === '') {
            throw new RuntimeException('Remote Asterisk host is not configured.');
        }

        $tmp = tempnam(sys_get_temp_dir(), 'asterisk-audio-').'.wav';
        file_put_contents($tmp, $wav);

        $target = $user !== '' ? $user.'@'.$host : $host;
        $ssh = ['ssh', '-p', $port, '-o', 'BatchMode=yes', '-o', 'StrictHostKeyChecking=accept-new'];
        $scp = ['scp', '-P', $port, '-o', 'BatchMode=yes', '-o', 'StrictHostKeyChecking=accept-new'];
        if ($key !== '') {
            $ssh = [...$ssh, '-i', $key];
            $scp = [...$scp, '-i', $key];
        }

        try {
            $mkdir = new Process([...$ssh, $target, 'mkdir -p '.escapeshellarg($tenantDir)]);
            $mkdir->setTimeout($timeout);
            $mkdir->run();
            if (! $mkdir->isSuccessful()) {
                throw new RuntimeException('Remote mkdir failed: '.$mkdir->getErrorOutput());
            }

            $copy = new Process([...$scp, $tmp, $target.':'.$asteriskPath]);
            $copy->setTimeout($timeout);
            $copy->run();
            if (! $copy->isSuccessful()) {
                throw new RuntimeException('Remote copy failed: '.$copy->getErrorOutput());
            }

            $chmod = new Process([...$ssh, $target, 'chmod 0644 '.escapeshellarg($asteriskPath)]);
            $chmod->setTimeout($timeout);
            $chmod->run();
        } finally {
            @unlink($tmp);
        }
    }

    private function isAsteriskWav(string $contents): bool
    {
        if (strlen($contents) < 44) {
            return false;
        }
        if (substr($contents, 0, 4) !== 'RIFF' || substr($contents, 8, 4) !== 'WAVE') {
            return false;
        }
        // PCM, mono, 8000Hz, 16-bit
        $fmt = substr($contents, 20, 2);
        $channels = substr($contents, 22, 2);
        $rate = substr($contents, 24, 4);
        $bits = substr($contents, 34, 2);

        return $fmt === pack('v', 1)
            && $channels === pack('v', 1)
            && $rate === pack('V', 8000)
            && $bits === pack('v', 16);
    }
}
