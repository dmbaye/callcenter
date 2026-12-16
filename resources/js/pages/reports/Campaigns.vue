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

type CampaignOption = { id: number; name: string };
type Row = {
  id: number; name: string; status: string; contacts_total: number; contacts_done: number;
  attempts: number; unique_contacts_attempted: number; reached: number; unique_reached: number;
  contact_rate: number | null; answer_rate: number | null; callbacks: number; conversions: number; completion_rate: number | null;
};

const props = defineProps<{
  filters: { from: string; to: string; campaign: string };
  report: { summary: { campaigns: number; attempts: number; unique_contacts: number; reached: number; unique_reached: number; contact_rate: number | null; callbacks: number; conversions: number }; byCampaign: Row[]; byCampaignTable?: { data: Row[]; total: number; per_page: number; current_page: number; last_page: number }; results: Array<{ result: string; label: string; count: number }> };
  campaigns: CampaignOption[];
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
  window.location.href = `/${slug.value}/reports/campaigns/export?${new URLSearchParams(q).toString()}`;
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
  router.get(`/${slug.value}/reports/campaigns`, q, { preserveState: true, preserveScroll: true, replace: true });
}
function goToPage(pageNum: number) { apply({ page: String(pageNum) }); }
const pct = (v: number | null) => v === null ? '—' : `${v}%`;
</script>

<template>
  <Head :title="t('Rapport campagnes')" />
  <div class="space-y-6 p-4 md:p-6">
    <div class="flex flex-wrap items-end justify-between gap-4">
      <Heading :title="t('Rapport campagnes')" :description="t('Tentatives, contacts joints, callbacks et conversions (métriques standardisées).')" />
      <Button v-if="canExport !== false" variant="outline" @click="exportCsv"><Download class="mr-2 size-4" />{{ t('Exporter CSV') }}</Button>
    </div>
    <ReportTabs active="campaigns" />
    <ReportSavedFilters report-type="campaigns" :filters="({ ...form })" :saved-reports="savedReports" :can-save="canExport !== false" @load="loadSaved" />

    <Card>
      <CardContent class="grid gap-4 p-4 md:grid-cols-4">
        <div class="grid gap-1.5"><Label>{{ t('Du') }}</Label><Input type="date" v-model="form.from" @change="apply" /></div>
        <div class="grid gap-1.5"><Label>{{ t('Au') }}</Label><Input type="date" v-model="form.to" @change="apply" /></div>
        <div class="grid gap-1.5">
          <Label>{{ t('Campagne') }}</Label>
          <Select v-model="form.campaign" @update:model-value="apply">
            <SelectTrigger><SelectValue :placeholder="t('Toutes les campagnes')" /></SelectTrigger>
            <SelectContent>
              <SelectItem value="all">{{ t('Toutes les campagnes') }}</SelectItem>
              <SelectItem v-for="c in campaigns" :key="c.id" :value="String(c.id)">{{ c.name }}</SelectItem>
            </SelectContent>
          </Select>
        </div>
      </CardContent>
    </Card>

    <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-5">
      <StatCard v-if="showKpi('total_calls')" :label="t('Tentatives')" :value="report.summary.attempts" />
      <StatCard :label="t('Contacts uniques tentés')" :value="report.summary.unique_contacts" />
      <StatCard :label="t('Contacts joints (uniques)')" :value="report.summary.unique_reached" :delta="`${pct(report.summary.contact_rate)} ${t('taux de contact')}`" />
      <StatCard :label="t('Callbacks')" :value="report.summary.callbacks" />
      <StatCard :label="t('Conversions')" :value="report.summary.conversions" tone="good" />
    </div>

    <div class="grid gap-4 xl:grid-cols-3">
      <Card class="xl:col-span-2">
        <CardHeader>
          <CardTitle>{{ t('Campagnes') }}</CardTitle>
          <CardDescription>{{ t('Progression et performance par campagne.') }}</CardDescription>
        </CardHeader>
        <CardContent class="p-0">
          <Table>
            <TableHeader>
              <TableRow>
                <TableHead>{{ t('Campagne') }}</TableHead>
                <TableHead class="text-right">{{ t('Tentatives') }}</TableHead>
                <TableHead class="text-right">{{ t('Uniques') }}</TableHead>
                <TableHead class="text-right">{{ t('Joints') }}</TableHead>
                <TableHead class="text-right">{{ t('Taux contact') }}</TableHead>
                <TableHead class="text-right">{{ t('Callbacks') }}</TableHead>
                <TableHead class="text-right">{{ t('Conversions') }}</TableHead>
                <TableHead class="text-right">{{ t('Avancement') }}</TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              <TableRow v-if="report.byCampaign.length === 0">
                <TableCell colspan="8" class="py-8 text-center text-muted-foreground">{{ t('Aucune donnée.') }}</TableCell>
              </TableRow>
              <TableRow v-for="c in report.byCampaign" :key="c.id">
                <TableCell class="font-medium">{{ c.name }}</TableCell>
                <TableCell class="text-right tabular-nums">{{ c.attempts }}</TableCell>
                <TableCell class="text-right tabular-nums">{{ c.unique_contacts_attempted }}</TableCell>
                <TableCell class="text-right tabular-nums">{{ c.unique_reached }}</TableCell>
                <TableCell class="text-right tabular-nums">{{ pct(c.contact_rate) }}</TableCell>
                <TableCell class="text-right tabular-nums">{{ c.callbacks }}</TableCell>
                <TableCell class="text-right tabular-nums">{{ c.conversions }}</TableCell>
                <TableCell class="text-right tabular-nums">{{ pct(c.completion_rate) }}</TableCell>
              </TableRow>
            </TableBody>
          </Table>
          <div v-if="report.byCampaignTable && report.byCampaignTable.last_page > 1" class="flex items-center justify-between gap-3 border-t px-4 py-3 text-sm">
            <div class="text-muted-foreground">{{ t('Page') }} {{ report.byCampaignTable.current_page }} / {{ report.byCampaignTable.last_page }} ({{ report.byCampaignTable.total }})</div>
            <div class="flex gap-2">
              <Button variant="outline" size="sm" :disabled="report.byCampaignTable.current_page <= 1" @click="goToPage(report.byCampaignTable.current_page - 1)">{{ t('Précédent') }}</Button>
              <Button variant="outline" size="sm" :disabled="report.byCampaignTable.current_page >= report.byCampaignTable.last_page" @click="goToPage(report.byCampaignTable.current_page + 1)">{{ t('Suivant') }}</Button>
            </div>
          </div>
        </CardContent>
      </Card>

      <Card>
        <CardHeader>
          <CardTitle>{{ t('Résultats de tentatives') }}</CardTitle>
          <CardDescription>{{ t('Répartition par résultat.') }}</CardDescription>
        </CardHeader>
        <CardContent>
          <div v-if="report.results.length === 0" class="text-sm text-muted-foreground">{{ t('Aucune donnée.') }}</div>
          <div v-else class="space-y-2">
            <div v-for="r in report.results" :key="r.result" class="flex items-center justify-between gap-3 text-sm">
              <span>{{ r.label }}</span>
              <span class="font-medium tabular-nums">{{ r.count }}</span>
            </div>
          </div>
        </CardContent>
      </Card>
    </div>
  </div>
</template>
