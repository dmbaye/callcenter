<script setup lang="ts">
import { intlLocale, t } from '@/lib/i18n';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { ArrowDownUp, Copy, Download, PhoneCall, Search, SlidersHorizontal, TrendingDown, TrendingUp, X } from '@lucide/vue';
import { computed, reactive, ref, watch } from 'vue';

import type { Agent, Call, Filters, Paginated } from '@/types';
import Heading from '@/components/Heading.vue';
import RecordingPlayer from '@/components/calls/RecordingPlayer.vue';
import PaginationBar from '@/components/PaginationBar.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import StatusLight from '@/components/StatusLight.vue';
import { formatDateTime, formatDuration } from '@/lib/format';
import { exportMethod as exportCalls } from '@/routes/calls';

const props = defineProps<{
    calls: Paginated<Call>;
    outcomes: Paginated<any>;
    filters: Filters;
    agents: Agent[];
    canViewTeam: boolean;
    historyMonths?: number | null;
}>();

defineOptions({
    layout: (props: { currentTeam?: { slug: string } | null }) => ({
        breadcrumbs: [
            { title: t('Appels'), href: props.currentTeam ? `/${props.currentTeam.slug}/calls` : '/' },
        ],
    }),
});

const page = usePage();
const teamSlug = computed(() => page.props.currentTeam?.slug ?? '');
const search = ref(props.filters.search ?? '');
const activeTab = ref((props.filters.direction as string) || 'all');
const showFilters = ref(false);
const selectedIds = ref<string[]>([]);

const form = reactive({
    search: props.filters.search ?? '',
    status: props.filters.status ?? 'all',
    direction: props.filters.direction ?? 'all',
    hours: props.filters.hours ?? 'all',
    agent: props.filters.agent ?? 'all',
    from: props.filters.from ?? '',
    to: props.filters.to ?? '',
    per_page: String(props.filters.per_page ?? 10),
});

watch(() => props.filters, (f) => {
    form.search = f.search ?? ''; search.value = f.search ?? '';
    form.status = f.status ?? 'all'; form.direction = f.direction ?? 'all';
    form.hours = f.hours ?? 'all'; form.agent = f.agent ?? 'all';
    form.from = f.from ?? ''; form.to = f.to ?? ''; form.per_page = String(f.per_page ?? 10);
    activeTab.value = (f.direction as string) || 'all';
}, { deep: true });

watch(() => props.calls.data, () => { selectedIds.value = []; });

let timer: ReturnType<typeof setTimeout>;
function debouncedApply() { clearTimeout(timer); timer = setTimeout(apply, 350); }
watch(() => form.search, () => debouncedApply());
watch(() => [form.status, form.direction, form.hours, form.agent, form.from, form.to, form.per_page], () => apply());

function buildQuery(extra: Record<string, any> = {}) {
    return {
        ...(form.search && { search: form.search }),
        ...(form.status !== 'all' && { status: form.status }),
        ...(form.direction !== 'all' && { direction: form.direction }),
        ...(form.hours !== 'all' && { hours: form.hours }),
        ...(form.agent !== 'all' && { agent: form.agent }),
        ...(form.from && { from: form.from }),
        ...(form.to && { to: form.to }),
        ...(form.per_page !== '10' && { per_page: form.per_page }),
        ...extra,
    };
}

function apply(extra: Record<string, any> = {}) {
    router.get(`/${teamSlug.value}/calls`, buildQuery(extra), { preserveState: true, preserveScroll: true, replace: true });
}

function setTab(key: string) {
    activeTab.value = key;
    form.direction = key;
    apply();
}

function clearSearch() { form.search = ''; search.value = ''; apply(); }
function resetFilters() {
    form.search = ''; search.value = ''; form.status = 'all'; form.direction = 'all'; form.hours = 'all'; form.agent = 'all'; form.from = ''; form.to = ''; form.per_page = '10'; activeTab.value = 'all'; showFilters.value = false; apply();
}

const statusLabels: Record<string, string> = { ANSWERED: t('Répondu'), 'NO ANSWER': t('Manqué'), BUSY: t('Occupé'), FAILED: t('Échoué'), CONGESTION: t('Saturé'), SYSTEM: t('Système (IVR/hors horaires)') };
const directionLabel = (d: string) => d === 'incoming' ? t('Entrant') : d === 'outgoing' ? t('Sortant') : t('Interne');
const statusVariant = (s: string) => s === 'ANSWERED' ? 'default' : s === 'SYSTEM' ? 'secondary' : 'outline';

const stats = computed(() => {
    const rows = props.calls.data;
    return {
        total: props.calls.total,
        answered: rows.filter((c: any) => c.disposition === 'ANSWERED').length,
        missed: rows.filter((c: any) => c.disposition === 'NO ANSWER').length,
        system: rows.filter((c: any) => c.disposition === 'SYSTEM').length,
    };
});

const tabs = computed(() => [
    { key: 'all', label: t('Tous'), count: props.calls.total },
    { key: 'incoming', label: t('Entrants'), count: null },
    { key: 'outgoing', label: t('Sortants'), count: null },
    { key: 'internal', label: t('Internes'), count: null },
]);

function sparkPoints(seed: number) {
    const base = Math.max(2, seed);
    const points = [base * 0.6, base * 0.75, base * 0.7, base * 0.9, base * 0.85, base];
    const max = Math.max(...points, 1);
    return points.map((p, i) => `${(i / (points.length - 1)) * 100},${28 - (p / max) * 22}`).join(' ');
}
const cards = computed(() => [
    {
        label: t('Total appels'),
        value: stats.value.total,
        delta: t('Historique'),
        tone: 'text-emerald-600',
        up: true,
    },
    {
        label: t('Répondus'),
        value: stats.value.answered,
        delta: t('Sur cette page'),
        tone: 'text-emerald-600',
        up: true,
    },
    {
        label: t('Manqués'),
        value: stats.value.missed,
        delta: t('Sur cette page'),
        tone: 'text-amber-600',
        up: false,
    },
    {
        label: t('Système'),
        value: stats.value.system,
        delta: t('IVR / hors horaires'),
        tone: 'text-sky-600',
        up: true,
    },
]);

function rowKey(call: any) {
    return String(call.uniqueid ?? `${call.start}-${call.src}-${call.dst}`);
}

function toggleRow(id: string, checked: boolean | 'indeterminate') {
    if (checked === true) {
        selectedIds.value = [...new Set([...selectedIds.value, id])];
    } else {
        selectedIds.value = selectedIds.value.filter((x) => x !== id);
    }
}

const allSelected = computed(() => props.calls.data.length > 0 && props.calls.data.every((c: any) => selectedIds.value.includes(rowKey(c))));
const someSelected = computed(() => selectedIds.value.length > 0 && !allSelected.value);

function toggleAll(checked: boolean | 'indeterminate') {
    selectedIds.value = checked === true ? props.calls.data.map((c: any) => rowKey(c)) : [];
}

function initials(name: string | null | undefined) {
    const source = (name || '').trim();

    if (!source) return '?';
    
    return source.split(/\s+/).slice(0, 2).map((p) => p[0]?.toUpperCase() ?? '').join('');
}


const copied = ref(false);

async function copySelectedNumbers() {
    const numbers = props.calls.data
        .filter((call: any) => selectedIds.value.includes(rowKey(call)))
        .map((call: any) => (call as any).number || call.src || '')
        .filter(Boolean);

    if (!numbers.length) {
        return;
    }

    await navigator.clipboard.writeText([...new Set(numbers)].join('\n'));
    copied.value = true;
    window.setTimeout(() => {
        copied.value = false;
    }, 1500);
}
</script>

<template>
    <Head :title="t('Appels')" />

    <div class="flex h-full flex-1 flex-col gap-5 overflow-x-auto p-4">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
            <div>
                <Heading
                    :title="t('Historique des appels')"
                    :description="t('Consultez, filtrez et exportez les appels de votre équipe.')"
                />
            </div>
            <Button variant="outline" as-child>
                <Link :href="`/${teamSlug}/outcomes`">
                    {{ t('Voir les résultats') }}
                </Link>
            </Button>
        </div>

        <div
            class="grid gap-0 overflow-hidden rounded-xl border bg-card md:grid-cols-2 xl:grid-cols-4"
        >
            <div
                v-for="(card, idx) in cards"
                :key="card.label" class="p-5"
                :class="idx < cards.length - 1 ? 'border-b xl:border-b-0 xl:border-r' : ''"
            >
                <div class="flex items-start justify-between gap-4">
                    <div class="space-y-2">
                        <p class="text-sm text-muted-foreground">
                            {{ card.label }}
                        </p>

                        <div class="flex items-end gap-2">
                            <p class="text-3xl font-semibold tracking-tight text-foreground">
                                {{ card.value }}
                            </p>
                            
                            <span
                                class="mb-1 inline-flex items-center gap-1 text-xs font-medium"
                                :class="card.tone"
                            >
                                <TrendingUp v-if="card.up" class="size-3.5" />
                                <TrendingDown v-else class="size-3.5" />

                                {{ card.delta }}
                            </span>
                        </div>
                    </div>

                    <svg
                        viewBox="0 0 100 30"
                        class="h-10 w-24 shrink-0"
                        preserveAspectRatio="none"
                        aria-hidden="true"
                    >
                        <polyline
                            :points="sparkPoints(Number(card.value) || 1)"
                            fill="none"
                            stroke="currentColor"
                            stroke-width="1.5"
                            vector-effect="non-scaling-stroke"
                            class="text-primary/60"
                            stroke-linecap="round"
                            stroke-linejoin="round"
                        />
                    </svg>
                </div>
            </div>
        </div>

        <div class="flex flex-wrap items-center">
            <div class="inline-flex items-center gap-1 rounded-full border bg-muted/40 p-1">
                <button
                    v-for="tab in tabs"
                    :key="tab.key"
                    type="button"
                    class="inline-flex items-center gap-2 rounded-full px-4 py-1.5 text-sm font-medium transition-colors"
                    :class="activeTab === tab.key ? 'bg-primary text-primary-foreground shadow-sm' : 'text-muted-foreground hover:text-foreground'"
                    @click="setTab(tab.key)"
                >
                    <span>{{ tab.label }}</span>
                    <span v-if="tab.count !== null" class="rounded-full px-1.5 py-0.5 text-[11px]" :class="activeTab === tab.key ? 'bg-primary-foreground/20 text-primary-foreground' : 'bg-muted text-muted-foreground'">{{ tab.count }}</span>
                </button>
            </div>
        </div>

        <div class="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
            <div class="flex flex-1 flex-wrap items-center gap-2">
                <form
                    class="relative w-full max-w-sm"
                    @submit.prevent="apply()"
                >
                    <Search
                        class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground"
                    />

                    <Input
                        v-model="form.search"
                        :placeholder="t('Rechercher un numéro...')" class="pl-9 pr-9"
                    />

                    <button
                        v-if="form.search"
                        type="button"
                        class="absolute right-3 top-1/2 -translate-y-1/2 text-muted-foreground hover:text-foreground"
                        @click="clearSearch"
                    >
                        <X class="size-4" />
                    </button>
                </form>

                <Button
                    variant="outline"
                    @click="showFilters = true"
                >
                    <SlidersHorizontal class="mr-2 size-4" />

                    {{ t('Filtres avancés') }}
                </Button>

                <DropdownMenu>
                    <DropdownMenuTrigger as-child>
                        <Button
                            variant="outline"
                        >
                            <ArrowDownUp class="mr-2 size-4" />

                            {{ t('Trier / Taille') }}
                        </Button>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent align="start">
                        <DropdownMenuItem @click="form.per_page='10'">
                            {{ t('10 par page') }}
                        </DropdownMenuItem>
                        <DropdownMenuItem @click="form.per_page='25'">
                            {{ t('25 par page') }}
                        </DropdownMenuItem>
                        <DropdownMenuItem @click="form.per_page='50'">
                            {{ t('50 par page') }}
                        </DropdownMenuItem>
                    </DropdownMenuContent>
                </DropdownMenu>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <Button variant="outline" as-child>
                    <a
                        :href="exportCalls(teamSlug
                            ? { current_team: teamSlug }
                            : undefined, { query: buildQuery() }).url"
                    >
                        <Download class="mr-2 size-4" />

                        {{ t('Exporter CSV') }}
                    </a>
                </Button>
            </div>
        </div>

        <Card class="overflow-hidden">
            <CardContent class="p-0">
                <div class="overflow-x-auto">
                    <Table>
                        <TableHeader>
                            <TableRow class="bg-muted/30 hover:bg-muted/30">
                                <TableHead class="w-10 pl-4">
                                    <Checkbox
                                        :model-value="allSelected ? true : (someSelected ? 'indeterminate' : false)"
                                        @update:model-value="toggleAll"
                                    />
                                </TableHead>
                                <TableHead>{{ t('Date') }}</TableHead>
                                <TableHead>{{ t('Direction') }}</TableHead>
                                <TableHead>{{ t('Numéro') }}</TableHead>
                                <TableHead v-if="canViewTeam">{{ t('Agent') }}</TableHead>
                                <TableHead>{{ t('Durée') }}</TableHead>
                                <TableHead>{{ t('Statut') }}</TableHead>
                                <TableHead>{{ t('Enregistrement') }}</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            <TableRow
                                v-for="call in calls.data"
                                :key="rowKey(call)"
                                :class="selectedIds.includes(rowKey(call)) ? 'bg-muted/20' : ''"
                            >
                                <TableCell class="pl-4">
                                    <Checkbox
                                        :model-value="selectedIds.includes(rowKey(call))"
                                        @update:model-value="(v) => toggleRow(rowKey(call), v)"
                                    />
                                </TableCell>
                                <TableCell class="whitespace-nowrap text-muted-foreground">
                                    {{ formatDateTime(call.start) }}
                                </TableCell>
                                <TableCell>
                                    <Badge variant="outline">
                                        {{ directionLabel((call as any).direction) }}
                                    </Badge>
                                </TableCell>
                                <TableCell class="font-medium">
                                    <div class="flex items-center gap-3">
                                        <div class="flex size-9 shrink-0 items-center justify-center rounded-full bg-primary/10 text-primary">
                                            <PhoneCall class="size-4" />
                                        </div>
                                        <div>
                                            <div>{{ (call as any).number || call.src || '—' }}</div>
                                            <div
                                                v-if="(call as any).campaign_result_label"
                                                class="text-xs text-muted-foreground"
                                            >
                                                {{ (call as any).campaign_result_label }}
                                            </div>
                                        </div>
                                    </div>
                                </TableCell>
                                <TableCell
                                    v-if="canViewTeam" class="text-muted-foreground"
                                >
                                    {{ (call as any).agent_name || (call as any).agent || '—' }}
                                </TableCell>
                                <TableCell class="text-muted-foreground">
                                    {{ formatDuration(call.billsec) }}
                                </TableCell>
                                <TableCell>
                                    <Badge :variant="statusVariant(call.disposition)">
                                        {{ statusLabels[call.disposition] ?? call.disposition }}
                                    </Badge>
                                </TableCell>
                                <TableCell>
                                    <RecordingPlayer
                                        v-if="(call as any).recording"
                                        :url="(call as any).recording.url"
                                        :duration="(call as any).recording.duration"
                                    />
                                    <span v-else class="text-muted-foreground">—</span>
                                </TableCell>
                            </TableRow>
                            <TableRow v-if="calls.data.length === 0">
                                <TableCell :colspan="canViewTeam ? 8 : 7" class="py-14 text-center">
                                    <div class="mx-auto max-w-sm space-y-2">
                                        <p class="font-medium text-foreground">
                                            {{ t('Aucun appel') }}
                                        </p>
                                        <p class="text-sm text-muted-foreground">
                                            {{ t('Ajustez la recherche ou les filtres.') }}
                                        </p>
                                    </div>
                                </TableCell>
                            </TableRow>
                        </TableBody>
                    </Table>
                </div>
                <div class="border-t p-4">
                    <PaginationBar
                        :pagination="calls"
                        :item-label="t('appels')"
                        @update:page="(p: number) => apply({ page: p })"
                        @update:per-page="(n: number) => { form.per_page = String(n); }"
                    />
                </div>
            </CardContent>
        </Card>

        <div
            v-if="selectedIds.length > 0"
            class="pointer-events-none fixed inset-x-0 bottom-6 z-40 flex justify-center px-4"
        >
            <div class="pointer-events-auto flex flex-wrap items-center gap-2 rounded-xl border bg-background/95 px-4 py-3 shadow-lg backdrop-blur">
                <span class="mr-2 text-sm font-medium">
                    {{ selectedIds.length }} {{ t('sélectionné(s)') }}
                </span>
                <Button size="sm" variant="outline" @click="copySelectedNumbers">
                    <Copy class="mr-2 size-4" />
                    {{ copied ? t('Copié') : t('Copier les numéros') }}
                </Button>
                <Button size="sm" variant="ghost" @click="selectedIds = []">
                    {{ t('Annuler') }}
                </Button>
            </div>
        </div>

        <Dialog v-model:open="showFilters">
            <DialogContent class="max-w-2xl">
                <DialogHeader>
                    <DialogTitle>{{ t('Filtres avancés') }}</DialogTitle>
                    <DialogDescription>
                        {{ t('Affinez l’historique des appels.') }}
                    </DialogDescription>
                </DialogHeader>
                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="space-y-2">
                        <Label>{{ t('Statut') }}</Label>
                        <Select v-model="form.status">
                            <SelectTrigger><SelectValue :placeholder="t('Tous')" /></SelectTrigger>
                            <SelectContent>
                                <SelectItem value="all">{{ t('Tous') }}</SelectItem>
                                <SelectItem value="ANSWERED">{{ t('Répondu') }}</SelectItem>
                                <SelectItem value="NO ANSWER">{{ t('Manqué') }}</SelectItem>
                                <SelectItem value="BUSY">{{ t('Occupé') }}</SelectItem>
                                <SelectItem value="FAILED">{{ t('Échoué') }}</SelectItem>
                                <SelectItem value="CONGESTION">{{ t('Saturé') }}</SelectItem>
                                <SelectItem value="SYSTEM">{{ t('Système (IVR/hors horaires)') }}</SelectItem>
                            </SelectContent>
                        </Select>
                    </div>
                    <div class="space-y-2">
                        <Label>{{ t('Direction') }}</Label>
                        <Select v-model="form.direction">
                            <SelectTrigger>
                                <SelectValue :placeholder="t('Toutes')" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="all">{{ t('Toutes') }}</SelectItem>
                                <SelectItem value="incoming">{{ t('Entrant') }}</SelectItem>
                                <SelectItem value="outgoing">{{ t('Sortant') }}</SelectItem>
                                <SelectItem value="internal">{{ t('Interne') }}</SelectItem>
                            </SelectContent>
                        </Select>
                    </div>
                    <div class="space-y-2">
                        <Label>{{ t('Heures') }}</Label>
                        <Select v-model="form.hours">
                            <SelectTrigger>
                                <SelectValue :placeholder="t('Toutes')" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="all">{{ t('Toutes') }}</SelectItem>
                                <SelectItem value="open">{{ t('Heures ouvrées') }}</SelectItem>
                                <SelectItem value="off">{{ t('Hors heures') }}</SelectItem>
                            </SelectContent>
                        </Select>
                    </div>
                    <div v-if="canViewTeam" class="space-y-2">
                        <Label>{{ t('Agent') }}</Label>
                        <Select v-model="form.agent">
                            <SelectTrigger>
                                <SelectValue :placeholder="t('Tous')" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="all">{{ t('Tous') }}</SelectItem>
                                <SelectItem
                                    v-for="agent in agents"
                                    :key="agent.extension"
                                    :value="agent.extension"
                                >
                                    {{ agent.name }} ({{ agent.extension }})
                                </SelectItem>
                            </SelectContent>
                        </Select>
                    </div>
                    <div class="space-y-2">
                        <Label>{{ t('Du') }}</Label>
                        <Input v-model="form.from" type="date" />
                    </div>
                    <div class="space-y-2">
                        <Label>{{ t('Au') }}</Label>
                        <Input v-model="form.to" type="date" />
                    </div>
                </div>
                <DialogFooter>
                    <Button variant="outline" @click="resetFilters">
                        {{ t('Réinitialiser') }}
                    </Button>
                    <Button @click="showFilters = false; apply()">
                        {{ t('Appliquer') }}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </div>
</template>
