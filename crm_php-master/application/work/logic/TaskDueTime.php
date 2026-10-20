<?php
// +----------------------------------------------------------------------
// | Description: 任务截止时间解析与富文本有效性判断（共用）
// | 1) 仅日期输入 YYYY-MM-DD 统一解析为该日 17:00:00（Asia/Shanghai），
// |    即"默认当天 17:00 截止"；清空值表示无截止时间（0）；
// |    明确时间输入（YYYY-MM-DD HH:MM[:SS]）保留原有时分秒；
// |    其他格式一律视为非法（返回 false），由调用方严格拒绝。
// | 2) hasRichTextContent：富文本有效性判断——纯空白、<p><br></p>、
// |    &nbsp; 等不算有效内容；图片等实际内容按编辑器语义判定有效。
// | 3) sanitizeRichText：与台账一致的白名单清洗，保留正常格式，
// |    屏蔽脚本与事件属性（evaluate/workflowRead 兜底取值时使用）。
// +----------------------------------------------------------------------
namespace app\work\logic;

class TaskDueTime
{
    /** 仅日期输入时的默认截止时刻（当日 17:00） */
    const DEFAULT_DUE_HOUR = 17;

    /** 到期前提醒提前量（秒）：截止前 1 小时 */
    const BEFORE_DUE_LEAD = 3600;

    /**
     * 解析截止时间输入。
     *
     * @param mixed $value ''/null/0 → 0（无截止）；'YYYY-MM-DD' → 该日 17:00:00；
     *                     'YYYY-MM-DD HH:MM[:SS]' → 保留时分秒；其他 → false（非法）
     * @return int|false
     */
    public static function parse($value)
    {
        if ($value === null || $value === '' || $value === 0 || $value === '0') {
            return 0;
        }
        if (is_int($value)) {
            return $value > 0 ? $value : 0;
        }
        if (!is_string($value)) {
            return false;
        }
        $s = trim($value);
        if ($s === '') {
            return 0;
        }
        $tz = new \DateTimeZone('Asia/Shanghai');
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $s)) {
            $dt = \DateTime::createFromFormat('Y-m-d H:i:s', $s . ' ' . sprintf('%02d:00:00', self::DEFAULT_DUE_HOUR), $tz);
            // 日期真实性校验：2019-02-30 会被 DateTime 回滚为 03-02
            if (!$dt || $dt->format('Y-m-d') !== $s) {
                return false;
            }
            return $dt->getTimestamp();
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}(:\d{2})?$/', $s)) {
            $full = (substr_count($s, ':') === 1) ? $s . ':00' : $s;
            $dt = \DateTime::createFromFormat('Y-m-d H:i:s', $full, $tz);
            if (!$dt || $dt->format('Y-m-d H:i:s') !== $full) {
                return false;
            }
            return $dt->getTimestamp();
        }
        return false;
    }

    /**
     * 富文本是否包含有效内容（评估任务说明兜底时的有效性判断）。
     * 纯空白、纯 <p><br></p>、&nbsp;、空标签均视为无效；图片/链接等实际内容有效。
     *
     * @param string $html
     * @return bool
     */
    public static function hasRichTextContent($html)
    {
        if ($html === null) {
            return false;
        }
        $content = (string)$html;
        if (trim($content) === '') {
            return false;
        }
        // 有实际图片/媒体即有效（先于剥标签判断）；属性可带引号或不带引号。
        if (preg_match('/<img\b[^>]*\bsrc\s*=\s*(?:["\'][^"\']+["\']|[^\s>]+)/i', $content)) return true;
        // 剥除标签与实体后判断剩余文本
        $text = preg_replace('/<[^>]*>/', '', $content);
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = str_replace(["\xC2\xA0", "\xE2\x80\x8B"], '', $text); // nbsp / zero-width space
        return trim($text) !== '';
    }

    /**
     * 富文本白名单清洗（与 Ledger::sanitizeRichText 同规则）：
     * 保留常用排版标签与图片/链接，剥离脚本容器，删除事件属性与 style，
     * href/src 仅允许安全协议与内嵌图片 data URL。
     *
     * @param string|null $html
     * @return string
     */
    public static function sanitizeRichText($html)
    {
        if ($html === null) {
            return '';
        }
        $content = (string)$html;
        if ($content === '') {
            return '';
        }
        $allowed = '<p><br><strong><b><em><i><u><ul><ol><li><img><a><span><div><h1><h2><h3><h4><h5><h6><blockquote><pre><code>';
        $content = preg_replace('/<(script|style)\b[^>]*>.*?<\/\1\s*>/is', '', $content);
        $content = strip_tags($content, $allowed);
        $content = preg_replace('/\s*on\w+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $content);
        $content = preg_replace('/\s*style\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $content);
        $content = preg_replace_callback('/\s+(href|src)\s*=\s*(?:(["\'])(.*?)\2|([^\s>]+))/i', function ($matches) {
            $attr = strtolower($matches[1]);
            $value = trim(isset($matches[3]) && $matches[3] !== '' ? $matches[3] : ($matches[4] ?? ''));
            $decoded = html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $lower = strtolower($decoded);
            if ($lower === '' || strpos($lower, 'javascript:') === 0 || strpos($lower, 'vbscript:') === 0) {
                return '';
            }
            if (strpos($lower, 'data:') === 0) {
                if (!($attr === 'src' && preg_match('/^data:image\/[a-z0-9.+-]+;base64,[a-z0-9+\/=\s]+$/i', $value))) {
                    return '';
                }
            }
            return ' ' . $attr . '="' . htmlspecialchars($value, ENT_QUOTES, 'UTF-8') . '"';
        }, $content);
        return $content;
    }
}
