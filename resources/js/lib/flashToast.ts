import { router } from '@inertiajs/vue3';
import { toast } from 'vue-sonner';
import type { FlashToast } from '@/types/ui';

/**
 * 后端 toast 通道（两个来源，都兼容）：
 * - HandleInertiaRequests::share() 的 session toast prop（->with('toast', ...) 常规闪存）
 * - Inertia v2 flash 事件（Inertia::flash() 写入，目前未用）
 *
 * session toast prop 只在导航请求的响应里出现（share 闭包读 session 闪存），
 * 以消息内容做去重，避免局部刷新/回退时重复弹同一提示。
 */
const shown = new Set<string>();

const showToast = (data: FlashToast): void => {
    const dedupeKey = `${data.type}:${data.message}`;

    if (shown.has(dedupeKey)) {
        return;
    }

    shown.add(dedupeKey);

    // 防止集合无限增长
    if (shown.size > 50) {
        shown.clear();
    }

    toast[data.type](data.message);
};

export function initializeFlashToast(): void {
    router.on('success', (event) => {
        const data = (
            (event as CustomEvent).detail?.page?.props as
                | { toast?: FlashToast }
                | undefined
        )?.toast;

        if (data) {
            showToast(data);
        }
    });

    router.on('flash', (event) => {
        const flash = (event as CustomEvent).detail?.flash;
        const data = flash?.toast as FlashToast | undefined;

        if (data) {
            showToast(data);
        }
    });
}
