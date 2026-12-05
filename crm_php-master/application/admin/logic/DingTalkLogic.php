<?php
// +----------------------------------------------------------------------
// | Description: DingTalk Webhook Notify
// +----------------------------------------------------------------------
namespace app\admin\logic;

use think\Db;
use think\Log;

class DingTalkLogic
{
    protected $configName = 'dingtalk_task_notify';

    /** @var callable|null 可注入的传输层（测试用）：function($url, $body): [httpCode, responseBody]|false */
    protected $transport;

    public function setTransport(callable $transport)
    {
        $this->transport = $transport;
    }

    public function getTaskNotifyConfig()
    {
        $config = db('crm_config')->where(['name' => $this->configName])->find();
        if ($config && !empty($config['value'])) {
            $value = json_decode($config['value'], true);
            if (is_array($value)) {
                return $value;
            }
        }
        return [
            'webhook_url' => '',
            'secret' => ''
        ];
    }

    public function sendTaskNotify($event, $taskId, $operatorUserId = 0, array $extra = [])
    {
        $config = $this->getTaskNotifyConfig();
        $webhookUrl = isset($config['webhook_url']) ? trim((string)$config['webhook_url']) : '';
        if ($webhookUrl === '') {
            return false;
        }
        $task = Db::name('task')
            ->alias('t')
            ->join('__ADMIN_USER__ u', 'u.id = t.main_user_id', 'LEFT')
            ->field('t.task_id,t.name,t.main_user_id,t.status,t.work_id,u.realname as main_user_name')
            ->where('t.task_id', $taskId)
            ->find();
        if (!$task) {
            return false;
        }
        $operatorName = '';
        if (!empty($operatorUserId)) {
            $operatorName = Db::name('admin_user')->where('id', $operatorUserId)->value('realname') ?: '';
        }
        $statusText = isset($extra['status_text']) ? $extra['status_text'] : $this->mapStatus($task['status'] ?? 0);
        $summary = isset($extra['summary']) ? $extra['summary'] : $event;
        $customerName = isset($extra['customer_name']) ? trim((string)$extra['customer_name']) : '';
        $link = (new NotificationPreviewLogic())->buildLink('task', $taskId)
            ?: $this->buildTaskLink($taskId, $task['work_id'] ?? 0);
        $title = isset($extra['title']) ? $extra['title'] : ('任务通知 - ' . $event);

        // 定向提醒：从真实绑定字段解析钉钉身份（dingtalk_userid 绑定或 admin_user.mobile），
        // 不能用 CRM 用户 ID 代替；未绑定时发普通消息并记录原因。
        $targetUserIds = !empty($extra['target_user_ids']) && is_array($extra['target_user_ids'])
            ? array_values(array_unique(array_filter(array_map('intval', $extra['target_user_ids']))))
            : [];
        $at = $this->resolveAtTargets($targetUserIds);

        $lines = [];
        $lines[] = '**' . $summary . '**';
        $lines[] = '';
        $lines[] = '**标题**：' . ($task['name'] ?: '-');
        if ($customerName !== '') {
            $lines[] = '**客户名称**：' . $customerName;
        }
        $lines[] = '**负责人**：' . (!empty($task['main_user_name']) ? $task['main_user_name'] : '-');
        $lines[] = '**状态**：' . ($statusText ?: '-');
        if (!empty($extra['stop_time_text'])) {
            $lines[] = '**截止时间**：' . (string)$extra['stop_time_text'];
        }
        if (!empty($extra['due_in_text'])) {
            // 到期前提醒专用：距截止时长（非负，发送前已做窗口校验）
            $lines[] = '**距截止**：' . (string)$extra['due_in_text'];
        }
        if (!empty($extra['overdue_text'])) {
            $lines[] = '**已超期**：' . (string)$extra['overdue_text'];
        }
        $lines[] = '**操作人**：' . ($operatorName ?: '-');
        if ($link) {
            $lines[] = '**链接**：' . '[打开任务](' . $link . ')';
        } else {
            $lines[] = '**链接**：-';
        }
        $text = implode("\n", $lines);
        if (!empty($at['mention_tokens'])) {
            // 钉钉 markdown @手机号需在正文中出现 @<手机号> 才高亮
            $text .= "\n\n" . implode(' ', $at['mention_tokens']);
        }

        $payload = [
            'msgtype' => 'markdown',
            'markdown' => [
                'title' => $title,
                'text' => $text
            ],
            'at' => [
                'isAtAll' => false,
                'atMobiles' => $at['at_mobiles'],
                'atUserIds' => $at['at_user_ids']
            ]
        ];

        return $this->postWebhook($webhookUrl, $payload, $config);
    }

    /**
     * 解析钉钉 @ 目标：优先 admin_user_threeparty 的 dingtalk_userid 绑定（atUserIds），
     * 其次 admin_user.mobile（atMobiles，需与钉钉注册手机号一致）；
     * 均无绑定时返回空并记录原因，消息正常发送但不 @。
     */
    protected function resolveAtTargets(array $targetUserIds)
    {
        $result = [
            'at_mobiles' => [],
            'at_user_ids' => [],
            'mention_tokens' => []
        ];
        if (empty($targetUserIds)) {
            return $result;
        }
        try {
            $dingIds = Db::name('admin_user_threeparty')
                ->where('user_id', 'in', $targetUserIds)
                ->where('key', 'dingtalk_userid')
                ->column('value', 'user_id');
        } catch (\Exception $e) {
            $dingIds = [];
        }
        foreach ($targetUserIds as $uid) {
            $dingId = isset($dingIds[$uid]) ? trim((string)$dingIds[$uid]) : '';
            if ($dingId !== '') {
                $result['at_user_ids'][] = $dingId;
                continue;
            }
            $mobile = trim((string)(Db::name('admin_user')->where('id', $uid)->value('mobile') ?: ''));
            if ($mobile !== '' && preg_match('/^\d{7,15}$/', $mobile)) {
                $result['at_mobiles'][] = $mobile;
                $result['mention_tokens'][] = '@' . $mobile;
            } else {
                Log::record('DingTalk notify: user ' . $uid . ' 未绑定钉钉身份（无 dingtalk_userid，mobile 为空或非法），仅发送普通消息', 'notice');
            }
        }
        return $result;
    }

    public function sendLedgerNotify($event, array $ledger, $operatorUserId = 0, array $extra = [])
    {
        $config = $this->getTaskNotifyConfig();
        $webhookUrl = isset($config['webhook_url']) ? trim((string)$config['webhook_url']) : '';
        if ($webhookUrl === '') {
            return false;
        }

        $operatorName = isset($extra['operator_name']) ? (string)$extra['operator_name'] : '';
        if ($operatorName === '' && !empty($operatorUserId)) {
            $operatorName = Db::name('admin_user')->where('id', $operatorUserId)->value('realname') ?: '';
        }

        $title = (string)($ledger['title'] ?? '台账');
        $customerName = (string)($ledger['customer_name'] ?? '-');
        $handlerName = (string)($ledger['handler_user_name'] ?? '-');
        $status = (string)($ledger['status'] ?? '-');
        $summary = isset($extra['summary']) ? (string)$extra['summary'] : $event;
        $link = (new NotificationPreviewLogic())->buildLink('ledger', $ledger['ledger_id'] ?? 0)
            ?: (string)($extra['link'] ?? '');

        $lines = [];
        $lines[] = '**' . $summary . '**';
        $lines[] = '';
        $lines[] = '**标题**：' . ($title ?: '-');
        $lines[] = '**客户**：' . $customerName;
        $lines[] = '**处理人**：' . $handlerName;
        $lines[] = '**状态**：' . $status;
        $lines[] = '**操作人**：' . ($operatorName ?: '-');
        if ($link !== '') {
            $lines[] = '**链接**：' . '[打开台账](' . $link . ')';
        }

        $payload = [
            'msgtype' => 'markdown',
            'markdown' => [
                'title' => '台账通知',
                'text' => implode("\n", $lines)
            ],
            'at' => [
                // 台账创建通知已移除，后续台账通知不 @所有人
                'isAtAll' => false
            ]
        ];

        return $this->postWebhook($webhookUrl, $payload, $config);
    }

    protected function mapStatus($status)
    {
        $status = (int)$status;
        if ($status === 5) {
            return '已完成';
        }
        return '未完成';
    }

    protected function buildTaskLink($taskId, $workId = 0)
    {
        try {
            $domain = request()->domain();
        } catch (\Throwable $e) {
            $domain = '';
        }
        if (!$domain) {
            return '';
        }
        $query = $taskId ? ('?task_id=' . $taskId) : '';
        return $domain . '/#/project/workbench' . $query;
    }

    protected function postWebhook($webhookUrl, array $payload, array $config)
    {
        $url = $this->buildWebhookUrl($webhookUrl, $config);
        $body = json_encode($payload, JSON_UNESCAPED_UNICODE);
        if ($this->transport) {
            $result = call_user_func($this->transport, $url, $body);
            if (!is_array($result) || count($result) !== 2) {
                return false;
            }
            list($httpCode, $response) = $result;
            $httpCode = (int)$httpCode;
            $response = (string)$response;
        } else {
            $ch = curl_init();
            curl_setopt($ch, CURLOPT_URL, $url);
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json;charset=utf-8']);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 2);
            curl_setopt($ch, CURLOPT_TIMEOUT, 3);
            $response = curl_exec($ch);
            if ($response === false) {
                Log::write('DingTalk notify failed: ' . curl_error($ch));
                curl_close($ch);
                return false;
            }
            $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
        }
        // 严格成功判定：HTTP 2xx + 非空应答 + 合法 JSON + errcode===0；
        // 网关错误(5xx/4xx)、空应答、HTML 错误页、非法 JSON、业务错误码均进入失败路径供队列重试
        if ($httpCode < 200 || $httpCode >= 300) {
            Log::write('DingTalk notify http error: code=' . $httpCode);
            return false;
        }
        if (trim((string)$response) === '') {
            Log::write('DingTalk notify empty response');
            return false;
        }
        $data = json_decode((string)$response, true);
        if (!is_array($data) || !array_key_exists('errcode', $data)) {
            Log::write('DingTalk notify invalid response');
            return false;
        }
        if ((int)$data['errcode'] !== 0) {
            Log::write('DingTalk notify rejected: errcode=' . (int)$data['errcode']);
            return false;
        }
        return true;
    }

    protected function buildWebhookUrl($webhookUrl, array $config)
    {
        $secret = isset($config['secret']) ? trim((string)$config['secret']) : '';
        if ($secret === '') {
            return $webhookUrl;
        }
        $timestamp = (string)round(microtime(true) * 1000);
        $signStr = $timestamp . "\n" . $secret;
        $sign = urlencode(base64_encode(hash_hmac('sha256', $signStr, $secret, true)));
        $separator = strpos($webhookUrl, '?') === false ? '?' : '&';
        return $webhookUrl . $separator . 'timestamp=' . $timestamp . '&sign=' . $sign;
    }
}
