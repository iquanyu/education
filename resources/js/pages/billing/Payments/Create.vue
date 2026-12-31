<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { ArrowLeft, Info } from '@lucide/vue';
import { computed, provide, ref, watch } from 'vue';
import { toast } from 'vue-sonner';
import { Button } from '@/components/ui/button';
import CollectStepCard from '@/components/billing/Payment/CollectStepCard.vue';
import FeeStepCard from '@/components/billing/Payment/FeeStepCard.vue';
import { paymentFormKey } from '@/components/billing/paymentForm';
import TargetStepCard from '@/components/billing/Payment/TargetStepCard.vue';
import { usePaymentDiscounts } from '@/composables/usePaymentDiscounts';
import { usePaymentQuote } from '@/composables/usePaymentQuote';
import { usePaymentReminder } from '@/composables/usePaymentReminder';
import {
    buildPaymentReminderText,
    paymentReminderClassLabel,
    paymentReminderScheduleLabel,
} from '@/lib/paymentReminder';
import type {
    BreadcrumbItem,
    PaymentCreateCourseClass,
    PaymentCreateCourseDefaults,
    PaymentCreateDiscount,
    PaymentCreateFormData,
    PaymentCreateMonthlyPreview,
    PaymentCreateOpenInstallment,
    PaymentCreatePickerOption,
    PaymentCreateQuote,
    PaymentCreateStudent,
} from '@/types';

type Props = {
    student?: PaymentCreateStudent | null;
    courseClass?: PaymentCreateCourseClass | null;
    students?: PaymentCreatePickerOption[];
    courseClasses?: PaymentCreatePickerOption[];
    quote?: PaymentCreateQuote;
    defaultPackageLessons?: number;
    defaultUnitPrice?: number;
    studentDiscount?: PaymentCreateDiscount | null;
    methodOptions?: { value: string; label: string }[];
    preferredBillingMode?: string;
    courseFinish?: boolean;
    studentFinish?: boolean;
    hasOpenMonthly?: boolean;
    openMonthlyInstallments?: PaymentCreateOpenInstallment[];
    monthlyOpenPreview?: PaymentCreateMonthlyPreview | null;
};

const props = withDefaults(defineProps<Props>(), {
    student: null,
    courseClass: null,
    students: () => [],
    courseClasses: () => [],
    quote: () => ({
        billable_lessons: 0,
        lessons_credited: 0,
        original_amount: 0,
        past_attended: 0,
        leave_before: 0,
        unmarked_past: 0,
        future_sched: 0,
        already_covered: 0,
        credit_pos: 0,
    }),
    defaultPackageLessons: 0,
    defaultUnitPrice: 0,
    studentDiscount: null,
    methodOptions: () => [],
    preferredBillingMode: 'full',
    courseFinish: false,
    studentFinish: false,
    hasOpenMonthly: false,
    openMonthlyInstallments: () => [],
    monthlyOpenPreview: null,
});

defineOptions({
    layout: {
        breadcrumbs: [
            { title: '缴费记录', href: '/admin/billing/payments' },
            { title: '新增缴费', href: '#' },
        ] satisfies BreadcrumbItem[],
    },
});

const lessonCredit = computed(() => props.student?.lesson_credit ?? 0);

const selection = ref({
    studentId: props.student ? String(props.student.id) : '',
    classId: props.courseClass ? String(props.courseClass.id) : '',
});

const reloadPaymentContext = (billingMode?: string) => {
    router.get(
        '/admin/billing/payments/create',
        {
            student_id: selection.value.studentId || undefined,
            course_class_id: selection.value.classId || undefined,
            billing_mode: billingMode || form.billing_mode || undefined,
            course_finish: props.courseFinish || undefined,
            student_finish: props.studentFinish || undefined,
        },
        { preserveScroll: true },
    );
};

const handleReload = (next: { studentId: string; classId: string }) => {
    selection.value = next;
    reloadPaymentContext();
};

/** 默认缴费课次（后端按锚点应收算建议）；课程总课次仅作参考 */
const resolveCourseDefaults = (): PaymentCreateCourseDefaults => {
    const course = props.courseClass?.course;
    const suggested = Number(props.defaultPackageLessons ?? 0);
    const packageCap = Number(course?.total_lessons ?? 0);
    const unitPrice = Number(
        course?.lesson_price ?? props.defaultUnitPrice ?? 0,
    );

    return {
        courseName: course?.name ?? null,
        packageLessons:
            Number.isFinite(suggested) && suggested > 0
                ? suggested
                : Number.isFinite(packageCap) && packageCap > 0
                  ? packageCap
                  : 0,
        packageCap:
            Number.isFinite(packageCap) && packageCap > 0 ? packageCap : 0,
        unitPrice: Number.isFinite(unitPrice) && unitPrice >= 0 ? unitPrice : 0,
    };
};

const courseDefaults = resolveCourseDefaults();

const todayDateString = () => {
    const d = new Date();

    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
};

const initialCollect =
    props.openMonthlyInstallments.find(
        (row) => row.status === 'overdue' || row.status === 'pending',
    ) ??
    props.openMonthlyInstallments[0] ??
    null;

const form = useForm<PaymentCreateFormData>({
    billing_mode:
        props.preferredBillingMode as PaymentCreateFormData['billing_mode'],
    student_id: props.student?.id || null,
    course_class_id: props.courseClass?.id || null,
    package_lessons: courseDefaults.packageLessons,
    unit_price: courseDefaults.unitPrice,
    installment_id: initialCollect?.id ?? null,
    amount: initialCollect ? Number(initialCollect.amount) : 0,
    lessons: initialCollect ? Number(initialCollect.billable_lessons) : 0,
    use_lesson_credit: true,
    override_amount: false,
    final_amount: null,
    discount_rule_id: null,
    payment_method: 'wechat',
    payment_date: todayDateString(),
    transaction_no: '',
    remark: '',
});

provide(paymentFormKey, form);

const isMonthly = computed(() => form.billing_mode === 'monthly');
const isMonthlyCollect = computed(
    () => form.billing_mode === 'monthly_collect',
);
const isLessons = computed(() => form.billing_mode === 'lessons');
const isFullOrLessons = computed(
    () => form.billing_mode === 'full' || form.billing_mode === 'lessons',
);

const selectedCollectInstallment = computed(
    () =>
        props.openMonthlyInstallments.find(
            (row) => row.id === form.installment_id,
        ) ?? null,
);

/** 兜底 1 个月；正常走后端 previewOpenCollectable 的 plan_months */
const monthlyPlanMonthCount = computed(
    () => props.monthlyOpenPreview?.plan_months ?? 1,
);

const monthlyCollectableMonths = computed(
    () => props.monthlyOpenPreview?.collectable_months ?? 0,
);

const monthlyEstimatedAmount = computed(() =>
    Number(props.monthlyOpenPreview?.estimated_amount ?? 0),
);

const monthlyEstimatedLessons = computed(() =>
    Number(props.monthlyOpenPreview?.billable_lessons ?? 0),
);

const applyCollectInstallment = (installmentId: number) => {
    const row = props.openMonthlyInstallments.find(
        (item) => item.id === installmentId,
    );
    form.installment_id = installmentId;

    if (!row) {
        return;
    }

    form.lessons = Number(row.billable_lessons);
    form.amount = Number(row.amount);
    form.unit_price = Number(row.unit_price);
};

const syncCollectAmountFromLessons = () => {
    const unit =
        selectedCollectInstallment.value?.unit_price ??
        courseDefaults.unitPrice;
    const lessons = Math.max(0, Number(form.lessons) || 0);
    form.lessons = lessons;
    form.amount = Math.round(lessons * unit * 100) / 100;
};

const installmentError = computed<string | undefined>(
    () =>
        (form.errors as unknown as Record<string, string | undefined>)
            .installment,
);

const applyCourseDefaults = () => {
    const defaults = resolveCourseDefaults();
    form.package_lessons = defaults.packageLessons;
    form.unit_price = defaults.unitPrice;
};

const changeBillingMode = (value: string) => {
    const mode: PaymentCreateFormData['billing_mode'] =
        value === 'monthly_collect'
            ? 'monthly_collect'
            : value === 'monthly'
              ? 'monthly'
              : value === 'lessons'
                ? 'lessons'
                : 'full';
    form.billing_mode = mode;

    if (
        mode === 'monthly_collect' &&
        props.openMonthlyInstallments.length > 0 &&
        !form.installment_id
    ) {
        applyCollectInstallment(props.openMonthlyInstallments[0]!.id);
    }

    if (
        mode === 'lessons' &&
        (!form.package_lessons || form.package_lessons <= 0)
    ) {
        form.package_lessons = 20;
    }

    if (mode === 'full') {
        applyCourseDefaults();
    }
};

/** 单价不展示，始终跟课程默认走 */
watch(
    () => courseDefaults.unitPrice,
    (price) => {
        form.unit_price = price;
    },
);

/** 手改开关用独立 ref，避免 Inertia useForm + Checkbox 布尔绑定失效 */
const overrideAmount = ref(false);
const finalAmountInput = ref<number | null>(null);

const {
    quote,
    quoteFailed,
    quoteBlocked,
    billableLessons,
    lessonsCredited,
    suggestedAmount,
} = usePaymentQuote(form, isFullOrLessons, props.quote);

const initialDiscounts: PaymentCreateDiscount[] = [];

const {
    discounts,
    selectedDiscount,
    discountAmount,
    discountedFinal,
    selectDiscount,
} = usePaymentDiscounts({
    form,
    quote,
    suggestedAmount,
    availableDiscounts: initialDiscounts,
});

const displayFinal = computed(() => {
    if (overrideAmount.value && finalAmountInput.value !== null) {
        return Number(finalAmountInput.value);
    }

    return discountedFinal.value;
});

const needsNoPayment = computed(
    () => billableLessons.value === 0 && !overrideAmount.value,
);

const { reminderDraft, reminderBaseline, copyReminder } = usePaymentReminder(
    () => {
        if (!props.student || !props.courseClass?.course) {
            return '';
        }

        return buildPaymentReminderText({
            studentName: props.student.name,
            parentName: null,
            classLabel: paymentReminderClassLabel(
                props.courseClass.course.name,
                props.courseClass.name,
            ),
            scheduleLabel: paymentReminderScheduleLabel(
                props.courseClass.start_time,
                props.courseClass.end_time,
            ),
            billableLessons: Number(billableLessons.value),
            unitPrice: Number(form.unit_price),
            totalAmount: Number(displayFinal.value),
        });
    },
);

watch(overrideAmount, (enabled) => {
    form.override_amount = enabled;

    if (enabled) {
        if (finalAmountInput.value === null) {
            finalAmountInput.value = discountedFinal.value;
        }
    } else {
        finalAmountInput.value = null;
        form.final_amount = null;
    }
});

const paymentStep = ref(1);

const canGoStep2 = computed(() => {
    if (!form.student_id || !form.course_class_id) {
        return false;
    }

    if (isMonthlyCollect.value) {
        return (
            !!form.installment_id && props.openMonthlyInstallments.length > 0
        );
    }

    if (isMonthly.value) {
        return true;
    }

    return Number(form.package_lessons) > 0;
});

const goPaymentStep = (step: number) => {
    if (step >= 2 && !canGoStep2.value) {
        toast.error(
            isMonthlyCollect.value
                ? '请先选择学员、班级与待付月份'
                : '请先选择学员、班级与缴费方式',
        );

        return;
    }

    paymentStep.value = step;
};

const submit = () => {
    if (isMonthly.value) {
        form.transform((data) => ({
            billing_mode: 'monthly',
            student_id: data.student_id,
            course_class_id: data.course_class_id,
            unit_price: resolveCourseDefaults().unitPrice,
            remark: data.remark || null,
        })).post('/admin/billing/payments', {
            onFinish: () => {
                form.transform((data) => data);
            },
        });

        return;
    }

    if (isMonthlyCollect.value) {
        form.transform((data) => ({
            billing_mode: 'monthly_collect',
            student_id: data.student_id,
            course_class_id: data.course_class_id,
            installment_id: data.installment_id,
            payment_method: data.payment_method,
            payment_date: data.payment_date,
            transaction_no: data.transaction_no || null,
            amount: data.amount,
            lessons: data.lessons,
            remark: data.remark || null,
            course_finish: props.courseFinish || undefined,
            student_finish: props.studentFinish || undefined,
        })).post('/admin/billing/payments', {
            onFinish: () => {
                form.transform((data) => data);
            },
        });

        return;
    }

    form.transform((data) => ({
        ...data,
        // 一次缴清 / 购买课次均走此分支；勿写死 full（否则 UI 选购买课次也会落库成一次缴清）
        billing_mode: isLessons.value ? 'lessons' : 'full',
        // 单价隐藏，提交时强制用课程默认单价
        unit_price: resolveCourseDefaults().unitPrice,
        use_lesson_credit: true,
        override_amount: overrideAmount.value,
        final_amount: overrideAmount.value
            ? Number(finalAmountInput.value ?? discountedFinal.value)
            : null,
    })).post('/admin/billing/payments', {
        onFinish: () => {
            form.transform((data) => data);
        },
    });
};
</script>

<template>
    <Head title="新增缴费" />

    <div class="space-y-6 p-6">
        <div class="flex items-center justify-between">
            <h1 class="text-2xl font-semibold tracking-tight">新增缴费</h1>
            <Link href="/admin/billing/payments">
                <Button variant="ghost" size="sm" class="gap-1">
                    <ArrowLeft class="size-4" /> 返回缴费记录
                </Button>
            </Link>
        </div>

        <div
            class="flex flex-wrap items-center gap-2 text-sm text-muted-foreground"
        >
            <button
                type="button"
                class="rounded-md px-2 py-1"
                :class="
                    paymentStep === 1
                        ? 'bg-primary/10 font-medium text-primary'
                        : 'hover:text-foreground'
                "
                @click="goPaymentStep(1)"
            >
                1. 对象与方式
            </button>
            <span aria-hidden="true">/</span>
            <button
                type="button"
                class="rounded-md px-2 py-1"
                :class="
                    paymentStep === 2
                        ? 'bg-primary/10 font-medium text-primary'
                        : 'hover:text-foreground'
                "
                @click="goPaymentStep(2)"
            >
                2. 确认费用
            </button>
            <span aria-hidden="true">/</span>
            <button
                type="button"
                class="rounded-md px-2 py-1"
                :class="
                    paymentStep === 3
                        ? 'bg-primary/10 font-medium text-primary'
                        : 'hover:text-foreground'
                "
                @click="goPaymentStep(3)"
            >
                3. 收款
            </button>
        </div>

        <div
            v-if="courseFinish || studentFinish"
            class="flex items-center gap-2 rounded-md border border-amber-300 bg-amber-50 px-3 py-2 text-sm dark:border-amber-900 dark:bg-amber-950/40"
        >
            <Info class="size-4 shrink-0 text-amber-600" />
            {{
                studentFinish
                    ? '学员结课缴清模式：月缴当月未结束也须先缴清，缴清后请回到学员结课页继续操作。'
                    : '课程结课缴清模式：月缴当月未结束也须先缴清，缴清后请回到结课页继续操作。'
            }}
        </div>

        <form class="space-y-6" @submit.prevent="submit">
            <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
                <TargetStepCard
                    v-show="paymentStep === 1"
                    :student="student ?? null"
                    :course-class="courseClass ?? null"
                    :students="students"
                    :course-classes="courseClasses"
                    :lesson-credit="lessonCredit"
                    :course-defaults="courseDefaults"
                    :has-open-monthly="hasOpenMonthly"
                    :open-monthly-installments="openMonthlyInstallments"
                    :is-monthly="isMonthly"
                    :is-monthly-collect="isMonthlyCollect"
                    :is-lessons="isLessons"
                    :installment-error="installmentError"
                    :can-go-step2="canGoStep2"
                    @change-billing-mode="changeBillingMode"
                    @reload="handleReload"
                    @apply-installment="applyCollectInstallment"
                    @sync-amount="syncCollectAmountFromLessons"
                    @apply-defaults="applyCourseDefaults"
                    @next="goPaymentStep(2)"
                />

                <FeeStepCard
                    v-show="paymentStep === 2"
                    v-model:override-amount="overrideAmount"
                    v-model:final-amount-input="finalAmountInput"
                    v-model:reminder-draft="reminderDraft"
                    :student="student ?? null"
                    :course-class="courseClass ?? null"
                    :course-defaults="courseDefaults"
                    :lesson-credit="lessonCredit"
                    :quote="quote"
                    :quote-failed="quoteFailed"
                    :quote-blocked="quoteBlocked"
                    :billable-lessons="billableLessons"
                    :lessons-credited="lessonsCredited"
                    :suggested-amount="suggestedAmount"
                    :discounts="discounts"
                    :selected-discount="selectedDiscount"
                    :discount-amount="discountAmount"
                    :display-final="displayFinal"
                    :needs-no-payment="needsNoPayment"
                    :reminder-baseline="reminderBaseline"
                    :is-monthly="isMonthly"
                    :is-monthly-collect="isMonthlyCollect"
                    :is-lessons="isLessons"
                    :selected-collect-installment="selectedCollectInstallment"
                    :monthly-plan-month-count="monthlyPlanMonthCount"
                    :monthly-collectable-months="monthlyCollectableMonths"
                    :monthly-estimated-amount="monthlyEstimatedAmount"
                    :monthly-estimated-lessons="monthlyEstimatedLessons"
                    @select-discount="selectDiscount"
                    @copy-reminder="copyReminder"
                    @back="goPaymentStep(1)"
                    @next="goPaymentStep(3)"
                />

                <CollectStepCard
                    v-show="paymentStep === 3"
                    :student="student ?? null"
                    :class-label="
                        courseClass
                            ? `${courseClass.course.name} · ${courseClass.name}`
                            : '—'
                    "
                    :course-defaults="courseDefaults"
                    :method-options="methodOptions"
                    :open-monthly-installments="openMonthlyInstallments"
                    :is-monthly="isMonthly"
                    :is-monthly-collect="isMonthlyCollect"
                    :selected-collect-installment="selectedCollectInstallment"
                    :monthly-plan-month-count="monthlyPlanMonthCount"
                    :monthly-collectable-months="monthlyCollectableMonths"
                    :monthly-estimated-amount="monthlyEstimatedAmount"
                    :monthly-estimated-lessons="monthlyEstimatedLessons"
                    :override-amount="overrideAmount"
                    :needs-no-payment="needsNoPayment"
                    :quote-blocked="quoteBlocked"
                    @back="goPaymentStep(2)"
                />
            </div>
        </form>
    </div>
</template>
