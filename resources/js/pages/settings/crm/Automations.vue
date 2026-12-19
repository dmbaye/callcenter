<script setup lang="ts">
import { t } from '@/lib/i18n';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { ArrowRight } from '@lucide/vue';
import { computed } from 'vue';
import { formatDateTime } from '@/lib/format';
import Heading from '@/components/Heading.vue';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Label } from '@/components/ui/label';
import type { Team } from '@/types';

const props = defineProps<{
    automations: { id: number; name: string; trigger: string; action: string; is_active: boolean; object: string | null; config: any }[];
    runs: { id: number; automation_id: number; trigger: string; status: string; created_at: string | null }[];
    objects: { id: number; name: string }[];
}>();

defineOptions({
});

const page = usePage();
const slug = computed(() => page.props.currentTeam?.slug ?? '');
const form = useForm({ name: '', trigger: 'record_created', action: 'create_activity', crm_object_id: '', title: '', outcome_equals: '' });

function submit() {
    form.post(`/${slug.value}/crm/automations`, { onSuccess: () => form.reset('name', 'title') });
}
function destroy(id: number) {
    useForm({}).delete(`/${slug.value}/crm/automations/${id}`);
}
</script>

<template>
    <Head :title="t('Automatisations CRM')" />
    <div class="flex h-full flex-1 flex-col gap-4 overflow-x-auto p-4">
        <div class="flex items-start justify-between gap-4">
            <Heading :title="t('Automatisations')" :description="t('Règles automatiques CRM (déclencheur -> action).')" />
            <Button variant="outline" as-child><Link :href="`/${slug}/crm/builder`">{{ t('Retour builder') }}</Link></Button>
        </div>

        <Card>
            <CardHeader><CardTitle>{{ t('Nouvelle automatisation') }}</CardTitle><CardDescription>{{ t('Ex: quand un enregistrement est créé, créer une activité.') }}</CardDescription></CardHeader>
            <CardContent>
                <form class="grid gap-3 md:grid-cols-5" @submit.prevent="submit">
                    <div class="grid gap-2"><Label>{{ t('Nom') }}</Label><Input v-model="form.name" required /></div>
                    <div class="grid gap-2"><Label>{{ t('Déclencheur') }}</Label>
                        <Select v-model="form.trigger">
                            <SelectTrigger class="w-full"><SelectValue /></SelectTrigger>
                            <SelectContent>
                                <SelectItem value="record_created">{{ t('Enregistrement créé') }}</SelectItem>
                                <SelectItem value="call_outcome">{{ t('Résultat d’appel') }}</SelectItem>
                            </SelectContent>
                        </Select>
                    </div>
                    <div class="grid gap-2"><Label>{{ t('Objet (optionnel)') }}</Label>
                        <Select :model-value="form.crm_object_id || '__all__'" @update:model-value="(v) => { form.crm_object_id = v === '__all__' ? '' : String(v ?? ''); }">
                            <SelectTrigger class="w-full"><SelectValue :placeholder="t('Tous')" /></SelectTrigger>
                            <SelectContent>
                                <SelectItem value="__all__">{{ t('Tous') }}</SelectItem>
                                <SelectItem v-for="o in objects" :key="o.id" :value="String(o.id)">{{ o.name }}</SelectItem>
                            </SelectContent>
                        </Select>
                    </div>
                    <div class="grid gap-2"><Label>{{ t('Titre activité') }}</Label><Input v-model="form.title" :placeholder="t('À contacter')" /></div>
                    <div class="grid gap-2"><Label>{{ t('Condition outcome (optionnel)') }}</Label><Input v-model="form.outcome_equals" :placeholder="t('callback')" /></div>
                    <div class="flex items-end"><Button type="submit" :disabled="form.processing">{{ t('Créer') }}</Button></div>
                </form>
            </CardContent>
        </Card>

        <Card>
            <CardHeader><CardTitle>{{ t('Règles actives') }}</CardTitle></CardHeader>
            <CardContent class="space-y-2">
                <div v-for="a in automations" :key="a.id" class="flex items-center justify-between rounded-md border p-3">
                    <div>
                        <div class="font-medium">{{ a.name }}</div>
                        <div class="inline-flex items-center gap-1 text-xs text-muted-foreground">
                            <span>{{ a.trigger }}</span>
                            <ArrowRight class="size-3 shrink-0" />
                            <span>{{ a.action }}</span>
                            <span v-if="a.object">· {{ a.object }}</span>
                        </div>
                    </div>
                    <Button variant="destructive" size="sm" @click="destroy(a.id)">{{ t('Supprimer') }}</Button>
                </div>
                <div v-if="automations.length === 0" class="text-sm text-muted-foreground">{{ t('Aucune automatisation.') }}</div>
            </CardContent>
        </Card>

        <Card>
            <CardHeader><CardTitle>{{ t('Exécutions récentes') }}</CardTitle></CardHeader>
            <CardContent class="space-y-2">
                <div v-for="run in runs" :key="run.id" class="flex items-center justify-between rounded-md border p-3 text-sm">
                    <div>#{{ run.automation_id }} · {{ run.trigger }}</div>
                    <div class="text-muted-foreground">{{ run.status }} · {{ run.created_at ? formatDateTime(run.created_at) : '' }}</div>
                </div>
                <div v-if="runs.length === 0" class="text-sm text-muted-foreground">{{ t('Aucune exécution.') }}</div>
            </CardContent>
        </Card>
    </div>
</template>
