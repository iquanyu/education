<script setup lang="ts">
import { Search } from '@lucide/vue';

/** 命令面板触发按钮（挂 AppSidebarHeader；⌘K 之外给鼠标一个入口） */
const open = () =>
    window.dispatchEvent(new CustomEvent('command-palette:open'));
</script>

<template>
    <button
        type="button"
        class="flex h-8 w-full items-center gap-2 rounded-md border border-border/60 bg-muted/40 px-3 text-sm text-muted-foreground transition-colors hover:bg-muted"
        aria-label="搜索 (⌘K)"
        @click="open"
    >
        <Search class="size-4 shrink-0" />
        <span class="hidden md:inline">搜索</span>
        <kbd
            class="pointer-events-none ml-auto hidden rounded border bg-muted px-1.5 py-0.5 text-[10px] font-medium text-muted-foreground md:inline-block"
        >
            ⌘K
        </kbd>
    </button>
</template>
