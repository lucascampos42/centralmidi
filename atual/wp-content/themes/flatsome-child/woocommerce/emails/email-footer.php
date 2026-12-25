<?php
/**
 * Fim dos e-mails da loja.
 *
 * @package WooCommerce\Templates\Emails
 * @version 10.4.0
 */

defined('ABSPATH') || exit;

$rodape = get_option('woocommerce_email_footer_text');
if (apply_filters('woocommerce_is_email_preview', false)) {
    $provisorio = get_transient('woocommerce_email_footer_text');
    $rodape = false !== $provisorio ? $provisorio : $rodape;
}
?>
    </div></td></tr>
</table>
<table width="600" class="cm-rodape" role="presentation" cellpadding="0" cellspacing="0" border="0"><tr><td id="credit" align="center">
    <?php echo wp_kses_post(wpautop(wptexturize(apply_filters('woocommerce_email_footer_text', $rodape, $email ?? null)))); ?>
</td></tr></table>
</td></tr></table>
</body>
</html>
