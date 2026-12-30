import { computed, ref, watch } from 'vue';
import { toast } from 'vue-sonner';
import { copyTextToClipboard } from '@/lib/paymentReminder';

/**
 * 催费文案：基线随计费参数变化自动重写，草稿允许手工微调后复制。
 */
export function usePaymentReminder(buildBaseline: () => string) {
    const reminderDraft = ref('');
    const reminderBaseline = computed(buildBaseline);

    watch(
        reminderBaseline,
        (text) => {
            reminderDraft.value = text;
        },
        { immediate: true },
    );

    const copyReminder = async () => {
        const ok = await copyTextToClipboard(reminderDraft.value);

        if (ok) {
            toast.success('催费文案已复制');
        } else {
            toast.error('复制失败，请手动选择文案');
        }
    };

    return { reminderDraft, reminderBaseline, copyReminder };
}
