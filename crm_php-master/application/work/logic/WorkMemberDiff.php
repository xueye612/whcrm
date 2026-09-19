<?php
// +----------------------------------------------------------------------
// | Description: 项目成员增删差集计算（纯逻辑，无数据库依赖，可独立测试）
// +----------------------------------------------------------------------

namespace app\work\logic;

class WorkMemberDiff
{
    /**
     * 以 work_user 事实表计算成员增删差集。
     * 目标成员 = 请求提交的成员 ∪ 创建人；差集全部基于事实表现有成员计算，
     * 不依赖 work.owner_user_id 冗余字段（历史数据可能漂移）。
     *
     * @param array|int[]|string $existingUserIds work_user 现有成员（事实表，数组或逗号串）
     * @param array|int[]|string $rawNewOwner     请求提交的目标成员
     * @param int                $createUserId    项目创建人（强制保留且不可被删除）
     * @return array ['target' => int[] 目标全集, 'add' => int[] 需新增, 'del' => int[] 需删除(不含创建人)]
     */
    public static function resolve($existingUserIds, $rawNewOwner, $createUserId)
    {
        $createUserId = (int)$createUserId;

        $existing = self::normalize($existingUserIds);
        $target   = self::normalize($rawNewOwner);

        # 创建人必须保留在目标成员中
        if (!in_array($createUserId, $target, true)) $target[] = $createUserId;
        $target = array_values(array_unique($target));

        $add = array_values(array_diff($target, $existing));
        $del = array_values(array_diff($existing, $target, [$createUserId]));

        return [
            'target' => $target,
            'add'    => $add,
            'del'    => $del,
        ];
    }

    /**
     * 归一化为去重的 int 列表（接受数组或逗号分隔字符串）
     *
     * @param array|string $value
     * @return int[]
     */
    public static function normalize($value)
    {
        if (!is_array($value)) {
            $value = is_string($value) && $value !== '' ? explode(',', $value) : [];
        }
        $result = [];
        foreach ($value as $v) {
            $v = (int)$v;
            if ($v > 0) $result[] = $v;
        }
        return array_values(array_unique($result));
    }
}
