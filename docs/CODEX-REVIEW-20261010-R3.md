# Codex R3 复核：暂不通过

已独立复跑：通知行为 73、财务授权 31、静态 77 项通过；PHP 7.3.4／7.4.33 两运行时行为测试均通过，本轮五个 PHP 文件语法检查及 diff 检查通过。取消状态发送前复查、配置事务回滚、耗尽时重读接收人均已修正。本轮未改业务代码，也未运行新增建库脚本。

## 交 GLM 修正的三项

1. **P1：秒级时间不是可靠的负责人变更版本。** `TaskNotifyQueue.php:113,132` 用 `task.update_time` 判断同一变更，但生产 `Task.php:711` 写 `time()`，同一秒内多次转派可能同版本。隔离库补测：固定同一个秒级时间戳，B→C→B 各次均处理发送，实际只发两条，最后 B 被抑制。现有测试 `task_notify_behavior_test.php:145-150` 人为递增时间戳，模拟了生产不存在的保证。使用真实、单调且并发安全的负责人变更版本（与负责人更新一起落库）；重复通知登记不能生成新版本。补测真实更新入口的快速连续转派，不用修改测试时间戳掩盖问题。

2. **P1：可重试失败状态下同一变更登记不幂等。** `registerAssignEvent()` 只合并 pending/sending、只查 sent 版本，遗漏 failed。实际：登记 B → 首次发送失败 → 任务未变又登记 B，出现两条事件；恢复传输后发送两条相同分配消息。不能用 `COUNT(*)+1` 的序号冒充变更身份。用 `任务+真实变更版本` 的唯一键覆盖 pending、sending、failed、sent 等状态，重试操作更新原事件；真正再次接手才建立新事件。验证可重试失败期间及耗尽后同版本登记不会绕过重试上限、恢复后不重复通知，登记并发也幂等。

3. **P1：新建测试库工具可删除业务库，测试入口也未真正识别一次性库。** `tests/create_notify_test_db.php:27` 无条件 DROP 传入的目标；仅检查名称字符及环境变量是否相同。默认未设置环境变量时，误传 `crm` 就会删除当前业务库；误传其他已有库也会直接删除。改为只允许受控测试库命名、明确拒绝配置中的业务库、默认已有库即报错而非删除，并写入/验证一次性库标识。两套行为测试目前只检查环境变量非空，`CRM_TEST_DB_NAME=crm` 仍能进入写入流程，也需拒绝业务库和无测试标识的库。相关负例用不存在的目标／mock PDO 验证，不得通过实际删除业务库验证保护。

## 本轮独立复现

在 GLM 保留的 `crm_notify_test` 内用 mock transport 和事务回滚补测，原库未写入、未发送真实通知：

```text
Same-second B -> C -> B notifications: 2 (expected 3)
Same change registered again while retryable failed: 2 events (expected 1)
Duplicate assignment notifications after recovery: 2 (expected 1)
```

脚本：`%TEMP%\codex-whcrm-review-20261010\r3-edge.php`。原有行为测试不设置 CRM_TEST_DB_NAME 时 exit 2 的保护已独立验证，但这不等于设置了错误库名也安全。GLM 保留的测试库本轮未删除，夹具和 mock 配置随事务回滚。

前端无新增变更，沿用上一轮独立构建结果。开发库 webhook 原值丢失已如实说明，不能靠猜测恢复；实际需要该配置时由用户重新录入。记录 800、真实群 @、调度及界面截图仍待现场验证。修正后只需交回这三项的 diff 和对应实际验证，避免重复完整历史交付说明。
