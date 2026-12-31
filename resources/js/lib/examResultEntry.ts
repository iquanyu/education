export type ExamResultScore = number | string | null | undefined;

export type ExamResultDraftRow = {
    student_id: number;
    score: ExamResultScore;
    total_score: number;
    remark: string;
};

export type ExamResultBaselineStudent = {
    id: number;
    existing_score?: number | string | null;
    existing_total_score?: number | string | null;
    existing_remark?: string | null;
};

export const normalizeExamScore = (value: ExamResultScore): number | null => {
    if (value === '' || value === null || value === undefined) {
        return null;
    }

    const numeric = Number(value);

    return Number.isFinite(numeric) ? numeric : null;
};

/**
 * 相对服务端已存成绩的脏检查；仅展示已录入分不算未保存（老仓移植）。
 */
export const isExamResultDraftDirty = (
    rows: ExamResultDraftRow[],
    students: ExamResultBaselineStudent[],
    defaultTotalScore: number,
): boolean => {
    const studentsById = new Map(
        students.map((student) => [student.id, student]),
    );

    return rows.some((row) => {
        const student = studentsById.get(row.student_id);

        if (!student) {
            return (
                normalizeExamScore(row.score) !== null ||
                (row.remark ?? '') !== ''
            );
        }

        const baselineTotal = student.existing_total_score ?? defaultTotalScore;

        return (
            normalizeExamScore(row.score) !==
                normalizeExamScore(student.existing_score) ||
            Number(row.total_score) !== Number(baselineTotal) ||
            (row.remark ?? '') !== (student.existing_remark ?? '')
        );
    });
};
