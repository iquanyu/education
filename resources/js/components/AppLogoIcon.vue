<script setup lang="ts">
import type { HTMLAttributes } from 'vue';

defineOptions({
    inheritAttrs: false,
});

type Props = {
    className?: HTMLAttributes['class'];
};

defineProps<Props>();
</script>

<template>
    <!-- 课栈定稿：三层斜叠课程卡片（与确认稿一致） -->
    <img
        src="/images/logo-mark.png"
        alt=""
        width="96"
        height="96"
        :class="className"
        v-bind="$attrs"
        aria-hidden="true"
    />
</template>
