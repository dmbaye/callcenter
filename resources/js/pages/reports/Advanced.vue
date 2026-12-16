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
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';

const props = defineProps<{
  filters: { from: string; to: string; page?: number; per_page?: number };
  report: any;
  canExport?: boolean;
  savedReports?: Array<{ id: number; name: string; filters: Record<string, string> | null; is_shared: boolean }>;
}>();

const page = usePage();
const slug = computed(() => (page.props.currentTeam as { slug?: string } | null)?.slug ?? '');
const form = reactive({ ...props.filters });
watch(() => props.filters, (f) => Object.assign(form, f), { deep: true });

function loadSaved(filters: Record<string, string>) {
  Object.assign(form, { ...filters });
  apply();
}
function apply(extra?: unknown) {
  const extraObj = (extra && typeof extra === 'object' && !Array.isArray(extra)) ? (extra as Record<string, string>) : {};
  const q: Record<string, string> = { from: String(form.from ?? ''), to: String(form.to ?? ''), ...extraObj };
  if (!('page' in extraObj)) delete q.page;
  router.get(`/${slug.value}/reports/advanced`, q, { preserveState: true, preserveScroll: true, replace: true });
}
function goToPage(pageNum: number) { apply({ page: String(pageNum) }); }
function exportCsv() {
  const q: Record<string, string> = { from: form.from, to: form.to };
  window.location.href = `/${slug.value}/reports/advanced/export?${new URLSearchParams(q).toString()}`;
}
const pct = (v: number | null | undefined) => v == null ? '—' : `${v}%`;
</script>

<template>
  <Head :title="t('Rapports avancés')" />
  <div class="space-y-6 p-4 md:p-6">
    <div class="flex flex-wrap items-end justify-between gap-4">
      <Heading :title="t('Rapports avancés')" :description="t('FCR, répétitions, callbacks, coûts, CSAT, funnel et prévision (métriques standardisées).')" />
      <Button v-if="canExport !== false" variant="outline" @click="exportCsv"><Download class="mr-2 size-4" />{{ t('Exporter CSV') }}</Button>
    </div>
    <ReportTabs active="advanced" />
    <ReportSavedFilters report-type="advanced" :filters="({ from: form.from, to: form.to })" :saved-reports="savedReports" :can-save="canExport !== false" @load="loadSaved" />

    <Card>
      <CardContent class="grid gap-4 p-4 md:grid-cols-3">
        <div class="grid gap-1.5"><Label>{{ t('Du') }}</Label><Input type="date" v-model="form.from" @change="apply" /></div>
        <div class="grid gap-1.5"><Label>{{ t('Au') }}</Label><Input type="date" v-model="form.to" @change="apply" /></div>
      </CardContent>
    </Card>

    <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
      <StatCard :label="t('FCR (1er contact)')" :value="pct(report.fcr?.rate)" :delta="`${report.fcr?.resolved_first_contact ?? 0}/${report.fcr?.eligible ?? 0}`" />
      <StatCard :label="t('Appelants répétitifs')" :value="report.repeatContacts?.repeat_callers ?? 0" :delta="pct(report.repeatContacts?.repeat_rate)" :tone="(report.repeatContacts?.repeat_callers ?? 0) > 0 ? 'warn' : 'default'" />
      <StatCard :label="t('Callbacks (période)')" :value="report.callbackEffectiveness?.callbacks_scheduled ?? 0" :delta="`${t('Résolus')}: ${report.callbackEffectiveness?.resolved_after_callbacks_period ?? 0}`" />
      <StatCard :label="t('CSAT moyen')" :value="report.csat?.average_score ?? '—'" :delta="`${report.csat?.count ?? 0} ${t('réponses')}`" />
    </div>

    <div class="grid gap-4 xl:grid-cols-2">
      <Card>
        <CardHeader><CardTitle>{{ t('Funnel ventes / résolution') }}</CardTitle><CardDescription>{{ t('Appels → répondus → qualifiés → conversions (résultat standard).') }}</CardDescription></CardHeader>
        <CardContent class="space-y-2 text-sm">
          <div class="flex justify-between"><span>{{ t('Appels') }}</span><span class="font-medium">{{ report.funnel?.calls ?? 0 }}</span></div>
          <div class="flex justify-between"><span>{{ t('Répondus') }}</span><span class="font-medium">{{ report.funnel?.answered ?? 0 }}</span></div>
          <div class="flex justify-between"><span>{{ t('Qualifiés / suivi') }}</span><span class="font-medium">{{ report.funnel?.qualified ?? 0 }}</span></div>
          <div class="flex justify-between"><span>{{ t('Conversions / résolus') }}</span><span class="font-medium">{{ report.funnel?.conversions ?? 0 }}</span></div>
        </CardContent>
      </Card>

      <Card>
        <CardHeader><CardTitle>{{ t('Coûts téléphonie') }}</CardTitle><CardDescription>{{ t('Usage sortant (si disponible).') }}</CardDescription></CardHeader>
        <CardContent class="text-sm">
          <pre class="whitespace-pre-wrap text-xs text-muted-foreground">{{ JSON.stringify(report.costs ?? {}, null, 2) }}</pre>
        </CardContent>
      </Card>
    </div>

    <Card>
      <CardHeader><CardTitle>{{ t('Contacts répétitifs (top 10)') }}</CardTitle><CardDescription>{{ t('Clients ayant appelé plusieurs fois sur la période.') }}</CardDescription></CardHeader>
      <CardContent class="p-0">
        <Table>
          <TableHeader><TableRow><TableHead>{{ t('Numéro') }}</TableHead><TableHead class="text-right">{{ t('Appels') }}</TableHead></TableRow></TableHeader>
          <TableBody>
            <TableRow v-if="!(report.repeatContactsTable?.data ?? report.repeatContacts?.top_repeat ?? []).length"><TableCell colspan="2" class="py-8 text-center text-muted-foreground">{{ t('Aucune donnée.') }}</TableCell></TableRow>
            <TableRow v-for="row in (report.repeatContactsTable?.data ?? report.repeatContacts?.top_repeat ?? [])" :key="row.number">
              <TableCell class="font-mono">{{ row.number }}</TableCell>
              <TableCell class="text-right tabular-nums">{{ row.calls }}</TableCell>
            </TableRow>
          </TableBody>
        </Table>
        <div v-if="report.repeatContactsTable && report.repeatContactsTable.last_page > 1" class="flex items-center justify-between gap-3 border-t px-4 py-3 text-sm">
          <div class="text-muted-foreground">{{ t('Page') }} {{ report.repeatContactsTable.current_page }} / {{ report.repeatContactsTable.last_page }} ({{ report.repeatContactsTable.total }})</div>
          <div class="flex gap-2">
            <Button variant="outline" size="sm" :disabled="report.repeatContactsTable.current_page <= 1" @click="goToPage(report.repeatContactsTable.current_page - 1)">{{ t('Précédent') }}</Button>
            <Button variant="outline" size="sm" :disabled="report.repeatContactsTable.current_page >= report.repeatContactsTable.last_page" @click="goToPage(report.repeatContactsTable.current_page + 1)">{{ t('Suivant') }}</Button>
          </div>
        </div>
      </CardContent>
    </Card>

    <Card>
      <CardHeader><CardTitle>{{ t('Prévision / volume par heure') }}</CardTitle><CardDescription>{{ t('Moyenne simple par heure sur la période sélectionnée (base de prévision).') }}</CardDescription></CardHeader>
      <CardContent class="p-0">
        <Table>
          <TableHeader><TableRow><TableHead>{{ t('Heure') }}</TableHead><TableHead class="text-right">{{ t('Volume moyen') }}</TableHead></TableRow></TableHeader>
          <TableBody>
            <TableRow v-if="!(report.forecast?.by_hour ?? []).length"><TableCell colspan="2" class="py-8 text-center text-muted-foreground">{{ t('Aucune donnée.') }}</TableCell></TableRow>
            <TableRow v-for="row in (report.forecast?.by_hour ?? [])" :key="row.hour">
              <TableCell>{{ row.hour }}</TableCell>
              <TableCell class="text-right tabular-nums">{{ row.avg }}</TableCell>
            </TableRow>
          </TableBody>
        </Table>
      </CardContent>
    </Card>
  </div>
</template>
