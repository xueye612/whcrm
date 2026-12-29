<?php
namespace app\work\logic;

use think\Db;

/**
 * 服务器台账访问策略。
 * 2026-12 需求：全员可编辑可见——所有登录用户均可查看与维护台账，
 * 不再按管理员角色或员工只读开关区分。
 */
class ServerInventoryAccess
{
    /** 所有登录用户均可查看与维护台账（登录态由 ApiCommon 校验） */
    public static function canManage($userId)
    {
        return (int)$userId > 0;
    }

    /** 已废弃（原员工只读开关 server_inventory_staff_read）：全员可编辑后恒为 true，保留方法兼容旧调用 */
    public static function staffReadEnabled()
    {
        return true;
    }
}
