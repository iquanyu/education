# `.ai/rules` 索引

改代码前：按路径匹配下表，读对应规则；并 `grep -rin 'keyword' .ai/rules` 补漏。

全局约束（Cursor alwaysApply，同步在 `.cursor/rules/`）：

| 规则                           | 文件                                                |
| ------------------------------ | --------------------------------------------------- |
| 删多余 UI 文案；删不懂就重布局 | `../.cursor/rules/ui-delete-before-decorate.mdc`    |
| 用户 / 开发 / Agent 三者体验   | `../.cursor/rules/triple-experience.mdc`            |
| 开发期不做旧数据兼容分支       | `../.cursor/rules/no-legacy-data-compat-in-dev.mdc` |
| 适合规划时切 Plan              | `../.cursor/rules/auto-switch-plan-mode.mdc`        |

按路径：

| Glob / 范围                   | 规则                                                                          |
| ----------------------------- | ----------------------------------------------------------------------------- |
| Admin Show/Edit/Create        | `../.cursor/rules/admin-detail-chrome.mdc`                                    |
| 缴费 / 欠费 / 课次服务        | `billing.md`（下文）与 `../.cursor/rules/pending-lesson-package-payments.mdc` |
| 班级 / 考勤 / 导出 / 课时统计 | `finished-history.md`（结课后历史不得按在读过滤）                             |

计费以 **`docs/计费口径.md` + `anchorQuote`** 为准；**勿按 `docs/操作文档.md` 旧「固定包 − 已开」段实现**（该段已改写为锚点口径摘要）。
