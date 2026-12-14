<script setup lang="ts">
import { computed, onBeforeUnmount } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import {
    Activity,
    CalendarDays,
    ChevronRight,
    ClipboardList,
    Database,
    LifeBuoy,
    ServerCog,
    LayoutGrid,
    Megaphone,
    Timeline,
    Video,
} from '@lucide/vue';
import * as lucideIcons from '@lucide/vue';

import AppLogo from '@/components/AppLogo.vue';
import NavFooter from '@/components/NavFooter.vue';
import NavMain from '@/components/NavMain.vue';
import NavUser from '@/components/NavUser.vue';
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
    useSidebar,
} from '@/components/ui/sidebar';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import { useCurrentUrl } from '@/composables/useCurrentUrl';

import { calls, dashboard, monitoring } from '@/routes';
import { index as help } from '@/routes/help';
import { platform } from '@/routes/admin';
import { index as agentLogs } from '@/routes/agent-logs';
import { index as campaigns, workspace } from '@/routes/campaigns';
import { index as meetings } from '@/routes/meetings';
import type { NavItem } from '@/types';

const page = usePage();
const { isCallCenter } = useTeamMode();

/*
 * On a phone the sidebar is a drawer over the page: close it once a link
 * opened another page (the layout stays mounted, so it would stay open).
 * Same-page reloads (polling, forms) leave it as it is.
 */
const { isMobile, setOpenMobile } = useSidebar();
const { isCurrentUrl } = useCurrentUrl();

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

const callsUrl = computed(() =>
    page.props.currentTeam ? calls(page.props.currentTeam.slug).url : '/',
);

const crmUrl = computed(() =>
    page.props.currentTeam ? `/${page.props.currentTeam.slug}/crm` : '/',
);

const monitoringUrl = computed(() =>
    page.props.currentTeam ? monitoring(page.props.currentTeam.slug).url : '/',
);

const agentLogsUrl = computed(() =>
    page.props.currentTeam ? agentLogs(page.props.currentTeam.slug).url : '/',
);

const meetingsUrl = computed(() =>
    page.props.currentTeam ? meetings(page.props.currentTeam.slug).url : '/',
);

const canSuperviseCampaigns = computed(
    () =>
        !!page.props.currentTeam &&
        ['owner', 'admin', 'supervisor'].includes(
            page.props.currentTeam.role ?? '',
        ),
);

const campaignsUrl = computed(() => {
    const slug = page.props.currentTeam?.slug;

    if (!slug) {
        return '/';
    }

    return canSuperviseCampaigns.value
        ? campaigns(slug).url
        : workspace(slug).url;
});

const mainNavItems = computed<NavItem[]>(() => [
    {
        title: t('Tableau de bord'),
        href: dashboardUrl.value,
        icon: LayoutGrid,
        tour: 'nav-dashboard',
    },
    {
        title: t('Historique'),
        href: callsUrl.value,
        icon: Timeline,
        tour: 'nav-calls',
    },

    ...(isCallCenter.value &&
    page.props.billing?.features?.monitoring !== false &&
    page.props.currentTeam &&
    ['owner', 'admin', 'supervisor'].includes(page.props.currentTeam.role ?? '')
        ? [
              {
                  title: t('Supervision'),
                  href: monitoringUrl.value,
                  icon: Activity,
                  tour: 'nav-monitoring',
              },
              {
                  title: t('Journal des agents'),
                  href: agentLogsUrl.value,
                  icon: ClipboardList,
                  tour: 'nav-agent-logs',
              },
          ]
        : []),
    // Agents always see it: inbound callback requests land in their workspace.
    ...(isCallCenter.value && page.props.currentTeam
        ? [
              {
                  title: t('Campagnes'),
                  href: campaignsUrl.value,
                  icon: Megaphone,
                  tour: 'nav-campaigns',
              },
          ]
        : []),
    ...(page.props.currentTeam
        ? [
              {
                  title: t('Planning'),
                  href: `/${page.props.currentTeam.slug}/planning`,
                  icon: CalendarDays,
                  tour: 'nav-planning',
              },
              {
                  title: t('Réunions'),
                  href: meetingsUrl.value,
                  icon: Video,
                  tour: 'nav-meetings',
              },
          ]
        : []),
    { title: t('Aide'), href: help().url, icon: LifeBuoy, tour: 'nav-help' },
    // Platform operators only (php artisan platform:admin).
    ...(page.props.auth.user?.is_platform_admin
        ? [{ title: t('Plateforme'), href: platform().url, icon: ServerCog }]
        : []),
]);

const showCrm = computed(() =>
    !!page.props.currentTeam &&
    (page.props.currentTeam.crmEnabled !== false || ['owner', 'admin'].includes(page.props.currentTeam.role ?? '')) &&
    ['owner', 'admin', 'supervisor', 'member'].includes(page.props.currentTeam.role ?? ''),
);

const crmNavItems = computed<NavItem[]>(() => {
    if (!page.props.currentTeam) return [];
    const slug = page.props.currentTeam.slug;
    const objects = ((page.props as any).crmObjects ?? []) as { id: number; name: string; slug: string; icon?: string | null }[];

    const items: NavItem[] = [
        { title: t('Dashboard'), href: `/${slug}/crm/dashboard`, icon: LayoutGrid },
    ];

    if (objects.length > 0) {
        items.push(...objects.map((object) => ({
            title: object.name,
            href: `/${slug}/crm/${object.slug}`,
            icon: ((object.icon && (lucideIcons as any)[object.icon]) || Database) as any,
        })));
    } else {
        items.push({ title: t('Contacts'), href: `/${slug}/crm`, icon: Database });
    }

    return items;
});

const footerNavItems: NavItem[] = [];
</script>

<template>
    <Sidebar collapsible="icon" variant="floating">
        <SidebarHeader>
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton size="lg" as-child>
                        <Link :href="dashboardUrl">
                            <AppLogo />
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
            <SidebarMenu>
                <SidebarMenuItem data-tour="team-switcher">
                    <TeamSwitcher />
                </SidebarMenuItem>
            </SidebarMenu>
        </SidebarHeader>

        <SidebarContent>
            <NavMain :items="mainNavItems" />
            <SidebarGroup v-if="showCrm" as-child>
                <Collapsible default-open class="group/collapsible">
                    <SidebarGroupLabel as-child>
                        <CollapsibleTrigger
                            class="group/label w-full text-left text-sm text-sidebar-foreground hover:bg-sidebar-accent hover:text-sidebar-accent-foreground [&[data-state=open]>svg]:rotate-90"
                        >
                            {{ t('CRM') }}
                            <ChevronRight class="ml-auto transition-transform group-data-[state=open]/collapsible:rotate-90" />
                        </CollapsibleTrigger>
                    </SidebarGroupLabel>
                    <CollapsibleContent>
                        <SidebarGroupContent>
                            <SidebarMenu>
                                <SidebarMenuItem v-for="item in crmNavItems" :key="item.title">
                                    <SidebarMenuButton as-child :is-active="isCurrentUrl(item.href)" :tooltip="item.title">
                                        <Link :href="item.href" @click="closeOnMobile">
                                            <component :is="item.icon" />
                                            <span>{{ item.title }}</span>
                                        </Link>
                                    </SidebarMenuButton>
                                </SidebarMenuItem>
                            </SidebarMenu>
                        </SidebarGroupContent>
                    </CollapsibleContent>
                </Collapsible>
            </SidebarGroup>
        </SidebarContent>

        <SidebarFooter>
            <NavFooter :items="footerNavItems" />
            <NavUser data-tour="user-menu" />
        </SidebarFooter>
    </Sidebar>
    <slot />
</template>
