/**
 * 落库 payments.billing_mode
 */
export type PersistedBillingMode = "full" | "lessons" | "monthly";

/**
 * 新建缴费页可选模式：含请求侧「月缴收款」入口（不落库，写入仍为 monthly）
 */
export type PaymentCreateBillingMode = PersistedBillingMode | "monthly_collect";
