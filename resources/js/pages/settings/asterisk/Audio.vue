<script setup lang="ts">
import { t } from '@/lib/i18n';
import { Head, router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import { Download, Music, Plus, Trash2 } from '@lucide/vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Attachment } from '@/components/ui/attachment';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatDate } from '@/lib/format';

type AudioFile = {
    id: number;
    kind: string;
    name: string;
    size: number;
    duration_seconds: number | null;
    asterisk_sound: string | null;
    asterisk_path: string | null;
    created_at: string | null;
};

defineOptions({
    layout: {
        breadcrumbs: [{ title: t('Fichiers audio'), href: '/settings/asterisk/audio' }],
    },
});

const props = defineProps<{
    files: AudioFile[];
    maxUploadKb: number;
}>();

const open = ref(false);
const form = useForm<{ name: string; file: File | null; kind: string }>({
    name: '',
    file: null,
    kind: 'ivr',
});

function submit(): void {
    form.post('/settings/asterisk/audio', {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            open.value = false;
            form.reset();
        },
    });
}

const fileToRemove = ref<AudioFile | null>(null);

function remove(file: AudioFile): void {
    fileToRemove.value = file;
}

function confirmRemove(): void {
    if (!fileToRemove.value) return;
    router.delete(`/settings/asterisk/audio/${fileToRemove.value.id}`, {
        preserveScroll: true,
        onFinish: () => {
            fileToRemove.value = null;
        },
    });
}

function humanSize(bytes: number): string {
    if (bytes < 1024) return `${bytes} B`;
    if (bytes < 1024 * 1024) return `${Math.round(bytes / 1024)} KB`;
    return `${(bytes / (1024 * 1024)).toFixed(1)} MB`;
}

function durationLabel(seconds: number | null): string {
    if (seconds === null) return '—';
    const m = Math.floor(seconds / 60);
    const s = seconds % 60;
    return `${m}:${String(s).padStart(2, '0')}`;
}
</script>

<template>
    <Head :title="t('Fichiers audio')" />

    <div class="space-y-6">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <Heading
                variant="small"
                :title="t('Fichiers audio (IVR / annonces)')"
                :description="t('Téléversez des fichiers audio pour vos IVR et annonces. Les fichiers sont stockés par équipe et copiés dans le répertoire Asterisk pour lecture.')"
            />
            <Button class="rounded-full" @click="open = true">
                <Plus class="mr-2 h-4 w-4" />
                {{ t('Ajouter un audio') }}
            </Button>
        </div>

        <div class="overflow-hidden rounded-lg border bg-card">
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="border-b bg-muted/30 text-left">
                        <tr>
                            <th class="px-4 py-3 font-medium">{{ t('Nom') }}</th>
                            <th class="px-4 py-3 font-medium">{{ t('Type') }}</th>
                            <th class="px-4 py-3 font-medium">{{ t('Durée') }}</th>
                            <th class="px-4 py-3 font-medium">{{ t('Taille') }}</th>
                            <th class="px-4 py-3 font-medium">{{ t('Nom son Asterisk') }}</th>
                            <th class="px-4 py-3 font-medium">{{ t('Ajouté le') }}</th>
                            <th class="px-4 py-3 font-medium text-right">{{ t('Actions') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-if="files.length === 0">
                            <td colspan="7" class="px-4 py-8 text-center text-muted-foreground">{{ t('Aucun fichier audio.') }}</td>
                        </tr>
                        <tr v-for="file in files" :key="file.id" class="border-b last:border-b-0">
                            <td class="px-4 py-3">
                                <div class="flex items-center gap-2 font-medium">
                                    <Music class="h-4 w-4 text-muted-foreground" />
                                    <span>{{ file.name }}</span>
                                </div>
                            </td>
                            <td class="px-4 py-3">{{ file.kind }}</td>
                            <td class="px-4 py-3">{{ durationLabel(file.duration_seconds) }}</td>
                            <td class="px-4 py-3">{{ humanSize(file.size) }}</td>
                            <td class="px-4 py-3">
                                <code v-if="file.asterisk_sound" class="rounded bg-muted px-1.5 py-0.5 text-xs">{{ file.asterisk_sound }}</code>
                                <span v-else class="text-xs text-muted-foreground">{{ t('Non copié (vérifier le répertoire Asterisk)') }}</span>
                            </td>
                            <td class="px-4 py-3 text-muted-foreground">{{ file.created_at ? formatDate(file.created_at) : '—' }}</td>
                            <td class="px-4 py-3">
                                <div class="flex justify-end gap-2">
                                    <a :href="`/settings/asterisk/audio/${file.id}/download`" class="inline-flex items-center rounded-full border px-3 py-1.5 text-xs hover:bg-muted">
                                        <Download class="mr-1 h-3.5 w-3.5" />{{ t('Télécharger') }}
                                    </a>
                                    <button type="button" class="inline-flex items-center rounded-full border px-3 py-1.5 text-xs text-destructive hover:bg-destructive/5" @click="remove(file)">
                                        <Trash2 class="mr-1 h-3.5 w-3.5" />{{ t('Supprimer') }}
                                    </button>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <Dialog :open="open" @update:open="(v) => (open = v)">
            <DialogContent class="overflow-hidden sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>{{ t('Ajouter un fichier audio') }}</DialogTitle>
                    <DialogDescription>{{ t('Le fichier sera converti pour Asterisk et copié dans le répertoire audio de votre équipe.') }}</DialogDescription>
                </DialogHeader>

                <div class="grid min-w-0 gap-4">
                    <div class="grid gap-2">
                        <Label for="audio_name">{{ t('Nom (optionnel)') }}</Label>
                        <Input id="audio_name" v-model="form.name" :placeholder="t('Ex: Message fermeture agence')" />
                        <InputError :message="form.errors.name" />
                    </div>

                    <div class="grid gap-2">
                        <Label for="audio_kind">{{ t('Type') }}</Label>
                        <select id="audio_kind" v-model="form.kind" class="h-[var(--control-h)] w-full rounded-full border border-input bg-[var(--field-bg)] px-3 text-sm shadow-[var(--field-shadow)] outline-none">
                            <option value="ivr">{{ t('IVR / annonce') }}</option>
                            <option value="moh">{{ t("Musique d'attente") }}</option>
                            <option value="closed">{{ t('Fermeture / hors horaires') }}</option>
                            <option value="holiday">{{ t('Jour férié / fermeture exceptionnelle') }}</option>
                            <option value="announcement">{{ t('Annonce') }}</option>
                            <option value="general">{{ t('Général') }}</option>
                        </select>
                        <InputError :message="form.errors.kind" />
                    </div>

                    <div class="grid gap-2">
                        <Label>{{ t('Fichier audio') }}</Label>
                        <Attachment
                            v-model="form.file"
                            accept="audio/*,.wav,.mp3,.ogg,.m4a"
                            :label="t('Choisir un fichier audio')"
                            :description="t('Max :size KB. WAV/MP3/OGG/M4A accepté (converti en WAV Asterisk si ffmpeg est installé).', { size: String(maxUploadKb) })"
                        />
                        <InputError :message="form.errors.file" />
                    </div>
                </div>

                <DialogFooter>
                    <Button variant="outline" class="rounded-full" @click="open = false">{{ t('Annuler') }}</Button>
                    <Button class="rounded-full" :disabled="form.processing || !form.file" @click="submit">
                        {{ form.processing ? t('Envoi…') : t('Téléverser') }}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <ConfirmDialog
            :open="fileToRemove !== null"
            :title="t('Supprimer le fichier audio')"
            :description="fileToRemove ? t('Supprimer :name ? Le fichier sera aussi supprimé du répertoire Asterisk si présent.', { name: fileToRemove.name }) : ''"
            :confirm-label="t('Supprimer')"
            @update:open="(v) => { if (!v) fileToRemove = null; }"
            @confirm="confirmRemove"
        />
    </div>
</template>
