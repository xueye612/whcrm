'use strict'
const merge = require('webpack-merge')
const prodEnv = require('./prod.env')

module.exports = merge(prodEnv, {
  NODE_ENV: '"development"',
  BASE_API: '"/api/"',
  // 调试后端地址：本机启动前端时通过环境变量 CRM_PROXY_TARGET 指定，例如 PowerShell:
  //   $env:CRM_PROXY_TARGET='<后端地址>'; npm run dev   → 开发联调远程后端
  // 未设置时默认走本地（127.0.0.1；不用 localhost，避免 Windows 解析为 IPv6 ::1 而 nginx 仅监听 IPv4 导致代理失败）
  PROXY_TARGET: JSON.stringify(process.env.CRM_PROXY_TARGET || 'http://127.0.0.1')
})
