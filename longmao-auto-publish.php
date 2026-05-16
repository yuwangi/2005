<?php
/**
 * Plugin Name: Longmao Auto Publish (Custom)
 * Plugin URI: https://github.com/longmao/auto-publish-drafts
 * Description: 龙猫定制：自动定时发布草稿箱的文章，支持设置发布间隔和每日发布数量。已重命名以防止被官方仓库误更新。
 * Version: 1.0.0.longmao
 * Author: Longmao Developer
 * Author URI: https://longmao-test.com
 * License: GPL v2 or later
 * Text Domain: longmao-auto-publish
 * Domain Path: /languages
 */

if (!defined('ABSPATH')) {
    exit; // 防止直接访问
}

// 定义插件常量
define('APD_VERSION', '1.0.0');
define('APD_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('APD_PLUGIN_URL', plugin_dir_url(__FILE__));

class Longmao_Auto_Publish {
    
    private $table_name;
    
    public function __construct() {
        global $wpdb;
        $this->table_name = $wpdb->prefix . 'auto_publish_log';
        
        register_activation_hook(__FILE__, array($this, 'activate'));
        register_deactivation_hook(__FILE__, array($this, 'deactivate'));
        
        add_action('admin_menu', array($this, 'add_admin_menu'));
        add_action('admin_init', array($this, 'register_settings'));
        add_action('apd_check_and_publish', array($this, 'check_and_publish_draft'));
        add_action('wp_ajax_apd_manual_publish', array($this, 'manual_publish'));
        add_filter('plugin_action_links_' . plugin_basename(__FILE__), array($this, 'add_settings_link'));

        // 定义自定义 Cron 频率
        add_filter('cron_schedules', array($this, 'add_custom_cron_schedules'));

        // 修复 Docker 端口映射导致 WP-Cron 无法正确回环请求自身的问题
        add_filter('cron_request', function($cron_request_array) {
            $parsed = parse_url($cron_request_array['url']);
            if (isset($parsed['port']) && $parsed['port'] == '8080') {
                $cron_request_array['url'] = str_replace(':8080', '', $cron_request_array['url']);
                $cron_request_array['url'] = str_replace($parsed['host'], '127.0.0.1', $cron_request_array['url']);
            }
            return $cron_request_array;
        });

        // 确保定时任务已调度 (自愈逻辑)
        if (!wp_next_scheduled('apd_check_and_publish')) {
            wp_schedule_event(time(), 'five_minutes', 'apd_check_and_publish');
        }
    }

    public function add_custom_cron_schedules($schedules) {
        $schedules['five_minutes'] = array('interval' => 300, 'display' => '每5分钟');
        return $schedules;
    }
    
    public function activate() {
        global $wpdb;
        $charset_collate = $wpdb->get_charset_collate();
        $sql = "CREATE TABLE IF NOT EXISTS {$this->table_name} (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            post_id bigint(20) NOT NULL,
            publish_date datetime NOT NULL,
            status varchar(20) NOT NULL,
            PRIMARY KEY  (id),
            KEY post_id (post_id),
            KEY publish_date (publish_date)
        ) $charset_collate;";
        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        dbDelta($sql);
        if (!get_option('apd_interval_minutes')) add_option('apd_interval_minutes', 60);
        if (!get_option('apd_daily_limit')) add_option('apd_daily_limit', 5);
        if (!get_option('apd_enabled')) add_option('apd_enabled', 0);
        if (!wp_next_scheduled('apd_check_and_publish')) {
            wp_schedule_event(time(), 'five_minutes', 'apd_check_and_publish');
        }
    }
    
    public function deactivate() {
        wp_clear_scheduled_hook('apd_check_and_publish');
    }
    
    public function add_admin_menu() {
        add_menu_page('定时发布设置', '定时发布', 'manage_options', 'longmao-auto-publish', array($this, 'settings_page'), 'dashicons-clock', 30);
        add_submenu_page('longmao-auto-publish', '发布日志', '发布日志', 'manage_options', 'longmao-auto-publish-logs', array($this, 'logs_page'));
    }
    
    public function register_settings() {
        register_setting('apd_settings', 'apd_interval_minutes');
        register_setting('apd_settings', 'apd_daily_limit');
        register_setting('apd_settings', 'apd_enabled');
    }
    
    public function add_settings_link($links) {
        $settings_link = '<a href="admin.php?page=longmao-auto-publish">设置</a>';
        array_unshift($links, $settings_link);
        return $links;
    }

    public function settings_page() {
        global $wpdb;
        $draft_count = wp_count_posts()->draft;
        $today_published = $this->get_today_published_count();
        $next_publish_time = $this->get_next_publish_time();
        ?>
        <div class="wrap">
            <h1>Longmao 定时发布草稿</h1>
            <div style="background: #fff; padding: 20px; margin: 20px 0; border-left: 4px solid #2271b1;">
                <h2>当前状态</h2>
                <p><strong>草稿箱文章数量：</strong><?php echo $draft_count; ?> 篇</p>
                <p><strong>今日已发布：</strong><?php echo $today_published; ?> 篇</p>
                <p><strong>下次发布时间：</strong><?php echo $next_publish_time; ?></p>
            </div>
            <form method="post" action="options.php">
                <?php settings_fields('apd_settings'); ?>
                <table class="form-table">
                    <tr><th scope="row">启用自动发布</th><td><label><input type="checkbox" name="apd_enabled" value="1" <?php checked(1, get_option('apd_enabled'), true); ?> /> 启用定时发布功能</label></td></tr>
                    <tr><th scope="row">发布间隔（分钟）</th><td><input type="number" name="apd_interval_minutes" value="<?php echo esc_attr(get_option('apd_interval_minutes', 60)); ?>" min="5" step="5" class="regular-text" /><p class="description">每隔多少分钟发布一篇文章</p></td></tr>
                    <tr><th scope="row">每日发布数量</th><td><input type="number" name="apd_daily_limit" value="<?php echo esc_attr(get_option('apd_daily_limit', 5)); ?>" min="1" class="regular-text" /><p class="description">每天最多发布多少篇文章</p></td></tr>
                </table>
                <?php submit_button('保存设置'); ?>
            </form>
            <hr>
            <h2>手动发布</h2>
            <button type="button" class="button button-primary" id="manual-publish-btn">立即发布一篇</button>
            <span id="publish-result" style="margin-left: 10px;"></span>
            <script>
            jQuery(document).ready(function($) {
                $('#manual-publish-btn').on('click', function() {
                    var btn = $(this);
                    btn.prop('disabled', true).text('发布中...');
                    $.post(ajaxurl, {action: 'apd_manual_publish'}, function(response) {
                        if (response.success) {
                            $('#publish-result').html('<span style="color: green;">✓ ' + response.data + '</span>');
                            setTimeout(function() { location.reload(); }, 1000);
                        } else {
                            $('#publish-result').html('<span style="color: red;">✗ ' + response.data + '</span>');
                            btn.prop('disabled', false).text('立即发布一篇');
                        }
                    });
                });
            });
            </script>
        </div>
        <?php
    }

    public function logs_page() {
        global $wpdb;
        $logs = $wpdb->get_results("SELECT l.*, p.post_title FROM {$this->table_name} l LEFT JOIN {$wpdb->posts} p ON l.post_id = p.ID ORDER BY l.publish_date DESC LIMIT 100");
        ?>
        <div class="wrap">
            <h1>发布日志</h1>
            <table class="wp-list-table widefat fixed striped">
                <thead><tr><th>ID</th><th>文章标题</th><th>发布时间</th><th>状态</th></tr></thead>
                <tbody>
                    <?php if (empty($logs)): ?><tr><td colspan="4">暂无记录</td></tr><?php else: ?>
                    <?php foreach ($logs as $log): ?>
                    <tr><td><?php echo $log->id; ?></td><td><a href="<?php echo get_edit_post_link($log->post_id); ?>"><?php echo esc_html($log->post_title ?: '(无标题)'); ?></a></td><td><?php echo $log->publish_date; ?></td><td><?php echo $log->status == 'success' ? '<span style="color: green;">成功</span>' : '<span style="color: red;">失败</span>'; ?></td></tr>
                    <?php endforeach; ?><?php endif; ?>
                </tbody>
            </table>
        </div>
        <?php
    }

    private function log($message) {
        $log_file = APD_PLUGIN_DIR . 'debug.log';
        $time = current_time('mysql');
        error_log("[$time] $message\n", 3, $log_file);
    }

    public function check_and_publish_draft() {
        $this->log("--- Start check_and_publish_draft ---");

        if (!get_option('apd_enabled')) {
            $this->log("Exit: apd_enabled is false.");
            return;
        }

        $daily_limit = intval(get_option('apd_daily_limit', 5));
        $today_published = $this->get_today_published_count();
        if ($today_published >= $daily_limit) {
            $this->log("Exit: Daily limit reached ($today_published/$daily_limit).");
            return;
        }

        $interval_minutes = intval(get_option('apd_interval_minutes', 60));
        if (!$this->can_publish_now($interval_minutes)) {
            $this->log("Exit: Interval not reached ($interval_minutes min).");
            return;
        }

        $this->log("Conditions met. Proceeding to publish.");
        $this->publish_one_draft();
    }

    private function publish_one_draft() {
        $args = array('post_type' => 'post', 'post_status' => 'draft', 'posts_per_page' => 1, 'orderby' => 'date', 'order' => 'ASC');
        $drafts = get_posts($args);
        if (empty($drafts)) {
            $this->log("Exit: No drafts found.");
            return false;
        }
        $post = $drafts[0];
        $this->log("Found draft ID: {$post->ID} ($post->post_title). Updating to publish.");

        $result = wp_update_post(array('ID' => $post->ID, 'post_status' => 'publish', 'post_date' => current_time('mysql'), 'post_date_gmt' => current_time('mysql', 1)));
        global $wpdb;
        $wpdb->insert($this->table_name, array('post_id' => $post->ID, 'publish_date' => current_time('mysql'), 'status' => $result ? 'success' : 'failed'));
        
        $this->log("Publish result: " . ($result ? "SUCCESS" : "FAILED"));
        return $result;
    }

    private function get_today_published_count() {
        global $wpdb;
        $start = date('Y-m-d 00:00:00'); $end = date('Y-m-d 23:59:59');
        return intval($wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$this->table_name} WHERE publish_date >= %s AND publish_date <= %s AND status = 'success'", $start, $end)));
    }

    private function can_publish_now($interval_minutes) {
        global $wpdb;
        $last = $wpdb->get_var("SELECT publish_date FROM {$this->table_name} WHERE status = 'success' ORDER BY publish_date DESC LIMIT 1");
        if (!$last) return true;
        
        $diff_minutes = (current_time('timestamp') - strtotime($last)) / 60;
        $this->log("Time check: Diff: $diff_minutes, Interval: $interval_minutes");
        return $diff_minutes >= ($interval_minutes - 0.05);
    }

    private function get_next_publish_time() {
        if (!get_option('apd_enabled')) return '未启用';
        global $wpdb;
        if ($this->get_today_published_count() >= intval(get_option('apd_daily_limit', 5))) return '今日已达上限';
        $last = $wpdb->get_var("SELECT publish_date FROM {$this->table_name} WHERE status = 'success' ORDER BY publish_date DESC LIMIT 1");
        if (!$last) return '即将发布';
        $next = strtotime($last) + (intval(get_option('apd_interval_minutes', 60)) * 60);
        return $next <= current_time('timestamp') ? '即将发布' : date('Y-m-d H:i:s', $next);
    }

    public function manual_publish() {
        if (!current_user_can('manage_options')) wp_send_json_error('权限不足');
        $result = $this->publish_one_draft();
        if ($result) wp_send_json_success('发布成功！');
        else wp_send_json_error('没有可用的草稿');
    }
}

new Longmao_Auto_Publish();
