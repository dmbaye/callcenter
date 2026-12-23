<script setup lang="ts">
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { toast } from 'vue-sonner';
import { Copy, Plus, Trash2 } from '@lucide/vue';

import Heading from '@/components/Heading.vue';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { t } from '@/lib/i18n';

import type { Criterion, Scorecard, Topic } from '@/types';

const page = usePage();
const team = () => (page.props.currentTeam as any)?.slug;

const props = defineProps<{ scorecards: Scorecard[]; canManage: boolean }>();
const editingId = ref<string|null>(null);

function emptyCriterion(): Criterion {
    return {
        label: '',
        help_text: '',
        type: 'boolean',
        options_json: [
            { label: 'Yes', points: 1 },
            { label: 'No', points: 0 },
        ],
        max_points: 1,
        is_auto_fail:
        false,
        sort_order: 0,
    };
}

function emptyTopic(): Topic {
    return {
        name: '',
        description: '',
        weight_percent: 100,
        sort_order: 0,
        criteria: [emptyCriterion()],
    };
}

const form = useForm({
    name: '',
    description: '',
    pass_threshold: 80,
    notify_supervisor_on_autofail: false,
    is_active: true,
    topics: [emptyTopic()] as Topic[],
});

const weightSum = computed(() => form.topics.reduce((sum, topic) => sum + Number(topic.weight_percent || 0), 0));

function addTopic() {
    form.topics.push({ ...emptyTopic(), weight_percent: 0, sort_order: form.topics.length });
}

function removeTopic(index: number) {
    form.topics.splice(index, 1);
}

function addCriterion(topic: Topic) {
    topic.criteria.push({ ...emptyCriterion(), sort_order: topic.criteria.length });
}

function removeCriterion(topic: Topic, index: number) {
    topic.criteria.splice(index, 1);
}

function edit(scorecard: Scorecard) {
    editingId.value = scorecard.id;
    form.name = scorecard.name;
    form.description = scorecard.description ?? '';
    form.pass_threshold = Number(scorecard.pass_threshold);
    form.notify_supervisor_on_autofail = scorecard.notify_supervisor_on_autofail;
    form.is_active = scorecard.is_active;
    form.topics = (scorecard.topics || []).map((topic: any, ti: number) => ({
        name: topic.name,
        description: topic.description ?? '',
        weight_percent: Number(topic.weight_percent),
        sort_order: topic.sort_order ?? ti,
        criteria: (topic.criteria || []).map((c: any, ci: number) => ({
            label: c.label,
            help_text: c.help_text ?? '',
            type: c.type,
            options_json: c.options_json?.length ? c.options_json : [{ label: 'Yes', points: 1 }, { label: 'No', points: 0 }],
            max_points: Number(c.max_points),
            is_auto_fail: Boolean(c.is_auto_fail),
            sort_order: c.sort_order ?? ci,
        })),
    }));
}

function resetForm() {
    editingId.value = null;
    form.reset();
    form.topics = [emptyTopic()];
}

function save() {
    if (editingId.value) {
        form.put(`/${team()}/qa/scorecards/${editingId.value}`, {
            preserveScroll: true,
            onSuccess: () => { toast.success(t('Grille enregistrée.')); resetForm(); },
        });
        return;
    }
    form.post(`/${team()}/qa/scorecards`, {
        preserveScroll: true,
        onSuccess: () => { toast.success(t('Grille créée.')); resetForm(); },
    });
}

function cloneScorecard(id: string) {
    router.post(`/${team()}/qa/scorecards/${id}/clone`, {}, { preserveScroll: true });
}
</script>

<template>
    <Head :title="t('Grilles QA')" />
    <div class="flex flex-col gap-6 p-4 md:p-6">
        <Heading
            :title="t('Grilles QA')"
            :description="t('Créez des grilles d\'évaluations pondérées pour les évaluations d’appels.')"
        />

        <Card v-if="canManage">
            <CardHeader>
                <CardTitle>
                    {{ editingId ? t('Modifier la grille') : t('Nouvelle grille') }}
                </CardTitle>
                <CardDescription>
                    {{ t('Le total des poids doit faire 100 %. Les grilles déjà utilisées sont versionnées lors des modifications.') }}
                </CardDescription>
            </CardHeader>
            <CardContent class="space-y-4">
                <div class="grid gap-4 md:grid-cols-2">
                    <div class="grid gap-2">
                        <Label>{{ t('Nom') }}</Label>
                        <Input v-model="form.name" />
                    </div>

                    <div class="grid gap-2">
                        <Label>{{ t('Seuil de réussite (%)') }}</Label>

                        <Input
                            v-model.number="form.pass_threshold"
                            type="number"
                            min="0"
                            max="100"
                            step="0.01"
                        />
                    </div>
                </div>
                <div class="grid gap-2">
                    <Label>{{ t('Description') }}</Label>

                    <Textarea v-model="form.description" />
                </div>
                <div class="flex flex-wrap gap-6">
                    <label class="flex items-center gap-2 text-sm">
                        <Checkbox
                            :model-value="form.notify_supervisor_on_autofail"
                            @update:model-value="(v) => form.notify_supervisor_on_autofail = Boolean(v)"
                        />

                        {{ t('Notifier les superviseurs en cas d’échec automatique') }}
                    </label>

                    <label class="flex items-center gap-2 text-sm">
                        <Checkbox
                            :model-value="form.is_active"
                            @update:model-value="(v) => form.is_active = Boolean(v)"
                        />

                        {{ t('Active') }}
                    </label>
                </div>

                <div class="flex items-center justify-between rounded-md border p-3">
                    <div>
                        <p class="font-medium">{{ t('Sujets') }}</p>
                        <p class="text-sm text-muted-foreground">
                            {{ t('Total des poids : :sum%', { sum: weightSum.toFixed(2) }) }}
                        </p>
                    </div>
                    <Button
                        type="button"
                        variant="outline"
                        @click="addTopic"
                    >
                        <Plus class="size-4" />

                        {{ t('Ajouter un sujet') }}
                    </Button>
                </div>

                <div
                    v-for="(topic, ti) in form.topics"
                    :key="ti"
                    class="space-y-3 rounded-lg border p-4"
                >
                    <div class="flex items-start gap-3">
                        <div class="grid flex-1 gap-3 md:grid-cols-3">
                            <div class="grid gap-2">
                                <Label>{{ t('Nom du sujet') }}</Label>

                                <Input v-model="topic.name" />
                            </div>

                            <div class="grid gap-2">
                                <Label>{{ t('Poids %') }}</Label>

                                <Input
                                    v-model.number="topic.weight_percent"
                                    type="number"
                                    min="0"
                                    max="100"
                                    step="0.01"
                                />
                            </div>

                            <div class="grid gap-2">
                                <Label>{{ t('Description') }}</Label>

                                <Input v-model="topic.description" />
                            </div>
                        </div>
                        <Button
                            type="button"
                            variant="ghost"
                            size="icon"
                            @click="removeTopic(ti)"
                        >
                            <Trash2 class="size-4 text-destructive" />
                        </Button>
                    </div>

                    <div class="space-y-2">
                        <div class="flex items-center justify-between">
                            <p class="text-sm font-medium">
                                {{ t('Critères') }}
                            </p>

                            <Button
                                type="button"
                                variant="ghost"
                                size="sm"
                                @click="addCriterion(topic)"
                            >
                                <Plus class="size-4" />{{ t('Ajouter un critère') }}
                            </Button>
                        </div>

                        <div
                            v-for="(criterion, ci) in topic.criteria"
                            :key="ci"
                            class="grid gap-2 rounded-md border p-3 md:grid-cols-6"
                        >
                            <div class="grid gap-1 md:col-span-2">
                                <Label>{{ t('Libellé') }}</Label>

                                <Input v-model="criterion.label" />
                            </div>

                            <div class="grid gap-1">
                                <Label>{{ t('Type') }}</Label>

                                <select
                                    v-model="criterion.type"
                                    class="border-input h-9 rounded-md border bg-background px-2 text-sm"
                                >
                                    <option value="boolean">Boolean</option>
                                    <option value="scale_1_5">Scale 1-5</option>
                                    <option value="multiple_choice">Multiple choice</option>
                                </select>
                            </div>

                            <div class="grid gap-1">
                                <Label>{{ t('Points max') }}</Label>

                                <Input
                                    v-model.number="criterion.max_points"
                                    type="number"
                                    min="0.01"
                                    step="0.01"
                                />
                            </div>

                            <div class="flex items-end gap-2 pb-1">
                                <label class="flex items-center gap-2 text-sm">
                                    <Checkbox
                                        :model-value="criterion.is_auto_fail"
                                            @update:model-value="(v) => criterion.is_auto_fail = Boolean(v)"
                                    />

                                    {{ t('Échec auto') }}
                                </label>
                            </div>

                            <div class="flex items-end justify-end pb-1">
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="icon"
                                    @click="removeCriterion(topic, ci)"
                                >
                                    <Trash2 class="size-4 text-destructive" />
                                </Button>
                            </div>

                            <div class="grid gap-1 md:col-span-3">
                                <Label>{{ t('Aide') }}</Label>

                                <Input v-model="criterion.help_text" />
                            </div>

                            <div
                                v-if="criterion.type === 'multiple_choice'"
                                class="grid gap-1 md:col-span-3"
                            >
                                <Label>
                                    {{ t('Options (libellé:points, séparées par des virgules)') }}
                                </Label>

                                <Input
                                    :model-value="criterion.options_json.map((o) => `${o.label}:${o.points}`).join(', ')"
                                    @update:model-value="(v) => criterion.options_json = String(v).split(',').map((part) => part.trim()).filter(Boolean).map((part) => { const [label, points] = part.split(':'); return { label: (label || '').trim(), points: Number(points || 0) }; })"
                                />
                            </div>
                        </div>
                    </div>
                </div>

                <div class="flex gap-2">
                    <Button
                        @click="save"
                        :disabled="form.processing"
                    >
                        {{ editingId ? t('Enregistrer la version') : t('Créer la grille') }}
                    </Button>
                    
                    <Button
                        v-if="editingId"
                        variant="outline"
                        @click="resetForm"
                    >
                        {{ t('Annuler') }}
                    </Button>
                </div>
            </CardContent>
        </Card>

        <div class="grid gap-4">
            <Card v-for="scorecard in scorecards" :key="scorecard.id">
                <CardHeader class="flex-row items-start justify-between gap-4 space-y-0">
                    <div>
                        <CardTitle>
                            {{ scorecard.name }}
                            <span class="text-sm font-normal text-muted-foreground">
                                v{{ scorecard.version }}
                            </span>
                        </CardTitle>
                        <CardDescription>
                            {{ scorecard.description || t('Aucune description') }}
                        </CardDescription>
                    </div>
                    <div class="flex gap-2">
                        <Button
                            v-if="canManage"
                            variant="outline"
                            size="sm"
                            @click="edit(scorecard)"
                        >
                            {{ t('Modifier') }}
                        </Button>
                        
                        <Button
                            v-if="canManage"
                            variant="outline"
                            size="sm"
                            @click="cloneScorecard(scorecard.id)"
                        >
                            <Copy class="size-4" />

                            {{ t('Dupliquer') }}
                        </Button>
                    </div>
                </CardHeader>
                <CardContent class="text-sm text-muted-foreground">
                    {{ t('Seuil') }}: {{ scorecard.pass_threshold }}% · {{ t('Sujets') }}: {{ scorecard.topics_count }} · {{ t('Évaluations') }}: {{ scorecard.evaluations_count }}
                    <span
                        v-if="!scorecard.is_active"
                        class="ml-2 rounded bg-muted px-2 py-0.5 text-xs"
                    >
                        {{ t('Inactive') }}
                    </span>
                </CardContent>
            </Card>
        </div>
    </div>
</template>
