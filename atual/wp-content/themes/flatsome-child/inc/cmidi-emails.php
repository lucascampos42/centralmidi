<?php
/**
 * E-mails da loja com a marca da Central MIDI. O molde fica em woocommerce/emails/.
 * Logo, rodapé, assunto, título e mensagem final: WooCommerce → Configurações → E-mails.
 */

if (!defined('ABSPATH')) {
    exit;
}

add_filter('woocommerce_email_styles', function ($css) {
    return $css . '
        #outer_wrapper { background-color: #e6eaf0; }
        .cm-fora { padding: 32px 12px; }
        .cm-carta { width: 100%; max-width: 600px; border-radius: 18px; overflow: hidden; background-color: #ffffff; }
        .cm-topo { background-color: #0b1120; padding: 34px 40px 26px; }
        .cm-logo { color: #e0c27a; font-size: 20px; font-weight: bold; text-decoration: none; }
        .cm-logo img { margin: 0; display: block; height: auto; }
        .cm-topo h1 { color: #ffffff; font-size: 36px; line-height: 1.12; font-weight: bold; letter-spacing: -1px; margin: 34px 0 0; text-align: left; text-shadow: none; }
        .cm-pauta { background-color: #0b1120; padding: 0 0 22px; }
        .cm-linha { border-top: 1px solid #6b5c37; height: 7px; line-height: 7px; font-size: 1px; }
        #body_content.cm-corpo { padding: 34px 40px 38px; background-color: #ffffff; }
        #body_content_inner { color: #334155; font-size: 16px; line-height: 1.6; text-align: left; }
        #body_content p { margin: 0 0 14px; }
        .email-introduction { padding-bottom: 14px; }
        .email-introduction .hr { display: none; }
        .email-introduction a { display: inline-block; background-color: #e0c27a; color: #0b1120; font-weight: bold; text-decoration: none; padding: 14px 26px; border-radius: 10px; }
        #body_content table.cm-etapas { margin: 6px 0 34px; }
        #body_content table td.cm-etapa { border-top: 4px solid #dbe1ea; padding: 10px 8px 0 0; font-size: 13px; line-height: 1.35; color: #64748b; }
        #body_content table td.cm-feita { border-top-color: #e0c27a; color: #0b1120; font-weight: bold; }
        #body_content table.cm-pedido td { padding: 0 0 10px; vertical-align: bottom; }
        .cm-pedido h2 { margin: 0; font-size: 20px; color: #0b1120; }
        #body_content table td.cm-data { font-size: 14px; color: #64748b; }
        #body_content table td.cm-item { padding: 16px 0; border-top: 1px solid #e2e8f0; line-height: 1.45; }
        .cm-musica { font-size: 17px; color: #0b1120; }
        .cm-artista { font-size: 14px; color: #475569; }
        .cm-tipo { font-size: 13px; color: #7a5c12; }
        #body_content table td.cm-preco { font-size: 16px; color: #0b1120; white-space: nowrap; padding-left: 16px; }
        #body_content table.cm-totais { border-top: 2px solid #0b1120; margin-bottom: 30px; }
        #body_content table td.cm-parcela { padding: 6px 0; font-size: 14px; color: #64748b; }
        #body_content table td.cm-total { padding: 14px 0 6px; font-size: 24px; font-weight: bold; color: #0b1120; }
        #body_content table td.email-additional-content { background-color: #f1f4f8; border-radius: 12px; padding: 22px 24px 10px; font-size: 15px; color: #334155; }
        #body_content .email-additional-content p { text-align: left; margin: 0 0 12px; }
        .cm-rodape { width: 100%; max-width: 600px; }
        .cm-topo, #credit { font-family: Helvetica, Roboto, Arial, sans-serif; }
        #credit { padding: 22px 12px 8px; font-size: 13px; line-height: 1.6; color: #64748b; text-align: center; border: 0; }
        #credit a { color: #64748b; }
        .wcpix-p { word-break: break-all; }
        @media screen and (max-width: 600px) {
            .cm-fora { padding: 0 !important; }
            .cm-carta { border-radius: 0 !important; }
            .cm-etapa { font-size: 12px !important; }
            .cm-topo { padding: 26px 22px 20px !important; }
            .cm-topo h1 { font-size: 30px !important; }
            #body_content.cm-corpo { padding: 26px 22px 30px !important; }
            #body_content_inner { font-size: 16px !important; }
        }
    ';
}, 20);

// Propaganda do aplicativo do WooCommerce no fim do aviso de novo pedido.
add_action('woocommerce_email', function ($mailer) {
    if (isset($mailer->emails['WC_Email_New_Order'])) {
        remove_action('woocommerce_email_footer', array($mailer->emails['WC_Email_New_Order'], 'mobile_messaging'), 9);
    }
});

// O endereço de cobrança só interessa à loja.
add_action('woocommerce_email_customer_details', function ($order, $para_loja = false) {
    $acao = array(WC()->mailer(), 'email_addresses');
    remove_action('woocommerce_email_customer_details', $acao, 20);
    if ($para_loja) {
        add_action('woocommerce_email_customer_details', $acao, 20, 4);
    }
}, 1, 2);

add_filter('woocommerce_email_body_display_section_divider', '__return_false');

// A abertura destes e-mails é fixa no WooCommerce; aqui os MIDIs vão por e-mail, enviados pela equipe.
add_filter('gettext_woocommerce', function ($traducao, $texto) {
    static $trocas = array(
        'We have finished processing your order.' => 'Seu pagamento foi confirmado. Obrigado pela compra!',
        'Just to let you know &mdash; we’ve received your order, and it is now being processed.' => 'Seu pagamento foi confirmado. Obrigado pela compra!',
        'We’ve received your order and it’s currently on hold until we can confirm your payment has been processed.' => 'Recebemos o seu pedido. Assim que o pagamento for confirmado, nossa equipe prepara os seus arquivos MIDI.',
        'Here’s a reminder of what you’ve ordered:' => 'Veja como está o seu pedido:',
        'Thanks for creating an account on %s. Here’s a copy of your user details.' => 'Sua conta na %s foi criada.',
        'You can access your account area to view orders, change your password, and more via the link below:' => 'Nela você acompanha seus pedidos e altera seus dados.',
        'Someone has requested a new password for the following account on %s:' => 'Recebemos um pedido de nova senha para esta conta na %s:',
        'If you didn’t make this request, just ignore this email. If you’d like to proceed, reset your password via the link below:' => 'Se foi você, crie a nova senha pelo botão abaixo.',
    );
    return $trocas[$texto] ?? $traducao;
}, 10, 2);
