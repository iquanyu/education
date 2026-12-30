/**
 * 催费文案（老仓 lib/paymentReminder 移植）。句式与后端口径保持一致；改文案时两边一起改。
 */

export type PaymentReminderInput = {
    studentName: string;
    parentName?: string | null;
    classLabel: string;
    scheduleLabel?: string | null;
    billableLessons: number;
    unitPrice: number;
    totalAmount: number;
};

export function paymentReminderGreeting(
    studentName: string,
    parentName?: string | null,
): string {
    const parent = (parentName ?? '').trim();

    if (parent !== '') {
        return parent;
    }

    const student = studentName.trim();

    return student !== '' ? `${student}家长` : '家长';
}

export function paymentReminderClassLabel(
    courseName: string,
    className?: string | null,
): string {
    const course = courseName.trim();
    const classPart = (className ?? '').trim();

    if (course !== '' && classPart !== '') {
        return `${course}·${classPart}`;
    }

    return course !== '' ? course : classPart;
}

export function paymentReminderMoney(amount: number): string {
    const rounded = Math.round(amount * 100) / 100;

    if (Math.abs(rounded - Math.round(rounded)) < 0.001) {
        return String(Math.round(rounded));
    }

    return rounded.toFixed(2);
}

export function buildPaymentReminderText(input: PaymentReminderInput): string {
    const greeting = paymentReminderGreeting(
        input.studentName,
        input.parentName,
    );
    const schedule = (input.scheduleLabel ?? '').trim();
    const label = input.classLabel.trim();
    const classPart =
        label === ''
            ? schedule !== ''
                ? schedule
                : '本班'
            : schedule !== ''
              ? `${label}（${schedule}）`
              : label;
    const price = paymentReminderMoney(input.unitPrice);
    const total = paymentReminderMoney(input.totalAmount);
    const billable = Math.max(0, Math.floor(input.billableLessons));

    // 只写本期收费节数；课表剩余/赠课不进催费文案
    return `${greeting}你好，${classPart}，本期 ${billable} 节，每节 ¥${price}，合计 ¥${total}，麻烦安排缴费。`;
}

/** 课表时段标签（老仓后端 PaymentReminderText::scheduleLabel 的前端版） */
export function paymentReminderScheduleLabel(
    startTime?: string | null,
    endTime?: string | null,
): string {
    const start = (startTime ?? '').trim();
    const end = (endTime ?? '').trim();

    if (start !== '' && end !== '') {
        return `${start}-${end}`;
    }

    return start || end || '';
}

export async function copyTextToClipboard(text: string): Promise<boolean> {
    const value = text.trim();

    if (value === '') {
        return false;
    }

    try {
        if (navigator.clipboard?.writeText) {
            await navigator.clipboard.writeText(value);

            return true;
        }
    } catch {
        // fall through
    }

    try {
        const el = document.createElement('textarea');
        el.value = value;
        el.setAttribute('readonly', '');
        el.style.position = 'fixed';
        el.style.left = '-9999px';
        document.body.appendChild(el);
        el.select();
        const ok = document.execCommand('copy');
        document.body.removeChild(el);

        return ok;
    } catch {
        return false;
    }
}
