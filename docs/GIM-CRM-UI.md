# GIM 执行指令｜跟进页、客户列表、左侧菜单和项目台账

请在 D:\code\whcrm\crm_web-master 中直接完成以下前端修改并自测。下文路径相对该目录。沿用 Vue 2、Element UI、现有图标及局部 SCSS。仅调整界面，保留已有改动、权限、数据和接口。不要改 PHP、数据库、部署包或手工修改 dist。尺寸均为 CSS 像素建议值，以实际效果和交互验收为准。

## 1. #/crm/follow 让内容铺满可用宽度

图 1 的标题、筛选栏和记录列表都停在同一条竖线上，右侧剩下大片空白。src/router/modules/crm.js 将此页指向 src/views/workLog/FollowIndex.vue。根节点 .main 从 src/views/workLog/style.scss 继承了固定宽度 920px。

- 在 FollowIndex.vue 的 scoped 样式中于导入之后局部覆盖，按父容器使用 width 100%、min-width 0 和 border-box。不要用 100vw 或固定减去侧栏宽度，也不要直接改动所有工作日志页面的共享宽度。
- 标题及选项卡、筛选栏、记录区两侧对齐，保留正常边距及滚动条空间。长文本可换行，窗口缩放和侧栏收展时自适应。
- 检查 .filter-control 内固定宽度控件。空间不足时允许收缩或换行，若换行，同步处理列表原有的 calc(100% - 140px) 高度，避免遮挡、横向溢出或双重滚动。验证三个选项卡、筛选、更多、滚动加载和关联客户链接。

## 2. #/crm/customer 把成交和商机合为一个窄图标列

src/views/crm/customer/AllIndex.vue 会切换客户列表和公海。仅修改客户列表 src/views/crm/customer/index.vue。现有固定列 businessCheck 宽 38px，动态 fieldList 中另有 deal_status。商机图标依据 business_count 表示是否有关联商机，并可打开 BusinessCheck。不要将它解释为销售阶段。

- 合并后只占一列，建议宽 68–76px。表头用图标及悬浮提示，单元格横向居中排列两个图标，左成交、右商机，位置固定，无常驻文字、数字或多余空列。保留成交排序入口，确保图标和排序箭头不被裁切。
- 成交复用 dealIcon 和 dealName 的判断与提示。商机数量大于零时显示原高亮图标，悬浮提示数量，点击仍可查看关联商机、关闭弹层、进入商机详情。数量为零时灰显并提示“无关联商机”，禁用点击。提供可访问名称。点击图标不误开客户详情。
- 只在展示层去重。保留原始 fieldList、列设置、字段权限、筛选和导出。成交字段隐藏或无权限时不展示其状态，仍保留原本可见的商机入口。检查固定列、客户名称链接和列宽保存。留意 businessCheckClick 和 businessClose 依赖 DOM 父节点，加入提示组件后验证弹层定位及开关。
- 验收覆盖已成交和未成交分别搭配有商机和无商机的四种组合，以及隐藏成交列后刷新页面。

## 3. 精简客户经营及项目与任务左侧菜单

从 #/crm/customer 和 #/project/statistics 进入检查。修改应在各自模块的左侧菜单中持续生效。路由配置位于 src/router/modules/crm.js、src/router/modules/pm.js。侧栏渲染位于 src/views/layout/components/Sidebar/SidebarItem.vue。

| 路由 | 原菜单 | 新菜单 |
| --- | --- | --- |
| /crm/follow | 跟进记录 | 跟进 |
| /crm/message | 待办事项 | 待办 |
| /project/statistics | 任务统计 | 统计 |
| /project/workbench | 我的任务 | 任务 |
| /project/archive | 归档项目 | 归档 |
| /project/outsource | 外包项目 | 外包 |
| /project/server | 服务器台账 | 服务器 |

建议给对应路由增加 meta.sidebarTitle，侧栏可见标题优先使用该值，缺省回退到 meta.title。保留原 meta.title 供浏览器标题和折叠提示使用。不要全局替换文字。保留项目、台账、标签、回收站、奖惩、绩效等已有短名称。保持顶部导航、页面标题、菜单顺序、图标、角标、权限和高亮逻辑，逐项验证跳转及刷新后的选中态。

## 4. #/project/ledger 加宽描述，减少表格上方占高

实际入口是 src/views/crm/ledger/index.vue，统计组件是同目录的 statistics.vue。图 2 红框覆盖筛选栏、两行统计卡和“详细统计”折叠栏。目标是让表格上移，同屏显示更多记录。

- feedback_user“反馈人”从 132px 调到约 80px，普通二至四字姓名尽量完整，超长省略且悬浮可看全文。把释放的约 52px 给“台账描述”，min-width 从 332px 调到约 384px，宽屏继续弹性扩展。保留描述、回答两行结构、颜色及全文提示。不要增加表格总最小宽度，验证右侧固定操作列及末列可滚动查看。
- 检查 PmLayout.vue 中 el-main 与 .ledger-page 叠加的顶部留白，仅在台账页消除重复间距。压缩筛选栏内边距和原 16px 下间距、.lsp-card 和 .lsp-inline-metric 的上下内边距、行间距及 .lsp-collapse 折叠标题高度。建议区块间隔 6–8px，折叠标题高 30–34px。不要全局修改 el-main 或 el-collapse。
- 保留全部筛选项、查询、重置、更多、新建、六个状态统计、四个辅助指标和详细统计展开功能。不要删除统计卡或隐藏数据。验证卡片快捷筛选、展开收起、分页和操作按钮。保留移动端现有布局。

## 自测与交付

1. 在 crm_web-master 下运行 npm run test:unit 和 npm run build，报告实际结果。若失败，附关键报错并区分已有问题和本次引入的问题。
2. 用相同数据、100% 缩放，在 1366×768 及 1920×1080 检查四个页面，覆盖侧栏展开及收起。记录跟进页可用宽度与实际宽度、客户合并列宽度、台账两列实际宽度、详细统计收起时表头距顶部的前后数值及首屏完整行数。确认台账表头上移且同屏能看到更多内容。
3. 返回修改文件清单、改动摘要、逐项验收结果及脱敏前后截图。若无法登录或缺少数据，明确标注未验证项和原因。不要发布或部署。
