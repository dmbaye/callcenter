<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import Heading from '@/components/Heading.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { t } from '@/lib/i18n';

const props = defineProps<{
  settings: {
    service_level: { target_seconds: number; short_abandon_seconds: number; count_abandoned: boolean };
    dashboard_kpis: string[];
    outcome_mappings: Record<string, string>;
  };
  defaults: { dashboard_kpis: string[]; outcome_mappings: Record<string, string> };
}>();

defineOptions({
  layout: {
    breadcrumbs: [{ title: t('Rapports'), href: '/settings/reporting' }],
  },
});

const form = useForm({
  service_level: {
    target_seconds: props.settings.service_level?.target_seconds ?? 20,
    short_abandon_seconds: props.settings.service_level?.short_abandon_seconds ?? 5,
    count_abandoned: Boolean(props.settings.service_level?.count_abandoned ?? false),
  },
  dashboard_kpis: [...(props.settings.dashboard_kpis ?? props.defaults.dashboard_kpis ?? [])],
  outcome_mappings: { ...(props.defaults.outcome_mappings ?? {}), ...(props.settings.outcome_mappings ?? {}) },
  alerts: {
    abandonment_rate_max: (props.settings as any).alerts?.abandonment_rate_max ?? '',
    service_level_min: (props.settings as any).alerts?.service_level_min ?? '',
    missed_calls_max: (props.settings as any).alerts?.missed_calls_max ?? '',
  },
  access: {
    view_reports: [...((props.settings as any).access?.view_reports ?? (props.defaults as any).access?.view_reports ?? ['owner','admin','supervisor','agent'])],
    view_team_reports: [...((props.settings as any).access?.view_team_reports ?? (props.defaults as any).access?.view_team_reports ?? ['owner','admin','supervisor'])],
    view_personal_reports: [...((props.settings as any).access?.view_personal_reports ?? (props.defaults as any).access?.view_personal_reports ?? ['owner','admin','supervisor','agent'])],
    view_costs: [...((props.settings as any).access?.view_costs ?? (props.defaults as any).access?.view_costs ?? ['owner','admin'])],
    view_recordings: [...((props.settings as any).access?.view_recordings ?? (props.defaults as any).access?.view_recordings ?? ['owner','admin','supervisor'])],
    export_reports: [...((props.settings as any).access?.export_reports ?? (props.defaults as any).access?.export_reports ?? ['owner','admin','supervisor'])],
  },
});

const kpiOptions = [
  { value: 'total_calls', label: 'Total des appels' },
  { value: 'answered_calls', label: 'Appels répondus' },
  { value: 'missed_calls', label: 'Appels manqués' },
  { value: 'answer_rate', label: "Taux de réponse" },
  { value: 'avg_talk_seconds', label: 'Durée moyenne de conversation' },
  { value: 'avg_wait_seconds', label: "Temps d'attente moyen" },
  { value: 'service_level', label: 'Niveau de service' },
  { value: 'abandonment_rate', label: "Taux d'abandon" },
];

const roleOptions = [
  { value: 'owner', label: 'Owner' },
  { value: 'admin', label: 'Admin' },
  { value: 'supervisor', label: 'Supervisor' },
  { value: 'agent', label: 'Agent' },
];
const accessRows = [
  { key: 'view_reports', label: 'Voir les rapports' },
  { key: 'view_team_reports', label: 'Voir rapports équipe' },
  { key: 'view_personal_reports', label: 'Voir rapports personnels' },
  { key: 'view_costs', label: 'Voir les coûts' },
  { key: 'view_recordings', label: 'Voir les enregistrements' },
  { key: 'export_reports', label: 'Exporter les rapports' },
] as const;

function toggleAccess(key: keyof typeof form.access, role: string, checked: boolean) {
  const set = new Set(form.access[key] as string[]);
  if (checked) set.add(role); else set.delete(role);
  (form.access[key] as string[]) = Array.from(set);
}

function toggleKpi(kpi: string, checked: boolean) {
  const set = new Set(form.dashboard_kpis);
  if (checked) set.add(kpi);
  else set.delete(kpi);
  form.dashboard_kpis = Array.from(set);
}

function save() {
  form.put('/settings/reporting', { preserveScroll: true });
}
</script>

<template>
  <Head :title="t('Paramètres des rapports')" />

  <div class="space-y-6">
    <Heading :title="t('Rapports')" :description="t('Personnalisez les cibles et dimensions business. Les formules des métriques cœur (répondu, AHT, SLA, abandon, etc.) sont standardisées.')" />

    <form class="space-y-6" @submit.prevent="save">
      <Card>
        <CardHeader>
          <CardTitle>{{ t('Cibles (SLA / abandon)') }}</CardTitle>
          <CardDescription>{{ t('Les cibles sont configurables par équipe. La formule de calcul reste standard.') }}</CardDescription>
        </CardHeader>
        <CardContent class="grid gap-4 md:grid-cols-3">
          <div class="grid gap-1.5">
            <Label for="sla">{{ t('Seuil SLA (secondes)') }}</Label>
            <Input id="sla" v-model.number="form.service_level.target_seconds" type="number" min="1" max="600" />
          </div>
          <div class="grid gap-1.5">
            <Label for="short-abandon">{{ t('Abandon court (secondes)') }}</Label>
            <Input id="short-abandon" v-model.number="form.service_level.short_abandon_seconds" type="number" min="0" max="120" />
          </div>
          <label class="flex items-center gap-2 pt-7 text-sm">
            <input v-model="form.service_level.count_abandoned" type="checkbox" class="size-4 rounded border-input" />
            {{ t('Inclure les abandons dans le SLA') }}
          </label>
        </CardContent>
      </Card>

      <Card>
        <CardHeader>
          <CardTitle>{{ t('KPI visibles') }}</CardTitle>
          <CardDescription>{{ t('Sélectionnez les indicateurs affichés sur les tableaux de bord (les définitions restent standard).') }}</CardDescription>
        </CardHeader>
        <CardContent class="grid gap-3 md:grid-cols-2">
          <label v-for="kpi in kpiOptions" :key="kpi.value" class="flex items-center gap-2 text-sm">
            <input type="checkbox" class="size-4 rounded border-input" :checked="form.dashboard_kpis.includes(kpi.value)" @change="toggleKpi(kpi.value, ($event.target as HTMLInputElement).checked)" />
            {{ t(kpi.label) }}
          </label>
        </CardContent>
      </Card>

      <Card>
        <CardHeader>
          <CardTitle>{{ t('Mapping des résultats (catégories business)') }}</CardTitle>
          <CardDescription>{{ t('Associez chaque résultat d’appel à une catégorie business pour vos rapports. Cela ne modifie pas la mesure brute.') }}</CardDescription>
        </CardHeader>
        <CardContent class="space-y-3">
          <div v-for="(value, key) in form.outcome_mappings" :key="String(key)" class="grid gap-2 md:grid-cols-[220px_1fr] md:items-center">
            <Label class="font-mono text-xs">{{ key }}</Label>
            <Input v-model="form.outcome_mappings[String(key)]" :placeholder="t('Catégorie (ex: successful, follow_up, no_contact)')" />
          </div>
        </CardContent>
      </Card>

      <Card>
        <CardHeader>
          <CardTitle>{{ t('Alertes seuils') }}</CardTitle>
          <CardDescription>{{ t('Déclenche une notification quand un seuil est dépassé (évalué par la commande reports:check-alerts).') }}</CardDescription>
        </CardHeader>
        <CardContent class="grid gap-4 md:grid-cols-3">
          <div class="grid gap-1.5"><Label>{{ t("Taux d'abandon max (%)") }}</Label><Input v-model="form.alerts.abandonment_rate_max" type="number" min="0" max="100" /></div>
          <div class="grid gap-1.5"><Label>{{ t('SLA min (%)') }}</Label><Input v-model="form.alerts.service_level_min" type="number" min="0" max="100" /></div>
          <div class="grid gap-1.5"><Label>{{ t('Appels manqués max (jour)') }}</Label><Input v-model="form.alerts.missed_calls_max" type="number" min="0" /></div>
        </CardContent>
      </Card>

      <Card>
        <CardHeader>
          <CardTitle>{{ t('Permissions rapports (par rôle)') }}</CardTitle>
          <CardDescription>{{ t('Contrôle qui peut voir/exporter les rapports, coûts et enregistrements. Les formules de métriques restent standardisées.') }}</CardDescription>
        </CardHeader>
        <CardContent class="space-y-4">
          <div v-for="row in accessRows" :key="row.key" class="grid gap-2 md:grid-cols-[220px_1fr] md:items-center">
            <div class="text-sm font-medium">{{ t(row.label) }}</div>
            <div class="flex flex-wrap gap-4">
              <label v-for="role in roleOptions" :key="role.value" class="flex items-center gap-2 text-sm">
                <input type="checkbox" class="size-4 rounded border-input" :checked="(form.access[row.key] as string[]).includes(role.value)" @change="toggleAccess(row.key, role.value, ($event.target as HTMLInputElement).checked)" />
                {{ role.label }}
              </label>
            </div>
          </div>
        </CardContent>
      </Card>

      <div class="flex justify-end">
        <Button type="submit" :disabled="form.processing">{{ t('Enregistrer') }}</Button>
      </div>
    </form>
  </div>
</template>
