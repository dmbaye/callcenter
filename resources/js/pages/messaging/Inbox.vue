<script setup lang="ts">
import { getEcho } from '@/lib/echo';
import { Head, Link, router, useForm, usePage, usePoll } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Check, CheckCheck, Clock, AlertCircle, Paperclip, Smile, X, Info, Mic, Square } from '@lucide/vue';
import PlatformIcon from '@/components/messaging/PlatformIcon.vue';
import { Dialog, DialogContent, DialogTitle } from '@/components/ui/dialog';
import AudioMessage from '@/components/messaging/AudioMessage.vue';

type Conversation = {
    id: number;
    contact_name: string | null;
    contact_handle: string | null;
    last_message_preview: string | null;
    last_message_at: string | null;
    unread_count: number;
    status: string;
    channel?: { name: string; type: string; provider: string } | null;
    assignee?: { id: number; name: string } | null;
    crm_record?: { id: number; title: string | null } | null;
    messages?: Array<{ id: number; direction: string; body: string | null; created_at: string; sent_at?: string | null; status?: string; sender_user_id?: number | null; sender?: { name: string } | null; attachments?: Array<{ id:number; type:string|null; url:string|null; public_url?:string|null; mime_type?:string|null }> }>;
};

defineOptions({
    layout: (props: { currentTeam?: { slug: string } | null }) => ({
        breadcrumbs: [
            {
                title: 'Inbox',
                href: props.currentTeam ? `/${props.currentTeam.slug}/messaging/inbox` : '/',
            },
        ],
    }),
});

const props = defineProps<{
    conversations: Conversation[];
    conversation: Conversation | null;
    members: Array<{ id: number; name: string }>;
    statuses: Array<{ value: string; label: string }>;
}>();
const page = usePage();
const slug = computed(() => (page.props.currentTeam as { slug?: string } | null)?.slug ?? '');
const teamId = computed(() => (page.props.currentTeam as { id?: number } | null)?.id ?? null);
const authUser = computed(() => (page.props.auth as { user?: { id: number; name: string } } | undefined)?.user ?? null);
const canManageMessaging = computed(() => Boolean((page.props.can as { manageMessaging?: boolean } | undefined)?.manageMessaging));
const form = useForm<{ body: string; attachments: File[] }>({ body: '', attachments: [] });
const previewImage = ref<string | null>(null);
const metaForm = useForm({ status: 'open', assigned_to_user_id: null as number | null, crm_record_id: null as number | null });
const typingUsers = ref<Record<number, { name: string; conversationId: number; timeout: number }>>({});
let lastTypingWhisperAt = 0;

usePoll(5000, { only: ['conversations', 'conversation', 'messaging'] });
const showEmojiPicker = ref(false);
const fileInput = ref<HTMLInputElement | null>(null);
const emojis = ['😀','😁','😂','🤣','😊','😍','😘','😎','🤔','👍','👏','🙏','🔥','❤️','🎉','✅','😢','😡','👋','💯'];
const lastInboundMessageId = ref<number | null>(null);
const detailsOpen = ref(false);
const detailsLoading = ref(false);
const details = ref<any>(null);
const editingMessageId = ref<number | null>(null);
const editForm = useForm<{ body: string }>({ body: '' });
const pendingDeleteMessageId = ref<number | null>(null);
const isRecordingAudio = ref(false);
const recordingSeconds = ref(0);
const recordedAudioUrl = ref<string | null>(null);
const recordedAudioFile = ref<File | null>(null);
let mediaRecorder: MediaRecorder | null = null;
let mediaStream: MediaStream | null = null;
let audioChunks: BlobPart[] = [];
let recordingTimer: number | null = null;
const lastConversationSnapshot = ref<Record<number, string>>({});
let initializedConversationSnapshot = false;
let chatSound: HTMLAudioElement | null = null;
const messagesContainer = ref<HTMLElement | null>(null);

function scrollMessagesToBottom() {
    requestAnimationFrame(() => {
        if (messagesContainer.value) {
            messagesContainer.value.scrollTop = messagesContainer.value.scrollHeight;
        }
    });
}

async function loadDetails() {
    if (!props.conversation || !slug.value) return;
    detailsLoading.value = true;
    try {
        const response = await fetch(`/${slug.value}/messaging/conversations/${props.conversation.id}/details`, {
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin',
        });
        details.value = await response.json();
    } finally {
        detailsLoading.value = false;
    }
}

async function toggleDetails() {
    if (detailsOpen.value) {
        detailsOpen.value = false;
        return;
    }
    detailsOpen.value = true;
    await loadDetails();
}

function canManageMessage(message: { direction: string; sender_user_id?: number | null }) {
    return message.direction === 'outbound' && message.sender_user_id === authUser.value?.id;
}

function startEdit(message: { id: number; body: string | null }) {
    editingMessageId.value = message.id;
    editForm.body = message.body ?? '';
}

function cancelEdit() {
    editingMessageId.value = null;
    editForm.reset('body');
}

function saveEdit(messageId: number) {
    if (!props.conversation || !slug.value) return;
    editForm.patch(`/${slug.value}/messaging/conversations/${props.conversation.id}/messages/${messageId}`, {
        preserveScroll: true,
        onSuccess: () => cancelEdit(),
    });
}

function confirmDeleteMessage(messageId: number) {
    pendingDeleteMessageId.value = messageId;
}

function deleteMessage() {
    if (!props.conversation || !slug.value || !pendingDeleteMessageId.value) return;
    router.delete(`/${slug.value}/messaging/conversations/${props.conversation.id}/messages/${pendingDeleteMessageId.value}`, {
        preserveScroll: true,
        onFinish: () => {
            pendingDeleteMessageId.value = null;
        },
    });
}
let lastChatSoundAt = 0;

function playChatSound() {
    const now = Date.now();
    if (now - lastChatSoundAt < 1000) return;
    lastChatSoundAt = now;
    try {
        if (!chatSound) {
            chatSound = new Audio('/sounds/chat.mp3');
        }
        chatSound.currentTime = 0;
        void chatSound.play();
    } catch {
        // Ignore autoplay/availability errors.
    }
}

watch(
    () => props.conversation,
    (conversation) => {
        metaForm.status = conversation?.status ?? 'open';
        metaForm.assigned_to_user_id = (conversation?.assignee as { id?: number } | null | undefined)?.id ?? null;
        metaForm.crm_record_id = (conversation?.crm_record as { id?: number } | null | undefined)?.id ?? null;
        scrollMessagesToBottom();
    },
    { immediate: true },
);

watch(
    () => props.conversation?.id,
    () => {
        if (detailsOpen.value) {
            void loadDetails();
        }
    },
);

watch(
    () => props.conversation?.messages,
    (messages) => {
        scrollMessagesToBottom();
        const latestInbound = [...(messages ?? [])]
            .filter((message) => message.direction === 'inbound')
            .sort((a, b) => b.id - a.id)[0];

        if (!latestInbound) return;

        if (lastInboundMessageId.value === null) {
            lastInboundMessageId.value = latestInbound.id;
            return;
        }

        if (latestInbound.id > lastInboundMessageId.value) {
            lastInboundMessageId.value = latestInbound.id;
            playChatSound();
        }
    },
    { immediate: true, deep: true },
);

watch(
    () => props.conversations,
    (conversations) => {
        const next: Record<number, string> = {};
        let hasNewInbound = false;

        for (const conversation of conversations ?? []) {
            const key = `${conversation.last_message_at ?? ''}|${conversation.last_message_preview ?? ''}|${conversation.unread_count ?? 0}`;
            next[conversation.id] = key;

            const previous = lastConversationSnapshot.value[conversation.id];
            if (initializedConversationSnapshot && previous && previous !== key) {
                const previousUnread = Number(previous.split('|').pop() ?? '0');
                if ((conversation.unread_count ?? 0) > previousUnread) {
                    hasNewInbound = true;
                }
            }
        }

        lastConversationSnapshot.value = next;
        if (!initializedConversationSnapshot) {
            initializedConversationSnapshot = true;
            return;
        }

        if (hasNewInbound && !props.conversation) {
            playChatSound();
        }
    },
    { immediate: true, deep: true },
);

function send() {
    if (!props.conversation || !slug.value) return;
    if (recordedAudioFile.value) {
        form.attachments = [...(form.attachments ?? []), recordedAudioFile.value].slice(0, 5);
    }
    form.post(`/${slug.value}/messaging/conversations/${props.conversation.id}/reply`, {
        preserveScroll: true,
        forceFormData: true,
        onSuccess: () => {
            form.reset('body', 'attachments');
            showEmojiPicker.value = false;
            clearRecordedAudio();
            if (fileInput.value) fileInput.value.value = '';
        },
    });
}

function addEmoji(emoji: string) {
    form.body = `${form.body ?? ''}${emoji}`;
}

function pickFiles() {
    fileInput.value?.click();
}

function onFilesSelected(event: Event) {
    const target = event.target as HTMLInputElement;
    const files = Array.from(target.files ?? []);
    if (files.length === 0) return;
    form.attachments = [...(form.attachments ?? []), ...files].slice(0, 5);
}

function removeAttachment(index: number) {
    form.attachments = (form.attachments ?? []).filter((_, i) => i !== index);
    if (fileInput.value && form.attachments.length === 0) fileInput.value.value = '';
}

function clearRecordedAudio() {
    if (recordedAudioUrl.value) {
        URL.revokeObjectURL(recordedAudioUrl.value);
    }
    recordedAudioUrl.value = null;
    recordedAudioFile.value = null;
}

async function startAudioRecording() {
    if (isRecordingAudio.value) return;
    try {
        mediaStream = await navigator.mediaDevices.getUserMedia({ audio: true });
        audioChunks = [];
        mediaRecorder = new MediaRecorder(mediaStream);
        mediaRecorder.ondataavailable = (event) => {
            if (event.data.size > 0) audioChunks.push(event.data);
        };
        mediaRecorder.onstop = () => {
            const blob = new Blob(audioChunks, { type: mediaRecorder?.mimeType || 'audio/webm' });
            clearRecordedAudio();
            recordedAudioFile.value = new File([blob], `audio-message-${Date.now()}.webm`, { type: blob.type || 'audio/webm' });
            recordedAudioUrl.value = URL.createObjectURL(blob);
            mediaStream?.getTracks().forEach((track) => track.stop());
            mediaStream = null;
            mediaRecorder = null;
            if (recordingTimer) {
                window.clearInterval(recordingTimer);
                recordingTimer = null;
            }
        };
        mediaRecorder.start();
        isRecordingAudio.value = true;
        recordingSeconds.value = 0;
        if (recordingTimer) window.clearInterval(recordingTimer);
        recordingTimer = window.setInterval(() => {
            recordingSeconds.value += 1;
        }, 1000);
    } catch {
        isRecordingAudio.value = false;
        if (recordingTimer) {
            window.clearInterval(recordingTimer);
            recordingTimer = null;
        }
    }
}

function stopAudioRecording() {
    if (!mediaRecorder || !isRecordingAudio.value) return;
    isRecordingAudio.value = false;
    mediaRecorder.stop();
    if (recordingTimer) {
        window.clearInterval(recordingTimer);
        recordingTimer = null;
    }
}

function useRecordedAudio() {
    if (!recordedAudioFile.value) return;
    form.attachments = [...(form.attachments ?? []), recordedAudioFile.value].slice(0, 5);
    clearRecordedAudio();
}

function emitTyping() {
    if (!props.conversation || !teamId.value || !authUser.value) return;
    const now = Date.now();
    if (now - lastTypingWhisperAt < 1500) return;
    lastTypingWhisperAt = now;

    const echo = getEcho();
    if (!echo) return;
    echo.private(`team.${teamId.value}.inbox`).whisper('typing', {
        user_id: authUser.value.id,
        name: authUser.value.name,
        conversation_id: props.conversation.id,
    });
}

const typingLabel = computed(() => {
    if (!props.conversation) return null;
    const names = Object.values(typingUsers.value)
        .filter((entry) => entry.conversationId === props.conversation?.id && entry.name)
        .map((entry) => entry.name);
    if (names.length === 0) return null;
    return names.length === 1 ? `${names[0]} is typing...` : `${names.join(', ')} are typing...`;
});

function saveMeta() {
    if (!props.conversation || !slug.value) return;
    metaForm.patch(`/${slug.value}/messaging/conversations/${props.conversation.id}`, { preserveScroll: true });
}

function formatTime(value?: string | null) {
    if (!value) return '';
    const date = new Date(value);
    if (Number.isNaN(date.getTime())) return '';
    return date.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
}

function platformLabel(type?: string | null) {
    return {
        facebook_page: 'Facebook',
        instagram: 'Instagram',
        whatsapp: 'WhatsApp',
        x_dm: 'X',
    }[type ?? ''] ?? type ?? 'Channel';
}



let inboxChannel: any = null;

onMounted(() => {
    const echo = getEcho();
    if (!echo || !teamId.value) return;

    inboxChannel = echo.private(`team.${teamId.value}.inbox`);
    inboxChannel.listen('.messaging.message.received', (payload: { message_id?: number; direction?: string }) => {
        if (payload?.direction === 'inbound' && typeof payload?.message_id === 'number' && payload.message_id > (lastInboundMessageId.value ?? 0)) {
            lastInboundMessageId.value = payload.message_id;
            playChatSound();
        }
        router.reload({ only: ['conversations', 'conversation', 'messaging'] });
    });
    inboxChannel.listenForWhisper('typing', (payload: { user_id?: number; name?: string; conversation_id?: number }) => {
        if (!payload?.user_id || !payload?.name || !payload?.conversation_id) return;
        if (payload.user_id === authUser.value?.id) return;

        const existing = typingUsers.value[payload.user_id];
        if (existing?.timeout) window.clearTimeout(existing.timeout);

        const timeout = window.setTimeout(() => {
            const { [payload.user_id as number]: _, ...rest } = typingUsers.value;
            typingUsers.value = rest;
        }, 2500);

        typingUsers.value = {
            ...typingUsers.value,
            [payload.user_id]: { name: payload.name, conversationId: payload.conversation_id, timeout },
        };
    });
});

onBeforeUnmount(() => {
    Object.values(typingUsers.value).forEach((entry) => window.clearTimeout(entry.timeout));
    if (inboxChannel) {
        inboxChannel.stopListening('.messaging.message.received');
        inboxChannel.stopListeningForWhisper('typing');
        inboxChannel = null;
    }
    if (mediaRecorder && isRecordingAudio.value) {
        mediaRecorder.stop();
    }
    mediaStream?.getTracks().forEach((track) => track.stop());
    if (recordingTimer) window.clearInterval(recordingTimer);
    if (recordedAudioUrl.value) URL.revokeObjectURL(recordedAudioUrl.value);
});
</script>

<template>
    <Head title="Inbox" />
    <div class="flex h-full flex-1 flex-col gap-4 overflow-auto p-4 sm:p-6">
            <div class="mb-4 flex items-center justify-between">
                <h1 class="text-2xl font-semibold">Inbox</h1>
                <Link v-if="canManageMessaging" :href="`/${slug}/messaging/channels`" class="text-sm underline">Channels</Link>
            </div>
            <div class="grid gap-4 xl:grid-cols-12 xl:h-[calc(100dvh-11rem)]">
                <div class="overflow-y-auto rounded-lg border bg-card xl:col-span-3 xl:min-h-0">
                    <div v-if="conversations.length === 0" class="p-4 text-sm text-muted-foreground">No conversations yet.</div>
                    <Link
                        v-for="c in conversations"
                        :key="c.id"
                        :href="`/${slug}/messaging/inbox?conversation=${c.id}`"
                        class="block border-b p-4 hover:bg-muted/40"
                        :class="{ 'bg-muted/40': conversation?.id === c.id }"
                    >
                        <div class="flex items-center justify-between gap-2">
                            <div class="truncate font-medium">{{ c.contact_name || c.contact_handle || 'Unknown contact' }}</div>
                            <div v-if="c.unread_count" class="shrink-0 rounded bg-primary px-2 py-0.5 text-xs text-primary-foreground">{{ c.unread_count }}</div>
                        </div>
                        <div class="flex items-center gap-1 truncate text-xs text-muted-foreground">
                            <PlatformIcon :type="c.channel?.type" class="h-3.5 w-3.5 shrink-0" />
                            <span class="truncate">{{ platformLabel(c.channel?.type) }} · {{ c.channel?.name }} · {{ c.status }}</span>
                        </div>
                        <div class="mt-1 truncate text-sm text-muted-foreground">{{ c.last_message_preview }}</div>
                    </Link>
                </div>
                <div class="flex flex-col overflow-hidden rounded-lg border bg-card xl:min-h-0" :class="detailsOpen ? 'xl:col-span-6' : 'xl:col-span-9'">
                    <div v-if="!conversation" class="p-6 text-sm text-muted-foreground">Select a conversation.</div>
                    <template v-else>
                        <div class="border-b p-4 space-y-3">
                            <div class="flex items-start justify-between gap-3">
                                <div>
                                    <div class="font-medium">{{ conversation.contact_name || conversation.contact_handle || 'Unknown contact' }}</div>
                                    <div class="flex items-center gap-1 text-xs text-muted-foreground">
                                        <PlatformIcon :type="conversation.channel?.type" class="h-3.5 w-3.5 shrink-0" />
                                        <span>{{ platformLabel(conversation.channel?.type) }} · {{ conversation.channel?.name }} · {{ conversation.contact_handle }}</span>
                                    </div>
                                </div>
                                <button type="button" class="inline-flex items-center gap-1 rounded-md border px-2 py-1 text-xs hover:bg-muted" :class="detailsOpen ? 'bg-muted' : ''" @click="toggleDetails">
                                    <Info class="h-3.5 w-3.5" />
                                    Details
                                </button>
                            </div>
                            <div class="flex flex-wrap gap-2">
                                <select v-model="metaForm.status" class="rounded-md border bg-background px-2 py-1 text-xs">
                                    <option v-for="s in statuses" :key="s.value" :value="s.value">{{ s.label }}</option>
                                </select>
                                <select v-model="metaForm.assigned_to_user_id" class="rounded-md border bg-background px-2 py-1 text-xs">
                                    <option :value="null">Unassigned</option>
                                    <option v-for="m in members" :key="m.id" :value="m.id">{{ m.name }}</option>
                                </select>
                                <input v-model.number="metaForm.crm_record_id" type="number" min="1" placeholder="CRM record ID" class="w-36 rounded-md border bg-background px-2 py-1 text-xs" />
                                <button type="button" class="rounded-md border px-2 py-1 text-xs" @click="saveMeta" :disabled="metaForm.processing">Save</button>
                            </div>
                            <div v-if="conversation.crm_record" class="text-xs text-muted-foreground">
                                CRM: {{ conversation.crm_record.title || `Record #${conversation.crm_record.id}` }}
                            </div>
                        </div>
                        <div ref="messagesContainer" class="min-h-0 flex-1 space-y-2 overflow-y-auto bg-muted/20 p-4">
                            <div
                                v-for="m in conversation.messages || []"
                                :key="m.id"
                                class="flex"
                                :class="m.direction === 'outbound' ? 'justify-end' : 'justify-start'"
                            >
                                <div
                                    class="max-w-[78%] rounded-2xl px-3 py-2 text-sm shadow-sm"
                                    :class="m.direction === 'outbound'
                                        ? 'rounded-br-md bg-primary text-primary-foreground'
                                        : 'rounded-bl-md border bg-background text-foreground'"
                                >
                                    <div v-if="editingMessageId === m.id" class="space-y-2">
                                        <textarea v-model="editForm.body" class="min-h-20 w-full rounded-md border bg-background px-2 py-1 text-sm text-foreground" />
                                        <div class="flex justify-end gap-2">
                                            <button type="button" class="text-xs underline opacity-80" @click="cancelEdit">Cancel</button>
                                            <button type="button" class="text-xs underline opacity-80" :disabled="editForm.processing" @click="saveEdit(m.id)">Save</button>
                                        </div>
                                    </div>
                                    <div v-else-if="m.body" class="whitespace-pre-wrap break-words leading-relaxed">{{ m.body }}</div>
                                    <div v-if="m.attachments?.length" class="mt-2 space-y-2">
                                        <div v-for="a in m.attachments" :key="a.id">
                                            <button
                                                v-if="a.public_url && ((a.mime_type || '').startsWith('image/') || a.type === 'image')"
                                                type="button"
                                                class="block overflow-hidden rounded-xl"
                                                @click="previewImage = a.public_url || null"
                                            >
                                                <img :src="a.public_url" alt="Attachment" class="max-h-64 w-full object-cover cursor-zoom-in" />
                                            </button>
                                            <video
                                                v-else-if="a.public_url && ((a.mime_type || '').startsWith('video/') || a.type === 'video')"
                                                :src="a.public_url"
                                                controls
                                                class="max-h-64 w-full rounded-xl"
                                            />
                                            <AudioMessage
                                                v-else-if="a.public_url && ((a.mime_type || '').startsWith('audio/') || a.type === 'audio')"
                                                :src="a.public_url"
                                            />
                                            <a
                                                v-else-if="a.public_url || a.url"
                                                :href="a.public_url || a.url || '#'"
                                                target="_blank"
                                                rel="noopener"
                                                class="mt-1 block text-xs underline opacity-80"
                                            >
                                                {{ a.type || 'Attachment' }}
                                            </a>
                                        </div>
                                    </div>
                                    <div
                                        class="mt-1 flex items-center justify-end gap-2 text-[11px]"
                                        :class="m.direction === 'outbound' ? 'text-primary-foreground/70' : 'text-muted-foreground'"
                                    >
                                        <div v-if="canManageMessage(m) && editingMessageId !== m.id" class="flex items-center gap-2">
                                            <button type="button" class="underline opacity-80 hover:opacity-100" @click="startEdit(m)">Edit</button>
                                            <button type="button" class="underline opacity-80 hover:opacity-100" @click="confirmDeleteMessage(m.id)">Delete</button>
                                        </div>
                                        <span>{{ formatTime(m.sent_at || m.created_at) }}</span>
                                        <template v-if="m.direction === 'outbound'">
                                            <Clock v-if="m.status === 'pending'" class="h-3.5 w-3.5" />
                                            <AlertCircle v-else-if="m.status === 'failed'" class="h-3.5 w-3.5 text-red-300" />
                                            <Check v-else-if="m.status === 'sent'" class="h-3.5 w-3.5" />
                                            <CheckCheck v-else-if="m.status === 'delivered'" class="h-3.5 w-3.5" />
                                            <CheckCheck v-else-if="m.status === 'read'" class="h-3.5 w-3.5 text-sky-300" />
                                        </template>
                                    </div>
                                </div>

                            </div>
                        </div>
                        <form class="border-t p-4" @submit.prevent="send">
                            <div v-if="typingLabel" class="mb-2 text-xs text-muted-foreground animate-pulse">{{ typingLabel }}</div>
                            <div v-if="isRecordingAudio" class="mb-2 inline-flex items-center gap-2 rounded-md border border-red-200 bg-red-50 px-3 py-2 text-xs text-red-600">
                                <span class="h-2 w-2 animate-pulse rounded-full bg-red-500"></span>
                                Recording audio... {{ Math.floor(recordingSeconds / 60) }}:{{ String(recordingSeconds % 60).padStart(2, '0') }}
                            </div>

                            <div v-if="form.attachments?.length" class="mb-2 flex flex-wrap gap-2">
                                <div v-for="(file, index) in form.attachments" :key="`${file.name}-${index}`" class="flex items-center gap-2 rounded-md border bg-muted/40 px-2 py-1 text-xs">
                                    <span class="max-w-48 truncate">{{ file.name }}</span>
                                    <button type="button" class="text-muted-foreground hover:text-foreground" @click="removeAttachment(index)">
                                        <X class="h-3.5 w-3.5" />
                                    </button>
                                </div>
                            </div>

                            <div v-if="recordedAudioUrl" class="mb-2 space-y-2 rounded-md border bg-muted/20 p-2">
                                <div class="text-xs text-muted-foreground">Recorded audio</div>
                                <AudioMessage :src="recordedAudioUrl" />
                                <div class="flex gap-2">
                                    <button type="button" class="rounded-md border px-2 py-1 text-xs" @click="useRecordedAudio">Attach audio</button>
                                    <button type="button" class="rounded-md border px-2 py-1 text-xs" @click="clearRecordedAudio">Discard</button>
                                </div>
                            </div>

                            <div v-if="showEmojiPicker" class="mb-2 rounded-md border bg-card p-2">
                                <div class="flex flex-wrap gap-1">
                                    <button
                                        v-for="emoji in emojis"
                                        :key="emoji"
                                        type="button"
                                        class="rounded p-1 text-lg hover:bg-muted"
                                        @click="addEmoji(emoji)"
                                    >
                                        {{ emoji }}
                                    </button>
                                </div>
                            </div>

                            <textarea
                                v-model="form.body"
                                class="min-h-24 w-full rounded-md border bg-background p-3 text-sm"
                                placeholder="Write a reply..."
                                @input="emitTyping"
                            />
                            <input ref="fileInput" type="file" class="hidden" multiple accept="image/*,video/*,audio/*,.pdf" @change="onFilesSelected" />
                            <div class="mt-2 flex items-center justify-between gap-2">
                                <div class="flex items-center gap-1">
                                    <button type="button" class="rounded-md border p-2 text-muted-foreground hover:bg-muted hover:text-foreground" @click="showEmojiPicker = !showEmojiPicker" title="Emoji">
                                        <Smile class="h-4 w-4" />
                                    </button>
                                    <button type="button" class="rounded-md border p-2 text-muted-foreground hover:bg-muted hover:text-foreground" @click="pickFiles" title="Attach file">
                                        <Paperclip class="h-4 w-4" />
                                    </button>
                                    <button
                                        type="button"
                                        class="rounded-md border p-2 hover:bg-muted"
                                        :class="isRecordingAudio ? 'border-red-300 text-red-500' : 'text-muted-foreground hover:text-foreground'"
                                        @click="isRecordingAudio ? stopAudioRecording() : startAudioRecording()"
                                        :title="isRecordingAudio ? 'Stop recording' : 'Record audio'"
                                    >
                                        <Square v-if="isRecordingAudio" class="h-4 w-4" />
                                        <Mic v-else class="h-4 w-4" />
                                    </button>
                                </div>
                                <button type="submit" class="rounded-md bg-primary px-4 py-2 text-sm text-primary-foreground" :disabled="form.processing">Send</button>
                            </div>
                        </form>
                    </template>
                </div>

                <div v-if="detailsOpen" class="flex flex-col overflow-hidden rounded-lg border bg-card xl:col-span-3 xl:min-h-0">
                    <div class="flex items-start justify-between gap-3 border-b p-4">
                        <div>
                            <div class="font-medium">Contact details</div>
                            <p class="text-xs text-muted-foreground">Conversation, CRM and call summary.</p>
                        </div>
                        <button type="button" class="rounded-md border p-1.5 text-muted-foreground hover:bg-muted hover:text-foreground" @click="detailsOpen = false; details = null">
                            <X class="h-4 w-4" />
                        </button>
                    </div>
                    <div class="min-h-0 flex-1 overflow-y-auto p-4 space-y-4">
                        <div v-if="detailsLoading" class="text-sm text-muted-foreground">Loading...</div>
                        <template v-else-if="details">
                            <div class="space-y-1">
                                <div class="text-sm font-medium">Contact</div>
                                <div class="text-sm">{{ details.conversation?.contact_name || 'Unknown contact' }}</div>
                                <div class="text-xs text-muted-foreground">Handle: {{ details.conversation?.contact_handle || '—' }}</div>
                                <div class="text-xs text-muted-foreground">External ID: {{ details.conversation?.contact_external_id || '—' }}</div>
                                <div class="text-xs text-muted-foreground">Channel: {{ details.conversation?.channel?.name || '—' }} ({{ details.conversation?.channel?.provider || '—' }})</div>
                            </div>

                            <div class="space-y-2">
                                <div class="text-sm font-medium">CRM</div>
                                <div v-if="details.crm" class="rounded-md border p-3 space-y-2">
                                    <div class="text-sm font-medium">{{ details.crm.title || `Record #${details.crm.id}` }}</div>
                                    <div class="text-xs text-muted-foreground">{{ details.crm.object || 'CRM record' }}</div>
                                    <div v-if="details.crm.values?.length" class="space-y-1">
                                        <div v-for="(item, index) in details.crm.values" :key="index" class="text-xs">
                                            <span class="text-muted-foreground">{{ item.label }}:</span> <span>{{ String(item.value) }}</span>
                                        </div>
                                    </div>
                                    <div v-else class="text-xs text-muted-foreground">No field values.</div>
                                </div>
                                <div v-else class="text-sm text-muted-foreground">No linked CRM record.</div>
                            </div>

                            <div class="space-y-2">
                                <div class="text-sm font-medium">Calls</div>
                                <div class="grid grid-cols-3 gap-2">
                                    <div class="rounded-md border p-3">
                                        <div class="text-xs text-muted-foreground">Total</div>
                                        <div class="text-lg font-semibold">{{ details.calls?.total ?? 0 }}</div>
                                    </div>
                                    <div class="rounded-md border p-3">
                                        <div class="text-xs text-muted-foreground">Answered</div>
                                        <div class="text-lg font-semibold">{{ details.calls?.answered ?? 0 }}</div>
                                    </div>
                                    <div class="rounded-md border p-3">
                                        <div class="text-xs text-muted-foreground">Last</div>
                                        <div class="text-sm font-medium">{{ details.calls?.last?.status || '—' }}</div>
                                    </div>
                                </div>
                                <div v-if="details.calls?.last" class="rounded-md border p-3 text-xs text-muted-foreground space-y-1">
                                    <div>Direction: {{ details.calls.last.direction || '—' }}</div>
                                    <div>Started: {{ details.calls.last.started_at || '—' }}</div>
                                    <div>Duration: {{ details.calls.last.duration_seconds ?? 0 }}s</div>
                                    <div>From: {{ details.calls.last.caller || '—' }}</div>
                                    <div>To: {{ details.calls.last.callee || '—' }}</div>
                                </div>
                                <div v-else class="text-sm text-muted-foreground">No matching calls found.</div>
                            </div>
                        </template>
                    </div>
                </div>
            </div>
    </div>

    <Dialog :open="!!previewImage" @update:open="(open) => { if (!open) previewImage = null; }">
        <DialogContent class="max-w-5xl p-2 sm:p-4">
            <DialogTitle class="sr-only">Image preview</DialogTitle>
            <img v-if="previewImage" :src="previewImage" alt="Attachment preview" class="max-h-[85vh] w-full rounded-md object-contain" />
        </DialogContent>
    </Dialog>

    <Dialog :open="pendingDeleteMessageId !== null" @update:open="(open) => { if (!open) pendingDeleteMessageId = null; }">
        <DialogContent class="max-w-md">
            <DialogTitle>Delete message</DialogTitle>
            <p class="text-sm text-muted-foreground">This will remove the message from this inbox. It will not delete it on Facebook/Instagram.</p>
            <div class="mt-4 flex justify-end gap-2">
                <button type="button" class="rounded-md border px-3 py-2 text-sm" @click="pendingDeleteMessageId = null">Cancel</button>
                <button type="button" class="rounded-md bg-destructive px-3 py-2 text-sm text-destructive-foreground" @click="deleteMessage">Delete</button>
            </div>
        </DialogContent>
    </Dialog>
</template>
