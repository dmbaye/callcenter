<script setup lang="ts">
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import { t, intlLocale } from '@/lib/i18n';

type Channel = { id: number; name: string; type: string; provider: string; external_id: string | null; status: string };
type Comment = { id: string; message?: string; from?: { name?: string; id?: string }; created_time?: string; like_count?: number; comment_count?: number };
type Post = {
    id: string;
    message?: string;
    story?: string;
    created_time?: string;
    permalink_url?: string;
    full_picture?: string;
    shares?: { count?: number };
    likes?: { summary?: { total_count?: number } };
    comments?: { summary?: { total_count?: number }; data?: Comment[] };
};

defineOptions({
    layout: (props: { currentTeam?: { slug: string } | null }) => ({
        breadcrumbs: [
            { title: t('Social'), href: props.currentTeam ? `/${props.currentTeam.slug}/messaging/inbox` : '/' },
            { title: t('Publications'), href: props.currentTeam ? `/${props.currentTeam.slug}/messaging/posts` : '/' },
        ],
    }),
});

const props = defineProps<{
    channels: Channel[];
    selectedChannelId: number | null;
    posts: Post[];
    error: string | null;
}>();

const page = usePage();
const slug = computed(() => (page.props.currentTeam as { slug?: string } | null)?.slug ?? '');
const canManageMessaging = computed(() => Boolean((page.props.can as { manageMessaging?: boolean } | undefined)?.manageMessaging));
const form = useForm({
    channel_id: props.selectedChannelId,
    message: '',
});

function selectChannel(channelId: number) {
    router.get(`/${slug.value}/messaging/posts`, { channel: channelId }, { preserveState: true, preserveScroll: true });
}

function submit() {
    if (!props.selectedChannelId) return;
    form.channel_id = props.selectedChannelId;
    form.post(`/${slug.value}/messaging/posts`, {
        preserveScroll: true,
        onSuccess: () => form.reset('message'),
    });
}
</script>

<template>
    <Head :title="t('Social')" />
    <div class="flex h-full flex-1 flex-col gap-6 overflow-auto p-4 sm:p-6">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
            <div class="min-w-0">
                <h1 class="text-2xl font-semibold tracking-tight">{{ t('Social') }}</h1>
                <p class="text-sm text-muted-foreground">{{ t('Gérez les publications Facebook et consultez commentaires/likes.') }}</p>
            </div>
            <div class="inline-flex w-fit items-center gap-1 rounded-full border bg-muted/40 p-1">
                <Link :href="`/${slug}/messaging/inbox`" class="rounded-full px-4 py-1.5 text-sm text-muted-foreground hover:bg-muted hover:text-foreground">{{ t('Boîte de réception') }}</Link>
                <Link :href="`/${slug}/messaging/posts`" class="rounded-full bg-primary px-4 py-1.5 text-sm font-medium text-primary-foreground shadow-sm">{{ t('Publications') }}</Link>
                <Link v-if="canManageMessaging" :href="`/${slug}/messaging/channels`" class="rounded-full px-4 py-1.5 text-sm text-muted-foreground hover:bg-muted hover:text-foreground">{{ t('Canaux') }}</Link>
            </div>
        </div>

        <div v-if="channels.length === 0" class="rounded-lg border bg-card p-6 text-sm text-muted-foreground">
            {{ t('Aucune page Facebook connectée.') }}
        </div>

        <div v-else class="grid gap-6 xl:grid-cols-12">
            <div class="space-y-4 xl:col-span-4">
                <div class="rounded-lg border bg-card">
                    <div class="border-b p-4 font-medium">{{ t('Pages Facebook') }}</div>
                    <button
                        v-for="channel in channels"
                        :key="channel.id"
                        type="button"
                        class="block w-full border-b p-4 text-left hover:bg-muted/40 last:border-b-0"
                        :class="{ 'bg-muted/40': selectedChannelId === channel.id }"
                        @click="selectChannel(channel.id)"
                    >
                        <div class="font-medium">{{ channel.name }}</div>
                        <div class="text-xs text-muted-foreground">{{ channel.external_id }}</div>
                    </button>
                </div>

                <form v-if="canManageMessaging" class="space-y-3 rounded-lg border bg-card p-4" @submit.prevent="submit">
                    <div class="font-medium">{{ t('Créer une publication') }}</div>
                    <textarea v-model="form.message" class="min-h-28 w-full rounded-md border bg-background px-3 py-2 text-sm" placeholder="{{ t('Écrire une publication Facebook...') }}" />
                    <div v-if="form.errors.message" class="text-xs text-destructive">{{ form.errors.message }}</div>
                    <button type="submit" class="rounded-full bg-primary px-4 py-2 text-sm text-primary-foreground" :disabled="form.processing || !selectedChannelId">{{ t('Publier') }}</button>
                </form>
            </div>

            <div class="space-y-4 xl:col-span-8">
                <div v-if="error" class="rounded-lg border border-destructive/30 bg-destructive/5 p-4 text-sm text-destructive">{{ error }}</div>

                <div v-if="posts.length === 0 && !error" class="rounded-lg border bg-card p-6 text-sm text-muted-foreground">
                    {{ t('Aucune publication trouvée pour cette page.') }}
                </div>

                <article v-for="post in posts" :key="post.id" class="rounded-lg border bg-card p-4 space-y-3">
                    <div class="flex items-start justify-between gap-3">
                        <div class="text-xs text-muted-foreground">{{ post.created_time ? new Date(post.created_time).toLocaleString(intlLocale()) : '' }}</div>
                        <a v-if="post.permalink_url" :href="post.permalink_url" target="_blank" rel="noopener" class="text-xs underline">{{ t('Ouvrir sur Facebook') }}</a>
                    </div>

                    <div v-if="post.message || post.story" class="whitespace-pre-wrap text-sm">{{ post.message || post.story }}</div>
                    <img v-if="post.full_picture" :src="post.full_picture" :alt="t('Image de la publication')" class="max-h-96 w-full rounded-md border object-cover" />

                    <div class="flex flex-wrap gap-4 text-xs text-muted-foreground">
                        <span>{{ t("J'aime") }}: {{ post.likes?.summary?.total_count ?? 0 }}</span>
                        <span>{{ t('Commentaires') }}: {{ post.comments?.summary?.total_count ?? 0 }}</span>
                        <span>{{ t('Partages') }}: {{ post.shares?.count ?? 0 }}</span>
                    </div>

                    <div v-if="post.comments?.data?.length" class="space-y-2 border-t pt-3">
                        <div class="text-xs font-medium text-muted-foreground">{{ t('Commentaires récents') }}</div>
                        <div v-for="comment in post.comments.data" :key="comment.id" class="rounded-md bg-muted/40 p-3">
                            <div class="text-xs font-medium">{{ comment.from?.name || t('Inconnu') }}</div>
                            <div class="mt-1 whitespace-pre-wrap text-sm">{{ comment.message }}</div>
                            <div class="mt-1 text-[11px] text-muted-foreground">
                                {{ comment.created_time ? new Date(comment.created_time).toLocaleString(intlLocale()) : '' }}
                                · {{ t("J'aime") }}: {{ comment.like_count ?? 0 }}
                            </div>
                        </div>
                    </div>
                </article>
            </div>
        </div>
    </div>
</template>
