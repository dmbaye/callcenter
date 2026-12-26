<script setup lang="ts">
import { computed, ref, onMounted, onUnmounted, watch } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
import { getEcho } from '@/lib/echo';

import { useAgentQueue } from '@/composables/useAgentQueue';
import { useWebRTC } from '@/composables/useWebRTC';
import AppSidebarLayout from '@/layouts/app/AppSidebarLayout.vue';
import GlobalIncomingCall from '@/components/GlobalIncomingCall.vue';
import CampaignCallListener from '@/components/campaigns/CampaignCallListener.vue';
import AppTour from '@/components/AppTour.vue';
import { useAppTour } from '@/composables/useAppTour';

import type { BreadcrumbItem } from '@/types';

const props = defineProps<{
    breadcrumbs?: BreadcrumbItem[];
}>();

const { callState, disconnect, initSip, rejectCall } = useWebRTC();
const { agentState, joinQueues, leaveQueues } = useAgentQueue();
const page = usePage();

/**
 * Global remote audio element.
 *
 * This must live in this layout rather than Dialer.vue so that
 * remote audio continues working when the user navigates to another page.
 */
const remoteAudio = ref<HTMLAudioElement | null>(null);
const lastMessagingUnread = ref<number | null>(null);
const isNavigating = ref(false);
const chatSound: HTMLAudioElement | null =
    typeof window !== 'undefined' ? new Audio('/sounds/chat.mp3') : null;
let lastChatSoundAt = 0;
let messagingChannelName: string | null = null;
let messagingPollTimer: number | null = null;
let removeRouterStart: (() => void) | null = null;
let removeRouterFinish: (() => void) | null = null;

if (chatSound) {
    chatSound.preload = 'auto';
    chatSound.volume = 0.8;
}

/**
 * Global incoming-call ringtone.
 */
const ringtone: HTMLAudioElement | null =
    typeof window !== 'undefined' ? new Audio('/sounds/ringtone.mp3') : null;

if (ringtone) {
    ringtone.loop = true;
    ringtone.preload = 'auto';
    ringtone.volume = 0.8;
}

if (typeof window !== 'undefined') {
    window.addEventListener('beforeunload', () => {
        ringtone?.pause();
        try {
            disconnect();
        } catch {
            // ignore
        }
    });
}

function playChatSound() {
    const now = Date.now();
    if (now - lastChatSoundAt < 1000) return;
    lastChatSoundAt = now;

    try {
        if (chatSound) {
            chatSound.currentTime = 0;
            void chatSound.play();
        }
    } catch {
        // Ignore autoplay/availability errors.
    }
}

watch(
    () => ((page.props.messaging as { unread?: number } | undefined)?.unread ?? 0),
    (unread) => {
        if (lastMessagingUnread.value === null) {
            lastMessagingUnread.value = unread;
            return;
        }

        if (unread > lastMessagingUnread.value && !isNavigating.value) {
            playChatSound();
        }

        lastMessagingUnread.value = unread;
    },
    { immediate: true },
);

function reloadMessaging() {
    router.reload({ only: ['messaging'] });
}

function subscribeMessagingChannel() {
    const echo = getEcho();
    const teamId = (page.props.currentTeam as { id?: number } | null | undefined)?.id;
    if (!echo || !teamId) return;

    const name = `team.${teamId}.inbox`;
    if (messagingChannelName === name) return;

    if (messagingChannelName) {
        echo.leave(messagingChannelName);
    }

    messagingChannelName = name;
    echo.private(name).listen('.messaging.message.received', () => {
        reloadMessaging();
    });
}

function unsubscribeMessagingChannel() {
    const echo = getEcho();
    if (!echo || !messagingChannelName) return;
    echo.leave(messagingChannelName);
    messagingChannelName = null;
}

watch(
    () => (page.props.currentTeam as { id?: number } | null | undefined)?.id,
    () => {
        subscribeMessagingChannel();
    },
    { immediate: true },
);

/**
 * Attach the WebRTC remote stream to the global audio element.
 */
watch(
    () => callState.remoteStream,
    async (stream) => {
        if (!remoteAudio.value) {
            return;
        }

        if (!stream) {
            remoteAudio.value.srcObject = null;
            return;
        }

        remoteAudio.value.srcObject = stream;

        try {
            await remoteAudio.value.play();
        } catch (error) {
            console.warn('[SIP] Remote audio playback failed:', error);
        }
    },
);

/**
 * Start/stop the ringtone when an incoming call arrives.
 */
watch(
    () => callState.incomingCall,
    async (incoming) => {
        // Ne pas déranger / logged out: don't ring this device.
        if (incoming && (agentState.value === 'dnd' || agentState.value === 'logged_out')) {
            void rejectCall();

            return;
        }

        if (incoming) {
            try {
                if (ringtone) {
                    ringtone.currentTime = 0;
                    await ringtone.play();
                }
            } catch (error) {
                console.warn('[SIP] Ringtone playback failed:', error);
            }

            return;
        }

        if (ringtone) {
            ringtone.pause();
            ringtone.currentTime = 0;
        }
    },
);

watch(
    () => agentState.value,
    (state) => {
        if (state !== 'logged_out' && state !== 'dnd') {
            return;
        }

        if (ringtone) {
            ringtone.pause();
            ringtone.currentTime = 0;
        }

        if (callState.incomingCall) {
            void rejectCall();
        }
    },
);

/**
 * SIP credentials are shared on every page. Re-initialize only when the
 * credential set really changes (team switch, new secret) — comparing by value,
 * because Inertia hands us a fresh object on each navigation and reconnecting
 * would drop an active call.
 */
const credentialsKey = computed(() => {
    const c = page.props.sipCredentials;

    return c ? [c.username, c.password, c.domain, c.wsServer].join('|') : '';
});

watch(
    credentialsKey,
    async (key) => {
        await disconnect();

        const credentials = page.props.sipCredentials;

        if (key && credentials) {
            initSip(credentials);
        }
    },
    { immediate: true },
);

/**
 * Queue presence follows the softphone: join the team queues once SIP is
 * registered (the server keeps an existing pause), leave when it is not.
 */
watch(
    () => callState.registered,
    (registered) => {
        const slug = page.props.currentTeam?.slug;

        if (registered && slug) {
            void joinQueues(slug, page.props.presenceHeartbeat ?? 60);

            return;
        }

        leaveQueues();
    },
);

// Closing or reloading the tab takes the agent out of the queues right away
// (agents:prune-presence is the safety net when this request is lost).
const onPageHide = () => leaveQueues();

// Hard refresh/tab close destroys the WebRTC session; Inertia navigation does not.
const onBeforeUnload = (event: BeforeUnloadEvent) => {
    if (['calling', 'ringing', 'connecting', 'active'].includes(callState.status)) {
        event.preventDefault();
    }
};

/**
 * First visit: the guided tour starts by itself once the page has settled
 * (sidebar and softphone rendered). Closing or finishing it is saved, so it
 * never starts again; the help center can replay it.
 */
const tour = useAppTour();

const startTourIfNew = () => {
    const user = page.props.auth?.user;

    if (user && !user.tour_completed_at && !tour.active.value) {
        tour.start();
    }
};

onMounted(() => {
    removeRouterStart = router.on('start', (event: any) => {
        const only = event?.detail?.visit?.only;
        const messagingOnlyReload = Array.isArray(only) && only.length > 0 && only.every((k: string) => k === 'messaging');
        isNavigating.value = !messagingOnlyReload;
    });
    removeRouterFinish = router.on('finish', () => {
        isNavigating.value = false;
    });
    messagingPollTimer = window.setInterval(() => {
        const teamId = (page.props.currentTeam as { id?: number } | null | undefined)?.id;
        if (teamId) reloadMessaging();
    }, 15000);

    window.addEventListener('pagehide', onPageHide);
    window.addEventListener('beforeunload', onBeforeUnload);
    window.setTimeout(startTourIfNew, 900);
    subscribeMessagingChannel();
});

onUnmounted(() => {
    removeRouterStart?.();
    removeRouterFinish?.();
    removeRouterStart = null;
    removeRouterFinish = null;
    if (messagingPollTimer) {
        window.clearInterval(messagingPollTimer);
        messagingPollTimer = null;
    }

    window.removeEventListener('pagehide', onPageHide);
    window.removeEventListener('beforeunload', onBeforeUnload);
    unsubscribeMessagingChannel();
    leaveQueues();
    disconnect();
});
</script>

<template>
    <AppSidebarLayout :breadcrumbs="props.breadcrumbs">
        <CampaignCallListener />

        <!-- Global incoming-call popup -->
        <GlobalIncomingCall />

        <!-- Current page -->
        <slot />

        <AppTour />

        <!-- Global WebRTC remote audio -->
        <audio ref="remoteAudio" autoplay playsinline class="hidden" />
    </AppSidebarLayout>
</template>
