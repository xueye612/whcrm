# P0/P1 修复复核简报（20260915）

> 供独立复核（Codex/人工）使用的改动说明。复核对象为工作区未提交改动（`git status` 中的 M/?? 文件）。
> 原始需求：`docs/project-analysis/TECHNICAL-BUG-REMEDIATION-PLAN-20260915.md`。

## 0. 复核方法建议

```powershell
# 1. 查看全部改动
git status --porcelain
git diff --stat

# 2. 语法检查（PHP 7.3，phpstudy 自带）
& "E:\phpstudy_pro\Extensions\php\php7.3.4nts\php.exe" -l <file>

# 3. 回归测试（本次新增 4 个，全部应通过）
& "E:\phpstudy_pro\Extensions\php\php7.3.4nts\php.exe" crm_php-master\tests\work_member_mytask_test.php
node crm_web-master\tests\p0MemberPermission.test.js
node crm_web-master\tests\p0MyTaskScope.test.js
node crm_web-master\tests\p1MobileLedger.test.js

# 4. 前端全量（23/24 通过；p5Reward 为上游预存在失败，见 §6）
cd crm_web-master; npm run test:unit; npm run lint

# 5. 冒烟（未登录应返回 code=101 的 JSON，而非 500）
POST http://127.0.0.1/index.php/work/task/myTask
POST http://127.0.0.1/index.php/work/work/read
POST http://127.0.0.1/index.php/work/work/ownerList
```

数据库（本机 MySQL 5.7.26，库 `crm`，root/root，表前缀 `5kcrm_`）。

---

## 1. 改动文件清单

### 后端（crm_php-master）
| 文件 | 关键位置 | 内容 |
|---|---|---|
| `application/work/traits/WorkAuthTrait.php` | :20 `isSystemAdmin()`、:38 `canManageProjectMembers()`、:72 `getRuleList()` | 新权限层（见 §2） |
| `application/work/controller/Work.php` | :89 `save()`、:153 `read()`、:251 `ownerAdd()`、:291 `ownerDel()`、:326 `ownerList()`、:566 `addUserGroup()` | 成员管理接口收口（见 §2） |
| `application/work/model/Work.php` | :333 `addOwner()`、:406 `delOwner()`、:452 `ownerList()` | 事务化 + 校验（见 §2） |
| `application/work/model/Task.php` | :1221 `getMyTaskList()`、:1491 `getMyTaskScopedTaskIds()`、:1515 `myTaskTimeConditions()`、:1606 `getSplicingSortParam()` | 统一范围查询（见 §3） |
| `application/work/controller/Task.php` | :171 `excelExport()`、:385 `myTask()` | 范围入口与导出复用（见 §3） |
| `application/oa/logic/TaskLogic.php` | :90-91、:124 | 导出支持外部范围（见 §3.4） |
| `application/common.php` | :2230 `workManagerGroupId()` | 内置项目管理角色 ID 辅助函数 |

### 前端（crm_web-master）
| 文件 | 内容 |
|---|---|
| `src/views/pm/project/index.vue` | `canManageMembers` 状态（API 下发），成员入口/showSet/members 面板统一依赖 |
| `src/views/pm/project/components/Members.vue` | `canManage` prop 替代 `isOpen != 1 && permission.setTaskOwnerUser` |
| `src/views/pm/project/components/ProjectSettings.vue` | 成员 tab 操作依赖 `canManage` |
| `src/views/pm/task/index.vue` | 范围下拉/管理员视图/负责人与参与人拆分/时间枚举/include_done/总数徽标/父任务与项目名/导出同口径 |
| `src/views/mobile/ledger/MobileLedgerList.vue` | 重写：三层卡片/筛选抽屉/请求序号/分页修复/骨架屏等（见 §4） |

### 数据库与测试（新增）
- `deployment/sql/20260915_work_user_unique_member_{precheck,forward,verify}.sql`
- `crm_php-master/tests/work_member_mytask_test.php`
- `crm_web-master/tests/{p0MemberPermission,p0MyTaskScope,p1MobileLedger}.test.js`

---

## 2. P0-1 项目成员管理

### 2.1 权限口径（复核重点）

`canManageProjectMembers(workId, userId)`（WorkAuthTrait.php:38）判定顺序：

1. 项目必须有效：`work.ishidden=0` 且 `status=1`，否则 false；
2. `isSystemAdmin(userId)`：`user_id===1` 或在 `admin_access` 中属于 `group_id=1`（与 `User::getAdminId()` 同口径）→ true；
3. 查 `work_user`（`work_id+user_id`）：
   - **无行** → 回退创建人身份（历史数据兼容，见 §5.2 work=1）：`create_user_id===userId` → true，否则 false；
   - 有行 → `getRuleList(workId, userId, 实际group_id)` 的 `setWork` → 布尔。

`getRuleList()`（:72）放行顺序：系统管理员 → 内置项目管理角色（`workManagerGroupId()`=1）→ 角色 rules 含该规则 → 创建人。

**关键决策**：公开项目默认角色（`work.group_id`）**不参与**成员管理判定（"公开可见不等于可管理"）。注意 `checkWorkOperationAuth()`（:136）仍保留旧行为（公开项目用默认角色评估任意登录用户），用于 `update/archive/delete` 等项目编辑动作——这是有意保留的双轨，复核时请确认该差异是否接受。

### 2.2 接口行为

| 接口 | 变化 |
|---|---|
| `work/work/read` :153 | 删除按 `user_id` 裸查角色的 is_open 篡改 hack；新增返回 `can_manage_members` |
| `work/work/save` :89 | 修复创建人未真正写入成员的未用变量 bug（`$owner_user_id[]`），现在 `array_values(array_unique([...创建人]))` |
| `work/work/ownerAdd` :251 | 权限改用 `canManageProjectMembers`；失败写审计日志（不含成员名单） |
| `work/work/ownerDel` :291 | 同上 |
| `work/work/ownerList` :326 | 新增 `checkWork()` 查看权限校验（私有项目非成员/非管理员 → 拒绝） |
| `work/work/addUserGroup` :566 | `canManageProjectMembers` + 事务 + 角色/停用用户校验；冗余 `work.owner_user_id` 同步与 work_user 更新**同一事务**；保留创建人 `types=1` 不被降级 |

### 2.3 模型事务（Work.php）

`addOwner()`（:333）：
- 差集计算：`WorkMemberDiff::resolve(existing, newOwner, creator)`（`application/work/logic/WorkMemberDiff.php`，纯逻辑、无 DB 依赖，有独立行为测试）。目标成员 = 提交成员 ∪ 创建人；新增 = 目标 − 事实表现有成员；删除 = 事实表现有成员 − 目标（**排除创建人**）。**不读取 `work.owner_user_id` 冗余字段**（历史数据可能漂移，见 §5.3）；
- 校验：项目存在；新增成员必须 `admin_user.status=1`；`group_id` 合法（内置 1 或 `admin_group pid=5 types=7`）；
- `Db::startTrans()`：insertAll 新增集 → 差集删除 → 以事实表最终成员同步 `work.owner_user_id` → commit；异常 rollback；
- `createData()` 检查 `addOwner()` 返回值，失败抛出异常触发外层回滚（项目与成员不产生半成品）。

`delOwner()`（:406）：创建人直接拒绝；`types=1` 拒绝；事务删除 work_user 行 + 同步冗余。

**嵌套事务说明**：`createData()` 外层 `$this->startTrans()` 内调用 `addOwner()`（内层 `Db::startTrans()`）。TP5.0 通过 transTimes 计数 + SAVEPOINT 支持嵌套，两层最终同一连接，行为正确。复核时可确认 `thinkphp/library/think/db/Connection.php` 的 `startTrans/commit/rollback` 实现。

### 2.4 已知语义变化（复核确认项）

1. `ownerList` 现在需要项目可见性（原来登录即可枚举任意项目成员）——前端调用均传 `work_id`，行为兼容；
2. `getRuleList` 对系统管理员全放行：原来系统管理员非成员时对私有项目只能靠 `checkWork` 的 `in_array(1/7, adminGroupTypes)` 查看权限，编辑动作会被拒（即"项目无法添加成员"根因之一）；
3. `addUserGroup` 现在会把 `group_id` 非法值拒绝（原来直接写入）。

---

## 3. P0-2 我的任务范围与筛选

### 3.1 统一范围（model/Task.php:1221 `getMyTaskList`）

scope 白名单：`related | responsible | participated | created | pending_acceptance | all`。

| scope | 条件（查询构造器） |
|---|---|
| related（默认） | `create_user_id=uid OR main_user_id=uid OR owner_user_id LIKE '%,uid,%' OR task_id IN (task_workflow.acceptance_user_id=uid) OR task_id IN (task_test_ext.reviewer_user_id=uid)` |
| responsible | `main_user_id=uid` |
| participated | `owner_user_id LIKE '%,uid,%' AND main_user_id<>uid`（与我负责的互斥） |
| created | `create_user_id=uid` |
| pending_acceptance | `task_id IN (SELECT task_id FROM task_workflow WHERE acceptance_user_id=uid)`（TP5 闭包子查询） |
| all | 无用户条件，**仅管理员**（控制器 :400 与模型双重校验，非管理员返回 code=102） |

`view_user_id`：仅管理员，把范围条件的目标用户切换为指定人；普通用户携带该参数 → 102。

### 3.2 筛选与一致性（复核重点）

- **筛选不可覆盖范围**：范围条件以独立闭包拼装；负责人筛选是 `main_user_id=X` 的 AND 条件（修复了原"负责人筛选清空用户范围导致越权"）；
- **count=列表**：单次查询取全量后按 `is_top` 在 PHP 分组计数（原实现 count 在 W/R/K、status 条件之前，计数偏大）；
- **默认排除**：`status<>5`（`include_done=1` 时包含）、`is_archive=0`（`include_archive=1` 时包含）、`ishidden=0`；
- **子任务**：移除 `pid=0`，子任务进入结果并带 `pname`；
- **时间枚举** `myTaskTimeConditions()`（:1515）：字符串 `today/tomorrow/week/month/overdue/nodeadline/updated_today`，兼容数字 1~7；全部返回 `[field, exp, value]` 三元组经构造器转义。周口径改为周一起始（修复原 `date('w')` 周日错位）；
- **搜索参数化**：`where('task.name','like',...)` 构造器转义，替代原字符串拼接（controller 原 :391 注入点已随 myTask 重写移除）；
- **批量补充**：子任务数/评论/附件/关联/工作流/标签/负责人/父任务名全部改分组批量查询（原逐任务 N+1）；
- 响应每组带 `scope / is_admin / total_count / view_user_id` 元信息（前端据此渲染管理员视图）。

### 3.3 兼容

旧参数 `only_mine`→`responsible`、`only_participate`→`participated`（controller :395-398）；旧数字 `time_type` 兼容。原 `getProjectTaskList()`（:1064）未改动，其他调用方不受影响。

### 3.4 导出复用（安全修复）

`work/task/excelExport`（controller :171）：工作台导出（无 `work_id` 且 `is_top>0`）时，用 `getMyTaskScopedTaskIds()`（模型 :1491，内部直接复用 `getMyTaskList`）计算同一范围的 task_id 集合，传 `_scope_task_ids` 给 `oa/logic/TaskLogic::getDataList`（:90-124：追加 `task_id IN` 且不再强制 `pid=0`）。

**导出与列表同口径**：`scope/view_user_id/include_done/时间/状态/W/R/K/参与人` 等筛选参数由前端同值透传，全部经统一范围对象应用于 task_id 计算（`include_done` 不再被服务端强制置 1，跟随列表"已完成"开关）。普通用户携带 `scope=all` 或 `view_user_id` 在 excelExport 与模型双重拒绝（code=102）。

**修复的越权**：原 TaskLogic `is_top>0` 分支完全没有用户范围条件——任何登录用户可导出全库任务。现在与列表同口径。

### 3.5 前端（pm/task/index.vue）

- 范围下拉 6 项（管理员多"全部任务"）+ 管理员"查看人员"选择（`view_user_id`）；管理员标记取自接口（`res.data[0].is_admin`），非前端自声明；
- 负责人（`main_user_id`）与参与人（`owner_user_id`）拆分为两个筛选；
- 时间快捷项直传字符串枚举（原来后端只认数字，实际不生效——本次打通）；
- "已完成"开关 → `include_done`；卡片新增父任务名（`pname`）与项目名（`work_name`）；工具栏显示"当前范围 · 共 N 项"；
- 导出按钮携带与列表相同的 scope/筛选参数。

---

## 4. P1 移动端台账列表（MobileLedgerList.vue 重写）

- **卡片三层**：①分类 + 状态徽标 + "久未处理"（未完成且反馈>7 天，纯展示层口径）+ "已转任务"标记（`task_id>0`，点击仍进台账详情，不新增路由）；②标题与清洗后描述摘要（各两行截断，strip 标签/实体）；③客户·合同 / 处理人·反馈人 / 反馈时间 / 记录数（`record_count`）；
- **首屏单请求**：全部字段复用 `ledger/index` 已返回数据（`ledger.*`、customer/contract/handler 关联、`record_count`），无逐卡详情请求；
- **筛选**：状态 chips 单行横滚（`flex-wrap:nowrap` + overflow-x）+ 底部抽屉（分类 `ledgerCategoryListAPI`、客户 `ledgerCustomerListAPI` 远程搜索、处理人 `userListAPI` 懒加载、反馈日期起止），显示已启用筛选数；
- **防竞态**：`reqSeq` 请求序号，响应时 `seq !== this.reqSeq` 即丢弃；`finally` **无条件**清理本请求的 loading 旗标（过期响应不再卡死 `loadingMore`），`reload()` 亦复位在途 append 的旗标；
- **分页修复**：`loadMore` 不再先加页码——请求成功后才 `this.page = nextPage`，失败可原页重试；追加按 `ledger_id` 去重；**重载（首屏）失败时清空 `list/total`**，不显示旧筛选结果；
- **状态**：首屏骨架、空结果（区分有无筛选）、加载失败+重试、"已显示全部 N 条"；返回顶部按钮（滚动>400px）；触控目标 ≥40px，320px 宽无横向溢出（chips 内部滚动）。

后端未改动（字段已满足），唯一前端本地口径：`isStale` 的 7 天阈值与 `CLOSED_STATUSES=['已完成','已关闭']`。

---

## 5. 数据库迁移执行结果（2026-09-15 人工执行，本简报生成时实测复核）

### 5.1 脚本
`deployment/sql/20260915_work_user_unique_member_{precheck,forward,verify}.sql`
- forward：先按 `(work_id,user_id)` 去重（保留 `types` 最大即管理员行、再取最小 id），再幂等添加唯一索引 `uk_work_user_work_user(work_id,user_id)`（information_schema 判断 + PREPARE，MySQL 5.7 无 `ADD INDEX IF NOT EXISTS`）。

### 5.2 实测结果（生成本简报时）
```
SHOW INDEX FROM 5kcrm_work_user:
  PRIMARY(id, UNIQUE)
  uk_work_user_work_user(work_id,user_id, UNIQUE)   ← 已创建
重复组: 0
ROW_COUNT=26, DISTINCT(work_id,user_id)=26          ← 一致
项目数: 5
```

work_user（事实表）与 work.owner_user_id（冗余）集合一致性：

| work | is_open | status | creator | 冗余集合一致 | creator 在 work_user | creator 行 |
|---|---|---|---|---|---|---|
| 1 | 私有 | 有效 | 1 | OK | **缺失** | 无行 |
| 2 | 公开 | 有效 | 3 | OK | 在 | types=1,group=12 |
| 3 | 私有 | **归档** | 1 | **不一致**(冗余,1, vs 空) | 缺失 | 无行 |
| 4 | 公开 | 有效 | 3 | OK | 在 | types=1,group=12 |
| 5 | 私有 | 有效 | 1 | OK | 在 | types=1,group=12 |

### 5.3 遗留数据问题与处置建议（复核重点）

1. **work=1（有效私有项目）创建人 user 1 不在 work_user**：历史数据缺陷。影响：
   - 新代码已兼容——`canManageProjectMembers` 无行时回退创建人身份（WorkAuthTrait.php:52-56）；user 1 同时是超管，双重放行；
   - 下次任何人在 work=1 执行 `addOwner` 时，创建人会被自动补回（差集以 work_user 事实表计算，创建人强制保留并插入）。
   - 可选修复（人工执行；INSERT...SELECT 的 NOT EXISTS 子查询可引用目标表，MySQL 允许）：
     ```sql
     INSERT INTO `5kcrm_work_user` (`work_id`,`user_id`,`types`,`group_id`)
     SELECT w.`work_id`, w.`create_user_id`, 1, 1
     FROM `5kcrm_work` w
     WHERE w.`work_id` = 1
       AND NOT EXISTS (
         SELECT 1 FROM `5kcrm_work_user` wu
         WHERE wu.`work_id` = 1 AND wu.`user_id` = w.`create_user_id`
       );
     ```
2. **work=3（已归档）冗余与事实表漂移**（冗余 `,1,`，work_user 空）：归档项目无管理入口（`canManageProjectMembers` 要求 status=1），当前无功能影响。建议恢复归档（arRecover）后由创建人打开成员面板触发一次保存，或人工对齐数据。**未自动修数**（避免复核前引入额外变更）。

---

## 6. 验证记录

### 6.1 本次新增测试（全部通过）
```
crm_php-master/tests/work_member_mytask_test.php      → all checks passed（含差集基于事实表、delOwner 事实表重读、createData 回滚、addUserGroup 同事务断言）
crm_php-master/tests/work_member_behavior_test.php    → 行为测试：真执行 WorkMemberDiff::resolve（成员已存在/历史漂移/替换语义/归一化）
crm_php-master/tests/work_member_transaction_test.php → 真实数据库集成测试（外层事务回滚，不留数据）：21 checks passed
crm_php-master/tests/work_task_export_scope_test.php  → 真执行 myTaskTimeConditions：overdue 口径/数字字符串映射/统一范围跳过旧口径
crm_web-master/tests/p0MemberPermission.test.js       → 17 checks passed
crm_web-master/tests/p0MyTaskScope.test.js            → 53 checks passed（含导出与列表逐参数同口径、双重 102 拒绝、time_type 不双口径）
crm_web-master/tests/p1MobileLedger.test.js           → 36 checks passed（含仅最新请求清 loading 旗标、禁止无条件清理、重载失败清空旧结果）
```

### 6.2 既有套件
- 前端 `npm run test:unit`：**23/24 通过**。`p5Reward.test.js` 失败（"manual rule toggle sends only id and enabled state"）——经 `git stash` 在改动前代码上复跑同样失败，属上游预存在问题，与本次无关。
- 后端 `tests/*_test.php`：6 个失败均为**预存在/环境问题**（stash 验证）：
  - `business_rules_test.php`（4 失败：Performance W/R/K 空值、自有产品实施归集、Business save type_id、candidateUpdate 幂等键）
  - `business_type_fix_test.php`（1 失败：stageRewardRuleList 硬编码阶段名）
  - `p1_implementation_validation_test.php`（实际早于计划）
  - `work_file_permission_test.php`（测试文件自身 TypeError）
  - `evaluate_http_test.php`（缺 CRM_TEST_* 环境变量）
  - `project_performance_db_integration_test.php`（DB 字段 pool_pct 无默认值）
- `npm run lint`（全量）：通过。

### 6.3 冒烟（未登录，nginx :80）
`work/task/myTask`、`work/work/read`、`work/work/ownerList` 均返回 `{"code":101,"error":"请先登录"}`——类加载无致命错误（含 trait/common 改动）。

---

## 7. 复核清单（建议逐项确认）

### 正确性
- [ ] `canManageProjectMembers` 口径 vs 计划"目标权限口径"逐条比对（§2.1；重点：公开项目默认角色不授管理权、创建人回退分支）；
- [ ] `getRuleList` 系统管理员放行是否会意外扩大其他 `admin_rule` 级权限（该函数只输出 types=3/level=4 的项目权限位）；
- [ ] `checkWorkOperationAuth`（未改）与 `canManageProjectMembers`（新）的双轨差异是否可接受（§2.1 末尾）；
- [ ] scope=`participated` 的互斥定义（排除自己负责）是否符合业务预期；
- [ ] `related` 范围含 `task_test_ext.reviewer_user_id`（指定评定人）——测试任务执行人已由 `main_user_id` 覆盖，是否还需 `tester_user_id`（当前测试任务创建时 `main_user_id=tester`，理论冗余，请确认）；
- [ ] 单次全量查询 + PHP 分组在大数据量下的表现（原实现也是 4 组全量 select，无分页，量级未变；若任务数过万需加分页——计划允许，本次保持行为一致）；
- [ ] `myTaskTimeConditions` 的 `overdue` 口径：`stop_time>0 AND stop_time<now AND status<>5`（与列表 `_status_filter='delayed'` 一致，替代原模型中自相矛盾的 `(status=2 OR stop_time<now) AND ... status=1`）；
- [ ] 导出 `_scope_task_ids` 为空时返回 `[0]`（SQL IN (0) 空结果）而非全量；
- [ ] 移动端 `isStale` 7 天阈值与关闭状态集合是否需后端统一口径。

### 安全
- [ ] `ownerList` 校验覆盖所有带 `work_id` 的调用（不传 work_id 仍返回全量有效用户列表——原有行为，用于选人组件，确认可接受）；
- [ ] 成员审计日志不含成员名单/敏感信息（仅项目名+失败原因）；
- [ ] `myTask`/`excelExport` 的管理员判定均服务端完成（前端 is_admin 仅用于渲染）；
- [ ] 搜索/筛选已无字符串拼接 SQL（`git diff` 中搜索 `like "%'` 确认新代码无新增拼接）。

### 回归风险
- [ ] `pm/task/index.vue` 旧用户习惯：默认视图现在排除已完成（需开"已完成"开关）；确认产品接受；
- [ ] `Members.vue` 删除了 `isOpen` prop——仅 pm/project/index.vue 使用该组件，无其他调用方；
- [ ] 前端缓存/构建：dev server 热编译已验证；生产构建 `npm run build` 未执行（建议复核时跑一次）。

### 数据
- [ ] §5.3 两条遗留数据的处置决策（执行建议 SQL 或保持现状；work=1 的建议 SQL 已修正为合法语法）；
- [ ] 生产库执行迁移前先跑 precheck 确认重复量级。

---

## 8. 复核遗留问题修复记录（第 2 轮，2026-09-15）

针对首轮复核反馈的 4 项修复，均未提交、未执行任何数据库迁移：

1. **项目成员**：新增 `application/work/logic/WorkMemberDiff.php`（纯逻辑差集计算，可直接测试）；`addOwner()` 差集改为**以 work_user 事实表**计算，不再读取可能漂移的 `work.owner_user_id`；`createData()` 检查 `addOwner()` 失败并抛出回滚；`addUserGroup()` 的冗余同步移入 work_user 更新的**同一事务**。行为测试见 `tests/work_member_behavior_test.php`（成员已存在/历史漂移/替换语义/字符串归一化）。
2. **我的任务导出**：删除服务端强制 `include_done=1`；前端 `exportClick` 与列表逐参数同值透传（scope/view_user_id/include_done/时间/状态/W/R/K/负责人/参与人），由统一范围对象保证口径一致；普通用户伪造 `scope=all`/`view_user_id` 在 excelExport 与模型双重拒绝（102）。
3. **移动台账**：`finally` 无条件清理本请求 loading 旗标 + `reload()` 复位 `loadingMore`（修复切换筛选后加载更多卡死）；重载失败清空 `list/total`（不再显示旧筛选结果）。
4. **本文档**：修正 §5.3 建议 SQL 的重复 WHERE 语法错误；§2.2/§2.3/§3.4/§4/§6 按实际验证结果更新表述（导出不再强制含已完成、差集基于事实表、addUserGroup 同事务、竞态修复）。

验证：§6.1 所列全部测试通过（本机复跑），`php -l` 通过，未登录冒烟 `myTask/ownerList` 返回 101 正常。

---

## 9. 复核遗留问题修复记录（第 3 轮，2026-09-16）

针对第二轮复核反馈的 3 项修复 + 测试升级，均未提交、未执行任何数据库迁移：

1. **delOwner 漂移对齐**（`Work.php` delOwner）：删除 work_user 行后**重读事实表剩余成员**同步 `work.owner_user_id`，不再从旧冗余字符串做差——删除操作顺带把两表对齐（历史漂移被校正），与 addOwner 的事实表口径一致。
2. **导出 time_type=6（已延期）双口径漏单**（`TaskLogic.php`）：统一范围 `_scope_task_ids` 已按列表口径（`myTaskTimeConditions`：有截止时间 + 已过 + `status<>5`）消化 `time_type`；is_top 分支改为 `$timeWhere = $scopeTaskIds ? '' : $this->getTimeParam(...)`，不再叠加旧口径（`status=2 OR stop_time>=now`，与列表口径求交必漏）。非统一范围调用方（旧 oa 页面）行为不变。
3. **移动台账反向竞态**（`MobileLedgerList.vue`）：`finally` 改为 `if (seq === this.reqSeq) this[loadingKey] = false`——仅最新请求清理共享 loading 旗标；旧请求提前清理会解除新请求的加载状态、允许重复触发使新请求失效。此前担心的"卡死"由 `reload()` 主动复位 `loadingMore` 覆盖。

### 测试升级（回应"测试只能证明部分落点"）
- 新增 `tests/work_member_transaction_test.php`：**真实数据库集成测试**（外层事务包裹、结束回滚不留数据），21 项断言验证 addOwner 事实表差集/漂移 999 校正/types=1/幂等/替换语义/停用用户拒绝且无半成品写入、delOwner 事实表重算（漂移 777 清除）、创建人保护、回滚无残留。
- 新增 `tests/work_task_export_scope_test.php`：真执行 `myTaskTimeConditions` 函数体，验证 overdue 口径三元组、数字/字符串 time_type 同映射，并断言导出在统一范围下跳过旧 getTimeParam。
- 更新源断言：`work_member_mytask_test.php`（delOwner 事实表重读）、`p0MyTaskScope.test.js`（53 项，含统一范围跳过旧口径）、`p1MobileLedger.test.js`（finally 仅最新请求清理、禁止无条件清理）。

### 已知边界（如实记录）
- 事务集成测试在**单连接内**验证 addOwner/delOwner 的嵌套事务与回滚语义；未模拟两个并发 HTTP 连接争抢同一项目的场景（唯一键 `uk_work_user_work_user` 已在数据库层兜底）。
- 前端移动端测试仍为源码级断言，未做浏览器并发请求回放；`time_type=6` 的导出结果一致性由后端口径统一保证（导出任务集 = 列表 scope 任务集 ∩ 标签/参与人，时间条件不再二次求交）。
