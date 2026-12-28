<?php
// +----------------------------------------------------------------------
// | Description: Ledger business logic
// +----------------------------------------------------------------------
namespace app\ledger\logic;

use think\Db;

class LedgerLogic
{
    public function normalizeRelation(array &$param)
    {
        $contractId = !empty($param['contract_id']) ? (int)$param['contract_id'] : 0;
        if (!$contractId) {
            return '台账必须关联合同';
        }

        $contract = db('crm_contract')->where('contract_id', $contractId)->find();
        if (!$contract) {
            return '合同不存在';
        }

        $customerId = (int)$contract['customer_id'];
        if (!$customerId) {
            return '合同未关联客户';
        }

        $param['customer_id'] = $customerId;
        $param['business_id'] = 0;
        $param['contract_id'] = $contractId;
        return '';
    }

    /**
     * 台账关联合同可达性校验。
     * 台账全员可见（2026-12 需求）：不再按负责人/团队划分权限，仅校验合同存在。
     */
    public function assertContractAccessible($contractId, $userId)
    {
        $contractId = (int)$contractId;
        if ($contractId <= 0) {
            return '合同不存在';
        }
        $exists = db('crm_contract')->where('contract_id', $contractId)->count();
        return $exists > 0 ? '' : '合同不存在';
    }

    public function sanitizeProgressContent($content)
    {
        $content = trim(strip_tags((string)$content));
        $content = preg_replace('/\s+/u', ' ', $content);
        if ($content === '') {
            return '';
        }
        if (mb_strlen($content, 'UTF-8') > 2000) {
            $content = mb_substr($content, 0, 2000, 'UTF-8');
        }
        return $content;
    }

    public function getAllowedCategories()
    {
        $default = ['使用指导', '操作错误', '功能完善', '系统BUG', '新增需求', '新需求', '其他问题'];
        $config = db('crm_config')->where(['name' => 'ledger_category'])->find();
        if ($config && !empty($config['value'])) {
            $value = json_decode($config['value'], true);
            if (is_array($value)) {
                $list = [];
                foreach ($value as $item) {
                    $item = trim((string)$item);
                    if ($item !== '') {
                        $list[] = $item;
                    }
                }
                $list = array_values(array_unique($list));
                if (!empty($list)) {
                    return $list;
                }
            }
        }
        return $default;
    }

    protected function isAdminUser($userId)
    {
        if (empty($userId)) {
            return false;
        }
        $adminTypes = adminGroupTypes($userId);
        return in_array(1, $adminTypes);
    }
}
