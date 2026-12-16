<script setup lang="ts">
import { CalendarIcon, ChevronLeft, ChevronRight, X } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import { Button } from '@/components/ui/button';
import { intlLocale, t } from '@/lib/i18n';

const props = withDefaults(defineProps<{
    modelValue?: string | null;
    placeholder?: string;
    disabled?: boolean;
    required?: boolean;
    id?: string;
}>(), {
    modelValue: '',
    placeholder: 'Choisir une date',
    disabled: false,
    required: false,
});

const emit = defineEmits<{
    'update:modelValue': [value: string];
}>();

const open = ref(false);
const today = new Date();

function parse(value?: string | null) {
    if (!value) return null;
    const d = new Date(`${value}T00:00:00`);
    return Number.isNaN(d.getTime()) ? null : d;
}

const selected = computed(() => parse(props.modelValue));
const view = ref(new Date(selected.value ?? today));

watch(() => props.modelValue, (v) => {
    const d = parse(v);
    if (d) view.value = new Date(d);
});

const monthLabel = computed(() => new Intl.DateTimeFormat(intlLocale(), { month: 'long', year: 'numeric' }).format(view.value));
const weekDays = computed(() => {
    // Monday-based short weekday names
    const base = new Date(2024, 0, 1); // Monday
    return Array.from({ length: 7 }, (_, i) =>
        new Intl.DateTimeFormat(intlLocale(), { weekday: 'short' }).format(new Date(base.getFullYear(), base.getMonth(), base.getDate() + i)).replace('.', ''),
    );
});

const days = computed(() => {
    const year = view.value.getFullYear();
    const month = view.value.getMonth();
    const first = new Date(year, month, 1);
    const start = (first.getDay() + 6) % 7; // Monday start
    const count = new Date(year, month + 1, 0).getDate();
    const prevCount = new Date(year, month, 0).getDate();
    const cells: { date: Date; current: boolean }[] = [];
    for (let i = start - 1; i >= 0; i--) cells.push({ date: new Date(year, month - 1, prevCount - i), current: false });
    for (let i = 1; i <= count; i++) cells.push({ date: new Date(year, month, i), current: true });
    while (cells.length % 7 !== 0) cells.push({ date: new Date(year, month + 1, cells.length - (start + count) + 1), current: false });
    return cells;
});

function iso(d: Date) {
    const y = d.getFullYear();
    const m = String(d.getMonth() + 1).padStart(2, '0');
    const day = String(d.getDate()).padStart(2, '0');
    return `${y}-${m}-${day}`;
}
function same(a: Date | null, b: Date) {
    return !!a && a.getFullYear() === b.getFullYear() && a.getMonth() === b.getMonth() && a.getDate() === b.getDate();
}
function selectDate(d: Date) {
    emit('update:modelValue', iso(d));
    open.value = false;
}
function prevMonth() { view.value = new Date(view.value.getFullYear(), view.value.getMonth() - 1, 1); }
function nextMonth() { view.value = new Date(view.value.getFullYear(), view.value.getMonth() + 1, 1); }
function clear() { emit('update:modelValue', ''); open.value = false; }
</script>

<template>
    <div class="relative">
        <button
            :id="id"
            type="button"
            :disabled="disabled"
            class="border-input bg-background focus-visible:border-ring focus-visible:ring-ring/50 relative flex h-9 w-full items-center justify-between gap-2 rounded-full border px-3 py-2 text-sm shadow-xs outline-none focus-visible:ring-[3px] disabled:opacity-50"
            :class="[!modelValue ? 'text-muted-foreground' : 'text-foreground', open ? 'z-50' : '']"
            @click="open = !open"
        >
            <span class="truncate">{{ selected ? new Intl.DateTimeFormat(intlLocale(), { day: 'numeric', month: 'short', year: 'numeric' }).format(selected) : placeholder }}</span>
            <CalendarIcon class="size-4 shrink-0 text-muted-foreground" />
        </button>

        <div v-if="open" class="absolute z-50 mt-2 w-[280px] rounded-xl border bg-popover p-3 text-popover-foreground shadow-md">
            <div class="mb-2 flex items-center justify-between">
                <button type="button" class="inline-flex size-8 items-center justify-center rounded-md hover:bg-muted" @click="prevMonth"><ChevronLeft class="size-4" /></button>
                <div class="text-sm font-medium capitalize">{{ monthLabel }}</div>
                <button type="button" class="inline-flex size-8 items-center justify-center rounded-md hover:bg-muted" @click="nextMonth"><ChevronRight class="size-4" /></button>
            </div>
            <div class="mb-1 grid grid-cols-7 gap-1">
                <div v-for="d in weekDays" :key="d" class="py-1 text-center text-[11px] font-medium text-muted-foreground">{{ d }}</div>
            </div>
            <div class="grid grid-cols-7 gap-1">
                <button
                    v-for="(cell, i) in days"
                    :key="i"
                    type="button"
                    class="inline-flex size-8 items-center justify-center rounded-md text-sm transition-colors hover:bg-muted"
                    :class="[
                        !cell.current ? 'text-muted-foreground/50' : '',
                        same(selected, cell.date) ? 'bg-primary text-primary-foreground hover:bg-primary/90' : '',
                        same(today, cell.date) && !same(selected, cell.date) ? 'border border-primary/40' : '',
                    ]"
                    @click="selectDate(cell.date)"
                >
                    {{ cell.date.getDate() }}
                </button>
            </div>
            <div class="mt-3 flex items-center justify-between">
                <Button type="button" variant="ghost" size="sm" @click="clear"><X class="mr-1 size-3.5" />{{ t('Effacer') }}</Button>
                <Button type="button" variant="ghost" size="sm" @click="selectDate(today)">{{ t("Aujourd'hui") }}</Button>
            </div>
        </div>
        <div v-if="open" class="fixed inset-0 z-40" @click="open = false" />
    </div>
</template>
