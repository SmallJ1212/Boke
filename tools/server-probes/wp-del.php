<?php
define('WP_USE_THEMES', false);
require '/www/wwwroot/wordpress/wp-load.php';
$deleted = [];
foreach ([54, 55] as $id) {
    $p = get_post($id);
    if (!$p) { continue; }
    if (wp_delete_post($id, true)) { $deleted[] = $id; }
}
echo 'deleted=' . implode(',', $deleted) . "\n";
global $wpdb;
$rows = $wpdb->get_results("select ID,post_status,post_title from {$wpdb->posts} where post_type='post' order by ID desc limit 4");
foreach ($rows as $r) { echo $r->ID . ' | ' . $r->post_status . ' | ' . $r->post_title . "\n"; }