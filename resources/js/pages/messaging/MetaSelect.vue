<script setup lang="ts">
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

type PageItem = { id: string; name: string; access_token: string; instagram_business_account?: { id: string; username?: string } };
type WhatsAppAccount = { id: string; name?: string; phone_numbers?: { data?: Array<{ id: string; display_phone_number?: string; verified_name?: string }> } };

defineOptions({
    layout: (props: { currentTeam?: { slug: string } | null }) => ({
        breadcrumbs: [
            { title: 'Inbox', href: props.currentTeam ? `/${props.currentTeam.slug}/messaging/inbox` : '/' },
            { title: 'Channels', href: props.currentTeam ? `/${props.currentTeam.slug}/messaging/channels` : '/' },
            { title: 'Select Meta page', href: props.currentTeam ? `/${props.currentTeam.slug}/messaging/channels/meta/select` : '/' },
        ],
    }),
});

defineProps<{ pages: PageItem[]; whatsappAccounts?: WhatsAppAccount[]; debug?: Record<string, unknown> | null }>();
const page = usePage();
const slug = computed(() => (page.props.currentTeam as { slug?: string } | null)?.slug ?? '');
const form = useForm({
    page_id: '',
    page_name: '',
    page_access_token: '',
    instagram_id: '',
    instagram_username: '',
    connect_instagram: true,
});
const waForm = useForm({
    phone_number_id: '',
    display_phone_number: '',
    verified_name: '',
});

function choose(p: PageItem) {
    form.page_id = p.id;
    form.page_name = p.name;
    form.page_access_token = p.access_token;
    form.instagram_id = p.instagram_business_account?.id ?? '';
    form.instagram_username = p.instagram_business_account?.username ?? '';
    form.post(`/${slug.value}/messaging/channels/meta/connect`);
}

function connectWhatsApp(phone: { id: string; display_phone_number?: string; verified_name?: string }) {
    waForm.phone_number_id = phone.id;
    waForm.display_phone_number = phone.display_phone_number ?? '';
    waForm.verified_name = phone.verified_name ?? '';
    waForm.post(`/${slug.value}/messaging/channels/meta/connect-whatsapp`);
}
</script>

<template>
    <Head title="Select Meta account" />
    <div class="flex h-full flex-1 flex-col gap-6 overflow-auto p-4 sm:p-6">
        <div class="mb-4 flex items-center justify-between">
            <div>
                <h1 class="text-2xl font-semibold">Select a Meta account</h1>
                <p class="text-sm text-muted-foreground">Connect a Facebook Page, Instagram account, or WhatsApp phone number.</p>
            </div>
            <Link :href="`/${slug}/messaging/channels`" class="text-sm underline">Back</Link>
        </div>

        <div class="space-y-6">
            <div class="space-y-3">
                <h2 class="text-sm font-semibold">Facebook Pages</h2>
                <div v-for="p in pages" :key="p.id" class="rounded-lg border bg-card p-4 flex items-center justify-between gap-4">
                    <div>
                        <div class="font-medium">{{ p.name }}</div>
                        <div class="text-sm text-muted-foreground">Page ID: {{ p.id }}</div>
                        <div v-if="p.instagram_business_account" class="text-sm text-muted-foreground">Instagram: {{ p.instagram_business_account.username || p.instagram_business_account.id }}</div>
                    </div>
                    <button class="rounded-md bg-primary px-4 py-2 text-sm text-primary-foreground" :disabled="form.processing" @click="choose(p)">Connect</button>
                </div>
                <div v-if="pages.length === 0" class="text-sm text-muted-foreground">No pages returned by Meta.</div>
            </div>

            <div class="space-y-3">
                <h2 class="text-sm font-semibold">WhatsApp phone numbers</h2>
                <template v-for="account in (whatsappAccounts || [])" :key="account.id">
                    <div
                        v-for="phone in (account.phone_numbers?.data || [])"
                        :key="phone.id"
                        class="rounded-lg border bg-card p-4 flex items-center justify-between gap-4"
                    >
                        <div>
                            <div class="font-medium">{{ phone.verified_name || phone.display_phone_number || 'WhatsApp number' }}</div>
                            <div class="text-sm text-muted-foreground">Phone: {{ phone.display_phone_number || '—' }}</div>
                            <div class="text-sm text-muted-foreground">Phone Number ID: {{ phone.id }}</div>
                            <div class="text-xs text-muted-foreground">WABA: {{ account.name || account.id }}</div>
                        </div>
                        <button class="rounded-md bg-primary px-4 py-2 text-sm text-primary-foreground" :disabled="waForm.processing" @click="connectWhatsApp(phone)">Connect</button>
                    </div>
                </template>
                <div v-if="!(whatsappAccounts || []).some((a) => (a.phone_numbers?.data || []).length)" class="text-sm text-muted-foreground">
                    No WhatsApp phone numbers returned. Make sure your Meta app has WhatsApp permissions and the account granted access.
                </div>
            </div>

            <div v-if="debug" class="rounded-lg border bg-muted/30 p-4 text-xs">
                <div class="font-medium mb-2">Debug (temporary)</div>
                <pre class="whitespace-pre-wrap break-all">{{ JSON.stringify(debug, null, 2) }}</pre>
            </div>
        </div>
    </div>
</template>
