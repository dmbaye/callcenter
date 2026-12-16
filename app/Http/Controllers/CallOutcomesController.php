<?php

namespace App\Http\Controllers;

use App\Enums\TeamPermission;
use App\Models\CallOutcome;
use App\Models\CrmActivity;
use App\Models\CrmRecord;
use App\Models\Team;
use App\Services\Crm\CrmRecordService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CallOutcomesController extends Controller
{
    public function index(Request $request, Team $currentTeam): Response
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:50'],
            'outcome' => ['nullable', 'string', 'max:60'],
            'direction' => ['nullable', 'in:inbound,outbound'],
            'per_page' => ['nullable', 'integer', 'in:10,15,25,50'],
        ]);

        $canViewTeam = $request->user()->hasTeamPermission($currentTeam, TeamPermission::MonitorAgents);

        $outcomes = CallOutcome::query()
            ->where('team_id', $currentTeam->id)
            ->with('user:id,name')
            ->when(! $canViewTeam, fn ($q) => $q->where('user_id', $request->user()->id))
            ->when($filters['search'] ?? null, function ($q, $v) {
                $like = '%'.strtolower(addcslashes($v, '%_\\')).'%';
                $q->where(fn ($qq) => $qq->whereRaw("LOWER(caller) LIKE ? ESCAPE '\\'", [$like])->orWhereRaw("LOWER(COALESCE(notes,'')) LIKE ? ESCAPE '\\'", [$like]));
            })
            ->when($filters['outcome'] ?? null, fn ($q, $v) => $q->where('outcome', $v))
            ->when($filters['direction'] ?? null, fn ($q, $v) => $q->where('direction', $v))
            ->latest('started_at')
            ->paginate((int) ($filters['per_page'] ?? 10))
            ->through(fn ($o) => [
                'id' => $o->id,
                'caller' => $o->caller,
                'direction' => $o->direction,
                'started_at' => $o->started_at?->toIso8601String(),
                'ended_at' => $o->ended_at?->toIso8601String(),
                'duration' => $o->duration,
                'outcome' => $o->outcome,
                'notes' => $o->notes,
                'user_name' => $o->user?->name,
                'user_id' => $o->user_id,
            ])
            ->withQueryString();

        return Inertia::render('calls/Outcomes', [
            'outcomes' => $outcomes,
            'filters' => $filters,
            'outcomeOptions' => collect($currentTeam->wrapUpOutcomes())->map(fn ($o) => ['value' => $o['value'], 'label' => __($o['label'])])->values(),
            'canViewTeam' => $canViewTeam,
        ]);
    }

    /**
     * Store (or replace, on the natural key) a call outcome in the team.
     *
     * The same call answered twice — e.g. an agent saves a wrap-up,
     * then reopens and corrects it — must not create duplicates.
     */
    public function store(Request $request, Team $currentTeam): RedirectResponse
    {
        $data = $this->validated($request, $currentTeam);

        $outcome = $request->user()->callOutcomes()->updateOrCreate(
            [
                'team_id' => $currentTeam->id,
                'caller' => $data['caller'],
                'started_at' => $data['started_at'],
            ],
            $data,
        );

        $this->logCrmActivity($currentTeam, $request->user()->id, $outcome);

        return back();
    }

    public function update(Request $request, Team $currentTeam, CallOutcome $callOutcome): RedirectResponse
    {
        $this->authorizeOwnOutcome($request, $currentTeam, $callOutcome);

        // The history page edits the classification only; the call itself is immutable.
        $callOutcome->update($request->validate([
            'outcome' => ['required', 'string', Rule::in($this->outcomeValues($currentTeam))],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]));

        return back();
    }

    public function destroy(Request $request, Team $currentTeam, CallOutcome $callOutcome): RedirectResponse
    {
        $this->authorizeOwnOutcome($request, $currentTeam, $callOutcome);

        $callOutcome->delete();

        return back();
    }

    private function authorizeOwnOutcome(Request $request, Team $team, CallOutcome $callOutcome): void
    {
        abort_unless($callOutcome->user_id === $request->user()->id && $callOutcome->team_id === $team->id, 403);
    }

    /**
     * @return array{caller: string, direction: string, started_at: string, ended_at: string|null, duration: int|null, outcome: string, notes: string|null}
     */
    private function validated(Request $request, Team $team): array
    {
        $data = $request->validate([
            'caller' => ['required', 'string', 'max:40'],
            'direction' => ['required', Rule::in(['inbound', 'outbound'])],
            'started_at' => ['required', 'date'],
            'ended_at' => ['nullable', 'date'],
            'duration' => ['nullable', 'integer', 'min:0', 'max:86400'],
            'outcome' => ['required', 'string', Rule::in($this->outcomeValues($team))],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $data['started_at'] = Carbon::parse($data['started_at'])->format('Y-m-d H:i:s');
        $data['ended_at'] = isset($data['ended_at'])
            ? Carbon::parse($data['ended_at'])->format('Y-m-d H:i:s')
            : null;

        return $data;
    }

    private function logCrmActivity(Team $team, int $userId, CallOutcome $outcome): void
    {
        $phone = app(CrmRecordService::class)->normalizePhone($outcome->caller ?? '');
        if (! $phone) {
            return;
        }

        $record = CrmRecord::query()
            ->where('team_id', $team->id)
            ->where('primary_phone', $phone)
            ->first();

        if (! $record) {
            return;
        }

        $outcomeValue = (string) ($outcome->outcome ?? 'unknown');
        $outcomeLabel = collect($team->wrapUpOutcomes())->firstWhere('value', $outcomeValue)['label'] ?? $outcomeValue;
        $outcomeLabel = match ($outcomeValue) {
            'no_answer' => __('No answer'),
            'answered' => __('Answered'),
            'busy' => __('Busy'),
            'voicemail' => __('Voicemail'),
            'callback' => __('Callback'),
            'sale' => __('Sale'),
            'not_interested' => __('Not interested'),
            'wrong_number' => __('Wrong number'),
            default => __($outcomeLabel),
        };

        CrmActivity::query()->create([
            'team_id' => $team->id,
            'crm_record_id' => $record->id,
            'user_id' => $userId,
            'type' => 'call_outcome',
            'title' => __('Résultat d’appel : :outcome', ['outcome' => $outcomeLabel]),
            'description' => $outcome->notes,
            'meta' => [
                'outcome' => $outcomeValue,
                'outcome_label' => $outcomeLabel,
                'direction' => $outcome->direction,
                'duration' => $outcome->duration,
                'caller' => $outcome->caller,
                'started_at' => $outcome->started_at?->toIso8601String(),
            ],
        ]);

        app(CrmRecordService::class)->runCallOutcomeAutomations($team->id, $record->crm_object_id, $record->id, $userId, (string) ($outcome->outcome ?? ''));
    }

    /** @return list<string> */
    private function outcomeValues(Team $team): array
    {
        return array_values(array_map(fn (array $o) => $o['value'], $team->wrapUpOutcomes()));
    }

    public function export(Request $request, Team $currentTeam): StreamedResponse
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:50'],
            'outcome' => ['nullable', 'string', 'max:60'],
            'direction' => ['nullable', 'in:inbound,outbound'],
            'format' => ['nullable', 'in:csv,xlsx'],
        ]);

        $canViewTeam = $request->user()->hasTeamPermission($currentTeam, TeamPermission::MonitorAgents);

        $rows = CallOutcome::query()
            ->where('team_id', $currentTeam->id)
            ->with('user:id,name')
            ->when(! $canViewTeam, fn ($q) => $q->where('user_id', $request->user()->id))
            ->when($filters['search'] ?? null, function ($q, $v) {
                $like = '%'.strtolower(addcslashes($v, '%_\\')).'%';
                $q->where(fn ($qq) => $qq->whereRaw("LOWER(caller) LIKE ? ESCAPE '\\'", [$like])->orWhereRaw("LOWER(COALESCE(notes,'')) LIKE ? ESCAPE '\\'", [$like]));
            })
            ->when($filters['outcome'] ?? null, fn ($q, $v) => $q->where('outcome', $v))
            ->when($filters['direction'] ?? null, fn ($q, $v) => $q->where('direction', $v))
            ->latest('started_at')
            ->get();

        $outcomeLabels = collect($currentTeam->wrapUpOutcomes())->mapWithKeys(fn ($o) => [$o['value'] => __($o['label'])])->all();

        $headings = [__('Date'), __('Agent'), __('Numéro'), __('Direction'), __('Durée (s)'), __('Résultat'), __('Notes')];
        $data = $rows->map(fn (CallOutcome $o) => [
            $o->started_at?->format('Y-m-d H:i:s'),
            $o->user?->name,
            $o->caller,
            $o->direction === 'inbound' ? __('Entrant') : __('Sortant'),
            $o->duration,
            $outcomeLabels[$o->outcome] ?? $o->outcome,
            $o->notes,
        ])->all();

        $format = $filters['format'] ?? 'csv';
        $filename = 'call-outcomes-'.now()->format('Ymd-His').'.'.$format;

        if ($format === 'xlsx') {
            return $this->exportXlsx($headings, $data, $filename);
        }

        return response()->streamDownload(function () use ($headings, $data): void {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, $headings);
            foreach ($data as $row) {
                fputcsv($out, array_map(fn ($v) => is_scalar($v) || $v === null ? $v : json_encode($v), $row));
            }
            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * @param  list<string>  $headings
     * @param  list<list<mixed>>  $rows
     */
    private function exportXlsx(array $headings, array $rows, string $filename): StreamedResponse
    {
        $escape = fn ($v): string => htmlspecialchars((string) ($v ?? ''), ENT_XML1 | ENT_COMPAT, 'UTF-8');
        $allRows = array_merge([$headings], $rows);

        $sheetRows = '';
        foreach ($allRows as $r => $row) {
            $sheetRows .= '<row r="'.($r + 1).'">';
            foreach (array_values($row) as $c => $value) {
                $cellRef = $this->xlsxColumn($c + 1).($r + 1);
                $sheetRows .= '<c r="'.$cellRef.'" t="inlineStr"><is><t xml:space="preserve">'.$escape($value).'</t></is></c>';
            }
            $sheetRows .= '</row>';
        }

        $sheet = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<sheetData>'.$sheetRows.'</sheetData></worksheet>';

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
            .'<sheets><sheet name="Outcomes" sheetId="1" r:id="rId1"/></sheets></workbook>';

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
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    private function xlsxColumn(int $n): string
    {
        $s = '';
        while ($n > 0) {
            $n--;
            $s = chr(65 + ($n % 26)).$s;
            $n = intdiv($n, 26);
        }

        return $s;
    }
}
