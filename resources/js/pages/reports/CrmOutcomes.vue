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

type FieldOption = { id: number; label: string; type: string };

const props = defineProps<{
  filters: { from: string; to: string; field_id: string };
  report: {
    summary: { outcomes_total: number; records_created: number; objects: number };
    outcomes: Array<{ outcome: string; count: number }>;
    mappedOutcomes: Array<{ category: string; count: number }>;
    objects: Array<{ id: number; name: string; slug: string; records_created: number }>;
    fieldBreakdown: Array<{ value: string; count: number }>;
    fieldOptions: FieldOption[];
  };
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
  window.location.href = `/${slug.value}/reports/crm-outcomes/export?${new URLSearchParams(q).toString()}`;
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
  router.get(`/${slug.value}/reports/crm-outcomes`, q, { preserveState: true, preserveScroll: true, replace: true });
}
function goToPage(pageNum: number) { apply({ page: String(pageNum) }); }

const outcomeLabel = (value: string) => {
  const labels: Record<string, string> = { resolved: t('Résolu'), callback: t('Rappel'), voicemail: t('Messagerie'), no_answer: t('Sans réponse'), busy: t('Occupé'), failed: t('Échoué'), abandoned: t('Abandonné'), transferred: t('Transféré') };
  return labels[value] ?? value;
};
</script>

<template>
  <Head :title="t('Rapport CRM & résultats')" />
  <div class="space-y-6 p-4 md:p-6">
    <div class="flex flex-wrap items-end justify-between gap-4">
      <Heading :title="t('CRM & résultats business')" :description="t('Résultats d’appels, catégories business (mapping tenant) et répartition par champs CRM.')" />
      <Button v-if="canExport !== false" variant="outline" @click="exportCsv"><Download class="mr-2 size-4" />{{ t('Exporter CSV') }}</Button>
    </div>
    <ReportTabs active="crm-outcomes" />
    <ReportSavedFilters report-type="crm-outcomes" :filters="({ ...form })" :saved-reports="savedReports" :can-save="canExport !== false" @load="loadSaved" />

    <Card>
      <CardContent class="grid gap-4 p-4 md:grid-cols-4">
        <div class="grid gap-1.5"><Label>{{ t('Du') }}</Label><Input type="date" v-model="form.from" @change="apply" /></div>
        <div class="grid gap-1.5"><Label>{{ t('Au') }}</Label><Input type="date" v-model="form.to" @change="apply" /></div>
        <div class="grid gap-1.5 md:col-span-2">
          <Label>{{ t('Grouper par champ CRM (dimension)') }}</Label>
          <Select v-model="form.field_id" @update:model-value="apply">
            <SelectTrigger><SelectValue :placeholder="t('Aucun (choisir un champ)')" /></SelectTrigger>
            <SelectContent>
              <SelectItem value="all">{{ t('Aucun') }}</SelectItem>
              <SelectItem v-for="f in report.fieldOptions" :key="f.id" :value="String(f.id)">{{ f.label }}</SelectItem>
            </SelectContent>
          </Select>
        </div>
      </CardContent>
    </Card>

    <div class="grid gap-4 md:grid-cols-3">
      <StatCard :label="t('Résultats d\'appel')" :value="report.summary.outcomes_total" />
      <StatCard :label="t('Fiches CRM créées')" :value="report.summary.records_created" />
      <StatCard :label="t('Objets CRM')" :value="report.summary.objects" />
    </div>

    <div class="grid gap-4 xl:grid-cols-3">
      <Card>
        <CardHeader><CardTitle>{{ t('Résultats (standard)') }}</CardTitle><CardDescription>{{ t('Issue d’appel enregistrée.') }}</CardDescription></CardHeader>
        <CardContent class="space-y-2">
          <div v-if="report.outcomes.length === 0" class="text-sm text-muted-foreground">{{ t('Aucune donnée.') }}</div>
          <div v-for="row in report.outcomes" :key="row.outcome" class="flex items-center justify-between gap-3 text-sm">
            <span>{{ outcomeLabel(row.outcome) }}</span>
            <span class="font-medium tabular-nums">{{ row.count }}</span>
          </div>
        </CardContent>
      </Card>

      <Card>
        <CardHeader><CardTitle>{{ t('Catégories business') }}</CardTitle><CardDescription>{{ t('Mapping tenant des résultats (configurable), métrique de base standard.') }}</CardDescription></CardHeader>
        <CardContent class="space-y-2">
          <div v-if="report.mappedOutcomes.length === 0" class="text-sm text-muted-foreground">{{ t('Aucune donnée.') }}</div>
          <div v-for="row in report.mappedOutcomes" :key="row.category" class="flex items-center justify-between gap-3 text-sm">
            <span class="capitalize">{{ row.category.replace('_', ' ') }}</span>
            <span class="font-medium tabular-nums">{{ row.count }}</span>
          </div>
        </CardContent>
      </Card>

      <Card>
        <CardHeader><CardTitle>{{ t('Fiches créées par objet') }}</CardTitle><CardDescription>{{ t('Volume CRM sur la période.') }}</CardDescription></CardHeader>
        <CardContent class="space-y-2">
          <div v-if="report.objects.length === 0" class="text-sm text-muted-foreground">{{ t('Aucun objet CRM.') }}</div>
          <div v-for="obj in report.objects" :key="obj.id" class="flex items-center justify-between gap-3 text-sm">
            <span>{{ obj.name }}</span>
            <span class="font-medium tabular-nums">{{ obj.records_created }}</span>
          </div>
        </CardContent>
      </Card>
    </div>

    <Card>
      <CardHeader>
        <CardTitle>{{ t('Répartition par champ CRM') }}</CardTitle>
        <CardDescription>{{ t('Dimension configurable: choisissez un champ CRM pour grouper les fiches créées.') }}</CardDescription>
      </CardHeader>
      <CardContent class="p-0">
        <Table>
          <TableHeader>
            <TableRow>
              <TableHead>{{ t('Valeur') }}</TableHead>
              <TableHead class="text-right">{{ t('Fiches') }}</TableHead>
            </TableRow>
          </TableHeader>
          <TableBody>
            <TableRow v-if="form.field_id === 'all'">
              <TableCell colspan="2" class="py-8 text-center text-muted-foreground">{{ t('Sélectionnez un champ CRM pour afficher la répartition.') }}</TableCell>
            </TableRow>
            <TableRow v-else-if="report.fieldBreakdown.length === 0">
              <TableCell colspan="2" class="py-8 text-center text-muted-foreground">{{ t('Aucune donnée pour ce champ.') }}</TableCell>
            </TableRow>
            <TableRow v-for="row in report.fieldBreakdown" :key="row.value">
              <TableCell>{{ row.value }}</TableCell>
              <TableCell class="text-right tabular-nums">{{ row.count }}</TableCell>
            </TableRow>
          </TableBody>
        </Table>
      </CardContent>
    </Card>
  </div>
</template>
