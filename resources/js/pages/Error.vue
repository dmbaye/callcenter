<script setup lang="ts">
import { t } from '@/lib/i18n';
import { Head, Link } from '@inertiajs/vue3';
import { ArrowLeft, Home } from '@lucide/vue';
import { computed } from 'vue';

import AppLogoIcon from '@/components/AppLogoIcon.vue';
import { Button } from '@/components/ui/button';
import { home } from '@/routes';

const props = defineProps<{
    status: number;
}>();

const copy = computed(() => {
    const messages: Record<number, { title: string; description: string }> = {
        401: {
            title: t('Non autorisé'),
            description: t("Vous devez être connecté pour accéder à cette page."),
        },
        403: {
            title: t('Accès refusé'),
            description: t("Vous n'avez pas la permission d'accéder à cette page."),
        },
        404: {
            title: t('Page introuvable'),
            description: t("La page que vous cherchez n'existe pas ou a été déplacée."),
        },
        405: {
            title: t('Méthode non autorisée'),
            description: t("L'action demandée n'est pas autorisée pour cette page."),
        },
        409: {
            title: t('Conflit'),
            description: t("La demande n'a pas pu être traitée en raison d'un conflit."),
        },
        419: {
            title: t('Session expirée'),
            description: t('Votre session a expiré. Veuillez actualiser la page et réessayer.'),
        },
        429: {
            title: t('Trop de demandes'),
            description: t('Vous avez effectué trop de demandes. Veuillez patienter un instant avant de réessayer.'),
        },
        500: {
            title: t('Erreur serveur'),
            description: t("Une erreur inattendue s'est produite. Veuillez réessayer dans quelques instants."),
        },
        503: {
            title: t('Service indisponible'),
            description: t('Le service est temporairement indisponible pour maintenance. Veuillez réessayer plus tard.'),
        },
    };

    return (
        messages[props.status] ?? {
            title: t('Une erreur est survenue'),
            description: t("Quelque chose s'est mal passé. Veuillez réessayer."),
        }
    );
});

function goBack(): void {
    if (window.history.length > 1) {
        window.history.back();
        return;
    }

    window.location.href = home().url;
}
</script>

<template>
    <Head :title="`${status} — ${copy.title}`" />

    <div class="flex min-h-svh flex-col items-center justify-center bg-muted/40 p-6">
        <div class="w-full max-w-md text-center">
            <div class="mx-auto mb-6 flex size-14 items-center justify-center rounded-2xl bg-primary shadow-sm">
                <AppLogoIcon class="size-7 fill-current text-primary-foreground" />
            </div>

            <p class="text-sm font-semibold tracking-wide text-primary">{{ status }}</p>
            <h1 class="mt-2 text-3xl font-semibold tracking-tight text-foreground">{{ copy.title }}</h1>
            <p class="mt-3 text-sm leading-6 text-muted-foreground">{{ copy.description }}</p>

            <div class="mt-8 flex flex-col items-center justify-center gap-3 sm:flex-row">
                <Button variant="outline" @click="goBack">
                    <ArrowLeft class="size-4" />
                    {{ t('Retour') }}
                </Button>
                <Button as-child>
                    <Link :href="home()">
                        <Home class="size-4" />
                        {{ t("Retour à l'accueil") }}
                    </Link>
                </Button>
            </div>
        </div>
    </div>
</template>
