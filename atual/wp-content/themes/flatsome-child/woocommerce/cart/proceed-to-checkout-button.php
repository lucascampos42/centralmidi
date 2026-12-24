<?php
/**
 * Botão do carrinho para a finalização.
 *
 * @package WooCommerce\Templates
 * @version 7.0.1
 */

defined( 'ABSPATH' ) || exit;
?>
<a href="<?php echo esc_url( wc_get_checkout_url() ); ?>" class="checkout-button button alt wc-forward">Ir para o pagamento</a>
<p class="cm-pagamento-seguro">Pagamento seguro. Seus arquivos são digitais, sem frete.</p>
