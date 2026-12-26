<?php

namespace App\Http\Middleware;

use App\Data\Plan;
use App\Enums\TeamPermission;
use App\Models\Team;
use App\Services\Telephony\CallStats;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Inertia\Middleware;
use Throwable;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            // Interface language (fr | en), see SetLocale.
            'locale' => app()->getLocale(),
            'auth' => [
                'user' => $user,
            ],
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
            'currentTeam' => fn () => $user?->currentTeam ? $user->toUserTeam($user->currentTeam) : null,
            'teams' => fn () => $user?->toUserTeams(includeCurrent: true) ?? [],
            'canCreateTeam' => fn () => $user?->ownedTeams()->exists() ?? false,
            // Shared on every page: the global softphone (AppLayout) registers from this.
            // An expired (read-only) team gets none, so no phone registers.
            'sipCredentials' => fn () => $user?->currentTeam && $user->currentTeam->hasUsableSubscription()
                ? $user->phoneExtensionFor($user->currentTeam)?->sipCredentials()
                : null,
            // The softphone skips the call outcome for calls with these (colleagues).
            'teamExtensions' => fn () => $user?->currentTeam
                ? $user->currentTeam->phoneExtensions()->pluck('extension')->map(fn ($e) => (string) $e)->values()->all()
                : [],
            'wrapUpOutcomes' => fn () => $user?->currentTeam?->wrapUpOutcomes() ?? Team::defaultWrapUpOutcomes(),
            'crmObjects' => fn () => $user?->currentTeam && ($user->currentTeam->crm_enabled ?? true)
                ? $user->currentTeam->crmObjects()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'slug', 'icon'])->map(fn ($o) => ['id' => $o->id, 'name' => $o->name, 'slug' => $o->slug, 'icon' => $o->icon])->values()->all()
                : [],
            'dialing' => [
                'countryCode' => (string) config('asterisk.campaigns.country_code', '223'),
                'nationalLength' => (int) config('asterisk.campaigns.national_length', 8),
            ],
            'phoneQuota' => fn () => $this->phoneQuota($request),
            'billing' => fn () => $user?->currentTeam ? $this->billing($user->currentTeam) : null,
            'unreadNotifications' => fn () => $user?->unreadNotifications()->count() ?? 0,
            'qaNotifications' => fn () => $this->qaNotifications($request),
            'messaging' => fn () => $this->messaging($request),
            'can' => fn () => $this->can($request),
            'presenceHeartbeat' => (int) config('asterisk.presence.heartbeat_interval', 60),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function qaNotifications(Request $request): array
    {
        $user = $request->user();
        $team = $user?->currentTeam;

        if ($user === null || $team === null) {
            return ['unread' => 0, 'recent' => []];
        }

        $query = $user->notifications()
            ->where('data->kind', 'qa_evaluation_failed')
            ->where('data->team_id', $team->id);

        $recent = (clone $query)
            ->latest()
            ->limit(5)
            ->get()
            ->map(fn ($notification) => [
                'id' => $notification->id,
                'read_at' => $notification->read_at?->toIso8601String(),
                'data' => $notification->data,
                'created_at' => $notification->created_at?->toIso8601String(),
            ])
            ->values()
            ->all();

        return [
            'unread' => (clone $query)->whereNull('read_at')->count(),
            'recent' => $recent,
        ];
    }

    /**
     * @return array{unread:int}
     */
    private function messaging(Request $request): array
    {
        $user = $request->user();
        $team = $user?->currentTeam;

        if ($user === null || $team === null) {
            return ['unread' => 0];
        }

        $query = $team->messagingConversations();
        if (! $user->hasTeamPermission($team, TeamPermission::ManageMessaging)) {
            $query->where('assigned_to_user_id', $user->id);
        }

        return [
            'unread' => (int) $query->sum('unread_count'),
        ];
    }

    /**
     * @return array<string, bool>
     */
    private function can(Request $request): array
    {
        $user = $request->user();
        $team = $user?->currentTeam;

        if ($user === null || $team === null) {
            return [];
        }

        return [
            'viewMessaging' => $user->hasTeamPermission($team, TeamPermission::ViewMessaging),
            'manageMessaging' => $user->hasTeamPermission($team, TeamPermission::ManageMessaging),
        ];
    }

    /**
     * @return array{limit_minutes:int,used_seconds:int,remaining_seconds:int,month:string}|null
     */
    private function phoneQuota(Request $request): ?array
    {
        $user = $request->user();
        $team = $user?->currentTeam;

        if ($user === null || $team === null || ! $team->hasUsableSubscription()) {
            return null;
        }

        $extension = $user->phoneExtensionFor($team);
        $limitMinutes = $extension?->outbound_quota_minutes;

        if ($extension === null || $limitMinutes === null) {
            return null;
        }

        $from = Carbon::now()->startOfMonth();
        $to = Carbon::now()->endOfMonth();

        try {
            $usedSeconds = app(CallStats::class)->outboundBillsec($team, $extension->extension, $from, $to, excludeCampaigns: true);
        } catch (Throwable) {
            $usedSeconds = 0;
        }

        $limitSeconds = max(0, ((int) $limitMinutes) * 60);

        return [
            'limit_minutes' => (int) $limitMinutes,
            'used_seconds' => max(0, $usedSeconds),
            'remaining_seconds' => max(0, $limitSeconds - max(0, $usedSeconds)),
            'month' => $from->format('Y-m'),
        ];
    }

    /**
     * Plan summary for navigation, banners and feature gates.
     *
     * @return array<string, mixed>|null
     */
    private function billing(Team $team): ?array
    {
        $subscription = $team->subscription;

        if ($subscription === null) {
            return null;
        }

        $state = $subscription->state();

        return [
            'plan' => $subscription->plan,
            'planName' => $subscription->planDetails()->name,
            'state' => $state->value,
            'stateLabel' => $state->label(),
            'onTrial' => $subscription->on_trial,
            'endsAt' => $subscription->ends_at->toIso8601String(),
            'features' => $subscription->planDetails()->features,
            'isFree' => $subscription->isFree(),
            // "Croissance, Pro et Corporate": for "included in …" hints next to locked features.
            'includedIn' => collect(['monitoring', 'campaigns', 'video', 'hd_video', 'full_hd_video', 'recording', 'call_recording', 'messaging'])
                ->mapWithKeys(fn (string $feature) => [$feature => Plan::namesWith($feature)])
                ->all(),
        ];
    }
}
