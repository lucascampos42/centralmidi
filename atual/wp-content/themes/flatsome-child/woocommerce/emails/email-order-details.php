<?php
/**
 * Pedido nos e-mails: andamento, músicas e total.
 *
 * @package WooCommerce\Templates\Emails
 * @version 11.2.0
 */

defined('ABSPATH') || exit;

$etapa = array('customer_on_hold_order' => 1, 'customer_processing_order' => 2, 'customer_completed_order' => 2)[$email->id ?? ''] ?? 0;
if ($etapa) : ?>
<table width="100%" class="cm-etapas" role="presentation" cellpadding="0" cellspacing="0" border="0"><tr>
    <?php foreach (array('Pedido recebido', 'Pagamento confirmado', 'MIDIs no seu e-mail') as $i => $nome) : ?>
        <td width="33%" valign="top" class="cm-etapa<?php echo $i < $etapa ? ' cm-feita' : ''; ?>"><?php echo ($i < $etapa ? '&#10003; ' : '') . esc_html($nome); ?></td>
    <?php endforeach; ?>
</tr></table>
<?php endif;

do_action('woocommerce_email_before_order_table', $order, $sent_to_admin, $plain_text, $email);

$numero = 'Pedido #' . $order->get_order_number();
?>
<table width="100%" class="cm-pedido" role="presentation" cellpadding="0" cellspacing="0" border="0"><tr>
    <td><h2><?php if ($sent_to_admin) : ?><a href="<?php echo esc_url($order->get_edit_order_url()); ?>"><?php echo esc_html($numero); ?></a><?php else : echo esc_html($numero); endif; ?></h2></td>
    <td align="right" class="cm-data"><?php echo esc_html(wc_format_datetime($order->get_date_created())); ?></td>
</tr></table>
<table width="100%" class="cm-itens" cellpadding="0" cellspacing="0" border="0">
    <?php foreach ($order->get_items() as $item_id => $item) :
        if (!apply_filters('woocommerce_order_item_visible', true, $item)) {
            continue;
        }
        $nome    = html_entity_decode($item->get_name(), ENT_QUOTES, 'UTF-8');
        $artista = strpos($nome, '/') !== false ? trim(strstr($nome, '/', true)) : '';
        $tipo    = preg_match('/#(RLM|L|M)\b/i', $nome, $m) ? array('RLM' => 'Letra e melodia', 'L' => 'Letra', 'M' => 'Melodia')[strtoupper($m[1])] : '';
        $selo    = preg_match_all('/\[([^\]]+)\]/', $nome, $m) ? str_replace('CM', 'Versão Central MIDI', implode(' ', $m[1])) : '';
        $detalhe = implode(', ', array_filter(array($tipo, $selo, $item->get_quantity() > 1 ? $item->get_quantity() . ' unidades' : '')));
        ?>
        <tr>
            <td class="cm-item">
                <?php // A loja procura o arquivo pelo nome completo, com #RLM e [CM]. ?>
                <strong class="cm-musica"><?php echo esc_html($sent_to_admin ? $nome : cmidi_clean_song_title($nome)); ?></strong>
                <?php if ($artista && !$sent_to_admin) : ?><br><span class="cm-artista"><?php echo esc_html($artista); ?></span><?php endif; ?>
                <?php if ($detalhe) : ?><br><span class="cm-tipo"><?php echo esc_html($detalhe); ?></span><?php endif; ?>
                <?php
                do_action('woocommerce_order_item_meta_start', $item_id, $item, $order, $plain_text);
                wc_display_item_meta($item);
                do_action('woocommerce_order_item_meta_end', $item_id, $item, $order, $plain_text);
                ?>
            </td>
            <td class="cm-item cm-preco" align="right" valign="top"><?php echo wp_kses_post($order->get_formatted_line_subtotal($item)); ?></td>
        </tr>
    <?php endforeach; ?>
</table>
<table width="100%" class="cm-totais" cellpadding="0" cellspacing="0" border="0">
    <?php
    $totais = $order->get_order_item_totals();
    // Subtotal igual ao total não informa nada.
    if (isset($totais['cart_subtotal']) && !array_diff_key($totais, array_flip(array('cart_subtotal', 'order_total', 'payment_method')))) {
        unset($totais['cart_subtotal']);
    }
    foreach ($totais as $chave => $linha) :
        $classe = 'order_total' === $chave ? 'cm-total' : 'cm-parcela'; ?>
        <tr>
            <td class="<?php echo esc_attr($classe); ?>"><?php echo wp_kses_post(rtrim($linha['label'], ':')); ?></td>
            <td class="<?php echo esc_attr($classe); ?>" align="right"><?php echo wp_kses_post($linha['value']); ?></td>
        </tr>
    <?php endforeach; ?>
</table>
<?php if ($order->get_customer_note()) : ?>
    <p class="cm-nota"><strong>Observação do pedido</strong><br><?php echo wp_kses(nl2br(wc_wptexturize_order_note($order->get_customer_note())), array('br' => array())); ?></p>
<?php endif;

do_action('woocommerce_email_after_order_table', $order, $sent_to_admin, $plain_text, $email);
