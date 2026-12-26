<script setup lang="ts">
import { computed, onBeforeUnmount } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import {
    Activity,
    BadgeCheck,
    CalendarDays,
    ChartColumn,
    ClipboardList,
    Database,
    LayoutGrid,
    LifeBuoy,
    Megaphone,
    MessageSquare,
    ServerCog,
    Timeline,
    Video,
} from '@lucide/vue';
import * as lucideIcons from '@lucide/vue';

import AppLogoIcon from '@/components/AppLogoIcon.vue';
import NavUser from '@/components/NavUser.vue';
import SubscriptionSidebarCard from '@/components/SubscriptionSidebarCard.vue';
import TeamSwitcher from '@/components/TeamSwitcher.vue';
import { useTeamMode } from '@/composables/useTeamMode';
import { t } from '@/lib/i18n';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarGroup,
    SidebarGroupContent,
    SidebarGroupLabel,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    SidebarSeparator,
    useSidebar,
} from '@/components/ui/sidebar';
import { useCurrentUrl } from '@/composables/useCurrentUrl';

import { calls, dashboard, monitoring } from '@/routes';
import { index as help } from '@/routes/help';
import { platform } from '@/routes/admin';
import { index as agentLogs } from '@/routes/agent-logs';
import { index as campaigns, workspace } from '@/routes/campaigns';
import { index as meetings } from '@/routes/meetings';
import type { NavItem } from '@/types';

type NavEntry = NavItem & { badge?: string | number | null };
type NavGroup = { label: string; items: NavEntry[] };

const page = usePage();
const { isCallCenter } = useTeamMode();
const { isMobile, setOpenMobile } = useSidebar();
const { isCurrentUrl } = useCurrentUrl();

const messagingUnread = computed(() => {
    const value = (page.props.messaging as { unread?: number } | undefined)?.unread;
    return typeof value === 'number' && value > 0 ? value : null;
});

const canViewMessaging = computed(() => {
    const allowed = Boolean((page.props.can as { viewMessaging?: boolean } | undefined)?.viewMessaging);
    const planAllows = (page.props.billing as any)?.features?.messaging ?? true;
    return allowed && planAllows;
});



function closeOnMobile(): void {
    if (isMobile.value) {
        setOpenMobile(false);
    }
}

let currentPath = typeof window !== 'undefined' ? window.location.pathname : '';
const stopListening = router.on('navigate', () => {
    const path = window.location.pathname;
    if (path !== currentPath) {
        currentPath = path;
        if (isMobile.value) {
            setOpenMobile(false);
        }
    }
});
onBeforeUnmount(stopListening);

const dashboardUrl = computed(() =>
    page.props.currentTeam ? dashboard(page.props.currentTeam.slug).url : '/',
);
const slug = computed(() => (page.props.currentTeam as any)?.slug ?? '');

const canSuperviseCampaigns = computed(
    () =>
        !!page.props.currentTeam &&
        ['owner', 'admin', 'supervisor'].includes(page.props.currentTeam.role ?? ''),
);

const campaignsUrl = computed(() => {
    if (!slug.value) return '/';
    return canSuperviseCampaigns.value ? campaigns(slug.value).url : workspace(slug.value).url;
});

const showCrm = computed(() =>
    !!page.props.currentTeam &&
    ((page.props.currentTeam as any).crmEnabled !== false || ['owner', 'admin'].includes((page.props.currentTeam as any).role ?? '')) &&
    ['owner', 'admin', 'supervisor', 'member'].includes((page.props.currentTeam as any).role ?? ''),
);

const crmNavItems = computed<NavEntry[]>(() => {
    if (!page.props.currentTeam) return [];
    const objects = ((page.props as any).crmObjects ?? []) as { id: number; name: string; slug: string; icon?: string | null }[];

    if (objects.length > 0) {
        return objects.map((object) => ({
            title: object.name,
            href: `/${slug.value}/crm/${object.slug}`,
            icon: ((object.icon && (lucideIcons as any)[object.icon]) || Database) as any,
        }));
    }
    return [{ title: t('Contacts'), href: `/${slug.value}/crm`, icon: Database as any }];
});

const groups = computed<NavGroup[]>(() => {
    const result: NavGroup[] = [];
    const team = page.props.currentTeam as any;
    if (!team) {
        result.push({
            label: t('APERÇU'),
            items: [{ title: t('Tableau de bord'), href: dashboardUrl.value, icon: LayoutGrid as any, tour: 'nav-dashboard' }],
        });
        return result;
    }

    result.push({
        label: t('APERÇU'),
        items: [
            { title: t('Tableau de bord'), href: dashboardUrl.value, icon: LayoutGrid as any, tour: 'nav-dashboard' },
        ],
    });

    const comm: NavEntry[] = [];
    if (canViewMessaging.value) {
        comm.push({ title: t('Social'), href: `/${team.slug}/messaging/inbox`, icon: MessageSquare as any, tour: 'nav-messaging', badge: messagingUnread.value });
    }
    comm.push(
        { title: t('Historique'), href: calls(team.slug).url, icon: Timeline as any, tour: 'nav-calls' },
        { title: t('Rapports'), href: `/${team.slug}/reports/calls`, icon: ChartColumn as any, tour: 'nav-reports' },
    );
    if (isCallCenter.value) {
        comm.push({ title: t('Campagnes'), href: campaignsUrl.value, icon: Megaphone as any, tour: 'nav-campaigns' });
    }
    if (isCallCenter.value) {
        comm.push({ title: t('QA'), href: `/${team.slug}/qa/evaluations`, icon: BadgeCheck as any, tour: 'nav-qa' });
    }
    comm.push({ title: t('Réunions'), href: meetings(team.slug).url, icon: Video as any, tour: 'nav-meetings' });
    result.push({ label: t('COMMUNICATION'), items: comm });

    const workforce: NavEntry[] = [];
    if (isCallCenter.value && page.props.billing?.features?.monitoring !== false && ['owner', 'admin', 'supervisor'].includes(team.role ?? '')) {
        workforce.push(
            { title: t('Supervision'), href: monitoring(team.slug).url, icon: Activity as any, tour: 'nav-monitoring' },
            { title: t('Journal des agents'), href: agentLogs(team.slug).url, icon: ClipboardList as any, tour: 'nav-agent-logs' },
        );
    }
    workforce.push({ title: t('Planning'), href: `/${team.slug}/planning`, icon: CalendarDays as any, tour: 'nav-planning' });
    if (workforce.length) {
        result.push({ label: t('ÉQUIPE'), items: workforce });
    }

    if (showCrm.value) {
        result.push({ label: t('CRM'), items: crmNavItems.value });
    }

    const admin: NavEntry[] = [
        { title: t('Aide'), href: help().url, icon: LifeBuoy as any, tour: 'nav-help' },
    ];
    if ((page.props.auth as any)?.user?.is_platform_admin) {
        admin.push({ title: t('Plateforme'), href: platform().url, icon: ServerCog as any });
    }
    result.push({ label: t('GESTION'), items: admin });

    return result;
});


</script>

<template>
    <Sidebar collapsible="icon" variant="sidebar" class="border-sidebar-border/80">
        <SidebarHeader class="gap-3 px-3 pt-3 pb-1">
            <SidebarMenu>
                <SidebarMenuItem>
                    <div class="flex items-center gap-2 px-1 py-1 group-data-[collapsible=icon]:justify-center group-data-[collapsible=icon]:px-0">
                        <Link :href="dashboardUrl" class="flex min-w-0 items-center gap-2.5" @click="closeOnMobile">
                            <div class="flex size-8 shrink-0 items-center justify-center rounded-lg bg-primary text-primary-foreground shadow-sm">
                                <AppLogoIcon class="size-4 fill-current text-primary-foreground" />
                            </div>
                            <span class="truncate text-[15px] font-semibold tracking-tight text-foreground group-data-[collapsible=icon]:hidden">
                                BaroHub
                            </span>
                        </Link>
                    </div>
                </SidebarMenuItem>
            </SidebarMenu>



            <div class="px-1 group-data-[collapsible=icon]:hidden" data-tour="team-switcher">
                <TeamSwitcher class="w-full" />
            </div>

            <div class="px-1 pt-1 group-data-[collapsible=icon]:hidden">
                <SidebarSeparator class="mx-0 bg-sidebar-border/70" />
            </div>
        </SidebarHeader>

        <SidebarContent class="px-2">
            <SidebarGroup v-for="group in groups" :key="group.label" class="px-0 py-1">
                <SidebarGroupLabel class="px-2 pb-1 text-[11px] font-medium tracking-[0.08em] text-muted-foreground/80 uppercase">
                    {{ group.label }}
                </SidebarGroupLabel>
                <SidebarGroupContent>
                    <SidebarMenu class="gap-0.5">
                        <SidebarMenuItem v-for="item in group.items" :key="item.title + item.href">
                            <SidebarMenuButton
                                as-child
                                :is-active="isCurrentUrl(item.href)"
                                :tooltip="item.title"
                                class="h-9 rounded-lg px-2.5 text-[13px] text-sidebar-foreground/90 transition-colors hover:bg-sidebar-accent hover:text-foreground data-[active=true]:bg-sidebar-accent data-[active=true]:font-medium data-[active=true]:text-foreground data-[active=true]:shadow-none"
                            >
                                <Link :href="item.href" :data-tour="item.tour" @click="closeOnMobile">
                                    <component :is="item.icon" class="size-[18px] shrink-0 opacity-80 group-data-[active=true]/menu-button:opacity-100" />
                                    <span class="truncate">{{ item.title }}</span>
                                </Link>
                            </SidebarMenuButton>
                        </SidebarMenuItem>
                    </SidebarMenu>
                </SidebarGroupContent>
            </SidebarGroup>


        </SidebarContent>

        <SidebarFooter class="mt-auto border-t border-sidebar-border/70 p-2 space-y-2">
            <SubscriptionSidebarCard />
            <NavUser data-tour="user-menu" />
        </SidebarFooter>
    </Sidebar>
    <slot />
</template>
