import type { InertiaForm } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import type { ComputedRef, Ref } from 'vue';
import type {
    PaymentCreateDiscount,
    PaymentCreateFormData,
    PaymentCreateQuote,
} from '@/types';

/**
 * 可用优惠列表：随建议金额与班级变化重新拉取；拉取失败时仍可按建议金额缴费。
 */
export function usePaymentDiscounts(options: {
    form: InertiaForm<PaymentCreateFormData>;
    quote: Ref<PaymentCreateQuote>;
    suggestedAmount: ComputedRef<number>;
    availableDiscounts: PaymentCreateDiscount[];
}) {
    const { form, quote, suggestedAmount, availableDiscounts } = options;

    const selectedDiscount = ref<PaymentCreateDiscount | null>(null);
    const discounts = ref<PaymentCreateDiscount[]>([
        ...(availableDiscounts ?? []),
    ]);

    const discountAmount = computed(() => {
        if (!selectedDiscount.value) {
            return 0;
        }

        return selectedDiscount.value.discount_amount;
    });

    const discountedFinal = computed(() => {
        if (selectedDiscount.value) {
            return selectedDiscount.value.final_amount;
        }

        return suggestedAmount.value;
    });

    watch(
        [suggestedAmount, () => form.course_class_id],
        async ([amount]) => {
            if (!form.course_class_id || amount <= 0) {
                discounts.value = [];
                selectedDiscount.value = null;
                form.discount_rule_id = null;

                return;
            }

            try {
                const params = new URLSearchParams({
                    course_class_id: String(form.course_class_id),
                    amount: String(amount),
                });

                if (form.student_id) {
                    params.set('student_id', String(form.student_id));
                }

                const listAmount = quote.value.list_amount;

                if (listAmount != null && Number(listAmount) > 0) {
                    params.set('list_amount', String(listAmount));
                }

                const response = await fetch(
                    `/admin/billing/payments/discounts?${params.toString()}`,
                    { headers: { Accept: 'application/json' } },
                );

                if (!response.ok) {
                    return;
                }

                const data = (await response.json()) as {
                    discounts: PaymentCreateDiscount[];
                };
                discounts.value = data.discounts ?? [];

                if (
                    selectedDiscount.value &&
                    !discounts.value.some(
                        (d) => d.id === selectedDiscount.value?.id,
                    )
                ) {
                    selectedDiscount.value = null;
                    form.discount_rule_id = null;
                } else if (selectedDiscount.value) {
                    selectedDiscount.value =
                        discounts.value.find(
                            (d) => d.id === selectedDiscount.value?.id,
                        ) ?? null;
                }
            } catch {
                // 优惠拉取失败时仍可按建议金额缴费
            }
        },
        { immediate: true },
    );

    const selectDiscount = (discount: PaymentCreateDiscount | null) => {
        selectedDiscount.value = discount;
        form.discount_rule_id = discount?.id || null;

        // 手改金额不随优惠自动覆盖，避免误改用户输入
    };

    return {
        discounts,
        selectedDiscount,
        discountAmount,
        discountedFinal,
        selectDiscount,
    };
}
