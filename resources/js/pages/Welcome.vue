<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { ArrowRight, CalendarCheck2, GraduationCap, Wallet } from '@lucide/vue';
import { computed } from 'vue';
import AppLogo from '@/components/AppLogo.vue';
import AuroraBackground from '@/components/backgrounds/AuroraBackground.vue';
import { dashboard } from '@/routes';

const page = usePage();

// sharedPageProps 已含 auth：登录后按钮变「进入系统」
const isLoggedIn = computed(() => Boolean(page.props.auth?.user));

const features = [
    {
        icon: CalendarCheck2,
        title: '排课与考勤',
        description: '班级排课、停复课、点名补课、教学日历一站管理',
    },
    {
        icon: Wallet,
        title: '计费与财务',
        description: '锚点报价、分期月缴、退费对账、现金日报',
    },
    {
        icon: GraduationCap,
        title: '考试与结课',
        description: '成绩录入、知识点统计、结课余额两级处置',
    },
];
</script>

<template>
    <Head title="欢迎" />

    <div
        class="relative flex min-h-svh flex-col items-center justify-center overflow-hidden bg-background p-6"
    >
        <AuroraBackground intensity="full" />

        <div
            class="relative flex w-full max-w-3xl flex-col items-center gap-10"
        >
            <!-- 品牌 -->
            <div class="flex flex-col items-center gap-4">
                <AppLogo class="size-16" />
                <div class="space-y-2 text-center">
                    <h1
                        class="text-4xl font-bold tracking-tight text-foreground md:text-5xl"
                    >
                        课栈
                    </h1>
                    <p class="text-muted-foreground">
                        教务管理系统 · 排课 / 计费 / 考勤 / 考试
                    </p>
                </div>
            </div>

            <!-- 特性 -->
            <div class="grid gap-4 sm:grid-cols-3">
                <div
                    v-for="feature in features"
                    :key="feature.title"
                    class="rounded-xl border bg-card/60 p-4 backdrop-blur-sm"
                >
                    <component
                        :is="feature.icon"
                        class="mb-2 size-5 text-primary"
                    />
                    <p class="text-sm font-medium">{{ feature.title }}</p>
                    <p
                        class="mt-1 text-xs leading-relaxed text-muted-foreground"
                    >
                        {{ feature.description }}
                    </p>
                </div>
            </div>

            <!-- 入口 -->
            <Link
                v-if="isLoggedIn"
                :href="dashboard()"
                class="group flex items-center gap-2 rounded-full bg-primary px-8 py-3.5 text-base font-medium text-primary-foreground shadow-lg transition-colors hover:bg-primary/90"
            >
                进入系统
                <ArrowRight
                    class="size-4 transition-transform group-hover:translate-x-0.5"
                />
            </Link>
            <Link
                v-else
                href="/login"
                class="group flex items-center gap-2 rounded-full bg-primary px-8 py-3.5 text-base font-medium text-primary-foreground shadow-lg transition-colors hover:bg-primary/90"
            >
                登录
                <ArrowRight
                    class="size-4 transition-transform group-hover:translate-x-0.5"
                />
            </Link>
        </div>
    </div>
</template>
