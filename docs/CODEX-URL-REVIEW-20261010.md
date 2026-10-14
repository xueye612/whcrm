# 宝塔 URL 调度入口复核

结论：暂不通过，暂不更新部署包。保留已通过的通知业务修正，仅补以下三项。

## 1. HTTP 测试隔离与证据（P1）

`tests/task_notify_url_http_test.php` 硬编码 root/root、crm_notify_test、两个端口，没有 CRM_TEST_DB_NAME 及一次性库标识检查，也没有验证被请求应用使用相同测试库与 mock 配置。开头和末尾 `DELETE FROM 5kcrm_task_notify_event` 删除全表；改写 webhook 不恢复，失败时也没有 finally 清理。仅凭库名不能证明可安全执行。

使用受控且带标识的测试库，启动独立应用配置和独立 mock 服务；不得修改工作区 database.php/cache/key 文件来切换实例。测试只删除本次拥有的数据，配置恢复及服务停止必须覆盖失败路径。

当前脚本 15 项断言并未覆盖报告中的空配置、未迁移、403 无副作用；等待期测试把 due_time 直接设过去，baseline 测试没有未登记超时样本，也没检查写入结果。补实际断言：两条迁移分别缺失、baseline 写开关、鉴权拒绝前后业务数据不变、未到 due_time 不发送、真实基线样本 dry-run 不写/execute suppressed。curl 必须检查传输错误，JSON 不得通过剥离任意前置字节才算成功。

Codex 未运行这份有破坏性风险的原 HTTP 测试。

## 2. 就绪检测缺少队列表（P2）

`TaskNotifyQueue::isReady()` 只检测 owner_version。队列表缺失而版本列存在时入口进入执行后返回 500，不是报告和要求中的未迁移 503。统一检测两条迁移所需结构，避免登记和处理口径不一致；用隔离实例分别覆盖缺表和缺列。

## 3. 输出及错误信息（P2）

`TaskNotify::respond()` 把任意缓冲输出拼接到 JSON，破坏 JSON 且可能带出调试内容。Codex 在隔离配置中输出无敏感值标记 PREOUTPUT-PROBE，实测 403 响应为 `PREOUTPUT-PROBE{"code":403,...}`。不要回显前置输出，返回标准框架 JSON Response；控制器当前没有继承 Controller，_initialize 不会自动运行，应在实际执行的初始化处关闭调试输出。

异常日志直接拼接 `$e->getMessage()`，不能证明“无 webhook/手机号/密钥”。错误日志需脱敏，响应统一保持简短。不要用 exit 手工输出绕开框架收尾。

## 本轮独立验证

- 隔离配置运行真实 HTTP 请求，缺密钥 403、baseline 写入关闭 403 通过；响应前置输出问题已复现。未切换业务配置、未发送真实群通知。
- 通知行为 98 项、收支授权 31 项、静态检查通过；两份新 PHP 文件语法及 git diff --check 通过。
- 原有 CLI 部署包保留；新 URL 版本须修正后复核再打包。
