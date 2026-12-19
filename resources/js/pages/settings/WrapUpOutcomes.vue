<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import { Plus, Trash2 } from '@lucide/vue';
import { t } from '@/lib/i18n';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { edit, update } from '@/routes/wrap-up-outcomes';

type Outcome = { value: string; label: string };

const props = defineProps<{
    outcomes: Outcome[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: t("Résultats d'appel"), href: edit().url }],
    },
});

const form = useForm<{ outcomes: Outcome[] }>({
    outcomes: props.outcomes.map((o) => ({ ...o })),
});

function addOutcome() {
    form.outcomes.push({ value: '', label: '' });
}

function removeOutcome(index: number) {
    form.outcomes.splice(index, 1);
}

function save() {
    form.put(update().url, { preserveScroll: true });
}
</script>

<template>
    <Head :title="t('Résultats d\'appel')" />

    <div class="space-y-6">
        <Heading
            :title="t('Résultats d\'appel')"
            :description="t('Configurez les entrées de clôture (wrap-up) disponibles pour les agents après un appel.')"
            variant="small"
        />

        <Card>
            <CardHeader>
                <CardTitle>{{ t('Entrées de wrap-up') }}</CardTitle>
                <CardDescription>{{ t('Ces options apparaissent quand un agent qualifie un appel.') }}</CardDescription>
            </CardHeader>
            <CardContent class="space-y-4">
                <div v-for="(outcome, index) in form.outcomes" :key="index" class="flex items-start gap-2">
                    <div class="grid flex-1 gap-2 sm:grid-cols-2">
                        <Input v-model="outcome.label" :placeholder="t('Libellé (ex: Vente)')" />
                        <Input v-model="outcome.value" :placeholder="t('Code (optionnel, auto)')" />
                    </div>
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon"
                        class="text-destructive hover:text-destructive"
                        :aria-label="t('Supprimer')"
                        :disabled="form.outcomes.length <= 1"
                        @click="removeOutcome(index)"
                    >
                        <Trash2 class="size-4" />
                    </Button>
                </div>

                <InputError :message="form.errors.outcomes" />

                <div class="flex flex-wrap gap-2">
                    <Button type="button" variant="outline" @click="addOutcome">
                        <Plus class="size-4" />
                        {{ t('Ajouter') }}
                    </Button>
                    <Button type="button" :disabled="form.processing" @click="save">
                        {{ t('Enregistrer') }}
                    </Button>
                </div>
            </CardContent>
        </Card>
    </div>
</template>
