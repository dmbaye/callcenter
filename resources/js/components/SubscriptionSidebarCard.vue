<script setup lang="ts">
import { t } from '@/lib/i18n';
import { Link, usePage } from '@inertiajs/vue3';
import { AlertTriangle, CreditCard } from '@lucide/vue';
import { computed } from 'vue';
import { formatDate } from '@/lib/format';
import { index as billing } from '@/routes/billing';

const page = usePage();
const summary = computed(() => (page.props.billing as any) ?? null);

const canManage = computed(() => {
    const role = (page.props.currentTeam as any)?.role;
    return role === 'owner' || role === 'admin';
});

const daysLeft = computed(() => {
    if (!summary.value?.endsAt) return null;
    return Math.ceil((new Date(summary.value.endsAt).getTime() - Date.now()) / 86_400_000);
});

const tone = computed(() => {
    const s = summary.value;
    if (!s) return '';
    if (s.state === 'expired') return 'border-negative-border bg-negative-subtle text-negative-strong';
    if (s.state === 'grace' || (daysLeft.value !== null && daysLeft.value <= 7)) return 'border-notice-border bg-notice-subtle text-notice-strong';
    return 'border-sidebar-border bg-sidebar-accent/50 text-sidebar-foreground';
});

const message = computed(() => {
    const s = summary.value;
    if (!s) return null;
    if (s.state === 'expired') return t('Abonnement expiré');
    if (s.state === 'grace') return t('Échéance dépassée');
    if (daysLeft.value !== null && daysLeft.value <= 7) return s.onTrial ? t('Essai bientôt terminé') : t('Renouvellement bientôt dû');
    return s.planName || t('Abonnement');
});

const detail = computed(() => {
    const s = summary.value;
    if (!s) return null;
    if (s.state === 'expired') return t('Équipe en lecture seule.');
    if (s.state === 'grace') return t('Fin le :p0', { p0: formatDate(s.endsAt) });
    if (daysLeft.value !== null && daysLeft.value <= 7) return t('Se termine le :p0', { p0: formatDate(s.endsAt) });
    return s.endsAt ? t("Jusqu'au :p0", { p0: formatDate(s.endsAt) }) : null;
});
</script>

<template>
    <div v-if="summary" class="rounded-xl border p-3 text-xs group-data-[collapsible=icon]:hidden" :class="tone">
        <div class="flex items-start gap-2">
            <AlertTriangle v-if="summary.state === 'expired' || summary.state === 'grace' || (daysLeft !== null && daysLeft <= 7)" class="mt-0.5 size-4 shrink-0" />
            <CreditCard v-else class="mt-0.5 size-4 shrink-0 opacity-80" />
            <div class="min-w-0 flex-1">
                <div class="font-medium truncate">{{ message }}</div>
                <div v-if="detail" class="mt-0.5 opacity-80">{{ detail }}</div>
                <Link v-if="canManage" :href="billing().url" class="mt-2 inline-flex font-medium underline underline-offset-2">
                    {{ summary.state === 'expired' || summary.state === 'grace' ? t('Renouveler') : t("Gérer l'abonnement") }}
                </Link>
            </div>
        </div>
    </div>
</template>
