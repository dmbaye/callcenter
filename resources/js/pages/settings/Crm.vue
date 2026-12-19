<script setup lang="ts">
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { Ellipsis } from '@lucide/vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import Heading from '@/components/Heading.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { t } from '@/lib/i18n';

type CrmObjectRow = { id: number; name: string; slug: string; icon?: string | null; is_active: boolean; records_count: number };

const props = defineProps<{
    crmEnabled: boolean;
    canManageTeam: boolean;
    objects: CrmObjectRow[];
    activeObjects: CrmObjectRow[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [{ title: t('CRM'), href: '/settings/crm' }],
    },
});

const page = usePage();
const slug = computed(() => page.props.currentTeam?.slug ?? '');
const templateForm = useForm({ template: '' });

function installTemplate(template: string) {
    templateForm.template = template;
    templateForm.post(`/${slug.value}/crm/templates/install`, { preserveScroll: true });
}

function toggleObject(objectId: number) {
    router.post(`/${slug.value}/crm/objects/${objectId}/toggle`, {}, { preserveScroll: true });
}

const objectToDelete = ref<CrmObjectRow | null>(null);
function deleteObject(object: CrmObjectRow) {
    if (object.records_count > 0) return;
    objectToDelete.value = object;
}
function confirmDeleteObject() {
    if (!objectToDelete.value) return;
    router.delete(`/${slug.value}/crm/objects/${objectToDelete.value.id}`, {
        preserveScroll: true,
        onFinish: () => { objectToDelete.value = null; },
    });
}
</script>

<template>
    <Head :title="t('CRM')" />

    <div class="space-y-6">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
            <Heading
                :title="t('CRM')"
                :description="t('Gérez le module CRM et ses outils de configuration.')"
                variant="small"
            />
            <Button as-child><Link :href="`/${slug}/crm/builder/create`">{{ t('Créer un objet') }}</Link></Button>
        </div>

        <Card>
            <CardHeader>
                <div>
                    <CardTitle>{{ t('Objets CRM') }}</CardTitle>
                    <CardDescription>{{ t('Activez, modifiez ou supprimez les objets CRM disponibles.') }}</CardDescription>
                </div>
            </CardHeader>
            <CardContent class="p-0">
                <div class="overflow-x-auto">
                    <Table>
                        <TableHeader>
                            <TableRow class="bg-muted/30 hover:bg-muted/30">
                                <TableHead>{{ t('Objet') }}</TableHead>
                                <TableHead>{{ t('Slug') }}</TableHead>
                                <TableHead>{{ t('Enregistrements') }}</TableHead>
                                <TableHead>{{ t('Statut') }}</TableHead>
                                <TableHead class="text-right">{{ t('Actions') }}</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            <TableRow v-for="object in props.objects" :key="object.id">
                                <TableCell class="font-medium">{{ object.name }}</TableCell>
                                <TableCell class="text-muted-foreground">{{ object.slug }}</TableCell>
                                <TableCell>{{ object.records_count }}</TableCell>
                                <TableCell>
                                    <Badge :variant="object.is_active ? 'secondary' : 'outline'" class="rounded-full">
                                        {{ object.is_active ? t('Actif') : t('Inactif') }}
                                    </Badge>
                                </TableCell>
                                <TableCell class="text-right">
                                    <DropdownMenu>
                                        <DropdownMenuTrigger as-child>
                                            <Button variant="ghost" size="icon" class="size-8">
                                                <Ellipsis class="size-4" />
                                                <span class="sr-only">{{ t('Actions') }}</span>
                                            </Button>
                                        </DropdownMenuTrigger>
                                        <DropdownMenuContent align="end">
                                            <DropdownMenuItem as-child>
                                                <Link :href="`/${slug}/crm/builder/${object.id}/edit`">{{ t('Modifier') }}</Link>
                                            </DropdownMenuItem>
                                            <DropdownMenuItem @click="toggleObject(object.id)">
                                                {{ object.is_active ? t('Désactiver') : t('Activer') }}
                                            </DropdownMenuItem>
                                            <DropdownMenuItem
                                                :disabled="object.records_count > 0"
                                                class="text-destructive focus:text-destructive"
                                                @click="deleteObject(object)"
                                            >
                                                {{ t('Supprimer') }}
                                            </DropdownMenuItem>
                                        </DropdownMenuContent>
                                    </DropdownMenu>
                                </TableCell>
                            </TableRow>
                            <TableRow v-if="props.objects.length === 0">
                                <TableCell colspan="5" class="py-10 text-center text-muted-foreground">{{ t('Aucun objet CRM.') }}</TableCell>
                            </TableRow>
                        </TableBody>
                    </Table>
                </div>
            </CardContent>
        </Card>

        <Card v-if="props.canManageTeam">
            <CardHeader>
                <CardTitle>{{ t('Suggestions de templates') }}</CardTitle>
                <CardDescription>{{ t('Démarrez rapidement avec un modèle d’objet CRM.') }}</CardDescription>
            </CardHeader>
            <CardContent class="flex flex-wrap gap-2">
                <Button variant="outline" :disabled="templateForm.processing" @click="installTemplate('support')">{{ t('Template Support') }}</Button>
                <Button variant="outline" :disabled="templateForm.processing" @click="installTemplate('sales')">{{ t('Template Vente') }}</Button>
            </CardContent>
        </Card>

        <Card>
            <CardHeader>
                <CardTitle>{{ t('Gestion CRM') }}</CardTitle>
                <CardDescription>{{ t('Configurez les objets, automatisations, permissions et audits du CRM.') }}</CardDescription>
            </CardHeader>
            <CardContent class="flex flex-wrap gap-2">
                <Button variant="outline" as-child><Link :href="`/${slug}/crm/automations`">{{ t('Automations') }}</Link></Button>
                <Button variant="outline" as-child><Link :href="`/${slug}/crm/permissions`">{{ t('Permissions') }}</Link></Button>
                <Button variant="outline" as-child><Link :href="`/${slug}/crm/audit`">{{ t('Audit') }}</Link></Button>
            </CardContent>
        </Card>

        <ConfirmDialog
            :open="objectToDelete !== null"
            :title="t('Supprimer cet objet CRM ?')"
            :description="t('Cette action est irréversible.')"
            :confirm-label="t('Supprimer')"
            @update:open="(v) => { if (!v) objectToDelete = null; }"
            @confirm="confirmDeleteObject"
        />
    </div>
</template>
