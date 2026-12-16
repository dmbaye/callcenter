<script setup lang="ts">
import { t } from '@/lib/i18n';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import Heading from '@/components/Heading.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import type { Team } from '@/types';

const props = defineProps<{
  object: { id: number; name: string; slug: string; singular_name: string };
  source: { id: number; display_name: string | null };
  target: { id: number; display_name: string | null };
  fields: { id: number; name: string; slug: string; source: any; target: any }[];
}>();

defineOptions({ layout: (props: { currentTeam?: Team | null }) => ({ breadcrumbs: [{ title: 'CRM', href: props.currentTeam ? `/${props.currentTeam.slug}/crm` : '/' }] }) });
const page = usePage();
const slug = computed(() => page.props.currentTeam?.slug ?? '');

const initial: Record<string, 'source' | 'target'> = {};
for (const f of props.fields) initial[String(f.id)] = 'target';
const form = useForm({ target_id: props.target.id, fields: initial });

function submit() {
  form.post(`/${slug.value}/crm/records/${props.source.id}/merge`);
}
</script>

<template>
  <Head :title="t('Fusionner - :name', { name: object.name })" />
  <div class="flex h-full flex-1 flex-col gap-4 overflow-x-auto p-4">
    <Heading :title="t('Fusionner - :name', { name: object.name })" :description="t('Choisissez la valeur à conserver pour chaque champ. La fiche source sera supprimée.')" />

    <Card>
      <CardHeader>
        <CardTitle>{{ t('Fusion') }}</CardTitle>
        <CardDescription>
          {{ t('Source') }}: #{{ source.id }} {{ source.display_name || '' }} → {{ t('Cible') }}: #{{ target.id }} {{ target.display_name || '' }}
        </CardDescription>
      </CardHeader>
      <CardContent class="space-y-4">
        <div class="overflow-x-auto rounded-md border">
          <table class="w-full text-sm">
            <thead class="bg-muted/50">
              <tr>
                <th class="px-3 py-2 text-left">{{ t('Champ') }}</th>
                <th class="px-3 py-2 text-left">{{ t('Valeur source') }}</th>
                <th class="px-3 py-2 text-left">{{ t('Valeur cible') }}</th>
                <th class="px-3 py-2 text-left">{{ t('Garder') }}</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="field in fields" :key="field.id" class="border-t align-top">
                <td class="px-3 py-2 font-medium">{{ field.name }}</td>
                <td class="px-3 py-2 text-muted-foreground">{{ field.source ?? '—' }}</td>
                <td class="px-3 py-2 text-muted-foreground">{{ field.target ?? '—' }}</td>
                <td class="px-3 py-2">
                  <select v-model="form.fields[String(field.id)]" class="border-input bg-background h-8 rounded-full border px-2 text-sm">
                    <option value="target">{{ t('Cible') }}</option>
                    <option value="source">{{ t('Source') }}</option>
                  </select>
                </td>
              </tr>
            </tbody>
          </table>
        </div>

        <div class="flex gap-2">
          <Button @click="submit" :disabled="form.processing">{{ t('Fusionner') }}</Button>
          <Button variant="outline" as-child><Link :href="`/${slug}/crm/duplicates?object=${object.slug}`">{{ t('Annuler') }}</Link></Button>
        </div>
      </CardContent>
    </Card>
  </div>
</template>
