<?php

namespace app\admin\controller;

use app\admin\logic\NotificationPreviewLogic;
use think\Request;

class NotificationPreview
{
    public function read()
    {
        $request = Request::instance();
        $headers = ['Cache-Control' => 'no-store', 'Referrer-Policy' => 'no-referrer'];
        $error = '预览链接无效或已过期';
        if ($request->method(true) !== 'POST' || !$request->isPost()) {
            return json(['code' => 405, 'error' => $error], 405, $headers + ['Allow' => 'POST']);
        }

        // ThinkPHP debug logging parses form and application/json input before dispatch.
        $contentType = strtolower(trim(explode(';', $request->contentType(), 2)[0]));
        if ($contentType === 'text/plain') {
            $content = $request->getContent();
            if (strlen($content) <= 256) {
                $body = json_decode($content, true);
                try {
                    $preview = (new NotificationPreviewLogic())->read($body['token'] ?? null);
                    if ($preview) {
                        return json(['code' => 200, 'data' => $preview], 200, $headers);
                    }
                } catch (\Exception $e) {
                    return json(['code' => 503, 'error' => '预览服务暂时不可用'], 503, $headers);
                }
            }
        }

        return json(['code' => 404, 'error' => $error], 404, $headers);
    }
}
