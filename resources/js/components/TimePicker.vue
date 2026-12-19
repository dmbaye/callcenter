<script setup lang="ts">
import { Clock } from '@lucide/vue';
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue';
import { cn } from '@/lib/utils';

const props = withDefaults(defineProps<{
    modelValue?: string | null;
    minuteStep?: number;
    disabled?: boolean;
    id?: string;
    ariaLabel?: string;
    placeholder?: string;
    class?: string;
}>(), {
    modelValue: '',
    minuteStep: 5,
    disabled: false,
    placeholder: '--:--',
});

const emit = defineEmits<{
    'update:modelValue': [value: string];
}>();

const open = ref(false);
const root = ref<HTMLElement | null>(null);
const trigger = ref<HTMLElement | null>(null);
const panel = ref<HTMLElement | null>(null);
const hourList = ref<HTMLElement | null>(null);
const minuteList = ref<HTMLElement | null>(null);
const panelStyle = ref<Record<string, string>>({});

const hours = Array.from({ length: 24 }, (_, i) => String(i).padStart(2, '0'));
const minutes = computed(() => {
    const step = Math.max(1, props.minuteStep);
    const items: string[] = [];
    for (let i = 0; i < 60; i += step) items.push(String(i).padStart(2, '0'));
    return items;
});

const parts = computed(() => {
    const value = props.modelValue ?? '';
    const match = value.match(/^(\d{1,2}):(\d{2})/);
    if (!match) return { hour: null as string | null, minute: null as string | null };
    return { hour: match[1].padStart(2, '0'), minute: match[2].padStart(2, '0') };
});

const display = computed(() => {
    if (!parts.value.hour || !parts.value.minute) return props.placeholder;
    return `${parts.value.hour}:${parts.value.minute}`;
});

function emitValue(hour: string | null, minute: string | null) {
    if (hour === null || minute === null) return;
    emit('update:modelValue', `${hour}:${minute}`);
}

function selectHour(hour: string) {
    emitValue(hour, parts.value.minute ?? '00');
}

function selectMinute(minute: string) {
    emitValue(parts.value.hour ?? '00', minute);
    open.value = false;
}

function updatePosition() {
    const el = trigger.value;
    if (!el) return;
    const rect = el.getBoundingClientRect();
    panelStyle.value = {
        position: 'fixed',
        top: `${rect.bottom + 8}px`,
        left: `${rect.left}px`,
        zIndex: '80',
    };
}

async function toggle() {
    if (props.disabled) return;
    open.value = !open.value;
    if (open.value) {
        await nextTick();
        updatePosition();
        scrollToSelected();
    }
}

function scrollToSelected() {
    const h = hourList.value?.querySelector('[data-selected="true"]') as HTMLElement | null;
    const m = minuteList.value?.querySelector('[data-selected="true"]') as HTMLElement | null;
    h?.scrollIntoView({ block: 'center' });
    m?.scrollIntoView({ block: 'center' });
}

function onDocumentPointerDown(event: PointerEvent) {
    if (!open.value) return;
    const target = event.target as Node;
    if (root.value?.contains(target)) return;
    if (panel.value?.contains(target)) return;
    open.value = false;
}

function onWindowChange() {
    if (open.value) updatePosition();
}

function onKeydown(event: KeyboardEvent) {
    if (event.key === 'Escape') open.value = false;
}

watch(open, (value) => {
    if (value) {
        document.addEventListener('pointerdown', onDocumentPointerDown);
        document.addEventListener('keydown', onKeydown);
        window.addEventListener('resize', onWindowChange);
        window.addEventListener('scroll', onWindowChange, true);
    } else {
        document.removeEventListener('pointerdown', onDocumentPointerDown);
        document.removeEventListener('keydown', onKeydown);
        window.removeEventListener('resize', onWindowChange);
        window.removeEventListener('scroll', onWindowChange, true);
    }
});

onBeforeUnmount(() => {
    document.removeEventListener('pointerdown', onDocumentPointerDown);
    document.removeEventListener('keydown', onKeydown);
    window.removeEventListener('resize', onWindowChange);
    window.removeEventListener('scroll', onWindowChange, true);
});
</script>

<template>
    <div ref="root" :class="cn('relative', props.class)">
        <button
            :id="id"
            ref="trigger"
            type="button"
            :aria-label="ariaLabel"
            :disabled="disabled"
            :class="cn(
                'border-input hover:border-[var(--input-hover)] flex h-[var(--control-h)] w-full min-w-0 items-center gap-2 rounded-full border bg-[var(--field-bg)] px-3 py-1 text-left text-base shadow-[var(--field-shadow)] transition-[color,box-shadow] outline-none disabled:pointer-events-none disabled:cursor-not-allowed disabled:opacity-50 md:text-sm',
                'focus-visible:border-ring focus-visible:ring-ring/50 focus-visible:ring-[3px]',
                open && 'border-ring ring-ring/50 ring-[3px]',
            )"
            @click="toggle"
        >
            <Clock class="size-4 shrink-0 text-muted-foreground" />
            <span :class="parts.hour ? 'text-foreground tabular-nums' : 'text-muted-foreground'">{{ display }}</span>
        </button>

        <Teleport to="body">
            <div
                v-if="open"
                ref="panel"
                :style="panelStyle"
                class="bg-popover text-popover-foreground fixed z-[80] mt-0 flex gap-1 rounded-xl border p-2 shadow-md"
            >
                <div class="flex flex-col">
                    <div class="px-2 pb-1 text-[11px] font-medium text-muted-foreground">HH</div>
                    <div ref="hourList" class="max-h-56 overflow-y-auto pr-1">
                        <button
                            v-for="hour in hours"
                            :key="hour"
                            type="button"
                            :data-selected="parts.hour === hour"
                            :class="cn(
                                'flex w-12 items-center justify-center rounded-md px-2 py-1.5 text-sm tabular-nums transition-colors hover:bg-accent hover:text-accent-foreground',
                                parts.hour === hour && 'bg-primary text-primary-foreground hover:bg-primary hover:text-primary-foreground',
                            )"
                            @click="selectHour(hour)"
                        >
                            {{ hour }}
                        </button>
                    </div>
                </div>
                <div class="w-px bg-border" />
                <div class="flex flex-col">
                    <div class="px-2 pb-1 text-[11px] font-medium text-muted-foreground">MM</div>
                    <div ref="minuteList" class="max-h-56 overflow-y-auto pr-1">
                        <button
                            v-for="minute in minutes"
                            :key="minute"
                            type="button"
                            :data-selected="parts.minute === minute"
                            :class="cn(
                                'flex w-12 items-center justify-center rounded-md px-2 py-1.5 text-sm tabular-nums transition-colors hover:bg-accent hover:text-accent-foreground',
                                parts.minute === minute && 'bg-primary text-primary-foreground hover:bg-primary hover:text-primary-foreground',
                            )"
                            @click="selectMinute(minute)"
                        >
                            {{ minute }}
                        </button>
                    </div>
                </div>
            </div>
        </Teleport>
    </div>
</template>
