<?php
namespace app\work\controller;

use app\work\model\Task as TaskModel;
use think\Config;
use think\Controller;
use think\Db;
use think\Log;
use think\Request;
use think\Response;

/** 独立宝塔调度入口：只生成服务器到期任务，不触碰全局任务扫描。 */
class ServerReminder extends Controller
{
    protected function _initialize()
    {
        Config::set('app_trace', false);
        if (ob_get_level() > 0) ob_clean();
    }

    public function scan()
    {
        if (!$this->authorized()) return $this->respond(403, ['code' => 403, 'msg' => '调度密钥错误']);
        try {
            $tz = new \DateTimeZone('Asia/Shanghai');
            $today = new \DateTimeImmutable('today', $tz);
            $last = $today->modify('+30 days')->format('Y-m-d');
            $servers = Db::name('server_inventory')->where('status', 'active')->where('expires_on', 'between', [$today->format('Y-m-d'), $last])->order('server_id asc')->select();
            $created = 0; $existing = 0; $failed = 0;
            foreach ($servers as $server) {
                Db::startTrans();
                try {
                    // 与编辑/归档统一先锁服务器行，确保本次到期日仍有效后再建任务。
                    $current = Db::name('server_inventory')->where('server_id', $server['server_id'])->lock(true)->find();
                    if (!$current || $current['status'] !== 'active' || $current['expires_on'] !== $server['expires_on']
                        || $current['expires_on'] < $today->format('Y-m-d') || $current['expires_on'] > $last) {
                        Db::commit();
                        continue;
                    }
                    $prior = Db::name('server_inventory_reminder')->where(['server_id' => $server['server_id'], 'expires_on' => $server['expires_on']])->lock(true)->find();
                    if ($prior && $prior['status'] === 'pending') { $existing++; Db::commit(); continue; }
                    $now = time();
                    $taskId = 0;
                    if ($prior) {
                        if (!empty($prior['task_id'])) {
                            // 日期恢复时复用原提醒任务，避免同一续费周期重复待办。
                            Db::name('task')->where('task_id', $prior['task_id'])->update(['is_archive' => 0, 'archive_time' => 0, 'update_time' => $now]);
                            $taskId = (int)$prior['task_id'];
                        }
                        Db::name('server_inventory_reminder')->where('reminder_id', $prior['reminder_id'])->update(['status' => 'pending', 'update_time' => $now]);
                        $reminderId = (int)$prior['reminder_id'];
                    } else {
                        $reminderId = Db::name('server_inventory_reminder')->insertGetId([
                            'server_id' => $server['server_id'], 'expires_on' => $server['expires_on'],
                            'status' => 'pending', 'create_time' => $now, 'update_time' => $now
                        ]);
                    }
                    if (!$taskId) {
                        $taskModel = new TaskModel();
                        $taskId = $taskModel->createTask([
                            'name' => '服务器到期提醒：' . $server['platform'] . '（' . $server['expires_on'] . '）',
                            'description' => '请续费或迁移服务器。<br><a href="#/project/server?server_id=' . (int)$server['server_id'] . '">查看服务器台账</a>',
                            'create_user_id' => 1, 'main_user_id' => 1, 'work_id' => 0, 'pid' => 0,
                            'class_id' => 0, 'start_time' => '', 'stop_time' => $server['expires_on'],
                            '_skip_allocation_notice' => false
                        ]);
                        if (!$taskId) throw new \Exception($taskModel->getError() ?: 'task create failed');
                    }
                    Db::name('server_inventory_reminder')->where('reminder_id', $reminderId)->update(['task_id' => (int)$taskId, 'update_time' => time()]);
                    Db::commit();
                    if (empty($prior['task_id'])) {
                        $created++;
                    } else {
                        $existing++;
                    }
                } catch (\Exception $e) {
                    Db::rollback();
                    // 并发请求可能在唯一键处竞争，下一次扫描会识别已落库记录。
                    $existingRow = Db::name('server_inventory_reminder')->where(['server_id' => $server['server_id'], 'expires_on' => $server['expires_on']])->find();
                    if (!empty($existingRow['task_id']) && $existingRow['status'] === 'pending') {
                        $existing++;
                    } else {
                        $failed++;
                        Log::error('ServerReminder scan: ' . $this->sanitize($e));
                    }
                }
            }
            return $this->respond(200, ['code' => 0, 'data' => ['scanned' => count($servers), 'created' => $created, 'existing' => $existing, 'failed' => $failed]]);
        } catch (\Exception $e) {
            Log::error('ServerReminder scan failed: ' . $this->sanitize($e));
            return $this->respond(500, ['code' => 500, 'msg' => '扫描失败']);
        }
    }

    private function authorized()
    {
        $expected = (string)getenv('SERVER_REMINDER_URL_KEY');
        $keyFile = CONF_PATH . 'server_reminder_key.local.php';
        if ($expected === '' && is_file($keyFile)) {
            $cfg = include $keyFile;
            $expected = is_array($cfg) ? (string)($cfg['url_key'] ?? '') : (string)$cfg;
        }
        $given = (string)Request::instance()->get('key');
        return $expected !== '' && $given !== '' && hash_equals($expected, $given);
    }

    private function respond($status, array $body)
    {
        $response = Response::create($body, 'json', $status);
        $content = $response->getContent();
        return $response->header(['Content-Length' => strlen($content), 'Connection' => 'close', 'Cache-Control' => 'no-store']);
    }

    private function sanitize(\Exception $e)
    {
        $message = $e->getMessage();
        $key = (string)getenv('SERVER_REMINDER_URL_KEY');
        if ($key !== '') $message = str_replace($key, '[key]', $message);
        return mb_substr(preg_replace('/https?:\/\/\S+/i', '[url]', $message), 0, 240, 'UTF-8');
    }
}
