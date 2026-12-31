<script setup lang="ts">
import { Phone } from '@lucide/vue';

/**
 * 手机号拨号链接：真实号码渲染 tel:（平板/手机点击直拨，PC 唤起拨号软件）；
 * 脱敏号（131****8179）或空值退化为纯文本——teacher 视角不打扰。
 */
const props = withDefaults(
    defineProps<{
        phone?: string | null;
        /** 显示文本（默认同号码本身） */
        label?: string;
        /** 小号图标模式（表格行内） */
        compact?: boolean;
    }>(),
    {
        phone: null,
        label: undefined,
        compact: false,
    },
);

const isDialable = (value?: string | null): boolean =>
    Boolean(value) && /^[\d\s+-]{5,}$/.test(value!);
</script>

<template>
    <a
        v-if="isDialable(props.phone)"
        :href="`tel:${props.phone}`"
        class="inline-flex items-center gap-1 font-medium tabular-nums hover:text-primary hover:underline"
        :class="compact ? 'text-xs' : 'text-sm'"
        :title="`拨打 ${props.phone}`"
    >
        <Phone class="size-3 text-muted-foreground" />
        {{ props.label ?? props.phone }}
    </a>
    <span
        v-else
        class="inline-flex items-center gap-1 tabular-nums"
        :class="compact ? 'text-xs' : 'text-sm'"
    >
        <Phone v-if="props.phone" class="size-3 text-muted-foreground" />
        {{ props.label ?? props.phone ?? '—' }}
    </span>
</template>
