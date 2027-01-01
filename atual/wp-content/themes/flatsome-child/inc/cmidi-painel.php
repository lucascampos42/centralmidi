<?php
/**
 * Painel /ferramentas-admin/: produtos, conciliação de demos e fotos de artistas.
 */

if (!defined('ABSPATH')) {
    exit;
}

function cmidi_sanitize_classificacao($value) {
    if (class_exists('CentralMidi_DB') && is_callable(array('CentralMidi_DB', 'sanitize_classificacao'))) {
        return call_user_func(array('CentralMidi_DB', 'sanitize_classificacao'), $value);
    }
    $value = strtoupper(trim((string) $value));
    return in_array($value, array('M', 'L', 'RLM'), true) ? $value : '';
}

function cmidi_sync_tabela_classificacao($product_id, $class) {
    if (!class_exists('CentralMidi_DB') || !is_callable(array('CentralMidi_DB', 'table_name'))) return;
    global $wpdb;
    $table = call_user_func(array('CentralMidi_DB', 'table_name'));
    $wpdb->update(
        $table,
        array('classificacao' => $class, 'updated_at' => current_time('mysql')),
        array('product_id' => (int) $product_id),
        array('%s', '%s'),
        array('%d')
    );
    if (is_callable(array('CentralMidi_DB', 'flush_midi_cache'))) {
        CentralMidi_DB::flush_midi_cache();
    }
}

function cmidi_primeiro_termo($term_ids, $taxonomy) {
    if (empty($term_ids)) return null;
    $term = get_term((int)reset($term_ids), $taxonomy);
    return ($term && !is_wp_error($term)) ? $term : null;
}

function cmidi_sync_tabela_colunas($product_id, $colunas) {
    if (!class_exists('CentralMidi_DB') || !is_callable(array('CentralMidi_DB', 'table_name'))) return;
    if (empty($colunas)) return;
    global $wpdb;

    $table = preg_replace('/[^A-Za-z0-9_]/', '', call_user_func(array('CentralMidi_DB', 'table_name')));
    if (!$table) return;

    $sets = array(); $vals = array();
    foreach ($colunas as $col => $val) {
        $col = preg_replace('/[^A-Za-z0-9_]/', '', $col);
        if (!$col) continue;
        $sets[] = "`$col` = %d";
        $vals[] = (int)$val;
    }
    if (empty($sets)) return;

    $vals[] = (int)$product_id;
    $wpdb->query($wpdb->prepare("UPDATE `$table` SET " . implode(', ', $sets) . " WHERE product_id = %d", $vals));

    // A lista de artistas vem de product_cat: mudar termo/coluna invalida o cache.
    if (is_callable(array('CentralMidi_DB', 'flush_midi_cache'))) {
        CentralMidi_DB::flush_midi_cache();
    }
}

function cmidi_mes_ano_do_termo($term) {
    $meses = array('jan' => 1, 'fev' => 2, 'mar' => 3, 'abr' => 4, 'mai' => 5, 'jun' => 6,
                   'jul' => 7, 'ago' => 8, 'set' => 9, 'out' => 10, 'nov' => 11, 'dez' => 12);
    if (!$term) return array(0, 0);

    foreach (array($term->slug, $term->name) as $src) {
        $src = ltrim(trim((string)$src), ',');
        if (preg_match('/^([a-zA-Z]{3,4})[\s\-\/]*(19|20)(\d{2})$/', $src, $m)) {
            $ini = strtolower(substr($m[1], 0, 3));
            if (isset($meses[$ini])) return array($meses[$ini], (int)($m[2] . $m[3]));
        }
    }
    return array(0, 0);
}

function cmidi_sync_artista_meta($product_id, $term) {
    $nome   = ($term && !empty($term->name)) ? $term->name : '';
    $ref_id = 0;
    if ($nome !== '' && class_exists('CentralMidi_DB') && is_callable(array('CentralMidi_DB', 'get_artista_by_nome'))) {
        $reg = call_user_func(array('CentralMidi_DB', 'get_artista_by_nome'), $nome);
        if ($reg && isset($reg->id)) $ref_id = (int)$reg->id;
    }

    // Só a TABELA é a fonte de verdade. Nada de postmeta.
    cmidi_sync_tabela_colunas($product_id, array('artista_id' => $ref_id));
}

function cmidi_sync_genero_meta($product_id, $term) {
    $nome   = ($term && !empty($term->name)) ? $term->name : '';
    $ref_id = 0;
    if ($nome !== '' && class_exists('CentralMidi_DB') && is_callable(array('CentralMidi_DB', 'get_genero_by_nome'))) {
        $reg = call_user_func(array('CentralMidi_DB', 'get_genero_by_nome'), $nome);
        if ($reg && isset($reg->id)) $ref_id = (int)$reg->id;
    }

    cmidi_sync_tabela_colunas($product_id, array('genero_id' => $ref_id));
}

/**
 * Obtém ou cria dinamicamente o termo na taxonomia mes_de_lancamento (ex: 'OUT 2026', slug 'out-2026').
 */
function cmidi_obter_ou_criar_mes_term($mes, $ano) {
    $mes = (int)$mes;
    $ano = (int)$ano;
    if ($mes < 1 || $mes > 12 || $ano < 2000) {
        return null;
    }

    $siglas = array(
        1 => 'JAN', 2 => 'FEV', 3 => 'MAR', 4 => 'ABR',
        5 => 'MAI', 6 => 'JUN', 7 => 'JUL', 8 => 'AGO',
        9 => 'SET', 10 => 'OUT', 11 => 'NOV', 12 => 'DEZ'
    );
    $slugs = array(
        1 => 'jan', 2 => 'fev', 3 => 'mar', 4 => 'abr',
        5 => 'mai', 6 => 'jun', 7 => 'jul', 8 => 'ago',
        9 => 'set', 10 => 'out', 11 => 'nov', 12 => 'dez'
    );

    $name = $siglas[$mes] . ' ' . $ano;
    $slug = $slugs[$mes] . '-' . $ano;

    $term = get_term_by('slug', $slug, 'mes_de_lancamento');
    if (!$term) {
        $term = get_term_by('name', $name, 'mes_de_lancamento');
    }

    if (!$term) {
        $created = wp_insert_term($name, 'mes_de_lancamento', array('slug' => $slug));
        if (!is_wp_error($created) && isset($created['term_id'])) {
            $term = get_term($created['term_id'], 'mes_de_lancamento');
        }
    }

    return ($term && !is_wp_error($term)) ? $term : null;
}

function cmidi_sync_mes_meta($product_id, $term) {
    if (!$term || empty($term->name)) {
        cmidi_sync_tabela_colunas($product_id, array('mes_lancamento' => 0, 'ano_lancamento' => 0));
        return;
    }
    list($mes, $ano) = cmidi_mes_ano_do_termo($term);
    if ($mes <= 0) return; // formato desconhecido: nao apaga o que existe

    cmidi_sync_tabela_colunas($product_id, array('mes_lancamento' => $mes, 'ano_lancamento' => $ano));
}

// A loja só vende MIDI: o tipo entra sozinho em todo produto, venha do painel ou do WordPress.
add_action('save_post_product', 'cmidi_tipo_midi', 20);
function cmidi_tipo_midi($product_id) {
    if (get_post_status($product_id) !== 'auto-draft' && taxonomy_exists('tipo')) {
        wp_set_object_terms($product_id, 'MIDI', 'tipo');
    }
}

add_action('wp_ajax_pa_admin_stats', 'pa_admin_stats');
function pa_admin_stats() {
    check_ajax_referer('pa_admin_nonce', '_wpnonce');
    if (!current_user_can('manage_options')) wp_send_json_error('Acesso negado');

    $stats = get_transient('pa_admin_stats_cache');
    if (false === $stats) {
        global $wpdb;
        $total = (int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type='product' AND post_status='publish'");
        $with_demo = class_exists('CentralMidi_DB') ? CentralMidi_DB::count_products_with_demo() : 0;
        $stats = array('total' => $total, 'withDemo' => $with_demo);
        set_transient('pa_admin_stats_cache', $stats, 300);
    }
    wp_send_json_success(array('results' => array('stats' => $stats)));
}

add_action('wp_ajax_pa_admin_get_taxonomy_terms', 'pa_admin_get_taxonomy_terms');
function pa_admin_get_taxonomy_terms() {
    check_ajax_referer('pa_admin_nonce', '_wpnonce');
    if (!current_user_can('manage_options')) wp_send_json_error('Acesso negado');
    $tax = isset($_POST['taxonomy']) ? sanitize_key($_POST['taxonomy']) : '';
    if (!in_array($tax, array('genero_musical', 'mes_de_lancamento', 'product_cat'))) wp_send_json_error('Taxonomia inválida');
    $terms = get_terms(array('taxonomy' => $tax, 'hide_empty' => false));
    $result = array();
    foreach ($terms as $t) {
        $result[] = array('id' => $t->term_id, 'name' => $t->name, 'slug' => $t->slug);
    }
    wp_send_json_success($result);
}

/** Os filtros da aba Produtos em SQL: a lista e a troca de preço em lote usam os mesmos. */
function cmidi_filtro_da_lista() {
    $search = isset($_POST['search']) ? trim($_POST['search']) : '';

    $search_id = isset($_POST['search_id']) ? (int)$_POST['search_id'] : 0;

    $filtro_genero  = isset($_POST['filtro_genero'])  ? (array)$_POST['filtro_genero'] : array();
    $filtro_mes     = isset($_POST['filtro_mes'])     ? (array)$_POST['filtro_mes'] : array();
    $filtro_artista = isset($_POST['filtro_artista']) ? (array)$_POST['filtro_artista'] : array();
    $filtro_demo    = isset($_POST['filtro_demo'])    ? $_POST['filtro_demo'] : 'all';
    $filtro_demo_search = isset($_POST['filtro_demo_search']) ? trim($_POST['filtro_demo_search']) : '';

    // Normalize: remove empty string values from single-select dropdowns
    $filtro_genero  = array_filter($filtro_genero);
    $filtro_mes     = array_filter($filtro_mes);
    $filtro_artista = array_filter($filtro_artista);

    global $wpdb;

    $join  = "";
    // Inclui as que estão fora da loja: sem isso, desmarcar "Publicada" faria a música sumir do painel.
    $status = array('publish' => "'publish'", 'draft' => "'draft'")[$_POST['filtro_status'] ?? ''] ?? "'publish','draft'";
    $where  = "p.post_type='product' AND p.post_status IN ($status)";

    if ($search_id > 0) {
        $where .= $wpdb->prepare(" AND p.ID = %d", $search_id);
    } else {
        // Get matching IDs from taxonomy filters first (much faster than subqueries)
        $all_tax_filters = array();
        if (!empty($filtro_genero))  $all_tax_filters['genero_musical'] = array_map('intval', $filtro_genero);
        if (!empty($filtro_mes))     $all_tax_filters['mes_de_lancamento'] = array_map('intval', $filtro_mes);
        if (!empty($filtro_artista)) $all_tax_filters['product_cat'] = array_map('intval', $filtro_artista);

        $tax_match_ids = null;
        foreach ($all_tax_filters as $tax => $term_ids) {
            $ids = get_objects_in_term($term_ids, $tax);
            if ($tax_match_ids === null) {
                $tax_match_ids = $ids;
            } else {
                $tax_match_ids = array_intersect($tax_match_ids, $ids);
            }
            if (empty($tax_match_ids)) break;
        }

        if ($tax_match_ids !== null) {
            if (empty($tax_match_ids)) {
                $where .= " AND 1=0";
            } else {
                $where .= " AND p.ID IN (" . implode(',', $tax_match_ids) . ")";
            }
        }

        if ($search) {
            $where .= $wpdb->prepare(" AND p.post_title LIKE %s", '%' . $wpdb->esc_like($search) . '%');
        }

        // O filtro de demo mora no plugin: a chave de postmeta não aparece no child.
        CentralMidi_DB::apply_demo_filter($filtro_demo, $filtro_demo_search, $join, $where);
    }

    return array($join, $where);
}

add_action('wp_ajax_pa_admin_list_products', 'pa_admin_list_products');
function pa_admin_list_products() {
    check_ajax_referer('pa_admin_nonce', '_wpnonce');
    if (!current_user_can('manage_options')) wp_send_json_error('Acesso negado');

    $page   = isset($_POST['page'])   ? max(1, (int)$_POST['page']) : 1;
    $limit  = isset($_POST['limit'])  ? min(100, (int)$_POST['limit']) : 10;
    $offset = ($page - 1) * $limit;
    global $wpdb;
    list($join, $where) = cmidi_filtro_da_lista();

    $total    = (int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->posts} p $join WHERE $where");
    $ordem    = array('nome' => 'p.post_title ASC, ', 'menor' => 'regular_price+0 ASC, ', 'maior' => 'regular_price+0 DESC, ')[$_POST['ordem'] ?? ''] ?? '';
    $products = $wpdb->get_results($wpdb->prepare(
        "SELECT p.ID, p.post_title, p.post_status,
            (SELECT meta_value FROM {$wpdb->postmeta} WHERE post_id=p.ID AND meta_key='_regular_price' ORDER BY meta_id ASC LIMIT 1) as regular_price,
            (SELECT meta_value FROM {$wpdb->postmeta} WHERE post_id=p.ID AND meta_key='_thumbnail_id' ORDER BY meta_id ASC LIMIT 1) as thumb_id
         FROM {$wpdb->posts} p
         $join
         WHERE $where ORDER BY {$ordem}p.ID DESC LIMIT %d OFFSET %d",
        $limit, $offset
    ));

    $results = array();
    if (!empty($products)) {
        $ids      = wp_list_pluck($products, 'ID');
        $ids_flat = implode(',', array_map('intval', $ids));

        // Gênero e mês continuam vindo das taxonomias (o admin filtra por term_id).
        // Os artistas vêm do product_cat, já lidos em lote pela CentralMidi_DB.
        $term_rows = $wpdb->get_results(
            "SELECT tr.object_id, t.term_id, t.name, tt.taxonomy
             FROM {$wpdb->term_relationships} tr
             JOIN {$wpdb->term_taxonomy} tt ON tr.term_taxonomy_id = tt.term_taxonomy_id
             JOIN {$wpdb->terms} t ON tt.term_id = t.term_id
             WHERE tr.object_id IN ($ids_flat)
             AND tt.taxonomy IN ('genero_musical','mes_de_lancamento')"
        );

        $terms_by_post = array();
        foreach ($term_rows as $row) {
            $pid = $row->object_id;
            $tax = $row->taxonomy;
            if (!isset($terms_by_post[$pid])) $terms_by_post[$pid] = array();
            if (!isset($terms_by_post[$pid][$tax])) $terms_by_post[$pid][$tax] = array();
            $terms_by_post[$pid][$tax][] = $row;
        }

        $midi_map = class_exists('CentralMidi_DB') ? CentralMidi_DB::get_midis_by_products($ids) : array();

        foreach ($products as $p) {
            $pid = $p->ID;
            $pt = isset($terms_by_post[$pid]) ? $terms_by_post[$pid] : array();
            $midi = isset($midi_map[$pid]) ? $midi_map[$pid] : array();

            $artistas   = isset($midi['artistas']) ? $midi['artistas'] : array();
            $artista_ids = isset($midi['artista_ids']) ? $midi['artista_ids'] : array();
            $generos    = array();
            $meses      = array();
            $genero_ids = array();
            $mes_ids    = array();

            if (isset($pt['genero_musical'])) {
                foreach ($pt['genero_musical'] as $t) { $generos[] = $t->name; $genero_ids[] = (int)$t->term_id; }
            }
            if (isset($pt['mes_de_lancamento'])) {
                foreach ($pt['mes_de_lancamento'] as $t) { $meses[] = $t->name; $mes_ids[] = (int)$t->term_id; }
            }

            // Artista principal: nome vindo de midis.artista_id (tabela), sem postmeta.
            $artista_principal = isset($midi['artista_nome']) ? $midi['artista_nome'] : '';
            if ($artista_principal !== '' && count($artista_ids) > 1) {
                $idx = array_search($artista_principal, $artistas, true);
                if ($idx !== false && $idx > 0) {
                    $id_principal  = $artista_ids[$idx];
                    $nome_principal = $artistas[$idx];
                    unset($artista_ids[$idx], $artistas[$idx]);
                    array_unshift($artista_ids, $id_principal);
                    array_unshift($artistas, $nome_principal);
                    $artista_ids = array_values($artista_ids);
                    $artistas    = array_values($artistas);
                }
            }

            $url_demo = isset($midi['demo_raw']) ? $midi['demo_raw'] : '';
            $rlm      = isset($midi['classificacao']) ? $midi['classificacao'] : '';
            $thumb    = $p->thumb_id ? wp_get_attachment_image_url($p->thumb_id, array(40, 40)) : '';

            $results[] = array(
                'id'       => $pid,
                'title'    => $p->post_title,
                'artista'  => $artistas,
                'artista_ids' => $artista_ids,
                'generos'  => $generos,
                'meses'    => $meses,
                'genero_ids'  => $genero_ids,
                'mes_ids'     => $mes_ids,
                'preco'    => $p->regular_price ? number_format((float)$p->regular_price, 2, '.', '') : '',
                'url_demo' => $url_demo,
                'publicada' => $p->post_status === 'publish',
                'rlm'      => $rlm,
                'thumb'    => $thumb,
                'edit_url' => admin_url('post.php?post=' . $pid . '&action=edit'),
            );
        }
    }

    wp_send_json_success(array(
        'total'       => $total,
        'page'        => $page,
        'limit'       => $limit,
        'total_pages' => max(1, ceil($total / $limit)),
        'results'     => $results,
    ));
}

add_action('wp_ajax_pa_admin_save_product', 'pa_admin_save_product');
function pa_admin_save_product() {
    check_ajax_referer('pa_admin_nonce', '_wpnonce');
    if (!current_user_can('manage_options')) wp_send_json_error('Acesso negado');

    delete_transient('pa_admin_stats_cache');

    $product_id = isset($_POST['product_id']) ? (int)$_POST['product_id'] : 0;
    if (!$product_id) wp_send_json_error('ID inválido');

    global $wpdb;
    $field = isset($_POST['field']) ? sanitize_key($_POST['field']) : '';
    $value = isset($_POST['value']) ? $_POST['value'] : '';

    switch ($field) {
        case 'url_demo':
            CentralMidi_DB::set_demo_audio($product_id, esc_url_raw($value));
            delete_post_meta($product_id, 'url_demo');
            break;
        case 'rlm':
            $rlm_norm = cmidi_sanitize_classificacao($value);
            delete_post_meta($product_id, 'rlm');
            cmidi_sync_tabela_classificacao($product_id, $rlm_norm);
            break;
        case 'genero_musical':
            $terms = array_map('intval', (array)$value);
            $terms = array_filter($terms);
            wp_set_post_terms($product_id, $terms, 'genero_musical');
            cmidi_sync_genero_meta($product_id, cmidi_primeiro_termo($terms, 'genero_musical'));
            break;
        case 'mes_de_lancamento':
            $terms = array_map('intval', (array)$value);
            $terms = array_filter($terms);
            wp_set_post_terms($product_id, $terms, 'mes_de_lancamento');
            cmidi_sync_mes_meta($product_id, cmidi_primeiro_termo($terms, 'mes_de_lancamento'));
            wp_cache_delete('cmidi_mes_' . $product_id, 'cmidi_terms');
            break;
        case 'product_cat':
            $terms = array_map('intval', (array)$value);
            $terms = array_filter($terms);
            wp_set_post_terms($product_id, $terms, 'product_cat');
            cmidi_sync_artista_meta($product_id, cmidi_primeiro_termo($terms, 'product_cat'));
            break;
        case '_regular_price':
            $price = sanitize_text_field($value); // Valor já deve vir com ponto
            $price = is_numeric($price) ? number_format((float)$price, 2, '.', '') : '';
            update_post_meta($product_id, '_regular_price', $price);
            update_post_meta($product_id, '_price', $price);
            cmidi_copiar_preco(array($product_id));
            if (function_exists('wc_delete_product_transients')) {
                wc_delete_product_transients($product_id);
            }
            break;
        case 'publicada':
            $publicar = $value === '1';
            if (!in_array(get_post_status($product_id), array('publish', 'draft'), true) || get_post_type($product_id) !== 'product') {
                wp_send_json_error('Produto não encontrado');
            }
            $ok = wp_update_post(array('ID' => $product_id, 'post_status' => $publicar ? 'publish' : 'draft'), true);
            if (is_wp_error($ok)) wp_send_json_error($ok->get_error_message());
            cmidi_sync_tabela_colunas($product_id, array('publicado' => (int) $publicar));
            break;
        case 'post_title':
            wp_update_post(array('ID' => $product_id, 'post_title' => sanitize_text_field($value)));
            break;
        default:
            wp_send_json_error('Campo inválido');
    }
    wp_send_json_success(array('message' => 'Salvo'));
}

add_action('wp_ajax_pa_admin_check_duplicates', 'pa_admin_check_duplicates');
add_action('wp_ajax_pa_admin_buscar_artistas', 'pa_admin_buscar_artistas');
add_action('wp_ajax_pa_admin_export_csv', 'pa_admin_export_csv');

function pa_admin_buscar_artistas() {
    check_ajax_referer('pa_admin_nonce', '_wpnonce');
    if (!current_user_can('manage_options')) wp_send_json_error('Acesso negado');

    $termo = isset($_POST['termo']) ? sanitize_text_field(wp_unslash($_POST['termo'])) : '';
    if (mb_strlen($termo) < 2) wp_send_json_success(array());

    $achados = get_terms(array(
        'taxonomy'   => 'product_cat',
        'hide_empty' => false,
        'search'     => str_replace('"', '', $termo),
        'number'     => 50,
        'orderby'    => 'count',
        'order'      => 'DESC',
    ));
    if (is_wp_error($achados)) wp_send_json_success(array());

    $out = array();
    foreach ($achados as $t) {
        $out[] = array('id' => (int)$t->term_id, 'name' => $t->name, 'count' => (int)$t->count);
    }
    wp_send_json_success($out);
}

function pa_admin_export_where($req, &$where, &$join) {
    global $wpdb;
    $join  = '';
    $status = ($req['filtro_status'] ?? '') === 'draft' ? 'draft' : 'publish';
    $where  = "p.post_type='product' AND p.post_status='$status'";

    $search_id = isset($req['search_id']) ? (int)$req['search_id'] : 0;
    if ($search_id > 0) {
        $where .= $wpdb->prepare(" AND p.ID = %d", $search_id);
        return;
    }

    $filtros = array();
    foreach (array('filtro_genero' => 'genero_musical', 'filtro_mes' => 'mes_de_lancamento',
                   'filtro_artista' => 'product_cat') as $k => $tax) {
        $v = isset($req[$k]) ? array_filter((array)$req[$k]) : array();
        if (!empty($v)) $filtros[$tax] = array_map('intval', $v);
    }

    $ids_match = null;
    foreach ($filtros as $tax => $term_ids) {
        $ids = get_objects_in_term($term_ids, $tax);
        $ids_match = ($ids_match === null) ? $ids : array_intersect($ids_match, $ids);
        if (empty($ids_match)) break;
    }
    if ($ids_match !== null) {
        if (empty($ids_match)) {
            $where .= " AND 1=0";
        } else {
            $where .= " AND p.ID IN (" . implode(',', $ids_match) . ")";
        }
    }

    if (!empty($req['search'])) {
        $where .= $wpdb->prepare(" AND p.post_title LIKE %s", '%' . $wpdb->esc_like(trim($req['search'])) . '%');
    }

    $demo = isset($req['filtro_demo']) ? $req['filtro_demo'] : 'all';
    $demo_search = !empty($req['filtro_demo_search']) ? trim($req['filtro_demo_search']) : '';

    CentralMidi_DB::apply_demo_filter($demo, $demo_search, $join, $where);
}

function pa_admin_export_rows($where, $join, $limit, $offset) {
    global $wpdb;

    $products = $wpdb->get_results($wpdb->prepare(
        "SELECT p.ID, p.post_title,
                (SELECT rp.meta_value FROM {$wpdb->postmeta} rp
                  WHERE rp.post_id=p.ID AND rp.meta_key='_regular_price'
                  ORDER BY rp.meta_id DESC LIMIT 1) as regular_price
         FROM {$wpdb->posts} p
         $join
         WHERE $where ORDER BY p.ID DESC LIMIT %d OFFSET %d",
        $limit, $offset
    ));
    if (empty($products)) return array();

    $ids      = wp_list_pluck($products, 'ID');
    $ids_flat = implode(',', array_map('intval', $ids));

    $term_rows = $wpdb->get_results(
        "SELECT tr.object_id, t.name, tt.taxonomy
         FROM {$wpdb->term_relationships} tr
         JOIN {$wpdb->term_taxonomy} tt ON tr.term_taxonomy_id = tt.term_taxonomy_id
         JOIN {$wpdb->terms} t ON tt.term_id = t.term_id
         WHERE tr.object_id IN ($ids_flat)
         AND tt.taxonomy IN ('genero_musical','mes_de_lancamento','tipo')"
    );
    $terms_by_post = array();
    foreach ($term_rows as $row) {
        if (!isset($terms_by_post[$row->object_id])) $terms_by_post[$row->object_id] = array();
        if (!isset($terms_by_post[$row->object_id][$row->taxonomy])) $terms_by_post[$row->object_id][$row->taxonomy] = array();
        $terms_by_post[$row->object_id][$row->taxonomy][] = $row->name;
    }

    $midi_map = class_exists('CentralMidi_DB') ? CentralMidi_DB::get_midis_by_products($ids) : array();

    $linhas = array();
    foreach ($products as $p) {
        $pid = $p->ID;
        $pt  = isset($terms_by_post[$pid]) ? $terms_by_post[$pid] : array();
        $midi = isset($midi_map[$pid]) ? $midi_map[$pid] : array();
        $linhas[] = array(
            $pid,
            isset($midi['artistas'])        ? implode(', ', $midi['artistas'])        : '',
            $p->post_title,
            isset($midi['classificacao'])   ? $midi['classificacao']                : '',
            isset($pt['tipo'])              ? implode(', ', $pt['tipo'])              : '',
            $p->regular_price ? number_format((float)$p->regular_price, 2, '.', '') : '',
            isset($pt['genero_musical'])    ? implode(', ', $pt['genero_musical'])    : '',
            isset($pt['mes_de_lancamento']) ? implode(', ', $pt['mes_de_lancamento']) : '',
            isset($midi['demo_raw'])        ? $midi['demo_raw']                      : '',
        );
    }
    return $linhas;
}

function pa_admin_export_csv() {
    check_ajax_referer('pa_admin_nonce', '_wpnonce');
    if (!current_user_can('manage_options')) wp_send_json_error('Acesso negado');

    global $wpdb;
    $where = ''; $join = '';
    pa_admin_export_where($_POST, $where, $join);
    $total = (int)$wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->posts} p $join WHERE $where");

    while (ob_get_level() > 0) ob_end_clean();
    nocache_headers();
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="centralmidi-produtos.csv"');

    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, array('ID', 'Artista', 'Musica', 'Classificacao', 'Tipo', 'Preco', 'Genero', 'Mes', 'URL Demo'), ';', '"', '\\');

    $fatia = 2000;
    for ($offset = 0; $offset < $total; $offset += $fatia) {
        $linhas = pa_admin_export_rows($where, $join, $fatia, $offset);
        if (empty($linhas)) break;
        foreach ($linhas as $l) {
            fputcsv($out, $l, ';', '"', '\\');
        }
        flush();
    }
    fclose($out);
    exit;
}
function pa_admin_check_duplicates() {
    check_ajax_referer('pa_admin_nonce', '_wpnonce');
    if (!current_user_can('manage_options')) wp_send_json_error('Acesso negado');

    global $wpdb;

    $duplicates = array();

    // 1. Produtos com mesmo título
    $titulos = $wpdb->get_results(
        "SELECT p.ID, p.post_title
         FROM {$wpdb->posts} p
         JOIN (
             SELECT post_title
             FROM {$wpdb->posts}
             WHERE post_type='product' AND post_status='publish'
             GROUP BY post_title
             HAVING COUNT(*) > 1
         ) dup ON p.post_title = dup.post_title
         WHERE p.post_type='product' AND p.post_status='publish'
         ORDER BY p.post_title, p.ID"
    );
    foreach ((array)$titulos as $t) {
        $duplicates[] = array(
            'tipo'  => 'Título',
            'valor' => $t->post_title,
            'id'    => (int)$t->ID,
            'nome'  => $t->post_title,
            'url_demo' => '',
        );
    }

    // 2. Produtos com mesma URL de demo (leitura de postmeta isolada no plugin)
    $urls = class_exists('CentralMidi_DB') ? CentralMidi_DB::get_duplicated_demo_urls() : array();
    foreach ((array)$urls as $u) {
        $duplicates[] = array(
            'tipo'  => 'URL Demo',
            'valor' => $u->meta_value,
            'id'    => (int)$u->post_id,
            'nome'  => $u->post_title,
            'url_demo' => $u->meta_value,
        );
    }

    wp_send_json_success($duplicates);
}

add_shortcode('admin_tools', function() {
    if (!current_user_can('manage_options')) return '<p>Acesso restrito.</p>';
    $ajax_url = admin_url('admin-ajax.php');
    $nonce = wp_create_nonce('pa_admin_nonce');
    ob_start();
    include get_stylesheet_directory() . '/page-admin-tools.php';
    return ob_get_clean();
});

// =========================================================================
// AJAX ACTIONS: CONCILIAÇÃO & AUDITORIA DE DEMOS (FERRAMENTAS ADMIN)
// =========================================================================

add_action('wp_ajax_cm_admin_audit_demos', 'cm_admin_audit_demos_ajax');
function cm_admin_audit_demos_ajax() {
    check_ajax_referer('pa_admin_nonce', '_wpnonce');
    if (!current_user_can('manage_options')) {
        wp_send_json_error('Acesso não autorizado');
    }

    if (!class_exists('CentralMidi_DB')) {
        wp_send_json_error('Classe CentralMidi_DB não encontrada');
    }

    // Aumenta limites para evitar timeout em servidores de produção
    if (function_exists('set_time_limit')) {
        @set_time_limit(300);
    }
    if (function_exists('wp_raise_memory_limit')) {
        wp_raise_memory_limit('admin');
    } else {
        @ini_set('memory_limit', '512M');
    }

    try {
        // Garante schema atualizado
        CentralMidi_DB::maybe_upgrade();

        $audit = CentralMidi_DB::audit_demos();
        // Guarda em transient por 30 minutos para permitir correções sem re-scanear imediatamente
        set_transient('cm_last_demo_audit', $audit, 1800);

        wp_send_json_success($audit);
    } catch (\Throwable $e) {
        wp_send_json_error('Erro na auditoria: ' . $e->getMessage());
    }
}

add_action('wp_ajax_cm_admin_apply_demo_fixes', 'cm_admin_apply_demo_fixes_ajax');
function cm_admin_apply_demo_fixes_ajax() {
    check_ajax_referer('pa_admin_nonce', '_wpnonce');
    if (!current_user_can('manage_options')) {
        wp_send_json_error('Acesso não autorizado');
    }

    $audit = get_transient('cm_last_demo_audit');
    
    // Suporta tanto correção individual (passando id e suggested via POST) quanto em lote
    $single_id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
    $single_sug = isset($_POST['suggested']) ? sanitize_text_field($_POST['suggested']) : '';

    if ($single_id > 0 && !empty($single_sug)) {
        $applied = CentralMidi_DB::apply_demo_fixes(array(
            array('id' => $single_id, 'suggested' => $single_sug)
        ));
        wp_send_json_success(array(
            'applied' => $applied,
            'message' => "Vínculo corrigido com sucesso!",
        ));
    }

    if (!$audit || empty($audit['fixable'])) {
        wp_send_json_error('Nenhuma auditoria recente encontrada para aplicar correções.');
    }

    $applied = CentralMidi_DB::apply_demo_fixes($audit['fixable']);
    delete_transient('cm_last_demo_audit');

    wp_send_json_success(array(
        'applied' => $applied,
        'message' => "Foram corrigidos {$applied} vínculos com sucesso no banco de dados!",
    ));
}

add_action('wp_ajax_cm_admin_buscar_fotos_artistas', 'cm_admin_buscar_fotos_artistas_ajax');
function cm_admin_buscar_fotos_artistas_ajax() {
    check_ajax_referer('pa_admin_nonce', '_wpnonce');
    if (!current_user_can('manage_options')) {
        wp_send_json_error('Acesso não autorizado');
    }

    global $wpdb;
    $termo = isset($_POST['termo']) ? sanitize_text_field(wp_unslash($_POST['termo'])) : '';
    $rows  = $wpdb->get_results($wpdb->prepare(
        'SELECT id, nome, foto_id FROM ' . CentralMidi_DB::artistas_table_name() . ' WHERE nome LIKE %s ORDER BY CHAR_LENGTH(nome), nome LIMIT 50',
        '%' . $wpdb->esc_like($termo) . '%'
    ));

    $out = array();
    foreach ($rows as $r) {
        $out[] = array(
            'id'   => (int) $r->id,
            'nome' => $r->nome,
            'foto' => $r->foto_id ? (string) wp_get_attachment_image_url((int) $r->foto_id, 'thumbnail') : '',
        );
    }
    wp_send_json_success($out);
}

add_action('wp_ajax_cm_admin_salvar_foto_artista', 'cm_admin_salvar_foto_artista_ajax');
function cm_admin_salvar_foto_artista_ajax() {
    check_ajax_referer('pa_admin_nonce', '_wpnonce');
    if (!current_user_can('manage_options')) {
        wp_send_json_error('Acesso não autorizado');
    }

    $artista = CentralMidi_DB::get_artista(isset($_POST['id']) ? absint($_POST['id']) : 0);
    if (!$artista) {
        wp_send_json_error('Artista não encontrado.');
    }

    $foto_id = 0;
    if (empty($_POST['remover'])) {
        if (empty($_FILES['foto'])) {
            wp_send_json_error('Nenhuma imagem enviada.');
        }
        $foto_id = media_handle_upload('foto', 0, array('post_title' => $artista->nome), array(
            'test_form' => false,
            'mimes'     => array('jpg|jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'),
        ));
        if (is_wp_error($foto_id)) {
            wp_send_json_error($foto_id->get_error_message());
        }
    }

    if (!CentralMidi_DB::update_artista($artista->id, $artista->nome, $foto_id)) {
        if ($foto_id) {
            wp_delete_attachment($foto_id, true);
        }
        wp_send_json_error('Não foi possível salvar a foto do artista.');
    }

    wp_send_json_success(array('foto' => $foto_id ? (string) wp_get_attachment_image_url($foto_id, 'thumbnail') : ''));
}

add_action('wp_ajax_cm_admin_swap_demo', 'cm_admin_swap_demo_ajax');
function cm_admin_swap_demo_ajax() {
    check_ajax_referer('pa_admin_nonce', '_wpnonce');
    if (!current_user_can('manage_options')) {
        wp_send_json_error('Acesso não autorizado');
    }

    // Sem sanitize_text_field: ele altera nomes com %; swap_demo valida o caminho com realpath.
    $atual = isset($_POST['atual']) ? (string) wp_unslash($_POST['atual']) : '';
    $nova  = isset($_POST['nova']) ? (string) wp_unslash($_POST['nova']) : '';

    $res = CentralMidi_DB::swap_demo($atual, $nova);
    if (is_wp_error($res)) {
        wp_send_json_error($res->get_error_message());
    }
    wp_send_json_success(array('message' => 'Demo trocada com sucesso!'));
}

add_action('wp_ajax_cm_admin_excluir_demo', 'cm_admin_excluir_demo_ajax');
function cm_admin_excluir_demo_ajax() {
    check_ajax_referer('pa_admin_nonce', '_wpnonce');
    if (!current_user_can('manage_options')) {
        wp_send_json_error('Acesso não autorizado');
    }

    // Sem sanitize_text_field: ele altera nomes com %; o método valida o caminho com realpath.
    $res = CentralMidi_DB::excluir_demo_sem_cadastro(isset($_POST['path']) ? (string) wp_unslash($_POST['path']) : '');
    if (is_wp_error($res)) {
        wp_send_json_error($res->get_error_message());
    }
    delete_option(cmidi_lanc_chave((string) wp_unslash($_POST['path'])));
    wp_send_json_success();
}

add_action('wp_ajax_cm_admin_create_product_from_orphan', 'cm_admin_create_product_from_orphan_ajax');
function cm_admin_create_product_from_orphan_ajax() {
    check_ajax_referer('pa_admin_nonce', '_wpnonce');
    if (!current_user_can('manage_options')) {
        wp_send_json_error('Acesso não autorizado');
    }

    $path       = isset($_POST['path']) ? (string) wp_unslash($_POST['path']) : '';
    $title      = isset($_POST['title']) ? sanitize_text_field($_POST['title']) : '';
    $artist_id  = isset($_POST['artist_id']) ? (int)$_POST['artist_id'] : 0;
    $genre_id   = isset($_POST['genre_id']) ? (int)$_POST['genre_id'] : 0;
    $mes_val    = isset($_POST['mes_id']) ? sanitize_text_field($_POST['mes_id']) : '';
    $rlm        = isset($_POST['rlm']) ? cmidi_sanitize_classificacao($_POST['rlm']) : 'M';
    $price      = isset($_POST['price']) ? sanitize_text_field($_POST['price']) : '20.00';
    $publicado  = isset($_POST['publicado']) ? (int)$_POST['publicado'] : 1;

    if (empty($path) || empty($title) || empty($artist_id)) {
        wp_send_json_error('Caminho do arquivo, título da música e Artista são obrigatórios.');
    }

    // Evita produto repetido (clique duplo, painel aberto em duas abas): um por vez; a trava cai no fim do pedido.
    global $wpdb;
    if (!$wpdb->get_var("SELECT GET_LOCK('cmidi_lancar', 15)")) {
        wp_send_json_error('Outra música está sendo lançada agora. Tente de novo.');
    }
    $path = CentralMidi_DB::demo_livre($path);
    if (is_wp_error($path)) {
        wp_send_json_error($path->get_error_message());
    }

    // Obtém o nome do artista pelo termo product_cat
    $artist_term = get_term($artist_id, 'product_cat');
    if (!$artist_term || is_wp_error($artist_term)) {
        wp_send_json_error('Artista inválido ou não encontrado.');
    }
    $artist_name = $artist_term->name;

    // Monta o título canônico Central MIDI: "ARTISTA/Música"
    $full_title = "{$artist_name}/{$title}";

    // 1. Cria o Produto WooCommerce (status draft se não publicado, publish se publicado)
    $post_status = ($publicado === 1) ? 'publish' : 'draft';
    $product_id = wp_insert_post(array(
        'post_title'   => $full_title,
        'post_type'    => 'product',
        'post_status'  => $post_status,
        'post_content' => '',
    ));

    if (is_wp_error($product_id) || !$product_id) {
        wp_send_json_error('Falha ao criar o produto no WooCommerce.');
    }

    // Configura produto simples com preço
    $price = is_numeric($price) ? number_format((float)$price, 2, '.', '') : '20.00';
    update_post_meta($product_id, '_price', $price);
    update_post_meta($product_id, '_regular_price', $price);
    cmidi_copiar_preco(array($product_id));
    update_post_meta($product_id, '_virtual', 'yes');
    update_post_meta($product_id, '_downloadable', 'yes');

    // 2. Vincula Taxonomias do WooCommerce
    wp_set_post_terms($product_id, array($artist_id), 'product_cat');
    cmidi_sync_artista_meta($product_id, $artist_term);

    if ($genre_id > 0) {
        $genre_term = get_term($genre_id, 'genero_musical');
        wp_set_post_terms($product_id, array($genre_id), 'genero_musical');
        cmidi_sync_genero_meta($product_id, $genre_term);
    }

    // 3. Processamento de Mês e Ano
    $num_mes = 0;
    $num_ano = 0;
    $mes_term = null;

    if (!empty($mes_val)) {
        if (strpos($mes_val, ':') !== false) {
            // Formato 'M:Y' gerado dinamicamente para meses futuros/gerais
            list($m_part, $y_part) = explode(':', $mes_val, 2);
            $num_mes = (int)$m_part;
            $num_ano = (int)$y_part;
            $mes_term = cmidi_obter_ou_criar_mes_term($num_mes, $num_ano);
        } elseif (is_numeric($mes_val)) {
            // ID de termo existente
            $mes_id = (int)$mes_val;
            $mes_term = get_term($mes_id, 'mes_de_lancamento');
            if ($mes_term && !is_wp_error($mes_term)) {
                list($num_mes, $num_ano) = cmidi_mes_ano_do_termo($mes_term);
            }
        }
    }

    // Fallback: se não informado mês, tenta deduzir do caminho físico (/demos/MMYYYY/)
    if ($num_mes <= 0 || $num_ano <= 0) {
        if (preg_match('#/demos/(\d{2})(\d{4})/#', $path, $m_path)) {
            $num_mes = (int)$m_path[1];
            $num_ano = (int)$m_path[2];
        } else {
            $num_mes = (int)current_time('n');
            $num_ano = (int)current_time('Y');
        }
        $mes_term = cmidi_obter_ou_criar_mes_term($num_mes, $num_ano);
    }

    if ($mes_term && !is_wp_error($mes_term)) {
        wp_set_post_terms($product_id, array((int)$mes_term->term_id), 'mes_de_lancamento');
        cmidi_sync_mes_meta($product_id, $mes_term);
    }

    // 4. Insere na tabela proprietária wp_centralmidi_midis
    // Obtém artista_id da tabela wp_centralmidi_artistas
    $row_artista = $wpdb->get_row($wpdb->prepare(
        "SELECT id FROM wp_centralmidi_artistas WHERE nome = %s LIMIT 1",
        $artist_name
    ));
    $cm_artista_id = $row_artista ? (int)$row_artista->id : null;

    // Obtém genero_id da tabela wp_centralmidi_generos
    $cm_genero_id = null;
    if ($genre_id > 0) {
        $term_gen = get_term($genre_id, 'genero_musical');
        if ($term_gen && !is_wp_error($term_gen)) {
            $row_gen = $wpdb->get_row($wpdb->prepare(
                "SELECT id FROM wp_centralmidi_generos WHERE nome = %s LIMIT 1",
                $term_gen->name
            ));
            if ($row_gen) {
                $cm_genero_id = (int)$row_gen->id;
            }
        }
    }

    $path = CentralMidi_DB::arquivar_demo($path, $num_mes, $num_ano);

    $now = current_time('mysql');
    $gravou = $wpdb->insert(
        CentralMidi_DB::table_name(),
        array(
            'product_id'       => $product_id,
            'artista_id'       => $cm_artista_id,
            'genero_id'        => $cm_genero_id,
            'mes_lancamento'   => $num_mes,
            'ano_lancamento'   => $num_ano,
            'classificacao'    => $rlm,
            'publicado'        => $publicado,
            'demo_audio'       => $path,
            'demo_status'      => 'ok',
            'demo_verified_at' => $now,
            'created_at'       => $now,
            'updated_at'       => $now,
        ),
        array('%d', '%d', '%d', '%d', '%d', '%s', '%d', '%s', '%s', '%s', '%s', '%s')
    );

    if (!$gravou) {
        wp_delete_post($product_id, true);
        wp_send_json_error('Não foi possível gravar a música. Nada foi lançado; tente de novo.');
    }

    delete_option(cmidi_lanc_chave($path));
    wp_send_json_success(array(
        'product_id' => $product_id,
        'edit_url'   => admin_url('post.php?post=' . $product_id . '&action=edit'),
        'message'    => "Produto '{$full_title}' criado com sucesso! (" . ($publicado ? 'Publicado' : 'Rascunho') . ") ID: {$product_id}",
    ));
}

add_action('wp_ajax_cm_admin_upload_missing_demo', 'cm_admin_upload_missing_demo_ajax');
function cm_admin_upload_missing_demo_ajax() {
    check_ajax_referer('pa_admin_nonce', '_wpnonce');
    if (!current_user_can('manage_options')) {
        wp_send_json_error('Acesso não autorizado');
    }

    if (empty($_FILES['demo_file']) || !isset($_FILES['demo_file']['tmp_name'])) {
        wp_send_json_error('Nenhum arquivo enviado.');
    }

    $file = $_FILES['demo_file'];
    if ($file['error'] !== UPLOAD_ERR_OK) {
        wp_send_json_error('Erro no upload do arquivo (código: ' . $file['error'] . ')');
    }
    $erro = cmidi_erro_mp3($file);
    if ($erro) {
        wp_send_json_error($erro);
    }

    $product_id = isset($_POST['product_id']) ? (int)$_POST['product_id'] : 0;

    // Sem sanitize_text_field: ele altera nomes com %.
    $alvo = isset($_POST['target_path']) && is_string($_POST['target_path']) ? trim(wp_unslash($_POST['target_path'])) : '';
    if ($alvo === '') {
        $alvo = wp_date('mY') . '/' . CentralMidi_DB::nome_demo(wp_unslash($file['name']));
    }
    $clean_rel = preg_replace('#^(?:https?://(?:www\.)?centralmidi\.com\.br)?/*(?:demos/)?#i', '', $alvo);
    if (!preg_match('#^(?:[^/\\\\\x00-\x1f:]+/)*[^/\\\\\x00-\x1f:]+\.mp3$#i', $clean_rel) || preg_match('#(?:^|/)\.#', $clean_rel)) {
        wp_send_json_error('Caminho da demo inválido. Corrija o endereço da demo no produto.');
    }

    $dest_full = rtrim(ABSPATH, '/') . '/demos/' . $clean_rel;
    if (file_exists($dest_full)) {
        wp_send_json_error('Já existe um arquivo nesse caminho. Nada foi substituído. Rode a auditoria de novo.');
    }
    if (!wp_mkdir_p(dirname($dest_full))) {
        wp_send_json_error('Não foi possível criar a pasta de destino.');
    }
    if (!@move_uploaded_file($file['tmp_name'], $dest_full)) {
        wp_send_json_error('Não foi possível gravar o arquivo.');
    }

    @chmod($dest_full, 0644);

    // Salva o caminho definitivo no banco para o produto
    $rel_demo_audio = '/demos/' . $clean_rel;
    if ($product_id > 0 && class_exists('CentralMidi_DB')) {
        CentralMidi_DB::set_demo_audio($product_id, $rel_demo_audio);

        // Atualiza status na tabela proprietária
        global $wpdb;
        $table = CentralMidi_DB::table_name();
        $now = current_time('mysql');
        $wpdb->update(
            $table,
            array('demo_status' => 'ok', 'demo_verified_at' => $now),
            array('product_id' => $product_id)
        );
    }

    wp_send_json_success(array(
        'message'     => 'Arquivo enviado com sucesso para: ' . $rel_demo_audio,
        'path'        => $rel_demo_audio,
        'product_id'  => $product_id
    ));
}

/* ---------- Lançamentos: demos do mês, em /demos/MMAAAA/ ---------- */

/** Motivo para recusar o arquivo enviado como demo, ou ''. */
function cmidi_erro_mp3($arquivo) {
    if (!preg_match('/\.mp3$/i', $arquivo['name'])) {
        return 'Só MP3. A pasta de demos é pública: o MIDI ficaria de graça.';
    }
    $inicio = (string) file_get_contents($arquivo['tmp_name'], false, null, 0, 3);
    if (strncmp($inicio, 'ID3', 3) !== 0 && !(strlen($inicio) > 1 && $inicio[0] === "\xFF" && (ord($inicio[1]) & 0xE0) === 0xE0)) {
        return 'O conteúdo não é um MP3.';
    }
    return $arquivo['size'] > 50 * MB_IN_BYTES ? 'Arquivo maior que 50 MB.' : '';
}

function cmidi_painel_verificar() {
    check_ajax_referer('pa_admin_nonce', '_wpnonce');
    if (!current_user_can('manage_options')) {
        wp_send_json_error('Acesso não autorizado');
    }
}

// O que já foi ajustado em cada demo pendente: uma opção por arquivo, para dois computadores
// trabalharem no mesmo mês sem um apagar o do outro. Sai quando a música é publicada ou excluída.
function cmidi_lanc_chave($path) {
    return 'cmidi_lanc_' . md5($path);
}

/** Pasta MMAAAA pedida pelo painel, ou encerra com erro. */
function cmidi_painel_pasta_mes() {
    $pasta = isset($_POST['pasta']) && is_string($_POST['pasta']) ? $_POST['pasta'] : '';
    if (!preg_match('/^(0[1-9]|1[0-2])(20\d{2})$/', $pasta) || (int) substr($pasta, 2) > (int) wp_date('Y') + 2) {
        wp_send_json_error('Mês inválido.');
    }
    return $pasta;
}

add_action('wp_ajax_cm_admin_lancamentos', 'cm_admin_lancamentos_ajax');
function cm_admin_lancamentos_ajax() {
    global $wpdb;
    cmidi_painel_verificar();
    $pedida = empty($_POST['pasta']) ? '' : cmidi_painel_pasta_mes();
    $base   = rtrim(ABSPATH, '/') . '/demos/';
    $usos   = CentralMidi_DB::demos_em_uso();

    $termos = array();
    foreach (get_terms(array('taxonomy' => 'mes_de_lancamento', 'hide_empty' => false)) as $term) {
        list($mes, $ano) = cmidi_mes_ano_do_termo($term);
        $termos[sprintf('%02d%04d', $mes, $ano)] = $term;
    }

    $soltas = array();
    foreach (glob($base . '[0-9][0-9][0-9][0-9][0-9][0-9]', GLOB_ONLYDIR) ?: array() as $dir) {
        $pasta          = basename($dir);
        $soltas[$pasta] = array();
        foreach (scandir($dir) as $arquivo) {
            if (preg_match('/\.mp3$/i', $arquivo) && !isset($usos["/demos/{$pasta}/{$arquivo}"])) {
                $soltas[$pasta][] = $arquivo;
            }
        }
    }

    // As pastas que existem, o mês atual e o seguinte ao último.
    $ordem = function ($p) { return substr($p, 2) . substr($p, 0, 2); };
    $pastas = array_map('strval', array_keys($soltas));
    $pastas[] = wp_date('mY');
    usort($pastas, function ($a, $b) use ($ordem) { return strcmp($ordem($b), $ordem($a)); });
    array_unshift($pastas, wp_date('mY', strtotime(substr($pastas[0], 2) . '-' . substr($pastas[0], 0, 2) . '-15 +1 month')));

    $siglas = array('JAN', 'FEV', 'MAR', 'ABR', 'MAI', 'JUN', 'JUL', 'AGO', 'SET', 'OUT', 'NOV', 'DEZ');
    $meses  = array();
    foreach (array_unique($pastas) as $pasta) {
        $meses[] = array(
            'pasta'     => $pasta,
            'nome'      => $siglas[(int) substr($pasta, 0, 2) - 1] . ' ' . substr($pasta, 2),
            'nova'      => !isset($soltas[$pasta]),
            'pendentes' => count($soltas[$pasta] ?? array()),
            'lancadas'  => isset($termos[$pasta]) ? (int) $termos[$pasta]->count : 0,
            'termo'     => isset($termos[$pasta]) ? (int) $termos[$pasta]->term_id : 0,
        );
    }

    if ($pedida === '') {
        // Abre no mês mais novo com música pendente; sem nenhuma, no mais novo que existe.
        $existem   = array_filter($meses, function ($m) { return !$m['nova']; });
        $pendentes = array_filter($existem, function ($m) { return $m['pendentes'] > 0; });
        $abrir     = reset($pendentes) ?: reset($existem);
        $pedida    = $abrir ? $abrir['pasta'] : '';
    }

    // O mesmo nome de arquivo já lançado em outra pasta: provável repetida.
    $repetidas = array();
    $arquivos  = $soltas[$pedida] ?? array();
    usort($arquivos, function ($a, $b) { return strcasecmp(strtr($a, '_', ' '), strtr($b, '_', ' ')); });
    if ($arquivos) {
        $nomes = array();
        foreach ($usos as $path => $id) {
            $nomes[CentralMidi_DB::normalize_filename(basename($path))] = $id;
        }
        foreach ($arquivos as $arquivo) {
            $repetidas[$arquivo] = $nomes[CentralMidi_DB::normalize_filename($arquivo)] ?? 0;
        }
    }

    $salvos = array();
    foreach ($wpdb->get_results("SELECT option_name n, option_value v FROM {$wpdb->options} WHERE option_name LIKE 'cmidi\\_lanc\\_%'") as $r) {
        $salvos[$r->n] = maybe_unserialize($r->v);
    }

    $itens = array();
    foreach ($arquivos as $arquivo) {
        $d    = CentralMidi_DB::deduzir_demo($arquivo);
        $term = $d['artista'] === '' ? null : get_term_by('name', $d['artista'], 'product_cat');
        $path = "/demos/{$pedida}/{$arquivo}";
        $salvo = $salvos[cmidi_lanc_chave($path)] ?? array();
        if (isset($salvo['artist_id'])) {
            $term = $salvo['artist_id'] ? get_term($salvo['artist_id'], 'product_cat') : null;
            $term = is_wp_error($term) ? null : $term;
        }
        $itens[] = array(
            'path'           => $path,
            'filename'       => $arquivo,
            'url'            => home_url("/demos/{$pedida}/" . rawurlencode($arquivo)),
            'deduced_artist' => $d['artista'],
            'deduced_title'  => $salvo['deduced_title'] ?? $d['musica'],
            'rlm'            => $salvo['rlm'] ?? $d['classificacao'],
            'nome_final'     => cmidi_lanc_nome_final($salvo + array('deduced_title' => $d['musica'], 'rlm' => $d['classificacao']), $term),
            'genre_id'       => $salvo['genre_id'] ?? '',
            'price'          => $salvo['price'] ?? '20.00',
            'pronta'         => $term && !empty($salvo['pronta']),
            'por'            => $salvo['por'] ?? '',
            'artist_id'      => $term ? (int) $term->term_id : '',
            'artist_busca'   => $term ? html_entity_decode($term->name, ENT_QUOTES, 'UTF-8') : '',
            'repetida'       => $repetidas[$arquivo] ? array(
                'id'     => $repetidas[$arquivo],
                'titulo' => html_entity_decode(get_the_title($repetidas[$arquivo]), ENT_QUOTES, 'UTF-8'),
            ) : null,
        );
    }

    wp_send_json_success(array('pasta' => $pedida, 'meses' => $meses, 'itens' => $itens));
}

add_action('wp_ajax_cm_admin_enviar_lancamento', 'cm_admin_enviar_lancamento_ajax');
function cm_admin_enviar_lancamento_ajax() {
    cmidi_painel_verificar();
    $pasta   = cmidi_painel_pasta_mes();
    $arquivo = $_FILES['demo'] ?? null;
    if (!$arquivo || !is_string($arquivo['tmp_name']) || $arquivo['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($arquivo['tmp_name'])) {
        wp_send_json_error('O arquivo não chegou inteiro. Envie de novo.');
    }
    $erro = cmidi_erro_mp3($arquivo);
    if ($erro) {
        wp_send_json_error($erro);
    }

    $nome = CentralMidi_DB::nome_demo(wp_unslash($arquivo['name']));
    if ($nome === '') {
        wp_send_json_error('Nome de arquivo inválido.');
    }
    $dir = rtrim(ABSPATH, '/') . '/demos/' . $pasta;
    // Envios simultâneos: outro pode ter criado a pasta neste instante.
    if (!wp_mkdir_p($dir)) {
        clearstatcache();
    }
    if (!is_dir($dir)) {
        wp_send_json_error('Não foi possível criar a pasta do mês.');
    }
    $destino = $dir . '/' . $nome;
    if (file_exists($destino)) {
        if (md5_file($destino) === md5_file($arquivo['tmp_name'])) {
            wp_send_json_success(array('nome' => $nome, 'ja_estava' => true));
        }
        wp_send_json_error('Já existe outro arquivo com esse nome neste mês. Nada foi substituído.');
    }
    if (!@move_uploaded_file($arquivo['tmp_name'], $destino)) {
        wp_send_json_error('Não foi possível gravar o arquivo.');
    }
    @chmod($destino, 0644);
    wp_send_json_success(array('nome' => $nome, 'ja_estava' => false));
}

add_action('wp_ajax_cm_admin_criar_artista', 'cm_admin_criar_artista_ajax');
function cm_admin_criar_artista_ajax() {
    cmidi_painel_verificar();
    $nome = isset($_POST['nome']) ? sanitize_text_field(wp_unslash($_POST['nome'])) : '';
    $nome = trim(preg_replace('/\s+/', ' ', mb_strtoupper(remove_accents($nome))));
    if (mb_strlen($nome) < 2 || mb_strlen($nome) > 150 || strpos($nome, '/') !== false) {
        wp_send_json_error('Nome de artista inválido.');
    }

    $term = get_term_by('name', $nome, 'product_cat');
    if (!$term) {
        $letra = preg_match('/^[A-Z]/', $nome) ? strtolower($nome[0]) : '0-9';
        $pai   = get_terms(array('taxonomy' => 'product_cat', 'slug' => $letra, 'parent' => 0, 'hide_empty' => false));
        $novo  = wp_insert_term(wp_slash($nome), 'product_cat', array('parent' => !is_wp_error($pai) && $pai ? $pai[0]->term_id : 0));
        if (is_wp_error($novo)) {
            wp_send_json_error($novo->get_error_message());
        }
        $term = get_term($novo['term_id'], 'product_cat');
    }
    CentralMidi_DB::add_artista($term->name);
    wp_send_json_success(array('id' => (int) $term->term_id, 'name' => html_entity_decode($term->name, ENT_QUOTES, 'UTF-8')));
}

/** Salva só os campos que mudaram em uma demo pendente. */
add_action('wp_ajax_cm_admin_salvar_lancamento', 'cm_admin_salvar_lancamento_ajax');
function cm_admin_salvar_lancamento_ajax() {
    global $wpdb;
    cmidi_painel_verificar();
    $path = CentralMidi_DB::demo_livre(isset($_POST['path']) ? (string) wp_unslash($_POST['path']) : '');
    if (is_wp_error($path)) {
        wp_send_json_error($path->get_error_message());
    }

    $novos = array();
    if (isset($_POST['artist_id'])) {
        $novos['artist_id'] = (int) $_POST['artist_id'];
        if ($novos['artist_id'] && !term_exists($novos['artist_id'], 'product_cat')) {
            wp_send_json_error('Artista não encontrado.');
        }
    }
    if (isset($_POST['deduced_title'])) {
        $novos['deduced_title'] = mb_substr(sanitize_text_field(wp_unslash($_POST['deduced_title'])), 0, 180);
    }
    if (isset($_POST['genre_id'])) {
        $novos['genre_id'] = (int) $_POST['genre_id'] ?: '';
        if ($novos['genre_id'] && !term_exists($novos['genre_id'], 'genero_musical')) {
            wp_send_json_error('Gênero não encontrado.');
        }
    }
    if (isset($_POST['rlm'])) {
        $novos['rlm'] = cmidi_sanitize_classificacao($_POST['rlm']);
    }
    if (isset($_POST['price'])) {
        if (!is_numeric($_POST['price']) || $_POST['price'] < 0) {
            wp_send_json_error('Preço inválido.');
        }
        $novos['price'] = number_format((float) $_POST['price'], 2, '.', '');
    }
    if (isset($_POST['pronta'])) {
        $novos['pronta'] = $_POST['pronta'] === '1';
    }

    $chave = cmidi_lanc_chave($path);
    if (!$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 10)', $chave))) {
        wp_send_json_error('Outra pessoa está salvando esta música. Tente de novo.');
    }
    wp_cache_delete($chave, 'options');
    wp_cache_delete('notoptions', 'options');
    $d     = CentralMidi_DB::deduzir_demo(basename($path));
    $term  = $d['artista'] === '' ? null : get_term_by('name', $d['artista'], 'product_cat');
    $base  = array('artist_id' => $term ? (int) $term->term_id : 0, 'deduced_title' => $d['musica'], 'genre_id' => '', 'rlm' => $d['classificacao'], 'price' => '20.00');
    $dados = array_merge($base, (array) get_option($chave, array()), $novos, array('por' => wp_get_current_user()->display_name));
    if ((isset($novos['artist_id']) && !$novos['artist_id']) || (isset($novos['deduced_title']) && $novos['deduced_title'] === '')) {
        $dados['pronta'] = false;
    }
    if (!empty($novos['pronta']) && (empty($dados['artist_id']) || $dados['deduced_title'] === '')) {
        wp_send_json_error('Escolha o artista e a música antes de marcar como pronta.');
    }
    update_option($chave, $dados, false);
    $nome_final = cmidi_lanc_nome_final($dados, $dados['artist_id'] ? get_term($dados['artist_id'], 'product_cat') : null);
    wp_send_json_success(array('pronta' => !empty($dados['pronta']), 'por' => $dados['por'], 'nome_final' => $nome_final));
}

/** Nome da música no padrão da loja: "Música#RLM V.2 [pro]". */
function cmidi_lanc_titulo($dados) {
    $titulo = $dados['deduced_title'];
    if (empty($dados['rlm'])) {
        return $titulo;
    }
    // Quem cadastra às vezes já digita o código no nome; sem isto sairia "#M#M".
    $titulo = preg_replace('/\s*#(?:RLM|L|M)(?![a-z0-9])/i', '#' . $dados['rlm'], $titulo, 1, $ja_tem);
    return $ja_tem ? $titulo : preg_replace('/(?=(?: v[ .-]*\d+)?(?: ?\[[^\]}]*[\]}])*$)/i', '#' . $dados['rlm'], $titulo, 1);
}

/** O nome completo que vai para a loja, para conferir antes de publicar. Vazio enquanto falta artista ou música. */
function cmidi_lanc_nome_final($dados, $term) {
    return $term instanceof WP_Term && $dados['deduced_title'] !== ''
        ? html_entity_decode($term->name . '/' . cmidi_lanc_titulo($dados), ENT_QUOTES, 'UTF-8') : '';
}

/** Coloca na loja uma demo marcada como pronta, com o que está salvo no servidor. */
add_action('wp_ajax_cm_admin_publicar_lancamento', 'cm_admin_publicar_lancamento_ajax');
function cm_admin_publicar_lancamento_ajax() {
    cmidi_painel_verificar();
    $path  = isset($_POST['path']) ? (string) wp_unslash($_POST['path']) : '';
    $dados = get_option(cmidi_lanc_chave($path));
    if (!$dados || empty($dados['pronta']) || !preg_match('#^/demos/(0[1-9]|1[0-2])(20\d{2})/[^/]+$#', $path, $m)) {
        wp_send_json_error('Esta música não está mais marcada como pronta.');
    }
    $_POST = array_merge($_POST, wp_slash(array(
        'title'     => cmidi_lanc_titulo($dados),
        'artist_id' => $dados['artist_id'],
        'genre_id'  => (int) ($dados['genre_id'] ?? 0),
        'mes_id'    => (int) $m[1] . ':' . $m[2],
        'rlm'       => $dados['rlm'] ?? '',
        'price'     => $dados['price'] ?? '20.00',
        'publicado' => 1,
    )));
    cm_admin_create_product_from_orphan_ajax();
}

/** Pedidos do mais novo para o mais antigo, com a situação do pagamento. Só leitura. */
add_action('wp_ajax_cm_admin_pedidos', 'cm_admin_pedidos_ajax');
function cm_admin_pedidos_ajax() {
    cmidi_painel_verificar();
    $grupos = array(
        'aguardando' => array('pending', 'on-hold'),
        'pagos'      => array('processing', 'completed'),
        'cancelados' => array('cancelled', 'failed', 'refunded'),
    );
    $filtro = isset($_POST['filtro']) ? sanitize_key($_POST['filtro']) : '';
    // Procura por número, nome, e-mail ou música, como a busca de pedidos do WooCommerce.
    $termo  = isset($_POST['busca']) && is_string($_POST['busca']) ? ltrim(sanitize_text_field(wp_unslash($_POST['busca'])), '# ') : '';
    $achados = $termo === '' ? array() : array('post__in' => wc_order_search($termo) ?: array(0));
    $busca  = wc_get_orders($achados + array(
        'type'     => 'shop_order',
        'status'   => $grupos[$filtro] ?? array_merge(...array_values($grupos)),
        'limit'    => 20,
        'page'     => max(1, (int) ($_POST['pagina'] ?? 1)),
        'paginate' => true,
        'orderby'  => 'date',
        'order'    => 'DESC',
    ));

    $itens = array();
    foreach ($busca->orders as $pedido) {
        $status = $pedido->get_status();
        $pago   = $pedido->get_date_paid();
        if (in_array($status, $grupos['cancelados'], true)) {
            $pagamento = 'cancelado';
            $situacao  = $status === 'cancelled' && !$pago ? 'Não pago' : wc_get_order_status_name($status);
        } elseif ($pago || in_array($status, $grupos['pagos'], true)) {
            $pagamento = 'pago';
            $situacao  = 'Pago';
        } else {
            $pagamento = 'aguardando';
            $situacao  = 'Aguardando';
        }
        $itens[] = array(
            'id'        => $pedido->get_id(),
            'numero'    => $pedido->get_order_number(),
            'data'      => $pedido->get_date_created()->date_i18n('d/m/Y H:i'),
            'cliente'   => trim($pedido->get_formatted_billing_full_name()),
            'email'     => $pedido->get_billing_email(),
            'musicas'   => array_values(array_map(function ($i) { return $i->get_name(); }, $pedido->get_items())),
            'total'     => html_entity_decode(wp_strip_all_tags($pedido->get_formatted_order_total()), ENT_QUOTES, 'UTF-8'),
            // O PayPal põe o e-mail do pagador no nome: "PayPal (fulano@...)".
            'forma'     => trim(preg_replace('/\s*\([^)]*@[^)]*\)/', '', $pedido->get_payment_method_title())) ?: 'Não informada',
            'pagamento' => $pagamento,
            'situacao'  => $situacao,
            'pago_em'   => $pago && $pagamento === 'pago' ? 'em ' . $pago->date_i18n('d/m/Y H:i') : '',
            'url'       => $pedido->get_edit_order_url(),
        );
    }
    wp_send_json_success(array('itens' => $itens, 'total' => (int) $busca->total, 'paginas' => max(1, (int) $busca->max_num_pages)));
}

/** A loja ordena e filtra pelo preço copiado na tabela do WooCommerce. Cria a linha quando a música ainda não tem. */
function cmidi_copiar_preco(array $ids) {
    global $wpdb;
    $em = implode(',', array_map('intval', $ids));
    return $wpdb->query("INSERT INTO {$wpdb->wc_product_meta_lookup} (product_id, min_price, max_price)
        SELECT post_id, NULLIF(MIN(meta_value), ''), NULLIF(MIN(meta_value), '') FROM {$wpdb->postmeta} WHERE meta_key='_price' AND post_id IN ($em) GROUP BY post_id
        ON DUPLICATE KEY UPDATE min_price=VALUES(min_price), max_price=VALUES(max_price)");
}

/**
 * PREÇO EM LOTE: troca o preço das músicas que estão na lista da aba Produtos.
 * Cada troca guarda os preços antigos em `cmidi_preco_lote_<hora>` (as 5 últimas), para desfazer.
 */
function cmidi_gravar_precos(array $ids, $preco) {
    global $wpdb;
    foreach (array_chunk(array_map('intval', $ids), 2000) as $grupo) {
        $em = implode(',', $grupo);
        $ok = $wpdb->query($wpdb->prepare("UPDATE {$wpdb->postmeta} SET meta_value=%s WHERE meta_key IN ('_price','_regular_price') AND post_id IN ($em)", $preco));
        $copia = cmidi_copiar_preco($grupo);
        if ($ok === false || $copia === false) {
            throw new RuntimeException($wpdb->last_error);
        }
        wp_cache_delete_multiple($grupo, 'post_meta');
    }
}

function cmidi_preco_lotes() {
    global $wpdb;
    return $wpdb->get_col("SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE 'cmidi\_preco\_lote\_%' ORDER BY option_name DESC");
}

/** Preço atual das músicas da lista: id => preço. Sem preço fica de fora. */
function cmidi_precos_da_lista() {
    global $wpdb;
    list($join, $where) = cmidi_filtro_da_lista();
    $linhas = $wpdb->get_results("SELECT DISTINCT p.ID, (SELECT meta_value FROM {$wpdb->postmeta} WHERE post_id=p.ID AND meta_key='_regular_price' ORDER BY meta_id ASC LIMIT 1) AS preco FROM {$wpdb->posts} p $join WHERE $where");
    return array_filter(wp_list_pluck($linhas, 'preco', 'ID'), function ($preco) { return (float) $preco > 0; });
}

add_action('wp_ajax_cm_admin_precos', 'cm_admin_precos_ajax');
function cm_admin_precos_ajax() {
    cmidi_painel_verificar();
    global $wpdb;
    set_time_limit(300);
    $fazer = sanitize_key($_POST['fazer'] ?? '');

    if ($fazer === 'contar') {
        $conta = array();
        foreach (cmidi_precos_da_lista() as $preco) {
            $valor = number_format((float) $preco, 2, '.', '');
            $conta[$valor] = ($conta[$valor] ?? 0) + 1;
        }
        ksort($conta, SORT_NUMERIC);
        $itens = array();
        foreach ($conta as $valor => $total) {
            $itens[] = array('valor' => (string) $valor, 'total' => $total);
        }
        $nome = cmidi_preco_lotes()[0] ?? '';
        $lote = $nome ? get_option($nome) : null;
        wp_send_json_success(array(
            'itens'  => $itens,
            'ultimo' => $lote ? array('lote' => $nome, 'novo' => $lote['novo'], 'total' => $lote['total'], 'quando' => wp_date('d/m/Y H:i', $lote['quando'])) : null,
        ));
    }

    // Duas trocas ao mesmo tempo guardariam preços antigos errados.
    if (!$wpdb->get_var("SELECT GET_LOCK('cmidi_preco_lote', 5)")) {
        wp_send_json_error('Outra troca de preço está em andamento. Tente de novo em instantes.');
    }

    $gravar = array();
    $apagar = array();
    $novo_lote = null;
    if ($fazer === 'trocar') {
        $novo = $_POST['para'] ?? '';
        $de   = $_POST['de'] ?? '';
        if (!is_numeric($novo) || $novo < 1 || $novo > 1000 || ($de !== '' && !is_numeric($de))) {
            wp_send_json_error('Digite um preço entre R$1.00 e R$1000.00.');
        }
        $novo  = number_format((float) $novo, 2, '.', '');
        $antes = array();
        $total = 0;
        foreach (cmidi_precos_da_lista() as $id => $preco) {
            $valor = number_format((float) $preco, 2, '.', '');
            if ($valor !== $novo && ($de === '' || $valor === number_format((float) $de, 2, '.', ''))) {
                $antes['p' . $preco][] = (int) $id;
                $total++;
            }
        }
        if (!$total || $total !== (int) ($_POST['esperado'] ?? 0)) {
            wp_send_json_error('A lista mudou desde a contagem. Nada foi alterado: confira o número e tente de novo.');
        }
        $gravar[$novo] = array_merge(...array_values($antes));
        $novo_lote     = array('novo' => $novo, 'quando' => time(), 'total' => $total, 'antes' => $antes);
        $apagar        = array_slice(cmidi_preco_lotes(), 4);
    } elseif ($fazer === 'desfazer') {
        $nome = cmidi_preco_lotes()[0] ?? '';
        if (!$nome || $nome !== ($_POST['lote'] ?? '')) {
            wp_send_json_error('Essa troca já foi desfeita ou há outra mais nova. Recarregue a página.');
        }
        $lote = get_option($nome);
        foreach ($lote['antes'] as $preco => $ids) {
            foreach (array_chunk($ids, 2000) as $grupo) {
                // Quem mudou de preço depois da troca fica como está.
                $iguais = $wpdb->get_col($wpdb->prepare("SELECT DISTINCT post_id FROM {$wpdb->postmeta} WHERE meta_key='_regular_price' AND meta_value=%s AND post_id IN (" . implode(',', array_map('intval', $grupo)) . ')', $lote['novo']));
                $antigo = substr($preco, 1);
                $gravar[$antigo] = array_merge($gravar[$antigo] ?? array(), $iguais);
            }
        }
        $apagar = array($nome);
    } else {
        wp_send_json_error('Pedido inválido.');
    }

    // Ou muda tudo, ou não muda nada.
    $wpdb->query('START TRANSACTION');
    try {
        if ($novo_lote && !add_option('cmidi_preco_lote_' . sprintf('%.4F', microtime(true)), $novo_lote, '', false)) {
            throw new RuntimeException('Não guardou os preços antigos.');
        }
        foreach ($gravar as $preco => $ids) {
            cmidi_gravar_precos($ids, (string) $preco);
        }
        array_map('delete_option', $apagar);
        if ($wpdb->query('COMMIT') === false) {
            throw new RuntimeException($wpdb->last_error);
        }
    } catch (Throwable $erro) {
        $wpdb->query('ROLLBACK');
        error_log('Preço em lote: ' . $erro->getMessage());
        wp_send_json_error('Não deu certo e nenhum preço foi alterado. Tente de novo.');
    }
    WC_Cache_Helper::get_transient_version('product', true);
    wp_send_json_success(array('total' => count(array_merge(...array_values($gravar)))));
}

/**
 * GÊNERO EM LOTE: troca o gênero das músicas do artista que está no filtro da aba Produtos.
 * Cada troca guarda os gêneros antigos em `cmidi_genero_lote_<hora>` (as 5 últimas), para desfazer.
 */

/** Gêneros que são tipo de produto, e não estilo: vêm desmarcados. */
const CMIDI_GENEROS_ESPECIAIS = array('VERSAO CENTRAL MIDI', 'MIDIS PROFISSIONAIS', '*PROMOCAO*', 'POT POURRI MAIORES', 'POT POURRI MENORES');

/** Gênero atual das músicas da lista: id => "id na tabela do plugin|ids dos termos". */
function cmidi_generos_da_lista() {
    global $wpdb;
    list($join, $where) = cmidi_filtro_da_lista();
    $linhas = $wpdb->get_results("SELECT p.ID, CONCAT(COALESCE(MAX(cm_g.genero_id), 0), '|', COALESCE(GROUP_CONCAT(DISTINCT x.term_id ORDER BY x.term_id), '')) AS genero
        FROM {$wpdb->posts} p $join
        LEFT JOIN " . CentralMidi_DB::table_name() . " cm_g ON cm_g.product_id = p.ID
        LEFT JOIN ({$wpdb->term_relationships} r JOIN {$wpdb->term_taxonomy} x ON x.term_taxonomy_id = r.term_taxonomy_id AND x.taxonomy = 'genero_musical') ON r.object_id = p.ID
        WHERE $where GROUP BY p.ID");
    return wp_list_pluck($linhas, 'genero', 'ID');
}

/** "3|195293" => 195293; música sem gênero => 0. */
function cmidi_termo_do_genero($genero) {
    return (int) explode('|', $genero)[1];
}

/** Grava nos dois lugares em que o gênero mora: a taxonomia e a tabela do plugin. */
function cmidi_gravar_genero(array $ids, $genero) {
    global $wpdb;
    list($da_tabela, $termos) = explode('|', $genero);
    $em     = implode(',', array_map('intval', $ids));
    $termos = implode(',', array_map('intval', explode(',', $termos)));
    $ok = array(
        $wpdb->query("DELETE r FROM {$wpdb->term_relationships} r JOIN {$wpdb->term_taxonomy} x ON x.term_taxonomy_id = r.term_taxonomy_id AND x.taxonomy = 'genero_musical' WHERE r.object_id IN ($em)"),
        $wpdb->query("INSERT INTO {$wpdb->term_relationships} (object_id, term_taxonomy_id) SELECT p.ID, x.term_taxonomy_id FROM {$wpdb->posts} p JOIN {$wpdb->term_taxonomy} x ON x.taxonomy = 'genero_musical' AND x.term_id IN ($termos) WHERE p.ID IN ($em)"),
        $wpdb->query($wpdb->prepare('UPDATE ' . CentralMidi_DB::table_name() . " SET genero_id = NULLIF(%d, 0) WHERE product_id IN ($em)", $da_tabela)),
    );
    if (in_array(false, $ok, true)) {
        throw new RuntimeException($wpdb->last_error);
    }
}

function cmidi_genero_lotes() {
    global $wpdb;
    return $wpdb->get_col("SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE 'cmidi\_genero\_lote\_%' ORDER BY option_name DESC");
}

add_action('wp_ajax_cm_admin_generos', 'cm_admin_generos_ajax');
function cm_admin_generos_ajax() {
    cmidi_painel_verificar();
    global $wpdb;
    $fazer   = sanitize_key($_POST['fazer'] ?? '');
    $artista = get_term(absint($_POST['filtro_artista'] ?? 0), 'product_cat');
    $artista = $artista instanceof WP_Term ? html_entity_decode($artista->name, ENT_QUOTES, 'UTF-8') : '';

    if ($fazer === 'contar') {
        $itens = array();
        foreach (array_count_values(array_map('cmidi_termo_do_genero', $artista === '' ? array() : cmidi_generos_da_lista())) as $id => $total) {
            $termo   = $id ? get_term($id, 'genero_musical') : null;
            $nome    = $termo instanceof WP_Term ? html_entity_decode($termo->name, ENT_QUOTES, 'UTF-8') : 'Sem gênero';
            $itens[] = array('id' => $id, 'nome' => $nome, 'total' => $total, 'marcado' => !in_array($nome, CMIDI_GENEROS_ESPECIAIS, true));
        }
        usort($itens, function ($a, $b) { return $b['total'] - $a['total']; });
        $nome = cmidi_genero_lotes()[0] ?? '';
        $lote = $nome ? get_option($nome) : null;
        wp_send_json_success(array(
            'itens'  => $itens,
            'ultimo' => $lote ? array('lote' => $nome, 'artista' => $lote['artista'], 'para' => $lote['para'], 'total' => $lote['total'], 'quando' => wp_date('d/m/Y H:i', $lote['quando'])) : null,
        ));
    }

    // Duas trocas ao mesmo tempo guardariam gêneros antigos errados.
    if (!$wpdb->get_var("SELECT GET_LOCK('cmidi_genero_lote', 5)")) {
        wp_send_json_error('Outra troca de gênero está em andamento. Tente de novo em instantes.');
    }

    $gravar = array();
    $apagar = array();
    $novo_lote = null;
    if ($fazer === 'trocar') {
        $para   = get_term(absint($_POST['para'] ?? 0), 'genero_musical');
        $tabela = $para instanceof WP_Term ? CentralMidi_DB::get_genero_by_nome($para->name) : null;
        if ($artista === '' || !$tabela) {
            wp_send_json_error('Escolha o artista e o gênero novo.');
        }
        $de    = array_map('intval', explode(',', (string) ($_POST['de'] ?? '')));
        $antes = array();
        $total = 0;
        foreach (cmidi_generos_da_lista() as $id => $genero) {
            $atual = cmidi_termo_do_genero($genero);
            if ($atual !== $para->term_id && in_array($atual, $de, true)) {
                $antes[$genero][] = (int) $id;
                $total++;
            }
        }
        if (!$total || $total !== (int) ($_POST['esperado'] ?? 0)) {
            wp_send_json_error('A lista mudou desde a contagem. Nada foi alterado: confira o número e tente de novo.');
        }
        $novo          = (int) $tabela->id . '|' . $para->term_id;
        $gravar[$novo] = array_merge(...array_values($antes));
        $novo_lote     = array('novo' => $novo, 'para' => $para->name, 'artista' => $artista, 'quando' => time(), 'total' => $total, 'antes' => $antes);
        $apagar        = array_slice(cmidi_genero_lotes(), 4);
    } elseif ($fazer === 'desfazer') {
        $nome = cmidi_genero_lotes()[0] ?? '';
        if (!$nome || $nome !== ($_POST['lote'] ?? '')) {
            wp_send_json_error('Essa troca já foi desfeita ou há outra mais nova. Recarregue a página.');
        }
        $lote = get_option($nome);
        foreach ($lote['antes'] as $genero => $ids) {
            // Quem foi ajustada depois da troca fica como está.
            $iguais = $wpdb->get_col($wpdb->prepare("SELECT r.object_id FROM {$wpdb->term_relationships} r JOIN {$wpdb->term_taxonomy} x ON x.term_taxonomy_id = r.term_taxonomy_id AND x.taxonomy = 'genero_musical'
                WHERE r.object_id IN (" . implode(',', array_map('intval', $ids)) . ') GROUP BY r.object_id HAVING GROUP_CONCAT(x.term_id) = %s', cmidi_termo_do_genero($lote['novo'])));
            if ($iguais) {
                $gravar[$genero] = $iguais;
            }
        }
        $apagar = array($nome);
    } else {
        wp_send_json_error('Pedido inválido.');
    }

    // Ou muda tudo, ou não muda nada.
    $wpdb->query('START TRANSACTION');
    try {
        if ($novo_lote && !add_option('cmidi_genero_lote_' . sprintf('%.4F', microtime(true)), $novo_lote, '', false)) {
            throw new RuntimeException('Não guardou os gêneros antigos.');
        }
        foreach ($gravar as $genero => $ids) {
            cmidi_gravar_genero($ids, $genero);
        }
        array_map('delete_option', $apagar);
        if ($wpdb->query('COMMIT') === false) {
            throw new RuntimeException($wpdb->last_error);
        }
    } catch (Throwable $erro) {
        $wpdb->query('ROLLBACK');
        error_log('Gênero em lote: ' . $erro->getMessage());
        wp_send_json_error('Não deu certo e nenhum gênero foi alterado. Tente de novo.');
    }
    $mudadas = array_merge(array(), ...array_values($gravar));
    clean_object_term_cache($mudadas, 'product');
    wp_update_term_count_now($wpdb->get_col("SELECT term_taxonomy_id FROM {$wpdb->term_taxonomy} WHERE taxonomy = 'genero_musical'"), 'genero_musical');
    CentralMidi_DB::flush_midi_cache();
    delete_transient('midis_por_genero_html_v2');
    wp_send_json_success(array('total' => count($mudadas)));
}

/**
 * NOME EM LOTE: troca um trecho do nome das músicas que estão na lista da aba Produtos.
 * Cada troca guarda os nomes antigos em `cmidi_nome_lote_<hora>` (as 5 últimas), para desfazer.
 */
const CMIDI_NOMES_POR_VEZ = 5000; // shortcut: teto por troca, aumentar se um dia precisar mudar mais de uma vez só.

/** id => array(nome de hoje, nome novo), só das músicas da lista que mudam. Maiúscula e minúscula dão no mesmo. */
function cmidi_nomes_trocados($de, $para) {
    global $wpdb;
    list($join, $where) = cmidi_filtro_da_lista();
    $linhas = $wpdb->get_results("SELECT DISTINCT p.ID, p.post_title FROM {$wpdb->posts} p $join WHERE $where"
        . $wpdb->prepare(' AND (p.post_title LIKE %s OR p.post_title LIKE %s) ORDER BY p.post_title, p.ID', '%' . $wpdb->esc_like($de) . '%', '%&%;%'));
    $mudam = array();
    foreach ($linhas as $linha) {
        $nome = html_entity_decode($linha->post_title, ENT_QUOTES, 'UTF-8');
        $novo = preg_replace_callback('/' . preg_quote($de, '/') . '/iu', function () use ($para) { return $para; }, $nome, -1, $vezes);
        $novo = $vezes ? sanitize_text_field($novo) : $nome;
        if ($novo === $nome) continue;
        // Nome guardado com "&amp;" continua guardado assim.
        $mudam[(int) $linha->ID] = array($linha->post_title, $nome === $linha->post_title ? $novo : esc_html($novo));
    }
    return $mudam;
}

function cmidi_nome_lotes() {
    global $wpdb;
    return $wpdb->get_col("SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE 'cmidi\_nome\_lote\_%' ORDER BY option_name DESC");
}

add_action('wp_ajax_cm_admin_nomes', 'cm_admin_nomes_ajax');
function cm_admin_nomes_ajax() {
    cmidi_painel_verificar();
    global $wpdb;
    $fazer = sanitize_key($_POST['fazer'] ?? '');
    $de    = (string) wp_unslash($_POST['de'] ?? '');
    $para  = (string) wp_unslash($_POST['para'] ?? '');
    $ler   = function ($nome) { return html_entity_decode($nome, ENT_QUOTES, 'UTF-8'); };

    if ($fazer === 'ultimo') {
        $nome = cmidi_nome_lotes()[0] ?? '';
        $lote = $nome ? get_option($nome) : null;
        wp_send_json_success(array(
            'ultimo' => $lote ? array('lote' => $nome, 'de' => $lote['de'], 'para' => $lote['para'], 'total' => count($lote['nomes']), 'quando' => wp_date('d/m/Y H:i', $lote['quando'])) : null,
        ));
    }

    $nomes = array();
    if ($fazer === 'previa' || $fazer === 'trocar') {
        if (trim($de) === '' || !wp_check_invalid_utf8($de)) wp_send_json_error('Escreva o trecho que quer trocar.');
        $nomes = cmidi_nomes_trocados($de, $para);
        if (count($nomes) > CMIDI_NOMES_POR_VEZ) {
            wp_send_json_error('São ' . number_format_i18n(count($nomes)) . ' músicas, mais que o limite de ' . number_format_i18n(CMIDI_NOMES_POR_VEZ) . ' por vez. Filtre por artista, gênero ou mês.');
        }
        foreach ($nomes as $par) {
            if ($par[1] === '') wp_send_json_error('A música "' . $ler($par[0]) . '" ficaria sem nome. Nada foi alterado.');
        }
        $assinatura = md5(serialize($nomes));
    }
    if ($fazer === 'previa') {
        wp_send_json_success(array(
            'total'      => count($nomes),
            'assinatura' => $assinatura,
            'itens'      => array_map(function ($id, $par) use ($ler) {
                return array('id' => $id, 'antes' => $ler($par[0]), 'depois' => $ler($par[1]));
            }, array_slice(array_keys($nomes), 0, 100), array_slice($nomes, 0, 100)),
        ));
    }

    // Duas trocas ao mesmo tempo guardariam nomes antigos errados.
    if (!$wpdb->get_var("SELECT GET_LOCK('cmidi_nome_lote', 5)")) {
        wp_send_json_error('Outra troca de nome está em andamento. Tente de novo em instantes.');
    }
    $novo_lote = null;
    if ($fazer === 'trocar') {
        if (!$nomes || $assinatura !== ($_POST['assinatura'] ?? '')) {
            wp_send_json_error('A lista mudou desde a prévia. Nada foi alterado: veja a prévia de novo.');
        }
        $novo_lote = array('de' => $de, 'para' => $para, 'quando' => time(), 'nomes' => $nomes);
        $apagar    = array_slice(cmidi_nome_lotes(), 4);
    } elseif ($fazer === 'desfazer') {
        $nome = cmidi_nome_lotes()[0] ?? '';
        if (!$nome || $nome !== ($_POST['lote'] ?? '')) {
            wp_send_json_error('Essa troca já foi desfeita ou há outra mais nova. Recarregue a página.');
        }
        $nomes  = array_map('array_reverse', get_option($nome)['nomes']);
        $apagar = array($nome);
    } else {
        wp_send_json_error('Pedido inválido.');
    }

    // Ou muda tudo, ou não muda nada. Música editada no meio do caminho, ou depois da troca, fica como está.
    $mudadas = array();
    $wpdb->query('START TRANSACTION');
    try {
        if ($novo_lote && !add_option('cmidi_nome_lote_' . sprintf('%.4F', microtime(true)), $novo_lote, '', false)) {
            throw new RuntimeException('Não guardou os nomes antigos.');
        }
        foreach ($nomes as $id => $par) {
            $ok = $wpdb->query($wpdb->prepare("UPDATE {$wpdb->posts} SET post_title = %s WHERE ID = %d AND BINARY post_title = %s", $par[1], $id, $par[0]));
            if ($ok === false) throw new RuntimeException($wpdb->last_error);
            if ($ok) $mudadas[] = $id;
        }
        array_map('delete_option', $apagar);
        if ($wpdb->query('COMMIT') === false) throw new RuntimeException($wpdb->last_error);
    } catch (Throwable $erro) {
        $wpdb->query('ROLLBACK');
        wp_cache_flush(); // a opção do lote pode ter ficado só no cache
        error_log('Nome em lote: ' . $erro->getMessage());
        wp_send_json_error('Não deu certo e nenhum nome foi alterado. Tente de novo.');
    }
    wp_cache_delete_multiple($mudadas, 'posts');
    wp_cache_set_posts_last_changed();
    CentralMidi_DB::flush_midi_cache();
    wp_send_json_success(array('total' => count($mudadas)));
}
