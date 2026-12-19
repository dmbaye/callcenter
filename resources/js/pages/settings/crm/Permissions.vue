<script setup lang="ts">
import { t } from '@/lib/i18n';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import Heading from '@/components/Heading.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import type { Team } from '@/types';

const props = defineProps<{ permissions: Record<string, any>; roles: string[] }>();
defineOptions({ });
const page = usePage();
const slug = computed(() => page.props.currentTeam?.slug ?? '');
const actions = ['view', 'records', 'configure', 'export'];
const form = useForm({ permissions: { ...props.permissions } });
function value(role: string, action: string) { return !!(form.permissions?.[role]?.[action]); }
function toggle(role: string, action: string) {
  const next = { ...(form.permissions || {}) };
  next[role] = { ...(next[role] || {}) };
  next[role][action] = !next[role][action];
  form.permissions = next;
}
function submit() { form.post(`/${slug.value}/crm/permissions`); }
</script>
<template>
  <Head :title="t('Permissions CRM')" />
  <div class="flex h-full flex-1 flex-col gap-4 overflow-x-auto p-4">
    <div class="flex items-start justify-between gap-4">
      <Heading :title="t('Permissions CRM')" :description="t('Matrice d’accès CRM par rôle (config stockée par équipe).')" />
      <Button variant="outline" as-child><Link :href="`/${slug}/crm/builder`">{{ t('Retour builder') }}</Link></Button>
    </div>
    <Card>
      <CardHeader><CardTitle>{{ t('Matrice') }}</CardTitle><CardDescription>{{ t('Rôles et actions CRM.') }}</CardDescription></CardHeader>
      <CardContent class="space-y-4">
        <div class="rounded-md border">
          <Table>
            <TableHeader class="bg-muted/50">
              <TableRow>
                <TableHead>{{ t('Rôle') }}</TableHead>
                <TableHead v-for="a in actions" :key="a">{{ a }}</TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              <TableRow v-for="role in roles" :key="role">
                <TableCell class="font-medium">{{ role }}</TableCell>
                <TableCell v-for="a in actions" :key="a"><input type="checkbox" :checked="value(role,a)" @change="toggle(role,a)" /></TableCell>
              </TableRow>
            </TableBody>
          </Table>
        </div>
        <Button @click="submit" :disabled="form.processing">{{ t('Enregistrer') }}</Button>
      </CardContent>
    </Card>
  </div>
</template>
