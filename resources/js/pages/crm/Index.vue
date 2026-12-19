<script setup lang="ts">
import { t } from '@/lib/i18n';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import {
    ArrowDownUp,
    Download,
    Ellipsis,
    LayoutGrid,
    List,
    Pencil,
    Plus,
    Search,
    SlidersHorizontal,
    Trash2,
    TrendingDown,
    TrendingUp,
    Upload,
    X,
} from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import { formatCrmValue, formatDate as formatDateGlobal } from '@/lib/format';
import Heading from '@/components/Heading.vue';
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
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import RecordFormSheet from '@/components/crm/RecordFormSheet.vue';
import type { Team } from '@/types';

type CrmField = { id: number; name: string; slug: string; type: string; show_in_list?: boolean };
type CrmObject = { id: number; name: string; slug: string };
type CrmRecord = {
    id: number;
    display_name: string | null;
    primary_phone: string | null;
    primary_email: string | null;
    created_at: string | null;
    updated_at: string | null;
    values: Record<string, string | number | boolean | null>;
};

const props = defineProps<{
    objects: CrmObject[];
    object: { id: number; name: string; slug: string; singular_name: string };
    fields: CrmField[];
    records: {
        data: CrmRecord[];
        links: { url: string | null; label: string; active: boolean }[];
        current_page: number;
        last_page: number;
        per_page: number;
        total: number;
        from: number | null;
        to: number | null;
    };
    filters: { search?: string; object?: string; tab?: string; sort?: string; dir?: string };
    stats: { total: number; with_phone: number; without_phone: number; this_week: number };
    importReport?: { created: number; updated: number; skipped: number; errors: string[] } | null;
    canManage: boolean;
    canConfigure: boolean;
}>();

defineOptions({
    layout: (props: { currentTeam?: Team | null }) => ({
        breadcrumbs: [
            {
                title: 'CRM',
                href: props.currentTeam ? `/${props.currentTeam.slug}/crm` : '/',
            },
        ],
    }),
});

const page = usePage();
const slug = computed(() => page.props.currentTeam?.slug ?? '');

const formSheetOpen = ref(false);
const formSheetUrl = ref<string | null>(null);

function openCreateSheet() {
    formSheetUrl.value = `/${slug.value}/crm/records/create?object=${props.object.slug}`;
    formSheetOpen.value = true;
}

function openEditSheet(recordId: number) {
    formSheetUrl.value = `/${slug.value}/crm/records/${recordId}/edit`;
    formSheetOpen.value = true;
}

function onRecordSaved() {
    router.reload({ only: ['records', 'stats'] });
}
const search = ref(props.filters.search ?? '');
const activeTab = ref(props.filters.tab ?? 'all');
const sortBy = ref(props.filters.sort ?? 'created_at');
const sortDir = ref(props.filters.dir ?? 'desc');
const perPage = ref(String((props.filters as any).per_page ?? props.records.per_page ?? 10));
const viewMode = ref<'list' | 'grid'>('list');
const selectedIds = ref<number[]>([]);
const showImport = ref(false);
const showFilters = ref(false);
const importFile = ref<File | null>(null);
const filterPhone = ref<'all' | 'with_phone' | 'without_phone'>('all');
const recordToDelete = ref<number | null>(null);
const showBulkDelete = ref(false);

watch(() => props.filters.search, (v) => (search.value = v ?? ''));
watch(() => props.filters.tab, (v) => (activeTab.value = v ?? 'all'));
watch(() => props.records.data, () => { selectedIds.value = []; });

const shownFields = computed(() => props.fields);
const hasPhoneField = computed(() => props.fields.some((f) => f.type === 'phone') || props.records.data.some((r) => !!r.primary_phone));
const hasEmailField = computed(() => props.fields.some((f) => f.type === 'email') || props.records.data.some((r) => !!r.primary_email));

const tabs = computed(() => [
    { key: 'all', label: t('Tous'), count: props.stats.total },
    { key: 'new', label: t('Nouveaux'), count: props.stats.this_week },
    ...(hasPhoneField.value ? [
        { key: 'with_phone', label: t('Avec téléphone'), count: props.stats.with_phone },
        { key: 'without_phone', label: t('Sans téléphone'), count: props.stats.without_phone },
    ] : []),
]);

function query(extra: Record<string, any> = {}) {
    return {
        search: search.value || undefined,
        tab: activeTab.value !== 'all' ? activeTab.value : undefined,
        sort: sortBy.value !== 'created_at' ? sortBy.value : undefined,
        dir: sortDir.value !== 'desc' ? sortDir.value : undefined,
        per_page: perPage.value !== '10' ? perPage.value : undefined,
        ...extra,
    };
}

function setPerPage(n: number) {
    perPage.value = String(n);
    visit();
}

function visit(extra: Record<string, any> = {}) {
    router.get(`/${slug.value}/crm/${props.object.slug}`, query(extra), { preserveState: true, replace: true, preserveScroll: true });
}

function applySearch() { visit(); }
function clearSearch() { search.value = ''; visit(); }

function setTab(key: string) {
    activeTab.value = key;
    visit();
}

function toggleSort(column: string) {
    if (sortBy.value === column) sortDir.value = sortDir.value === 'asc' ? 'desc' : 'asc';
    else { sortBy.value = column; sortDir.value = 'asc'; }
    visit();
}

function applyAdvancedFilters() {
    showFilters.value = false;
    activeTab.value = filterPhone.value === 'all' ? (activeTab.value === 'with_phone' || activeTab.value === 'without_phone' ? 'all' : activeTab.value) : filterPhone.value;
    visit();
}

function resetFilters() {
    filterPhone.value = 'all';
    activeTab.value = 'all';
    search.value = '';
    sortBy.value = 'created_at';
    sortDir.value = 'desc';
    showFilters.value = false;
    visit({ search: undefined, tab: undefined, sort: undefined, dir: undefined });
}

function destroyRecord(id: number) {
    recordToDelete.value = id;
}

function confirmDestroyRecord() {
    if (recordToDelete.value === null) return;
    router.delete(`/${slug.value}/crm/records/${recordToDelete.value}`, {
        preserveScroll: true,
        onFinish: () => { recordToDelete.value = null; },
    });
}

function toggleRow(id: number, checked: boolean | 'indeterminate') {
    if (checked === true) selectedIds.value = [...new Set([...selectedIds.value, id])];
    else selectedIds.value = selectedIds.value.filter((x) => x !== id);
}

const allSelected = computed(() => props.records.data.length > 0 && props.records.data.every((r) => selectedIds.value.includes(r.id)));
const someSelected = computed(() => selectedIds.value.length > 0 && !allSelected.value);

function toggleAll(checked: boolean | 'indeterminate') {
    if (checked === true) selectedIds.value = props.records.data.map((r) => r.id);
    else selectedIds.value = [];
}

function bulkDelete() {
    if (!selectedIds.value.length) return;
    showBulkDelete.value = true;
}

function confirmBulkDelete() {
    if (!selectedIds.value.length) return;
    router.post(`/${slug.value}/crm/records/bulk-destroy`, { ids: selectedIds.value }, {
        preserveScroll: true,
        onSuccess: () => { selectedIds.value = []; showBulkDelete.value = false; },
        onFinish: () => { showBulkDelete.value = false; },
    });
}

function onImportFile(e: Event) {
    const files = (e.target as HTMLInputElement).files;
    importFile.value = files?.[0] ?? null;
}
function submitImport() {
    if (!importFile.value) return;
    router.post(`/${slug.value}/crm/import`, { object: props.object.slug, object_id: props.object.id, file: importFile.value }, {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => { showImport.value = false; importFile.value = null; },
    });
}

function initials(name: string | null) {
    const source = (name || '').trim();
    if (!source) return '?';
    return source.split(/\s+/).slice(0, 2).map((p) => p[0]?.toUpperCase() ?? '').join('');
}

function formatDate(value: string | null) {
    return formatDateGlobal(value);
}

function sparkPoints(seed: number) {
    const base = Math.max(2, seed);
    const points = [base * 0.6, base * 0.75, base * 0.7, base * 0.9, base * 0.85, base];
    const max = Math.max(...points, 1);
    return points.map((p, i) => `${(i / (points.length - 1)) * 100},${28 - (p / max) * 22}`).join(' ');
}

const cards = computed(() => {
    const base = [
        { label: t('Total'), value: props.stats.total, delta: `${props.stats.this_week} ${t('cette semaine')}`, tone: 'text-emerald-600', up: true },
        { label: t('Nouveaux'), value: props.stats.this_week, delta: t('Cette semaine'), tone: 'text-emerald-600', up: true },
    ];
    if (hasPhoneField.value) {
        base.push(
            { label: t('Avec téléphone'), value: props.stats.with_phone, delta: props.stats.total ? `${Math.round((props.stats.with_phone / props.stats.total) * 100)}%` : '0%', tone: 'text-sky-600', up: true },
            { label: t('Sans téléphone'), value: props.stats.without_phone, delta: props.stats.total ? `${Math.round((props.stats.without_phone / props.stats.total) * 100)}%` : '0%', tone: 'text-amber-600', up: false },
        );
    }
    return base;
});
</script>

<template>
    <Head :title="props.object.name" />

    <div class="flex h-full flex-1 flex-col gap-5 overflow-x-auto p-4">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
            <div>
                <Heading :title="props.object.name" :description="t('Gérez vos :name.', { name: props.object.name.toLowerCase() })" />
            </div>
        </div>

        <!-- Analytics cards -->
        <div class="grid gap-0 overflow-hidden rounded-xl border bg-card md:grid-cols-2" :class="cards.length > 2 ? 'xl:grid-cols-4' : 'xl:grid-cols-2'">
            <div v-for="(card, idx) in cards" :key="card.label" class="p-5" :class="idx < cards.length - 1 ? 'border-b xl:border-b-0 xl:border-r' : ''">
                <div class="flex items-start justify-between gap-4">
                    <div class="space-y-2">
                        <p class="text-sm text-muted-foreground">{{ card.label }}</p>
                        <div class="flex items-end gap-2">
                            <p class="text-3xl font-semibold tracking-tight text-foreground">{{ card.value }}</p>
                            <span class="mb-1 inline-flex items-center gap-1 text-xs font-medium" :class="card.tone">
                                <TrendingUp v-if="card.up" class="size-3.5 shrink-0" />
                                <TrendingDown v-else class="size-3.5 shrink-0" />
                                <span>{{ card.delta }}</span>
                            </span>
                        </div>
                    </div>
                    <svg viewBox="0 0 100 30" class="h-10 w-24 shrink-0" preserveAspectRatio="none" aria-hidden="true">
                        <polyline :points="sparkPoints(Number(card.value) || 1)" fill="none" stroke="currentColor" stroke-width="1.5" vector-effect="non-scaling-stroke" class="text-primary/60" stroke-linecap="round" stroke-linejoin="round" />
                    </svg>
                </div>
            </div>
        </div>

        <!-- Tabs -->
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
                    <span class="rounded-full px-1.5 py-0.5 text-[11px]" :class="activeTab === tab.key ? 'bg-primary-foreground/20 text-primary-foreground' : 'bg-muted text-muted-foreground'">{{ tab.count }}</span>
                </button>
            </div>
        </div>

        <div v-if="props.importReport" class="rounded-md border bg-muted/30 p-3 text-sm">
            {{ t('Import') }}: {{ props.importReport?.created }} {{ t('créés') }}, {{ props.importReport?.updated }} {{ t('mis à jour') }}, {{ props.importReport?.skipped }} {{ t('ignorés') }}.
            <div v-if="props.importReport?.errors?.length" class="mt-1 text-destructive">{{ props.importReport?.errors?.join(' | ') }}</div>
        </div>

        <!-- Toolbar -->
        <div class="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
            <div class="flex flex-1 flex-wrap items-center gap-2">
                <form class="relative w-full max-w-sm" @submit.prevent="applySearch">
                    <Search class="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-muted-foreground" />
                    <Input v-model="search" :placeholder="t('Rechercher...')" class="pl-9 pr-9" />
                    <button v-if="search" type="button" class="absolute right-3 top-1/2 -translate-y-1/2 text-muted-foreground hover:text-foreground" @click="clearSearch">
                        <X class="size-4" />
                    </button>
                </form>

                <DropdownMenu>
                    <DropdownMenuTrigger as-child>
                        <Button variant="outline"><SlidersHorizontal class="mr-2 size-4" />{{ t('Filtrer') }}</Button>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent align="start">
                        <DropdownMenuItem @click="setTab('all')">{{ t('Tous') }}</DropdownMenuItem>
                        <DropdownMenuItem v-if="hasPhoneField" @click="setTab('with_phone')">{{ t('Avec téléphone') }}</DropdownMenuItem>
                        <DropdownMenuItem v-if="hasPhoneField" @click="setTab('without_phone')">{{ t('Sans téléphone') }}</DropdownMenuItem>
                        <DropdownMenuItem @click="setTab('new')">{{ t('Nouveaux (cette semaine)') }}</DropdownMenuItem>
                    </DropdownMenuContent>
                </DropdownMenu>

                <DropdownMenu>
                    <DropdownMenuTrigger as-child>
                        <Button variant="outline"><ArrowDownUp class="mr-2 size-4" />{{ t('Trier') }}</Button>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent align="start">
                        <DropdownMenuItem @click="toggleSort('name')">{{ t('Nom') }}</DropdownMenuItem>
                        <DropdownMenuItem @click="toggleSort('created_at')">{{ t('Date de création') }}</DropdownMenuItem>
                        <DropdownMenuItem @click="toggleSort('updated_at')">{{ t('Date de mise à jour') }}</DropdownMenuItem>
                        <DropdownMenuItem v-if="hasPhoneField" @click="toggleSort('phone')">{{ t('Téléphone') }}</DropdownMenuItem>
                        <DropdownMenuItem v-if="hasEmailField" @click="toggleSort('email')">{{ t('Email') }}</DropdownMenuItem>
                    </DropdownMenuContent>
                </DropdownMenu>

                <Button variant="outline" @click="showFilters = true">
                    <SlidersHorizontal class="mr-2 size-4" />{{ t('Filtres avancés') }}
                </Button>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <div class="inline-flex h-9 items-center gap-1 rounded-full border bg-muted/40 p-0.5">
                    <button type="button" class="inline-flex size-8 items-center justify-center rounded-full transition-colors" :class="viewMode === 'list' ? 'bg-primary text-primary-foreground shadow-sm' : 'text-muted-foreground hover:text-foreground'" @click="viewMode = 'list'" :aria-label="t('Liste')"><List class="size-4" /></button>
                    <button type="button" class="inline-flex size-8 items-center justify-center rounded-full transition-colors" :class="viewMode === 'grid' ? 'bg-primary text-primary-foreground shadow-sm' : 'text-muted-foreground hover:text-foreground'" @click="viewMode = 'grid'" :aria-label="t('Grille')"><LayoutGrid class="size-4" /></button>
                </div>
                <Button variant="outline" @click="showImport = true"><Upload class="mr-2 size-4" />{{ t('Importer') }}</Button>
                <Button variant="outline" as-child>
                    <a :href="`/${slug}/crm/export?object=${object.slug}&search=${encodeURIComponent(search || '')}`"><Download class="mr-2 size-4" />{{ t('Exporter CSV') }}</a>
                </Button>
                <Button v-if="canManage" @click="openCreateSheet">
                    <Plus class="mr-2 size-4" />{{ t('Nouveau') }} {{ object.singular_name }}
                </Button>
            </div>
        </div>

        <!-- Table / Grid -->
        <Card class="overflow-hidden">
            <CardContent class="p-0">
                <div v-if="viewMode === 'list'" class="overflow-x-auto">
                    <Table>
                        <TableHeader>
                            <TableRow class="bg-muted/30 hover:bg-muted/30">
                                <TableHead class="w-10 pl-4">
                                    <Checkbox :model-value="allSelected ? true : (someSelected ? 'indeterminate' : false)" @update:model-value="toggleAll" />
                                </TableHead>
                                <TableHead class="min-w-[220px]">{{ t('Nom') }}</TableHead>
                                <TableHead v-for="field in shownFields" :key="field.id" class="min-w-[140px]">{{ field.name }}</TableHead>
                                <TableHead class="min-w-[120px]">
                                    <button class="inline-flex items-center gap-1 hover:text-foreground" @click="toggleSort('created_at')">
                                        {{ t('Créé le') }}
                                        <ArrowDownUp class="size-3.5 text-muted-foreground" />
                                    </button>
                                </TableHead>
                                <TableHead class="min-w-[120px]">
                                    <button class="inline-flex items-center gap-1 hover:text-foreground" @click="toggleSort('updated_at')">
                                        {{ t('Mis à jour le') }}
                                        <ArrowDownUp class="size-3.5 text-muted-foreground" />
                                    </button>
                                </TableHead>
                                <TableHead class="w-16 pr-4 text-right">{{ t('Actions') }}</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            <TableRow v-for="record in records.data" :key="record.id" class="group" :class="selectedIds.includes(record.id) ? 'bg-muted/20' : ''">
                                <TableCell class="pl-4">
                                    <Checkbox :model-value="selectedIds.includes(record.id)" @update:model-value="(v) => toggleRow(record.id, v)" />
                                </TableCell>
                                <TableCell>
                                    <Link :href="`/${slug}/crm/records/${record.id}`" class="flex items-center gap-3">
                                        <div class="flex size-9 shrink-0 items-center justify-center rounded-full bg-primary/10 text-xs font-semibold text-primary">
                                            {{ initials(record.display_name) }}
                                        </div>
                                        <div class="min-w-0">
                                            <div class="truncate font-medium text-foreground hover:underline">{{ record.display_name || '—' }}</div>
                                            <div class="truncate text-xs text-muted-foreground">#{{ record.id }}</div>
                                        </div>
                                    </Link>
                                </TableCell>
                                <TableCell v-for="field in shownFields" :key="field.id" class="text-muted-foreground">
                                    <span class="block max-w-[180px] truncate">{{ formatCrmValue(record.values[field.slug], field.type) }}</span>
                                </TableCell>
                                <TableCell class="text-muted-foreground">{{ formatDate(record.created_at) }}</TableCell>
                                <TableCell class="text-muted-foreground">{{ formatDate(record.updated_at) }}</TableCell>
                                <TableCell class="pr-4 text-right">
                                    <DropdownMenu>
                                        <DropdownMenuTrigger as-child>
                                            <Button variant="ghost" size="icon" class="size-8">
                                                <Ellipsis class="size-4" />
                                            </Button>
                                        </DropdownMenuTrigger>
                                        <DropdownMenuContent align="end">
                                            <DropdownMenuItem as-child>
                                                <Link :href="`/${slug}/crm/records/${record.id}`">{{ t('Voir') }}</Link>
                                            </DropdownMenuItem>
                                            <DropdownMenuItem v-if="canManage" @click="openEditSheet(record.id)">
                                                {{ t('Modifier') }}
                                            </DropdownMenuItem>
                                            <DropdownMenuItem v-if="canManage" class="text-destructive focus:text-destructive" @click="destroyRecord(record.id)">
                                                {{ t('Supprimer') }}
                                            </DropdownMenuItem>
                                        </DropdownMenuContent>
                                    </DropdownMenu>
                                </TableCell>
                            </TableRow>
                            <TableRow v-if="records.data.length === 0">
                                <TableCell :colspan="shownFields.length + 5" class="py-14 text-center">
                                    <div class="mx-auto max-w-sm space-y-2">
                                        <p class="font-medium text-foreground">{{ t('Aucun(e) :name', { name: props.object.singular_name.toLowerCase() }) }}</p>
                                        <p class="text-sm text-muted-foreground">{{ t('Ajustez la recherche ou les filtres, ou créez un(e) nouveau/nouvelle :name.', { name: props.object.singular_name.toLowerCase() }) }}</p>
                                    </div>
                                </TableCell>
                            </TableRow>
                        </TableBody>
                    </Table>
                </div>

                <div v-else class="grid gap-4 p-4 sm:grid-cols-2 xl:grid-cols-3">
                    <div v-for="record in records.data" :key="record.id" class="rounded-xl border bg-background p-4 transition-shadow hover:shadow-sm">
                        <div class="flex items-start justify-between gap-3">
                            <div class="flex items-center gap-3">
                                <Checkbox :model-value="selectedIds.includes(record.id)" @update:model-value="(v) => toggleRow(record.id, v)" />
                                <div class="flex size-10 items-center justify-center rounded-full bg-primary/10 text-sm font-semibold text-primary">{{ initials(record.display_name) }}</div>
                                <div>
                                    <Link :href="`/${slug}/crm/records/${record.id}`" class="font-medium hover:underline">{{ record.display_name || '—' }}</Link>
                                    <div class="text-xs text-muted-foreground">{{ t('Créé le') }} {{ formatDate(record.created_at) }}</div>
                                    <div class="text-xs text-muted-foreground">{{ t('Mis à jour') }} {{ formatDate(record.updated_at) }}</div>
                                </div>
                            </div>
                            <DropdownMenu>
                                <DropdownMenuTrigger as-child><Button variant="ghost" size="icon" class="size-8"><Ellipsis class="size-4" /></Button></DropdownMenuTrigger>
                                <DropdownMenuContent align="end">
                                    <DropdownMenuItem as-child><Link :href="`/${slug}/crm/records/${record.id}`">{{ t('Voir') }}</Link></DropdownMenuItem>
                                    <DropdownMenuItem v-if="canManage" @click="openEditSheet(record.id)">{{ t('Modifier') }}</DropdownMenuItem>
                                    <DropdownMenuItem v-if="canManage" class="text-destructive focus:text-destructive" @click="destroyRecord(record.id)">{{ t('Supprimer') }}</DropdownMenuItem>
                                </DropdownMenuContent>
                            </DropdownMenu>
                        </div>
                        <div class="mt-4 space-y-2 text-sm">
                            <div v-for="field in shownFields.slice(0, 4)" :key="field.id" class="flex justify-between gap-3">
                                <span class="text-muted-foreground">{{ field.name }}</span>
                                <span class="truncate">{{ formatCrmValue(record.values[field.slug], field.type) }}</span>
                            </div>
                        </div>
                    </div>
                    <div v-if="records.data.length === 0" class="col-span-full py-14 text-center text-sm text-muted-foreground">
                        {{ t('Aucun(e) :name.', { name: props.object.singular_name.toLowerCase() }) }}
                    </div>
                </div>

                <div class="border-t p-4">
                    <PaginationBar :pagination="records" :item-label="props.object.name.toLowerCase()" @update:page="(p: number) => visit({ page: p })" @update:per-page="setPerPage" />
                </div>
            </CardContent>
        </Card>

        <!-- Bulk action toolbar -->
        <div v-if="selectedIds.length > 0" class="pointer-events-none fixed inset-x-0 bottom-6 z-40 flex justify-center px-4">
            <div class="pointer-events-auto flex flex-wrap items-center gap-2 rounded-xl border bg-background/95 px-4 py-3 shadow-lg backdrop-blur">
                <span class="mr-2 text-sm font-medium">{{ selectedIds.length }} {{ t('sélectionné(s)') }}</span>
                <Button v-if="canManage" size="sm" variant="destructive" @click="bulkDelete">
                    <Trash2 class="mr-2 size-4" />{{ t('Supprimer') }}
                </Button>
                <Button size="sm" variant="ghost" @click="selectedIds = []">{{ t('Annuler') }}</Button>
            </div>
        </div>

        <!-- Import dialog -->
        <Dialog v-model:open="showImport">
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>{{ t('Importer des :name', { name: props.object.name.toLowerCase() }) }}</DialogTitle>
                    <DialogDescription>{{ t('Importez un fichier CSV pour l’objet sélectionné.') }}</DialogDescription>
                </DialogHeader>
                <div class="space-y-3">
                    <Input type="file" accept=".csv,text/csv" @change="onImportFile" />
                    <p class="text-xs text-muted-foreground">{{ t('Colonnes CSV :') }} {{ fields.map((f) => f.slug).join(', ') }}</p>
                </div>
                <DialogFooter>
                    <Button variant="outline" @click="showImport = false">{{ t('Annuler') }}</Button>
                    <Button :disabled="!importFile" @click="submitImport">{{ t('Importer') }}</Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <!-- Advanced filters dialog -->
        <Dialog :open="recordToDelete !== null" @update:open="(v: boolean) => { if (!v) recordToDelete = null; }">
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>{{ t('Supprimer :name', { name: props.object.singular_name.toLowerCase() }) }}</DialogTitle>
                    <DialogDescription>{{ t('Cette action est définitive. Voulez-vous vraiment supprimer ce/cette :name ?', { name: props.object.singular_name.toLowerCase() }) }}</DialogDescription>
                </DialogHeader>
                <DialogFooter>
                    <Button variant="outline" @click="recordToDelete = null">{{ t('Annuler') }}</Button>
                    <Button variant="destructive" @click="confirmDestroyRecord">{{ t('Supprimer') }}</Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <Dialog :open="showBulkDelete" @update:open="(v: boolean) => { showBulkDelete = v; }">
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>{{ t('Supprimer des :name', { name: props.object.name.toLowerCase() }) }}</DialogTitle>
                    <DialogDescription>{{ t('Cette action est définitive. Voulez-vous vraiment supprimer :count :name sélectionné(s) ?', { count: selectedIds.length, name: props.object.name.toLowerCase() }) }}</DialogDescription>
                </DialogHeader>
                <DialogFooter>
                    <Button variant="outline" @click="showBulkDelete = false">{{ t('Annuler') }}</Button>
                    <Button variant="destructive" @click="confirmBulkDelete">{{ t('Supprimer') }}</Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <Dialog v-model:open="showFilters">
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>{{ t('Filtres avancés') }}</DialogTitle>
                    <DialogDescription>{{ t('Affinez la liste des :name.', { name: props.object.name.toLowerCase() }) }}</DialogDescription>
                </DialogHeader>
                <div class="space-y-4">
                    <div class="space-y-2">
                        <label class="text-sm font-medium">{{ t('Téléphone') }}</label>
                        <select v-model="filterPhone" class="border-input bg-background h-9 w-full rounded-full border px-3 text-sm">
                            <option value="all">{{ t('Tous') }}</option>
                            <option v-if="hasPhoneField" value="with_phone">{{ t('Avec téléphone') }}</option>
                            <option v-if="hasPhoneField" value="without_phone">{{ t('Sans téléphone') }}</option>
                        </select>
                    </div>
                    <div class="space-y-2">
                        <label class="text-sm font-medium">{{ t('Tri') }}</label>
                        <select v-model="sortBy" class="border-input bg-background h-9 w-full rounded-full border px-3 text-sm">
                            <option value="created_at">{{ t('Date de création') }}</option>
                            <option value="updated_at">{{ t('Date de mise à jour') }}</option>
                            <option value="name">{{ t('Nom') }}</option>
                            <option v-if="hasPhoneField" value="phone">{{ t('Téléphone') }}</option>
                            <option v-if="hasEmailField" value="email">{{ t('Email') }}</option>
                        </select>
                    </div>
                    <div class="space-y-2">
                        <label class="text-sm font-medium">{{ t('Ordre') }}</label>
                        <select v-model="sortDir" class="border-input bg-background h-9 w-full rounded-full border px-3 text-sm">
                            <option value="desc">{{ t('Descendant') }}</option>
                            <option value="asc">{{ t('Ascendant') }}</option>
                        </select>
                    </div>
                </div>
                <DialogFooter>
                    <Button variant="outline" @click="resetFilters">{{ t('Réinitialiser') }}</Button>
                    <Button @click="applyAdvancedFilters">{{ t('Appliquer') }}</Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
        <RecordFormSheet v-model:open="formSheetOpen" :url="formSheetUrl" @saved="onRecordSaved" />
    </div>
</template>