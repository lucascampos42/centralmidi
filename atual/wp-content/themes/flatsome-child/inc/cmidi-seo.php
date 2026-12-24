<?php
/**
 * Completa o SEOPress: título do catálogo de artistas e descrição das páginas que não têm uma escrita.
 * Endereço oficial (canonical), robots e sitemap ficam por conta do SEOPress.
 */

if (!defined('ABSPATH')) {
    exit;
}

/** Letra do catálogo /artistas/ ('' na entrada), ou null fora dele. */
function cmidi_seo_letra_artistas() {
    $letra = (string) get_query_var('cmidi_letra');
    if ($letra === '' && !get_query_var('cmidi_artistas')) {
        return null;
    }
    return $letra === 'outros' ? '#' : mb_strtoupper($letra);
}

add_filter('seopress_titles_title', 'cmidi_seo_titulo');
function cmidi_seo_titulo($titulo) {
    $letra = cmidi_seo_letra_artistas();
    if ($letra === null) {
        return $titulo;
    }
    return ($letra === '' ? 'MIDIs por artista, de A a Z' : "Artistas com {$letra} – MIDIs") . ' - Central MIDI';
}

add_filter('seopress_titles_desc', 'cmidi_seo_descricao');
function cmidi_seo_descricao($descricao) {
    $letra = cmidi_seo_letra_artistas();
    if ($letra !== null) {
        return $letra === ''
            ? 'Encontre MIDIs pelo nome do artista: catálogo de A a Z da Central MIDI, com demonstração para ouvir antes de comprar.'
            : "Artistas com {$letra} no catálogo da Central MIDI. Escolha o artista e ouça a demonstração de cada MIDI antes de comprar.";
    }
    // O texto das músicas é só um código antigo ("77018"); vale apenas a descrição escrita no painel.
    $escrita = is_singular('product') ? get_post_meta(get_queried_object_id(), '_seopress_titles_desc', true) : $descricao;
    if (trim((string) $escrita) !== '') {
        return $descricao;
    }

    if (is_singular('product')) {
        $midi    = CentralMidi_DB::get_midi_by_product(get_queried_object_id()) ?: array();
        $musica  = cmidi_clean_song_title(get_the_title(get_queried_object_id()));
        $artista = $midi['artista'] ?? '';
        $versao  = array('M' => ', com melodia', 'L' => ', com letra sincronizada', 'RLM' => ', com letra e melodia sincronizadas');
        $versao  = $versao[strtoupper(trim($midi['classificacao'] ?? ''))] ?? '';
        $ouvir   = empty($midi['demo_url']) ? 'Compre e baixe na Central MIDI.' : 'Ouça a demonstração, compre e baixe na Central MIDI.';
        return html_entity_decode("MIDI de {$musica}" . ($artista ? " – {$artista}" : '') . "{$versao}. {$ouvir}", ENT_QUOTES, 'UTF-8');
    }

    if (is_tax()) {
        $termo = get_queried_object();
        $nome  = html_entity_decode($termo->name, ENT_QUOTES, 'UTF-8');
        $qtd   = $termo->count > 1 ? number_format_i18n($termo->count) . ' MIDIs' : 'MIDI';
        $frase = array(
            'product_cat'       => "{$qtd} de {$nome}",
            'genero_musical'    => "{$qtd} do gênero " . cmidi_nome_genero($nome),
            'mes_de_lancamento' => "{$qtd} lançados em {$nome}",
        )[$termo->taxonomy] ?? '';
        return $frase ? "{$frase} na Central MIDI. Ouça a demonstração antes de comprar e baixe na hora." : $descricao;
    }

    if (is_shop()) {
        return 'Catálogo de MIDIs profissionais da Central MIDI, com letra e melodia sincronizadas. Ouça a demonstração antes de comprar.';
    }
    return $descricao;
}
