import type { InertiaForm } from '@inertiajs/vue3';
import { inject } from 'vue';
import type { InjectionKey } from 'vue';
import type { PaymentCreateFormData } from '@/types';

/**
 * 新增缴费页的表单对象由页面创建并提交，步骤卡片只读写字段，
 * 因此用 provide/inject 下发，避免把整份表单当 prop 传（子组件改 prop 会被 lint 拦）。
 */
export type PaymentForm = InertiaForm<PaymentCreateFormData>;

export const paymentFormKey: InjectionKey<PaymentForm> = Symbol('paymentForm');

export function usePaymentForm(): PaymentForm {
    const form = inject(paymentFormKey);

    if (!form) {
        throw new Error('usePaymentForm 只能在新增缴费页的步骤卡片内使用');
    }

    return form;
}
