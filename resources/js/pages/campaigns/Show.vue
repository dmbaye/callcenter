<script setup lang="ts">
import { t } from '@/lib/i18n';
import { Head, Link, router, useForm, usePage, usePoll } from '@inertiajs/vue3';
import {
    BarChart3,
    CheckCircle2,
    ClipboardList,
    Download,
    EllipsisVertical,
    Pause,
    Pencil,
    Play,
    RotateCcw,
    Trash2,
    Upload,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import CampaignStatusBadge from '@/components/campaigns/CampaignStatusBadge.vue';
import InputError from '@/components/InputError.vue';
import StatCard from '@/components/StatCard.vue';
import StatusLight from '@/components/StatusLight.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import PaginationBar from '@/components/PaginationBar.vue';
import { formatDate, formatDateTime, formatDuration } from '@/lib/format';
import {
    destroy,
    edit,
    exportMethod,
    index,
    recycle,
    show,
    transition,
} from '@/routes/campaigns';
import {
    priority as bulkPriority,
    destroy as destroyContact,
    importMethod,
    store as storeContact,
    update as updateContact,
} from '@/routes/campaigns/contacts';
import type {
    AgentStat,
    CampaignDetails,
    CampaignStatsSummary,
    ContactCard,
    Option,
    Paginated,
    Team,
} from '@/types';

const props = defineProps<{
    campaign: CampaignDetails;
    stats: CampaignStatsSummary;
    agentStats: AgentStat[];
    agents: { id: number; name: string; presence: string }[];
    contacts: Paginated<ContactCard>;
    filters: { status?: string; search?: string };
    contactStatuses: Option[];
    canManage: boolean;
    enabled: boolean;
    survey: { questions: number; responses: number; completed: number };
}>();

defineOptions({
    layout: (props: { currentTeam?: Team | null }) => ({
        breadcrumbs: [
            {
                title: 'Campagnes',
                href: props.currentTeam ? index(props.currentTeam.slug) : '/',
            },
        ],
    }),
});

const page = usePage();
const slug = computed(() => page.props.currentTeam?.slug ?? '');
const args = computed(() => ({
    current_team: slug.value,
    campaign: props.campaign.id,
}));
const campaignError = computed(
    () => (page.props.errors as Record<string, string> | undefined)?.campaign,
);

const importForm = useForm<{ file: File | null }>({ file: null });
const priorityForm = useForm({
    priority: 0,
    country: '',
    region: '',
    cercle: '',
    commune: '',
});
const contactForm = useForm({
    phone: '',
    first_name: '',
    last_name: '',
    company: '',
    country: 'Mali',
    region: '',
    cercle: '',
    commune: '',
    address: '',
    priority: 0,
});
const editingContact = ref<ContactCard | null>(null);
const contactToDelete = ref<ContactCard | null>(null);
const editContactForm = useForm({
    phone: '',
    first_name: '',
    last_name: '',
    company: '',
    email: '',
    country: '',
    region: '',
    cercle: '',
    commune: '',
    address: '',
    priority: 0,
});
const search = ref(props.filters.search ?? '');
const status = ref(props.filters.status ?? '');
const showFullDescription = ref(false);
const descriptionIsLong = computed(() => (props.campaign.description?.length ?? 0) > 180);

function act(action: 'start' | 'pause' | 'complete') {
    router.post(
        transition({ ...args.value, action }).url,
        {},
        { preserveScroll: true },
    );
}

function onFile(event: Event) {
    importForm.file = (event.target as HTMLInputElement).files?.[0] ?? null;
}

function importContacts() {
    importForm.post(importMethod(args.value).url, {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => importForm.reset(),
    });
}

function addContact() {
    contactForm.post(storeContact(args.value).url, {
        preserveScroll: true,
        onSuccess: () => contactForm.reset(),
    });
}

function applyBulkPriority() {
    priorityForm.post(bulkPriority(args.value).url, {
        preserveScroll: true,
    });
}

function filter(pageNumber?: number) {
    router.get(
        show(args.value).url,
        {
            search: search.value || undefined,
            status: status.value || undefined,
            per_page: props.contacts.per_page !== 10 ? props.contacts.per_page : undefined,
            page: pageNumber,
        },
        {
            preserveScroll: true,
            preserveState: true,
            only: ['contacts', 'filters'],
        },
    );
}

function setContactsPerPage(perPage: number) {
    router.get(
        show(args.value).url,
        {
            search: search.value || undefined,
            status: status.value || undefined,
            per_page: perPage,
        },
        {
            preserveScroll: true,
            preserveState: true,
            only: ['contacts', 'filters'],
        },
    );
}

function openEditContact(contact: ContactCard) {
    editingContact.value = contact;
    editContactForm.clearErrors();
    editContactForm.defaults({
        phone: contact.phone,
        first_name: contact.firstName ?? '',
        last_name: contact.lastName ?? '',
        company: contact.company ?? '',
        email: contact.email ?? '',
        country: contact.country ?? '',
        region: contact.region ?? '',
        cercle: contact.cercle ?? '',
        commune: contact.commune ?? '',
        address: contact.address ?? '',
        priority: contact.priority ?? 0,
    });
    editContactForm.reset();
}

function saveContact() {
    if (!editingContact.value) return;

    editContactForm.put(
        updateContact({ ...args.value, contact: editingContact.value.id }).url,
        {
            preserveScroll: true,
            onSuccess: () => {
                editingContact.value = null;
            },
        },
    );
}

function confirmRemoveContact(contact: ContactCard) {
    contactToDelete.value = contact;
}

function removeContact() {
    if (!contactToDelete.value) {
        return;
    }

    router.delete(destroyContact({ ...args.value, contact: contactToDelete.value.id }).url, {
        preserveScroll: true,
        onFinish: () => {
            contactToDelete.value = null;
        },
    });
}

function removeCampaign() {
    if (
        window.confirm(
            `Supprimer la campagne « ${props.campaign.name} » et ses contacts ?`,
        )
    ) {
        router.delete(destroy(args.value).url);
    }
}

function percent(count: number, total: number) {
    return total > 0 ? Math.round((count * 100) / total) : 0;
}

// Live figures while the campaign runs (Inertia live props).
usePoll(10000, { only: ['stats', 'agentStats', 'agents', 'contacts', 'campaign'] });

const presenceVariant: Record<string, 'positive' | 'notice' | 'neutral'> = {
    available: 'positive',
    paused: 'notice',
    offline: 'neutral',
};
</script>

<template>
    <Head :title="campaign.name" />

    <div class="flex flex-col gap-6 p-4 md:p-6">
        <header class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <div class="flex flex-wrap items-center gap-2">
                    <h1 class="text-2xl font-semibold">{{ campaign.name }}</h1>
                    <CampaignStatusBadge
                        :status="campaign.status"
                        :label="campaign.statusLabel"
                    />
                    <Badge variant="outline">{{
                        campaign.dialModeLabel
                    }}</Badge>
                    <span
                        v-if="
                            campaign.status === 'running' &&
                            !stats.live.withinHours
                        "
                        class="text-sm text-notice-strong"
                        >{{ t("Hors horaires d'appel") }}</span
                    >
                </div>
                <div v-if="campaign.description" class="mt-1 max-w-2xl">
                    <p
                        class="text-sm text-muted-foreground whitespace-pre-line"
                        :class="!showFullDescription && descriptionIsLong ? 'line-clamp-2' : ''"
                    >
                        {{ campaign.description }}
                    </p>
                    <Button
                        v-if="descriptionIsLong"
                        variant="link"
                        size="sm"
                        class="h-auto px-0"
                        @click="showFullDescription = !showFullDescription"
                    >
                        {{ showFullDescription ? t('Voir moins') : t('Voir plus') }}
                    </Button>
                </div>
            </div>
            <div class="flex flex-wrap gap-2">
                <Button
                    v-if="
                        enabled &&
                        (campaign.status === 'draft' ||
                            campaign.status === 'paused' ||
                            campaign.status === 'completed')
                    "
                    @click="act('start')"
                    ><Play /> {{ t('Lancer') }}</Button
                >
                <Button as-child variant="outline">
                    <a :href="exportMethod(args).url"
                        ><Download /> {{ t('Export CSV') }}</a
                    >
                </Button>
                <Button as-child variant="outline">
                    <Link
                        :href="`/${args.current_team}/campaigns/${campaign.id}/survey`"
                        ><ClipboardList />
                        {{
                            survey.questions
                                ? t('Questionnaire (:count)', {
                                      count: survey.questions,
                                  })
                                : t('Créer un questionnaire')
                        }}</Link
                    >
                </Button>
                <Button v-if="survey.responses" as-child variant="outline">
                    <Link
                        :href="`/${args.current_team}/campaigns/${campaign.id}/survey/results`"
                        ><BarChart3 />
                        {{
                            t('Résultats (:count)', {
                                count: survey.responses,
                            })
                        }}</Link
                    >
                </Button>

                <DropdownMenu
                    v-if="
                        canManage ||
                        campaign.status === 'running' ||
                        (campaign.status !== 'completed' && campaign.status !== 'draft')
                    "
                >
                    <DropdownMenuTrigger as-child>
                        <Button variant="outline" size="icon" :aria-label="t('Plus d\'actions')">
                            <EllipsisVertical />
                        </Button>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent align="end">
                        <DropdownMenuItem
                            v-if="campaign.status === 'running'"
                            @click="act('pause')"
                        >
                            <Pause class="size-4" />
                            {{ t('Mettre en pause') }}
                        </DropdownMenuItem>
                        <DropdownMenuItem
                            v-if="campaign.status !== 'completed' && campaign.status !== 'draft'"
                            @click="act('complete')"
                        >
                            <CheckCircle2 class="size-4" />
                            {{ t('Terminer') }}
                        </DropdownMenuItem>
                        <DropdownMenuItem v-if="canManage" as-child>
                            <Link :href="edit(args).url">
                                <Pencil class="size-4" />
                                {{ t('Modifier') }}
                            </Link>
                        </DropdownMenuItem>
                    </DropdownMenuContent>
                </DropdownMenu>
            </div>
        </header>

        <p
            v-if="campaignError"
            class="rounded-md bg-negative/10 p-3 text-sm text-negative-strong"
            role="alert"
        >
            {{ campaignError }}
        </p>

        <section class="grid grid-cols-2 gap-3 lg:grid-cols-4 xl:grid-cols-7">
            <StatCard label="Contacts" :value="stats.contacts.total" />
            <StatCard
                :label="t('Liste traitée')"
                :value="`${stats.contacts.penetration} %`"
                :hint="`${stats.contacts.callableNow} appelables maintenant`"
            />
            <StatCard label="Appels" :value="stats.attempts.total" />
            <StatCard
                :label="t('Taux de joignabilité')"
                :value="`${stats.attempts.connectRate} %`"
                tone="info"
            />
            <StatCard
                label="Conversion"
                :value="`${stats.attempts.conversionRate} %`"
                hint="succès / joints"
                tone="good"
            />
            <StatCard
                :label="t('Abandons (1 h)')"
                :value="`${stats.attempts.abandonRateHour} %`"
                :hint="`seuil ${campaign.maxAbandonRate} %`"
                :tone="
                    stats.attempts.abandonRateHour > campaign.maxAbandonRate
                        ? 'bad'
                        : 'default'
                "
            />
            <StatCard
                :label="t('Conversation moy.')"
                :value="formatDuration(stats.attempts.avgTalkSeconds)"
            />
        </section>

        <Card v-if="stats.byRegion?.length">
            <CardHeader>
                <CardTitle>{{ t('Performance par région') }}</CardTitle>
                <CardDescription>{{ t('Joignabilité, conversion et abandons par région (sur les tentatives).') }}</CardDescription>
            </CardHeader>
            <CardContent>
                <Table>
                    <TableHeader>
                        <TableRow>
                            <TableHead>{{ t('Région') }}</TableHead>
                            <TableHead class="text-right">{{ t('Tentatives') }}</TableHead>
                            <TableHead class="text-right">{{ t('Joints') }}</TableHead>
                            <TableHead class="text-right">{{ t('Joignabilité') }}</TableHead>
                            <TableHead class="text-right">{{ t('Conversion') }}</TableHead>
                            <TableHead class="text-right">{{ t('Abandons') }}</TableHead>
                            <TableHead class="text-right">{{ t('Sans réponse') }}</TableHead>
                            <TableHead class="text-right">{{ t('Échecs') }}</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableRow v-for="row in stats.byRegion" :key="row.region">
                            <TableCell class="font-medium">{{ row.region || '—' }}</TableCell>
                            <TableCell class="text-right tabular-nums">{{ row.attempts }}</TableCell>
                            <TableCell class="text-right tabular-nums">{{ row.connected }}</TableCell>
                            <TableCell class="text-right tabular-nums">{{ row.reachability }} %</TableCell>
                            <TableCell class="text-right tabular-nums">{{ row.conversion }} %</TableCell>
                            <TableCell class="text-right tabular-nums">{{ row.abandoned }}</TableCell>
                            <TableCell class="text-right tabular-nums">{{ row.noAnswer }}</TableCell>
                            <TableCell class="text-right tabular-nums">{{ row.failed }}</TableCell>
                        </TableRow>
                    </TableBody>
                </Table>
            </CardContent>
        </Card>

        <div class="grid gap-6 xl:grid-cols-3">
            <Card>
                <CardHeader
                    ><CardTitle>{{
                        t('Résultats des appels')
                    }}</CardTitle></CardHeader
                >
                <CardContent class="space-y-2">
                    <div
                        v-for="row in stats.attempts.byResult.filter(
                            (r) => r.count > 0,
                        )"
                        :key="row.result"
                        class="text-sm"
                    >
                        <div class="flex justify-between">
                            <span>{{ row.label }}</span>
                            <span class="tabular-nums">{{ row.count }}</span>
                        </div>
                        <div
                            class="mt-1 h-1.5 overflow-hidden rounded-full bg-muted"
                        >
                            <div
                                class="h-full rounded-full bg-primary"
                                :style="{
                                    width: `${percent(row.count, stats.attempts.total)}%`,
                                }"
                            />
                        </div>
                    </div>
                    <p
                        v-if="stats.attempts.total === 0"
                        class="text-sm text-muted-foreground"
                    >
                        {{ t("Aucun appel pour l'instant.") }}
                    </p>
                    <p class="pt-2 text-xs text-muted-foreground">
                        {{
                            t(
                                'En direct : :p0 en numérotation, :p1 en conversation, ratio :p2.',
                                {
                                    p0: stats.live.inFlight,
                                    p1: stats.live.connected,
                                    p2: stats.live.effectiveRatio,
                                },
                            )
                        }}
                    </p>
                </CardContent>
            </Card>

            <Card>
                <CardHeader
                    ><CardTitle>{{
                        t('Qualifications')
                    }}</CardTitle></CardHeader
                >
                <CardContent class="space-y-2">
                    <div
                        v-for="row in stats.dispositions"
                        :key="row.id"
                        class="flex items-center justify-between text-sm"
                    >
                        <span class="flex items-center gap-2">
                            <span
                                class="size-2 rounded-full"
                                :class="{
                                    'bg-positive': row.outcome === 'success',
                                    'bg-muted-foreground':
                                        row.outcome === 'final',
                                    'bg-informative':
                                        row.outcome === 'retry' ||
                                        row.outcome === 'callback',
                                    'bg-negative': row.outcome === 'dnc',
                                }"
                            />
                            {{ row.label }}
                        </span>
                        <span class="tabular-nums">{{ row.count }}</span>
                    </div>
                </CardContent>
            </Card>

            <Card>
                <CardHeader
                    ><CardTitle>{{ t('Agents') }}</CardTitle></CardHeader
                >
                <CardContent>
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>{{ t('Agent') }}</TableHead>
                                <TableHead class="text-right">{{
                                    t('Appels')
                                }}</TableHead>
                                <TableHead class="text-right">{{
                                    t('Joints')
                                }}</TableHead>
                                <TableHead class="text-right">{{
                                    t('Succès')
                                }}</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            <TableRow v-for="agent in agents" :key="agent.id">
                                <TableCell>
                                    <StatusLight
                                        :variant="
                                            presenceVariant[agent.presence] ??
                                            'neutral'
                                        "
                                        >{{ agent.name }}</StatusLight
                                    >
                                </TableCell>
                                <TableCell class="text-right tabular-nums">{{
                                    agentStats.find((s) => s.id === agent.id)
                                        ?.calls ?? 0
                                }}</TableCell>
                                <TableCell class="text-right tabular-nums">{{
                                    agentStats.find((s) => s.id === agent.id)
                                        ?.connected ?? 0
                                }}</TableCell>
                                <TableCell class="text-right tabular-nums">{{
                                    agentStats.find((s) => s.id === agent.id)
                                        ?.successes ?? 0
                                }}</TableCell>
                            </TableRow>
                        </TableBody>
                    </Table>
                    <p
                        v-if="agents.length === 0"
                        class="text-sm text-muted-foreground"
                    >
                        {{ t('Aucun agent affecté.') }}
                    </p>
                </CardContent>
            </Card>
        </div>

        <Card>
            <CardHeader>
                <CardTitle>{{ t('Contacts') }}</CardTitle>
            </CardHeader>
            <CardContent class="space-y-4">
                <div v-if="canManage" class="grid gap-4 lg:grid-cols-2">
                    <form
                        class="space-y-2 rounded-lg border p-4"
                        @submit.prevent="importContacts"
                    >
                        <div class="font-medium">
                            {{ t('Importer un fichier CSV') }}
                        </div>
                        <p class="text-xs text-muted-foreground">
                            {{
                                t(
                                    'Colonnes reconnues : telephone, prenom, nom, entreprise, email, pays, region, cercle, commune, adresse, priorite. Les autres colonnes sont gardées pour le script. Séparateur virgule ou point-virgule.',
                                )
                            }}
                        </p>
                        <input
                            type="file"
                            accept=".csv,text/csv"
                            class="block w-full text-sm"
                            :aria-label="t('Fichier CSV')"
                            @change="onFile"
                        />
                        <InputError :message="importForm.errors.file" />
                        <Button
                            type="submit"
                            size="sm"
                            :disabled="
                                !importForm.file || importForm.processing
                            "
                            ><Upload /> {{ t('Importer') }}</Button
                        >
                    </form>
                    <form
                        class="grid gap-2 rounded-lg border p-4 sm:grid-cols-2"
                        @submit.prevent="addContact"
                    >
                        <div class="font-medium sm:col-span-2">
                            {{ t('Ajouter un contact') }}
                        </div>
                        <Input
                            v-model="contactForm.phone"
                            :placeholder="t('Téléphone *')"
                            :aria-label="t('Téléphone')"
                            required
                        />
                        <Input
                            v-model="contactForm.company"
                            placeholder="Entreprise"
                            aria-label="Entreprise"
                        />
                        <Input
                            v-model="contactForm.first_name"
                            :placeholder="t('Prénom')"
                            :aria-label="t('Prénom')"
                        />
                        <Input
                            v-model="contactForm.last_name"
                            placeholder="Nom"
                            aria-label="Nom"
                        />
                        <Input
                            v-model="contactForm.country"
                            :placeholder="t('Pays')"
                            :aria-label="t('Pays')"
                        />
                        <Input
                            v-model="contactForm.region"
                            :placeholder="t('Région')"
                            :aria-label="t('Région')"
                        />
                        <Input
                            v-model="contactForm.cercle"
                            :placeholder="t('Cercle')"
                            :aria-label="t('Cercle')"
                        />
                        <Input
                            v-model="contactForm.commune"
                            :placeholder="t('Commune')"
                            :aria-label="t('Commune')"
                        />
                        <Input
                            v-model="contactForm.address"
                            :placeholder="t('Adresse')"
                            :aria-label="t('Adresse')"
                            class="sm:col-span-2"
                        />
                        <Input
                            v-model.number="contactForm.priority"
                            type="number"
                            min="0"
                            max="100"
                            :placeholder="t('Priorité (0-100)')"
                            :aria-label="t('Priorité')"
                        />
                        <InputError
                            class="sm:col-span-2"
                            :message="contactForm.errors.phone"
                        />
                        <Button
                            type="submit"
                            size="sm"
                            variant="outline"
                            class="justify-self-start"
                            :disabled="contactForm.processing"
                            >{{ t('Ajouter') }}</Button
                        >
                    </form>
                </div>

                <form
                    v-if="canManage"
                    class="grid gap-2 rounded-lg border p-4 sm:grid-cols-5"
                    @submit.prevent="applyBulkPriority"
                >
                    <div class="font-medium sm:col-span-5">{{ t('Priorité par condition') }}</div>
                    <p class="text-xs text-muted-foreground sm:col-span-5">
                        {{ t('Applique une priorité aux contacts correspondant aux conditions (région, cercle, commune, pays).') }}
                    </p>
                    <Input v-model="priorityForm.country" :placeholder="t('Pays')" :aria-label="t('Pays')" />
                    <Input v-model="priorityForm.region" :placeholder="t('Région')" :aria-label="t('Région')" />
                    <Input v-model="priorityForm.cercle" :placeholder="t('Cercle')" :aria-label="t('Cercle')" />
                    <Input v-model="priorityForm.commune" :placeholder="t('Commune')" :aria-label="t('Commune')" />
                    <Input v-model.number="priorityForm.priority" type="number" min="0" max="100" :placeholder="t('Priorité (0-100)')" :aria-label="t('Priorité')" />
                    <InputError class="sm:col-span-5" :message="priorityForm.errors.region || priorityForm.errors.priority" />
                    <Button type="submit" size="sm" variant="outline" class="justify-self-start" :disabled="priorityForm.processing">
                        {{ t('Appliquer la priorité') }}
                    </Button>
                </form>

                <div class="flex flex-wrap items-center gap-2">
                    <Input
                        v-model="search"
                        type="search"
                        :placeholder="t('Nom, téléphone, entreprise')"
                        class="max-w-xs"
                        aria-label="Rechercher"
                        @keyup.enter="filter()"
                    />
                    <select
                        v-model="status"
                        class="h-9 rounded-md border bg-background px-3 text-sm"
                        aria-label="Statut"
                        @change="filter()"
                    >
                        <option value="">{{ t('Tous les statuts') }}</option>
                        <option
                            v-for="s in contactStatuses"
                            :key="s.value"
                            :value="s.value"
                        >
                            {{ s.label }}
                            ({{
                                stats.contacts.byStatus.find(
                                    (b) => b.status === s.value,
                                )?.count ?? 0
                            }})
                        </option>
                    </select>
                    <Button variant="outline" size="sm" @click="filter()">{{
                        t('Filtrer')
                    }}</Button>
                    <Button
                        v-if="canManage"
                        variant="ghost"
                        size="sm"
                        class="ml-auto"
                        @click="
                            router.post(
                                recycle(args).url,
                                {},
                                { preserveScroll: true },
                            )
                        "
                        ><RotateCcw />
                        {{ t('Recycler les tentatives épuisées') }}</Button
                    >
                </div>

                <div class="overflow-x-auto rounded-lg border">
                    <Table>
                        <TableHeader>
                            <TableRow>
                                <TableHead>{{ t('Contact') }}</TableHead>
                                <TableHead>{{ t('Téléphone') }}</TableHead>
                                <TableHead>{{ t('Statut') }}</TableHead>
                                <TableHead class="text-right">{{
                                    t('Tent.')
                                }}</TableHead>
                                <TableHead class="text-right">{{
                                    t('Priorité')
                                }}</TableHead>
                                <TableHead>{{
                                    t('Dernier résultat')
                                }}</TableHead>
                                <TableHead>{{ t('Qualification') }}</TableHead>
                                <TableHead>{{ t('Prochain appel') }}</TableHead>
                                <TableHead v-if="canManage" />
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            <TableRow
                                v-for="contact in contacts.data"
                                :key="contact.id"
                            >
                                <TableCell>
                                    <div class="font-medium">
                                        {{ contact.name }}
                                    </div>
                                    <div
                                        v-if="contact.company"
                                        class="text-xs text-muted-foreground"
                                    >
                                        {{ contact.company }}
                                    </div>
                                </TableCell>
                                <TableCell class="font-mono text-xs">{{
                                    contact.phone
                                }}</TableCell>
                                <TableCell>
                                    <Badge variant="outline">{{
                                        contact.statusLabel
                                    }}</Badge>
                                </TableCell>
                                <TableCell class="text-right tabular-nums">{{
                                    contact.attempts
                                }}</TableCell>
                                <TableCell class="text-right tabular-nums">{{
                                    contact.priority
                                }}</TableCell>
                                <TableCell class="text-sm">{{
                                    contact.lastResultLabel ?? '—'
                                }}</TableCell>
                                <TableCell class="text-sm">{{
                                    contact.disposition ?? '—'
                                }}</TableCell>
                                <TableCell class="text-sm">{{
                                    formatDateTime(contact.nextAttemptAt)
                                }}</TableCell>
                                <TableCell v-if="canManage" class="text-right">
                                    <div class="flex justify-end gap-1">
                                        <Button
                                            variant="ghost"
                                            size="icon"
                                            :aria-label="t('Modifier :name', { name: contact.name })"
                                            @click="openEditContact(contact)"
                                            ><Pencil
                                        /></Button>
                                        <Button
                                            variant="ghost"
                                            size="icon"
                                            :aria-label="t('Supprimer :name', { name: contact.name })"
                                            @click="confirmRemoveContact(contact)"
                                            ><Trash2
                                        /></Button>
                                    </div>
                                </TableCell>
                            </TableRow>
                        </TableBody>
                    </Table>
                </div>
                <PaginationBar
                    :pagination="contacts"
                    :item-label="t('contacts')"
                    @update:page="filter"
                    @update:per-page="setContactsPerPage"
                />
            </CardContent>
        </Card>

        <div v-if="canManage && campaign.status !== 'running'">
            <Button
                variant="ghost"
                class="text-negative-strong"
                @click="removeCampaign"
                ><Trash2 /> {{ t('Supprimer la campagne') }}</Button
            >
        </div>

        <Dialog :open="!!contactToDelete" @update:open="(v: boolean) => { if (!v) contactToDelete = null; }">
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>{{ t('Supprimer le contact') }}</DialogTitle>
                    <DialogDescription>
                        {{ t('Supprimer le contact :name ? Cette action est irréversible.', { name: contactToDelete?.name ?? '' }) }}
                    </DialogDescription>
                </DialogHeader>
                <DialogFooter>
                    <Button variant="outline" @click="contactToDelete = null">{{ t('Annuler') }}</Button>
                    <Button variant="destructive" @click="removeContact">{{ t('Supprimer') }}</Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <Dialog :open="!!editingContact" @update:open="(v: boolean) => { if (!v) editingContact = null; }">
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>{{ t('Modifier le contact') }}</DialogTitle>
                    <DialogDescription>{{ t('Mettez à jour les informations du contact.') }}</DialogDescription>
                </DialogHeader>
                <form class="space-y-4" @submit.prevent="saveContact">
                    <div class="space-y-2">
                        <Label for="edit-contact-phone">{{ t('Téléphone') }}</Label>
                        <Input id="edit-contact-phone" v-model="editContactForm.phone" type="tel" />
                        <InputError :message="editContactForm.errors.phone" />
                    </div>
                    <div class="space-y-2">
                        <Label for="edit-contact-company">{{ t('Entreprise') }}</Label>
                        <Input id="edit-contact-company" v-model="editContactForm.company" />
                        <InputError :message="editContactForm.errors.company" />
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div class="space-y-2">
                            <Label for="edit-contact-first-name">{{ t('Prénom') }}</Label>
                            <Input id="edit-contact-first-name" v-model="editContactForm.first_name" />
                            <InputError :message="editContactForm.errors.first_name" />
                        </div>
                        <div class="space-y-2">
                            <Label for="edit-contact-last-name">{{ t('Nom') }}</Label>
                            <Input id="edit-contact-last-name" v-model="editContactForm.last_name" />
                            <InputError :message="editContactForm.errors.last_name" />
                        </div>
                    </div>
                    <div class="space-y-2">
                        <Label for="edit-contact-email">{{ t('E-mail') }}</Label>
                        <Input id="edit-contact-email" v-model="editContactForm.email" type="email" />
                        <InputError :message="editContactForm.errors.email" />
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div class="space-y-2">
                            <Label for="edit-contact-country">{{ t('Pays') }}</Label>
                            <Input id="edit-contact-country" v-model="editContactForm.country" />
                            <InputError :message="editContactForm.errors.country" />
                        </div>
                        <div class="space-y-2">
                            <Label for="edit-contact-region">{{ t('Région') }}</Label>
                            <Input id="edit-contact-region" v-model="editContactForm.region" />
                            <InputError :message="editContactForm.errors.region" />
                        </div>
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div class="space-y-2">
                            <Label for="edit-contact-cercle">{{ t('Cercle') }}</Label>
                            <Input id="edit-contact-cercle" v-model="editContactForm.cercle" />
                            <InputError :message="editContactForm.errors.cercle" />
                        </div>
                        <div class="space-y-2">
                            <Label for="edit-contact-commune">{{ t('Commune') }}</Label>
                            <Input id="edit-contact-commune" v-model="editContactForm.commune" />
                            <InputError :message="editContactForm.errors.commune" />
                        </div>
                    </div>
                    <div class="space-y-2">
                        <Label for="edit-contact-address">{{ t('Adresse') }}</Label>
                        <Input id="edit-contact-address" v-model="editContactForm.address" />
                        <InputError :message="editContactForm.errors.address" />
                    </div>
                    <div class="space-y-2">
                        <Label for="edit-contact-priority">{{ t('Priorité (0-100)') }}</Label>
                        <Input id="edit-contact-priority" v-model.number="editContactForm.priority" type="number" min="0" max="100" />
                        <InputError :message="editContactForm.errors.priority" />
                    </div>
                    <DialogFooter>
                        <Button type="button" variant="outline" @click="editingContact = null">{{ t('Annuler') }}</Button>
                        <Button type="submit" :disabled="editContactForm.processing">{{ t('Enregistrer') }}</Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    </div>
</template>
