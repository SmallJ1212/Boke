<?php
define('WP_USE_THEMES', false);
require '/www/wwwroot/wordpress/wp-load.php';
global $wpdb;
$rows = $wpdb->get_results("select ID,post_title,post_status,post_date from {$wpdb->posts} where post_type='post' order by ID desc limit 5");
foreach ($rows as $r) {
    echo $r->ID . ' | ' . $r->post_status . ' | ' . $r->post_title . ' | ' . $r->post_date . "\n";
}