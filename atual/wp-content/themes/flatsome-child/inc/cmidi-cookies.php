<?php
/**
 * Aviso de cookies: estatísticas (Google Analytics, Jetpack) e anúncios (AdSense) só carregam depois do "Aceitar".
 * O servidor entrega esses scripts sem o src; assets/js/cookies.js devolve o endereço quando a pessoa aceita.
 */
if (!defined('ABSPATH')) exit;

const CMIDI_COOKIE = 'cm_cookies'; // "sim" ou "nao"; o mesmo nome está em cookies.js

function cmidi_cookies_aceitos() {
    return ($_COOKIE[CMIDI_COOKIE] ?? '') === 'sim';
}

/** Tira o endereço dos scripts de estatística e anúncio. */
function cmidi_cookies_segurar($html) {
    $alvos = 'googletagmanager\.com|googlesyndication\.com|stats\.wp\.com|/woocommerce-analytics/build/';
    return preg_replace('~(<script\b[^>]*?\s)src=(["\'][^"\']*(?:' . $alvos . '))~i', '$1data-cm-src=$2', $html) ?? $html;
}

add_action('template_redirect', function () {
    if (!cmidi_cookies_aceitos() && !is_feed()) ob_start('cmidi_cookies_segurar');
}, 0);

// Carrinho e compra também geram estatística do Jetpack pelo servidor; ele pergunta a esta função antes de enviar.
if (!function_exists('wp_has_consent') && (wp_doing_ajax() || isset($_GET['wc-ajax']) || ($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET')) {
    function wp_has_consent($categoria) {
        return cmidi_cookies_aceitos();
    }
}

add_action('wp_enqueue_scripts', function () { cmidi_enqueue_script('cookies'); });

add_action('wp_footer', function () {
    if (is_page('ferramentas-admin')) return;
    $politica = get_privacy_policy_url();
    ?>
    <section id="cm-cookies" class="cm-cookies" role="region" aria-label="Aviso de cookies"<?php echo isset($_COOKIE[CMIDI_COOKIE]) ? ' hidden' : ''; ?>>
        <p>Usamos cookies para o site funcionar. Com a sua permissão, também para estatísticas e anúncios.<?php if ($politica) : ?> <a href="<?php echo esc_url($politica); ?>">Política de privacidade</a><?php endif; ?></p>
        <div>
            <button type="button" data-cm-cookies="nao">Recusar</button>
            <button type="button" data-cm-cookies="sim">Aceitar</button>
        </div>
    </section>
    <?php
});

// Sem anúncio no carrinho e no pagamento: ali ele só tira a pessoa da compra.
add_filter('googlesitekit_adsense_tag_blocked', function ($bloqueado) {
    return $bloqueado || is_cart() || is_checkout();
});
