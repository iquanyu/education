<script setup lang="ts">
import { Check, ChevronRight, Loader2 } from '@lucide/vue';
import { computed, ref } from 'vue';
import { cn } from '@/lib/utils';

/**
 * 滑动确认按钮（Kokonut Slide to Confirm 的 Vue 重写，用于不可逆的资金红线操作）。
 * 拖动滑块到 ≥90%（或快速甩动越过 45%）松手即提交；Enter/Space 键盘提交。
 * confirm 事件可返回 Promise：pending 期间锁 busy 态，resolve 转 done、reject 回弹。
 */

const HEIGHT = 56;
const INSET = 4;
const THUMB = HEIGHT - INSET * 2;
const COMMIT_AT = 0.9;
const FLICK_SPEED = 900;
const FLICK_FROM = 0.45;

interface Props {
    label?: string;
    busyText?: string;
    doneText?: string;
    disabled?: boolean;
    /** 主动锁定 busy 态（表单 processing 等）；完成态由内部 Promise 驱动 */
    loading?: boolean;
    /** 完成后自动复位毫秒数；传 null 保持完成态 */
    resetAfter?: number | null;
    destructive?: boolean;
}

const props = withDefaults(defineProps<Props>(), {
    label: '滑动确认',
    busyText: '处理中…',
    doneText: '已完成',
    disabled: false,
    loading: false,
    resetAfter: 2600,
});

const emit = defineEmits<{ confirm: [] }>();

const trackEl = ref<HTMLElement | null>(null);
const x = ref(0); // 滑块位移
const dragging = ref(false);
const state = ref<'idle' | 'busy' | 'done'>('idle');

const maxX = computed(() => {
    const track = trackEl.value;

    return track ? track.clientWidth - THUMB - INSET * 2 : 200;
});

const progress = computed(() =>
    maxX.value === 0 ? 0 : Math.min(1, x.value / maxX.value),
);

const armed = computed(() => progress.value >= COMMIT_AT);

// 拖动中禁用过渡，松手回弹/提交滑动启用
const transition = ref(false);

const status = computed(() => {
    if (state.value === 'busy' || props.loading) return 'busy';
    if (state.value === 'done') return 'done';

    return 'idle';
});

const labelFor = computed(() => {
    if (status.value === 'busy') return props.busyText;
    if (status.value === 'done') return props.doneText;

    return props.label;
});

let pointerId: number | null = null;
let startX = 0;
let startValue = 0;
let lastT = 0;
let lastX = 0;
let velocity = 0;
let moved = false;

const reducedMotion = () =>
    window.matchMedia('(prefers-reduced-motion: reduce)').matches;

const onPointerDown = (event: PointerEvent) => {
    if (props.disabled || status.value === 'busy' || status.value === 'done') {
        return;
    }

    pointerId = event.pointerId;
    dragging.value = true;
    moved = false;
    startX = event.clientX;
    startValue = x.value;
    lastT = performance.now();
    lastX = event.clientX;
    velocity = 0;
    transition.value = false;

    (event.currentTarget as HTMLElement).setPointerCapture(event.pointerId);
};

const onPointerMove = (event: PointerEvent) => {
    if (!dragging || event.pointerId !== pointerId) {
        return;
    }

    const now = performance.now();
    const dt = now - lastT;

    if (dt > 0) {
        velocity = (event.clientX - lastX) / (dt / 1000);
        lastT = now;
        lastX = event.clientX;
    }

    const delta = event.clientX - startX;
    moved = moved || Math.abs(delta) > 4;
    x.value = Math.max(0, Math.min(maxX.value, startValue + delta));
};

const onPointerUp = (event: PointerEvent) => {
    if (!dragging || event.pointerId !== pointerId) {
        return;
    }

    dragging.value = false;
    pointerId = null;

    if (
        progress.value >= COMMIT_AT ||
        (velocity > FLICK_SPEED && progress.value > FLICK_FROM)
    ) {
        commit();

        return;
    }

    settleBack();
};

const onPointerCancel = (event: PointerEvent) => {
    if (event.pointerId !== pointerId) {
        return;
    }

    dragging.value = false;
    pointerId = null;
    settleBack(); // 系统打断绝不触发确认
};

const settleBack = () => {
    transition.value = true;
    x.value = 0;
};

const commit = (keyboard = false) => {
    if (props.disabled || status.value !== 'idle') {
        return;
    }

    if (keyboard) {
        transition.value = true;
    }

    x.value = maxX.value;
    state.value = 'busy';

    emit('confirm');
};

/** 父组件可调用：标记成功（转 done 后自动复位） */
const markDone = () => {
    state.value = 'done';

    if (props.resetAfter === null) {
        return;
    }

    window.setTimeout(() => {
        reset();
    }, props.resetAfter);
};

const reset = () => {
    transition.value = true;
    x.value = 0;
    state.value = 'idle';
};

defineExpose({ markDone, reset });

const onKeydown = (event: KeyboardEvent) => {
    if (event.key === 'Enter' || event.key === ' ') {
        event.preventDefault();
        commit(true);
    }
};

const inkColor = computed(() =>
    status.value === 'done'
        ? 'bg-emerald-600 dark:bg-emerald-500'
        : props.destructive
          ? 'bg-destructive'
          : 'bg-primary',
);
</script>

<template>
    <div
        ref="trackEl"
        class="relative w-full max-w-sm touch-none overflow-hidden rounded-full border select-none"
        :class="[
            disabled ? 'pointer-events-none opacity-50' : '',
            destructive
                ? 'border-destructive/30 bg-destructive/5'
                : 'border-border bg-muted',
        ]"
        :style="{ height: `${HEIGHT}px` }"
    >
        <!-- 底层提示文字 -->
        <span
            class="absolute inset-0 flex items-center justify-center pl-6 text-sm font-medium"
            :class="
                destructive ? 'text-destructive/80' : 'text-muted-foreground'
            "
            :style="{ opacity: 1 - progress * 0.55 }"
        >
            {{ labelFor }}
        </span>

        <!-- 墨迹填充层：从左到滑块中线，扫白文字 -->
        <div
            class="absolute inset-y-0 left-0 transition-colors duration-300"
            :class="inkColor"
            :style="{
                clipPath: `inset(0 ${(trackEl?.clientWidth ?? 0) - (x + THUMB / 2)}px 0 0)`,
                opacity: Math.min(1, x / 20),
            }"
        />

        <!-- 墨迹上的文字 -->
        <span
            class="absolute inset-0 flex items-center justify-center pl-6 text-sm font-medium text-primary-foreground"
            :style="{
                clipPath: `inset(0 ${(trackEl?.clientWidth ?? 0) - (x + THUMB / 2)}px 0 0)`,
            }"
            aria-live="polite"
        >
            {{ labelFor }}
        </span>

        <!-- 滑块 -->
        <button
            type="button"
            class="absolute top-1 left-1 flex items-center justify-center rounded-full bg-background shadow-sm ring-1 ring-border focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:outline-none"
            :class="cn(dragging ? 'cursor-grabbing' : 'cursor-grab')"
            :style="{
                width: `${THUMB}px`,
                height: `${THUMB}px`,
                transform: `translateX(${x}px)`,
                transition:
                    transition && !dragging
                        ? reducedMotion()
                            ? 'none'
                            : 'transform 0.3s cubic-bezier(0.2, 0.8, 0.2, 1)'
                        : 'none',
            }"
            :disabled="disabled"
            :aria-label="`${label}。按 Enter 确认。`"
            @pointerdown="onPointerDown"
            @pointermove="onPointerMove"
            @pointerup="onPointerUp"
            @pointercancel="onPointerCancel"
            @keydown="onKeydown"
        >
            <Loader2
                v-if="status === 'busy'"
                class="h-5 w-5 animate-spin text-muted-foreground"
            />
            <Check
                v-else-if="status === 'done'"
                class="h-5 w-5 text-emerald-600 dark:text-emerald-400"
                :style="{ strokeWidth: 2.5 }"
            />
            <ChevronRight
                v-else
                class="h-5 w-5 transition-all duration-200"
                :class="
                    armed
                        ? 'translate-x-1.5 opacity-0 blur-[2px]'
                        : 'translate-x-0'
                "
            />
        </button>
    </div>
</template>
