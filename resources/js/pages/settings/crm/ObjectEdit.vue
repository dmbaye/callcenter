<script setup lang="ts">
import { t } from '@/lib/i18n';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { ArrowLeft, Check, ChevronDown, ChevronUp, Copy, Eye, GripVertical, Pencil, Plus, Trash2 } from '@lucide/vue';
import * as lucideIcons from '@lucide/vue';
import { computed, reactive, ref } from 'vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/components/ui/sheet';

type FieldType = 'text' | 'textarea' | 'number' | 'decimal' | 'boolean' | 'date' | 'datetime' | 'email' | 'phone' | 'url' | 'select' | 'multiselect' | 'currency' | 'image';

type DraftField = {
  id: string;
  dbId?: number | null;
  label: string;
  name: string;
  nameTouched: boolean;
  type: FieldType;
  description: string;
  placeholder: string;
  is_required: boolean;
  is_unique: boolean;
  default_value: string;
  options: string[];
  currency: string;
};

const props = defineProps<{
  object: { id: number; name: string; singular_name?: string | null; plural_name?: string | null; icon?: string | null; description?: string | null; slug: string };
  fields: Array<{ id: number; label: string; name: string; type: FieldType; description?: string | null; placeholder?: string | null; is_required: boolean; is_unique: boolean; default_value?: string | null; options?: string[]; config?: Record<string, any> }>;
  relations?: Array<{ id: number; name: string; to_object_id: number; direction?: string }>;
  fieldTypes: string[];
  iconOptions: string[];
  objects?: { id: number; name: string; slug: string }[];
}>();

defineOptions({});

const page = usePage();
const slug = computed(() => (page.props.currentTeam as any)?.slug ?? '');
const step = ref<'edit' | 'review'>('edit');
const selectedFieldId = ref<string | null>(null);
const submitting = ref(false);
const errors = ref<Record<string, string>>({});

const objectDraft = reactive({
  name: props.object.name || '',
  icon: props.object.icon || 'Database',
  description: props.object.description || '',
});

function uid() {
  return `f_${Math.random().toString(36).slice(2, 10)}`;
}

function slugify(value: string) {
  return value
    .normalize('NFD').replace(/[\u0300-\u036f]/g, '')
    .toLowerCase()
    .replace(/[^a-z0-9]+/g, '_')
    .replace(/^_+|_+$/g, '')
    .slice(0, 60);
}

function makeField(partial: Partial<DraftField> = {}): DraftField {
  return {
    id: uid(),
    label: '',
    name: '',
    nameTouched: false,
    type: 'text',
    description: '',
    placeholder: '',
    is_required: false,
    is_unique: false,
    default_value: '',
    options: ['Option 1'],
    currency: 'XOF',
    ...partial,
  };
}

const fields = ref<DraftField[]>(props.fields.length ? props.fields.map((f) => makeField({
  dbId: f.id,
  label: f.label,
  name: f.name,
  nameTouched: true,
  type: f.type,
  description: f.description || '',
  placeholder: f.placeholder || '',
  is_required: !!f.is_required,
  is_unique: !!f.is_unique,
  default_value: f.default_value ?? '',
  options: f.options?.length ? [...f.options] : ['Option 1'],
  currency: (f.config?.currency as string) || 'XOF',
})) : [makeField({ label: t('Nom'), name: 'nom', type: 'text', is_required: true })]);
selectedFieldId.value = fields.value[0]?.id ?? null;

const relations = ref<Array<{ id: string; dbId?: number | null; name: string; to_object_id: string }>>((props.relations || []).map((r) => ({
  id: uid(),
  dbId: r.id,
  name: r.name,
  to_object_id: String(r.to_object_id),
})));
function addRelation() { relations.value.push({ id: uid(), dbId: null, name: '', to_object_id: '' }); }
function removeRelation(id: string) { relations.value = relations.value.filter((r) => r.id !== id); }

const selectedField = computed(() => fields.value.find((f) => f.id === selectedFieldId.value) ?? null);
const selectedIcon = computed(() => (lucideIcons as any)[objectDraft.icon] || (lucideIcons as any).Database);

const typeLabels: Record<string, string> = {
  text: t('Texte court'),
  textarea: t('Texte long'),
  number: t('Nombre entier'),
  decimal: t('Décimal'),
  boolean: t('Booléen'),
  date: t('Date'),
  datetime: t('Date et heure'),
  email: t('Email'),
  phone: t('Téléphone'),
  url: t('URL'),
  select: t('Liste déroulante'),
  multiselect: t('Sélection multiple'),
  currency: t('Devise'),
  image: t('Image'),
};

const availableTypes = computed(() => (props.fieldTypes?.length ? props.fieldTypes : Object.keys(typeLabels)) as FieldType[]);

function addField() {
  const field = makeField({ label: t('Nouveau champ') });
  fields.value.push(field);
  selectedFieldId.value = field.id;
}

function selectField(id: string) { selectedFieldId.value = id; }

function duplicateField(id: string) {
  const idx = fields.value.findIndex((f) => f.id === id);
  if (idx === -1) return;
  const copy = JSON.parse(JSON.stringify(fields.value[idx])) as DraftField;
  copy.id = uid();
  copy.label = `${copy.label} (${t('copie')})`;
  copy.name = slugify(copy.name || copy.label);
  copy.nameTouched = true;
  fields.value.splice(idx + 1, 0, copy);
  selectedFieldId.value = copy.id;
}

function removeField(id: string) {
  const idx = fields.value.findIndex((f) => f.id === id);
  if (idx === -1) return;
  fields.value.splice(idx, 1);
  if (selectedFieldId.value === id) selectedFieldId.value = fields.value[0]?.id ?? null;

const relations = ref<Array<{ id: string; dbId?: number | null; name: string; to_object_id: string }>>((props.relations || []).map((r) => ({
  id: uid(),
  dbId: r.id,
  name: r.name,
  to_object_id: String(r.to_object_id),
})));
function addRelation() { relations.value.push({ id: uid(), dbId: null, name: '', to_object_id: '' }); }
function removeRelation(id: string) { relations.value = relations.value.filter((r) => r.id !== id); }
}

function moveField(id: string, dir: -1 | 1) {
  const idx = fields.value.findIndex((f) => f.id === id);
  const next = idx + dir;
  if (idx === -1 || next < 0 || next >= fields.value.length) return;
  const [item] = fields.value.splice(idx, 1);
  fields.value.splice(next, 0, item);
}

function onLabelInput(field: DraftField) {
  if (!field.nameTouched) field.name = slugify(field.label);
}
function onNameInput(field: DraftField) {
  field.nameTouched = true;
  field.name = slugify(field.name);
}

function addOption(field: DraftField) { field.options.push(''); }
function removeOption(field: DraftField, index: number) { field.options.splice(index, 1); if (!field.options.length) field.options.push(''); }
function moveOption(field: DraftField, index: number, dir: -1 | 1) {
  const next = index + dir;
  if (next < 0 || next >= field.options.length) return;
  const [item] = field.options.splice(index, 1);
  field.options.splice(next, 0, item);
}

function validateDraft(): boolean {
  const next: Record<string, string> = {};
  if (!objectDraft.name.trim()) next.name = t('Le nom de l’objet est requis.');
  if (fields.value.length === 0) next.fields = t('Ajoutez au moins un champ.');
  const seen = new Set<string>();
  fields.value.forEach((field, index) => {
    if (!field.label.trim()) next[`fields.${index}.label`] = t('Le libellé est requis.');
    const name = field.name.trim() || slugify(field.label);
    if (!name) next[`fields.${index}.name`] = t('Le nom interne est requis.');
    if (seen.has(name)) next[`fields.${index}.name`] = t('Le nom interne doit être unique.');
    seen.add(name);
    if ((field.type === 'select' || field.type === 'multiselect') && field.options.map((o) => o.trim()).filter(Boolean).length === 0) {
      next[`fields.${index}.options`] = t('Ajoutez au moins une option.');
    }
  });
  errors.value = next;
  return Object.keys(next).length === 0;
}

function goToReview() {
  if (!validateDraft()) return;
  step.value = 'review';
}

function backToEdit() { step.value = 'edit'; }

function saveObject() {
  if (!validateDraft()) { step.value = 'edit'; return; }
  submitting.value = true;
  errors.value = {};
  router.put(`/${slug.value}/crm/objects/${props.object.id}/full`, {
    name: objectDraft.name,
    icon: objectDraft.icon,
    description: objectDraft.description || null,
    fields: fields.value.map((f) => ({
      id: f.dbId ?? null,
      label: f.label,
      name: f.name || slugify(f.label),
      type: f.type,
      description: f.description || null,
      placeholder: f.placeholder || null,
      is_required: f.is_required,
      is_unique: f.is_unique,
      default_value: f.default_value || null,
      options: (f.type === 'select' || f.type === 'multiselect') ? f.options.map((o) => o.trim()).filter(Boolean) : [],
      config: f.type === 'currency' ? { currency: f.currency || 'XOF' } : {},
    })),
    relations: relations.value.filter((r) => r.name.trim() && r.to_object_id).map((r) => ({ id: r.dbId ?? null, name: r.name.trim(), to_object_id: Number(r.to_object_id) })),
  }, {
    preserveScroll: true,
    onError: (e) => { errors.value = e as Record<string, string>; step.value = 'edit'; },
    onFinish: () => { submitting.value = false; },
  });
}

function closeSheet() {
  router.visit(`/${slug.value}/settings/crm`);
}

function previewInputType(type: FieldType) {
  if (type === 'number' || type === 'decimal' || type === 'currency') return 'number';
  if (type === 'date') return 'date';
  if (type === 'datetime') return 'datetime-local';
  if (type === 'email') return 'email';
  if (type === 'phone') return 'tel';
  if (type === 'url' || type === 'image') return 'url';
  return 'text';
}
</script>

<template>
  <Head :title="t('Modifier l’objet CRM')" />

  <Sheet :open="true" @update:open="(v) => { if (!v) closeSheet(); }">
    <SheetContent side="right" class="w-full overflow-y-auto p-6 sm:max-w-5xl">
      <div class="flex flex-1 flex-col gap-5">
    <div class="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
      <div class="flex items-start gap-3">
        <div class="flex size-11 shrink-0 items-center justify-center rounded-xl border bg-muted/30">
          <component :is="selectedIcon" class="size-5" />
        </div>
        <div>
          <Heading :title="t('Modifier l’objet CRM')" :description="t('Modifiez la structure de l’objet et ses champs.')" />
          <div class="mt-2 flex flex-wrap items-center gap-2">
            <Badge variant="secondary" class="rounded-full">{{ fields.length }} {{ t('champ(s)') }}</Badge>
            <Badge variant="outline" class="rounded-full">{{ step === 'review' ? t('Révision') : t('Brouillon') }}</Badge>
          </div>
        </div>
      </div>
      <div class="flex flex-wrap gap-2">
        <Button variant="outline" as-child><Link :href="'/settings/crm'">{{ t('Annuler') }}</Link></Button>
        <Button v-if="step === 'edit'" @click="goToReview"><Eye class="mr-2 size-4" />{{ t('Réviser l’objet') }}</Button>
        <Button v-else variant="outline" @click="backToEdit"><Pencil class="mr-2 size-4" />{{ t('Retour à l’édition') }}</Button>
      </div>
    </div>

    <InputError :message="errors.fields" />

    <template v-if="step === 'edit'">
      <Card>
        <CardHeader>
          <CardTitle>{{ t('Informations de l’objet') }}</CardTitle>
          <CardDescription>{{ t('Définissez les informations de base de votre objet CRM.') }}</CardDescription>
        </CardHeader>
        <CardContent class="grid gap-4 md:grid-cols-2">
          <div class="grid gap-2">
            <Label for="obj_name">{{ t('Nom de l’objet') }} *</Label>
            <Input id="obj_name" v-model="objectDraft.name" :placeholder="t('Ex: Contrats')" />
            <InputError :message="errors.name" />
          </div>
          <div class="grid gap-2">
            <Label for="obj_icon">{{ t('Icône') }}</Label>
            <div class="flex gap-2">
              <select id="obj_icon" v-model="objectDraft.icon" class="border-input bg-background h-9 w-full rounded-full border px-3 text-sm">
                <option v-for="icon in iconOptions" :key="icon" :value="icon">{{ icon }}</option>
              </select>
              <div class="flex size-9 shrink-0 items-center justify-center rounded-md border bg-muted/30">
                <component :is="selectedIcon" class="size-4" />
              </div>
            </div>
          </div>
          <div class="grid gap-2 md:col-span-2">
            <Label for="obj_desc">{{ t('Description') }}</Label>
            <Textarea id="obj_desc" v-model="objectDraft.description" :placeholder="t('Décrivez l’usage de cet objet...')" />
          </div>
        </CardContent>
      </Card>

      <div class="grid gap-4 xl:grid-cols-[360px_minmax(0,1fr)]">
        <Card class="overflow-hidden">
          <CardHeader class="border-b bg-muted/20">
            <div class="flex items-center justify-between gap-3">
              <div>
                <CardTitle>{{ t('Champs') }}</CardTitle>
                <CardDescription>{{ t('Ajoutez et organisez les champs.') }}</CardDescription>
              </div>
              <Button size="sm" @click="addField"><Plus class="mr-2 size-4" />{{ t('Ajouter') }}</Button>
            </div>
          </CardHeader>
          <CardContent class="p-0">
            <div v-if="fields.length === 0" class="p-8 text-center">
              <div class="mx-auto mb-3 flex size-12 items-center justify-center rounded-full bg-muted"><Plus class="size-5 text-muted-foreground" /></div>
              <p class="font-medium">{{ t('Aucun champ') }}</p>
              <p class="mt-1 text-sm text-muted-foreground">{{ t('Ajoutez votre premier champ pour commencer.') }}</p>
              <Button class="mt-4" size="sm" @click="addField">{{ t('Ajouter votre premier champ') }}</Button>
            </div>
            <div v-else class="divide-y">
              <button
                v-for="(field, index) in fields"
                :key="field.id"
                type="button"
                class="flex w-full items-start gap-3 px-4 py-3 text-left hover:bg-muted/30"
                :class="selectedFieldId === field.id ? 'bg-muted/40' : ''"
                @click="selectField(field.id)"
              >
                <GripVertical class="mt-0.5 size-4 shrink-0 text-muted-foreground/60" />
                <div class="min-w-0 flex-1">
                  <div class="flex items-center gap-2">
                    <span class="truncate font-medium">{{ field.label || t('Champ sans nom') }}</span>
                    <Badge v-if="field.is_required" variant="secondary" class="rounded-full">{{ t('Requis') }}</Badge>
                  </div>
                  <div class="mt-1 text-xs text-muted-foreground">{{ typeLabels[field.type] || field.type }} · {{ field.name || slugify(field.label) || '—' }}</div>
                </div>
                <div class="flex shrink-0 items-center gap-1">
                  <Button variant="ghost" size="icon" class="size-7" @click.stop="moveField(field.id, -1)"><ChevronUp class="size-4" /></Button>
                  <Button variant="ghost" size="icon" class="size-7" @click.stop="moveField(field.id, 1)"><ChevronDown class="size-4" /></Button>
                  <Button variant="ghost" size="icon" class="size-7" @click.stop="duplicateField(field.id)"><Copy class="size-4" /></Button>
                  <Button variant="ghost" size="icon" class="size-7 text-destructive" @click.stop="removeField(field.id)"><Trash2 class="size-4" /></Button>
                </div>
              </button>
            </div>
          </CardContent>
        </Card>

        <Card class="overflow-hidden">
          <CardHeader class="border-b bg-muted/20">
            <CardTitle>{{ t('Configuration du champ') }}</CardTitle>
            <CardDescription>{{ t('Modifiez les propriétés du champ sélectionné.') }}</CardDescription>
          </CardHeader>
          <CardContent class="p-5">
            <div v-if="!selectedField" class="py-12 text-center text-sm text-muted-foreground">{{ t('Sélectionnez un champ pour le configurer.') }}</div>
            <div v-else class="space-y-6">
              <div class="grid gap-4 md:grid-cols-2">
                <div class="grid gap-2">
                  <Label>{{ t('Libellé du champ') }} *</Label>
                  <Input v-model="selectedField!.label" @input="onLabelInput(selectedField!)" />
                  <InputError :message="errors[`fields.${fields.findIndex(f=>f.id===selectedField!.id)}.label`]" />
                </div>
                <div class="grid gap-2">
                  <Label>{{ t('Nom interne') }}</Label>
                  <Input v-model="selectedField!.name" @input="onNameInput(selectedField!)" />
                  <p class="text-xs text-muted-foreground">{{ t('Généré automatiquement, modifiable.') }}</p>
                  <InputError :message="errors[`fields.${fields.findIndex(f=>f.id===selectedField!.id)}.name`]" />
                </div>
                <div class="grid gap-2">
                  <Label>{{ t('Type de donnée') }}</Label>
                  <select v-model="selectedField!.type" class="border-input bg-background h-9 rounded-full border px-3 text-sm">
                    <option v-for="type in availableTypes" :key="type" :value="type">{{ typeLabels[type] || type }}</option>
                  </select>
                </div>
                <div class="grid gap-2">
                  <Label>{{ t('Placeholder') }}</Label>
                  <Input v-model="selectedField!.placeholder" />
                </div>
                <div class="grid gap-2 md:col-span-2">
                  <Label>{{ t('Description') }}</Label>
                  <Textarea v-model="selectedField!.description" />
                </div>
              </div>

              <div class="grid gap-4 rounded-lg border p-4 md:grid-cols-3">
                <label class="flex items-center gap-2 text-sm"><input v-model="selectedField!.is_required" type="checkbox" /> {{ t('Requis') }}</label>
                <label class="flex items-center gap-2 text-sm"><input v-model="selectedField!.is_unique" type="checkbox" /> {{ t('Unique') }}</label>
                <div class="grid gap-2">
                  <Label>{{ t('Valeur par défaut') }}</Label>
                  <Input v-model="selectedField!.default_value" :type="previewInputType(selectedField!.type)" />
                </div>
              </div>

              <div v-if="selectedField!.type === 'select' || selectedField!.type === 'multiselect'" class="space-y-3 rounded-lg border p-4">
                <div class="flex items-center justify-between gap-2">
                  <div>
                    <p class="text-sm font-medium">{{ t('Options') }}</p>
                    <p class="text-xs text-muted-foreground">{{ t('Ajoutez les options disponibles.') }}</p>
                  </div>
                  <Button type="button" size="sm" variant="outline" @click="addOption(selectedField!)"><Plus class="mr-2 size-4" />{{ t('Option') }}</Button>
                </div>
                <div v-for="(option, index) in selectedField!.options" :key="index" class="flex items-center gap-2">
                  <Input v-model="selectedField!.options[index]" :placeholder="t('Option :n', { n: index + 1 })" />
                  <Button type="button" variant="ghost" size="icon" @click="moveOption(selectedField!, index, -1)"><ChevronUp class="size-4" /></Button>
                  <Button type="button" variant="ghost" size="icon" @click="moveOption(selectedField!, index, 1)"><ChevronDown class="size-4" /></Button>
                  <Button type="button" variant="ghost" size="icon" class="text-destructive" @click="removeOption(selectedField!, index)"><Trash2 class="size-4" /></Button>
                </div>
                <InputError :message="errors[`fields.${fields.findIndex(f=>f.id===selectedField!.id)}.options`]" />
              </div>

              <div v-if="selectedField!.type === 'currency'" class="grid gap-2 rounded-lg border p-4 md:max-w-xs">
                <Label>{{ t('Devise') }}</Label>
                <Input v-model="selectedField!.currency" placeholder="XOF" />
              </div>
            </div>
          </CardContent>
        </Card>
      </div>

      <Card>
        <CardHeader class="border-b bg-muted/20">
          <div class="flex items-center justify-between gap-3">
            <div>
              <CardTitle>{{ t('Relations') }}</CardTitle>
              <CardDescription>{{ t('Liez cet objet à d’autres objets CRM.') }}</CardDescription>
            </div>
            <Button type="button" size="sm" variant="outline" @click="addRelation"><Plus class="mr-2 size-4" />{{ t('Ajouter') }}</Button>
          </div>
        </CardHeader>
        <CardContent class="space-y-3 p-4">
          <div v-for="rel in relations" :key="rel.id" class="grid gap-3 rounded-md border p-3 md:grid-cols-[1fr_1fr_auto]">
            <div class="grid gap-2">
              <Label>{{ t('Nom de la relation') }}</Label>
              <Input v-model="rel.name" :placeholder="t('Ex: Entreprise')" />
            </div>
            <div class="grid gap-2">
              <Label>{{ t('Objet lié') }}</Label>
              <select v-model="rel.to_object_id" class="border-input bg-background h-9 rounded-full border px-3 text-sm">
                <option value="">{{ t('Sélectionner') }}</option>
                <option v-for="o in (props.objects || [])" :key="o.id" :value="String(o.id)">{{ o.name }}</option>
              </select>
            </div>
            <div class="flex items-end">
              <Button type="button" variant="ghost" size="icon" class="text-destructive" @click="removeRelation(rel.id)"><Trash2 class="size-4" /></Button>
            </div>
          </div>
          <p v-if="relations.length === 0" class="text-sm text-muted-foreground">{{ t('Aucune relation.') }}</p>
        </CardContent>
      </Card>
    </template>

    <template v-else>
      <Card>
        <CardHeader>
          <CardTitle>{{ t('Aperçu de l’objet') }}</CardTitle>
          <CardDescription>{{ t('Vérifiez les modifications avant enregistrement.') }}</CardDescription>
        </CardHeader>
        <CardContent class="space-y-4">
          <div class="grid gap-4 md:grid-cols-2">
            <div class="rounded-lg border p-4">
              <p class="text-xs text-muted-foreground">{{ t('Nom') }}</p>
              <p class="mt-1 font-medium">{{ objectDraft.name || '—' }}</p>
            </div>
            <div class="rounded-lg border p-4">
              <p class="text-xs text-muted-foreground">{{ t('Icône') }}</p>
              <div class="mt-1 flex items-center gap-2 font-medium"><component :is="selectedIcon" class="size-4" /> {{ objectDraft.icon }}</div>
            </div>
            <div class="rounded-lg border p-4 md:col-span-2">
              <p class="text-xs text-muted-foreground">{{ t('Description') }}</p>
              <p class="mt-1">{{ objectDraft.description || '—' }}</p>
            </div>
          </div>
        </CardContent>
      </Card>

      <div class="grid gap-4 xl:grid-cols-[minmax(0,1fr)_minmax(0,1fr)]">
        <Card class="overflow-hidden">
          <CardHeader class="border-b bg-muted/20">
            <CardTitle>{{ t('Définition des champs') }}</CardTitle>
            <CardDescription>{{ fields.length }} {{ t('champ(s)') }}</CardDescription>
          </CardHeader>
          <CardContent class="p-0">
            <div class="divide-y">
              <div v-for="(field, index) in fields" :key="field.id" class="px-4 py-3">
                <div class="flex items-start justify-between gap-3">
                  <div>
                    <div class="flex items-center gap-2">
                      <span class="font-medium">{{ field.label || '—' }}</span>
                      <Badge variant="outline" class="rounded-full">{{ typeLabels[field.type] || field.type }}</Badge>
                      <Badge v-if="field.is_required" variant="secondary" class="rounded-full">{{ t('Requis') }}</Badge>
                      <Badge v-if="field.is_unique" variant="secondary" class="rounded-full">{{ t('Unique') }}</Badge>
                    </div>
                    <div class="mt-1 text-xs text-muted-foreground">{{ field.name || slugify(field.label) }}</div>
                    <div v-if="field.description" class="mt-1 text-sm text-muted-foreground">{{ field.description }}</div>
                    <div v-if="field.options.filter(Boolean).length && (field.type==='select' || field.type==='multiselect')" class="mt-2 flex flex-wrap gap-1">
                      <Badge v-for="opt in field.options.filter(Boolean)" :key="opt" variant="outline" class="rounded-full">{{ opt }}</Badge>
                    </div>
                  </div>
                  <span class="text-xs text-muted-foreground">#{{ index + 1 }}</span>
                </div>
              </div>
            </div>
          </CardContent>
        </Card>

        <Card class="overflow-hidden">
          <CardHeader class="border-b bg-muted/20">
            <CardTitle>{{ t('Aperçu du formulaire') }}</CardTitle>
            <CardDescription>{{ t('Aperçu du formulaire d’enregistrement.') }}</CardDescription>
          </CardHeader>
          <CardContent class="space-y-4 p-5">
            <div v-for="field in fields" :key="field.id" class="grid gap-2">
              <Label>{{ field.label || t('Champ') }} <span v-if="field.is_required" class="text-destructive">*</span></Label>
              <Textarea v-if="field.type === 'textarea'" disabled :placeholder="field.placeholder || ''" />
              <select v-else-if="field.type === 'select' || field.type === 'multiselect'" disabled class="border-input bg-background h-9 rounded-full border px-3 text-sm">
                <option>{{ t('Sélectionner...') }}</option>
                <option v-for="opt in field.options.filter(Boolean)" :key="opt">{{ opt }}</option>
              </select>
              <div v-else-if="field.type === 'boolean'" class="flex items-center gap-2 text-sm text-muted-foreground"><input type="checkbox" disabled /> {{ field.placeholder || t('Oui / Non') }}</div>
              <Input v-else disabled :type="previewInputType(field.type)" :placeholder="field.placeholder || ''" :value="field.default_value || ''" />
              <p v-if="field.description" class="text-xs text-muted-foreground">{{ field.description }}</p>
            </div>
          </CardContent>
        </Card>
      </div>

      <Card v-if="relations.length">
        <CardHeader>
          <CardTitle>{{ t('Relations') }}</CardTitle>
        </CardHeader>
        <CardContent class="space-y-2">
          <div v-for="rel in relations.filter(r => r.name.trim() && r.to_object_id)" :key="rel.id" class="flex items-center justify-between rounded-md border px-3 py-2 text-sm">
            <span class="font-medium">{{ rel.name }}</span>
            <span class="text-muted-foreground">{{ (props.objects || []).find(o => String(o.id) === String(rel.to_object_id))?.name || t('Objet') }}</span>
          </div>
        </CardContent>
      </Card>

      <div class="flex flex-wrap justify-end gap-2">
        <Button variant="outline" @click="backToEdit"><ArrowLeft class="mr-2 size-4" />{{ t('Retour à l’édition') }}</Button>
        <Button :disabled="submitting" @click="saveObject"><Check class="mr-2 size-4" />{{ submitting ? t('Enregistrement...') : t('Enregistrer les modifications') }}</Button>
      </div>
    </template>
      </div>
    </SheetContent>
  </Sheet>
</template>