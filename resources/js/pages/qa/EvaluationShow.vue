<script setup lang="ts">
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { toast } from 'vue-sonner';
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
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import {
    Stepper,
    StepperDescription,
    StepperIndicator,
    StepperItem,
    StepperSeparator,
    StepperTitle,
    StepperTrigger,
} from '@/components/ui/stepper';
import { formatDuration } from '@/lib/format';
import { t } from '@/lib/i18n';

import type { Criterion, Item, Topic } from '@/types';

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
            name:string;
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
    canManage: boolean;
    canAcknowledge: boolean;
}>();

const waveform = ref<HTMLElement|null>(null);
const ws = ref<WaveSurfer|null>(null);
const wsRegions = ref<any>(null);
const currentTime = ref(0);
const duration = ref(props.evaluation.call_recording?.duration ?? 0);
const playbackRate = ref(1);
const playing = ref(false);
const disputeOpen = ref(false);
const currentStep = ref(1);
const totalSteps = computed(() => props.evaluation.scorecard.topics.length);
const currentTopic = computed(() => props.evaluation.scorecard.topics[currentStep.value - 1] ?? props.evaluation.scorecard.topics[0]);

const initialItems: Record<string, any> = {};

for (const item of props.evaluation.items) {
    initialItems[item.criterion_id] = { ...item };
}

const form = useForm({
    general_notes: props.evaluation.general_notes ?? '',
    submit_evaluation: false,
    items: initialItems as Record<string, {
        score_value: number | null;
        selected_option: string | null;
        comment: string | null;
        audio_timestamp_start: number | null;
        audio_timestamp_end: number | null;
    }>,
});

const isDraft = computed(() => props.evaluation.status === 'draft');
const canEdit = computed(() => props.canManage && isDraft.value);

function itemFor(criterionId: string) {
    if (!form.items[criterionId]) {
        form.items[criterionId] = {
            score_value: null,
            selected_option: null,
            comment: null,
            audio_timestamp_start: null,
            audio_timestamp_end: null,
        };
    }
    return form.items[criterionId];
}

function setBoolean(criterion: Criterion, value: boolean) {
    const item = itemFor(criterion.id);

    item.selected_option = value ? 'yes' : 'no';
    item.score_value = value ? criterion.max_points : 0;
}

function setScale(criterion: Criterion, value: number) {
    const item = itemFor(criterion.id);

    item.selected_option = String(value);
    item.score_value = Number((((value - 1) / 4) * criterion.max_points).toFixed(2));
}

function setChoice(criterion: Criterion, option: { label: string; points: number}) {
    const item = itemFor(criterion.id);

    item.selected_option = option.label;
    item.score_value = Number(option.points);
}

function syncMarkers() {
    if (!wsRegions.value) {
        return;
    }

    wsRegions.value.clearRegions();
    
    for (const topic of props.evaluation.scorecard.topics) {
        for (const criterion of topic.criteria) {
            const item = form.items[criterion.id];
            const start = item?.audio_timestamp_start;

            if (start === null || start === undefined) {
                continue;
            }

            wsRegions.value.addRegion({
                start,
                end: Math.min(start + 1, (duration.value || start + 1)),
                color: criterion.is_auto_fail
                    ? 'rgba(239,68,68,0.25)'
                    : 'rgba(59,130,246,0.22)',
                drag: false,
                resize: false,
            });
        }
    }
}

function pinTime(criterionId: string) {
    itemFor(criterionId).audio_timestamp_start = Math.floor(currentTime.value);
    syncMarkers();
}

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
    playbackRate.value = rate;
    ws.value?.setPlaybackRate(rate);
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
        syncMarkers();
    });
    instance.on('timeupdate', (time) => { currentTime.value = time; });
    instance.on('play', () => { playing.value = true; });
    instance.on('pause', () => { playing.value = false; });
    instance.on('finish', () => { playing.value = false; });
});

onBeforeUnmount(() => {
    ws.value?.destroy();
});

const preview = computed(() => {
    let total = 0;
    let autoFailed = false;

    for (const topic of props.evaluation.scorecard.topics) {
        const topicMax = topic.criteria.reduce((s, c) => s + Number(c.max_points), 0);
        let earned = 0;

        for (const criterion of topic.criteria) {
            const item = form.items[criterion.id];
            const score = Number(item?.score_value ?? 0);

            earned += Math.max(0, Math.min(Number(criterion.max_points), score));

            if (criterion.is_auto_fail) {
                if (criterion.type === 'boolean' && item?.selected_option === 'no') {
                    autoFailed = true;
                }

                if (criterion.type === 'scale_1_5' && Number(item?.selected_option) === 1) {
                    autoFailed = true;
                }

                if (criterion.type === 'multiple_choice' && item?.selected_option && score <= 0) {
                    autoFailed = true;
                }
            }
        }

        total += topicMax > 0 ? (earned / topicMax) * Number(topic.weight_percent) : 0;
    }

    if (autoFailed) {
        total = 0;
    }

    return {
        total: Number(total.toFixed(2)), autoFailed,
        passed: !autoFailed && total >= Number(props.evaluation.scorecard.pass_threshold),
    };
});

const failedCriteria = computed(() => {
    const rows: Array<{
        label: string;
        timestamp: number | null;
        comment: string | null;
        autoFail: boolean;
    }> = [];
    
    for (const topic of props.evaluation.scorecard.topics) {
        for (const criterion of topic.criteria) {
            const item = form.items[criterion.id];
            const score = Number(item?.score_value ?? 0);

            if (item && score < Number(criterion.max_points)) {
                rows.push({
                    label: criterion.label,
                    timestamp: item.audio_timestamp_start ?? null,
                    comment: item.comment ?? null,
                    autoFail: criterion.is_auto_fail && score <= 0,
                });
            }
        }
    }

    return rows;
});

function saveDraft() {
    form.submit_evaluation = false;

    form.put(`/${team()}/qa/evaluations/${props.evaluation.id}`, {
        preserveScroll: true,
        onSuccess: () => toast.success(t('Brouillon enregistré.')),
        onError: (errors) => toast.error(Object.values(errors).flat().join(' ') || t('Impossible d’enregistrer le brouillon.')),
    });
}

function submitEvaluation() {
    form.submit_evaluation = true;

    form.put(`/${team()}/qa/evaluations/${props.evaluation.id}`, {
        preserveScroll: true,
        onSuccess: () => toast.success(t('Évaluation soumise.')),
        onError: (errors) => toast.error(Object.values(errors).flat().join(' ') || t('Impossible de soumettre l’évaluation.')),
    });
}

function acknowledge() {
    router.post(`/${team()}/qa/evaluations/${props.evaluation.id}/acknowledge`, {}, {
        preserveScroll: true,
    });
}

const disputeForm = useForm({ dispute_reason: '' });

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
    <Head :title="t('Évaluation QA')" />
    <div class="flex flex-col gap-6 p-4 md:p-6">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <Heading
                :title="t('Évaluation QA')"
                :description="`${evaluation.scorecard.name} · ${evaluation.agent?.name ?? t('Agent inconnu')}`"
            />
            
            <div class="flex items-center gap-2">
                <Badge variant="outline">
                    {{ evaluation.status_label }}
                </Badge>

                <Badge v-if="evaluation.auto_failed" variant="destructive">
                    {{ t('ÉCHEC AUTO') }}
                </Badge>
                
                <Badge v-else-if="evaluation.passed === false" variant="destructive">
                    {{ t('SOUS LE SEUIL') }}
                </Badge>
                
                <Badge v-else-if="evaluation.passed === true" variant="secondary">
                    {{ t('RÉUSSI') }}
                </Badge>
            </div>
        </div>

        <div
            v-if="evaluation.passed === false || evaluation.auto_failed"
            class="rounded-lg border border-destructive/40 bg-destructive/5 p-4"
        >
            <p class="font-medium text-destructive">
                {{ t('Notation en échec') }}
            </p>
            <p class="text-sm text-muted-foreground">
                {{ t('This evaluation requires coaching review. Score: :score% (threshold :threshold%).', { score: evaluation.total_score ?? preview.total, threshold: evaluation.scorecard.pass_threshold }) }}
            </p>
        </div>

        <div class="grid gap-6 xl:grid-cols-[30%_1fr]">
            <Card>
                <CardHeader>
                    <CardTitle>
                        {{ t('Enregistrement de l’appel') }}
                    </CardTitle>
                    <CardDescription class="flex items-center gap-2">
                        <span>{{ evaluation.call_recording?.uniqueid ?? t('Aucun enregistrement associé') }}</span>
                        <Badge v-if="evaluation.call_recording?.direction" :variant="evaluation.call_recording.direction === 'inbound' ? 'secondary' : 'outline'">
                            {{ evaluation.call_recording.direction === 'inbound' ? t('Entrant') : t('Sortant') }}
                        </Badge>
                    </CardDescription>
                </CardHeader>
                <CardContent class="space-y-4">
                    <template v-if="evaluation.call_recording">
                        <div class="rounded-lg border p-4 space-y-3">
                            <div ref="waveform" class="w-full overflow-hidden rounded-md bg-muted/20" />

                            <div class="flex items-center gap-2">
                                <Button
                                    type="button"
                                    variant="icon"
                                    size="xs"
                                    class="h-6 w-6 p-0"
                                    @click="skip(-5)"
                                >
                                    <SkipBack class="size-3.5" />
                                </Button>
                                <Button
                                    type="button"
                                    variant="icon"
                                    size="xs"
                                    class="h-6 w-6 p-0"
                                    @click="togglePlay"
                                >
                                    <Pause v-if="playing" class="size-3.5" />
                                    <Play v-else class="size-3.5" />
                                </Button>
                                <Button
                                    type="button"
                                    variant="icon"
                                    size="xs"
                                    class="h-6 w-6 p-0"
                                    @click="skip(5)"
                                >
                                    <SkipForward class="size-3.5" />
                                </Button>
                                <Select
                                    :model-value="String(playbackRate)"
                                    @update:model-value="(v) => setRate(Number(v))"
                                >
                                    <SelectTrigger
                                        size="sm"
                                        class="h-6 rounded-full text-xs"
                                    >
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

                        <div v-if="failedCriteria.length" class="space-y-2">
                            <p class="text-sm font-medium">
                                {{ t('Marqueurs des critères en échec') }}
                            </p>
                            
                            <div class="flex flex-wrap gap-2">
                                <Button
                                    v-for="(item, i) in failedCriteria.filter((x) => x.timestamp !== null)"
                                    :key="i"
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    @click="seek(item.timestamp)"
                                >
                                    {{ item.label }} · {{ formatDuration(item.timestamp) }}
                                </Button>
                            </div>
                        </div>
                    </template>

                    <p v-else class="text-sm text-muted-foreground">
                        {{ t('Aucun enregistrement associé à cette évaluation.') }}
                    </p>

                    <div class="rounded-lg border p-4">
                        <p class="text-sm font-medium">{{ t('Aperçu du score') }}</p>

                        <p class="mt-2 text-2xl font-semibold">{{ preview.total }}%</p>

                        <p class="text-sm text-muted-foreground">
                            <span>{{ t('Seuil') }}:</span>

                            <span>{{ evaluation.scorecard.pass_threshold }}%</span>
                        </p>

                        <p
                            v-if="preview.autoFailed"
                            class="mt-2 text-sm font-medium text-destructive"
                        >
                            {{ t('Échec automatique déclenché') }}
                        </p>

                        <p
                            v-else
                            class="mt-2 text-sm"
                            :class="preview.passed ? 'text-positive-strong' : 'text-destructive'"
                        >
                            {{ preview.passed ? t('Au-dessus du seuil') : t('Sous le seuil') }}
                        </p>
                    </div>
                </CardContent>
            </Card>

            <Card>
                <CardHeader>
                    <CardTitle>{{ t('Grille d’évaluation') }}</CardTitle>
                    <CardDescription>
                        {{ canEdit ? t('Notez chaque critère et épinglez les moments utiles pour le coaching.') : t('Consultez l’évaluation soumise.') }}
                    </CardDescription>
                </CardHeader>
                <CardContent class="space-y-4">
                    <Stepper v-if="totalSteps > 0" class="w-full items-start gap-2">
                        <template
                            v-for="(topic, index) in evaluation.scorecard.topics"
                            :key="topic.id"
                        >
                            <StepperItem
                                :step="index + 1"
                                :active="currentStep === index + 1"
                                :completed="currentStep > index + 1"
                                class="flex-1"
                            >
                                <StepperTrigger
                                    class="w-full"
                                    @click="currentStep = index + 1"
                                >
                                    <StepperIndicator
                                        :step="index + 1"
                                        :active="currentStep === index + 1"
                                        :completed="currentStep > index + 1"
                                    />

                                    <div class="hidden sm:block">
                                        <StepperTitle>
                                            {{ topic.name }}
                                        </StepperTitle>
                                        <StepperDescription>
                                            {{ topic.weight_percent }}%
                                        </StepperDescription>
                                    </div>
                                </StepperTrigger>
                            </StepperItem>
                            <StepperSeparator
                                v-if="index < totalSteps - 1"
                                class="mt-4 hidden sm:block"
                            />
                        </template>
                    </Stepper>

                    <div v-if="currentTopic" class="rounded-lg border p-4 space-y-4">
                        <div class="flex items-start justify-between gap-3">
                            <div>
                                <p class="font-medium">
                                    <span>{{ currentTopic.name }}</span>

                                    <span class="text-sm text-muted-foreground">
                                        ({{ currentTopic.weight_percent }}%)
                                    </span>
                                </p>

                                <p
                                    v-if="currentTopic.description"
                                    class="text-sm text-muted-foreground"
                                >
                                    {{ currentTopic.description }}
                                </p>
                            </div>

                            <p class="text-sm text-muted-foreground">
                                {{ t('Sujet :n sur :total', { n: currentStep, total: totalSteps }) }}
                            </p>
                        </div>

                        <div
                            v-for="criterion in currentTopic.criteria"
                            :key="criterion.id"
                            class="space-y-2 rounded-md border p-3"
                        >
                            <div class="flex items-start justify-between gap-3">
                                <div>
                                    <p class="font-medium text-sm">
                                        <span>{{ criterion.label }}</span>

                                        <span
                                            v-if="criterion.is_auto_fail"
                                            class="text-destructive"
                                        >
                                            (auto-fail)
                                        </span>
                                    </p>

                                    <p
                                        v-if="criterion.help_text"
                                        class="text-xs text-muted-foreground"
                                    >
                                        {{ criterion.help_text }}
                                    </p>
                                </div>

                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    @click="pinTime(criterion.id)"
                                    :disabled="!canEdit"
                                >
                                    {{ t('Épingler le temps') }}
                                </Button>
                            </div>

                            <div class="flex flex-wrap gap-2">
                                <template v-if="criterion.type === 'boolean'">
                                    <Button
                                        type="button"
                                        size="sm"
                                        :variant="itemFor(criterion.id).selected_option === 'yes' ? 'default' : 'outline'"
                                        :disabled="!canEdit"
                                        @click="setBoolean(criterion, true)"
                                    >
                                        {{ t('Oui') }}
                                    </Button>
                                    
                                    <Button
                                        type="button"
                                        size="sm"
                                        :variant="itemFor(criterion.id).selected_option === 'no' ? 'destructive' : 'outline'"
                                        :disabled="!canEdit"
                                        @click="setBoolean(criterion, false)"
                                    >
                                        {{ t('Non') }}
                                    </Button>
                                </template>

                                <template v-else-if="criterion.type === 'scale_1_5'">
                                    <Button
                                        v-for="n in [1,2,3,4,5]"
                                        :key="n"
                                        type="button"
                                        size="sm"
                                        :variant="Number(itemFor(criterion.id).selected_option) === n ? 'default' : 'outline'"
                                        :disabled="!canEdit"
                                        @click="setScale(criterion, n)"
                                    >
                                        {{ n }}
                                    </Button>
                                </template>

                                <template v-else>
                                    <Button
                                        v-for="option in criterion.options_json"
                                        :key="option.label"
                                        type="button"
                                        size="sm"
                                        :variant="itemFor(criterion.id).selected_option === option.label ? 'default' : 'outline'"
                                        :disabled="!canEdit"
                                        @click="setChoice(criterion, option)"
                                    >
                                        {{ option.label }}
                                    </Button>
                                </template>
                            </div>

                            <div class="grid gap-2 md:grid-cols-[1fr_auto]">
                                <Textarea
                                    v-model="itemFor(criterion.id).comment"
                                    :disabled="!canEdit"
                                    :placeholder="t('Commentaire / note de coaching')"
                                    class="min-h-20"
                                />
                                
                                <div class="text-xs text-muted-foreground space-y-1">
                                    <div>
                                        {{ t('Score') }}: {{ itemFor(criterion.id).score_value ?? '—' }} / {{ criterion.max_points }}
                                    </div>

                                    <div>
                                        {{ t('Épinglé') }}: {{ itemFor(criterion.id).audio_timestamp_start !== null ? formatDuration(itemFor(criterion.id).audio_timestamp_start) : '—' }}
                                    </div>
                                    
                                    <Button
                                        v-if="itemFor(criterion.id).audio_timestamp_start !== null"
                                        type="button"
                                        variant="ghost"
                                        size="sm"@click="seek(itemFor(criterion.id).audio_timestamp_start)"
                                    >
                                        {{ t('Aller') }}
                                    </Button>
                                </div>
                            </div>
                        </div>

                        <div class="flex items-center justify-between gap-2 border-t pt-4">
                            <Button
                                type="button"
                                variant="outline"
                                :disabled="currentStep <= 1"
                                @click="currentStep -= 1"
                            >
                                {{ t('Sujet précédent') }}
                            </Button>
                            
                            <Button
                                type="button"
                                variant="outline"
                                :disabled="currentStep >= totalSteps"
                                @click="currentStep += 1"
                            >
                                {{ t('Sujet suivant') }}
                            </Button>
                        </div>
                    </div>

                    <div class="grid gap-2">
                        <Label>{{ t('Notes générales') }}</Label>

                        <Textarea v-model="form.general_notes" :disabled="!canEdit" />
                    </div>

                    <p
                        v-if="Object.keys(form.errors).length"
                        class="text-sm text-destructive"
                    >
                        {{ Object.values(form.errors).flat().join(' ') }}
                    </p>

                    <div v-if="canEdit" class="flex flex-wrap gap-2">
                        <Button
                            variant="outline"
                            :disabled="form.processing"
                            @click="saveDraft"
                        >
                            {{ t('Enregistrer le brouillon') }}
                        </Button>
                        
                        <Button
                            :disabled="form.processing"
                            @click="submitEvaluation"
                        >
                            {{ t('Soumettre l’évaluation') }}
                        </Button>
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
                        
                        <Button variant="outline" @click="disputeOpen = true">
                            {{ t('Contester') }}
                        </Button>
                    </div>

                    <div v-if="evaluation.dispute_reason" class="rounded-md border p-3 text-sm">
                        <p class="font-medium">
                            {{ t('Raison de la contestation') }}
                        </p>

                        <p class="text-muted-foreground">
                            {{ evaluation.dispute_reason }}
                        </p>
                    </div>
                </CardContent>
            </Card>
        </div>

        <Dialog :open="disputeOpen" @update:open="disputeOpen = $event">
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>
                        {{ t('Contester l’évaluation') }}
                    </DialogTitle>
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
                        {{ t('Envoyer la contestation') }}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </div>
</template>
