<script setup lang="ts">
import { Head, router, usePage } from '@inertiajs/vue3';
import { Info, Plus } from '@lucide/vue';
import { computed, ref } from 'vue';
import { toast } from 'vue-sonner';
import SelectField from '@/components/SelectField.vue';
import TimePicker from '@/components/TimePicker.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    NumberField,
    NumberFieldContent,
    NumberFieldDecrement,
    NumberFieldIncrement,
    NumberFieldInput,
} from '@/components/ui/number-field';
import { Tooltip, TooltipContent, TooltipProvider, TooltipTrigger } from '@/components/ui/tooltip';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import WorkforceNav from '@/components/workforce/WorkforceNav.vue';
import { t } from '@/lib/i18n';
import { planningUrl, shiftColor } from '@/lib/workforce';
import type {
    LeaveTypeCard,
    ShiftTemplateCard,
    Team,
    WorkforceShell,
} from '@/types';

type Rules = {
    max_consecutive_hours: number;
    min_rest_hours: number;
    min_rest_after_long_hours: number;
    max_weekly_hours: number;
    enforcement: 'block' | 'warn';
    late_tolerance_minutes: number;
    auto_approve_swaps: boolean;
};

const props = defineProps<{
    workforce: WorkforceShell;
    templates: ShiftTemplateCard[];
    colors: string[];
    rules: Rules;
    leaveTypes: LeaveTypeCard[];
}>();

defineOptions({
    layout: (props: { currentTeam?: Team | null }) => ({
        breadcrumbs: [
            {
                title: 'Planning',
                href: props.currentTeam
                    ? `/${props.currentTeam.slug}/planning`
                    : '/',
            },
            {
                title: 'Réglages',
                href: props.currentTeam
                    ? `/${props.currentTeam.slug}/planning/settings`
                    : '/',
            },
        ],
    }),
});

const page = usePage();
const slug = computed(() => page.props.currentTeam?.slug ?? '');
const canAdmin = computed(() => props.workforce.isAdmin);

function onError(errors: Record<string, string>) {
    toast.error(Object.values(errors)[0] ?? t('Enregistrement impossible.'));
}

// Shift blocks.
const shifts = ref(
    props.templates.map((tpl) => ({
        id: tpl.id as number | null,
        code: tpl.code,
        name: tpl.name,
        start_time: tpl.startTime,
        end_time: tpl.endTime,
        break_minutes: tpl.breakMinutes,
        min_agents: tpl.minAgents,
        color: tpl.color,
        active: tpl.active,
    })),
);

function addShift() {
    shifts.value.push({
        id: null,
        code: String.fromCharCode(65 + shifts.value.length),
        name: '',
        start_time: '00:00',
        end_time: '08:00',
        break_minutes: 60,
        min_agents: 0,
        color:
            props.colors[shifts.value.length % props.colors.length] ?? 'gray',
        active: true,
    });
}

const savingShifts = ref(false);

function saveShifts() {
    savingShifts.value = true;
    router.put(
        planningUrl(slug.value, 'settings/shifts'),
        { templates: shifts.value },
        {
            preserveScroll: true,
            onError,
            onFinish: () => (savingShifts.value = false),
        },
    );
}

function duration(start: string, end: string) {
    const [sh, sm] = start.split(':').map(Number);
    const [eh, em] = end.split(':').map(Number);
    let minutes = eh * 60 + em - (sh * 60 + sm);

    if (minutes <= 0) {
        minutes += 24 * 60;
    }

    return Math.round((minutes / 60) * 10) / 10;
}

// Rules.
const rules = ref<Rules>({ ...props.rules });
const savingRules = ref(false);

function saveRules() {
    savingRules.value = true;
    router.put(
        planningUrl(slug.value, 'settings/rules'),
        { ...rules.value },
        {
            preserveScroll: true,
            onError,
            onFinish: () => (savingRules.value = false),
        },
    );
}

// Leave types.
const types = ref(
    props.leaveTypes.map((type) => ({
        id: type.id as number | null,
        code: type.code,
        name: type.name,
        paid: type.paid,
        annual_days: type.annualDays as number | null,
        active: type.active,
    })),
);

function addType() {
    types.value.push({
        id: null,
        code: '',
        name: '',
        paid: true,
        annual_days: null,
        active: true,
    });
}

const savingTypes = ref(false);

function saveTypes() {
    savingTypes.value = true;
    router.put(
        planningUrl(slug.value, 'settings/leave-types'),
        {
            types: types.value.map((type) => ({
                ...type,
                annual_days:
                    type.annual_days === null || type.annual_days === undefined || (type.annual_days as unknown) === ''
                        ? null
                        : Number(type.annual_days),
            })),
        },
        {
            preserveScroll: true,
            onError,
            onFinish: () => (savingTypes.value = false),
        },
    );
}
</script>

<template>
    <Head :title="t('Réglages du planning')" />

    <div class="flex flex-col gap-8 p-4 md:p-6">
        <WorkforceNav :workforce="workforce" current="settings" />

        <!-- Shifts -->
        <section class="grid gap-4">
            <header>
                <h2 class="text-base font-semibold">{{ t('Postes') }}</h2>
                <p class="text-sm text-muted-foreground">
                    {{
                        t(
                            'Un poste dont la fin précède le début se termine le lendemain. Définissez aussi le nombre minimum d’agents par poste pour suivre la couverture. Les changements ne touchent que les nouvelles affectations.',
                        )
                    }}
                </p>
            </header>
            <div class="rounded-lg border">
                <Table class="min-w-[860px]">
                    <TableHeader class="bg-muted/50">
                        <TableRow>
                            <TableHead>
                                {{ t('Code') }}
                            </TableHead>
                            <TableHead>
                                {{ t('Nom') }}
                            </TableHead>
                            <TableHead>
                                {{ t('Début') }}
                            </TableHead>
                            <TableHead>
                                {{ t('Fin') }}
                            </TableHead>
                            <TableHead>
                                {{ t('Pause (min)') }}
                            </TableHead>
                            <TableHead>
                                {{ t('Agents min. / poste') }}
                            </TableHead>
                            <TableHead>
                                {{ t('Couleur') }}
                            </TableHead>
                            <TableHead>
                                {{ t('Actif') }}
                            </TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableRow
                            v-for="(shift, index) in shifts"
                            :key="shift.id ?? `new-${index}`"
                        >
                            <TableCell>
                                <Input
                                    v-model="shift.code"
                                    class="w-16"
                                    maxlength="10"
                                    :aria-label="t('Code')"
                                />
                            </TableCell>
                            <TableCell>
                                <Input
                                    v-model="shift.name"
                                    maxlength="60"
                                    :aria-label="t('Nom')"
                                />
                            </TableCell>
                            <TableCell>
                                <TimePicker
                                    v-model="shift.start_time"
                                    :aria-label="t('Début')"
                                />
                            </TableCell>
                            <TableCell>
                                <div class="flex items-center gap-2">
                                    <TimePicker
                                        v-model="shift.end_time"
                                        :aria-label="t('Fin')"
                                    />
                                    <span
                                        class="text-xs whitespace-nowrap text-muted-foreground"
                                        >{{
                                            duration(
                                                shift.start_time,
                                                shift.end_time,
                                            )
                                        }}
                                        h</span
                                    >
                                </div>
                            </TableCell>
                            <TableCell>
                                <NumberField v-model="shift.break_minutes" :min="0" :max="240" class="w-28">
                                    <NumberFieldContent>
                                        <NumberFieldDecrement />
                                        <NumberFieldInput :aria-label="t('Pause (min)')" />
                                        <NumberFieldIncrement />
                                    </NumberFieldContent>
                                </NumberField>
                            </TableCell>
                            <TableCell>
                                <NumberField v-model="shift.min_agents" :min="0" :max="500" class="w-28">
                                    <NumberFieldContent>
                                        <NumberFieldDecrement />
                                        <NumberFieldInput :aria-label="t('Agents min. / poste')" :title="t('Nombre minimum d’agents requis pour ce poste')" />
                                        <NumberFieldIncrement />
                                    </NumberFieldContent>
                                </NumberField>
                            </TableCell>
                            <TableCell>
                                <div
                                    class="flex gap-1"
                                    role="radiogroup"
                                    :aria-label="t('Couleur')"
                                >
                                    <button
                                        v-for="color in colors"
                                        :key="color"
                                        type="button"
                                        role="radio"
                                        :aria-checked="shift.color === color"
                                        :aria-label="color"
                                        class="size-5 rounded-full ring-offset-2 ring-offset-background"
                                        :class="[
                                            shiftColor(color).dot,
                                            shift.color === color
                                                ? 'ring-2 ring-foreground'
                                                : '',
                                        ]"
                                        @click="shift.color = color"
                                    />
                                </div>
                            </TableCell>
                            <TableCell>
                                <Checkbox
                                    v-model="shift.active"
                                    :aria-label="t('Actif')"
                                />
                            </TableCell>
                        </TableRow>
                    </TableBody>
                </Table>
            </div>
            <div class="flex gap-2">
                <Button
                    variant="outline"
                    :disabled="shifts.length >= 12"
                    @click="addShift"
                >
                    <Plus class="size-4" />
                    {{ t('Ajouter un poste') }}
                </Button>
                <Button
                    class="ml-auto"
                    :disabled="savingShifts"
                    @click="saveShifts"
                    >{{ t('Enregistrer les postes') }}</Button
                >
            </div>
        </section>

        <!-- Rules -->
        <section class="grid gap-4">
            <header>
                <h2 class="text-base font-semibold">
                    {{ t('Règles de travail') }}
                </h2>
                <p class="text-sm text-muted-foreground">
                    <template v-if="canAdmin">{{
                        t(
                            'Vérifiées à chaque affectation, échange et copie de semaine.',
                        )
                    }}</template>
                    <template v-else>{{
                        t(
                            "Seuls un planificateur ou un administrateur de l'équipe peuvent modifier ces règles.",
                        )
                    }}</template>
                </p>
            </header>
            <fieldset
                :disabled="!canAdmin"
                class="grid gap-4 rounded-lg border p-4 sm:grid-cols-2 lg:grid-cols-3"
            >
                <div class="grid gap-2">
                    <div class="flex items-center gap-1.5">
                        <Label for="r-max">{{ t('Heures d’affilée max.') }}</Label>
                        <TooltipProvider>
                            <Tooltip>
                                <TooltipTrigger as-child>
                                    <button type="button" class="inline-flex text-muted-foreground hover:text-foreground">
                                        <Info class="size-4" />
                                        <span class="sr-only">{{ t('Aide') }}</span>
                                    </button>
                                </TooltipTrigger>
                                <TooltipContent>
                                    <p class="max-w-xs">{{ t('Deux postes enchaînés (A puis B) comptent comme un seul bloc.') }}</p>
                                </TooltipContent>
                            </Tooltip>
                        </TooltipProvider>
                    </div>
                    <NumberField id="r-max" v-model="rules.max_consecutive_hours" :min="1" :max="24" :disabled="!canAdmin">
                        <NumberFieldContent>
                            <NumberFieldDecrement />
                            <NumberFieldInput />
                            <NumberFieldIncrement />
                        </NumberFieldContent>
                    </NumberField>
                </div>
                <div class="grid gap-2">
                    <Label for="r-rest">{{ t('Repos minimum (h)') }}</Label>
                    <NumberField id="r-rest" v-model="rules.min_rest_hours" :min="0" :max="48" :disabled="!canAdmin">
                        <NumberFieldContent>
                            <NumberFieldDecrement />
                            <NumberFieldInput />
                            <NumberFieldIncrement />
                        </NumberFieldContent>
                    </NumberField>
                </div>
                <div class="grid gap-2">
                    <div class="flex items-center gap-1.5">
                        <Label for="r-rest-long">{{ t('Repos après un bloc de plus de 8 h') }}</Label>
                        <TooltipProvider>
                            <Tooltip>
                                <TooltipTrigger as-child>
                                    <button type="button" class="inline-flex text-muted-foreground hover:text-foreground">
                                        <Info class="size-4" />
                                        <span class="sr-only">{{ t('Aide') }}</span>
                                    </button>
                                </TooltipTrigger>
                                <TooltipContent>
                                    <p class="max-w-xs">{{ t('Empêche deux journées de 16 h à la suite.') }}</p>
                                </TooltipContent>
                            </Tooltip>
                        </TooltipProvider>
                    </div>
                    <NumberField id="r-rest-long" v-model="rules.min_rest_after_long_hours" :min="0" :max="72" :disabled="!canAdmin">
                        <NumberFieldContent>
                            <NumberFieldDecrement />
                            <NumberFieldInput />
                            <NumberFieldIncrement />
                        </NumberFieldContent>
                    </NumberField>
                </div>
                <div class="grid gap-2">
                    <Label for="r-week">{{
                        t('Heures max. par semaine')
                    }}</Label>
                    <NumberField id="r-week" v-model="rules.max_weekly_hours" :min="0" :max="100" :disabled="!canAdmin">
                        <NumberFieldContent>
                            <NumberFieldDecrement />
                            <NumberFieldInput />
                            <NumberFieldIncrement />
                        </NumberFieldContent>
                    </NumberField>
                </div>
                <div class="grid gap-2">
                    <Label for="r-late">{{
                        t('Tolérance de retard (min)')
                    }}</Label>
                    <NumberField id="r-late" v-model="rules.late_tolerance_minutes" :min="0" :max="120" :disabled="!canAdmin">
                        <NumberFieldContent>
                            <NumberFieldDecrement />
                            <NumberFieldInput />
                            <NumberFieldIncrement />
                        </NumberFieldContent>
                    </NumberField>
                </div>
                <div class="grid gap-2">
                    <div class="flex items-center gap-1.5">
                        <Label for="r-mode">{{ t('Si une règle est dépassée') }}</Label>
                        <TooltipProvider>
                            <Tooltip>
                                <TooltipTrigger as-child>
                                    <button type="button" class="inline-flex text-muted-foreground hover:text-foreground">
                                        <Info class="size-4" />
                                        <span class="sr-only">{{ t('Aide') }}</span>
                                    </button>
                                </TooltipTrigger>
                                <TooltipContent>
                                    <p class="max-w-xs">{{ t('Les chevauchements et les congés approuvés bloquent toujours.') }}</p>
                                </TooltipContent>
                            </Tooltip>
                        </TooltipProvider>
                    </div>
                    <SelectField
                        id="r-mode"
                        v-model="rules.enforcement"
                        :disabled="!canAdmin"
                        :options="[
                            {
                                value: 'block',
                                label: t('Refuser l’affectation'),
                            },
                            {
                                value: 'warn',
                                label: t('Autoriser avec un avertissement'),
                            },
                        ]"
                    />
                </div>
                <label
                    class="flex items-start gap-2 text-sm sm:col-span-2 lg:col-span-3"
                >
                    <Checkbox
                        v-model="rules.auto_approve_swaps"
                        class="mt-0.5"
                    />
                    <span>
                        <span class="font-medium">{{
                            t('Approuver automatiquement les échanges')
                        }}</span>
                        <span class="block text-muted-foreground">
                            {{
                                t(
                                    'Quand les deux agents sont d’accord, partagent une file et qu’aucune règle n’est dépassée (pas d’heures sup.).',
                                )
                            }}
                        </span>
                    </span>
                </label>
            </fieldset>
            <div v-if="canAdmin" class="flex justify-end">
                <Button :disabled="savingRules" @click="saveRules">{{
                    t('Enregistrer les règles')
                }}</Button>
            </div>
        </section>

        <!-- Leave types -->
        <section class="grid gap-4">
            <header>
                <h2 class="text-base font-semibold">
                    {{ t('Types de congé') }}
                </h2>
                <p class="text-sm text-muted-foreground">
                    {{
                        t(
                            'Laissez le quota vide pour un type sans solde limité (maladie, sans solde…).',
                        )
                    }}
                </p>
            </header>
            <div class="rounded-lg border">
                <Table class="min-w-[640px]">
                    <TableHeader class="bg-muted/50">
                        <TableRow>
                            <TableHead>
                                {{ t('Code') }}
                            </TableHead>
                            <TableHead>
                                {{ t('Nom') }}
                            </TableHead>
                            <TableHead>
                                {{ t('Jours par an') }}
                            </TableHead>
                            <TableHead>
                                {{ t('Payé') }}
                            </TableHead>
                            <TableHead>
                                {{ t('Actif') }}
                            </TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableRow
                            v-for="(type, index) in types"
                            :key="type.id ?? `new-${index}`"
                        >
                            <TableCell>
                                <Input
                                    v-model="type.code"
                                    class="w-28"
                                    maxlength="20"
                                    :disabled="!canAdmin"
                                    :aria-label="t('Code')"
                                />
                            </TableCell>
                            <TableCell>
                                <Input
                                    v-model="type.name"
                                    maxlength="60"
                                    :disabled="!canAdmin"
                                    :aria-label="t('Nom')"
                                />
                            </TableCell>
                            <TableCell>
                                <NumberField
                                    :model-value="type.annual_days ?? undefined"
                                    @update:model-value="(value) => (type.annual_days = value === undefined || value === null || Number.isNaN(Number(value)) ? null : Number(value))"
                                    :min="0"
                                    :max="366"
                                    :step="0.5"
                                    :disabled="!canAdmin"
                                    class="w-36"
                                >
                                    <NumberFieldContent>
                                        <NumberFieldDecrement />
                                        <NumberFieldInput :aria-label="t('Jours par an')" :placeholder="t('illimité')" />
                                        <NumberFieldIncrement />
                                    </NumberFieldContent>
                                </NumberField>
                            </TableCell>
                            <TableCell>
                                <Checkbox
                                    v-model="type.paid"
                                    :disabled="!canAdmin"
                                    :aria-label="t('Payé')"
                                />
                            </TableCell>
                            <TableCell>
                                <Checkbox
                                    v-model="type.active"
                                    :disabled="!canAdmin"
                                    :aria-label="t('Actif')"
                                />
                            </TableCell>
                        </TableRow>
                    </TableBody>
                </Table>
            </div>
            <div v-if="canAdmin" class="flex gap-2">
                <Button
                    variant="outline"
                    :disabled="types.length >= 20"
                    @click="addType"
                >
                    <Plus class="size-4" />
                    {{ t('Ajouter un type') }}
                </Button>
                <Button
                    class="ml-auto"
                    :disabled="savingTypes"
                    @click="saveTypes"
                    >{{ t('Enregistrer les types') }}</Button
                >
            </div>
        </section>
    </div>
</template>
