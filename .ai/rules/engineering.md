# 新仓工程规则（Phase 0 新增，重构方案 §2.1/§2.3/§2.5 + 2026-12-30 拍板）

> 本文件与 `.ai/rules/index.md` 并列，为新仓结构性约束。老仓规则已全量迁入 `.ai/rules/` 与 `.cursor/rules/`。

## 1. 域间调用规则

- 域间只能通过 Service / Action 的公共方法互调；**禁止跨域直接 use 对方 Model 内部关系**（含 `with()`、`->students()` 等关系方法）；
- 跨域读一律走对方 `Query/` 服务；跨域写只能触发对方 Action；
- 每域一个 ServiceProvider，注册进 `app/Providers/DomainServiceProvider.php`，路由文件放 `routes/admin/{domain}.php`；
- 状态跃迁一律走 `App\Support\AssertTransition::assert()`（矩阵 §6 实现纪律：不引状态机库）。

## 2. 单文件行数上限

- **后端**：Controller < 200 行；Service / Query 拆小；God class 禁止（重构方案 §2.2 拆分表是蓝本）；
- **前端**：单 Vue 文件 > 400 行必须拆（重构方案 §2.3 硬性约束）。

## 3. DTO-PII 规则

- 响应组装统一走域 Query 返回的 DTO，**禁止 Controller 直传 Model/数组**；
- DTO 属性级声明可见性（`#[Sensitive]`），序列化时按当前用户角色统一脱敏（Access 域中央处理）；
- 手机号仅 admin/staff 可见全量，teacher 一律脱敏；废除手动 `PhoneMask::shouldMaskFor` 散点接线（P1-4）。

## 4. 报名唯一性约束（2026-12-30 拍板）

- **学员 × 课程至多一条 active 报名**：唯一索引兜底（`enrollments` 唯一索引：student_id + course_id + 区分 active 的部分索引，或服务层断言）+ fail-loud 测试；
- 老仓 `duplicateEnrollmentBlocker` 是对旁路写史的数据卫生断言，新仓铁律 3 已消灭旁路写，**该 blocker 不移植**（FinishClass 与课程结课均不保留），违反唯一约束即程序缺陷，测试即红。

## 5. 域内骨架

每域固定六目录：`Models/ Policies/ Query/ Services/ Actions/ Data/`。不建空域目录——域随 Phase 落地才建（Phase 0 仅有 Access 示范域）。

## 6. 工作重心（2026-12-30 用户指示）

精力放在 **UI 设计与交互体验**，而非文字。每个功能先出可点的原型，再补必要文档；验收以界面可用为准。
