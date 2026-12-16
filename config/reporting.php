<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Standardized reporting defaults
    |--------------------------------------------------------------------------
    |
    | Core metric formulas are defined in code (StandardMetrics) and are not
    | tenant-configurable. Tenants may customize targets, dimensions, filters,
    | outcome mappings and which KPIs are shown around those standard metrics.
    |
    */

    'defaults' => [
        'service_level' => [
            'target_seconds' => 20,
            'short_abandon_seconds' => 5,
            'count_abandoned' => false,
        ],

        // KPI keys shown on reporting dashboards (tenant-selectable subset).
        'dashboard_kpis' => [
            'total_calls',
            'answered_calls',
            'missed_calls',
            'answer_rate',
            'avg_talk_seconds',
            'avg_wait_seconds',
            'service_level',
            'abandonment_rate',
        ],

        // Business outcome mapping (tenant-customizable): raw outcome => reporting category.
        'outcome_mappings' => [
            'resolved' => 'successful',
            'callback' => 'follow_up',
            'voicemail' => 'no_contact',
            'no_answer' => 'no_contact',
            'busy' => 'no_contact',
            'failed' => 'failed',
            'abandoned' => 'no_contact',
            'transferred' => 'handled',
        ],

        // Dimensions tenants can use for grouping/filtering (when data exists).
        'dimensions' => [
            'team', 'agent', 'queue', 'campaign', 'direction', 'outcome', 'crm_field',
        ],

        // Fine-grained report access (role names). Core formulas remain standard.
        'access' => [
            'view_reports' => ['owner', 'admin', 'supervisor', 'agent'],
            'view_team_reports' => ['owner', 'admin', 'supervisor'],
            'view_personal_reports' => ['owner', 'admin', 'supervisor', 'agent'],
            'view_costs' => ['owner', 'admin'],
            'view_recordings' => ['owner', 'admin', 'supervisor'],
            'export_reports' => ['owner', 'admin', 'supervisor'],
        ],

        // Threshold alerts (evaluated by command).
        'alerts' => [
            'abandonment_rate_max' => null,
            'service_level_min' => null,
            'missed_calls_max' => null,
        ],
    ],
];
