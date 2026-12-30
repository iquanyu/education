<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import AppLogo from '@/components/AppLogo.vue';
</script>

<template>
    <Head title="欢迎" />
    <div
        class="flex min-h-screen flex-col items-center justify-center gap-8 bg-background p-6"
    >
        <AppLogo class="size-12" />
        <h1 class="text-3xl font-bold text-foreground">课栈</h1>
        <p class="max-w-md text-center text-muted-foreground">教务管理系统</p>
        <Link
            href="/login"
            class="rounded-md bg-primary px-6 py-3 font-medium text-primary-foreground hover:bg-primary/90"
        >
            登录
        </Link>
    </div>
</template>
