<?php
define('WP_USE_THEMES', false);
require '/www/wwwroot/wordpress/wp-load.php';
foreach (['11','123','trip'] as $slug) {
    $t = get_term_by('slug', $slug, 'xj_album');
    if ($t) { wp_delete_term($t->term_id, 'xj_album'); echo "deleted $slug\n"; }
}
foreach (get_terms(['taxonomy'=>'xj_album','hide_empty'=>false]) as $t) {
    echo 'left: ' . $t->name . ' (' . $t->slug . ')' . "\n";
}