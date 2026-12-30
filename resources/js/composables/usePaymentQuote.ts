import type { InertiaForm } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import type { ComputedRef } from 'vue';
import { toast } from 'vue-sonner';
import type { PaymentCreateFormData, PaymentCreateQuote } from '@/types';

const emptyQuote = (): PaymentCreateQuote => ({
    billable_lessons: 0,
    lessons_credited: 0,
    original_amount: 0,
    past_attended: 0,
    leave_before: 0,
    unmarked_past: 0,
    future_sched: 0,
    already_covered: 0,
    credit_pos: 0,
});

/**
 * 一次缴清 / 购买课次的实时报价：任一计费参数变化即向后端重算。
 * 只在 full / lessons 模式下生效（月缴随切片 4 加入）。
 */
export function usePaymentQuote(
    form: InertiaForm<PaymentCreateFormData>,
    isFullOrLessons: ComputedRef<boolean>,
    initialQuote: PaymentCreateQuote,
) {
    const quote = ref<PaymentCreateQuote>({ ...initialQuote });
    const quoteFailed = ref(false);
    const quoteLoading = ref(false);
    let quoteRequest = 0;

    const billableLessons = computed(() => quote.value.billable_lessons);
    const lessonsCredited = computed(() => quote.value.lessons_credited);
    const suggestedAmount = computed(() => quote.value.original_amount);
    const quoteBlocked = computed(
        () => quoteFailed.value || quoteLoading.value,
    );

    watch(
        () => [
            form.student_id,
            form.course_class_id,
            form.package_lessons,
            form.unit_price,
            form.payment_date,
            form.use_lesson_credit,
            form.billing_mode,
        ],
        async () => {
            if (!isFullOrLessons.value) {
                return;
            }

            const requestId = ++quoteRequest;
            const packageLessons = Number(form.package_lessons);
            const unitPrice = Number(form.unit_price);

            if (
                !Number.isFinite(packageLessons) ||
                packageLessons < 0 ||
                !Number.isFinite(unitPrice) ||
                unitPrice < 0
            ) {
                return;
            }

            const query: Record<string, string | number> = {
                package_lessons: packageLessons,
                unit_price: unitPrice,
                use_lesson_credit: form.use_lesson_credit ? 1 : 0,
                billing_mode:
                    form.billing_mode === 'lessons' ? 'lessons' : 'full',
            };

            if (form.payment_date) {
                query.payment_date = form.payment_date;
            }

            if (form.student_id) {
                query.student_id = form.student_id;
            }

            if (form.course_class_id) {
                query.course_class_id = form.course_class_id;
            }

            quoteLoading.value = true;
            quoteFailed.value = false;

            try {
                const response = await fetch(
                    `/admin/billing/payments/quote?${new URLSearchParams(
                        Object.entries(query).map(([key, value]) => [
                            key,
                            String(value),
                        ]),
                    )}`,
                    { headers: { Accept: 'application/json' } },
                );

                if (requestId !== quoteRequest) {
                    return;
                }

                if (!response.ok) {
                    quoteFailed.value = true;
                    quote.value = emptyQuote();
                    toast.error('报价失败，请重试后再提交');

                    return;
                }

                const body = (await response.json()) as PaymentCreateQuote;

                if (requestId === quoteRequest) {
                    quote.value = body;
                    quoteFailed.value = false;
                }
            } catch {
                if (requestId !== quoteRequest) {
                    return;
                }

                quoteFailed.value = true;
                quote.value = emptyQuote();
                toast.error('报价失败，请检查网络后重试');
            } finally {
                if (requestId === quoteRequest) {
                    quoteLoading.value = false;
                }
            }
        },
    );

    return {
        quote,
        quoteFailed,
        quoteLoading,
        quoteBlocked,
        billableLessons,
        lessonsCredited,
        suggestedAmount,
    };
}
