<script setup lang="ts">
import { intlLocale, t } from '@/lib/i18n';
import { Head, router, usePage } from '@inertiajs/vue3';
import { computed, reactive, ref, watch } from 'vue';

import type { Agent, Call, Filters, Paginated } from '@/types';
import { update as updateOutcome } from '@/routes/call-outcomes';

import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import StatusLight from '@/components/StatusLight.vue';
import { Badge } from '@/components/ui/badge';
import RecordingPlayer from '@/components/calls/RecordingPlayer.vue';
import PaginationBar from '@/components/PaginationBar.vue';
import { formatDateTime, formatDuration } from '@/lib/format';
import { exportMethod as exportCalls } from '@/routes/calls';
import SelectField from '@/components/SelectField.vue';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';

const props = defineProps<{
    calls: Paginated<Call>;
    outcomes: Paginated<Outcome>;
    filters: Filters;
    agents: Agent[];
    canViewTeam: boolean;
}>();

/** Only one recording plays at a time. */
const playing = ref<string | null>(null);

const hasRecordings = computed(() =>
    props.calls.data.some((call) => call.recording),
);

type Outcome = {
    id: number;
    caller: string;
    direction: string;
    started_at: string;
    ended_at: string | null;
    duration: number | null;
    outcome: string;
    notes: string | null;
};

const wrapUpOutcomes = computed(
    () =>
        ((page.props.wrapUpOutcomes as { value: string; label: string }[] | undefined) ?? [
            { value: 'resolved', label: t('Résolu') },
            { value: 'callback', label: t('Rappel planifié') },
            { value: 'voicemail', label: 'Messagerie' },
            { value: 'sale', label: 'Vente' },
            { value: 'no_sale', label: t('Pas de vente') },
            { value: 'wrong_number', label: t('Mauvais numéro') },
            { value: 'other', label: 'Autre' },
        ]),
);

const outcomeLabels = computed<Record<string, string>>(() =>
    Object.fromEntries(wrapUpOutcomes.value.map((o) => [o.value, o.label])),
);

const outcomeOptions = computed(() =>
    wrapUpOutcomes.value.map((o) => ({ value: o.value, label: o.label })),
);

const outcomeStyles: Record<string, string> = {
    resolved: 'bg-positive-subtle text-positive-strong border-positive-border',
    callback:
        'bg-informative-subtle text-informative-strong border-informative-border',
    voicemail: 'bg-notice-subtle text-notice-strong border-notice-border',
    sale: 'bg-positive-subtle text-positive-strong border-positive-border',
    no_sale: 'bg-negative-subtle text-negative-strong border-negative-border',
    wrong_number: 'bg-muted text-muted-foreground border-border',
    other: 'bg-muted text-muted-foreground border-border',
};

const page = usePage();
const teamSlug = computed(
    () => (page.props.currentTeam as { slug?: string } | null)?.slug ?? '',
);

const editingId = ref<number | null>(null);
const editForm = reactive({ outcome: '', notes: '' });

function startEdit(outcome: Outcome): void {
    editingId.value = outcome.id;
    editForm.outcome = outcome.outcome;
    editForm.notes = outcome.notes ?? '';
}

function saveEdit(id: number): void {
    router.put(
        updateOutcome.url([teamSlug.value, id]),
        { outcome: editForm.outcome, notes: editForm.notes || null },
        {
            preserveScroll: true,
            onSuccess: () => (editingId.value = null),
        },
    );
}

// "all" is used because a Select item cannot have an empty value
const form = reactive({
    search: props.filters.search ?? '',
    status: props.filters.status ?? 'all',
    direction: props.filters.direction ?? 'all',
    hours: props.filters.hours ?? 'all',
    agent: props.filters.agent ?? 'all',
    from: props.filters.from ?? '',
    to: props.filters.to ?? '',
    per_page: String(props.filters.per_page ?? props.calls.per_page ?? 10),
});

const statuses = [
    { value: 'ANSWERED', label: t('Répondu') },
    { value: 'SYSTEM', label: t('Système (IVR/hors horaires)') },
    { value: 'NO ANSWER', label: t('Sans réponse') },
    { value: 'BUSY', label: t('Occupé') },
    { value: 'FAILED', label: t('Échoué') },
    { value: 'CONGESTION', label: t('Erreur réseau') },
];

const directions = [
    { value: 'incoming', label: t('Entrant') },
    { value: 'outgoing', label: t('Sortant') },
    { value: 'internal', label: t('Interne') },
];

const dispositionLabel = (call: {
    disposition: string;
    campaign_result_label?: string | null;
}): string => {
    if (call.campaign_result_label) {
        return call.campaign_result_label;
    }

    return (
        ({
            ANSWERED: t('Répondu'),
            'NO ANSWER': t('Sans réponse'),
            BUSY: t('Occupé'),
            FAILED: t('Échoué'),
            CONGESTION: t('Erreur réseau'),
            SYSTEM: t('Système (IVR/hors horaires)'),
        } as Record<string, string>)[call.disposition] ??
        call.disposition ??
        '–'
    );
};
const dispositionVariant = (call: {
    disposition: string;
    campaign_result?: string | null;
}) => {
    const result = call.campaign_result ?? call.disposition;

    if (result === 'ANSWERED' || result === 'connected') return 'positive';
    if (result === 'BUSY' || result === 'busy') return 'notice';
    if (['FAILED', 'CONGESTION', 'failed'].includes(result)) return 'negative';
    if (result === 'machine') return 'notice';
    if (result === 'SYSTEM') return 'notice';
    if (['NO ANSWER', 'no_answer', 'abandoned', 'cancelled'].includes(result)) return 'neutral';
    return 'neutral';
};

const hasFilters = computed(
    () =>
        form.search !== '' ||
        form.status !== 'all' ||
        form.direction !== 'all' ||
        form.hours !== 'all' ||
        form.agent !== 'all' ||
        form.from !== '' ||
        form.to !== '' ||
        form.per_page !== '10',
);

// Only send non-empty filters; page is left out so results restart at page 1
function buildQuery(page?: number) {
    return {
        ...(form.search && { search: form.search }),
        ...(form.status !== 'all' && { status: form.status }),
        ...(form.direction !== 'all' && { direction: form.direction }),
        ...(form.hours !== 'all' && { hours: form.hours }),
        ...(form.agent !== 'all' && { agent: form.agent }),
        ...(form.from && { from: form.from }),
        ...(form.to && { to: form.to }),
        ...(form.per_page !== '10' && { per_page: form.per_page }),
        ...(page && page > 1 && { page }),
    };
}

function setPerPage(perPage: number) {
    form.per_page = String(perPage);
    applyFilters();
}

// The outcomes list has its own paginator (outcomes_page); keep the calls page and filters.
function goToOutcomesPage(outcomesPage: number) {
    router.get(
        props.calls.path,
        {
            ...buildQuery(props.calls.current_page),
            ...(outcomesPage > 1 && { outcomes_page: outcomesPage }),
        },
        { preserveState: true, preserveScroll: true, replace: true },
    );
}

function applyFilters(page?: number) {
    router.get(props.calls.path, buildQuery(page), {
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
}

// Debounce typing in the search box; other filters apply immediately
let timer: ReturnType<typeof setTimeout>;
watch(
    () => form.search,
    () => {
        clearTimeout(timer);
        timer = setTimeout(() => applyFilters(), 400);
    },
);
watch(
    () => [form.status, form.direction, form.hours, form.agent, form.from, form.to],
    () => applyFilters(),
);

function resetFilters() {
    clearTimeout(timer);
    form.search = '';
    form.status = 'all';
    form.direction = 'all';
    form.hours = 'all';
    form.agent = 'all';
    form.from = '';
    form.to = '';
    form.per_page = '10';
    // watchers fire and send the cleared query
}
</script>

<template>
    <Head title="Appels" />

    <div class="flex h-full flex-1 flex-col gap-4 overflow-x-auto p-4">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <Heading
                :title="t('Appels')"
                :description="t('L\'historique des appels')"
            />

            <div class="flex flex-wrap gap-2">
                <Button as-child variant="outline" size="sm">
                    <a
                        :href="exportCalls(teamSlug
                            ? { current_team: teamSlug }
                            : undefined, { query: buildQuery() }).url"
                    >
                        {{ t('Export CSV') }}
                    </a>
                </Button>
                <Button as-child variant="outline" size="sm">
                    <a
                        :href="exportCalls(teamSlug
                            ? { current_team: teamSlug }
                            : undefined, { query: { ...buildQuery(), format: 'xlsx' } }).url"
                    >
                        {{ t('Export XLSX') }}
                    </a>
                </Button>
            </div>
        </div>

        <Card>
            <CardContent class="flex flex-col gap-6">
                <!-- Filters -->
                <div
                    class="grid gap-4 sm:grid-cols-2 lg:items-end"
                    :class="
                        canViewTeam
                            ? 'lg:grid-cols-[2fr_1fr_1fr_1fr_1fr_1fr_1fr_auto]'
                            : 'lg:grid-cols-[2fr_1fr_1fr_1fr_1fr_1fr_auto]'
                    "
                >
                    <div class="grid gap-2">
                        <Label for="search">{{ t('Numéro') }}</Label>
                        <Input
                            id="search"
                            v-model="form.search"
                            type="search"
                            :placeholder="t('Rechercher un numéro…')"
                        />
                    </div>

                    <div class="grid gap-2">
                        <Label>{{ t('Statut') }}</Label>
                        <Select v-model="form.status">
                            <SelectTrigger class="w-full">
                                <SelectValue
                                    :placeholder="t('Tous les statuts')"
                                />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="all">
                                    {{ t('Tous les statuts') }}
                                </SelectItem>
                                <SelectItem
                                    v-for="s in statuses"
                                    :key="s.value"
                                    :value="s.value"
                                >
                                    {{ s.label }}
                                </SelectItem>
                            </SelectContent>
                        </Select>
                    </div>

                    <div class="grid gap-2">
                        <Label>{{ t('Direction') }}</Label>
                        <Select v-model="form.direction">
                            <SelectTrigger class="w-full">
                                <SelectValue :placeholder="t('Toutes')" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="all">{{ t('Toutes') }}</SelectItem>
                                <SelectItem
                                    v-for="d in directions"
                                    :key="d.value"
                                    :value="d.value"
                                >
                                    {{ d.label }}
                                </SelectItem>
                            </SelectContent>
                        </Select>
                    </div>

                    <div class="grid gap-2">
                        <Label>{{ t('Horaires') }}</Label>
                        <Select v-model="form.hours">
                            <SelectTrigger class="w-full">
                                <SelectValue :placeholder="t('Tous')" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="all">{{ t('Tous') }}</SelectItem>
                                <SelectItem value="open">{{ t("Heures d'ouverture") }}</SelectItem>
                                <SelectItem value="off">{{ t('Hors horaires') }}</SelectItem>
                            </SelectContent>
                        </Select>
                    </div>

                    <div v-if="canViewTeam" class="grid gap-2">
                        <Label>{{ t('Agent') }}</Label>
                        <Select v-model="form.agent">
                            <SelectTrigger class="w-full">
                                <SelectValue
                                    :placeholder="t('Tous les agents')"
                                />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="all">
                                    {{ t('Tous les agents') }}
                                </SelectItem>
                                <SelectItem
                                    v-for="a in agents"
                                    :key="a.extension"
                                    :value="a.extension"
                                >
                                    {{ a.name }} ({{ a.extension }})
                                </SelectItem>
                            </SelectContent>
                        </Select>
                    </div>

                    <div class="grid gap-2">
                        <Label for="from">{{ t('Du') }}</Label>
                        <Input id="from" v-model="form.from" type="date" />
                    </div>

                    <div class="grid gap-2">
                        <Label for="to">{{ t('Au') }}</Label>
                        <Input id="to" v-model="form.to" type="date" />
                    </div>

                    <Button
                        variant="outline"
                        :disabled="!hasFilters"
                        @click="resetFilters"
                    >
                        {{ t('Réinitialiser') }}
                    </Button>
                </div>

                <!-- Table -->
                <div class="rounded-md border">
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>{{ t('Date') }}</TableHead>
                                <TableHead v-if="canViewTeam">{{
                                    t('Agent')
                                }}</TableHead>
                                <TableHead>{{ t('Numéro') }}</TableHead>
                                <TableHead>{{ t('DMC') }}</TableHead>
                                <TableHead>{{ t('DMT') }}</TableHead>
                                <TableHead>{{ t('Statut') }}</TableHead>
                                <TableHead v-if="hasRecordings">{{
                                    t('Enregistrement')
                                }}</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            <TableRow
                                v-for="call in calls.data"
                                :key="call.uniqueid"
                            >
                                <TableCell class="font-medium">
                                    {{ formatDateTime(call.start) }}
                                </TableCell>
                                <TableCell v-if="canViewTeam">
                                    {{ call.agent_name ?? call.agent ?? '—' }}
                                </TableCell>
                                <TableCell>
                                    <div class="flex items-center gap-2">
                                        <span>{{ call.number ?? call.src }}</span>
                                        <Badge
                                            v-if="call.direction === 'internal' || call.internal"
                                            variant="secondary"
                                            class="font-normal"
                                            >{{ t('Interne') }}</Badge
                                        >
                                        <Badge
                                            v-else-if="call.direction === 'outgoing'"
                                            variant="outline"
                                            class="font-normal"
                                            >{{ t('Sortant') }}</Badge
                                        >
                                        <Badge
                                            v-else-if="call.direction === 'incoming'"
                                            variant="outline"
                                            class="font-normal"
                                            >{{ t('Entrant') }}</Badge
                                        >
                                    </div>
                                </TableCell>
                                <TableCell>
                                    {{ formatDuration(call.billsec) }}
                                </TableCell>
                                <TableCell>
                                    {{ formatDuration(call.duration) }}
                                </TableCell>
                                <TableCell>
                                    <StatusLight
                                        :variant="dispositionVariant(call)"
                                        >{{
                                            dispositionLabel(call)
                                        }}</StatusLight
                                    >
                                </TableCell>
                                <TableCell v-if="hasRecordings">
                                    <RecordingPlayer
                                        v-if="call.recording"
                                        :url="call.recording.url"
                                        :duration="call.recording.duration"
                                        :open="playing === call.uniqueid"
                                        @play="playing = call.uniqueid"
                                    />
                                    <span v-else class="text-muted-foreground"
                                        >—</span
                                    >
                                </TableCell>
                            </TableRow>

                            <TableRow v-if="calls.data.length === 0">
                                <TableCell
                                    :colspan="
                                        (canViewTeam ? 6 : 5) +
                                        (hasRecordings ? 1 : 0)
                                    "
                                    class="h-24 text-center text-muted-foreground"
                                >
                                    {{
                                        t(
                                            'Aucun appel ne correspond à ces critères.',
                                        )
                                    }}
                                </TableCell>
                            </TableRow>
                        </TableBody>
                    </Table>
                </div>

                <!-- Footer: counter + pagination -->
                <PaginationBar
                    :pagination="calls"
                    :item-label="t('appels')"
                    @update:page="applyFilters"
                    @update:per-page="setPerPage"
                />
            </CardContent>
        </Card>

        <Card>
            <CardHeader>
                <CardTitle>{{ t("Mes résultats d'appels") }}</CardTitle>
                <CardDescription>
                    {{
                        t(
                            'Les résultats saisis après chaque appel (50 derniers).',
                        )
                    }}
                </CardDescription>
            </CardHeader>
            <CardContent>
                <p
                    v-if="outcomes.data.length === 0"
                    class="text-sm text-muted-foreground"
                >
                    {{
                        t(
                            'Aucun résultat pour le moment — il apparaîtra ici après votre prochain appel.',
                        )
                    }}
                </p>
                <Table v-else>
                    <TableHeader>
                        <TableRow>
                            <TableHead>{{ t('Numéro') }}</TableHead>
                            <TableHead>{{ t('Sens') }}</TableHead>
                            <TableHead>{{ t('Date') }}</TableHead>
                            <TableHead>{{ t('Durée') }}</TableHead>
                            <TableHead>{{ t('Résultat') }}</TableHead>
                            <TableHead>{{ t('Notes') }}</TableHead>
                            <TableHead class="w-28 text-right">{{
                                t('Actions')
                            }}</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <template
                            v-for="outcome in outcomes.data"
                            :key="outcome.id"
                        >
                            <TableRow>
                                <TableCell class="font-mono text-xs">{{
                                    outcome.caller
                                }}</TableCell>
                                <TableCell class="text-xs">
                                    {{
                                        outcome.direction === 'inbound'
                                            ? 'Entrant'
                                            : 'Sortant'
                                    }}
                                </TableCell>
                                <TableCell class="text-xs">
                                    {{
                                        new Date(
                                            outcome.started_at,
                                        ).toLocaleString(intlLocale())
                                    }}
                                </TableCell>
                                <TableCell class="font-mono text-xs">
                                    {{ formatDuration(outcome.duration) }}
                                </TableCell>
                                <TableCell>
                                    <span
                                        class="rounded-full border px-2 py-0.5 text-xs font-medium"
                                        :class="
                                            outcomeStyles[outcome.outcome] ??
                                            outcomeStyles.other
                                        "
                                    >
                                        {{
                                            outcomeLabels[outcome.outcome] ??
                                            outcome.outcome
                                        }}
                                    </span>
                                </TableCell>
                                <TableCell
                                    class="max-w-56 truncate text-xs text-muted-foreground"
                                >
                                    {{ outcome.notes ?? '–' }}
                                </TableCell>
                                <TableCell class="space-x-2 text-right">
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        @click="startEdit(outcome)"
                                    >
                                        {{ t('Modifier') }}
                                    </Button>
                                </TableCell>
                            </TableRow>
                            <TableRow v-if="editingId === outcome.id">
                                <TableCell colspan="7">
                                    <div
                                        class="flex flex-wrap items-end gap-3 py-2"
                                    >
                                        <div class="grid gap-1.5">
                                            <Label
                                                :for="`outcome-${outcome.id}`"
                                                >{{ t('Résultat') }}</Label
                                            >
                                            <SelectField
                                                :id="`outcome-${outcome.id}`"
                                                v-model="editForm.outcome"
                                                :options="outcomeOptions"
                                                class="w-56"
                                            />
                                        </div>
                                        <div
                                            class="grid min-w-64 flex-1 gap-1.5"
                                        >
                                            <Label
                                                :for="`notes-${outcome.id}`"
                                                >{{ t('Notes') }}</Label
                                            >
                                            <Input
                                                :id="`notes-${outcome.id}`"
                                                v-model="editForm.notes"
                                            />
                                        </div>
                                        <Button
                                            size="sm"
                                            @click="saveEdit(outcome.id)"
                                        >
                                            {{ t('Enregistrer') }}
                                        </Button>
                                        <Button
                                            size="sm"
                                            variant="outline"
                                            @click="editingId = null"
                                        >
                                            {{ t('Annuler') }}
                                        </Button>
                                    </div>
                                </TableCell>
                            </TableRow>
                        </template>
                    </TableBody>
                </Table>

                <PaginationBar
                    :pagination="outcomes"
                    :item-label="t('codifications')"
                    @update:page="goToOutcomesPage"
                    @update:per-page="setPerPage"
                />
            </CardContent>
        </Card>
    </div>
</template>
