<?php

namespace App\Enums;

enum TeamPermission: string
{
    case UpdateTeam = 'team:update';
    case DeleteTeam = 'team:delete';

    case AddMember = 'member:add';
    case UpdateMember = 'member:update';
    case RemoveMember = 'member:remove';

    case CreateInvitation = 'invitation:create';
    case CancelInvitation = 'invitation:cancel';
    case MonitorAgents = 'agent:monitor';

    case ViewCrm = 'crm:view';
    case ManageCrmRecords = 'crm:records';
    case ConfigureCrm = 'crm:configure';

    case ManageQaScorecards = 'qa:scorecards.manage';
    case CreateQaEvaluations = 'qa:evaluations.create';
    case ViewAllQaEvaluations = 'qa:evaluations.view_all';
    case AcknowledgeQaEvaluation = 'qa:evaluations.acknowledge';
    case DisputeQaEvaluation = 'qa:evaluations.dispute';

    case ViewMessaging = 'messaging:view';
    case ManageMessaging = 'messaging:manage';
}
