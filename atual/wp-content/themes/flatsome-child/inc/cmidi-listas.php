<?php
/**
 * Ordem e filtros das listas de MIDIs: catálogo, busca, gênero, mês e artista.
 * Tudo vem da URL (?ordem=&genero=&mes=), então paginação e rolagem infinita já funcionam.
 */
defined('ABSPATH') || exit;

/** O que esta página já fixa: 'artista', 'genero', 'mes' ou '' (catálogo e busca). Falso quando não é lista de MIDIs. */
function cmidi_lista_tipo($query) {
    if ($query->is_tax('genero_musical')) return 'genero';
    if ($query->is_tax('mes_de_lancamento')) return 'mes';
    if ($query->is_tax('product_cat')) return 'artista';
    if ($query->is_post_type_archive('product') || ($query->is_search() && 'product' === $query->get('post_type'))) return '';
    return false;
}

function cmidi_lista_ordens($tipo) {
    return array_diff_key(array(
        'cantor'    => 'Artista (A–Z)',
        'nome'      => 'Música (A–Z)',
        'nome-desc' => 'Música (Z–A)',
        'data'      => 'Lançamento mais novo',
        'genero'    => 'Gênero (A–Z)',
        'menor'     => 'Menor preço',
        'maior'     => 'Maior preço',
    ), array(array('artista' => 'cantor', 'mes' => 'data')[$tipo] ?? $tipo => 1));
}

/** Escolhas da URL, já conferidas. Sem escolha, vale a ordem por artista (na página do artista, por música). */
function cmidi_lista_escolhas($tipo) {
    $pegar = function ($campo) {
        return isset($_GET[$campo]) && is_string($_GET[$campo]) ? sanitize_key(wp_unslash($_GET[$campo])) : '';
    };
    $ordens = cmidi_lista_ordens($tipo);
    $ordem  = $pegar('ordem');
    return array(
        'ordem'  => isset($ordens[$ordem]) ? $ordem : key($ordens),
        'genero' => $tipo === 'genero' ? 0 : absint($pegar('genero')),
        'mes'    => $tipo !== 'mes' && preg_match('/^\d{4}(0[1-9]|1[0-2])$/', $pegar('mes')) ? $pegar('mes') : '',
    );
}

add_filter('posts_clauses', 'cmidi_lista_consulta', 20, 2);
function cmidi_lista_consulta($partes, $query) {
    global $wpdb;
    if (is_admin() || !$query->is_main_query() || ($tipo = cmidi_lista_tipo($query)) === false) {
        return $partes;
    }
    $e = cmidi_lista_escolhas($tipo);
    $p = $wpdb->posts;

    $partes['join'] .= ' LEFT JOIN ' . CentralMidi_DB::table_name() . " cm_m ON cm_m.product_id = {$p}.ID"
        . ' LEFT JOIN ' . CentralMidi_DB::artistas_table_name() . ' cm_a ON cm_a.id = cm_m.artista_id';
    if ($e['genero']) {
        $partes['where'] .= $wpdb->prepare(' AND cm_m.genero_id = %d', $e['genero']);
    }
    if ($e['mes']) {
        $partes['where'] .= $wpdb->prepare(' AND cm_m.ano_lancamento = %d AND cm_m.mes_lancamento = %d', substr($e['mes'], 0, 4), substr($e['mes'], 4));
    }

    // O título é "ARTISTA/Música": a música começa depois da primeira barra.
    $musica = "TRIM(SUBSTRING({$p}.post_title, LOCATE('/', {$p}.post_title) + 1))";
    $cantor = "cm_a.nome IS NULL, cm_a.nome, {$musica}";
    switch ($e['ordem']) {
        case 'nome':
            $ordem = $musica;
            break;
        case 'nome-desc':
            $ordem = "{$musica} DESC";
            break;
        case 'data':
            $ordem = "cm_m.ano_lancamento DESC, cm_m.mes_lancamento DESC, {$cantor}";
            break;
        case 'genero':
            $partes['join'] .= ' LEFT JOIN ' . CentralMidi_DB::generos_table_name() . ' cm_g ON cm_g.id = cm_m.genero_id';
            $ordem = "cm_g.nome IS NULL, TRIM(REPLACE(cm_g.nome, '*', '')), {$cantor}";
            break;
        case 'menor':
        case 'maior':
            $partes['join'] .= " LEFT JOIN {$wpdb->wc_product_meta_lookup} cm_p ON cm_p.product_id = {$p}.ID";
            $ordem = 'cm_p.min_price IS NULL, cm_p.min_price ' . ($e['ordem'] === 'maior' ? 'DESC' : 'ASC') . ", {$cantor}";
            break;
        default:
            $ordem = $cantor;
    }
    // O ID desempata: sem ele uma música poderia repetir ou sumir entre as páginas.
    $partes['orderby'] = cmidi_casa_primeiro("{$ordem}, {$p}.ID", $query);
    return $partes;
}

// Filtro que deixa uma música só continua mostrando a lista, em vez de pular para a página dela.
add_filter('woocommerce_redirect_single_search_result', function ($pular) {
    return $pular && !isset($_GET['ordem']);
});

/** Barra com a ordem e os filtros. Na home ($inicio) ela leva para o catálogo completo. */
function cmidi_barra_listas($inicio = false) {
    global $wp_query;
    $tipo = $inicio ? '' : cmidi_lista_tipo($wp_query);
    if ($tipo === false) {
        return;
    }
    $e        = cmidi_lista_escolhas($tipo);
    $filtrado = $e['genero'] || $e['mes'];
    if (!$inicio && !$filtrado && $wp_query->found_posts < 2) {
        return;
    }
    $padrao = $inicio || ($wp_query->is_search() && empty($_GET['ordem']));
    $busca  = !$inicio && $wp_query->is_search();
    $objeto = $inicio || $busca || $tipo === '' ? null : get_queried_object();
    $url    = $busca ? home_url('/') : ($objeto instanceof WP_Term ? get_term_link($objeto) : home_url('/midis/'));
    $limpar = $busca ? add_query_arg(array('s' => rawurlencode(get_search_query(false)), 'post_type' => 'product'), $url) : $url;
    ?>
    <form class="cm-listas" method="get" action="<?php echo esc_url($url); ?>">
        <?php if ($busca) : ?>
            <input type="hidden" name="s" value="<?php echo esc_attr(get_search_query(false)); ?>">
            <input type="hidden" name="post_type" value="product">
        <?php endif; ?>
        <label>Ordenar por
            <select name="ordem" onchange="this.form.requestSubmit()">
                <?php if ($inicio || $busca) : ?>
                    <option value=""><?php echo $inicio ? 'Escolha a ordem' : 'Central MIDI primeiro'; ?></option>
                <?php endif; ?>
                <?php foreach (cmidi_lista_ordens($tipo) as $valor => $nome) : ?>
                    <option value="<?php echo esc_attr($valor); ?>" <?php selected(!$padrao && $e['ordem'] === $valor); ?>><?php echo esc_html($nome); ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <?php if ($tipo !== 'genero') : ?>
            <label>Gênero
                <select name="genero" class="<?php echo $e['genero'] ? 'ativo' : ''; ?>" onchange="this.form.requestSubmit()">
                    <option value="">Todos</option>
                    <?php foreach (CentralMidi_DB::get_generos_com_contagem() as $g) : if (!$g['qtd']) continue; ?>
                        <option value="<?php echo (int) $g['id']; ?>" <?php selected($e['genero'], $g['id']); ?>><?php echo esc_html(trim(str_replace('*', '', $g['nome']))); ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
        <?php endif; ?>
        <?php if ($tipo !== 'mes') : ?>
            <label>Mês de lançamento
                <select name="mes" class="<?php echo $e['mes'] ? 'ativo' : ''; ?>" onchange="this.form.requestSubmit()">
                    <option value="">Todos</option>
                    <?php foreach (CentralMidi_DB::get_meses_disponiveis() as $m) : $valor = sprintf('%04d%02d', $m['ano'], $m['mes']); ?>
                        <option value="<?php echo esc_attr($valor); ?>" <?php selected($e['mes'], $valor); ?>><?php echo esc_html(CentralMidi_DB::mes_nome($m['mes']) . ' ' . $m['ano']); ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
        <?php endif; ?>
        <?php if ($filtrado) : ?>
            <a class="cm-btn-catalog-link" href="<?php echo esc_url($limpar); ?>"><i class="ri-close-line" aria-hidden="true"></i> Limpar filtros</a>
        <?php endif; ?>
        <noscript><button type="submit" class="cm-btn-catalog-link">Aplicar</button></noscript>
    </form>
    <?php
}
