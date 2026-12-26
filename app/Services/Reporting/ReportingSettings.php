<?php

namespace App\Services\Reporting;

use App\Models\Team;

/**
 * Tenant-customizable reporting configuration.
 *
 * Tenants may customize targets, outcomes, filters and visible dimensions.
 * They may NOT redefine core metric formulas (see StandardMetrics).
 */
final class ReportingSettings
{
    /**
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    public static function merge(
        Team $team,
        array $validated,
    ): array {
        $settings = self::forTeam($team);
        $settings['service_level'] = [
            'target_seconds' => (int) $validated['service_level']['target_seconds'],
            'short_abandon_seconds' => (int) $validated['service_level']['short_abandon_seconds'],
            'count_abandoned' => (bool) $validated['service_level']['count_abandoned'],
        ];
        $settings['dashboard_kpis'] = array_values(array_filter($validated['dashboard_kpis'] ?? $settings['dashboard_kpis'] ?? []));
        $settings['outcome_mappings'] = array_filter($validated['outcome_mappings'] ?? $settings['outcome_mappings'] ?? [], fn ($v) => is_string($v) && $v !== '');
        $settings['alerts'] = [
            'abandonment_rate_max' => ($validated['alerts']['abandonment_rate_max'] ?? null) !== null && $validated['alerts']['abandonment_rate_max'] !== '' ? (float) $validated['alerts']['abandonment_rate_max'] : null,
            'service_level_min' => ($validated['alerts']['service_level_min'] ?? null) !== null && $validated['alerts']['service_level_min'] !== '' ? (float) $validated['alerts']['service_level_min'] : null,
            'missed_calls_max' => ($validated['alerts']['missed_calls_max'] ?? null) !== null && $validated['alerts']['missed_calls_max'] !== '' ? (int) $validated['alerts']['missed_calls_max'] : null,
        ];
        if (isset($validated['access']) && is_array($validated['access'])) {
            $settings['access'] = collect($validated['access'])->map(
                fn ($roles) => is_array($roles) ? array_values(array_filter($roles, 'is_string')) : []
            )->all();
        }

        return $settings;
    }

    /** @return array<string, mixed> */
    public static function forTeam(Team $team): array
    {
        $defaults = config('reporting.defaults', []);
        $stored = is_array($team->reporting_settings)
            ? $team->reporting_settings
            : [];

        $merged = array_replace_recursive($defaults, $stored);

        // List-like keys must be replaced, not index-merged.
        foreach (['dashboard_kpis', 'dimensions'] as $key) {
            if (array_key_exists($key, $stored)) {
                $merged[$key] = $stored[$key];
            }
        }

        if (isset($stored['access']) && is_array($stored['access'])) {
            $merged['access'] = $defaults['access'] ?? [];
            foreach ($stored['access'] as $accessKey => $roles) {
                $merged['access'][$accessKey] = $roles;
            }
        }

        if (isset($stored['outcome_mappings']) && is_array($stored['outcome_mappings'])) {
            $merged['outcome_mappings'] = array_replace($defaults['outcome_mappings'] ?? [], $stored['outcome_mappings']);
        }

        return $merged;
    }

    public static function serviceLevelTargetSeconds(Team $team): int
    {
        $value = (int) (self::forTeam($team)['service_level']['target_seconds']
            ?? config('reporting.defaults.service_level.target_seconds', 20));

        return max(1, $value);
    }

    public static function shortAbandonSeconds(Team $team): int
    {
        $value = (int) (self::forTeam($team)['service_level']['short_abandon_seconds']
            ?? config('reporting.defaults.service_level.short_abandon_seconds', 5));

        return max(0, $value);
    }

    public static function countAbandonedInServiceLevel(Team $team): bool
    {
        return (bool) (self::forTeam($team)['service_level']['count_abandoned']
            ?? config('reporting.defaults.service_level.count_abandoned', false));
    }

    /** @return list<string> */
    public static function dashboardKpis(Team $team): array
    {
        $kpis = self::forTeam($team)['dashboard_kpis']
            ?? config('reporting.defaults.dashboard_kpis', []);

        return is_array($kpis)
            ? array_values(array_filter($kpis, 'is_string'))
            : [];
    }

    /**
     * Maps raw/business outcome values to tenant reporting categories.
     *
     * @return array<string, string>
     */
    public static function outcomeMappings(Team $team): array
    {
        $mappings = self::forTeam($team)['outcome_mappings'] ?? [];

        return is_array($mappings) ? $mappings : [];
    }

    /** @return list<string> */
    public static function accessRoles(Team $team, string $key): array
    {
        $roles = self::forTeam($team)['access'][$key]
            ?? config('reporting.defaults.access.'.$key, []);

        return is_array($roles)
            ? array_values(array_filter($roles, 'is_string'))
            : [];
    }

    public static function allows(
        Team $team,
        ?string $role,
        string $key,
    ): bool {
        return $role !== null && in_array($role, self::accessRoles($team, $key), true);
    }

    /** @return array<string, mixed> */
    public static function alerts(Team $team): array
    {
        $alerts = self::forTeam($team)['alerts']
            ?? config('reporting.defaults.alerts', []);

        return is_array($alerts) ? $alerts : [];
    }
}
