<?php
/**
 * E-mails da loja com a marca da Central MIDI. O molde fica em woocommerce/emails/.
 * Os textos são os do WooCommerce (Configurações → E-mails); a aba E-mails do painel grava no mesmo lugar.
 */

if (!defined('ABSPATH')) {
    exit;
}

/** Cores escolhidas no painel, com o texto que dá leitura sobre cada uma. */
function cmidi_email_cores() {
    $topo     = sanitize_hex_color(get_option('cmidi_email_cor_topo')) ?: '#0b1120';
    $destaque = sanitize_hex_color(get_option('cmidi_email_cor_destaque')) ?: '#e0c27a';
    $meio     = array_map(function ($a, $b) { return (int) round((hexdec($a) + hexdec($b)) / 2); }, str_split(substr($topo, 1), 2), str_split(substr($destaque, 1), 2));
    return array(
        'topo'        => $topo,
        'destaque'    => $destaque,
        'pauta'       => vsprintf('#%02x%02x%02x', $meio),
        'no_topo'     => wc_light_or_dark($topo, '#0b1120', '#ffffff'),
        'no_destaque' => wc_light_or_dark($destaque, '#0b1120', '#ffffff'),
    );
}

add_filter('woocommerce_email_styles', function ($css) {
    $cor = cmidi_email_cores();
    return $css . '
        #outer_wrapper { background-color: #e6eaf0; }
        .cm-fora { padding: 32px 12px; }
        .cm-carta { width: 100%; max-width: 600px; border-radius: 18px; overflow: hidden; background-color: #ffffff; }
        .cm-topo { background-color: ' . $cor['topo'] . '; padding: 34px 40px 26px; }
        .cm-logo { color: ' . $cor['no_topo'] . '; font-size: 20px; font-weight: bold; text-decoration: none; }
        .cm-logo img { margin: 0; display: block; height: auto; }
        .cm-topo h1 { color: ' . $cor['no_topo'] . '; font-size: 36px; line-height: 1.12; font-weight: bold; letter-spacing: -1px; margin: 34px 0 0; text-align: left; text-shadow: none; }
        .cm-pauta { background-color: ' . $cor['topo'] . '; padding: 0 0 22px; }
        .cm-linha { border-top: 1px solid ' . $cor['pauta'] . '; height: 7px; line-height: 7px; font-size: 1px; }
        #body_content.cm-corpo { padding: 34px 40px 38px; background-color: #ffffff; }
        #body_content_inner { color: #334155; font-size: 16px; line-height: 1.6; text-align: left; }
        #body_content p { margin: 0 0 14px; }
        .email-introduction { padding-bottom: 14px; }
        .email-introduction .hr { display: none; }
        .email-introduction a { display: inline-block; background-color: ' . $cor['destaque'] . '; color: ' . $cor['no_destaque'] . '; font-weight: bold; text-decoration: none; padding: 14px 26px; border-radius: 10px; }
        #body_content table.cm-etapas { margin: 6px 0 34px; }
        #body_content table td.cm-etapa { border-top: 4px solid #dbe1ea; padding: 10px 8px 0 0; font-size: 13px; line-height: 1.35; color: #64748b; }
        #body_content table td.cm-feita { border-top-color: ' . $cor['destaque'] . '; color: #0b1120; font-weight: bold; }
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

/**
 * ABA E-MAILS DO PAINEL
 */

/** id => nome, quando sai. */
function cmidi_emails_do_painel() {
    return array(
        'customer_on_hold_order'    => array('Pedido recebido', 'Quando o pedido é feito e falta confirmar o pagamento.'),
        'customer_processing_order' => array('Pagamento confirmado', 'Quando o pedido passa para "Processando".'),
        'customer_completed_order'  => array('Pedido concluído', 'Quando o pedido passa para "Concluído".'),
        'customer_failed_order'     => array('Pagamento não aprovado', 'Quando o pagamento é recusado.'),
        'customer_cancelled_order'  => array('Pedido cancelado', 'Quando o pedido é cancelado.'),
        'customer_refunded_order'   => array('Pedido reembolsado', 'Quando o valor inteiro é devolvido.'),
        'customer_note'             => array('Recado no pedido', 'Quando a loja escreve uma observação para o cliente.'),
        'customer_new_account'      => array('Conta criada', 'Quando o cliente cria a conta.'),
        'customer_reset_password'   => array('Nova senha', 'Quando o cliente esquece a senha.'),
        'new_order'                 => array('Novo pedido', 'Aviso para a loja a cada pedido.'),
        'cancelled_order'           => array('Pedido cancelado', 'Aviso para a loja.'),
        'failed_order'              => array('Pagamento não aprovado', 'Aviso para a loja.'),
    );
}

/** O reembolso guarda dois textos, um para o valor inteiro e outro para parte dele. */
function cmidi_email_campo($id, $campo) {
    return 'customer_refunded_order' === $id && 'additional_content' !== $campo ? $campo . '_full' : $campo;
}

function cmidi_email_achar($id) {
    if (isset(cmidi_emails_do_painel()[$id])) {
        foreach (WC()->mailer()->get_emails() as $email) {
            if ($email->id === $id) {
                return $email;
            }
        }
    }
    wp_send_json_error('E-mail não encontrado.');
}

/** Textos vindos do painel, já limpos. */
function cmidi_email_textos() {
    $textos = array(
        'subject' => sanitize_text_field(wp_unslash($_POST['assunto'] ?? '')),
        'heading' => sanitize_text_field(wp_unslash($_POST['titulo'] ?? '')),
    );
    if ('' === $textos['subject'] || '' === $textos['heading']) {
        wp_send_json_error('Preencha o assunto e o título.');
    }
    $textos['additional_content'] = trim(wp_kses(
        str_replace(array('&nbsp;', "\xc2\xa0"), ' ', wp_unslash($_POST['mensagem'] ?? '')),
        array('p' => array(), 'br' => array(), 'strong' => array(), 'b' => array(), 'em' => array(), 'i' => array(), 'a' => array('href' => array())),
        array('http', 'https', 'mailto', 'tel')
    ));
    return $textos;
}

/** Aparência vinda do painel, já limpa. */
function cmidi_email_aparencia() {
    $topo     = sanitize_hex_color(wp_unslash($_POST['topo'] ?? ''));
    $destaque = sanitize_hex_color(wp_unslash($_POST['destaque'] ?? ''));
    if (!$topo || !$destaque) {
        wp_send_json_error('Cor inválida.');
    }
    $rodape = make_clickable(nl2br(sanitize_textarea_field(wp_unslash($_POST['rodape'] ?? '')), false));
    if (false === strpos($rodape, '<a ')) {
        $site   = wp_parse_url(home_url(), PHP_URL_HOST);
        $rodape = str_replace($site, '<a href="' . esc_url(home_url('/')) . '">' . $site . '</a>', $rodape);
    }
    return array(
        'cmidi_email_cor_topo'          => $topo,
        'cmidi_email_cor_destaque'      => $destaque,
        'woocommerce_email_footer_text' => str_replace(array("\r", "\n"), '', $rodape),
    );
}

/** Monta o e-mail com dados inventados. $textos e $aparencia valem só nesta montagem. */
function cmidi_email_montar($id, $textos = array(), $aparencia = array()) {
    $email = cmidi_email_achar($id);
    foreach ($aparencia as $opcao => $valor) {
        add_filter("pre_option_$opcao", function () use ($valor) { return $valor; });
    }
    remove_action('woocommerce_email_order_details', array(WC()->mailer(), 'order_downloads'), 10);
    add_filter('woocommerce_email_preview_show_shipping_details', '__return_false');
    add_filter('woocommerce_email_preview_dummy_address', function () {
        return array('first_name' => 'Maria', 'last_name' => 'Exemplo', 'email' => 'maria@exemplo.com', 'phone' => '(31) 90000-0000', 'country' => 'BR');
    });
    add_filter('woocommerce_email_preview_dummy_order', function ($pedido) {
        $pedido->remove_order_items('line_item');
        foreach (array('ROBERTO CARLOS/Emoções#RLM', 'QUEEN/Innuendo#M [CM]') as $nome) {
            $item = new WC_Order_Item_Product();
            $item->set_props(array('name' => $nome, 'quantity' => 1, 'subtotal' => 20, 'total' => 20));
            $pedido->add_item($item);
        }
        $pedido->set_currency(get_woocommerce_currency());
        $pedido->set_discount_total(0);
        $pedido->set_total(40);
        $pedido->set_payment_method_title('Pix');
        $pedido->set_customer_note('');
        return $pedido;
    });
    add_filter('woocommerce_prepare_email_for_preview', function ($email) use ($textos) {
        foreach ($textos as $campo => $valor) {
            $email->settings[cmidi_email_campo($email->id, $campo)] = $valor;
        }
        if (property_exists($email, 'user_display_name')) {
            $email->user_display_name = 'Maria';
            $email->user_login        = 'maria';
        }
        if ('customer_note' === $email->id) {
            $email->customer_note = 'Seus arquivos já foram enviados. Qualquer dúvida, é só responder.';
        }
        return $email;
    });
    if ('customer_on_hold_order' === $id) {
        add_action('woocommerce_email_before_order_table', function () {
            echo '<p style="background:#f1f4f8;border-radius:12px;padding:40px 24px;margin:0 0 34px;text-align:center;color:#64748b">No Pix, o QR Code e o código para copiar entram aqui.</p>';
        });
    }
    $previa = new Automattic\WooCommerce\Internal\Admin\EmailPreview\EmailPreview();
    $previa->set_email_type(get_class($email));
    return array('assunto' => wp_specialchars_decode($previa->get_subject(), ENT_QUOTES), 'html' => $previa->render());
}

/** O que a tela mandou para prévia ou teste: textos de um e-mail ou a aparência de todos. */
function cmidi_email_montar_do_post() {
    if ('aparencia' === ($_POST['id'] ?? '')) {
        return cmidi_email_montar('customer_completed_order', array(), cmidi_email_aparencia());
    }
    return cmidi_email_montar(sanitize_key($_POST['id'] ?? ''), cmidi_email_textos());
}

add_action('wp_ajax_cm_admin_emails', function () {
    cmidi_painel_verificar();
    $itens = array();
    foreach (cmidi_emails_do_painel() as $id => $info) {
        $email   = cmidi_email_achar($id);
        $itens[] = array(
            'id'       => $id,
            'nome'     => $info[0],
            'quando'   => $info[1],
            'ligado'   => 'yes' === $email->enabled,
            'para'     => $email->is_customer_email() ? '' : $email->get_recipient(),
            'assunto'  => $email->get_option(cmidi_email_campo($id, 'subject')) ?: $email->get_default_subject(),
            'titulo'   => $email->get_option(cmidi_email_campo($id, 'heading')) ?: $email->get_default_heading(),
            'mensagem' => wpautop($email->get_option('additional_content', $email->get_default_additional_content())),
        );
    }
    $cor = cmidi_email_cores();
    wp_send_json_success(array(
        'itens'     => $itens,
        'aparencia' => array(
            'topo'     => $cor['topo'],
            'destaque' => $cor['destaque'],
            'logo'     => (string) get_option('woocommerce_email_header_image'),
            'rodape'   => html_entity_decode(wp_strip_all_tags(preg_replace('#<br\s*/?>#i', "\n", get_option('woocommerce_email_footer_text'))), ENT_QUOTES, 'UTF-8'),
        ),
        'teste'     => wp_get_current_user()->user_email,
    ));
});

add_action('wp_ajax_cm_admin_email_previa', function () {
    cmidi_painel_verificar();
    wp_send_json_success(cmidi_email_montar_do_post());
});

add_action('wp_ajax_cm_admin_email_teste', function () {
    cmidi_painel_verificar();
    $para = sanitize_email(wp_unslash($_POST['para'] ?? ''));
    if (!is_email($para)) {
        wp_send_json_error('Confira o endereço de e-mail do teste.');
    }
    $pronto = cmidi_email_montar_do_post();
    if (!WC()->mailer()->send($para, '[TESTE] ' . $pronto['assunto'], $pronto['html'])) {
        wp_send_json_error('O servidor não conseguiu enviar o teste.');
    }
    wp_send_json_success();
});

add_action('wp_ajax_cm_admin_email_salvar', function () {
    cmidi_painel_verificar();
    $id = sanitize_key($_POST['id'] ?? '');

    if ('aparencia' === $id) {
        $opcoes = cmidi_email_aparencia();
        if (!empty($_FILES['logo']['name'])) {
            require_once ABSPATH . 'wp-admin/includes/image.php';
            require_once ABSPATH . 'wp-admin/includes/file.php';
            require_once ABSPATH . 'wp-admin/includes/media.php';
            // Sem WebP: parte dos programas de e-mail não mostra.
            $anexo = media_handle_upload('logo', 0, array(), array('test_form' => false, 'mimes' => array('png' => 'image/png', 'jpg|jpeg' => 'image/jpeg')));
            if (is_wp_error($anexo)) {
                wp_send_json_error('Logo não enviada: use PNG ou JPG.');
            }
            $opcoes['woocommerce_email_header_image'] = wp_get_attachment_url($anexo);
        }
        foreach ($opcoes as $opcao => $valor) {
            update_option($opcao, $valor);
        }
        wp_send_json_success(array('logo' => (string) get_option('woocommerce_email_header_image')));
    }

    $email = cmidi_email_achar($id);
    if (isset($_POST['ligado'])) {
        if ('customer_reset_password' === $id) {
            wp_send_json_error('Este e-mail precisa ficar ligado: sem ele o cliente não recupera a senha.');
        }
        $mudou = array('enabled' => '1' === $_POST['ligado'] ? 'yes' : 'no');
    } else {
        $mudou = array();
        foreach (cmidi_email_textos() as $campo => $valor) {
            $mudou[cmidi_email_campo($id, $campo)] = $valor;
        }
    }
    $atual = get_option($email->get_option_key());
    update_option($email->get_option_key(), array_merge(is_array($atual) ? $atual : array('enabled' => $email->enabled, 'email_type' => 'html'), $mudou));
    wp_send_json_success();
});
