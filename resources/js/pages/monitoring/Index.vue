<script setup lang="ts">
import { t } from '@/lib/i18n';
import { Head, usePage } from '@inertiajs/vue3';
import { Activity, Clock, Headphones, Mic, Phone, PhoneIncoming, RefreshCw, Search, Signal, UserRound } from '@lucide/vue';
import axios from 'axios';
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import Heading from '@/components/Heading.vue';
import StatCard from '@/components/StatCard.vue';
import StatusLight from '@/components/StatusLight.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { useLiveMonitoring } from '@/composables/useLiveMonitoring';
import { listen, whisper } from '@/routes/monitoring';
import { formatDateWith, formatDuration } from '@/lib/format';
import type { MonitoringSummary, QueueSummary, ServiceLevelSummary, SupervisorAgent, WaitingCall } from '@/types';

const props = defineProps<{
    agents: SupervisorAgent[];
    waiting: WaitingCall[];
    queues: QueueSummary[];
    summary: MonitoringSummary;
    serviceLevel?: ServiceLevelSummary | null;
    live: boolean;
    amiAvailable: boolean;
}>();

function serviceLevelTone(percent: number | null): 'default' | 'good' | 'warn' | 'bad' {
    const target = snapshot.value.serviceLevel?.target ?? 80;
    if (percent === null) return 'default';
    if (percent >= target) return 'good';
    return percent >= target - 10 ? 'warn' : 'bad';
}

const page = usePage();
const teamSlug = computed(() => page.props.currentTeam?.slug ?? '');

const { snapshot, loading, error: liveError, load, connected } = useLiveMonitoring(props);

const lastSyncedAt = ref<Date | null>(new Date());
const nowTick = ref(Date.now());
let tickTimer: number | undefined;
onMounted(() => { tickTimer = window.setInterval(() => { nowTick.value = Date.now(); }, 1000); });
onUnmounted(() => { if (tickTimer) window.clearInterval(tickTimer); });

watch(() => snapshot.value, () => { lastSyncedAt.value = new Date(); }, { deep: false });

async function refreshNow() {
    await load();
    lastSyncedAt.value = new Date();
}

function sinceLastCallSeconds(agent: SupervisorAgent): number | null {
    if (agent.status === 'busy' || agent.call) return 0;
    if (!agent.lastCallAt) return null;
    return Math.max(0, Math.floor((nowTick.value - new Date(agent.lastCallAt).getTime()) / 1000));
}
function sinceLastCallLabel(agent: SupervisorAgent): string {
    const seconds = sinceLastCallSeconds(agent);
    return seconds === null ? '—' : formatDuration(seconds);
}

const agentSearch = ref('');
const agentFilter = ref<'all' | 'available' | 'busy' | 'paused' | 'offline'>('all');
const queueFilter = ref('all');

const filteredAgentsBase = computed(() => {
    const q = agentSearch.value.trim().toLowerCase();
    return snapshot.value.agents.filter((a) => {
        if (q && !`${a.name} ${a.extension} ${a.queue}`.toLowerCase().includes(q)) return false;
        return true;
    });
});

const inCall = computed(() => filteredAgentsBase.value.filter((a) => a.status === 'busy'));
const free = computed(() => filteredAgentsBase.value.filter((a) => a.status === 'available' && (agentFilter.value === 'all' || agentFilter.value === 'available')));
const unavailable = computed(() => filteredAgentsBase.value.filter((a) => {
    const isUnavailable = ['ringing', 'paused', 'offline'].includes(a.status);
    if (!isUnavailable) return false;
    if (agentFilter.value === 'all') return true;
    if (agentFilter.value === 'paused') return a.status === 'paused';
    if (agentFilter.value === 'offline') return a.status === 'offline';
    if (agentFilter.value === 'busy') return false;
    if (agentFilter.value === 'available') return false;
    return true;
}));

const visibleWaiting = computed(() => {
    return snapshot.value.waiting.filter((call) => queueFilter.value === 'all' || call.queue === queueFilter.value);
});

const queueNames = computed(() => [...new Set(snapshot.value.waiting.map((c) => c.queue))]);

const waitingTone = computed(() => {
    const { waiting, longest_wait } = snapshot.value.summary;
    if (waiting === 0) return 'default';
    return longest_wait >= 60 ? 'bad' : 'warn';
});

const statusLabel = (status: SupervisorAgent['status']) => ({ available: t('Disponible'), busy: t('En communication'), ringing: t('Sonnerie'), paused: t('En pause'), offline: t('Déconnecté') })[status];
const agentLabel = (agent: SupervisorAgent) => {
    if (agent.status === 'paused') return agent.stateLabel || statusLabel(agent.status);
    if (agent.status === 'offline' && agent.state === 'logged_out') return t('Déconnecté des files');
    return statusLabel(agent.status);
};
const timeInState = (agent: SupervisorAgent) => {
    if (!agent.stateSince || agent.status === 'offline') return null;
    return formatDuration(Math.max(0, Math.floor((Date.now() - new Date(agent.stateSince).getTime()) / 1000)));
};
const statusVariant = (status: SupervisorAgent['status']) => (({ available: 'positive', busy: 'informative', ringing: 'notice', paused: 'notice', offline: 'neutral' }) as const)[status];

const actionAgent = ref<number | null>(null);
const actionError = ref('');
const notice = ref('');
const error = computed(() => actionError.value || liveError.value);

const monitoringTabs = ['queues', 'active', 'agents', 'performance'] as const;
type MonitoringTab = (typeof monitoringTabs)[number];
const tabStorageKey = `monitoring.tab.${teamSlug.value}`;

function isMonitoringTab(value: string | null): value is MonitoringTab {
    return (monitoringTabs as readonly string[]).includes(value ?? '');
}

function initialTab(): MonitoringTab {
    if (typeof window === 'undefined') return 'queues';

    const requested = new URLSearchParams(window.location.search).get('tab');
    if (isMonitoringTab(requested)) return requested;

    try {
        const stored = window.sessionStorage.getItem(tabStorageKey);
        return isMonitoringTab(stored) ? stored : 'queues';
    } catch {
        return 'queues';
    }
}

const tab = ref<MonitoringTab>(initialTab());

watch(tab, (value) => {
    try {
        window.sessionStorage.setItem(tabStorageKey, value);
    } catch {
        // Private mode: the selected tab is simply not remembered.
    }

    const url = new URL(window.location.href);
    url.searchParams.set('tab', value);
    window.history.replaceState(window.history.state, '', url);
});

const runMonitor = async (agent: SupervisorAgent, mode: 'listen' | 'whisper') => {
    actionAgent.value = agent.id;
    actionError.value = '';
    notice.value = '';
    try {
        const response = await axios.post<{ message: string }>((mode === 'listen' ? listen : whisper).url(teamSlug.value), { agent: agent.id }, { headers: { Accept: 'application/json' } });
        notice.value = response.data.message;
    } catch (e: any) {
        actionError.value = e?.response?.data?.message ?? t('Impossible de démarrer la surveillance.');
    } finally {
        actionAgent.value = null;
    }
};

const kpiCards = computed(() => {
    const s = snapshot.value;
    const cards = [] as { label: string; value: string | number; delta?: string; trend?: 'up' | 'down' | 'neutral'; tone?: any }[];
    if (s.serviceLevel) {
        cards.push({
            label: t('Niveau de service'),
            value: s.serviceLevel.percent === null ? '—' : `${s.serviceLevel.percent} %`,
            delta: t('Objectif : :target %', { target: s.serviceLevel.target }),
            trend: s.serviceLevel.percent !== null && s.serviceLevel.percent >= s.serviceLevel.target ? 'up' : 'down',
            tone: serviceLevelTone(s.serviceLevel.percent),
        });
    }
    cards.push({ label: t('Appels en attente'), value: s.summary.waiting, delta: t('Plus longue attente : :v', { v: formatDuration(s.summary.longest_wait) }), trend: s.summary.waiting === 0 ? 'up' : 'down', tone: waitingTone.value });
    cards.push({
        label: t('Agents disponibles'),
        value: s.summary.free,
        delta: s.summary.scheduled_now !== undefined
            ? t('sur :scheduled agent(s) prévu(s) sur le shift actuel', { scheduled: s.summary.scheduled_now })
            : t('Sur :total agent(s)', { total: s.summary.agents }),
        trend: s.summary.free > 0 ? 'up' : 'down',
        tone: s.summary.free > 0 ? 'good' : 'default',
    });
    cards.push({ label: t('Appels actifs'), value: s.summary.in_call, delta: t(':ringing en sonnerie', { ringing: s.summary.ringing }), trend: 'neutral', tone: s.summary.in_call > 0 ? 'info' : 'default' });
    return cards;
});

const queueStats = computed(() => {
    const waiting = visibleWaiting.value;
    return {
        total: waiting.length,
        avg: waiting.length ? Math.round(waiting.reduce((sum, c) => sum + c.wait, 0) / waiting.length) : 0,
        longest: waiting.reduce((max, c) => Math.max(max, c.wait), 0),
        overThreshold: waiting.filter((c) => c.wait >= 60).length,
    };
});
</script>

<template>
    <Head :title="t('Supervision')" />

    <div class="flex h-full flex-1 flex-col gap-5 overflow-x-auto p-4">
        <div class="flex flex-col gap-3 lg:flex-row lg:items-start lg:justify-between">
            <div class="space-y-1">
                <Heading :title="t('Supervision en temps réel')" :description="t('Surveillez les files, les appels en cours et la disponibilité des agents.')" />
                <div class="flex flex-wrap items-center gap-3 text-xs text-muted-foreground">
                    <span class="inline-flex items-center gap-1.5">
                        <span class="relative flex size-2.5">
                            <span v-if="connected" class="absolute inline-flex h-full w-full animate-ping rounded-full bg-emerald-400 opacity-75"></span>
                            <span class="relative inline-flex size-2.5 rounded-full" :class="connected ? 'bg-emerald-500' : 'bg-amber-500'"></span>
                        </span>
                        {{ connected ? t('Connexion temps réel active') : t('Mode rafraîchissement automatique') }}
                    </span>
                    <span class="inline-flex items-center gap-1.5"><Clock class="size-3.5" />{{ t('Dernière synchro :') }} {{ lastSyncedAt ? formatDateWith(lastSyncedAt, { hour: '2-digit', minute: '2-digit', second: '2-digit' }) : '—' }}</span>
                </div>
            </div>
            <Button variant="outline" size="sm" :disabled="loading" @click="refreshNow">
                <RefreshCw :class="['mr-2 size-4', loading && 'animate-spin']" />
                {{ t('Rafraîchir') }}
            </Button>
        </div>

        <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
            <StatCard v-for="card in kpiCards" :key="card.label" :label="card.label" :value="card.value" :delta="card.delta" :trend="card.trend" :tone="card.tone" />
        </div>

        <div v-if="!snapshot.live" class="rounded-md border border-amber-300/50 bg-amber-50/60 p-3 text-sm text-amber-900 dark:border-amber-900/50 dark:bg-amber-950/20 dark:text-amber-200">
            {{ t("Les données Asterisk en temps réel ne sont pas disponibles. La présence file d'attente reste affichée, mais les appels en attente et les actions d'écoute/chuchotement nécessitent l'AMI.") }}
        </div>
        <div v-if="notice" class="rounded-md border border-primary/30 bg-primary/5 p-3 text-sm">{{ notice }}</div>
        <div v-if="error" class="rounded-md border border-destructive/30 bg-destructive/5 p-3 text-sm text-destructive">{{ error }}</div>

        <Tabs v-model="tab" class="gap-4">
            <TabsList class="w-full justify-start overflow-x-auto sm:w-fit">
                <TabsTrigger value="queues">
                    <PhoneIncoming class="size-4" />{{ t('Files d\'attente') }}
                    <Badge variant="secondary" class="ml-1 rounded-full px-1.5 tabular-nums">{{ snapshot.summary.waiting }}</Badge>
                </TabsTrigger>
                <TabsTrigger value="active">
                    <Phone class="size-4" />{{ t('Appels en cours') }}
                    <Badge variant="secondary" class="ml-1 rounded-full px-1.5 tabular-nums">{{ inCall.length }}</Badge>
                </TabsTrigger>
                <TabsTrigger value="agents">
                    <UserRound class="size-4" />{{ t('Agents') }}
                    <Badge variant="secondary" class="ml-1 rounded-full px-1.5 tabular-nums">{{ snapshot.summary.agents }}</Badge>
                </TabsTrigger>
                <TabsTrigger value="performance">
                    <Activity class="size-4" />{{ t('Performance') }}
                </TabsTrigger>
            </TabsList>

            <TabsContent value="queues" class="space-y-4">
        <!-- Waiting calls -->
        <Card class="overflow-hidden">
            <CardHeader class="border-b bg-muted/20">
                <div class="flex flex-col gap-3 lg:flex-row lg:items-start lg:justify-between">
                    <div>
                        <CardTitle class="flex items-center gap-2"><PhoneIncoming class="size-4" />{{ t('Appels en attente') }} <Badge variant="secondary" class="rounded-full">{{ visibleWaiting.length }}</Badge></CardTitle>
                        <CardDescription>{{ t("Appelants en attente d'un agent, par file d'attente.") }}</CardDescription>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <select v-if="queueNames.length > 0" v-model="queueFilter" class="border-input bg-background h-9 rounded-full border px-3 text-sm">
                            <option value="all">{{ t('Toutes les files') }}</option>
                            <option v-for="q in queueNames" :key="q" :value="q">{{ q }}</option>
                        </select>
                    </div>
                </div>
                <div class="mt-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                    <div class="rounded-lg border bg-background p-3"><div class="text-xs text-muted-foreground">{{ t('Total en attente') }}</div><div class="mt-1 text-lg font-semibold">{{ queueStats.total }}</div></div>
                    <div class="rounded-lg border bg-background p-3"><div class="text-xs text-muted-foreground">{{ t('Attente moyenne') }}</div><div class="mt-1 text-lg font-semibold">{{ formatDuration(queueStats.avg) }}</div></div>
                    <div class="rounded-lg border bg-background p-3"><div class="text-xs text-muted-foreground">{{ t('Plus longue attente') }}</div><div class="mt-1 text-lg font-semibold" :class="queueStats.longest >= 60 ? 'text-destructive' : ''">{{ formatDuration(queueStats.longest) }}</div></div>
                    <div class="rounded-lg border bg-background p-3"><div class="text-xs text-muted-foreground">{{ t('Seuil dépassé') }}</div><div class="mt-1 text-lg font-semibold" :class="queueStats.overThreshold > 0 ? 'text-amber-600' : ''">{{ queueStats.overThreshold }}</div></div>
                </div>
            </CardHeader>
            <CardContent class="p-0">
                <div class="overflow-x-auto">
                    <Table>
                        <TableHeader>
                            <TableRow class="bg-muted/30 hover:bg-muted/30">
                                <TableHead class="w-24">{{ t('Position') }}</TableHead>
                                <TableHead>{{ t('Appelant') }}</TableHead>
                                <TableHead>{{ t('Numéro') }}</TableHead>
                                <TableHead>{{ t("File d'attente") }}</TableHead>
                                <TableHead class="text-right">{{ t('En attente') }}</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            <TableRow v-for="call in visibleWaiting" :key="`${call.queue}-${call.position}-${call.caller}`" :class="call.wait >= 60 ? 'bg-amber-50/40 dark:bg-amber-950/10' : ''">
                                <TableCell class="font-mono">#{{ call.position }}</TableCell>
                                <TableCell class="font-medium">
                                    <div>{{ (call as any).crm_name || (call.name && call.name !== call.caller ? call.name : (call.caller || t('Inconnu'))) }}</div>
                                    <div v-if="(call as any).crm_name" class="text-xs text-muted-foreground">{{ t('Contact CRM') }}</div>
                                </TableCell>
                                <TableCell class="text-muted-foreground">{{ call.caller || '—' }}</TableCell>
                                <TableCell><Badge variant="outline" class="rounded-full">{{ call.queue }}</Badge></TableCell>
                                <TableCell class="text-right font-mono tabular-nums" :class="call.wait >= 60 ? 'font-semibold text-destructive' : 'text-muted-foreground'">{{ formatDuration(call.wait) }}</TableCell>
                            </TableRow>
                            <TableRow v-if="visibleWaiting.length === 0">
                                <TableCell colspan="5" class="py-12 text-center">
                                    <div class="mx-auto flex max-w-sm flex-col items-center gap-2">
                                        <PhoneIncoming class="size-8 text-muted-foreground/50" />
                                        <p class="font-medium">{{ t("Aucun appel en attente") }}</p>
                                        <p class="text-sm text-muted-foreground">{{ t("Aucun appelant n'est en attente pour le moment.") }}</p>
                                    </div>
                                </TableCell>
                            </TableRow>
                        </TableBody>
                    </Table>
                </div>

                <div v-if="snapshot.queues.length > 0" class="border-t">
                    <div class="px-4 py-3">
                        <h3 class="text-sm font-medium">{{ t('Détail par file') }}</h3>
                    </div>
                    <div class="overflow-x-auto">
                        <Table>
                            <TableHeader>
                                <TableRow class="bg-muted/30 hover:bg-muted/30">
                                    <TableHead>{{ t('File') }}</TableHead>
                                    <TableHead class="text-right">{{ t('En attente') }}</TableHead>
                                    <TableHead class="text-right">{{ t('Agents libres') }}</TableHead>
                                    <TableHead class="text-right">{{ t('En communication') }}</TableHead>
                                    <TableHead class="text-right">{{ t('Traités') }}</TableHead>
                                    <TableHead class="text-right">{{ t('Abandons') }}</TableHead>
                                    <TableHead class="text-right">{{ t('Niveau de service') }}</TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                <TableRow v-for="queue in snapshot.queues" :key="queue.name">
                                    <TableCell class="font-medium">
                                        <div class="flex items-center gap-2">
                                            <span>{{ queue.name }}</span>
                                            <Badge v-if="queue.waiting > 0" variant="outline" class="rounded-full">{{ queue.waiting }} {{ t('en attente') }}</Badge>
                                        </div>
                                    </TableCell>
                                    <TableCell class="text-right tabular-nums" :class="queue.waiting > 0 ? 'font-medium text-amber-600' : 'text-muted-foreground'">{{ queue.waiting }}</TableCell>
                                    <TableCell class="text-right tabular-nums">{{ queue.free }}</TableCell>
                                    <TableCell class="text-right tabular-nums">{{ queue.in_call }}</TableCell>
                                    <TableCell class="text-right tabular-nums">{{ queue.completed }}</TableCell>
                                    <TableCell class="text-right tabular-nums">{{ queue.abandoned }}</TableCell>
                                    <TableCell class="text-right tabular-nums">
                                        <span v-if="queue.service_level" :class="queue.completed === 0 ? 'text-muted-foreground' : queue.service_level.percent >= (snapshot.serviceLevel?.target ?? 80) ? 'font-medium text-emerald-600' : 'font-medium text-destructive'">
                                            {{ queue.completed === 0 ? '—' : `${queue.service_level.percent} %` }}
                                        </span>
                                        <span v-else class="text-muted-foreground">—</span>
                                    </TableCell>
                                </TableRow>
                            </TableBody>
                        </Table>
                    </div>
                </div>
            </CardContent>
        </Card>
            </TabsContent>

            <TabsContent value="active" class="space-y-4">
        <!-- Active calls -->
        <Card class="overflow-hidden">
            <CardHeader class="border-b bg-muted/20">
                <CardTitle class="flex items-center gap-2"><Phone class="size-4" />{{ t('Agents en communication') }} <Badge variant="secondary" class="rounded-full">{{ inCall.length }}</Badge></CardTitle>
                <CardDescription>{{ t("Surveillez les conversations en cours. Écoute silencieuse ou chuchotement selon les permissions.") }}</CardDescription>
            </CardHeader>
            <CardContent class="p-0">
                <div class="overflow-x-auto">
                    <Table>
                        <TableHeader>
                            <TableRow class="bg-muted/30 hover:bg-muted/30">
                                <TableHead>{{ t('Agent') }}</TableHead>
                                <TableHead>{{ t('Appelant') }}</TableHead>
                                <TableHead>{{ t('File / campagne') }}</TableHead>
                                <TableHead class="text-right">{{ t('Durée') }}</TableHead>
                                <TableHead class="text-right">{{ t('Depuis dernier appel') }}</TableHead>
                                <TableHead class="text-right">{{ t('Actions') }}</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            <TableRow v-for="agent in inCall" :key="agent.id">
                                <TableCell>
                                    <div class="flex items-center gap-3">
                                        <div class="flex size-9 items-center justify-center rounded-full bg-primary/10 text-xs font-semibold text-primary">{{ agent.name.split(/\s+/).slice(0,2).map((p:string)=>p[0]).join('') }}</div>
                                        <div>
                                            <div class="font-medium">{{ agent.name }}</div>
                                            <div class="text-xs text-muted-foreground">{{ agent.extension }}</div>
                                        </div>
                                    </div>
                                </TableCell>
                                <TableCell class="font-medium">
                                    <div>{{ (agent.call as any)?.crm_name || agent.call?.caller || t('Appel en cours') }}</div>
                                    <div v-if="(agent.call as any)?.crm_name && agent.call?.caller" class="text-xs text-muted-foreground">{{ agent.call?.caller }}</div>
                                </TableCell>
                                <TableCell><Badge variant="outline" class="rounded-full">{{ agent.queue || '—' }}</Badge></TableCell>
                                <TableCell class="text-right font-mono tabular-nums">{{ formatDuration(agent.call?.duration) }}</TableCell>
                                <TableCell class="text-right font-mono tabular-nums text-muted-foreground">{{ sinceLastCallLabel(agent) }}</TableCell>
                                <TableCell>
                                    <div class="flex justify-end gap-2">
                                        <Button size="sm" variant="outline" :disabled="!snapshot.live || actionAgent === agent.id" @click="runMonitor(agent, 'listen')">
                                            <Headphones class="mr-2 size-4" />{{ t('Écouter') }}
                                        </Button>
                                        <Button size="sm" :disabled="!snapshot.live || actionAgent === agent.id" @click="runMonitor(agent, 'whisper')">
                                            <Mic class="mr-2 size-4" />{{ t('Chuchoter') }}
                                        </Button>
                                    </div>
                                </TableCell>
                            </TableRow>
                            <TableRow v-if="inCall.length === 0">
                                <TableCell colspan="6" class="py-12 text-center">
                                    <div class="mx-auto flex max-w-sm flex-col items-center gap-2">
                                        <Phone class="size-8 text-muted-foreground/50" />
                                        <p class="font-medium">{{ t('Aucun agent en communication') }}</p>
                                        <p class="text-sm text-muted-foreground">{{ t("Personne n'est en communication pour le moment.") }}</p>
                                    </div>
                                </TableCell>
                            </TableRow>
                        </TableBody>
                    </Table>
                </div>
            </CardContent>
        </Card>
            </TabsContent>

            <TabsContent value="agents" class="space-y-4">
        <!-- Agent availability -->
        <div class="grid gap-4 xl:grid-cols-2">
            <Card class="overflow-hidden">
                <CardHeader class="border-b bg-muted/20">
                    <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                        <div>
                            <CardTitle class="flex items-center gap-2">{{ t('Agents disponibles') }} <Badge class="rounded-full bg-emerald-600 text-white hover:bg-emerald-600">{{ free.length }}</Badge></CardTitle>
                            <CardDescription>{{ t("Connectés à la file d'attente et prêts à prendre un appel.") }}</CardDescription>
                        </div>
                    </div>
                </CardHeader>
                <CardContent class="p-0">
                    <div class="border-b p-3">
                        <div class="flex flex-wrap gap-2">
                            <div class="relative min-w-[220px] flex-1">
                                <Search class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" />
                                <Input v-model="agentSearch" :placeholder="t('Rechercher un agent...')" class="pl-9" />
                            </div>
                            <select v-model="agentFilter" class="border-input bg-background h-9 rounded-full border px-3 text-sm">
                                <option value="all">{{ t('Tous') }}</option>
                                <option value="available">{{ t('Disponibles') }}</option>
                                <option value="busy">{{ t('En appel') }}</option>
                                <option value="paused">{{ t('En pause') }}</option>
                                <option value="offline">{{ t('Déconnectés') }}</option>
                            </select>
                        </div>
                    </div>
                    <ul class="divide-y">
                        <li v-for="agent in free" :key="agent.id" class="flex items-center gap-3 px-4 py-3">
                            <div class="flex size-9 items-center justify-center rounded-full bg-muted"><UserRound class="size-4" /></div>
                            <div class="min-w-0 flex-1">
                                <div class="truncate font-medium">{{ agent.name }}</div>
                                <div class="text-xs text-muted-foreground">{{ agent.extension }} · {{ agent.queue || '—' }}</div>
                            </div>
                            <div class="text-right">
                                <StatusLight variant="positive">{{ t('Disponible') }}</StatusLight>
                                <div class="mt-1 text-xs text-muted-foreground">{{ t('Dernier appel') }}: {{ sinceLastCallLabel(agent) }}</div>
                            </div>
                        </li>
                        <li v-if="free.length === 0" class="p-8 text-center text-sm text-muted-foreground">{{ t('Aucun agent disponible.') }}</li>
                    </ul>
                </CardContent>
            </Card>

            <Card class="overflow-hidden">
                <CardHeader class="border-b bg-muted/20">
                    <CardTitle class="flex items-center gap-2">{{ t('Agents indisponibles') }} <Badge variant="secondary" class="rounded-full">{{ unavailable.length }}</Badge></CardTitle>
                    <CardDescription>{{ t('En pause, en sonnerie, ou déconnectés des files.') }}</CardDescription>
                </CardHeader>
                <CardContent class="p-0">
                    <ul class="divide-y">
                        <li v-for="agent in unavailable" :key="agent.id" class="flex items-center gap-3 px-4 py-3">
                            <div class="flex size-9 items-center justify-center rounded-full bg-muted"><UserRound class="size-4" /></div>
                            <div class="min-w-0 flex-1">
                                <div class="truncate font-medium">{{ agent.name }}</div>
                                <div class="text-xs text-muted-foreground">{{ agent.extension }} · {{ agent.queue || '—' }}</div>
                                <div class="text-xs text-muted-foreground">{{ t('Dernier appel') }}: {{ sinceLastCallLabel(agent) }}</div>
                            </div>
                            <div class="flex flex-col items-end gap-0.5">
                                <StatusLight :variant="statusVariant(agent.status)">{{ agentLabel(agent) }}</StatusLight>
                                <span v-if="timeInState(agent)" class="text-xs text-muted-foreground tabular-nums">{{ t('depuis :p0', { p0: timeInState(agent) }) }}</span>
                            </div>
                        </li>
                        <li v-if="unavailable.length === 0" class="p-8 text-center text-sm text-muted-foreground">{{ t('Tout le monde est disponible ou en communication.') }}</li>
                    </ul>
                </CardContent>
            </Card>
        </div>
            </TabsContent>

            <TabsContent value="performance" class="space-y-4">
        <!-- Performance -->
        <Card class="overflow-hidden">
            <CardHeader class="border-b bg-muted/20">
                <div class="flex flex-col gap-3 lg:flex-row lg:items-start lg:justify-between">
                    <div>
                        <CardTitle class="flex items-center gap-2"><Activity class="size-4" />{{ t('Performance des agents') }}</CardTitle>
                        <CardDescription>{{ t("Performances des appels du jour issues du CDR Asterisk.") }}</CardDescription>
                    </div>
                </div>
                <div class="mt-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
                    <div class="rounded-lg border bg-background p-3"><div class="text-xs text-muted-foreground">{{ t('Total appels') }}</div><div class="mt-1 text-lg font-semibold">{{ snapshot.agentCallDetails.reduce((s,a)=>s+a.total_calls,0) }}</div></div>
                    <div class="rounded-lg border bg-background p-3"><div class="text-xs text-muted-foreground">{{ t('Répondus') }}</div><div class="mt-1 text-lg font-semibold">{{ snapshot.agentCallDetails.reduce((s,a)=>s+a.answered,0) }}</div></div>
                    <div class="rounded-lg border bg-background p-3"><div class="text-xs text-muted-foreground">{{ t('Manqués') }}</div><div class="mt-1 text-lg font-semibold">{{ snapshot.agentCallDetails.reduce((s,a)=>s+a.missed,0) }}</div></div>
                    <div class="rounded-lg border bg-background p-3"><div class="text-xs text-muted-foreground">{{ t('Temps total') }}</div><div class="mt-1 text-lg font-semibold">{{ formatDuration(snapshot.agentCallDetails.reduce((s,a)=>s+a.total_duration_seconds,0)) }}</div></div>
                </div>
            </CardHeader>
            <CardContent class="p-0">
                <div class="overflow-x-auto">
                    <Table>
                        <TableHeader>
                            <TableRow class="bg-muted/30 hover:bg-muted/30">
                                <TableHead>{{ t('Agent') }}</TableHead>
                                <TableHead class="text-right">{{ t('Total appels') }}</TableHead>
                                <TableHead class="text-right">{{ t('Répondus') }}</TableHead>
                                <TableHead class="text-right">{{ t('Manqués') }}</TableHead>
                                <TableHead class="text-right">{{ t('DMR') }}</TableHead>
                                <TableHead class="text-right">{{ t('DMC') }}</TableHead>
                                <TableHead class="text-right">{{ t('DMT') }}</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            <TableRow v-for="agent in snapshot.agentCallDetails" :key="agent.id">
                                <TableCell>
                                    <div class="font-medium">{{ agent.name }}</div>
                                    <div class="font-mono text-xs text-muted-foreground">{{ agent.extension }}</div>
                                </TableCell>
                                <TableCell class="text-right tabular-nums">{{ agent.total_calls }}</TableCell>
                                <TableCell class="text-right tabular-nums">{{ agent.answered }}</TableCell>
                                <TableCell class="text-right tabular-nums">{{ agent.missed }}</TableCell>
                                <TableCell class="text-right font-mono tabular-nums">{{ formatDuration(agent.avg_answer_seconds) }}</TableCell>
                                <TableCell class="text-right font-mono tabular-nums">{{ formatDuration(agent.avg_duration_seconds) }}</TableCell>
                                <TableCell class="text-right font-mono tabular-nums">{{ formatDuration(agent.total_duration_seconds) }}</TableCell>
                            </TableRow>
                            <TableRow v-if="snapshot.agentCallDetails.length === 0">
                                <TableCell colspan="7" class="py-12 text-center text-muted-foreground">{{ t("Aucun enregistrement d'appel d'agent trouvé pour aujourd'hui.") }}</TableCell>
                            </TableRow>
                        </TableBody>
                    </Table>
                </div>
            </CardContent>
        </Card>
            </TabsContent>
        </Tabs>
    </div>
</template>
