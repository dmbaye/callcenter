<script setup lang="ts">
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { Dialog, DialogContent, DialogTitle } from '@/components/ui/dialog';

defineOptions({
    layout: (props: { currentTeam?: { slug: string } | null }) => ({
        breadcrumbs: [
            { title: 'Inbox', href: props.currentTeam ? `/${props.currentTeam.slug}/messaging/inbox` : '/' },
            { title: 'Channels', href: props.currentTeam ? `/${props.currentTeam.slug}/messaging/channels` : '/' },
        ],
    }),
});

defineProps<{ channels: Array<{ id:number; name:string; provider:string; type:string; external_id:string|null; status:string; last_synced_at:string|null }> }>();

const page = usePage();
const slug = computed(() => (page.props.currentTeam as { slug?: string } | null)?.slug ?? '');
const form = useForm({
    name: '',
    provider: 'meta',
    type: 'facebook_page',
    external_id: '',
    access_token: '',
});
const pendingDeleteChannelId = ref<number | null>(null);

function submit() {
    form.post(`/${slug.value}/messaging/channels`, { onSuccess: () => form.reset('name','external_id','access_token') });
}

function confirmRemoveChannel(id: number) {
    pendingDeleteChannelId.value = id;
}

function removeChannel() {
    if (!pendingDeleteChannelId.value) return;
    router.delete(`/${slug.value}/messaging/channels/${pendingDeleteChannelId.value}`, {
        preserveScroll: true,
        onFinish: () => {
            pendingDeleteChannelId.value = null;
        },
    });
}
</script>

<template>
    <Head title="Messaging Channels" />
    <div class="flex h-full flex-1 flex-col gap-6 overflow-auto p-4 sm:p-6">
            <div class="mb-4 flex items-center justify-between">
                <div>
                    <h1 class="text-2xl font-semibold">Messaging channels</h1>
                    <p class="text-sm text-muted-foreground">Connect Facebook/Instagram pages or WhatsApp to receive messages in the inbox.</p>
                </div>
                <div class="flex gap-3">
                    <a :href="`/${slug}/messaging/channels/meta/redirect`" class="rounded-md bg-primary px-3 py-2 text-sm text-primary-foreground">Connect with Meta</a>
                    <Link :href="`/${slug}/messaging/inbox`" class="text-sm underline self-center">Back to inbox</Link>
                </div>
            </div>

            <div class="grid gap-6 lg:grid-cols-2">
                <form class="space-y-3 rounded-lg border bg-card p-4" @submit.prevent="submit">
                    <div>
                        <label class="text-sm font-medium">Name</label>
                        <input v-model="form.name" class="mt-1 w-full rounded-md border bg-background px-3 py-2 text-sm" />
                    </div>
                    <div class="grid gap-3 md:grid-cols-2">
                        <div>
                            <label class="text-sm font-medium">Provider</label>
                            <select v-model="form.provider" class="mt-1 w-full rounded-md border bg-background px-3 py-2 text-sm">
                                <option value="meta">Meta</option>
                                <option value="x">X</option>
                            </select>
                        </div>
                        <div>
                            <label class="text-sm font-medium">Type</label>
                            <select v-model="form.type" class="mt-1 w-full rounded-md border bg-background px-3 py-2 text-sm">
                                <option value="facebook_page">Facebook Page</option>
                                <option value="instagram">Instagram</option>
                                <option value="whatsapp">WhatsApp</option>
                                <option value="x_dm">X DM</option>
                            </select>
                        </div>
                    </div>
                    <div>
                        <label class="text-sm font-medium">External ID (Page/Account/Phone Number ID)</label>
                        <input v-model="form.external_id" class="mt-1 w-full rounded-md border bg-background px-3 py-2 text-sm" />
                    </div>
                    <div>
                        <label class="text-sm font-medium">Access token (optional for now)</label>
                        <input v-model="form.access_token" class="mt-1 w-full rounded-md border bg-background px-3 py-2 text-sm" />
                    </div>
                    <button type="submit" class="rounded-md bg-primary px-4 py-2 text-sm text-primary-foreground" :disabled="form.processing">Save channel</button>
                </form>

                <div class="rounded-lg border bg-card">
                    <div class="border-b p-4 font-medium">Connected channels</div>
                    <div v-if="channels.length === 0" class="p-4 text-sm text-muted-foreground">No channels connected.</div>
                    <div v-for="c in channels" :key="c.id" class="border-b p-4 last:border-b-0 flex items-start justify-between gap-4">
                        <div>
                            <div class="font-medium">{{ c.name }}</div>
                            <div class="text-sm text-muted-foreground">{{ c.provider }} / {{ c.type }} · {{ c.external_id }}</div>
                            <div class="text-xs text-muted-foreground">Status: {{ c.status }}</div>
                        </div>
                        <button
                            type="button"
                            class="rounded-md border px-3 py-1.5 text-sm text-destructive"
                            @click="confirmRemoveChannel(c.id)"
                        >
                            Remove
                        </button>
                    </div>
                </div>
            </div>
    </div>

    <Dialog :open="pendingDeleteChannelId !== null" @update:open="(open) => { if (!open) pendingDeleteChannelId = null; }">
        <DialogContent class="max-w-md">
            <DialogTitle>Remove channel</DialogTitle>
            <p class="text-sm text-muted-foreground">This will remove the connected channel from this team.</p>
            <div class="mt-4 flex justify-end gap-2">
                <button type="button" class="rounded-md border px-3 py-2 text-sm" @click="pendingDeleteChannelId = null">Cancel</button>
                <button type="button" class="rounded-md bg-destructive px-3 py-2 text-sm text-destructive-foreground" @click="removeChannel">Remove</button>
            </div>
        </DialogContent>
    </Dialog>
</template>
