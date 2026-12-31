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
    LayoutGrid,
    Lightbulb,
    Landmark,
    MapPin,
    ScrollText,
    Settings,
    Trash2,
    TrendingUp,
    UserCheck,
    Users,
    Wallet,
} from '@lucide/vue';
import type { LucideIcon } from '@lucide/vue';
import { dashboard } from '@/routes';
import type { NavItem } from '@/types';

export type NavGroup = {
    title: string;
    items: NavItem[];
    /** 折叠组（低频入口）：默认收起，当前路由命中组内入口时自动展开 */
    collapsible?: boolean;
    /** 折叠组触发按钮的图标（图标轨道模式也依赖它） */
    icon?: LucideIcon;
};

/**
 * 侧边栏分组导航：高频组（工作台/教学/财务）扁平常开，低频组（基础数据/运营）默认折叠。
 * 供 AppSidebar 与 CommandPalette 共用。
 */
export const navigationGroups = (canManageOperations: boolean): NavGroup[] => [
    {
        title: '工作台',
        items: [
            { title: '仪表盘', href: dashboard(), icon: LayoutGrid },
            { title: '待办中心', href: '/admin/todos', icon: CheckSquare },
            { title: '通知中心', href: '/admin/notifications', icon: Bell },
        ],
    },
    {
        title: '教学',
        items: [
            { title: '学员管理', href: '/admin/students', icon: Users },
            { title: '课程管理', href: '/admin/courses', icon: BookOpen },
            { title: '班级管理', href: '/admin/classes', icon: CalendarDays },
            {
                title: '教学日历',
                href: '/admin/attendance',
                icon: CalendarCheck,
            },
            { title: '考试管理', href: '/admin/exams', icon: GraduationCap },
        ],
    },
    ...(canManageOperations
        ? ([
              {
                  title: '财务',
                  items: [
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
              },
              {
                  title: '基础数据',
                  collapsible: true,
                  icon: Building2,
                  items: [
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
                      {
                          title: '教师管理',
                          href: '/admin/teachers',
                          icon: UserCheck,
                      },
                  ],
              },
              {
                  title: '运营',
                  collapsible: true,
                  icon: Settings,
                  items: [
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
              },
          ] satisfies NavGroup[])
        : []),
];
