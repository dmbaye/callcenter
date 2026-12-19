<script setup lang="ts">
import { t } from '@/lib/i18n';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { ArrowRight } from '@lucide/vue';
import { computed } from 'vue';
import Heading from '@/components/Heading.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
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
        <CardDescription class="flex flex-wrap items-center gap-1.5">
          <span>{{ t('Source') }}: #{{ source.id }} {{ source.display_name || '' }}</span>
          <ArrowRight class="size-3.5 shrink-0" />
          <span>{{ t('Cible') }}: #{{ target.id }} {{ target.display_name || '' }}</span>
        </CardDescription>
      </CardHeader>
      <CardContent class="space-y-4">
        <div class="rounded-md border">
          <Table>
            <TableHeader class="bg-muted/50">
              <TableRow>
                <TableHead>{{ t('Champ') }}</TableHead>
                <TableHead>{{ t('Valeur source') }}</TableHead>
                <TableHead>{{ t('Valeur cible') }}</TableHead>
                <TableHead>{{ t('Garder') }}</TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              <TableRow v-for="field in fields" :key="field.id" class="align-top">
                <TableCell class="font-medium whitespace-normal">{{ field.name }}</TableCell>
                <TableCell class="text-muted-foreground whitespace-normal">{{ field.source ?? '—' }}</TableCell>
                <TableCell class="text-muted-foreground whitespace-normal">{{ field.target ?? '—' }}</TableCell>
                <TableCell>
                  <select v-model="form.fields[String(field.id)]" class="border-input bg-background h-8 rounded-full border px-2 text-sm">
                    <option value="target">{{ t('Cible') }}</option>
                    <option value="source">{{ t('Source') }}</option>
                  </select>
                </TableCell>
              </TableRow>
            </TableBody>
          </Table>
        </div>

        <div class="flex gap-2">
          <Button @click="submit" :disabled="form.processing">{{ t('Fusionner') }}</Button>
          <Button variant="outline" as-child><Link :href="`/${slug}/crm/duplicates?object=${object.slug}`">{{ t('Annuler') }}</Link></Button>
        </div>
      </CardContent>
    </Card>
  </div>
</template>
