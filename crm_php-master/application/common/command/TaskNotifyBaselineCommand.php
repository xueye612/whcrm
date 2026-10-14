<?php
// +----------------------------------------------------------------------
// | Description: 任务超时提醒基线登记（一次性）
// | 首次启用超时提醒前运行：把当前已超期的历史任务标记为 suppressed（基线），
// | 避免首次扫描集中通知积压。必须在启用 task:notify:scan-timeout 调度前执行。
// | 默认 dry-run 仅统计；--execute 才写入。
// +----------------------------------------------------------------------
namespace app\common\command;

use app\work\logic\TaskNotifyQueue;
use think\console\Command;
use think\console\Input;
use think\console\input\Option;
use think\console\Output;

class TaskNotifyBaselineCommand extends Command
{
    protected function configure()
    {
        $this->setName('task:notify:baseline')
            ->addOption('execute', null, Option::VALUE_NONE, '实际写入基线（默认 dry-run 仅统计）')
            ->addOption('limit', null, Option::VALUE_OPTIONAL, '单批处理任务数', 200)
            ->setDescription('将历史超时任务登记为基线（不集中通知积压），默认dry-run');
    }

    protected function execute(Input $input, Output $output)
    {
        if (!TaskNotifyQueue::isReady()) {
            $output->error('通知功能未就绪：请先执行 sql/task_owner_version.sql 与 sql/task_notify_event.sql');
            return 1;
        }
        $dryRun = !$input->hasOption('execute');
        $limit = max(1, (int)$input->getOption('limit'));
        // 固定启用截止时刻：分页遍历全部历史范围
        $cutoff = time();
        try {
            $result = (new TaskNotifyQueue())->registerBaseline($dryRun, $cutoff, $limit);
        } catch (\Exception $e) {
            $output->error(sprintf('[%s] 基线登记失败：%s', date('Y-m-d H:i:s'), $e->getMessage()));
            return 1;
        }
        if ($dryRun) {
            $output->writeln(sprintf(
                '[%s] DRY-RUN：当前将标记为基线的超时任务 %d 个（共扫描 %d，截止时刻 %s）。加 --execute 执行写入。',
                date('Y-m-d H:i:s'),
                $result['registered'],
                $result['scanned'],
                date('Y-m-d H:i:s', $cutoff)
            ));
        } else {
            $output->writeln(sprintf(
                '[%s] 已标记基线 %d 个（共扫描 %d，截止时刻 %s）。',
                date('Y-m-d H:i:s'),
                $result['registered'],
                $result['scanned'],
                date('Y-m-d H:i:s', $cutoff)
            ));
        }
        return 0;
    }
}
