# 计费（Agent）

- 真相源：`docs/计费口径.md`；实现入口：`StudentCreditService::anchorQuote`（一次缴清）、购买课次 `billing_mode=lessons`、月缴独立。
- 落库模式：`full` | `lessons` | `monthly`。`monthly_collect` 只是 UI/请求「登记收款」，写入仍为 `monthly`。
- 月缴「上一个月收一个月」：常规可收/预计收费截止到**上月**；文案勿写「本月应收」。
- 月缴计划/可收月起点：`max(开课月, 报名月)` → 结课月；中途报名不建报名前空月。
- `openInstallmentsFor` / 普通 `collect` 只含**自然月已过完**的待付/逾期期；当月未结束不可选、不可收。
- 单独学员结算保留当月末次结算。课程结课则要求已结束期与当月期的待付／逾期实际应收全部先缴清；结课页链接以 `course_finish=1` 进入专用收款，允许当月按执行日实际到课收款，finish 不再代收。零应收期及未来期取消。共用纯 `quoteMonth` 重算，不能凭存量 `amount=0` 跳过。普通 collect 仍不含当月。
- 结课余额退现金不能凭 `TYPE_PURCHASE` 判定；`payment_method=carry`、补录、跨课程转入与人工调整均为非现金课次权益。现金部分汇总生成 `payment_id=null` 的独立结课退款凭证，不修改原缴费单状态；纯无实收只冲正，不生成零元凭证。
- 欠费名单用最近**非结转**缴费方式决定显示口径；结转（carry）只抵覆盖，不切购买课次轨。
- 开发可重置：禁止双报价引擎 / 存量 forever 分支；生产才冻结历史 `final_amount` 并人工个案。
- 改 `Payments/Create` 须覆盖：create preference、结转后欠费、月缴互斥相关测试。
