<script setup lang="ts">
import { t } from '@/lib/i18n';
import { Head, router, usePage } from '@inertiajs/vue3';
import { Download, Ellipsis, Search, SlidersHorizontal, TrendingDown, TrendingUp, X } from '@lucide/vue';
import { computed, reactive, ref, watch } from 'vue';
import Heading from '@/components/Heading.vue';
import PaginationBar from '@/components/PaginationBar.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { formatDateTime, formatDuration } from '@/lib/format';
import ConfirmDialog from '@/components/ConfirmDialog.vue';

type Outcome = {
    id: number;
    caller: string;
    direction: string;
    started_at: string;
    ended_at?: string | null;
    duration?: number | null;
    outcome: string;
    notes?: string | null;
    user_name?: string | null;
    user_id?: number;
};

const props = defineProps<{
    outcomes: {
        data: Outcome[];
        links: { url: string | null; label: string; active: boolean }[];
        current_page: number; last_page: number; per_page: number; total: number; from: number | null; to: number | null;
    };
    filters: { search?: string; outcome?: string; direction?: string; per_page?: number | string };
    outcomeOptions: { value: string; label: string }[];
    canViewTeam?: boolean;
}>();

defineOptions({
    layout: (props: { currentTeam?: { slug: string } | null }) => ({
        breadcrumbs: [
            { title: t('Appels'), href: props.currentTeam ? `/${props.currentTeam.slug}/calls` : '/' },
            { title: t('Résultats'), href: props.currentTeam ? `/${props.currentTeam.slug}/outcomes` : '/' },
        ],
    }),
});

const page = usePage();
const teamSlug = computed(() => page.props.currentTeam?.slug ?? '');
const currentUserId = computed(() => (page.props.auth as any)?.user?.id);

const form = reactive({
    search: props.filters.search ?? '',
    outcome: props.filters.outcome ?? 'all',
    direction: props.filters.direction ?? 'all',
    per_page: String(props.filters.per_page ?? 10),
});
const showFilters = ref(false);
const selectedIds = ref<number[]>([]);
const editing = ref<Outcome | null>(null);
const editForm = reactive({ outcome: '', notes: '' });

watch(() => props.filters, (f) => {
    form.search = f.search ?? ''; form.outcome = f.outcome ?? 'all'; form.direction = f.direction ?? 'all'; form.per_page = String(f.per_page ?? 10);
}, { deep: true });
watch(() => props.outcomes.data, () => { selectedIds.value = []; });

let timer: ReturnType<typeof setTimeout>;
watch(() => form.search, () => { clearTimeout(timer); timer = setTimeout(apply, 350); });
watch(() => [form.outcome, form.direction, form.per_page], () => apply());

function query(extra: Record<string, any> = {}) {
    return {
        ...(form.search && { search: form.search }),
        ...(form.outcome !== 'all' && { outcome: form.outcome }),
        ...(form.direction !== 'all' && { direction: form.direction }),
        ...(form.per_page !== '10' && { per_page: form.per_page }),
        ...extra,
    };
}
function apply(extra: Record<string, any> = {}) {
    router.get(`/${teamSlug.value}/outcomes`, query(extra), { preserveState: true, preserveScroll: true, replace: true });
}
function resetFilters() { form.search = ''; form.outcome = 'all'; form.direction = 'all'; form.per_page = '10'; showFilters.value = false; apply(); }
function clearSearch() { form.search = ''; apply(); }

function exportOutcomes(format: 'csv' | 'xlsx') {
    const params = new URLSearchParams();
    const q = query();
    Object.entries(q).forEach(([k, v]) => { if (v !== undefined && v !== null && v !== '') params.set(k, String(v)); });
    params.set('format', format);
    window.location.href = `/${teamSlug.value}/outcomes/export?${params.toString()}`;
}

const activeTab = computed(() => form.direction);
function setTab(key: string) { form.direction = key; apply(); }

const tabs = computed(() => [
    { key: 'all', label: t('Tous'), count: props.outcomes.total },
    { key: 'inbound', label: t('Entrants'), count: null },
    { key: 'outbound', label: t('Sortants'), count: null },
]);

function directionLabel(d: string) { return d === 'inbound' ? t('Entrant') : d === 'outbound' ? t('Sortant') : d; }
function outcomeLabel(value: string) { return props.outcomeOptions.find((o) => o.value === value)?.label ?? value; }

const stats = computed(() => {
    const rows = props.outcomes.data;
    return {
        total: props.outcomes.total,
        inbound: rows.filter((r) => r.direction === 'inbound').length,
        outbound: rows.filter((r) => r.direction === 'outbound').length,
        noted: rows.filter((r) => (r.notes || '').trim() !== '').length,
    };
});
function sparkPoints(seed: number) {
    const base = Math.max(2, seed);
    const points = [base * 0.6, base * 0.75, base * 0.7, base * 0.9, base * 0.85, base];
    const max = Math.max(...points, 1);
    return points.map((p, i) => `${(i / (points.length - 1)) * 100},${28 - (p / max) * 22}`).join(' ');
}
const cards = computed(() => [
    { label: t('Total résultats'), value: stats.value.total, delta: t('Tous les résultats'), tone: 'text-emerald-600', up: true },
    { label: t('Entrants (page)'), value: stats.value.inbound, delta: t('Sur cette page'), tone: 'text-sky-600', up: true },
    { label: t('Sortants (page)'), value: stats.value.outbound, delta: t('Sur cette page'), tone: 'text-violet-600', up: true },
    { label: t('Avec note (page)'), value: stats.value.noted, delta: t('Sur cette page'), tone: 'text-amber-600', up: false },
]);

function rowKey(o: Outcome) { return o.id; }
function toggleRow(id: number, checked: boolean | 'indeterminate') {
    if (checked === true) selectedIds.value = [...new Set([...selectedIds.value, id])];
    else selectedIds.value = selectedIds.value.filter((x) => x !== id);
}
const allSelected = computed(() => props.outcomes.data.length > 0 && props.outcomes.data.every((r) => selectedIds.value.includes(r.id)));
const someSelected = computed(() => selectedIds.value.length > 0 && !allSelected.value);
function toggleAll(checked: boolean | 'indeterminate') { selectedIds.value = checked === true ? props.outcomes.data.map((r) => r.id) : []; }

function openEdit(o: Outcome) { editing.value = o; editForm.outcome = o.outcome; editForm.notes = o.notes ?? ''; }
function saveEdit() {
    if (!editing.value) return;
    router.put(`/${teamSlug.value}/call-outcomes/${editing.value.id}`, { outcome: editForm.outcome, notes: editForm.notes || null }, { preserveScroll: true, onSuccess: () => { editing.value = null; } });
}
const outcomeToDelete = ref<number | null>(null);
function destroyOutcome(id: number) {
    outcomeToDelete.value = id;
}
function confirmDestroyOutcome() {
    if (outcomeToDelete.value === null) return;
    router.delete(`/${teamSlug.value}/call-outcomes/${outcomeToDelete.value}`, {
        preserveScroll: true,
        onFinish: () => { outcomeToDelete.value = null; },
    });
}
function initials(value: string | null | undefined) {
    const source = (value || '').trim();
    if (!source) return '#';
    return source.slice(-2);
}
</script>

<template>
    <Head :title="t('Résultats d\'appel')" />

    <div class="flex h-full flex-1 flex-col gap-5 overflow-x-auto p-4">
        <div>
            <Heading :title="t('Résultats d\'appel')" :description="t('Consultez et gérez les résultats enregistrés après les appels.')" />
        </div>

        <div class="grid gap-0 overflow-hidden rounded-xl border bg-card md:grid-cols-2 xl:grid-cols-4">
            <div v-for="(card, idx) in cards" :key="card.label" class="p-5" :class="idx < cards.length - 1 ? 'border-b xl:border-b-0 xl:border-r' : ''">
                <div class="flex items-start justify-between gap-4">
                    <div class="space-y-2">
                        <p class="text-sm text-muted-foreground">{{ card.label }}</p>
                        <div class="space-y-1">
                            <p class="text-3xl font-semibold tracking-tight text-foreground">{{ card.value }}</p>
                            <span class="inline-flex items-center gap-1 text-xs font-medium" :class="card.tone">
                                <TrendingUp v-if="card.up" class="size-3.5 shrink-0" />
                                <TrendingDown v-else class="size-3.5 shrink-0" />
                                <span class="leading-snug">{{ card.delta }}</span>
                            </span>
                        </div>
                    </div>
                    <svg viewBox="0 0 100 30" class="h-10 w-24 shrink-0" preserveAspectRatio="none" aria-hidden="true">
                        <polyline :points="sparkPoints(Number(card.value) || 1)" fill="none" stroke="currentColor" stroke-width="1.5" vector-effect="non-scaling-stroke" class="text-primary/60" stroke-linecap="round" stroke-linejoin="round" />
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
                <form class="relative w-full max-w-sm" @submit.prevent="apply()">
                    <Search class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" />
                    <Input v-model="form.search" :placeholder="t('Rechercher numéro ou note...')" class="pl-9 pr-9" />
                    <button v-if="form.search" type="button" class="absolute right-3 top-1/2 -translate-y-1/2 text-muted-foreground hover:text-foreground" @click="clearSearch"><X class="size-4" /></button>
                </form>
                <Button variant="outline" @click="showFilters = true"><SlidersHorizontal class="mr-2 size-4" />{{ t('Filtres avancés') }}</Button>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <Button variant="outline" @click="exportOutcomes('csv')"><Download class="mr-2 size-4" />{{ t('Exporter CSV') }}</Button>
                <Button variant="outline" @click="exportOutcomes('xlsx')"><Download class="mr-2 size-4" />{{ t('Exporter Excel') }}</Button>
            </div>
        </div>

        <Card class="overflow-hidden">
            <CardContent class="p-0">
                <div class="overflow-x-auto">
                    <Table>
                        <TableHeader>
                            <TableRow class="bg-muted/30 hover:bg-muted/30">
                                <TableHead class="w-10 pl-4"><Checkbox :model-value="allSelected ? true : (someSelected ? 'indeterminate' : false)" @update:model-value="toggleAll" /></TableHead>
                                <TableHead>{{ t('Contact') }}</TableHead>
                                <TableHead>{{ t('Agent') }}</TableHead>
                                <TableHead>{{ t('Direction') }}</TableHead>
                                <TableHead>{{ t('Résultat') }}</TableHead>
                                <TableHead>{{ t('Durée') }}</TableHead>
                                <TableHead>{{ t('Date') }}</TableHead>
                                <TableHead>{{ t('Note') }}</TableHead>
                                <TableHead class="w-16 pr-4 text-right">{{ t('Actions') }}</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            <TableRow v-for="o in outcomes.data" :key="o.id" :class="selectedIds.includes(o.id) ? 'bg-muted/20' : ''">
                                <TableCell class="pl-4"><Checkbox :model-value="selectedIds.includes(o.id)" @update:model-value="(v) => toggleRow(o.id, v)" /></TableCell>
                                <TableCell>
                                    <div class="flex items-center gap-3">
                                        <div class="flex size-9 shrink-0 items-center justify-center rounded-full bg-primary/10 text-xs font-semibold text-primary">{{ initials(o.caller) }}</div>
                                        <div class="font-medium">{{ o.caller || '—' }}</div>
                                    </div>
                                </TableCell>
                                <TableCell class="text-muted-foreground">{{ o.user_name || '—' }}</TableCell>
                                <TableCell><Badge variant="outline">{{ directionLabel(o.direction) }}</Badge></TableCell>
                                <TableCell><Badge variant="secondary">{{ outcomeLabel(o.outcome) }}</Badge></TableCell>
                                <TableCell class="text-muted-foreground">{{ formatDuration(o.duration ?? null) }}</TableCell>
                                <TableCell class="whitespace-nowrap text-muted-foreground">{{ formatDateTime(o.started_at) }}</TableCell>
                                <TableCell class="max-w-[260px] truncate text-muted-foreground">{{ o.notes || '—' }}</TableCell>
                                <TableCell class="pr-4 text-right">
                                    <DropdownMenu v-if="!canViewTeam || o.user_id === currentUserId">
                                        <DropdownMenuTrigger as-child><Button variant="ghost" size="icon" class="size-8"><Ellipsis class="size-4" /></Button></DropdownMenuTrigger>
                                        <DropdownMenuContent align="end">
                                            <DropdownMenuItem @click="openEdit(o)">{{ t('Modifier') }}</DropdownMenuItem>
                                            <DropdownMenuItem class="text-destructive focus:text-destructive" @click="destroyOutcome(o.id)">{{ t('Supprimer') }}</DropdownMenuItem>
                                        </DropdownMenuContent>
                                    </DropdownMenu>
                                    <span v-else class="text-muted-foreground">—</span>
                                </TableCell>
                            </TableRow>
                            <TableRow v-if="outcomes.data.length === 0">
                                <TableCell colspan="9" class="py-14 text-center">
                                    <div class="mx-auto max-w-sm space-y-2">
                                        <p class="font-medium text-foreground">{{ t('Aucun résultat') }}</p>
                                        <p class="text-sm text-muted-foreground">{{ t('Ajustez la recherche ou les filtres.') }}</p>
                                    </div>
                                </TableCell>
                            </TableRow>
                        </TableBody>
                    </Table>
                </div>
                <div class="border-t p-4">
                    <PaginationBar :pagination="outcomes" :item-label="t('résultats')" @update:page="(p: number) => apply({ page: p })" @update:per-page="(n: number) => { form.per_page = String(n); }" />
                </div>
            </CardContent>
        </Card>

        <div v-if="selectedIds.length > 0" class="pointer-events-none fixed inset-x-0 bottom-6 z-40 flex justify-center px-4">
            <div class="pointer-events-auto flex flex-wrap items-center gap-2 rounded-xl border bg-background/95 px-4 py-3 shadow-lg backdrop-blur">
                <span class="mr-2 text-sm font-medium">{{ selectedIds.length }} {{ t('sélectionné(s)') }}</span>
                <Button size="sm" variant="ghost" @click="selectedIds = []">{{ t('Annuler') }}</Button>
            </div>
        </div>

        <Dialog v-model:open="showFilters">
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>{{ t('Filtres avancés') }}</DialogTitle>
                    <DialogDescription>{{ t('Affinez les résultats d’appel.') }}</DialogDescription>
                </DialogHeader>
                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="space-y-2">
                        <Label>{{ t('Résultat') }}</Label>
                        <Select v-model="form.outcome">
                            <SelectTrigger><SelectValue :placeholder="t('Tous')" /></SelectTrigger>
                            <SelectContent>
                                <SelectItem value="all">{{ t('Tous') }}</SelectItem>
                                <SelectItem v-for="opt in outcomeOptions" :key="opt.value" :value="opt.value">{{ opt.label }}</SelectItem>
                            </SelectContent>
                        </Select>
                    </div>
                    <div class="space-y-2">
                        <Label>{{ t('Direction') }}</Label>
                        <Select v-model="form.direction">
                            <SelectTrigger><SelectValue :placeholder="t('Toutes')" /></SelectTrigger>
                            <SelectContent>
                                <SelectItem value="all">{{ t('Toutes') }}</SelectItem>
                                <SelectItem value="inbound">{{ t('Entrant') }}</SelectItem>
                                <SelectItem value="outbound">{{ t('Sortant') }}</SelectItem>
                            </SelectContent>
                        </Select>
                    </div>
                </div>
                <DialogFooter>
                    <Button variant="outline" @click="resetFilters">{{ t('Réinitialiser') }}</Button>
                    <Button @click="showFilters = false; apply()">{{ t('Appliquer') }}</Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <Dialog :open="!!editing" @update:open="(v) => { if (!v) editing = null; }">
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>{{ t('Modifier le résultat') }}</DialogTitle>
                    <DialogDescription>{{ t('Mettez à jour le résultat et la note.') }}</DialogDescription>
                </DialogHeader>
                <div class="space-y-4">
                    <div class="space-y-2">
                        <Label>{{ t('Résultat') }}</Label>
                        <Select v-model="editForm.outcome">
                            <SelectTrigger><SelectValue /></SelectTrigger>
                            <SelectContent>
                                <SelectItem v-for="opt in outcomeOptions" :key="opt.value" :value="opt.value">{{ opt.label }}</SelectItem>
                            </SelectContent>
                        </Select>
                    </div>
                    <div class="space-y-2">
                        <Label>{{ t('Note') }}</Label>
                        <Input v-model="editForm.notes" :placeholder="t('Note...')" />
                    </div>
                </div>
                <DialogFooter>
                    <Button variant="outline" @click="editing = null">{{ t('Annuler') }}</Button>
                    <Button @click="saveEdit">{{ t('Enregistrer') }}</Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <ConfirmDialog
            :open="outcomeToDelete !== null"
            :title="t('Supprimer ce résultat ?')"
            :description="t('Cette action est irréversible.')"
            :confirm-label="t('Supprimer')"
            @update:open="(v) => { if (!v) outcomeToDelete = null; }"
            @confirm="confirmDestroyOutcome"
        />
    </div>
</template>
