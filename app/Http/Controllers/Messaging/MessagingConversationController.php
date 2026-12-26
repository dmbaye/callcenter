<?php

namespace App\Http\Controllers\Messaging;

use App\Enums\MessagingConversationStatus;
use App\Enums\MessagingDirection;
use App\Enums\MessagingMessageStatus;
use App\Enums\TeamPermission;
use App\Http\Controllers\Controller;
use App\Http\Requests\Messaging\ReplyMessagingConversationRequest;
use App\Http\Requests\Messaging\UpdateMessagingConversationRequest;
use App\Jobs\SendMessagingMessageJob;
use App\Models\CallSession;
use App\Models\CrmRecord;
use App\Models\MessagingConversation;
use App\Models\MessagingMessage;
use App\Models\Team;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class MessagingConversationController extends Controller
{
    private function ensureCanAccessConversation(
        Team $team,
        MessagingConversation $conversation,
    ): void {
        $user = request()->user();
        abort_unless($user?->hasTeamPermission($team, TeamPermission::ViewMessaging), 403);
        abort_unless($conversation->team_id === $team->id, 404);

        if (! $user->hasTeamPermission($team, TeamPermission::ManageMessaging)) {
            abort_unless((int) $conversation->assigned_to_user_id === (int) $user->id, 403);
        }
    }

    public function index(Team $currentTeam): Response
    {
        abort_unless(request()->user()?->hasTeamPermission($currentTeam, TeamPermission::ViewMessaging), 403);

        $conversationsQuery = $currentTeam->messagingConversations()
            ->with(['channel:id,name,type,provider', 'assignee:id,name', 'crmRecord:id,title'])
            ->latest('last_message_at')
            ->latest('id')
            ->limit(100);

        if (! request()->user()?->hasTeamPermission($currentTeam, TeamPermission::ManageMessaging)) {
            $conversationsQuery->where('assigned_to_user_id', request()->user()?->id);
        }

        $conversations = $conversationsQuery->get();

        $selected = null;
        $conversationId = request()->integer('conversation');

        if ($conversationId > 0) {
            $selectedQuery = $currentTeam->messagingConversations()
                ->with([
                    'channel:id,name,type,provider',
                    'assignee:id,name',
                    'crmRecord:id,title',
                    'messages' => fn ($query) => $query->with(['sender:id,name', 'attachments', 'replyTo:id,body,sender_type,direction,sender_user_id'])->oldest('sent_at')->oldest('id'),
                ]);

            if (! request()->user()?->hasTeamPermission($currentTeam, TeamPermission::ManageMessaging)) {
                $selectedQuery->where('assigned_to_user_id', request()->user()?->id);
            }

            $selected = $selectedQuery->find($conversationId);

            if ($selected) {
                $selected->forceFill(['unread_count' => 0])->save();
            }
        }

        return Inertia::render('messaging/Inbox', [
            'conversations' => $conversations,
            'conversation' => $selected,
            'members' => $currentTeam->members()->orderBy('name')->get(['users.id', 'users.name']),
            'statuses' => collect(MessagingConversationStatus::cases())->map(fn (MessagingConversationStatus $s) => ['value' => $s->value, 'label' => $s->label()])->values(),
        ]);
    }

    public function update(
        UpdateMessagingConversationRequest $request,
        Team $currentTeam,
        MessagingConversation $conversation,
    ): RedirectResponse {
        $this->ensureCanAccessConversation($currentTeam, $conversation);

        $data = $request->validated();
        if (($data['status'] ?? null) === MessagingConversationStatus::Closed->value) {
            $data['closed_at'] = now();
        }
        if (($data['status'] ?? null) && $data['status'] !== MessagingConversationStatus::Closed->value) {
            $data['closed_at'] = null;
        }

        $conversation->update($data);

        return back()->with('success', __('Conversation updated.'));
    }

    public function reply(
        ReplyMessagingConversationRequest $request,
        Team $currentTeam,
        MessagingConversation $conversation,
    ): RedirectResponse {
        $this->ensureCanAccessConversation($currentTeam, $conversation);

        $body = $request->validated('body');

        $message = $conversation->messages()->create([
            'team_id' => $currentTeam->id,
            'messaging_channel_id' => $conversation->messaging_channel_id,
            'direction' => MessagingDirection::Outbound,
            'sender_type' => 'agent',
            'sender_user_id' => $request->user()->id,
            'body' => $body,
            'status' => MessagingMessageStatus::Pending,
            'sent_at' => now(),
        ]);

        foreach ($request->file('attachments', []) as $file) {
            $path = $file->store('messaging/'.$currentTeam->id, 'public');
            $mime = $file->getMimeType();
            $type = match (true) {
                is_string($mime) && str_starts_with($mime, 'image/') => 'image',
                is_string($mime) && str_starts_with($mime, 'video/') => 'video',
                is_string($mime) && str_starts_with($mime, 'audio/') => 'audio',
                default => 'file',
            };

            $message->attachments()->create([
                'type' => $type,
                'storage_path' => $path,
                'mime_type' => $mime,
                'url' => null,
                'payload' => ['name' => $file->getClientOriginalName()],
            ]);
        }

        SendMessagingMessageJob::dispatch($message->id);

        $preview = $body;
        if (($preview === null || $preview === '') && $request->hasFile('attachments')) {
            $files = $request->file('attachments', []);
            $first = $files[0] ?? null;
            $mime = $first?->getMimeType();
            $preview = match (true) {
                is_string($mime) && str_starts_with($mime, 'image/') => '[Photo]',
                is_string($mime) && str_starts_with($mime, 'video/') => '[Video]',
                is_string($mime) && str_starts_with($mime, 'audio/') => '[Audio]',
                default => '[File]',
            };
        }

        $conversation->forceFill([
            'last_message_at' => now(),
            'last_message_preview' => mb_strimwidth((string) ($preview ?? ''), 0, 160, '…'),
            'status' => $conversation->status === MessagingConversationStatus::Closed ? MessagingConversationStatus::Open : $conversation->status,
        ])->save();

        return back()->with('success', __('Reply queued for sending.'));
    }

    public function updateMessage(
        Request $request,
        Team $currentTeam,
        MessagingConversation $conversation,
        MessagingMessage $message,
    ): RedirectResponse {
        $this->ensureCanAccessConversation($currentTeam, $conversation);
        abort_unless($message->messaging_conversation_id === $conversation->id, 404);
        abort_unless($message->direction === MessagingDirection::Outbound && $message->sender_user_id === $request->user()->id, 403);

        $validated = $request->validate([
            'body' => ['required', 'string', 'max:5000'],
        ]);

        $message->forceFill(['body' => $validated['body']])->save();
        $this->refreshConversationPreview($conversation);

        return back()->with('success', __('Message updated.'));
    }

    public function destroyMessage(
        Request $request,
        Team $currentTeam,
        MessagingConversation $conversation,
        MessagingMessage $message,
    ): RedirectResponse {
        $this->ensureCanAccessConversation($currentTeam, $conversation);
        abort_unless($message->messaging_conversation_id === $conversation->id, 404);
        abort_unless($message->direction === MessagingDirection::Outbound && $message->sender_user_id === $request->user()->id, 403);

        $message->delete();
        $this->refreshConversationPreview($conversation);

        return back()->with('success', __('Message deleted.'));
    }

    public function retryMessage(
        Request $request,
        Team $currentTeam,
        MessagingConversation $conversation,
        MessagingMessage $message,
    ): RedirectResponse {
        $this->ensureCanAccessConversation($currentTeam, $conversation);
        abort_unless($message->messaging_conversation_id === $conversation->id, 404);
        abort_unless($message->direction === MessagingDirection::Outbound, 403);
        abort_unless($message->sender_user_id === $request->user()->id || $request->user()?->hasTeamPermission($currentTeam, TeamPermission::ManageMessaging), 403);
        abort_unless(in_array($message->status?->value ?? (string) $message->status, ['pending', 'failed'], true), 422, __('Only pending or failed messages can be retried.'));

        $message->forceFill([
            'status' => MessagingMessageStatus::Pending,
            'error_message' => null,
        ])->save();

        SendMessagingMessageJob::dispatch($message->id);

        return back()->with('success', __('Message send retried.'));
    }

    private function refreshConversationPreview(
        MessagingConversation $conversation,
    ): void {
        $last = $conversation->messages()->latest('id')->first();
        $preview = $last?->body;
        if (($preview === null || $preview === '') && $last) {
            $type = $last->attachments()->value('type');
            $preview = match ($type) {
                'image' => '[Photo]',
                'video' => '[Video]',
                'audio' => '[Audio]',
                'file' => '[File]',
                default => $preview,
            };
        }

        $conversation->forceFill([
            'last_message_at' => $last?->sent_at ?? $last?->created_at,
            'last_message_preview' => mb_strimwidth((string) ($preview ?? ''), 0, 160, '…'),
        ])->save();
    }

    public function details(
        Team $currentTeam,
        MessagingConversation $conversation,
    ): JsonResponse {
        $this->ensureCanAccessConversation($currentTeam, $conversation);

        $conversation->loadMissing(['channel:id,name,type,provider', 'assignee:id,name', 'crmRecord.object:id,name', 'crmRecord.values.field:id,name,key']);

        $handle = trim((string) ($conversation->contact_handle ?? ''));
        $digits = preg_replace('/\D+/', '', $handle) ?: '';
        $phoneMatch = strlen($digits) >= 6 ? substr($digits, -8) : $digits;
        $email = filter_var($handle, FILTER_VALIDATE_EMAIL) ? strtolower($handle) : null;

        $crmRecord = $conversation->crmRecord;
        if (! $crmRecord && ($phoneMatch !== '' || $email)) {
            $crmRecord = CrmRecord::query()
                ->where('team_id', $currentTeam->id)
                ->whereHas('values', function ($query) use ($phoneMatch, $email): void {
                    $query->where(function ($q) use ($phoneMatch, $email): void {
                        if ($phoneMatch !== '') {
                            $q->where('value_string', 'like', '%'.$phoneMatch.'%')
                                ->orWhere('value_text', 'like', '%'.$phoneMatch.'%');
                        }
                        if ($email) {
                            $method = $phoneMatch !== '' ? 'orWhere' : 'where';
                            $q->{$method}('value_string', $email)
                                ->orWhere('value_text', $email);
                        }
                    });
                })
                ->with(['object:id,name', 'values.field:id,name,key'])
                ->latest('id')
                ->first();
        }

        $crm = null;
        if ($crmRecord) {
            $crmRecord->loadMissing(['object:id,name', 'values.field:id,name,key']);
            $values = $crmRecord->values
                ->map(fn ($value) => [
                    'label' => $value->field?->name ?? $value->field?->key ?? 'Field',
                    'value' => $value->value,
                ])
                ->filter(fn ($item) => filled($item['value']))
                ->take(8)
                ->values();

            $crm = [
                'id' => $crmRecord->id,
                'title' => $crmRecord->title,
                'object' => $crmRecord->object?->name,
                'url' => route('crm.records.show', ['current_team' => $currentTeam->slug, 'record' => $crmRecord->id]),
                'values' => $values,
            ];
        }

        $callsQuery = CallSession::query()->where('team_id', $currentTeam->id);

        if ($phoneMatch !== '' || $handle !== '') {
            $callsQuery->where(function ($query) use ($handle, $phoneMatch): void {
                if ($phoneMatch !== '') {
                    $query->where('caller', 'like', '%'.$phoneMatch.'%')
                        ->orWhere('callee', 'like', '%'.$phoneMatch.'%');
                }
                if ($handle !== '' && $handle !== $phoneMatch) {
                    $method = $phoneMatch !== '' ? 'orWhere' : 'where';
                    $query->{$method}('caller', 'like', '%'.$handle.'%')
                        ->orWhere('callee', 'like', '%'.$handle.'%');
                }
            });
        } else {
            $callsQuery->whereRaw('1 = 0');
        }

        $calls = [
            'total' => (clone $callsQuery)->count(),
            'answered' => (clone $callsQuery)->where('is_answered', true)->count(),
            'url' => route('calls', ['current_team' => $currentTeam->slug]),
            'last' => (clone $callsQuery)->latest('started_at')->first(['id', 'direction', 'status', 'started_at', 'duration_seconds', 'caller', 'callee']),
        ];

        return response()->json([
            'conversation' => [
                'id' => $conversation->id,
                'contact_name' => $conversation->contact_name,
                'contact_handle' => $conversation->contact_handle,
                'contact_external_id' => $conversation->contact_external_id,
                'status' => $conversation->status,
                'channel' => $conversation->channel?->only(['name', 'type', 'provider']),
                'assignee' => $conversation->assignee?->only(['id', 'name']),
            ],
            'crm' => $crm,
            'calls' => $calls,
        ]);
    }
}
