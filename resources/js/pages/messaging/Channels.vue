<script setup lang="ts">
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { t } from '@/lib/i18n';
import PlatformIcon from '@/components/messaging/PlatformIcon.vue';
import { Dialog, DialogContent, DialogTitle } from '@/components/ui/dialog';

defineOptions({
    layout: (props: { currentTeam?: { slug: string } | null }) => ({
        breadcrumbs: [
            { title: t('Social'), href: props.currentTeam ? `/${props.currentTeam.slug}/messaging/inbox` : '/' },
            { title: t('Canaux'), href: props.currentTeam ? `/${props.currentTeam.slug}/messaging/channels` : '/' },
        ],
    }),
});

const props = defineProps<{
    channels: Array<{ id:number; name:string; provider:string; type:string; external_id:string|null; status:string; last_synced_at:string|null }>;
    queues?: Array<{ id:number; name:string }>;
    messagingSettings?: {
        messaging_hours_queue_id: number | null;
        messaging_auto_reply_enabled: boolean;
        messaging_closed_message: string | null;
        messaging_holiday_message: string | null;
        messaging_emergency_message: string | null;
        messaging_auto_reply_cooldown_hours?: number | null;
    };
}>();

const page = usePage();
const slug = computed(() => (page.props.currentTeam as { slug?: string } | null)?.slug ?? '');
const queues = computed(() => props.queues ?? []);
const form = useForm({
    name: '',
    provider: 'meta',
    type: 'facebook_page',
    external_id: '',
    access_token: '',
});
const settingsForm = useForm({
    messaging_hours_queue_id: props.messagingSettings?.messaging_hours_queue_id ?? null as number | null,
    messaging_auto_reply_enabled: props.messagingSettings?.messaging_auto_reply_enabled ?? false,
    messaging_closed_message: props.messagingSettings?.messaging_closed_message ?? '',
    messaging_holiday_message: props.messagingSettings?.messaging_holiday_message ?? '',
    messaging_emergency_message: props.messagingSettings?.messaging_emergency_message ?? '',
    messaging_auto_reply_cooldown_hours: props.messagingSettings?.messaging_auto_reply_cooldown_hours ?? 12,
});
const pendingDeleteChannelId = ref<number | null>(null);
const connectDialogOpen = ref(false);
const manualDialogOpen = ref(false);
const settingsDialogOpen = ref(false);

function submit() {
    form.post(`/${slug.value}/messaging/channels`, {
        onSuccess: () => {
            form.reset('name','external_id','access_token');
            manualDialogOpen.value = false;
        },
    });
}

function confirmRemoveChannel(id: number) {
    pendingDeleteChannelId.value = id;
}

function removeChannel() {
    if (!pendingDeleteChannelId.value) return;
    router.delete(`/${slug.value}/messaging/channels/${pendingDeleteChannelId.value}`, {
        preserveScroll: true,
        onFinish: () => {
            pendingDeleteChannelId.value = null;
        },
    });
}

function saveSettings() {
    settingsForm.post(`/${slug.value}/messaging/channels/settings`, {
        preserveScroll: true,
        onSuccess: () => { settingsDialogOpen.value = false; },
    });
}
</script>

<template>
    <Head :title="t('Social')" />
    <div class="flex h-full flex-1 flex-col gap-6 overflow-auto p-4 sm:p-6">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
            <div>
                <h1 class="text-2xl font-semibold tracking-tight">{{ t('Social') }}</h1>
                <p class="text-sm text-muted-foreground">{{ t('Connectez des pages Facebook/Instagram ou WhatsApp pour recevoir les messages dans la boîte de réception.') }}</p>
            </div>
            <div class="inline-flex w-fit items-center gap-1 rounded-full border bg-muted/40 p-1">
                <Link :href="`/${slug}/messaging/inbox`" class="rounded-full px-4 py-1.5 text-sm text-muted-foreground hover:bg-muted hover:text-foreground">{{ t('Boîte de réception') }}</Link>
                <Link :href="`/${slug}/messaging/posts`" class="rounded-full px-4 py-1.5 text-sm text-muted-foreground hover:bg-muted hover:text-foreground">{{ t('Publications') }}</Link>
                <Link :href="`/${slug}/messaging/channels`" class="rounded-full bg-primary px-4 py-1.5 text-sm font-medium text-primary-foreground shadow-sm">{{ t('Canaux') }}</Link>
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <button type="button" class="rounded-full bg-primary px-4 py-2 text-sm text-primary-foreground" @click="connectDialogOpen = true">{{ t('Connecter un compte social') }}</button>
            <button type="button" class="rounded-full border px-4 py-2 text-sm" @click="manualDialogOpen = true">{{ t('Ajout manuel') }}</button>
            <button type="button" class="rounded-full border px-4 py-2 text-sm" @click="settingsDialogOpen = true">{{ t('Réglages automatiques') }}</button>
        </div>

        <div class="overflow-hidden rounded-lg border bg-card">
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="border-b bg-muted/30 text-left">
                        <tr>
                            <th class="px-4 py-3 font-medium">{{ t('Nom') }}</th>
                            <th class="px-4 py-3 font-medium">{{ t('Plateforme') }}</th>
                            <th class="px-4 py-3 font-medium">{{ t('Type') }}</th>
                            <th class="px-4 py-3 font-medium">ID</th>
                            <th class="px-4 py-3 font-medium">{{ t('Statut') }}</th>
                            <th class="px-4 py-3 font-medium text-right">{{ t('Actions') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-if="channels.length === 0">
                            <td colspan="6" class="px-4 py-8 text-center text-muted-foreground">{{ t('Aucun canal connecté.') }}</td>
                        </tr>
                        <tr v-for="c in channels" :key="c.id" class="border-b last:border-b-0">
                            <td class="px-4 py-3 font-medium">{{ c.name }}</td>
                            <td class="px-4 py-3">
                                <div class="flex items-center gap-2">
                                    <PlatformIcon :type="c.type" class="h-4 w-4" />
                                    <span>{{ c.provider }}</span>
                                </div>
                            </td>
                            <td class="px-4 py-3">{{ c.type }}</td>
                            <td class="px-4 py-3 text-muted-foreground">{{ c.external_id }}</td>
                            <td class="px-4 py-3">
                                <span class="inline-flex rounded-full border px-2 py-0.5 text-xs" :class="c.status === 'active' ? 'border-green-200 bg-green-50 text-green-700' : 'border-border bg-muted text-muted-foreground'">
                                    {{ c.status }}
                                </span>
                            </td>
                            <td class="px-4 py-3 text-right">
                                <button type="button" class="rounded-full border px-3 py-1.5 text-xs text-destructive hover:bg-destructive/5" @click="confirmRemoveChannel(c.id)">
                                    {{ t('Déconnecter') }}
                                </button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <Dialog :open="connectDialogOpen" @update:open="(open) => connectDialogOpen = open">
        <DialogContent class="max-w-md">
            <DialogTitle>{{ t('Connecter un compte social') }}</DialogTitle>
            <p class="text-sm text-muted-foreground">{{ t('Choisissez une plateforme à connecter.') }}</p>
            <div class="mt-4 grid grid-cols-3 gap-3">
                <a :href="`/${slug}/messaging/channels/meta/redirect`" class="flex flex-col items-center gap-2 rounded-xl border p-4 hover:bg-muted/40">
                    <PlatformIcon type="facebook_page" class="h-8 w-8 text-[#1877F2]" />
                    <span class="text-sm font-medium">Facebook</span>
                </a>
                <a :href="`/${slug}/messaging/channels/meta/redirect`" class="flex flex-col items-center gap-2 rounded-xl border p-4 hover:bg-muted/40">
                    <PlatformIcon type="instagram" class="h-8 w-8 text-[#E4405F]" />
                    <span class="text-sm font-medium">Instagram</span>
                </a>
                <a :href="`/${slug}/messaging/channels/meta/redirect`" class="flex flex-col items-center gap-2 rounded-xl border p-4 hover:bg-muted/40">
                    <PlatformIcon type="whatsapp" class="h-8 w-8 text-[#25D366]" />
                    <span class="text-sm font-medium">WhatsApp</span>
                </a>
            </div>
        </DialogContent>
    </Dialog>

    <Dialog :open="manualDialogOpen" @update:open="(open) => manualDialogOpen = open">
        <DialogContent class="max-w-lg">
            <DialogTitle>{{ t('Ajout manuel') }}</DialogTitle>
            <form class="space-y-3" @submit.prevent="submit">
                <div>
                    <label class="text-sm font-medium">{{ t('Nom') }}</label>
                    <input v-model="form.name" class="mt-1 w-full rounded-md border bg-background px-3 py-2 text-sm" />
                </div>
                <div class="grid gap-3 md:grid-cols-2">
                    <div>
                        <label class="text-sm font-medium">{{ t('Plateforme') }}</label>
                        <select v-model="form.provider" class="mt-1 w-full rounded-md border bg-background px-3 py-2 text-sm">
                            <option value="meta">Meta</option>
                            <option value="x">X</option>
                        </select>
                    </div>
                    <div>
                        <label class="text-sm font-medium">{{ t('Type') }}</label>
                        <select v-model="form.type" class="mt-1 w-full rounded-md border bg-background px-3 py-2 text-sm">
                            <option value="facebook_page">Facebook Page</option>
                            <option value="instagram">Instagram</option>
                            <option value="whatsapp">WhatsApp</option>
                            <option value="x_dm">X DM</option>
                        </select>
                    </div>
                </div>
                <div>
                    <label class="text-sm font-medium">External ID (Page/Account/Phone Number ID)</label>
                    <input v-model="form.external_id" class="mt-1 w-full rounded-md border bg-background px-3 py-2 text-sm" />
                </div>
                <div>
                    <label class="text-sm font-medium">Access token (optional for now)</label>
                    <input v-model="form.access_token" class="mt-1 w-full rounded-md border bg-background px-3 py-2 text-sm" />
                </div>
                <div class="flex justify-end gap-2">
                    <button type="button" class="rounded-full border px-4 py-2 text-sm" @click="manualDialogOpen = false">{{ t('Annuler') }}</button>
                    <button type="submit" class="rounded-full bg-primary px-4 py-2 text-sm text-primary-foreground" :disabled="form.processing">{{ t('Enregistrer') }}</button>
                </div>
            </form>
        </DialogContent>
    </Dialog>

    <Dialog :open="settingsDialogOpen" @update:open="(open) => settingsDialogOpen = open">
        <DialogContent class="max-w-2xl">
            <DialogTitle>{{ t('Réglages automatiques') }}</DialogTitle>
            <p class="text-sm text-muted-foreground">{{ t("Alignez la messagerie sociale sur les horaires d'appels entrants: message automatique en fermeture, jour férié ou fermeture d'urgence.") }}</p>
            <form class="mt-4 space-y-4" @submit.prevent="saveSettings">
                <label class="flex items-center gap-2 text-sm">
                    <input v-model="settingsForm.messaging_auto_reply_enabled" type="checkbox" class="h-4 w-4 rounded border-input" />
                    <span>{{ t('Activer les réponses automatiques') }}</span>
                </label>

                <div>
                    <label class="text-sm font-medium">{{ t("File d'attente / horaires à utiliser") }}</label>
                    <select v-model="settingsForm.messaging_hours_queue_id" class="mt-1 w-full rounded-md border bg-background px-3 py-2 text-sm">
                        <option :value="null">{{ t('Aucune (désactivé)') }}</option>
                        <option v-for="q in queues" :key="q.id" :value="q.id">{{ q.name }}</option>
                    </select>
                    <p class="mt-1 text-xs text-muted-foreground">{{ t("Utilise les horaires, fermetures et l'urgence de cette file (comme les appels entrants).") }}</p>
                </div>

                <div>
                    <label class="text-sm font-medium">{{ t('Délai entre réponses automatiques (heures)') }}</label>
                    <input v-model.number="settingsForm.messaging_auto_reply_cooldown_hours" type="number" min="0" max="8760" class="mt-1 w-full rounded-md border bg-background px-3 py-2 text-sm" />
                    <p class="mt-1 text-xs text-muted-foreground">{{ t('0 = envoyer à chaque message. Sinon, un seul message automatique par raison pendant ce délai (par conversation).') }}</p>
                </div>

                <div>
                    <label class="text-sm font-medium">{{ t('Message (hors horaires)') }}</label>
                    <textarea v-model="settingsForm.messaging_closed_message" rows="3" class="mt-1 w-full rounded-md border bg-background px-3 py-2 text-sm" :placeholder="t('Ex: Nous sommes actuellement fermés. Nous vous répondrons dès la réouverture.')" />
                </div>

                <div>
                    <label class="text-sm font-medium">{{ t('Message (jour férié / fermeture)') }}</label>
                    <textarea v-model="settingsForm.messaging_holiday_message" rows="3" class="mt-1 w-full rounded-md border bg-background px-3 py-2 text-sm" :placeholder="t('Ex: Notre équipe est fermée aujourd’hui pour jour férié.')" />
                </div>

                <div>
                    <label class="text-sm font-medium">{{ t("Message (fermeture d'urgence)") }}</label>
                    <textarea v-model="settingsForm.messaging_emergency_message" rows="3" class="mt-1 w-full rounded-md border bg-background px-3 py-2 text-sm" :placeholder="t('Ex: En raison d’une situation exceptionnelle, nous ne pouvons pas répondre pour le moment.')" />
                </div>

                <div class="flex justify-end gap-2">
                    <button type="button" class="rounded-full border px-4 py-2 text-sm" @click="settingsDialogOpen = false">{{ t('Annuler') }}</button>
                    <button type="submit" class="rounded-full bg-primary px-4 py-2 text-sm text-primary-foreground" :disabled="settingsForm.processing">{{ t('Enregistrer') }}</button>
                </div>
            </form>
        </DialogContent>
    </Dialog>

    <Dialog :open="pendingDeleteChannelId !== null" @update:open="(open) => { if (!open) pendingDeleteChannelId = null; }">
        <DialogContent class="max-w-md">
            <DialogTitle>{{ t('Déconnecter le canal') }}</DialogTitle>
            <p class="text-sm text-muted-foreground">{{ t('Cela déconnectera le canal tout en conservant ses conversations et messages.') }}</p>
            <div class="mt-4 flex justify-end gap-2">
                <button type="button" class="rounded-full border px-3 py-2 text-sm" @click="pendingDeleteChannelId = null">{{ t('Annuler') }}</button>
                <button type="button" class="rounded-full bg-destructive px-3 py-2 text-sm text-destructive-foreground" @click="removeChannel">{{ t('Déconnecter') }}</button>
            </div>
        </DialogContent>
    </Dialog>
</template>
