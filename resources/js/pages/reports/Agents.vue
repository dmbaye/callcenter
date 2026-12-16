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

type AgentOption = { name: string; extension: string };
type AgentRow = {
  id: number; name: string; extension: string; offered: number; answered: number; missed: number;
  talk_seconds: number; hold_seconds: number; acw_seconds: number; aht_seconds: number | null;
  ready_seconds: number; paused_seconds: number; wrap_up_seconds: number; occupancy: number | null;
};

const props = defineProps<{
  filters: { from: string; to: string; agent: string };
  report: { summary: { agents: number; offered: number; answered: number; missed: number; talk_seconds: number }; agents: AgentRow[]; pagination?: { total: number; per_page: number; current_page: number; last_page: number } };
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
  window.location.href = `/${slug.value}/reports/agents/export?${new URLSearchParams(q).toString()}`;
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
  router.get(`/${slug.value}/reports/agents`, q, { preserveState: true, preserveScroll: true, replace: true });
}
function goToPage(pageNum: number) { apply({ page: String(pageNum) }); }
</script>

<template>
  <Head :title="t('Rapport agents')" />
  <div class="space-y-6 p-4 md:p-6">
    <div class="flex flex-wrap items-end justify-between gap-4">
      <Heading :title="t('Performance agents')" :description="t('Volume d’appels, temps de traitement et états agent (métriques standardisées).')" />
      <Button v-if="canExport !== false" variant="outline" @click="exportCsv"><Download class="mr-2 size-4" />{{ t('Exporter CSV') }}</Button>
    </div>
    <ReportTabs active="agents" />
    <ReportSavedFilters report-type="agents" :filters="{ ...form, page: undefined }" :saved-reports="savedReports" :can-save="canExport !== false" @load="loadSaved" />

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
              <SelectItem v-for="a in agents" :key="a.extension" :value="a.extension">{{ a.name }} ({{ a.extension }})</SelectItem>
            </SelectContent>
          </Select>
        </div>
      </CardContent>
    </Card>

    <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
      <StatCard v-if="showKpi('total_calls')" :label="t('Agents')" :value="report.summary.agents" />
      <StatCard v-if="showKpi('total_calls')" :label="t('Appels proposés')" :value="report.summary.offered" />
      <StatCard v-if="showKpi('answered_calls')" :label="t('Répondus')" :value="report.summary.answered" />
      <StatCard v-if="showKpi('avg_talk_seconds')" :label="t('Temps de conversation')" :value="formatDuration(report.summary.talk_seconds)" />
    </div>

    <Card>
      <CardHeader>
        <CardTitle>{{ t('Détail par agent') }}</CardTitle>
        <CardDescription>{{ t('AHT = (conversation + attente + post-appel) / appels traités. Formule standard.') }}</CardDescription>
      </CardHeader>
      <CardContent class="p-0">
        <Table>
          <TableHeader>
            <TableRow>
              <TableHead>{{ t('Agent') }}</TableHead>
              <TableHead class="text-right">{{ t('Proposés') }}</TableHead>
              <TableHead class="text-right">{{ t('Répondus') }}</TableHead>
              <TableHead class="text-right">{{ t('Manqués') }}</TableHead>
              <TableHead class="text-right">{{ t('AHT') }}</TableHead>
              <TableHead class="text-right">{{ t('Conversation') }}</TableHead>
              <TableHead class="text-right">{{ t('Post-appel') }}</TableHead>
              <TableHead class="text-right">{{ t('Prêt') }}</TableHead>
              <TableHead class="text-right">{{ t('Pause') }}</TableHead>
              <TableHead class="text-right">{{ t('Occupation') }}</TableHead>
            </TableRow>
          </TableHeader>
          <TableBody>
            <TableRow v-if="report.agents.length === 0">
              <TableCell colspan="10" class="py-8 text-center text-muted-foreground">{{ t('Aucune donnée.') }}</TableCell>
            </TableRow>
            <TableRow v-for="a in report.agents" :key="a.extension">
              <TableCell><div class="font-medium">{{ a.name }}</div><div class="text-xs text-muted-foreground">{{ a.extension }}</div></TableCell>
              <TableCell class="text-right tabular-nums">{{ a.offered }}</TableCell>
              <TableCell class="text-right tabular-nums">{{ a.answered }}</TableCell>
              <TableCell class="text-right tabular-nums">{{ a.missed }}</TableCell>
              <TableCell class="text-right tabular-nums">{{ formatDuration(a.aht_seconds) }}</TableCell>
              <TableCell class="text-right tabular-nums">{{ formatDuration(a.talk_seconds) }}</TableCell>
              <TableCell class="text-right tabular-nums">{{ formatDuration(a.acw_seconds) }}</TableCell>
              <TableCell class="text-right tabular-nums">{{ formatDuration(a.ready_seconds) }}</TableCell>
              <TableCell class="text-right tabular-nums">{{ formatDuration(a.paused_seconds) }}</TableCell>
              <TableCell class="text-right tabular-nums">{{ a.occupancy === null ? '—' : `${a.occupancy}%` }}</TableCell>
            </TableRow>
          </TableBody>
        </Table>
        <div v-if="report.pagination && report.pagination.last_page > 1" class="flex items-center justify-between gap-3 border-t px-4 py-3 text-sm">
          <div class="text-muted-foreground">{{ t('Page') }} {{ report.pagination.current_page }} / {{ report.pagination.last_page }} ({{ report.pagination.total }})</div>
          <div class="flex gap-2">
            <Button variant="outline" size="sm" :disabled="report.pagination.current_page <= 1" @click="goToPage(report.pagination.current_page - 1)">{{ t('Précédent') }}</Button>
            <Button variant="outline" size="sm" :disabled="report.pagination.current_page >= report.pagination.last_page" @click="goToPage(report.pagination.current_page + 1)">{{ t('Suivant') }}</Button>
          </div>
        </div>
      </CardContent>
    </Card>
  </div>
</template>
