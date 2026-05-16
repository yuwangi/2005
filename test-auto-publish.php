<?php
/**
 * WordPress 定时发布插件 - 强制触发脚本
 * 访问此页面将立即强制插件执行一次“检查并发布”逻辑
 */

// 1. 加载 WordPress 环境
define('WP_USE_THEMES', false);
require_once('./wp-load.php');

echo "<html><head><title>定时发布测试</title><meta charset='utf-8'></head><body style='font-family: sans-serif; padding: 20px; line-height: 1.6;'>";
echo "<h2>🚀 定时发布插件 - 强制触发测试</h2>";

// 2. 检查插件类是否存在
if (!class_exists('Longmao_Auto_Publish')) {
    echo "<p style='color: red;'>错误：找不到 Longmao_Auto_Publish 类。请确保插件已启用。</p>";
    exit;
}

// 找到插件实例
global $wp_filter;
$instance = null;

// 通过 hook 寻找实例（因为它是匿名初始化的）
if (isset($wp_filter['apd_check_and_publish'])) {
    foreach ($wp_filter['apd_check_and_publish']->callbacks as $priority => $callbacks) {
        foreach ($callbacks as $callback) {
            if (is_array($callback['function']) && is_a($callback['function'][0], 'Longmao_Auto_Publish')) {
                $instance = $callback['function'][0];
                break 2;
            }
        }
    }
}

if (!$instance) {
    echo "<p style='color: orange;'>提示：无法从 Hook 中自动获取实例，尝试手动初始化临时实例进行检查...</p>";
    $instance = new Longmao_Auto_Publish();
}

echo "<div style='background: #f0f0f0; padding: 15px; border-radius: 5px;'>";
echo "<strong>当前配置状态：</strong><ul>";
echo "<li>启用状态: " . (get_option('apd_enabled') ? "✅ 开启" : "❌ 关闭") . "</li>";
echo "<li>发布间隔: " . get_option('apd_interval_minutes') . " 分钟</li>";
echo "<li>每日上限: " . get_option('apd_daily_limit') . " 篇</li>";
echo "</ul></div>";

echo "<h3>正在触发执行检查...</h3>";

// 强制执行
$instance->check_and_publish_draft();

echo "<p style='color: green;'>✓ 检查函数执行完毕。请查看后台“发布日志”确认是否有文章发布。</p>";
echo "<hr>";
echo "<a href='./wp-admin/admin.php?page=longmao-auto-publish-logs' style='background: #2271b1; color: white; padding: 10px 20px; text-decoration: none; border-radius: 3px;'>进入后台查看日志</a>";
echo "</body></html>";
