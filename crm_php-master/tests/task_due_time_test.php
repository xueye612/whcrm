<?php
/**
 * TaskDueTime 截止时间解析与富文本判断单元测试（无数据库依赖）。
 *
 * 覆盖：
 *   - parse：空值 → 0；仅日期 → 该日 17:00:00（Asia/Shanghai）；明确时间保留
 *     时分秒（含 H:i 与 H:i:s 两种输入）；非法格式/非法日期严格拒绝（false）；
 *     已是时间戳的整型原样返回。
 *   - hasRichTextContent：纯空白、<p><br></p>、&nbsp;、空标签视为无效；
 *     普通文本、图片内容视为有效。
 *   - sanitizeRichText：保留正常格式，剥离 script/事件属性/javascript: 协议。
 *
 * 运行：php crm_php-master/tests/task_due_time_test.php
 */

define('APP_PATH', dirname(__DIR__) . '/application/');
define('CONF_PATH', dirname(__DIR__) . '/config/');
define('RUNTIME_PATH', dirname(__DIR__) . '/runtime/');
require dirname(__DIR__) . '/thinkphp/base.php';
\think\Loader::addNamespace('app', APP_PATH);
require THINK_PATH . 'helper.php';

date_default_timezone_set('Asia/Shanghai');

use app\work\logic\TaskDueTime;

$checks = 0;
function dtCheck($condition, $message) {
    global $checks;
    if (!$condition) throw new RuntimeException('FAIL: ' . $message);
    $checks++;
}

// ===== parse =====
dtCheck(TaskDueTime::parse('') === 0, 'parse: 空字符串 → 0（无截止）');
dtCheck(TaskDueTime::parse(null) === 0, 'parse: null → 0');
dtCheck(TaskDueTime::parse(0) === 0, 'parse: 0 → 0');
dtCheck(TaskDueTime::parse('0') === 0, 'parse: "0" → 0');
dtCheck(TaskDueTime::parse('  ') === 0, 'parse: 纯空白 → 0');

$ts = TaskDueTime::parse('2026-10-19');
dtCheck(is_int($ts), 'parse: 仅日期返回时间戳');
dtCheck(date('Y-m-d H:i:s', $ts) === '2026-10-19 17:00:00', 'parse: 仅日期 → 该日 17:00:00');
dtCheck($ts === strtotime('2026-10-19 17:00:00'), 'parse: 与 Asia/Shanghai 17:00 一致');

$ts2 = TaskDueTime::parse('2026-10-19 09:30');
dtCheck(date('Y-m-d H:i:s', $ts2) === '2026-10-19 09:30:00', 'parse: 明确时间 H:i 保留时分（补秒）');
$ts3 = TaskDueTime::parse('2026-10-19 09:30:45');
dtCheck(date('Y-m-d H:i:s', $ts3) === '2026-10-19 09:30:45', 'parse: 明确时间 H:i:s 保留时分秒');
dtCheck(TaskDueTime::parse('2026-10-19 17:00:00') === $ts, 'parse: 17:00:00 明确输入与日期默认一致');

dtCheck(TaskDueTime::parse('2026-2-30') === false, 'parse: 非法格式（无前导零）拒绝');
dtCheck(TaskDueTime::parse('2026-02-30') === false, 'parse: 不存在的日期（2月30日）拒绝');
dtCheck(TaskDueTime::parse('2026/10/19') === false, 'parse: 斜杠格式拒绝');
dtCheck(TaskDueTime::parse('abc') === false, 'parse: 非日期文本拒绝');
dtCheck(TaskDueTime::parse('2026-10-19 25:00') === false, 'parse: 非法小时拒绝');
dtCheck(TaskDueTime::parse('2026-10-19 9:30:45') === false, 'parse: 时间无前导零拒绝（严格格式）');
dtCheck(TaskDueTime::parse(1730000000) === 1730000000, 'parse: 整型时间戳原样返回');
dtCheck(TaskDueTime::parse(-5) === 0, 'parse: 负数 → 0');

// ===== hasRichTextContent =====
dtCheck(TaskDueTime::hasRichTextContent(null) === false, 'richText: null 无效');
dtCheck(TaskDueTime::hasRichTextContent('') === false, 'richText: 空串无效');
dtCheck(TaskDueTime::hasRichTextContent('   ') === false, 'richText: 纯空白无效');
dtCheck(TaskDueTime::hasRichTextContent('&nbsp;') === false, 'richText: 纯 nbsp 无效');
dtCheck(TaskDueTime::hasRichTextContent('<p><br></p>') === false, 'richText: 空 p+br 无效');
dtCheck(TaskDueTime::hasRichTextContent('<p>&nbsp;</p>') === false, 'richText: nbsp 段落无效');
dtCheck(TaskDueTime::hasRichTextContent('<p></p><div></div>') === false, 'richText: 空标签序列无效');
dtCheck(TaskDueTime::hasRichTextContent('任务描述内容') === true, 'richText: 普通文本有效');
dtCheck(TaskDueTime::hasRichTextContent('<p>说明</p>') === true, 'richText: 有文字段落有效');
dtCheck(TaskDueTime::hasRichTextContent('<img src="https://x/a.png">') === true, 'richText: 图片有效');
dtCheck(TaskDueTime::hasRichTextContent("<p>\xc2\xa0</p>") === false, 'richText: UTF-8 nbsp 字节无效');

// ===== sanitizeRichText =====
$out = TaskDueTime::sanitizeRichText('<p>正常<b>加粗</b></p>');
dtCheck($out === '<p>正常<b>加粗</b></p>', 'sanitize: 正常格式保留');
$out = TaskDueTime::sanitizeRichText('<p onclick="alert(1)">x</p>');
dtCheck(strpos($out, 'onclick') === false, 'sanitize: 事件属性剥离');
dtCheck(strpos($out, '<p>x</p>') !== false, 'sanitize: 剥离后保留内容');
$out = TaskDueTime::sanitizeRichText('<script>alert(1)</script><p>y</p>');
dtCheck(strpos($out, 'script') === false && strpos($out, '<p>y</p>') !== false, 'sanitize: script 剥离');
$out = TaskDueTime::sanitizeRichText('<a href="javascript:evil()">链</a>');
dtCheck(strpos($out, 'javascript:') === false, 'sanitize: javascript 协议剥离');
$out = TaskDueTime::sanitizeRichText('<a href=javascript:evil()>链</a>');
dtCheck(strpos($out, 'javascript:') === false, 'sanitize: 无引号 javascript 协议剥离');
$out = TaskDueTime::sanitizeRichText('<a href="jav&#x61;script:evil()">链</a>');
dtCheck(strpos($out, 'javascript:') === false && strpos($out, 'jav&#x61;script') === false, 'sanitize: 实体编码 javascript 协议剥离');
$out = TaskDueTime::sanitizeRichText('<img src="data:image/png;base64,iVBORw0KGgo=" />');
dtCheck(strpos($out, 'data:image/png;base64') !== false, 'sanitize: 内嵌图片 data URL 保留');
$out = TaskDueTime::sanitizeRichText('<span style="color:red">s</span>');
dtCheck(strpos($out, 'style') === false, 'sanitize: style 剥离');

fwrite(STDOUT, "TaskDueTime unit test OK ($checks assertions)\n");
exit(0);
