<?php
// +----------------------------------------------------------------------
// | Description: 任务超时扫描
// | 将已超期且未登记的任务登记为超时提醒事件（按 task_id+stop_time 去重）。
// | 排除：无截止时间、已完成、已删除、已归档、工作流 取消/暂缓。
// | 建议每 5 分钟运行一次。
// +----------------------------------------------------------------------
namespace app\common\command;

use app\work\logic\TaskNotifyQueue;
use think\console\Command;
use think\console\Input;
use think\console\input\Option;
use think\console\Output;

class TaskNotifyScanCommand extends Command
{
    protected function configure()
    {
        $this->setName('task:notify:scan-timeout')
            ->addOption('limit', null, Option::VALUE_OPTIONAL, '单批扫描任务数', 200)
            ->setDescription('扫描超期任务并登记超时提醒事件（建议5分钟运行一次）');
    }

    protected function execute(Input $input, Output $output)
    {
        if (!TaskNotifyQueue::isReady()) {
            $output->error('通知功能未就绪：请先执行 sql/task_owner_version.sql 与 sql/task_notify_event.sql');
            return 1;
        }
        $limit = max(1, (int)$input->getOption('limit'));
        try {
            $result = (new TaskNotifyQueue())->registerTimeoutEvents($limit);
        } catch (\Exception $e) {
            $output->error(sprintf('[%s] 超时扫描失败：%s', date('Y-m-d H:i:s'), $e->getMessage()));
            return 1;
        }
        $output->writeln(sprintf(
            '[%s] scanned=%d registered=%d',
            date('Y-m-d H:i:s'),
            $result['scanned'],
            $result['registered']
        ));
        return 0;
    }
}
