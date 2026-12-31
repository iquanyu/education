<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import {
    Chart as ChartJS,
    CategoryScale,
    LinearScale,
    PointElement,
    LineElement,
    BarElement,
    Title,
    Tooltip,
    Legend,
    ArcElement,
} from 'chart.js';
import { TrendingUp } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import { Bar, Line, Pie } from 'vue-chartjs';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import type { BreadcrumbItem } from '@/types';

ChartJS.register(
    CategoryScale,
    LinearScale,
    PointElement,
    LineElement,
    BarElement,
    Title,
    Tooltip,
    Legend,
    ArcElement,
);

interface MonthlyRevenue {
    month: string;
    label: string;
    revenue: number;
}

interface PaymentMethodStat {
    method: string;
    method_label: string;
    count: number;
    total: number;
    percentage: number;
}

interface CourseRevenueStat {
    course_id: number;
    course_name: string;
    payment_count: number;
    total_revenue: number;
}

interface RecentPayment {
    id: number;
    student_name: string;
    class_name: string;
    amount: number;
    payment_method: string;
    payment_date: string;
}

interface DailyRevenue {
    date: string;
    label: string;
    revenue: number;
}

const props = defineProps<{
    overview: {
        total_revenue: number;
        total_refunded: number;
        net_revenue: number;
        total_discount: number;
        total_original: number;
        today_revenue: number;
        month_revenue: number;
        total_payments: number;
        today_payments: number;
    };
    monthlyRevenue: MonthlyRevenue[];
    paymentMethodStats: PaymentMethodStat[];
    courseRevenueStats: CourseRevenueStat[];
    recentPayments: RecentPayment[];
    dailyRevenue: DailyRevenue[];
    filters: { date_from?: string | null; date_to?: string | null };
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            { title: '财务报表', href: '/admin/billing/financial-reports' },
        ] satisfies BreadcrumbItem[],
    },
});

const dateFrom = ref(props.filters.date_from || '');
const dateTo = ref(props.filters.date_to || '');

let debounceTimer: ReturnType<typeof setTimeout> | null = null;

watch([dateFrom, dateTo], () => {
    if (debounceTimer) {
        clearTimeout(debounceTimer);
    }

    debounceTimer = setTimeout(() => {
        router.get(
            '/admin/billing/financial-reports',
            {
                date_from: dateFrom.value || undefined,
                date_to: dateTo.value || undefined,
            },
            { preserveState: true, preserveScroll: true },
        );
    }, 300);
});

const periodLabel = computed(() => {
    if (dateFrom.value && dateTo.value) {
        return `${dateFrom.value} 至 ${dateTo.value}`;
    }

    if (dateFrom.value) {
        return `${dateFrom.value} 起`;
    }

    if (dateTo.value) {
        return `截至 ${dateTo.value}`;
    }

    return '全部时间';
});

const formatAmount = (value: number) => value.toFixed(2);

const monthlyRevenueChartData = computed(() => ({
    labels: props.monthlyRevenue.map((item) => item.label),
    datasets: [
        {
            label: '月度收入',
            data: props.monthlyRevenue.map((item) => item.revenue),
            borderColor: 'rgb(59, 130, 246)',
            backgroundColor: 'rgba(59, 130, 246, 0.1)',
            tension: 0.4,
            fill: true,
        },
    ],
}));

const dailyRevenueChartData = computed(() => ({
    labels: props.dailyRevenue.map((item) => item.label),
    datasets: [
        {
            label: '每日收入',
            data: props.dailyRevenue.map((item) => item.revenue),
            backgroundColor: 'rgba(16, 185, 129, 0.6)',
            borderColor: 'rgb(16, 185, 129)',
            borderWidth: 1,
        },
    ],
}));

const paymentMethodChartData = computed(() => ({
    labels: props.paymentMethodStats.map((item) => item.method_label),
    datasets: [
        {
            data: props.paymentMethodStats.map((item) => item.total),
            backgroundColor: [
                'rgba(59, 130, 246, 0.8)',
                'rgba(16, 185, 129, 0.8)',
                'rgba(245, 158, 11, 0.8)',
                'rgba(239, 68, 68, 0.8)',
            ],
            borderWidth: 2,
            borderColor: '#fff',
        },
    ],
}));

const chartOptions = {
    responsive: true,
    maintainAspectRatio: false,
    plugins: {
        legend: {
            display: false,
        },
    },
    scales: {
        y: {
            beginAtZero: true,
        },
    },
};

const pieChartOptions = {
    responsive: true,
    maintainAspectRatio: false,
    plugins: {
        legend: {
            position: 'bottom' as const,
        },
    },
};
</script>

<template>
    <Head title="财务报表" />

    <div class="space-y-6 p-6">
        <div class="flex items-center justify-between">
            <div>
                <h1 class="flex items-center gap-2 text-lg font-semibold">
                    <TrendingUp class="size-5 text-muted-foreground" />
                    财务报表
                </h1>
                <p class="text-sm text-muted-foreground">{{ periodLabel }}</p>
            </div>
            <div class="flex flex-wrap items-center gap-3">
                <Input
                    v-model="dateFrom"
                    type="date"
                    class="w-40"
                    placeholder="开始日期"
                />
                <Input
                    v-model="dateTo"
                    type="date"
                    class="w-40"
                    placeholder="结束日期"
                />
                <Link href="/admin/billing/reconciliations">
                    <Button variant="outline" size="sm">财务对账</Button>
                </Link>
                <Link href="/admin/billing/cash-daily">
                    <Button variant="outline" size="sm">收费日报</Button>
                </Link>
            </div>
        </div>

        <div class="grid grid-cols-2 gap-4 md:grid-cols-4">
            <Card>
                <CardContent class="p-4">
                    <div class="text-xs text-muted-foreground">
                        净收入（本期）
                    </div>
                    <div class="text-xl font-bold tabular-nums">
                        ¥{{ formatAmount(overview.net_revenue) }}
                    </div>
                    <div class="text-xs text-muted-foreground tabular-nums">
                        实收 ¥{{ formatAmount(overview.total_revenue) }} · 退费
                        ¥{{ formatAmount(overview.total_refunded) }}
                    </div>
                </CardContent>
            </Card>
            <Card>
                <CardContent class="p-4">
                    <div class="text-xs text-muted-foreground">今日</div>
                    <div class="text-xl font-bold tabular-nums">
                        ¥{{ formatAmount(overview.today_revenue) }}
                    </div>
                    <div class="text-xs text-muted-foreground">
                        {{ overview.today_payments }} 笔
                    </div>
                </CardContent>
            </Card>
            <Card>
                <CardContent class="p-4">
                    <div class="text-xs text-muted-foreground">本月</div>
                    <div class="text-xl font-bold tabular-nums">
                        ¥{{ formatAmount(overview.month_revenue) }}
                    </div>
                </CardContent>
            </Card>
            <Card>
                <CardContent class="p-4">
                    <div class="text-xs text-muted-foreground">笔数</div>
                    <div class="text-xl font-bold tabular-nums">
                        {{ overview.total_payments }}
                    </div>
                </CardContent>
            </Card>
        </div>

        <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
            <Card>
                <CardContent class="p-4">
                    <div class="mb-2 text-sm font-medium">月度收入趋势</div>
                    <div class="h-[300px]">
                        <Line
                            :data="monthlyRevenueChartData"
                            :options="chartOptions"
                        />
                    </div>
                </CardContent>
            </Card>

            <Card>
                <CardContent class="p-4">
                    <div class="mb-2 text-sm font-medium">每日收入</div>
                    <div class="h-[300px]">
                        <Bar
                            :data="dailyRevenueChartData"
                            :options="chartOptions"
                        />
                    </div>
                </CardContent>
            </Card>

            <Card>
                <CardContent class="p-4">
                    <div class="mb-2 text-sm font-medium">支付方式</div>
                    <div
                        v-if="paymentMethodStats.length === 0"
                        class="flex h-[300px] items-center justify-center text-sm text-muted-foreground"
                    >
                        暂无支付方式数据
                    </div>
                    <div v-else class="h-[300px]">
                        <Pie
                            :data="paymentMethodChartData"
                            :options="pieChartOptions"
                        />
                    </div>
                </CardContent>
            </Card>

            <Card>
                <CardContent class="p-0">
                    <div class="p-4 text-sm font-medium">课程收入</div>
                    <div
                        v-if="courseRevenueStats.length === 0"
                        class="flex h-24 items-center justify-center text-sm text-muted-foreground"
                    >
                        暂无课程收入数据
                    </div>
                    <Table v-else>
                        <TableHeader>
                            <TableRow>
                                <TableHead>课程名称</TableHead>
                                <TableHead>缴费笔数</TableHead>
                                <TableHead class="text-right">总收入</TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            <TableRow
                                v-for="stat in courseRevenueStats"
                                :key="stat.course_id"
                            >
                                <TableCell>
                                    <Link
                                        :href="`/admin/courses/${stat.course_id}`"
                                        class="hover:text-primary"
                                    >
                                        {{ stat.course_name }}
                                    </Link>
                                </TableCell>
                                <TableCell class="tabular-nums">
                                    {{ stat.payment_count }}
                                </TableCell>
                                <TableCell class="text-right tabular-nums">
                                    ¥{{ formatAmount(stat.total_revenue) }}
                                </TableCell>
                            </TableRow>
                        </TableBody>
                    </Table>
                </CardContent>
            </Card>
        </div>

        <Card>
            <CardContent class="p-0">
                <div class="p-4 text-sm font-medium">最近缴费</div>
                <div
                    v-if="recentPayments.length === 0"
                    class="flex h-16 items-center justify-center text-sm text-muted-foreground"
                >
                    暂无缴费记录
                </div>
                <Table v-else>
                    <TableHeader>
                        <TableRow>
                            <TableHead>学员</TableHead>
                            <TableHead>班级</TableHead>
                            <TableHead>金额</TableHead>
                            <TableHead>支付方式</TableHead>
                            <TableHead>缴费日期</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableRow
                            v-for="payment in recentPayments"
                            :key="payment.id"
                        >
                            <TableCell>
                                <Link
                                    :href="`/admin/billing/payments/${payment.id}`"
                                    class="hover:text-primary"
                                >
                                    {{ payment.student_name }}
                                </Link>
                            </TableCell>
                            <TableCell>{{ payment.class_name }}</TableCell>
                            <TableCell class="tabular-nums">
                                ¥{{ formatAmount(payment.amount) }}
                            </TableCell>
                            <TableCell>{{ payment.payment_method }}</TableCell>
                            <TableCell>{{ payment.payment_date }}</TableCell>
                        </TableRow>
                    </TableBody>
                </Table>
            </CardContent>
        </Card>
    </div>
</template>
