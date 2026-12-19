<script setup lang="ts">
import { t } from '@/lib/i18n';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { formatDateTime } from '@/lib/format';
import Heading from '@/components/Heading.vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle, CardDescription } from '@/components/ui/card';
import type { Team } from '@/types';

const props = defineProps<{
    object: { id: number; name: string; slug: string; singular_name: string };
    groups: { phone: string; count: number; records: { id: number; display_name: string | null; primary_phone: string | null; primary_email: string | null; created_at: string | null }[] }[];
}>();

defineOptions({
    layout: (props: { currentTeam?: Team | null }) => ({
        breadcrumbs: [{ title: 'CRM', href: props.currentTeam ? `/${props.currentTeam.slug}/crm` : '/' }],
    }),
});

const page = usePage();
const slug = computed(() => page.props.currentTeam?.slug ?? '');
const targets = ref<Record<string, number>>({});
const pendingMerge = ref<{ sourceId: number; targetId: number } | null>(null);
function mergeInto(sourceId: number, targetId: number) {
  if (!targetId) return;
  pendingMerge.value = { sourceId, targetId };
}
function confirmMerge() {
  if (!pendingMerge.value) return;
  const { sourceId, targetId } = pendingMerge.value;
  useForm({ target_id: targetId }).post(`/${slug.value}/crm/records/${sourceId}/merge`, {
      preserveScroll: true,
      onFinish: () => { pendingMerge.value = null; },
  });
}
</script>

<template>
    <Head :title="t('Doublons - :name', { name: object.name })" />
    <div class="flex h-full flex-1 flex-col gap-4 overflow-x-auto p-4">
        <div class="flex items-start justify-between gap-4">
            <Heading :title="t('Doublons - :name', { name: object.name })" :description="t(':name avec le même numéro de téléphone.', { name: object.name })" />
            <Button variant="outline" as-child><Link :href="`/${slug}/crm?object=${object.slug}`">{{ t('Retour CRM') }}</Link></Button>
        </div>

        <Card v-for="group in groups" :key="group.phone">
            <CardHeader>
                <CardTitle class="text-base">{{ group.phone }}</CardTitle>
                <CardDescription>{{ group.count }} {{ object.name.toLowerCase() }} · {{ t('choisissez la fiche cible puis fusionnez les autres') }}</CardDescription>
            </CardHeader>
            <CardContent class="space-y-2">
                <div class="flex items-center gap-2 text-sm">
                  <span class="text-muted-foreground">{{ t('Cible:') }}</span>
                  <select v-model="targets[group.phone]" class="border-input bg-background h-8 rounded-full border px-2 text-sm">
                    <option v-for="record in group.records" :key="record.id" :value="record.id">#{{ record.id }} — {{ record.display_name || record.primary_phone }}</option>
                  </select>
                </div>
                <div v-for="record in group.records" :key="record.id" class="flex items-center justify-between rounded-md border p-3">
                    <div>
                        <div class="font-medium">{{ record.display_name || ('#' + record.id) }}</div>
                        <div class="text-xs text-muted-foreground">{{ record.primary_email || '—' }} · {{ record.created_at ? formatDateTime(record.created_at) : '' }}</div>
                    </div>
                    <div class="flex gap-2">
                      <Button variant="outline" size="sm" as-child><Link :href="`/${slug}/crm/records/${record.id}`">{{ t('Ouvrir') }}</Link></Button>
                      <Button v-if="(targets[group.phone] ?? group.records[0].id) !== record.id" variant="secondary" size="sm" @click="mergeInto(record.id, targets[group.phone] ?? group.records[0].id)">{{ t('Fusionner vers cible') }}</Button>
                      <Button v-if="(targets[group.phone] ?? group.records[0].id) !== record.id" variant="outline" size="sm" as-child><Link :href="`/${slug}/crm/records/${record.id}/merge?target_id=${targets[group.phone] ?? group.records[0].id}`">{{ t('Assistant') }}</Link></Button>
                      <span v-else class="text-xs text-muted-foreground self-center">{{ t('Cible') }}</span>
                    </div>
                </div>
            </CardContent>
        </Card>

        <Card v-if="groups.length === 0">
            <CardContent class="py-10 text-center text-sm text-muted-foreground">{{ t('Aucun doublon détecté.') }}</CardContent>
        </Card>

        <ConfirmDialog
            :open="pendingMerge !== null"
            :title="t('Fusionner la fiche')"
            :description="t('Fusionner ce/cette :name ?', { name: props.object.singular_name.toLowerCase() })"
            :confirm-label="t('Fusionner')"
            @update:open="(v) => { if (!v) pendingMerge = null; }"
            @confirm="confirmMerge"
        />
    </div>
</template>
