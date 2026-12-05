<?php

namespace app\admin\logic;

use think\Db;

class NotificationPreviewLogic
{
    private const DEFAULT_TTL_SECONDS = 86400;
    private const TOKEN_PATTERN = '/\A(task|ledger)\.([1-9][0-9]{0,18})\.([1-9][0-9]{0,18})\.([a-f0-9]{64})\z/';

    public function buildLink($type, $id): string
    {
        $key = $this->signingKey();
        $baseUrl = rtrim(trim((string)getenv('DINGTALK_PREVIEW_BASE_URL')), '/');
        $id = $this->positiveInteger($id);
        if ($key === '' || !$this->isTrustedBaseUrl($baseUrl) || !$id || !in_array($type, ['task', 'ledger'], true)) {
            return '';
        }

        $ttl = $this->positiveInteger(getenv('DINGTALK_PREVIEW_TTL_SECONDS')) ?: self::DEFAULT_TTL_SECONDS;
        $now = time();
        if ($ttl > PHP_INT_MAX - $now) {
            return '';
        }
        $claims = $type . '.' . $id . '.' . ($now + $ttl);

        return $baseUrl . '/#/notice/preview?token=' . $claims . '.' . hash_hmac('sha256', $claims, $key);
    }

    public function read($token): ?array
    {
        $key = $this->signingKey();
        if ($key === '' || !is_string($token) || !preg_match(self::TOKEN_PATTERN, $token, $parts)) {
            return null;
        }

        list(, $type, $idText, $expiresText, $signature) = $parts;
        $claims = $type . '.' . $idText . '.' . $expiresText;
        if (!hash_equals(hash_hmac('sha256', $claims, $key), $signature)) {
            return null;
        }

        $id = $this->positiveInteger($idText);
        $expiresAt = $this->positiveInteger($expiresText);
        if (!$id || $expiresAt <= time()) {
            return null;
        }

        $record = $type === 'task' ? $this->findTask($id) : $this->findLedger($id);
        if (!$record) {
            return null;
        }

        $preview = [
            'type' => $type,
            'id' => $id,
            'title' => (string)$record['title'],
            'status' => (string)$record['status'],
            'user_name' => (string)($record['user_name'] ?? ''),
            'time_text' => !empty($record['preview_time']) ? date('Y-m-d H:i:s', (int)$record['preview_time']) : '',
            'expires_at' => $expiresAt,
        ];
        if (!empty($record['customer_name'])) {
            $preview['customer_name'] = (string)$record['customer_name'];
        }

        return $preview;
    }

    protected function findTask(int $id): ?array
    {
        $task = Db::name('task')->alias('t')
            ->join('__ADMIN_USER__ u', 't.main_user_id = u.id', 'LEFT')
            ->join('__WORK__ w', 't.work_id = w.work_id', 'LEFT')
            ->field('t.name as title,t.status,t.stop_time as preview_time,u.realname as user_name')
            ->where('t.task_id', $id)
            ->where('t.ishidden', 0)
            ->where(function ($query) {
                $query->whereNull('t.work_id')->whereOr('t.work_id', 0)->whereOr('w.ishidden', 0);
            })
            ->find();
        if (!$task) {
            return null;
        }

        $task['status'] = (int)$task['status'] === 5 ? '已完成' : '未完成';

        return $task;
    }

    protected function findLedger(int $id): ?array
    {
        $ledger = Db::name('customer_ledger')->alias('ledger')
            ->join('__CRM_CUSTOMER__ customer', 'ledger.customer_id = customer.customer_id', 'LEFT')
            ->join('__ADMIN_USER__ handler', 'ledger.handler_user_id = handler.id', 'LEFT')
            ->field('ledger.title,ledger.status,ledger.register_time as preview_time,customer.name as customer_name,handler.realname as user_name')
            ->where('ledger.ledger_id', $id)
            ->find();
        return $ledger ?: null;
    }

    private function signingKey(): string
    {
        $key = trim((string)getenv('DINGTALK_PREVIEW_SIGNING_KEY'));

        return strlen($key) >= 32 ? $key : '';
    }

    private function positiveInteger($value): int
    {
        if (!is_string($value) && !is_int($value)) {
            return 0;
        }

        return filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0;
    }

    private function isTrustedBaseUrl(string $url): bool
    {
        if (!filter_var($url, FILTER_VALIDATE_URL) || preg_match('/[\s\\\\()<>]/', $url)) {
            return false;
        }

        $parts = parse_url($url);

        return strtolower($parts['scheme'] ?? '') === 'https'
            && !empty($parts['host'])
            && !array_intersect(['user', 'pass', 'query', 'fragment'], array_keys($parts));
    }
}
