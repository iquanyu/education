# 计费（Agent）

- 真相源：`docs/计费口径.md`；实现入口：`StudentCreditService::anchorQuote`（一次缴清）、购买课次 `billing_mode=lessons`、月缴独立。
- 落库模式：`full` | `lessons` | `monthly`。`monthly_collect` 只是 UI/请求「登记收款」，写入仍为 `monthly`。
- 月缴「上一个月收一个月」：常规可收/预计收费截止到**上月**；文案勿写「本月应收」。
- 月缴计划/可收月起点：`max(开课月, 报名月)` → 结课月；中途报名不建报名前空月。
- `openInstallmentsFor` / 普通 `collect` 只含**自然月已过完**的待付/逾期期；当月未结束不可选、不可收。
- 单独学员结算保留当月末次结算。课程结课则要求已结束期与当月期的待付／逾期实际应收全部先缴清；结课页链接以 `course_finish=1` 进入专用收款，允许当月按执行日实际到课收款，finish 不再代收。零应收期及未来期取消。共用纯 `quoteMonth` 重算，不能凭存量 `amount=0` 跳过。普通 collect 仍不含当月。
- 结课余额退现金不能凭 `TYPE_PURCHASE` 判定；`payment_method=carry`、补录、跨课程转入与人工调整均为非现金课次权益。现金部分汇总生成 `payment_id=null` 的独立结课退款凭证，不修改原缴费单状态；纯无实收只冲正，不生成零元凭证。
- 欠费名单用最近**非结转**缴费方式决定显示口径；结转（carry）只抵覆盖，不切购买课次轨。
- 转班余额结转（transferCourseBalance）：正余额按 lot 逐笔（转出 adjust 负向**不写 source_ledger_id**——会被识别为补录冲正；转入现金侧写 carry 带 payment_id + source_ledger_id 指向转出行）；负余额与无流水余额按非现金整体结转，不凭空产生现金口径；同课程转班不迁移（lessons_moved=0）。
- 对账：候选=paid/refunded；流水号精确优先 → 金额+日期命中池唯一才自动匹配（支付方式只收窄歧义，唯一次优先）；system_only=区间内未被任何行匹配的候选；行内有流水号且缴费单为空才回写。导入支持 csv（模板即 csv）与 xlsx（日期为 Excel 序列数，手工换算不引 PhpSpreadsheet）。
- 现金日报：carry 单列不计实收；退款明细 payment_id 为空 = 结课余额退款标签（Phase 7 台账）。
- 财务报表缓存：键 `financial-report:v{version}:{role}:{from}:{to}` TTL 5 分钟；**全部资金写路径**（createPaidPayment/refundPayment/settleAndFinish/collect）commit 后调 `FinancialStatsService::forgetReportCache()` 升版；统计口径 paid 且 method≠carry。
- 开发可重置：禁止双报价引擎 / 存量 forever 分支；生产才冻结历史 `final_amount` 并人工个案。
- 改 `Payments/Create` 须覆盖：create preference、结转后欠费、月缴互斥相关测试。
