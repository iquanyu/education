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
 *
 * 学员个人优惠压倒公共规则：有个人优惠时置顶并默认选中（含「不使用优惠」
 * 在内的用户主动选择优先于默认）；个人优惠选项 id 为负（前端专用，
 * 提交时 discount_rule_id 落 null，不写 payments.discount_rule_id）。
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
    const personalDiscount = ref<PaymentCreateDiscount | null>(null);
    // 用户点过选择（含「不使用优惠」）后，拉取刷新不再自动改选
    const userPicked = ref(false);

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

    const applyDiscount = (discount: PaymentCreateDiscount | null) => {
        selectedDiscount.value = discount;
        // 负 id 是前端个人优惠专用标记，不回传 discount_rule_id
        form.discount_rule_id =
            discount && discount.id > 0 ? discount.id : null;
    };

    watch(
        [suggestedAmount, () => form.course_class_id],
        async ([amount]) => {
            if (!form.course_class_id || amount <= 0) {
                discounts.value = [];
                personalDiscount.value = null;

                if (!userPicked.value) {
                    applyDiscount(null);
                }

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
                    student_discount: PaymentCreateDiscount | null;
                };

                personalDiscount.value = data.student_discount ?? null;
                discounts.value = personalDiscount.value
                    ? [personalDiscount.value, ...(data.discounts ?? [])]
                    : (data.discounts ?? []);

                if (userPicked.value) {
                    // 用户已主动选过：仍在列表内的保留，否则清空（不改选个人优惠）
                    if (
                        selectedDiscount.value &&
                        !discounts.value.some(
                            (d) => d.id === selectedDiscount.value?.id,
                        )
                    ) {
                        selectedDiscount.value = null;
                        form.discount_rule_id = null;
                    }

                    return;
                }

                // 未主动选过：默认取学员个人优惠（压倒公共规则），无则清空
                applyDiscount(personalDiscount.value);
            } catch {
                // 优惠拉取失败时仍可按建议金额缴费
            }
        },
        { immediate: true },
    );

    const selectDiscount = (discount: PaymentCreateDiscount | null) => {
        userPicked.value = true;
        applyDiscount(discount);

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
