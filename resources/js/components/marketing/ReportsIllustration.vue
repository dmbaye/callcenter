<script setup lang="ts">
import { ArrowDownToLine, Calendar, ChartColumnBig } from '@lucide/vue';
import BrowserFrame from './BrowserFrame.vue';

const bars = [35, 52, 44, 78, 63, 90, 71];
const days = ['Lun', 'Mar', 'Mer', 'Jeu', 'Ven', 'Sam', 'Dim'];
</script>

<template>
    <div class="mk-stage rounded-[28px] p-4 sm:p-8" aria-hidden="true">
        <BrowserFrame>
            <div class="p-5 sm:p-6">
                <div class="flex items-center justify-between gap-3">
                    <div>
                        <p class="text-sm font-semibold text-heading">Rapport d'appels</p>
                        <p class="text-xs text-muted-foreground">Performance par agent, file et campagne.</p>
                    </div>
                    <div class="hidden items-center gap-2 sm:flex">
                        <span class="inline-flex items-center gap-1.5 rounded-full border bg-muted/40 px-3 py-1.5 text-xs text-muted-foreground"><Calendar class="size-3.5" />7 derniers jours</span>
                        <span class="inline-flex items-center gap-1.5 rounded-full border bg-card px-3 py-1.5 text-xs font-medium text-heading"><ArrowDownToLine class="size-3.5" />Exporter</span>
                    </div>
                </div>
                <div class="mt-5 grid grid-cols-3 gap-3">
                    <div class="rounded-xl border bg-muted/20 p-3">
                        <p class="text-[11px] text-muted-foreground">Appels traités</p>
                        <p class="mt-1 text-lg font-semibold text-heading">1 284</p>
                    </div>
                    <div class="rounded-xl border bg-muted/20 p-3">
                        <p class="text-[11px] text-muted-foreground">Taux de réponse</p>
                        <p class="mt-1 text-lg font-semibold text-positive-strong">92%</p>
                    </div>
                    <div class="rounded-xl border bg-muted/20 p-3">
                        <p class="text-[11px] text-muted-foreground">Durée moyenne</p>
                        <p class="mt-1 text-lg font-semibold text-heading">3:42</p>
                    </div>
                </div>
                <div class="mt-5 rounded-xl border p-4">
                    <div class="flex items-center gap-2 text-xs font-medium text-muted-foreground">
                        <ChartColumnBig class="size-4 text-primary" />
                        Appels par jour
                    </div>
                    <div class="mt-4 flex h-36 items-end gap-2">
                        <div v-for="(bar, i) in bars" :key="days[i]" class="flex flex-1 flex-col items-center gap-2">
                            <div class="w-full rounded-t-md bg-primary/80" :style="{ height: `${bar}%` }" />
                            <span class="text-[10px] text-muted-foreground">{{ days[i] }}</span>
                        </div>
                    </div>
                </div>
            </div>
        </BrowserFrame>
    </div>
</template>
