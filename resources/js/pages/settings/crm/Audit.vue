<script setup lang="ts">
import { t } from '@/lib/i18n';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import { formatDateTime } from '@/lib/format';
import Heading from '@/components/Heading.vue';
import PaginationBar from '@/components/PaginationBar.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import type { Team } from '@/types';

defineProps<{
    logs: {
        data: { id: number; action: string; entity_type: string; entity_id: number | null; meta: any; user: string | null; created_at: string | null }[];
        links: any[]; current_page: number; last_page: number; per_page: number; total: number; from: number | null; to: number | null;
    };
}>();

defineOptions({
});

const page = usePage();
const slug = computed(() => page.props.currentTeam?.slug ?? '');
function go(pageNum: number) {
    router.get(`/${slug.value}/crm/audit`, { page: pageNum }, { preserveState: true, preserveScroll: true, replace: true });
}
function setPerPage(perPage: number) {
    router.get(`/${slug.value}/crm/audit`, { per_page: perPage }, { preserveState: true, preserveScroll: true, replace: true });
}
</script>

<template>
    <Head :title="t('Audit CRM')" />
    <div class="flex h-full flex-1 flex-col gap-4 overflow-x-auto p-4">
        <div class="flex items-start justify-between gap-4">
            <Heading :title="t('Audit CRM')" :description="t('Historique des actions CRM.')" />
            <Button variant="outline" as-child><Link :href="`/${slug}/crm/builder`">{{ t('Retour builder') }}</Link></Button>
        </div>
        <Card>
            <CardHeader><CardTitle>{{ t('Journal') }}</CardTitle></CardHeader>
            <CardContent class="space-y-4">
                <div class="overflow-x-auto rounded-md border">
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>{{ t('Date') }}</TableHead>
                                <TableHead>{{ t('Utilisateur') }}</TableHead>
                                <TableHead>{{ t('Action') }}</TableHead>
                                <TableHead>{{ t('Entité') }}</TableHead>
                                <TableHead>{{ t('Détails') }}</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            <TableRow v-for="log in logs.data" :key="log.id">
                                <TableCell>{{ log.created_at ? formatDateTime(log.created_at) : '—' }}</TableCell>
                                <TableCell>{{ log.user || '—' }}</TableCell>
                                <TableCell>{{ log.action }}</TableCell>
                                <TableCell>{{ log.entity_type }} #{{ log.entity_id ?? '—' }}</TableCell>
                                <TableCell class="text-xs text-muted-foreground">{{ log.meta ? JSON.stringify(log.meta) : '—' }}</TableCell>
                            </TableRow>
                            <TableRow v-if="logs.data.length === 0">
                                <TableCell colspan="5" class="py-8 text-center text-muted-foreground">{{ t('Aucun log.') }}</TableCell>
                            </TableRow>
                        </TableBody>
                    </Table>
                </div>
                <PaginationBar :pagination="logs" :item-label="t('entrées')" @update:page="go" @update:per-page="setPerPage" />
            </CardContent>
        </Card>
    </div>
</template>
