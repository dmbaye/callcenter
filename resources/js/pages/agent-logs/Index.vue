<script setup lang="ts">
import { t } from '@/lib/i18n';
import { Head, router } from '@inertiajs/vue3';
import { computed, reactive, ref, watch } from 'vue';

import Heading from '@/components/Heading.vue';
import StatCard from '@/components/StatCard.vue';
import StatusLight from '@/components/StatusLight.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import PaginationBar from '@/components/PaginationBar.vue';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { SlidersHorizontal } from '@lucide/vue';
import { formatDateTime, formatDuration } from '@/lib/format';
import type { Paginated } from '@/types';

type StateValue = 'ready' | 'not_ready' | 'wrap_up' | 'dnd' | 'logged_out';

type LogRow = {
    id: number;
    user_id: number;
    user_name: string | null;
    state: StateValue;
    state_label: string;
    reason: string | null;
    started_at: string;
    ended_at: string | null;
    duration: number;
    ongoing: boolean;
};

type AgentTotals = {
    user_id: number;
    name: string;
    seconds: Record<StateValue, number>;
    pauses: number;
    longest_pause: number;
};

type ReasonTotals = { reason: string; count: number; seconds: number };
type RingNoAnswer = { id:number; occurred_at:string|null; call_id:string|null; caller:string|null; queue_name:string|null; agent:string|null; agent_name:string|null; ring_seconds:number|null };

const props = defineProps<{
    logs: Paginated<LogRow>;
    summary: { pause_seconds: number; pauses: number; longest_pause: number; agents: number };
    perAgent: AgentTotals[];
    reasons: ReasonTotals[];
    ringNoAnswers: Paginated<RingNoAnswer>;
    filters: { from: string; to: string; agent: number | null; state: StateValue | null; per_page?: number | string | null };
    agents: { id: number; name: string }[];
    states: { value: StateValue; label: string }[];
    maxRangeDays: number;
}>();

const stateVariant: Record<StateValue, 'positive' | 'notice' | 'informative' | 'negative' | 'neutral'> = {
    ready: 'positive',
    not_ready: 'notice',
    wrap_up: 'informative',
    dnd: 'negative',
    logged_out: 'neutral',
};

const stateColumns: { value: StateValue; label: string }[] = [
    { value: 'ready', label: t('Prêt') },
    { value: 'not_ready', label: t('Non prêt') },
    { value: 'wrap_up', label: t('Post-appel') },
    { value: 'dnd', label: t('Ne pas déranger') },
    { value: 'logged_out', label: t('Déconnecté') },
];

const today = new Date().toISOString().slice(0, 10);
const filtersOpen = ref(false);
const activeTab = ref<'no-answer' | 'logs'>('no-answer');
const noAnswerPerPage = ref(String(props.ringNoAnswers.per_page ?? 10));
const form = reactive({
    from: props.filters.from,
    to: props.filters.to,
    agent: props.filters.agent ? String(props.filters.agent) : 'all',
    state: props.filters.state ?? 'all',
    per_page: String(props.filters.per_page ?? props.logs.per_page ?? 10),
});

function buildQuery(page?: number, noAnswerPage?: number) {
    return {
        ...(form.from && { from: form.from }),
        ...(form.to && { to: form.to }),
        ...(form.agent !== 'all' && { agent: form.agent }),
        ...(form.state !== 'all' && { state: form.state }),
        ...(form.per_page !== '10' && { per_page: form.per_page }),
        ...(page && page > 1 && { page }),
        ...(noAnswerPerPage.value !== '10' && { no_answer_per_page: noAnswerPerPage.value }),
        ...(noAnswerPage && noAnswerPage > 1 && { no_answer_page: noAnswerPage }),
    };
}

function setPerPage(perPage: number): void {
    form.per_page = String(perPage);
    applyFilters(1, props.ringNoAnswers.current_page);
}

function applyFilters(page?: number, noAnswerPage?: number): void {
    router.get(props.logs.path, buildQuery(page, noAnswerPage), { preserveState: true, preserveScroll: true, replace: true });
}

watch(() => [form.from, form.to, form.agent, form.state], () => applyFilters(1, 1));

function setRange(days: number): void {
    const end = new Date();
    const start = new Date();
    start.setDate(end.getDate() - (days - 1));
    form.from = start.toISOString().slice(0, 10);
    form.to = end.toISOString().slice(0, 10);
}

function focusAgent(userId: number): void {
    form.agent = String(userId);
}

const hasFilters = computed(() => form.from !== today || form.to !== today || form.agent !== 'all' || form.state !== 'all' || form.per_page !== '10');
const activeRange = computed(() => {
    const from = new Date(`${form.from}T00:00:00`);
    const to = new Date(`${form.to}T00:00:00`);
    const diff = Math.round((to.getTime() - from.getTime()) / 86400000) + 1;
    return [1, 7, 30].includes(diff) ? diff : null;
});

function resetFilters(): void {
    form.from = today;
    form.to = today;
    form.agent = 'all';
    form.state = 'all';
    form.per_page = '10';
}

const averagePause = computed(() => (props.summary.pauses > 0 ? props.summary.pause_seconds / props.summary.pauses : null));
const maxReasonSeconds = computed(() => Math.max(1, ...props.reasons.map((reason) => reason.seconds)));

function formatMoment(value: string | null): string {
    return formatDateTime(value);
}
</script>

<template>
    <Head :title="t('Journal des états agents')" />

    <div class="flex h-full flex-1 flex-col gap-5 overflow-x-auto rounded-xl bg-slate-50/60 p-4 dark:bg-transparent">
        <div class="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
            <div>
                <p class="text-sm font-medium text-muted-foreground">{{ t('Supervision') }}</p>
                <Heading class="mb-0" :title="t('Journal des états agents')" :description="t('Suivez les présences, pauses et motifs de non-disponibilité des agents.')" />
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <div class="flex items-center gap-1 rounded-full border bg-muted/40 p-1">
                    <Button v-for="d in [1, 7, 30]" :key="d" size="sm" :variant="activeRange === d ? 'default' : 'ghost'" class="rounded-full px-4" @click="setRange(d)">
                        {{ d === 1 ? t("Aujourd'hui") : t(':n jours', { n: d }) }}
                    </Button>
                </div>
                <Button variant="outline" class="rounded-full" @click="filtersOpen = true">
                    <SlidersHorizontal class="mr-2 size-4" />
                    {{ t('Filtres') }}
                    <Badge v-if="hasFilters" variant="secondary" class="ml-2 rounded-full px-1.5 py-0">
                        <span class="size-1.5 rounded-full bg-current" />
                    </Badge>
                </Button>
            </div>
        </div>

        <Dialog :open="filtersOpen" @update:open="(v: boolean) => { filtersOpen = v; }">
            <DialogContent class="sm:max-w-xl">
                <DialogHeader>
                    <DialogTitle>{{ t('Filtres') }}</DialogTitle>
                    <DialogDescription>{{ t('Affinez la période et les états affichés.') }}</DialogDescription>
                </DialogHeader>
                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="grid gap-2">
                        <Label>{{ t('Du') }}</Label>
                        <Input v-model="form.from" type="date" :max="form.to" />
                    </div>
                    <div class="grid gap-2">
                        <Label>{{ t('Au') }}</Label>
                        <Input v-model="form.to" type="date" :min="form.from" :max="today" />
                    </div>
                    <div class="grid gap-2">
                        <Label>{{ t('Agent') }}</Label>
                        <Select v-model="form.agent">
                            <SelectTrigger class="w-full"><SelectValue :placeholder="t('Tous les agents')" /></SelectTrigger>
                            <SelectContent>
                                <SelectItem value="all">{{ t('Tous les agents') }}</SelectItem>
                                <SelectItem v-for="agent in agents" :key="agent.id" :value="String(agent.id)">{{ agent.name }}</SelectItem>
                            </SelectContent>
                        </Select>
                    </div>
                    <div class="grid gap-2">
                        <Label>{{ t('État') }}</Label>
                        <Select v-model="form.state">
                            <SelectTrigger class="w-full"><SelectValue :placeholder="t('Tous les états')" /></SelectTrigger>
                            <SelectContent>
                                <SelectItem value="all">{{ t('Tous les états') }}</SelectItem>
                                <SelectItem v-for="state in states" :key="state.value" :value="state.value">{{ state.label }}</SelectItem>
                            </SelectContent>
                        </Select>
                    </div>
                </div>
                <DialogFooter class="gap-2 sm:justify-between">
                    <Button type="button" variant="ghost" :disabled="!hasFilters" @click="resetFilters(); filtersOpen = false">{{ t('Réinitialiser') }}</Button>
                    <Button type="button" @click="filtersOpen = false">{{ t('Fermer') }}</Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
            <StatCard :label="t('Temps en pause')" :value="formatDuration(summary.pause_seconds || null)" :hint="t('Sur la période sélectionnée')" />
            <StatCard :label="t('Nombre de pauses')" :value="summary.pauses" :hint="t(':count agent(s)', { count: summary.agents })" tone="info" />
            <StatCard :label="t('Pause moyenne')" :value="formatDuration(averagePause)" />
            <StatCard :label="t('Plus longue pause')" :value="formatDuration(summary.longest_pause || null)" :tone="summary.longest_pause > 0 ? 'warn' : 'default'" />
        </div>

        <div class="grid gap-4 xl:grid-cols-[2fr_1fr]">
            <Card class="overflow-hidden border-slate-200/80 shadow-sm">
                <CardHeader class="border-b bg-white/60 dark:bg-transparent">
                    <CardTitle>{{ t('Temps par état') }}</CardTitle>
                    <CardDescription>{{ t('Limité à la période choisie. Cliquez sur un agent pour filtrer.') }}</CardDescription>
                </CardHeader>
                <CardContent class="p-0">
                    <div class="overflow-x-auto">
                        <Table>
                            <TableHeader>
                                <TableRow class="bg-muted/30 hover:bg-muted/30">
                                    <TableHead>{{ t('Agent') }}</TableHead>
                                    <TableHead v-for="column in stateColumns" :key="column.value" class="text-right">{{ column.label }}</TableHead>
                                    <TableHead class="text-right">{{ t('Pauses') }}</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                <TableRow v-for="agent in perAgent" :key="agent.user_id" class="cursor-pointer hover:bg-muted/20" :class="form.agent === String(agent.user_id) ? 'bg-primary/5' : ''" @click="focusAgent(agent.user_id)">
                                    <TableCell class="font-medium">{{ agent.name }}</TableCell>
                                    <TableCell v-for="column in stateColumns" :key="column.value" class="text-right tabular-nums text-muted-foreground">
                                        {{ formatDuration(agent.seconds[column.value] || null) }}
                                    </TableCell>
                                    <TableCell class="text-right tabular-nums">{{ agent.pauses }}</TableCell>
                                </TableRow>
                                <TableRow v-if="perAgent.length === 0">
                                    <TableCell :colspan="stateColumns.length + 2" class="py-10 text-center text-sm text-muted-foreground">{{ t('Aucune activité sur cette période.') }}</TableCell>
                                </TableRow>
                            </TableBody>
                        </Table>
                    </div>
                </CardContent>
            </Card>

            <Card class="overflow-hidden border-slate-200/80 shadow-sm">
                <CardHeader class="border-b bg-white/60 dark:bg-transparent">
                    <CardTitle>{{ t('Motifs de pause') }}</CardTitle>
                    <CardDescription>{{ t('Temps passé en « Non prêt » par motif.') }}</CardDescription>
                </CardHeader>
                <CardContent class="p-4">
                    <p v-if="reasons.length === 0" class="py-8 text-center text-sm text-muted-foreground">{{ t('Aucune pause sur cette période.') }}</p>
                    <ul v-else class="flex flex-col gap-4">
                        <li v-for="reason in reasons" :key="reason.reason" class="grid gap-1.5">
                            <div class="flex items-baseline justify-between gap-2 text-sm">
                                <span class="truncate font-medium">{{ reason.reason }}</span>
                                <span class="shrink-0 text-muted-foreground tabular-nums">{{ formatDuration(reason.seconds) }}</span>
                            </div>
                            <div class="h-2 overflow-hidden rounded-full bg-muted">
                                <div class="h-full rounded-full bg-amber-500" :style="{ width: `${(reason.seconds / maxReasonSeconds) * 100}%` }" />
                            </div>
                            <div class="text-xs text-muted-foreground">{{ t(':count pause(s)', { count: reason.count }) }}</div>
                        </li>
                    </ul>
                </CardContent>
            </Card>
        </div>

        <Tabs v-model="activeTab" class="gap-4">
            <Card class="overflow-hidden border-slate-200/80 shadow-sm">
                <CardHeader class="border-b bg-white/60 dark:bg-transparent">
                    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            <CardTitle>{{ t('Journal des agents') }}</CardTitle>
                            <CardDescription>{{ t('Suivez les appels sonnés sans réponse et les changements d’état des agents.') }}</CardDescription>
                        </div>
                        <TabsList class="w-full justify-start overflow-x-auto sm:w-fit">
                            <TabsTrigger value="no-answer">
                                {{ t('Appels non répondus') }}
                                <Badge variant="secondary" class="ml-2 rounded-full">{{ ringNoAnswers.total }}</Badge>
                            </TabsTrigger>
                            <TabsTrigger value="logs">
                                {{ t('Journal des états') }}
                                <Badge variant="secondary" class="ml-2 rounded-full">{{ logs.total }}</Badge>
                            </TabsTrigger>
                        </TabsList>
                    </div>
                </CardHeader>
                <CardContent class="p-0">
                    <TabsContent value="no-answer" class="m-0">
                        <div class="overflow-x-auto">
                            <Table>
                                <TableHeader>
                                    <TableRow class="bg-muted/30 hover:bg-muted/30">
                                        <TableHead>{{ t('Date') }}</TableHead>
                                        <TableHead>{{ t('Agent') }}</TableHead>
                                        <TableHead>{{ t('Numéro') }}</TableHead>
                                        <TableHead>{{ t('File') }}</TableHead>
                                        <TableHead>{{ t('Call ID') }}</TableHead>
                                        <TableHead class="text-right">{{ t('Sonnerie') }}</TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    <TableRow v-for="row in ringNoAnswers.data" :key="row.id" class="hover:bg-muted/20">
                                        <TableCell class="text-muted-foreground whitespace-nowrap">{{ formatMoment(row.occurred_at) }}</TableCell>
                                        <TableCell class="font-medium">{{ row.agent_name ?? row.agent ?? '—' }}</TableCell>
                                        <TableCell class="font-mono text-xs">{{ row.caller || '—' }}</TableCell>
                                        <TableCell class="text-muted-foreground">{{ row.queue_name ?? '—' }}</TableCell>
                                        <TableCell class="font-mono text-xs text-muted-foreground">{{ row.call_id ?? '—' }}</TableCell>
                                        <TableCell class="text-right tabular-nums">{{ row.ring_seconds !== null ? formatDuration(row.ring_seconds) : '—' }}</TableCell>
                                    </TableRow>
                                    <TableRow v-if="ringNoAnswers.data.length === 0">
                                        <TableCell colspan="6" class="py-10 text-center text-sm text-muted-foreground">{{ t('Aucun appel sonné sans réponse sur cette période.') }}</TableCell>
                                    </TableRow>
                                </TableBody>
                            </Table>
                        </div>
                        <div class="border-t p-4">
                            <PaginationBar :pagination="ringNoAnswers" :item-label="t('appels')" @update:page="(page) => applyFilters(undefined, page)" @update:per-page="(n) => { noAnswerPerPage = String(n); applyFilters(undefined, 1); }" />
                        </div>
                    </TabsContent>

                    <TabsContent value="logs" class="m-0">
                        <div class="overflow-x-auto">
                            <Table>
                                <TableHeader>
                                    <TableRow class="bg-muted/30 hover:bg-muted/30">
                                        <TableHead>{{ t('Agent') }}</TableHead>
                                        <TableHead>{{ t('État') }}</TableHead>
                                        <TableHead>{{ t('Motif') }}</TableHead>
                                        <TableHead>{{ t('Début') }}</TableHead>
                                        <TableHead>{{ t('Fin') }}</TableHead>
                                        <TableHead class="text-right">{{ t('Durée') }}</TableHead>
                                    </TableRow>
                                </TableHeader>
                                <TableBody>
                                    <TableRow v-for="log in logs.data" :key="log.id" class="hover:bg-muted/20">
                                        <TableCell class="font-medium">{{ log.user_name ?? `#${log.user_id}` }}</TableCell>
                                        <TableCell>
                                            <span class="inline-flex items-center gap-2">
                                                <StatusLight :variant="stateVariant[log.state]" />
                                                <span>{{ log.state_label }}</span>
                                                <Badge v-if="log.ongoing" variant="outline" class="rounded-full text-[10px]">{{ t('en cours') }}</Badge>
                                            </span>
                                        </TableCell>
                                        <TableCell class="text-muted-foreground">{{ log.reason ?? '—' }}</TableCell>
                                        <TableCell class="text-muted-foreground whitespace-nowrap">{{ formatMoment(log.started_at) }}</TableCell>
                                        <TableCell class="text-muted-foreground whitespace-nowrap">{{ log.ended_at ? formatMoment(log.ended_at) : '—' }}</TableCell>
                                        <TableCell class="text-right tabular-nums font-medium">{{ formatDuration(log.duration) }}</TableCell>
                                    </TableRow>
                                    <TableRow v-if="logs.data.length === 0">
                                        <TableCell colspan="6" class="py-10 text-center text-sm text-muted-foreground">{{ t('Aucun changement d’état sur cette période.') }}</TableCell>
                                    </TableRow>
                                </TableBody>
                            </Table>
                        </div>
                        <div class="border-t p-4">
                            <PaginationBar :pagination="logs" :item-label="t('entrées')" @update:page="applyFilters" @update:per-page="setPerPage" />
                        </div>
                    </TabsContent>
                </CardContent>
            </Card>
        </Tabs>
    </div>
</template>
