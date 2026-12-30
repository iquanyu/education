<script setup lang="ts">
import { Loader2 } from '@lucide/vue';
import type { LucideIcon } from '@lucide/vue';
import { ref, watch } from 'vue';
import {
    AlertDialog,
    AlertDialogAction,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
} from '@/components/ui/alert-dialog';
import { Button } from '@/components/ui/button';

interface Props {
    open?: boolean;
    title?: string;
    description?: string;
    confirmText?: string;
    cancelText?: string;
    variant?: 'default' | 'destructive';
    icon?: LucideIcon;
    loading?: boolean;
    /** When false, parent closes the dialog after the async action finishes. */
    closeOnConfirm?: boolean;
}

const props = withDefaults(defineProps<Props>(), {
    open: false,
    title: '确认操作',
    description: '此操作无法撤销，确定要继续吗？',
    confirmText: '确认',
    cancelText: '取消',
    variant: 'default',
    loading: false,
    closeOnConfirm: true,
});

const emit = defineEmits<{
    'update:open': [value: boolean];
    confirm: [];
    cancel: [];
}>();

const isOpen = ref(props.open);

watch(
    () => props.open,
    (value) => {
        isOpen.value = value;
    },
);

const handleOpenChange = (value: boolean) => {
    isOpen.value = value;
    emit('update:open', value);
};

const handleConfirm = () => {
    emit('confirm');

    if (props.closeOnConfirm && !props.loading) {
        handleOpenChange(false);
    }
};

const handleCancel = () => {
    if (props.loading) {
        return;
    }

    emit('cancel');
    handleOpenChange(false);
};
</script>

<template>
    <AlertDialog :open="isOpen" @update:open="handleOpenChange">
        <AlertDialogContent>
            <AlertDialogHeader>
                <AlertDialogTitle class="flex items-center gap-2">
                    <component
                        v-if="icon"
                        :is="icon"
                        class="h-5 w-5"
                        :class="
                            variant === 'destructive'
                                ? 'text-destructive'
                                : 'text-primary'
                        "
                    />
                    {{ title }}
                </AlertDialogTitle>
                <AlertDialogDescription>
                    {{ description }}
                </AlertDialogDescription>
            </AlertDialogHeader>
            <AlertDialogFooter>
                <AlertDialogCancel :disabled="loading" @click="handleCancel">
                    {{ cancelText }}
                </AlertDialogCancel>
                <AlertDialogAction as-child>
                    <Button
                        @click="handleConfirm"
                        :disabled="loading"
                        :variant="
                            variant === 'destructive'
                                ? 'destructive'
                                : 'default'
                        "
                    >
                        <span v-if="loading" class="flex items-center gap-2">
                            <Loader2 class="h-4 w-4 animate-spin" />
                            处理中...
                        </span>
                        <span v-else>{{ confirmText }}</span>
                    </Button>
                </AlertDialogAction>
            </AlertDialogFooter>
        </AlertDialogContent>
    </AlertDialog>
</template>
