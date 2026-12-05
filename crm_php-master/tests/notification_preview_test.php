<?php

define('APP_PATH', dirname(__DIR__) . '/application/');
require dirname(__DIR__) . '/thinkphp/base.php';
require THINK_PATH . 'helper.php';
\think\Loader::addNamespace('app', APP_PATH);
restore_error_handler();
restore_exception_handler();

use app\admin\controller\NotificationPreview;
use app\admin\logic\DingTalkLogic;
use app\admin\logic\NotificationPreviewLogic;
use think\Config;
use think\Db;
use think\Request;
use think\Route;

function checkPreview($condition, $message)
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function previewToken(string $link): string
{
    $fragment = (string)parse_url($link, PHP_URL_FRAGMENT);
    parse_str(explode('?', $fragment, 2)[1] ?? '', $query);
    return $query['token'] ?? '';
}

class PreviewFixture extends NotificationPreviewLogic
{
    public $reads = [];

    protected function findTask(int $id): ?array
    {
        $this->reads[] = ['task', $id];
        return $id === 1 ? ['title' => '任务标题', 'status' => '未完成', 'preview_time' => 100, 'description' => '内部明细'] : null;
    }

    protected function findLedger(int $id): ?array
    {
        $this->reads[] = ['ledger', $id];
        return ['title' => '台账标题', 'status' => '处理中', 'user_name' => '处理人', 'customer_name' => '客户', 'attachments' => ['内部附件']];
    }
}

$key = str_repeat('a', 32);
putenv('DINGTALK_PREVIEW_SIGNING_KEY=' . $key);
putenv('DINGTALK_PREVIEW_BASE_URL=https://crm.example.test/app///');
putenv('DINGTALK_PREVIEW_TTL_SECONDS');
$logic = new PreviewFixture();

$before = time();
$taskLink = $logic->buildLink('task', 1);
checkPreview(strpos($taskLink, 'https://crm.example.test/app/#/notice/preview?token=') === 0, '保留 HTTPS 部署路径前缀');
$token = previewToken($taskLink);
$preview = $logic->read($token);
checkPreview($logic->reads === [['task', 1]], '有效 token 仅查询签名对象');
checkPreview(array_keys($preview) === ['type', 'id', 'title', 'status', 'user_name', 'time_text', 'expires_at'], '任务接口输出字段白名单');
checkPreview($preview['expires_at'] >= $before + 86400 && $preview['expires_at'] <= time() + 86400, '默认有效期 24 小时');

putenv('DINGTALK_PREVIEW_TTL_SECONDS=1800');
$before = time();
$ledgerToken = previewToken($logic->buildLink('ledger', 2));
$ledger = $logic->read($ledgerToken);
checkPreview($ledger['type'] === 'ledger' && $ledger['id'] === 2 && $ledger['customer_name'] === '客户' && !isset($ledger['attachments']), '台账展示客户名称并过滤附件');
checkPreview($ledger['expires_at'] >= $before + 1800 && $ledger['expires_at'] <= time() + 1800, '支持显式设置有效期');
$reads = $logic->reads;
$parts = explode('.', $token);
foreach ([0 => 'ledger', 1 => '2', 2 => (string)($preview['expires_at'] + 1), 3 => str_repeat('0', 64)] as $index => $changed) {
    $tampered = $parts;
    $tampered[$index] = $changed;
    checkPreview($logic->read(implode('.', $tampered)) === null, '拒绝篡改签名字段');
}
$expired = 'task.1.' . time();
checkPreview($logic->read($expired . '.' . hash_hmac('sha256', $expired, $key)) === null, '到期立即失效');
checkPreview($logic->read(['token']) === null && $logic->reads === $reads, '无效 token 在查询前拒绝');
checkPreview($logic->read(previewToken($logic->buildLink('task', 2))) === null, '拒绝预览不存在的对象');
foreach (['http://crm.example.test', 'https://user@crm.example.test', 'https://crm.example.test/?x=1', 'https://crm.example.test/#fragment'] as $baseUrl) {
    putenv('DINGTALK_PREVIEW_BASE_URL=' . $baseUrl);
    checkPreview($logic->buildLink('task', 1) === '', '拒绝不符合配置契约的前端地址');
}

class PreviewDingTalkFixture extends DingTalkLogic
{
    public function getTaskNotifyConfig()
    {
        return ['webhook_url' => 'https://webhook.example.test', 'secret' => 'independent-webhook-key'];
    }
}

$dingTalk = new PreviewDingTalkFixture();
$sentPayload = null;
$dingTalk->setTransport(function ($url, $body) use (&$sentPayload) {
    $sentPayload = json_decode($body, true);
    return [200, '{"errcode":0}'];
});
$ordinaryLink = 'https://crm.example.test/#/ledger/redirect/2';
$sendLedger = function () use ($dingTalk, $ordinaryLink) {
    return $dingTalk->sendLedgerNotify('状态变更', ['ledger_id' => 2, 'title' => '台账'], 0, ['link' => $ordinaryLink]);
};
putenv('DINGTALK_PREVIEW_BASE_URL=https://crm.example.test/app');
checkPreview($sendLedger() && strpos($sentPayload['markdown']['text'], '/app/#/notice/preview?token=ledger.2.') !== false, '新发钉钉台账使用限时预览');
putenv('DINGTALK_PREVIEW_SIGNING_KEY');
checkPreview($sendLedger() && strpos($sentPayload['markdown']['text'], $ordinaryLink) !== false, '未配置独立密钥时使用普通链接');

$controller = new NotificationPreview();
$path = '/admin/notificationPreview/read';
$routes = require dirname(__DIR__) . '/config/route_admin.php';
Route::import(['admin/notificationPreview/read' => $routes['admin/notificationPreview/read']]);
$request = Request::create($path, 'GET');
checkPreview(Route::check($request, ltrim($path, '/')) === false, '显式路由仅允许 POST');
$response = $controller->read();
checkPreview($response->getCode() === 405 && $response->getHeader('Allow') === 'POST', '动态路由必须验证原始 HTTP 方法');

// All SQL below runs against private in-memory fixtures.
Config::set(['type' => 'sqlite', 'database' => ':memory:', 'prefix' => 'test_'], 'database');
Db::execute('CREATE TABLE test_task (task_id INTEGER PRIMARY KEY, name TEXT, status INTEGER, stop_time INTEGER, main_user_id INTEGER, work_id INTEGER, ishidden INTEGER)');
Db::execute('CREATE TABLE test_work (work_id INTEGER PRIMARY KEY, ishidden INTEGER)');
Db::execute('CREATE TABLE test_admin_user (id INTEGER PRIMARY KEY, realname TEXT, mobile TEXT)');
Db::execute('CREATE TABLE test_admin_user_threeparty (user_id INTEGER, key TEXT, value TEXT)');
Db::execute('CREATE TABLE test_crm_customer (customer_id INTEGER PRIMARY KEY, name TEXT)');
Db::execute('CREATE TABLE test_customer_ledger (ledger_id INTEGER PRIMARY KEY, title TEXT, status TEXT, register_time INTEGER, customer_id INTEGER, handler_user_id INTEGER)');
Db::execute("INSERT INTO test_task VALUES (1, '任务', 5, 100, 1, 0, 0), (2, '已删除任务', 1, 0, 1, 0, 1), (3, '隐藏项目任务', 1, 0, 1, 1, 0), (4, '已删除项目任务', 1, 0, 1, 2, 0), (5, '旧独立任务', 1, 0, 1, NULL, 0)");
Db::execute('INSERT INTO test_work VALUES (1, 1)');
Db::execute("INSERT INTO test_admin_user VALUES (1, '负责人', '13800138000')");
Db::execute("INSERT INTO test_crm_customer VALUES (1, '客户')");
Db::execute("INSERT INTO test_customer_ledger VALUES (2, '台账', '处理中', 100, 1, 1)");
putenv('DINGTALK_PREVIEW_SIGNING_KEY=' . $key);
$actual = new NotificationPreviewLogic();
checkPreview($dingTalk->sendTaskNotify('任务创建', 1, 0, ['target_user_ids' => [1]])
    && strpos($sentPayload['markdown']['text'], '/app/#/notice/preview?token=task.1.') !== false
    && $sentPayload['at']['atMobiles'] === ['13800138000'], '新发钉钉任务使用预览并保留定向提醒');
$headers = ['CONTENT_TYPE' => 'text/plain;charset=UTF-8'];
$request = Request::create($path, 'POST', [], [], [], $headers, json_encode(['token' => $token]));
$dispatch = Route::check($request, ltrim($path, '/'));
checkPreview($dispatch['module'] === ['admin', 'notification_preview', 'read'], 'POST 路由解析到独立控制器');
checkPreview(!isset($request->param()['token']), '有效 token 不进入 ThinkPHP 调试日志使用的请求参数');
$response = $controller->read();
$data = $response->getData()['data'];
checkPreview($response->getCode() === 200 && $response->getHeader('Cache-Control') === 'no-store' && $data['status'] === '已完成', '有效请求读取任务并禁止缓存');
Config::set('app_trace', true);
ob_start();
$response->send();
$content = ob_get_clean();
checkPreview(json_decode($content, true)['data'] === $data, '启用页面 Trace 时输出仍是纯 JSON');
$ledgerPreview = $actual->read($ledgerToken);
checkPreview($ledgerPreview['customer_name'] === '客户', '台账查询读取客户名称');
checkPreview($ledgerPreview['time_text'] === date('Y-m-d H:i:s', 100), '兼容旧台账表，仅使用登记时间');
checkPreview($actual->read(previewToken($actual->buildLink('task', 5)))['id'] === 5, '支持无项目 ID 的旧任务');
foreach ([2, 3, 4, 6] as $hiddenOrMissingTask) {
    checkPreview($actual->read(previewToken($actual->buildLink('task', $hiddenOrMissingTask))) === null, 'SQL 排除删除、隐藏或不存在的任务');
}
Db::execute('DELETE FROM test_customer_ledger WHERE ledger_id = 2');
checkPreview($actual->read($ledgerToken) === null, '删除台账后已签链接失效');

Request::create($path . '?token=' . $token, 'POST', [], [], [], $headers, '{}');
$response = $controller->read();
checkPreview($response->getCode() === 404 && $response->getHeader('Cache-Control') === 'no-store', '查询参数中的 token 无效且失败响应禁止缓存');

Db::execute('DROP TABLE test_task');
Request::create($path, 'POST', [], [], [], $headers, json_encode(['token' => $token]));
$response = $controller->read();
checkPreview($response->getCode() === 503 && strpos($response->getContent(), $token) === false, '查询异常返回可重试的通用错误');

echo "钉钉预览签名、Webhook 回退和 HTTP 防护断言通过\n";
