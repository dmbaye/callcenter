<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { ArrowRight, Building2, Check, Server, Sparkles } from '@lucide/vue';
import CampaignIllustration from '@/components/marketing/CampaignIllustration.vue';
import CrmIllustration from '@/components/marketing/CrmIllustration.vue';
import FeatureGrid from '@/components/marketing/FeatureGrid.vue';
import FeatureSpotlight from '@/components/marketing/FeatureSpotlight.vue';
import HeroIllustration from '@/components/marketing/HeroIllustration.vue';
import MeetingIllustration from '@/components/marketing/MeetingIllustration.vue';
import MessagingIllustration from '@/components/marketing/MessagingIllustration.vue';
import RoutingIllustration from '@/components/marketing/RoutingIllustration.vue';
import SupervisionIllustration from '@/components/marketing/SupervisionIllustration.vue';
import { Button } from '@/components/ui/button';
import { steps } from '@/data/marketing';
import { vReveal } from '@/lib/reveal';
import { register } from '@/routes';

const promises = [
    'Essai gratuit, sans moyen de paiement',
    'Appels, messages et vidéo dans un seul outil',
    'Cloud ou on-premise, selon vos besoins',
];
</script>

<template>
    <Head title="BaroHub — Plateforme de communications unifiées (UCaaS)" />

    <!-- Hero -->
    <section class="overflow-hidden px-4 pt-14 pb-16 sm:px-6 md:pt-20 lg:pb-24">
        <div class="mx-auto max-w-7xl">
            <div class="mx-auto max-w-4xl text-center">
                <Link
                    href="/features#campagnes"
                    class="mk-pop inline-flex items-center gap-2 rounded-full border bg-card py-1 pr-3 pl-1 text-sm font-semibold transition-colors hover:border-[var(--btn-outline-border-hover)]"
                >
                    <span
                        class="inline-flex items-center gap-1 rounded-full bg-primary px-2.5 py-0.5 text-xs font-bold text-white"
                    >
                        <Sparkles class="size-3" /> Nouveau
                    </span>
                    <span class="sm:hidden">Appels, messages et vidéo</span>
                    <span class="hidden sm:inline"
                        >Téléphonie, messagerie sociale et réunions vidéo</span
                    >
                    <ArrowRight class="size-3.5 text-muted-foreground" />
                </Link>

                <h1
                    class="mk-pop mt-7 text-[2.6rem] leading-[1.04] font-extrabold sm:text-6xl lg:text-7xl"
                >
                    Toute votre communication client, sur une seule plateforme.
                </h1>
                <p
                    class="mk-pop mx-auto mt-6 max-w-2xl text-lg leading-relaxed text-muted-foreground [animation-delay:80ms] sm:text-xl"
                >
                    Téléphonie, WhatsApp, Facebook, Instagram, vidéo et CRM réunis dans BaroHub. Votre équipe répond depuis le navigateur, avec tout le contexte client au même endroit.
                </p>
                <div
                    class="mk-pop mt-9 flex flex-col justify-center gap-3 [animation-delay:160ms] sm:flex-row"
                >
                    <Button as-child size="lg">
                        <Link :href="register().url">
                            Essayer gratuitement
                            <ArrowRight />
                        </Link>
                    </Button>
                    <Button as-child size="lg" variant="outline">
                        <Link href="/contact">Demander une démo</Link>
                    </Button>
                </div>
                <ul
                    class="mt-7 flex flex-wrap justify-center gap-x-6 gap-y-2 text-sm text-muted-foreground"
                >
                    <li
                        v-for="promise in promises"
                        :key="promise"
                        class="flex items-center gap-1.5"
                    >
                        <Check class="size-4 text-positive" /> {{ promise }}
                    </li>
                </ul>
            </div>

            <div v-reveal="200" class="mt-14 lg:mt-16">
                <HeroIllustration />
            </div>
        </div>
    </section>

    <div class="border-t" />

    <FeatureSpotlight
        id="entrant"
        eyebrow="Appels entrants"
        title="Chaque appel trouve la bonne personne."
        description="Horaires, menu vocal, files d'attente et débordement se règlent en quelques clics. Vos clients n'attendent plus dans le vide, et vos agents voient qui appelle avant de décrocher."
        :points="[
            'Menu vocal « tapez 1, tapez 2 » sans écrire de code',
            'Fermetures, jours fériés et fermeture d\'urgence',
            'Rappel proposé quand l\'attente devient longue',
            'Fiche de l\'appelant à l\'écran dès la sonnerie',
        ]"
        href="/features#entrant"
    >
        <RoutingIllustration />
    </FeatureSpotlight>

    <FeatureSpotlight
        id="campagnes"
        eyebrow="Campagnes sortantes"
        title="Appelez plus de clients, sans temps mort."
        description="Importez votre liste, choisissez un mode de numérotation et laissez la plateforme composer. Vos agents ne reçoivent que des personnes en ligne, avec leur fiche à l'écran."
        :points="[
            'Modes aperçu, progressif et « power »',
            'Détection de répondeur et liste « Ne pas appeler »',
            'Résultats d\'appel, rappels planifiés et nouvelles tentatives',
        ]"
        href="/features#campagnes"
        reverse
    >
        <CampaignIllustration />
    </FeatureSpotlight>

    <FeatureSpotlight
        id="supervision"
        eyebrow="Supervision en direct"
        title="Accompagnez vos agents pendant l'appel."
        description="Un seul écran pour voir la file, les agents et les appels en cours. Écoutez en silence ou soufflez un conseil à l'agent : le client n'entend rien."
        :points="[
            'Statuts des agents et file d\'attente en temps réel',
            'Écoute silencieuse, chuchotement et enregistrement des appels',
            'Niveau de service et satisfaction client',
        ]"
        href="/features#supervision"
    >
        <SupervisionIllustration />
    </FeatureSpotlight>

    <FeatureSpotlight
        id="crm"
        eyebrow="CRM et rapports"
        title="Gardez le contexte client et les chiffres."
        description="Suivez vos contacts dans un CRM intégré et pilotez l’activité avec des rapports clairs sur les appels, les agents, les files et les campagnes."
        :points="[
            'Fiches contacts et entreprises liées aux appels',
            'Rapports filtrables par période',
            'Export CSV pour analyser et partager',
        ]"
        href="/features#crm"
        reverse
    >
        <CrmIllustration />
    </FeatureSpotlight>

    <FeatureSpotlight
        id="video"
        eyebrow="Réunions vidéo"
        title="Réunissez l'équipe sans changer d'outil."
        description="Points d'équipe, formations ou rendez-vous client : lancez une réunion vidéo depuis la plateforme et invitez vos collègues en un clic."
        :points="[
            'Vidéo et partage d\'écran, enregistrement en offre Corporate',
            'Invitations en direct aux membres de l\'équipe',
        ]"
        href="/features#video"
    >
        <MeetingIllustration />
    </FeatureSpotlight>

    <FeatureSpotlight
        id="messagerie"
        eyebrow="Messagerie sociale"
        title="Vos messages clients, au même endroit."
        description="Recevez et répondez aux messages WhatsApp, Facebook et Instagram depuis une boîte partagée. Chaque conversation garde son contexte, avec affectation et historique."
        :points="[
            'WhatsApp, Facebook Messenger et Instagram',
            'Boîte de réception partagée avec affectation',
            'Pièces jointes, notes vocales et notifications en temps réel',
            'Contexte client avec CRM et historique des appels',
        ]"
        href="/features#messagerie"
        reverse
    >
        <MessagingIllustration />
    </FeatureSpotlight>

    <!-- Everything else -->
    <section class="bg-[var(--mk-layer)] px-4 py-20 sm:px-6 lg:py-24">
        <div class="mx-auto max-w-7xl">
            <div v-reveal class="max-w-2xl">
                <h2 class="text-3xl font-extrabold sm:text-[2.5rem]">
                    Une plateforme complète pour vos équipes.
                </h2>
                <p class="mt-4 text-lg text-muted-foreground">
                    Téléphonie, centre de contacts, messagerie, CRM et collaboration : les fonctions essentielles d'une plateforme UCaaS, simples à configurer.
                </p>
            </div>
            <FeatureGrid class="mt-12" />
        </div>
    </section>

    <!-- Deployment -->
    <section class="px-4 py-20 sm:px-6 lg:py-24">
        <div class="mx-auto max-w-7xl">
            <div class="grid gap-6 lg:grid-cols-2">
                <div v-reveal class="rounded-2xl border bg-card p-8 sm:p-10">
                    <div class="flex size-12 items-center justify-center rounded-xl bg-primary/10 text-primary">
                        <Sparkles class="size-6" />
                    </div>
                    <p class="mt-6 text-sm font-semibold tracking-[0.18em] text-primary uppercase">Cloud</p>
                    <h2 class="mt-3 text-3xl font-extrabold sm:text-4xl">Prêt à l'emploi, sans infrastructure.</h2>
                    <p class="mt-4 text-lg leading-relaxed text-muted-foreground">
                        Lancez votre plateforme UCaaS en quelques minutes. Nous hébergeons la téléphonie, la messagerie, les réunions vidéo et les mises à jour pour vous.
                    </p>
                    <ul class="mt-6 space-y-3 text-muted-foreground">
                        <li class="flex items-start gap-2"><Check class="mt-0.5 size-4 shrink-0 text-positive" /><span>Mise en service rapide</span></li>
                        <li class="flex items-start gap-2"><Check class="mt-0.5 size-4 shrink-0 text-positive" /><span>Mises à jour et maintenance incluses</span></li>
                        <li class="flex items-start gap-2"><Check class="mt-0.5 size-4 shrink-0 text-positive" /><span>Idéal pour démarrer vite</span></li>
                    </ul>
                </div>

                <div v-reveal="120" class="rounded-2xl border bg-card p-8 sm:p-10">
                    <div class="flex size-12 items-center justify-center rounded-xl bg-primary/10 text-primary">
                        <Server class="size-6" />
                    </div>
                    <p class="mt-6 text-sm font-semibold tracking-[0.18em] text-primary uppercase">On-premise</p>
                    <h2 class="mt-3 text-3xl font-extrabold sm:text-4xl">Sur vos serveurs, sous votre contrôle.</h2>
                    <p class="mt-4 text-lg leading-relaxed text-muted-foreground">
                        Déployez BaroHub dans votre propre environnement pour garder la maîtrise de vos données, de votre réseau et de votre infrastructure de communications.
                    </p>
                    <ul class="mt-6 space-y-3 text-muted-foreground">
                        <li class="flex items-start gap-2"><Check class="mt-0.5 size-4 shrink-0 text-positive" /><span>Déploiement sur votre infrastructure</span></li>
                        <li class="flex items-start gap-2"><Check class="mt-0.5 size-4 shrink-0 text-positive" /><span>Maîtrise de vos données et de votre réseau</span></li>
                        <li class="flex items-start gap-2"><Check class="mt-0.5 size-4 shrink-0 text-positive" /><span>Accompagnement pour l'installation et l'exploitation</span></li>
                    </ul>
                    <div class="mt-8">
                        <Button as-child variant="outline">
                            <Link href="/contact">
                                <Building2 class="size-4" />
                                Parler à l'équipe
                            </Link>
                        </Button>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- Getting started -->
    <section class="bg-[var(--mk-layer)] px-4 py-20 sm:px-6 lg:py-24">
        <div class="mx-auto max-w-7xl">
            <h2
                v-reveal
                class="max-w-2xl text-3xl font-extrabold sm:text-[2.5rem]"
            >
                Opérationnel en trois étapes.
            </h2>
            <ol class="mt-12 grid gap-4 md:grid-cols-3">
                <li
                    v-for="(item, index) in steps"
                    :key="item.title"
                    v-reveal="index * 100"
                    class="relative rounded-2xl border bg-card p-7"
                >
                    <span
                        class="text-5xl leading-none font-extrabold text-primary"
                        >{{ index + 1 }}</span
                    >
                    <h3 class="mt-5 text-xl font-extrabold">
                        {{ item.title }}
                    </h3>
                    <p class="mt-2 text-muted-foreground">
                        {{ item.description }}
                    </p>
                </li>
            </ol>
        </div>
    </section>
</template>
