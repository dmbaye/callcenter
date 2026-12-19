<script setup lang="ts">
import { Building2, Mail, Phone, Search, UserRound } from '@lucide/vue';
import BrowserFrame from './BrowserFrame.vue';

const rows = [
    { name: 'Awa Diop', company: 'Teranga SARL', phone: '+221 77 123 45 67', status: 'Client', tone: 'bg-positive/15 text-positive-strong' },
    { name: 'Moussa Ndiaye', company: 'Sahel Logistics', phone: '+221 76 555 10 20', status: 'Prospect', tone: 'bg-informative/15 text-informative-strong' },
    { name: 'Fatou Sow', company: 'Baobab Services', phone: '+221 78 901 22 33', status: 'Rappel', tone: 'bg-notice/15 text-notice-strong' },
];
</script>

<template>
    <div class="mk-stage rounded-[28px] p-4 sm:p-8" aria-hidden="true">
        <BrowserFrame>
            <div class="p-5 sm:p-6">
                <div class="flex items-center justify-between gap-3">
                    <div>
                        <p class="text-sm font-semibold text-heading">Contacts</p>
                        <p class="text-xs text-muted-foreground">Vos fiches clients, liées aux appels.</p>
                    </div>
                    <div class="hidden items-center gap-2 rounded-full border bg-muted/40 px-3 py-1.5 text-xs text-muted-foreground sm:flex">
                        <Search class="size-3.5" />
                        Rechercher un contact…
                    </div>
                </div>
                <div class="mt-4 overflow-hidden rounded-xl border">
                    <div class="grid grid-cols-[1.2fr_1fr_1fr_auto] gap-3 border-b bg-muted/40 px-4 py-2 text-[11px] font-medium text-muted-foreground">
                        <span>Nom</span><span>Entreprise</span><span>Téléphone</span><span>Statut</span>
                    </div>
                    <div v-for="row in rows" :key="row.name" class="grid grid-cols-[1.2fr_1fr_1fr_auto] items-center gap-3 border-b px-4 py-3 text-sm last:border-b-0">
                        <span class="flex items-center gap-2 font-medium text-heading">
                            <span class="flex size-7 items-center justify-center rounded-full bg-primary/10 text-primary"><UserRound class="size-3.5" /></span>
                            {{ row.name }}
                        </span>
                        <span class="flex items-center gap-1.5 text-muted-foreground"><Building2 class="size-3.5" />{{ row.company }}</span>
                        <span class="flex items-center gap-1.5 text-muted-foreground"><Phone class="size-3.5" />{{ row.phone }}</span>
                        <span class="rounded-full px-2 py-0.5 text-[11px] font-semibold" :class="row.tone">{{ row.status }}</span>
                    </div>
                </div>
                <div class="mt-4 grid grid-cols-3 gap-3">
                    <div class="rounded-xl border bg-muted/20 p-3">
                        <p class="text-[11px] text-muted-foreground">Appels liés</p>
                        <p class="mt-1 text-lg font-semibold text-heading">128</p>
                    </div>
                    <div class="rounded-xl border bg-muted/20 p-3">
                        <p class="text-[11px] text-muted-foreground">Doublons détectés</p>
                        <p class="mt-1 text-lg font-semibold text-heading">3</p>
                    </div>
                    <div class="rounded-xl border bg-muted/20 p-3">
                        <p class="text-[11px] text-muted-foreground">Champs personnalisés</p>
                        <p class="mt-1 flex items-center gap-1 text-lg font-semibold text-heading"><Mail class="size-4 text-muted-foreground" /> 12</p>
                    </div>
                </div>
            </div>
        </BrowserFrame>
    </div>
</template>
