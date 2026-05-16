CREATE TABLE IF NOT EXISTS `wp_auto_publish_log` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `post_id` bigint(20) NOT NULL,
  `publish_date` datetime NOT NULL,
  `status` varchar(20) NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `wp_options` (`option_name`, `option_value`, `autoload`) 
VALUES ('apd_enabled', '0', 'yes'), ('apd_interval_minutes', '60', 'yes'), ('apd_daily_limit', '5', 'yes')
ON DUPLICATE KEY UPDATE option_value=VALUES(option_value);
