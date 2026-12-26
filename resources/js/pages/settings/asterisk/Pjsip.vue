<script setup lang="ts">
import { t } from '@/lib/i18n';
import { Head, router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

import ConfirmDialog from '@/components/ConfirmDialog.vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import SelectField from '@/components/SelectField.vue';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Label } from '@/components/ui/label';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { destroy, index, store, update } from '@/routes/asterisk/pjsip';
import type { PjsipEndpoint } from '@/types';

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'PJSIP',
                href: index(),
            },
        ],
    },
});

const props = defineProps<{
    endpoints: PjsipEndpoint[];
    members: { id: number; name: string }[];
    teamContext: string;
    accountcodeSupported: boolean;
}>();

// A Select item cannot have an empty value: "none" = not assigned.
const memberOptions = computed(() => [
    { value: 'none', label: t('Non attribué') },
    ...props.members.map((member) => ({
        value: String(member.id),
        label: member.name,
    })),
]);

const emptyForm = {
    extension: '',
    user_id: 'none',
    transport: 'transport-wss',
    allow: 'opus,ulaw,alaw',
    password: '',
    max_contacts: '1',
    allow_outbound: true,
    outbound_quota_minutes: '' as string | number,
};

const form = useForm({ ...emptyForm });
const dialogOpen = ref(false);
const editingId = ref<string | null>(null);
const editingRow = computed(
    () => props.endpoints.find((e) => e.id === editingId.value) ?? null,
);

function openCreate(): void {
    editingId.value = null;
    form.reset();
    form.clearErrors();
    dialogOpen.value = true;
}

function editRow(endpoint: PjsipEndpoint): void {
    editingId.value = endpoint.id;
    form.extension = endpoint.extension;
    form.user_id =
        endpoint.user_id !== null ? String(endpoint.user_id) : 'none';
    form.transport = endpoint.transport ?? '';
    form.allow = endpoint.allow ?? '';
    form.password = '';
    form.max_contacts = String(endpoint.max_contacts ?? 1);
    form.allow_outbound = endpoint.allow_outbound ?? true;
    form.outbound_quota_minutes = endpoint.outbound_quota_minutes ?? '';
    form.clearErrors();
    dialogOpen.value = true;
}

function cancelEdit(): void {
    dialogOpen.value = false;
    editingId.value = null;
    form.reset();
    form.clearErrors();
}

function submit(): void {
    const payload = (data: typeof emptyForm) => ({
        ...data,
        user_id: data.user_id === 'none' ? null : Number(data.user_id),
        allow_outbound: !!data.allow_outbound,
        outbound_quota_minutes: data.outbound_quota_minutes === '' || data.outbound_quota_minutes === null ? null : Number(data.outbound_quota_minutes),
    });

    if (editingRow.value) {
        form.transform(payload).put(update.url(), {
            preserveScroll: true,
            onSuccess: cancelEdit,
        });

        return;
    }

    form.transform(payload).post(store.url(), {
        preserveScroll: true,
        onSuccess: cancelEdit,
    });
}

const endpointToDelete = ref<PjsipEndpoint | null>(null);

function deleteRow(endpoint: PjsipEndpoint): void {
    endpointToDelete.value = endpoint;
}

function confirmDeleteRow(): void {
    if (!endpointToDelete.value) return;
    router.delete(destroy.url(), {
        data: { extension: endpointToDelete.value.extension },
        preserveScroll: true,
        onFinish: () => { endpointToDelete.value = null; },
    });
}
</script>

<template>
    <Head :title="t('Paramètres PJSIP')" />

    <div class="space-y-6">
        <Heading
            variant="small"
            :title="t('Postes et points de terminaison PJSIP')"
            :description="
                t(
                    'Chaque poste de l\'équipe a un point de terminaison Asterisk {clé}_{poste} dans le contexte de l\'équipe. Attribuez-le à un membre pour qu\'il puisse utiliser le softphone.',
                )
            "
        />

        <Alert v-if="!accountcodeSupported" variant="destructive">
            <AlertDescription>
                {{
                    t(
                        "La table ps_endpoints n'a pas de colonne accountcode : les appels ne peuvent pas être rattachés à l'équipe dans le CDR (statistiques et historique vides). Ajoutez la colonne (schéma realtime Asterisk récent) puis enregistrez de nouveau les postes.",
                    )
                }}
            </AlertDescription>
        </Alert>

        <div class="flex justify-end">
            <Button @click="openCreate">{{ t('Ajouter un poste') }}</Button>
        </div>

        <Dialog :open="dialogOpen" @update:open="(v) => { if (!v) cancelEdit(); else dialogOpen = true; }">
            <DialogContent class="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
                <DialogHeader>
                    <DialogTitle>{{ editingRow ? t('Modifier le poste SIP') : t('Ajouter un poste SIP') }}</DialogTitle>
                    <DialogDescription>{{ t("Configurez le poste PJSIP de l'équipe.") }}</DialogDescription>
                </DialogHeader>

                <form @submit.prevent="submit" class="space-y-4">
                    <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                        <div class="grid gap-2">
                            <Label for="extension">{{ t('Poste') }}</Label>
                            <Input
                                id="extension"
                                v-model="form.extension"
                                inputmode="numeric"
                                pattern="[0-9]{2,20}"
                                :disabled="editingRow !== null"
                                required
                            />
                            <InputError :message="form.errors.extension" />
                        </div>
                        <div class="grid gap-2">
                            <Label for="user_id">{{ t('Membre') }}</Label>
                            <SelectField
                                id="user_id"
                                v-model="form.user_id"
                                :options="memberOptions"
                            />
                            <InputError :message="form.errors.user_id" />
                        </div>
                        <div class="grid gap-2">
                            <Label for="context">{{ t('Contexte') }}</Label>
                            <Input id="context" :model-value="teamContext" disabled />
                        </div>
                        <div class="grid gap-2">
                            <Label for="transport">{{ t('Transport') }}</Label>
                            <Select v-model="form.transport">
                                <SelectTrigger id="transport" class="w-full">
                                    <SelectValue :placeholder="t('Transport')" />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="transport-wss">WSS / WebRTC (navigateur)</SelectItem>
                                    <SelectItem value="transport-udp">UDP (téléphone IP)</SelectItem>
                                    <SelectItem value="transport-tcp">TCP (téléphone IP)</SelectItem>
                                    <SelectItem value="transport-tls">TLS (téléphone IP sécurisé)</SelectItem>
                                </SelectContent>
                            </Select>
                            <p class="text-xs text-muted-foreground">{{ t('WSS pour softphone WebRTC. UDP/TCP/TLS pour téléphones IP physiques.') }}</p>
                            <InputError :message="form.errors.transport" />
                        </div>
                        <div class="grid gap-2">
                            <Label for="allow">{{ t('Codecs (autorisés)') }}</Label>
                            <Input
                                id="allow"
                                v-model="form.allow"
                                :required="editingRow === null"
                            />
                            <InputError :message="form.errors.allow" />
                        </div>
                        <div class="grid gap-2">
                            <Label for="password">{{ t('Mot de passe SIP') }}</Label>
                            <Input
                                id="password"
                                v-model="form.password"
                                type="password"
                                minlength="8"
                                :placeholder="editingRow ? t('Laisser vide pour conserver') : ''"
                                :required="editingRow === null"
                            />
                            <InputError :message="form.errors.password" />
                        </div>
                        <div class="grid gap-2">
                            <Label for="max_contacts">{{ t('Contacts max.') }}</Label>
                            <Input
                                id="max_contacts"
                                v-model="form.max_contacts"
                                type="number"
                                min="1"
                                max="10"
                                required
                            />
                            <InputError :message="form.errors.max_contacts" />
                        </div>
                        <div class="flex items-start gap-3 md:col-span-2">
                            <input
                                id="allow_outbound"
                                v-model="form.allow_outbound"
                                type="checkbox"
                                class="mt-1 h-4 w-4 rounded border-input"
                            />
                            <div class="grid gap-1">
                                <Label for="allow_outbound">{{ t('Autoriser les appels sortants') }}</Label>
                                <p class="text-xs text-muted-foreground">
                                    {{ t("Permet à ce poste de passer des appels externes (hors campagnes). Les appels internes restent autorisés.") }}
                                </p>
                                <InputError :message="form.errors.allow_outbound" />
                            </div>
                        </div>
                        <div class="grid gap-2 md:col-span-2">
                            <Label for="outbound_quota_minutes">{{ t('Quota sortant mensuel (minutes)') }}</Label>
                            <Input
                                id="outbound_quota_minutes"
                                v-model="form.outbound_quota_minutes"
                                type="number"
                                min="0"
                                max="525600"
                                :placeholder="t('Illimité')"
                            />
                            <p class="text-xs text-muted-foreground">
                                {{ t("Durée totale des appels sortants autorisée par mois (hors campagnes). Laissez vide pour illimité.") }}
                            </p>
                            <InputError :message="form.errors.outbound_quota_minutes" />
                        </div>
                    </div>

                    <DialogFooter>
                        <Button type="button" variant="outline" @click="cancelEdit">{{ t('Annuler') }}</Button>
                        <Button :disabled="form.processing">
                            {{ editingRow ? t('Enregistrer') : t('Ajouter le poste') }}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>

        <div class="overflow-x-auto rounded-[var(--card-radius)] border">
            <Table>
                <TableHeader>
                    <TableRow>
                        <TableHead>{{ t('Poste') }}</TableHead>
                        <TableHead>{{ t('Membre') }}</TableHead>
                        <TableHead>{{ t('Transport') }}</TableHead>
                        <TableHead>{{ t('Contexte') }}</TableHead>
                        <TableHead>{{ t('Codecs') }}</TableHead>
                        <TableHead>{{ t('Contacts max.') }}</TableHead>
                        <TableHead>{{ t('Sortant') }}</TableHead>
                        <TableHead>{{ t('Quota mensuel') }}</TableHead>
                        <TableHead class="w-32 text-right">{{
                            t('Actions')
                        }}</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    <TableRow v-for="endpoint in endpoints" :key="endpoint.id">
                        <TableCell class="text-xs font-semibold">
                            {{ endpoint.extension }}
                            <div
                                class="font-mono font-normal text-muted-foreground"
                            >
                                {{ endpoint.id }}
                            </div>
                            <div
                                v-if="endpoint.missing"
                                class="font-normal text-destructive"
                            >
                                {{
                                    t(
                                        "Absent d'Asterisk — enregistrez pour le créer",
                                    )
                                }}
                            </div>
                            <div
                                v-else-if="!endpoint.linked"
                                class="font-normal text-muted-foreground"
                            >
                                {{ t('Créé hors application') }}
                            </div>
                        </TableCell>
                        <TableCell class="text-xs">{{
                            endpoint.user_name ?? '–'
                        }}</TableCell>
                        <TableCell class="font-mono text-xs">{{
                            endpoint.transport ?? '–'
                        }}</TableCell>
                        <TableCell class="font-mono text-xs">{{
                            endpoint.context ?? '–'
                        }}</TableCell>
                        <TableCell class="font-mono text-xs">{{
                            endpoint.allow ?? '–'
                        }}</TableCell>
                        <TableCell class="font-mono text-xs">{{
                            endpoint.max_contacts ?? '–'
                        }}</TableCell>
                        <TableCell class="text-xs">
                            <span :class="endpoint.allow_outbound === false ? 'text-muted-foreground' : 'text-foreground'">
                                {{ endpoint.allow_outbound === false ? t('Interdit') : t('Autorisé') }}
                            </span>
                        </TableCell>
                        <TableCell class="text-xs">
                            {{ endpoint.outbound_quota_minutes == null ? t('Illimité') : `${endpoint.outbound_quota_minutes} min` }}
                        </TableCell>
                        <TableCell class="space-x-2 text-right">
                            <Button
                                size="sm"
                                variant="outline"
                                @click="editRow(endpoint)"
                                >{{ t('Modifier') }}</Button
                            >
                            <Button
                                size="sm"
                                variant="destructive"
                                @click="deleteRow(endpoint)"
                                >{{ t('Supprimer') }}</Button
                            >
                        </TableCell>
                    </TableRow>
                </TableBody>
            </Table>
        </div>

        <ConfirmDialog
            :open="endpointToDelete !== null"
            :title="t('Supprimer le poste')"
            :description="endpointToDelete ? t('Supprimer le poste :extension (:id) ?', { extension: endpointToDelete.extension, id: endpointToDelete.id }) : ''"
            :confirm-label="t('Supprimer')"
            @update:open="(v) => { if (!v) endpointToDelete = null; }"
            @confirm="confirmDeleteRow"
        />
    </div>
</template>
