<script setup lang="ts">
import { t } from '@/lib/i18n';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { Activity, ArrowRight, Briefcase, CalendarDays, CheckCircle2, Database, Layers, Phone, Plus, TrendingDown, TrendingUp, UserPlus, Users } from '@lucide/vue';
import { computed, ref } from 'vue';
import Heading from '@/components/Heading.vue';
import { formatDate, formatDateTime } from '@/lib/format';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import type { Team } from '@/types';

type Kpi = { value: number; previous: number; label?: string };

const props = defineProps<{
  filters: { range: string; from: string; to: string };
  kpis: { total_calls: Kpi; new_contacts: Kpi; active_opportunities: Kpi; successful_outcomes: Kpi };
  series: { date: string; calls: number; contacts: number }[];
  pipeline: { object: { name: string; slug: string }; stages: { name: string; count: number; percent: number }[] } | null;
  objects: { id: number; name: string; slug: string; records_count: number }[];
  recentRecords: { id: number; display_name: string | null; object: string | null; created_at: string | null }[];
  recentActivities: { id: number; title: string; type: string; created_at: string | null; meta?: Record<string, any> | null; record_id?: number | null; record_name?: string | null }[];
  topCustomers: { id: number; name: string; phone: string | null; calls_count: number; last_interaction: string | null }[];
  contactObjectSlug: string | null;
  totalRecords: number;
  canConfigure: boolean;
}>();

defineOptions({
  layout: (p: { currentTeam?: Team | null }) => ({
    breadcrumbs: [
      { title: t('CRM'), href: p.currentTeam ? `/${p.currentTeam.slug}/crm` : '/' },
      { title: t('Dashboard'), href: p.currentTeam ? `/${p.currentTeam.slug}/crm/dashboard` : '/' },
    ],
  }),
});

const page = usePage();
const slug = computed(() => (page.props.currentTeam as any)?.slug ?? '');
const range = ref(props.filters.range || '30d');
const metric = ref<'calls' | 'contacts'>('calls');

function applyRange(next: string) {
  range.value = next;
  router.get(`/${slug.value}/crm/dashboard`, { range: next }, { preserveState: true, preserveScroll: true, replace: true });
}

function delta(kpi: Kpi) {
  if (kpi.previous === 0) return kpi.value > 0 ? 100 : 0;
  return Math.round(((kpi.value - kpi.previous) / kpi.previous) * 100);
}

function spark(values: number[]) {
  const max = Math.max(...values, 1);
  return values.map((v, i) => `${(i / Math.max(values.length - 1, 1)) * 100},${30 - (v / max) * 24}`).join(' ');
}

const cards = computed(() => {
  const s = props.series.length ? props.series : [{ date: '', calls: 0, contacts: 0 }];
  return [
    { key: 'calls', label: t('Total appels'), value: props.kpis.total_calls.value, change: delta(props.kpis.total_calls), icon: Phone, color: 'text-blue-600', bg: 'bg-blue-50 dark:bg-blue-950/30', stroke: '#2563eb', points: spark(s.map((x) => x.calls)) },
    { key: 'contacts', label: t('Nouveaux contacts'), value: props.kpis.new_contacts.value, change: delta(props.kpis.new_contacts), icon: UserPlus, color: 'text-violet-600', bg: 'bg-violet-50 dark:bg-violet-950/30', stroke: '#7c3aed', points: spark(s.map((x) => x.contacts)) },
    { key: 'opps', label: props.kpis.active_opportunities.label || t('Opportunités actives'), value: props.kpis.active_opportunities.value, change: delta(props.kpis.active_opportunities), icon: Briefcase, color: 'text-emerald-600', bg: 'bg-emerald-50 dark:bg-emerald-950/30', stroke: '#059669', points: spark(s.map((x) => x.calls + x.contacts)) },
    { key: 'success', label: t('Résultats réussis'), value: props.kpis.successful_outcomes.value, change: delta(props.kpis.successful_outcomes), icon: CheckCircle2, color: 'text-orange-600', bg: 'bg-orange-50 dark:bg-orange-950/30', stroke: '#ea580c', points: spark(s.map((x, i) => Math.max(0, x.calls - (x.contacts / 2)))) },
  ];
});

const chartValues = computed(() => props.series.map((p) => metric.value === 'calls' ? p.calls : p.contacts));
const chartMax = computed(() => Math.max(...chartValues.value, 1));
const chartPoints = computed(() => {
  const vals = chartValues.value;
  if (!vals.length) return '';
  return vals.map((v, i) => {
    const x = (i / Math.max(vals.length - 1, 1)) * 100;
    const y = 40 - (v / chartMax.value) * 32 - 4;
    return `${x},${y}`;
  }).join(' ');
});
const chartArea = computed(() => {
  if (!chartPoints.value) return '';
  return `0,40 ${chartPoints.value} 100,40`;
});

const outcomeLabels: Record<string, string> = {
  no_answer: t('Sans réponse'), answered: t('Répondu'), busy: t('Occupé'), voicemail: t('Messagerie'),
  callback: t('Rappel'), sale: t('Vente'), not_interested: t('Pas intéressé'), wrong_number: t('Mauvais numéro'),
  unknown: t('Inconnu'), resolved: t('Résolu'), no_sale: t('Sans vente'), other: t('Autre'),
};

function humanActivityTitle(activity: { title: string; type: string; meta?: Record<string, any> | null }) {
  if (activity.type === 'call_outcome') {
    const code = activity.meta?.outcome ?? activity.title.replace(/^Call outcome:\s*/i, '').trim();
    const label = activity.meta?.outcome_label || outcomeLabels[code] || code || t('Inconnu');
    return t('Résultat d’appel : :outcome', { outcome: label });
  }
  return activity.title;
}
function humanActivityType(type: string) {
  return ({ call_outcome: t("Résultat d'appel"), automation: t('Automatisation'), note: t('Note') } as Record<string, string>)[type] ?? type;
}
function fmtDate(value: string | null | undefined) {
  return formatDateTime(value);
}
function fmtShortDate(value: string | null | undefined) {
  return formatDate(value);
}
</script>

<template>
  <Head :title="t('Dashboard CRM')" />

  <div class="flex h-full flex-1 flex-col gap-5 overflow-x-auto rounded-xl bg-slate-50/60 p-4 dark:bg-transparent">
    <div class="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
      <div>
        <Heading :title="t('Dashboard CRM')" :description="t('Suivez vos relations clients, vos appels et vos opportunités.')" />
      </div>
      <div class="flex flex-wrap items-center gap-2">
        <div class="inline-flex items-center rounded-full border bg-background p-1 shadow-sm">
          <button v-for="opt in [{v:'today',l:t('Aujourd’hui')},{v:'7d',l:t('7 jours')},{v:'30d',l:t('30 jours')}]" :key="opt.v" type="button" class="rounded-full px-3 py-1.5 text-sm font-medium transition" :class="range===opt.v ? 'bg-primary text-primary-foreground shadow-sm' : 'text-muted-foreground hover:text-foreground'" @click="applyRange(opt.v)">
            {{ opt.l }}
          </button>
        </div>
        <Button v-if="props.canConfigure" as-child>
          <Link :href="`/${slug}/crm/builder/create`"><Plus class="mr-2 size-4" />{{ t('Créer un objet') }}</Link>
        </Button>
      </div>
    </div>

    <!-- KPI cards -->
    <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
      <Card v-for="card in cards" :key="card.key" class="overflow-hidden border-slate-200/80 shadow-sm">
        <CardContent class="p-5">
          <div class="flex items-start justify-between gap-3">
            <div>
              <p class="text-sm font-medium text-muted-foreground">{{ card.label }}</p>
              <div class="mt-2 flex items-end gap-2">
                <p class="text-3xl font-semibold tracking-tight">{{ card.value }}</p>
                <span class="mb-1 inline-flex items-center gap-1 rounded-full px-1.5 py-0.5 text-xs font-medium" :class="card.change >= 0 ? 'bg-emerald-50 text-emerald-700 dark:bg-emerald-950/40 dark:text-emerald-400' : 'bg-rose-50 text-rose-700 dark:bg-rose-950/40 dark:text-rose-400'">
                  <TrendingUp v-if="card.change >= 0" class="size-3" />
                  <TrendingDown v-else class="size-3" />
                  {{ Math.abs(card.change) }}%
                </span>
              </div>
              <p class="mt-1 text-xs text-muted-foreground">{{ t('vs période précédente') }}</p>
            </div>
            <div class="flex size-10 shrink-0 items-center justify-center rounded-xl" :class="card.bg">
              <component :is="card.icon" class="size-5" :class="card.color" />
            </div>
          </div>
          <svg viewBox="0 0 100 30" class="mt-4 h-12 w-full" preserveAspectRatio="none" aria-hidden="true">
            <polyline :points="card.points" fill="none" :stroke="card.stroke" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" opacity="0.9" vector-effect="non-scaling-stroke" />
          </svg>
        </CardContent>
      </Card>
    </div>

    <!-- Main analytics -->
    <div class="grid gap-4 xl:grid-cols-3">
      <Card class="overflow-hidden border-slate-200/80 shadow-sm">
        <CardHeader class="border-b bg-white/60 dark:bg-transparent">
          <div class="flex items-center justify-between gap-3">
            <div>
              <CardTitle>{{ t('Pipeline CRM') }}</CardTitle>
              <CardDescription>{{ pipeline ? pipeline.object.name : t('Répartition des opportunités') }}</CardDescription>
            </div>
            <Badge v-if="pipeline" variant="secondary" class="rounded-full">{{ pipeline.stages.reduce((a,s)=>a+s.count,0) }}</Badge>
          </div>
        </CardHeader>
        <CardContent class="p-5">
          <div v-if="pipeline && pipeline.stages.length" class="space-y-4">
            <div v-for="(stage, i) in pipeline.stages" :key="stage.name" class="space-y-1.5">
              <div class="flex items-center justify-between gap-3 text-sm">
                <span class="font-medium">{{ stage.name }}</span>
                <span class="text-muted-foreground">{{ stage.count }} · {{ stage.percent }}%</span>
              </div>
              <div class="h-2.5 overflow-hidden rounded-full bg-slate-100 dark:bg-slate-800">
                <div class="h-full rounded-full transition-all" :style="{ width: `${Math.max(stage.percent, 4)}%`, backgroundColor: ['#3b82f6','#8b5cf6','#06b6d4','#10b981','#f59e0b','#ef4444'][i % 6] }" />
              </div>
            </div>
            <Link :href="`/${slug}/crm/${pipeline.object.slug}`" class="mt-2 inline-flex items-center gap-1 text-sm font-medium text-primary hover:underline">
              {{ t('Voir :name', { name: pipeline.object.name.toLowerCase() }) }} <ArrowRight class="size-4" />
            </Link>
          </div>
          <div v-else class="flex flex-col items-center justify-center py-10 text-center">
            <div class="mb-3 flex size-12 items-center justify-center rounded-full bg-muted"><Briefcase class="size-5 text-muted-foreground" /></div>
            <p class="font-medium">{{ t('Aucun pipeline configuré') }}</p>
            <p class="mt-1 max-w-xs text-sm text-muted-foreground">{{ t('Créez un objet Opportunités avec un champ “étape/statut” pour voir le pipeline.') }}</p>
            <Button v-if="props.canConfigure" variant="outline" size="sm" class="mt-4" @click="applyRange(range)">{{ t('Actualiser') }}</Button>
          </div>
        </CardContent>
      </Card>

      <Card class="overflow-hidden border-slate-200/80 shadow-sm xl:col-span-2">
        <CardHeader class="border-b bg-white/60 dark:bg-transparent">
          <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
            <div>
              <CardTitle>{{ t('Aperçu des appels et activités CRM') }}</CardTitle>
              <CardDescription>{{ t('Évolution sur la période sélectionnée.') }}</CardDescription>
            </div>
            <div class="inline-flex items-center gap-1 rounded-full border bg-muted/40 p-1">
              <button type="button" class="rounded-full px-4 py-1.5 text-sm font-medium transition-colors" :class="metric==='calls' ? 'bg-primary text-primary-foreground shadow-sm' : 'text-muted-foreground hover:text-foreground'" @click="metric='calls'">{{ t('Appels') }}</button>
              <button type="button" class="rounded-full px-4 py-1.5 text-sm font-medium transition-colors" :class="metric==='contacts' ? 'bg-primary text-primary-foreground shadow-sm' : 'text-muted-foreground hover:text-foreground'" @click="metric='contacts'">{{ t('Nouveaux contacts') }}</button>
            </div>
          </div>
        </CardHeader>
        <CardContent class="p-5">
          <div v-if="series.length" class="space-y-4">
            <div class="flex items-center gap-4 text-xs text-muted-foreground">
              <span class="inline-flex items-center gap-2"><span class="size-2.5 rounded-full" :style="{backgroundColor: metric==='calls' ? '#2563eb' : '#7c3aed'}"></span>{{ metric==='calls' ? t('Appels') : t('Nouveaux contacts') }}</span>
              <span>{{ t('Max') }}: {{ chartMax }}</span>
            </div>
            <svg viewBox="0 0 100 40" class="h-64 w-full" preserveAspectRatio="none" aria-hidden="true">
              <defs>
                <linearGradient id="crmArea" x1="0" y1="0" x2="0" y2="1">
                  <stop offset="0%" :stop-color="metric==='calls' ? '#2563eb' : '#7c3aed'" stop-opacity="0.25" />
                  <stop offset="100%" :stop-color="metric==='calls' ? '#2563eb' : '#7c3aed'" stop-opacity="0" />
                </linearGradient>
              </defs>
              <line x1="0" y1="8" x2="100" y2="8" stroke="currentColor" class="text-slate-200 dark:text-slate-700" stroke-width="0.3" />
              <line x1="0" y1="20" x2="100" y2="20" stroke="currentColor" class="text-slate-200 dark:text-slate-700" stroke-width="0.3" />
              <line x1="0" y1="32" x2="100" y2="32" stroke="currentColor" class="text-slate-200 dark:text-slate-700" stroke-width="0.3" />
              <polygon v-if="chartArea" :points="chartArea" fill="url(#crmArea)" />
              <polyline v-if="chartPoints" :points="chartPoints" fill="none" :stroke="metric==='calls' ? '#2563eb' : '#7c3aed'" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" vector-effect="non-scaling-stroke" />
            </svg>
            <div class="flex justify-between gap-2 text-[11px] text-muted-foreground">
              <span>{{ fmtShortDate(series[0]?.date) }}</span>
              <span>{{ fmtShortDate(series[Math.floor(series.length/2)]?.date) }}</span>
              <span>{{ fmtShortDate(series[series.length-1]?.date) }}</span>
            </div>
          </div>
          <div v-else class="py-12 text-center text-sm text-muted-foreground">{{ t('Aucune donnée pour la période.') }}</div>
        </CardContent>
      </Card>
    </div>

    <!-- Bottom section -->
    <div class="grid gap-4 xl:grid-cols-3">
      <Card class="overflow-hidden border-slate-200/80 shadow-sm">
        <CardHeader class="border-b bg-white/60 dark:bg-transparent">
          <div class="flex items-center justify-between gap-3">
            <div>
              <CardTitle>{{ t('Meilleurs clients') }}</CardTitle>
              <CardDescription>{{ t('Contacts récents et interactions.') }}</CardDescription>
            </div>
            <Button v-if="contactObjectSlug" variant="ghost" size="sm" as-child><Link :href="`/${slug}/crm/${contactObjectSlug}`">{{ t('Voir tout') }}</Link></Button>
          </div>
        </CardHeader>
        <CardContent class="p-0">
          <Table>
            <TableHeader>
              <TableRow class="bg-muted/20 hover:bg-muted/20">
                <TableHead>{{ t('Client') }}</TableHead>
                <TableHead>{{ t('Appels') }}</TableHead>
                <TableHead>{{ t('Dernière interaction') }}</TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              <TableRow v-for="c in topCustomers" :key="c.id" class="cursor-pointer" @click="router.visit(`/${slug}/crm/records/${c.id}`)">
                <TableCell>
                  <div class="font-medium">{{ c.name }}</div>
                  <div class="text-xs text-muted-foreground">{{ c.phone || '—' }}</div>
                </TableCell>
                <TableCell><Badge variant="secondary" class="rounded-full">{{ c.calls_count }}</Badge></TableCell>
                <TableCell class="text-muted-foreground">{{ fmtShortDate(c.last_interaction) }}</TableCell>
              </TableRow>
              <TableRow v-if="topCustomers.length === 0">
                <TableCell colspan="3" class="py-10 text-center text-muted-foreground">{{ t('Aucun client pour le moment.') }}</TableCell>
              </TableRow>
            </TableBody>
          </Table>
        </CardContent>
      </Card>

      <Card class="overflow-hidden border-slate-200/80 shadow-sm">
        <CardHeader class="border-b bg-white/60 dark:bg-transparent">
          <div class="flex items-center justify-between gap-3">
            <div>
              <CardTitle>{{ t('Activités récentes') }}</CardTitle>
              <CardDescription>{{ t('Derniers événements CRM.') }}</CardDescription>
            </div>
            <Activity class="size-4 text-muted-foreground" />
          </div>
        </CardHeader>
        <CardContent class="p-0">
          <div class="divide-y">
            <component :is="a.record_id ? Link : 'div'" v-for="a in recentActivities" :key="a.id" :href="a.record_id ? `/${slug}/crm/records/${a.record_id}` : undefined" class="flex items-start gap-3 px-5 py-4" :class="a.record_id ? 'hover:bg-muted/30' : ''">
              <div class="mt-0.5 flex size-8 shrink-0 items-center justify-center rounded-full bg-primary/10 text-primary">
                <Phone v-if="a.type === 'call_outcome'" class="size-4" />
                <Activity v-else class="size-4" />
              </div>
              <div class="min-w-0 flex-1">
                <p class="text-sm font-medium leading-5">{{ humanActivityTitle(a) }}</p>
                <div class="mt-1 flex flex-wrap items-center gap-2 text-xs text-muted-foreground">
                  <span>{{ humanActivityType(a.type) }}</span>
                  <span v-if="a.record_name">· {{ a.record_name }}</span>
                </div>
              </div>
              <span class="shrink-0 text-xs text-muted-foreground">{{ fmtDate(a.created_at) }}</span>
            </component>
            <div v-if="recentActivities.length === 0" class="px-5 py-10 text-center text-sm text-muted-foreground">{{ t('Aucune activité récente.') }}</div>
          </div>
        </CardContent>
      </Card>

      <Card class="overflow-hidden border-blue-200/70 bg-gradient-to-br from-blue-50 to-white shadow-sm dark:border-blue-900/40 dark:from-blue-950/20 dark:to-background">
        <CardHeader>
          <div class="flex size-12 items-center justify-center rounded-2xl bg-blue-600 text-white shadow-sm">
            <Layers class="size-6" />
          </div>
          <CardTitle class="mt-4">{{ t('Créer des objets CRM personnalisés') }}</CardTitle>
          <CardDescription class="text-sm leading-6">
            {{ t('Suivez les informations importantes pour votre activité avec des objets et champs personnalisés.') }}
          </CardDescription>
        </CardHeader>
        <CardContent class="space-y-4">
          <div class="space-y-2 text-sm text-muted-foreground">
            <div class="flex items-center gap-2"><Database class="size-4 text-blue-600" />{{ t('Objets métier adaptés à votre équipe') }}</div>
            <div class="flex items-center gap-2"><Users class="size-4 text-blue-600" />{{ t('Champs, relations et vues par objet') }}</div>
            <div class="flex items-center gap-2"><CalendarDays class="size-4 text-blue-600" />{{ t('Activités et suivi client centralisés') }}</div>
          </div>
          <Button v-if="props.canConfigure" as-child class="w-full sm:w-auto">
            <Link :href="`/${slug}/crm/builder/create`">{{ t('Créer un objet') }}</Link>
          </Button>
          <p v-else class="text-sm text-muted-foreground">{{ t('Contactez un administrateur pour configurer les objets CRM.') }}</p>
        </CardContent>
      </Card>
    </div>
  </div>
</template>
