<script setup lang="ts">
import { t } from '@/lib/i18n';
import { useForm, usePage } from '@inertiajs/vue3';
import axios from 'axios';
import { computed, ref, watch } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import DatePicker from '@/components/DatePicker.vue';
import DateTimePicker from '@/components/DateTimePicker.vue';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/components/ui/sheet';

type CrmField = {
    id: number; name: string; slug: string; type: string; is_required: boolean;
    options: { label: string; value: string }[];
    visible_when?: { field: string; equals?: string; not_equals?: string; present?: string; empty?: string } | null;
    section?: string | null;
};
type CrmObject = { id: number; name: string; slug: string; singular_name: string };
type Payload = {
    object: CrmObject;
    fields: CrmField[];
    record: { id: number; values: Record<string, any> } | null;
    prefill?: Record<string, any>;
    linkContext?: { from_record_id: number; from_record_name: string; from_object_name: string | null; from_object_slug: string | null; relationship_id: number; relationship_name: string } | null;
};

const props = defineProps<{
    open: boolean;
    url: string | null;
}>();
const emit = defineEmits<{ 'update:open': [value: boolean]; saved: [] }>();

const page = usePage();
const slug = computed(() => (page.props.currentTeam as any)?.slug ?? '');
const loading = ref(false);
const payload = ref<Payload | null>(null);

const form = useForm({
    object: '',
    values: {} as Record<string, any>,
    link_to: null as number | null,
    link_relation: null as number | null,
});

watch(() => [props.open, props.url] as const, async ([open, url]) => {
    if (!open || !url) {
        if (!open) payload.value = null;
        return;
    }
    loading.value = true;
    try {
        const { data } = await axios.get(url, { headers: { Accept: 'application/json' } });
        payload.value = data;
        const values: Record<string, any> = {};
        for (const field of data.fields ?? []) {
            values[field.slug] = data.record?.values?.[field.slug] ?? data.prefill?.[field.slug] ?? (field.type === 'checkbox' ? false : '');
        }
        form.clearErrors();
        form.object = data.object?.slug ?? '';
        form.values = values;
        form.link_to = data.linkContext?.from_record_id ?? null;
        form.link_relation = data.linkContext?.relationship_id ?? null;
    } finally {
        loading.value = false;
    }
}, { immediate: true });

const sections = computed(() => {
    const fields = payload.value?.fields ?? [];
    const groups = new Map<string, CrmField[]>();
    for (const field of fields) {
        const name = field.section || 'Informations';
        if (!groups.has(name)) groups.set(name, []);
        groups.get(name)!.push(field);
    }
    return Array.from(groups, ([name, items]) => ({ name, fields: items }));
});

function isVisible(field: CrmField): boolean {
    const rule = field.visible_when as any;
    if (!rule?.field) return true;
    const other = (payload.value?.fields ?? []).find((f) => f.slug === rule.field);
    const actual = other ? form.values[other.slug] : undefined;
    const equals = rule.equals ?? rule.value ?? null;
    if (equals !== null && equals !== undefined && equals !== '') return String(actual ?? '') === String(equals);
    if (rule.not_equals) return String(actual ?? '') !== String(rule.not_equals);
    if (rule.present) return actual !== null && actual !== undefined && String(actual).trim() !== '' && actual !== false;
    if (rule.empty) return actual === null || actual === undefined || String(actual).trim() === '' || actual === false;
    return true;
}

function close() {
    emit('update:open', false);
}

function submit() {
    const record = payload.value?.record;
    const url = record
        ? `/${slug.value}/crm/records/${record.id}`
        : `/${slug.value}/crm/records`;
    const method = record ? 'put' : 'post';
    form[method](url, {
        preserveScroll: true,
        onSuccess: () => {
            emit('saved');
            close();
        },
    });
}
</script>

<template>
    <Sheet :open="open" @update:open="(v) => emit('update:open', v)">
        <SheetContent side="right" class="w-full overflow-y-auto p-6 sm:max-w-2xl">
            <SheetHeader class="pr-8">
                <SheetTitle>
                    {{ payload?.record ? t('Modifier :name', { name: payload?.object?.singular_name ?? '' }) : t('Nouveau :name', { name: payload?.object?.singular_name ?? '' }) }}
                </SheetTitle>
                <SheetDescription>{{ t('Remplissez les informations.') }}</SheetDescription>
            </SheetHeader>

            <div v-if="loading" class="py-10 text-center text-sm text-muted-foreground">{{ t('Chargement...') }}</div>

            <div v-else-if="payload" class="mt-4 flex flex-1 flex-col gap-4">
                <div v-if="payload.linkContext" class="rounded-lg border border-primary/20 bg-primary/5 p-3 text-sm">
                    {{ t('Ce :name sera lié à', { name: payload.object.singular_name.toLowerCase() }) }}
                    <span class="font-medium">{{ payload.linkContext.from_object_name }}</span> :
                    <span class="font-medium">{{ payload.linkContext.from_record_name }}</span>
                    <span class="text-muted-foreground">({{ payload.linkContext.relationship_name }})</span>
                </div>

                <form class="space-y-6" @submit.prevent="submit">
                    <div v-for="section in sections" :key="section.name" class="space-y-4">
                        <h3 class="text-sm font-semibold text-muted-foreground">{{ section.name }}</h3>
                        <div v-for="field in section.fields" v-show="isVisible(field)" :key="field.id" class="grid gap-2">
                            <Label :for="field.slug">
                                {{ field.name }}
                                <span v-if="field.is_required" class="text-destructive">*</span>
                            </Label>

                            <Textarea v-if="field.type === 'textarea'" :id="field.slug" v-model="form.values[field.slug]" />
                            <Select
                                v-else-if="field.type === 'select' || field.type === 'picklist'"
                                :model-value="String(form.values[field.slug] ?? '') || '__none__'"
                                @update:model-value="(v) => { form.values[field.slug] = v === '__none__' ? '' : v; }"
                            >
                                <SelectTrigger :id="field.slug" class="w-full">
                                    <SelectValue :placeholder="t('Sélectionner')" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="__none__">{{ t('Sélectionner') }}</SelectItem>
                                    <SelectItem v-for="option in field.options" :key="option.value" :value="String(option.value)">
                                        {{ option.label }}
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                            <div v-else-if="field.type === 'multiselect'" class="grid gap-2 rounded-md border p-3">
                                <label v-for="option in field.options" :key="option.value" class="flex items-center gap-2 text-sm">
                                    <input type="checkbox" :value="option.value" :checked="Array.isArray(form.values[field.slug]) && (form.values[field.slug] as any[]).includes(option.value)" @change="(e: any) => { const arr = Array.isArray(form.values[field.slug]) ? [...(form.values[field.slug] as any[])] : []; if (e.target.checked) { if (!arr.includes(option.value)) arr.push(option.value); } else { const i = arr.indexOf(option.value); if (i >= 0) arr.splice(i, 1); } (form.values as any)[field.slug] = arr; }" />
                                    <span>{{ option.label }}</span>
                                </label>
                            </div>
                            <div v-else-if="field.type === 'checkbox' || field.type === 'boolean'" class="flex items-center gap-2">
                                <input :id="field.slug" v-model="form.values[field.slug]" type="checkbox" class="size-4" />
                                <span class="text-sm text-muted-foreground">{{ t('Oui / Non') }}</span>
                            </div>
                            <DatePicker v-else-if="field.type === 'date'" :id="field.slug" v-model="form.values[field.slug]" :placeholder="t('Choisir une date')" />
                            <DateTimePicker v-else-if="field.type === 'datetime'" :id="field.slug" v-model="form.values[field.slug]" :placeholder="t('Choisir date et heure')" />
                            <Input
                                v-else
                                :id="field.slug"
                                v-model="form.values[field.slug]"
                                :type="field.type === 'number' || field.type === 'decimal' || field.type === 'currency' ? 'number' : field.type === 'email' ? 'email' : field.type === 'phone' ? 'tel' : field.type === 'url' || field.type === 'image' ? 'url' : 'text'"
                                :step="field.type === 'decimal' || field.type === 'currency' ? '0.01' : undefined"
                                :placeholder="field.type === 'image' ? t('URL de l’image (https://...)') : field.type === 'url' ? 'https://...' : undefined"
                            />

                            <InputError :message="(form.errors as any)[`values.${field.slug}`] || (form.errors as any)[field.slug]" />
                        </div>
                    </div>

                    <div class="flex gap-2 pt-2">
                        <Button type="submit" :disabled="form.processing">{{ t('Enregistrer') }}</Button>
                        <Button type="button" variant="outline" @click="close">{{ t('Annuler') }}</Button>
                    </div>
                </form>
            </div>
        </SheetContent>
    </Sheet>
</template>
