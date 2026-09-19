<?php
/**
 * 项目管理权限
 *
 * @author qifan
 * @date 2020-12-17
 */
namespace app\work\traits;

use think\Db;

trait WorkAuthTrait
{
    /**
     * 是否系统管理员（admin_access 中属于系统管理组 group_id=1，或内置超管 user_id=1）。
     *
     * @param int $userId
     * @return bool
     */
    public function isSystemAdmin($userId)
    {
        $userId = (int)$userId;
        if ($userId <= 0) return false;
        if ($userId === 1) return true;
        # 系统管理组（admin_group.id=1，与 User::getAdminId 口径一致）
        return (bool)Db::name('admin_access')->where(['group_id' => 1, 'user_id' => $userId])->count();
    }

    /**
     * 是否可管理指定有效项目的成员。
     * 口径：系统管理员 / 项目创建人 / 项目管理员角色 / 项目角色中含 setWork 权限。
     * 公开可见不等于可管理：公开项目默认角色不参与判断，只认 work_user 中的实际角色。
     *
     * @param int $workId
     * @param int $userId
     * @return bool
     */
    public function canManageProjectMembers($workId, $userId)
    {
        $workId = (int)$workId;
        $userId = (int)$userId;
        if ($workId <= 0 || $userId <= 0) return false;

        $work = Db::name('work')->where(['work_id' => $workId, 'ishidden' => 0])->find();
        if (!$work || (int)$work['status'] !== 1) return false;

        # 系统管理员可管理所有有效项目成员
        if ($this->isSystemAdmin($userId)) return true;

        # 以 work_user 为成员事实表，按当前项目内的实际角色判断
        $workUser = Db::name('work_user')->where(['work_id' => $workId, 'user_id' => $userId])->find();
        if (!$workUser) {
            # 历史数据兼容：创建人可能未写入 work_user，创建人身份仍授予成员管理权
            return (int)$work['create_user_id'] === $userId;
        }

        $ruleList = $this->getRuleList($workId, $userId, (int)$workUser['group_id']);
        return !empty($ruleList['setWork']);
    }

    /**
     * 获取权限列表
     *
     * @param $workId
     * @param int $userId
     * @param int $groupId
     * @return array
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\ModelNotFoundException
     * @throws \think\exception\DbException
     */
    public function getRuleList($workId, $userId = 0, $groupId = 0)
    {
        $result = [];

        $isCreate = 0;
        if (!empty($userId)) $isCreate = Db::name('work')->where(['work_id' => $workId, 'create_user_id' => $userId])->value('create_user_id');

        # 查询角色ID（始终限定 work_id + user_id，避免多项目角色串扰）
        if (!empty($userId) && empty($groupId)) {
            $groupId = Db::name('work_user')->where(['work_id' => $workId, 'user_id' => $userId])->value('group_id');
        }

        # 查询角色下的权限
        $roleRules = Db::name('admin_group')->where('id', $groupId)->value('rules');
        $roleRules = !empty($roleRules) ? explode(',', $roleRules) : [];

        # 系统管理员拥有全部项目权限（不要求是项目成员）
        $isSystemAdmin = !empty($userId) && $this->isSystemAdmin((int)$userId);

        # 内置项目管理角色（work_user.group_id = workManagerGroupId()）
        $isWorkManager = !empty($groupId) && (int)$groupId === workManagerGroupId();

        # 查询项目权限数据
        $adminRules = Db::name('admin_rule')->field(['id', 'name'])->where(['types' => 3, 'level' => 4, 'status' => 0])->select();

        foreach ($adminRules AS $key => $value) {
            # 系统管理员
            if ($isSystemAdmin) {
                $result[$value['name']] = true;
                continue;
            }
            # 内置项目管理角色
            if ($isWorkManager) {
                $result[$value['name']] = true;
                continue;
            }
            # 权限是否存在于角色权限中
            if (in_array($value['id'], $roleRules)) {
                $result[$value['name']] = true;
                continue;
            }
            # 创建人
            if (!empty($isCreate)) {
                $result[$value['name']] = true;
                continue;
            }

            $result[$value['name']] = false;
        }

        return $result;
    }

    /**
     * 验证项目操作权限
     *
     * @param $action
     * @param $workId
     * @param int $userId
     * @return false|mixed
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\ModelNotFoundException
     * @throws \think\exception\DbException
     */
    public function checkWorkOperationAuth($action, $workId, $userId)
    {
        $groupId = Db::name('work')->where(['work_id' => $workId, 'is_open' => 1])->value('group_id');

        if (empty($userId) && empty($groupId)) return false;

        $result = $this->getRuleList($workId, $userId, !empty($groupId) ? $groupId : 0);

        return isset($result[$action]) ? $result[$action] : false;
    }
}