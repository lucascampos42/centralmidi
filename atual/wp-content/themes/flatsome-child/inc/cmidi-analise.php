<?php
/**
 * Google Analytics: "viu a música" (view_item) e "iniciou o pagamento" (begin_checkout).
 * Adicionar ao carrinho e compra quem envia é o Site Kit. Os dados ficam no <main>, para valer
 * também quando a página troca sem recarregar; quem envia é assets/js/analise.js.
 */
if (!defined('ABSPATH')) exit;

function cmidi_analise($evento, $linhas) {
    $itens = array();
    $total = 0;
    foreach ($linhas as $linha) {
        $preco   = round((float) $linha['valor'], 2);
        $total  += $preco * $linha['quantidade'];
        $itens[] = array('item_id' => (string) $linha['produto']->get_id(), 'item_name' => $linha['produto']->get_name(), 'price' => $preco, 'quantity' => $linha['quantidade']);
    }
    if (!$itens) return;
    $dados = array('currency' => get_woocommerce_currency(), 'value' => round($total, 2), 'items' => $itens);
    printf('<span hidden data-cm-analise="%s" data-cm-dados="%s"></span>', esc_attr($evento), esc_attr(wp_json_encode($dados)));
}

function cmidi_analise_musica($produto) {
    if ($produto instanceof WC_Product) cmidi_analise('view_item', array(array('produto' => $produto, 'valor' => $produto->get_price(), 'quantidade' => 1)));
}

add_action('woocommerce_before_checkout_form', function () {
    $linhas = array();
    foreach (WC()->cart->get_cart() as $item) {
        $quantidade = max(1, (int) $item['quantity']);
        $linhas[] = array('produto' => $item['data'], 'valor' => $item['line_total'] / $quantidade, 'quantidade' => $quantidade);
    }
    cmidi_analise('begin_checkout', $linhas);
});

add_action('wp_enqueue_scripts', function () { cmidi_enqueue_script('analise'); });

// O Site Kit só acha o preço de botões padrão do WooCommerce; sem isto o "adicionar ao carrinho" vai sem valor.
add_filter('woocommerce_add_to_cart_fragments', function ($partes) {
    $produto = did_action('woocommerce_ajax_added_to_cart') ? wc_get_product(absint($_POST['product_id'] ?? 0)) : null;
    if ($produto) {
        $partes['cm_analise'] = wp_json_encode(array(
            'id'       => $produto->get_id(),
            'name'     => $produto->get_title(),
            'price'    => (int) round((float) $produto->get_price() * 10 ** wc_get_price_decimals()),
            'quantity' => 1,
        ));
    }
    return $partes;
});
