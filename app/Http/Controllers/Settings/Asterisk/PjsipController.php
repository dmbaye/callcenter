<?php

namespace App\Http\Controllers\Settings\Asterisk;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\PjsipDestroyRequest;
use App\Http\Requests\Settings\PjsipEndpointRequest;
use App\Models\Team;
use App\Models\User;
use App\Services\Asterisk\AsteriskPjsip;
use App\Services\Asterisk\AsteriskProvisioner;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

/**
 * Team extensions and their PJSIP endpoints. Each row here is a
 * phone_extensions record kept in sync with Asterisk by the provisioner;
 * the endpoint context is always the team context.
 */
class PjsipController extends Controller
{
    use AuthorizesAsteriskSettings;

    public function index(Request $request, AsteriskPjsip $pjsip): Response
    {
        $team = $this->authorizedTeam($request);

        $extensions = $team->phoneExtensions()->with('user:id,name')->get()->keyBy(
            fn ($phone) => $pjsip->endpointId($team, $phone->extension),
        );

        $endpoints = collect($pjsip->endpointsForTeam($team))->map(fn (array $endpoint) => [
            ...$endpoint,
            'extension' => substr((string) $endpoint['id'], strlen($team->asterisk_key) + 1),
            'user_id' => $extensions->get($endpoint['id'])?->user_id,
            'user_name' => $extensions->get($endpoint['id'])?->user?->name,
            'allow_outbound' => (bool) ($extensions->get($endpoint['id'])?->allow_outbound ?? true),
            'outbound_quota_minutes' => $extensions->get($endpoint['id'])?->outbound_quota_minutes,
            'linked' => $extensions->has($endpoint['id']),
        ]);

        // Extensions without an endpoint (e.g. created before provisioning).
        $missing = $extensions->keys()->diff($endpoints->pluck('id'))->map(fn (string $id) => [
            'id' => $id,
            'extension' => $extensions[$id]->extension,
            'user_id' => $extensions[$id]->user_id,
            'user_name' => $extensions[$id]->user?->name,
            'allow_outbound' => (bool) ($extensions[$id]->allow_outbound ?? true),
            'outbound_quota_minutes' => $extensions[$id]->outbound_quota_minutes,
            'linked' => true,
            'missing' => true,
        ]);

        return Inertia::render('settings/asterisk/Pjsip', [
            'endpoints' => $endpoints->concat($missing)->values(),
            'members' => $team->members()->orderBy('users.name')->get(['users.id', 'users.name'])
                ->map(fn (User $user) => ['id' => $user->id, 'name' => $user->name])->values(),
            'teamContext' => $team->asteriskContext(),
            'accountcodeSupported' => $pjsip->supportsAccountcode(),
        ]);
    }

    public function store(PjsipEndpointRequest $request, AsteriskProvisioner $provisioner): RedirectResponse
    {
        $team = $this->authorizedTeam($request);
        $data = $request->validated();

        if ($team->phoneExtensions()->where('extension', $data['extension'])->exists()) {
            throw ValidationException::withMessages([
                'extension' => __('An endpoint with this extension already exists in this team.'),
            ]);
        }

        $this->save($provisioner, $team, $data);

        return back();
    }

    public function update(PjsipEndpointRequest $request, AsteriskProvisioner $provisioner): RedirectResponse
    {
        $team = $this->authorizedTeam($request);
        $data = $request->validated();

        // Adopting an endpoint created outside the app: its secret is unknown, so it must be set.
        if (empty($data['password']) && ! $team->phoneExtensions()->where('extension', $data['extension'])->exists()) {
            throw ValidationException::withMessages([
                'password' => __('Set a SIP password to manage this endpoint from the application.'),
            ]);
        }

        $this->save($provisioner, $team, $data);

        return back();
    }

    public function destroy(PjsipDestroyRequest $request, AsteriskPjsip $pjsip, AsteriskProvisioner $provisioner): RedirectResponse
    {
        $team = $this->authorizedTeam($request);
        $data = $request->validated();

        $phone = $team->phoneExtensions()->where('extension', $data['extension'])->first();

        if ($phone) {
            $phone->setRelation('team', $team);
            $provisioner->deleteExtension($phone);
        } else {
            // An endpoint that only exists in Asterisk (legacy row).
            $pjsip->delete($pjsip->endpointId($team, $data['extension']));
            $provisioner->reloadPjsip();
        }

        return back();
    }

    /** @param  array<string, mixed>  $data */
    private function save(AsteriskProvisioner $provisioner, Team $team, array $data): void
    {
        try {
            $provisioner->saveExtension($team, $data['extension'], [
                'user_id' => isset($data['user_id']) ? (int) $data['user_id'] : null,
                'secret' => $data['password'] ?? null,
                'transport' => $data['transport'] ?? null,
                'allow' => $data['allow'] ?? null,
                'max_contacts' => isset($data['max_contacts']) ? (int) $data['max_contacts'] : null,
                'allow_outbound' => array_key_exists('allow_outbound', $data) ? (bool) $data['allow_outbound'] : true,
                'outbound_quota_minutes' => $data['outbound_quota_minutes'] ?? null,
            ]);
        } catch (RuntimeException $exception) {
            throw ValidationException::withMessages(['extension' => $exception->getMessage()]);
        }
    }
}
