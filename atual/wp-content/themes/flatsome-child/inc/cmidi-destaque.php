<?php
/**
 * [cmidi_destaque]: uma versão Central MIDI sorteada a cada visita, para ouvir e comprar no carrossel da home.
 */
if (!defined('ABSPATH')) exit;

add_shortcode('cmidi_destaque', 'cmidi_destaque');
function cmidi_destaque() {
    global $wpdb;
    $tabela = CentralMidi_DB::table_name();
    $filtro = "FROM {$wpdb->posts} p JOIN {$tabela} m ON m.product_id = p.ID AND m.demo_audio <> ''
               WHERE p.post_type = 'product' AND p.post_status = 'publish' AND p.post_title LIKE '%[cm]%'";
    $faixa  = $wpdb->get_row("SELECT MIN(product_id) AS menor, MAX(product_id) AS maior FROM {$tabela}");
    if (!$faixa || !$faixa->maior) return '';
    // shortcut: pega a primeira [CM] a partir de um ID sorteado, bem mais leve que ORDER BY RAND(); a chance não é igual para todas.
    $id = (int) $wpdb->get_var($wpdb->prepare("SELECT p.ID {$filtro} AND p.ID >= %d ORDER BY p.ID LIMIT 1", wp_rand((int) $faixa->menor, (int) $faixa->maior)))
       ?: (int) $wpdb->get_var("SELECT p.ID {$filtro} ORDER BY p.ID LIMIT 1");
    $produto = $id ? wc_get_product($id) : null;
    $midi    = $produto ? CentralMidi_DB::get_midi_by_product($id) : null;
    if (!$midi || empty($midi['demo_url'])) return '';

    $titulo  = get_the_title($id);
    $nome    = cmidi_clean_song_title($titulo);
    $artista = $midi['artista'] ?: 'Central MIDI';
    $foto    = !empty($midi['artista_foto_id']) ? wp_get_attachment_image((int) $midi['artista_foto_id'], 'medium', false, array('loading' => 'eager')) : '';

    // Numa linha só: o conteúdo da página passa pelo wpautop, que poria <p> e <br> no meio.
    return '<div class="cm-destaque cm-faixa" data-id="' . $id . '" data-title="' . esc_attr($nome) . '" data-artist="' . esc_attr($artista) . '" data-url="' . esc_url(get_permalink($id)) . '" data-audio="' . esc_url($midi['demo_url']) . '">'
        . '<button type="button" class="cm-destaque-disco cm-play-trigger" title="Ouvir Demo" aria-label="' . esc_attr("Ouvir demonstração de {$nome}") . '">'
        . '<span class="cm-destaque-rotulo cm-musica-capa">' . $foto . '</span><i class="ri-play-fill cm-icon-play"></i><i class="ri-pause-fill cm-icon-pause"></i></button>'
        . '<div class="cm-destaque-dados"><span class="cm-destaque-artista">' . esc_html($artista) . '</span>'
        . '<a class="cm-destaque-nome" href="' . esc_url(get_permalink($id)) . '">' . esc_html($nome) . cmidi_codigo_html($titulo) . '</a>'
        . '<div class="cm-destaque-compra"><span class="cm-musica-preco">' . wp_kses_post($produto->get_price_html()) . '</span>'
        . '<a href="?add-to-cart=' . $id . '" data-product_id="' . $id . '" class="cm-destaque-comprar add_to_cart_button ajax_add_to_cart" title="Comprar MIDI" data-com-icone><i class="ri-shopping-cart-line"></i> <span>Comprar</span></a></div></div></div>';
}
