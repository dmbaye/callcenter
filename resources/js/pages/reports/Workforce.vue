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

type AgentOption = { id: number; name: string };
type Row = { id: number; name: string; scheduled_minutes: number; worked_minutes: number; break_minutes: number; late_count: number; early_departure_count: number; absence_count: number; adherence: number | null };

const props = defineProps<{
  filters: { from: string; to: string; agent: string };
  report: { summary: { agents: number; scheduled_minutes: number; worked_minutes: number; late_count: number; absence_count: number }; agents: Row[]; agentsTable?: { data: Row[]; total: number; per_page: number; current_page: number; last_page: number } };
  agents: AgentOption[];
  canViewTeam: boolean;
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
  window.location.href = `/${slug.value}/reports/workforce/export?${new URLSearchParams(q).toString()}`;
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
  router.get(`/${slug.value}/reports/workforce`, q, { preserveState: true, preserveScroll: true, replace: true });
}
function goToPage(pageNum: number) { apply({ page: String(pageNum) }); }

function hm(minutes: number): string {
  const m = Math.max(0, Math.round(minutes));
  const h = Math.floor(m / 60);
  const rem = m % 60;
  return `${h}h ${String(rem).padStart(2, '0')}m`;
}
const pct = (v: number | null) => v === null ? '—' : `${v}%`;
</script>

<template>
  <Head :title="t('Rapport présence / workforce')" />
  <div class="space-y-6 p-4 md:p-6">
    <div class="flex flex-wrap items-end justify-between gap-4">
      <Heading :title="t('Présence & workforce')" :description="t('Planifié vs réalisé, retards, absences et pauses (données workforce).')" />
      <Button v-if="canExport !== false" variant="outline" @click="exportCsv"><Download class="mr-2 size-4" />{{ t('Exporter CSV') }}</Button>
    </div>
    <ReportTabs active="workforce" />
    <ReportSavedFilters report-type="workforce" :filters="({ ...form })" :saved-reports="savedReports" :can-save="canExport !== false" @load="loadSaved" />

    <Card>
      <CardContent class="grid gap-4 p-4 md:grid-cols-4">
        <div class="grid gap-1.5"><Label>{{ t('Du') }}</Label><Input type="date" v-model="form.from" @change="apply" /></div>
        <div class="grid gap-1.5"><Label>{{ t('Au') }}</Label><Input type="date" v-model="form.to" @change="apply" /></div>
        <div v-if="canViewTeam" class="grid gap-1.5">
          <Label>{{ t('Agent') }}</Label>
          <Select v-model="form.agent" @update:model-value="apply">
            <SelectTrigger><SelectValue :placeholder="t('Tous les agents')" /></SelectTrigger>
            <SelectContent>
              <SelectItem value="all">{{ t('Tous les agents') }}</SelectItem>
              <SelectItem v-for="a in agents" :key="a.id" :value="String(a.id)">{{ a.name }}</SelectItem>
            </SelectContent>
          </Select>
        </div>
      </CardContent>
    </Card>

    <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
      <StatCard :label="t('Temps planifié')" :value="hm(report.summary.scheduled_minutes)" />
      <StatCard :label="t('Temps travaillé')" :value="hm(report.summary.worked_minutes)" />
      <StatCard :label="t('Retards')" :value="report.summary.late_count" :tone="report.summary.late_count > 0 ? 'warn' : 'default'" />
      <StatCard :label="t('Absences')" :value="report.summary.absence_count" :tone="report.summary.absence_count > 0 ? 'warn' : 'default'" />
    </div>

    <Card>
      <CardHeader>
        <CardTitle>{{ t('Détail par agent') }}</CardTitle>
        <CardDescription>{{ t('Adhérence = temps travaillé / temps planifié (indicateur standard).') }}</CardDescription>
      </CardHeader>
      <CardContent class="p-0">
        <Table>
          <TableHeader>
            <TableRow>
              <TableHead>{{ t('Agent') }}</TableHead>
              <TableHead class="text-right">{{ t('Planifié') }}</TableHead>
              <TableHead class="text-right">{{ t('Travaillé') }}</TableHead>
              <TableHead class="text-right">{{ t('Pauses') }}</TableHead>
              <TableHead class="text-right">{{ t('Retards') }}</TableHead>
              <TableHead class="text-right">{{ t('Départs anticipés') }}</TableHead>
              <TableHead class="text-right">{{ t('Absences') }}</TableHead>
              <TableHead class="text-right">{{ t('Adhérence') }}</TableHead>
            </TableRow>
          </TableHeader>
          <TableBody>
            <TableRow v-if="report.agents.length === 0">
              <TableCell colspan="8" class="py-8 text-center text-muted-foreground">{{ t('Aucune donnée.') }}</TableCell>
            </TableRow>
            <TableRow v-for="a in report.agents" :key="a.id">
              <TableCell class="font-medium">{{ a.name }}</TableCell>
              <TableCell class="text-right tabular-nums">{{ hm(a.scheduled_minutes) }}</TableCell>
              <TableCell class="text-right tabular-nums">{{ hm(a.worked_minutes) }}</TableCell>
              <TableCell class="text-right tabular-nums">{{ hm(a.break_minutes) }}</TableCell>
              <TableCell class="text-right tabular-nums">{{ a.late_count }}</TableCell>
              <TableCell class="text-right tabular-nums">{{ a.early_departure_count }}</TableCell>
              <TableCell class="text-right tabular-nums">{{ a.absence_count }}</TableCell>
              <TableCell class="text-right tabular-nums">{{ pct(a.adherence) }}</TableCell>
            </TableRow>
          </TableBody>
        </Table>
        <div v-if="report.agentsTable && report.agentsTable.last_page > 1" class="flex items-center justify-between gap-3 border-t px-4 py-3 text-sm">
          <div class="text-muted-foreground">{{ t('Page') }} {{ report.agentsTable.current_page }} / {{ report.agentsTable.last_page }} ({{ report.agentsTable.total }})</div>
          <div class="flex gap-2">
            <Button variant="outline" size="sm" :disabled="report.agentsTable.current_page <= 1" @click="goToPage(report.agentsTable.current_page - 1)">{{ t('Précédent') }}</Button>
            <Button variant="outline" size="sm" :disabled="report.agentsTable.current_page >= report.agentsTable.last_page" @click="goToPage(report.agentsTable.current_page + 1)">{{ t('Suivant') }}</Button>
          </div>
        </div>
      </CardContent>
    </Card>
  </div>
</template>
