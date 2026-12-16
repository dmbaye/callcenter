<script setup lang="ts">
import { t } from '@/lib/i18n';
import { Head, router, usePage } from '@inertiajs/vue3';
import { Download } from '@lucide/vue';
import { computed, reactive, watch } from 'vue';
import Heading from '@/components/Heading.vue';
import ReportTabs from '@/components/reports/ReportTabs.vue';
import ReportSavedFilters from '@/components/reports/ReportSavedFilters.vue';
import StatCard from '@/components/StatCard.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { formatDuration } from '@/lib/format';

type AgentOption = { name: string; extension: string };

type Report = {
    summary: {
        total: number;
        answered: number;
        missed: number;
        inbound: number;
        outbound: number;
        answer_rate: number;
        avg_talk_seconds: number | null;
        max_talk_seconds: number | null;
        avg_wait_seconds: number | null;
        max_wait_seconds: number | null;
    };
    byInterval: Array<{
        key: string;
        label: string;
        total: number;
        answered: number;
        missed: number;
        inbound: number;
        outbound: number;
    }>;
    byAgent: Array<{
        id: number;
        name: string;
        extension: string;
        total_calls: number;
        answered: number;
        missed: number;
        avg_answer_seconds: number | null;
        total_duration_seconds: number;
        avg_duration_seconds: number | null;
    }>;
    outcomes: Array<{ outcome: string; count: number }>;
    calls?: { data: Array<{ id: string; started_at: string; direction: string; answered: boolean; talk_seconds: number; wait_seconds: number | null; extension: string | null }>; total: number; per_page: number; current_page: number; last_page: number };
};

const props = defineProps<{
    filters: {
        from: string;
        to: string;
        interval: string;
        direction: string;
        status: string;
        agent: string;
    };
    report: Report;
    agents: AgentOption[];
    canViewTeam: boolean;
    dashboardKpis?: string[];
    canExport?: boolean;
    savedReports?: Array<{ id: number; name: string; filters: Record<string, string> | null; is_shared: boolean }>;
}>();

defineOptions({
    layout: (props: { currentTeam?: { slug: string } | null }) => ({
        breadcrumbs: [
            { title: t('Rapports'), href: props.currentTeam ? `/${props.currentTeam.slug}/reports/calls` : '/' },
        ],
    }),
});

const page = usePage();
const slug = computed(() => page.props.currentTeam?.slug ?? '');

const form = reactive({ ...props.filters });
watch(() => props.filters, (f) => Object.assign(form, f), { deep: true });

function loadSaved(filters: Record<string, string>) {
  Object.assign(form, { from: '', to: '', interval: 'day', direction: 'all', status: 'all', agent: 'all', ...filters });
  apply();
}

function query(extra?: unknown) {
    const extraObj = (extra && typeof extra === 'object' && !Array.isArray(extra)) ? (extra as Record<string, string>) : {};
    const q: Record<string, string> = { ...form, per_page: String(props.report.calls?.per_page ?? 25), ...extraObj };
    Object.keys(q).forEach((k) => { if (!q[k] || q[k] === 'all') delete q[k]; });
    if (!('page' in extraObj)) delete q.page;
    return q;
}

function apply(extra?: unknown) {
    router.get(`/${slug.value}/reports/calls`, query(extra), { preserveState: true, preserveScroll: true, replace: true });
}
function goToPage(pageNum: number) {
    apply({ page: String(pageNum) });
}

function exportCsv() {
    const params = new URLSearchParams(query() as Record<string, string>).toString();
    window.location.href = `/${slug.value}/reports/calls/export${params ? `?${params}` : ''}`;
}

const showKpi = (key: string) => !props.dashboardKpis || props.dashboardKpis.length === 0 || props.dashboardKpis.includes(key);

const maxIntervalTotal = computed(() => Math.max(1, ...props.report.byInterval.map((r) => r.total)));

const outcomeLabel = (value: string) => {
    const labels: Record<string, string> = {
        resolved: t('Résolu'),
        callback: t('Rappel'),
        voicemail: t('Messagerie'),
        no_answer: t('Sans réponse'),
        busy: t('Occupé'),
        failed: t('Échoué'),
        abandoned: t('Abandonné'),
        transferred: t('Transféré'),
    };
    return labels[value] ?? value;
};
</script>

<template>
    <Head :title="t('Rapports d\'appels')" />

    <div class="space-y-6 p-4 md:p-6">
        <div class="flex flex-col gap-4 md:flex-row md:items-end md:justify-between">
            <Heading :title="t('Rapports d\'appels')" :description="t('Activité des appels, performance agents et résultats (métriques standardisées).')" />
            <Button v-if="canExport !== false" variant="outline" @click="exportCsv">
                <Download class="mr-2 size-4" />{{ t('Exporter CSV') }}
            </Button>
        </div>
        <ReportTabs active="calls" />

        <Card>
            <CardContent class="grid gap-4 p-4 md:grid-cols-6">
                <div class="grid gap-1.5">
                    <Label>{{ t('Du') }}</Label>
                    <Input type="date" v-model="form.from" @change="apply" />
                </div>
                <div class="grid gap-1.5">
                    <Label>{{ t('Au') }}</Label>
                    <Input type="date" v-model="form.to" @change="apply" />
                </div>
                <div class="grid gap-1.5">
                    <Label>{{ t('Intervalle') }}</Label>
                    <Select v-model="form.interval" @update:model-value="apply">
                        <SelectTrigger><SelectValue /></SelectTrigger>
                        <SelectContent>
                            <SelectItem value="hour">{{ t('Heure') }}</SelectItem>
                            <SelectItem value="day">{{ t('Jour') }}</SelectItem>
                            <SelectItem value="week">{{ t('Semaine') }}</SelectItem>
                            <SelectItem value="month">{{ t('Mois') }}</SelectItem>
                        </SelectContent>
                    </Select>
                </div>
                <div class="grid gap-1.5">
                    <Label>{{ t('Direction') }}</Label>
                    <Select v-model="form.direction" @update:model-value="apply">
                        <SelectTrigger><SelectValue /></SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">{{ t('Toutes') }}</SelectItem>
                            <SelectItem value="inbound">{{ t('Entrants') }}</SelectItem>
                            <SelectItem value="outbound">{{ t('Sortants') }}</SelectItem>
                        </SelectContent>
                    </Select>
                </div>
                <div class="grid gap-1.5">
                    <Label>{{ t('Statut') }}</Label>
                    <Select v-model="form.status" @update:model-value="apply">
                        <SelectTrigger><SelectValue /></SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">{{ t('Tous') }}</SelectItem>
                            <SelectItem value="answered">{{ t('Répondus') }}</SelectItem>
                            <SelectItem value="missed">{{ t('Manqués') }}</SelectItem>
                        </SelectContent>
                    </Select>
                </div>
                <div v-if="canViewTeam" class="grid gap-1.5">
                    <Label>{{ t('Agent') }}</Label>
                    <Select v-model="form.agent" @update:model-value="apply">
                        <SelectTrigger><SelectValue :placeholder="t('Tous les agents')" /></SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">{{ t('Tous les agents') }}</SelectItem>
                            <SelectItem v-for="agent in agents" :key="agent.extension" :value="agent.extension">
                                {{ agent.name }} ({{ agent.extension }})
                            </SelectItem>
                        </SelectContent>
                    </Select>
                </div>
            </CardContent>
        </Card>

        <ReportSavedFilters report-type="calls" :filters="query()" :saved-reports="savedReports" :can-save="canExport !== false" @load="loadSaved" />

        <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-5">
            <StatCard v-if="showKpi('total_calls')" :label="t('Total appels')" :value="report.summary.total" />
            <StatCard v-if="showKpi('answered_calls') || showKpi('answer_rate')" :label="t('Répondus')" :value="report.summary.answered" :delta="`${report.summary.answer_rate}% ${t('taux de réponse')}`" trend="neutral" tone="good" />
            <StatCard v-if="showKpi('missed_calls')" :label="t('Manqués')" :value="report.summary.missed" :tone="report.summary.missed > 0 ? 'warn' : 'default'" />
            <StatCard v-if="showKpi('avg_talk_seconds')" :label="t('Durée moy. conversation')" :value="formatDuration(report.summary.avg_talk_seconds)" :delta="t('Max : :v', { v: formatDuration(report.summary.max_talk_seconds) })" />
            <StatCard v-if="showKpi('avg_wait_seconds')" :label="t('Attente moy.')" :value="formatDuration(report.summary.avg_wait_seconds)" :delta="t('Max : :v', { v: formatDuration(report.summary.max_wait_seconds) })" />
        </div>

        <div class="grid gap-4 xl:grid-cols-3">
            <Card class="xl:col-span-2">
                <CardHeader>
                    <CardTitle>{{ t('Volume par période') }}</CardTitle>
                    <CardDescription>{{ t('Appels entrants/sortants, répondus et manqués.') }}</CardDescription>
                </CardHeader>
                <CardContent class="space-y-3">
                    <div v-if="report.byInterval.length === 0" class="text-sm text-muted-foreground">{{ t('Aucune donnée sur la période.') }}</div>
                    <div v-for="row in report.byInterval" :key="row.key" class="grid items-center gap-3 md:grid-cols-[120px_1fr_140px]">
                        <div class="text-sm text-muted-foreground">{{ row.label }}</div>
                        <div class="flex h-3 overflow-hidden rounded-full bg-muted">
                            <div class="bg-emerald-500" :style="{ width: `${(row.answered / maxIntervalTotal) * 100}%` }" />
                            <div class="bg-rose-400" :style="{ width: `${(row.missed / maxIntervalTotal) * 100}%` }" />
                        </div>
                        <div class="text-right text-sm tabular-nums">
                            <span class="font-medium">{{ row.total }}</span>
                            <span class="text-muted-foreground"> ({{ row.answered }}/{{ row.missed }})</span>
                        </div>
                    </div>
                </CardContent>
            </Card>

            <Card>
                <CardHeader>
                    <CardTitle>{{ t('Résultats d\'appel') }}</CardTitle>
                    <CardDescription>{{ t('Issues enregistrées (wrap-up).') }}</CardDescription>
                </CardHeader>
                <CardContent>
                    <div v-if="report.outcomes.length === 0" class="text-sm text-muted-foreground">{{ t('Aucun résultat sur la période.') }}</div>
                    <div v-else class="space-y-2">
                        <div v-for="item in report.outcomes" :key="item.outcome" class="flex items-center justify-between gap-3 text-sm">
                            <span>{{ outcomeLabel(item.outcome) }}</span>
                            <span class="font-medium tabular-nums">{{ item.count }}</span>
                        </div>
                    </div>
                </CardContent>
            </Card>
        </div>

        <Card>
            <CardHeader>
                <CardTitle>{{ t('Performance par agent') }}</CardTitle>
                <CardDescription>{{ t('Volume et temps de conversation par agent sur la période.') }}</CardDescription>
            </CardHeader>
            <CardContent class="p-0">
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>{{ t('Agent') }}</TableHead>
                            <TableHead class="text-right">{{ t('Total') }}</TableHead>
                            <TableHead class="text-right">{{ t('Répondus') }}</TableHead>
                            <TableHead class="text-right">{{ t('Manqués') }}</TableHead>
                            <TableHead class="text-right">{{ t('Temps moy. réponse') }}</TableHead>
                            <TableHead class="text-right">{{ t('Temps total conv.') }}</TableHead>
                            <TableHead class="text-right">{{ t('Durée moy. conv.') }}</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableRow v-if="report.byAgent.length === 0">
                            <TableCell colspan="7" class="py-8 text-center text-muted-foreground">{{ t('Aucune donnée agent.') }}</TableCell>
                        </TableRow>
                        <TableRow v-for="agent in report.byAgent" :key="agent.extension">
                            <TableCell>
                                <div class="font-medium">{{ agent.name }}</div>
                                <div class="text-xs text-muted-foreground">{{ agent.extension }}</div>
                            </TableCell>
                            <TableCell class="text-right tabular-nums">{{ agent.total_calls }}</TableCell>
                            <TableCell class="text-right tabular-nums">{{ agent.answered }}</TableCell>
                            <TableCell class="text-right tabular-nums">{{ agent.missed }}</TableCell>
                            <TableCell class="text-right tabular-nums">{{ formatDuration(agent.avg_answer_seconds) }}</TableCell>
                            <TableCell class="text-right tabular-nums">{{ formatDuration(agent.total_duration_seconds) }}</TableCell>
                            <TableCell class="text-right tabular-nums">{{ formatDuration(agent.avg_duration_seconds) }}</TableCell>
                        </TableRow>
                    </TableBody>
                </Table>
            </CardContent>
        </Card>

        <Card>
            <CardHeader>
                <CardTitle>{{ t('Détail des appels') }}</CardTitle>
                <CardDescription>{{ t('Derniers appels de la période (drill-down).') }}</CardDescription>
            </CardHeader>
            <CardContent class="p-0">
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>{{ t('Date') }}</TableHead>
                            <TableHead>{{ t('Direction') }}</TableHead>
                            <TableHead>{{ t('Agent') }}</TableHead>
                            <TableHead>{{ t('Statut') }}</TableHead>
                            <TableHead class="text-right">{{ t('Attente') }}</TableHead>
                            <TableHead class="text-right">{{ t('Durée') }}</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableRow v-if="!report.calls?.data?.length">
                            <TableCell colspan="6" class="py-8 text-center text-muted-foreground">{{ t('Aucun appel.') }}</TableCell>
                        </TableRow>
                        <TableRow v-for="call in (report.calls?.data ?? [])" :key="call.id">
                            <TableCell class="whitespace-nowrap">{{ call.started_at }}</TableCell>
                            <TableCell>{{ call.direction === 'inbound' ? t('Entrant') : call.direction === 'outbound' ? t('Sortant') : call.direction }}</TableCell>
                            <TableCell>{{ call.extension || '—' }}</TableCell>
                            <TableCell>{{ call.answered ? t('Répondu') : t('Manqué') }}</TableCell>
                            <TableCell class="text-right tabular-nums">{{ formatDuration(call.wait_seconds) }}</TableCell>
                            <TableCell class="text-right tabular-nums">{{ formatDuration(call.talk_seconds) }}</TableCell>
                        </TableRow>
                    </TableBody>
                </Table>
                <div v-if="report.calls && report.calls.last_page > 1" class="flex items-center justify-between gap-3 border-t px-4 py-3 text-sm">
                    <div class="text-muted-foreground">{{ t('Page') }} {{ report.calls.current_page }} / {{ report.calls.last_page }} ({{ report.calls.total }})</div>
                    <div class="flex gap-2">
                        <Button variant="outline" size="sm" :disabled="report.calls.current_page <= 1" @click="goToPage(report.calls.current_page - 1)">{{ t('Précédent') }}</Button>
                        <Button variant="outline" size="sm" :disabled="report.calls.current_page >= report.calls.last_page" @click="goToPage(report.calls.current_page + 1)">{{ t('Suivant') }}</Button>
                    </div>
                </div>
            </CardContent>
        </Card>
    </div>
</template>
