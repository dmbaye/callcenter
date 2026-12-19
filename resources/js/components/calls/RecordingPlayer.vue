<script setup lang="ts">
import { t } from '@/lib/i18n';
import { Download, Play } from '@lucide/vue';
import { ref } from 'vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { formatDuration } from '@/lib/format';

defineProps<{
    url: string;
    duration: number | null;
}>();

const open = ref(false);
</script>

<template>
    <div>
        <Button
            size="sm"
            variant="outline"
            :aria-label="`Écouter l'enregistrement${duration ? ` (${formatDuration(duration)})` : ''}`"
            @click="open = true"
        >
            <Play class="size-4" />
            {{ duration ? formatDuration(duration) : t('Écouter') }}
        </Button>

        <Dialog :open="open" @update:open="open = $event">
            <DialogContent class="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>{{ t("Enregistrement de l'appel") }}</DialogTitle>
                    <DialogDescription>
                        {{ duration ? t('Durée : :p0', { p0: formatDuration(duration) }) : t("Écoutez ou téléchargez l'enregistrement.") }}
                    </DialogDescription>
                </DialogHeader>

                <div class="space-y-4">
                    <audio
                        v-if="open"
                        :src="url"
                        controls
                        autoplay
                        preload="metadata"
                        class="w-full"
                    />

                    <div class="flex justify-end">
                        <Button as="a" :href="`${url}?download=1`" variant="outline">
                            <Download class="size-4" />
                            {{ t('Télécharger') }}
                        </Button>
                    </div>
                </div>
            </DialogContent>
        </Dialog>
    </div>
</template>
