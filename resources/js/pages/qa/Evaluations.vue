<script setup lang="ts">
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { ref, watch } from 'vue';

import Heading from '@/components/Heading.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { formatDateTime, formatDuration } from '@/lib/format';
import { t } from '@/lib/i18n';

import type { EvalSummary, QueueRow } from '@/types';

const page = usePage();
const team = () => (page.props.currentTeam as any)?.slug;

const props = defineProps<{
    queue: QueueRow[];
    evaluations: EvalSummary[];
    agents: Array<{ id: number; name: string; }>;
    scorecards: Array<{
        id: string;
        name: string;
        version: number;
        pass_threshold : number;
    }>;
    filters: Record<string, any>;
    canCreate: boolean;
    canViewAll: boolean;
    canManageScorecards: boolean;
}>();

const filter = useForm({
    agent_id: props.filters.agent_id ?? '',
    status: props.filters.status ?? '',
    date_from: props.filters.date_from ?? '',
    date_to: props.filters.date_to ?? '',
    min_duration: props.filters.min_duration ?? '',
    ungraded: Boolean(props.filters.ungraded),
});

const createForm = useForm({
    call_recording_id: 0,
    scorecard_id: '',
    agent_id: '',
});
const selectedRecording = ref<QueueRow|null>(null);
const createOpen = ref(false);

watch(() => createForm.call_recording_id, (id) => {
    const row = props.queue.data.find((r) => r.id === Number(id));

    if (row?.agent?.id) {
        createForm.agent_id = String(row.agent.id);
    }
});

function applyFilters() {
    filter.transform((data) => ({ ...data, page: 1 })).get(`/${team()}/qa/evaluations`, {
        preserveState: true,
        preserveScroll: true,
    });
}

function openGrade(row: QueueRow) {
    selectedRecording.value = row;
    createForm.call_recording_id = row.id;

    if (!createForm.scorecard_id && props.scorecards[0]) {
        createForm.scorecard_id = props.scorecards[0].id;
    }

    createForm.agent_id = row.agent?.id ? String(row.agent.id) : '';
}

function openCreate() {
    selectedRecording.value = null;
    createForm.reset();

    if (props.scorecards[0]) {
        createForm.scorecard_id = props.scorecards[0].id;
    }

    createOpen.value = true;
}

function startEvaluation() {
    createForm.post(`/${team()}/qa/evaluations`);
}

function statusVariant(status: string) {
    if (status === 'submitted') return 'secondary';
    if (status === 'acknowledged') return 'default';
    if (status === 'disputed') return 'destructive';
    return 'outline';
}
</script>

<template>
    <Head :title="t('Évaluations QA')" />
    <div class="flex flex-col gap-6 p-4 md:p-6">
        <div class="flex items-center justify-between gap-4">
            <Heading
                :title="t('Évaluations QA')"
                :description="t('Consultez les enregistrements, évaluez les appels et suivez le coaching.')"
            />
            
            <div class="flex items-center gap-2">
                <Button
                    v-if="canManageScorecards"
                    as-child variant="outline"
                >
                    <Link :href="`/${team()}/qa/scorecards`">
                        {{ t('Grilles d\évaluation') }}
                    </Link>
                </Button>
                <Button
                    v-if="canCreate"
                    @click="openCreate"
                >
                    {{ t('Nouvelle évaluation') }}
                </Button>
            </div>
        </div>

        <Card v-if="canViewAll">
            <CardHeader><CardTitle>{{ t('Filtres') }}</CardTitle></CardHeader>
            <CardContent class="grid gap-3 md:grid-cols-5">
                <div v-if="canViewAll" class="grid gap-1">
                    <Label>{{ t('Agent') }}</Label>

                    <select
                        v-model="filter.agent_id"
                        class="border-input h-9 rounded-md border bg-background px-2 text-sm"
                    >
                        <option value="">{{ t('Tous les agents') }}</option>
                        <option
                            v-for="agent in agents"
                            :key="agent.id"
                            :value="String(agent.id)"
                        >
                            {{ agent.name }}
                        </option>
                    </select>
                </div>

                <div class="grid gap-1">
                    <Label>{{ t('Statut') }}</Label>

                    <select
                        v-model="filter.status"
                        class="border-input h-9 rounded-md border bg-background px-2 text-sm"
                    >
                        <option value="">{{ t('Tous les statuts') }}</option>
                        <option value="draft">{{ t('Brouillon') }}</option>
                        <option value="submitted">{{ t('Soumise') }}</option>
                        <option value="acknowledged">{{ t('Accusée de réception') }}</option>
                        <option value="disputed">{{ t('Contestée') }}</option>
                    </select>
                </div>

                <div class="grid gap-1">
                    <Label>{{ t('Direction') }}</Label>
                    <select
                        v-model="filter.direction"
                        class="h-[var(--control-h)] w-full rounded-full border border-input bg-[var(--field-bg)] px-3 text-sm shadow-[var(--field-shadow)] outline-none"
                    >
                        <option value="">{{ t('Toutes') }}</option>
                        <option value="inbound">{{ t('Entrant') }}</option>
                        <option value="outbound">{{ t('Sortant') }}</option>
                    </select>
                </div>

                <div class="grid gap-1">
                    <Label>{{ t('Du') }}</Label>

                    <Input v-model="filter.date_from" type="date" />
                </div>

                <div class="grid gap-1">
                    <Label>{{ t('Au') }}</Label>

                    <Input v-model="filter.date_to" type="date" />
                </div>

                <div class="grid gap-1">
                    <Label>{{ t('Durée min. (s)') }}</Label>

                    <Input v-model="filter.min_duration" type="number" min="0" />
                </div>

                <div class="md:col-span-5 flex items-center gap-3">
                    <label class="flex items-center gap-2 text-sm">
                        <input
                            v-model="filter.ungraded"
                            type="checkbox"
                        />

                        {{ t('Non évalués uniquement') }}
                    </label>

                    <Button @click="applyFilters">{{ t('Appliquer') }}</Button>
                </div>
            </CardContent>
        </Card>

        <div class="grid gap-6" :class="canCreate ? 'lg:grid-cols-[2fr_1fr]' : ''">
            <Card>
                <CardHeader>
                    <CardTitle>{{ t('Enregistrements d’appels') }}</CardTitle>
                </CardHeader>
                <CardContent>
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>{{ t('Date') }}</TableHead>
                                <TableHead>{{ t('Direction') }}</TableHead>
                                <TableHead>{{ t('Appel') }}</TableHead>
                                <TableHead>{{ t('Agent') }}</TableHead>
                                <TableHead>{{ t('Durée') }}</TableHead>
                                <TableHead>{{ t('Évaluation') }}</TableHead>
                                <TableHead></TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            <TableRow v-for="row in queue.data" :key="row.id">
                                <TableCell>
                                    {{ row.created_at ? formatDateTime(row.created_at) : '—' }}
                                </TableCell>
                                <TableCell>
                                    <Badge v-if="row.direction" :variant="row.direction === 'inbound' ? 'secondary' : 'outline'">
                                        {{ row.direction === 'inbound' ? t('Entrant') : t('Sortant') }}
                                    </Badge>
                                    <span v-else class="text-sm text-muted-foreground">—</span>
                                </TableCell>
                                <TableCell class="font-mono text-xs">
                                    {{ row.uniqueid }}
                                </TableCell>
                                <TableCell>
                                    {{ row.agent?.name ?? row.evaluation?.agent?.name ?? '—' }}
                                </TableCell>
                                <TableCell>
                                    {{ formatDuration(row.duration) }}
                                </TableCell>
                                <TableCell>
                                    <div
                                        v-if="row.evaluation"
                                        class="flex items-center gap-2"
                                    >
                                        <Badge
                                            :variant="statusVariant(row.evaluation.status) as any"
                                        >
                                            {{ row.evaluation.status_label }}
                                        </Badge>

                                        <span
                                            v-if="row.evaluation.total_score !== null"
                                            class="text-sm"
                                        >
                                            {{ row.evaluation.total_score }}%
                                        </span>
                                    </div>

                                    <span
                                        v-else
                                        class="text-sm text-muted-foreground"
                                    >
                                        {{ t('Non évalué') }}
                                    </span>
                                </TableCell>
                                <TableCell class="text-right">
                                    <div class="flex justify-end gap-2">
                                        <Button
                                            v-if="row.evaluation"
                                            as-child
                                            size="sm"
                                            variant="outline"
                                        >
                                            <Link
                                                :href="`/${team()}/qa/evaluations/${row.evaluation.id}`"
                                            >
                                                {{ t('Ouvrir') }}
                                            </Link>
                                        </Button>
                                        
                                        <Button
                                            v-if="canCreate"
                                            size="sm"
                                            :variant="row.evaluation ? 'outline' : 'default'"
                                            @click="openGrade(row)"
                                        >
                                            {{ row.evaluation ? t('Réévaluer') : t('Évaluer') }}
                                        </Button>
                                    </div>
                                </TableCell>
                            </TableRow>
                        </TableBody>
                    </Table>
                    <div class="border-t p-4">
                        <PaginationBar
                            :pagination="queue"
                            :item-label="t('appels')"
                            @update:page="(p: number) => router.get(`/${team()}/qa/evaluations`, { ...filter.data(), page: p }, { preserveState: true, preserveScroll: true })"
                            @update:per-page="(n: number) => router.get(`/${team()}/qa/evaluations`, { ...filter.data(), per_page: n, page: 1 }, { preserveState: true, preserveScroll: true })"
                        />
                    </div>
                </CardContent>
            </Card>

            <Card v-if="canCreate">
                <CardHeader>
                    <CardTitle>{{ t('Évaluer l’appel sélectionné') }}</CardTitle>
                </CardHeader>
                <CardContent class="space-y-3">
                    <template v-if="selectedRecording">
                        <p class="text-sm text-muted-foreground">
                            {{ selectedRecording.uniqueid }}
                        </p>

                        <div class="grid gap-1">
                            <Label>{{ t('Scorecard') }}</Label>

                            <select
                                v-model="createForm.scorecard_id"
                                class="border-input h-9 rounded-md border bg-background px-2 text-sm"
                            >
                                <option value="">
                                    {{ t('Choisir une grille') }}
                                </option>
                                <option
                                    v-for="s in scorecards"
                                    :key="s.id"
                                    :value="s.id"
                                >
                                    {{ s.name }} (v{{ s.version }})
                                </option>
                            </select>
                        </div>

                        <div class="grid gap-1">
                            <Label>{{ t('Agent') }}</Label>

                            <select
                                v-model="createForm.agent_id"
                                class="border-input h-9 rounded-md border bg-background px-2 text-sm"
                            >
                                <option value="">
                                    {{ t('Choisir un agent') }}
                                </option>
                                <option
                                    v-for="agent in agents"
                                    :key="agent.id"
                                    :value="String(agent.id)"
                                >
                                    {{ agent.name }}
                                </option>
                            </select>
                        </div>

                        <Button
                            :disabled="createForm.processing || !createForm.scorecard_id || !createForm.agent_id"
                            @click="startEvaluation"
                        >
                            {{ t('Commencer l’évaluation') }}
                        </Button>
                    </template>

                    <p
                        v-else
                        class="text-sm text-muted-foreground"
                    >
                        {{ t('Sélectionnez un appel à évaluer.') }}
                    </p>
                </CardContent>
            </Card>
        </div>
        <Dialog :open="createOpen" @update:open="createOpen = $event">
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>{{ t('Nouvelle évaluation') }}</DialogTitle>
                    <DialogDescription>
                        {{ t('Sélectionnez un enregistrement, une grille et un agent.') }}
                    </DialogDescription>
                </DialogHeader>
                <div class="space-y-3">
                    <div class="grid gap-1">
                        <Label>{{ t('Appel') }}</Label>

                        <select
                            v-model.number="createForm.call_recording_id"
                            class="border-input h-9 rounded-md border bg-background px-2 text-sm"
                        >
                            <option :value="0">{{ t('Sélectionner un appel') }}</option>
                            <option
                                v-for="row in queueAll"
                                :key="row.id"
                                :value="row.id"
                            >
                                {{ row.created_at ? formatDateTime(row.created_at) : '' }} — {{ row.uniqueid }}{{ row.agent ? ` — ${row.agent.name}` : '' }}{{ row.evaluation ? ` (${t('déjà évalué')})` : '' }}
                            </option>
                        </select>
                    </div>

                    <div class="grid gap-1">
                        <Label>{{ t('Scorecard') }}</Label>

                        <select
                            v-model="createForm.scorecard_id"
                            class="border-input h-9 rounded-md border bg-background px-2 text-sm"
                        >
                            <option value="">{{ t('Choisir une grille') }}</option>
                            <option
                                v-for="s in scorecards"
                                :key="s.id"
                                :value="s.id"
                            >
                                {{ s.name }} (v{{ s.version }})
                            </option>
                        </select>
                    </div>

                    <div class="grid gap-1">
                        <Label>{{ t('Agent') }}</Label>

                        <select
                            v-model="createForm.agent_id"
                            class="border-input h-9 rounded-md border bg-background px-2 text-sm"
                        >
                            <option value="">{{ t('Choisir un agent') }}</option>
                            <option
                                v-for="agent in agents"
                                :key="agent.id"
                                :value="String(agent.id)"
                            >
                                {{ agent.name }}
                            </option>
                        </select>
                    </div>
                </div>
                <DialogFooter>
                    <Button
                        variant="outline"
                        @click="createOpen = false"
                    >
                        {{ t('Annuler') }}
                    </Button>
                    
                    <Button
                        :disabled="createForm.processing || !createForm.call_recording_id || !createForm.scorecard_id || !createForm.agent_id"
                        @click="startEvaluation"
                    >
                        {{ t('Commencer l’évaluation') }}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </div>
</template>
