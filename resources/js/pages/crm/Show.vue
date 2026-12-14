<script setup lang="ts">
import { t } from '@/lib/i18n';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { ArrowLeft, Clock3, Link2, Pencil, Phone, User } from '@lucide/vue';
import { computed, ref } from 'vue';
import { formatDateTime } from '@/lib/format';
import Heading from '@/components/Heading.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import type { Team } from '@/types';

type RelatedGroup = {
    id: number;
    name: string;
    to_object: string | null;
    to_object_id: number;
    records: { relation_id: number; id: number; display_name: string | null; primary_phone: string | null }[];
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
                <Button v-if="canManage" as-child>
                    <Link :href="`/${slug}/crm/records/${record.id}/edit`"><Pencil class="mr-2 size-4" />{{ t('Modifier') }}</Link>
                </Button>
            </div>
        </div>

        <div class="grid gap-6 xl:grid-cols-[minmax(0,2fr)_minmax(320px,1fr)]">
            <div class="space-y-6">
                <Card>
                    <CardHeader class="pb-3">
                        <div class="flex flex-wrap gap-2">
                            <Button size="sm" :variant="tab === 'overview' ? 'default' : 'outline'" @click="tab = 'overview'">{{ t('Aperçu') }}</Button>
                            <Button size="sm" :variant="tab === 'timeline' ? 'default' : 'outline'" @click="tab = 'timeline'">{{ t('Historique') }}</Button>
                            <Button size="sm" :variant="tab === 'links' ? 'default' : 'outline'" @click="tab = 'links'">{{ t('Liens') }}</Button>
                        </div>
                    </CardHeader>
                    <CardContent>
                        <div v-if="tab === 'overview'" class="space-y-6">
                            <div>
                                <h3 class="mb-3 text-sm font-semibold">{{ t('Informations clés') }}</h3>
                                <div class="grid gap-4 sm:grid-cols-2">
                                    <div v-for="field in keyFields" :key="field.id" class="grid gap-1 rounded-md border p-3">
                                        <div class="text-xs font-medium text-muted-foreground">{{ field.name }}</div>
                                        <div class="text-sm">{{ field.value ?? '—' }}</div>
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
                                <div class="mb-3">
                                    <div class="font-medium">{{ group.name }}</div>
                                    <div class="text-xs text-muted-foreground">{{ t('Enregistrements liés') }} ({{ group.to_object }})</div>
                                </div>
                                <div class="space-y-2">
                                    <div v-for="item in group.records" :key="item.relation_id" class="flex items-center justify-between rounded-md border p-3">
                                        <div>
                                            <Link :href="`/${slug}/crm/records/${item.id}`" class="font-medium hover:underline">{{ item.display_name || ('#' + item.id) }}</Link>
                                            <div v-if="item.primary_phone" class="text-xs text-muted-foreground">{{ item.primary_phone }}</div>
                                        </div>
                                        <Button v-if="canManage" variant="ghost" size="sm" @click="unlink(item.relation_id)">{{ t('Retirer') }}</Button>
                                    </div>
                                    <div v-if="group.records.length === 0" class="text-sm text-muted-foreground">{{ t('Aucun lien.') }}</div>
                                </div>
                                <form v-if="canManage" class="mt-3 flex gap-2" @submit.prevent="submitLink(group.id)">
                                    <select v-model="linkForm(group.id).to_record_id" class="border-input bg-background h-9 flex-1 rounded-md border px-3 text-sm" required>
                                        <option value="">{{ t('Sélectionner un enregistrement...') }}</option>
                                        <option v-for="opt in group.options" :key="opt.id" :value="String(opt.id)">{{ opt.display_name }}</option>
                                    </select>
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
                            <div class="text-sm break-words">{{ field.value ?? '—' }}</div>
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
</template>
