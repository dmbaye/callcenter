<script setup lang="ts">
import { t } from '@/lib/i18n';
import { Head, router, usePage, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import Heading from '@/components/Heading.vue';
import ReportTabs from '@/components/reports/ReportTabs.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';

type SavedReport = { id: number; name: string; report_type: string };
type Schedule = { id: number; saved_report_id: number; report_name: string | null; report_type: string | null; recipients: string[]; frequency: string; format: string; active: boolean; last_sent_at: string | null };

const props = defineProps<{ schedules: Schedule[]; savedReports: SavedReport[] }>();
const page = usePage();
const slug = computed(() => (page.props.currentTeam as { slug?: string } | null)?.slug ?? '');

const form = useForm({
  saved_report_id: '',
  recipients: '',
  frequency: 'daily',
  format: 'csv',
  active: true,
});

function create() {
  form.post(`/${slug.value}/reports/schedules`, { preserveScroll: true, onSuccess: () => form.reset('recipients') });
}
function toggle(schedule: Schedule) {
  router.put(`/${slug.value}/reports/schedules/${schedule.id}`, {
    recipients: (schedule.recipients || []).join(', '),
    frequency: schedule.frequency,
    active: !schedule.active,
  }, { preserveScroll: true });
}
function remove(id: number) {
  router.delete(`/${slug.value}/reports/schedules/${id}`, { preserveScroll: true });
}
</script>

<template>
  <Head :title="t('Rapports planifiés')" />
  <div class="space-y-6 p-4 md:p-6">
    <Heading :title="t('Rapports planifiés')" :description="t('Envoi automatique des rapports sauvegardés par email.')" />
    <ReportTabs active="schedules" />

    <Card>
      <CardHeader>
        <CardTitle>{{ t('Nouveau planning') }}</CardTitle>
        <CardDescription>{{ t('Sélectionnez un rapport sauvegardé, les destinataires et la fréquence.') }}</CardDescription>
      </CardHeader>
      <CardContent class="grid gap-4 md:grid-cols-4">
        <div class="grid gap-1.5 md:col-span-2">
          <Label>{{ t('Rapport sauvegardé') }}</Label>
          <Select v-model="form.saved_report_id">
            <SelectTrigger><SelectValue :placeholder="t('Choisir...')" /></SelectTrigger>
            <SelectContent>
              <SelectItem v-for="r in savedReports" :key="r.id" :value="String(r.id)">{{ r.name }} ({{ r.report_type }})</SelectItem>
            </SelectContent>
          </Select>
        </div>
        <div class="grid gap-1.5">
          <Label>{{ t('Fréquence') }}</Label>
          <Select v-model="form.frequency">
            <SelectTrigger><SelectValue /></SelectTrigger>
            <SelectContent>
              <SelectItem value="daily">{{ t('Quotidien') }}</SelectItem>
              <SelectItem value="weekly">{{ t('Hebdomadaire') }}</SelectItem>
              <SelectItem value="monthly">{{ t('Mensuel') }}</SelectItem>
            </SelectContent>
          </Select>
        </div>
        <div class="grid gap-1.5">
          <Label>{{ t('Format') }}</Label>
          <Input model-value="CSV" disabled />
        </div>
        <div class="grid gap-1.5 md:col-span-3">
          <Label>{{ t('Destinataires (emails, séparés par virgule)') }}</Label>
          <Input v-model="form.recipients" placeholder="ops@example.com, manager@example.com" />
        </div>
        <div class="flex items-end">
          <Button :disabled="form.processing" @click="create">{{ t('Créer') }}</Button>
        </div>
      </CardContent>
    </Card>

    <Card>
      <CardHeader>
        <CardTitle>{{ t('Plannings existants') }}</CardTitle>
      </CardHeader>
      <CardContent class="p-0">
        <Table>
          <TableHeader>
            <TableRow>
              <TableHead>{{ t('Rapport') }}</TableHead>
              <TableHead>{{ t('Fréquence') }}</TableHead>
              <TableHead>{{ t('Destinataires') }}</TableHead>
              <TableHead>{{ t('Dernier envoi') }}</TableHead>
              <TableHead>{{ t('Statut') }}</TableHead>
              <TableHead class="text-right">{{ t('Actions') }}</TableHead>
            </TableRow>
          </TableHeader>
          <TableBody>
            <TableRow v-if="!schedules.length">
              <TableCell colspan="6" class="py-8 text-center text-muted-foreground">{{ t('Aucun planning.') }}</TableCell>
            </TableRow>
            <TableRow v-for="s in schedules" :key="s.id">
              <TableCell>{{ s.report_name || ('#' + s.saved_report_id) }}</TableCell>
              <TableCell>{{ s.frequency }}</TableCell>
              <TableCell class="max-w-[320px] truncate">{{ (s.recipients || []).join(', ') }}</TableCell>
              <TableCell>{{ s.last_sent_at || '—' }}</TableCell>
              <TableCell>{{ s.active ? t('Actif') : t('Inactif') }}</TableCell>
              <TableCell class="text-right space-x-2">
                <Button variant="outline" size="sm" @click="toggle(s)">{{ s.active ? t('Désactiver') : t('Activer') }}</Button>
                <Button variant="destructive" size="sm" @click="remove(s.id)">{{ t('Supprimer') }}</Button>
              </TableCell>
            </TableRow>
          </TableBody>
        </Table>
      </CardContent>
    </Card>
  </div>
</template>
