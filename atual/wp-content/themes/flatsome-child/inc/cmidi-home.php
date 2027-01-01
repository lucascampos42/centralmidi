<?php
/**
 * [get_featured]: miolo da home, abaixo do carrossel. Estilos, versões Central MIDI, lançamentos por mês e artistas.
 */
defined('ABSPATH') || exit;

add_shortcode('get_featured', 'cmidi_home');
function cmidi_home() {
    if (!class_exists('CentralMidi_DB')) return '';

    $meses = cmidi_home_meses();
    $casa  = cmidi_home_casa(10);
    // Um carregamento só para todos os cards da página.
    $ids = array_merge($casa, ...array_column($meses, 'ids'));
    cmidi_prime_cards($ids);
    $midis = CentralMidi_DB::get_midis_by_products($ids);

    ob_start();
    echo '<div class="cm-home-releases-wrapper">';
    cmidi_home_estilos();
    cmidi_home_faixa_casa($casa, $midis);
    cmidi_home_lancamentos($meses, $midis);
    cmidi_home_artistas();
    echo '</div>';
    return ob_get_clean();
}

function cmidi_home_cards(array $ids, array $midis) {
    foreach ($ids as $id) {
        get_template_part('template-parts/card-midi', null, array('product_id' => $id, 'midi' => $midis[$id] ?? null));
    }
}

/** Atalhos de gênero: nome no banco => nome na tela, nome curto do celular e ícone. */
function cmidi_home_estilos() {
    $estilos = array(
        'VERSAO CENTRAL MIDI' => array('Versão Central MIDI', '', 'ri-vip-crown-line'),
        'NACIONAIS'           => array('Nacionais', '', 'ri-music-2-line'),
        'INTERNACIONAIS'      => array('Internacionais', '', 'ri-earth-line'),
        'MIDIS PROFISSIONAIS' => array('Midis profissionais', 'Profissionais', 'ri-equalizer-line'),
        'GOSPEL/CATOLICAS'    => array('Gospel e católicas', 'Gospel', 'ri-heart-line'),
        'SERTANEJO'           => array('Sertanejo', '', 'ri-sparkling-line'),
        'FORRO'               => array('Forró', '', 'ri-fire-line'),
        'POP E ROCK'          => array('Pop e rock', '', 'ri-disc-line'),
        'MUSICA DO SUL'       => array('Música do Sul', '', 'ri-compass-3-line'),
        'AXE/SAMBA/PAGODE'    => array('Axé, samba e pagode', 'Axé e pagode', 'ri-sun-line'),
        'POT POURRI MAIORES'  => array('Pot-pourri maiores', '', 'ri-play-list-line'),
        'POT POURRI MENORES'  => array('Pot-pourri menores', '', 'ri-play-list-line'),
    );
    $termos = get_terms(array('taxonomy' => 'genero_musical', 'name' => array_keys($estilos)));
    $termos = is_wp_error($termos) ? array() : array_column($termos, null, 'name');
    // No celular aparecem 4, sorteados a cada visita; a faixa logo abaixo já é da Central MIDI.
    $sorteio = array_values(array_diff(array_keys($termos), array('VERSAO CENTRAL MIDI', 'POT POURRI MAIORES', 'POT POURRI MENORES')));
    shuffle($sorteio);
    $sorteio = array_slice($sorteio, 0, 4);
    ?>
    <div class="nh nh-generos">
        <div class="nh-topo"><h2>Encontre pelo estilo</h2><button type="button" class="cm-btn nh-estilos">Ver todos</button></div>
        <ul class="nh-trilho">
            <?php foreach ($estilos as $nome => list($titulo, $curto, $icone)) :
                if (empty($termos[$nome])) continue; ?>
                <li<?php echo in_array($nome, $sorteio, true) ? ' class="nh-sorteado"' : ''; ?>><a href="<?php echo esc_url(get_term_link($termos[$nome])); ?>">
                    <i class="<?php echo esc_attr($icone); ?>" aria-hidden="true"></i>
                    <strong><?php if ($curto) : ?><span class="nh-longo"><?php echo esc_html($titulo); ?></span><span class="nh-curto"><?php echo esc_html($curto); ?></span><?php else : echo esc_html($titulo); endif; ?></strong>
                    <em><?php echo esc_html(number_format_i18n($termos[$nome]->count)); ?><span class="nh-curto"> MIDIs</span></em>
                </a></li>
            <?php endforeach; ?>
        </ul>
    </div>
    <?php
}

/** Versões [CM] sorteadas a cada visita, entre 300 que se renovam a cada 6 horas. */
function cmidi_home_casa($quantas) {
    global $wpdb;
    $ids = get_transient('cmidi_home_casa');
    if (!is_array($ids)) {
        $ids = array_map('intval', $wpdb->get_col("SELECT p.ID FROM {$wpdb->posts} p JOIN " . CentralMidi_DB::table_name() . " m ON m.product_id = p.ID AND m.demo_audio <> ''
            WHERE p.post_type = 'product' AND p.post_status = 'publish' AND p.post_title LIKE '%[cm]%' ORDER BY RAND() LIMIT 300"));
        set_transient('cmidi_home_casa', $ids, 6 * HOUR_IN_SECONDS);
    }
    shuffle($ids);
    // Quem saiu da loja depois do sorteio não aparece.
    return array_slice(array_filter(array_slice($ids, 0, $quantas + 5), function ($id) { return get_post_status($id) === 'publish'; }), 0, $quantas);
}

function cmidi_home_faixa_casa(array $ids, array $midis) {
    if (!$ids) return;
    $genero = get_term_by('name', 'VERSAO CENTRAL MIDI', 'genero_musical');
    ?>
    <div class="nh nh-casa">
        <div class="nh-topo">
            <div><h2>Versões Central MIDI</h2><p>Arranjos da nossa equipe.</p></div>
            <div class="nh-acoes">
                <?php if ($genero) : ?><a class="cm-btn" href="<?php echo esc_url(get_term_link($genero)); ?>">Ver todas</a><?php endif; ?>
                <button type="button" class="nh-seta" data-lado="-1" aria-label="Músicas anteriores"><i class="ri-arrow-left-s-line" aria-hidden="true"></i></button>
                <button type="button" class="nh-seta" data-lado="1" aria-label="Próximas músicas"><i class="ri-arrow-right-s-line" aria-hidden="true"></i></button>
            </div>
        </div>
        <div class="nh-trilho nh-cards" tabindex="0" role="group" aria-label="Versões Central MIDI"><?php cmidi_home_cards($ids, $midis); ?></div>
    </div>
    <?php
}

/** Os três meses mais novos da loja, com até 28 músicas cada (7 linhas de 4). */
function cmidi_home_meses() {
    $ano      = (int) date('Y');
    $do_banco = CentralMidi_DB::get_meses_por_ano($ano);
    $meses    = array();
    for ($i = 0; $i < 3; $i++) {
        $total = $ano * 12 + (int) date('n') - 1 - $i;
        list($m, $a) = isset($do_banco[$i]) ? array((int) $do_banco[$i], $ano) : array($total % 12 + 1, intdiv($total, 12));
        $ids = CentralMidi_DB::get_midis_by_month($m, $a, 28);
        if ($ids) {
            $meses[] = array('mes' => $m, 'ano' => $a, 'nome' => CentralMidi_DB::mes_nome($m), 'total' => CentralMidi_DB::count_by_month($m, $a), 'ids' => $ids);
        }
    }
    return $meses;
}

function cmidi_home_lancamentos(array $meses, array $midis) {
    $siglas = array(1 => 'jan', 'fev', 'mar', 'abr', 'mai', 'jun', 'jul', 'ago', 'set', 'out', 'nov', 'dez');
    ?>
    <div class="nh nh-lanc">
        <div class="nh-topo">
            <div><h2>Lançamentos</h2><p>Escolha o mês para ver as novidades.</p></div>
            <button type="button" class="nh-filtrar" aria-expanded="false"><i class="ri-equalizer-line" aria-hidden="true"></i> Filtrar e ordenar</button>
            <?php cmidi_barra_listas(true); ?>
            <div class="nh-abas" role="tablist" aria-label="Mês de lançamento">
                <?php foreach ($meses as $i => $m) : ?>
                    <button type="button" role="tab" id="nh-aba-<?php echo $i; ?>" aria-controls="nh-mes-<?php echo $i; ?>" aria-selected="<?php echo $i ? 'false' : 'true'; ?>" tabindex="<?php echo $i ? -1 : 0; ?>"><?php echo esc_html($m['nome']); ?> <span class="ano"><?php echo (int) $m['ano']; ?></span></button>
                <?php endforeach; ?>
            </div>
        </div>
        <?php foreach ($meses as $i => $m) :
            $termo = get_term_by('slug', $siglas[$m['mes']] . '-' . $m['ano'], 'mes_de_lancamento');
            $url   = $termo ? get_term_link($termo) : add_query_arg('mes', sprintf('%d%02d', $m['ano'], $m['mes']), home_url('/midis/')); ?>
            <section class="cm-month-section nh-mes" role="tabpanel" id="nh-mes-<?php echo $i; ?>" aria-labelledby="nh-aba-<?php echo $i; ?>"<?php echo $i ? ' hidden' : ''; ?>>
                <div class="nh-mes-topo">
                    <p><?php echo esc_html(sprintf(_n('%s música', '%s músicas', $m['total']), number_format_i18n($m['total'])) . ' em ' . $m['nome']); ?></p>
                    <button type="button" class="cm-btn cm-play-monthly-playlist" title="Reproduzir as músicas de <?php echo esc_attr($m['nome']); ?>"><i class="ri-play-list-2-fill"></i> Reproduzir Lista</button>
                </div>
                <div class="cm-tracks-grid"><?php cmidi_home_cards($m['ids'], $midis); ?></div>
                <div class="nh-fim">
                    <?php if (count($m['ids']) > 14) : ?><button type="button" class="cm-btn nh-mais">Mostrar mais</button><?php endif; ?>
                    <a href="<?php echo esc_url($url); ?>" class="cm-btn">Ver todos de <?php echo esc_html($m['nome']); ?> (<?php echo (int) $m['total']; ?>) <i class="ri-arrow-right-line" aria-hidden="true"></i></a>
                </div>
            </section>
        <?php endforeach; ?>
    </div>
    <?php
}

/** Os artistas com foto que têm mais músicas. Foto nova no painel entra aqui sozinha. */
function cmidi_home_artistas() {
    global $wpdb;
    $artistas = $wpdb->get_results('SELECT a.nome, a.foto_id, COUNT(*) AS total FROM ' . CentralMidi_DB::artistas_table_name() . ' a JOIN ' . CentralMidi_DB::table_name() . ' m ON m.artista_id = a.id AND m.publicado = 1
        WHERE a.foto_id > 0 GROUP BY a.id ORDER BY total DESC LIMIT 8');
    if (count($artistas) < 4) return;
    ?>
    <div class="nh nh-art">
        <div class="nh-topo"><h2>Artistas em destaque</h2><a href="<?php echo esc_url(home_url('/artistas/')); ?>" class="cm-btn">Ver todos <i class="ri-arrow-right-line" aria-hidden="true"></i></a></div>
        <ul class="nh-trilho">
            <?php foreach ($artistas as $a) :
                $foto = wp_get_attachment_image((int) $a->foto_id, 'medium', false, array('alt' => ''));
                $termo = get_term_by('name', $a->nome, 'product_cat');
                if (!$foto || !$termo) continue; ?>
                <li><a href="<?php echo esc_url(get_term_link($termo)); ?>"><?php echo $foto; ?><strong><?php echo esc_html($a->nome); ?></strong><em><?php echo esc_html(number_format_i18n($a->total)); ?> MIDIs</em></a></li>
            <?php endforeach; ?>
        </ul>
    </div>
    <?php
}
