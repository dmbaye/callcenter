<?php

namespace App\Http\Controllers\Crm;

use App\Http\Controllers\Controller;
use App\Models\CrmObject;
use App\Models\CrmRecord;
use App\Models\CrmRecordRelation;
use App\Models\CrmRelationship;
use App\Models\Team;
use App\Services\Crm\CrmAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class CrmRelationshipsController extends Controller
{
    public function store(Request $request, Team $currentTeam): RedirectResponse
    {
        abort_unless(CrmAccess::can($request->user(), $currentTeam, 'configure'), 403);

        $data = $request->validate([
            'from_object_id' => ['required', 'integer'],
            'to_object_id' => ['required', 'integer', 'different:from_object_id'],
            'name' => ['required', 'string', 'max:80'],
        ]);

        $from = CrmObject::query()->where('team_id', $currentTeam->id)->findOrFail($data['from_object_id']);
        $to = CrmObject::query()->where('team_id', $currentTeam->id)->findOrFail($data['to_object_id']);

        CrmRelationship::query()->create([
            'team_id' => $currentTeam->id,
            'from_object_id' => $from->id,
            'to_object_id' => $to->id,
            'name' => $data['name'],
            'from_label' => $data['name'],
            'to_label' => $data['name'],
        ]);

        return back();
    }

    public function linkRecord(Request $request, Team $currentTeam, CrmRecord $record): RedirectResponse
    {
        abort_unless(CrmAccess::can($request->user(), $currentTeam, 'records'), 403);
        abort_unless($record->team_id === $currentTeam->id, 404);

        $data = $request->validate([
            'relationship_id' => ['required', 'integer'],
            'to_record_id' => ['required', 'integer'],
        ]);

        $relationship = CrmRelationship::query()->where('team_id', $currentTeam->id)->findOrFail($data['relationship_id']);
        abort_unless($relationship->from_object_id === $record->crm_object_id, 422);

        $toRecord = CrmRecord::query()->where('team_id', $currentTeam->id)->findOrFail($data['to_record_id']);
        abort_unless($toRecord->crm_object_id === $relationship->to_object_id, 422);

        CrmRecordRelation::query()->firstOrCreate([
            'crm_relationship_id' => $relationship->id,
            'from_record_id' => $record->id,
            'to_record_id' => $toRecord->id,
        ], [
            'team_id' => $currentTeam->id,
        ]);

        return back();
    }

    public function unlinkRecord(Request $request, Team $currentTeam, CrmRecord $record, CrmRecordRelation $relation): RedirectResponse
    {
        abort_unless(CrmAccess::can($request->user(), $currentTeam, 'records'), 403);
        abort_unless($record->team_id === $currentTeam->id && $relation->team_id === $currentTeam->id && $relation->from_record_id === $record->id, 404);

        $relation->delete();

        return back();
    }
}
