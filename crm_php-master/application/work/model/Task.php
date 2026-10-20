<?php
// +----------------------------------------------------------------------
// | Description: 任务
// +----------------------------------------------------------------------
// | Author:  yykun
// +----------------------------------------------------------------------

namespace app\work\model;

use app\admin\controller\ApiCommon;
use think\Db;
use app\admin\model\Common;
use app\admin\model\Message;
use app\admin\model\User as UserModel;
use app\admin\model\Structure as StructureModel;
use app\admin\model\Comment as CommentModel;
use app\work\model\WorkLog as LogModel;
use app\work\model\WorkLable as lableModel;
use app\work\model\WorkClass as classModel;
use com\verify\HonrayVerify;
use think\Validate;
use think\Cache;

class Task extends Common
{
    /**
     * 为了数据库的整洁，同时又不影响Model和Controller的名称
     * 我们约定每个模块的数据表都加上相同的前缀，比如微信模块用weixin作为数据表前缀
     */
    protected $name = 'task';
    protected $createTime = 'create_time';
    protected $updateTime = 'update_time';
    protected $autoWriteTimestamp = true;
    protected $insert = [
        'status' => 1,
    ];

    /**
     * 项目下任务列表(看板视图)
     *
     * @param $request
     * @param $user_id
     * @return array|false
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\ModelNotFoundException
     * @throws \think\exception\DbException
     */
    public function getDataList($request, $user_id)
    {
        //权限项目判断
        $workModel = model('Work');
        $userModel = new \app\admin\model\User();
        $work_id = isset($request['work_id']) ? $request['work_id'] : 0;
        $stopTimeType = isset($request['stop_time_type']) ? (string)$request['stop_time_type'] : '';
        $labelIds = !empty($request['lable_id']) && is_array($request['lable_id']) ? $request['lable_id'] : [];
        $mainUserIds = !empty($request['main_user_id']) ? $request['main_user_id'] : [];
        $search = isset($request['search']) ? $request['search'] : '';
        $map=[];
        $ret = $workModel->checkWork($work_id, $user_id);
        if (!$ret) {
            $this->error = $workModel->getError();
            return false;
        }
        $classModel = model('WorkClass');
        $classArr = [];
        //删除还原的任务，归类至未分组列表下，此列表不可拖拽编辑
        if ($this->where(['class_id' => 0, 'ishidden' => 0, 'work_id' => $work_id])->find()) {
            $classArr = ['0' => ['name' => '未分组', 'class_id' => 0]];
        }
        $classList = $classModel->getDataList($work_id);
        $classRows = !empty($classList['list']) ? $classList['list'] : [];
        if ($classArr && $classRows) {
            $newList = array_merge($classArr, $classRows);
        } elseif ($classArr) {
            $newList = $classArr;
        } else {
            $newList = $classRows;
        }
        
        if ($stopTimeType !== '') {
            if ($stopTimeType == '5') { //没有截至日期
                $map['stop_time'] = '0';
            } elseif ($stopTimeType == '6') { //延期的
                $map['stop_time'] = ['between', [1, time()]];
                $map['status'] = 1;
            } elseif ($stopTimeType == '7') { //今日更新
                $timeAry = getTimeByType('today');
                $map['update_time'] = ['between', [$timeAry[0], $timeAry[1]]];
            } else {
                switch ($stopTimeType) {
                    case '1': //今天到期
                        $timeAry = getTimeByType('today');
                        break;
                    case '2': //明天到期
                        $temp = getTimeByType('today');
                        $timeAry[0] = $temp[1];
                        $timeAry[1] = $temp[1] + 3600 * 24;
                        break;
                    case '3': //一周内到期
                        $timeAry = getTimeByType('week');
                        break;
                    case '4': //一月内到期
                        $timeAry = getTimeByType('month');
                        break;
                    default:
                        break;
                }
                $map['stop_time'] = ['between', [$timeAry[0], $timeAry[1]]];
            }
        }
      
        if ($labelIds) {
            $taskIds = [];
            $task_ids = [];
            foreach ($labelIds as $v) {
                $task_id = [];
                $lableWhere = [];
                $lableWhere['lable_id'] = ['like', '%,' . $v . ',%'];
                $lableWhere['work_id'] = $work_id;
                $lableWhere['status'] = ['in', ['1', '5']];
                $lableWhere['ishidden'] = 0;
                $lableWhere['pid'] = 0;
                $lableWhere['is_archive'] = 0;
                $task_id = $this->where($lableWhere)->column('task_id');
                if ($task_id && $task_ids) {
                    $task_ids = array_unique(array_filter(array_merge($task_ids, $task_id)));
                } elseif ($task_id) {
                    $task_ids = $task_id;
                }
            }
            $map['task_id'] = ['in', $task_ids];
        }
        
        $data = array();
        foreach ($newList as $key => $value) {
            $data[$key]['class_id'] = $value['class_id'] ?: -1;
            $data[$key]['class_name'] = $value['name'];
           
            $map['status'] = $map['status'] ?: ['in', ['1', '5']];
           
            $map['ishidden'] = 0;
            $map['work_id'] = $request['work_id'];
            $map['class_id'] = $value['class_id'];
            $map['pid'] = 0;
            $map['is_archive'] = 0;
            $map['main_user_id'] = $mainUserIds;
            $taskList = [];
            $map['search'] = $search;
            $resTaskList = $this->getTaskList($map);
            $data[$key]['count'] = $resTaskList['count'];
            $data[$key]['list'] = $resTaskList['list'];
        }
        return $data;
    }

    /**
     * 项目下任务列表(负责人视图)
     *
     * @param $request
     * @param $user_id
     * @return array|false
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\ModelNotFoundException
     * @throws \think\exception\DbException
     */
    public function getOwnerTaskList($request, $user_id)
    {
        //权限项目判断
        $workModel = model('Work');
        $userModel = new \app\admin\model\User();
        $work_id = isset($request['work_id']) ? $request['work_id'] : 0;
        $stopTimeType = isset($request['stop_time_type']) ? (string)$request['stop_time_type'] : '';
        $labelIds = !empty($request['lable_id']) && is_array($request['lable_id']) ? $request['lable_id'] : [];
        $filterMainUserIds = !empty($request['main_user_id']) ? $request['main_user_id'] : [];
        $ret = $workModel->checkWork($work_id, $user_id);
        if (!$ret) {
            $this->error = $workModel->getError();
            return false;
        }

        $newList = db('task')->alias('task')->join('__ADMIN_USER__ user', 'user.id = task.main_user_id', 'LEFT')
                    ->field(['user.id', 'user.realname'])->where('work_id', $work_id)->group('task.main_user_id')->select();

        if ($filterMainUserIds) {
            $map['main_user_id'] = ['in', $filterMainUserIds];
        }
        //截止时间
        if ($stopTimeType !== '') {
            if ($stopTimeType == '5') { //没有截至日期
                $map['stop_time'] = '0';
            } elseif ($stopTimeType == '6') { //延期的
                $map['stop_time'] = ['between', [1, time()]];
                $map['status'] = 1;
            } elseif ($stopTimeType == '7') { //今日更新
                $timeAry = getTimeByType('today');
                $map['update_time'] = ['between', [$timeAry[0], $timeAry[1]]];
            } else {
                switch ($stopTimeType) {
                    case '1': //今天到期
                        $timeAry = getTimeByType('today');
                        break;
                    case '2': //明天到期
                        $temp = getTimeByType('today');
                        $timeAry[0] = $temp[1];
                        $timeAry[1] = $temp[1] + 3600 * 24;
                        break;
                    case '3': //一周内到期
                        $timeAry = getTimeByType('week');
                        break;
                    case '4': //一月内到期
                        $timeAry = getTimeByType('month');
                        break;
                    default:
                        break;
                }
                $map['stop_time'] = ['between', [$timeAry[0], $timeAry[1]]];
            }
        }
        if ($labelIds) {
            $taskIds = [];
            $task_ids = [];
            foreach ($labelIds as $v) {
                $task_id = [];
                $lableWhere = [];
                $lableWhere['lable_id'] = ['like', '%,' . $v . ',%'];
                $lableWhere['work_id'] = $work_id;
                $lableWhere['status'] = ['in', ['1', '5']];
                $lableWhere['ishidden'] = 0;
                $lableWhere['pid'] = 0;
                $lableWhere['is_archive'] = 0;
                $task_id = $this->where($lableWhere)->column('task_id');
                if ($task_id && $task_ids) {
                    $task_ids = array_unique(array_filter(array_merge($task_ids, $task_id)));
                } elseif ($task_id) {
                    $task_ids = $task_id;
                }
            }
            $map['task_id'] = ['in', $task_ids];
        }
        $data = array();
        foreach ($newList as $key => $value) {
            $data[$key]['class_id'] = $value['id'];
            $data[$key]['class_name'] = $value['realname'];

            $map['status'] = $map['status'] ?: ['in', ['1', '5']];
            $map['ishidden'] = 0;
            $map['work_id'] = $request['work_id'];
            $map['main_user_id'] = $value['id'];
            $map['pid'] = 0;
            $map['is_archive'] = 0;

            $taskList = [];
            $resTaskList = $this->getTaskList($map);
            $data[$key]['count'] = $resTaskList['count'];
            $data[$key]['list'] = $resTaskList['list'];
        }
        return $data;
    }

    /**
     * 根据任务ID 获取操作记录
     * @return
     * @author yykun
     */
    public function getTaskLogList($param)
    {
        $list = Db::name('WorkTaskLog')->alias('l')
            ->join('AdminUser u', 'u.id = l.user_id', 'LEFT')
            ->field('l.*,u.realname,u.thumb_img')
            ->where('l.task_id =' . $param['task_id'])
            ->order('l.log_id desc')
            ->select();
        foreach ($list as $key => $value) {
            $list[$key]['thumb_img']   = $value['thumb_img'] ? getFullPath($value['thumb_img']) : '';
            $list[$key]['create_time'] = !empty($value['create_time']) ? date('Y-m-d H:i:s', $value['create_time']) : null;
        }
        return $list ?: [];
    }

    /**
     * 根据主键获取详情
     * @return
     * @author yykun
     */
    public function getDataById($id = '', $userInfo)
    {
        //读取参与人
        $userModel = new UserModel();
        $structModel = new StructureModel();
        $recordModel = new \app\admin\model\Record();
        $taskInfo = $this->where(['task_id' => $id])->find();
        if (!$taskInfo) {
            $this->error = '任务不存在或已删除';
            return false;
        }

        # 日期格式
        $taskInfo['start_time'] = !empty($taskInfo['start_time']) ? date('Y-m-d', $taskInfo['start_time']) : null;
        $taskInfo['stop_time'] = !empty($taskInfo['stop_time']) ? date('Y-m-d H:i:s', $taskInfo['stop_time']) : null;
        $taskInfo['hidden_time'] = !empty($taskInfo['hidden_time']) ? date('Y-m-d H:i:s', $taskInfo['hidden_time']) : null;

        $userlist = $userModel->getDataByStr($taskInfo['owner_user_id']);
        $taskInfo['owner_list'] = $userlist ?: array();

        $workInfo = Db::name('Work')->where(['work_id' => $taskInfo['work_id']])->find();
        $taskInfo['work_name'] = $workInfo['name'] ?: '';

        //读取部门
        $structList = $structModel->getDataByStr($taskInfo['structure_ids']);
        $taskInfo['struct_list'] = $structList ?: array();

        //负责人
        $mainData = [];
        if ($taskInfo['main_user_id']) {
            $mainData = $userModel->getDataById($taskInfo['main_user_id']);
        }
        $taskInfo['main_user_name'] = !empty($mainData['realname']) ? $mainData['realname'] : '';
        $taskInfo['main_user_img'] = !empty($mainData['thumb_img']) ? $mainData['thumb_img'] : '';
        $taskInfo['main_user'] = [
            'id' => !empty($taskInfo['main_user_id']) ? $taskInfo['main_user_id'] : 0,
            'realname' => $taskInfo['main_user_name'],
            'img' => $taskInfo['main_user_img']
        ];
        $lablelist = [];
        if ($taskInfo['lable_id']) {
            $lableModel = new \app\work\model\WorkLable();
            $lablelist = $lableModel->getDataByStr($taskInfo['lable_id']);
        }
        $taskInfo['lable_list'] = $lablelist ?: array();

        $commonmodel = new \app\admin\model\Comment();
        $param['type_id'] = $taskInfo['task_id'];
        $param['type'] = 'task';
        $taskInfo['replyList'] = $commonmodel->read($param);
        $subTaskList = $this->alias('t')
            ->join('AdminUser u', 'u.id = t.main_user_id', 'LEFT')
            ->field('t.task_id,t.pid,t.name,t.main_user_id,t.stop_time,t.status,t.class_id,u.id as main_user_id,u.realname,u.thumb_img')
            ->where(' t.ishidden = 0 and ( t.status=1 or t.status=5 ) and t.pid =' . $id)
            ->select();
        $complete = 0;
        foreach ($subTaskList as $key => $value) {
            $subTaskList[$key]['main_user'] = [
                'id' => $value['main_user_id'],
                'img' => $value['thumb_img'],
                'realname' => $value['realname']
            ];
            $subTaskList[$key]['thumb_img'] = $value['thumb_img'] ? getFullPath($value['thumb_img']) : '';
            $subTaskList[$key]['stop_time'] = !empty($value['stop_time']) ? date('Y-m-d H:i:s', $value['stop_time']) : null;
            if ($value['status'] == 5) ++$complete;
        }
        # 子任务
        $taskInfo['subTaskList'] = $subTaskList;
        # 子任务完成总数
        $taskInfo['subTaskComplete'] = $complete;
        # 附件
        $taskInfo['fileList'] = $this->getTaskFile($id);
        //相关业务
        $relationArr = $recordModel->getListByRelationId('task', $id);
        $taskInfo['businessList'] = $relationArr['businessList'];
        $taskInfo['contactsList'] = $relationArr['contactsList'];
        $taskInfo['contractList'] = $relationArr['contractList'];
        $taskInfo['customerList'] = $relationArr['customerList'];
        if (!strripos($taskInfo['create_time'], '-')) {
            $taskInfo['create_time'] = date('Y-m-d H:i:s', $taskInfo['create_time']);
        }
        if (!strripos($taskInfo['update_time'], '-')) {
            $taskInfo['update_time'] = date('Y-m-d H:i:s', $taskInfo['update_time']);
        }
        $taskInfo['start_time'] = !empty($taskInfo['start_time']) ? $taskInfo['start_time'] : null;
        $taskInfo['stop_time'] = !empty($taskInfo['stop_time']) ? $taskInfo['stop_time'] : null;
        $taskInfo['archive_time'] = !empty($taskInfo['archive_time']) ? date('Y-m-d H:i:s', $taskInfo['archive_time']) : null;

        $createUserInfo = $userModel->getDataById($taskInfo['create_user_id']);
        $createUserInfo['thumb_img'] = $createUserInfo['thumb_img'] ? getFullPath($createUserInfo['thumb_img']) : '';
        $taskInfo['create_user_info'] = $createUserInfo;
        return $taskInfo;
    }

    /**
     * 获取任务附件列表
     *
     * @param $taskId
     * @return bool|\PDOStatement|string|\think\Collection
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\ModelNotFoundException
     * @throws \think\exception\DbException
     */
    private function getTaskFile($taskId)
    {
        # 查询文件IDS
        $fileIds = Db::name('work_task_file')->where('task_id', $taskId)->column('file_id');

        # 查询附件
        $list = Db::name('admin_file')->whereIn('file_id', $fileIds)->select();

        foreach ($list as $key => $value) {
            $list[$key]['size'] = format_bytes($value['size']); //字节转换
            $list[$key]['create_time'] = date('Y-m-d H:i:s', $value['create_time']);
            $list[$key]['ext'] = getExtension($value['save_name']);
            $list[$key]['file_path'] = getFullPath($value['file_path']);
            $list[$key]['file_path_thumb'] = getFullPath($value['file_path_thumb']);
        }

        return $list;
    }

    /**
     * 创建任务
     * @return
     * @author yykun
     */
    public function createTask($param)
    {
        // 部分业务需要在自身事务提交后再发送通知，避免通知先于扩展数据落库。
        $skipAllocationNotice = !empty($param['_skip_allocation_notice']);
        unset($param['_skip_allocation_notice']);
        // 批量导入等场景跳过钉钉创建通知，避免批量刷屏
        $skipCreateNotify = !empty($param['_skip_create_notify']);
        unset($param['_skip_create_notify']);

        # 子任务
        $subtask = !empty($param['subtask']) ? $param['subtask'] : [];
        unset($param['subtask']);

        # 附件
        $files = !empty($param['files']) ? $param['files'] : '';
        unset($param['files']);

        $param['status'] = 1;
        $rdata = [];
        $rdata['customer_ids'] = !empty($param['customer_ids']) ? arrayToString($param['customer_ids']) : '';
        $rdata['contacts_ids'] = !empty($param['contacts_ids']) ? arrayToString($param['contacts_ids']) : '';
        $rdata['business_ids'] = !empty($param['business_ids']) ? arrayToString($param['business_ids']) : '';
        $rdata['contract_ids'] = !empty($param['contract_ids']) ? arrayToString($param['contract_ids']) : '';
        $arr = ['customer_ids', 'contacts_ids', 'business_ids', 'contract_ids'];
        foreach ($arr as $value) {
            unset($param[$value]);
        }
        $main_user_id = $param['main_user_id'] ?: $param['create_user_id'];
        $param['owner_user_id'] = ','.$main_user_id.','; //参与人
        $param['main_user_id'] = $main_user_id; //负责人
        $param['start_time']   = !empty($param['start_time']) ? strtotime($param['start_time']) : 0;
        // 截止时间统一解析：仅日期 → 该日 17:00（Asia/Shanghai）；明确时间保留时分秒；非法严格拒绝
        $stopParsed = \app\work\logic\TaskDueTime::parse(isset($param['stop_time']) ? $param['stop_time'] : '');
        if ($stopParsed === false) {
            $this->error = '截止时间格式无效';
            return false;
        }
        $param['stop_time'] = $stopParsed;
        if (!empty($param['stop_time']) && $param['start_time'] > $param['stop_time']) {
            $this->error = '截止时间不能在开始时间之前';
            return false;
        }
        $this->data($param)->allowField(true)->save();
        $task_id = $this->task_id;
        if ($task_id) {
            $rdata['status'] = 1;
            $rdata['create_time'] = time();
            $rdata['task_id'] = $task_id;
            Db::name('TaskRelation')->insert($rdata);

            if (!$param['pid']) {
                $taskLog = new LogModel();
                $datalog['name'] = $param['name'];
                $datalog['user_id'] = $param['create_user_id'];
                $datalog['task_id'] = $task_id;
                $datalog['work_id'] = $param['work_id'] ?: '';
                $ret = $taskLog->newTaskLog($datalog);
                //抄送站内信
                if (!$skipAllocationNotice) {
                    (new Message())->send(
                        Message::TASK_ALLOCATION,
                        [
                            'title' => $param['name'],
                            'action_id' => $task_id
                        ],
                        stringToArray($param['owner_user_id'])
                    );
                }
            }

            # 添加活动记录
            if (!empty($rdata['customer_ids']) || !empty($rdata['contacts_ids']) || !empty($rdata['business_ids']) || !empty($rdata['contract_ids'])) {
                Db::name('crm_activity')->insert([
                    'type' => 2,
                    'activity_type' => 11,
                    'activity_type_id' => $task_id,
                    'content' => $param['name'],
                    'create_user_id' => $param['create_user_id'],
                    'update_time' => time(),
                    'create_time' => time(),
                    'customer_ids' => !empty($rdata['customer_ids']) ? $rdata['customer_ids'] : '',
                    'contacts_ids' => !empty($rdata['contacts_ids']) ? $rdata['contacts_ids'] : '',
                    'business_ids' => !empty($rdata['business_ids']) ? $rdata['business_ids'] : '',
                    'contract_ids' => !empty($rdata['contract_ids']) ? $rdata['contract_ids'] : ''
                ]);
            }

            # 添加附件
            if (!empty($files)) {
                $fileData = [];
                foreach ($files as $key => $value) {
                    $fileData[] = ['file_id' => $value, 'task_id' => $task_id];
                }
                db('work_task_file')->insertAll($fileData);
            }
            # 添加子任务
            if (!empty($subtask)) {
                $subtaskData = [];
                foreach ($subtask as $key => $value) {
                    // 子任务截止时间同样按统一规则解析（仅日期 → 当日 17:00）
                    $subStop = \app\work\logic\TaskDueTime::parse(isset($value['stop_time']) ? $value['stop_time'] : '');
                    if ($subStop === false) {
                        $this->error = '子任务截止时间格式无效';
                        return false;
                    }
                    $stopTime    = $subStop;
                    $ownerUserId = !empty($value['owner_user_id']) ? $value['owner_user_id']        : $param['create_user_id'];

                    $subtaskData[] = [
                        'name'           => $value['name'],
                        'create_user_id' => $param['create_user_id'],
                        'main_user_id'   => $ownerUserId,
                        'owner_user_id'  => $ownerUserId,
                        'create_time'    => time(),
                        'update_time'    => time(),
                        'pid'            => $task_id,
                        'start_time'     => 0,
                        'stop_time'      => $stopTime
                    ];
                }
                Db::name('task')->insertAll($subtaskData);
                foreach ($subtaskData as $v){
                    RecordActionLog($param['create_user_id'],'work_task','save',$param['name'],'','','新增了子任务'.$v['name']);
                }
            }
            RecordActionLog($param['create_user_id'],'work_task','save',$param['name'],'','','新增任务'.$param['name']);
            // 统一入口：登记延迟 60 秒的钉钉创建通知事件（直接建/项目任务/台账转与自动建均覆盖）。
            // 与任务写入同一事务：事务回滚时事件一并回滚；表不存在时仅记录日志不影响业务。
            if (!$skipCreateNotify && empty($param['pid'])) {
                (new \app\work\logic\TaskNotifyQueue())->registerCreateEvent($task_id, (int)$param['create_user_id']);
            }
            return $task_id;
        } else {
            $this->error = '添加失败';
            return false;
        }
    }

    /**
     * 编辑任务
     *
     * @param $param
     * @return bool
     * @throws \think\Exception
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\ModelNotFoundException
     * @throws \think\exception\DbException
     * @throws \think\exception\PDOException
     */
    public function updateDetTask($param)
    {
        $LogModel = new LogModel();
        $userModel = new UserModel();
        $lableModel = new lableModel();
        $StructureModel = new StructureModel();
        $createUserId = $param['create_user_id'];
        $notifyEvent = '';
        $type = $param['type'] ?: '';
        if (!$param['task_id']) {
            $this->error = '参数错误！';
            return false;
        }
        //关联业务
        if (isset($param['customer_ids']) && !empty($param['customer_ids'])) $rdata['customer_ids'] = arrayToString($param['customer_ids']);
        if (isset($param['contacts_ids']) && !empty($param['contacts_ids'])) $rdata['contacts_ids'] = arrayToString($param['contacts_ids']);
        if (isset($param['business_ids']) && !empty($param['business_ids'])) $rdata['business_ids'] = arrayToString($param['business_ids']);
        if (isset($param['contract_ids']) && !empty($param['contract_ids'])) $rdata['contract_ids'] = arrayToString($param['contract_ids']);

        $rdata['task_id'] = $param['task_id'];
        $arr = ['customer_ids', 'contacts_ids', 'business_ids', 'contract_ids'];
        foreach ($arr as $value) {
            unset($param[$value]);
        }

        # 调整时间参数格式（截止时间统一解析：仅日期 → 该日 17:00；非法严格拒绝）
        if (isset($param['stop_time']) && $param['stop_time'] !== '' && $param['stop_time'] !== null) {
            $stopParsed = \app\work\logic\TaskDueTime::parse($param['stop_time']);
            if ($stopParsed === false) {
                $this->error = '截止时间格式无效';
                return false;
            }
            $param['stop_time'] = $stopParsed;
            $currentStart = (int)$this->where('task_id', (int)$param['task_id'])->value('start_time');
            if ($currentStart > 0 && $param['stop_time'] > 0 && $currentStart > $param['stop_time']) {
                $this->error = '截止时间不能早于开始时间';
                return false;
            }
        }
        if (!empty($param['start_time'])) $param['start_time'] = strtotime($param['start_time']);

        if (empty($param['stop_time'])  && $param['stop_time'] === null)  unset($param['stop_time']);
        if (empty($param['start_time']) && $param['start_time'] === null) unset($param['start_time']);

        $data = array();
        $taskInfo = $this->get($param['task_id']);
        $taskInfo = json_decode(json_encode($taskInfo), true);
        $data['type'] = $param['type'];
        $data['before'] = $taskInfo[$param['type']] ? $taskInfo[$param['type']] : '空';
        $target_name=$taskInfo['name'];
        switch ($type) {
            case 'name' :
                $data['after'] = $param['name'];
                $name='任务名称';
                $count_name=$param['name'];
                break;
            case 'stop_time' :
                if ($param['stop_time']) {
                    $data['after'] = date("Y-m-d H:i", $param['stop_time']);
                } else {
                    $data['after'] = '无';
                }
                $name='结束时间';
                $count_name=$data['after'];
                break;
            case 'start_time' :
                if (!empty($param['start_time'])) {
                    $data['after'] = date("Y-m-d", $param['stop_time']);
                } else {
                    $data['after'] = '无';
                }
                $count_name=$data['after'];
                $name='开始时间';
                break;
            case 'class_id'    :
                //类型修改
                $classModel = model('WorkClass');
                $taskInfo = $classModel->getDataById($param['class_id']);
                $data['after'] = $taskInfo['name'];
                $name='类型';
                break;
            case 'lable_id_add' :
                //标签添加
                $oldLabel = !empty($taskInfo['lable_id']) ? $lableModel->getNameByIds(stringToArray($taskInfo['lable_id'])) : [];
                $lable = $lableModel->getNameByIds($param['lable_id_add']);
                if ($taskInfo['lable_id'] && $param['lable_id_add']) {
                    $param['lable_id_add'] = array_unique(array_merge(stringToArray($taskInfo['lable_id']), $param['lable_id_add']));
                }
                $param['lable_id'] = arrayToString($param['lable_id_add']);
                $addLabel = !empty($lable) ? array_diff($lable, $oldLabel) : '';
                $data['after'] = !empty($addLabel) ? implode(',', $addLabel) : '';
                unset($param['lable_id_add']);
                $count_name=$data['after'];
                $name='标签';
                break;
            case 'lable_id_del' :
                //标签删除
                $lable = $lableModel->getNameByIds($param['lable_id_del']);
                if ($param['lable_id_del']) {
                    $lable_id = array_unique(array_diff(stringToArray($taskInfo['lable_id']), $param['lable_id_del']));
                    $param['lable_id'] = arrayToString($lable_id);
                } else {
                    $param['lable_id'] = $taskInfo['lable_id'];
                }
                $data['after'] = $lable ? implode(',', $lable) : '';
                unset($param['lable_id_del']);
                $count_name=$data['after'];
                $name='删除标签';
                break;
            case 'structure_id_del' :
                //删除参与部门
                $structuredet = $StructureModel->getDataById($param['structure_id']);
                $param['structure_ids'] = str_replace(',' . $param['structure_id_del'] . ',', ',', $taskInfo['structure_ids']); //删除
                $data['after'] = $structuredet['name'];
                unset($param['structure_id_del']);
                $count_name=$data['after'];
                $name='删除参与部门';
                break;
            case 'structure_id_add' :
                //添加参与部门
                $structuredet = $StructureModel->getDataById($param['owner_userid_add']);
                if ($taskInfo['structure_ids']) {
                    $param['structure_ids'] = $taskInfo['structure_ids'] . $param['structure_id_add'] . ','; //追加
                } else {
                    $param['structure_ids'] = ',' . $param['structure_id_add'] . ','; //首次添加
                }
                $data['after'] = $structuredet['name'];
                unset($param['structure_id_add']);
                $count_name=$data['after'];
                $name='参与部门';
                break;
            case 'owner_userid_del' :
                //删除参与成员
                $userdet = $userModel->getDataById($param['owner_userid_del']);
                $param['owner_user_id'] = str_replace(',' . $param['owner_userid_del'] . ',', ',', $taskInfo['owner_user_id']); //删除
                $data['after'] = $userdet['realname'];
                unset($param['owner_userid_del']);
                $count_name=$data['after'];
                $name='删除参与成员';
                break;
            case 'owner_userid_add' :
                //添加参与成员
                $userdet = $userModel->getDataById($param['owner_userid_add']);
                if ($taskInfo['owner_user_id']) {
                    $param['owner_user_id'] = $taskInfo['owner_user_id'] . $param['owner_userid_add'] . ','; //追加
                } else {
                    $param['owner_user_id'] = ',' . $param['owner_userid_add'] . ','; //首次添加
                }
                $data['after'] = $userdet['realname'];
                unset($param['owner_userid_add']);
                $count_name=$data['after'];
                $name='参与成员';
                break;
            case 'main_user_id' :
                //设置负责人
                $userdet = $userModel->getDataById($param['main_user_id']);
                $data['after'] = '设定' . $userdet['realname'] . '为主要负责人！';
                $count_name=$userdet['realname'];
                $name='负责人';
                if ((int)$taskInfo['main_user_id'] === (int)$param['main_user_id']) {
                    // 负责人未变化（重复提交/同负责人）：不视为变更，
                    // 不发分配消息、不递增 owner_version、不登记分配通知
                    break;
                }
                (new Message())->send(
                    Message::TASK_ALLOCATION,
                    [
                        'title' => $taskInfo['name'],
                        'action_id' => $param['task_id']
                    ],
                   $param['main_user_id']
                );
                $notifyEvent = '负责人变更';
                break;
        }

        $param['update_time'] = time();
        $data['work_id'] = $param['work_id'];
        $data['task_id'] = $param['task_id'];
        $data['user_id'] = $param['create_user_id'];
        unset($param['type']);
        unset($param['create_user_id']);
        // 负责人变更：在同一 UPDATE 语句内原子递增 owner_version（分配通知按
        // 任务+变更版本去重的版本来源）；未部署该列时跳过（队列退化为秒级版本）
        if ($notifyEvent && \app\work\logic\TaskNotifyQueue::ownerVersionColumnExists()) {
            $param['owner_version'] = ['inc', 1];
        }
        $flag = $this->where(['task_id' => $param['task_id']])->update($param);
        if ($flag || count($rdata)) {
            if ($param['owner_user_id']) {
                $this->where(['task_id' => $param['task_id']])->setField('owner_user_id', $param['owner_user_id']);
            }
            if (!$param['pid']) {
                $LogModel = new LogModel();
                $taskInfo = $LogModel->taskLogAdd($data);
                if(empty($name)){
                    if(!empty($param['description'])){
                        $name='描述';
                    }
                }
                $count_name=empty($count_name)?$target_name:$count_name;
                RecordActionLog($createUserId, 'work_task', 'update',$target_name, '','','修改任务'.$name.'：'.$count_name);
                $resRelation = Db::name('TaskRelation')->where(['task_id' => $param['task_id']])->find();
                if ($resRelation) {
                    Db::name('TaskRelation')->where(['task_id' => $param['task_id']])->update($rdata); //更新关联关系
                } else {
                    $rdata['create_time'] = time();
                    $rdata['status'] = 1;
                    Db::name('TaskRelation')->insert($rdata); //更新关联关系
                }
            }
            # 删除活动记录
            Db::name('crm_activity')->where(['activity_type' => 11, 'activity_type_id' => $param['task_id']])->delete();
            # 添加活动记录
            if (!empty($rdata['customer_ids']) || !empty($rdata['contacts_ids']) || !empty($rdata['business_ids']) || !empty($rdata['contract_ids'])) {
                Db::name('crm_activity')->insert([
                    'type'             => 2,
                    'activity_type'    => 11,
                    'activity_type_id' => $param['task_id'],
                    'content'          => $param['name'],
                    'create_user_id'   => $createUserId,
                    'update_time'      => time(),
                    'create_time'      => time(),
                    'customer_ids'     => !empty($rdata['customer_ids']) ? $rdata['customer_ids'] : '',
                    'contacts_ids'     => !empty($rdata['contacts_ids']) ? $rdata['contacts_ids'] : '',
                    'business_ids'     => !empty($rdata['business_ids']) ? $rdata['business_ids'] : '',
                    'contract_ids'     => !empty($rdata['contract_ids']) ? $rdata['contract_ids'] : ''
                ]);
            }
            if ($notifyEvent) {
                // 等待期/发送中的负责人变更合并进创建通知（发送后由队列协调补登记）；
                // 创建通知已发出（或确定不再发出）后才登记分配通知，走统一队列具备失败重试
                $notifyQueue = new \app\work\logic\TaskNotifyQueue();
                if (!$notifyQueue->shouldMergeOwnerChange($param['task_id'])) {
                    $notifyQueue->registerAssignEvent($param['task_id'], (int)$param['main_user_id'], (int)$createUserId);
                }
            }
            return (int)$param['task_id'];
        } else {
            $this->error = '操作失败';
            return 0;
        }
    }

    //根据IDs获取数组
    public function getDataByStr($idstr)
    {
        $idArr = stringToArray($idstr);

        if (!$idArr) {
            return [];
        }
        $list = db('work_task_lable')->where(['lable_id' => ['in', $idArr]])->select();
        return $list;
    }

    /**
     * 任务统计不同状态
     * @param
     * @return
     * @author yykun
     */
    public function getCount($status = 0)
    {
        $map = array();
        if ($status > 0) {
            $map['status'] = $status;
        }
        $count = $this->where($map)->count();
        return $count ?: 0;
    }

    /**
     * 获取某一月份任务列表
     * @param
     * @return
     * @author yykun
     */
    public function getDateList($param)
    {
        $start_time = $param['start_time'];
        $stop_time = $param['stop_time'];
        $user_id = $param['user_id'];
        // $date_list = dateList($start_time, $stop_time, 1);
        $where = [];
        $where['ishidden'] = 0;
        $where['is_archive'] = 0;
        $where['status'] = 1;
        $where['pid'] = 0;
        $str = ',' . $user_id . ',';
        $whereStr = ' ( create_user_id = ' . $user_id . ' or ( owner_user_id like "%' . $str . '%") or ( main_user_id = ' . $user_id . ' ) )';
        $whereDate = '( stop_time > 0 and stop_time between ' . $start_time . ' and ' . $stop_time . ' ) or ( update_time between ' . $start_time . ' and ' . $stop_time . ' )';
        $list = db('task')
            ->where($where)
            ->where($whereStr)
            ->where($whereDate)
            ->field('task_id,name,priority,start_time,stop_time,priority,update_time')
            ->select();
        return $list ?: [];
    }

    /**
     * 删除任务
     * @param
     * @return
     * @author yykun
     */
    public function delTaskById($param)
    {
        if (!$param['task_id']) {
            $this->error = '参数错误';
            return false;
        }
        $taskInfo = $this->get($param['task_id']);
        if (!$taskInfo) {
            $this->error = '数据不存在或已删除';
            return false;
        }
        $map['task_id'] = $param['task_id'];
        $temp['ishidden'] = 1;
        $temp['hidden_time'] = time();
        $flag = $this->where($map)->update($temp);
        if ($flag) {
            # 删除任务的活动记录
            db('crm_activity')->where(['type' => 2, 'activity_type' => 11, 'activity_type_id' => $param['task_id']])->delete();
            return true;
        } else {
            $this->error = '删除失败';
            return false;
        }
    }

    /**
     * 归档任务
     * @param
     * @return
     * @author yykun
     */
    public function archiveData($param)
    {
        $data['is_archive'] = 1;
        $data['archive_time'] = time();
        $dataInfo=$this->get($param['task_id']);
        $dataInfo = json_decode(json_encode($dataInfo), true);
        $flag = $this->where(['task_id' => $param['task_id']])->update($data);
        if ($flag) {
            RecordActionLog($param['create_user_id'], 'work_task', 'archiveData',$dataInfo['name'], '','','归档了任务：'.$dataInfo['name']);
            return true;
        } else {
            $this->error = '归档失败';
            return false;
        }
    }

    /**
     * 归档任务恢复
     * @param
     * @return
     * @author yykun
     */
    public function recover($param)
    {
        $dataInfo=$this->get($param['task_id']);
        $dataInfo = json_decode(json_encode($dataInfo), true);
        $flag = $this->where(['task_id' => $param['task_id']])->setField('is_archive', 0);
        if ($flag) {
            //添加日志
            RecordActionLog($param['create_user_id'], 'work_task', 'recover',$dataInfo['name'], '','','归档了任务：'.$dataInfo['name']);
            return true;
        } else {
            $this->error = '操作失败';
            return false;
        }
    }

    /**
     * 任务权限判断
     * @param
     * @return
     * @author Michael_xu
     */
    public function checkTask($task_id, $userInfo)
    {
        $userModel = new \app\admin\model\User();
        $taskInfo = $this->get($task_id);
        
        if (!$taskInfo) {
            $this->error = '该任务不存在或已删除';
            return false;
        }
        $user_id = $userInfo['id'];
        $structure_id = $userInfo['structure_id'];
        $adminTypes = adminGroupTypes($user_id);
        if (in_array(1, $adminTypes) || in_array(7, $adminTypes)) {
            return true;
        }
        if (($taskInfo['create_user_id'] == $user_id) || ($taskInfo['main_user_id'] == $user_id) || in_array($user_id, stringToArray($taskInfo['owner_user_id'])) || in_array($structure_id, stringToArray($taskInfo['structure_ids']))) {
            return true;
        }
        $workInfo = db('work')->where(['work_id' => $taskInfo['work_id']])->find();
        if ($taskInfo['is_open'] == 1) {
            return true;
        } else {
            //私有项目(只有项目成员可以查看)
            $workUser = db('work_user')->where(['work_id' => $taskInfo['work_id']])->column('user_id');
            if ($workUser && in_array($user_id, $workUser)) {
                return true;
            }
            return false;
        }
    }

    /**
     * 查看关联个数
     * @param
     * @return
     * @author yykun
     */
    public function getRelationCount($task_id)
    {
        $relationInfo = Db::name('TaskRelation')->where(['task_id' => $task_id])->find();
        $count = 0;
        if ($relationInfo) {
            $count1 = count(stringToArray($relationInfo['customer_ids']));
            $count2 = count(stringToArray($relationInfo['contacts_ids']));
            $count3 = count(stringToArray($relationInfo['business_ids']));
            $count4 = count(stringToArray($relationInfo['contract_ids']));
            $count = $count1 + $count2 + $count3 + $count4;
        }
        return $count;
    }

    /**
     * 任务列表
     *
     * @param $request
     * @return array
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\ModelNotFoundException
     * @throws \think\exception\DbException
     */
    public function getTaskList($request)
    {
       
        $search = isset($request['search']) ? $request['search'] : '';
        $whereStr = isset($request['whereStr']) ? $request['whereStr'] : [];
        $lable_id = isset($request['lable_id']) ? $request['lable_id'] : '';
        $main_user_id = isset($request['main_user_id']) ? $request['main_user_id'] : [];
        $taskSearch = !empty($request['taskSearch']) ? $request['taskSearch'] : '';
        $isArchive = !empty($request['is_archive']) ? $request['is_archive'] : 0;
        unset($request['search']);
        unset($request['whereStr']);
        unset($request['lable_id']);
        unset($request['main_user_id']);
        $request = $this->fmtRequest($request);
        $requestMap = $request['map'] ?: [];
        $userModel = new \app\admin\model\User();
        $lableModel = new \app\work\model\WorkLable();
        $map = $requestMap;
        $map['ishidden'] = isset($requestMap['ishidden']) ? $requestMap['ishidden'] : 0;
        $map = where_arr($map, 'work', 'task', 'index');
        if ($search) {
            //普通筛选
            $map['task.name'] = ['like', '%' . $search . '%'];
        }
        if ($lable_id) {
            $map['task.lable_id'] = array('like', '%' . $lable_id . '%');
        }
        $dataCount = db('task')->alias('task')->where($map)->where($whereStr)->where($taskSearch)->count();
        $taskList = [];
        $logWhere='';
        if ($main_user_id) {
            if (!is_array($main_user_id)) {
                $main_user_id = [$main_user_id];
            }
            foreach ($main_user_id as $key => $value) {
                $logWhere.= '( task.owner_user_id like "%,' . $value . ',%") OR ';
            }
            if (!empty($logWhere)) $logWhere = '(' . rtrim($logWhere, 'OR ') . ')';
        }
        if ($dataCount) {
            $taskList = db('task')
                ->alias('task')
                ->join('AdminUser u', 'u.id = task.main_user_id', 'LEFT')
                ->join('Work w', 'w.work_id = task.work_id', 'LEFT')
                ->field('task.task_id,task.name,task.main_user_id,task.is_top,task.work_id,task.lable_id,task.priority,task.stop_time,task.status,task.pid,task.create_time,task.owner_user_id,u.realname as main_user_name,u.thumb_img,w.name as work_name,color')
                ->where($map)
                ->where($whereStr)
                ->where($logWhere)
                ->where($taskSearch)
                ->order('task.status asc,task.order_id asc')
                ->select();
            foreach ($taskList as $key => $value) {
                if ($value['pid'] > 0) {
                    $p_det = $this->field('task_id,name')->where(['task_id' => $value['pid']])->find();
                    $taskList[$key]['pname'] = $p_det['name'];
                } else {
                    $taskList[$key]['pname'] = '';
                }
                $taskList[$key]['thumb_img'] = $value['thumb_img'] ? getFullPath($value['thumb_img']) : '';
                $subcount = $this->where(['ishidden' => 0, 'status' => 1, 'pid' => $value['task_id']])->count();
                $subdonecount = $this->where(['ishidden' => 0, 'status' => 5, 'pid' => $value['task_id']])->count();
                $taskList[$key]['subcount'] = $subcount; //子任务
                $taskList[$key]['subdonecount'] = $subdonecount; //已完成子任务
                $taskList[$key]['commentcount'] = Db::name('AdminComment')->where(['type' => 'task', 'type_id' => $value['task_id']])->count(); //评论
                $taskList[$key]['filecount'] = Db::name('WorkTaskFile')->where(['task_id' => $value['task_id']])->count();
                $lableList = [];
                if ($value['lable_id']) {
                    $lableList = $lableModel->getDataByStr($value['lable_id']);
                    $taskList[$key]['lableList'] = $lableList ?: array();
                }
                $taskList[$key]['lableList'] = $lableList ?: array();
                //参与人
                //负责人信息
                $taskList[$key]['main_user'] = $value['main_user_id'] ? $userModel->getDataById($value['main_user_id']) : NULL;
                $taskList[$key]['relationCount'] = $this->getRelationCount($value['task_id']);
                $is_end = 0;
                if (!empty($value['stop_time']) && (time() > $value['stop_time'])) $is_end = 1;
                $taskList[$key]['is_end'] = $is_end;
                $taskList[$key]['checked'] = ($value['status'] == '5') ? true : false;
                $taskList[$key]['stop_time'] = !empty($value['stop_time']) ? date('Y-m-d H:i:s', $value['stop_time']) : null;
                $taskList[$key]['create_time'] = !empty($value['create_time']) ? date('Y-m-d H:i:s', $value['create_time']) : null;
            }
        }
        # 归档任务
        if (!empty($isArchive)) {
            return $taskList;
        }
        $data = [];
        $data['count'] = $dataCount;
        $data['list'] = $taskList ?: [];
        return $data;
    }

    /**
     * 项目-控制台-任务列表（新）
     *
     * @param $request
     * @param $param
     * @return array
     * @throws \think\db\exception\DataNotFoundException
     * @throws \think\db\exception\ModelNotFoundException
     * @throws \think\exception\DbException
     */
    public function getProjectTaskList($request, $param)
    {
        # 排序
        $order = $this->getSplicingSortParam($param);
        # 搜索
        $whereStr = $request['whereStr'] ?: [];
        $taskSearch = !empty($request['taskSearch']) ? $request['taskSearch'] : '';
        unset($request['whereStr']);
        unset($request['taskSearch']);
        $request = $this->fmtRequest($request);
        $requestMap = $request['map'] ?: [];
        $userModel = new \app\admin\model\User();
        $lableModel = new \app\work\model\WorkLable();
        $map = $requestMap;
        $map['ishidden'] = $requestMap['ishidden'] ?: 0;
        $map = where_arr($map, 'work', 'task', 'index');
        # 成员
        if (!empty($param['owner_user_id']) && is_array($param['owner_user_id'])) {
            $whereStr = '';
            foreach ($param['owner_user_id'] as $key => $value) {
                $whereStr .= '(  task.owner_user_id like "%,' . $value . ',%") OR ';
            }
            if (!empty($whereStr)) $whereStr = '(' . rtrim($whereStr, 'OR ') . ')';
        }
        # 截止日期
        $timeWhere = $this->getTimeParam($param['time_type']);
        # 标签
        $labelWhere = '';
        if (!empty($param['label_id']) && is_array($param['label_id'])) {
            foreach ($param['label_id'] as $key => $value) {
                $labelWhere .= '(  task.lable_id like "%,' . $value . ',%") OR ';
            }
            if (!empty($labelWhere)) $labelWhere = '(' . rtrim($labelWhere, 'OR ') . ')';
        }
        $taskList = [];
        // 状态与 W/R/K 必须在统计数量前生效，避免看板数量与实际列表不一致。
        $wrkFilter = !empty($param['_wrk_filter']) ? $param['_wrk_filter'] : [];
        $statusFilter = !empty($param['_status_filter']) ? $param['_status_filter'] : '';
        $needWrkJoin = !empty($wrkFilter['init_w']) || !empty($wrkFilter['init_r']) || !empty($wrkFilter['init_k']);

        // 如果有 W/R/K 筛选，先查出符合条件的 task_id 列表，再在主查询中过滤。
        $wrkTaskIds = null;
        if ($needWrkJoin) {
            $wrkQuery = db('task_workflow');
            if (!empty($wrkFilter['init_w'])) $wrkQuery->where('init_w', $wrkFilter['init_w']);
            if (!empty($wrkFilter['init_r'])) $wrkQuery->where('init_r', $wrkFilter['init_r']);
            if (!empty($wrkFilter['init_k'])) $wrkQuery->where('init_k', $wrkFilter['init_k']);
            $wrkTaskIds = $wrkQuery->column('task_id');
            if (empty($wrkTaskIds)) $wrkTaskIds = [0]; // 无匹配则返回空
        }

        $countQuery = db('task')->alias('task')
            ->where($map)
            ->where($whereStr)
            ->where($taskSearch)
            ->where($timeWhere)
            ->where($labelWhere);
        if ($statusFilter === 'delayed') {
            $countQuery->where('task.stop_time', '>', 0)->where('task.stop_time', '<', time())->where('task.status', '<>', 5);
        } elseif ($statusFilter !== '') {
            $countQuery->where('task.status', (int)$statusFilter);
        }
        if ($wrkTaskIds !== null) {
            $countQuery->where('task.task_id', 'in', $wrkTaskIds);
        }
        $dataCount = $countQuery->count();

        if ($dataCount) {

            $query = db('task')
                ->alias('task')
                ->join('AdminUser u', 'u.id = task.main_user_id', 'LEFT')
                ->join('Work w', 'w.work_id = task.work_id', 'LEFT')
                ->field('task.task_id,task.name,task.main_user_id,task.is_top,task.work_id,task.lable_id,task.priority,task.stop_time,task.status,task.pid,task.create_time,task.owner_user_id,u.realname as main_user_name,u.thumb_img,w.name as work_name,color')
                ->where($map)
                ->where($whereStr)
                ->where($taskSearch)
                ->where($timeWhere)
                ->where($labelWhere);

            // 状态筛选
            if ($statusFilter === 'delayed') {
                $query->where('task.stop_time', '>', 0)->where('task.stop_time', '<', time())->where('task.status', '<>', 5);
            } elseif ($statusFilter !== '') {
                $query->where('task.status', (int)$statusFilter);
            }

            // W/R/K 筛选
            if ($wrkTaskIds !== null) {
                $query->where('task.task_id', 'in', $wrkTaskIds);
            }

            // 排序条件包含 CASE 表达式，必须使用原生排序；order() 会把 CASE
            // 当作字段名转义，最终生成 `CASE` 并导致工作台接口报网络错误。
            $taskList = $query->orderRaw($order)->select();
            // 批量查询工作流 W/R/K 数据，避免 N+1 查询
            $wfMap = [];
            if ($taskList) {
                $wfTaskIds = [];
                foreach ($taskList as $v) {
                    $wfTaskIds[] = (int)$v['task_id'];
                }
                if ($wfTaskIds) {
                    $wfRows = Db::name('task_workflow')->whereIn('task_id', $wfTaskIds)->field('task_id,init_w,init_r,init_k,main_status,workflow_version')->select();
                    foreach ($wfRows as $wfRow) {
                        $wfMap[(int)$wfRow['task_id']] = $wfRow;
                    }
                }
            }
            foreach ($taskList as $key => $value) {
                if ($value['pid'] > 0) {
                    $p_det = $this->field('task_id,name')->where(['task_id' => $value['pid']])->find();
                    $taskList[$key]['pname'] = $p_det['name'];
                } else {
                    $taskList[$key]['pname'] = '';
                }
                $taskList[$key]['thumb_img'] = $value['thumb_img'] ? getFullPath($value['thumb_img']) : '';
                $subcount = $this->where(['ishidden' => 0, 'status' => 1, 'pid' => $value['task_id']])->count();
                $subdonecount = $this->where(['ishidden' => 0, 'status' => 5, 'pid' => $value['task_id']])->count();
                $taskList[$key]['subcount'] = $subcount; //子任务
                $taskList[$key]['subdonecount'] = $subdonecount; //已完成子任务
                $taskList[$key]['commentcount'] = Db::name('AdminComment')->where(['type' => 'task', 'type_id' => $value['task_id']])->count(); //评论
                $taskList[$key]['filecount'] = Db::name('WorkTaskFile')->where(['task_id' => $value['task_id']])->count();
                $lableList = [];
                if ($value['lable_id']) {
                    $lableList = $lableModel->getDataByStr($value['lable_id']);
                    $taskList[$key]['lableList'] = $lableList ?: array();
                }
                $taskList[$key]['lableList'] = $lableList ?: array();
                //参与人
                //负责人信息
                $taskList[$key]['main_user'] = $value['main_user_id'] ? $userModel->getDataById($value['main_user_id']) : NULL;
                $taskList[$key]['relationCount'] = $this->getRelationCount($value['task_id']);
                $is_end = 0;
                if (!empty($value['stop_time']) && (time() > $value['stop_time'])) $is_end = 1;
                $taskList[$key]['is_end'] = $is_end;
                $taskList[$key]['checked'] = ($value['status'] == '5') ? true : false;
                // 工作流 W/R/K 数据（兼容前端 snake_case 和 camelCase）
                $wfData = isset($wfMap[(int)$value['task_id']]) ? $wfMap[(int)$value['task_id']] : null;
                $taskList[$key]['init_w'] = $wfData ? $wfData['init_w'] : '';
                $taskList[$key]['init_r'] = $wfData ? $wfData['init_r'] : '';
                $taskList[$key]['init_k'] = $wfData ? $wfData['init_k'] : '';
                $taskList[$key]['initW'] = $wfData ? $wfData['init_w'] : '';
                $taskList[$key]['initR'] = $wfData ? $wfData['init_r'] : '';
                $taskList[$key]['initK'] = $wfData ? $wfData['init_k'] : '';
                $taskList[$key]['main_status'] = $wfData ? $wfData['main_status'] : '';
                $taskList[$key]['mainStatus'] = $wfData ? $wfData['main_status'] : '';
                $taskList[$key]['workflow_version'] = $wfData ? (int)$wfData['workflow_version'] : 0;
            }
        }
        $data = [];
        $data['count'] = $dataCount;
        $data['list'] = $taskList ?: [];
        return $data;
    }

    /**
     * "我的任务"统一范围与筛选（查询构造器，全部条件同应用于列表与计数）
     *
     * 范围 scope（互斥，禁止被筛选条件覆盖）：
     *   assigned            默认：我负责 + 我参与（main_user_id 或 owner_user_id 含当前用户）
     *   related             全部相关：创建人/负责人/参与人/指定验收人/指定评定人/我所在项目的任务
     *   responsible         我负责的：main_user_id = 当前用户
     *   participated        我参与的：参与人含当前用户且非当前用户负责（与"我负责的"互斥）
     *   created             我创建的：create_user_id = 当前用户
     *   pending_acceptance  待我验收：task_workflow.acceptance_user_id = 当前用户
     *   all                 全部任务：仅系统管理员
     *
     * r4 集成说明（D1-A）：默认 assigned 仅"我负责+我参与"；Codex 基线的
     * "项目成员任务可见性"（work_user 成员默认可见所在项目任务）并入 related 范围，
     * 与 oa 任务"全部"口径及项目内任务列表共同保留该语义。
     *
     * 管理员可用 view_user_id 指定查看人员；普通用户默认只查自己。
     * 默认排除删除（ishidden=0）与归档任务；含已完成（include_done）、含归档（include_archive）为显式开关。
     * 子任务（pid>0）进入结果并返回 pname。
     *
     * @param array $param
     * @param int   $userId 当前用户ID
     * @return array|bool
     */
    public function getMyTaskList($param, $userId)
    {
        $userId = (int)$userId;
        $isAdmin = !empty($param['_is_admin']);

        # 默认范围 assigned：我负责 + 我参与（不含仅创建/仅验收/仅评定等关系）
        $scope = !empty($param['scope']) ? $param['scope'] : 'assigned';
        if (!in_array($scope, ['assigned', 'related', 'responsible', 'participated', 'created', 'pending_acceptance', 'all'])) {
            $scope = 'assigned';
        }
        if ($scope === 'all' && !$isAdmin) {
            $this->error = '无权操作';
            return false;
        }
        $viewUserId = $userId;
        if (!empty($param['view_user_id'])) {
            if (!$isAdmin) {
                $this->error = '无权操作';
                return false;
            }
            $viewUserId = (int)$param['view_user_id'];
        }

        # 我所在项目的 work_id 列表（related 范围的项目成员任务可见性来源）
        $memberWorkIds = Db::name('work_user')->where('user_id', $viewUserId)->column('work_id');
        $memberWorkIds = array_values(array_filter(array_map('intval', $memberWorkIds)));

        # 范围条件（与筛选条件分开拼装，权限不可被筛选覆盖）
        $scopeWhere = function ($query) use ($scope, $viewUserId, $memberWorkIds) {
            $query->where(function ($q) use ($scope, $viewUserId, $memberWorkIds) {
                switch ($scope) {
                    case 'assigned':
                        # 我负责 + 我参与：OR 条件单行命中一次，天然去重
                        $q->where(function ($q2) use ($viewUserId) {
                            $q2->where('task.main_user_id', $viewUserId)
                               ->whereOr('task.owner_user_id', 'like', '%,' . $viewUserId . ',%');
                        });
                        break;
                    case 'responsible':
                        $q->where('task.main_user_id', $viewUserId);
                        break;
                    case 'participated':
                        $q->where('task.owner_user_id', 'like', '%,' . $viewUserId . ',%')
                          ->where('task.main_user_id', '<>', $viewUserId);
                        break;
                    case 'created':
                        $q->where('task.create_user_id', $viewUserId);
                        break;
                    case 'pending_acceptance':
                        $q->where('task.task_id', 'in', function ($sub) use ($viewUserId) {
                            $sub->name('task_workflow')->where('acceptance_user_id', $viewUserId)->field('task_id');
                        });
                        break;
                    case 'all':
                        break;
                    case 'related':
                    default:
                        # 兼容范围"全部相关"：创建人、负责人、参与人、验收人、评定人，
                        # 以及我作为项目成员（work_user）所在项目的全部任务（r4：并入 Codex 项目成员任务可见性）
                        $q->where(function ($q2) use ($viewUserId, $memberWorkIds) {
                            $q2->where('task.create_user_id', $viewUserId)
                               ->whereOr('task.main_user_id', $viewUserId)
                               ->whereOr('task.owner_user_id', 'like', '%,' . $viewUserId . ',%')
                               ->whereOr('task.task_id', 'in', function ($sub) use ($viewUserId) {
                                   $sub->name('task_workflow')->where('acceptance_user_id', $viewUserId)->field('task_id');
                               })
                               ->whereOr('task.task_id', 'in', function ($sub) use ($viewUserId) {
                                   $sub->name('task_test_ext')->where('reviewer_user_id', $viewUserId)->field('task_id');
                               });
                            if ($memberWorkIds) {
                                $q2->whereOr('task.work_id', 'in', $memberWorkIds);
                            }
                        });
                        break;
                }
            });
        };

        # 筛选条件（[field, exp, value] 三元组，经查询构造器转义）
        $filters = [];
        # 负责人筛选：只筛 main_user_id，不再覆盖权限范围
        if (!empty($param['main_user_id'])) {
            $filters[] = ['task.main_user_id', '=', (int)$param['main_user_id']];
        }
        # 时间筛选（字符串枚举 + 兼容数字 1~7）
        $filters = array_merge($filters, self::myTaskTimeConditions(!empty($param['time_type']) ? $param['time_type'] : ''));
        # 状态筛选
        $statusFilter = isset($param['status']) && $param['status'] !== '' ? $param['status'] : '';
        if ($statusFilter === 'delayed') {
            $filters[] = ['task.stop_time', '>', 0];
            $filters[] = ['task.stop_time', '<', time()];
            $filters[] = ['task.status', '<>', 5];
        } elseif ($statusFilter !== '') {
            $filters[] = ['task.status', '=', (int)$statusFilter];
        } elseif (empty($param['include_done'])) {
            # 默认不含已完成；"含已完成"为显式开关
            $filters[] = ['task.status', '<>', 5];
        }
        # 归档：默认排除，"含归档"为显式开关
        if (empty($param['include_archive'])) {
            $filters[] = ['task.is_archive', '=', 0];
        }

        # 参与人筛选（独立筛选项，集合匹配）
        $ownerLogic = null;
        if (!empty($param['owner_user_id']) && is_array($param['owner_user_id'])) {
            $ownerFilterIds = [];
            foreach ($param['owner_user_id'] as $ouid) {
                $ouid = (int)$ouid;
                if ($ouid > 0) $ownerFilterIds[] = $ouid;
            }
            if ($ownerFilterIds) {
                $ownerLogic = function ($query) use ($ownerFilterIds) {
                    foreach ($ownerFilterIds as $ok => $ov) {
                        if ($ok === 0) $query->where('task.owner_user_id', 'like', '%,' . $ov . ',%');
                        else $query->whereOr('task.owner_user_id', 'like', '%,' . $ov . ',%');
                    }
                };
            }
        }
        # 标签筛选（集合匹配）
        $labelLogic = null;
        if (!empty($param['label_id']) && is_array($param['label_id'])) {
            $labelLikes = [];
            foreach ($param['label_id'] as $lid) {
                $lid = (int)$lid;
                if ($lid > 0) $labelLikes[] = '%,' . $lid . ',%';
            }
            if ($labelLikes) {
                $labelLogic = function ($query) use ($labelLikes) {
                    foreach ($labelLikes as $lk => $lv) {
                        if ($lk === 0) $query->where('task.lable_id', 'like', $lv);
                        else $query->whereOr('task.lable_id', 'like', $lv);
                    }
                };
            }
        }
        # W/R/K 筛选
        $wrkTaskIds = null;
        if (!empty($param['init_w']) || !empty($param['init_r']) || !empty($param['init_k'])) {
            $wrkQuery = Db::name('task_workflow');
            if (!empty($param['init_w'])) $wrkQuery->where('init_w', $param['init_w']);
            if (!empty($param['init_r'])) $wrkQuery->where('init_r', $param['init_r']);
            if (!empty($param['init_k'])) $wrkQuery->where('init_k', $param['init_k']);
            $wrkTaskIds = $wrkQuery->column('task_id');
            if (empty($wrkTaskIds)) $wrkTaskIds = [0];
        }
        # 搜索（经查询构造器转义）
        $searchWhere = null;
        if (!empty($param['search'])) {
            $search = (string)$param['search'];
            $searchWhere = function ($query) use ($search) {
                $query->where('task.name', 'like', '%' . $search . '%')
                      ->whereOr('task.description', 'like', '%' . $search . '%');
            };
        }

        $order = $this->getSplicingSortParam($param);

        # 单次查询（计数与列表天然一致），后续按 is_top 分组
        # r4：排序表达式含 CASE（Codex 基线重写后的 getSplicingSortParam），
        # order() 会按逗号拆分并把首词当字段转义，必须使用 orderRaw（与 getDataList 同口径）。
        $query = db('task')
            ->alias('task')
            ->join('AdminUser u', 'u.id = task.main_user_id', 'LEFT')
            ->join('Work w', 'w.work_id = task.work_id', 'LEFT')
            ->field('task.task_id,task.name,task.main_user_id,task.is_top,task.work_id,task.lable_id,task.priority,task.stop_time,task.status,task.pid,task.create_time,task.owner_user_id,task.is_archive,u.realname as main_user_name,u.thumb_img,w.name as work_name,color')
            ->where('task.ishidden', 0)
            ->where($scopeWhere);
        foreach ($filters as $f) {
            $query->where($f[0], $f[1], $f[2]);
        }
        if ($ownerLogic) $query->where($ownerLogic);
        if ($labelLogic) $query->where($labelLogic);
        if ($searchWhere) $query->where($searchWhere);
        if ($wrkTaskIds !== null) $query->where('task.task_id', 'in', $wrkTaskIds);
        $taskList = $query->orderRaw($order)->select();
        $taskList = $taskList ? array_values($taskList) : [];

        # 批量补充：子任务/评论/附件/关联/工作流/标签/负责人/父任务
        $taskIds = $mainUserIds = $lableIds = $pidIds = [];
        foreach ($taskList as $v) {
            $taskIds[(int)$v['task_id']] = true;
            if ((int)$v['main_user_id'] > 0) $mainUserIds[(int)$v['main_user_id']] = true;
            foreach (stringToArray($v['lable_id']) as $lid) $lableIds[(int)$lid] = true;
            if ((int)$v['pid'] > 0) $pidIds[(int)$v['pid']] = true;
        }
        $taskIds = array_keys($taskIds);

        $subCountMap = $subDoneMap = $commentMap = $fileMap = $relationMap = $wfMap = $parentNameMap = $mainUserMap = $lableMap = [];
        if ($taskIds) {
            $subRows = Db::name('task')->where(['ishidden' => 0, 'pid' => ['in', $taskIds], 'status' => ['in', [1, 5]]])
                ->field('pid,status,count(*) as c')->group('pid,status')->select();
            foreach ($subRows as $r) {
                if ($r['status'] == 1) $subCountMap[(int)$r['pid']] = (int)$r['c'];
                if ($r['status'] == 5) $subDoneMap[(int)$r['pid']] = (int)$r['c'];
            }
            $commentRows = Db::name('AdminComment')->where(['type' => 'task', 'type_id' => ['in', $taskIds]])
                ->field('type_id,count(*) as c')->group('type_id')->select();
            foreach ($commentRows as $r) $commentMap[(int)$r['type_id']] = (int)$r['c'];
            $fileRows = Db::name('WorkTaskFile')->where(['task_id' => ['in', $taskIds]])
                ->field('task_id,count(*) as c')->group('task_id')->select();
            foreach ($fileRows as $r) $fileMap[(int)$r['task_id']] = (int)$r['c'];
            $relationRows = Db::name('TaskRelation')->where(['task_id' => ['in', $taskIds]])->select();
            foreach ($relationRows as $r) {
                $relationMap[(int)$r['task_id']] = count(stringToArray($r['customer_ids'])) + count(stringToArray($r['contacts_ids'])) + count(stringToArray($r['business_ids'])) + count(stringToArray($r['contract_ids']));
            }
            $wfRows = Db::name('task_workflow')->whereIn('task_id', $taskIds)->field('task_id,init_w,init_r,init_k,main_status,workflow_version')->select();
            foreach ($wfRows as $wfRow) $wfMap[(int)$wfRow['task_id']] = $wfRow;
            if ($mainUserIds) {
                $userRows = Db::name('admin_user')->where(['id' => ['in', array_keys($mainUserIds)]])->select();
                foreach ($userRows as $ur) {
                    $ur['thumb_img'] = !empty($ur['thumb_img']) ? getFullPath($ur['thumb_img']) : '';
                    $ur['img'] = $ur['thumb_img'];
                    $mainUserMap[(int)$ur['id']] = $ur;
                }
            }
            if ($lableIds) {
                $lableRows = Db::name('WorkTaskLable')->field('lable_id,name,color')->where(['lable_id' => ['in', array_keys($lableIds)], 'status' => 1])->select();
                foreach ($lableRows as $lr) $lableMap[(int)$lr['lable_id']] = $lr;
            }
            if ($pidIds) {
                $parentRows = Db::name('task')->where(['task_id' => ['in', array_keys($pidIds)]])->column('name', 'task_id');
                foreach ($parentRows as $pidk => $pname) $parentNameMap[(int)$pidk] = $pname;
            }
        }

        # 装饰并按 is_top 分组
        $groups = [];
        $totalCount = 0;
        foreach ($taskList as $key => $value) {
            $taskId = (int)$value['task_id'];
            $value['thumb_img'] = !empty($value['thumb_img']) ? getFullPath($value['thumb_img']) : '';
            $value['pname'] = ($value['pid'] > 0 && isset($parentNameMap[(int)$value['pid']])) ? $parentNameMap[(int)$value['pid']] : '';
            $value['subcount'] = isset($subCountMap[$taskId]) ? $subCountMap[$taskId] : 0;
            $value['subdonecount'] = isset($subDoneMap[$taskId]) ? $subDoneMap[$taskId] : 0;
            $value['commentcount'] = isset($commentMap[$taskId]) ? $commentMap[$taskId] : 0;
            $value['filecount'] = isset($fileMap[$taskId]) ? $fileMap[$taskId] : 0;
            $value['relationCount'] = isset($relationMap[$taskId]) ? $relationMap[$taskId] : 0;
            $lableList = [];
            foreach (stringToArray($value['lable_id']) as $lid) {
                if (isset($lableMap[(int)$lid])) $lableList[] = $lableMap[(int)$lid];
            }
            $value['lableList'] = $lableList;
            $value['main_user'] = ((int)$value['main_user_id'] > 0 && isset($mainUserMap[(int)$value['main_user_id']])) ? $mainUserMap[(int)$value['main_user_id']] : null;
            $isEnd = 0;
            if (!empty($value['stop_time']) && (time() > $value['stop_time'])) $isEnd = 1;
            $value['is_end'] = $isEnd;
            $value['checked'] = ($value['status'] == '5') ? true : false;
            $wfData = isset($wfMap[$taskId]) ? $wfMap[$taskId] : null;
            $value['init_w'] = $wfData ? $wfData['init_w'] : '';
            $value['init_r'] = $wfData ? $wfData['init_r'] : '';
            $value['init_k'] = $wfData ? $wfData['init_k'] : '';
            $value['initW'] = $value['init_w'];
            $value['initR'] = $value['init_r'];
            $value['initK'] = $value['init_k'];
            $value['main_status'] = $wfData ? $wfData['main_status'] : '';
            $value['mainStatus'] = $value['main_status'];
            $value['workflow_version'] = $wfData ? (int)$wfData['workflow_version'] : 0;
            $top = (int)$value['is_top'];
            if (!isset($groups[$top])) $groups[$top] = [];
            $groups[$top][] = $value;
            $totalCount++;
        }

        $titles = ['收件箱', '今天要做', '下一步要做', '以后要做'];
        $data = [];
        foreach ($titles as $k => $title) {
            $data[$k] = [
                'title'     => $title,
                'is_top'    => $k,
                'list'      => isset($groups[$k]) ? $groups[$k] : [],
                'count'     => isset($groups[$k]) ? count($groups[$k]) : 0,
                'scope'     => $scope,
                'is_admin'  => $isAdmin ? 1 : 0,
                # 服务端计算的"全部任务"能力标志：前端仅据此显示入口，不得自行声明。
                # 权限口径：仅系统管理员可查看跨项目全部任务；项目权限体系（admin_rule types=3）
                # 为单项目内操作权限（setWork/excelExport 等），将其扩大为全系统任务查看权会越权，
                # 仓库中亦不存在适合的全局权限点，故本次保持仅系统管理员。
                'can_view_all_tasks' => $isAdmin ? 1 : 0,
                'total_count' => $totalCount,
                'view_user_id' => $viewUserId
            ];
        }
        return $data;
    }

    /**
     * 获取"我的任务"统一范围内的 task_id 列表（导出复用同一范围对象，口径与列表完全一致）
     *
     * @param array $param
     * @param int   $userId
     * @return array|bool  失败返回 false（$this->error 已设置），无数据返回 [0]
     */
    public function getMyTaskScopedTaskIds($param, $userId)
    {
        $data = $this->getMyTaskList($param, $userId);
        if ($data === false) return false;
        $ids = [];
        foreach ($data as $group) {
            if (!empty($group['list']) && is_array($group['list'])) {
                foreach ($group['list'] as $item) {
                    if (!empty($item['task_id'])) $ids[(int)$item['task_id']] = true;
                }
            }
        }
        $ids = array_keys($ids);
        return $ids ?: [0];
    }

    /**
     * 时间筛选统一枚举（字符串枚举，兼容数字 1~7）
     * today|tomorrow|week|month|overdue|nodeadline|updated_today
     * 返回 [field, exp, value] 三元组数组（查询构造器条件）
     *
     * @param string|int $timeType
     * @return array
     */
    public static function myTaskTimeConditions($timeType)
    {
        $legacy = ['1' => 'today', '2' => 'tomorrow', '3' => 'week', '4' => 'month', '5' => 'nodeadline', '6' => 'overdue', '7' => 'updated_today'];
        if (is_int($timeType) || (is_string($timeType) && isset($legacy[$timeType]))) {
            $timeType = $legacy[(string)$timeType];
        }
        $todayStart = strtotime(date('Y-m-d 00:00:00'));
        $todayEnd = strtotime(date('Y-m-d 23:59:59'));
        switch ((string)$timeType) {
            case 'today':
                return [['task.stop_time', '>=', $todayStart], ['task.stop_time', '<=', $todayEnd]];
            case 'tomorrow':
                return [['task.stop_time', '>=', $todayStart + 86400], ['task.stop_time', '<=', $todayEnd + 86400]];
            case 'week':
                # 周一为一周开始（date('w') 周日为 0）
                $weekStart = mktime(0, 0, 0, (int)date('m'), (int)date('d') - (((int)date('w') + 6) % 7), (int)date('Y'));
                return [['task.stop_time', '>=', $weekStart], ['task.stop_time', '<=', $weekStart + 7 * 86400 - 1]];
            case 'month':
                $monthStart = mktime(0, 0, 0, (int)date('m'), 1, (int)date('Y'));
                $monthEnd = mktime(23, 59, 59, (int)date('m'), (int)date('t'), (int)date('Y'));
                return [['task.stop_time', '>', $monthStart], ['task.stop_time', '<=', $monthEnd]];
            case 'nodeadline':
                return [['task.stop_time', '=', 0]];
            case 'overdue':
                return [['task.stop_time', '>', 0], ['task.stop_time', '<', time()], ['task.status', '<>', 5]];
            case 'updated_today':
                return [['task.update_time', '>=', $todayStart], ['task.update_time', '<=', $todayEnd]];
            default:
                return [];
        }
    }

    /**
     * 获取截止日期参数
     * @param $type
     * @return array|string
     */
    private function getTimeParam($type)
    {
        $result = [];

        # 今天
        if ($type == 1) {
            $result = '(task.stop_time >= ' . strtotime(date('Y-m-d 00:00:00')) . ' AND task.stop_time <= ' . strtotime(date('Y-m-d 23:59:59')) . ')';
        }

        # 明天
        if ($type == 2) {
            $tomorrow = date("Y-m-d 23:59:59", strtotime("+1 day"));
            $start = date("Y-m-d 00:00:00", strtotime("+1 day"));
            $result = '(task.stop_time >= ' . strtotime($start) . ' AND task.stop_time <= ' . strtotime($tomorrow) . ')';
        }

        # 本周
        if ($type == 3) {
            $week = mktime(23, 59, 59, date("m"), date("d") - date("w") + 7, date("Y"));
            $start_week=mktime(0, 0, 0, date('m'), date('d') - date('w') + 1, date('Y'));
            $result = '(task.stop_time >= ' . $start_week . ' AND task.stop_time <= ' . $week . ')';
        }

        # 本月
        if ($type == 4) {
            $timestamp = mktime(0, 0, 0, date('m'), 1, date('Y'));
            $month = mktime(23, 59, 59, date("m"), date("t"), date("Y"));
            $result = '(task.stop_time > ' . $timestamp . ' AND task.stop_time <= ' . $month . ')';
        }

        # 未设置截止日期
        if ($type == 5) {
            $result = '(task.stop_time = 0)';;
        }

        # 已延期
        if ($type == 6) {
            $result = '(task.status = 2 OR task.stop_time < ' . time() . ')'.'AND task.stop_time <> 0 AND task.status = 1';
        }

        # 今日更新
        if ($type == 7) {
            $result = '(task.update_time >= ' . strtotime(date('Y-m-d 00:00:00')) . ' AND task.update_time <= ' . strtotime(date('Y-m-d 23:59:59')) . ')';
        }

        return $result;
    }

    /**
     * 拼接排序参数
     *
     * @param $param
     * @return string
     */
    private function getSplicingSortParam($param)
    {
        $result = '';

        # 排序字段映射
        $sortFieldArray = [1 => 'top_order_id', 2 => 'create_time', 3 => 'stop_time', 4 => 'update_time', 5 => 'priority'];

        # 排序方式：top_order_id按手动拖拽；create_time按最近创建；stop_time按最近截止；update_time按最近更新；priority按最高优先级；
        $sortField = !empty($param['sort_field']) ? (int)$param['sort_field'] : 3;
        if (!isset($sortFieldArray[$sortField])) $sortField = 3;

        # 默认是升序
        $sortValue = 'asc';

        # 创建时间、更新时间和优先级按降序；截止时间按升序，越早截止越靠前。
        if (in_array($sortField, [2, 4, 5])) $sortValue = 'desc';

        # 未完成任务始终在前，已完成任务单独排在最后。
        $result = 'CASE WHEN task.status = 5 THEN 1 ELSE 0 END ASC, ';
        if ((int)$sortField === 3) {
            $result .= 'CASE WHEN task.stop_time = 0 THEN 1 ELSE 0 END ASC, task.stop_time ASC';
        } else {
            $result .= 'task.' . $sortFieldArray[$sortField] . ' ' . $sortValue;
        }

        return $result;
    }
}
