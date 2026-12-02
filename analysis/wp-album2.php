<?php
define('WP_USE_THEMES', false);
require '/www/wwwroot/wordpress/wp-load.php';
foreach (get_terms(['taxonomy'=>'xj_album','hide_empty'=>false]) as $t) {
    echo $t->term_id . ' | ' . $t->name . ' | slug=' . $t->slug . ' | count=' . $t->count . "\n";
}