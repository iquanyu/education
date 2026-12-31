<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import {
    AlertTriangle,
    Bell,
    BookOpen,
    Building2,
    CalendarCheck,
    CalendarDays,
    CheckSquare,
    CreditCard,
    DoorOpen,
    GraduationCap,
    HeartPulse,
    Landmark,
    LayoutGrid,
    Lightbulb,
    MapPin,
    ScrollText,
    Settings,
    Trash2,
    TrendingUp,
    UserCheck,
    Users,
    Wallet,
} from '@lucide/vue';
import { computed } from 'vue';
import AppLogo from '@/components/AppLogo.vue';
import NavFooter from '@/components/NavFooter.vue';
import NavMain from '@/components/NavMain.vue';
import NavUser from '@/components/NavUser.vue';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { dashboard } from '@/routes';
import type { NavItem } from '@/types';

const page = usePage();
const role = computed(
    () => (page.props.auth.user?.role as string | undefined) ?? '',
);
const canManageOperations = computed(
    () => role.value === 'admin' || role.value === 'staff',
);

const mainNavItems = computed<NavItem[]>(() => [
    {
        title: '仪表盘',
        href: dashboard(),
        icon: LayoutGrid,
    },
    {
        title: '通知中心',
        href: '/admin/notifications',
        icon: Bell,
    },
    ...(canManageOperations.value
        ? [
              {
                  title: '基础数据',
                  href: '#',
                  icon: Building2,
                  children: [
                      {
                          title: '学校管理',
                          href: '/admin/schools',
                          icon: Building2,
                      },
                      {
                          title: '小区管理',
                          href: '/admin/communities',
                          icon: MapPin,
                      },
                      {
                          title: '教室管理',
                          href: '/admin/classrooms',
                          icon: DoorOpen,
                      },
                  ],
              } satisfies NavItem,
          ]
        : []),
    {
        title: '学员管理',
        href: '/admin/students',
        icon: Users,
    },
    {
        title: '课程管理',
        href: '/admin/courses',
        icon: BookOpen,
    },
    {
        title: '班级管理',
        href: '/admin/classes',
        icon: CalendarDays,
    },
    {
        title: '教学日历',
        href: '/admin/attendance',
        icon: CalendarCheck,
    },
    {
        title: '考试管理',
        href: '/admin/exams',
        icon: GraduationCap,
    },
    {
        title: '待办中心',
        href: '/admin/todos',
        icon: CheckSquare,
    },
    ...(canManageOperations.value
        ? [
              {
                  title: '缴费记录',
                  href: '/admin/billing/payments',
                  icon: CreditCard,
              },
              {
                  title: '欠费名单',
                  href: '/admin/billing/overdue',
                  icon: AlertTriangle,
              },
              {
                  title: '财务管理',
                  href: '#',
                  icon: Landmark,
                  children: [
                      {
                          title: '财务对账',
                          href: '/admin/billing/reconciliations',
                          icon: Landmark,
                      },
                      {
                          title: '收费日报',
                          href: '/admin/billing/cash-daily',
                          icon: Wallet,
                      },
                      {
                          title: '财务报表',
                          href: '/admin/billing/financial-reports',
                          icon: TrendingUp,
                      },
                  ],
              } satisfies NavItem,
              {
                  title: '教师管理',
                  href: '/admin/teachers',
                  icon: UserCheck,
              } satisfies NavItem,
              {
                  title: '运营管理',
                  href: '#',
                  icon: Settings,
                  children: [
                      {
                          title: '学员健康度',
                          href: '/admin/student-health',
                          icon: HeartPulse,
                      },
                      {
                          title: '学员洞察',
                          href: '/admin/insights',
                          icon: Lightbulb,
                      },
                      {
                          title: '回收站',
                          href: '/admin/recycle-bin',
                          icon: Trash2,
                      },
                      {
                          title: '操作日志',
                          href: '/admin/operation-logs',
                          icon: ScrollText,
                      },
                      {
                          title: '参数中心',
                          href: '/admin/system-settings',
                          icon: Settings,
                      },
                  ],
              } satisfies NavItem,
          ]
        : []),
]);

const footerNavItems: NavItem[] = [];
</script>

<template>
    <Sidebar collapsible="icon" variant="inset">
        <SidebarHeader>
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton size="lg" as-child>
                        <Link :href="dashboard()">
                            <AppLogo />
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
        </SidebarHeader>

        <SidebarContent>
            <NavMain :items="mainNavItems" />
        </SidebarContent>

        <SidebarFooter>
            <NavFooter :items="footerNavItems" />
            <NavUser />
        </SidebarFooter>
    </Sidebar>
    <slot />
</template>
