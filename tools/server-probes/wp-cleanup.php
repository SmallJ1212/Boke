<?php
define('WP_USE_THEMES', false);
require '/www/wwwroot/wordpress/wp-load.php';
// 1) 删除留言板页面
$board = get_page_by_path('xj-board');
if ($board) { wp_delete_post($board->ID, true); echo "board deleted\n"; }
// 2) 相册页关评论
$album = get_page_by_path('xj-album');
if ($album) {
    wp_update_post(['ID' => $album->ID, 'comment_status' => 'closed', 'ping_status' => 'closed']);
    echo "album comments closed\n";
}
// 3) 建页记录里去掉留言板
$ids = get_option('xj_pages_v1');
if (is_array($ids) && isset($ids['xj-board'])) { unset($ids['xj-board']); update_option('xj_pages_v1', $ids); }
// 4) 删掉测试分类 TC
$t = get_term_by('name', 'TC', 'category');
if ($t) { wp_delete_term($t->term_id, 'category'); echo "test category deleted\n"; }
// 5) 相册页重建一次内容（确保短代码是最新的）
if ($album && strpos($album->post_content, '[xj_album]') === false) {
    wp_update_post(['ID' => $album->ID, 'post_content' => '[xj_album]']);
    echo "album content fixed\n";
}
echo "cleanup done\n";