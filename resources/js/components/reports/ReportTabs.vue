<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import { t } from '@/lib/i18n';

const props = defineProps<{ active: 'calls' | 'agents' | 'queues' | 'campaigns' | 'workforce' | 'crm-outcomes' | 'advanced' | 'schedules' }>();

const page = usePage();
const slug = computed(() => (page.props.currentTeam as { slug?: string } | null)?.slug ?? '');

const tabs = computed(() => [
  { key: 'calls', label: t('Appels'), href: `/${slug.value}/reports/calls` },
  { key: 'agents', label: t('Agents'), href: `/${slug.value}/reports/agents` },
  { key: 'queues', label: t('Files'), href: `/${slug.value}/reports/queues` },
  { key: 'campaigns', label: t('Campagnes'), href: `/${slug.value}/reports/campaigns` },
  { key: 'workforce', label: t('Workforce'), href: `/${slug.value}/reports/workforce` },
  { key: 'crm-outcomes', label: t('CRM'), href: `/${slug.value}/reports/crm-outcomes` },
  { key: 'advanced', label: t('Avancé'), href: `/${slug.value}/reports/advanced` },
  { key: 'schedules', label: t('Planifiés'), href: `/${slug.value}/reports/schedules` },
]);
</script>

<template>
  <div class="flex flex-wrap items-center">
    <div class="inline-flex items-center gap-1 rounded-full border bg-muted/40 p-1">
      <Link
        v-for="tab in tabs"
        :key="tab.key"
        :href="tab.href"
        class="inline-flex items-center gap-2 rounded-full px-4 py-1.5 text-sm font-medium transition-colors"
        :class="tab.key === props.active ? 'bg-primary text-primary-foreground shadow-sm' : 'text-muted-foreground hover:text-foreground'"
      >
        {{ tab.label }}
      </Link>
    </div>
  </div>
</template>
