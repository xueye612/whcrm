<?php
// +----------------------------------------------------------------------
// | Description: 任务钉钉通知调度 HTTP 入口（宝塔「访问 URL」调度用）
// | 复用 TaskNotifyQueue，不复制队列规则。仅以专用密钥鉴权，豁免登录会话。
// |   process  : 先完成必要扫描（超期+到期前）再单次 processDueEvents(limit=20)，每分钟访问
// |   scan     : 单次登记超期+到期前事件（limit=200），每分钟访问
// |   baseline : 首次启用前手工访问，默认 dry-run；execute=1 写基线（受写入开关保护）
// | 不接受调用方控制事件类型/接收人/任意执行参数；CLI 保留，URL 与 CLI 二选一调度。
// +----------------------------------------------------------------------
namespace app\work\controller;

use app\work\logic\TaskNotifyQueue;
use think\Config;
use think\Controller;
use think\Log;
use think\Request;
use think\Response;

class TaskNotify extends Controller
{
    /**
     * 继承 think\Controller 使 _initialize 随构造函数实际执行。
     * 不继承 ApiCommon：跳过登录会话校验，仅在动作内做密钥鉴权。
     */
    protected function _initialize()
    {
        // 调度入口为短请求：关闭调试 trace，并丢弃 app_init 阶段进入输出缓冲的
        // 任何前置输出（配置文件 BOM/调试内容），不回显到响应，保证 JSON 纯净
        Config::set('app_trace', false);
        if (ob_get_level() > 0) {
            ob_clean();
        }
    }

    /**
     * 每分钟处理到期通知事件。处理前先完成必要扫描（超期 + 到期前），
     * 减少两条计划任务先后顺序带来的额外延迟；扫描仅登记窗口内/已超期任务，
     * 幂等可重复调用。
     */
    public function process()
    {
        if ($deny = $this->authorize()) {
            return $deny;
        }
        if (!TaskNotifyQueue::isReady()) {
            return $this->respond(503, ['code' => 503, 'msg' => '通知功能未就绪', 'ready' => false]);
        }
        try {
            $queue = new TaskNotifyQueue();
            $scanTimeout = $queue->registerTimeoutEvents(200);
            $scanBeforeDue = $queue->registerBeforeDueEvents(200);
            $stats = $queue->processDueEvents(20);
        } catch (\Exception $e) {
            // 详细错误（脱敏后）记服务器日志，响应保持简短且不含敏感值
            Log::error('TaskNotify[process] error: ' . $this->sanitizeForLog($e));
            return $this->respond(500, ['code' => 500, 'msg' => '处理失败', 'ready' => true]);
        }
        return $this->respond(200, ['code' => 0, 'data' => [
            'scan_timeout' => $scanTimeout,
            'scan_before_due' => $scanBeforeDue,
            'process' => $stats
        ], 'ready' => true]);
    }

    /**
     * 每分钟扫描登记两类截止提醒事件：已超期（timeout）与已进入提前一小时
     * 窗口且尚未到期（before_due）的任务。
     */
    public function scan()
    {
        if ($deny = $this->authorize()) {
            return $deny;
        }
        if (!TaskNotifyQueue::isReady()) {
            return $this->respond(503, ['code' => 503, 'msg' => '通知功能未就绪', 'ready' => false]);
        }
        try {
            $queue = new TaskNotifyQueue();
            $timeout = $queue->registerTimeoutEvents(200);
            $beforeDue = $queue->registerBeforeDueEvents(200);
        } catch (\Exception $e) {
            Log::error('TaskNotify[scan] error: ' . $this->sanitizeForLog($e));
            return $this->respond(500, ['code' => 500, 'msg' => '处理失败', 'ready' => true]);
        }
        return $this->respond(200, ['code' => 0, 'data' => [
            'timeout' => $timeout,
            'before_due' => $beforeDue
        ], 'ready' => true]);
    }

    /**
     * 首次启用前手工访问：默认 dry-run；仅 execute=1 写基线（需写入开关开启）。
     * 固定本次 cutoff；不加入计划任务，启用完成后将写入开关设为 false 锁定。
     */
    public function baseline()
    {
        if ($deny = $this->authorize()) {
            return $deny;
        }
        if (!TaskNotifyQueue::isReady()) {
            return $this->respond(503, ['code' => 503, 'msg' => '通知功能未就绪', 'ready' => false]);
        }
        $execute = (int)Request::instance()->get('execute') === 1;
        if ($execute && !$this->baselineWriteAllowed()) {
            return $this->respond(403, ['code' => 403, 'msg' => 'baseline 写入已关闭（启用完成后应锁定）', 'ready' => true]);
        }
        $cutoff = time();
        try {
            $result = (new TaskNotifyQueue())->registerBaseline(!$execute, $cutoff, 500);
        } catch (\Exception $e) {
            Log::error('TaskNotify[baseline] error: ' . $this->sanitizeForLog($e));
            return $this->respond(500, ['code' => 500, 'msg' => '处理失败', 'ready' => true]);
        }
        return $this->respond(200, [
            'code' => 0,
            'data' => [
                'registered' => $result['registered'],
                'scanned' => $result['scanned'],
                'dry_run' => $result['dry_run'],
                'cutoff' => $cutoff
            ],
            'ready' => true
        ]);
    }

    /**
     * 标准框架 JSON Response（不用 exit/echo 绕开框架收尾）。
     * getContent 触发一次编码并缓存，据此设置准确的 Content-Length；
     * 附 Connection: close，保证调用方（含宝塔 URL 调度与本地 php -S 验证）
     * 完整取回响应体。
     */
    protected function respond($code, array $payload)
    {
        $response = Response::create($payload, 'json', $code);
        $body = $response->getContent();
        return $response->header([
            'Content-Length' => strlen($body),
            'Connection' => 'close',
            'Cache-Control' => 'no-store',
        ]);
    }

    /**
     * 异常信息脱敏：错误日志不输出配置密钥、webhook 地址、手机号等长数字串。
     * 顺序：先完整替换密钥（密钥可能包含数字段，若先做数字替换会导致完整
     * 密钥永远无法匹配、字母片段残留），再对 URL 与长数字串做通用脱敏。
     */
    protected function sanitizeForLog(\Exception $e)
    {
        $msg = get_class($e) . ': ' . $e->getMessage();
        // 1) 完整密钥优先替换
        $key = $this->loadUrlKey();
        if ($key !== '' && strpos($msg, $key) !== false) {
            $msg = str_replace($key, '[key]', $msg);
        }
        // 2) webhook 等任意 URL
        $msg = preg_replace('/https?:\/\/\S+/i', '[url]', $msg);
        // 3) 手机号等长数字串（含数字型密钥片段）
        $msg = preg_replace('/\d{7,}/', '[digits]', $msg);
        // 截断，避免堆栈/SQL 长文本
        return mb_substr($msg, 0, 300, 'UTF-8');
    }

    /**
     * 密钥鉴权：缺失/错误返回 403，且不查询业务表、不处理队列。
     * 空配置即禁用（返回 403）；用 hash_equals 常量时间比较。
     */
    protected function authorize()
    {
        $expected = $this->loadUrlKey();
        if ($expected === '') {
            return $this->respond(403, ['code' => 403, 'msg' => '调度入口未配置密钥', 'ready' => false]);
        }
        $given = (string)Request::instance()->get('key');
        if ($given === '' || !hash_equals($expected, $given)) {
            return $this->respond(403, ['code' => 403, 'msg' => '密钥错误', 'ready' => false]);
        }
        return null;
    }

    /**
     * 读取本地调度配置：env TASK_NOTIFY_URL_KEY 优先，否则本地文件
     * config/task_notify_key.local.php（gitignored，不入通用部署包）。
     * 返回数组：['url_key'=>string, 'baseline_allow_write'=>bool]
     */
    protected function loadConfig()
    {
        static $cfg = null;
        if ($cfg !== null) {
            return $cfg;
        }
        $cfg = ['url_key' => '', 'baseline_allow_write' => false];
        $envKey = getenv('TASK_NOTIFY_URL_KEY');
        if (is_string($envKey) && $envKey !== '') {
            $cfg['url_key'] = $envKey;
        }
        $keyFile = CONF_PATH . 'task_notify_key.local.php';
        if (is_file($keyFile)) {
            $fileCfg = include $keyFile;
            if (is_array($fileCfg)) {
                if (!empty($fileCfg['url_key']) && $cfg['url_key'] === '') {
                    $cfg['url_key'] = (string)$fileCfg['url_key'];
                }
                if (isset($fileCfg['baseline_allow_write'])) {
                    $cfg['baseline_allow_write'] = (bool)$fileCfg['baseline_allow_write'];
                }
            } elseif (is_string($fileCfg) && $fileCfg !== '' && $cfg['url_key'] === '') {
                $cfg['url_key'] = $fileCfg;
            }
        }
        return $cfg;
    }

    protected function loadUrlKey()
    {
        return (string)$this->loadConfig()['url_key'];
    }

    protected function baselineWriteAllowed()
    {
        return (bool)$this->loadConfig()['baseline_allow_write'];
    }
}
