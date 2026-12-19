<script setup lang="ts">
import { t } from '@/lib/i18n';
import { Download, Pause, Play, SkipBack, SkipForward } from '@lucide/vue';
import { onBeforeUnmount, ref, watch } from 'vue';
import WaveSurfer from 'wavesurfer.js';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { formatDuration } from '@/lib/format';

const props = defineProps<{
    url: string;
    duration: number | null;
}>();

const open = ref(false);
const waveform = ref<HTMLElement | null>(null);
const ws = ref<WaveSurfer | null>(null);
const playing = ref(false);
const currentTime = ref(0);
const totalDuration = ref(props.duration ?? 0);
const playbackRate = ref(1);

function destroy() {
    ws.value?.destroy();
    ws.value = null;
    playing.value = false;
    currentTime.value = 0;
    playbackRate.value = 1;
}

function init() {
    if (!waveform.value) return;
    destroy();
    const instance = WaveSurfer.create({
        container: waveform.value,
        url: props.url,
        waveColor: 'rgb(148 163 184)',
        progressColor: 'rgb(59 130 246)',
        cursorColor: 'rgb(59 130 246)',
        height: 96,
        barWidth: 2,
        barGap: 1,
        barRadius: 2,
        normalize: true,
    });
    ws.value = instance;
    instance.on('ready', () => {
        totalDuration.value = Math.floor(instance.getDuration() || props.duration || 0);
        instance.play();
    });
    instance.on('timeupdate', (time) => {
        currentTime.value = time;
    });
    instance.on('play', () => {
        playing.value = true;
    });
    instance.on('pause', () => {
        playing.value = false;
    });
    instance.on('finish', () => {
        playing.value = false;
    });
}

watch(open, async (isOpen) => {
    if (!isOpen) {
        destroy();
        return;
    }
    // wait for dialog content to render
    requestAnimationFrame(() => init());
});

function togglePlay() {
    ws.value?.playPause();
}
function skip(delta: number) {
    if (!ws.value) return;
    const d = totalDuration.value || ws.value.getDuration() || 1;
    const next = Math.max(0, Math.min(d, currentTime.value + delta));
    ws.value.seekTo(Math.min(1, Math.max(0, next / d)));
}
function setRate(rate: number) {
    playbackRate.value = rate;
    ws.value?.setPlaybackRate(rate);
}

onBeforeUnmount(destroy);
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
            <DialogContent class="sm:max-w-xl">
                <DialogHeader>
                    <DialogTitle>{{ t("Enregistrement de l'appel") }}</DialogTitle>
                    <DialogDescription>
                        {{ totalDuration ? t('Durée : :p0', { p0: formatDuration(totalDuration) }) : t("Écoutez ou téléchargez l'enregistrement.") }}
                    </DialogDescription>
                </DialogHeader>

                <div class="space-y-4">
                    <div ref="waveform" class="w-full overflow-hidden rounded-md bg-muted/20" />

                    <div class="flex items-center gap-2">
                        <Button type="button" variant="outline" size="icon" @click="skip(-5)">
                            <SkipBack class="size-4" />
                        </Button>
                        <Button type="button" size="icon" @click="togglePlay">
                            <Pause v-if="playing" class="size-4" />
                            <Play v-else class="size-4" />
                        </Button>
                        <Button type="button" variant="outline" size="icon" @click="skip(5)">
                            <SkipForward class="size-4" />
                        </Button>
                        <div class="ml-auto text-sm tabular-nums text-muted-foreground">
                            {{ formatDuration(Math.floor(currentTime)) }} / {{ formatDuration(totalDuration) }}
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div class="flex flex-wrap gap-2">
                            <Button
                                v-for="rate in [0.75, 1, 1.25, 1.5, 2]"
                                :key="rate"
                                type="button"
                                size="sm"
                                :variant="playbackRate === rate ? 'default' : 'outline'"
                                @click="setRate(rate)"
                            >
                                {{ rate }}x
                            </Button>
                        </div>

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
