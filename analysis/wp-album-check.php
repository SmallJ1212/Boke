<?php
define('WP_USE_THEMES', false);
require '/www/wwwroot/wordpress/wp-load.php';
$terms = get_terms(['taxonomy' => 'xj_album', 'hide_empty' => false]);
foreach ($terms as $t) { echo $t->term_id . ' | ' . $t->name . ' | count=' . $t->count . "\n"; }