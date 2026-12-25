<?php
/**
 * Topo dos e-mails da loja: logo e título na mesma faixa escura.
 *
 * @package WooCommerce\Templates\Emails
 * @version 10.7.0
 */

defined('ABSPATH') || exit;

$loja = $store_name ?? get_bloginfo('name', 'display');
$topo = cmidi_email_cores()['topo'];
$logo = get_option('woocommerce_email_header_image');
if (apply_filters('woocommerce_is_email_preview', false)) {
    $provisoria = get_transient('woocommerce_email_header_image');
    $logo = false !== $provisoria ? $provisoria : $logo;
}
?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=<?php bloginfo('charset'); ?>" />
    <meta content="width=device-width, initial-scale=1.0" name="viewport">
    <title><?php echo esc_html($loja); ?></title>
</head>
<body leftmargin="0" marginwidth="0" topmargin="0" marginheight="0" offset="0">
<table width="100%" id="outer_wrapper" role="presentation" cellpadding="0" cellspacing="0" border="0"><tr><td align="center" class="cm-fora">
<table width="600" class="cm-carta" role="presentation" cellpadding="0" cellspacing="0" border="0">
    <tr><td class="cm-topo" bgcolor="<?php echo esc_attr($topo); ?>">
        <a href="<?php echo esc_url(home_url('/')); ?>" class="cm-logo"><?php if ($logo) : ?><img src="<?php echo esc_url($logo); ?>" width="<?php echo (int) get_option('woocommerce_email_header_image_width', 200); ?>" alt="<?php echo esc_attr($loja); ?>"><?php else : echo esc_html($loja); endif; ?></a>
        <h1><?php echo esc_html($email_heading); ?></h1>
    </td></tr>
    <tr><td class="cm-pauta" bgcolor="<?php echo esc_attr($topo); ?>"><?php for ($i = 0; $i < 5; $i++) : ?><div class="cm-linha">&nbsp;</div><?php endfor; ?></td></tr>
    <tr><td id="body_content" class="cm-corpo" bgcolor="#ffffff"><div id="body_content_inner">
