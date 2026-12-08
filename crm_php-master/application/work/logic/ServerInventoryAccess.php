<?php
namespace app\work\logic;

use think\Db;

class ServerInventoryAccess
{
    public static function canManage($userId)
    {
        return (int)$userId === 1 || in_array(1, array_map('intval', adminGroupTypes($userId)), true);
    }

    public static function staffReadEnabled()
    {
        return Db::name('crm_config')->where(['name' => 'server_inventory_staff_read', 'value' => '1'])->count() > 0;
    }
}
