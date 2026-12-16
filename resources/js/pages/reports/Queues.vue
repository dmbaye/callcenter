<script setup lang="ts">
import { t } from '@/lib/i18n';
import { Head, router, usePage } from '@inertiajs/vue3';
import { Download } from '@lucide/vue';
import { computed, reactive, watch } from 'vue';
import Heading from '@/components/Heading.vue';
import ReportTabs from '@/components/reports/ReportTabs.vue';
import ReportSavedFilters from '@/components/reports/ReportSavedFilters.vue';
import { Button } from '@/components/ui/button';
import StatCard from '@/components/StatCard.vue';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { formatDuration } from '@/lib/format';

type QueueOption = { name: string; asterisk_name: string };
type QueueRow = {
  queue: string; entered: number; connected: number; abandoned: number; short_abandons: number; timeouts: number;
  avg_wait_seconds: number | null; max_wait_seconds: number | null; avg_talk_seconds: number | null;
  service_level: number | null; abandonment_rate: number | null;
};

const props = defineProps<{
  filters: { from: string; to: string; queue: string };
  report: { summary: { entered: number; connected: number; abandoned: number; timeouts: number; answer_rate: number | null; abandonment_rate: number | null }; byQueue: QueueRow[]; byQueueTable?: { data: QueueRow[]; total: number; per_page: number; current_page: number; last_page: number } };
  queues: QueueOption[];
  dashboardKpis?: string[];
  canExport?: boolean;
  savedReports?: Array<{ id: number; name: string; filters: Record<string, string> | null; is_shared: boolean }>;
}>();

const page = usePage();
const slug = computed(() => page.props.currentTeam?.slug ?? '');
const form = reactive({ ...props.filters });
watch(() => props.filters, (f) => Object.assign(form, f), { deep: true });

const showKpi = (key: string) => !props.dashboardKpis || props.dashboardKpis.length === 0 || props.dashboardKpis.includes(key);
function exportCsv() {
  const q: Record<string, string> = { ...form };
  Object.keys(q).forEach((k) => { if (!q[k] || q[k] === 'all') delete q[k]; });
  window.location.href = `/${slug.value}/reports/queues/export?${new URLSearchParams(q).toString()}`;
}


function loadSaved(filters: Record<string, string>) {
  Object.assign(form, { ...filters });
  apply();
}
function apply(extra?: unknown) {
  const extraObj = (extra && typeof extra === 'object' && !Array.isArray(extra)) ? (extra as Record<string, string>) : {};
  const q: Record<string, string> = { ...form, ...extraObj };
  Object.keys(q).forEach((k) => { if (!q[k] || q[k] === 'all') delete q[k]; });
  if (!('page' in extraObj)) delete q.page;
  router.get(`/${slug.value}/reports/queues`, q, { preserveState: true, preserveScroll: true, replace: true });
}
function goToPage(pageNum: number) { apply({ page: String(pageNum) }); }

function pct(value: number | null): string {
  return value === null ? '—' : `${value}%`;
}
</script>

<template>
  <Head :title="t('Rapport files d\'attente')" />
  <div class="space-y-6 p-4 md:p-6">
    <div class="flex flex-wrap items-end justify-between gap-4">
      <Heading :title="t('Performance des files')" :description="t('Attente, SLA et abandons (basé sur queue_log normalisé, métriques standardisées).')" />
      <Button v-if="canExport !== false" variant="outline" @click="exportCsv"><Download class="mr-2 size-4" />{{ t('Exporter CSV') }}</Button>
    </div>
    <ReportTabs active="queues" />
    <ReportSavedFilters report-type="queues" :filters="({ ...form })" :saved-reports="savedReports" :can-save="canExport !== false" @load="loadSaved" />

    <Card>
      <CardContent class="grid gap-4 p-4 md:grid-cols-4">
        <div class="grid gap-1.5"><Label>{{ t('Du') }}</Label><Input type="date" v-model="form.from" @change="apply" /></div>
        <div class="grid gap-1.5"><Label>{{ t('Au') }}</Label><Input type="date" v-model="form.to" @change="apply" /></div>
        <div class="grid gap-1.5">
          <Label>{{ t('File') }}</Label>
          <Select v-model="form.queue" @update:model-value="apply">
            <SelectTrigger><SelectValue :placeholder="t('Toutes les files')" /></SelectTrigger>
            <SelectContent>
              <SelectItem value="all">{{ t('Toutes les files') }}</SelectItem>
              <SelectItem v-for="q in queues" :key="q.asterisk_name" :value="q.asterisk_name">{{ q.name }}</SelectItem>
            </SelectContent>
          </Select>
        </div>
      </CardContent>
    </Card>

    <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-5">
      <StatCard v-if="showKpi('total_calls')" :label="t('Entrées en file')" :value="report.summary.entered" />
      <StatCard v-if="showKpi('answered_calls')" :label="t('Connectés')" :value="report.summary.connected" />
      <StatCard v-if="showKpi('abandonment_rate') || showKpi('missed_calls')" :label="t('Abandons')" :value="report.summary.abandoned" :tone="report.summary.abandoned > 0 ? 'warn' : 'default'" />
      <StatCard v-if="showKpi('missed_calls')" :label="t('Timeouts')" :value="report.summary.timeouts" />
      <StatCard v-if="showKpi('abandonment_rate')" :label="t('Taux d\'abandon')" :value="pct(report.summary.abandonment_rate)" />
    </div>

    <Card>
      <CardHeader>
        <CardTitle>{{ t('Détail par file') }}</CardTitle>
        <CardDescription>{{ t('SLA = appels répondus dans le seuil / appels éligibles (formule standard, seuil configurable). Exécutez reports:sync-queue-events pour alimenter les données.') }}</CardDescription>
      </CardHeader>
      <CardContent class="p-0">
        <Table>
          <TableHeader>
            <TableRow>
              <TableHead>{{ t('File') }}</TableHead>
              <TableHead class="text-right">{{ t('Entrées') }}</TableHead>
              <TableHead class="text-right">{{ t('Connectés') }}</TableHead>
              <TableHead class="text-right">{{ t('Abandons') }}</TableHead>
              <TableHead class="text-right">{{ t('Abandons courts') }}</TableHead>
              <TableHead class="text-right">{{ t('Timeouts') }}</TableHead>
              <TableHead class="text-right">{{ t('Attente moy.') }}</TableHead>
              <TableHead class="text-right">{{ t('Attente max') }}</TableHead>
              <TableHead class="text-right">{{ t('SLA') }}</TableHead>
              <TableHead class="text-right">{{ t('Taux abandon') }}</TableHead>
            </TableRow>
          </TableHeader>
          <TableBody>
            <TableRow v-if="report.byQueue.length === 0">
              <TableCell colspan="10" class="py-8 text-center text-muted-foreground">{{ t('Aucune donnée. Synchronisez queue_log (reports:sync-queue-events).') }}</TableCell>
            </TableRow>
            <TableRow v-for="q in report.byQueue" :key="q.queue">
              <TableCell class="font-medium">{{ q.queue || '—' }}</TableCell>
              <TableCell class="text-right tabular-nums">{{ q.entered }}</TableCell>
              <TableCell class="text-right tabular-nums">{{ q.connected }}</TableCell>
              <TableCell class="text-right tabular-nums">{{ q.abandoned }}</TableCell>
              <TableCell class="text-right tabular-nums">{{ q.short_abandons }}</TableCell>
              <TableCell class="text-right tabular-nums">{{ q.timeouts }}</TableCell>
              <TableCell class="text-right tabular-nums">{{ formatDuration(q.avg_wait_seconds) }}</TableCell>
              <TableCell class="text-right tabular-nums">{{ formatDuration(q.max_wait_seconds) }}</TableCell>
              <TableCell class="text-right tabular-nums">{{ pct(q.service_level) }}</TableCell>
              <TableCell class="text-right tabular-nums">{{ pct(q.abandonment_rate) }}</TableCell>
            </TableRow>
          </TableBody>
        </Table>
        <div v-if="report.byQueueTable && report.byQueueTable.last_page > 1" class="flex items-center justify-between gap-3 border-t px-4 py-3 text-sm">
          <div class="text-muted-foreground">{{ t('Page') }} {{ report.byQueueTable.current_page }} / {{ report.byQueueTable.last_page }} ({{ report.byQueueTable.total }})</div>
          <div class="flex gap-2">
            <Button variant="outline" size="sm" :disabled="report.byQueueTable.current_page <= 1" @click="goToPage(report.byQueueTable.current_page - 1)">{{ t('Précédent') }}</Button>
            <Button variant="outline" size="sm" :disabled="report.byQueueTable.current_page >= report.byQueueTable.last_page" @click="goToPage(report.byQueueTable.current_page + 1)">{{ t('Suivant') }}</Button>
          </div>
        </div>
      </CardContent>
    </Card>
  </div>
</template>
