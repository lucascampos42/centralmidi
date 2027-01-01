<?php
/**
 * Central Midi Child Theme Functions - Versão Completa e Estável
 */

// Remover Downloads do menu My Account e adicionar link para o Painel Admin se for administrador
add_filter( 'woocommerce_account_menu_items', 'cmidi_custom_account_menu_items', 99 );
function cmidi_custom_account_menu_items( $menu_items ) {
    unset( $menu_items['downloads'] );

    if ( current_user_can( 'manage_options' ) ) {
        $new_items = array();
        foreach ( $menu_items as $key => $label ) {
            $new_items[ $key ] = $label;
            // Insere logo após o Painel (dashboard)
            if ( 'dashboard' === $key ) {
                $new_items['ferramentas-admin'] = 'Painel Admin';
            }
        }
        return $new_items;
    }

    return $menu_items;
}

// Endpoint URL customizado para o link de Ferramentas Admin no My Account
add_filter( 'woocommerce_get_endpoint_url', 'cmidi_custom_account_endpoint_url', 10, 4 );
function cmidi_custom_account_endpoint_url( $url, $endpoint, $value, $permalink ) {
    if ( 'ferramentas-admin' === $endpoint ) {
        return home_url( '/ferramentas-admin/' );
    }
    return $url;
}

// Banner de Acesso Rápido no topo do Dashboard de Minha Conta para Administradores
add_action( 'woocommerce_account_dashboard', 'cmidi_admin_dashboard_card', 5 );
function cmidi_admin_dashboard_card() {
    if ( ! current_user_can( 'manage_options' ) ) {
        return;
    }
    ?>
    <div class="cm-admin-account-banner">
        <div class="cm-admin-account-icon">
            <i class="ri-settings-4-fill"></i>
        </div>
        <div class="cm-admin-account-content">
            <h4>Painel de Ferramentas Administrativas</h4>
            <p>Gerencie o catálogo de MIDIs, imports em lote, correções de links e demos diretamente pelo painel dedicado.</p>
        </div>
        <a href="<?php echo esc_url( home_url( '/ferramentas-admin/' ) ); ?>" class="cm-admin-account-btn">
            <span>Acessar Painel Admin</span>
            <i class="ri-arrow-right-line"></i>
        </a>
    </div>
    <?php
}

// 0. Detecção Antecipada de Tema (Prevenção de FOUC / Flash de cor e sincronização com Sistema Operacional)
add_action('wp_head', 'cmidi_early_theme_detection', 1);
function cmidi_early_theme_detection() {
    ?>
    <script>
    (function() {
        try {
            var STORAGE_KEY = 'cmidi_user_theme';
            var savedTheme = localStorage.getItem(STORAGE_KEY);
            var theme = savedTheme;
            if (!theme) {
                // Se ainda não existir valor salvo, detecta a preferência do sistema operacional / PC
                var prefersLight = window.matchMedia && window.matchMedia('(prefers-color-scheme: light)').matches;
                theme = prefersLight ? 'light' : 'dark';
            }
            if (theme === 'light') {
                document.documentElement.setAttribute('data-theme', 'light');
            } else {
                document.documentElement.setAttribute('data-theme', 'dark');
            }
        } catch (e) {}
    })();
    </script>
    <?php
}

// Filtro para usar imagem placeholder local
add_filter('woocommerce_placeholder_img_src', 'cmidi_local_placeholder');
function cmidi_local_placeholder($src) {
    $local_path = get_stylesheet_directory() . '/assets/images/placeholder.png';
    if (file_exists($local_path)) {
        return get_stylesheet_directory_uri() . '/assets/images/placeholder.png';
    }
    return $src;
}

// 1. Lógica de artistas migrada para o plugin Central MIDI (class-centralmidi-artistas.php)
// Desacoplada do tema com navegação AJAX e SSR unificado.

// 1.1 Formulário de contato nativo e mensagens no painel
require get_stylesheet_directory() . '/inc/cmidi-contato.php';
require get_stylesheet_directory() . '/inc/cmidi-newsletter.php';
require get_stylesheet_directory() . '/inc/cmidi-destaque.php';
require get_stylesheet_directory() . '/inc/cmidi-seo.php';
require get_stylesheet_directory() . '/inc/cmidi-emails.php';
require get_stylesheet_directory() . '/inc/cmidi-painel.php';

// Correção e enriquecimento dinâmico do menu (Ícones modernos e links diretos)
add_filter('wp_get_nav_menu_items', 'cmidi_fix_menu_links', 10, 3);
function cmidi_fix_menu_links($items, $menu, $args) {
    foreach ($items as &$item) {
        if ($item->title == 'Midis por Artista' || strpos($item->url, 'artistas') !== false) {
            $item->url = home_url('/artistas/');
            $item->title = '<i class="ri-user-star-line" style="color:var(--cm-accent-primary);font-size:16px;"></i> Por Artista';
        } elseif (strpos($item->url, 'genero') !== false || $item->title == 'Midis por Gênero') {
            $item->title = '<i class="ri-music-2-line" style="color:#38bdf8;font-size:16px;"></i> Por Gênero';
        } elseif (strpos($item->url, 'mes-de-lancamento') !== false || $item->title == 'Midis por Mês de Lançamento') {
            $item->title = '<i class="ri-calendar-event-line" style="color:#f59e0b;font-size:16px;"></i> Por Mês de Lançamento';
        }
    }
    return $items;
}


// Desativa o menu mobile off-canvas antigo do Flatsome para usarmos nosso menu mobile Fullscreen próprio
add_action('after_setup_theme', function() {
    remove_action('wp_footer', 'flatsome_mobile_menu', 7);
    // Desativa os dashboard-links legados do Flatsome (já substituídos pela navegação lateral e grid moderno)
    remove_action('woocommerce_account_dashboard', 'flatsome_my_account_dashboard');
}, 20);

// 2. Carrega CSS e scripts
/** Registra um JS do tema: no rodapé, sem travar a página, e com versão pela data do arquivo. */
// O gênero "*PROMOCAO*" tem asteriscos para vir primeiro nas listas; na tela mostra "Promoção".
function cmidi_nome_genero($nome) {
    return $nome === '*PROMOCAO*' ? 'Promoção' : $nome;
}

// Tela de entrada (wp-login.php) com a marca da loja.
add_action('login_enqueue_scripts', function () {
    $css = '/assets/css/login.css';
    wp_enqueue_style('cmidi-login', get_stylesheet_directory_uri() . $css, array('login'), filemtime(get_stylesheet_directory() . $css));
    $logo = wp_get_attachment_image_url((int) get_theme_mod('site_logo'), 'full') ?: home_url('/wp-content/uploads/2020/05/CentralMIDIlogo-2.png');
    wp_add_inline_style('cmidi-login', 'body.login{--cm-logo:url("' . esc_url_raw($logo) . '")}');
});
add_filter('login_headerurl', function () { return home_url('/'); });
add_filter('login_headertext', function () { return get_bloginfo('name'); });
add_filter('login_display_language_dropdown', '__return_false');
add_filter('jetpack_sso_default_to_sso_login', '__return_false'); // usuário e senha primeiro

function cmidi_enqueue_script($nome, $deps = array()) {
    $arquivo = "/assets/js/{$nome}.js";
    wp_enqueue_script("cmidi-{$nome}", get_stylesheet_directory_uri() . $arquivo, $deps, filemtime(get_stylesheet_directory() . $arquivo), array(
        'in_footer' => true,
        'strategy'  => 'defer',
    ));
}

function enqueue_child_theme_style_and_scripts() {
    $theme_dir = get_stylesheet_directory();
    $theme_uri = get_stylesheet_directory_uri();

    // ---- Ícones e tipografia do front-end ----
    wp_enqueue_style( 'remixicon', 'https://cdn.jsdelivr.net/npm/remixicon@4.3.0/fonts/remixicon.css', array(), '4.3.0' );
    wp_enqueue_style( 'jetbrains-mono', 'https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@400;600;700;800&display=swap', array(), null );

    wp_enqueue_style('custom-modern-style', $theme_uri . '/assets/css/custom-style.css', array(), filemtime($theme_dir . '/assets/css/custom-style.css'));
    wp_enqueue_style('centralmidi-player-style', $theme_uri . '/assets/css/player.css', array(), filemtime($theme_dir . '/assets/css/player.css'));
    if (function_exists('is_cart') && (is_cart() || is_checkout())) {
        wp_enqueue_style('cmidi-carrinho-style', $theme_uri . '/assets/css/carrinho.css', array('custom-modern-style'), filemtime($theme_dir . '/assets/css/carrinho.css'));
    }

    if (function_exists('is_account_page') && is_account_page() && !is_user_logged_in()) {
        wp_enqueue_style('cmidi-entrar-style', $theme_uri . '/assets/css/entrar.css', array('custom-modern-style'), filemtime($theme_dir . '/assets/css/entrar.css'));
    }

    // O carrinho vem primeiro: o player e a lista usam window.cmidiCarrinho.
    foreach (array('carrinho' => array('jquery'), 'onda' => array(), 'player' => array('cmidi-onda'), 'busca' => array(), 'lista' => array(), 'interface' => array(), 'navegacao' => array()) as $nome => $deps) {
        cmidi_enqueue_script($nome, $deps);
    }

    $carrinho = function_exists('WC') ? WC()->cart : null;
    wp_localize_script('cmidi-carrinho', 'centralMidiCart', array(
        'cartProductIds' => $carrinho ? array_values(array_map('intval', wp_list_pluck($carrinho->get_cart(), 'product_id'))) : array(),
        'inCartText'     => 'No carrinho',
        'cartUrl'        => function_exists('wc_get_cart_url') ? wc_get_cart_url() : '',
        'ajaxUrl'        => admin_url('admin-ajax.php'),
        'homeUrl'        => home_url('/'),
    ));
}
add_action('wp_enqueue_scripts', 'enqueue_child_theme_style_and_scripts');

/** Contador e total do carrinho no topo, usados no header e na resposta do "Comprar". */
function cmidi_cart_badge_fragments($fragments = array()) {
    $carrinho = function_exists('WC') ? WC()->cart : null;
    $qtd      = $carrinho ? $carrinho->get_cart_contents_count() : 0;
    $total    = $carrinho ? $carrinho->get_cart_total() : 'R$ 0,00';

    $fragments['#cm-cart-contents-count'] = '<span class="cm-cart-badge" id="cm-cart-contents-count">' . esc_html($qtd) . '</span>';
    $fragments['#cm-cart-contents-total'] = '<span class="cm-cart-amount hide-for-medium" id="cm-cart-contents-total">' . wp_kses_post($total) . '</span>';
    $fragments['#cm-mobile-cart-count'] = '<span id="cm-mobile-cart-count">' . esc_html($qtd) . '</span>';
    $fragments['.cm-mobile-cart-val'] = '<span class="cm-mobile-cart-val">' . wp_kses_post($total) . '</span>';
    return $fragments;
}
add_filter('woocommerce_add_to_cart_fragments', 'cmidi_cart_badge_fragments');

// Finalização: país já vem Brasil (dá para trocar) e "× 1" some, porque cada MIDI se compra uma vez.
add_filter('default_checkout_billing_country', function($pais) {
    return $pais ?: 'BR';
});
add_filter('woocommerce_checkout_cart_item_quantity', function($html, $item) {
    return $item['quantity'] > 1 ? $html : '';
}, 10, 2);
add_filter('woocommerce_checkout_fields', function($campos) {
    if (isset($campos['order']['order_comments'])) {
        $campos['order']['order_comments']['placeholder'] = 'Algum recado sobre o pedido? (opcional)';
    }
    // MIDI é arquivo digital: endereço não serve para nada. O país fica porque muda a ordem do pagamento.
    if (WC()->cart && !WC()->cart->needs_shipping()) {
        foreach (array('postcode', 'address_1', 'number', 'address_2', 'neighborhood', 'city', 'state') as $campo) {
            unset($campos['billing']['billing_' . $campo]);
        }
    }
    return $campos;
}, 1000);
add_filter('gettext_woocommerce', function($traducao, $texto) {
    return $texto === 'Billing details' ? 'Seus dados' : $traducao;
}, 10, 2);
// Quem compra de fora do Brasil vê o PayPal primeiro: Pix e InfinitePay são para quem está aqui.
add_filter('woocommerce_available_payment_gateways', function($formas) {
    $pais = WC()->customer ? WC()->customer->get_billing_country() : '';
    if (!$pais || $pais === 'BR') return $formas;
    $paypal = array_intersect_key($formas, array('ppcp-gateway' => 1, 'ppcp-card-button-gateway' => 1));
    return $paypal + $formas;
}, 99);
// Ao trocar entre Brasil e exterior, volta a marcar a primeira da lista (na tela, quem marca é o carrinho.js).
add_action('woocommerce_checkout_update_order_review', function() {
    if (!isset($_POST['country'])) return;
    if (($_POST['country'] === 'BR') !== (WC()->customer->get_billing_country() === 'BR')) $_POST['payment_method'] = '';
});
// Carrinho vazio: "Retornar para a loja" leva à home, onde estão os lançamentos.
add_filter('woocommerce_return_to_shop_redirect', function() {
    return home_url('/');
});
// O plugin de campos do Brasil exige o CPF ao fechar o pedido, mas a tela dizia "(opcional)".
add_filter('woocommerce_form_field', function($html, $campo) {
    return $campo === 'billing_cpf' ? preg_replace('~(?:&nbsp;|\s)*<span class="optional">.*?</span>~', '', $html) : $html;
}, 10, 2);

// O Flatsome já carrega este style.css, mas com versão fixa: o Cloudflare servia a cópia antiga por dias
add_action('wp_enqueue_scripts', function() {
    $estilo = wp_styles()->query('flatsome-style');
    if ($estilo) {
        $estilo->ver = filemtime(get_stylesheet_directory() . '/style.css');
    }
}, 101);

// 3. Homepage Shortcode (Destaques do Mês)
add_shortcode('get_featured', 'query_music_featured');
/**
 * Aqueca os caches de post, meta e termos de uma lista de produtos.
 *
 * Sem isso, wc_get_product() dispara uma consulta de post, uma de meta e as de
 * product_cat para cada card da grade. Com o priming, a home e a busca consultam
 * o banco uma vez só por página.
 *
 * @param int[] $product_ids
 */
function cmidi_prime_cards($product_ids) {
    $ids = array_values(array_unique(array_filter(array_map('absint', (array) $product_ids))));
    if (!$ids || !function_exists('_prime_post_caches')) {
        return;
    }
    foreach (array_chunk($ids, 200) as $chunk) {
        _prime_post_caches($chunk, true, true);
    }
}

function query_music_featured() {
    $cm_db_available = class_exists('CentralMidi_DB');
    $ano_atual = (int) date('Y');
    $mes_atual = (int) date('n');
    $db_meses = $cm_db_available ? CentralMidi_DB::get_meses_por_ano($ano_atual) : array();

    $featured_months = array(
        0 => array('badge' => 'Lançamentos do Mês', 'icon' => 'ri-fire-fill', 'subtitle' => 'Músicas recém-adicionadas e novidades para o seu repertório.'),
        1 => array('badge' => 'Lançamentos do Mês Anterior', 'icon' => 'ri-sparkling-2-fill', 'subtitle' => 'Sucessos lançados no mês passado disponíveis para download.'),
        2 => array('badge' => 'Lançamentos Recentes', 'icon' => 'ri-box-3-fill', 'subtitle' => 'Confira também as faixas lançadas há 2 meses.'),
    );

    foreach ($featured_months as $i => $config) {
        if (isset($db_meses[$i])) {
            $mes = (int) $db_meses[$i];
            $ano = $ano_atual;
        } else {
            $total = ($ano_atual * 12) + ($mes_atual - 1) - $i;
            $mes = ($total % 12) + 1;
            $ano = (int) intdiv($total, 12);
        }
        $featured_months[$i]['mes'] = $mes;
        $featured_months[$i]['ano'] = $ano;
    }

    $month_data = array();
    foreach ($featured_months as $month_config) {
        $mes_num = $month_config['mes'];
        $ano_num = $month_config['ano'];
        $total_mes = $cm_db_available ? CentralMidi_DB::count_by_month($mes_num, $ano_num) : 0;
        $product_ids = $cm_db_available ? CentralMidi_DB::get_midis_by_month($mes_num, $ano_num, 24) : array();

        $month_data[] = array(
            'mes'          => $mes_num,
            'ano'          => $ano_num,
            'mes_nome'     => $cm_db_available ? CentralMidi_DB::mes_nome($mes_num) : '',
            'total'        => $total_mes,
            'product_ids'  => $product_ids,
            'badge'        => $month_config['badge'],
            'icon'         => $month_config['icon'],
            'subtitle'     => $month_config['subtitle'],
        );
    }

    $catalog_url = $cm_db_available && method_exists('CentralMidi_DB', 'catalog_url') ? CentralMidi_DB::catalog_url() : home_url('/midis/');

    // Uma única chamada em lote para os 3 meses: evita N+1 nos cards.
    $todos_os_ids = array();
    foreach ($month_data as $release) {
        $todos_os_ids = array_merge($todos_os_ids, $release['product_ids']);
    }
    cmidi_prime_cards($todos_os_ids);
    $midi_map = $cm_db_available ? CentralMidi_DB::get_midis_by_products($todos_os_ids) : array();

    ob_start();
    ?>
    <div class="cm-home-releases-wrapper">
        <?php foreach ($month_data as $index => $release) : ?>
            <section class="cm-month-section<?php echo ($index > 0) ? ' cm-month-section--bordered' : ''; ?>">
                <div class="cm-section-header">
                    <div class="cm-section-title-wrap">
                        <span class="cm-badge"><i class="<?php echo esc_attr($release['icon']); ?>"></i> <?php echo esc_html($release['badge']); ?></span>
                        <h2 class="cm-section-title">Lançamentos de <?php echo esc_html($release['mes_nome']); ?> <?php echo esc_html($release['ano']); ?></h2>
                        <p class="cm-section-subtitle"><?php echo esc_html($release['subtitle']); ?></p>
                    </div>

                    <div class="cm-section-actions">
                        <?php if (!empty($release['product_ids'])) : ?>
                            <button type="button" class="cm-btn cm-btn-primary cm-play-monthly-playlist" title="Reproduzir todas as músicas de <?php echo esc_attr($release['mes_nome']); ?>">
                                <i class="ri-play-list-2-fill"></i> Reproduzir Lista
                            </button>
                        <?php endif; ?>
                        <?php 
                        $meses_slug_map = array(1 => 'jan', 2 => 'fev', 3 => 'mar', 4 => 'abr', 5 => 'mai', 6 => 'jun', 7 => 'jul', 8 => 'ago', 9 => 'set', 10 => 'out', 11 => 'nov', 12 => 'dez');
                        $term_slug = isset($meses_slug_map[$release['mes']]) ? $meses_slug_map[$release['mes']] . '-' . $release['ano'] : '';
                        $month_term = $term_slug ? get_term_by('slug', $term_slug, 'mes_de_lancamento') : null;
                        $view_all_url = ($month_term && !is_wp_error($month_term)) ? get_term_link($month_term) : add_query_arg('mes_lancamento', $release['mes'], $catalog_url);
                        ?>
                        <a href="<?php echo esc_url($view_all_url); ?>" class="cm-btn cm-btn-outline cm-btn-view-all">
                            Ver todos de <?php echo esc_html($release['mes_nome']); ?> (<?php echo esc_html($release['total']); ?>) <i class="ri-arrow-right-line"></i>
                        </a>
                    </div>
                </div>

                <?php if (!empty($release['product_ids'])) : ?>
                    <div class="cm-tracks-grid">
                        <?php foreach ($release['product_ids'] as $pid) : ?>
                            <?php get_template_part('template-parts/card-midi', null, array(
                                'product_id' => $pid,
                                'midi'       => isset($midi_map[$pid]) ? $midi_map[$pid] : null,
                            )); ?>
                        <?php endforeach; ?>
                    </div>
                <?php else : ?>
                    <div class="centralmidi-empty cm-empty-state">
                        <i class="ri-music-2-line"></i>
                        <p>Nenhum lançamento cadastrado para o mês de <?php echo esc_html($release['mes_nome']); ?> <?php echo esc_html($release['ano']); ?> ainda.</p>
                    </div>
                <?php endif; ?>
            </section>
        <?php endforeach; ?>
    </div>
    <?php
    return ob_get_clean();
}

// 4. Customizações de Produtos e Loops (Otimizado com Caching)
// Removido hook redundante para evitar duplicidade de metadados nos cards
// add_action('woocommerce_shop_loop_item_title', 'cmidi_show_product_card_metadata', 20);
function cmidi_show_product_card_metadata() {
    global $product;
    if (!$product) return;
    
    $product_id = $product->get_id();
    
    // Limpa static array se atingir limite (previne memory leak)
    static $rendered_count = 0;
    static $rendered_ids = [];
    if ($rendered_count > 200) {
        $rendered_ids = array_slice($rendered_ids, -50);
        $rendered_count = count($rendered_ids);
    }
    if (in_array($product_id, $rendered_ids)) return;
    $rendered_ids[] = $product_id;
    $rendered_count++;

    // 1. Gênero Musical
    $cache_key_g = 'cmidi_genero_' . $product_id;
    $genero = wp_cache_get($cache_key_g, 'cmidi_terms');
    if ($genero === false) {
        $terms = get_the_terms($product_id, 'genero_musical');
        $genero = ($terms && !is_wp_error($terms)) ? $terms[0] : null;
        wp_cache_set($cache_key_g, $genero, 'cmidi_terms', 3600);
    }
    
    echo '<div class="product-metadata-wrapper">';
    
    if($genero) {
        echo '<span class="genero-tag"><a href="' . get_term_link($genero) . '">' . esc_html($genero->name) . '</a></span>';
    }

    // 2. RLM (Letra/Melodia) - vem da tabela, não do postmeta
    $rlm_cache = 'cmidi_rlm_' . $product_id;
    $rlm = wp_cache_get($rlm_cache, 'cmidi_fields');
    if ($rlm === false) {
        $midi = class_exists('CentralMidi_DB') ? CentralMidi_DB::get_midi_by_product($product_id) : null;
        $rlm = $midi ? $midi['classificacao'] : '';
        wp_cache_set($rlm_cache, $rlm, 'cmidi_fields', 3600);
    }
    if($rlm) {
        echo '<span class="rlm-tag">#' . esc_html($rlm) . '</span>';
    }
    
    // 3. Mês de Lançamento
    $mes_cache = 'cmidi_mes_' . $product_id;
    $mes = wp_cache_get($mes_cache, 'cmidi_terms');
    if ($mes === false) {
        $terms = get_the_terms($product_id, 'mes_de_lancamento');
        $mes = ($terms && !is_wp_error($terms)) ? $terms[0] : null;
        wp_cache_set($mes_cache, $mes, 'cmidi_terms', 3600);
    }
    
    if($mes) {
        echo '<span class="data-tag">Lançamento: <strong>' . esc_html($mes->name) . '</strong></span>';
    }

    echo '</div>';
}

add_filter('woocommerce_order_button_text', function() { return 'Finalizar pedido'; });
remove_action('woocommerce_before_shop_loop_item', 'woocommerce_template_loop_product_link_open', 10);
remove_action('woocommerce_after_shop_loop_item', 'woocommerce_template_loop_product_link_close', 5);

// 5. Muda o texto de 'Adicionar ao carrinho' para 'Comprar' globalmente
add_filter('woocommerce_product_add_to_cart_text', 'cmidi_custom_add_to_cart_text');
add_filter('woocommerce_product_single_add_to_cart_text', 'cmidi_custom_add_to_cart_text');
function cmidi_custom_add_to_cart_text() {
    return 'Comprar';
}

// Player de áudio na página individual do produto
add_action('woocommerce_single_product_summary', 'cmidi_single_product_audio_player', 15);
function cmidi_single_product_audio_player() {
    global $product;
    if (!$product) return;

    $midi = class_exists('CentralMidi_DB') ? CentralMidi_DB::get_midi_by_product($product->get_id()) : null;
    $audio = $midi ? $midi['demo_url'] : '';
    if (!$audio) return;

    $player_id = 'player-demo-' . $product->get_id();
    echo '<div class="single-product-demo">';
    echo '<div class="demonstracao" data-audio="' . esc_url($audio) . '" data-id="' . esc_attr($product->get_id()) . '" data-title="' . esc_attr(cmidi_clean_song_title($product->get_name())) . '">';
    echo '<span class="button-audio button-play cm-play-trigger">';
    echo '<svg viewBox="0 0 20 20" xmlns="http://www.w3.org/2000/svg"><polygon points="6,4 14,10 6,16"/></svg>';
    echo '</span>';
    echo '<div id="' . $player_id . '" class="player-container">';
    echo '<div class="player-timeline"><div class="player-progress"><div class="player-progress-fill"></div></div></div>';
    echo '</div></div></div>';
}

// Aviso de classificação RLM na página do produto
add_action('woocommerce_single_product_summary', 'cmidi_rlm_notice', 18);
function cmidi_rlm_notice() {
    echo '<div class="rlm-notice">';
    echo '<strong>Classificação #RLM</strong><br>';
    echo '#M = Midis somente com Melodia<br>';
    echo '#L = Midis somente com Letra sincronizada<br>';
    echo '#RLM = Midis com Melodia e Letra sincronizada<br>';
    echo 'Sem Letra/Melodia = Midi só com o instrumental';
    echo '</div>';
}

// 6. Corrige paginação e limite de 20 por página para taxonomias (mes_de_lancamento, genero_musical)
add_action('init', 'cmidi_taxonomy_pagination_fix');
function cmidi_taxonomy_pagination_fix() {
    add_rewrite_rule('^mes_de_lancamento/([^/]+)/page/([0-9]+)/?$', 'index.php?mes_de_lancamento=$matches[1]&paged=$matches[2]', 'top');
    add_rewrite_rule('^genero_musical/([^/]+)/page/([0-9]+)/?$', 'index.php?genero_musical=$matches[1]&paged=$matches[2]', 'top');
}

add_action('pre_get_posts', 'cmidi_taxonomy_posts_per_page');
function cmidi_taxonomy_posts_per_page($query) {
    if (!is_admin() && $query->is_main_query()) {
        if ($query->is_tax('mes_de_lancamento') || $query->is_tax('genero_musical')) {
            $query->set('posts_per_page', 20);
            $query->set('cmidi_order_by_song', true);
        }
    }
}

// 6.1 Catálogo da loja ("/midis/") — 20 por página + ordenação nativa.
// Roda depois do WooCommerce (prioridade 10) para sobrepor o menu_order dele.
add_action('pre_get_posts', 'cmidi_shop_catalog_query', 20);
function cmidi_shop_catalog_query($query) {
    if (is_admin() || !$query->is_main_query()) {
        return;
    }
    if (!$query->is_post_type_archive('product') && !is_shop()) {
        return;
    }

    $query->set('posts_per_page', 20);

    $ordem = isset($_GET['ordem']) ? sanitize_key(wp_unslash($_GET['ordem'])) : 'nome';
    if ('data' === $ordem) {
        $query->set('cmidi_order_by_song', false);
        $query->set('orderby', 'date');
        $query->set('order', 'DESC');
    } elseif ('nome-desc' === $ordem) {
        $query->set('cmidi_order_by_song', true);
        $query->set('order', 'DESC');
    } else {
        $query->set('cmidi_order_by_song', true);
        $query->set('order', 'ASC');
    }
}

// Ordena especificamente pelo NOME DA MÚSICA (parte após a barra '/')
add_filter('posts_orderby', 'cmidi_sort_by_song_title', 20, 2);
function cmidi_sort_by_song_title($orderby, $query) {
    global $wpdb;
    if ($query->get('cmidi_order_by_song')) {
        // Separa o título após a primeira barra e ordena alfabeticamente pelo nome da música
        $order = strtoupper($query->get('order')) === 'DESC' ? 'DESC' : 'ASC';
        return "TRIM(IF(LOCATE('/', {$wpdb->posts}.post_title) > 0, SUBSTRING({$wpdb->posts}.post_title, LOCATE('/', {$wpdb->posts}.post_title) + 1), {$wpdb->posts}.post_title)) {$order}";
    }
    return $orderby;
}

// Na busca, as versões Central MIDI ([CM] no nome) vêm primeiro; depois vale a ordem de sempre.
add_filter('posts_orderby', 'cmidi_casa_primeiro', 30, 2);
function cmidi_casa_primeiro($orderby, $query) {
    global $wpdb;
    $pagina_de_busca = !is_admin() && $query->is_main_query() && $query->is_search() && 'product' === $query->get('post_type');
    if (!$pagina_de_busca && !$query->get('cmidi_casa_primeiro')) {
        return $orderby;
    }
    return "({$wpdb->posts}.post_title LIKE '%[CM]%') DESC" . ($orderby ? ", {$orderby}" : '');
}

// 6.1 AJAX para Scroll Infinito (carrega de 20 em 20)
// 7. Listagem de MIDIS por Mês (Shortcode [midis_por_mes])
if (!function_exists('f_midis_por_mes')) {
    add_shortcode('midis_por_mes', 'f_midis_por_mes');
    function f_midis_por_mes() {
        // Limpa cache se houver alteração ou parâmetro de refresh, ou se for admin
        if (isset($_GET['refresh_cache']) || current_user_can('manage_options')) {
            delete_transient('midis_por_mes_html_v2');
        }

        $cached = get_transient('midis_por_mes_html_v2');
        if ($cached !== false && !current_user_can('manage_options')) {
            return $cached;
        }

        $meses = [];
        $terms = get_terms( array( 
            'taxonomy' => 'mes_de_lancamento',
            'hide_empty' => true // Mostra apenas meses com produtos
        ));

        if (empty($terms) || is_wp_error($terms)) return '';

        foreach($terms as $term) {
            $meses[] = array($term->slug, $term->name, $term->count);
        }
        
        if (function_exists('compara_meses')) {
            usort( $meses, 'compara_meses' );
        }
        
    ob_start();
    echo '<div class="cm-hub-tax-wrapper">';
    echo '<div class="cm-hub-tax-grid cm-hub-meses-grid">';
    foreach($meses as $mes) {
        $url = get_term_link($mes[0], 'mes_de_lancamento');
        echo '<a href="' . esc_url($url) . '" class="cm-hub-card cm-hub-card-mes">
                <div class="cm-hub-icon-box">
                    <i class="ri-calendar-check-line"></i>
                </div>
                <div class="cm-hub-card-info">
                    <span class="cm-hub-card-title">' . esc_html($mes[1]) . '</span>
                    <span class="cm-hub-card-sub">Lançamentos</span>
                </div>
                <span class="cm-hub-count-badge">' . esc_html($mes[2]) . '</span>
              </a>';
    }
    echo '</div></div>';
    $output = ob_get_clean();
    
    set_transient('midis_por_mes_html_v2', $output, 1 * HOUR_IN_SECONDS);
    return $output;
  }
}

// Função para comparar meses cronologicamente (ex: JAN 2024 vs FEV 2024)
function compara_meses($a, $b) {
    $meses_map = array(
        'JAN' => '01', 'FEV' => '02', 'MAR' => '03', 'ABR' => '04', 'MAI' => '05', 'JUN' => '06',
        'JUL' => '07', 'AGO' => '08', 'SET' => '09', 'OUT' => '10', 'NOV' => '11', 'DEZ' => '12'
    );

    $parse_date = function($str) use ($meses_map) {
        $str = strtoupper(trim($str));
        $parts = preg_split('/[\s-]+/', $str);
        $m = '01';
        $y = '2000';

        foreach ($parts as $p) {
            $p_clean = substr($p, 0, 3);
            if (isset($meses_map[$p_clean])) {
                $m = $meses_map[$p_clean];
            } elseif (is_numeric($p)) {
                if (strlen($p) == 4) $y = $p;
                elseif (strlen($p) == 2) $y = ($p > 50 ? '19' : '20') . $p;
            }
        }
        return (int)($y . $m);
    };

    $dateA = $parse_date($a[1]);
    $dateB = $parse_date($b[1]);

    if ($dateA == $dateB) return 0;
    return ($dateA > $dateB) ? -1 : 1;
}

// 8. Listagem de MIDIS por Gênero (Shortcode [midis_por_genero])
if (!function_exists('f_midis_por_genero')) {
  add_shortcode('midis_por_genero', 'f_midis_por_genero');
  function f_midis_por_genero() {
    // Limpa cache se houver alteração ou parâmetro de refresh, ou se for admin
    if (isset($_GET['refresh_cache']) || current_user_can('manage_options')) {
      delete_transient('midis_por_genero_html_v2');
    }

    $cached = get_transient('midis_por_genero_html_v2');
    if ($cached !== false && !current_user_can('manage_options')) {
      return $cached;
    }

    $terms = get_terms( array( 
      'taxonomy' => 'genero_musical', 
      'orderby' => 'name', 
      'order' => 'ASC',
      'hide_empty' => false // Mostra TODOS os gêneros
    ));
        
    if (empty($terms) || is_wp_error($terms)) return '';

    ob_start();
    echo '<div class="cm-hub-tax-wrapper">';
    echo '<div class="cm-hub-tax-grid cm-hub-generos-grid">';
    foreach($terms as $term) {
      $url = get_term_link($term->slug, 'genero_musical');
      $clean_name = trim(str_replace('*', '', $term->name));
      echo '<a href="' . esc_url($url) . '" class="cm-hub-card cm-hub-card-genero">
              <div class="cm-hub-icon-box">
                  <i class="ri-disc-line"></i>
              </div>
              <div class="cm-hub-card-info">
                  <span class="cm-hub-card-title">' . esc_html($clean_name) . '</span>
                  <span class="cm-hub-card-sub">Gênero</span>
              </div>
              <span class="cm-hub-count-badge">' . esc_html($term->count) . '</span>
            </a>';
    }
    echo '</div></div>';
    $output = ob_get_clean();
        
    set_transient('midis_por_genero_html_v2', $output, 1 * HOUR_IN_SECONDS);
    return $output;
  }
}

// 9. Player Global de Áudio no Rodapé (Modern Sticky Player com Fila/Playlist)
add_action('wp_footer', 'cmidi_global_audio_player');
function cmidi_global_audio_player() {
    ?>
    <!-- Player de demonstrações: barra no rodapé; no celular também abre em tela cheia -->
    <div id="cm-global-player" class="cm-player-bar hidden" role="region" aria-label="Player de demonstrações">
        <div id="cm-playlist-drawer" class="cm-playlist-drawer" style="display: none;">
            <div class="cm-playlist-header">
                <strong>Fila de reprodução (<span id="cm-playlist-count">0</span>)</strong>
                <button type="button" id="cm-btn-close-playlist" class="cm-player-btn" title="Fechar fila" aria-label="Fechar fila">
                    <i class="ri-close-line"></i>
                </button>
            </div>
            <div id="cm-playlist-items" class="cm-playlist-items"></div>
        </div>

        <div class="cm-player-inner">
            <button type="button" id="cm-btn-reduzir" class="cm-player-btn" title="Reduzir player" aria-label="Reduzir player">
                <i class="ri-arrow-down-s-line"></i>
            </button>

            <div class="cm-player-track-info">
                <button type="button" class="cm-player-cover" id="cm-player-cover" aria-label="Abrir a música">
                    <img id="cm-player-thumb-img" src="data:," alt="" style="display: none;">
                    <span class="cm-player-thumb-placeholder" id="cm-player-thumb-placeholder"><i class="ri-disc-line"></i></span>
                </button>
                <div class="cm-player-details">
                    <a class="cm-player-title" id="cm-player-title">Nenhuma faixa selecionada</a>
                    <div class="cm-player-artist" id="cm-player-artist"></div>
                </div>
            </div>

            <div class="cm-player-controls-center">
                <div class="cm-player-buttons">
                    <button type="button" class="cm-player-btn" id="cm-btn-repetir" title="Repetir a música" aria-label="Repetir a música" aria-pressed="false">
                        <i class="ri-repeat-one-line"></i>
                    </button>
                    <button type="button" class="cm-player-btn" id="cm-btn-prev" title="Faixa anterior" aria-label="Faixa anterior">
                        <i class="ri-skip-back-fill"></i>
                    </button>
                    <button type="button" class="cm-player-btn cm-btn-play-pause" id="cm-btn-main-play" title="Tocar / Pausar" aria-label="Tocar / Pausar">
                        <i class="ri-play-fill" id="cm-main-play-icon"></i>
                    </button>
                    <button type="button" class="cm-player-btn" id="cm-btn-next" title="Próxima faixa" aria-label="Próxima faixa">
                        <i class="ri-skip-forward-fill"></i>
                    </button>
                    <button type="button" class="cm-player-btn" id="cm-btn-stop" title="Parar" aria-label="Parar">
                        <i class="ri-stop-fill"></i>
                    </button>
                </div>
                <div class="cm-player-timeline">
                    <span class="cm-time" id="cm-current-time">00:00</span>
                    <div class="cm-progress-container" id="cm-progress-container">
                        <svg class="cm-onda" viewBox="0 0 200 40" preserveAspectRatio="none" aria-hidden="true">
                            <path class="cm-onda-fundo"></path>
                            <path class="cm-onda-tocada"></path>
                        </svg>
                        <input type="range" id="cm-progress-bar" class="cm-player-range" min="0" max="0" step="0.1" value="0" aria-label="Posição da música">
                        <span id="cm-progress-dica" class="cm-progress-dica" aria-hidden="true" hidden></span>
                    </div>
                    <span class="cm-time" id="cm-duration-time">00:00</span>
                </div>
            </div>

            <div class="cm-player-actions">
                <span id="cm-player-price" class="cm-player-price"></span>
                <a id="cm-player-buy-link" href="#" class="cm-player-buy add_to_cart_button ajax_add_to_cart" data-com-icone hidden>
                    <i class="ri-shopping-cart-line"></i> <span>Comprar</span>
                </a>
                <button type="button" id="cm-btn-toggle-playlist" class="cm-player-btn" title="Fila de reprodução" aria-label="Fila de reprodução" aria-expanded="false" aria-controls="cm-playlist-drawer">
                    <i class="ri-play-list-line"></i>
                    <span id="cm-playlist-badge" class="cm-playlist-badge" hidden>0</span>
                </button>
                <div class="cm-volume-wrapper">
                    <button type="button" id="cm-btn-mudo" class="cm-player-btn" title="Silenciar" aria-label="Silenciar" aria-pressed="false">
                        <i class="ri-volume-up-line" id="cm-volume-icon"></i>
                    </button>
                    <input type="range" min="0" max="1" step="0.05" value="0.8" id="cm-volume-slider" class="cm-player-range" aria-label="Volume">
                </div>
                <button type="button" id="cm-btn-close-player" class="cm-player-btn" title="Fechar player" aria-label="Fechar player">
                    <i class="ri-close-line"></i>
                </button>
            </div>
        </div>
    </div>

    <!-- Elemento HTML5 Audio Nativo -->
    <audio id="cm-audio-element" preload="none"></audio>
    <?php
}

// Botão Flutuante do WhatsApp no canto inferior direito
add_action('wp_footer', 'cmidi_floating_whatsapp_button', 25);
function cmidi_floating_whatsapp_button() {
    $phone = '5531973135854';
    $message = rawurlencode('Olá! Estou no site da Central MIDI e gostaria de tirar uma dúvida sobre os midis/playbacks.');
    $link = "https://api.whatsapp.com/send/?phone={$phone}&text={$message}&type=phone_number&app_absent=0";
    ?>
    <a href="<?php echo esc_url($link); ?>" 
       id="cmidi-whatsapp-float" 
       class="cmidi-whatsapp-float" 
       target="_blank" 
       rel="noopener noreferrer" 
       aria-label="Fale conosco pelo WhatsApp"
       title="Fale conosco pelo WhatsApp">
        <i class="ri-whatsapp-fill"></i>
        <span class="whatsapp-tooltip">Fale conosco no WhatsApp</span>
    </a>
    <?php
}

// Modal de Busca Moderna Central MIDI (substitui a lightbox antiga do tema)
add_action('wp_footer', 'cmidi_render_modern_search_modal', 30);
function cmidi_render_modern_search_modal() {
    ?>
    <div id="cm-search-overlay" class="cm-search-overlay" aria-hidden="true">
        <div class="cm-search-backdrop"></div>
        <div class="cm-search-modal-container">
            <div class="cm-search-modal" role="dialog" aria-modal="true" aria-label="Buscar MIDIs">
                <button type="button" class="cm-search-close-btn" id="cm-search-close" aria-label="Fechar busca">
                    <i class="ri-close-line"></i>
                </button>

                <div class="cm-search-header">
                    <span class="cm-search-badge"><i class="ri-search-2-line"></i> Busca Rápida</span>
                    <h2 class="cm-search-title">O que você quer tocar hoje?</h2>
                    <p class="cm-search-desc">Pesquise por nome da música, cantor, banda ou gênero.</p>
                </div>

                <form role="search" method="get" class="cm-search-form" action="<?php echo esc_url(home_url('/')); ?>">
                    <div class="cm-search-input-wrap">
                        <i class="ri-search-line cm-search-icon"></i>
                        <input type="search" 
                               id="cm-search-input" 
                               class="cm-search-field" 
                               placeholder="Ex: Fim de Noite, Gusttavo Lima, Forró..." 
                               value="" 
                               name="s" 
                               autocomplete="off" 
                               spellcheck="false" 
                               required>
                        <input type="hidden" name="post_type" value="product">
                        <button type="button" class="cm-search-clear-btn" id="cm-search-clear" style="display:none;" aria-label="Limpar busca">
                            <i class="ri-close-circle-fill"></i>
                        </button>
                        <button type="submit" class="cm-search-submit-btn" aria-label="Pesquisar">
                            <span>Buscar</span>
                            <i class="ri-arrow-right-line"></i>
                        </button>
                    </div>
                </form>

                <!-- Container de Sugestões em Tempo Real (Live Search) -->
                <div id="cm-live-suggestions" class="cm-live-suggestions" style="display:none;"></div>

                <div class="cm-search-quick-tags" id="cm-search-quick-tags">
                    <span class="cm-quick-tags-label"><i class="ri-fire-line"></i> Mais buscados:</span>
                    <div class="cm-tags-list">
                        <a href="<?php echo esc_url(home_url('/?s=sertanejo&post_type=product')); ?>" class="cm-quick-tag">Sertanejo</a>
                        <a href="<?php echo esc_url(home_url('/?s=forro&post_type=product')); ?>" class="cm-quick-tag">Forró</a>
                        <a href="<?php echo esc_url(home_url('/?s=gospel&post_type=product')); ?>" class="cm-quick-tag">Gospel</a>
                        <a href="<?php echo esc_url(home_url('/?s=rock&post_type=product')); ?>" class="cm-quick-tag">Rock</a>
                        <a href="<?php echo esc_url(home_url('/?s=pagode&post_type=product')); ?>" class="cm-quick-tag">Pagode</a>
                        <a href="<?php echo esc_url(home_url('/?s=piseiro&post_type=product')); ?>" class="cm-quick-tag">Piseiro</a>
                    </div>
                </div>

                <div class="cm-search-tip">
                    <i class="ri-keyboard-line"></i> Pressione <kbd>ESC</kbd> para fechar ou <kbd>ENTER</kbd> para buscar.
                </div>
            </div>
        </div>
    </div>
    <?php
}

/** Versão feita pela Central MIDI: leva [CM] no nome ou está no gênero próprio. */
function cmidi_da_casa($titulo, $generos) {
    return stripos($titulo, '[cm]') !== false || in_array('VERSAO CENTRAL MIDI', (array) $generos, true);
}

/**
 * Limpa o título do MIDI para exibição na interface (PHP).
 * Preserva o post_title original no banco de dados.
 *
 * 1. Separa pelo primeiro '/' isolando o artista e mantendo o nome da música (incluindo medleys com mais barras).
 * 2. Remove sufixos técnicos legados (#RLM, #L, #M).
 * 3. Remove tags técnicas entre colchetes ([CM], [PRO], [DRM], etc.).
 */
function cmidi_clean_song_title($title) {
    if (!$title) {
        return '';
    }
    $song = $title;
    if (strpos($title, '/') !== false) {
        $parts = explode('/', $title, 2);
        $song = isset($parts[1]) ? trim($parts[1]) : $title;
    }
    // Remove sufixos de classificação legados (#RLM, #L, #M)
    $song = preg_replace('/#(RLM|L|M)\b/i', '', $song);
    // Remove tags técnicas entre colchetes ([CM], [PRO], etc.)
    $song = preg_replace('/\[[^\]]+\]/', '', $song);
    // Remove espaços extras
    $song = preg_replace('/\s+/', ' ', $song);
    return trim($song);
}

/** Código do arquivo que cmidi_clean_song_title() tira do nome: "#RLM [PRO]", "[CM]" ou vazio. */
function cmidi_codigo_musica($title) {
    preg_match_all('/#(?:RLM|L|M)\b|\[[^\]]+\]/i', html_entity_decode((string) $title, ENT_QUOTES, 'UTF-8'), $m);
    return mb_strtoupper(implode(' ', $m[0]), 'UTF-8');
}

/** O mesmo código, pronto para ir logo depois do nome na tela. */
function cmidi_codigo_html($title) {
    $codigo = cmidi_codigo_musica($title);
    return $codigo === '' ? '' : ' <span class="cm-codigo">' . esc_html($codigo) . '</span>';
}

/**
 * ========================================================================
 * FOOTER MODERNO CENTRAL MIDI (CHILD THEME)
 * ========================================================================
 * O rodapé é renderizado por footer.php, no próprio child. Antes ele vinha de
 * flatsome/footer.php, que abria a casca e disparava `flatsome_footer`; aqui o
 * child desligava o `flatsome_page_footer` e se pendurava no mesmo hook.
 *
 * Com o template próprio, nada mais depende desse hook, e o
 * `cmidi_render_modern_footer` deixou de existir.
 *
 * Os dois remove_action abaixo são mantidos de propósito: são rede de segurança.
 * O tema pai e alguns plugins ainda podem disparar `flatsome_footer` por outros
 * caminhos, e sem eles o rodapé legado do Flatsome reapareceria ali.
 */
add_action('init', 'cmidi_setup_modern_footer', 20);
function cmidi_setup_modern_footer() {
    // Impede o rodapé e os ícones de pagamento legados do Flatsome de aparecerem
    // se algum outro template ainda disparar o hook.
    remove_action('flatsome_footer', 'flatsome_page_footer', 10);
    remove_action('flatsome_absolute_footer_secondary', 'flatsome_footer_payment_icons');
}

/**
 * ========================================================================
 * BUSCA RÁPIDA EM TEMPO REAL (AJAX LIVE SEARCH COM SUGESTÕES)
 * ========================================================================
 */
add_action('wp_ajax_cmidi_ajax_live_search', 'cmidi_ajax_live_search');
add_action('wp_ajax_nopriv_cmidi_ajax_live_search', 'cmidi_ajax_live_search');
function cmidi_ajax_live_search() {
    $term = isset($_GET['query']) ? sanitize_text_field(wp_unslash($_GET['query'])) : '';

    if (empty($term) || mb_strlen($term) < 2) {
        wp_send_json_success(array('results' => array(), 'total' => 0));
    }

    $args = array(
        'post_type'      => 'product',
        'post_status'    => 'publish',
        's'              => $term,
        'posts_per_page' => 8,
        'no_found_rows'  => false,
        'cmidi_casa_primeiro' => true,
    );

    $query = new WP_Query($args);
    $results = array();

    if ($query->have_posts()) {
        while ($query->have_posts()) {
            $query->the_post();
            $product_id = get_the_ID();
            $product    = wc_get_product($product_id);
            // O JS trata o texto antes de mostrar: aqui vai sem entidades HTML.
            $raw_title  = html_entity_decode(get_the_title(), ENT_QUOTES, 'UTF-8');

            // Extrai artista e música
            $artist = '';
            $song   = $raw_title;
            if (strpos($raw_title, '/') !== false) {
                $parts = explode('/', $raw_title, 2);
                $artist = trim($parts[0]);
                $song   = isset($parts[1]) ? trim($parts[1]) : $raw_title;
            }

            // Limpa título da música
            if (function_exists('cmidi_clean_song_title')) {
                $song = cmidi_clean_song_title($song);
            }

            // Gênero musical
            $genres = wp_get_post_terms($product_id, 'genero_musical', array('fields' => 'names'));
            $genre_label = (!empty($genres) && !is_wp_error($genres)) ? $genres[0] : '';

            // Preço
            $price_html = $product ? $product->get_price_html() : '';

            // Thumbnail / Imagem
            $image = wp_get_attachment_image_url($product ? $product->get_image_id() : 0, 'thumbnail');
            if (!$image && function_exists('wc_placeholder_img_src')) {
                $image = wc_placeholder_img_src('thumbnail');
            }

            $results[] = array(
                'id'         => $product_id,
                'title'      => $song,
                'codigo'     => cmidi_codigo_musica($raw_title),
                'artist'     => $artist,
                'genre'      => $genre_label,
                'da_casa'    => cmidi_da_casa($raw_title, is_wp_error($genres) ? array() : $genres),
                'url'        => get_permalink($product_id),
                'price_html' => $price_html,
                'image'      => $image,
            );
        }
        wp_reset_postdata();
    }

    wp_send_json_success(array(
        'results'    => $results,
        'total'      => $query->found_posts,
        'search_url' => home_url('/?s=' . urlencode($term) . '&post_type=product')
    ));
}
