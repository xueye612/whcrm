<?php
// +----------------------------------------------------------------------
// | Description: 任务截止提醒扫描（超期 + 到期前）
// | 超期任务登记超时提醒（timeout），已进入提前一小时窗口且尚未到期的任务
// | 登记到期前提醒（before_due），均按 task_id+stop_time 版本独立去重。
// | 排除：无截止时间、已完成、已删除、已归档、工作流 取消/暂缓。
// | 建议每 1 分钟运行一次（16:00 到期前提醒 / 17:00 超期提醒的实际触发时刻）。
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
            ->setDescription('扫描超期与临近截止任务并登记提醒事件（建议每1分钟运行一次）');
    }

    protected function execute(Input $input, Output $output)
    {
        if (!TaskNotifyQueue::isReady()) {
            $output->error('通知功能未就绪：请先执行 sql/task_owner_version.sql 与 sql/task_notify_event.sql');
            return 1;
        }
        $limit = max(1, (int)$input->getOption('limit'));
        $queue = new TaskNotifyQueue();
        try {
            $timeout = $queue->registerTimeoutEvents($limit);
        } catch (\Exception $e) {
            $output->error(sprintf('[%s] 超时扫描失败：%s', date('Y-m-d H:i:s'), $e->getMessage()));
            return 1;
        }
        try {
            $beforeDue = $queue->registerBeforeDueEvents($limit);
        } catch (\Exception $e) {
            $output->error(sprintf('[%s] 到期前扫描失败：%s', date('Y-m-d H:i:s'), $e->getMessage()));
            return 1;
        }
        $output->writeln(sprintf(
            '[%s] timeout: scanned=%d registered=%d | before_due: scanned=%d registered=%d',
            date('Y-m-d H:i:s'),
            $timeout['scanned'],
            $timeout['registered'],
            $beforeDue['scanned'],
            $beforeDue['registered']
        ));
        return 0;
    }
}
