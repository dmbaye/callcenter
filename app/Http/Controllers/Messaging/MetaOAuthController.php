<?php

namespace App\Http\Controllers\Messaging;

use App\Enums\MessagingChannelType;
use App\Enums\MessagingProvider;
use App\Enums\TeamPermission;
use App\Http\Controllers\Controller;
use App\Models\MessagingChannel;
use App\Models\Team;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Inertia\Inertia;
use Inertia\Response;

class MetaOAuthController extends Controller
{
    public function redirect(
        Request $request,
        Team $currentTeam,
    ): RedirectResponse {
        abort_unless($request->user()?->hasTeamPermission($currentTeam, TeamPermission::ManageMessaging), 403);

        $appId = config('services.meta.app_id');
        $appSecret = config('services.meta.app_secret');
        if (! is_string($appId) || $appId === '' || ! is_string($appSecret) || $appSecret === '') {
            return redirect()->route('messaging.channels.index', ['current_team' => $currentTeam->slug])
                ->with('error', __('META_APP_ID and META_APP_SECRET must be configured before connecting Meta.'));
        }

        $state = Crypt::encryptString(json_encode([
            'team_id' => $currentTeam->id,
            'user_id' => $request->user()->id,
            'ts' => now()->timestamp,
        ]));

        $scopes = (string) config('services.meta.oauth_scopes', 'pages_show_list,pages_messaging,pages_manage_metadata,business_management');

        $query = http_build_query([
            'client_id' => $appId,
            'redirect_uri' => route('messaging.meta.callback'),
            'state' => $state,
            'scope' => $scopes,
            'response_type' => 'code',
        ]);

        $version = config('services.meta.graph_version', 'v27.0');

        return redirect("https://www.facebook.com/{$version}/dialog/oauth?{$query}");
    }

    public function callback(Request $request): RedirectResponse
    {
        if ($request->filled('error') || $request->filled('error_message')) {
            $message = $request->string('error_message')->toString() ?: $request->string('error_reason')->toString() ?: $request->string('error')->toString();
            $state = $request->string('state')->toString();

            if ($state !== '') {
                try {
                    $payload = json_decode(Crypt::decryptString($state), true);
                    if (is_array($payload) && isset($payload['team_id'])) {
                        $team = Team::query()->find($payload['team_id']);
                        if ($team) {
                            return redirect()->route('messaging.channels.index', ['current_team' => $team->slug])
                                ->with('error', $message ?: __('Meta connection failed.'));
                        }
                    }
                } catch (\Throwable) {
                    // fall through
                }
            }

            return redirect('/')->with('error', $message ?: __('Meta connection failed.'));
        }

        $state = $request->string('state')->toString();
        $code = $request->string('code')->toString();
        abort_if($state === '' || $code === '', 400, 'Missing OAuth state/code.');

        $payload = json_decode(Crypt::decryptString($state), true);
        abort_unless(is_array($payload) && isset($payload['team_id'], $payload['user_id']), 400, 'Invalid OAuth state.');

        $team = Team::query()->findOrFail((int) $payload['team_id']);
        $user = $team->members()->where('users.id', (int) $payload['user_id'])->firstOrFail();
        abort_unless($user->hasTeamPermission($team, TeamPermission::ManageMessaging), 403);

        $version = config('services.meta.graph_version', 'v27.0');

        $tokenResponse = Http::get("https://graph.facebook.com/{$version}/oauth/access_token", [
            'client_id' => config('services.meta.app_id'),
            'client_secret' => config('services.meta.app_secret'),
            'redirect_uri' => route('messaging.meta.callback'),
            'code' => $code,
        ]);

        if ($tokenResponse->failed()) {
            $message = $tokenResponse->json('error.message') ?: 'Meta token exchange failed.';
            if ($team) {
                return redirect()->route('messaging.channels.index', ['current_team' => $team->slug])->with('error', $message);
            }

            return redirect('/')->with('error', $message);
        }

        $accessToken = (string) ($tokenResponse->json('access_token') ?? '');
        if ($accessToken === '') {
            $message = 'No access token returned by Meta.';
            if ($team) {
                return redirect()->route('messaging.channels.index', ['current_team' => $team->slug])->with('error', $message);
            }

            return redirect('/')->with('error', $message);
        }

        $pagesResponse = Http::get("https://graph.facebook.com/{$version}/me/accounts", [
            'fields' => 'id,name,access_token,instagram_business_account{id,username}',
            'access_token' => $accessToken,
        ]);

        if ($pagesResponse->failed()) {
            $message = $pagesResponse->json('error.message') ?: 'Could not load Meta pages.';

            return redirect()->route('messaging.channels.index', ['current_team' => $team->slug])->with('error', $message);
        }

        $pages = $pagesResponse->json('data');

        $whatsappAccounts = [];
        $waError = null;

        $businessesResponse = Http::get("https://graph.facebook.com/{$version}/me/businesses", [
            'fields' => 'id,name,owned_whatsapp_business_accounts{id,name,phone_numbers{id,display_phone_number,verified_name}},client_whatsapp_business_accounts{id,name,phone_numbers{id,display_phone_number,verified_name}}',
            'access_token' => $accessToken,
        ]);

        if ($businessesResponse->successful()) {
            foreach (($businessesResponse->json('data') ?? []) as $business) {
                foreach ((Arr::get($business, 'owned_whatsapp_business_accounts.data') ?? []) as $account) {
                    $whatsappAccounts[] = $account;
                }
                foreach ((Arr::get($business, 'client_whatsapp_business_accounts.data') ?? []) as $account) {
                    $whatsappAccounts[] = $account;
                }
            }
        } else {
            $waError = $businessesResponse->json('error');
        }

        // Fallback for tokens where the direct edge is available.
        if ($whatsappAccounts === []) {
            $waResponse = Http::get("https://graph.facebook.com/{$version}/me/whatsapp_business_accounts", [
                'fields' => 'id,name,phone_numbers{id,display_phone_number,verified_name}',
                'access_token' => $accessToken,
            ]);
            if ($waResponse->successful()) {
                $whatsappAccounts = $waResponse->json('data') ?? [];
            } elseif ($waError === null) {
                $waError = $waResponse->json('error');
            }
        }

        $debug = [
            'pages_count' => is_array($pages) ? count($pages) : 0,
            'raw_keys' => array_keys((array) $pagesResponse->json()),
            'error' => $pagesResponse->json('error'),
            'whatsapp_count' => is_array($whatsappAccounts) ? count($whatsappAccounts) : 0,
            'whatsapp_error' => $waError,
        ];

        session([
            'meta_oauth_team_id' => $team->id,
            'meta_oauth_user_id' => $user->id,
            'meta_oauth_pages' => $pages,
            'meta_oauth_whatsapp_accounts' => $whatsappAccounts,
            'meta_oauth_access_token' => $accessToken,
            'meta_oauth_debug' => $debug,
        ]);

        return redirect()->route('messaging.meta.select', ['current_team' => $team->slug]);
    }

    public function select(
        Request $request,
        Team $currentTeam,
    ): Response|RedirectResponse {
        abort_unless($request->user()?->hasTeamPermission($currentTeam, TeamPermission::ManageMessaging), 403);
        abort_unless((int) session('meta_oauth_team_id') === $currentTeam->id, 403);

        $pages = session('meta_oauth_pages', []);

        return Inertia::render('messaging/MetaSelect', [
            'pages' => $pages,
            'whatsappAccounts' => session('meta_oauth_whatsapp_accounts', []),
            'debug' => session('meta_oauth_debug'),
        ]);
    }

    public function connect(
        Request $request,
        Team $currentTeam,
    ): RedirectResponse {
        abort_unless($request->user()?->hasTeamPermission($currentTeam, TeamPermission::ManageMessaging), 403);
        abort_unless((int) session('meta_oauth_team_id') === $currentTeam->id, 403);

        $data = $request->validate([
            'page_id' => ['required', 'string'],
            'page_name' => ['required', 'string'],
            'page_access_token' => ['required', 'string'],
            'instagram_id' => ['nullable', 'string'],
            'instagram_username' => ['nullable', 'string'],
            'connect_instagram' => ['nullable', 'boolean'],
        ]);

        MessagingChannel::query()->updateOrCreate(
            [
                'team_id' => $currentTeam->id,
                'provider' => MessagingProvider::Meta,
                'type' => MessagingChannelType::FacebookPage,
                'external_id' => $data['page_id'],
            ],
            [
                'name' => $data['page_name'],
                'access_token' => $data['page_access_token'],
                'status' => 'active',
                'last_synced_at' => now(),
            ]
        );

        $version = config('services.meta.graph_version', 'v27.0');
        Http::post("https://graph.facebook.com/{$version}/{$data['page_id']}/subscribed_apps", [
            'subscribed_fields' => 'messages,messaging_postbacks,message_deliveries,message_reads,message_echoes',
            'access_token' => $data['page_access_token'],
        ]);

        if (! empty($data['connect_instagram']) && ! empty($data['instagram_id'])) {
            MessagingChannel::query()->updateOrCreate(
                [
                    'team_id' => $currentTeam->id,
                    'provider' => MessagingProvider::Meta,
                    'type' => MessagingChannelType::Instagram,
                    'external_id' => $data['instagram_id'],
                ],
                [
                    'name' => $data['instagram_username'] ?: ($data['page_name'].' Instagram'),
                    'access_token' => $data['page_access_token'],
                    'status' => 'active',
                    'last_synced_at' => now(),
                ]
            );

            Http::post("https://graph.facebook.com/{$version}/{$data['instagram_id']}/subscribed_apps", [
                'subscribed_fields' => 'messages,messaging_postbacks,message_deliveries,message_reads',
                'access_token' => $data['page_access_token'],
            ]);
        }

        return redirect()->route('messaging.channels.index', ['current_team' => $currentTeam->slug])
            ->with('success', __('Meta channel connected.'));
    }

    public function connectWhatsApp(
        Request $request,
        Team $currentTeam,
    ): RedirectResponse {
        abort_unless($request->user()?->hasTeamPermission($currentTeam, TeamPermission::ManageMessaging), 403);
        abort_unless((int) session('meta_oauth_team_id') === $currentTeam->id, 403);

        $data = $request->validate([
            'phone_number_id' => ['required', 'string'],
            'display_phone_number' => ['nullable', 'string'],
            'verified_name' => ['nullable', 'string'],
        ]);

        $accessToken = session('meta_oauth_access_token');
        abort_unless(is_string($accessToken) && $accessToken !== '', 400, 'Missing Meta access token. Reconnect.');

        MessagingChannel::query()->updateOrCreate(
            [
                'team_id' => $currentTeam->id,
                'provider' => MessagingProvider::Meta,
                'type' => MessagingChannelType::WhatsApp,
                'external_id' => $data['phone_number_id'],
            ],
            [
                'name' => $data['verified_name'] ?: ($data['display_phone_number'] ?: 'WhatsApp'),
                'access_token' => $accessToken,
                'status' => 'active',
                'last_synced_at' => now(),
                'meta' => ['display_phone_number' => $data['display_phone_number'] ?? null],
            ]
        );

        return redirect()->route('messaging.channels.index', ['current_team' => $currentTeam->slug])
            ->with('success', __('WhatsApp channel connected.'));
    }
}
