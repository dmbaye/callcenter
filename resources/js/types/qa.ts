export type Criterion = {
    label: string;
    help_text: string;
    type: 'boolean'|'scale_1_5'|'multiple_choice';
    options_json: Array<{label:string;points:number}>;
    max_points: number;
    is_auto_fail: boolean;
    sort_order: number;
};

export type Topic = {
	name: string;
	description: string;
	weight_percent: number;
	sort_order: number;
	criteria: Criterion[];
};

export type Item = {
	criterion_id: string;
	score_value: number | null;
	selected_option: string | null;
	comment: string | null;
	audio_timestamp_start: number | null;
	audio_timestamp_end: number | null;
};

export type Scorecard = {
	id: string;
	name: string;
	description: string|null;
	version: number;
	pass_threshold: number;
	notify_supervisor_on_autofail: boolean;
	is_active: boolean;
	topics_count: number;
	evaluations_count: number;
	topics: any[];
};

export type EvalSummary = {
	id: string;
	call_recording_id: number|null;
	status: string;
	status_label: string;
	total_score: number|null;
	passed: boolean|null;
	auto_failed: boolean;
	agent: {
		id: number;
		name: string;
	} | null;
	evaluator: {
		id: number;
		name: string;
	} | null;
	scorecard: {
		id: string;
		name: string;
	} | null;
	updated_at: string | null;
};

export type QueueRow = {
	id: number;
	uniqueid: string;
	linkedid: string | null;
	duration: number | null;
	size: number;
	created_at: string | null;
	agent: {
		id: number;
		name: string;
	} | null;
	evaluation: EvalSummary|null;
};