<?php

namespace App\Http\Controllers\Settings\Asterisk;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\StoreTeamAudioFileRequest;
use App\Models\TeamAudioFile;
use App\Services\TenantAudioService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AudioFilesController extends Controller
{
    use AuthorizesAsteriskSettings;

    public function __construct(private TenantAudioService $audio) {}

    public function index(Request $request): Response
    {
        $team = $this->authorizedTeam($request);

        return Inertia::render('settings/asterisk/Audio', [
            'files' => $team->audioFiles()->get()->map(fn (TeamAudioFile $file) => [
                'id' => $file->id,
                'kind' => $file->kind,
                'name' => $file->name,
                'size' => $file->size,
                'duration_seconds' => $file->duration_seconds,
                'asterisk_sound' => $file->asterisk_sound,
                'asterisk_path' => $file->asterisk_path,
                'created_at' => $file->created_at?->toIso8601String(),
            ])->values(),
            'maxUploadKb' => (int) config('asterisk.audio.max_upload_kb', 20480),
        ]);
    }

    public function store(StoreTeamAudioFileRequest $request): RedirectResponse
    {
        $team = $this->authorizedTeam($request);
        $file = $request->file('file');

        if (! $file) {
            return back();
        }

        $this->audio->store(
            $team,
            $file,
            (string) $request->validated('kind'),
            $request->user(),
            $request->validated('name'),
        );

        return back()->with('success', __('Fichier audio téléversé.'));
    }

    public function destroy(Request $request, TeamAudioFile $audio): RedirectResponse
    {
        $team = $this->authorizedTeam($request);
        abort_unless($audio->team_id === $team->id, 404);

        $this->audio->delete($audio);

        return back()->with('success', __('Fichier audio supprimé.'));
    }

    public function download(Request $request, TeamAudioFile $audio): StreamedResponse
    {
        $team = $this->authorizedTeam($request);
        abort_unless($audio->team_id === $team->id, 404);

        $name = preg_replace('/[^A-Za-z0-9._-]+/', '-', $audio->name) ?: 'audio';

        return Storage::disk($audio->disk)->download($audio->path, $name.'.wav');
    }
}
