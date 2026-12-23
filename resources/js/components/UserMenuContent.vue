<script setup lang="ts">
import { locale, t } from '@/lib/i18n';
import { Link, router } from '@inertiajs/vue3';
import { Languages, LogOut, Settings } from '@lucide/vue';
import { useAgentQueue } from '@/composables/useAgentQueue';
import { useWebRTC } from '@/composables/useWebRTC';
import {
    DropdownMenuGroup,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
} from '@/components/ui/dropdown-menu';
import UserInfo from '@/components/UserInfo.vue';
import { logout } from '@/routes';
import { edit, locale as localeRoute } from '@/routes/profile';
import type { User } from '@/types';

type Props = {
    user: User;
};

/** Switch French ↔ English; the page reloads in the new language. */
function toggleLocale(): void {
    router.put(
        localeRoute().url,
        { locale: locale.value === 'fr' ? 'en' : 'fr' },
        { preserveScroll: true, preserveState: false },
    );
}

const handleLogout = () => {
    try {
        const { leaveQueues } = useAgentQueue();
        const { disconnect } = useWebRTC();
        leaveQueues();
        disconnect();
    } catch {
        // Best effort: logout should still proceed.
    }

    router.flushAll();
};

defineProps<Props>();
</script>

<template>
    <DropdownMenuLabel class="p-0 font-normal">
        <div class="flex items-center gap-2 px-1 py-1.5 text-left text-sm">
            <UserInfo :user="user" :show-email="true" />
        </div>
    </DropdownMenuLabel>
    <DropdownMenuSeparator />
    <DropdownMenuGroup>
        <DropdownMenuItem :as-child="true">
            <Link class="block w-full cursor-pointer" :href="edit()" prefetch>
                <Settings class="mr-2 h-4 w-4" />
                {{ t('Paramètres') }}
            </Link>
        </DropdownMenuItem>
        <DropdownMenuItem class="cursor-pointer" @select="toggleLocale">
            <Languages class="mr-2 h-4 w-4" />
            {{ locale === 'fr' ? 'English' : t('Français') }}
        </DropdownMenuItem>
    </DropdownMenuGroup>
    <DropdownMenuSeparator />
    <DropdownMenuItem :as-child="true">
        <Link
            class="block w-full cursor-pointer"
            :href="logout()"
            @click="handleLogout"
            as="button"
            data-test="logout-button"
        >
            <LogOut class="mr-2 h-4 w-4" />
            {{ t('Se déconnecter') }}
        </Link>
    </DropdownMenuItem>
</template>
