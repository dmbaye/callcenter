<script setup lang="ts">
import { intlLocale, t } from '@/lib/i18n';
import { Head, router, usePage } from '@inertiajs/vue3';
import { TriangleAlert } from '@lucide/vue';
import { computed, ref } from 'vue';

import AgentPerformanceTable from '@/components/AgentPerformanceTable.vue';
import PendingInvitationsModal from '@/components/PendingInvitationsModal.vue';
import StatCard from '@/components/StatCard.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { formatDay, formatDuration, formatDateWith } from '@/lib/format';
import { dashboard } from '@/routes';
import { edit as editTeam } from '@/routes/teams';
import type {
    CallSummary,
    DailyPoint,
    DashboardInvitation,
    RosterAgent,
    Team,
} from '@/types';

const props = defineProps<{
    pendingInvitations?: DashboardInvitation[];
    filters?: { range: string };
    today: CallSummary;
    week: CallSummary;
    previous?: CallSummary;
    daily: DailyPoint[];
    roster: RosterAgent[];
    roles: Record<string, number>;
    setup: {
        members: number;
        without_extension: string[];
        without_queue: string[];
    };
    queues: string[];
    outboundCampaigns?: { id: number; name: string; status: string; contacts_count: number }[];
    csat?: { average: number | null; responses: number; satisfied: number };
    callbacksWaiting?: number;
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

const maxDaily = computed(() =>
    Math.max(1, ...props.daily.map((d) => d.total)),
);
const barHeight = (value: number) =>
    `${Math.round((value / maxDaily.value) * 100)}%`;

const rateTone = computed(() =>
    props.today.total === 0
        ? 'default'
        : props.today.answer_rate >= 80
          ? 'good'
          : props.today.answer_rate >= 60
            ? 'warn'
            : 'bad',
);

const roleLabels: Record<string, string> = {
    owner: 'Propriétaires',
    admin: 'Administrateurs',
    supervisor: 'Superviseurs',
    planner: 'Planificateurs',
    member: 'Agents',
};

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

function pctChange(current: number, previous: number) {
    if (previous === 0) return current > 0 ? 100 : 0;
    return Math.round(((current - previous) / previous) * 100);
}
function deltaLabel(current: number, previous: number) {
    const p = pctChange(current, previous);
    const sign = p > 0 ? '+' : '';
    return `${sign}${p}%`;
}
function trendOf(current: number, previous: number): 'up' | 'down' | 'neutral' {
    if (current === previous) return 'neutral';
    return current > previous ? 'up' : 'down';
}

const hasSetupIssues = computed(
    () =>
        props.setup.without_extension.length > 0 ||
        props.setup.without_queue.length > 0 ||
        props.queues.length === 0,
);
</script>

<template>
    <Head :title="t('Tableau de bord de l\'équipe')" />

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
                    {{ t("Tableau de bord de l'équipe") }}
                </h1>
                <p class="text-sm text-muted-foreground">
                    {{
                        t(
                            "Les performances de votre centre d'appels, la composition de l'équipe et l'état de la configuration.",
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

        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3 2xl:grid-cols-6">
            <StatCard
                :label="t('Appels')"
                :value="today.total"
                :delta="previous ? deltaLabel(today.total, previous.total) : undefined"
                :trend="previous ? trendOf(today.total, previous.total) : undefined"
            />
            <StatCard
                :label="t('Répondus')"
                :value="today.answered"
                :tone="rateTone"
                :delta="previous ? `${deltaLabel(today.answered, previous.answered)} · ${today.answer_rate}% ${t('répondus')}` : (today.total > 0 ? `${today.answer_rate} % ${t('des appels')}` : undefined)"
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
                :label="t('Satisfaction (7 j)')"
                :value="
                    props.csat?.average !== null &&
                    props.csat?.average !== undefined
                        ? `${props.csat.average} / 5`
                        : '—'
                "
                :hint="
                    props.csat?.responses
                        ? `${props.csat.satisfied} % satisfaits · ${props.csat.responses} avis`
                        : 'Enquête désactivée ou sans réponse'
                "
                tone="info"
            />
            <StatCard
                :label="t('Rappels en attente')"
                :value="props.callbacksWaiting ?? 0"
                :tone="(props.callbacksWaiting ?? 0) > 0 ? 'warn' : 'default'"
            />
        </div>

        <div class="grid gap-6 lg:grid-cols-3">
            <div class="space-y-6 lg:col-span-2">
                <Card>
                    <CardHeader>
                        <CardTitle>{{ rangeLabel }}</CardTitle>
                        <CardDescription>
                            {{
                                t(':p0 appels, :p1 % répondus, :p2 manqués.', {
                                    p0: week.total,
                                    p1: week.answer_rate,
                                    p2: week.missed,
                                })
                            }}
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <div class="flex h-40 items-end gap-3">
                            <div
                                v-for="day in daily"
                                :key="day.date"
                                class="flex h-full flex-1 flex-col items-center justify-end gap-1"
                            >
                                <div
                                    class="text-xs text-muted-foreground tabular-nums"
                                >
                                    {{ day.total }}
                                </div>
                                <div
                                    class="flex w-full max-w-12 flex-1 flex-col justify-end overflow-hidden rounded-t-[4px] bg-muted"
                                >
                                    <div
                                        class="w-full bg-negative"
                                        :style="{
                                            height: barHeight(day.missed),
                                        }"
                                        :title="`${day.missed} manqués`"
                                    />
                                    <div
                                        class="w-full bg-primary"
                                        :style="{
                                            height: barHeight(day.answered),
                                        }"
                                        :title="`${day.answered} répondus`"
                                    />
                                </div>
                                <div class="text-xs text-muted-foreground">
                                    {{ formatDay(day.date) }}
                                </div>
                            </div>
                        </div>
                        <div
                            class="mt-3 flex gap-4 text-xs text-muted-foreground"
                        >
                            <span class="flex items-center gap-1.5"
                                ><span
                                    class="h-2 w-2 rounded-full bg-primary"
                                />{{ t('Répondus') }}</span
                            >
                            <span class="flex items-center gap-1.5"
                                ><span
                                    class="h-2 w-2 rounded-full bg-negative"
                                />{{ t('Manqués') }}</span
                            >
                        </div>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle>{{ t("Agents aujourd'hui") }}</CardTitle>
                        <CardDescription>{{
                            t(
                                "Les appels répondus et manqués sont ceux qui ont sonné sur le téléphone de l'agent.",
                            )
                        }}</CardDescription>
                    </CardHeader>
                    <CardContent>
                        <AgentPerformanceTable :agents="roster" />
                    </CardContent>
                </Card>
            </div>

            <div class="space-y-6">
                <Card>
                    <CardHeader>
                        <CardTitle>{{ t('Équipe') }}</CardTitle>
                        <CardDescription>{{
                            t(':p0 membres', { p0: setup.members })
                        }}</CardDescription>
                    </CardHeader>
                    <CardContent class="space-y-2">
                        <div
                            v-for="(count, role) in roles"
                            :key="role"
                            class="flex items-center justify-between text-sm"
                        >
                            <span class="text-muted-foreground">{{
                                roleLabels[role] ?? role
                            }}</span>
                            <span class="font-medium tabular-nums">{{
                                count
                            }}</span>
                        </div>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle>{{ t('Files') }}</CardTitle>
                        <CardDescription>{{
                            t('Les files auxquelles vos agents répondent.')
                        }}</CardDescription>
                    </CardHeader>
                    <CardContent class="flex flex-wrap gap-2">
                        <Badge
                            v-for="queue in queues"
                            :key="queue"
                            variant="secondary"
                            class="rounded-full"
                            >{{ queue }}</Badge
                        >
                        <span
                            v-if="queues.length === 0"
                            class="text-sm text-muted-foreground"
                            >{{ t("Aucune file pour l'instant.") }}</span
                        >
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle>{{ t('Campagnes sortantes') }}</CardTitle>
                        <CardDescription>{{ t('Campagnes d’appels sortants.') }}</CardDescription>
                    </CardHeader>
                    <CardContent class="space-y-2">
                        <div
                            v-for="campaign in (outboundCampaigns ?? [])"
                            :key="campaign.id"
                            class="flex items-center justify-between gap-3 rounded-md border px-3 py-2 text-sm"
                        >
                            <div class="min-w-0">
                                <div class="truncate font-medium">{{ campaign.name }}</div>
                                <div class="text-xs text-muted-foreground">{{ campaign.contacts_count }} {{ t('contacts') }}</div>
                            </div>
                            <Badge variant="outline" class="rounded-full">{{ campaign.status }}</Badge>
                        </div>
                        <span
                            v-if="(outboundCampaigns ?? []).length === 0"
                            class="text-sm text-muted-foreground"
                            >{{ t("Aucune campagne sortante.") }}</span
                        >
                    </CardContent>
                </Card>

                <Card v-if="hasSetupIssues" class="border-notice/40">
                    <CardHeader>
                        <CardTitle class="flex items-center gap-2 text-notice">
                            <TriangleAlert class="h-5 w-5" />
                            {{ t('À surveiller') }}
                        </CardTitle>
                    </CardHeader>
                    <CardContent class="space-y-3 text-sm">
                        <p v-if="queues.length === 0">
                            {{
                                t(
                                    "Aucun agent n'a encore de poste et de file : aucun appel ne peut être pris.",
                                )
                            }}
                        </p>
                        <div v-if="setup.without_extension.length > 0">
                            <div class="font-medium">
                                {{ t('Aucun poste SIP') }}
                            </div>
                            <div class="text-muted-foreground">
                                {{ setup.without_extension.join(', ') }}
                            </div>
                        </div>
                        <div v-if="setup.without_queue.length > 0">
                            <div class="font-medium">
                                {{ t('Aucune file assignée') }}
                            </div>
                            <div class="text-muted-foreground">
                                {{ setup.without_queue.join(', ') }}
                            </div>
                        </div>
                        <Button
                            size="sm"
                            variant="outline"
                            @click="router.visit(editTeam(slug).url)"
                        >
                            {{ t("Corriger dans les paramètres de l'équipe") }}
                        </Button>
                    </CardContent>
                </Card>
            </div>
        </div>
    </div>
</template>
