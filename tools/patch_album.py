import io

P = r'D:\博客搭建\site\mobile-shell.php'
s = io.open(P, encoding='utf-8').read()

OLD = "    $current = isset($_GET['album']) ? sanitize_title(wp_unslash($_GET['album'])) : '';"
NEW = """    $current = isset($_GET['album']) ? sanitize_title(wp_unslash($_GET['album'])) : '';
    $current_id = 0;
    if ($current) {
        $cur_term = get_term_by('slug', $current, 'xj_album');
        $current_id = $cur_term ? (int) $cur_term->term_id : 0;
    } else {
        $first = get_terms(['taxonomy' => 'xj_album', 'hide_empty' => false, 'number' => 1]);
        if (!is_wp_error($first) && $first) {
            $current_id = (int) $first[0]->term_id;
        }
    }
    // 上传落点：优先当前相册，否则落默认相册
    $target_id = $current_id;
    if (!$target_id && current_user_can('upload_files')) {
        $def = get_term_by('slug', 'default', 'xj_album');
        if ($def) {
            $target_id = (int) $def->term_id;
        } else {
            $made = wp_insert_term('默认相册', 'xj_album', ['slug' => 'default']);
            if (!is_wp_error($made)) {
                $target_id = (int) $made['term_id'];
            }
        }
    }"""

if OLD in s:
    s = s.replace(OLD, NEW, 1)
    print('term-id logic: OK')
else:
    print('term-id logic: MISS')

OLD2 = "var term=' . wp_json_encode($current) . ';'"
NEW2 = "var term=' . wp_json_encode($target_id) . ';'"
if OLD2 in s:
    s = s.replace(OLD2, NEW2, 1)
    print('target var: OK')
else:
    print('target var: MISS')

io.open(P, 'w', encoding='utf-8', newline='\n').write(s)
print('bytes:', len(s.encode('utf-8')))
