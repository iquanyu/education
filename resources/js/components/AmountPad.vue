<script setup lang="ts">
import { Delete } from '@lucide/vue';
import { computed, ref, watch } from 'vue';

/**
 * 金额数字键盘（Kokonut Amount Pad 的 Vue 重写）：
 * 12 键（1-9 . 0 退格）+ 快捷金额行 + 大字显示区（千分位分组、ghost 零、超长自动缩号），
 * 物理键盘同步支持；超出位数/小数位抖动拒绝。
 */

const model = defineModel<number | null>();

const props = withDefaults(
    defineProps<{
        /** 显示区上方的对象标签（学员名等） */
        title?: string;
        /** 快捷金额（元），如锚点应收、月缴单期额 */
        presets?: number[];
        /** 整数部分最大位数 */
        maxIntegerDigits?: number;
        /** 上限（超过显示提示，不阻断） */
        max?: number | null;
        /** 显示区底部提示文案 */
        hint?: string;
    }>(),
    {
        title: '',
        presets: () => [],
        maxIntegerDigits: 6,
        max: null,
        hint: '',
    },
);

/** 输入缓冲：整数字符 + 可选 '.' + 小数字符（最多两位） */
const chars = ref<string[]>([]);
const shake = ref(false);

const buildChars = (value: number): string[] => {
    const [int = '0', dec = ''] = value.toFixed(2).split('.');
    const list: string[] = int.split('');

    if (Number(dec) > 0) {
        list.push('.', ...dec.split(''));
    }

    return list;
};

// 外部值变化同步缓冲（父组件清空/赋初值）；缓冲自身触发的 model 更新走深比较短路
watch(
    model,
    (value) => {
        if (value === null || value === undefined) {
            chars.value = [];

            return;
        }

        const next = buildChars(value);

        if (next.join() !== chars.value.join()) {
            chars.value = next;
        }
    },
    { immediate: true },
);

const hasDot = computed(() => chars.value.includes('.'));
const decimals = computed(() => {
    const dot = chars.value.indexOf('.');

    return dot === -1 ? 0 : chars.value.length - dot - 1;
});

const amount = computed(() => {
    if (chars.value.length === 0) {
        return null;
    }

    const value = Number(chars.value.join(''));

    return Number.isFinite(value) ? value : null;
});

watch(amount, (value) => {
    model.value = value;
});

const overMax = computed(
    () =>
        props.max !== null && amount.value !== null && amount.value > props.max,
);

const reject = () => {
    shake.value = true;
    window.setTimeout(() => {
        shake.value = false;
    }, 360);
};

const press = (key: string) => {
    if (key === 'back') {
        chars.value = chars.value.slice(0, -1);

        return;
    }

    if (key === '.') {
        if (hasDot.value) {
            reject();

            return;
        }

        // 空值时补前导 0
        chars.value = [
            ...chars.value,
            ...(chars.value.length === 0 ? ['0'] : []),
            '.',
        ];

        return;
    }

    // 整数部分单独一个 0 时输入数字直接替换
    if (!hasDot.value && chars.value.length === 1 && chars.value[0] === '0') {
        chars.value = [key];

        return;
    }

    if (!hasDot.value && chars.value.length >= props.maxIntegerDigits) {
        reject();

        return;
    }

    if (hasDot.value && decimals.value >= 2) {
        reject();

        return;
    }

    chars.value.push(key);
};

const applyPreset = (value: number) => {
    chars.value = buildChars(value);
};

// 显示层：整数千分位分组 + ghost 零
const display = computed(() => {
    const dot = chars.value.indexOf('.');
    const intChars = dot === -1 ? chars.value : chars.value.slice(0, dot);
    const decChars = dot === -1 ? [] : chars.value.slice(dot + 1);

    return {
        intText:
            intChars.length === 0
                ? '0'
                : intChars.join('').replace(/\B(?=(\d{3})+(?!\d))/g, ','),
        typedDec: decChars.join(''),
        ghostDec: hasDot.value
            ? '0'.repeat(Math.max(0, 2 - decChars.length))
            : '',
        showDot: hasDot.value,
        length: intChars.length + decChars.length,
    };
});

const fontSize = computed(() => {
    if (display.value.length > 12) return 'text-2xl';
    if (display.value.length > 9) return 'text-3xl';

    return 'text-4xl';
});

const onKeydown = (event: KeyboardEvent) => {
    if (/^[0-9]$/.test(event.key)) {
        press(event.key);

        return;
    }

    if (event.key === '.' || event.key === '。') {
        press('.');

        return;
    }

    if (event.key === 'Backspace') {
        press('back');
    }
};
</script>

<template>
    <div
        class="rounded-xl border bg-card select-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
        tabindex="0"
        @keydown="onKeydown"
    >
        <!-- 显示区 -->
        <div class="px-4 pt-4">
            <p v-if="title" class="truncate text-sm text-muted-foreground">
                {{ title }}
            </p>
            <div
                class="flex h-16 items-center justify-center gap-0.5"
                :class="shake ? 'animate-[shake-x_0.36s_ease]' : ''"
            >
                <span class="text-2xl font-semibold text-muted-foreground">
                    ¥
                </span>
                <span
                    class="font-semibold tracking-tight tabular-nums"
                    :class="fontSize"
                >
                    {{ display.intText }}<span v-if="display.showDot">.</span
                    >{{ display.typedDec
                    }}<span
                        v-if="display.showDot"
                        class="text-muted-foreground/40"
                        >{{ display.ghostDec }}</span
                    >
                </span>
            </div>
            <p
                class="h-5 text-center text-xs"
                :class="overMax ? 'text-destructive' : 'text-muted-foreground'"
            >
                <template v-if="overMax">
                    超出上限 ¥{{ max?.toLocaleString('zh-CN') }}
                </template>
                <template v-else>{{ hint }}</template>
            </p>
        </div>

        <!-- 快捷金额 -->
        <div
            v-if="presets.length > 0"
            class="flex flex-wrap justify-center gap-2 px-4 pb-3"
        >
            <button
                v-for="preset in presets"
                :key="preset"
                type="button"
                class="h-8 rounded-full border border-border px-3 text-xs font-medium tabular-nums transition-colors hover:bg-muted"
                @click="applyPreset(preset)"
            >
                ¥{{ preset.toLocaleString('zh-CN') }}
            </button>
        </div>

        <!-- 键盘 -->
        <div class="grid grid-cols-3 gap-1 border-t p-2">
            <button
                v-for="key in [
                    '1',
                    '2',
                    '3',
                    '4',
                    '5',
                    '6',
                    '7',
                    '8',
                    '9',
                    '.',
                    '0',
                    'back',
                ]"
                :key="key"
                type="button"
                class="h-14 rounded-2xl text-2xl font-medium tabular-nums transition-colors hover:bg-muted focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none active:bg-accent"
                :aria-label="
                    key === 'back' ? '删除' : key === '.' ? '小数点' : key
                "
                @click="press(key)"
            >
                <Delete
                    v-if="key === 'back'"
                    class="mx-auto size-6"
                    :stroke-width="1.75"
                />
                <template v-else>{{ key }}</template>
            </button>
        </div>
    </div>
</template>

<style scoped>
@keyframes shake-x {
    0% {
        transform: translateX(0);
    }
    20% {
        transform: translateX(-10px);
    }
    40% {
        transform: translateX(9px);
    }
    60% {
        transform: translateX(-6px);
    }
    80% {
        transform: translateX(4px);
    }
    100% {
        transform: translateX(0);
    }
}
</style>
