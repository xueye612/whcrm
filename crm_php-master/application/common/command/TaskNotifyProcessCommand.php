<?php
// +----------------------------------------------------------------------
// | Description: 任务钉钉通知队列处理
// | 处理到期的创建/超时通知事件：CAS 领取 → 发送前重读任务状态/负责人 → 发送。
// | 建议每 5–10 秒运行一次（见 docs/TASK-NOTIFY-DEPLOYMENT.md）。
// +----------------------------------------------------------------------
namespace app\common\command;

use app\work\logic\TaskNotifyQueue;
use think\console\Command;
use think\console\Input;
use think\console\input\Option;
use think\console\Output;

class TaskNotifyProcessCommand extends Command
{
    protected function configure()
    {
        $this->setName('task:notify:process')
            ->addOption('limit', null, Option::VALUE_OPTIONAL, '单次处理事件数', 20)
            ->addOption('loop', null, Option::VALUE_OPTIONAL, '循环次数（配合每分钟调度，如 12 次 × 5 秒间隔）', 1)
            ->addOption('sleep', null, Option::VALUE_OPTIONAL, '循环间隔秒数', 5)
            ->setDescription('处理到期任务钉钉通知事件（建议5-10秒运行一次）');
    }

    protected function execute(Input $input, Output $output)
    {
        if (!TaskNotifyQueue::isReady()) {
            $output->error('通知功能未就绪：请先执行 sql/task_owner_version.sql 与 sql/task_notify_event.sql');
            return 1;
        }
        $limit = max(1, (int)$input->getOption('limit'));
        $loop = max(1, (int)$input->getOption('loop'));
        $sleep = max(1, (int)$input->getOption('sleep'));
        $queue = new TaskNotifyQueue();
        for ($i = 0; $i < $loop; $i++) {
            try {
                // 首轮先完成必要扫描（超期+到期前），减少两条计划任务先后顺序的延迟；
                // 扫描幂等，循环内不重复扫描
                if ($i === 0) {
                    $queue->registerTimeoutEvents($limit);
                    $queue->registerBeforeDueEvents($limit);
                }
                $stats = $queue->processDueEvents($limit);
            } catch (\Exception $e) {
                $output->error(sprintf('[%s] 通知处理失败：%s', date('Y-m-d H:i:s'), $e->getMessage()));
                return 1;
            }
            $output->writeln(sprintf(
                '[%s] claimed=%d sent=%d canceled=%d failed=%d exhausted=%d recovered=%d',
                date('Y-m-d H:i:s'),
                $stats['claimed'],
                $stats['sent'],
                $stats['canceled'],
                $stats['failed'],
                $stats['exhausted'],
                $stats['recovered']
            ));
            if ($i < $loop - 1) {
                sleep($sleep);
            }
        }
        return 0;
    }
}
