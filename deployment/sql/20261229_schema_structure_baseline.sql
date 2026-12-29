-- CRM 数据库结构基线（2026-12-29，本地 crm 库导出，仅结构无数据，166 表 + 2 例程）
-- 用途：线上库结构对齐参考；增量升级 SQL 见 deployment/sql/ 其余按日期命名的文件
-- MySQL dump 10.13  Distrib 5.7.26, for Win64 (x86_64)
--
-- Host: 127.0.0.1    Database: crm
-- ------------------------------------------------------
-- Server version	5.7.26

/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8 */;
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;

--
-- Table structure for table `5kcrm_admin_access`
--

DROP TABLE IF EXISTS `5kcrm_admin_access`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_admin_access` (
  `user_id` int(11) NOT NULL,
  `group_id` int(11) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_admin_action_log`
--

DROP TABLE IF EXISTS `5kcrm_admin_action_log`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_admin_action_log` (
  `log_id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(10) NOT NULL COMMENT '操作人ID',
  `module_name` varchar(50) NOT NULL COMMENT '模块',
  `controller_name` varchar(50) NOT NULL COMMENT '控制器',
  `action_name` varchar(50) NOT NULL COMMENT '方法',
  `action_id` int(10) NOT NULL COMMENT '操作ID',
  `target_name` varchar(50) DEFAULT NULL COMMENT '被操作对象的名称',
  `action_delete` tinyint(1) NOT NULL DEFAULT '0' COMMENT '1为删除操作',
  `content` varchar(500) NOT NULL DEFAULT '' COMMENT '操作内容',
  `create_time` int(11) NOT NULL COMMENT '操作时间',
  `join_user_ids` varchar(255) NOT NULL DEFAULT '' COMMENT '抄送人IDs',
  `structure_ids` varchar(255) NOT NULL DEFAULT '' COMMENT '抄送部门IDs',
  `client_ip` varchar(30) DEFAULT NULL,
  PRIMARY KEY (`log_id`) USING BTREE
) ENGINE=InnoDB AUTO_INCREMENT=25 DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='操作记录表';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_admin_action_record`
--

DROP TABLE IF EXISTS `5kcrm_admin_action_record`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_admin_action_record` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(10) NOT NULL COMMENT '用户ID',
  `create_time` int(11) NOT NULL COMMENT '创建时间',
  `types` varchar(20) NOT NULL COMMENT '类型',
  `action_id` int(11) NOT NULL COMMENT '操作ID',
  `content` text COMMENT '内容',
  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB AUTO_INCREMENT=887 DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='字段操作记录表';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_admin_comment`
--

DROP TABLE IF EXISTS `5kcrm_admin_comment`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_admin_comment` (
  `comment_id` int(11) NOT NULL AUTO_INCREMENT COMMENT '评论表',
  `user_id` int(11) NOT NULL COMMENT '评论人ID',
  `content` varchar(1000) NOT NULL COMMENT '内容(答案)',
  `reply_content` varchar(1000) NOT NULL DEFAULT '' COMMENT '回复内容（问题）',
  `create_time` int(11) NOT NULL COMMENT '新建时间',
  `isreply` tinyint(2) DEFAULT '0' COMMENT '是否是回复 1 是 0 否',
  `reply_user_id` int(11) NOT NULL DEFAULT '0',
  `reply_id` int(11) DEFAULT '0' COMMENT '回复对象ID',
  `status` tinyint(2) DEFAULT '1' COMMENT '状态 ',
  `type_id` int(11) DEFAULT '0' COMMENT '评论项目任务ID 或评论其他模块ID',
  `favour` int(7) DEFAULT '0' COMMENT '赞',
  `type` varchar(50) NOT NULL DEFAULT '' COMMENT '分类 ',
  `reply_fid` int(11) NOT NULL DEFAULT '0' COMMENT '回复最上级ID',
  PRIMARY KEY (`comment_id`) USING BTREE
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='任务评论表';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_admin_config`
--

DROP TABLE IF EXISTS `5kcrm_admin_config`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_admin_config` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL COMMENT '名字',
  `status` tinyint(2) NOT NULL COMMENT '状态',
  `module` varchar(50) NOT NULL COMMENT '模型',
  `controller` varchar(50) DEFAULT NULL COMMENT '控制器',
  `type` tinyint(2) NOT NULL COMMENT '类型：1已发布，2未发布，3增值',
  `pid` tinyint(4) NOT NULL COMMENT '父级ID',
  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB AUTO_INCREMENT=12 DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_admin_examine_flow`
--

DROP TABLE IF EXISTS `5kcrm_admin_examine_flow`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_admin_examine_flow` (
  `flow_id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(50) NOT NULL COMMENT '审批流名称',
  `config` tinyint(4) NOT NULL COMMENT '1固定审批0授权审批',
  `types` varchar(50) NOT NULL COMMENT '关联对象',
  `types_id` tinyint(4) NOT NULL DEFAULT '0' COMMENT '对象ID（如审批类型ID）',
  `structure_ids` varchar(500) NOT NULL DEFAULT '' COMMENT '部门ID（0为全部）',
  `user_ids` varchar(500) NOT NULL DEFAULT '' COMMENT '员工ID',
  `remark` varchar(500) NOT NULL DEFAULT '' COMMENT '流程说明',
  `update_user_id` int(11) NOT NULL COMMENT '修改人ID',
  `create_time` int(11) NOT NULL COMMENT '创建时间',
  `update_time` int(11) NOT NULL COMMENT '更新时间',
  `status` tinyint(4) NOT NULL DEFAULT '1' COMMENT '状态 1启用，0禁用',
  `is_deleted` tinyint(4) NOT NULL DEFAULT '0' COMMENT '状态 1删除',
  `delete_time` int(11) NOT NULL DEFAULT '0' COMMENT '删除时间',
  `delete_user_id` int(11) NOT NULL DEFAULT '0' COMMENT '删除人ID',
  PRIMARY KEY (`flow_id`) USING BTREE
) ENGINE=InnoDB AUTO_INCREMENT=13 DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='审批流程表';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_admin_examine_record`
--

DROP TABLE IF EXISTS `5kcrm_admin_examine_record`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_admin_examine_record` (
  `record_id` int(11) NOT NULL AUTO_INCREMENT,
  `types` varchar(50) NOT NULL DEFAULT '' COMMENT '类型',
  `types_id` int(11) NOT NULL DEFAULT '0' COMMENT '类型ID',
  `flow_id` int(11) NOT NULL DEFAULT '0' COMMENT '审批流程ID',
  `order_id` int(11) NOT NULL DEFAULT '0' COMMENT '审批排序ID',
  `check_user_id` int(11) NOT NULL DEFAULT '0' COMMENT '审批人ID',
  `check_time` int(11) NOT NULL COMMENT '审批时间',
  `status` tinyint(4) NOT NULL DEFAULT '0' COMMENT '1审核通过0审核失败2撤销',
  `content` varchar(500) NOT NULL DEFAULT '' COMMENT '审核意见',
  `is_end` tinyint(1) NOT NULL DEFAULT '0' COMMENT '审批失效（1标记为无效）',
  PRIMARY KEY (`record_id`) USING BTREE
) ENGINE=InnoDB AUTO_INCREMENT=44 DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='审批记录表';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_admin_examine_step`
--

DROP TABLE IF EXISTS `5kcrm_admin_examine_step`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_admin_examine_step` (
  `step_id` int(11) NOT NULL AUTO_INCREMENT,
  `flow_id` int(11) NOT NULL COMMENT '审批流程ID',
  `status` tinyint(4) NOT NULL DEFAULT '1' COMMENT '1负责人主管，2指定用户（任意一人），3指定用户（多人会签），4上一级审批人主管',
  `user_id` varchar(500) NOT NULL DEFAULT '' COMMENT '审批人ID (使用逗号隔开) ,1,2,',
  `order_id` tinyint(4) NOT NULL DEFAULT '1' COMMENT '排序ID',
  `relation` tinyint(1) NOT NULL DEFAULT '1' COMMENT '审批流程关系（1并2或）',
  `create_time` int(11) NOT NULL COMMENT '创建时间',
  PRIMARY KEY (`step_id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='审批步骤表';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_admin_field`
--

DROP TABLE IF EXISTS `5kcrm_admin_field`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_admin_field` (
  `field_id` int(11) NOT NULL AUTO_INCREMENT,
  `types` varchar(30) NOT NULL DEFAULT '' COMMENT '分类',
  `types_id` int(11) NOT NULL DEFAULT '0' COMMENT '分类ID（审批等）',
  `field` varchar(50) NOT NULL COMMENT '字段名',
  `name` varchar(50) NOT NULL COMMENT '标识名',
  `form_type` varchar(20) NOT NULL COMMENT '字段类型',
  `default_value` varchar(255) NOT NULL DEFAULT '' COMMENT '默认值',
  `max_length` int(4) NOT NULL DEFAULT '0' COMMENT ' 字数上限',
  `is_unique` tinyint(1) NOT NULL DEFAULT '0' COMMENT '是否唯一（1是，0否）',
  `is_null` tinyint(1) NOT NULL DEFAULT '0' COMMENT '是否必填（1是，0否）',
  `input_tips` varchar(100) NOT NULL DEFAULT '' COMMENT '输入提示',
  `setting` text COMMENT '设置',
  `order_id` int(4) NOT NULL DEFAULT '0' COMMENT '排序ID',
  `operating` int(10) NOT NULL DEFAULT '0' COMMENT '0改删，1改，2删，3无',
  `create_time` int(11) NOT NULL COMMENT '创建时间',
  `update_time` int(11) NOT NULL COMMENT '更新时间',
  `type` int(2) NOT NULL DEFAULT '0' COMMENT '薪资管理 1固定 2增加 3减少',
  `relevant` varchar(50) DEFAULT NULL COMMENT '相关字段名',
  `is_hidden` tinyint(1) NOT NULL DEFAULT '0' COMMENT '是否隐藏：1隐藏；0不隐藏',
  `style_percent` tinyint(4) unsigned NOT NULL DEFAULT '100' COMMENT '字段宽度百分比：25、50、75、100',
  `form_position` varchar(20) DEFAULT NULL COMMENT '坐标，第一个数字表示坐标x，第二个数字表示坐标y',
  `precisions` tinyint(4) unsigned DEFAULT NULL COMMENT '1、小数的精度，允许的最大小数位数，默认为null，表示不启用小数。2、也包含其他数据选项，如：明细表格的显示方式',
  `max_num_restrict` varchar(30) DEFAULT NULL COMMENT '数字类字段的最大数，所填写的数字不能大于这个字段的值，默认为null',
  `min_num_restrict` varchar(30) DEFAULT NULL COMMENT '数字类字段的最小数，所填写的数字不能小于这个字段的值，默认为null',
  `remark` varchar(64) DEFAULT NULL COMMENT '字段说明',
  `options` longtext COMMENT '如果类型是选项，此处不能为空，多个选项以，隔开，此处的数据是用于控制其他字段是否显示的逻辑表单',
  `formAssistId` int(10) DEFAULT NULL COMMENT '逻辑表单相关，由前端生成',
  PRIMARY KEY (`field_id`) USING BTREE
) ENGINE=InnoDB AUTO_INCREMENT=969 DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='自定义字段表';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_admin_field_extend`
--

DROP TABLE IF EXISTS `5kcrm_admin_field_extend`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_admin_field_extend` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `types` varchar(30) NOT NULL COMMENT '模块：crm_leads、crm_customer、crm_contacts、crm_business、crm_contract、crm_receivables、crm_product、crm_receivables_plan、crm_visit、oa_examine',
  `field` varchar(50) NOT NULL COMMENT '字段名称',
  `content` longtext NOT NULL COMMENT '详细内容',
  `create_time` int(10) unsigned NOT NULL COMMENT '生成时间',
  PRIMARY KEY (`id`) USING BTREE,
  UNIQUE KEY `field_types` (`field`,`types`) USING BTREE,
  UNIQUE KEY `field` (`field`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='自定义字段扩展表';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_admin_field_grant`
--

DROP TABLE IF EXISTS `5kcrm_admin_field_grant`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_admin_field_grant` (
  `grant_id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `role_id` int(10) NOT NULL COMMENT '角色ID',
  `module` varchar(32) NOT NULL COMMENT '模块：crm、oa、bi等',
  `column` varchar(32) NOT NULL COMMENT '栏目：leads、customer、contacts等',
  `content` text NOT NULL COMMENT '授权内容',
  `update_time` int(10) NOT NULL COMMENT '修改日期',
  `create_time` int(10) NOT NULL COMMENT '创建日期',
  PRIMARY KEY (`grant_id`) USING BTREE
) ENGINE=InnoDB AUTO_INCREMENT=20 DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='角色权限管理-字段授权';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_admin_file`
--

DROP TABLE IF EXISTS `5kcrm_admin_file`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_admin_file` (
  `file_id` int(11) NOT NULL AUTO_INCREMENT,
  `types` varchar(20) NOT NULL COMMENT '类型（file、img）',
  `name` varchar(100) NOT NULL COMMENT '附件名称',
  `save_name` varchar(500) NOT NULL COMMENT '保存路径名称',
  `size` int(10) NOT NULL COMMENT '附件大小（字节）',
  `create_user_id` int(10) NOT NULL COMMENT '创建人ID',
  `create_time` int(11) NOT NULL COMMENT '创建时间',
  `file_path` varchar(500) NOT NULL COMMENT '文件路径',
  `file_path_thumb` varchar(500) NOT NULL DEFAULT '' COMMENT '文件路径(图片缩略图)',
  PRIMARY KEY (`file_id`) USING BTREE
) ENGINE=InnoDB AUTO_INCREMENT=61 DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='附件表';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_admin_group`
--

DROP TABLE IF EXISTS `5kcrm_admin_group`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_admin_group` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `pid` tinyint(4) NOT NULL COMMENT '分类：0客户自定义角色,1系统默认管理角色,2客户管理角色,3人力资源管理角色,4财务管理角色,5项目管理角色,6办公管理角色',
  `title` varchar(100) NOT NULL COMMENT '名称',
  `rules` varchar(2000) NOT NULL DEFAULT '' COMMENT '规则',
  `remark` varchar(100) NOT NULL DEFAULT '' COMMENT '备注',
  `status` tinyint(3) DEFAULT '1' COMMENT '1启用0禁用',
  `type` tinyint(1) NOT NULL DEFAULT '1' COMMENT '1本人，2本人及下属，3本部门，4本部门及下属部门，5全部 ',
  `types` tinyint(4) NOT NULL DEFAULT '0' COMMENT '1超级管理员2系统设置管理员3部门与员工管理员4审批流管理员5工作台管理员6客户管理员7项目管理员8公告管理员',
  `system` tinyint(4) NOT NULL DEFAULT '0' COMMENT '系统角色',
  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB AUTO_INCREMENT=23 DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='角色表';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_admin_group_auth`
--

DROP TABLE IF EXISTS `5kcrm_admin_group_auth`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_admin_group_auth` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `group_id` int(11) NOT NULL COMMENT '角色id',
  `auth_group_id` varchar(100) NOT NULL COMMENT '角色授权的 角色id',
  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='角色权限查看配置表';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_admin_import_record`
--

DROP TABLE IF EXISTS `5kcrm_admin_import_record`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_admin_import_record` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `type` varchar(32) NOT NULL DEFAULT '' COMMENT '导入模块',
  `total` int(10) NOT NULL DEFAULT '0' COMMENT '总数',
  `done` int(10) NOT NULL DEFAULT '0' COMMENT '已导入数',
  `cover` int(10) NOT NULL DEFAULT '0' COMMENT '覆盖数',
  `error` int(10) NOT NULL DEFAULT '0' COMMENT '错误数',
  `error_data_file_path` varchar(255) NOT NULL DEFAULT '' COMMENT '错误数据文件路径',
  `create_time` int(10) NOT NULL DEFAULT '0',
  `user_id` int(10) DEFAULT NULL,
  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='导入数据记录表';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_admin_login_record`
--

DROP TABLE IF EXISTS `5kcrm_admin_login_record`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_admin_login_record` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `type` tinyint(1) NOT NULL DEFAULT '0' COMMENT '登录成功与否：0成功；1密码错误；2账号禁用',
  `create_user_id` int(10) NOT NULL DEFAULT '0' COMMENT '员工ID',
  `create_time` int(10) NOT NULL DEFAULT '0' COMMENT '登录时间',
  `ip` varchar(64) NOT NULL DEFAULT '' COMMENT '登录IP，IPv6是46 凑整64位',
  `address` varchar(255) NOT NULL DEFAULT '' COMMENT '登录地址',
  `browser` varchar(64) NOT NULL DEFAULT '' COMMENT '浏览器',
  `os` varchar(64) NOT NULL DEFAULT '' COMMENT '操作系统',
  `remark` varchar(255) NOT NULL DEFAULT '' COMMENT '说明 - 暂时记录user-agent',
  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB AUTO_INCREMENT=649 DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_admin_market`
--

DROP TABLE IF EXISTS `5kcrm_admin_market`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_admin_market` (
  `market_field_id` int(11) NOT NULL AUTO_INCREMENT,
  `status` tinyint(2) NOT NULL DEFAULT '1' COMMENT '0 停用 1启用',
  `update_user_id` int(11) DEFAULT NULL COMMENT '最后修改人',
  `create_time` int(11) NOT NULL COMMENT '创建时间',
  `update_time` int(11) NOT NULL COMMENT '修改时间',
  `title` varchar(255) NOT NULL COMMENT '表单名称',
  PRIMARY KEY (`market_field_id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='系统设置 活动表单';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_admin_menu`
--

DROP TABLE IF EXISTS `5kcrm_admin_menu`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_admin_menu` (
  `id` int(11) NOT NULL AUTO_INCREMENT COMMENT '菜单ID',
  `pid` int(11) DEFAULT '0' COMMENT '上级菜单ID',
  `title` varchar(32) NOT NULL DEFAULT '' COMMENT '菜单名称',
  `url` varchar(127) NOT NULL DEFAULT '' COMMENT '链接地址',
  `icon` varchar(64) NOT NULL DEFAULT '' COMMENT '图标',
  `menu_type` tinyint(4) NOT NULL COMMENT '菜单类型',
  `sort` tinyint(4) DEFAULT '0' COMMENT '排序（同级有效）',
  `status` tinyint(4) DEFAULT '1' COMMENT '状态',
  `rule_id` int(11) NOT NULL COMMENT '权限id',
  `module` varchar(50) NOT NULL,
  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB AUTO_INCREMENT=38 DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='后台菜单表';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_admin_message`
--

DROP TABLE IF EXISTS `5kcrm_admin_message`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_admin_message` (
  `message_id` int(11) NOT NULL AUTO_INCREMENT,
  `type` tinyint(2) NOT NULL DEFAULT '0' COMMENT '消息类型，用于前端拼接消息',
  `to_user_id` int(10) NOT NULL COMMENT '接收人ID',
  `from_user_id` int(10) NOT NULL COMMENT '发送人ID',
  `content` varchar(500) NOT NULL COMMENT '发送内容',
  `send_time` int(11) NOT NULL COMMENT '发送时间',
  `read_time` int(11) NOT NULL COMMENT '阅读时间',
  `module_name` varchar(30) NOT NULL COMMENT '模块',
  `controller_name` varchar(30) NOT NULL COMMENT '控制器',
  `action_name` varchar(30) NOT NULL COMMENT '方法',
  `action_id` int(11) NOT NULL COMMENT '操作ID',
  `advance_time` varchar(255) DEFAULT NULL COMMENT '提前时间',
  `is_delete` tinyint(4) NOT NULL DEFAULT '1' COMMENT '状态1未删除2已删除',
  `title` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`message_id`) USING BTREE
) ENGINE=InnoDB AUTO_INCREMENT=956 DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='站内信';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_admin_oa_schedule`
--

DROP TABLE IF EXISTS `5kcrm_admin_oa_schedule`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_admin_oa_schedule` (
  `schedule_id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(500) NOT NULL COMMENT '日程类型',
  `create_time` int(11) NOT NULL COMMENT '创建时间',
  `update_time` int(11) DEFAULT NULL COMMENT '修改时间',
  `color` varchar(50) NOT NULL COMMENT '类型颜色',
  `type` tinyint(1) NOT NULL DEFAULT '2' COMMENT '类型 1系统类型2 自定义类型',
  `is_select` tinyint(1) unsigned NOT NULL DEFAULT '1' COMMENT '显示状态：1显示，0不显示',
  PRIMARY KEY (`schedule_id`) USING BTREE
) ENGINE=InnoDB AUTO_INCREMENT=14 DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='日程自定义类型';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_admin_oa_schedule_relation`
--

DROP TABLE IF EXISTS `5kcrm_admin_oa_schedule_relation`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_admin_oa_schedule_relation` (
  `schedule_relation_id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `type` tinyint(1) NOT NULL COMMENT '日程类型状态 0隐藏1 显示',
  `create_time` int(11) NOT NULL COMMENT '创建时间',
  `update_time` int(11) DEFAULT NULL COMMENT '修改时间',
  `schedule_id` int(10) NOT NULL DEFAULT '2' COMMENT '类型id',
  `user_id` int(10) NOT NULL COMMENT '负责人',
  PRIMARY KEY (`schedule_relation_id`) USING BTREE
) ENGINE=InnoDB AUTO_INCREMENT=72 DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='日程自定义类型显示状态';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_admin_oalog_rule`
--

DROP TABLE IF EXISTS `5kcrm_admin_oalog_rule`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_admin_oalog_rule` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `type` tinyint(1) unsigned NOT NULL COMMENT '类型：1日报；2周报；3月报；4欢迎语',
  `userIds` varchar(500) DEFAULT NULL COMMENT '用户ID串',
  `effective_day` varchar(32) DEFAULT NULL COMMENT '需要统计的日志，针对日报',
  `start_time` char(5) DEFAULT NULL COMMENT '日报提交的开始时间',
  `end_time` char(5) DEFAULT NULL COMMENT '日报提交的结束时间',
  `status` tinyint(1) unsigned NOT NULL DEFAULT '0' COMMENT '状态：1启用；2禁用',
  `mark` text COMMENT '类型为欢迎语使用的字段',
  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='日报规则表';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_admin_operation_log`
--

DROP TABLE IF EXISTS `5kcrm_admin_operation_log`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_admin_operation_log` (
  `log_id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `target_name` varchar(255) DEFAULT NULL COMMENT '被操作对象',
  `user_id` int(10) unsigned NOT NULL COMMENT '员工ID',
  `client_ip` varchar(30) NOT NULL DEFAULT '' COMMENT '客户的IP',
  `module` varchar(20) NOT NULL COMMENT '模块',
  `action_id` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '操作ID',
  `content` text NOT NULL COMMENT '内容',
  `create_time` int(10) unsigned NOT NULL COMMENT '时间',
  `action_name` varchar(50) DEFAULT '' COMMENT '操作',
  PRIMARY KEY (`log_id`) USING BTREE
) ENGINE=InnoDB AUTO_INCREMENT=1555 DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='数据操作日志';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_admin_printing`
--

DROP TABLE IF EXISTS `5kcrm_admin_printing`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_admin_printing` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(10) NOT NULL COMMENT '预留字段：用户ID',
  `user_name` varchar(32) NOT NULL COMMENT '显示字段：用户名称',
  `name` varchar(32) NOT NULL COMMENT '打印模板名称',
  `type` tinyint(1) NOT NULL COMMENT '打印类型：1商机；2合同；3回款',
  `content` mediumtext NOT NULL COMMENT '打印内容',
  `update_time` int(10) NOT NULL COMMENT '更新时间',
  `create_time` int(10) NOT NULL COMMENT '创建时间',
  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='打印模板表';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_admin_printing_data`
--

DROP TABLE IF EXISTS `5kcrm_admin_printing_data`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_admin_printing_data` (
  `data_id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `key` varchar(128) NOT NULL COMMENT '文件key',
  `content` text NOT NULL COMMENT '文件内容',
  `user_id` int(10) unsigned NOT NULL COMMENT '用户ID',
  `type` varchar(32) NOT NULL COMMENT '类型：word、pdf',
  `create_time` int(10) unsigned NOT NULL COMMENT '创建时间',
  PRIMARY KEY (`data_id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='打印文件表';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_admin_rule`
--

DROP TABLE IF EXISTS `5kcrm_admin_rule`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_admin_rule` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `types` tinyint(2) NOT NULL DEFAULT '0' COMMENT '0系统设置1工作台2客户管理3项目管理4人力资源5财务管理6商业智能(客戶)7商业智能(办公)',
  `title` varchar(100) NOT NULL DEFAULT '' COMMENT '名称',
  `name` varchar(100) NOT NULL DEFAULT '' COMMENT '定义',
  `level` tinyint(5) NOT NULL DEFAULT '0' COMMENT '级别。1模块,2控制器,3操作',
  `pid` int(11) DEFAULT '0' COMMENT '父id，默认0',
  `status` tinyint(3) DEFAULT '1' COMMENT '状态，1启用，0禁用',
  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB AUTO_INCREMENT=464 DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='权限规则表';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_admin_scene`
--

DROP TABLE IF EXISTS `5kcrm_admin_scene`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_admin_scene` (
  `scene_id` int(10) NOT NULL AUTO_INCREMENT,
  `types` varchar(50) NOT NULL COMMENT '分类',
  `name` varchar(50) NOT NULL COMMENT '场景名称',
  `user_id` int(10) NOT NULL COMMENT '用户ID',
  `order_id` int(10) NOT NULL DEFAULT '1' COMMENT '排序ID',
  `data` text COMMENT '属性值',
  `is_hide` tinyint(1) NOT NULL DEFAULT '0' COMMENT '1隐藏',
  `type` tinyint(1) NOT NULL DEFAULT '0' COMMENT '1系统0自定义',
  `bydata` varchar(50) NOT NULL DEFAULT '' COMMENT '系统参数',
  `create_time` int(11) NOT NULL COMMENT '创建时间',
  `update_time` int(11) NOT NULL COMMENT '更新时间',
  PRIMARY KEY (`scene_id`) USING BTREE
) ENGINE=InnoDB AUTO_INCREMENT=45 DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='场景';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_admin_scene_default`
--

DROP TABLE IF EXISTS `5kcrm_admin_scene_default`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_admin_scene_default` (
  `default_id` int(11) NOT NULL AUTO_INCREMENT,
  `types` varchar(50) NOT NULL COMMENT '类型',
  `user_id` int(11) NOT NULL COMMENT '人员ID',
  `scene_id` int(11) NOT NULL COMMENT '场景ID',
  UNIQUE KEY `default_id` (`default_id`) USING BTREE
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='场景默认关系表';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_admin_sort`
--

DROP TABLE IF EXISTS `5kcrm_admin_sort`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_admin_sort` (
  `sort_id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `value` text NOT NULL COMMENT '排序内容',
  PRIMARY KEY (`sort_id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='顶部导航栏';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_admin_structure`
--

DROP TABLE IF EXISTS `5kcrm_admin_structure`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_admin_structure` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(200) NOT NULL DEFAULT '',
  `pid` int(11) DEFAULT '0',
  `owner_user_id` int(5) unsigned DEFAULT '0' COMMENT '当前部门负责人',
  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='部门表';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_admin_system`
--

DROP TABLE IF EXISTS `5kcrm_admin_system`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_admin_system` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL,
  `value` varchar(255) NOT NULL DEFAULT '',
  `description` varchar(255) NOT NULL DEFAULT '',
  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_admin_system_log`
--

DROP TABLE IF EXISTS `5kcrm_admin_system_log`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_admin_system_log` (
  `log_id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `target_name` varchar(255) DEFAULT NULL COMMENT '被操作对象的名称',
  `user_id` int(10) unsigned NOT NULL COMMENT '用户ID',
  `client_ip` varchar(20) NOT NULL COMMENT '用户IP',
  `module_name` varchar(20) NOT NULL COMMENT '模块名',
  `controller_name` varchar(20) NOT NULL COMMENT '控制器',
  `action_name` varchar(20) NOT NULL COMMENT '方法',
  `action_id` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '操作ID',
  `action_delete` tinyint(1) NOT NULL DEFAULT '0' COMMENT '1为删除操作',
  `content` text NOT NULL COMMENT '内容',
  `create_time` int(10) NOT NULL COMMENT '时间',
  PRIMARY KEY (`log_id`) USING BTREE
) ENGINE=InnoDB AUTO_INCREMENT=114 DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='系统操作日志表';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_admin_upgrade_record`
--

DROP TABLE IF EXISTS `5kcrm_admin_upgrade_record`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_admin_upgrade_record` (
  `version` int(10) unsigned DEFAULT NULL COMMENT '版本号',
  UNIQUE KEY `version` (`version`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='升级记录，用于防止重复执行升级SQL。';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_admin_user`
--

DROP TABLE IF EXISTS `5kcrm_admin_user`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_admin_user` (
  `id` int(11) NOT NULL AUTO_INCREMENT COMMENT '主键',
  `username` varchar(100) NOT NULL COMMENT '管理后台账号',
  `password` varchar(100) NOT NULL COMMENT '管理后台密码',
  `salt` varchar(4) NOT NULL COMMENT '安全符',
  `img` varchar(200) NOT NULL DEFAULT '' COMMENT '头像',
  `thumb_img` varchar(200) NOT NULL DEFAULT '' COMMENT '头像缩略图',
  `create_time` int(11) NOT NULL,
  `realname` varchar(100) NOT NULL DEFAULT '' COMMENT '真实姓名',
  `num` varchar(100) NOT NULL DEFAULT '' COMMENT '员工编号',
  `email` varchar(50) NOT NULL DEFAULT '' COMMENT '邮箱',
  `mobile` varchar(50) NOT NULL DEFAULT '' COMMENT '手机号码',
  `sex` varchar(5) NOT NULL DEFAULT '' COMMENT '男、女',
  `structure_id` int(11) NOT NULL DEFAULT '0' COMMENT '部门',
  `post` varchar(50) NOT NULL DEFAULT '' COMMENT '岗位',
  `status` tinyint(3) NOT NULL DEFAULT '2' COMMENT '状态,0禁用,1启用,2未激活',
  `parent_id` int(10) NOT NULL DEFAULT '0' COMMENT '直属上级ID',
  `authkey` varchar(32) NOT NULL DEFAULT '' COMMENT '验证信息',
  `authkey_time` int(11) NOT NULL DEFAULT '0' COMMENT '验证失效时间',
  `type` tinyint(2) NOT NULL COMMENT '1系统用户 0非系统用户',
  `is_read_notice` tinyint(1) NOT NULL DEFAULT '0' COMMENT '用户是否已读升级公告：1已读；0未读',
  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB AUTO_INCREMENT=29 DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='用户表';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_admin_user_field`
--

DROP TABLE IF EXISTS `5kcrm_admin_user_field`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_admin_user_field` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `types` varchar(30) NOT NULL COMMENT '分类',
  `datas` text COMMENT '属性值',
  `create_time` int(11) NOT NULL COMMENT '创建时间',
  `update_time` int(11) NOT NULL COMMENT '更新时间',
  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB AUTO_INCREMENT=38 DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='自定义字段展示排序关系表';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_admin_user_threeparty`
--

DROP TABLE IF EXISTS `5kcrm_admin_user_threeparty`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_admin_user_threeparty` (
  `id` int(10) NOT NULL AUTO_INCREMENT COMMENT '主键',
  `user_id` int(10) NOT NULL COMMENT '用户ID',
  `key` varchar(100) NOT NULL COMMENT '关联模块',
  `value` varchar(512) NOT NULL COMMENT '关联内容',
  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='关联第三方';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_app_navigation`
--

DROP TABLE IF EXISTS `5kcrm_app_navigation`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_app_navigation` (
  `p_id` int(11) NOT NULL AUTO_INCREMENT,
  `data` varchar(500) NOT NULL COMMENT '数据集',
  `create_user_id` int(11) NOT NULL COMMENT '创建人',
  PRIMARY KEY (`p_id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='手机端导航数据表';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_business_expense`
--

DROP TABLE IF EXISTS `5kcrm_business_expense`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_business_expense` (
  `expense_id` int(11) NOT NULL AUTO_INCREMENT,
  `source_ref` varchar(100) NOT NULL DEFAULT '' COMMENT '关联业务引用',
  `subject` varchar(200) NOT NULL DEFAULT '' COMMENT '事项',
  `amount` decimal(12,2) NOT NULL,
  `external_party` varchar(150) NOT NULL DEFAULT '' COMMENT '外部服务主体',
  `agreement_status` varchar(20) NOT NULL DEFAULT '' COMMENT '协议/凭据状态',
  `compliance_confirmed` tinyint(1) NOT NULL DEFAULT '0' COMMENT '合规确认',
  `status` varchar(20) NOT NULL DEFAULT '待审批' COMMENT '待审批/已审批/已发生',
  `create_user_id` int(11) NOT NULL DEFAULT '0',
  `create_time` int(11) NOT NULL DEFAULT '0',
  `update_time` int(11) NOT NULL DEFAULT '0',
  PRIMARY KEY (`expense_id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='商务费用（P5，与奖励分离）';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_business_stage_reward_rule`
--

DROP TABLE IF EXISTS `5kcrm_business_stage_reward_rule`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_business_stage_reward_rule` (
  `rule_id` int(11) NOT NULL AUTO_INCREMENT,
  `type_id` int(11) NOT NULL DEFAULT '0' COMMENT 'business_type id',
  `status_id` int(11) NOT NULL DEFAULT '0' COMMENT 'business_status id',
  `source_type` varchar(50) NOT NULL DEFAULT '' COMMENT 'reward source type label',
  `amount` decimal(12,2) NOT NULL,
  `rules_version` varchar(20) NOT NULL DEFAULT 'v1',
  `is_enabled` tinyint(1) NOT NULL DEFAULT '1',
  `create_user_id` int(11) NOT NULL DEFAULT '0',
  `create_time` int(11) NOT NULL DEFAULT '0',
  `update_time` int(11) NOT NULL DEFAULT '0',
  `update_user_id` int(11) NOT NULL DEFAULT '0' COMMENT '鏈€鍚庝慨鏀逛汉',
  `rule_name` varchar(100) NOT NULL DEFAULT '' COMMENT '规则名称',
  `direction` varchar(10) NOT NULL DEFAULT 'reward' COMMENT '奖励或处罚',
  `calc_method` varchar(20) NOT NULL DEFAULT 'fixed' COMMENT '计算方式',
  `single_cap` decimal(10,2) NOT NULL COMMENT '单次上限',
  `monthly_cap` decimal(10,2) NOT NULL COMMENT '月度上限',
  `need_review` tinyint(1) NOT NULL DEFAULT '1' COMMENT '需要审核',
  `auto_generate` tinyint(1) NOT NULL DEFAULT '1' COMMENT '自动生成',
  `effective_date` date DEFAULT NULL COMMENT '生效日期',
  `expiry_date` date DEFAULT NULL COMMENT '失效日期',
  `description` varchar(500) NOT NULL DEFAULT '' COMMENT '说明',
  PRIMARY KEY (`rule_id`) USING BTREE,
  UNIQUE KEY `uk_type_status` (`type_id`,`status_id`) USING BTREE
) ENGINE=InnoDB AUTO_INCREMENT=17 DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_crm_achievement`
--

DROP TABLE IF EXISTS `5kcrm_crm_achievement`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_crm_achievement` (
  `achievement_id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(50) NOT NULL DEFAULT '' COMMENT '名字',
  `obj_id` int(11) NOT NULL DEFAULT '0' COMMENT '对象ID',
  `type` tinyint(2) NOT NULL DEFAULT '0' COMMENT '1公司2部门3员工',
  `year` int(8) NOT NULL COMMENT '年',
  `january` decimal(18,2) NOT NULL COMMENT '一月',
  `february` decimal(18,2) NOT NULL COMMENT '二月',
  `march` decimal(18,2) NOT NULL COMMENT '三月',
  `april` decimal(18,2) NOT NULL COMMENT '四月',
  `may` decimal(18,2) NOT NULL COMMENT '五月',
  `june` decimal(18,2) NOT NULL COMMENT '六月',
  `july` decimal(18,2) NOT NULL COMMENT '七月',
  `august` decimal(18,2) NOT NULL COMMENT '八月',
  `september` decimal(18,2) NOT NULL COMMENT '九月',
  `october` decimal(18,2) NOT NULL COMMENT '十月',
  `november` decimal(18,2) NOT NULL COMMENT '十一月',
  `december` decimal(18,2) NOT NULL COMMENT '十二月',
  `status` tinyint(2) NOT NULL DEFAULT '0' COMMENT '1销售（目标）2回款（目标）',
  `yeartarget` decimal(18,2) NOT NULL COMMENT '年目标',
  PRIMARY KEY (`achievement_id`) USING BTREE
) ENGINE=InnoDB AUTO_INCREMENT=9 DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_crm_activity`
--

DROP TABLE IF EXISTS `5kcrm_crm_activity`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_crm_activity` (
  `activity_id` int(11) NOT NULL AUTO_INCREMENT,
  `types` varchar(50) DEFAULT NULL COMMENT '关联类型',
  `activity_type_id` int(11) NOT NULL COMMENT '类型ID',
  `type` int(1) DEFAULT '1' COMMENT '活动类型 1 跟进记录 2 创建记录 3 商机阶段变更 4 外勤签到',
  `status` int(2) DEFAULT '1' COMMENT '0 删除 1 未删除',
  `lng` varchar(255) CHARACTER SET utf8mb4 DEFAULT NULL COMMENT '经度',
  `lat` varchar(255) CHARACTER SET utf8mb4 DEFAULT NULL COMMENT '纬度',
  `address` varchar(255) CHARACTER SET utf8mb4 DEFAULT NULL COMMENT '签到地址',
  `customer_ids` varchar(255) DEFAULT NULL COMMENT '关联客户',
  `contract_ids` varchar(255) DEFAULT NULL COMMENT '关联合同',
  `leads_ids` varchar(255) DEFAULT NULL COMMENT '关联线索',
  `activity_type` int(1) NOT NULL COMMENT '活动类型 1 线索 2 客户 3 联系人 4 产品 5 商机 6 合同 7回款 8日志 9审批 10日程 11任务 12 发邮件',
  `content` varchar(1024) DEFAULT NULL COMMENT '跟进内容',
  `category` varchar(30) NOT NULL DEFAULT '' COMMENT '跟进类型',
  `next_time` int(11) DEFAULT '0' COMMENT '下次联系时间',
  `business_ids` varchar(255) DEFAULT '' COMMENT '商机ID',
  `contacts_ids` varchar(255) DEFAULT '' COMMENT '联系人ID',
  `create_time` int(11) NOT NULL COMMENT '创建时间',
  `update_time` int(11) NOT NULL COMMENT '更新时间',
  `create_user_id` int(11) NOT NULL COMMENT '创建人ID',
  UNIQUE KEY `activity_id` (`activity_id`) USING BTREE,
  KEY `create_time` (`create_time`) USING BTREE
) ENGINE=InnoDB AUTO_INCREMENT=8587 DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='跟进记录';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_crm_activity_file`
--

DROP TABLE IF EXISTS `5kcrm_crm_activity_file`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_crm_activity_file` (
  `r_id` int(11) NOT NULL AUTO_INCREMENT,
  `activity_id` int(11) NOT NULL COMMENT '活动ID',
  `file_id` int(11) NOT NULL COMMENT '附件ID',
  PRIMARY KEY (`r_id`) USING BTREE
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='跟进记录附件关系表';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_crm_business`
--

DROP TABLE IF EXISTS `5kcrm_crm_business`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_crm_business` (
  `business_id` int(11) NOT NULL AUTO_INCREMENT,
  `customer_id` varchar(255) DEFAULT NULL COMMENT '客户名称',
  `type_id` varchar(255) DEFAULT NULL COMMENT '商机状态组',
  `status_id` varchar(255) DEFAULT NULL COMMENT '商机阶段',
  `status_time` int(11) NOT NULL DEFAULT '0' COMMENT '阶段推进时间',
  `is_end` tinyint(4) NOT NULL DEFAULT '0' COMMENT '1赢单2输单3无效',
  `next_time` int(11) NOT NULL DEFAULT '0' COMMENT '下次联系时间',
  `name` varchar(255) DEFAULT NULL COMMENT '商机名称',
  `money` decimal(18,2) DEFAULT NULL COMMENT '商机金额',
  `total_price` decimal(18,2) NOT NULL COMMENT '产品总金额',
  `deal_date` date DEFAULT NULL COMMENT '预计成交日期',
  `discount_rate` decimal(10,2) NOT NULL COMMENT '整单折扣',
  `remark` text COMMENT '备注',
  `create_user_id` int(10) NOT NULL COMMENT '创建人ID',
  `owner_user_id` int(10) NOT NULL COMMENT '负责人ID',
  `ro_user_id` varchar(500) NOT NULL DEFAULT '' COMMENT '只读权限',
  `rw_user_id` varchar(500) NOT NULL DEFAULT '' COMMENT '读写权限',
  `create_time` int(11) NOT NULL COMMENT '创建时间',
  `update_time` int(11) NOT NULL COMMENT '更新时间',
  `is_dealt` tinyint(1) NOT NULL DEFAULT '1' COMMENT '是否已经处理（待办事项）：1已处理；0未处理；',
  `expire_remind` tinyint(1) NOT NULL DEFAULT '0' COMMENT '是否提醒合同到期：1提醒；0提醒',
  `last_time` int(10) unsigned DEFAULT NULL COMMENT '最后跟进时间',
  `last_record` varchar(512) DEFAULT NULL COMMENT '最后跟进记录',
  `contacts_id` int(10) DEFAULT NULL,
  `business_category` varchar(30) NOT NULL DEFAULT '' COMMENT 'dealer/hospital_direct/hospital_agent/outsource',
  `signing_method` varchar(20) NOT NULL DEFAULT '' COMMENT 'company_direct/dealer_signed',
  `dealer_customer_id` int(11) NOT NULL DEFAULT '0' COMMENT '经销商客户ID（签约方式为经销商签署时必填）',
  PRIMARY KEY (`business_id`) USING BTREE,
  KEY `bi_analysis` (`create_time`,`is_end`,`owner_user_id`) USING BTREE
) ENGINE=InnoDB AUTO_INCREMENT=71 DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='商机表';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_crm_business_data`
--

DROP TABLE IF EXISTS `5kcrm_crm_business_data`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_crm_business_data` (
  `business_id` int(10) unsigned NOT NULL COMMENT '商机表ID',
  `field` varchar(32) NOT NULL COMMENT '字段名',
  `content` longtext COMMENT '字段内容',
  `create_time` int(10) unsigned NOT NULL COMMENT '创建时间'
) ENGINE=InnoDB DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='商机表扩展字段数据';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_crm_business_file`
--

DROP TABLE IF EXISTS `5kcrm_crm_business_file`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_crm_business_file` (
  `r_id` int(11) NOT NULL AUTO_INCREMENT,
  `business_id` int(11) NOT NULL COMMENT '商机ID',
  `file_id` int(11) NOT NULL COMMENT '附件ID',
  PRIMARY KEY (`r_id`) USING BTREE
) ENGINE=InnoDB AUTO_INCREMENT=10 DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='商机附件关系表';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_crm_business_log`
--

DROP TABLE IF EXISTS `5kcrm_crm_business_log`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_crm_business_log` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `business_id` int(11) NOT NULL COMMENT '商机id',
  `status_id` int(11) NOT NULL COMMENT '状态id',
  `is_end` tinyint(4) NOT NULL COMMENT '1赢单2输单3无效',
  `create_time` int(11) NOT NULL COMMENT '创建时间',
  `owner_user_id` int(11) NOT NULL COMMENT '负责人',
  `remark` varchar(500) NOT NULL DEFAULT '' COMMENT '备注',
  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB AUTO_INCREMENT=138 DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='商机推进日志';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_crm_business_product`
--

DROP TABLE IF EXISTS `5kcrm_crm_business_product`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_crm_business_product` (
  `r_id` int(11) NOT NULL AUTO_INCREMENT,
  `business_id` int(11) NOT NULL COMMENT '商机ID',
  `product_id` int(11) NOT NULL COMMENT '产品ID',
  `price` decimal(18,2) NOT NULL COMMENT '产品单价',
  `sales_price` decimal(18,2) NOT NULL COMMENT '销售价格',
  `num` decimal(12,2) NOT NULL COMMENT '数量',
  `discount` decimal(10,2) NOT NULL COMMENT '折扣',
  `subtotal` decimal(18,2) NOT NULL COMMENT '小计（折扣后价格）',
  `unit` varchar(50) NOT NULL DEFAULT '' COMMENT '单位',
  PRIMARY KEY (`r_id`) USING BTREE
) ENGINE=InnoDB AUTO_INCREMENT=90 DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='商机产品关系表';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_crm_business_status`
--

DROP TABLE IF EXISTS `5kcrm_crm_business_status`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_crm_business_status` (
  `status_id` int(11) NOT NULL AUTO_INCREMENT,
  `type_id` int(11) NOT NULL COMMENT '商机状态类别ID',
  `name` varchar(50) NOT NULL COMMENT '标识',
  `rate` varchar(20) NOT NULL COMMENT '赢单率',
  `order_id` tinyint(4) NOT NULL DEFAULT '0' COMMENT '排序',
  PRIMARY KEY (`status_id`) USING BTREE
) ENGINE=InnoDB AUTO_INCREMENT=44 DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='商机状态';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_crm_business_type`
--

DROP TABLE IF EXISTS `5kcrm_crm_business_type`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_crm_business_type` (
  `type_id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(50) NOT NULL COMMENT '标识',
  `structure_id` varchar(255) NOT NULL DEFAULT '' COMMENT '部门ID',
  `create_user_id` int(11) NOT NULL COMMENT '创建人ID',
  `create_time` int(11) NOT NULL COMMENT '创建时间',
  `update_time` int(11) NOT NULL COMMENT '更新时间',
  `status` tinyint(1) NOT NULL DEFAULT '1' COMMENT '1启用0禁用',
  `is_display` tinyint(1) unsigned NOT NULL DEFAULT '1' COMMENT '软删除：1显示0不显示',
  `business_category` varchar(30) DEFAULT NULL COMMENT '稳定业务类别，系统默认组保持 NULL',
  `business_category_key` varchar(30) GENERATED ALWAYS AS (ifnull(nullif(`business_category`,''),NULL)) VIRTUAL,
  PRIMARY KEY (`type_id`) USING BTREE,
  UNIQUE KEY `uk_business_category` (`business_category_key`) USING BTREE
) ENGINE=InnoDB AUTO_INCREMENT=102 DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='商机状态组类别';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_crm_config`
--

DROP TABLE IF EXISTS `5kcrm_crm_config`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_crm_config` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(255) NOT NULL COMMENT '标识',
  `value` varchar(255) NOT NULL COMMENT '值',
  `description` varchar(255) NOT NULL DEFAULT '' COMMENT '描述',
  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB AUTO_INCREMENT=17 DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='CRM管理相关配置';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_crm_contacts`
--

DROP TABLE IF EXISTS `5kcrm_crm_contacts`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_crm_contacts` (
  `contacts_id` int(11) NOT NULL AUTO_INCREMENT,
  `customer_id` varchar(255) DEFAULT NULL COMMENT '客户名称',
  `name` varchar(255) DEFAULT NULL COMMENT '姓名',
  `mobile` varchar(255) DEFAULT NULL COMMENT '手机',
  `telephone` varchar(255) DEFAULT NULL COMMENT '微信',
  `email` varchar(255) DEFAULT NULL COMMENT '电子邮箱',
  `decision` varchar(500) DEFAULT NULL COMMENT '是否关键决策人',
  `post` varchar(255) DEFAULT NULL COMMENT '职务',
  `sex` varchar(500) DEFAULT NULL COMMENT '性别',
  `detail_address` varchar(255) DEFAULT NULL COMMENT '地址',
  `remark` text COMMENT '备注',
  `ro_user_id` varchar(500) NOT NULL DEFAULT '' COMMENT '只读权限',
  `rw_user_id` varchar(500) NOT NULL DEFAULT '' COMMENT '读写权限',
  `create_user_id` int(11) NOT NULL COMMENT '创建人ID',
  `owner_user_id` int(11) NOT NULL COMMENT '负责人ID',
  `next_time` int(11) DEFAULT NULL COMMENT '下次联系时间',
  `primary` tinyint(1) NOT NULL DEFAULT '0' COMMENT '是否是首要联系人：1是；0不是',
  `create_time` int(11) NOT NULL COMMENT '创建时间',
  `update_time` int(11) NOT NULL COMMENT '更新时间',
  `crm_amsqij` varchar(255) DEFAULT NULL COMMENT '尊称',
  `crm_xodxsz` date DEFAULT NULL COMMENT '生日',
  `last_time` int(10) unsigned DEFAULT NULL COMMENT '最后跟进时间',
  `last_record` varchar(512) DEFAULT NULL COMMENT '最后跟进记录',
  PRIMARY KEY (`contacts_id`) USING BTREE
) ENGINE=InnoDB AUTO_INCREMENT=391 DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='联系人表';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_crm_contacts_business`
--

DROP TABLE IF EXISTS `5kcrm_crm_contacts_business`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_crm_contacts_business` (
  `id` int(10) NOT NULL AUTO_INCREMENT,
  `contacts_id` int(10) NOT NULL,
  `business_id` int(10) NOT NULL,
  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB AUTO_INCREMENT=16 DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_crm_contacts_data`
--

DROP TABLE IF EXISTS `5kcrm_crm_contacts_data`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_crm_contacts_data` (
  `contacts_id` int(10) unsigned NOT NULL COMMENT '联系人表ID',
  `field` varchar(32) NOT NULL COMMENT '字段名',
  `content` longtext COMMENT '字段内容',
  `create_time` int(10) unsigned NOT NULL COMMENT '创建时间'
) ENGINE=InnoDB DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='联系人表扩展字段数据';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_crm_contacts_file`
--

DROP TABLE IF EXISTS `5kcrm_crm_contacts_file`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_crm_contacts_file` (
  `r_id` int(11) NOT NULL AUTO_INCREMENT,
  `contacts_id` int(11) NOT NULL COMMENT '联系人ID',
  `file_id` int(11) NOT NULL COMMENT '附件ID',
  PRIMARY KEY (`r_id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='联系人附件关系表';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_crm_contract`
--

DROP TABLE IF EXISTS `5kcrm_crm_contract`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_crm_contract` (
  `contract_id` int(11) NOT NULL AUTO_INCREMENT,
  `customer_id` varchar(255) DEFAULT NULL COMMENT '客户名称',
  `business_id` varchar(255) DEFAULT NULL COMMENT '商机名称',
  `contacts_id` varchar(255) DEFAULT NULL COMMENT '客户签约人',
  `name` varchar(255) DEFAULT NULL COMMENT '合同名称',
  `num` varchar(255) DEFAULT NULL COMMENT '合同编号',
  `order_date` date DEFAULT NULL COMMENT '下单时间',
  `money` decimal(18,2) DEFAULT NULL COMMENT '合同金额',
  `total_price` decimal(18,2) NOT NULL COMMENT '产品总金额',
  `discount_rate` decimal(10,2) NOT NULL COMMENT '整单折扣',
  `check_status` tinyint(4) NOT NULL DEFAULT '0' COMMENT '0待审核、1审核中、2审核通过、3审核未通过、4撤销、5草稿(未提交)',
  `flow_id` int(11) NOT NULL DEFAULT '0' COMMENT '审核流程ID',
  `order_id` int(11) NOT NULL DEFAULT '0' COMMENT '审核步骤排序ID',
  `check_user_id` varchar(255) NOT NULL DEFAULT '' COMMENT '审批人IDs',
  `flow_user_id` varchar(255) NOT NULL DEFAULT '' COMMENT '流程审批人ID',
  `start_time` date DEFAULT NULL COMMENT '合同开始时间',
  `end_time` date DEFAULT NULL COMMENT '合同到期时间',
  `order_user_id` varchar(255) DEFAULT NULL COMMENT '公司签约人',
  `remark` text COMMENT '备注',
  `create_user_id` int(10) NOT NULL COMMENT '创建人ID',
  `owner_user_id` int(10) NOT NULL COMMENT '负责人ID',
  `ro_user_id` varchar(500) NOT NULL DEFAULT '' COMMENT '只读权限',
  `rw_user_id` varchar(500) NOT NULL DEFAULT '' COMMENT '读写权限',
  `next_time` int(11) NOT NULL DEFAULT '0' COMMENT '下次联系时间',
  `create_time` int(11) NOT NULL COMMENT '创建时间',
  `update_time` int(11) NOT NULL COMMENT '更新时间',
  `is_visit` tinyint(1) NOT NULL DEFAULT '0' COMMENT '是否已回访：1已回访；2未回访',
  `expire_remind` tinyint(1) NOT NULL DEFAULT '1' COMMENT '是否提醒合同到期：1提醒；0提醒',
  `last_time` int(10) unsigned DEFAULT NULL COMMENT '最后跟进时间',
  `last_record` varchar(512) DEFAULT NULL COMMENT '最后跟进记录',
  `crm_defqwa` varchar(255) DEFAULT NULL COMMENT '合同简称',
  PRIMARY KEY (`contract_id`) USING BTREE,
  KEY `bi_analysis` (`check_status`,`customer_id`,`order_date`) USING BTREE
) ENGINE=InnoDB AUTO_INCREMENT=81 DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='合同表';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_crm_contract_data`
--

DROP TABLE IF EXISTS `5kcrm_crm_contract_data`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_crm_contract_data` (
  `contract_id` int(10) unsigned NOT NULL COMMENT '合同表ID',
  `field` varchar(32) NOT NULL COMMENT '字段名',
  `content` longtext COMMENT '字段内容',
  `create_time` int(10) unsigned NOT NULL COMMENT '创建时间'
) ENGINE=InnoDB DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='合同表扩展字段数据';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_crm_contract_file`
--

DROP TABLE IF EXISTS `5kcrm_crm_contract_file`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_crm_contract_file` (
  `r_id` int(11) NOT NULL AUTO_INCREMENT,
  `contract_id` int(11) NOT NULL COMMENT '合同ID',
  `file_id` int(11) NOT NULL COMMENT '附件ID',
  PRIMARY KEY (`r_id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='合同附件关系表';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_crm_contract_product`
--

DROP TABLE IF EXISTS `5kcrm_crm_contract_product`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_crm_contract_product` (
  `r_id` int(11) NOT NULL AUTO_INCREMENT,
  `contract_id` int(11) NOT NULL COMMENT '合同ID',
  `product_id` int(11) NOT NULL COMMENT '产品ID',
  `price` decimal(18,2) NOT NULL COMMENT '产品单价',
  `sales_price` decimal(18,2) NOT NULL COMMENT '销售价格',
  `num` decimal(12,2) NOT NULL COMMENT '数量',
  `discount` decimal(10,2) NOT NULL COMMENT '折扣',
  `subtotal` decimal(18,2) NOT NULL COMMENT '小计（折扣后价格）',
  `unit` varchar(50) NOT NULL DEFAULT '' COMMENT '单位',
  PRIMARY KEY (`r_id`) USING BTREE
) ENGINE=InnoDB AUTO_INCREMENT=56 DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='合同产品关系表';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_crm_customer`
--

DROP TABLE IF EXISTS `5kcrm_crm_customer`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_crm_customer` (
  `customer_id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(255) DEFAULT NULL COMMENT '客户名称',
  `is_lock` tinyint(1) NOT NULL DEFAULT '0' COMMENT '1锁定',
  `deal_time` int(11) NOT NULL COMMENT '领取，分配，创建时间',
  `level` varchar(500) DEFAULT NULL COMMENT '客户级别',
  `industry` varchar(500) DEFAULT NULL COMMENT '客户行业',
  `source` varchar(500) DEFAULT NULL COMMENT '客户来源',
  `telephone` varchar(255) DEFAULT NULL COMMENT '电话',
  `mobile` varchar(255) DEFAULT NULL COMMENT '手机',
  `website` varchar(255) DEFAULT NULL COMMENT '网址',
  `remark` text COMMENT '备注',
  `create_user_id` int(11) NOT NULL COMMENT '创建人ID',
  `owner_user_id` int(11) NOT NULL COMMENT '负责人ID',
  `ro_user_id` varchar(500) NOT NULL DEFAULT '' COMMENT '只读权限',
  `rw_user_id` varchar(500) NOT NULL DEFAULT '' COMMENT '读写权限',
  `address` varchar(255) NOT NULL DEFAULT '' COMMENT '省市区',
  `location` varchar(255) NOT NULL DEFAULT '' COMMENT '定位信息',
  `detail_address` varchar(255) NOT NULL DEFAULT '' COMMENT '详细地址',
  `lng` double(14,11) DEFAULT NULL COMMENT '地理位置经度',
  `lat` double(14,11) DEFAULT NULL COMMENT '地理位置维度',
  `next_time` int(11) DEFAULT NULL COMMENT '下次联系时间',
  `follow` varchar(20) DEFAULT NULL COMMENT '跟进',
  `obtain_time` int(10) NOT NULL DEFAULT '0' COMMENT '负责人获取客户时间',
  `create_time` int(11) NOT NULL COMMENT '创建时间',
  `update_time` int(11) NOT NULL COMMENT '更新时间',
  `is_dealt` tinyint(1) NOT NULL DEFAULT '1' COMMENT '是否已经处理（待办事项）：1已处理；0未处理；',
  `is_allocation` tinyint(1) NOT NULL DEFAULT '0' COMMENT '是否是分配给我的客户：1是；0不是',
  `last_time` int(10) unsigned DEFAULT NULL COMMENT '最后跟进时间',
  `last_record` varchar(512) DEFAULT NULL COMMENT '最后跟进记录',
  `email` varchar(255) DEFAULT NULL COMMENT '邮箱',
  `before_owner_user_id` int(10) unsigned DEFAULT '0' COMMENT '前负责人',
  `into_pool_time` int(10) unsigned DEFAULT '0' COMMENT '进入公海时间',
  `pool_remain` tinyint(1) NOT NULL DEFAULT '0' COMMENT '代办事项待进入公海：1已处理，0未处理',
  `deal_status` varchar(10) NOT NULL DEFAULT '未成交' COMMENT '成交状态',
  `crm_knbnfs` varchar(255) DEFAULT NULL COMMENT '客户简称',
  `crm_qpmlfv` varchar(255) DEFAULT NULL COMMENT '客户简称',
  `customer_type` varchar(30) NOT NULL DEFAULT '',
  `cooperation_type` varchar(50) DEFAULT NULL COMMENT '客户类型',
  `cooperation_stage` varchar(20) DEFAULT NULL COMMENT '合作阶段',
  `discover_user_id` int(11) DEFAULT NULL COMMENT '发现人',
  `verify_user_id` int(11) DEFAULT NULL COMMENT '核实人',
  `verify_time` int(11) DEFAULT NULL COMMENT '核实时间',
  `verify_result` varchar(20) DEFAULT NULL COMMENT '核实结果',
  `verify_note` text COMMENT '核实说明',
  PRIMARY KEY (`customer_id`) USING BTREE,
  KEY `bi_analysis` (`create_time`,`owner_user_id`) USING BTREE
) ENGINE=InnoDB AUTO_INCREMENT=311 DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='客户表';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_crm_customer_config`
--

DROP TABLE IF EXISTS `5kcrm_crm_customer_config`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_crm_customer_config` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_ids` varchar(255) NOT NULL COMMENT '员工',
  `structure_ids` varchar(255) NOT NULL COMMENT '部门',
  `types` tinyint(4) NOT NULL DEFAULT '1' COMMENT '1拥有客户上限2锁定客户上限',
  `value` int(10) NOT NULL COMMENT '数值',
  `is_deal` tinyint(4) NOT NULL COMMENT '1成交客户',
  `create_time` int(11) NOT NULL COMMENT '创建时间',
  `update_time` int(11) NOT NULL COMMENT '更新时间',
  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='客户配置表（锁定、拥有）';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_crm_customer_data`
--

DROP TABLE IF EXISTS `5kcrm_crm_customer_data`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_crm_customer_data` (
  `customer_id` int(10) unsigned NOT NULL COMMENT '客户表ID',
  `field` varchar(32) NOT NULL COMMENT '字段名',
  `content` longtext COMMENT '字段内容',
  `create_time` int(10) unsigned NOT NULL COMMENT '创建时间'
) ENGINE=InnoDB DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='客户表扩展字段数据';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_crm_customer_file`
--

DROP TABLE IF EXISTS `5kcrm_crm_customer_file`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_crm_customer_file` (
  `r_id` int(11) NOT NULL AUTO_INCREMENT,
  `customer_id` int(11) NOT NULL COMMENT '客户ID',
  `file_id` int(11) NOT NULL COMMENT '附件ID',
  PRIMARY KEY (`r_id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='客户附件关系表';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_crm_customer_pool`
--

DROP TABLE IF EXISTS `5kcrm_crm_customer_pool`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_crm_customer_pool` (
  `pool_id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `pool_name` varchar(128) NOT NULL COMMENT '名称',
  `admin_user_ids` text NOT NULL COMMENT '管理员IDS',
  `user_ids` longtext COMMENT '成员IDS',
  `department_ids` text COMMENT '部门IDS',
  `status` tinyint(1) unsigned NOT NULL DEFAULT '1' COMMENT '状态：1启用，0停用',
  `before_owner_conf` tinyint(1) unsigned NOT NULL DEFAULT '0' COMMENT '前负责人领取规则：1限制，0不限制',
  `before_owner_day` tinyint(4) unsigned NOT NULL DEFAULT '0' COMMENT '前负责人领取规则限制天数',
  `receive_conf` tinyint(1) unsigned NOT NULL DEFAULT '0' COMMENT '领取频率规则：1限制，0不限制',
  `receive_count` tinyint(4) unsigned NOT NULL DEFAULT '0' COMMENT '领取频率个数',
  `remind_conf` tinyint(1) unsigned NOT NULL DEFAULT '0' COMMENT '提醒规则：1开启，0不开启',
  `remain_day` tinyint(4) unsigned NOT NULL DEFAULT '0' COMMENT '提前几天提醒',
  `recycle_conf` tinyint(1) unsigned NOT NULL DEFAULT '0' COMMENT '自动回收规则：1自动回收，0不自动回收',
  `create_user_id` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '创建人',
  `create_time` int(10) unsigned NOT NULL COMMENT '创建时间',
  PRIMARY KEY (`pool_id`) USING BTREE
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='公海表';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_crm_customer_pool_field_setting`
--

DROP TABLE IF EXISTS `5kcrm_crm_customer_pool_field_setting`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_crm_customer_pool_field_setting` (
  `setting_id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `pool_id` int(10) unsigned NOT NULL COMMENT '公海ID',
  `name` varchar(64) NOT NULL COMMENT '字段中文名',
  `field_name` varchar(64) NOT NULL COMMENT '字段英文名',
  `form_type` varchar(32) NOT NULL COMMENT '字段类型，与5kcrm_admin_field表的form_type类型一致',
  `is_hidden` tinyint(1) unsigned NOT NULL COMMENT '是否隐藏：1隐藏，0不隐藏',
  `is_null` tinyint(1) unsigned NOT NULL DEFAULT '0' COMMENT '是否必填：1必填，0不是必填',
  `is_unique` tinyint(1) unsigned NOT NULL DEFAULT '0' COMMENT '是否唯一：1唯一，0不唯一',
  PRIMARY KEY (`setting_id`) USING BTREE
) ENGINE=InnoDB AUTO_INCREMENT=44 DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='公海字段表';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_crm_customer_pool_field_style`
--

DROP TABLE IF EXISTS `5kcrm_crm_customer_pool_field_style`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_crm_customer_pool_field_style` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(10) unsigned NOT NULL COMMENT '用户ID',
  `pool_id` int(10) unsigned NOT NULL COMMENT '公海ID',
  `content` text COMMENT '字段内容',
  `create_time` int(10) NOT NULL COMMENT '创建时间',
  `update_time` int(10) NOT NULL COMMENT '更新时间',
  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='公海字段样式表';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_crm_customer_pool_record`
--

DROP TABLE IF EXISTS `5kcrm_crm_customer_pool_record`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_crm_customer_pool_record` (
  `record_id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `customer_id` int(10) unsigned NOT NULL COMMENT '客户ID',
  `user_id` int(10) unsigned NOT NULL COMMENT '员工ID',
  `pool_id` int(10) unsigned NOT NULL COMMENT '公海ID',
  `type` tinyint(1) unsigned NOT NULL DEFAULT '0' COMMENT '类型：1领取公海客户；2将客户放入公海',
  `create_time` int(10) unsigned NOT NULL COMMENT '创建时间',
  PRIMARY KEY (`record_id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='公海操作记录（领取公海客户、将客户放入公海）';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_crm_customer_pool_relation`
--

DROP TABLE IF EXISTS `5kcrm_crm_customer_pool_relation`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_crm_customer_pool_relation` (
  `relation_id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `pool_id` int(10) unsigned NOT NULL COMMENT '公海ID',
  `customer_id` int(10) unsigned NOT NULL COMMENT '客户ID',
  PRIMARY KEY (`relation_id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='公海与客户关联表';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_crm_customer_pool_rule`
--

DROP TABLE IF EXISTS `5kcrm_crm_customer_pool_rule`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_crm_customer_pool_rule` (
  `rule_id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `pool_id` int(10) unsigned NOT NULL COMMENT '公海ID',
  `type` tinyint(1) unsigned NOT NULL COMMENT '收回规则类型：1跟进记录；2商机；3成交状态',
  `deal_handle` tinyint(1) unsigned NOT NULL DEFAULT '0' COMMENT '选择不进入公海客户（成交客户）：1已选，0未选',
  `business_handle` tinyint(1) unsigned NOT NULL COMMENT '选择不进入公海客户（有商机客户）：1已选，0不选',
  `level_conf` tinyint(1) unsigned NOT NULL DEFAULT '1' COMMENT '客户级别设置：1全部，2根据客户级别设置',
  `level` text COMMENT '客户级别的设置数据',
  `limit_day` tinyint(4) unsigned NOT NULL DEFAULT '0' COMMENT '公海规则限制天数',
  PRIMARY KEY (`rule_id`) USING BTREE
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='公海规则表';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_crm_dashboard`
--

DROP TABLE IF EXISTS `5kcrm_crm_dashboard`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_crm_dashboard` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `dashboard` text NOT NULL,
  `user_id` int(4) NOT NULL COMMENT '创建人 、修改人',
  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='仪表盘样式';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_crm_dealt_relation`
--

DROP TABLE IF EXISTS `5kcrm_crm_dealt_relation`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_crm_dealt_relation` (
  `dealt_id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `types` varchar(32) NOT NULL COMMENT '类型：crm_contract；crm_invoice；crm_receivables',
  `types_id` int(10) unsigned NOT NULL COMMENT '类型ID',
  `user_id` int(10) unsigned NOT NULL COMMENT '用户ID',
  PRIMARY KEY (`dealt_id`) USING BTREE
) ENGINE=InnoDB AUTO_INCREMENT=46 DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='待办事项关联表';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_crm_invoice`
--

DROP TABLE IF EXISTS `5kcrm_crm_invoice`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_crm_invoice` (
  `invoice_id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `invoice_apple_number` varchar(255) DEFAULT NULL COMMENT '发票申请编号',
  `customer_id` varchar(255) DEFAULT NULL COMMENT '客户名称',
  `contract_id` varchar(255) DEFAULT NULL COMMENT '合同编号',
  `invoice_money` decimal(18,2) DEFAULT NULL COMMENT '开票金额',
  `invoice_date` date DEFAULT NULL COMMENT '开票日期',
  `invoice_type` varchar(500) DEFAULT NULL COMMENT '开票类型',
  `remark` text COMMENT '备注',
  `title_type` tinyint(1) NOT NULL COMMENT '抬头类型：1企业；2个人',
  `invoice_title` varchar(50) DEFAULT '' COMMENT '开票抬头',
  `tax_number` varchar(50) DEFAULT '' COMMENT '纳税人识别号',
  `deposit_account` varchar(50) DEFAULT '' COMMENT '开户账号',
  `deposit_address` varchar(50) DEFAULT '' COMMENT '开票地址',
  `phone` varchar(20) DEFAULT '' COMMENT '电话',
  `contacts_name` varchar(20) DEFAULT '' COMMENT '联系人',
  `contacts_mobile` varchar(20) DEFAULT '' COMMENT '联系方式',
  `contacts_address` varchar(50) DEFAULT '' COMMENT '联系地址',
  `real_invoice_date` date DEFAULT NULL COMMENT '实际开票日期',
  `invoice_number` varchar(50) DEFAULT '' COMMENT '发票号码',
  `logistics_number` varchar(50) DEFAULT '' COMMENT '物流单号',
  `create_user_id` int(10) unsigned NOT NULL COMMENT '创建人ID',
  `owner_user_id` int(10) NOT NULL COMMENT '负责人ID',
  `check_status` tinyint(1) NOT NULL DEFAULT '0' COMMENT '0待审核；1审核中；2审核通过；3审核未通过；4撤回',
  `flow_id` int(10) DEFAULT '0' COMMENT '审核流程ID',
  `order_id` int(10) DEFAULT '0' COMMENT '审核步骤排序ID',
  `check_user_id` varchar(255) DEFAULT '' COMMENT '审批人IDs',
  `flow_user_id` varchar(255) DEFAULT '' COMMENT '流程审批人ID',
  `invoice_status` tinyint(1) unsigned NOT NULL DEFAULT '0' COMMENT '发票状态：0未开票；1已开票',
  `update_time` int(10) NOT NULL COMMENT '修改日期',
  `create_time` int(10) NOT NULL COMMENT '创建日期',
  `deposit_bank` varchar(50) DEFAULT NULL COMMENT '开户行',
  `contract_money` decimal(18,2) DEFAULT NULL COMMENT '合同金额',
  PRIMARY KEY (`invoice_id`) USING BTREE
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_crm_invoice_data`
--

DROP TABLE IF EXISTS `5kcrm_crm_invoice_data`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_crm_invoice_data` (
  `invoice_id` int(10) unsigned NOT NULL COMMENT '发票表ID',
  `field` varchar(32) NOT NULL COMMENT '字段名',
  `content` longtext COMMENT '字段内容',
  `create_time` int(10) unsigned NOT NULL COMMENT '创建时间'
) ENGINE=InnoDB DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='发票表扩展字段数据';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_crm_invoice_file`
--

DROP TABLE IF EXISTS `5kcrm_crm_invoice_file`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_crm_invoice_file` (
  `r_id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `invoice_id` int(10) unsigned NOT NULL COMMENT '发票ID',
  `file_id` int(10) NOT NULL COMMENT '附件ID',
  PRIMARY KEY (`r_id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='发票附件关联表';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_crm_invoice_info`
--

DROP TABLE IF EXISTS `5kcrm_crm_invoice_info`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_crm_invoice_info` (
  `info_id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `customer_id` int(10) NOT NULL COMMENT '客户ID',
  `title_type` tinyint(1) DEFAULT NULL COMMENT '抬头类型：1企业；2个人',
  `invoice_title` varchar(50) DEFAULT NULL COMMENT '开票抬头',
  `tax_number` varchar(50) DEFAULT NULL COMMENT '纳税人识别号',
  `deposit_bank` varchar(50) DEFAULT NULL COMMENT '开户行',
  `deposit_account` varchar(50) DEFAULT NULL COMMENT '开户账号',
  `deposit_address` varchar(50) DEFAULT NULL COMMENT '开票地址',
  `phone` varchar(50) DEFAULT NULL COMMENT '电话',
  `remark` varchar(255) DEFAULT NULL COMMENT '备注',
  `create_user_id` int(10) NOT NULL COMMENT '创建人ID',
  `create_time` int(10) NOT NULL COMMENT '创建时间',
  `update_time` int(10) NOT NULL COMMENT '编辑时间',
  PRIMARY KEY (`info_id`) USING BTREE
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='发票开户行信息';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_crm_leads`
--

DROP TABLE IF EXISTS `5kcrm_crm_leads`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_crm_leads` (
  `leads_id` int(11) NOT NULL AUTO_INCREMENT,
  `customer_id` int(11) NOT NULL DEFAULT '0' COMMENT '线索转化为客户ID',
  `is_transform` tinyint(1) NOT NULL DEFAULT '0' COMMENT '1已转化',
  `name` varchar(255) DEFAULT NULL COMMENT '线索名称',
  `source` varchar(500) DEFAULT NULL COMMENT '线索来源',
  `telephone` varchar(255) DEFAULT NULL COMMENT '电话',
  `mobile` varchar(255) DEFAULT NULL COMMENT '手机',
  `industry` varchar(500) DEFAULT NULL COMMENT '客户行业',
  `level` varchar(500) DEFAULT NULL COMMENT '客户级别',
  `detail_address` varchar(255) DEFAULT NULL COMMENT '地址',
  `email` varchar(255) DEFAULT NULL COMMENT '电子邮箱',
  `remark` text COMMENT '备注',
  `create_user_id` int(10) NOT NULL COMMENT '创建人ID',
  `owner_user_id` int(10) NOT NULL COMMENT '负责人ID',
  `next_time` int(11) DEFAULT NULL COMMENT '下次联系时间',
  `follow` varchar(20) DEFAULT NULL COMMENT '跟进',
  `create_time` int(11) NOT NULL COMMENT '创建时间',
  `update_time` int(11) NOT NULL COMMENT '更新时间',
  `is_dealt` tinyint(1) NOT NULL DEFAULT '1' COMMENT '是否已经处理（待办事项）：1已处理；0未处理；',
  `is_allocation` tinyint(1) NOT NULL DEFAULT '0' COMMENT '是否是分配给我的线索：1是；0不是',
  `last_time` int(10) unsigned DEFAULT NULL COMMENT '最后跟进时间',
  `last_record` varchar(512) DEFAULT NULL COMMENT '最后跟进记录',
  `ro_user_id` varchar(500) NOT NULL DEFAULT '' COMMENT '只读权限',
  `rw_user_id` varchar(500) NOT NULL DEFAULT '' COMMENT '读写权限',
  PRIMARY KEY (`leads_id`) USING BTREE
) ENGINE=InnoDB AUTO_INCREMENT=1188 DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='线索表';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_crm_leads_data`
--

DROP TABLE IF EXISTS `5kcrm_crm_leads_data`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_crm_leads_data` (
  `leads_id` int(10) unsigned NOT NULL COMMENT '线索表ID',
  `field` varchar(32) NOT NULL COMMENT '字段名',
  `content` longtext COMMENT '字段内容',
  `create_time` int(10) unsigned NOT NULL COMMENT '创建时间'
) ENGINE=InnoDB DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='线索表扩展字段数据';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_crm_leads_file`
--

DROP TABLE IF EXISTS `5kcrm_crm_leads_file`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_crm_leads_file` (
  `r_id` int(11) NOT NULL AUTO_INCREMENT,
  `leads_id` int(11) NOT NULL COMMENT '线索ID',
  `file_id` int(11) NOT NULL COMMENT '附件ID',
  PRIMARY KEY (`r_id`) USING BTREE
) ENGINE=InnoDB AUTO_INCREMENT=9 DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='线索附件关系表';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_crm_market`
--

DROP TABLE IF EXISTS `5kcrm_crm_market`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_crm_market` (
  `market_id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(50) NOT NULL COMMENT '活动名称',
  `admin_market_id` int(11) NOT NULL COMMENT '关联对象 自定义字段',
  `main_user_id` varchar(200) NOT NULL COMMENT '参与人',
  `market_type` varchar(255) DEFAULT NULL COMMENT '活动类型',
  `start_time` int(11) NOT NULL COMMENT '开始时间',
  `end_time` int(11) NOT NULL COMMENT '截止时间',
  `browse_number` int(11) DEFAULT NULL COMMENT '浏览数',
  `submit_number` int(11) DEFAULT NULL COMMENT '提交数',
  `budget_money` decimal(10,0) DEFAULT NULL COMMENT '活动预算',
  `address` varchar(255) DEFAULT NULL COMMENT '活动地址',
  `profiles` varchar(800) DEFAULT NULL COMMENT '简介',
  `cover_images` varchar(255) DEFAULT NULL COMMENT '活动图片',
  `details_images` varchar(255) DEFAULT NULL COMMENT '活动详情图片',
  `status` tinyint(4) NOT NULL DEFAULT '1' COMMENT '状态 0停用',
  `create_user_id` int(11) NOT NULL COMMENT '创建人',
  `create_time` int(11) NOT NULL COMMENT '创建时间',
  `update_time` int(11) NOT NULL COMMENT '更新时间',
  `market_field_id` varchar(255) NOT NULL COMMENT '表单自定义字段id',
  `second` tinyint(2) DEFAULT '1' COMMENT '用户提交次数',
  PRIMARY KEY (`market_id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_crm_market_field`
--

DROP TABLE IF EXISTS `5kcrm_crm_market_field`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_crm_market_field` (
  `field_id` int(11) NOT NULL AUTO_INCREMENT,
  `admin_market_id` int(30) NOT NULL COMMENT '分类',
  `field` varchar(50) NOT NULL COMMENT '字段名',
  `name` varchar(50) NOT NULL COMMENT '标识名',
  `form_type` varchar(20) NOT NULL COMMENT '字段类型',
  `default_value` varchar(255) NOT NULL DEFAULT '' COMMENT '默认值',
  `max_length` int(4) NOT NULL DEFAULT '0' COMMENT ' 字数上限',
  `is_unique` tinyint(1) NOT NULL DEFAULT '0' COMMENT '是否唯一（1是，0否）',
  `is_null` tinyint(1) NOT NULL DEFAULT '0' COMMENT '是否必填（1是，0否）',
  `input_tips` varchar(100) NOT NULL DEFAULT '' COMMENT '输入提示',
  `setting` text COMMENT '设置',
  `order_id` int(4) NOT NULL DEFAULT '0' COMMENT '排序ID',
  `operating` tinyint(1) NOT NULL DEFAULT '0' COMMENT '0改删，1改，2删，3无',
  `create_time` int(11) NOT NULL COMMENT '创建时间',
  `update_time` int(11) NOT NULL COMMENT '更新时间',
  `relevant` varchar(50) DEFAULT NULL COMMENT '相关字段名',
  `is_hidden` tinyint(1) NOT NULL DEFAULT '0' COMMENT '是否隐藏：1隐藏；0不隐藏',
  PRIMARY KEY (`field_id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='自定义字段表';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_crm_market_form`
--

DROP TABLE IF EXISTS `5kcrm_crm_market_form`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_crm_market_form` (
  `r_id` int(11) NOT NULL AUTO_INCREMENT,
  `market_id` int(11) NOT NULL COMMENT '活动关联',
  `synchro_status` tinyint(4) NOT NULL DEFAULT '0' COMMENT '同步状态 0未同步 1同步成功 2同步失败',
  `market_form` text COMMENT '表单数据',
  `user_id` int(11) DEFAULT NULL COMMENT '提交人',
  PRIMARY KEY (`r_id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='活动表单提交数据';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_crm_number_sequence`
--

DROP TABLE IF EXISTS `5kcrm_crm_number_sequence`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_crm_number_sequence` (
  `number_sequence_id` int(10) NOT NULL AUTO_INCREMENT,
  `sort` int(2) NOT NULL COMMENT '编号顺序',
  `type` int(2) NOT NULL COMMENT '编号类型 1文本 2日期 3数字',
  `value` varchar(255) NOT NULL COMMENT '文本内容或日期格式或起始编号',
  `increase_number` int(2) DEFAULT NULL COMMENT '递增数',
  `reset` int(10) DEFAULT '0' COMMENT '重置编号 0 从不，1 天，2 月， 3 年，',
  `last_number` int(10) DEFAULT NULL COMMENT '上次生成的编号',
  `last_date` int(11) DEFAULT NULL COMMENT '上次生成的时间',
  `create_time` int(11) NOT NULL COMMENT '创建时间',
  `create_user_id` bigint(20) DEFAULT NULL COMMENT '创建人id',
  `company_id` bigint(20) DEFAULT NULL COMMENT '公司id',
  `status` int(2) NOT NULL DEFAULT '0' COMMENT '默认开启使用自动编号 1不使用',
  `number_type` int(11) DEFAULT NULL COMMENT '编号规则类型',
  PRIMARY KEY (`number_sequence_id`) USING BTREE
) ENGINE=InnoDB AUTO_INCREMENT=13 DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='编号规则';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_crm_printing_record`
--

DROP TABLE IF EXISTS `5kcrm_crm_printing_record`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_crm_printing_record` (
  `printing_id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(10) unsigned NOT NULL COMMENT '用户ID',
  `type` varchar(50) NOT NULL COMMENT '模块：1商机、2合同；3回款',
  `action_id` int(10) unsigned NOT NULL COMMENT '操作ID',
  `template_id` int(10) unsigned NOT NULL COMMENT '模板ID',
  `content` text NOT NULL COMMENT '打印内容',
  `create_time` int(10) unsigned NOT NULL COMMENT '创建时间',
  `update_time` int(10) unsigned NOT NULL COMMENT '编辑时间',
  PRIMARY KEY (`printing_id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='打印记录';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_crm_product`
--

DROP TABLE IF EXISTS `5kcrm_crm_product`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_crm_product` (
  `product_id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(255) DEFAULT NULL COMMENT '产品名称',
  `num` varchar(255) DEFAULT NULL COMMENT '产品编码',
  `unit` varchar(500) DEFAULT NULL COMMENT '单位',
  `price` decimal(18,2) DEFAULT NULL COMMENT '标准价格',
  `status` varchar(500) DEFAULT '上架' COMMENT '是否上架',
  `category_id` varchar(255) DEFAULT NULL COMMENT '产品类别',
  `category_str` varchar(255) NOT NULL DEFAULT '' COMMENT '产品分类id(层级)',
  `description` varchar(255) DEFAULT NULL COMMENT '产品描述',
  `create_user_id` int(10) NOT NULL COMMENT '创建人ID',
  `owner_user_id` int(10) NOT NULL COMMENT '负责人ID',
  `create_time` int(11) NOT NULL COMMENT '创建时间',
  `update_time` int(11) NOT NULL COMMENT '更新时间',
  `delete_user_id` int(10) NOT NULL DEFAULT '0' COMMENT '删除人',
  `delete_time` int(10) DEFAULT NULL COMMENT '删除时间',
  `cover_images` varchar(100) DEFAULT NULL COMMENT '角色组ID',
  `details_images` varchar(100) DEFAULT NULL COMMENT '封面图片',
  PRIMARY KEY (`product_id`) USING BTREE
) ENGINE=InnoDB AUTO_INCREMENT=11 DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='产品表';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_crm_product_category`
--

DROP TABLE IF EXISTS `5kcrm_crm_product_category`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_crm_product_category` (
  `category_id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(200) NOT NULL DEFAULT '',
  `pid` int(11) DEFAULT '0',
  PRIMARY KEY (`category_id`) USING BTREE
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='产品分类表';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_crm_product_data`
--

DROP TABLE IF EXISTS `5kcrm_crm_product_data`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_crm_product_data` (
  `product_id` int(10) unsigned NOT NULL COMMENT '产品表ID',
  `field` varchar(32) NOT NULL COMMENT '字段名',
  `content` longtext COMMENT '字段内容',
  `create_time` int(10) unsigned NOT NULL COMMENT '创建时间'
) ENGINE=InnoDB DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='产品表扩展字段数据';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_crm_product_file`
--

DROP TABLE IF EXISTS `5kcrm_crm_product_file`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_crm_product_file` (
  `r_id` int(11) NOT NULL AUTO_INCREMENT,
  `product_id` int(11) NOT NULL COMMENT '产品ID',
  `file_id` int(11) NOT NULL COMMENT '附件ID',
  PRIMARY KEY (`r_id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='产品附件关系表';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_crm_receivables`
--

DROP TABLE IF EXISTS `5kcrm_crm_receivables`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_crm_receivables` (
  `receivables_id` int(11) NOT NULL AUTO_INCREMENT,
  `plan_id` varchar(255) DEFAULT NULL COMMENT '期数',
  `number` varchar(255) DEFAULT NULL COMMENT '回款编号',
  `customer_id` varchar(255) DEFAULT NULL COMMENT '客户名称',
  `contract_id` varchar(255) DEFAULT NULL COMMENT '合同编号',
  `return_time` date DEFAULT NULL COMMENT '回款日期',
  `return_type` varchar(500) DEFAULT NULL COMMENT '回款方式',
  `money` decimal(18,2) DEFAULT NULL COMMENT '回款金额',
  `check_status` tinyint(4) NOT NULL DEFAULT '0' COMMENT '0待审核、1审核中、2审核通过、3审核未通过、4撤销、5草稿(未提交)',
  `flow_id` int(11) NOT NULL DEFAULT '0' COMMENT '审核流程ID',
  `order_id` int(11) NOT NULL DEFAULT '0' COMMENT '审核步骤排序ID',
  `check_user_id` varchar(255) NOT NULL DEFAULT '' COMMENT '审批人IDs',
  `flow_user_id` varchar(255) NOT NULL DEFAULT '' COMMENT '流程审批人ID',
  `remark` text COMMENT '备注',
  `create_user_id` int(10) NOT NULL COMMENT '创建人ID',
  `owner_user_id` int(10) NOT NULL COMMENT '负责人ID',
  `create_time` int(11) NOT NULL COMMENT '创建时间',
  `update_time` int(11) NOT NULL COMMENT '更新时间',
  `ro_user_id` varchar(500) NOT NULL DEFAULT '' COMMENT '只读权限',
  `rw_user_id` varchar(500) NOT NULL DEFAULT '' COMMENT '读写权限',
  PRIMARY KEY (`receivables_id`) USING BTREE,
  KEY `bi_analysis` (`check_status`,`return_time`,`owner_user_id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='回款表';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_crm_receivables_data`
--

DROP TABLE IF EXISTS `5kcrm_crm_receivables_data`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_crm_receivables_data` (
  `receivables_id` int(10) unsigned NOT NULL COMMENT '回款表ID',
  `field` varchar(32) NOT NULL COMMENT '字段名',
  `content` longtext COMMENT '字段内容',
  `create_time` int(10) unsigned NOT NULL COMMENT '创建时间'
) ENGINE=InnoDB DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='回款表扩展字段数据';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_crm_receivables_file`
--

DROP TABLE IF EXISTS `5kcrm_crm_receivables_file`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_crm_receivables_file` (
  `r_id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `receivables_id` int(10) unsigned NOT NULL,
  `file_id` int(10) unsigned NOT NULL,
  PRIMARY KEY (`r_id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='回款附件表';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_crm_receivables_plan`
--

DROP TABLE IF EXISTS `5kcrm_crm_receivables_plan`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_crm_receivables_plan` (
  `plan_id` int(11) NOT NULL AUTO_INCREMENT,
  `num` varchar(100) NOT NULL DEFAULT '' COMMENT '期数',
  `receivables_id` int(11) NOT NULL DEFAULT '0' COMMENT '回款ID',
  `status` tinyint(4) NOT NULL DEFAULT '0' COMMENT '1完成',
  `contract_id` varchar(255) DEFAULT NULL COMMENT '合同编号',
  `customer_id` varchar(255) DEFAULT NULL COMMENT '客户名称',
  `money` decimal(18,2) DEFAULT NULL COMMENT '计划回款金额',
  `return_date` date DEFAULT NULL COMMENT '计划回款日期',
  `return_type` varchar(500) DEFAULT NULL COMMENT '计划回款方式',
  `remind` varchar(255) DEFAULT NULL COMMENT '提前几日提醒',
  `remind_date` date DEFAULT NULL COMMENT '提醒日期',
  `remark` text COMMENT '备注',
  `create_user_id` int(11) NOT NULL COMMENT '创建人ID',
  `owner_user_id` int(11) NOT NULL COMMENT '负责人ID',
  `create_time` int(11) NOT NULL COMMENT '创建时间',
  `update_time` int(11) NOT NULL COMMENT '更新时间',
  `file` varchar(255) DEFAULT NULL COMMENT '附件',
  `is_dealt` tinyint(1) NOT NULL DEFAULT '0' COMMENT '是否已经处理（待办事项）：1已处理；0未处理；',
  `real_money` decimal(18,2) NOT NULL COMMENT '实际回款金额',
  `real_data` date DEFAULT NULL COMMENT '实际回款日期',
  `un_money` decimal(18,2) NOT NULL COMMENT '未回金额',
  PRIMARY KEY (`plan_id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='回款计划表';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_crm_receivables_plan_data`
--

DROP TABLE IF EXISTS `5kcrm_crm_receivables_plan_data`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_crm_receivables_plan_data` (
  `plan_id` int(10) unsigned NOT NULL COMMENT '发票表ID',
  `field` varchar(32) NOT NULL COMMENT '字段名',
  `content` longtext COMMENT '字段内容',
  `create_time` int(10) unsigned NOT NULL COMMENT '创建时间'
) ENGINE=InnoDB DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='回款计划表扩展字段数据';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_crm_star`
--

DROP TABLE IF EXISTS `5kcrm_crm_star`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_crm_star` (
  `star_id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(10) unsigned NOT NULL COMMENT '员工ID',
  `target_id` int(10) NOT NULL COMMENT '目标ID：客户、商机、线索、联系人',
  `type` varchar(30) NOT NULL COMMENT '类型：crm_leads线索；crm_customer客户；crm_contacts联系人；crm_business商机;',
  PRIMARY KEY (`star_id`) USING BTREE,
  UNIQUE KEY `user_target_type` (`user_id`,`target_id`,`type`) USING BTREE
) ENGINE=InnoDB AUTO_INCREMENT=9 DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='我关注的';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_crm_team`
--

DROP TABLE IF EXISTS `5kcrm_crm_team`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_crm_team` (
  `team_id` int(11) NOT NULL AUTO_INCREMENT,
  `types` tinyint(4) NOT NULL COMMENT '模块 1 客户 2联系人 3商机 4合同 5回款 ',
  `target_id` int(11) NOT NULL COMMENT '团队成员所属对象id',
  `target_time` int(11) DEFAULT NULL COMMENT '截止到期时间',
  `team_user_id` varchar(500) NOT NULL COMMENT '团队用户id',
  `auth` tinyint(2) NOT NULL COMMENT '1 只读权限 2读写权限',
  `finance_auth` tinyint(1) NOT NULL DEFAULT '0' COMMENT '收支可见 0否 1是',
  PRIMARY KEY (`team_id`) USING BTREE
) ENGINE=InnoDB AUTO_INCREMENT=685 DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='团队成员截止时间';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_crm_top`
--

DROP TABLE IF EXISTS `5kcrm_crm_top`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_crm_top` (
  `top_id` int(10) NOT NULL AUTO_INCREMENT,
  `module_id` int(10) NOT NULL COMMENT '相关模块ID',
  `set_top` tinyint(1) NOT NULL DEFAULT '1' COMMENT '1置顶',
  `top_time` int(10) NOT NULL COMMENT '置顶时间',
  `create_role_id` int(10) NOT NULL COMMENT '创建人ID',
  `module` varchar(50) NOT NULL DEFAULT 'business' COMMENT '置顶模块',
  PRIMARY KEY (`top_id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='置顶表';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_crm_visit`
--

DROP TABLE IF EXISTS `5kcrm_crm_visit`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_crm_visit` (
  `visit_id` int(11) NOT NULL AUTO_INCREMENT COMMENT '回访id',
  `owner_user_id` varchar(255) DEFAULT NULL COMMENT '回访人',
  `create_user_id` int(11) NOT NULL COMMENT '创建人id',
  `customer_id` varchar(255) DEFAULT NULL COMMENT '客户名称',
  `contract_id` varchar(255) DEFAULT NULL COMMENT '合同编号',
  `contacts_id` varchar(255) DEFAULT NULL COMMENT '联系人',
  `number` varchar(255) DEFAULT NULL COMMENT '回访编号',
  `shape` varchar(500) DEFAULT NULL COMMENT '回访形式',
  `status` varchar(500) DEFAULT NULL COMMENT '处理状态',
  `satisfaction` varchar(500) DEFAULT NULL COMMENT '客户满意度',
  `feedback` text COMMENT '客户反馈',
  `remark` text COMMENT '备注',
  `create_time` int(11) NOT NULL COMMENT '创建时间',
  `update_time` int(11) DEFAULT NULL COMMENT '更新时间',
  `deleted_state` int(2) NOT NULL DEFAULT '0' COMMENT '删除状态0 正常1回收站',
  `ro_user_id` varchar(500) NOT NULL DEFAULT '' COMMENT '只读权限',
  `rw_user_id` varchar(500) NOT NULL DEFAULT '' COMMENT '读写权限',
  `visit_time` date DEFAULT NULL COMMENT '回访时间',
  `num` varchar(255) DEFAULT NULL COMMENT '合同编号',
  PRIMARY KEY (`visit_id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_crm_visit_data`
--

DROP TABLE IF EXISTS `5kcrm_crm_visit_data`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_crm_visit_data` (
  `visit_id` int(10) unsigned NOT NULL COMMENT '回访表ID',
  `field` varchar(32) NOT NULL COMMENT '字段名',
  `content` longtext COMMENT '字段内容',
  `create_time` int(10) unsigned NOT NULL COMMENT '创建时间'
) ENGINE=InnoDB DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='回访表扩展字段数据';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_crm_visit_file`
--

DROP TABLE IF EXISTS `5kcrm_crm_visit_file`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_crm_visit_file` (
  `r_id` int(11) NOT NULL AUTO_INCREMENT,
  `visit_id` int(11) NOT NULL COMMENT '回访ID',
  `file_id` int(11) NOT NULL COMMENT '附件ID',
  PRIMARY KEY (`r_id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='回访客户附件关系表';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_customer_dealer_rel`
--

DROP TABLE IF EXISTS `5kcrm_customer_dealer_rel`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_customer_dealer_rel` (
  `rel_id` int(11) NOT NULL AUTO_INCREMENT,
  `hospital_customer_id` int(11) NOT NULL DEFAULT '0' COMMENT '医院客户ID',
  `dealer_customer_id` int(11) NOT NULL DEFAULT '0' COMMENT '经销商客户ID',
  `start_time` int(11) NOT NULL DEFAULT '0',
  `end_time` int(11) NOT NULL DEFAULT '0' COMMENT '0=当前有效',
  `change_reason` varchar(500) NOT NULL DEFAULT '',
  `operator_user_id` int(11) NOT NULL DEFAULT '0',
  `create_time` int(11) NOT NULL DEFAULT '0',
  PRIMARY KEY (`rel_id`) USING BTREE,
  KEY `idx_cdr_hospital` (`hospital_customer_id`,`end_time`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_customer_ledger`
--

DROP TABLE IF EXISTS `5kcrm_customer_ledger`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_customer_ledger` (
  `ledger_id` int(11) NOT NULL AUTO_INCREMENT,
  `customer_id` int(11) NOT NULL DEFAULT '0' COMMENT '客户ID',
  `business_id` int(11) NOT NULL DEFAULT '0' COMMENT '商机ID',
  `contract_id` int(11) NOT NULL DEFAULT '0' COMMENT '合同ID',
  `work_id` int(11) NOT NULL DEFAULT '0' COMMENT '项目ID',
  `class_id` int(11) NOT NULL DEFAULT '0' COMMENT '任务列表ID',
  `task_id` int(11) NOT NULL DEFAULT '0' COMMENT '项目任务ID',
  `auto_task_key` varchar(64) NOT NULL DEFAULT '' COMMENT '自动建任务幂等键',
  `title` varchar(255) NOT NULL DEFAULT '' COMMENT '反馈问题',
  `description` text COMMENT '问题描述',
  `feedback_user` varchar(50) NOT NULL DEFAULT '' COMMENT '反馈人',
  `feedback_channel` varchar(20) NOT NULL DEFAULT '微信' COMMENT '反馈渠道',
  `category` varchar(20) NOT NULL DEFAULT '' COMMENT '问题分类',
  `status` varchar(20) NOT NULL DEFAULT '' COMMENT '处理状态',
  `register_time` int(11) NOT NULL DEFAULT '0' COMMENT '登记时间',
  `feedback_time` int(11) NOT NULL DEFAULT '0' COMMENT '反馈时间',
  `finish_time` int(11) NOT NULL DEFAULT '0' COMMENT '处理完成时间',
  `demo_extension_required` tinyint(1) DEFAULT NULL COMMENT '完成后是否需要扩展到演示版本：1需要，0不需要，NULL历史未选择',
  `register_user_id` int(11) NOT NULL DEFAULT '0' COMMENT '登记人',
  `handler_user_id` int(11) NOT NULL DEFAULT '0' COMMENT '处理人',
  `remark` varchar(500) NOT NULL DEFAULT '' COMMENT '备注',
  `create_time` int(11) NOT NULL COMMENT '创建时间',
  `update_time` int(11) NOT NULL COMMENT '更新时间',
  PRIMARY KEY (`ledger_id`) USING BTREE,
  KEY `idx_ledger_customer` (`customer_id`) USING BTREE,
  KEY `idx_ledger_status` (`status`) USING BTREE,
  KEY `idx_ledger_category` (`category`) USING BTREE,
  KEY `idx_ledger_business` (`business_id`) USING BTREE,
  KEY `idx_ledger_contract` (`contract_id`) USING BTREE,
  KEY `idx_ledger_task` (`task_id`) USING BTREE
) ENGINE=InnoDB AUTO_INCREMENT=1450 DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='客户台账';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_customer_ledger_record`
--

DROP TABLE IF EXISTS `5kcrm_customer_ledger_record`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_customer_ledger_record` (
  `record_id` int(11) NOT NULL AUTO_INCREMENT,
  `ledger_id` int(11) NOT NULL DEFAULT '0',
  `customer_id` int(11) NOT NULL DEFAULT '0',
  `content` varchar(1000) NOT NULL DEFAULT '',
  `old_status` varchar(20) NOT NULL DEFAULT '',
  `new_status` varchar(20) NOT NULL DEFAULT '',
  `create_user_id` int(11) NOT NULL DEFAULT '0',
  `create_time` int(11) NOT NULL DEFAULT '0',
  PRIMARY KEY (`record_id`) USING BTREE,
  KEY `idx_ledger_id` (`ledger_id`) USING BTREE,
  KEY `idx_customer_id` (`customer_id`) USING BTREE,
  KEY `idx_create_time` (`create_time`) USING BTREE
) ENGINE=InnoDB AUTO_INCREMENT=3209 DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='台账进度记录';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_finance_payment_method`
--

DROP TABLE IF EXISTS `5kcrm_finance_payment_method`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_finance_payment_method` (
  `method_id` int(11) NOT NULL AUTO_INCREMENT COMMENT '支付方式ID',
  `name` varchar(50) NOT NULL COMMENT '支付方式名称',
  `status` tinyint(1) NOT NULL DEFAULT '1' COMMENT '状态：1启用/0停用',
  `sort` int(11) NOT NULL DEFAULT '0' COMMENT '排序',
  `create_user_id` int(11) NOT NULL DEFAULT '0' COMMENT '创建人ID',
  `create_time` int(11) NOT NULL DEFAULT '0' COMMENT '创建时间',
  `update_time` int(11) NOT NULL DEFAULT '0' COMMENT '更新时间',
  PRIMARY KEY (`method_id`) USING BTREE,
  KEY `idx_status` (`status`) USING BTREE,
  KEY `idx_sort` (`sort`) USING BTREE
) ENGINE=InnoDB AUTO_INCREMENT=9 DEFAULT CHARSET=utf8mb4 ROW_FORMAT=DYNAMIC COMMENT='支付方式';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_finance_plan`
--

DROP TABLE IF EXISTS `5kcrm_finance_plan`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_finance_plan` (
  `plan_id` int(11) NOT NULL AUTO_INCREMENT,
  `direction` varchar(20) NOT NULL COMMENT 'income/expense',
  `customer_id` int(11) NOT NULL DEFAULT '0' COMMENT '客户ID',
  `contract_id` int(11) NOT NULL DEFAULT '0' COMMENT '合同ID',
  `type_id` int(11) NOT NULL DEFAULT '0' COMMENT '类型ID',
  `plan_amount` decimal(18,2) NOT NULL COMMENT '计划金额',
  `plan_date` date DEFAULT NULL COMMENT '计划日期',
  `status` tinyint(1) NOT NULL DEFAULT '0' COMMENT '0未发生 1部分完成 2已完成',
  `remark` varchar(500) NOT NULL DEFAULT '' COMMENT '备注',
  `create_user_id` int(11) NOT NULL DEFAULT '0' COMMENT '创建人',
  `create_time` int(11) NOT NULL COMMENT '创建时间',
  `update_time` int(11) NOT NULL COMMENT '更新时间',
  `business_id` int(11) NOT NULL DEFAULT '0' COMMENT '商机ID',
  `rel_type` varchar(20) NOT NULL DEFAULT 'none' COMMENT '关联类型: none/customer/contract/business',
  PRIMARY KEY (`plan_id`) USING BTREE,
  KEY `idx_finance_plan_type` (`type_id`) USING BTREE,
  KEY `idx_finance_plan_customer` (`customer_id`) USING BTREE,
  KEY `idx_finance_plan_contract` (`contract_id`) USING BTREE,
  KEY `idx_finance_plan_business` (`business_id`) USING BTREE,
  KEY `idx_finance_plan_rel_type` (`rel_type`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 ROW_FORMAT=DYNAMIC COMMENT='收支计划';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_finance_record`
--

DROP TABLE IF EXISTS `5kcrm_finance_record`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_finance_record` (
  `record_id` int(11) NOT NULL AUTO_INCREMENT,
  `direction` varchar(20) NOT NULL COMMENT 'income/expense',
  `customer_id` int(11) NOT NULL DEFAULT '0' COMMENT '客户ID',
  `contract_id` int(11) NOT NULL DEFAULT '0' COMMENT '合同ID',
  `type_id` int(11) NOT NULL DEFAULT '0' COMMENT '类型ID',
  `amount` decimal(18,2) NOT NULL COMMENT '金额',
  `occur_date` date NOT NULL COMMENT '发生日期',
  `handler_user_id` int(11) NOT NULL DEFAULT '0' COMMENT '经办人',
  `payment_method_id` int(11) NOT NULL DEFAULT '0' COMMENT '支付方式ID',
  `remark` varchar(500) NOT NULL DEFAULT '' COMMENT '备注',
  `voucher` varchar(500) NOT NULL DEFAULT '' COMMENT '支付凭证（图片URL或文件路径）',
  `plan_id` int(11) NOT NULL DEFAULT '0' COMMENT '计划ID',
  `create_user_id` int(11) NOT NULL DEFAULT '0' COMMENT '创建人',
  `create_time` int(11) NOT NULL COMMENT '创建时间',
  `update_time` int(11) NOT NULL COMMENT '更新时间',
  `business_id` int(11) NOT NULL DEFAULT '0' COMMENT '商机ID',
  `rel_type` varchar(20) NOT NULL DEFAULT 'none' COMMENT '关联类型: none/customer/contract/business',
  `receipt_type` varchar(16) NOT NULL DEFAULT 'none' COMMENT 'none/contract/customer',
  `receivables_id` int(11) NOT NULL DEFAULT '0' COMMENT '回款ID',
  `register_user_id` int(11) DEFAULT '0' COMMENT '记录人ID',
  PRIMARY KEY (`record_id`) USING BTREE,
  KEY `idx_finance_record_type` (`type_id`) USING BTREE,
  KEY `idx_finance_record_customer` (`customer_id`) USING BTREE,
  KEY `idx_finance_record_contract` (`contract_id`) USING BTREE,
  KEY `idx_finance_record_plan` (`plan_id`) USING BTREE,
  KEY `idx_finance_record_business` (`business_id`) USING BTREE,
  KEY `idx_finance_record_rel_type` (`rel_type`) USING BTREE,
  KEY `idx_payment_method` (`payment_method_id`) USING BTREE,
  KEY `idx_finance_record_receivable` (`receivables_id`,`rel_type`) USING BTREE,
  KEY `idx_finance_record_receipt` (`receipt_type`,`direction`,`contract_id`) USING BTREE
) ENGINE=InnoDB AUTO_INCREMENT=848 DEFAULT CHARSET=utf8mb4 ROW_FORMAT=DYNAMIC COMMENT='收支流水';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_finance_type`
--

DROP TABLE IF EXISTS `5kcrm_finance_type`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_finance_type` (
  `type_id` int(11) NOT NULL AUTO_INCREMENT,
  `direction` varchar(20) NOT NULL COMMENT 'income/expense',
  `parent_id` int(11) NOT NULL DEFAULT '0' COMMENT '父级分类ID，0表示顶级分类',
  `name` varchar(100) NOT NULL COMMENT '类型名称',
  `status` tinyint(1) NOT NULL DEFAULT '1' COMMENT '1启用 0停用',
  `sort` int(11) NOT NULL DEFAULT '0' COMMENT '排序',
  `create_user_id` int(11) NOT NULL DEFAULT '0' COMMENT '创建人',
  `create_time` int(11) NOT NULL COMMENT '创建时间',
  `update_time` int(11) NOT NULL COMMENT '更新时间',
  PRIMARY KEY (`type_id`) USING BTREE,
  KEY `idx_finance_type_parent` (`parent_id`) USING BTREE
) ENGINE=InnoDB AUTO_INCREMENT=72 DEFAULT CHARSET=utf8mb4 ROW_FORMAT=DYNAMIC COMMENT='收支类型';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_hrm_user_det`
--

DROP TABLE IF EXISTS `5kcrm_hrm_user_det`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_hrm_user_det` (
  `userdet_id` int(9) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL COMMENT '员工id',
  `join_time` int(11) NOT NULL DEFAULT '0' COMMENT '入职时间',
  `type` tinyint(2) NOT NULL DEFAULT '0' COMMENT '工作性质：1全职 2兼职 3实习',
  `status` tinyint(2) NOT NULL DEFAULT '0' COMMENT '用户类型：1非系统用户 2系统用户 3待离职 4离职 ',
  `userstatus` tinyint(2) NOT NULL DEFAULT '1' COMMENT '员工状态：1试用 2正式',
  `mobile` varchar(20) NOT NULL DEFAULT '' COMMENT '手机号',
  `sex` varchar(15) NOT NULL DEFAULT '' COMMENT '性别',
  `age` int(3) NOT NULL DEFAULT '0' COMMENT '年龄',
  `job_num` varchar(30) NOT NULL DEFAULT '' COMMENT '工号',
  `idtype` tinyint(2) NOT NULL DEFAULT '0' COMMENT '证件类型',
  `idnum` varchar(30) NOT NULL DEFAULT '' COMMENT '证件号码',
  `birth_time` varchar(30) NOT NULL DEFAULT '' COMMENT '出生日期',
  `nation` varchar(20) NOT NULL DEFAULT '' COMMENT '民族',
  `internship` tinyint(2) NOT NULL DEFAULT '0' COMMENT '试用期（月）',
  `done_time` int(11) NOT NULL DEFAULT '0' COMMENT '转正时间',
  `parroll_id` int(11) NOT NULL DEFAULT '0' COMMENT '工资信息表ID',
  `create_time` int(11) NOT NULL COMMENT '添加时间',
  `update_time` int(11) NOT NULL DEFAULT '0' COMMENT '编辑时间',
  `email` varchar(100) NOT NULL DEFAULT '' COMMENT '邮箱',
  `political` varchar(100) NOT NULL DEFAULT '' COMMENT '政治面貌',
  `location` varchar(255) NOT NULL DEFAULT '' COMMENT '户籍地址',
  `leave_time` int(11) NOT NULL DEFAULT '0' COMMENT '离职时间',
  PRIMARY KEY (`userdet_id`) USING BTREE
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='员工档案表';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_oa_announcement`
--

DROP TABLE IF EXISTS `5kcrm_oa_announcement`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_oa_announcement` (
  `announcement_id` int(11) NOT NULL AUTO_INCREMENT,
  `title` varchar(50) NOT NULL COMMENT '标题',
  `content` text COMMENT '内容',
  `create_user_id` int(10) NOT NULL COMMENT '创建人ID',
  `create_time` int(11) NOT NULL COMMENT '创建时间',
  `update_time` int(11) NOT NULL COMMENT '更新时间',
  `start_time` int(11) NOT NULL COMMENT '开始时间',
  `end_time` int(11) NOT NULL COMMENT '结束时间',
  `structure_ids` varchar(100) NOT NULL DEFAULT '' COMMENT '通知部门',
  `owner_user_ids` varchar(100) NOT NULL DEFAULT '' COMMENT '通知人',
  `read_user_ids` text COMMENT '阅读人',
  `is_read` tinyint(2) NOT NULL DEFAULT '0' COMMENT '1表示已读 0表示未读',
  PRIMARY KEY (`announcement_id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='公告表';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_oa_event`
--

DROP TABLE IF EXISTS `5kcrm_oa_event`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_oa_event` (
  `event_id` int(11) NOT NULL AUTO_INCREMENT,
  `title` varchar(255) NOT NULL COMMENT '日程标题',
  `start_time` int(11) NOT NULL COMMENT '开始时间',
  `end_time` int(11) NOT NULL COMMENT '结束时间',
  `create_user_id` int(10) NOT NULL COMMENT '创建人ID',
  `create_time` int(11) NOT NULL COMMENT '创建时间',
  `update_time` int(11) NOT NULL COMMENT '更新时间',
  `owner_user_ids` varchar(255) NOT NULL DEFAULT '' COMMENT '参与人',
  `schedule_id` int(10) unsigned DEFAULT NULL COMMENT 'admin_oa_schedule表的主键ID',
  PRIMARY KEY (`event_id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='日程表';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_oa_event_notice`
--

DROP TABLE IF EXISTS `5kcrm_oa_event_notice`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_oa_event_notice` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `event_id` int(11) NOT NULL COMMENT '日程ID',
  `noticetype` tinyint(4) unsigned DEFAULT NULL COMMENT '1分 2时 3天',
  `start_time` int(11) NOT NULL COMMENT '开始时间',
  `stop_time` int(11) NOT NULL COMMENT '介绍时间',
  `number` tinyint(4) NOT NULL DEFAULT '0' COMMENT '根据noticetype来决定提前多久提醒',
  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='日程提醒设置表';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_oa_event_relation`
--

DROP TABLE IF EXISTS `5kcrm_oa_event_relation`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_oa_event_relation` (
  `eventrelation_id` int(11) NOT NULL AUTO_INCREMENT COMMENT '日程关联业务表',
  `event_id` int(11) NOT NULL COMMENT '日程ID',
  `customer_ids` varchar(255) NOT NULL DEFAULT '' COMMENT '客户IDs',
  `contacts_ids` varchar(255) NOT NULL DEFAULT '' COMMENT '联系人IDs',
  `business_ids` varchar(255) NOT NULL DEFAULT '' COMMENT '商机IDs',
  `contract_ids` varchar(255) NOT NULL DEFAULT '' COMMENT '合同IDs',
  `status` tinyint(2) DEFAULT '0' COMMENT '状态1可用',
  `create_time` int(11) NOT NULL COMMENT '创建时间',
  PRIMARY KEY (`eventrelation_id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='日程关联业务表';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_oa_examine`
--

DROP TABLE IF EXISTS `5kcrm_oa_examine`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_oa_examine` (
  `examine_id` int(11) NOT NULL AUTO_INCREMENT,
  `category_id` int(11) NOT NULL DEFAULT '1' COMMENT '审批类型',
  `content` varchar(500) NOT NULL DEFAULT '' COMMENT '内容',
  `remark` varchar(500) NOT NULL DEFAULT '' COMMENT '备注',
  `money` decimal(18,2) NOT NULL COMMENT '差旅、报销总金额',
  `start_time` int(11) NOT NULL DEFAULT '0' COMMENT '开始时间',
  `end_time` int(11) NOT NULL DEFAULT '0' COMMENT '结束时间',
  `duration` decimal(10,1) NOT NULL COMMENT '时长',
  `create_user_id` int(10) NOT NULL COMMENT '创建人ID',
  `check_user_id` varchar(200) NOT NULL COMMENT '审批人ID',
  `flow_user_id` varchar(500) NOT NULL DEFAULT '' COMMENT '流程审批人ID',
  `check_status` tinyint(4) NOT NULL DEFAULT '0' COMMENT '状态（0待审、1审批中、2通过、3失败、4撤销）',
  `flow_id` int(11) NOT NULL DEFAULT '0' COMMENT '审批流程ID',
  `order_id` int(10) NOT NULL DEFAULT '0' COMMENT '审批流程排序ID',
  `create_time` int(11) NOT NULL COMMENT '创建时间',
  `update_time` int(11) NOT NULL COMMENT '更新时间',
  `last_user_id` varchar(200) NOT NULL DEFAULT '0' COMMENT '上一审批人',
  PRIMARY KEY (`examine_id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='审批表';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_oa_examine_category`
--

DROP TABLE IF EXISTS `5kcrm_oa_examine_category`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_oa_examine_category` (
  `category_id` int(11) NOT NULL AUTO_INCREMENT,
  `title` varchar(50) NOT NULL COMMENT '名称',
  `remark` varchar(500) NOT NULL DEFAULT '' COMMENT '描述',
  `create_user_id` int(10) NOT NULL COMMENT '创建人ID',
  `status` tinyint(1) NOT NULL DEFAULT '1' COMMENT '1启用，0禁用',
  `is_sys` tinyint(1) NOT NULL DEFAULT '0' COMMENT '1为系统类型，不能删除',
  `user_ids` varchar(500) NOT NULL DEFAULT '' COMMENT '可见范围（员工）',
  `structure_ids` varchar(500) NOT NULL DEFAULT '' COMMENT '可见范围（部门）',
  `create_time` int(11) NOT NULL COMMENT '创建时间',
  `update_time` int(11) NOT NULL COMMENT '更新时间',
  `is_deleted` tinyint(1) NOT NULL DEFAULT '0' COMMENT '1已删除',
  `delete_time` int(11) NOT NULL DEFAULT '0' COMMENT '删除时间',
  `delete_user_id` int(11) NOT NULL DEFAULT '0' COMMENT '删除人ID',
  `flow_id` int(11) NOT NULL DEFAULT '0' COMMENT '审批流ID',
  `icon` varchar(255) NOT NULL COMMENT '类型图标和颜色',
  PRIMARY KEY (`category_id`) USING BTREE
) ENGINE=InnoDB AUTO_INCREMENT=7 DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='审批类型表';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_oa_examine_data`
--

DROP TABLE IF EXISTS `5kcrm_oa_examine_data`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_oa_examine_data` (
  `data_id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `examine_id` int(11) NOT NULL COMMENT '审批ID',
  `field` varchar(30) NOT NULL COMMENT '字段名',
  `value` longtext COMMENT '字段内容',
  PRIMARY KEY (`data_id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='审批数据扩展表';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_oa_examine_file`
--

DROP TABLE IF EXISTS `5kcrm_oa_examine_file`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_oa_examine_file` (
  `r_id` int(11) NOT NULL AUTO_INCREMENT,
  `examine_id` int(11) NOT NULL COMMENT '审批ID',
  `file_id` int(11) NOT NULL COMMENT '附件ID',
  PRIMARY KEY (`r_id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='审批附件关系表';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_oa_examine_order`
--

DROP TABLE IF EXISTS `5kcrm_oa_examine_order`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_oa_examine_order` (
  `order_id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `work_id` int(10) unsigned NOT NULL,
  `user_id` int(10) unsigned NOT NULL,
  `order` int(10) unsigned NOT NULL DEFAULT '1',
  PRIMARY KEY (`order_id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='办公审批流排序表';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_oa_examine_relation`
--

DROP TABLE IF EXISTS `5kcrm_oa_examine_relation`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_oa_examine_relation` (
  `r_id` int(11) NOT NULL AUTO_INCREMENT COMMENT '审批关联业务表',
  `examine_id` int(11) NOT NULL COMMENT '审批ID',
  `customer_ids` varchar(255) NOT NULL DEFAULT '' COMMENT '客户IDs',
  `contacts_ids` varchar(255) NOT NULL DEFAULT '' COMMENT '联系人IDs',
  `business_ids` varchar(255) NOT NULL DEFAULT '' COMMENT '商机IDs',
  `contract_ids` varchar(255) NOT NULL DEFAULT '' COMMENT '合同IDs',
  `status` tinyint(2) NOT NULL DEFAULT '1' COMMENT '状态1可用',
  `create_time` int(11) NOT NULL COMMENT '创建时间',
  PRIMARY KEY (`r_id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='审批关联业务表';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_oa_examine_travel`
--

DROP TABLE IF EXISTS `5kcrm_oa_examine_travel`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_oa_examine_travel` (
  `travel_id` int(11) NOT NULL AUTO_INCREMENT,
  `examine_id` int(11) NOT NULL COMMENT '审批ID',
  `start_address` varchar(100) NOT NULL DEFAULT '' COMMENT '出发地',
  `start_time` int(11) NOT NULL COMMENT '出发时间',
  `end_address` varchar(100) NOT NULL DEFAULT '' COMMENT '目的地',
  `end_time` int(11) NOT NULL COMMENT '到达时间',
  `traffic` decimal(18,2) NOT NULL COMMENT '交通费',
  `stay` decimal(18,2) NOT NULL COMMENT '住宿费',
  `diet` decimal(18,2) NOT NULL COMMENT '餐饮费',
  `other` decimal(18,2) NOT NULL COMMENT '其他费用',
  `money` decimal(18,2) NOT NULL COMMENT '金额',
  `vehicle` varchar(255) NOT NULL DEFAULT '' COMMENT '交通工具',
  `trip` varchar(50) NOT NULL DEFAULT '' COMMENT '单程往返（单程、往返）',
  `duration` decimal(10,1) NOT NULL COMMENT '时长',
  `description` varchar(500) NOT NULL DEFAULT '' COMMENT '备注',
  PRIMARY KEY (`travel_id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='差旅行程表';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_oa_examine_travel_file`
--

DROP TABLE IF EXISTS `5kcrm_oa_examine_travel_file`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_oa_examine_travel_file` (
  `r_id` int(11) NOT NULL AUTO_INCREMENT,
  `travel_id` int(11) NOT NULL COMMENT '差旅id',
  `file_id` int(11) NOT NULL COMMENT '附件ID',
  PRIMARY KEY (`r_id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='差旅附件关系表';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_oa_log`
--

DROP TABLE IF EXISTS `5kcrm_oa_log`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_oa_log` (
  `log_id` int(11) NOT NULL AUTO_INCREMENT,
  `category_id` tinyint(2) NOT NULL DEFAULT '1' COMMENT '日志类型（1日报，2周报，3月报）',
  `title` varchar(50) NOT NULL DEFAULT '' COMMENT '日志标题',
  `content` text COMMENT '日志内容',
  `tomorrow` varchar(1000) NOT NULL DEFAULT '' COMMENT '明日工作内容',
  `question` varchar(1000) NOT NULL DEFAULT '' COMMENT '遇到问题',
  `create_user_id` int(10) NOT NULL COMMENT '创建人ID',
  `create_time` int(11) NOT NULL COMMENT '创建时间',
  `update_time` int(11) NOT NULL COMMENT '更新时间',
  `send_user_ids` varchar(255) NOT NULL DEFAULT '' COMMENT '通知人',
  `send_structure_ids` varchar(255) NOT NULL DEFAULT '' COMMENT '通知部门',
  `read_user_ids` text COMMENT '已读ids',
  `is_relation` tinyint(2) NOT NULL DEFAULT '1' COMMENT '0不关联1关联',
  `save_customer` int(10) NOT NULL DEFAULT '0' COMMENT '每日新增客户数量',
  `save_business` int(10) NOT NULL DEFAULT '0' COMMENT '每日新增商机',
  `save_contract` int(10) NOT NULL DEFAULT '0' COMMENT '每日新增合同',
  `save_receivables` decimal(18,2) NOT NULL COMMENT '每日新增回款',
  `save_activity` int(10) NOT NULL DEFAULT '0' COMMENT '新增跟进记录',
  PRIMARY KEY (`log_id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='工作日志表';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_oa_log_favour`
--

DROP TABLE IF EXISTS `5kcrm_oa_log_favour`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_oa_log_favour` (
  `favour_id` int(11) NOT NULL AUTO_INCREMENT,
  `log_id` int(11) NOT NULL,
  `user_id` int(11) DEFAULT NULL COMMENT '点赞人id',
  `status` tinyint(2) NOT NULL DEFAULT '1' COMMENT '状态 0禁用 1显示',
  PRIMARY KEY (`favour_id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='点赞记录表';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_oa_log_file`
--

DROP TABLE IF EXISTS `5kcrm_oa_log_file`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_oa_log_file` (
  `r_id` int(11) NOT NULL AUTO_INCREMENT,
  `log_id` int(11) NOT NULL COMMENT '日志ID',
  `file_id` int(11) NOT NULL COMMENT '附件ID',
  PRIMARY KEY (`r_id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='日志附件关系表';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_oa_log_relation`
--

DROP TABLE IF EXISTS `5kcrm_oa_log_relation`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_oa_log_relation` (
  `r_id` int(11) NOT NULL AUTO_INCREMENT COMMENT '日志关联业务表',
  `log_id` int(11) NOT NULL COMMENT '日志ID',
  `customer_ids` varchar(255) NOT NULL DEFAULT '' COMMENT '客户IDs',
  `contacts_ids` varchar(255) NOT NULL DEFAULT '' COMMENT '联系人IDs',
  `business_ids` varchar(255) NOT NULL DEFAULT '' COMMENT '商机IDs',
  `contract_ids` varchar(255) NOT NULL DEFAULT '' COMMENT '合同IDs',
  `status` tinyint(2) NOT NULL COMMENT '状态1可用',
  `create_time` int(11) NOT NULL COMMENT '创建时间',
  PRIMARY KEY (`r_id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='日志关联业务表';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_outsource_project`
--

DROP TABLE IF EXISTS `5kcrm_outsource_project`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_outsource_project` (
  `outsource_id` int(11) NOT NULL AUTO_INCREMENT,
  `work_id` int(11) NOT NULL DEFAULT '0' COMMENT '关联项目',
  `delivery_level` varchar(20) NOT NULL DEFAULT '' COMMENT '交付等级 一/二/三/四级',
  `requirement_baseline` text COMMENT '需求基线',
  `scope_change` text COMMENT '范围变更记录',
  `revenue` decimal(12,2) NOT NULL COMMENT '实际到账软件及服务收入',
  `direct_cost` decimal(12,2) NOT NULL COMMENT '直接成本',
  `gross_margin` decimal(12,2) NOT NULL COMMENT '毛利=收入-直接成本',
  `reward_pct` decimal(5,2) NOT NULL DEFAULT '2.00' COMMENT '奖励池比例(%)默认2',
  `expense_pct` decimal(5,2) NOT NULL DEFAULT '3.00' COMMENT '商务费用池比例(%)默认3',
  `reward_pool` decimal(12,2) NOT NULL COMMENT '奖励池金额',
  `expense_pool` decimal(12,2) NOT NULL COMMENT '商务费用池金额',
  `rules_version` varchar(20) NOT NULL DEFAULT 'v1',
  `create_user_id` int(11) NOT NULL DEFAULT '0',
  `create_time` int(11) NOT NULL DEFAULT '0',
  `update_time` int(11) NOT NULL DEFAULT '0',
  PRIMARY KEY (`outsource_id`) USING BTREE,
  KEY `idx_ops_work` (`work_id`) USING BTREE
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='外包项目（P4）';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_payment_tracking`
--

DROP TABLE IF EXISTS `5kcrm_payment_tracking`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_payment_tracking` (
  `payment_id` int(11) NOT NULL AUTO_INCREMENT,
  `project_ref` varchar(100) NOT NULL DEFAULT '',
  `payment_type` varchar(20) NOT NULL DEFAULT '',
  `amount` decimal(12,2) NOT NULL,
  `received_amount` decimal(12,2) NOT NULL,
  `received_time` int(11) NOT NULL DEFAULT '0',
  `confirmed_by` int(11) NOT NULL DEFAULT '0',
  `status` varchar(20) NOT NULL DEFAULT 'pending',
  `create_time` int(11) NOT NULL DEFAULT '0',
  `update_time` int(11) NOT NULL DEFAULT '0',
  PRIMARY KEY (`payment_id`) USING BTREE,
  KEY `idx_pt_project` (`project_ref`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_performance`
--

DROP TABLE IF EXISTS `5kcrm_performance`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_performance` (
  `perf_id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL DEFAULT '0',
  `period` varchar(10) NOT NULL DEFAULT '' COMMENT '季度 如2026Q3',
  `duty_score` decimal(5,2) NOT NULL COMMENT '核心职责(权重40%)',
  `task_score` decimal(5,2) NOT NULL COMMENT '重点任务/项目(权重30%)',
  `quality_score` decimal(5,2) NOT NULL COMMENT '测试与质量(权重20%)',
  `collab_score` decimal(5,2) NOT NULL COMMENT '协作及CRM/飞书记录(权重10%)',
  `weighted_score` decimal(5,2) NOT NULL COMMENT '加权得分',
  `quality_tier` varchar(20) NOT NULL DEFAULT '' COMMENT '质量三档：完成良好/基本完成/需要改进',
  `rating` varchar(20) NOT NULL DEFAULT '' COMMENT '评级：优秀/合格/待改进',
  `rating_factor` decimal(3,2) NOT NULL DEFAULT '1.00' COMMENT '评级系数 1.2/1.0/0.6',
  `reviewer_user_id` int(11) NOT NULL DEFAULT '0',
  `review_time` int(11) NOT NULL DEFAULT '0',
  `review_note` varchar(500) NOT NULL DEFAULT '',
  `status` varchar(20) NOT NULL DEFAULT '待确认',
  `rules_version` varchar(20) NOT NULL DEFAULT 'v1',
  `create_user_id` int(11) NOT NULL DEFAULT '0',
  `create_time` int(11) NOT NULL DEFAULT '0',
  `update_time` int(11) NOT NULL DEFAULT '0',
  PRIMARY KEY (`perf_id`) USING BTREE,
  KEY `idx_perf_user_period` (`user_id`,`period`) USING BTREE
) ENGINE=InnoDB AUTO_INCREMENT=22 DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='季度绩效（P6）';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_performance_adjust_audit`
--

DROP TABLE IF EXISTS `5kcrm_performance_adjust_audit`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_performance_adjust_audit` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `perf_id` int(11) NOT NULL DEFAULT '0',
  `operator_user_id` int(11) NOT NULL DEFAULT '0',
  `action` varchar(20) NOT NULL DEFAULT '',
  `field_name` varchar(50) NOT NULL DEFAULT '',
  `old_value` varchar(200) NOT NULL DEFAULT '',
  `new_value` varchar(200) NOT NULL DEFAULT '',
  `note` varchar(500) NOT NULL DEFAULT '',
  `create_time` int(11) NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`) USING BTREE,
  KEY `idx_audit_perf` (`perf_id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='绩效调整审计';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_performance_fact`
--

DROP TABLE IF EXISTS `5kcrm_performance_fact`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_performance_fact` (
  `fact_id` int(11) NOT NULL AUTO_INCREMENT,
  `perf_id` int(11) NOT NULL DEFAULT '0',
  `user_id` int(11) NOT NULL DEFAULT '0',
  `period` varchar(10) NOT NULL DEFAULT '',
  `dimension` varchar(30) NOT NULL DEFAULT '' COMMENT 'duty/task/quality/collab',
  `direction` varchar(10) NOT NULL DEFAULT '正向',
  `fact_type` varchar(50) NOT NULL DEFAULT '' COMMENT 'project/task/test/ledger/reward/bid/training/etc',
  `title` varchar(200) NOT NULL DEFAULT '',
  `source_type` varchar(50) NOT NULL DEFAULT '',
  `source_id` varchar(100) NOT NULL DEFAULT '',
  `occurred_time` int(11) NOT NULL DEFAULT '0',
  `evidence` varchar(500) NOT NULL DEFAULT '',
  `status` varchar(20) NOT NULL DEFAULT '待审核',
  `submit_user_id` int(11) NOT NULL DEFAULT '0',
  `reviewer_user_id` int(11) NOT NULL DEFAULT '0',
  `review_time` int(11) NOT NULL DEFAULT '0',
  `review_note` varchar(500) NOT NULL DEFAULT '',
  `create_time` int(11) NOT NULL DEFAULT '0',
  `update_time` int(11) NOT NULL DEFAULT '0',
  PRIMARY KEY (`fact_id`) USING BTREE,
  UNIQUE KEY `uk_fact_source` (`source_type`,`source_id`) USING BTREE,
  KEY `idx_fact_perf` (`perf_id`) USING BTREE,
  KEY `idx_fact_user_period` (`user_id`,`period`) USING BTREE
) ENGINE=InnoDB AUTO_INCREMENT=191 DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_policy_approval`
--

DROP TABLE IF EXISTS `5kcrm_policy_approval`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_policy_approval` (
  `approval_id` int(11) NOT NULL AUTO_INCREMENT,
  `approval_type` varchar(30) NOT NULL DEFAULT '',
  `source_ref` varchar(100) NOT NULL DEFAULT '',
  `requested_value` decimal(10,2) NOT NULL,
  `basis_note` varchar(500) NOT NULL DEFAULT '',
  `applicant_user_id` int(11) NOT NULL DEFAULT '0',
  `approver_user_id` int(11) NOT NULL DEFAULT '0',
  `result` varchar(20) NOT NULL DEFAULT 'pending',
  `approve_note` varchar(500) NOT NULL DEFAULT '',
  `approve_time` int(11) NOT NULL DEFAULT '0',
  `create_time` int(11) NOT NULL DEFAULT '0',
  `update_time` int(11) NOT NULL DEFAULT '0',
  PRIMARY KEY (`approval_id`) USING BTREE,
  KEY `idx_pa_type_ref` (`approval_type`,`source_ref`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_responsibility_case`
--

DROP TABLE IF EXISTS `5kcrm_responsibility_case`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_responsibility_case` (
  `case_id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL DEFAULT '0',
  `period` varchar(10) NOT NULL DEFAULT '',
  `title` varchar(200) NOT NULL DEFAULT '',
  `severity` varchar(20) NOT NULL DEFAULT '' COMMENT '严重程度',
  `description` varchar(500) NOT NULL DEFAULT '',
  `status` varchar(20) NOT NULL DEFAULT '认定中' COMMENT '认定中/已认定/已撤销',
  `create_user_id` int(11) NOT NULL DEFAULT '0',
  `create_time` int(11) NOT NULL DEFAULT '0',
  `update_time` int(11) NOT NULL DEFAULT '0',
  PRIMARY KEY (`case_id`) USING BTREE,
  KEY `idx_rcase_user` (`user_id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='责任认定（P6，独立，不自动扣款）';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_reward_batch`
--

DROP TABLE IF EXISTS `5kcrm_reward_batch`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_reward_batch` (
  `batch_id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL DEFAULT '',
  `period` varchar(10) NOT NULL DEFAULT '' COMMENT '结算期 如202607',
  `total_amount` decimal(12,2) NOT NULL,
  `status` varchar(20) NOT NULL DEFAULT '待结算' COMMENT '待结算/已结算',
  `create_user_id` int(11) NOT NULL DEFAULT '0',
  `create_time` int(11) NOT NULL DEFAULT '0',
  PRIMARY KEY (`batch_id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='奖励结算批次（P5）';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_reward_candidate`
--

DROP TABLE IF EXISTS `5kcrm_reward_candidate`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_reward_candidate` (
  `cand_id` int(11) NOT NULL AUTO_INCREMENT,
  `source_type` varchar(30) NOT NULL DEFAULT '' COMMENT '来源：客户成功工程师/驻场服务专员/外包需求沟通/外包方案报价/项目分配等',
  `source_ref` varchar(100) DEFAULT NULL,
  `business_id` int(11) NOT NULL DEFAULT '0',
  `contract_id` int(11) NOT NULL DEFAULT '0',
  `customer_id` int(11) NOT NULL DEFAULT '0',
  `user_id` int(11) NOT NULL DEFAULT '0' COMMENT '候选人',
  `amount` decimal(12,2) NOT NULL COMMENT '建议金额',
  `reason` varchar(500) NOT NULL DEFAULT '',
  `evidence_note` varchar(500) NOT NULL DEFAULT '',
  `rules_version` varchar(20) NOT NULL DEFAULT 'v1',
  `status` varchar(20) NOT NULL DEFAULT '待审核' COMMENT '待审核/已通过/已驳回/已结算/已冲销',
  `reviewer_user_id` int(11) NOT NULL DEFAULT '0',
  `review_time` int(11) NOT NULL DEFAULT '0',
  `review_note` varchar(500) NOT NULL DEFAULT '',
  `batch_id` int(11) NOT NULL DEFAULT '0',
  `create_user_id` int(11) NOT NULL DEFAULT '0',
  `create_time` int(11) NOT NULL DEFAULT '0',
  `occurred_time` int(11) NOT NULL DEFAULT '0',
  `update_time` int(11) NOT NULL DEFAULT '0',
  `rule_id` int(11) NOT NULL DEFAULT '0' COMMENT '关联规则ID',
  `stage_name` varchar(50) NOT NULL DEFAULT '' COMMENT '阶段名称',
  `manual_rule_id` int(11) NOT NULL DEFAULT '0' COMMENT '关联人工奖惩规则ID',
  `update_user_id` int(11) NOT NULL DEFAULT '0' COMMENT '最后修改人ID',
  `issue_status` tinyint(1) NOT NULL DEFAULT '0' COMMENT '发放状态 0未发放 1已发放',
  `issued_time` int(11) NOT NULL DEFAULT '0' COMMENT '发放确认时间',
  `issued_user_id` int(11) NOT NULL DEFAULT '0' COMMENT '发放确认操作人',
  `issue_note` varchar(500) NOT NULL DEFAULT '' COMMENT '发放确认备注',
  PRIMARY KEY (`cand_id`) USING BTREE,
  UNIQUE KEY `uk_source_type_ref` (`source_type`,`source_ref`) USING BTREE,
  KEY `idx_rc_user` (`user_id`) USING BTREE,
  KEY `idx_rc_status` (`status`) USING BTREE
) ENGINE=InnoDB AUTO_INCREMENT=75 DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='奖励候选（P5）';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_reward_candidate_audit`
--

DROP TABLE IF EXISTS `5kcrm_reward_candidate_audit`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_reward_candidate_audit` (
  `audit_id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `cand_id` int(11) NOT NULL DEFAULT '0',
  `operation_type` varchar(50) NOT NULL DEFAULT '',
  `old_data_json` text,
  `new_data_json` text,
  `change_reason` varchar(500) NOT NULL DEFAULT '',
  `operator_user_id` int(11) NOT NULL DEFAULT '0',
  `operator_name` varchar(50) NOT NULL DEFAULT '',
  `operation_time` int(11) NOT NULL DEFAULT '0',
  `request_ip` varchar(50) NOT NULL DEFAULT '',
  `create_time` int(11) NOT NULL DEFAULT '0',
  PRIMARY KEY (`audit_id`) USING BTREE,
  KEY `idx_cand_id` (`cand_id`) USING BTREE,
  KEY `idx_operation_type` (`operation_type`) USING BTREE
) ENGINE=InnoDB AUTO_INCREMENT=53 DEFAULT CHARSET=utf8mb4 ROW_FORMAT=DYNAMIC COMMENT='奖励候选审计日志';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_reward_config`
--

DROP TABLE IF EXISTS `5kcrm_reward_config`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_reward_config` (
  `config_key` varchar(50) NOT NULL,
  `config_value` text,
  `config_desc` varchar(200) NOT NULL DEFAULT '',
  `update_user_id` int(11) NOT NULL DEFAULT '0',
  `update_time` int(11) NOT NULL DEFAULT '0',
  PRIMARY KEY (`config_key`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='奖励/绩效可配置项';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_reward_distribution`
--

DROP TABLE IF EXISTS `5kcrm_reward_distribution`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_reward_distribution` (
  `dist_id` int(11) NOT NULL AUTO_INCREMENT,
  `source_type` varchar(20) NOT NULL DEFAULT '' COMMENT '外包项目/自主签单医院',
  `source_id` int(11) NOT NULL DEFAULT '0',
  `role_name` varchar(50) NOT NULL DEFAULT '' COMMENT '分配角色',
  `percentage` decimal(5,2) NOT NULL COMMENT '分配比例(%)',
  `amount` decimal(12,2) NOT NULL COMMENT '分配金额',
  `create_user_id` int(11) NOT NULL DEFAULT '0',
  `create_time` int(11) NOT NULL DEFAULT '0',
  PRIMARY KEY (`dist_id`) USING BTREE,
  KEY `idx_rd_source` (`source_type`,`source_id`) USING BTREE
) ENGINE=InnoDB AUTO_INCREMENT=16 DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='奖励池分配（P4）';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_reward_manual_rule`
--

DROP TABLE IF EXISTS `5kcrm_reward_manual_rule`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_reward_manual_rule` (
  `manual_rule_id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `rule_code` varchar(50) NOT NULL DEFAULT '' COMMENT '稳定编码',
  `category` varchar(50) NOT NULL DEFAULT '' COMMENT '业务分类',
  `rule_name` varchar(100) NOT NULL DEFAULT '' COMMENT '项目名称',
  `direction` enum('reward','penalty') NOT NULL DEFAULT 'reward' COMMENT '奖励或处罚',
  `amount` decimal(10,2) NOT NULL COMMENT '金额（正数）',
  `calc_mode` varchar(20) NOT NULL DEFAULT 'fixed' COMMENT '计算方式: fixed/range/pool',
  `amount_min` decimal(10,2) NOT NULL COMMENT '区间最小金额',
  `amount_max` decimal(10,2) NOT NULL COMMENT '区间最大金额',
  `pool_pct` decimal(5,2) NOT NULL COMMENT '奖金池比例(%)',
  `description` varchar(500) NOT NULL DEFAULT '' COMMENT '说明',
  `is_enabled` tinyint(1) NOT NULL DEFAULT '1' COMMENT '是否启用',
  `sort_order` int(11) NOT NULL DEFAULT '0' COMMENT '排序',
  `create_user_id` int(11) NOT NULL DEFAULT '0',
  `update_user_id` int(11) NOT NULL DEFAULT '0',
  `create_time` int(11) NOT NULL DEFAULT '0',
  `update_time` int(11) NOT NULL DEFAULT '0',
  PRIMARY KEY (`manual_rule_id`) USING BTREE,
  KEY `idx_direction_enabled` (`direction`,`is_enabled`) USING BTREE
) ENGINE=InnoDB AUTO_INCREMENT=20 DEFAULT CHARSET=utf8mb4 ROW_FORMAT=DYNAMIC COMMENT='人工奖惩项目配置';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_reward_offset`
--

DROP TABLE IF EXISTS `5kcrm_reward_offset`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_reward_offset` (
  `offset_id` int(11) NOT NULL AUTO_INCREMENT,
  `cand_id` int(11) NOT NULL DEFAULT '0',
  `offset_amount` decimal(12,2) NOT NULL COMMENT '冲销金额(正数)',
  `reason` varchar(500) NOT NULL DEFAULT '',
  `create_user_id` int(11) NOT NULL DEFAULT '0',
  `create_time` int(11) NOT NULL DEFAULT '0',
  PRIMARY KEY (`offset_id`) USING BTREE,
  KEY `idx_ro_cand` (`cand_id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='奖励冲销（P5）';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_reward_rule_audit`
--

DROP TABLE IF EXISTS `5kcrm_reward_rule_audit`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_reward_rule_audit` (
  `audit_id` int(11) NOT NULL AUTO_INCREMENT,
  `rule_id` int(11) NOT NULL DEFAULT '0' COMMENT '规则ID',
  `operation_type` varchar(32) NOT NULL DEFAULT '' COMMENT 'create/update/enable/disable/delete/disable_on_delete',
  `old_data_json` text COMMENT '变更前',
  `new_data_json` text COMMENT '变更后',
  `change_reason` varchar(500) NOT NULL DEFAULT '',
  `operator_user_id` int(11) NOT NULL DEFAULT '0',
  `operator_name` varchar(64) NOT NULL DEFAULT '',
  `operation_time` int(11) NOT NULL DEFAULT '0',
  `request_ip` varchar(64) NOT NULL DEFAULT '',
  `create_time` int(11) NOT NULL DEFAULT '0',
  PRIMARY KEY (`audit_id`) USING BTREE,
  KEY `idx_rule_id` (`rule_id`) USING BTREE
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='阶段奖励规则变更审计';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_server_inventory`
--

DROP TABLE IF EXISTS `5kcrm_server_inventory`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_server_inventory` (
  `server_id` int(11) NOT NULL AUTO_INCREMENT,
  `ip_address` varchar(100) NOT NULL,
  `platform` varchar(120) NOT NULL,
  `panel` varchar(40) NOT NULL DEFAULT 'other' COMMENT '1panel|bt|other',
  `expires_on` date NOT NULL,
  `configuration` text NOT NULL,
  `usage_type` varchar(20) NOT NULL COMMENT 'internal|customer|mixed',
  `status` varchar(20) NOT NULL DEFAULT 'active' COMMENT 'active|archived',
  `create_time` int(11) NOT NULL,
  `update_time` int(11) NOT NULL,
  `renewal_account` varchar(190) NOT NULL DEFAULT '',
  `remark` varchar(1000) NOT NULL DEFAULT '',
  PRIMARY KEY (`server_id`) USING BTREE,
  KEY `idx_server_ip` (`ip_address`) USING BTREE,
  KEY `idx_server_expiry` (`status`,`expires_on`) USING BTREE
) ENGINE=InnoDB AUTO_INCREMENT=11 DEFAULT CHARSET=utf8mb4 ROW_FORMAT=DYNAMIC;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_server_inventory_reminder`
--

DROP TABLE IF EXISTS `5kcrm_server_inventory_reminder`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_server_inventory_reminder` (
  `reminder_id` int(11) NOT NULL AUTO_INCREMENT,
  `server_id` int(11) NOT NULL,
  `expires_on` date NOT NULL,
  `task_id` int(11) NOT NULL DEFAULT '0',
  `status` varchar(20) NOT NULL DEFAULT 'pending' COMMENT 'pending|stale',
  `create_time` int(11) NOT NULL,
  `update_time` int(11) NOT NULL,
  PRIMARY KEY (`reminder_id`) USING BTREE,
  UNIQUE KEY `uniq_server_expiry_reminder` (`server_id`,`expires_on`) USING BTREE,
  KEY `idx_server_reminder_status` (`status`,`expires_on`) USING BTREE
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 ROW_FORMAT=DYNAMIC;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_server_inventory_site`
--

DROP TABLE IF EXISTS `5kcrm_server_inventory_site`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_server_inventory_site` (
  `site_id` int(11) NOT NULL AUTO_INCREMENT,
  `server_id` int(11) NOT NULL,
  `name` varchar(190) NOT NULL DEFAULT '',
  `domain` varchar(255) NOT NULL DEFAULT '',
  `customer_id` int(11) NOT NULL DEFAULT '0',
  PRIMARY KEY (`site_id`) USING BTREE,
  KEY `idx_server_site` (`server_id`) USING BTREE,
  KEY `idx_server_domain` (`domain`) USING BTREE,
  KEY `idx_server_customer` (`customer_id`) USING BTREE
) ENGINE=InnoDB AUTO_INCREMENT=32 DEFAULT CHARSET=utf8mb4 ROW_FORMAT=DYNAMIC;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_stage_offset`
--

DROP TABLE IF EXISTS `5kcrm_stage_offset`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_stage_offset` (
  `offset_id` int(11) NOT NULL AUTO_INCREMENT,
  `batch_id` int(11) NOT NULL DEFAULT '0',
  `user_id` int(11) NOT NULL DEFAULT '0',
  `project_ref` varchar(100) NOT NULL DEFAULT '',
  `final_share` decimal(12,2) NOT NULL,
  `offset_total` decimal(12,2) NOT NULL,
  `net_payable` decimal(12,2) NOT NULL,
  `detail_json` text,
  `create_user_id` int(11) NOT NULL DEFAULT '0',
  `create_time` int(11) NOT NULL DEFAULT '0',
  PRIMARY KEY (`offset_id`) USING BTREE,
  UNIQUE KEY `uk_so_batch_user_project` (`batch_id`,`user_id`,`project_ref`) USING BTREE,
  KEY `idx_so_batch_user` (`batch_id`,`user_id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_task`
--

DROP TABLE IF EXISTS `5kcrm_task`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_task` (
  `task_id` int(11) NOT NULL AUTO_INCREMENT COMMENT '任务表',
  `name` varchar(255) NOT NULL COMMENT '任务名称',
  `create_user_id` int(11) NOT NULL COMMENT '创建人ID',
  `main_user_id` int(11) NOT NULL COMMENT '负责人ID',
  `owner_user_id` varchar(255) NOT NULL DEFAULT '' COMMENT '团队成员ID',
  `structure_ids` varchar(255) NOT NULL DEFAULT '' COMMENT '部门IDs',
  `create_time` int(11) NOT NULL COMMENT '新建时间',
  `update_time` int(11) NOT NULL COMMENT '更新时间',
  `status` tinyint(2) NOT NULL DEFAULT '1' COMMENT '完成状态 1正在进行,2延期,5结束',
  `class_id` int(5) NOT NULL DEFAULT '0' COMMENT '分类 要做 在做 待定',
  `lable_id` varchar(255) NOT NULL DEFAULT '' COMMENT '标签 ,号拼接',
  `description` text COMMENT '描述',
  `pid` int(11) DEFAULT '0' COMMENT '上级ID',
  `start_time` int(11) NOT NULL DEFAULT '0' COMMENT '开始时间',
  `stop_time` int(11) NOT NULL DEFAULT '0' COMMENT '结束时间',
  `priority` tinyint(2) NOT NULL DEFAULT '0' COMMENT '优先级 从大到小',
  `work_id` int(11) DEFAULT '0' COMMENT '项目ID',
  `is_top` tinyint(2) DEFAULT '0' COMMENT '工作台展示 0收件箱 1，2，3',
  `is_open` tinyint(2) DEFAULT '1' COMMENT '是否公开',
  `order_id` tinyint(4) NOT NULL DEFAULT '0' COMMENT '排序ID',
  `top_order_id` tinyint(4) NOT NULL DEFAULT '0' COMMENT '我的任务排序ID',
  `is_archive` tinyint(1) NOT NULL DEFAULT '0' COMMENT '1归档',
  `archive_time` int(11) NOT NULL DEFAULT '0' COMMENT '归档时间',
  `ishidden` tinyint(2) DEFAULT '0' COMMENT '是否删除',
  `owner_version` int(11) NOT NULL DEFAULT '0' COMMENT '负责人变更版本（与负责人变更同语句原子递增）',
  `hidden_time` int(11) NOT NULL DEFAULT '0' COMMENT '删除时间',
  PRIMARY KEY (`task_id`) USING BTREE
) ENGINE=InnoDB AUTO_INCREMENT=184 DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='任务表';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_task_due_time_migration`
--

DROP TABLE IF EXISTS `5kcrm_task_due_time_migration`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_task_due_time_migration` (
  `id` int(11) NOT NULL AUTO_INCREMENT COMMENT '主键',
  `batch_id` varchar(40) NOT NULL COMMENT '迁移批次标识（执行时生成，dry-run 不写入）',
  `task_id` int(11) NOT NULL COMMENT '任务ID',
  `old_stop_time` int(11) NOT NULL COMMENT '迁移前截止时间戳',
  `new_stop_time` int(11) NOT NULL COMMENT '迁移后截止时间戳（原日期 17:00:00）',
  `event_action` varchar(32) NOT NULL DEFAULT '' COMMENT '通知事件处置：none=无需 / suppressed_inserted=本批次插入 / suppressed_existing=已有事件',
  `executed_by` varchar(64) NOT NULL DEFAULT '' COMMENT '执行人标识（CLI 用户/备注）',
  `create_time` int(11) NOT NULL DEFAULT '0' COMMENT '执行时间',
  PRIMARY KEY (`id`) USING BTREE,
  UNIQUE KEY `uk_batch_task` (`batch_id`,`task_id`) USING BTREE,
  KEY `idx_task` (`task_id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='任务截止时间17点迁移审计表';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_task_notify_event`
--

DROP TABLE IF EXISTS `5kcrm_task_notify_event`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_task_notify_event` (
  `id` int(11) NOT NULL AUTO_INCREMENT COMMENT '主键',
  `dedup_key` varchar(128) NOT NULL COMMENT '去重键：create:{task_id} / timeout:{task_id}:{stop_time}',
  `event_type` varchar(20) NOT NULL COMMENT '事件类型：create/timeout',
  `task_id` int(11) NOT NULL DEFAULT '0' COMMENT '任务ID',
  `stop_time` int(11) NOT NULL DEFAULT '0' COMMENT '版本戳：超时事件=登记时截止时间；分配事件=登记时 task.update_time 变更版本',
  `operator_user_id` int(11) NOT NULL DEFAULT '0' COMMENT '触发操作人',
  `status` varchar(20) NOT NULL DEFAULT 'pending' COMMENT 'pending/sending/sent/failed/canceled/suppressed',
  `due_time` int(11) NOT NULL DEFAULT '0' COMMENT '应发送时间',
  `retry_count` int(11) NOT NULL DEFAULT '0' COMMENT '已重试次数',
  `next_attempt_time` int(11) NOT NULL DEFAULT '0' COMMENT '下次重试时间',
  `claim_time` int(11) NOT NULL DEFAULT '0' COMMENT '并发领取时间',
  `claim_token` varchar(32) NOT NULL DEFAULT '' COMMENT '并发领取唯一标识，写回校验',
  `sent_user_id` int(11) NOT NULL DEFAULT '0' COMMENT '发送时实际通知的负责人',
  `last_error` varchar(500) NOT NULL DEFAULT '' COMMENT '最近失败原因',
  `sent_time` int(11) NOT NULL DEFAULT '0' COMMENT '实际发送时间',
  `create_time` int(11) NOT NULL DEFAULT '0' COMMENT '创建时间',
  `update_time` int(11) NOT NULL DEFAULT '0' COMMENT '更新时间',
  PRIMARY KEY (`id`) USING BTREE,
  UNIQUE KEY `uk_dedup_key` (`dedup_key`) USING BTREE,
  KEY `idx_status_due` (`status`,`due_time`) USING BTREE,
  KEY `idx_task` (`task_id`) USING BTREE
) ENGINE=InnoDB AUTO_INCREMENT=18 DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='任务钉钉通知事件表';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_task_relation`
--

DROP TABLE IF EXISTS `5kcrm_task_relation`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_task_relation` (
  `r_id` int(11) NOT NULL AUTO_INCREMENT COMMENT '任务关联业务表',
  `task_id` int(11) NOT NULL COMMENT '任务ID',
  `customer_ids` varchar(255) NOT NULL DEFAULT '' COMMENT '客户IDs',
  `contacts_ids` varchar(255) NOT NULL DEFAULT '' COMMENT '联系人IDs',
  `business_ids` varchar(255) NOT NULL DEFAULT '' COMMENT '商机IDs',
  `contract_ids` varchar(255) NOT NULL DEFAULT '' COMMENT '合同IDs',
  `status` tinyint(2) NOT NULL DEFAULT '1' COMMENT '状态1可用',
  `create_time` int(11) NOT NULL COMMENT '创建时间',
  PRIMARY KEY (`r_id`) USING BTREE
) ENGINE=InnoDB AUTO_INCREMENT=187 DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='任务关联业务表';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_task_test_ext`
--

DROP TABLE IF EXISTS `5kcrm_task_test_ext`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_task_test_ext` (
  `ext_id` int(11) NOT NULL AUTO_INCREMENT,
  `task_id` int(11) NOT NULL DEFAULT '0' COMMENT '测试任务ID（关联 5kcrm_task）',
  `source_type` varchar(20) NOT NULL DEFAULT '' COMMENT '来源类型 task/project/version/release',
  `source_id` int(11) NOT NULL DEFAULT '0' COMMENT '来源对象ID',
  `origin_task_id` int(11) NOT NULL DEFAULT '0' COMMENT '原研发任务ID',
  `test_type` varchar(50) NOT NULL DEFAULT '' COMMENT '测试类型',
  `test_scope` varchar(500) NOT NULL DEFAULT '' COMMENT '测试范围',
  `completion_criteria` varchar(500) NOT NULL DEFAULT '' COMMENT '完成标准',
  `tester_user_id` int(11) NOT NULL DEFAULT '0' COMMENT '测试人员',
  `reviewer_user_id` int(11) NOT NULL DEFAULT '0' COMMENT '指定评定人',
  `deadline` int(11) NOT NULL DEFAULT '0' COMMENT '截止时间',
  `is_required` tinyint(1) NOT NULL DEFAULT '1' COMMENT '是否必需测试',
  `submit_status` varchar(20) NOT NULL DEFAULT 'not_submitted' COMMENT '提交状态',
  `review_status` varchar(20) NOT NULL DEFAULT 'pending' COMMENT '评定状态 pending/compliant/non_compliant',
  `current_round` int(11) NOT NULL DEFAULT '0' COMMENT '当前轮次',
  `submit_result` text COMMENT '提交结果',
  `submit_issues` text COMMENT '发现问题',
  `review_user_id` int(11) NOT NULL DEFAULT '0' COMMENT '实际评定人',
  `review_time` int(11) NOT NULL DEFAULT '0' COMMENT '评定时间',
  `return_reason` varchar(500) NOT NULL DEFAULT '' COMMENT '退回原因',
  `return_requirements` varchar(500) NOT NULL DEFAULT '' COMMENT '退回缺失内容',
  `return_deadline` int(11) NOT NULL DEFAULT '0' COMMENT '重新完成期限',
  `idempotency_key` varchar(128) NOT NULL DEFAULT '' COMMENT '幂等键',
  `version` int(11) NOT NULL DEFAULT '1' COMMENT '乐观锁',
  `create_user_id` int(11) NOT NULL DEFAULT '0' COMMENT '发起人',
  `create_time` int(11) NOT NULL DEFAULT '0' COMMENT '创建时间',
  `update_time` int(11) NOT NULL DEFAULT '0' COMMENT '更新时间',
  PRIMARY KEY (`ext_id`) USING BTREE,
  UNIQUE KEY `uk_test_task` (`task_id`) USING BTREE,
  UNIQUE KEY `uk_test_idem` (`idempotency_key`) USING BTREE,
  KEY `idx_test_origin` (`origin_task_id`) USING BTREE,
  KEY `idx_test_source` (`source_type`,`source_id`) USING BTREE
) ENGINE=InnoDB AUTO_INCREMENT=14 DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='测试任务轻量扩展（P0）';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_task_test_history`
--

DROP TABLE IF EXISTS `5kcrm_task_test_history`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_task_test_history` (
  `history_id` int(11) NOT NULL AUTO_INCREMENT,
  `task_id` int(11) NOT NULL DEFAULT '0' COMMENT '测试任务ID',
  `round` int(11) NOT NULL DEFAULT '0' COMMENT '轮次',
  `history_type` varchar(20) NOT NULL DEFAULT '' COMMENT 'submit/review',
  `content` text COMMENT '提交结果或评定意见',
  `issues` text COMMENT '发现问题或退回要求',
  `review_status` varchar(20) NOT NULL DEFAULT '' COMMENT '评定状态（review 行有效）',
  `user_id` int(11) NOT NULL DEFAULT '0' COMMENT '提交人或评定人',
  `create_time` int(11) NOT NULL DEFAULT '0' COMMENT '时间',
  PRIMARY KEY (`history_id`) USING BTREE,
  KEY `idx_hist_task` (`task_id`) USING BTREE
) ENGINE=InnoDB AUTO_INCREMENT=7 DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='测试提交评定历史（P0）';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_task_transition_log`
--

DROP TABLE IF EXISTS `5kcrm_task_transition_log`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_task_transition_log` (
  `log_id` int(11) NOT NULL AUTO_INCREMENT,
  `task_id` int(11) NOT NULL DEFAULT '0' COMMENT '任务ID',
  `action` varchar(40) NOT NULL DEFAULT '' COMMENT '动作名称',
  `from_status` varchar(20) NOT NULL DEFAULT '' COMMENT '原主状态',
  `to_status` varchar(20) NOT NULL DEFAULT '' COMMENT '新主状态',
  `field_changes` text COMMENT '关键字段前后值（JSON 文本）',
  `reason` varchar(500) NOT NULL DEFAULT '' COMMENT '原因',
  `user_id` int(11) NOT NULL DEFAULT '0' COMMENT '操作者',
  `correlation_id` varchar(64) NOT NULL DEFAULT '' COMMENT '幂等/链路标识',
  `create_time` int(11) NOT NULL DEFAULT '0' COMMENT '时间',
  PRIMARY KEY (`log_id`) USING BTREE,
  KEY `idx_trans_task` (`task_id`) USING BTREE
) ENGINE=InnoDB AUTO_INCREMENT=141 DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='任务状态迁移审计（P0）';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_task_workflow`
--

DROP TABLE IF EXISTS `5kcrm_task_workflow`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_task_workflow` (
  `task_id` int(11) NOT NULL COMMENT '任务ID（主键，关联 5kcrm_task）',
  `workflow_version` tinyint(2) NOT NULL DEFAULT '2' COMMENT '工作流版本号',
  `main_status` varchar(20) NOT NULL DEFAULT '' COMMENT '中文主状态',
  `aux_status` varchar(20) NOT NULL DEFAULT '' COMMENT '辅助状态（阻塞/暂缓/取消/重复/无需处理）',
  `aux_reason` varchar(500) NOT NULL DEFAULT '' COMMENT '辅助状态原因',
  `init_w` varchar(5) DEFAULT NULL COMMENT '初始工作量等级 W1-W5',
  `init_r` varchar(5) DEFAULT NULL COMMENT '初始风险等级 R1-R5',
  `init_k` varchar(5) DEFAULT NULL COMMENT '初始专业成熟度 K1-K4',
  `final_w` varchar(5) DEFAULT NULL COMMENT '最终工作量等级',
  `final_r` varchar(5) DEFAULT NULL COMMENT '最终风险等级',
  `final_k` varchar(5) DEFAULT NULL COMMENT '最终专业成熟度',
  `wrk_frozen` tinyint(1) NOT NULL DEFAULT '0' COMMENT 'W/R/K 是否已冻结',
  `acceptance_criteria` text COMMENT '验收标准',
  `acceptance_user_id` int(11) NOT NULL DEFAULT '0' COMMENT '验收人ID',
  `risk_note` varchar(500) NOT NULL DEFAULT '' COMMENT '风险说明',
  `dependency_note` varchar(500) NOT NULL DEFAULT '' COMMENT '外部依赖',
  `professional_confirm` varchar(500) NOT NULL DEFAULT '' COMMENT '专业确认要求和依据',
  `plan_release_version` varchar(50) NOT NULL DEFAULT '' COMMENT '预计发布版本',
  `actual_release_version` varchar(50) NOT NULL DEFAULT '' COMMENT '实际发布版本',
  `need_release` tinyint(1) NOT NULL DEFAULT '1' COMMENT '是否需要发布门禁',
  `need_customer_verify` tinyint(1) NOT NULL DEFAULT '1' COMMENT '是否需要客户验证',
  `release_skip_reason` varchar(500) NOT NULL DEFAULT '' COMMENT '豁免发布/客户验证原因',
  `release_skip_user_id` int(11) NOT NULL DEFAULT '0' COMMENT '豁免操作人',
  `release_skip_time` int(11) NOT NULL DEFAULT '0' COMMENT '豁免时间',
  `version` int(11) NOT NULL DEFAULT '1' COMMENT '乐观锁版本号',
  `create_user_id` int(11) NOT NULL DEFAULT '0' COMMENT '创建人',
  `update_user_id` int(11) NOT NULL DEFAULT '0' COMMENT '更新人',
  `create_time` int(11) NOT NULL DEFAULT '0' COMMENT '创建时间',
  `update_time` int(11) NOT NULL DEFAULT '0' COMMENT '更新时间',
  PRIMARY KEY (`task_id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='任务工作流扩展（P0）';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_task_wrk_log`
--

DROP TABLE IF EXISTS `5kcrm_task_wrk_log`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_task_wrk_log` (
  `wrk_log_id` int(11) NOT NULL AUTO_INCREMENT,
  `task_id` int(11) NOT NULL DEFAULT '0' COMMENT '任务ID',
  `field_name` varchar(20) NOT NULL DEFAULT '' COMMENT '字段（init_w/final_r 等）',
  `old_value` varchar(20) NOT NULL DEFAULT '' COMMENT '原值',
  `new_value` varchar(20) NOT NULL DEFAULT '' COMMENT '新值',
  `reason` varchar(500) NOT NULL DEFAULT '' COMMENT '调整原因',
  `user_id` int(11) NOT NULL DEFAULT '0' COMMENT '调整人',
  `create_time` int(11) NOT NULL DEFAULT '0' COMMENT '调整时间',
  PRIMARY KEY (`wrk_log_id`) USING BTREE,
  KEY `idx_wrk_task` (`task_id`) USING BTREE
) ENGINE=InnoDB AUTO_INCREMENT=163 DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='W/R/K 调整审计（P0）';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_work`
--

DROP TABLE IF EXISTS `5kcrm_work`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_work` (
  `work_id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(50) NOT NULL COMMENT '项目名字',
  `status` tinyint(2) DEFAULT '0' COMMENT '状态 1启用 0归档',
  `create_time` int(11) NOT NULL,
  `create_user_id` int(11) NOT NULL COMMENT '创建人ID',
  `description` text COMMENT '描述',
  `color` varchar(15) NOT NULL DEFAULT '' COMMENT '颜色',
  `is_open` tinyint(2) DEFAULT '0' COMMENT '是否所有人可见 1可见',
  `owner_user_id` varchar(255) NOT NULL DEFAULT '' COMMENT '项目成员',
  `ishidden` tinyint(2) DEFAULT '0' COMMENT '是否删除',
  `archive_time` int(11) NOT NULL DEFAULT '0' COMMENT '归档时间',
  `group_id` tinyint(1) NOT NULL DEFAULT '0' COMMENT '角色组ID',
  `cover_url` varchar(100) NOT NULL COMMENT '封面图片',
  `update_time` int(10) NOT NULL COMMENT '更新时间',
  `is_system_cover` tinyint(1) unsigned NOT NULL DEFAULT '1' COMMENT '是否是系统封面：1是；0不是',
  `is_follow` tinyint(1) unsigned NOT NULL DEFAULT '0' COMMENT '关注：1关注',
  `bonus_pool` decimal(12,2) NOT NULL COMMENT '项目奖金池总额',
  PRIMARY KEY (`work_id`) USING BTREE
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='项目表';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_work_knowledge_link`
--

DROP TABLE IF EXISTS `5kcrm_work_knowledge_link`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_work_knowledge_link` (
  `link_id` int(11) NOT NULL AUTO_INCREMENT,
  `work_id` int(11) NOT NULL DEFAULT '0' COMMENT '项目ID',
  `link_type` varchar(20) NOT NULL DEFAULT '' COMMENT '链接类型：目录/接口/业务规则/开发变更/上线模块/使用指导',
  `title` varchar(200) NOT NULL DEFAULT '' COMMENT '标题',
  `url` varchar(500) NOT NULL DEFAULT '' COMMENT '链接地址',
  `owner_user_id` int(11) NOT NULL DEFAULT '0' COMMENT '维护人ID',
  `completeness_status` varchar(20) NOT NULL DEFAULT '待补充' COMMENT '完整性：完整/待补充/缺失',
  `sort` int(11) NOT NULL DEFAULT '0' COMMENT '排序',
  `create_user_id` int(11) NOT NULL DEFAULT '0',
  `create_time` int(11) NOT NULL DEFAULT '0',
  `update_time` int(11) NOT NULL DEFAULT '0',
  PRIMARY KEY (`link_id`) USING BTREE,
  KEY `idx_klink_work` (`work_id`) USING BTREE,
  KEY `idx_klink_type` (`link_type`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='项目知识链接（P1）';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_work_lable_order`
--

DROP TABLE IF EXISTS `5kcrm_work_lable_order`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_work_lable_order` (
  `order_id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `lable_id` int(10) unsigned NOT NULL COMMENT '标签ID',
  `user_id` int(10) unsigned NOT NULL COMMENT '用户ID',
  `order` int(10) unsigned NOT NULL COMMENT '排序',
  PRIMARY KEY (`order_id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='标签排序表';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_work_member_contribution`
--

DROP TABLE IF EXISTS `5kcrm_work_member_contribution`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_work_member_contribution` (
  `contribution_id` int(11) NOT NULL AUTO_INCREMENT,
  `work_id` int(11) NOT NULL DEFAULT '0' COMMENT '项目ID',
  `user_id` int(11) NOT NULL DEFAULT '0' COMMENT '贡献人ID',
  `contribution_role` varchar(50) NOT NULL DEFAULT '' COMMENT '贡献角色',
  `on_site_days` decimal(6,1) NOT NULL COMMENT '现场人日',
  `start_time` int(11) NOT NULL DEFAULT '0' COMMENT '开始时间',
  `end_time` int(11) NOT NULL DEFAULT '0' COMMENT '结束时间',
  `evidence_note` varchar(500) NOT NULL DEFAULT '' COMMENT '证据/说明',
  `create_user_id` int(11) NOT NULL DEFAULT '0',
  `create_time` int(11) NOT NULL DEFAULT '0',
  `update_time` int(11) NOT NULL DEFAULT '0',
  `status` varchar(16) NOT NULL DEFAULT '草稿' COMMENT '草稿/已确认/已作废',
  `confirm_user_id` int(11) NOT NULL DEFAULT '0' COMMENT '确认人',
  `confirm_time` int(11) NOT NULL DEFAULT '0' COMMENT '确认时间',
  PRIMARY KEY (`contribution_id`) USING BTREE,
  KEY `idx_contrib_work` (`work_id`) USING BTREE,
  KEY `idx_contrib_user` (`user_id`) USING BTREE,
  KEY `idx_contribution_status` (`work_id`,`status`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='项目成员贡献（P1）';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_work_milestone`
--

DROP TABLE IF EXISTS `5kcrm_work_milestone`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_work_milestone` (
  `milestone_id` int(11) NOT NULL AUTO_INCREMENT,
  `work_id` int(11) NOT NULL DEFAULT '0' COMMENT '项目ID',
  `milestone_type` varchar(20) NOT NULL DEFAULT '' COMMENT '里程碑类型：需求确认/开发完成/测试通过/上线交付',
  `name` varchar(100) NOT NULL DEFAULT '' COMMENT '里程碑名称',
  `plan_time` int(11) NOT NULL DEFAULT '0' COMMENT '计划时间',
  `actual_time` int(11) NOT NULL DEFAULT '0' COMMENT '实际时间',
  `status` varchar(20) NOT NULL DEFAULT '未开始' COMMENT '状态：未开始/进行中/已完成/已延期',
  `sort` int(11) NOT NULL DEFAULT '0' COMMENT '排序',
  `evidence_note` varchar(500) NOT NULL DEFAULT '' COMMENT '证据/说明',
  `pool_pct` decimal(5,2) NOT NULL COMMENT '奖金池分配比例(%)',
  `suggested_amount` decimal(10,2) NOT NULL COMMENT '系统建议金额',
  `reward_amount` decimal(10,2) NOT NULL COMMENT '最终确认金额',
  `reward_status` varchar(20) NOT NULL DEFAULT '' COMMENT '奖励状态: pending/approved/settled/skipped',
  `reward_reason` varchar(500) NOT NULL DEFAULT '' COMMENT '奖励说明/调整原因',
  `reward_candidate_id` int(11) NOT NULL DEFAULT '0' COMMENT '关联奖励候选ID',
  `create_user_id` int(11) NOT NULL DEFAULT '0',
  `create_time` int(11) NOT NULL DEFAULT '0',
  `update_time` int(11) NOT NULL DEFAULT '0',
  `responsible_user_id` int(11) NOT NULL DEFAULT '0' COMMENT '里程碑负责人',
  PRIMARY KEY (`milestone_id`) USING BTREE,
  KEY `idx_milestone_work` (`work_id`) USING BTREE,
  KEY `idx_responsible_user_id` (`responsible_user_id`) USING BTREE
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='项目里程碑（P1）';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_work_order`
--

DROP TABLE IF EXISTS `5kcrm_work_order`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_work_order` (
  `order_id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `work_id` int(10) unsigned NOT NULL,
  `user_id` int(10) unsigned NOT NULL,
  `order` int(10) unsigned NOT NULL DEFAULT '1',
  PRIMARY KEY (`order_id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='项目排序表';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_work_profile`
--

DROP TABLE IF EXISTS `5kcrm_work_profile`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_work_profile` (
  `work_id` int(11) NOT NULL COMMENT '项目ID（主键，关联 5kcrm_work）',
  `project_type` varchar(20) NOT NULL DEFAULT '' COMMENT '项目类型：自有产品/外包项目',
  `impl_level` varchar(20) NOT NULL DEFAULT '' COMMENT '实施等级：一级/二级/三级/四级',
  `stability_days` int(11) NOT NULL DEFAULT '0' COMMENT '稳定期（天）',
  `remote_support_hours` decimal(8,1) NOT NULL COMMENT '远程保障时长(小时)',
  `personnel_change` varchar(500) NOT NULL DEFAULT '' COMMENT '人员变化记录',
  `acceptance_result` varchar(20) NOT NULL DEFAULT '' COMMENT '验收结果三档：完成良好/基本完成/需要改进',
  `acceptance_user_id` int(11) NOT NULL DEFAULT '0' COMMENT '验收人ID',
  `acceptance_time` int(11) NOT NULL DEFAULT '0' COMMENT '验收时间',
  `plan_start_time` int(11) NOT NULL DEFAULT '0' COMMENT '计划开始时间',
  `plan_end_time` int(11) NOT NULL DEFAULT '0' COMMENT '计划结束时间',
  `actual_start_time` int(11) NOT NULL DEFAULT '0' COMMENT '实际开始时间',
  `actual_end_time` int(11) NOT NULL DEFAULT '0' COMMENT '实际结束时间',
  `risk_note` varchar(500) NOT NULL DEFAULT '' COMMENT '风险与责任归因',
  `version` int(11) NOT NULL DEFAULT '1' COMMENT '乐观锁版本号',
  `create_user_id` int(11) NOT NULL DEFAULT '0',
  `update_user_id` int(11) NOT NULL DEFAULT '0',
  `create_time` int(11) NOT NULL DEFAULT '0',
  `update_time` int(11) NOT NULL DEFAULT '0',
  PRIMARY KEY (`work_id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='项目实施档案（P1）';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_work_relation`
--

DROP TABLE IF EXISTS `5kcrm_work_relation`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_work_relation` (
  `r_id` int(11) NOT NULL AUTO_INCREMENT COMMENT '日志关联业务表',
  `work_id` int(11) NOT NULL COMMENT '项目ID',
  `customer_ids` varchar(255) NOT NULL DEFAULT '' COMMENT '客户IDs',
  `contacts_ids` varchar(255) NOT NULL DEFAULT '' COMMENT '联系人IDs',
  `business_ids` varchar(255) NOT NULL DEFAULT '' COMMENT '商机IDs',
  `contract_ids` varchar(255) NOT NULL DEFAULT '' COMMENT '合同IDs',
  `status` tinyint(2) NOT NULL DEFAULT '1' COMMENT '状态1可用',
  `create_time` int(11) NOT NULL COMMENT '创建时间',
  PRIMARY KEY (`r_id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='项目关联业务表';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_work_task_class`
--

DROP TABLE IF EXISTS `5kcrm_work_task_class`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_work_task_class` (
  `class_id` int(11) NOT NULL AUTO_INCREMENT COMMENT '任务分类表',
  `name` varchar(50) NOT NULL COMMENT '分类名',
  `create_time` int(11) NOT NULL COMMENT '创建时间',
  `create_user_id` int(11) NOT NULL COMMENT '创建人ID',
  `status` tinyint(2) DEFAULT '0' COMMENT '状态1正常',
  `work_id` int(11) NOT NULL COMMENT '项目ID',
  `order_id` tinyint(4) NOT NULL DEFAULT '0' COMMENT '排序',
  PRIMARY KEY (`class_id`) USING BTREE
) ENGINE=InnoDB AUTO_INCREMENT=20 DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='任务分类表';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_work_task_file`
--

DROP TABLE IF EXISTS `5kcrm_work_task_file`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_work_task_file` (
  `r_id` int(11) NOT NULL AUTO_INCREMENT,
  `file_id` int(11) NOT NULL COMMENT '文件ID',
  `task_id` int(11) NOT NULL COMMENT '任务ID',
  PRIMARY KEY (`r_id`) USING BTREE
) ENGINE=InnoDB AUTO_INCREMENT=7 DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_work_task_lable`
--

DROP TABLE IF EXISTS `5kcrm_work_task_lable`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_work_task_lable` (
  `lable_id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(50) NOT NULL COMMENT '标签名',
  `create_time` int(11) NOT NULL COMMENT '创建时间',
  `create_user_id` int(11) NOT NULL COMMENT '创建人ID',
  `status` tinyint(2) DEFAULT '0' COMMENT '状态',
  `color` varchar(15) NOT NULL DEFAULT '' COMMENT '颜色',
  PRIMARY KEY (`lable_id`) USING BTREE
) ENGINE=InnoDB AUTO_INCREMENT=9 DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='任务标签表';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_work_task_log`
--

DROP TABLE IF EXISTS `5kcrm_work_task_log`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_work_task_log` (
  `log_id` int(11) NOT NULL AUTO_INCREMENT COMMENT '项目日志表',
  `user_id` int(11) NOT NULL COMMENT '操作人ID',
  `content` varchar(255) NOT NULL DEFAULT '' COMMENT '内容',
  `create_time` int(11) NOT NULL COMMENT '创建时间',
  `status` tinyint(2) DEFAULT '0' COMMENT '状态 4删除',
  `task_id` int(11) DEFAULT '0' COMMENT '任务ID',
  `work_id` int(11) DEFAULT '0' COMMENT '项目ID',
  PRIMARY KEY (`log_id`) USING BTREE
) ENGINE=InnoDB AUTO_INCREMENT=435 DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='任务日志表';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `5kcrm_work_user`
--

DROP TABLE IF EXISTS `5kcrm_work_user`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `5kcrm_work_user` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `work_id` int(11) NOT NULL COMMENT '项目ID',
  `user_id` int(11) NOT NULL COMMENT '成员ID',
  `types` tinyint(1) NOT NULL DEFAULT '0' COMMENT '1管理员，0初始权限',
  `group_id` int(11) NOT NULL COMMENT '角色ID',
  PRIMARY KEY (`id`) USING BTREE,
  UNIQUE KEY `uk_work_user_work_user` (`work_id`,`user_id`) USING BTREE
) ENGINE=InnoDB AUTO_INCREMENT=27 DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='项目成员表';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `field_group`
--

DROP TABLE IF EXISTS `field_group`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `field_group` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(64) NOT NULL DEFAULT '' COMMENT 'Group name',
  `types` varchar(64) NOT NULL DEFAULT '' COMMENT 'Associated module',
  `sort` int(11) NOT NULL DEFAULT '0',
  `status` tinyint(1) NOT NULL DEFAULT '1',
  `create_time` int(11) NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`) USING BTREE,
  KEY `idx_group_types` (`types`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='Custom field groups';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `field_option`
--

DROP TABLE IF EXISTS `field_option`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `field_option` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `field_id` int(11) unsigned NOT NULL COMMENT 'fields.id',
  `name` varchar(64) NOT NULL DEFAULT '' COMMENT 'Option label',
  `value` varchar(255) NOT NULL DEFAULT '' COMMENT 'Option value',
  `sort` int(11) NOT NULL DEFAULT '0',
  `create_time` int(11) NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`) USING BTREE,
  KEY `idx_field_option_field` (`field_id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='Custom field options (select/checklist)';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `fields`
--

DROP TABLE IF EXISTS `fields`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `fields` (
  `id` int(11) unsigned NOT NULL AUTO_INCREMENT,
  `types` varchar(64) NOT NULL DEFAULT '' COMMENT 'Module key (crm_customer, finance_record, etc.)',
  `field` varchar(64) NOT NULL DEFAULT '' COMMENT 'Field identifier',
  `name` varchar(64) NOT NULL DEFAULT '' COMMENT 'Display label',
  `form_type` varchar(32) NOT NULL DEFAULT '' COMMENT 'Input type (text, select, etc.)',
  `default_value` varchar(255) DEFAULT NULL COMMENT 'Default value',
  `options` text COMMENT 'Comma/line separated select options (JSON when needed)',
  `is_required` tinyint(1) NOT NULL DEFAULT '0' COMMENT '1=required',
  `is_unique` tinyint(1) NOT NULL DEFAULT '0' COMMENT '1=must be unique',
  `status` tinyint(1) NOT NULL DEFAULT '1' COMMENT '1=enabled',
  `sort` int(11) NOT NULL DEFAULT '0' COMMENT 'Sorting weight',
  `create_time` int(11) NOT NULL DEFAULT '0',
  `update_time` int(11) NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`) USING BTREE,
  UNIQUE KEY `uniq_types_field` (`types`,`field`) USING BTREE,
  KEY `idx_types` (`types`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC COMMENT='Custom field definitions';
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Table structure for table `user_contact_map`
--

DROP TABLE IF EXISTS `user_contact_map`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `user_contact_map` (
  `id` int(11) NOT NULL,
  `crm_user_id` int(11) NOT NULL,
  `ding_user_id` varchar(50) NOT NULL,
  `wx_userid` varchar(50) NOT NULL,
  `updated_at` date NOT NULL,
  `created_at` date NOT NULL,
  PRIMARY KEY (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 ROW_FORMAT=DYNAMIC;
/*!40101 SET character_set_client = @saved_cs_client */;

--
-- Dumping routines for database 'crm'
--
/*!50003 DROP PROCEDURE IF EXISTS `crm_arch_safe_drop` */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_general_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'ONLY_FULL_GROUP_BY,STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION' */ ;
DELIMITER ;;
CREATE DEFINER=`root`@`%` PROCEDURE `crm_arch_safe_drop`()
BEGIN

  DECLARE v_count INT DEFAULT 0;



  

  SET v_count = 0;

  BEGIN

    DECLARE CONTINUE HANDLER FOR SQLEXCEPTION SET v_count = 0;

    SELECT COUNT(*) INTO v_count FROM `5kcrm_lead_raw`;

  END;

  IF v_count > 0 THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'BLOCKED: 5kcrm_lead_raw has data'; END IF;



  

  SET v_count = 0;

  BEGIN

    DECLARE CONTINUE HANDLER FOR SQLEXCEPTION SET v_count = 0;

    SELECT COUNT(*) INTO v_count FROM `5kcrm_lead_raw_batch`;

  END;

  IF v_count > 0 THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'BLOCKED: 5kcrm_lead_raw_batch has data'; END IF;



  

  SET v_count = 0;

  BEGIN

    DECLARE CONTINUE HANDLER FOR SQLEXCEPTION SET v_count = 0;

    SELECT COUNT(*) INTO v_count FROM `5kcrm_lead_dedupe_log`;

  END;

  IF v_count > 0 THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'BLOCKED: 5kcrm_lead_dedupe_log has data'; END IF;



  

  SET v_count = 0;

  BEGIN

    DECLARE CONTINUE HANDLER FOR SQLEXCEPTION SET v_count = 0;

    SELECT COUNT(*) INTO v_count FROM `5kcrm_opportunity`;

  END;

  IF v_count > 0 THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'BLOCKED: 5kcrm_opportunity has data'; END IF;



  

  SET v_count = 0;

  BEGIN

    DECLARE CONTINUE HANDLER FOR SQLEXCEPTION SET v_count = 0;

    SELECT COUNT(*) INTO v_count FROM `5kcrm_opportunity_stage`;

  END;

  IF v_count > 0 THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'BLOCKED: 5kcrm_opportunity_stage has data'; END IF;



  

  DROP TABLE IF EXISTS `5kcrm_lead_dedupe_log`;

  DROP TABLE IF EXISTS `5kcrm_lead_raw`;

  DROP TABLE IF EXISTS `5kcrm_lead_raw_batch`;

  DROP TABLE IF EXISTS `5kcrm_opportunity_stage`;

  DROP TABLE IF EXISTS `5kcrm_opportunity`;

END ;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 DROP PROCEDURE IF EXISTS `crm_arch_test_block` */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_general_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'ONLY_FULL_GROUP_BY,STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION' */ ;
DELIMITER ;;
CREATE DEFINER=`root`@`%` PROCEDURE `crm_arch_test_block`()
BEGIN

  DECLARE v_count INT DEFAULT 0;

  BEGIN

    DECLARE CONTINUE HANDLER FOR SQLEXCEPTION SET v_count = -1;

    SELECT COUNT(*) INTO v_count FROM 5kcrm_lead_raw;

  END;

  SELECT v_count AS result;

  IF v_count > 0 THEN SIGNAL SQLSTATE "45000" SET MESSAGE_TEXT = "BLOCKED: has data"; END IF;

END ;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;

-- Dump completed on 2026-12-29 14:40:38
