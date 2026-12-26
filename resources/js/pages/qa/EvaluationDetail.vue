<script setup lang="ts">
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { Pause, Play, SkipBack, SkipForward } from '@lucide/vue';
import WaveSurfer from 'wavesurfer.js';
import RegionsPlugin from 'wavesurfer.js/dist/plugins/regions.esm.js';

import Heading from '@/components/Heading.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Textarea } from '@/components/ui/textarea';
import { formatDateTime, formatDuration } from '@/lib/format';
import { t } from '@/lib/i18n';

import type { Criterion, Item, Type } from '@/types';

const page = usePage();
const team = () => (page.props.currentTeam as any)?.slug;
const props = defineProps<{
    evaluation: {
        id: string;
        status: string;
        status_label: string;
        total_score: number | null;
        passed: boolean | null;
        auto_failed: boolean;
        general_notes: string | null;
        dispute_reason: string | null;
        agent: {
            id: number;
            name: string;
        } | null;
        evaluator: {
            id: number;
            name: string;
        } | null;
        call_recording: {
            id: number;
            uniqueid: string;
            duration: number | null;
            direction?: 'inbound' | 'outbound' | null;
            audio_url: string;
        } | null;
        scorecard: {
            id: string;
            name: string;
            pass_threshold: number;
            topics: Topic[];
        };
        items: Item[];
    };
    canAcknowledge: boolean;
}>();

const waveform = ref<HTMLElement|null>(null);
const ws = ref<WaveSurfer|null>(null);
const wsRegions = ref<any>(null);
const currentTime = ref(0);
const duration = ref(props.evaluation.call_recording?.duration ?? 0);
const playing = ref(false);
const playbackRate = ref(1);
const disputeOpen = ref(false);
const disputeForm = useForm({ dispute_reason: '' });

const items = computed(() => {
    const map = new Map<string, Item>();

    for (const item of props.evaluation.items) {
        map.set(item.criterion_id, item);
    }

    return map;
});

const failedItems = computed(() => {
    const rows: Array<{
        label: string;
        comment: string | null;
        timestamp: number | null;
        score: number | null;
        max: number;
        autoFail: boolean;
    }> = [];
    
    for (const topic of props.evaluation.scorecard.topics) {
        for (const criterion of topic.criteria) {
            const item = items.value.get(criterion.id);
            const score = item?.score_value ?? null;

            if (score !== null && Number(score) < Number(criterion.max_points)) {
                rows.push({
                    label: criterion.label,
                    comment: item?.comment ?? null,
                    timestamp: item?.audio_timestamp_start ?? null,
                    score: Number(score),
                    max: Number(criterion.max_points),
                    autoFail: criterion.is_auto_fail && Number(score) <= 0,
                });
            }
        }
    }
    return rows;
});

function seek(seconds: number|null) {
    if (seconds === null || !ws.value) {
        return;
    }

    const d = duration.value || ws.value.getDuration() || 1;

    ws.value.seekTo(Math.min(1, Math.max(0, seconds / d)));
    ws.value.play();
}

function togglePlay() {
    ws.value?.playPause();
}

function skip(delta: number) {
    if (!ws.value) {
        return;
    }

    const next = Math.max(0, Math.min((duration.value || ws.value.getDuration()), currentTime.value + delta));
    const d = duration.value || ws.value.getDuration() || 1;

    ws.value.seekTo(Math.min(1, Math.max(0, next / d)));
}
function setRate(rate: number) {
    playbackRate.value = rate; ws.value?.setPlaybackRate(rate);
}

onMounted(() => {
    if (!waveform.value || !props.evaluation.call_recording?.audio_url) {
        return;
    }

    const regions = RegionsPlugin.create();
    wsRegions.value = regions;
    const instance = WaveSurfer.create({
        container: waveform.value,
        url: props.evaluation.call_recording.audio_url,
        waveColor: 'rgb(148 163 184)',
        progressColor: 'rgb(59 130 246)',
        cursorColor: 'rgb(59 130 246)',
        height: 96,
        barWidth: 2,
        barGap: 1,
        barRadius: 2,
        normalize: true,
        plugins: [regions],
    });
    ws.value = instance;
    instance.on('ready', () => {
        duration.value = Math.floor(instance.getDuration() || props.evaluation.call_recording?.duration || 0);

        for (const item of failedItems.value) {
            if (item.timestamp === null) {
                continue;
            }

            regions.addRegion({
                start: item.timestamp,
                end: Math.min(item.timestamp + 1, duration.value || item.timestamp + 1),
                color: item.autoFail ? 'rgba(239,68,68,0.25)' : 'rgba(59,130,246,0.22)',
                drag: false,
                resize: false,
            });
        }
    });

    instance.on('timeupdate', (time) => { currentTime.value = time; });
    instance.on('play', () => { playing.value = true; });
    instance.on('pause', () => { playing.value = false; });
    instance.on('finish', () => { playing.value = false; });
});

onBeforeUnmount(() => { ws.value?.destroy(); });

function acknowledge() {
    router.post(`/${team()}/qa/evaluations/${props.evaluation.id}/acknowledge`, {}, {
        preserveScroll: true,
    });
}
function submitDispute() {
    disputeForm.post(`/${team()}/qa/evaluations/${props.evaluation.id}/dispute`, {
        preserveScroll: true,
        onSuccess: () => {
            disputeOpen.value = false;
            disputeForm.reset();
        },
    });
}
</script>

<template>
    <Head :title="t('QA Evaluation Details')" />
    <div class="flex flex-col gap-6 p-4 md:p-6">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <Heading
                :title="t('Évaluation QA')"
                :description="evaluation.scorecard.name"
            />

            <div class="flex items-center gap-2">
                <Badge variant="outline">{{ evaluation.status_label }}</Badge>

                <Badge v-if="evaluation.auto_failed" variant="destructive">
                    {{ t('AUTO-FAIL') }}
                </Badge>

                <Badge v-else-if="evaluation.passed === false" variant="destructive">
                    {{ t('BELOW THRESHOLD') }}
                </Badge>

                <Badge
                    v-else-if="evaluation.passed === true"
                    class="bg-positive-subtle text-positive-strong"
                >
                    {{ t('PASSED') }}
                </Badge>
            </div>
        </div>

        <div
            v-if="evaluation.passed === false || evaluation.auto_failed"
            class="rounded-lg border border-destructive/40 bg-destructive/5 p-4"
        >
            <p class="font-medium text-destructive">
                {{ t('Cette évaluation nécessite un suivi coaching') }}
            </p>

            <p class="mt-1 text-sm text-muted-foreground">
                {{ t('Score : :score% (seuil :threshold%).', { score: evaluation.total_score ?? '—', threshold: evaluation.scorecard.pass_threshold }) }}
            </p>
        </div>

        <div class="grid gap-6 lg:grid-cols-[30%_1fr]">
            <Card>
                <CardHeader>
                    <CardTitle>{{ t('Enregistrement') }}</CardTitle>
                    <CardDescription class="flex items-center gap-2">
                        <span>{{ evaluation.call_recording?.uniqueid ?? t('Aucun enregistrement') }}</span>
                        <Badge v-if="evaluation.call_recording?.direction" :variant="evaluation.call_recording.direction === 'inbound' ? 'secondary' : 'outline'">
                            {{ evaluation.call_recording.direction === 'inbound' ? t('Entrant') : t('Sortant') }}
                        </Badge>
                    </CardDescription>
                </CardHeader>
                <CardContent class="space-y-4">
                    <template v-if="evaluation.call_recording">
                        <div class="space-y-3 rounded-lg border p-4">
                            <div ref="waveform" class="w-full overflow-hidden rounded-md bg-muted/20" />

                            <div class="flex items-center gap-2">
                                <Button type="button" variant="outline" size="sm" class="h-8 w-8 p-0" @click="skip(-5)">
                                    <SkipBack class="size-3.5" />
                                </Button>
                                <Button type="button" size="sm" class="h-8 w-8 p-0" @click="togglePlay">
                                    <Pause v-if="playing" class="size-3.5" />
                                    <Play v-else class="size-3.5" />
                                </Button>
                                <Button type="button" variant="outline" size="sm" class="h-8 w-8 p-0" @click="skip(5)">
                                    <SkipForward class="size-3.5" />
                                </Button>

                                <Select :model-value="String(playbackRate)" @update:model-value="(v) => setRate(Number(v))">
                                    <SelectTrigger size="sm" class="h-8 w-[84px] rounded-full text-xs">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem v-for="rate in [0.75, 1, 1.25, 1.5, 2]" :key="rate" :value="String(rate)">
                                            {{ rate }}x
                                        </SelectItem>
                                    </SelectContent>
                                </Select>

                                <div class="ml-auto text-xs tabular-nums text-muted-foreground">
                                    {{ formatDuration(Math.floor(currentTime)) }} / {{ formatDuration(duration || evaluation.call_recording?.duration || 0) }}
                                </div>
                            </div>
                        </div>
                    </template>
                    <p
                        v-else class="text-sm text-muted-foreground"
                    >
                        {{ t('Aucun enregistrement associé.') }}
                    </p>

                    <div class="rounded-lg border p-4 text-sm">
                        <p class="font-medium">{{ t('Résumé') }}</p>

                        <div class="mt-2 space-y-1 text-muted-foreground">
                            <p>
                                <span>{{ t('Score') }}:</span>

                                <span class="font-medium text-foreground">
                                    {{ evaluation.total_score ?? '—' }}%
                                </span>
                            </p>
                            <p>
                                <span>{{ t('Seuil') }}:</span>

                                <span>{{ evaluation.scorecard.pass_threshold }}%</span>
                            </p>
                            <p>
                                <span>{{ t('Évaluateur') }}:</span>

                                <span>{{ evaluation.evaluator?.name ?? '—' }}</span>
                            </p>
                            <p>
                                <span>{{ t('Soumise le') }}:</span>

                                <span>{{ formatDateTime(evaluation.submitted_at) }}</span>
                            </p>
                        </div>
                    </div>
                </CardContent>
            </Card>

            <Card>
                <CardHeader>
                    <CardTitle>{{ t('Détails du feedback') }}</CardTitle>
                    <CardDescription>
                        {{ t('Points à améliorer et commentaires du QA.') }}
                    </CardDescription>
                </CardHeader>
                <CardContent class="space-y-4">
                    <div v-if="failedItems.length" class="space-y-2">
                        <p class="text-sm font-medium">
                            {{ t('Critères à revoir') }}
                        </p>

                        <div
                            v-for="(item, index) in failedItems"
                            :key="index"
                            class="rounded-md border border-destructive/20 p-3"
                        >
                            <div class="flex items-start justify-between gap-3">
                                <div>
                                    <p class="font-medium text-sm">{{ item.label }}</p>
                                    <p class="text-xs text-muted-foreground">
                                        {{ t('Score') }}: {{ item.score ?? '—' }} / {{ item.max }}
                                    </p>
                                </div>

                                <Button
                                    v-if="item.timestamp !== null"
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    @click="seek(item.timestamp)"
                                >
                                    {{ t('Écouter') }} {{ formatDuration(item.timestamp) }}
                                </Button>
                            </div>

                            <p
                                v-if="item.comment"
                                class="mt-2 text-sm text-muted-foreground"
                            >
                                {{ item.comment }}
                            </p>
                        </div>
                    </div>

                    <p v-else class="text-sm text-muted-foreground">
                        {{ t('Aucun critère en échec.') }}
                    </p>

                    <div class="space-y-3">
                        <p class="text-sm font-medium">{{ t('Tous les critères') }}</p>

                        <div
                            v-for="topic in evaluation.scorecard.topics"
                            :key="topic.id"
                            class="rounded-lg border p-4 space-y-3"
                        >
                            <p class="font-medium">
                                <span>{{ topic.name }}</span>

                                <span class="text-sm text-muted-foreground">
                                    ({{ topic.weight_percent }}%)
                                </span>
                            </p>

                            <div
                                v-for="criterion in topic.criteria"
                                :key="criterion.id"
                                class="flex items-start justify-between gap-3 border-t pt-3 text-sm"
                            >
                                <div>
                                    <p class="font-medium">{{ criterion.label }}</p>

                                    <p
                                        v-if="items.get(criterion.id)?.comment"
                                        class="text-muted-foreground"
                                    >
                                        {{ items.get(criterion.id)?.comment }}
                                    </p>
                                </div>

                                <div class="text-right text-muted-foreground">
                                    <div>
                                        {{ items.get(criterion.id)?.score_value ?? '—' }} / {{ criterion.max_points }}
                                    </div>

                                    <button
                                        v-if="items.get(criterion.id)?.audio_timestamp_start !== null && items.get(criterion.id)?.audio_timestamp_start !== undefined"
                                        type="button"
                                        class="text-primary underline"
                                        @click="seek(items.get(criterion.id)?.audio_timestamp_start ?? null)"
                                    >
                                        {{ formatDuration(items.get(criterion.id)?.audio_timestamp_start) }}
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div v-if="evaluation.general_notes" class="rounded-md border p-3">
                        <p class="text-sm font-medium">
                            {{ t('Note générale') }}
                        </p>

                        <p class="mt-1 text-sm text-muted-foreground">
                            {{ evaluation.general_notes }}
                        </p>
                    </div>

                    <div v-if="evaluation.dispute_reason" class="rounded-md border p-3">
                        <p class="text-sm font-medium">
                            {{ t('Contestation') }}
                        </p>

                        <p class="mt-1 text-sm text-muted-foreground">
                            {{ evaluation.dispute_reason }}
                        </p>
                    </div>

                    <div
                        v-if="canAcknowledge && (evaluation.status === 'submitted' || evaluation.status === 'acknowledged')"
                        class="flex flex-wrap gap-2 border-t pt-4"
                    >
                        <Button
                            v-if="evaluation.status === 'submitted'"
                            @click="acknowledge"
                        >
                            {{ t('Accuser réception') }}
                        </Button>
                        
                        <Button
                            variant="outline"
                            @click="disputeOpen = true"
                        >
                            {{ t('Contester') }}
                        </Button>
                    </div>
                </CardContent>
            </Card>
        </div>

        <Dialog :open="disputeOpen" @update:open="disputeOpen = $event">
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>{{ t('Contester l’évaluation') }}</DialogTitle>
                    <DialogDescription>
                        {{ t('Expliquez pourquoi cette évaluation doit être revue.') }}
                    </DialogDescription>
                </DialogHeader>

                <Textarea
                    v-model="disputeForm.dispute_reason"
                    :placeholder="t('Raison de la contestation')"
                />
                <DialogFooter>
                    <Button
                        variant="outline"
                        @click="disputeOpen = false"
                    >
                        {{ t('Annuler') }}
                    </Button>

                    <Button
                        :disabled="disputeForm.processing"
                        @click="submitDispute"
                    >
                        {{ t('Envoyer') }}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </div>
</template>
