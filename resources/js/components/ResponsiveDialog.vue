<script setup lang="ts">
import type { HTMLAttributes } from 'vue';
import { useMediaQuery } from '@vueuse/core';
import { useId } from 'vue';
import {
    Dialog,
    DialogContent,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import {
    Drawer,
    DrawerContent,
    DrawerDescription,
    DrawerFooter,
    DrawerHeader,
    DrawerTitle,
} from '@/components/ui/drawer';
import { cn } from '@/lib/utils';

/**
 * 响应式弹层：桌面端 Dialog 居中弹窗，移动端 Drawer 底部抽屉（下滑关闭）。
 * props：title（标题）/ description（副标题，桌面端隐藏）/ contentClass / footerClass。
 * 内容与按钮通过默认插槽分发——footer 插槽单列。
 */
const props = defineProps<{
    open: boolean;
    title: string;
    description?: string;
    contentClass?: HTMLAttributes['class'];
    footerClass?: HTMLAttributes['class'];
}>();

const emit = defineEmits<{
    'update:open': [value: boolean];
}>();

// sm 以下（< 640px）走 Drawer；移动端表单底部贴手、下滑即可关闭
const isMobile = useMediaQuery('(max-width: 639px)');
const descriptionId = useId();
</script>

<template>
    <!-- 桌面 Dialog -->
    <Dialog
        v-if="!isMobile"
        :open="props.open"
        @update:open="emit('update:open', $event)"
    >
        <DialogContent
            :class="cn('max-h-[85vh] overflow-y-auto', props.contentClass)"
        >
            <DialogHeader>
                <DialogTitle>{{ props.title }}</DialogTitle>
            </DialogHeader>
            <slot />
            <DialogFooter v-if="$slots.footer" :class="props.footerClass">
                <slot name="footer" />
            </DialogFooter>
        </DialogContent>
    </Dialog>

    <!-- 移动 Drawer -->
    <Drawer
        v-else
        :open="props.open"
        @update:open="emit('update:open', $event)"
    >
        <DrawerContent>
            <DrawerHeader>
                <DrawerTitle>{{ props.title }}</DrawerTitle>
                <DrawerDescription v-if="props.description" :id="descriptionId">
                    {{ props.description }}
                </DrawerDescription>
            </DrawerHeader>
            <div class="max-h-[70vh] overflow-y-auto px-4">
                <slot />
            </div>
            <DrawerFooter
                v-if="$slots.footer"
                :class="cn('flex-row justify-end gap-2', props.footerClass)"
            >
                <slot name="footer" />
            </DrawerFooter>
        </DrawerContent>
    </Drawer>
</template>
