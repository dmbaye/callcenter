<script setup lang="ts">
import { computed, ref } from 'vue';
import { FileAudio, Paperclip, X } from '@lucide/vue';
import { cn } from '@/lib/utils';

const props = withDefaults(defineProps<{
    modelValue?: File | null;
    accept?: string;
    label?: string;
    description?: string;
    disabled?: boolean;
    class?: string;
}>(), {
    modelValue: null,
    accept: '',
    label: 'Choose file',
    description: '',
    disabled: false,
    class: '',
});

const emit = defineEmits<{
    'update:modelValue': [file: File | null];
}>();

const input = ref<HTMLInputElement | null>(null);
const dragging = ref(false);

const fileName = computed(() => props.modelValue?.name ?? '');
const fileSize = computed(() => {
    const size = props.modelValue?.size ?? 0;
    if (!size) return '';
    if (size < 1024) return `${size} B`;
    if (size < 1024 * 1024) return `${Math.round(size / 1024)} KB`;
    return `${(size / (1024 * 1024)).toFixed(1)} MB`;
});

function openPicker(): void {
    if (!props.disabled) input.value?.click();
}

function onChange(event: Event): void {
    const file = (event.target as HTMLInputElement).files?.[0] ?? null;
    emit('update:modelValue', file);
}

function onDrop(event: DragEvent): void {
    dragging.value = false;
    if (props.disabled) return;
    const file = event.dataTransfer?.files?.[0] ?? null;
    if (file) emit('update:modelValue', file);
}

function clear(): void {
    emit('update:modelValue', null);
    if (input.value) input.value.value = '';
}

defineExpose({ openPicker, clear });
</script>

<template>
    <div :class="cn('grid min-w-0 gap-2', props.class)">
        <input
            ref="input"
            type="file"
            :accept="accept"
            class="hidden"
            :disabled="disabled"
            @change="onChange"
        />

        <div
            role="button"
            tabindex="0"
            :class="cn(
                'flex w-full min-w-0 items-center gap-3 rounded-xl border border-dashed bg-muted/20 px-4 py-4 text-left transition',
                dragging ? 'border-primary bg-primary/5' : 'hover:bg-muted/40',
                disabled && 'pointer-events-none opacity-50',
            )"
            @click="openPicker"
            @keydown.enter.prevent="openPicker"
            @keydown.space.prevent="openPicker"
            @dragenter.prevent="dragging = true"
            @dragover.prevent="dragging = true"
            @dragleave.prevent="dragging = false"
            @drop.prevent="onDrop"
        >
            <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full border bg-background">
                <FileAudio v-if="modelValue" class="h-4 w-4 text-muted-foreground" />
                <Paperclip v-else class="h-4 w-4 text-muted-foreground" />
            </div>

            <div class="min-w-0 flex-1">
                <p class="truncate text-sm font-medium">
                    {{ modelValue ? fileName : label }}
                </p>
                <p class="truncate text-xs text-muted-foreground">
                    {{ modelValue ? fileSize : description }}
                </p>
            </div>

            <button
                v-if="modelValue"
                type="button"
                class="inline-flex h-8 w-8 items-center justify-center rounded-full border bg-background text-muted-foreground hover:text-foreground"
                @click.stop="clear"
            >
                <X class="h-4 w-4" />
            </button>
        </div>
    </div>
</template>
