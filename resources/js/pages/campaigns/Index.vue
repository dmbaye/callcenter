<script setup lang="ts">
import { t } from '@/lib/i18n';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { Ban, Headset, Lock, Megaphone, Pause, Play, Plus, PhoneCall, Users, Activity } from '@lucide/vue';
import { computed } from 'vue';
import CampaignStatusBadge from '@/components/campaigns/CampaignStatusBadge.vue';
import Heading from '@/components/Heading.vue';
import PaginationBar from '@/components/PaginationBar.vue';
import StatCard from '@/components/StatCard.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { formatDateTime } from '@/lib/format';
import { index as billing } from '@/routes/billing';
import { create, index, show, transition, workspace } from '@/routes/campaigns';
import { index as dnc } from '@/routes/campaigns/dnc';
import type { CampaignListItem, Paginated, Team } from '@/types';

const props = defineProps<{
    enabled: boolean;
    planName: string;
    canManage: boolean;
    campaigns: Paginated<CampaignListItem>;
    stats: { total: number; running: number; paused: number; contacts: number };
}>();

defineOptions({
    layout: (props: { currentTeam?: Team | null }) => ({
        breadcrumbs: [
            {
                title: t('Campagnes'),
                href: props.currentTeam ? index(props.currentTeam.slug) : '/',
            },
        ],
    }),
});

const page = usePage();
const slug = computed(() => page.props.currentTeam?.slug ?? '');
const startError = computed(
    () => (page.props.errors as Record<string, string> | undefined)?.campaign,
);

function progress(c: CampaignListItem): number {
    return c.contacts > 0
        ? Math.round(((c.contacts - c.open) * 100) / c.contacts)
        : 0;
}

function act(c: CampaignListItem, action: 'start' | 'pause') {
    router.post(
        transition({ current_team: slug.value, campaign: c.id, action }).url,
        {},
        { preserveScroll: true },
    );
}

function goToPage(pageNumber: number) {
    router.get(index(slug.value).url, { page: pageNumber, per_page: props.campaigns.per_page }, { preserveState: true, preserveScroll: true });
}

function setPerPage(perPage: number) {
    router.get(index(slug.value).url, { per_page: perPage }, { preserveState: true, preserveScroll: true });
}
</script>

<template>
    <Head :title="t('Campagnes')" />

    <div class="flex h-full flex-1 flex-col gap-5 overflow-x-auto rounded-xl bg-slate-50/60 p-4 dark:bg-transparent">
        <div class="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
            <div>
                <Heading
                    :title="t('Campagnes sortantes')"
                    :description="t('Gérez vos campagnes, suivez l’avancement et lancez la numérotation.')"
                />
            </div>
            <div class="flex flex-wrap gap-2">
                <Button as-child variant="outline">
                    <Link :href="workspace(slug).url"><Headset class="mr-2 size-4" />{{ t('Poste agent') }}</Link>
                </Button>
                <Button as-child variant="outline">
                    <Link :href="dnc(slug).url"><Ban class="mr-2 size-4" />{{ t('Ne pas appeler') }}</Link>
                </Button>
                <Button v-if="canManage && enabled" as-child>
                    <Link :href="create(slug).url"><Plus class="mr-2 size-4" />{{ t('Nouvelle campagne') }}</Link>
                </Button>
            </div>
        </div>

        <p v-if="startError" class="rounded-md bg-negative/10 p-3 text-sm text-negative-strong" role="alert">
            {{ startError }}
        </p>

        <Card v-if="!enabled" class="max-w-2xl">
            <CardHeader>
                <CardTitle class="flex items-center gap-2"><Lock class="size-4" />{{ t("Non inclus dans l'offre :p0", { p0: planName }) }}</CardTitle>
                <CardDescription>{{ t('Les campagnes sortantes sont incluses dans les offres :plans.', { plans: $page.props.billing?.includedIn?.campaigns }) }}</CardDescription>
            </CardHeader>
            <CardContent v-if="canManage">
                <Button as-child><Link :href="billing().url">{{ t("Changer d'offre") }}</Link></Button>
            </CardContent>
        </Card>

        <div v-if="enabled" class="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
            <StatCard :label="t('Campagnes')" :value="stats.total" :hint="t('Total')" />
            <StatCard :label="t('En cours')" :value="stats.running" :hint="t('Campagnes actives')" tone="good" />
            <StatCard :label="t('En pause')" :value="stats.paused" :hint="t('À reprendre')" tone="warn" />
            <StatCard :label="t('Contacts')" :value="stats.contacts" :hint="t('Dans les campagnes')" tone="info" />
        </div>

        <Card v-if="campaigns.data.length === 0 && enabled" class="overflow-hidden">
            <CardContent class="flex flex-col items-center gap-4 py-14 text-center">
                <div class="flex size-14 items-center justify-center rounded-full bg-muted">
                    <Megaphone class="size-7 text-muted-foreground" />
                </div>
                <div>
                    <p class="font-medium">{{ t('Aucune campagne') }}</p>
                    <p class="mt-1 max-w-md text-sm text-muted-foreground">{{ t('Créez une campagne, importez un fichier CSV de contacts, affectez vos agents et lancez la numérotation.') }}</p>
                </div>
                <Button v-if="canManage" as-child>
                    <Link :href="create(slug).url"><Plus class="mr-2 size-4" />{{ t('Nouvelle campagne') }}</Link>
                </Button>
            </CardContent>
        </Card>

        <Card v-if="campaigns.data.length" class="overflow-hidden border-slate-200/80 shadow-sm">
            <CardHeader class="border-b bg-white/60 dark:bg-transparent">
                <div class="flex items-center justify-between gap-3">
                    <div>
                        <CardTitle>{{ t('Liste des campagnes') }}</CardTitle>
                        <CardDescription>{{ t('Suivez l’avancement et l’état de vos campagnes.') }}</CardDescription>
                    </div>
                    <Badge variant="secondary" class="rounded-full">{{ campaigns.total }}</Badge>
                </div>
            </CardHeader>
            <div class="overflow-x-auto">
                <Table>
                    <TableHeader>
                        <TableRow class="bg-muted/30 hover:bg-muted/30">
                            <TableHead>{{ t('Campagne') }}</TableHead>
                            <TableHead>{{ t('Mode') }}</TableHead>
                            <TableHead>{{ t('Statut') }}</TableHead>
                            <TableHead class="min-w-[220px]">{{ t('Avancement') }}</TableHead>
                            <TableHead class="text-right">{{ t('Appels') }}</TableHead>
                            <TableHead class="text-right">{{ t('Joints') }}</TableHead>
                            <TableHead class="text-right">{{ t('Actions') }}</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableRow v-for="c in campaigns.data" :key="c.id" class="hover:bg-muted/20">
                            <TableCell>
                                <div class="flex items-center gap-2">
                                    <Link :href="show({ current_team: slug, campaign: c.id }).url" class="font-medium hover:underline">{{ c.name }}</Link>
                                    <Badge v-if="c.kind === 'callback'" variant="outline" class="rounded-full">{{ t('Rappels entrants') }}</Badge>
                                </div>
                                <div class="mt-1 text-xs text-muted-foreground">{{ formatDateTime(c.createdAt) }}</div>
                            </TableCell>
                            <TableCell class="text-sm text-muted-foreground">{{ c.modeLabel }}</TableCell>
                            <TableCell>
                                <div class="flex items-center gap-2">
                                    <CampaignStatusBadge :status="c.status" :label="c.statusLabel" />
                                    <span v-if="c.status === 'running' && !c.withinHours" class="text-xs text-muted-foreground">{{ t('hors horaires') }}</span>
                                </div>
                            </TableCell>
                            <TableCell>
                                <div class="space-y-1.5">
                                    <div class="flex items-center justify-between gap-3 text-xs text-muted-foreground">
                                        <span>{{ c.contacts - c.open }} / {{ c.contacts }}</span>
                                        <span class="font-medium text-foreground">{{ progress(c) }}%</span>
                                    </div>
                                    <div class="h-2 overflow-hidden rounded-full bg-muted">
                                        <div class="h-full rounded-full bg-primary transition-all" :style="{ width: `${progress(c)}%` }" />
                                    </div>
                                </div>
                            </TableCell>
                            <TableCell class="text-right tabular-nums">{{ c.attempts }}</TableCell>
                            <TableCell class="text-right tabular-nums">{{ c.connected }}</TableCell>
                            <TableCell class="text-right">
                                <div class="flex justify-end gap-2">
                                    <Button variant="ghost" size="sm" as-child>
                                        <Link :href="show({ current_team: slug, campaign: c.id }).url">{{ t('Ouvrir') }}</Link>
                                    </Button>
                                    <Button v-if="canManage && (c.status === 'running')" variant="outline" size="sm" @click="act(c, 'pause')">
                                        <Pause class="mr-1.5 size-3.5" />{{ t('Pause') }}
                                    </Button>
                                    <Button v-else-if="canManage && (c.status === 'draft' || c.status === 'paused' || c.status === 'completed')" variant="outline" size="sm" @click="act(c, 'start')">
                                        <Play class="mr-1.5 size-3.5" />{{ t('Lancer') }}
                                    </Button>
                                </div>
                            </TableCell>
                        </TableRow>
                    </TableBody>
                </Table>
            </div>
            <div class="border-t p-4">
                <PaginationBar :pagination="campaigns" :item-label="t('campagnes')" @update:page="goToPage" @update:per-page="setPerPage" />
            </div>
        </Card>
    </div>
</template>
