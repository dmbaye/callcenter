<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import { X } from '@lucide/vue';
import { computed, ref } from 'vue';
import { t } from '@/lib/i18n';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

const props = defineProps<{
  reportType: string;
  filters: Record<string, any>;
  savedReports?: Array<{ id: number; name: string; filters: Record<string, string> | null; is_shared: boolean }>;
  canSave?: boolean;
}>();

const emit = defineEmits<{ (e: 'load', filters: Record<string, string>): void }>();
const page = usePage();
const slug = computed(() => (page.props.currentTeam as { slug?: string } | null)?.slug ?? '');
const name = ref('');

function save() {
  if (!name.value.trim()) return;
  router.post(`/${slug.value}/reports/saved`, {
    name: name.value,
    report_type: props.reportType,
    filters: props.filters,
    is_shared: false,
  }, { preserveScroll: true, onSuccess: () => { name.value = ''; } });
}

function load(report: { filters: Record<string, string> | null }) {
  if (report.filters) emit('load', report.filters);
}

function remove(id: number) {
  router.delete(`/${slug.value}/reports/saved/${id}`, { preserveScroll: true });
}
</script>

<template>
  <Card v-if="canSave !== false">
    <CardContent class="flex flex-col gap-3 p-4 md:flex-row md:items-end">
      <div class="grid flex-1 gap-1.5">
        <Label>{{ t('Rapports sauvegardés') }}</Label>
        <div class="flex flex-wrap gap-2">
          <div v-for="r in (savedReports ?? [])" :key="r.id" class="inline-flex items-center gap-1 rounded-full border bg-muted/30 pl-3 pr-1 py-1">
            <button type="button" class="text-sm hover:underline" @click="load(r)">{{ r.name }}</button>
            <button type="button" class="inline-flex items-center rounded-full p-1 text-muted-foreground hover:text-foreground" @click="remove(r.id)" :aria-label="t('Supprimer')">
              <X class="size-3.5" />
            </button>
          </div>
          <span v-if="!(savedReports ?? []).length" class="text-sm text-muted-foreground">{{ t('Aucun rapport sauvegardé.') }}</span>
        </div>
      </div>
      <div class="flex gap-2">
        <Input v-model="name" :placeholder="t('Nom du rapport...')" class="w-56" />
        <Button variant="outline" @click="save">{{ t('Sauvegarder') }}</Button>
      </div>
    </CardContent>
  </Card>
</template>
