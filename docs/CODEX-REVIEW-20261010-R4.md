# Codex R4 复核：暂不通过

已修正并独立验证：部署 owner_version 后同秒连续转派、同版本失败/耗尽幂等；建库工具的业务库/命名/已有库检查；行为测试库标识校验。PHP 7.3.4、7.4.33 下通知 87、授权 31 项行为测试通过，静态 88 项通过，本轮八文件语法与 diff 检查通过。前端本轮无变更，沿用此前独立构建结果。

## 交 GLM 的四项修正

1. **P1：台账同步负责人缺少通知登记。** `Ledger.php::syncLedgerTaskOnUpdate()`（844 起）递增 owner_version，却未调用合并判断/分配事件登记。实测：创建通知已发，任务转给 B 产生待发送版本；台账把处理人改为 C，任务版本递增，队列取消 B 的旧事件，但没有 C 的新事件，最终 **0 条任务通知**。在实际同步成功后统一执行与任务变更入口相同的通知登记规则（等待期合并，创建通知已发后按新版本登记）。原台账通知不是该任务队列的定向分配通知；如会重复，应在确认范围内合并。补测实际台账同步入口。

2. **P1：没有真实变更也递增版本、重复通知。** `Task.php::updateDetTask()` 的 main_user_id 分支不比较原负责人，notifyEvent 无条件设置，718 起随之递增版本。实测真实入口连续提交 B→B，得到 **2 条通知**，实际只有一次负责人变化。重复请求/同负责人提交不应递增变更版本或登记分配通知；在数据库更新条件或事务内保证负责人确实改变时才推进版本，并核查其他实际负责人写入入口。测试覆盖相同负责人重复提交，不要只测试重复调用 registerAssignEvent。

3. **P1：新增保护测试自身仍无保护地删除固定库名。** `tests/create_notify_test_db_guard_test.php:65,79,87` 对 `crm_guardprobe_test`、`crm_nomarker_test`、`crm_guardfresh_test` 先执行无条件 DROP，不判断已有库归属或标识，绕过刚修好的建库工具。不要用删除既有数据库准备测试。使用运行时唯一名称，预先确认不存在；只清理由本次运行创建且标识/归属验证通过的库，异常也通过 finally 清理。**本轮没有运行这个脚本**，其 12 项通过仅为 GLM 报告，不能视为 Codex 独立通过。

4. **P2：降级保证不成立，测试放宽掩盖漏通知。** 未部署 owner_version 时仍按秒级版本去重，实测同秒 A 的分配通知发送后改为 B，第二次登记命中同一 sent 事件，**最终 B 没有收到通知**。交付中“仍通知最终负责人”不成立；降级测试仅断言曾发送给最终 B（B→C→B 中 B 早已收到），不证明最后一次变更被通知。将 owner_version 迁移列为正式启用通知的必要前置，在缺列时明确报未就绪并阻止启用处理，而不是用弱断言宣称功能通过；普通业务兼容策略与通知验收应分开说明。若要支持完整降级，需另行实现并验证，不能默默改变确认后的行为。

## 独立复现与边界

真实模型更新入口、台账同步方法、mock transport、事务回滚，输出：

```text
Ledger B -> C before dispatch: 0 notifications
Original assignment event: canceled
Set identical owner B twice: 2 notifications (expected 1 actual change)
Degraded same-second A -> B: 1 total notification(s); final B notified=NO
```

补测脚本在 `%TEMP%\codex-whcrm-review-20261010\r4-edge.php`、`r4off-edge.php`。正常版本用 GLM 保留的 crm_notify_test；降级仅在 Codex 本轮新建的 crm_codex_r4off_test 中移除版本列，结束后删除该自建库。未写现有业务库、执行生产迁移或发真实通知，GLM 的保留测试库未删除。

记录 800、真实群 @、后台调度和界面截图仍待现场；Excel 导入静默、OA 创建及取消/暂缓策略仍待确认。本轮仅新增复核文档。GLM 修正后交上述四项 diff 与对应验证，不用重写历史交付记录。
