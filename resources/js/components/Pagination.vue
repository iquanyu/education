<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { ChevronLeft, ChevronRight } from '@lucide/vue';
import { computed } from 'vue';
import { Button } from '@/components/ui/button';

interface Props {
    currentPage: number;
    lastPage: number;
    from: number | null;
    to: number | null;
    total: number;
    links: { url: string | null; label: string; active: boolean }[];
    /** When false, only emit navigate (parent handles Inertia, e.g. partial reload). */
    inertiaNavigate?: boolean;
}

const props = withDefaults(defineProps<Props>(), {
    inertiaNavigate: true,
});

const emit = defineEmits<{
    (e: 'navigate', url: string): void;
}>();

const navigate = (url: string | null) => {
    if (!url) {
        return;
    }

    emit('navigate', url);

    if (props.inertiaNavigate) {
        router.get(url, {}, { preserveState: true, preserveScroll: true });
    }
};

const visiblePages = computed(() => {
    const pages: (number | 'ellipsis')[] = [];
    const current = props.currentPage;
    const last = props.lastPage;

    if (last <= 7) {
        for (let i = 1; i <= last; i++) {
            pages.push(i);
        }
    } else {
        pages.push(1);

        if (current > 3) {
            pages.push('ellipsis');
        }

        const start = Math.max(2, current - 1);
        const end = Math.min(last - 1, current + 1);

        for (let i = start; i <= end; i++) {
            pages.push(i);
        }

        if (current < last - 2) {
            pages.push('ellipsis');
        }

        pages.push(last);
    }

    return pages;
});

const getPageUrl = (page: number): string | null => {
    const link = props.links.find((l) => {
        const match = l.url?.match(/page=(\d+)/);

        return match && parseInt(match[1]) === page;
    });

    if (link?.url) {
        return link.url;
    }

    const firstLink = props.links.find((l) => l.url);

    if (firstLink?.url) {
        const url = new URL(firstLink.url, window.location.origin);
        url.searchParams.set('page', String(page));

        return url.pathname + url.search;
    }

    return null;
};

const prevUrl = computed(() => {
    if (props.currentPage <= 1) {
        return null;
    }

    return getPageUrl(props.currentPage - 1);
});

const nextUrl = computed(() => {
    if (props.currentPage >= props.lastPage) {
        return null;
    }

    return getPageUrl(props.currentPage + 1);
});
</script>

<template>
    <div
        class="flex flex-col items-center gap-4 sm:flex-row sm:justify-between"
    >
        <p class="text-sm text-muted-foreground tabular-nums">
            显示 {{ from }} - {{ to }} 条，共 {{ total }} 条
        </p>
        <div class="flex items-center gap-1">
            <Button
                variant="outline"
                size="sm"
                :disabled="!prevUrl"
                aria-label="上一页"
                @click="navigate(prevUrl)"
            >
                <ChevronLeft class="mr-1 h-4 w-4" />
                上一页
            </Button>

            <template v-for="page in visiblePages" :key="page">
                <span
                    v-if="page === 'ellipsis'"
                    class="px-2 text-muted-foreground"
                    aria-hidden="true"
                >
                    ...
                </span>
                <Button
                    v-else
                    :variant="page === currentPage ? 'default' : 'outline'"
                    size="sm"
                    :aria-label="`第 ${page} 页`"
                    :aria-current="page === currentPage ? 'page' : undefined"
                    @click="navigate(getPageUrl(page))"
                >
                    {{ page }}
                </Button>
            </template>

            <Button
                variant="outline"
                size="sm"
                :disabled="!nextUrl"
                aria-label="下一页"
                @click="navigate(nextUrl)"
            >
                下一页
                <ChevronRight class="ml-1 h-4 w-4" />
            </Button>
        </div>
    </div>
</template>
