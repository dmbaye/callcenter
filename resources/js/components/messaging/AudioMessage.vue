<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref, watch } from 'vue';
import WaveSurfer from 'wavesurfer.js';
import { Pause, Play } from '@lucide/vue';

const props = defineProps<{
    src: string;
}>();

const container = ref<HTMLElement | null>(null);
const isReady = ref(false);
const isPlaying = ref(false);
const duration = ref(0);
const currentTime = ref(0);
let wavesurfer: WaveSurfer | null = null;

function formatSeconds(value: number): string {
    if (!Number.isFinite(value) || value < 0) return '0:00';
    const minutes = Math.floor(value / 60);
    const seconds = Math.floor(value % 60);
    return `${minutes}:${String(seconds).padStart(2, '0')}`;
}

function toggle() {
    if (!wavesurfer) return;
    void wavesurfer.playPause();
}

onMounted(() => {
    if (!container.value) return;

    wavesurfer = WaveSurfer.create({
        container: container.value,
        height: 40,
        waveColor: 'rgba(148, 163, 184, 0.7)',
        progressColor: '#0ea5e9',
        cursorColor: '#0ea5e9',
        barWidth: 2,
        barGap: 2,
        barRadius: 2,
        url: props.src,
    });

    wavesurfer.on('ready', () => {
        isReady.value = true;
        duration.value = wavesurfer?.getDuration() ?? 0;
    });

    wavesurfer.on('play', () => {
        isPlaying.value = true;
    });

    wavesurfer.on('pause', () => {
        isPlaying.value = false;
    });

    wavesurfer.on('finish', () => {
        isPlaying.value = false;
    });

    wavesurfer.on('timeupdate', (time) => {
        currentTime.value = time;
    });
});

watch(
    () => props.src,
    async (src) => {
        if (!wavesurfer || !src) return;
        isReady.value = false;
        isPlaying.value = false;
        currentTime.value = 0;
        duration.value = 0;
        await wavesurfer.load(src);
    },
);

onBeforeUnmount(() => {
    wavesurfer?.destroy();
    wavesurfer = null;
});
</script>

<template>
    <div class="flex min-w-56 items-center gap-3 rounded-xl border bg-background/70 px-3 py-2">
        <button
            type="button"
            class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-primary text-primary-foreground"
            @click="toggle"
            :disabled="!isReady"
        >
            <Pause v-if="isPlaying" class="h-4 w-4" />
            <Play v-else class="h-4 w-4" />
        </button>
        <div class="min-w-0 flex-1">
            <div ref="container" class="w-full" />
            <div class="mt-1 text-[10px] text-muted-foreground">
                {{ formatSeconds(currentTime) }} / {{ formatSeconds(duration) }}
            </div>
        </div>
    </div>
</template>
