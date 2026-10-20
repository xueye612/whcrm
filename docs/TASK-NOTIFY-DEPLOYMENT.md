# 任务钉钉通知：部署与现场验证说明

本次改动：台账新建零通知；任务创建通知延迟 60 秒（等待期负责人变更合并，发送窗口内的变更发送后协调补登记）；任务截止双阶段提醒（截止前 1 小时到期前提醒 + 超时提醒）；负责人分配通知；全部由后台命令处理，不依赖浏览器计时。

截止时间新约定：仅日期输入（`YYYY-MM-DD`）统一为该日 17:00:00（Asia/Shanghai）截止；明确时间输入保留时分秒。默认 16:00 发一次到期前提醒（`before_due`），17:00 仍未完成发超期提醒（`timeout`）；两类事件按 `task_id + stop_time` 版本独立去重（`before_due:{task_id}:{stop_time}` 与 `timeout:{task_id}:{stop_time}`），互不抵消。触发时刻为 16:00/17:00，实际送达受后台轮询间隔、执行耗时和钉钉网络影响，不承诺整点零延迟。

存量任务迁移到"原日期 17:00"使用独立工具（见第 8 节）。

## 1. 数据库迁移（新增表/列，不改既有数据）

在 CRM 数据库依次执行（均可重复执行）：

```bash
mysql -u<user> -p <crm库> < crm_php-master/sql/task_notify_event.sql      # 通知事件队列表
mysql -u<user> -p <crm库> < crm_php-master/sql/task_owner_version.sql    # task.owner_version 负责人变更版本列
```

- `5kcrm_task_notify_event`：dedup_key 唯一去重 + status/due_time 索引 + claim_token 领取标识 + sent_user_id 实际通知人。
- `5kcrm_task.owner_version`：负责人变更版本，由变更入口（`Task::updateDetTask` / `Ledger` 同步）在同一 UPDATE 语句内原子递增。**该迁移是正式启用任务通知的必要前置**：未部署时登记拒绝、`task:notify:*` 三个命令均报「未就绪」并以非零退出（不存在按秒级时间戳降级去重的运行模式——经验证降级会漏发最后一次变更的通知）。

## 2. 命令与调度入口

任务通知的处理改为两种等价入口，**正式调度只选一套**：

| 入口 | 用途 | 频率 |
| --- | --- | --- |
| `php think task:notify:process --limit=20` 或 URL `process` | 先扫描（超期+到期前）再处理到期事件 | 每 1 分钟 |
| `php think task:notify:scan-timeout --limit=200` 或 URL `scan` | 扫描登记超期 + 到期前事件 | 每 1 分钟 |
| `php think task:notify:baseline` 或 URL `baseline` | 历史积压基线（一次性） | 启用前手工 |

`process` 入口在处理前先完成必要扫描（两类事件各 limit=200，幂等），减少"扫描/处理"两条计划任务先后顺序带来的额外延迟；因此即便只保留 process 一条每分钟调度，提醒也会正常登记与发送。

### 2.1 宝塔「访问 URL」调度（用户已确认采用）

三个 HTTP 入口受同一专用密钥保护，复用 `TaskNotifyQueue`，不复制队列规则：

- `https://s.u956.com/index.php/work/task_notify/process?key=<密钥>`（每分钟）
- `https://s.u956.com/index.php/work/task_notify/scan?key=<密钥>`（每分钟）
- `https://s.u956.com/index.php/work/task_notify/baseline?key=<密钥>`（手工，默认 dry-run；`&execute=1` 写基线）

密钥配置：复制 `crm_php-master/config/task_notify_key.local.example.php` 为 `task_notify_key.local.php`（已 gitignore，不入库/部署包），填入 `url_key`（≥32 字节随机值，`php -r "echo bin2hex(random_bytes(32));"`）；或用环境变量 `TASK_NOTIFY_URL_KEY`。`baseline_allow_write` 仅首次启用时置 true，完成后改回 false 锁定。密钥缺失/错误（`hash_equals` 常量时间比较）返回 HTTP 403 且不查询业务表；未迁移返回 503；异常返回 500，详细错误记服务器日志且不输出密钥/webhook/手机号。

**安全提示**：URL 密钥会出现在宝塔计划任务配置与 Web 访问日志中，应限制这些内容的访问，并使用 HTTPS。入口不接受调用方控制事件类型/接收人/任意执行参数（process 固定 limit=20、scan 固定 200、baseline 仅 execute 开关）。

宝塔计划任务字段：

| 字段 | 填写 |
| --- | --- |
| 任务类型 | 访问 URL |
| 名称 | 任务通知-处理 / 任务通知-截止扫描 |
| 执行周期 | N 分钟（处理每 1 分钟；扫描每 1 分钟） |
| URL | 上面对应的 https URL（含 `?key=<密钥>`） |

### 2.2 CLI 调度（与 URL 二选一）

```cron
* * * * * cd /path/to/crm_php-master && php think task:notify:process --loop=12 --sleep=5 >/dev/null 2>&1
* * * * * cd /path/to/crm_php-master && php think task:notify:scan-timeout >/dev/null 2>&1
```

URL 与 CLI 不要同时启用（会重复处理/重复发送）。命令在查询失败或未迁移时输出错误并以非零退出。

### 2.3 首次启用顺序（重要）

1. 执行两个 SQL 迁移（缺一不可，owner_version 为必要前置）；
2. 配置密钥（`task_notify_key.local.php` 或环境变量 `TASK_NOTIFY_URL_KEY`）与测试群 webhook（设置→钉钉任务通知）；
3. 手工访问 baseline dry-run：`https://s.u956.com/index.php/work/task_notify/baseline?key=<密钥>` → 查看 `registered/scanned`；再 `&execute=1` 写入基线（cutoff 固定为本次访问时刻，只抑制此前已超期任务，不集中通知积压）；
4. 将 `baseline_allow_write` 改回 false 锁定 baseline 写入（不要在普通 scan 请求中反复运行 baseline，否则会抑制新超时任务）；
5. 添加两个宝塔计划任务（process 每分钟、scan 每 5 分钟）。

## 3. 行为要点

- 创建通知延迟 60 秒：等待期内多次变更负责人只通知最终负责人（发送时重读 `task.main_user_id`），不重置计时；发送窗口内（webhook 已发出、本地未标记 sent）的负责人变更由发送后协调补登记当前负责人的分配通知；创建通知发出后再变更负责人，登记分配通知走统一队列补发。
- 分配通知按「任务 + 真实负责人变更版本（task.owner_version）」去重（事件 `stop_time` 记录登记时的版本）：同一变更版本重复登记在 pending/sending/failed/sent 任意状态幂等（重试走原事件，不重置计数、不绕过重试上限）；真正再次接手（版本递增，含同一人再次接手与耗尽后接手）才建立新事件；同负责人重复提交（B→B）不递增版本、不登记、不重复通知。发送/重试前重读当前版本，已出现更新版本即取消旧事件（不会重试给旧负责人）。台账同步入口（`syncLedgerTaskOnUpdate`）与任务入口执行相同规则：等待期合并、已发出后按新版本登记（台账自身通知面向台账处理人，与任务定向分配通知不重复）。
- 事件登记与任务写入的事务边界（逐入口）：
  - work `save()`（直接建/项目任务）、台账自动建任务、台账转任务、发起测试任务：在调用方事务内登记，事务回滚则事件不落库（`tests/task_notify_behavior_test.php` 阶段 0 验证该语义）；
  - OA `save()` 与 Excel 导入：`Task::createTask` 未被事务包裹，任务先自动提交落库，事件随后独立插入；插入失败仅记日志（不产生孤儿事件）。
- 发送失败重试：首次发送 + 最多 3 次重试（共 4 次尝试），间隔 60/120/180/240 秒；重试时重新读取当前负责人；耗尽后标记 failed（`last_error` 可查）。webhook 未配置直接标记失败不重试。
- 并发领取：快照 CAS（id + 状态 + retry_count + next_attempt_time + due_time 全部匹配）+ 唯一 `claim_token`；完成/失败写回校验 token，旧快照/旧 token 不能再次领取或覆盖计数；僵死 sending（300 秒无进展）自动回收重试。
- 超时提醒：按 `task_id + stop_time` 版本去重；扫描与发送前均按最新状态排除已完成(status=5，含工作流终态完成)/已删除(ishidden=1)/已归档/无截止时间/截止时间已变更（延期后不发旧提醒，新版本由扫描再登记）/工作流辅助状态为「取消、暂缓」的任务（登记后才变更为取消/暂缓/完成的，发送前复查拦截）。
- 到期前提醒（before_due）：截止前 1 小时窗口内登记（仅 `stop_time - 3600 <= now < stop_time` 的任务），17:00 后不补发过时的到期前提醒（发送/重试前校验 `now < stop_time`，已到截止即取消，由超期提醒接管）；晚于 16:00 新建/改期但尚未截止的任务在下一轮扫描正常提醒。状态排除规则与超时提醒一致；16:00 已提醒、16:30 完成的任务在 17:00 不再提醒（timeout 事件发送前复查已完成即取消）。消息用「任务即将到期提醒」，显示实际截止日期时分与距截止时长，不显示"已超期"或负时长。
- 定向提醒：接收人=当前负责人，无负责人时兜底创建人，不 @所有人。钉钉身份解析：`admin_user_threeparty.key='dingtalk_userid'`（atUserIds）优先，其次 `admin_user.mobile`（atMobiles，需与钉钉注册手机号一致，正文含 `@手机号`）；均未绑定时发普通消息并写日志原因。
  - **绑定录入说明**：当前应用没有 `dingtalk_userid` 的写入入口，需通过 SQL/运维方式维护（示例：`INSERT INTO 5kcrm_admin_user_threeparty (user_id, `key`, value) VALUES (<CRM用户ID>, 'dingtalk_userid', '<钉钉企业内userId>')`），或在 `admin_user.mobile` 填写与钉钉注册一致的手机号；上线前用受控测试群验证 @ 是否生效（[官方文档](https://open.dingtalk.com/document/orgapp/custom-robot-access)）。
- Excel 批量导入的任务不发送创建通知（`_skip_create_notify`），避免刷屏（**待用户确认的策略**）。
- OA 模块建任务会发送创建通知（统一入口的自然结果，**待用户确认的策略**）。
- 台账新建（save）不再发送任何创建/分配通知；台账后续（更新触发）通知沿用原规则。

## 4. 已知边界（需知悉）

- **重复发送边界**：webhook 已成功送达但本地进程在标记 sent 前崩溃时，僵死回收会重试，可能造成同一条通知重复发送（钉钉 webhook 无幂等键，无法根治）。
- **@格式需现场验证**：`atMobiles`/`atUserIds` 按钉钉自定义机器人官方格式实现（官方文档页为动态渲染未能在线核对），上线前用测试群验证。
- 后台调度未部署时：事件只累积不发送，不影响业务。

## 5. 现场验证清单（用测试/mock webhook）

把 `crm_config` 中 `dingtalk_task_notify.webhook_url` 指向测试群或 mock 地址后：

1. 新建台账（非 BUG/需求分类，不建任务）→ 60 秒内群内零通知；
2. 直接建任务 / 项目任务 / 台账自动建任务（系统BUG 分类）/ 台账转任务 → 各自恰好一条创建通知，接收人为最终负责人；
3. 创建后 60 秒内连续换 2 次负责人 → 只收到一条、@ 最终负责人；发送后换负责人 → 收到一条负责人变更通知（新负责人）；
4. 构造事务回滚（如自动建任务抛错回滚）→ 队列表无事件残留；
5. 造一条 stop_time 已过期且未完成的任务 → 扫描登记、收到超时提醒；再延期 stop_time → 旧提醒取消、不发送；
6. 断开 webhook（错误 URL / 502 应答）→ 事件 failed 并按 60/120/180 秒重试 3 次后停止；恢复后新事件正常；
7. 未绑定手机号的账号作为负责人 → 消息正常发送（无 @），日志含「未绑定钉钉身份」；
8. 基线：执行 baseline --execute 后开扫描 → 历史积压不产生通知，仅 cutoff 后新增超期任务通知。

数据库观察：`SELECT status, COUNT(*) FROM 5kcrm_task_notify_event GROUP BY status;`

## 6. 行为测试（一次性测试库执行，禁止在业务库运行）

CLI 行为测试（隔离库，无 HTTP）：

```bash
php crm_php-master/tests/create_notify_test_db.php crm_notify_test
php crm_php-master/tests/create_notify_test_db_guard_test.php
CRM_TEST_DB_NAME=crm_notify_test php crm_php-master/tests/task_notify_static_test.php
CRM_TEST_DB_NAME=crm_notify_test php crm_php-master/tests/task_notify_behavior_test.php
CRM_TEST_DB_NAME=crm_notify_test php crm_php-master/tests/finance_edit_auth_behavior_test.php
```

HTTP 入口验证（一键编排：构建独立应用实例与 mock webhook、未就绪实例，启动三台本地服务，运行断言并清理；不修改工作区 config/database/key 任何文件）：

```bash
# 一次性测试库（含标识，供 CLI 行为测试；HTTP 编排器自建独占专用库，不依赖它）
php crm_php-master/tests/create_notify_test_db.php crm_notify_test
# 一键 HTTP 验证（自建专用库并销毁；可选 CRM_TEST_DB_NAME 仅作运行前后只读对照；
# 端口可用 URL_TEST_PORT_APP/MOCK/NOTREADY 覆盖）
php crm_php-master/tests/run_url_http_test.php
```

断言脚本 `tests/task_notify_url_http_test.php` 由编排器调用（需全部环境变量，直接运行会 SKIP）。覆盖：三入口路由、缺失/错误密钥与空配置 403 且业务数据无变化、正确密钥成功、多余参数忽略、未迁移（缺 owner_version）三入口 503；mock 通知验证重复访问不重复发送、创建等待期最终负责人、未到 due_time 不发送、扫描与处理行为、baseline dry-run 不写/execute 抑制/写入开关 403；响应必须为纯净 JSON（不剥离任何前置字节）、curl 传输错误视为失败。夹具仅限本次 marker 数据并 finally 清理/恢复。

就绪门槛（两条迁移统一检测）另由 `tests/task_notify_isready_test.php` 以隔离实例分别覆盖缺表、缺列、齐备。

## 7. 回滚

停掉两个调度即可停止发送；代码回滚不影响业务表。删除测试数据：`DROP TABLE IF EXISTS 5kcrm_task_notify_event;`（仅在确认放弃通知功能时）。

## 8. 存量任务截止时间迁移（17:00 统一）

独立工具 `crm_php-master/tools/migrate_task_due_time.php`（默认 dry-run，显式执行/核验/回滚；审计表见 `deployment/sql/20261019_task_due_time_forward.sql`，核验/回滚说明见同目录 verify/rollback_notes）：

```bash
php crm_php-master/tools/migrate_task_due_time.php                                    # dry-run：候选/变化数量、日期分布、脱敏样本、新截止已过去数量
php crm_php-master/tools/migrate_task_due_time.php --execute [--executed-by=姓名]     # 执行（逐任务事务 + 条件更新 + 审计 + 通知事件衔接）
php crm_php-master/tools/migrate_task_due_time.php --verify   --batch=<batch_id>      # 核验（含漂移清单数量）
php crm_php-master/tools/migrate_task_due_time.php --rollback --batch=<batch_id>      # 回滚（逐任务事务；状态/截止漂移进入冲突清单）
```

执行顺序建议：发布新代码 → 暂停两条通知调度并确认无 sending 在途事件 → dry-run 评审 → `--execute` → `--verify` → 恢复调度。通知衔接：新截止时间已过去的任务插入新版本 suppressed 隔离事件（继承基线语义，避免"零点变 17:00"重复超期提醒）；旧版本 pending/failed 事件不改动（发送前 stop_time 版本校验自然取消，回滚后自然恢复）；新截止在未来的任务由扫描按新时间登记。到期前窗口已经过去的历史任务不补发到期前提醒；迁移执行落在当天 16:00–17:00 之间时，尚未到期的当天任务在下一轮扫描正常提醒。
