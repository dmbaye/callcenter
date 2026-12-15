<script setup lang="ts">
import { intlLocale, t } from '@/lib/i18n';
import { Head, router, usePage } from '@inertiajs/vue3';
import { PhoneCall } from '@lucide/vue';
import { computed, ref } from 'vue';

import AgentPerformanceTable from '@/components/AgentPerformanceTable.vue';
import PendingInvitationsModal from '@/components/PendingInvitationsModal.vue';
import StatCard from '@/components/StatCard.vue';
import { Button } from '@/components/ui/button';
import { Badge } from '@/components/ui/badge';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { useLiveMonitoring } from '@/composables/useLiveMonitoring';
import { useSoftphone } from '@/composables/useSoftphone';
import { formatDuration, formatTime, formatDateWith } from '@/lib/format';
import { dashboard } from '@/routes';
import type {
    CallSummary,
    DashboardCall,
    DashboardInvitation,
    RosterAgent,
    Team,
} from '@/types';

const props = defineProps<{
    pendingInvitations?: DashboardInvitation[];
    filters?: { range: string };
    today: CallSummary;
    previous?: CallSummary;
    roster: RosterAgent[];
    missedList: DashboardCall[];
    outboundCampaigns?: {
        id: number; name: string; status: string; status_label: string; contacts_count: number; queue?: string | null;
        attempts: number; connected: number; connect_rate: number; conversion_rate: number; abandon_rate: number; penetration: number; callable_now: number;
    }[];
    queues?: { id: number; name: string; total: number; answered: number; missed: number; answer_rate: number }[];
    serviceLevel?: { target: number; percent: number | null } | null;
}>();

defineOptions({
    layout: (props: { currentTeam?: Team | null }) => ({
        breadcrumbs: [
            {
                title: 'Tableau de bord',
                href: props.currentTeam
                    ? dashboard(props.currentTeam.slug)
                    : '/',
            },
        ],
    }),
});

const page = usePage();
const slug = computed(() => page.props.currentTeam?.slug ?? '');

// Live numbers (calls waiting, who is on a call, who is free), refreshed every 5 s.
const { snapshot } = useLiveMonitoring(undefined, 5000);

const waitingTone = computed(() => {
    const { waiting, longest_wait } = snapshot.value.summary;

    return waiting === 0 ? 'default' : longest_wait >= 60 ? 'bad' : 'warn';
});

const { openDialer } = useSoftphone();

const callBack = (number: string) => openDialer(number);

const todayLabel = formatDateWith(new Date(), {
    weekday: 'long',
    day: 'numeric',
    month: 'long',
});
const range = ref(props.filters?.range || '7d');
function applyRange(next: string) {
    range.value = next;
    router.get(dashboard(slug.value).url, { range: next }, { preserveState: true, preserveScroll: true, replace: true });
}
const rangeLabel = computed(() => ({ today: t("Aujourd'hui"), '7d': t('7 jours'), '30d': t('30 jours') } as Record<string, string>)[range.value] ?? t('7 jours'));
function pctChange(current: number, previous: number) { if (previous === 0) return current > 0 ? 100 : 0; return Math.round(((current - previous) / previous) * 100); }
function deltaLabel(current: number, previous: number) { const p = pctChange(current, previous); const sign = p > 0 ? '+' : ''; return `${sign}${p}%`; }
function trendOf(current: number, previous: number): 'up' | 'down' | 'neutral' { if (current === previous) return 'neutral'; return current > previous ? 'up' : 'down'; }
</script>

<template>
    <Head :title="t('Tableau de bord superviseur')" />

    <PendingInvitationsModal
        v-if="pendingInvitations && pendingInvitations.length > 0"
        :invitations="pendingInvitations"
    />

    <div class="flex h-full flex-1 flex-col gap-6 overflow-auto p-4 sm:p-6">
        <div
            class="flex flex-col gap-4 xl:flex-row xl:items-end xl:justify-between"
        >
            <div class="min-w-0">
                <div class="text-sm font-medium text-muted-foreground">
                    {{ todayLabel }}
                </div>
                <h1 class="mt-1 text-2xl font-semibold tracking-tight">
                    {{ t('Tableau de bord superviseur') }}
                </h1>
                <p class="text-sm text-muted-foreground">
                    {{
                        t(
                            "L'activité en ce moment et la performance de l'équipe aujourd'hui.",
                        )
                    }}
                </p>
            </div>
            <div class="flex shrink-0 flex-wrap items-center gap-2">
                <div class="inline-flex items-center rounded-full border bg-background p-1 shadow-sm">
                    <button v-for="opt in [{v:'today',l:t('Aujourd’hui')},{v:'7d',l:t('7 jours')},{v:'30d',l:t('30 jours')}]" :key="opt.v" type="button" class="rounded-full px-3 py-1.5 text-sm font-medium transition" :class="range===opt.v ? 'bg-primary text-primary-foreground shadow-sm' : 'text-muted-foreground hover:text-foreground'" @click="applyRange(opt.v)">
                        {{ opt.l }}
                    </button>
                </div>
            </div>
        </div>

        <!-- Live floor -->
        <div>
            <h2
                class="mb-2 text-sm font-medium tracking-wide text-muted-foreground uppercase"
            >
                {{ t('En ce moment') }}
            </h2>
            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                <StatCard
                    :label="t('Appels en attente')"
                    :value="snapshot.summary.waiting"
                    :tone="waitingTone"
                />
                <StatCard
                    :label="t('Attente la plus longue')"
                    :value="formatDuration(snapshot.summary.longest_wait)"
                    :tone="waitingTone"
                />
                <StatCard
                    :label="t('En communication')"
                    :value="snapshot.summary.in_call"
                    tone="warn"
                />
                <StatCard
                    :label="t('Agents libres')"
                    :value="snapshot.summary.free"
                    tone="good"
                />
            </div>
            <p v-if="!snapshot.live" class="mt-2 text-xs text-muted-foreground">
                {{
                    t(
                        'Les données Asterisk en direct sont indisponibles ; les appels en attente et en cours peuvent être incomplets.',
                    )
                }}
            </p>
        </div>

        <!-- Période -->
        <div>
            <h2
                class="mb-2 text-sm font-medium tracking-wide text-muted-foreground uppercase"
            >
                {{ rangeLabel }}
            </h2>
            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                <StatCard :label="t('Appels')" :value="today.total" :delta="previous ? deltaLabel(today.total, previous.total) : undefined" :trend="previous ? trendOf(today.total, previous.total) : undefined" />
                <StatCard
                    :label="t('Répondus')"
                    :value="today.answered"
                    tone="good"
                    :delta="previous ? deltaLabel(today.answered, previous.answered) : (today.total > 0 ? `${today.answer_rate} % ${t('des appels')}` : undefined)"
                    :trend="previous ? trendOf(today.answered, previous.answered) : undefined"
                />
                <StatCard
                    :label="t('Manqués')"
                    :value="today.missed"
                    :tone="today.missed > 0 ? 'bad' : 'default'"
                    :delta="previous ? deltaLabel(today.missed, previous.missed) : undefined"
                    :trend="previous ? trendOf(today.missed, previous.missed) : undefined"
                />
                <StatCard
                    :label="t('Durée moy. de conversation')"
                    :value="formatDuration(today.avg_talk_seconds)"
                    :delta="previous ? deltaLabel(today.avg_talk_seconds ?? 0, previous.avg_talk_seconds ?? 0) : undefined"
                    :trend="previous ? trendOf(today.avg_talk_seconds ?? 0, previous.avg_talk_seconds ?? 0) : undefined"
                />
                <StatCard
                    v-if="serviceLevel"
                    :label="t('Niveau de service')"
                    :value="serviceLevel.percent !== null ? `${serviceLevel.percent}%` : '—'"
                    :tone="serviceLevel.percent === null ? 'default' : (serviceLevel.percent >= serviceLevel.target ? 'good' : (serviceLevel.percent >= serviceLevel.target - 10 ? 'warn' : 'bad'))"
                    :hint="t('Objectif : :n%', { n: serviceLevel.target })"
                />
            </div>
        </div>

        <div class="grid gap-6 lg:grid-cols-3">
            <Card class="lg:col-span-2">
                <CardHeader>
                    <CardTitle>{{ t("Agents aujourd'hui") }}</CardTitle>
                    <CardDescription>{{
                        t('Qui est connecté et ce que chaque agent a traité.')
                    }}</CardDescription>
                </CardHeader>
                <CardContent>
                    <AgentPerformanceTable :agents="roster" />
                </CardContent>
            </Card>

            <Card>
                <CardHeader>
                    <CardTitle>{{ t('Appels à suivre') }}</CardTitle>
                    <CardDescription>{{
                        t("Personne n'a répondu à ceux-ci aujourd'hui.")
                    }}</CardDescription>
                </CardHeader>
                <CardContent>
                    <ul class="divide-y rounded-md border">
                        <li
                            v-for="call in missedList"
                            :key="call.id"
                            class="flex items-center gap-3 p-3"
                        >
                            <div class="min-w-0 flex-1">
                                <div class="truncate text-sm font-medium">
                                    {{ call.name }}
                                </div>
                                <div
                                    class="font-mono text-xs text-muted-foreground"
                                >
                                    {{ call.number }} ·
                                    {{ formatTime(call.started_at) }}
                                </div>
                            </div>
                            <Button
                                size="icon"
                                variant="outline"
                                title="Rappeler"
                                @click="callBack(call.number)"
                            >
                                <PhoneCall class="h-4 w-4" />
                            </Button>
                        </li>
                        <li
                            v-if="missedList.length === 0"
                            class="p-6 text-center text-sm text-muted-foreground"
                        >
                            {{ t("Aucun appel manqué aujourd'hui.") }}
                        </li>
                    </ul>
                </CardContent>
            </Card>
        </div>

        <Card v-if="(queues ?? []).length > 0" class="overflow-hidden">
            <CardHeader class="border-b bg-white/60 pb-4 dark:bg-transparent">
                <CardTitle>{{ t('Files') }}</CardTitle>
                <CardDescription>{{ t('Performance des files sur la période sélectionnée.') }}</CardDescription>
            </CardHeader>
            <CardContent class="p-0">
                <div class="divide-y">
                    <div v-for="queue in (queues ?? [])" :key="queue.id" class="flex items-center justify-between gap-4 p-4">
                        <div class="min-w-0">
                            <p class="truncate font-medium">{{ queue.name }}</p>
                            <p class="mt-1 text-xs text-muted-foreground">{{ queue.answer_rate }}% {{ t('de réponse') }}</p>
                        </div>
                        <div class="flex items-center gap-4 text-sm">
                            <div class="text-right"><p class="text-[11px] text-muted-foreground">{{ t('Appels') }}</p><p class="font-semibold tabular-nums">{{ queue.total }}</p></div>
                            <div class="text-right"><p class="text-[11px] text-muted-foreground">{{ t('Répondus') }}</p><p class="font-semibold tabular-nums text-emerald-600">{{ queue.answered }}</p></div>
                            <div class="text-right"><p class="text-[11px] text-muted-foreground">{{ t('Manqués') }}</p><p class="font-semibold tabular-nums" :class="queue.missed > 0 ? 'text-negative-strong' : ''">{{ queue.missed }}</p></div>
                        </div>
                    </div>
                </div>
            </CardContent>
        </Card>

        <Card v-if="(outboundCampaigns ?? []).length > 0" class="overflow-hidden">
            <CardHeader class="border-b bg-white/60 pb-4 dark:bg-transparent">
                <CardTitle>{{ t('Campagnes sortantes') }}</CardTitle>
                <CardDescription>{{ t('Performance des campagnes d’appels sortants.') }}</CardDescription>
            </CardHeader>
            <CardContent class="p-0">
                <div class="divide-y">
                    <div v-for="campaign in (outboundCampaigns ?? [])" :key="campaign.id" class="space-y-3 p-4">
                        <div class="flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <div class="truncate font-medium">{{ campaign.name }}</div>
                                <div class="mt-1 text-xs text-muted-foreground">
                                    {{ campaign.contacts_count }} {{ t('contacts') }}<span v-if="campaign.queue"> · {{ campaign.queue }}</span>
                                </div>
                            </div>
                            <Badge variant="outline" class="rounded-full">{{ campaign.status_label || campaign.status }}</Badge>
                        </div>
                        <div class="grid grid-cols-2 gap-2 text-xs sm:grid-cols-4">
                            <div class="rounded-lg bg-muted/40 p-2"><p class="text-muted-foreground">{{ t('Appels') }}</p><p class="mt-1 text-sm font-semibold tabular-nums">{{ campaign.attempts }}</p></div>
                            <div class="rounded-lg bg-muted/40 p-2"><p class="text-muted-foreground">{{ t('Joignabilité') }}</p><p class="mt-1 text-sm font-semibold tabular-nums">{{ campaign.connect_rate }}%</p></div>
                            <div class="rounded-lg bg-muted/40 p-2"><p class="text-muted-foreground">{{ t('Conversion') }}</p><p class="mt-1 text-sm font-semibold tabular-nums">{{ campaign.conversion_rate }}%</p></div>
                            <div class="rounded-lg bg-muted/40 p-2"><p class="text-muted-foreground">{{ t('Liste traitée') }}</p><p class="mt-1 text-sm font-semibold tabular-nums">{{ campaign.penetration }}%</p></div>
                        </div>
                        <div class="flex flex-wrap gap-x-4 gap-y-1 text-xs text-muted-foreground">
                            <span>{{ t('Joints') }}: <span class="font-medium text-foreground tabular-nums">{{ campaign.connected }}</span></span>
                            <span>{{ t('Abandon') }}: <span class="font-medium text-foreground tabular-nums">{{ campaign.abandon_rate }}%</span></span>
                            <span>{{ t('Appelables') }}: <span class="font-medium text-foreground tabular-nums">{{ campaign.callable_now }}</span></span>
                        </div>
                    </div>
                </div>
            </CardContent>
        </Card>
    </div>
</template>
