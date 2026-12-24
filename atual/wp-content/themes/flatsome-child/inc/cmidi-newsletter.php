<?php
/**
 * Newsletter: formulário só com e-mail, lista de inscritos no painel e download em CSV.
 * Não envia nada: a lista é levada para um serviço de e-mail.
 */

if (!defined('ABSPATH')) {
    exit;
}

add_action('init', 'cmidi_newsletter_registrar');
function cmidi_newsletter_registrar() {
    register_post_type('cmidi_inscrito', array(
        'labels'       => array(
            'name'               => 'Inscritos na newsletter',
            'singular_name'      => 'Inscrito',
            'all_items'          => 'Newsletter',
            'search_items'       => 'Buscar e-mail',
            'not_found'          => 'Ninguém se inscreveu ainda.',
            'not_found_in_trash' => 'Nenhum inscrito na lixeira.',
        ),
        'public'       => false,
        'show_ui'      => true,
        'show_in_menu' => 'edit.php?post_type=cmidi_mensagem',
        'capabilities' => array('create_posts' => false),
        'map_meta_cap' => true,
        'supports'     => array('title'),
    ));
}

add_filter('manage_cmidi_inscrito_posts_columns', function () {
    return array('cb' => '<input type="checkbox">', 'title' => 'E-mail', 'date' => 'Inscrito em');
});

add_shortcode('cmidi_newsletter', 'cmidi_newsletter_faixa');
function cmidi_newsletter_faixa() {
    return '<div class="cm-news"><div><h2>Receba os lançamentos por e-mail</h2><p>Novos MIDIs, versões exclusivas e promoções da Central MIDI.</p></div>'
        . cmidi_newsletter_formulario() . '</div>';
}

function cmidi_newsletter_formulario() {
    cmidi_enqueue_script('contato');
    $id = wp_unique_id('cm-news-');
    ob_start();
    ?>
    <form class="cm-news-form" method="post">
        <div hidden><input type="text" name="hp_field" tabindex="-1" autocomplete="off" aria-label="Não preencha"></div>
        <label for="<?php echo esc_attr($id); ?>" class="screen-reader-text">Seu e-mail</label>
        <input type="email" id="<?php echo esc_attr($id); ?>" name="email" placeholder="Seu e-mail" autocomplete="email" maxlength="190" required>
        <button type="submit">Quero receber</button>
        <div class="cm-form-response" role="status" style="display:none;"></div>
    </form>
    <?php
    return ob_get_clean();
}

// Sem nonce: a página pode estar em cache e a inscrição não depende de quem está conectado.
add_action('wp_ajax_cmidi_newsletter', 'cmidi_newsletter_inscrever');
add_action('wp_ajax_nopriv_cmidi_newsletter', 'cmidi_newsletter_inscrever');
function cmidi_newsletter_inscrever() {
    // A mesma resposta para quem já está na lista, para não revelar quem se inscreveu.
    $pronto = array('message' => 'Pronto! Seu e-mail está na lista.');
    if (!empty($_POST['hp_field'])) {
        wp_send_json_success($pronto);
    }

    $email = isset($_POST['email']) && is_string($_POST['email']) ? strtolower(sanitize_email(wp_unslash($_POST['email']))) : '';
    if (!is_email($email) || strlen($email) > 190) {
        wp_send_json_error(array('message' => 'Confira o e-mail e tente de novo.'));
    }

    // shortcut: limite por IP em transient, trocar por captcha se robôs passarem.
    $ip       = $_SERVER['HTTP_CF_CONNECTING_IP'] ?? $_SERVER['REMOTE_ADDR'] ?? '';
    $chave    = 'cmidi_news_' . md5($ip);
    $tentativas = (int) get_transient($chave);
    if ($tentativas >= 10) {
        wp_send_json_error(array('message' => 'Muitas tentativas. Tente de novo daqui a uma hora.'));
    }
    set_transient($chave, $tentativas + 1, HOUR_IN_SECONDS);

    $existe = get_posts(array('post_type' => 'cmidi_inscrito', 'title' => $email, 'post_status' => 'publish', 'fields' => 'ids', 'numberposts' => 1));
    if (!$existe && !wp_insert_post(array('post_type' => 'cmidi_inscrito', 'post_title' => $email, 'post_status' => 'publish'))) {
        wp_send_json_error(array('message' => 'Não foi possível salvar agora. Tente de novo em instantes.'));
    }
    wp_send_json_success($pronto);
}

// Botão "Baixar lista" acima da tabela de inscritos.
add_action('manage_posts_extra_tablenav', function ($posicao) {
    if ($posicao === 'top' && get_current_screen()->post_type === 'cmidi_inscrito' && current_user_can('edit_others_posts')) {
        $url = wp_nonce_url(admin_url('admin-post.php?action=cmidi_newsletter_csv'), 'cmidi_newsletter_csv');
        echo '<div class="alignleft actions"><a class="button button-primary" href="' . esc_url($url) . '">Baixar lista (CSV)</a></div>';
    }
});

add_action('admin_post_cmidi_newsletter_csv', function () {
    check_admin_referer('cmidi_newsletter_csv');
    if (!current_user_can('edit_others_posts')) {
        wp_die('Sem permissão.', '', array('response' => 403));
    }
    global $wpdb;
    nocache_headers();
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename=newsletter-' . wp_date('Y-m-d') . '.csv');
    $saida = fopen('php://output', 'w');
    fputcsv($saida, array('email', 'inscrito_em'), ',', '"', '');
    foreach ($wpdb->get_results("SELECT post_title, post_date FROM {$wpdb->posts} WHERE post_type = 'cmidi_inscrito' AND post_status = 'publish' ORDER BY ID") as $linha) {
        // Apóstrofo: impede que o Excel leia "=..." como fórmula.
        $email = preg_match('/^[=+\-@]/', $linha->post_title) ? "'" . $linha->post_title : $linha->post_title;
        fputcsv($saida, array($email, $linha->post_date), ',', '"', '');
    }
    exit;
});
