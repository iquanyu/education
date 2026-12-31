<script setup lang="ts">
// 课栈品牌锁定：三层斜叠标志 + 站点名
</script>

<template>
    <div class="flex aspect-square size-8 items-center justify-center">
        <img
            src="/images/logo.svg"
            alt="课栈"
            width="32"
            height="32"
            class="size-8 dark:hidden"
        />
        <img
            src="/images/logo-on-dark.svg"
            alt="课栈"
            width="32"
            height="32"
            class="hidden size-8 dark:block"
        />
    </div>
    <div class="ml-1 grid flex-1 text-left text-sm">
        <span class="mb-0.5 truncate leading-tight font-semibold">课栈</span>
    </div>
</template>
