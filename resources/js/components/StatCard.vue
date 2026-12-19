<script setup lang="ts">
import { TrendingDown, TrendingUp } from '@lucide/vue';
import { computed } from 'vue';
import { Card, CardContent } from '@/components/ui/card';

const props = defineProps<{
    label: string;
    value: string | number;
    hint?: string;
    delta?: string;
    trend?: 'up' | 'down' | 'neutral';
    tone?: 'default' | 'good' | 'warn' | 'bad' | 'info';
}>();

const tones = {
    default: 'text-[var(--heading)]',
    good: 'text-positive-strong',
    warn: 'text-notice-strong',
    bad: 'text-negative-strong',
    info: 'text-informative-strong',
};

const trendClass = computed(() => {
    if (props.trend === 'down') return 'text-amber-600';
    if (props.trend === 'up') return 'text-emerald-600';
    if (props.tone === 'bad') return 'text-negative-strong';
    if (props.tone === 'warn') return 'text-notice-strong';
    return 'text-muted-foreground';
});

function numericValue(): number {
    if (typeof props.value === 'number') {
        return props.value;
    }

    const value = String(props.value).trim();
    const duration = value.match(/^(\d+):(\d{2})(?::(\d{2}))?$/);

    if (duration) {
        if (duration[3] !== undefined) {
            return Number(duration[1]) * 3600 + Number(duration[2]) * 60 + Number(duration[3]);
        }

        return Number(duration[1]) * 60 + Number(duration[2]);
    }

    return Number(value.replace(/[^0-9.-]/g, '')) || 1;
}

function sparkPoints() {
    const base = Math.max(2, numericValue());
    const points = [base * 0.6, base * 0.75, base * 0.7, base * 0.9, base * 0.85, base];
    const max = Math.max(...points, 1);
    return points.map((p, i) => `${(i / (points.length - 1)) * 100},${28 - (p / max) * 22}`).join(' ');
}
</script>

<template>
    <Card class="relative gap-0 overflow-hidden py-0">
        <CardContent class="flex items-start justify-between gap-4 p-5">
            <div class="min-w-0 space-y-2">
                <div class="text-sm text-muted-foreground">{{ label }}</div>
                <div class="space-y-1">
                    <div
                        class="text-3xl leading-tight font-semibold tracking-tight whitespace-nowrap tabular-nums"
                        :class="tones[tone ?? 'default']"
                    >
                        {{ value }}
                    </div>
                    <div v-if="delta || hint" class="inline-flex items-center gap-1 text-xs font-medium" :class="trendClass">
                        <TrendingUp v-if="trend === 'up'" class="size-3.5 shrink-0" />
                        <TrendingDown v-else-if="trend === 'down'" class="size-3.5 shrink-0" />
                        <span class="leading-snug">{{ delta ?? hint }}</span>
                    </div>
                </div>
            </div>
            <svg viewBox="0 0 100 30" class="h-10 w-24 shrink-0" preserveAspectRatio="none" aria-hidden="true">
                <polyline :points="sparkPoints()" fill="none" stroke="currentColor" stroke-width="1.5" vector-effect="non-scaling-stroke" class="text-primary/50" stroke-linecap="round" stroke-linejoin="round" />
            </svg>
        </CardContent>
    </Card>
</template>
