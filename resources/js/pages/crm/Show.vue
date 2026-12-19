<script setup lang="ts">
import { t } from '@/lib/i18n';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { ArrowLeft, Clock3, Link2, Pencil, Phone, User } from '@lucide/vue';
import { computed, ref } from 'vue';
import { formatCrmValue, formatDateTime } from '@/lib/format';
import Heading from '@/components/Heading.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import InputError from '@/components/InputError.vue';
import DatePicker from '@/components/DatePicker.vue';
import DateTimePicker from '@/components/DateTimePicker.vue';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import RecordFormSheet from '@/components/crm/RecordFormSheet.vue';
import type { Team } from '@/types';

type CrmField = { id: number; name: string; slug: string; type: string; is_required: boolean; options: { label: string; value: string }[] };
type RelatedGroup = {
    id: number;
    name: string;
    to_object: string | null;
    to_object_singular?: string | null;
    to_object_slug?: string | null;
    to_object_id: number;
    to_object_fields?: CrmField[];
    records: { relation_id: number; id: number; display_name: string | null; primary_phone: string | null; primary_email?: string | null; created_at?: string | null }[];
    options: { id: number; display_name: string }[];
};

const props = defineProps<{
    object: { id: number; name: string; slug: string; singular_name: string };
    record: {
        id: number;
        display_name: string | null;
        primary_phone: string | null;
        primary_email: string | null;
        created_at: string | null;
    };
    fields: { id: number; name: string; slug: string; type: string; value: any; visible_when?: { field: string; equals?: string; not_equals?: string; present?: string; empty?: string } | null }[];
    callOutcomes: {
        id: number;
        direction: string | null;
        phone: string | null;
        outcome: string | null;
        notes: string | null;
        duration_seconds: number | null;
        started_at: string | null;
    }[];
    related: RelatedGroup[];
    activities: { id: number; type: string; title: string; description: string | null; created_at: string | null; user: string | null; meta?: Record<string, any> | null }[];
    canManage: boolean;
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
const tab = ref<'overview' | 'timeline' | 'links'>('overview');
const timelineFilter = ref<'all' | 'calls' | 'notes' | 'automations'>('all');

const quickGroup = ref<RelatedGroup | null>(null);

const formSheetOpen = ref(false);
const formSheetUrl = ref<string | null>(null);
function openEditSheet() {
    formSheetUrl.value = `/${slug.value}/crm/records/${props.record.id}/edit`;
    formSheetOpen.value = true;
}
function openCreateLinkedSheet(group: any) {
    formSheetUrl.value = `/${slug.value}/crm/records/create?object=${group.to_object_slug ?? ''}&object_id=${group.to_object_id}&link_to=${props.record.id}&link_relation=${group.id}`;
    formSheetOpen.value = true;
}
function onRecordSaved() {
    router.reload();
}
const quickForm = useForm({
    object: '',
    values: {} as Record<string, any>,
    link_to: null as number | null,
    link_relation: null as number | null,
});

function canQuickCreate(group: RelatedGroup) {
    return (group.to_object_fields?.length ?? 999) <= 6;
}

function openQuickCreate(group: RelatedGroup) {
    const values: Record<string, any> = {};
    for (const field of group.to_object_fields ?? []) {
        values[field.slug] = field.type === 'checkbox' ? false : '';
    }
    quickForm.reset();
    quickForm.clearErrors();
    quickForm.object = group.to_object_slug ?? '';
    quickForm.values = values;
    quickForm.link_to = props.record.id;
    quickForm.link_relation = group.id;
    quickGroup.value = group;
}

function submitQuickCreate() {
    quickForm.post(`/${slug.value}/crm/records`, {
        preserveScroll: true,
        onSuccess: () => { quickGroup.value = null; },
    });
}

const wrapUpOutcomes = computed(
    () =>
        ((page.props.wrapUpOutcomes as { value: string; label: string }[] | undefined) ?? [
            { value: 'resolved', label: t('Résolu') },
            { value: 'callback', label: t('Rappel planifié') },
            { value: 'voicemail', label: t('Messagerie') },
            { value: 'sale', label: t('Vente') },
            { value: 'no_sale', label: t('Pas de vente') },
            { value: 'wrong_number', label: t('Mauvais numéro') },
            { value: 'other', label: t('Autre') },
        ]),
);

function outcomeLabel(value: string | null): string {
    if (!value) return t('Appel');
    return wrapUpOutcomes.value.find((o) => o.value === value)?.label ?? value;
}

function isVisible(field: (typeof props.fields)[number]): boolean {
    const rule = field.visible_when;
    if (!rule?.field) return true;
    const other = props.fields.find((f) => f.slug === rule.field);
    const actual = String(other?.value ?? '');
    if (rule.not_equals !== undefined) return actual !== String(rule.not_equals);
    if (rule.equals !== undefined) return actual === String(rule.equals);
    if (rule.present) return actual.trim() !== '' && actual !== 'null';
    if (rule.empty) return actual.trim() === '' || actual === 'null';
    return true;
}

const visibleFields = computed(() => props.fields.filter((f) => isVisible(f)));
const keyFields = computed(() => visibleFields.value.slice(0, 8));

type TimelineItem = { id: string; kind: 'call' | 'activity'; when: string | null; title: string; description: string | null; badge?: string; meta?: string };

const timelineItems = computed<TimelineItem[]>(() => {
    const calls: TimelineItem[] = props.callOutcomes.map((call) => ({
        id: `call-${call.id}`,
        kind: 'call',
        when: call.started_at,
        title: outcomeLabel(call.outcome),
        description: call.notes,
        badge: call.direction === 'inbound' ? t('Entrant') : call.direction === 'outbound' ? t('Sortant') : (call.direction || t('Appel')),
        meta: [call.phone, call.duration_seconds ? `${call.duration_seconds}s` : null].filter(Boolean).join(' · '),
    }));

    const activities: TimelineItem[] = props.activities
        .filter((a) => a.type !== 'call_outcome')
        .map((a) => ({
            id: `act-${a.id}`,
            kind: 'activity',
            when: a.created_at,
            title: a.title,
            description: a.description,
            badge: a.type === 'automation' ? t('Automatisation') : t('Activité'),
            meta: a.user || undefined,
        }));

    return [...calls, ...activities].sort((a, b) => (b.when || '').localeCompare(a.when || ''));
});

const filteredTimeline = computed(() => {
    if (timelineFilter.value === 'calls') return timelineItems.value.filter((i) => i.kind === 'call');
    if (timelineFilter.value === 'notes') return timelineItems.value.filter((i) => i.kind === 'activity' && i.badge !== t('Automatisation'));
    if (timelineFilter.value === 'automations') return timelineItems.value.filter((i) => i.badge === t('Automatisation'));
    return timelineItems.value;
});

const linkForms = new Map<number, ReturnType<typeof useForm>>();
function linkForm(relationshipId: number) {
    if (!linkForms.has(relationshipId)) {
        linkForms.set(relationshipId, useForm({ relationship_id: relationshipId, to_record_id: '' }));
    }
    return linkForms.get(relationshipId)!;
}
function submitLink(relationshipId: number) {
    const form = linkForm(relationshipId);
    form.post(`/${slug.value}/crm/records/${props.record.id}/relations`, { preserveScroll: true, onSuccess: () => form.reset('to_record_id') });
}
function unlink(relationId: number) {
    useForm({}).delete(`/${slug.value}/crm/records/${props.record.id}/relations/${relationId}`, { preserveScroll: true });
}
</script>

<template>
    <Head :title="record.display_name || object.singular_name" />

    <div class="flex h-full flex-1 flex-col gap-4 overflow-x-auto p-4">
        <div class="flex flex-col gap-3 lg:flex-row lg:items-start lg:justify-between">
            <div class="space-y-2">
                <div class="flex items-center gap-2 text-sm text-muted-foreground">
                    <User class="size-4" />
                    <span>{{ object.singular_name }}</span>
                </div>
                <Heading :title="record.display_name || t('Sans nom')" :description="record.primary_email || record.primary_phone || t('Aucune coordonnée principale')" />
                <div class="flex flex-wrap gap-2">
                    <Badge v-if="record.primary_phone" variant="secondary"><Phone class="mr-1 size-3" />{{ record.primary_phone }}</Badge>
                    <Badge v-if="record.primary_email" variant="outline">{{ record.primary_email }}</Badge>
                </div>
            </div>
            <div class="flex flex-wrap gap-2">
                <Button variant="outline" as-child>
                    <Link :href="`/${slug}/crm/${object.slug}`"><ArrowLeft class="mr-2 size-4" />{{ t('Retour') }}</Link>
                </Button>
                <Button v-if="canManage" @click="openEditSheet">
                    <Pencil class="mr-2 size-4" />{{ t('Modifier') }}
                </Button>
            </div>
        </div>

        <div class="grid gap-6 xl:grid-cols-[minmax(0,2fr)_minmax(320px,1fr)]">
            <div class="space-y-6">
                <Card>
                    <CardHeader class="pb-3">
                        <div class="flex flex-wrap">
                            <div class="inline-flex items-center gap-1 rounded-full border bg-muted/40 p-1">
                                <button type="button" class="inline-flex items-center gap-2 rounded-full px-4 py-1.5 text-sm font-medium transition-colors" :class="tab === 'overview' ? 'bg-primary text-primary-foreground shadow-sm' : 'text-muted-foreground hover:text-foreground'" @click="tab = 'overview'">{{ t('Aperçu') }}</button>
                                <button type="button" class="inline-flex items-center gap-2 rounded-full px-4 py-1.5 text-sm font-medium transition-colors" :class="tab === 'timeline' ? 'bg-primary text-primary-foreground shadow-sm' : 'text-muted-foreground hover:text-foreground'" @click="tab = 'timeline'">{{ t('Historique') }}</button>
                                <button type="button" class="inline-flex items-center gap-2 rounded-full px-4 py-1.5 text-sm font-medium transition-colors" :class="tab === 'links' ? 'bg-primary text-primary-foreground shadow-sm' : 'text-muted-foreground hover:text-foreground'" @click="tab = 'links'">{{ t('Liens') }}</button>
                            </div>
                        </div>
                    </CardHeader>
                    <CardContent>
                        <div v-if="tab === 'overview'" class="space-y-6">
                            <div>
                                <h3 class="mb-3 text-sm font-semibold">{{ t('Informations clés') }}</h3>
                                <div class="grid gap-4 sm:grid-cols-2">
                                    <div v-for="field in keyFields" :key="field.id" class="grid gap-1 rounded-md border p-3">
                                        <div class="text-xs font-medium text-muted-foreground">{{ field.name }}</div>
                                        <div class="text-sm">{{ formatCrmValue(field.value, field.type) }}</div>
                                    </div>
                                </div>
                            </div>

                            <div>
                                <h3 class="mb-3 text-sm font-semibold">{{ t('Derniers appels') }}</h3>
                                <div class="space-y-2">
                                    <div v-for="call in callOutcomes.slice(0, 3)" :key="call.id" class="flex items-center justify-between rounded-md border p-3">
                                        <div>
                                            <div class="text-sm font-medium">{{ outcomeLabel(call.outcome) }}</div>
                                            <div class="text-xs text-muted-foreground">{{ call.started_at ? formatDateTime(call.started_at) : '—' }}</div>
                                        </div>
                                        <Badge variant="outline">{{ call.direction === 'inbound' ? t('Entrant') : call.direction === 'outbound' ? t('Sortant') : (call.direction || '—') }}</Badge>
                                    </div>
                                    <div v-if="callOutcomes.length === 0" class="text-sm text-muted-foreground">{{ t('Aucun appel.') }}</div>
                                </div>
                            </div>
                        </div>

                        <div v-else-if="tab === 'timeline'" class="space-y-4">
                            <div class="flex flex-wrap gap-2">
                                <Button size="sm" :variant="timelineFilter === 'all' ? 'default' : 'outline'" @click="timelineFilter = 'all'">{{ t('Tous') }}</Button>
                                <Button size="sm" :variant="timelineFilter === 'calls' ? 'default' : 'outline'" @click="timelineFilter = 'calls'">{{ t('Appels') }}</Button>
                                <Button size="sm" :variant="timelineFilter === 'notes' ? 'default' : 'outline'" @click="timelineFilter = 'notes'">{{ t('Activités') }}</Button>
                                <Button size="sm" :variant="timelineFilter === 'automations' ? 'default' : 'outline'" @click="timelineFilter = 'automations'">{{ t('Automations') }}</Button>
                            </div>

                            <div class="space-y-3">
                                <div v-for="item in filteredTimeline" :key="item.id" class="rounded-md border p-3">
                                    <div class="flex items-start justify-between gap-3">
                                        <div>
                                            <div class="text-sm font-medium">{{ item.title }}</div>
                                            <div v-if="item.meta" class="mt-1 text-xs text-muted-foreground">{{ item.meta }}</div>
                                        </div>
                                        <div class="flex items-center gap-2">
                                            <Badge variant="outline">{{ item.badge }}</Badge>
                                        </div>
                                    </div>
                                    <div class="mt-2 flex items-center gap-2 text-xs text-muted-foreground">
                                        <Clock3 class="size-3" />
                                        <span>{{ item.when ? formatDateTime(item.when) : '—' }}</span>
                                    </div>
                                    <div v-if="item.description" class="mt-2 text-sm text-muted-foreground">{{ item.description }}</div>
                                </div>
                                <div v-if="filteredTimeline.length === 0" class="text-sm text-muted-foreground">{{ t('Aucun élément.') }}</div>
                            </div>
                        </div>

                        <div v-else class="space-y-4">
                            <div v-for="group in related" :key="group.id" class="rounded-md border p-4">
                                <div class="mb-3 flex items-center justify-between gap-3">
                                    <div>
                                        <div class="font-medium">{{ group.name }}</div>
                                        <div class="text-xs text-muted-foreground">{{ t('Enregistrements liés') }}</div>
                                    </div>
                                    <div class="flex items-center gap-2">
                                        <Link v-if="group.to_object_slug" :href="`/${slug}/crm/${group.to_object_slug}`">
                                            <Badge variant="secondary" class="rounded-full hover:bg-secondary/80">{{ group.to_object || t('Objet') }}</Badge>
                                        </Link>
                                        <Badge v-else variant="secondary" class="rounded-full">{{ group.to_object || t('Objet') }}</Badge>
                                        <Button v-if="canManage && canQuickCreate(group)" size="sm" variant="outline" @click="openQuickCreate(group)">
                                            + {{ t('Nouveau') }}
                                        </Button>
                                        <Button v-else-if="canManage" size="sm" variant="outline" @click="openCreateLinkedSheet(group)">
                                            + {{ t('Nouveau') }}
                                        </Button>
                                    </div>
                                </div>
                                <div class="space-y-2">
                                    <div v-for="item in group.records" :key="item.relation_id" class="flex items-start justify-between gap-3 rounded-md border p-3">
                                        <div class="min-w-0 space-y-1">
                                            <div class="flex items-center gap-2">
                                                <Link :href="`/${slug}/crm/records/${item.id}`" class="font-medium hover:underline">{{ item.display_name || ('#' + item.id) }}</Link>
                                                <span class="text-xs text-muted-foreground">#{{ item.id }}</span>
                                            </div>
                                            <div class="flex flex-wrap gap-x-3 gap-y-1 text-xs text-muted-foreground">
                                                <span v-if="item.primary_phone">{{ t('Tél.') }}: {{ item.primary_phone }}</span>
                                                <span v-if="item.primary_email">{{ t('Email') }}: {{ item.primary_email }}</span>
                                                <span v-if="item.created_at">{{ t('Créé le') }}: {{ formatDateTime(item.created_at) }}</span>
                                            </div>
                                        </div>
                                        <Button v-if="canManage" variant="ghost" size="sm" @click="unlink(item.relation_id)">{{ t('Retirer') }}</Button>
                                    </div>
                                    <div v-if="group.records.length === 0" class="text-sm text-muted-foreground">{{ t('Aucun lien.') }}</div>
                                </div>
                                <form v-if="canManage" class="mt-3 flex gap-2" @submit.prevent="submitLink(group.id)">
                                    <Select :model-value="linkForm(group.id).to_record_id || '__none__'" @update:model-value="(v) => { linkForm(group.id).to_record_id = v === '__none__' ? '' : String(v); }">
                                        <SelectTrigger class="h-9 flex-1">
                                            <SelectValue :placeholder="t('Sélectionner :name...', { name: group.to_object_singular || group.to_object || t('un enregistrement') })" />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value="__none__">{{ t('Sélectionner :name...', { name: group.to_object_singular || group.to_object || t('un enregistrement') }) }}</SelectItem>
                                            <SelectItem v-for="opt in group.options" :key="opt.id" :value="String(opt.id)">{{ opt.display_name }}</SelectItem>
                                        </SelectContent>
                                    </Select>
                                    <Button type="submit" :disabled="linkForm(group.id).processing">{{ t('Lier') }}</Button>
                                </form>
                            </div>
                            <div v-if="related.length === 0" class="text-sm text-muted-foreground">{{ t('Aucune relation configurée.') }}</div>
                        </div>
                    </CardContent>
                </Card>
            </div>

            <div class="space-y-6">
                <Card>
                    <CardHeader>
                        <CardTitle>{{ t('Résumé') }}</CardTitle>
                        <CardDescription>{{ t('Informations principales du contact.') }}</CardDescription>
                    </CardHeader>
                    <CardContent class="space-y-3 text-sm">
                        <div class="flex items-center justify-between gap-3"><span class="text-muted-foreground">{{ t('Téléphone') }}</span><span>{{ record.primary_phone || '—' }}</span></div>
                        <div class="flex items-center justify-between gap-3"><span class="text-muted-foreground">{{ t('Email') }}</span><span class="truncate">{{ record.primary_email || '—' }}</span></div>
                        <div class="flex items-center justify-between gap-3"><span class="text-muted-foreground">{{ t('Créé le') }}</span><span>{{ record.created_at ? formatDateTime(record.created_at) : '—' }}</span></div>
                        <div class="flex items-center justify-between gap-3"><span class="text-muted-foreground">{{ t('Appels') }}</span><span>{{ callOutcomes.length }}</span></div>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle>{{ t('Tous les champs') }}</CardTitle>
                        <CardDescription>{{ t('Détails complets de la fiche.') }}</CardDescription>
                    </CardHeader>
                    <CardContent class="space-y-4">
                        <div v-for="field in visibleFields" :key="field.id" class="grid gap-1">
                            <div class="text-xs font-medium text-muted-foreground">{{ field.name }}</div>
                            <div class="text-sm break-words">{{ formatCrmValue(field.value, field.type) }}</div>
                        </div>
                    </CardContent>
                </Card>

                <Card v-if="related.length">
                    <CardHeader>
                        <CardTitle class="flex items-center gap-2"><Link2 class="size-4" />{{ t('Liens') }}</CardTitle>
                    </CardHeader>
                    <CardContent class="space-y-2 text-sm">
                        <div v-for="group in related" :key="group.id" class="flex items-center justify-between">
                            <span class="text-muted-foreground">{{ group.name }}</span>
                            <span>{{ group.records.length }}</span>
                        </div>
                    </CardContent>
                </Card>
            </div>
        </div>
    </div>

    <Dialog :open="!!quickGroup" @update:open="(v: boolean) => { if (!v) quickGroup = null; }">
        <DialogContent class="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
            <DialogHeader>
                <DialogTitle>{{ t('Nouveau') }} {{ quickGroup?.to_object_singular || quickGroup?.to_object || '' }}</DialogTitle>
                <DialogDescription>{{ t('Créer et lier directement à :name.', { name: object.singular_name }) }}</DialogDescription>
            </DialogHeader>
            <form class="space-y-4" @submit.prevent="submitQuickCreate">
                <div v-for="field in (quickGroup?.to_object_fields ?? [])" :key="field.id" class="grid gap-2">
                    <Label :for="`quick-${field.slug}`">{{ field.name }}<span v-if="field.is_required" class="text-destructive"> *</span></Label>
                    <Textarea v-if="field.type === 'textarea'" :id="`quick-${field.slug}`" v-model="quickForm.values[field.slug]" :required="field.is_required" />
                    <Select
                        v-else-if="field.type === 'select'"
                        :model-value="String(quickForm.values[field.slug] ?? '') || '__none__'"
                        @update:model-value="(v) => { quickForm.values[field.slug] = v === '__none__' ? '' : v; }"
                    >
                        <SelectTrigger :id="`quick-${field.slug}`" class="w-full">
                            <SelectValue :placeholder="t('Sélectionner')" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="__none__">{{ t('Sélectionner') }}</SelectItem>
                            <SelectItem v-for="opt in (field.options ?? [])" :key="String((opt as any).value ?? opt)" :value="String((opt as any).value ?? (opt as any).label ?? opt)">{{ (opt as any).label ?? (opt as any).value ?? opt }}</SelectItem>
                        </SelectContent>
                    </Select>
                    <div v-else-if="field.type === 'checkbox'" class="flex items-center gap-2">
                        <input :id="`quick-${field.slug}`" v-model="quickForm.values[field.slug]" type="checkbox" class="size-4 rounded border-input" />
                        <span class="text-sm text-muted-foreground">{{ field.name }}</span>
                    </div>
                    <DatePicker
                        v-else-if="field.type === 'date'"
                        :id="`quick-${field.slug}`"
                        v-model="quickForm.values[field.slug]"
                        :placeholder="t('Choisir une date')"
                    />
                    <DateTimePicker
                        v-else-if="field.type === 'datetime'"
                        :id="`quick-${field.slug}`"
                        v-model="quickForm.values[field.slug]"
                        :placeholder="t('Choisir date et heure')"
                    />
                    <Input
                        v-else
                        :id="`quick-${field.slug}`"
                        v-model="quickForm.values[field.slug]"
                        :type="field.type === 'number' || field.type === 'decimal' || field.type === 'currency' ? 'number' : field.type === 'email' ? 'email' : field.type === 'phone' ? 'tel' : field.type === 'url' || field.type === 'image' ? 'url' : 'text'"
                        :step="field.type === 'decimal' || field.type === 'currency' ? '0.01' : undefined"
                        :required="field.is_required"
                    />
                    <InputError :message="(quickForm.errors as any)[`values.${field.slug}`]" />
                </div>
                <DialogFooter>
                    <Button type="button" variant="outline" @click="quickGroup = null">{{ t('Annuler') }}</Button>
                    <Button type="submit" :disabled="quickForm.processing">{{ t('Créer') }}</Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>

    <RecordFormSheet v-model:open="formSheetOpen" :url="formSheetUrl" @saved="onRecordSaved" />
</template>