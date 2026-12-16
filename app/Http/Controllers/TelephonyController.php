<?php

namespace App\Http\Controllers;

use App\Models\Team;
use App\Services\AsteriskAmi;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class TelephonyController extends Controller
{
    public function activeCall(Request $request, Team $currentTeam, AsteriskAmi $ami): JsonResponse
    {
        $extension = $request->user()->phoneExtensionFor($currentTeam)?->extension;

        if (! $extension) {
            return response()->json(['active' => false]);
        }

        try {
            $channels = $ami->coreShowChannels();
            $active = $ami->findActiveChannel($channels, $extension, $currentTeam->asterisk_key);

            if ($active === null) {
                // Fallback: detect non-Up stale channel still present.
                $endpoint = $currentTeam->asterisk_key.'_'.preg_replace('/\D+/', '', $extension);
                $prefix = 'PJSIP/'.$endpoint.'-';
                foreach ($channels as $channel) {
                    $name = (string) ($channel['Channel'] ?? '');
                    if (str_starts_with($name, $prefix)) {
                        $active = ['channel' => $name, 'bridged_channel' => (string) ($channel['BridgedChannel'] ?? '')];
                        break;
                    }
                }
            }
        } catch (\Throwable) {
            return response()->json(['active' => false]);
        }

        if ($active === null) {
            return response()->json(['active' => false]);
        }

        $peer = $active['bridged_channel'] ?? '';
        $caller = null;

        if ($peer !== '') {
            foreach ($channels as $channel) {
                if (($channel['Channel'] ?? null) === $peer) {
                    $caller = $channel['CallerIDNum'] ?? $channel['ConnectedLineNum'] ?? $channel['CallerIDName'] ?? null;
                    if ($caller === '' || $caller === '<unknown>') {
                        $caller = $channel['CallerIDName'] ?? null;
                    }
                    break;
                }
            }
        }

        return response()->json([
            'active' => true,
            'caller' => $caller ?: null,
            'channel' => $active['channel'],
            'bridged_channel' => $peer ?: null,
        ]);
    }

    public function reconnect(Request $request, Team $currentTeam, AsteriskAmi $ami): JsonResponse
    {
        $user = $request->user();
        $extension = $user->phoneExtensionFor($currentTeam)?->extension;

        if (! $extension) {
            return response()->json(['ok' => false, 'error' => __('No extension assigned.')], 422);
        }

        try {
            $result = $ami->reconnectAgent($extension, $currentTeam->asterisk_key, $user->name ?: 'Reconnect');
        } catch (RuntimeException $exception) {
            return response()->json(['ok' => false, 'error' => $exception->getMessage()], 422);
        }

        return response()->json(['ok' => true, ...$result]);
    }

    public function sipLog(Request $request, Team $currentTeam): JsonResponse
    {
        $data = $request->validate([
            'level' => ['nullable', 'string', 'in:debug,info,warning,error'],
            'message' => ['required', 'string', 'max:2000'],
            'context' => ['nullable', 'array'],
        ]);

        $user = $request->user();
        $level = $data['level'] ?? 'info';
        $context = [
            'team_id' => $currentTeam->id,
            'team' => $currentTeam->slug,
            'user_id' => $user?->id,
            'extension' => $user?->phoneExtensionFor($currentTeam)?->extension,
        ];

        $extra = $data['context'] ?? [];
        foreach (array_slice($extra, 0, 20, true) as $key => $value) {
            if (is_scalar($value) || $value === null) {
                $context['ctx_'.preg_replace('/[^a-zA-Z0-9_]/', '_', (string) $key)] = $value;
            }
        }

        Log::channel('sip')->log($level, $data['message'], $context);

        return response()->json(['ok' => true]);
    }
}
