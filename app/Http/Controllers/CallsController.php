<?php

namespace App\Http\Controllers;

use App\Enums\TeamPermission;
use App\Models\CallOutcome;
use App\Models\CampaignAttempt;
use App\Models\QueueHour;
use App\Models\Team;
use App\Models\User;
use App\Services\AsteriskQueueMembers;
use App\Services\CallRecordings;
use App\Services\CallStats;
use App\Services\PlanLimits;
use App\Services\TeamAgents;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CallsController extends Controller
{
    public function index(Request $request, Team $currentTeam, AsteriskQueueMembers $members, TeamAgents $teamAgents, PlanLimits $limits, CallRecordings $recordings): Response
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:50'],
            'status' => ['nullable', 'in:ANSWERED,NO ANSWER,BUSY,FAILED,CONGESTION,SYSTEM'],
            'direction' => ['nullable', 'in:incoming,outgoing,internal'],
            'hours' => ['nullable', 'in:open,off'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'agent' => ['nullable', 'string', 'max:20'],
            'per_page' => ['nullable', 'integer', 'in:10,15,25,50'],
        ]);

        $user = $request->user();
        $team = $currentTeam;

        // Whoever may monitor agents (supervisor and up) sees every agent of the team; agents only themselves.
        $canViewTeam = $user->hasTeamPermission($team, TeamPermission::MonitorAgents);

        $agents = $canViewTeam
            ? $teamAgents->for($team)->map(fn (User $member) => [
                'name' => $member->name,
                'extension' => $member->phoneExtensionFor($team)->extension,
            ])->values()->all()
            : [];

        $extensions = $canViewTeam
            ? array_column($agents, 'extension')
            : array_values(array_filter([$user->phoneExtensionFor($team)?->extension]));

        if ($canViewTeam && ($filters['agent'] ?? null) && in_array($filters['agent'], $extensions, true)) {
            $extensions = [$filters['agent']];
        }

        $names = array_column($agents, 'name', 'extension');

        // Call history retention depends on the plan.
        $historyStart = $limits->historyStart($team);
        $prefix = 'PJSIP/'.$team->asterisk_key.'_';

        $campaignContext = (string) config('asterisk.campaigns.context', 'cc-campaign');
        $monitorContext = (string) config('asterisk.ami.monitor_context', 'supervisor-monitor');
        $monitorCallerId = (string) config('asterisk.ami.monitor_caller_id', 'Supervisor Monitor');

        $calls = $members->connection()->table('cdr')
            ->where(function ($q) use ($team, $prefix) {
                $q->where('accountcode', $team->asterisk_key)
                    ->orWhere('channel', 'like', $prefix.'%')
                    ->orWhere('dstchannel', 'like', $prefix.'%');
            })
            ->where(function ($q) use ($monitorContext) {
                $q->whereNull('dcontext')->orWhere('dcontext', '!=', $monitorContext);
            })
            ->whereRaw("COALESCE(clid, '') NOT LIKE ?", ['%'.addcslashes($monitorCallerId, '%_\\').'%'])
            // Only calls that involve one of the visible agents; none visible = no calls.
            // Campaign customer legs (progressive/power) may not contain the agent endpoint,
            // so supervisors/admins also see team campaign-context rows.
            ->where(function ($q) use ($extensions, $prefix, $team, $canViewTeam) {
                if ($extensions === []) {
                    $q->whereRaw('1 = 0');

                    return;
                }

                foreach ($extensions as $extension) {
                    $q->orWhere('channel', 'like', "{$prefix}{$extension}-%")
                        ->orWhere('dstchannel', 'like', "{$prefix}{$extension}-%");
                }

                if ($canViewTeam) {
                    $q->orWhere('accountcode', $team->asterisk_key);
                }
            })
            ->when($filters['search'] ?? null, function ($q, $v) {
                $like = '%'.strtolower(addcslashes($v, '%_\\')).'%';

                $q->where(fn ($q) => $q
                    ->whereRaw("LOWER(src) LIKE ? ESCAPE '\\'", [$like])
                    ->orWhereRaw("LOWER(dst) LIKE ? ESCAPE '\\'", [$like]));
            })
            ->when($filters['direction'] ?? null, function ($q, string $direction) use ($prefix, $campaignContext) {
                $internal = fn ($q) => $q->where('channel', 'like', $prefix.'%')
                    ->where('dstchannel', 'like', $prefix.'%');

                $campaign = fn ($q) => $q->where('dcontext', $campaignContext);
                $agentOriginated = fn ($q) => $q->where('channel', 'like', $prefix.'%');
                $incoming = fn ($q) => $q->whereNot($internal)
                    ->whereNot($campaign)
                    ->whereNot($agentOriginated);

                match ($direction) {
                    'internal' => $q->where($internal),
                    'incoming' => $q->where($incoming),
                    'outgoing' => $q->whereNot($internal)->whereNot($incoming),
                    default => null,
                };
            })
            ->when($historyStart, fn ($q, $v) => $q->where('start', '>=', $v))
            ->when($filters['status'] ?? null, function ($q, string $status) use ($prefix, $campaignContext) {
                $internal = fn ($q) => $q->where('channel', 'like', $prefix.'%')
                    ->where('dstchannel', 'like', $prefix.'%');
                $campaign = fn ($q) => $q->where('dcontext', $campaignContext);
                $agentOriginated = fn ($q) => $q->where('channel', 'like', $prefix.'%');
                $agentAnswered = fn ($q) => $q->where('dstchannel', 'like', $prefix.'%')
                    ->where('channel', 'not like', $prefix.'%');
                $systemAnswered = fn ($q) => $q->where('disposition', 'ANSWERED')
                    ->whereNot($internal)
                    ->whereNot($campaign)
                    ->whereNot($agentOriginated)
                    ->whereNot($agentAnswered);

                match ($status) {
                    'SYSTEM' => $q->where($systemAnswered),
                    'ANSWERED' => $q->where('disposition', 'ANSWERED')->whereNot($systemAnswered),
                    default => $q->where('disposition', $status),
                };
            })
            ->when($filters['hours'] ?? null, fn ($q, string $hours) => $this->applyHoursFilter($q, $team, $hours))
            ->when($filters['from'] ?? null, fn ($q, $v) => $q->where('start', '>=', Carbon::parse($v)->startOfDay()))
            ->when($filters['to'] ?? null, fn ($q, $v) => $q->where('start', '<', Carbon::parse($v)->addDay()->startOfDay()))
            ->orderByDesc('start')
            ->paginate((int) ($filters['per_page'] ?? 10))
            ->withQueryString();

        // Recordings of the calls on this page (uploaded by Asterisk after each recorded call).
        $recorded = $recordings->forCdrRows($team, $calls->items());

        $agentChannel = '#^PJSIP/'.preg_quote($team->asterisk_key, '#').'_(\d{2,20})-#';

        $campaignAttempts = collect();
        $campaignRows = collect($calls->items())->filter(fn ($call) => ($call->dcontext ?? '') === $campaignContext);
        if ($campaignRows->isNotEmpty()) {
            $windowStart = Carbon::parse($campaignRows->min('start'))->subMinutes(10);
            $windowEnd = Carbon::parse($campaignRows->max('start'))->addMinutes(10);
            $campaignAttempts = CampaignAttempt::query()
                ->where('team_id', $team->id)
                ->whereNotNull('result')
                ->whereBetween('created_at', [$windowStart, $windowEnd])
                ->get(['id', 'phone', 'user_id', 'result', 'created_at']);
        }

        $calls = $calls
            ->through(function ($call) use ($extensions, $names, $prefix, $recorded, $team, $agentChannel, $campaignContext, $campaignAttempts) {
                $legs = $call->channel.' '.$call->dstchannel;
                $agent = collect($extensions)->first(fn ($e) => str_contains($legs, $prefix.$e.'-'));
                $recording = $recorded[(string) $call->uniqueid] ?? null;
                $internal = CallStats::isInternalEndpointCall($team, (string) $call->channel, (string) $call->dstchannel);
                $agentOnDst = preg_match($agentChannel, (string) $call->dstchannel) === 1;
                $agentOnSrc = preg_match($agentChannel, (string) $call->channel) === 1;
                $isCampaign = ($call->dcontext ?? '') === $campaignContext;
                $direction = match (true) {
                    $internal => 'internal',
                    $isCampaign => 'outgoing',
                    $agentOnDst => 'incoming',
                    $agentOnSrc => 'outgoing',
                    default => 'incoming',
                };

                $agentAnswered = $agentOnDst;
                $displayDisposition = (string) $call->disposition;
                if ($direction === 'incoming' && ! $agentAnswered && $displayDisposition === 'ANSWERED') {
                    $displayDisposition = 'SYSTEM';
                }

                $call->agent = $agent;
                $call->agent_name = $agent ? ($names[$agent] ?? null) : null;
                $call->internal = $internal;
                $call->direction = $direction;
                $call->disposition = $displayDisposition;
                $call->number = match ($direction) {
                    'outgoing' => $isCampaign ? (string) $call->src : (string) $call->dst,
                    default => (string) $call->src,
                };

                if (($call->dcontext ?? '') === $campaignContext && $campaignAttempts->isNotEmpty()) {
                    $callStart = Carbon::parse((string) $call->start);
                    $attempt = $campaignAttempts
                        ->filter(fn ($attempt) => $attempt->phone === (string) $call->src || $attempt->phone === (string) $call->dst)
                        ->sortBy(fn ($attempt) => abs($attempt->created_at->diffInSeconds($callStart)))
                        ->first();

                    if ($attempt?->result) {
                        $call->campaign_result = $attempt->result->value;
                        $call->campaign_result_label = $attempt->result->label();
                    }
                }
                $call->recording = $recording ? [
                    'url' => route('calls.recordings.show', [$team, $recording]),
                    'duration' => $recording->duration,
                ] : null;

                return $call;
            })
            ->withQueryString();

        return Inertia::render('calls/Index', [
            'calls' => $calls,
            'filters' => $filters,
            'agents' => $agents,
            'canViewTeam' => $canViewTeam,
            'historyMonths' => $limits->limits($team)['history_months'],
            'outcomes' => CallOutcome::query()
                ->where('team_id', $team->id)
                ->when(! $canViewTeam, fn ($q) => $q->where('user_id', $user->id))
                ->latest('started_at')
                ->paginate((int) ($filters['per_page'] ?? 10), pageName: 'outcomes_page')
                ->withQueryString(),
        ]);
    }

    public function export(Request $request, Team $currentTeam, AsteriskQueueMembers $members, TeamAgents $teamAgents, PlanLimits $limits): StreamedResponse
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:50'],
            'status' => ['nullable', 'in:ANSWERED,NO ANSWER,BUSY,FAILED,CONGESTION,SYSTEM'],
            'direction' => ['nullable', 'in:incoming,outgoing,internal'],
            'hours' => ['nullable', 'in:open,off'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'agent' => ['nullable', 'string', 'max:20'],
            'format' => ['nullable', 'in:csv,xlsx'],
        ]);

        $user = $request->user();
        $team = $currentTeam;
        $canViewTeam = $user->hasTeamPermission($team, TeamPermission::MonitorAgents);

        $agents = $canViewTeam
            ? $teamAgents->for($team)->map(fn (User $member) => [
                'name' => $member->name,
                'extension' => $member->phoneExtensionFor($team)->extension,
            ])->values()->all()
            : [];

        $extensions = $canViewTeam
            ? array_column($agents, 'extension')
            : array_values(array_filter([$user->phoneExtensionFor($team)?->extension]));

        if ($canViewTeam && ($filters['agent'] ?? null) && in_array($filters['agent'], $extensions, true)) {
            $extensions = [$filters['agent']];
        }

        $names = array_column($agents, 'name', 'extension');
        $historyStart = $limits->historyStart($team);
        $prefix = 'PJSIP/'.$team->asterisk_key.'_';
        $campaignContext = (string) config('asterisk.campaigns.context', 'cc-campaign');
        $monitorContext = (string) config('asterisk.ami.monitor_context', 'supervisor-monitor');
        $monitorCallerId = (string) config('asterisk.ami.monitor_caller_id', 'Supervisor Monitor');

        $rows = $members->connection()->table('cdr')
            ->where(function ($q) use ($team, $prefix) {
                $q->where('accountcode', $team->asterisk_key)
                    ->orWhere('channel', 'like', $prefix.'%')
                    ->orWhere('dstchannel', 'like', $prefix.'%');
            })
            ->where(function ($q) use ($monitorContext) {
                $q->whereNull('dcontext')->orWhere('dcontext', '!=', $monitorContext);
            })
            ->whereRaw("COALESCE(clid, '') NOT LIKE ?", ['%'.addcslashes($monitorCallerId, '%_\\').'%'])
            ->where(function ($q) use ($extensions, $prefix, $team, $canViewTeam) {
                if ($extensions === []) {
                    $q->whereRaw('1 = 0');

                    return;
                }

                foreach ($extensions as $extension) {
                    $q->orWhere('channel', 'like', "{$prefix}{$extension}-%")
                        ->orWhere('dstchannel', 'like', "{$prefix}{$extension}-%");
                }

                if ($canViewTeam) {
                    $q->orWhere('accountcode', $team->asterisk_key);
                }
            })
            ->when($filters['search'] ?? null, function ($q, $v) {
                $like = '%'.strtolower(addcslashes($v, '%_\\')).'%';

                $q->where(fn ($q) => $q
                    ->whereRaw("LOWER(src) LIKE ? ESCAPE '\\'", [$like])
                    ->orWhereRaw("LOWER(dst) LIKE ? ESCAPE '\\'", [$like]));
            })
            ->when($filters['direction'] ?? null, function ($q, string $direction) use ($prefix, $campaignContext) {
                $internal = fn ($q) => $q->where('channel', 'like', $prefix.'%')
                    ->where('dstchannel', 'like', $prefix.'%');

                $campaign = fn ($q) => $q->where('dcontext', $campaignContext);
                $agentOriginated = fn ($q) => $q->where('channel', 'like', $prefix.'%');
                $incoming = fn ($q) => $q->whereNot($internal)
                    ->whereNot($campaign)
                    ->whereNot($agentOriginated);

                match ($direction) {
                    'internal' => $q->where($internal),
                    'incoming' => $q->where($incoming),
                    'outgoing' => $q->whereNot($internal)->whereNot($incoming),
                    default => null,
                };
            })
            ->when($historyStart, fn ($q, $v) => $q->where('start', '>=', $v))
            ->when($filters['status'] ?? null, function ($q, string $status) use ($prefix, $campaignContext) {
                $internal = fn ($q) => $q->where('channel', 'like', $prefix.'%')
                    ->where('dstchannel', 'like', $prefix.'%');
                $campaign = fn ($q) => $q->where('dcontext', $campaignContext);
                $agentOriginated = fn ($q) => $q->where('channel', 'like', $prefix.'%');
                $agentAnswered = fn ($q) => $q->where('dstchannel', 'like', $prefix.'%')
                    ->where('channel', 'not like', $prefix.'%');
                $systemAnswered = fn ($q) => $q->where('disposition', 'ANSWERED')
                    ->whereNot($internal)
                    ->whereNot($campaign)
                    ->whereNot($agentOriginated)
                    ->whereNot($agentAnswered);

                match ($status) {
                    'SYSTEM' => $q->where($systemAnswered),
                    'ANSWERED' => $q->where('disposition', 'ANSWERED')->whereNot($systemAnswered),
                    default => $q->where('disposition', $status),
                };
            })
            ->when($filters['hours'] ?? null, fn ($q, string $hours) => $this->applyHoursFilter($q, $team, $hours))
            ->when($filters['from'] ?? null, fn ($q, $v) => $q->where('start', '>=', Carbon::parse($v)->startOfDay()))
            ->when($filters['to'] ?? null, fn ($q, $v) => $q->where('start', '<', Carbon::parse($v)->addDay()->startOfDay()))
            ->orderByDesc('start')
            ->limit(10000)
            ->get();

        $agentChannel = '#^PJSIP/'.preg_quote($team->asterisk_key, '#').'_(\d{2,20})-#';
        $exportRows = $rows->map(function ($call) use ($extensions, $names, $prefix, $team, $agentChannel, $campaignContext) {
            $legs = $call->channel.' '.$call->dstchannel;
            $agent = collect($extensions)->first(fn ($e) => str_contains($legs, $prefix.$e.'-'));
            $internal = CallStats::isInternalEndpointCall($team, (string) $call->channel, (string) $call->dstchannel);
            $agentOnDst = preg_match($agentChannel, (string) $call->dstchannel) === 1;
            $agentOnSrc = preg_match($agentChannel, (string) $call->channel) === 1;
            $isCampaign = ($call->dcontext ?? '') === $campaignContext;
            $direction = match (true) {
                $internal => 'internal',
                $isCampaign => 'outgoing',
                $agentOnDst => 'incoming',
                $agentOnSrc => 'outgoing',
                default => 'incoming',
            };

            $number = match ($direction) {
                'outgoing' => $isCampaign ? (string) $call->src : (string) $call->dst,
                default => (string) $call->src,
            };

            $directionLabel = match ($direction) {
                'incoming' => __('Entrant'),
                'outgoing' => __('Sortant'),
                'internal' => __('Interne'),
                default => $direction,
            };

            $agentAnswered = $agentOnDst;
            $disposition = (string) $call->disposition;
            if ($direction === 'incoming' && ! $agentAnswered && $disposition === 'ANSWERED') {
                $disposition = 'SYSTEM';
            }

            $statusLabel = match ($disposition) {
                'ANSWERED' => __('Répondu'),
                'NO ANSWER' => __('Sans réponse'),
                'BUSY' => __('Occupé'),
                'FAILED' => __('Échoué'),
                'CONGESTION' => __('Erreur réseau'),
                'SYSTEM' => __('Système (IVR/hors horaires)'),
                default => $disposition,
            };

            return [
                (string) $call->start,
                $agent ? ($names[$agent] ?? $agent) : '',
                $number,
                $directionLabel,
                $statusLabel,
                (string) ((int) $call->billsec),
                (string) ((int) $call->duration),
            ];
        })->all();

        $headings = [__('Date'), __('Agent'), __('Numéro'), __('Direction'), __('Statut'), __('Durée de conversation (s)'), __('Durée (s)')];
        $format = $filters['format'] ?? 'csv';
        $filename = 'call-history-'.now()->format('Ymd-His').'.'.$format;

        if ($format === 'xlsx') {
            return $this->exportXlsx($headings, $exportRows, $filename);
        }

        return response()->streamDownload(function () use ($headings, $exportRows): void {
            $out = fopen('php://output', 'w');
            fputcsv($out, $headings);
            foreach ($exportRows as $row) {
                fputcsv($out, $row);
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function applyHoursFilter($q, Team $team, string $hours): void
    {
        $windows = QueueHour::query()
            ->whereHas('queue', fn ($query) => $query->where('team_id', $team->id))
            ->get(['weekday', 'opens_at', 'closes_at']);

        if ($windows->isEmpty()) {
            return;
        }

        // QueueHour weekday: 0=Mon..6=Sun. Postgres DOW: 0=Sun..6=Sat.
        $open = function ($query) use ($windows): void {
            foreach ($windows as $index => $window) {
                $method = $index === 0 ? 'where' : 'orWhere';
                $query->{$method}(function ($q) use ($window): void {
                    $q->whereRaw('((EXTRACT(DOW FROM start::timestamp)::int + 6) % 7) = ?', [(int) $window->weekday])
                        ->whereRaw('start::time >= ?::time', [(string) $window->opens_at])
                        ->whereRaw('start::time < ?::time', [(string) $window->closes_at]);
                });
            }
        };

        if ($hours === 'off') {
            $q->whereNot($open);
        } else {
            $q->where($open);
        }
    }

    /**
     * @param  list<string>  $headings
     * @param  list<list<string>>  $rows
     */
    private function exportXlsx(array $headings, array $rows, string $filename): StreamedResponse
    {
        $escape = fn (string $v): string => htmlspecialchars($v, ENT_XML1 | ENT_COMPAT, 'UTF-8');
        $allRows = array_merge([$headings], $rows);
        $sheetRows = '';
        foreach ($allRows as $i => $row) {
            $sheetRows .= '<row r="'.($i + 1).'">';
            foreach (array_values($row) as $j => $value) {
                $col = '';
                $n = $j + 1;
                while ($n > 0) {
                    $n--;
                    $col = chr(65 + ($n % 26)).$col;
                    $n = intdiv($n, 26);
                }
                $sheetRows .= '<c r="'.$col.($i + 1).'" t="inlineStr"><is><t>'.$escape((string) $value).'</t></is></c>';
            }
            $sheetRows .= '</row>';
        }

        $sheet = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>'
            .$sheetRows.'</sheetData></worksheet>';

        $contentTypes = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .'<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            .'</Types>';

        $rels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            .'</Relationships>';

        $workbook = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<sheets><sheet name="Calls" sheetId="1" r:id="rId1"/></sheets></workbook>';

        $workbookRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            .'</Relationships>';

        $tmp = tempnam(sys_get_temp_dir(), 'xlsx');
        $zip = new \ZipArchive;
        $zip->open($tmp, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
        $zip->addFromString('[Content_Types].xml', $contentTypes);
        $zip->addFromString('_rels/.rels', $rels);
        $zip->addFromString('xl/workbook.xml', $workbook);
        $zip->addFromString('xl/_rels/workbook.xml.rels', $workbookRels);
        $zip->addFromString('xl/worksheets/sheet1.xml', $sheet);
        $zip->close();

        return response()->streamDownload(function () use ($tmp): void {
            readfile($tmp);
            @unlink($tmp);
        }, $filename, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }
}
