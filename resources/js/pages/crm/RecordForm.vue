<script setup lang="ts">
import { t } from '@/lib/i18n';
import { Head, router, Link, useForm, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import DatePicker from '@/components/DatePicker.vue';
import DateTimePicker from '@/components/DateTimePicker.vue';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/components/ui/sheet';
import type { Team } from '@/types';

type CrmField = {
    id: number;
    name: string;
    slug: string;
    type: string;
    is_required: boolean;
    options: { label: string; value: string }[];
    visible_when?: { field: string; equals?: string; not_equals?: string; present?: string; empty?: string } | null;
    section?: string | null;
};

const props = defineProps<{
    object: { id: number; name: string; slug: string; singular_name: string };
    fields: CrmField[];
    record: { id: number; values: Record<string, any> } | null;
    prefill?: Record<string, any>;
    linkContext?: { from_record_id: number; from_record_name: string; from_object_name: string | null; from_object_slug: string | null; relationship_id: number; relationship_name: string } | null;
}>();

defineOptions({
    layout: (props: { currentTeam?: Team | null }) => ({
        breadcrumbs: [
            { title: 'CRM', href: props.currentTeam ? `/${props.currentTeam.slug}/crm` : '/' },
        ],
    }),
});

const page = usePage();
const slug = computed(() => page.props.currentTeam?.slug ?? '');
const sections = computed(() => {
    const names = Array.from(new Set(props.fields.map((f) => f.section || t('Général'))));
    return names.map((name) => ({ name, fields: props.fields.filter((f) => (f.section || t('Général')) === name) }));
});

const initialValues: Record<string, any> = {};
for (const field of props.fields) {
    initialValues[field.slug] = props.record?.values?.[field.slug] ?? props.prefill?.[field.slug] ?? (field.type === 'checkbox' ? false : '');
}

const form = useForm({
    object: props.object.slug,
    values: initialValues,
    link_to: props.linkContext?.from_record_id ?? null,
    link_relation: props.linkContext?.relationship_id ?? null,
});

function isVisible(field: CrmField): boolean {
    const rule = field.visible_when;
    if (!rule?.field) return true;
    const actual = String(form.values[rule.field] ?? '');
    if ((rule as any).not_equals !== undefined) return actual !== String((rule as any).not_equals);
    if ((rule as any).equals !== undefined) return actual === String((rule as any).equals);
    if ((rule as any).present) return actual.trim() !== '';
    if ((rule as any).empty) return actual.trim() === '';
    return true;
}

function closeSheet() {
    if (props.linkContext?.from_record_id) {
        router.visit(`/${slug.value}/crm/records/${props.linkContext.from_record_id}`);
        return;
    }
    if (props.record) {
        router.visit(`/${slug.value}/crm/records/${props.record.id}`);
        return;
    }
    router.visit(`/${slug.value}/crm?object=${props.object.slug}`);
}

function submit() {
    if (props.record) {
        form.put(`/${slug.value}/crm/records/${props.record.id}`);
        return;
    }
    form.post(`/${slug.value}/crm/records`);
}
</script>

<template>
    <Head :title="record ? t('Modifier :name', { name: object.singular_name }) : t('Nouveau :name', { name: object.singular_name })" />

    <Sheet :open="true" @update:open="(v) => { if (!v) closeSheet(); }">
      <SheetContent side="right" class="w-full overflow-y-auto p-6 sm:max-w-2xl">
        <SheetHeader class="pr-8">
          <SheetTitle>{{ record ? t('Modifier :name', { name: object.singular_name }) : t('Nouveau :name', { name: object.singular_name }) }}</SheetTitle>
          <SheetDescription>{{ t('Remplissez les informations.') }}</SheetDescription>
        </SheetHeader>

        <div class="mt-4 flex flex-1 flex-col gap-4">

        <div v-if="linkContext" class="max-w-3xl rounded-lg border border-primary/20 bg-primary/5 p-3 text-sm">
            {{ t('Ce :name sera lié à', { name: object.singular_name.toLowerCase() }) }}
            <span class="font-medium">{{ linkContext.from_object_name }}</span> :
            <span class="font-medium">{{ linkContext.from_record_name }}</span>
            <span class="text-muted-foreground">({{ linkContext.relationship_name }})</span>
        </div>

        <Card class="max-w-3xl">
            <CardHeader>
                <CardTitle>{{ object.singular_name }}</CardTitle>
                <CardDescription>{{ t('Champs personnalisés pour cet objet.') }}</CardDescription>
            </CardHeader>
            <CardContent>
                <form class="space-y-6" @submit.prevent="submit">
                    <div v-for="section in sections" :key="section.name" class="space-y-4">
                        <h3 class="text-sm font-semibold text-muted-foreground">{{ section.name }}</h3>
                        <div v-for="field in section.fields" v-show="isVisible(field)" :key="field.id" class="grid gap-2">
                            <Label :for="field.slug">
                                {{ field.name }}
                                <span v-if="field.is_required" class="text-destructive">*</span>
                            </Label>

                        <Textarea
                            v-if="field.type === 'textarea'"
                            :id="field.slug"
                            v-model="form.values[field.slug]"
                        />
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
                        <DatePicker
                            v-else-if="field.type === 'date'"
                            :id="field.slug"
                            v-model="form.values[field.slug]"
                            :placeholder="t('Choisir une date')"
                        />
                        <DateTimePicker
                            v-else-if="field.type === 'datetime'"
                            :id="field.slug"
                            v-model="form.values[field.slug]"
                            :placeholder="t('Choisir date et heure')"
                        />
                        <Input
                            v-else
                            :id="field.slug"
                            v-model="form.values[field.slug]"
                            :type="field.type === 'number' || field.type === 'decimal' || field.type === 'currency' ? 'number' : field.type === 'email' ? 'email' : field.type === 'phone' ? 'tel' : field.type === 'url' || field.type === 'image' ? 'url' : 'text'"
                            :step="field.type === 'decimal' || field.type === 'currency' ? '0.01' : undefined"
                            :placeholder="field.type === 'image' ? t('URL de l’image (https://...)') : field.type === 'url' ? 'https://...' : undefined"
                        />

                            <InputError :message="(form.errors as Record<string, string>)[`values.${field.slug}`] || (form.errors as Record<string, string>)[field.slug]" />
                        </div>
                    </div>

                    <div class="flex gap-2 pt-2">
                        <Button type="submit" :disabled="form.processing">{{ t('Enregistrer') }}</Button>
                        <Button type="button" variant="outline" @click="closeSheet">{{ t('Annuler') }}</Button>
                    </div>
                </form>
            </CardContent>
        </Card>
        </div>
      </SheetContent>
    </Sheet>
</template>
