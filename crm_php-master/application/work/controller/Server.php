<?php
namespace app\work\controller;

use app\admin\controller\ApiCommon;
use think\Db;

/** 服务器台账，全员可编辑可见（仅需登录且账号处于启用状态）。 */
class Server extends ApiCommon
{
    public function _initialize()
    {
        parent::_initialize();
        // 全员可编辑可见（2026-12 需求）：登录态由 ApiCommon 校验，
        // 不再按管理员角色或员工只读开关区分查看与维护权限；
        // 禁用/未激活账号即使持有有效登录缓存也不能操作（实时校验数据库状态）
        $userId = (int)($this->userInfo['id'] ?? 0);
        $userStatus = (string)Db::name('admin_user')->where('id', $userId)->value('status');
        if ($userId <= 0 || $userStatus !== '1') {
            header('Content-Type:application/json; charset=utf-8');
            exit(json_encode(['code' => 103, 'error' => '账号已被禁用，无法操作服务器台账']));
        }
    }

    public function index()
    {
        $p = $this->param;
        $page = max(1, (int)($p['page'] ?? 1));
        $limit = min(100, max(1, (int)($p['limit'] ?? 20)));
        $query = Db::name('server_inventory')->alias('s')->where('s.status', '<>', 'deleted');
        $recordStatus = (string)($p['status'] ?? 'active');
        if ($recordStatus === 'active' || $recordStatus === 'archived') $query->where('s.status', $recordStatus);
        $keyword = trim((string)($p['keyword'] ?? ''));
        if ($keyword !== '') {
            $like = '%' . addcslashes($keyword, '%_\\') . '%';
            $query->where(function ($q) use ($like) {
                $q->where('s.ip_address', 'like', $like)->whereOr('s.platform', 'like', $like)
                    ->whereOr('s.panel', 'like', $like)->whereOr('s.configuration', 'like', $like)
                    ->whereOr('s.server_id', 'in', function ($sub) use ($like) {
                        $sub->table(config('database.prefix') . 'server_inventory_site')->where('name', 'like', $like)->whereOr('domain', 'like', $like)->field('server_id');
                    });
            });
        }
        $todayObject = new \DateTimeImmutable('today', new \DateTimeZone('Asia/Shanghai'));
        $today = $todayObject->format('Y-m-d');
        $status = (string)($p['expires_status'] ?? 'all');
        if ($status === 'expired') $query->where('s.expires_on', '<', $today);
        elseif ($status === 'within_30') $query->where('s.expires_on', 'between', [$today, $todayObject->modify('+30 days')->format('Y-m-d')]);
        elseif ($status === 'later') $query->where('s.expires_on', '>', $todayObject->modify('+30 days')->format('Y-m-d'));
        $count = (clone $query)->count();
        $rows = $query->field('s.server_id,s.ip_address,s.platform,s.panel,s.expires_on,s.configuration,s.remark,s.usage_type,s.status,s.create_time,s.update_time')
            ->order('s.expires_on asc,s.server_id asc')->page($page, $limit)->select();
        foreach ($rows as &$row) {
            $row['sites'] = $this->sites((int)$row['server_id']);
            $row['task_id'] = (int)Db::name('server_inventory_reminder')->where(['server_id' => $row['server_id'], 'expires_on' => $row['expires_on'], 'status' => 'pending'])->value('task_id');
        }
        return resultArray(['data' => ['list' => $rows, 'count' => $count, 'page' => $page, 'limit' => $limit]]);
    }

    public function read()
    {
        $id = (int)($this->param['server_id'] ?? 0);
        if ($id < 1) return resultArray(['error' => '缺少服务器ID']);
        $row = Db::name('server_inventory')->where('server_id', $id)->find();
        if (!$row || $row['status'] === 'deleted') return resultArray(['error' => '服务器不存在']);
        // 续费账号全员可见（2026-12 需求）
        $row['sites'] = $this->sites($id);
        $row['task_id'] = (int)Db::name('server_inventory_reminder')->where(['server_id' => $id, 'expires_on' => $row['expires_on'], 'status' => 'pending'])->value('task_id');
        return resultArray(['data' => $row]);
    }

    public function save() { return $this->persist(false); }
    public function update() { return $this->persist(true); }

    public function archive()
    {
        return $this->retire('archived');
    }

    public function delete()
    {
        return $this->retire('deleted');
    }

    private function retire($status)
    {
        $id = (int)($this->param['server_id'] ?? 0);
        if ($id < 1) return resultArray(['error' => '缺少服务器ID']);
        Db::startTrans();
        try {
            $server = Db::name('server_inventory')->where('server_id', $id)->lock(true)->find();
            if (!$server || $server['status'] === 'deleted') throw new \Exception('服务器不存在');
            Db::name('server_inventory')->where('server_id', $id)->update(['status' => $status, 'update_time' => time()]);
            $this->retireReminders($id);
            Db::commit();
            return resultArray(['data' => '操作成功']);
        } catch (\Exception $e) { Db::rollback(); return resultArray(['error' => $e->getMessage() === '服务器不存在' ? $e->getMessage() : ($status === 'deleted' ? '删除失败' : '归档失败')]); }
    }

    private function persist($update)
    {
        $p = $this->param;
        $id = (int)($p['server_id'] ?? 0);
        if ($update && $id < 1) return resultArray(['error' => '缺少服务器ID']);
        // Common::_initialize 把请求中的 platform 保留给客户端标识并移出 param，业务平台字段使用 server_platform。
        foreach (['ip_address' => 'IP 地址', 'server_platform' => '平台', 'panel' => '管理面板', 'expires_on' => '到期日期', 'usage_type' => '用途'] as $field => $label) {
            if (!is_string($p[$field] ?? null) || trim($p[$field]) === '') {
                return resultArray(['error' => '请填写有效的' . $label]);
            }
        }
        $ipAddress = trim((string)$p['ip_address']);
        $platform = trim((string)$p['server_platform']);
        $configuration = trim((string)($p['configuration'] ?? ''));
        if (filter_var($ipAddress, FILTER_VALIDATE_IP) === false) return resultArray(['error' => 'IP 地址格式无效，请填写 IPv4 或 IPv6 地址']);
        if ($platform === '' || mb_strlen($platform, 'UTF-8') > 120) return resultArray(['error' => '平台不能为空，最多填写 120 个字符']);
        if (strlen($configuration) > 60000) return resultArray(['error' => '服务器配置内容过长']);
        foreach (['renewal_account' => '续费账号', 'remark' => '备注'] as $field => $label) {
            $value = $p[$field] ?? '';
            if (!is_string($value) || mb_strlen($value, 'UTF-8') > ($field === 'remark' ? 1000 : 190)) {
                return resultArray(['error' => $label . '格式无效或超过长度限制']);
            }
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $p['expires_on']) || !checkdate((int)substr($p['expires_on'], 5, 2), (int)substr($p['expires_on'], 8, 2), (int)substr($p['expires_on'], 0, 4))) return resultArray(['error' => '到期日期格式无效']);
        if (!in_array($p['usage_type'], ['internal', 'customer', 'mixed'], true)) return resultArray(['error' => '用途无效']);
        if (!in_array($p['panel'], ['1panel', 'bt', 'other'], true)) return resultArray(['error' => '面板无效']);
        $sites = $this->normalizeSites($p['sites'] ?? []);
        if ($sites === false) return resultArray(['error' => '站点信息格式无效']);
        $now = time();
        $data = ['ip_address' => $ipAddress, 'platform' => $platform, 'panel' => trim((string)$p['panel']),
            'expires_on' => $p['expires_on'], 'configuration' => $configuration,
            'usage_type' => $p['usage_type'], 'status' => 'active', 'update_time' => $now];
        foreach (['renewal_account', 'remark'] as $field) {
            if (!$update || array_key_exists($field, $p)) $data[$field] = trim($p[$field] ?? '');
        }
        Db::startTrans();
        try {
            if ($update) {
                $old = Db::name('server_inventory')->where('server_id', $id)->lock(true)->find();
                if (!$old || $old['status'] === 'deleted') throw new \Exception('服务器不存在');
                // 只允许使用中记录进入普通编辑：已归档/已删除记录不可隐式恢复为使用中
                if ($old['status'] !== 'active') throw new \Exception('已归档的服务器不可通过普通编辑修改');
                Db::name('server_inventory')->where('server_id', $id)->update($data);
                if ($old['expires_on'] !== $data['expires_on'] || $old['status'] !== 'active') $this->retireReminders($id);
            } else {
                $data['create_time'] = $now;
                $id = Db::name('server_inventory')->insertGetId($data);
            }
            Db::name('server_inventory_site')->where('server_id', $id)->delete();
            foreach ($sites as $site) { $site['server_id'] = $id; Db::name('server_inventory_site')->insert($site); }
            Db::commit();
            return resultArray(['data' => ['server_id' => $id]]);
        } catch (\Exception $e) {
            Db::rollback();
            \think\Log::error('Server inventory persistence failed (' . get_class($e) . ', code ' . $e->getCode() . ')');
            if ($e->getMessage() === '服务器不存在') return resultArray(['error' => '该服务器记录已不存在，请刷新列表']);
            if ($e->getMessage() === '已归档的服务器不可通过普通编辑修改') return resultArray(['error' => $e->getMessage()]);
            if (preg_match('/Unknown column|Base table or view not found/i', $e->getMessage())) {
                return resultArray(['error' => '服务器台账数据库结构未升级，请执行最新的台账升级 SQL']);
            }
            return resultArray(['error' => '数据库保存失败，请联系管理员查看后台日志']);
        }
    }

    private function normalizeSites($sites)
    {
        if (!is_array($sites)) return false;
        $out = [];
        foreach ($sites as $site) {
            if (!is_array($site)) return false;
            foreach (['name', 'domain', 'customer_id'] as $field) if (isset($site[$field]) && !is_scalar($site[$field])) return false;
            $name = trim((string)($site['name'] ?? '')); $domain = trim((string)($site['domain'] ?? ''));
            $customerId = max(0, (int)($site['customer_id'] ?? 0));
            if ($name === '' && $domain === '' && !$customerId) continue;
            if (strlen($name) > 190 || strlen($domain) > 255) return false;
            if ($customerId && !Db::name('crm_customer')->where('customer_id', $customerId)->find()) return false;
            $out[] = ['name' => $name, 'domain' => $domain, 'customer_id' => $customerId];
        }
        return $out;
    }

    private function sites($id)
    {
        return Db::name('server_inventory_site')->alias('s')->join('__CRM_CUSTOMER__ c', 'c.customer_id = s.customer_id', 'LEFT')
            ->where('s.server_id', $id)->field('s.site_id,s.server_id,s.name,s.domain,s.customer_id,c.name as customer_name')->order('s.site_id asc')->select();
    }

    private function retireReminders($serverId)
    {
        $now = time();
        $items = Db::name('server_inventory_reminder')->where(['server_id' => $serverId, 'status' => 'pending'])->select();
        foreach ($items as $item) {
            if (!empty($item['task_id'])) {
                Db::name('task')->where('task_id', $item['task_id'])->update([
                    'is_archive' => 1, 'archive_time' => $now, 'update_time' => $now
                ]);
            }
            Db::name('server_inventory_reminder')->where('reminder_id', $item['reminder_id'])->update(['status' => 'stale', 'update_time' => $now]);
        }
    }
}
