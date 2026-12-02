<?php
define('WP_USE_THEMES', false);
require '/www/wwwroot/wordpress/wp-load.php';
global $wpdb;
$rows = $wpdb->get_results("select ID,post_title,post_status,LENGTH(post_content) as len,MOD5 FROM {$wpdb->posts} where post_type='post' and post_status in ('publish','draft') order by ID desc limit 4");
foreach ($rows as $r) {
    $cats = wp_get_post_categories($r->ID, ['fields' => 'names']);
    echo $r->ID . ' | ' . $r->post_status . ' | ' . $r->post_title . ' | content=' . $r->len . ' | cat=' . implode(',', $cats) . "\n";
}