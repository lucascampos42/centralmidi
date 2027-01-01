<?php
/**
 * Template Name: Ferramentas Admin Vue
 */
if (!is_user_logged_in() || !current_user_can('manage_options')) {
  // Volta para a mesma tela do painel depois de entrar.
  wp_redirect(wp_login_url(home_url(wp_unslash($_SERVER['REQUEST_URI']))));
  exit;
}
// Instalável no celular e no computador. Sem service worker: o painel só faz sentido com internet.
add_action('wp_head', function () {
  $uri = get_stylesheet_directory_uri() . '/assets';
  ?>
  <link rel="manifest" href="<?php echo esc_url($uri . '/painel-app.json'); ?>">
  <link rel="icon" href="<?php echo esc_url($uri . '/img/painel-192.png'); ?>">
  <link rel="apple-touch-icon" href="<?php echo esc_url($uri . '/img/painel-192.png'); ?>">
  <meta name="apple-mobile-web-app-title" content="Painel MIDI">
  <?php
});
get_header();
$ajax_url = admin_url('admin-ajax.php');
$nonce = wp_create_nonce('pa_admin_nonce');
$painel_dir = get_stylesheet_directory() . '/assets';
$painel_uri = get_stylesheet_directory_uri() . '/assets';
?>
<link rel="stylesheet" href="<?php echo esc_url($painel_uri . '/css/painel.css?ver=' . filemtime($painel_dir . '/css/painel.css')); ?>">

<main id="main" class="admin-tools-page">
  <div id="app" v-cloak>
    <div class="painel">
      <!-- Toast Notification -->
      <transition name="toast">
        <div v-if="toast.show" :class="['admin-toast', toast.type]">
          {{ toast.message }}
        </div>
      </transition>

      <header class="barra">
        <a class="marca" href="<?php echo esc_url(home_url('/')); ?>">Central MIDI</a>
        <!-- Navegação de Abas -->
        <div class="admin-tabs-nav">
          <button type="button" class="tab-nav-btn" :class="{ 'is-active': activeTab === 'produtos' }" @click="activeTab = 'produtos'">
            <i class="ri-music-2-line" aria-hidden="true"></i> Produtos <span class="tab-count">{{ num(stats.total) }}</span>
          </button>
          <button type="button" class="tab-nav-btn" :class="{ 'is-active': activeTab === 'lancamentos' }" @click="activeTab = 'lancamentos'">
            <i class="ri-calendar-event-line" aria-hidden="true"></i> Lançamentos
          </button>
          <button type="button" class="tab-nav-btn" :class="{ 'is-active': activeTab === 'pedidos' }" @click="activeTab = 'pedidos'">
            <i class="ri-shopping-bag-3-line" aria-hidden="true"></i> Pedidos
          </button>
          <button type="button" class="tab-nav-btn" :class="{ 'is-active': activeTab === 'demos' }" @click="activeTab = 'demos'">
            <i class="ri-headphone-line" aria-hidden="true"></i> Demos
            <span v-if="demoAudit && demoAudit.pairs.length" class="tab-count">{{ demoAudit.pairs.length }} para conferir</span>
          </button>
          <button type="button" class="tab-nav-btn" :class="{ 'is-active': activeTab === 'fotos' }" @click="activeTab = 'fotos'">
            <i class="ri-image-line" aria-hidden="true"></i> <span>Fotos<span class="so-largo"> de artistas</span></span>
          </button>
          <button type="button" class="tab-nav-btn so-largo" :class="{ 'is-active': activeTab === 'emails' }" @click="activeTab = 'emails'">
            <i class="ri-mail-line" aria-hidden="true"></i> E-mails
          </button>
        </div>
        <div class="barra-fim">
          <button type="button" class="button quieto icone" aria-label="Alternar tema claro e escuro" title="Tema claro ou escuro" @click="alternarTema"><i class="ri-contrast-2-line" aria-hidden="true"></i></button>
          <a class="button quieto" href="<?php echo esc_url(home_url('/')); ?>"><i class="ri-store-2-line" aria-hidden="true"></i> Ver loja</a>
        </div>
      </header>

      <!-- CONTEÚDO DA ABA 1: PRODUTOS -->
      <div v-show="activeTab === 'produtos'" class="painel-aba">
        <div class="filtros">
          <div class="busca"><i class="ri-search-line" aria-hidden="true"></i>
          <input type="search" v-model="filters.search" placeholder="Buscar música" aria-label="Buscar música" @keyup.enter="loadProducts(1)"></div>
          <input type="search" v-model="filters.filtro_demo_search" placeholder="Arquivo da demo" aria-label="Buscar pelo arquivo da demo" @keyup.enter="loadProducts(1)">
          <input type="number" v-model="filters.search_id" placeholder="ID" aria-label="Buscar por ID" style="flex-basis: 84px;" @keyup.enter="loadProducts(1)">
          <div class="artista-picker">
            <input type="text" v-model="filtroArtista.artista_busca" :class="{ ativo: filters.filtro_artista }" placeholder="Artista" aria-label="Filtrar por artista"
                   @input="buscarArtista(filtroArtista)" @keydown.escape="filtroArtista.artista_opcoes = []">
            <ul v-if="filtroArtista.artista_opcoes.length" class="artista-opcoes">
              <li v-for="o in filtroArtista.artista_opcoes" :key="o.id" @click="filtrarPorArtista(o)">{{ o.name }} <em>{{ o.count }}</em></li>
            </ul>
            <button v-if="filters.filtro_artista" type="button" class="artista-limpar" aria-label="Limpar filtro de artista" @click="filtrarPorArtista(null)">&times;</button>
          </div>
          <select v-model="filters.filtro_genero" :class="{ ativo: filters.filtro_genero }" aria-label="Filtrar por gênero">
            <option value="">Gênero</option>
            <option v-for="t in taxonomies.genero_musical" :key="t.id" :value="t.id">{{ t.name }}</option>
          </select>
          <select v-model="filters.filtro_mes" :class="{ ativo: filters.filtro_mes }" aria-label="Filtrar por mês">
            <option value="">Mês</option>
            <option v-for="t in taxonomies.mes_de_lancamento" :key="t.id" :value="t.id">{{ t.name }}</option>
          </select>
          <select v-model="filters.filtro_demo" :class="{ ativo: filters.filtro_demo !== 'all' }" aria-label="Filtrar por demo">
            <option value="all">Demo</option>
            <option value="has">Com demo</option>
            <option value="none">Sem demo</option>
          </select>
          <select v-model="filters.filtro_status" :class="{ ativo: filters.filtro_status }" aria-label="Filtrar por publicação">
            <option value="">Publicação</option>
            <option value="publish">Publicadas</option>
            <option value="draft">Fora da loja</option>
          </select>
          <select :value="ordem" style="flex-basis: 146px;" :class="{ ativo: ordem }" aria-label="Ordenar" @change="ordenar($event.target.value)">
            <option value="">Mais novas</option>
            <option value="nome">Nome (A–Z)</option>
            <option value="menor">Menor preço</option>
            <option value="maior">Maior preço</option>
          </select>
          <button v-if="temFiltro" type="button" @click="clearFilters" class="button quieto">Limpar filtros</button>
          <button type="button" class="button so-largo" :aria-expanded="String(precos.aberto)" @click="abrirPrecos">
            <i class="ri-price-tag-3-line" aria-hidden="true"></i> Preço em lote
          </button>
          <button type="button" class="button so-largo" :aria-expanded="String(generos.aberto)" @click="abrirGeneros">
            <i class="ri-disc-line" aria-hidden="true"></i> Gênero do artista
          </button>
          <button type="button" class="button so-largo" :aria-expanded="String(nomes.aberto)" @click="abrirNomes">
            <i class="ri-edit-line" aria-hidden="true"></i> Nome em lote
          </button>
          <button type="button" @click="checkDuplicates" class="button" :disabled="isCheckingDupes">
            <i class="ri-file-copy-line" aria-hidden="true"></i> {{ isCheckingDupes ? 'Verificando...' : 'Duplicidades' }}
          </button>
          <button type="button" @click="exportCSV" class="button" :disabled="isExporting">
            <i class="ri-download-line" aria-hidden="true"></i> {{ isExporting ? 'Exportando...' : 'Exportar CSV' }}
          </button>
        </div>

        <form v-if="precos.aberto" class="lote-preco so-largo" @submit.prevent="trocarPrecos">
          <label>Músicas que custam
            <select v-model="precos.de">
              <option value="">Qualquer preço ({{ num(precos.itens.reduce((n, i) => n + i.total, 0)) }})</option>
              <option v-for="i in precos.itens" :key="i.valor" :value="i.valor">R${{ i.valor }} ({{ num(i.total) }})</option>
            </select>
          </label>
          <label>Novo preço (R$)<input type="number" v-model="precos.para" min="1" max="1000" step="0.01" placeholder="0.00" required></label>
          <button type="submit" class="button primary" :disabled="!precoAlvo || precos.ocupado || isLoading">{{ precos.ocupado ? 'Trocando...' : precoAlvo ? 'Trocar ' + num(precoAlvo) + (precoAlvo === 1 ? ' música' : ' músicas') : 'Trocar' }}</button>
          <button type="button" class="button quieto" @click="precos.aberto = false">Fechar</button>
          <p>Vale para todas as músicas da lista abaixo, em todas as páginas. Escolha quais com os filtros acima.</p>
          <p v-if="precos.ultimo">Última troca: {{ num(precos.ultimo.total) }} {{ precos.ultimo.total === 1 ? 'música' : 'músicas' }} para R${{ precos.ultimo.novo }}, em {{ precos.ultimo.quando }}.
            <button type="button" class="button button-sm" :disabled="precos.ocupado" @click="desfazerPrecos">Desfazer</button></p>
        </form>

        <form v-if="generos.aberto" class="lote-preco so-largo" @submit.prevent="trocarGeneros">
          <p v-if="!filters.filtro_artista">Escolha um artista no filtro acima para ver os gêneros das músicas dele.</p>
          <template v-else>
            <fieldset class="lote-generos">
              <legend>Trocar as músicas que estão em</legend>
              <label v-for="g in generos.itens" :key="g.id"><input type="checkbox" v-model="g.marcado"> {{ g.nome }} <em>{{ num(g.total) }}</em></label>
              <button v-if="generos.itens.some(g => !g.marcado)" type="button" class="button button-sm" @click="generos.itens.forEach(g => { g.marcado = true; })">Marcar todos</button>
            </fieldset>
            <label>Gênero novo
              <select v-model="generos.para" required>
                <option value="" disabled>Escolha</option>
                <option v-for="t in taxonomies.genero_musical" :key="t.id" :value="t.id">{{ t.name }}</option>
              </select>
            </label>
            <button type="submit" class="button primary" :disabled="!generoAlvo || generos.ocupado || isLoading">{{ generos.ocupado ? 'Trocando...' : generoAlvo ? 'Trocar ' + num(generoAlvo) + (generoAlvo === 1 ? ' música' : ' músicas') : 'Trocar' }}</button>
            <button type="button" class="button quieto" @click="generos.aberto = false">Fechar</button>
            <p>Versão Central MIDI, Midis Profissionais, Promoção e Pot Pourri vêm desmarcados: quem troca tira a música dessas listas da loja. Depois, cada música pode ser ajustada na tabela abaixo.</p>
          </template>
          <p v-if="generos.ultimo">Última troca: {{ num(generos.ultimo.total) }} {{ generos.ultimo.total === 1 ? 'música' : 'músicas' }} de {{ generos.ultimo.artista }} para {{ generos.ultimo.para }}, em {{ generos.ultimo.quando }}.
            <button type="button" class="button button-sm" :disabled="generos.ocupado" @click="desfazerGeneros">Desfazer</button></p>
        </form>

        <form v-if="nomes.aberto" class="lote-preco so-largo" @submit.prevent="verNomes">
          <label>Trocar este trecho do nome<input type="text" v-model="nomes.de" @input="nomes.previa = null" maxlength="200" required></label>
          <label>Por este<input type="text" v-model="nomes.para" @input="nomes.previa = null" maxlength="200" placeholder="Vazio apaga o trecho"></label>
          <button type="submit" class="button" :class="{ primary: !nomes.previa }" :disabled="!nomes.de.trim() || nomes.ocupado || isLoading">{{ nomes.ocupado ? 'Aguarde...' : 'Ver como fica' }}</button>
          <button v-if="nomes.previa && nomes.previa.total" type="button" class="button primary" :disabled="nomes.ocupado || isLoading" @click="trocarNomes">Trocar {{ num(nomes.previa.total) }} {{ nomes.previa.total === 1 ? 'música' : 'músicas' }}</button>
          <button type="button" class="button quieto" @click="nomes.aberto = false">Fechar</button>
          <p>Vale para {{ temFiltro ? 'as músicas do filtro acima' : 'todas as músicas; use os filtros acima para escolher só algumas' }}. Maiúsculas e minúsculas não fazem diferença na procura.</p>
          <div v-if="nomes.previa" class="lote-nomes" role="status">
            <p v-if="!nomes.previa.total">Nenhuma música muda com essa troca.</p>
            <template v-else>
              <p v-if="nomes.previa.total > nomes.previa.itens.length">Mostrando as primeiras {{ nomes.previa.itens.length }} de {{ num(nomes.previa.total) }}.</p>
              <ul><li v-for="i in nomes.previa.itens" :key="i.id"><del>{{ i.antes }}</del><ins>{{ i.depois }}</ins></li></ul>
            </template>
          </div>
          <p v-if="nomes.ultimo">Última troca: "{{ nomes.ultimo.de }}" por {{ nomes.ultimo.para ? '"' + nomes.ultimo.para + '"' : 'nada' }} em {{ num(nomes.ultimo.total) }} {{ nomes.ultimo.total === 1 ? 'música' : 'músicas' }}, em {{ nomes.ultimo.quando }}.
            <button type="button" class="button button-sm" :disabled="nomes.ocupado" @click="desfazerNomes">Desfazer</button></p>
        </form>

        <?php ob_start(); // A mesma tabela serve à guia Lançamentos. ?>
        <div class="tabela">
          <div v-if="isLoading" class="carregando" role="status" aria-label="Carregando"></div>
          <table v-if="products.length" class="results-table prod-table" :class="{ 'is-loading': isLoading }">
            <thead>
              <tr>
                <th style="width: 54px;"><span class="screen-reader-text">Ouvir</span></th>
                <th>Publicada</th>
                <th style="width: 22%;">Música</th>
                <th style="width: 15%;">Artista</th>
                <th>Classificação</th>
                <th style="width: 12%;">Gênero</th>
                <th style="min-width: 104px;">Mês</th>
                <th class="num" style="width: 104px;" :aria-sort="{ menor: 'ascending', maior: 'descending' }[ordem] || 'none'">
                  <button type="button" class="ordenar" title="Ordenar por preço" @click="ordenar(ordem === 'menor' ? 'maior' : ordem ? '' : 'menor')">Preço (R$) <i :class="{ menor: 'ri-arrow-up-line', maior: 'ri-arrow-down-line' }[ordem] || 'ri-arrow-up-down-line'" aria-hidden="true"></i></button>
                </th>
                <th style="width: 18%;">Arquivo da demo</th>
                <th>ID</th>
                <th></th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="p in products" :key="p.id" :class="{ tocando: player.url && player.url === p.url_demo }">
                <td data-label="Ouvir">
                  <button type="button" class="btn-play capa" :class="{ playing: player.url && player.url === p.url_demo }" :disabled="!p.url_demo"
                          :aria-label="p.url_demo ? 'Ouvir ' + p.title : 'Sem demo'" @click="tocar(p.url_demo, p.title)">
                    <i :class="player.url && player.url === p.url_demo ? 'ri-volume-up-fill' : 'ri-play-fill'"></i>
                  </button>
                </td>
                <td data-label="Publicada" class="col-publicada">
                  <input type="checkbox" :checked="p.publicada" :disabled="p.isSaving" :aria-label="'Publicada na loja: ' + p.title"
                         :title="p.publicada ? 'Está na loja. Desmarque para tirar.' : 'Fora da loja. Marque para publicar.'" @click.prevent="alternarPublicada(p)">
                </td>
                <td data-label="Música">
                  <input type="text" class="cell-edit musica" :value="p.title" :title="p.title" aria-label="Música"
                         @change="salvarTexto(p, 'post_title', $event)" @keydown.escape="$event.target.value = p.title" :disabled="p.isSaving">
                </td>
                <td data-label="Artista">
                  <div class="artista-picker">
                    <input type="text" class="cell-edit" v-model="p.artista_busca" aria-label="Artista"
                           @input="buscarArtista(p)" @keydown.escape="p.artista_opcoes = []"
                           placeholder="Buscar artista" :disabled="p.isSaving">
                    <ul v-if="p.artista_opcoes && p.artista_opcoes.length" class="artista-opcoes">
                      <li v-for="o in p.artista_opcoes" :key="o.id" @click="escolherArtista(p, o)">{{ o.name }} <em v-if="o.count">{{ o.count }}</em></li>
                    </ul>
                    <button v-if="p.artista_id" type="button" class="artista-limpar" aria-label="Remover artista"
                            @click="limparArtista(p)" :disabled="p.isSaving">&times;</button>
                  </div>
                </td>
                <td data-label="Classificação">
                  <div class="canais" role="group" aria-label="Classificação">
                    <button v-for="c in classificacoes" :key="c.valor" type="button" :style="{ '--cor': c.cor }" :aria-pressed="String(p.rlm === c.valor)"
                            :title="p.rlm === c.valor ? c.nome + ' (clique para tirar)' : c.nome" :disabled="p.isSaving" @click="classificar(p, c.valor)">{{ c.valor }}</button>
                  </div>
                </td>
                <td data-label="Gênero">
                  <select v-model="p.genero_ids[0]" class="cell-edit" aria-label="Gênero" @change="saveProduct(p, 'genero_musical')" :disabled="p.isSaving">
                    <option value="">Nenhum</option>
                    <option v-for="t in taxonomies.genero_musical" :key="t.id" :value="t.id">{{ t.name }}</option>
                  </select>
                </td>
                <td data-label="Mês">
                  <select v-model="p.mes_ids[0]" class="cell-edit" aria-label="Mês" @change="saveProduct(p, 'mes_de_lancamento')" :disabled="p.isSaving">
                    <option value="">Nenhum</option>
                    <option v-for="t in taxonomies.mes_de_lancamento" :key="t.id" :value="t.id">{{ t.name }}</option>
                  </select>
                </td>
                <td data-label="Preço">
                  <input type="number" step="0.01" v-model="p.preco" class="cell-edit preco" aria-label="Preço" @change="saveProduct(p, '_regular_price')" :disabled="p.isSaving">
                </td>
                <td data-label="Demo">
                  <input type="text" class="cell-edit discreto" :value="p.url_demo" :title="p.url_demo" placeholder="Sem demo" aria-label="Caminho da demo"
                         @change="salvarTexto(p, 'url_demo', $event)" @keydown.escape="$event.target.value = p.url_demo" :disabled="p.isSaving">
                </td>
                <td class="col-id" data-label="ID">{{ p.id }}</td>
                <td data-label="">
                  <div class="fim">
                    <span v-if="p.isSaving" class="save-spinner" role="status" aria-label="Salvando"></span>
                    <i v-else-if="p.salvo" class="ri-check-line salvo" role="status" aria-label="Salvo"></i>
                    <a class="abrir" :href="p.edit_url" target="_blank" aria-label="Editar no WordPress" title="Editar no WordPress"><i class="ri-external-link-line"></i></a>
                  </div>
                </td>
              </tr>
            </tbody>
          </table>
          <div v-else-if="!isLoading" class="vazio"><i class="ri-search-line" aria-hidden="true"></i>Nenhum produto com esses filtros.</div>
        </div>

        <div v-if="products.length" class="prod-pagination">
          <span class="esq"><strong>{{ num(totalProducts) }}</strong> {{ totalProducts === 1 ? 'produto' : 'produtos' }}</span>
          <label>Por página
            <select v-model="limit" @change="loadProducts(1)">
              <option v-for="n in [10, 20, 50, 100]" :key="n" :value="n">{{ n }}</option>
            </select>
          </label>
          <button type="button" @click="loadProducts(1)" class="button button-sm" :disabled="currentPage <= 1" aria-label="Primeira página"><i class="ri-skip-left-line"></i></button>
          <button type="button" @click="loadProducts(currentPage - 1)" class="button button-sm" :disabled="currentPage <= 1" aria-label="Página anterior"><i class="ri-arrow-left-s-line"></i></button>
          <span class="meio">{{ num(currentPage) }} de {{ num(totalPages) }}</span>
          <button type="button" @click="loadProducts(currentPage + 1)" class="button button-sm" :disabled="currentPage >= totalPages" aria-label="Próxima página"><i class="ri-arrow-right-s-line"></i></button>
          <button type="button" @click="loadProducts(totalPages)" class="button button-sm" :disabled="currentPage >= totalPages" aria-label="Última página"><i class="ri-skip-right-line"></i></button>
        </div>
        <?php $tabela_produtos = ob_get_clean(); ?>
        <template v-if="activeTab === 'produtos'"><?php echo $tabela_produtos; ?></template>
      </div>

      <!-- CONTEÚDO DA ABA 2: CONCILIAÇÃO DE DEMOS & ÓRFÃOS -->
      <div v-show="activeTab === 'demos'" class="painel-aba">
        <div v-if="!demoAudit" class="vazio">
          <template v-if="isAuditingDemos"><span class="save-spinner"></span>Comparando os arquivos de demo com os produtos...</template>
          <template v-else><i class="ri-headphone-line" aria-hidden="true"></i>Não foi possível comparar as demos.
            <button type="button" @click="runDemoAudit" class="button primary">Tentar de novo</button></template>
        </div>
        <div v-if="demoAudit" class="linha-topo">
          <div class="secoes">
            <button v-for="c in cartoesDemo" :key="c.secao" type="button" :class="{ 'is-active': demoSecao === c.secao }" @click="demoSecao = c.secao">{{ c.nome }} <strong>{{ num(c.total) }}</strong></button>
          </div>
          <div class="acoes">
            <p>{{ num(demoAudit.summary.matched_exact) }} produtos com demo certa, {{ num(demoAudit.summary.total_disk_files) }} arquivos na pasta</p>
            <button type="button" @click="runDemoAudit" class="button" :disabled="isAuditingDemos">
              <span v-if="isAuditingDemos" class="save-spinner"></span><i v-else class="ri-refresh-line" aria-hidden="true"></i> Atualizar
            </button>
          </div>
        </div>
        <div v-if="demoAudit && !cartoesDemo.find(c => c.secao === demoSecao).total" class="vazio"><i class="ri-check-double-line" aria-hidden="true"></i>Nada pendente aqui.</div>

        <!-- Seção 1: Vínculos Corrigíveis -->
        <div v-if="demoAudit && demoSecao === 'fixable' && demoAudit.fixable.length" class="secao">
          <div class="linha-topo">
            <p>O arquivo físico existe no disco mas o caminho no banco tem diferenças de URL-encode (<code>%5B</code>), HTML Entities (<code>&#039;</code>) ou subpastas.</p>
            <button type="button" @click="applyDemoFixes" class="button primary" :disabled="isApplyingFixes">
              {{ isApplyingFixes ? 'Aplicando Correções...' : 'Corrigir Todos os ' + demoAudit.fixable.length + ' Vínculos Automaticamente' }}
            </button>
          </div>

          <div class="tabela">
            <table class="results-table audit-tabela">
              <thead>
                <tr>
                  <th style="width: 70px;">ID</th>
                  <th>Produto</th>
                  <th>Caminho no cadastro</th>
                  <th>Arquivo encontrado</th>
                  <th style="width: 90px;">Tipo</th>
                  <th style="width: 120px; text-align: center;">Ação</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="(f, idx) in demoAudit.fixable.slice(0, 100)" :key="f.id">
                  <td>{{ f.id }}</td>
                  <td><strong>{{ f.title }}</strong></td>
                  <td><code class="code-danger">{{ f.current }}</code></td>
                  <td><code class="code-success">{{ f.suggested }}</code></td>
                  <td><span class="badge-pill" :class="f.match_type">{{ f.match_type === 'decode' ? 'URL/HTML' : 'Fuzzy' }}</span></td>
                  <td style="text-align: center;">
                    <button type="button" class="button primary button-sm" @click="applySingleFix(f, idx)" :disabled="f.isFixing">
                      {{ f.isFixing ? 'Corrigindo...' : 'Corrigir' }}
                    </button>
                  </td>
                </tr>
              </tbody>
            </table>
            <p v-if="demoAudit.fixable.length > 100" class="table-more-hint">
              Mostrando os primeiros 100 itens de {{ demoAudit.fixable.length }}. Você pode corrigir individualmente cada linha ou usar o botão superior para corrigir todos em lote.
            </p>
          </div>
        </div>

        <!-- Demos novas que ainda não substituíram a do produto -->
        <div v-if="demoAudit && demoSecao === 'pairs' && demoAudit.pairs.length" class="secao">
          <div class="linha-topo">
            <p>Ouça as duas versões. Ao trocar, a nova passa a tocar no produto e a antiga vai para o backup.</p>
            <button type="button" @click="swapSelectedPairs" class="button primary" :disabled="isSwappingPairs || !selectedPairs.length">
              {{ isSwappingPairs ? 'Trocando ' + lote.feitas + ' de ' + lote.total : 'Trocar selecionadas (' + selectedPairs.length + ')' }}
            </button>
          </div>

          <progress v-if="isSwappingPairs" class="lote-progresso" :value="lote.feitas" :max="lote.total" aria-label="Progresso da troca"></progress>
          <div class="tabela">
            <table class="results-table audit-tabela">
              <thead>
                <tr>
                  <th style="width: 40px; text-align: center;">
                    <input type="checkbox" aria-label="Selecionar todas" :checked="selectedPairs.length === demoAudit.pairs.length" :disabled="isSwappingPairs" @change="selectAllPairs($event.target.checked)" style="margin: 0;">
                  </th>
                  <th>Produto</th>
                  <th>Demo atual</th>
                  <th>Demo nova</th>
                  <th style="width: 100px; text-align: center;">Ação</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="p in demoAudit.pairs" :key="p.nova">
                  <td style="text-align: center;">
                    <input type="checkbox" v-model="p.selected" :aria-label="'Selecionar ' + p.title" :disabled="isSwappingPairs || p.isSwapping" style="margin: 0;">
                  </td>
                  <td>
                    <a :href="getEditPostUrl(p.product_id)" target="_blank" title="Abrir produto no WordPress"><strong>{{ p.title }}</strong></a>
                  </td>
                  <td>
                    <div class="demo-cell"><button type="button" class="btn-play" :class="{ playing: player.url === p.atual_url }" aria-label="Ouvir demo atual" @click="tocarPar(p, 'atual')"><i :class="player.url === p.atual_url ? 'ri-volume-up-fill' : 'ri-play-fill'"></i></button><div><small>{{ p.atual_data }}</small><code>{{ p.atual }}</code></div></div>
                  </td>
                  <td>
                    <div class="demo-cell"><button type="button" class="btn-play" :class="{ playing: player.url === p.nova_url }" aria-label="Ouvir demo nova" @click="tocarPar(p, 'nova')"><i :class="player.url === p.nova_url ? 'ri-volume-up-fill' : 'ri-play-fill'"></i></button><div class="nova"><small>{{ p.nova_data }}</small><code class="code-success">{{ p.nova }}</code></div></div>
                  </td>
                  <td style="text-align: center;">
                    <button type="button" class="button button-sm" @click="swapPair(p)" :disabled="isSwappingPairs || p.isSwapping">{{ p.isSwapping ? 'Trocando...' : 'Trocar' }}</button>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>

        <!-- Seção 2: Arquivos Órfãos no Disco (Sem Produto) -->
        <div v-if="demoAudit && demoSecao === 'orphans' && demoAudit.orphans.length" class="secao">
          <div class="linha-topo">
            <p>Demos da pasta <code>/demos/sem_cadastro/</code> que nenhum produto usa. Ouça, confira os dados e crie o produto.</p>
            <div style="display: flex; gap: 8px; align-items: center; flex-wrap: wrap;">
              <input type="text" v-model="orphansSearch" placeholder="Filtrar arquivo, música ou artista..." class="prod-input" style="width: 250px;" @input="orphansPage = 1">
              <button type="button" @click="exportOrphansCSV" class="button">Exportar CSV</button>
            </div>
          </div>

          <div class="tabela">
            <table class="results-table orfaos-table">
              <thead>
                <tr>
                  <th style="width: 40px;">Áudio</th>
                  <th style="width: 180px;">Arquivo</th>
                  <th style="width: 180px;">Artista</th>
                  <th style="min-width: 180px;">Música</th>
                  <th style="width: 140px;">Gênero</th>
                  <th style="width: 90px;">Classificação</th>
                  <th style="width: 120px;">Mês</th>
                  <th style="width: 75px;">Preço</th>
                  <th style="width: 80px; text-align: center;">Publicado</th>
                  <th style="width: 110px;">Ação</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="o in paginatedOrphans" :key="o.path">
                  <td>
                    <button type="button" class="btn-play" :class="{ playing: player.url === o.url }" aria-label="Ouvir demo" @click="tocar(o.url, o.filename)"><i :class="player.url === o.url ? 'ri-volume-up-fill' : 'ri-play-fill'"></i></button>
                  </td>
                  <td>
                    <code>{{ o.path }}</code>
                  </td>
                  <td>
                    <div class="artista-picker">
                      <input type="text" class="prod-input" v-model="o.artist_busca"
                             @input="o.artist_id = ''; buscarArtistaOrphan(o)" @keydown.escape="o.artist_opcoes = []"
                             :placeholder="o.deduced_artist || 'Buscar artista...'" :disabled="o.isCreating">
                      <ul v-if="o.artist_opcoes.length" class="artista-opcoes">
                        <li v-for="a in o.artist_opcoes" :key="a.id" @click="escolherArtistaOrphan(o, a)">{{ a.name }} <em>({{ a.count }})</em></li>
                      </ul>
                      <button v-if="o.artist_id" type="button" class="artista-limpar" title="Remover artista"
                              @click="limparArtistaOrphan(o)" :disabled="o.isCreating">&times;</button>
                    </div>
                  </td>
                  <td>
                    <input type="text" class="prod-input" v-model="o.deduced_title" placeholder="Título da Música" :disabled="o.isCreating">
                  </td>
                  <td>
                    <select v-model="o.genre_id" class="prod-select" :disabled="o.isCreating">
                      <option value="">Gênero</option>
                      <option v-for="g in taxonomies.genero_musical" :key="g.id" :value="g.id">{{ g.name }}</option>
                    </select>
                  </td>
                  <td>
                    <select v-model="o.rlm" class="prod-select" :disabled="o.isCreating">
                      <option value="M">M (Melodia)</option>
                      <option value="L">L (Letra)</option>
                      <option value="RLM">RLM (Ambos)</option>
                    </select>
                  </td>
                  <td>
                    <select v-model="o.mes_id" class="prod-select" :disabled="o.isCreating" style="max-width: 130px;">
                      <option value="">Mês</option>
                      <option v-for="m in allAvailableMonths" :key="m.value" :value="m.value">{{ m.label }}</option>
                    </select>
                  </td>
                  <td>
                    <input type="number" step="0.50" min="0" class="prod-input" v-model="o.price" style="width: 70px;" :disabled="o.isCreating">
                  </td>
                  <td style="text-align: center;">
                    <label style="cursor: pointer; display: inline-flex; align-items: center; justify-content: center; margin: 0;">
                      <input type="checkbox" v-model="o.publicado" :disabled="o.isCreating" style="margin: 0; width: 16px; cursor: pointer;">
                    </label>
                  </td>
                  <td>
                    <button type="button" class="button button-sm" @click="createProductFromOrphan(o)" :disabled="o.isCreating">
                      {{ o.isCreating ? 'Aguarde...' : 'Criar' }}
                    </button>
                    <button type="button" class="button button-sm code-danger" title="Excluir demo" :aria-label="'Excluir demo ' + o.filename" @click="excluirDemo(o)" :disabled="o.isCreating"><i class="ri-delete-bin-line"></i></button>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>

          <!-- Paginação de Órfãos -->
          <div class="prod-pagination">
            <span class="esq"><strong>{{ num(filteredOrphans.length) }}</strong> arquivos</span>
            <label>Por página
              <select v-model="orphansLimit" @change="orphansPage = 1">
                <option v-for="n in [25, 50, 100, 200]" :key="n" :value="n">{{ n }}</option>
              </select>
            </label>
            <button type="button" @click="orphansPage = 1" class="button button-sm" :disabled="orphansPage <= 1" aria-label="Primeira página"><i class="ri-skip-left-line"></i></button>
            <button type="button" @click="orphansPage--" class="button button-sm" :disabled="orphansPage <= 1" aria-label="Página anterior"><i class="ri-arrow-left-s-line"></i></button>
            <span class="meio">{{ orphansPage }} de {{ totalOrphansPages }}</span>
            <button type="button" @click="orphansPage++" class="button button-sm" :disabled="orphansPage >= totalOrphansPages" aria-label="Próxima página"><i class="ri-arrow-right-s-line"></i></button>
            <button type="button" @click="orphansPage = totalOrphansPages" class="button button-sm" :disabled="orphansPage >= totalOrphansPages" aria-label="Última página"><i class="ri-skip-right-line"></i></button>
          </div>
        </div>

        <!-- Seção 3: Demos Faltantes no Disco -->
        <div v-if="demoAudit && demoSecao === 'missing' && demoAudit.missing.length" class="secao">
          <div class="linha-topo">
            <p>Estes produtos têm demo cadastrado no banco, mas o arquivo MP3 não foi encontrado na pasta <code>/demos/</code>.</p>
            <button type="button" @click="exportMissingCSV" class="button">Exportar CSV</button>
          </div>

          <div class="tabela">
            <table class="results-table audit-tabela">
              <thead>
                <tr>
                  <th style="width: 50px;">ID</th>
                  <th style="width: 70px;">Produto</th>
                  <th>Música e caminho cadastrado</th>
                  <th style="width: 140px;">Motivo</th>
                  <th style="width: 160px; text-align: center;">Ações</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="(m, idx) in demoAudit.missing" :key="m.id">
                  <td>{{ m.id }}</td>
                  <td>
                    <a :href="getEditPostUrl(m.product_id)" target="_blank" title="Abrir produto no WordPress" style="text-decoration: underline;">
                      {{ m.product_id }}
                    </a>
                  </td>
                  <td style="white-space: normal; max-width: 500px;">
                    <div style="margin-bottom: 3px;">
                      {{ m.title }}
                    </div>
                    <div>
                      <code>{{ m.demo_audio }}</code>
                    </div>
                  </td>
                  <td><span class="badge-pill danger">{{ m.reason }}</span></td>
                  <td style="text-align: center;">
                    <div style="display: inline-flex; gap: 4px; align-items: center; justify-content: center;">
                      <a :href="getEditPostUrl(m.product_id)" target="_blank" class="button button-sm" title="Editar produto no painel WordPress em nova guia">
                        Editar
                      </a>
                      <label class="button primary button-sm" :class="{ 'is-disabled': m.isUploading }" style="margin: 0; cursor: pointer;" title="Fazer upload do arquivo MP3 deste demo">
                        <span v-if="m.isUploading">Enviando...</span>
                        <span v-else>Upload MP3</span>
                        <input type="file" accept=".mp3,audio/mpeg" @change="uploadMissingDemoFile($event, m, idx)" style="display: none;" :disabled="m.isUploading">
                      </label>
                    </div>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>

      </div>

      <!-- LANÇAMENTOS: MP3 do mês -->
      <div v-show="activeTab === 'lancamentos'" class="painel-aba lancamentos" :class="{ arrastando: lanc.arrastando }"
           @dragover.prevent="lanc.arrastando = true" @dragleave="$event.currentTarget.contains($event.relatedTarget) || (lanc.arrastando = false)" @drop.prevent="soltarLancamentos">
        <div class="secoes" role="group" aria-label="Mês de lançamento">
          <button v-for="m in lanc.meses" :key="m.pasta" type="button" :class="{ 'is-active': m.pasta === lanc.pasta }" :aria-pressed="String(m.pasta === lanc.pasta)"
                  :disabled="lanc.enviando || lanc.publicando" @click="lanc.busca = ''; abrirMes(m.pasta)">
            <i v-if="m.nova" class="ri-add-line" aria-hidden="true"></i>{{ m.nome }} <strong v-if="m.pendentes">{{ m.pendentes }}</strong>
          </button>
        </div>

        <label class="zona-envio" :class="{ 'is-disabled': lanc.enviando || lanc.publicando || !mesAberto }">
          <i class="ri-upload-cloud-2-line" aria-hidden="true"></i>
          <span v-if="lanc.enviando" role="status">Enviando {{ lanc.feitos }} de {{ lanc.total }} para {{ mesAberto.nome }}</span>
          <span v-else-if="mesAberto"><b>Arraste os MP3 de {{ mesAberto.nome }} para cá</b> ou clique para escolher.{{ mesAberto.nova ? ' A pasta do mês é criada sozinha.' : '' }}</span>
          <progress v-if="lanc.enviando" class="lote-progresso" :value="lanc.feitos" :max="lanc.total"></progress>
          <input type="file" accept=".mp3,audio/mpeg" multiple :disabled="lanc.enviando || lanc.publicando" @change="escolherLancamentos">
        </label>

        <div v-if="lanc.falhas.length" class="falhas" role="alert">
          <div><strong>{{ lanc.falhas.length }} com erro</strong><button type="button" class="button button-sm quieto" @click="lanc.falhas = []">Fechar</button></div>
          <p v-for="(f, i) in lanc.falhas" :key="i"><code>{{ f.nome }}</code> {{ f.motivo }}</p>
        </div>

        <p v-if="lanc.aviso" class="code-danger" role="alert">{{ lanc.aviso }}</p>

        <div v-if="mesAberto" class="linha-topo">
          <div class="secoes" role="group" aria-label="Mostrar">
            <button v-for="f in [['todas', 'A lançar', lanc.itens.length], ['pendentes', 'Pendentes', lanc.itens.length - prontas.length], ['prontas', 'Prontas', prontas.length], ['loja', 'Lançadas', mesAberto.lancadas]]" :key="f[0]" type="button"
                    :class="{ 'is-active': lanc.filtro === f[0] }" :aria-pressed="String(lanc.filtro === f[0])" @click="lanc.filtro = f[0]">{{ f[1] }} <strong>{{ f[2] }}</strong></button>
          </div>
          <p v-if="lanc.filtro !== 'loja'">Os ajustes salvam sozinhos. Quando terminar, marque como pronta e depois clique em Publicar.</p>
          <div v-if="lanc.itens.length && !telaLoja" class="busca" style="flex: 1 1 240px; max-width: 360px;"><i class="ri-search-line" aria-hidden="true"></i>
          <input type="search" v-model="lanc.busca" placeholder="Buscar neste mês" aria-label="Buscar música ou artista neste mês"></div>
          <div v-if="lanc.itens.length" class="acoes">
            <button v-if="ajustadas.length || lanc.marcando" type="button" class="button" :disabled="lanc.marcando || lanc.publicando || lanc.enviando" @click="marcarAjustadas">
              {{ lanc.marcando ? 'Marcando ' + lanc.feitos + ' de ' + lanc.total : 'Marcar ' + ajustadas.length + ' ajustada(s) como pronta(s)' }}</button>
            <button type="button" class="button primary" :disabled="!prontas.length || lanc.marcando || lanc.publicando || lanc.enviando" @click="publicarProntas">
              {{ lanc.publicando ? 'Publicando ' + lanc.feitos + ' de ' + lanc.total : 'Publicar ' + prontas.length + ' pronta(s) de ' + mesAberto.nome }}</button>
          </div>
        </div>

        <template v-if="telaLoja"><?php echo $tabela_produtos; ?></template>
        <div v-else-if="itensDoMes.length" class="tabela">
          <div v-if="lanc.carregando" class="carregando" role="status" aria-label="Carregando"></div>
          <table class="results-table orfaos-table">
            <thead>
              <tr><th>Áudio</th><th>Arquivo</th><th>Artista</th><th>Música</th><th>Gênero</th><th>Classificação</th><th>Preço</th><th>Situação</th><th><span class="screen-reader-text">Excluir</span></th></tr>
            </thead>
            <tbody>
              <tr v-for="o in itensDoMes" :key="o.path" :data-demo="o.path" :class="{ tocando: player.url === o.url }">
                <td><button type="button" class="btn-play" :class="{ playing: player.url === o.url }" :aria-label="'Ouvir ' + o.filename" @click="tocar(o.url, o.filename)"><i :class="player.url === o.url ? 'ri-volume-up-fill' : 'ri-play-fill'"></i></button></td>
                <td>
                  <code>{{ o.filename }}</code>
                  <a v-if="o.repetida" class="repetida" :href="getEditPostUrl(o.repetida.id)" target="_blank">Já lançada? {{ o.repetida.titulo }}</a>
                </td>
                <td>
                  <div class="artista-picker">
                    <input type="text" v-model="o.artist_busca" aria-label="Artista" :placeholder="o.deduced_artist || 'Buscar artista'" :disabled="o.isCreating"
                           @focus="sugerirArtista(o)" @input="o.artist_id = ''; buscarArtistaOrphan(o)" @keydown.escape="o.artist_opcoes = []">
                    <ul v-if="o.artist_opcoes.length" class="artista-opcoes">
                      <li v-for="a in o.artist_opcoes" :key="a.id" @click="escolherArtistaLanc(o, a)">{{ a.name }} <em>{{ a.count }}</em></li>
                    </ul>
                    <button v-if="o.artist_id" type="button" class="artista-limpar" aria-label="Trocar artista" @click="limparArtistaLanc(o)" :disabled="o.isCreating">&times;</button>
                  </div>
                  <button v-if="!o.artist_id && (o.artist_busca || o.deduced_artist)" type="button" class="novo-artista" :disabled="o.isCreating" @click="criarArtista(o)">Cadastrar {{ (o.artist_busca || o.deduced_artist).toUpperCase() }}</button>
                </td>
                <td><input type="text" v-model="o.deduced_title" aria-label="Música" :disabled="o.isCreating" @change="salvarLanc(o, 'deduced_title')"><small v-if="o.nome_final" class="nome-final">Na loja: {{ o.nome_final }}</small></td>
                <td>
                  <select v-model="o.genre_id" aria-label="Gênero" :disabled="o.isCreating" @change="salvarLanc(o, 'genre_id')">
                    <option value="">Gênero</option>
                    <option v-for="g in taxonomies.genero_musical" :key="g.id" :value="g.id">{{ g.name }}</option>
                  </select>
                </td>
                <td>
                  <div class="canais" role="group" aria-label="Classificação">
                    <button v-for="c in classificacoes" :key="c.valor" type="button" :style="{ '--cor': c.cor }" :aria-pressed="String(o.rlm === c.valor)" :title="c.nome"
                            :disabled="o.isCreating" @click="o.rlm = o.rlm === c.valor ? '' : c.valor; salvarLanc(o, 'rlm')">{{ c.valor }}</button>
                  </div>
                </td>
                <td><input type="number" step="0.50" min="0" v-model="o.price" aria-label="Preço" :disabled="o.isCreating" @change="salvarLanc(o, 'price')"></td>
                <td>
                  <button type="button" class="situacao" :class="{ pronta: o.pronta }" :aria-pressed="String(o.pronta)" :disabled="o.isCreating || !o.artist_id || !o.deduced_title.trim()"
                          :title="o.pronta ? 'Clique para voltar a pendente' : o.artist_id ? 'Clique quando terminar de conferir' : 'Escolha o artista primeiro'" @click="marcarPronta(o)"><i :class="o.pronta ? 'ri-checkbox-circle-fill' : 'ri-time-line'" aria-hidden="true"></i> {{ o.pronta ? 'Pronta' : 'Marcar pronta' }}</button>
                  <small v-if="o.por" class="por">{{ o.por }}</small>
                </td>
                <td>
                  <button type="button" class="button button-sm code-danger" :aria-label="'Excluir ' + o.filename" title="Excluir" @click="excluirLancamento(o)" :disabled="o.isCreating"><i class="ri-delete-bin-line"></i></button>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
        <div v-else class="vazio"><span v-if="lanc.carregando" class="save-spinner"></span><template v-else><i class="ri-check-double-line" aria-hidden="true"></i>{{ lanc.busca ? 'Nenhuma música encontrada.' : lanc.itens.length ? 'Nenhuma música nesta situação.' : 'Nada pendente neste mês.' }}</template></div>
      </div>

      <!-- PEDIDOS -->
      <div v-show="activeTab === 'pedidos'" class="painel-aba">
        <div class="linha-topo">
          <div class="secoes" role="group" aria-label="Mostrar">
            <button v-for="f in [['', 'Todos'], ['aguardando', 'Aguardando pagamento'], ['pagos', 'Pagos'], ['cancelados', 'Cancelados']]" :key="f[0]" type="button"
                    :class="{ 'is-active': pedidos.filtro === f[0] }" :aria-pressed="String(pedidos.filtro === f[0])" @click="filtrarPedidos(f[0])">{{ f[1] }}</button>
          </div>
          <div class="busca" style="flex: 1 1 260px; max-width: 420px;"><i class="ri-search-line" aria-hidden="true"></i>
          <input type="search" v-model="pedidos.busca" @input="debouncedPedidos" placeholder="Número, nome, e-mail ou música" aria-label="Buscar pedido"></div>
        </div>
        <p v-if="pedidos.erro" class="code-danger" role="alert">{{ pedidos.erro }}</p>
        <div class="tabela">
          <div v-if="pedidos.carregando" class="carregando" role="status" aria-label="Carregando"></div>
          <table v-if="pedidos.itens.length" class="results-table prod-table pedidos-table">
            <thead><tr><th>Pedido</th><th>Data</th><th>Cliente</th><th>Músicas</th><th class="num">Total</th><th>Forma de pagamento</th><th>Pagamento</th><th></th></tr></thead>
            <tbody>
              <tr v-for="o in pedidos.itens" :key="o.id">
                <td data-label="Pedido"><strong>#{{ o.numero }}</strong></td>
                <td data-label="Data">{{ o.data }}</td>
                <td data-label="Cliente"><div>{{ o.cliente || 'Sem nome' }}<small>{{ o.email }}</small></div></td>
                <td data-label="Músicas"><div>{{ o.musicas[0] || 'Sem itens' }}<details v-if="o.musicas.length > 1"><summary>e mais {{ o.musicas.length - 1 }}</summary><span v-for="(m, i) in o.musicas.slice(1)" :key="i">{{ m }}</span></details></div></td>
                <td data-label="Total" class="num">{{ o.total }}</td>
                <td data-label="Forma">{{ o.forma }}</td>
                <td data-label="Pagamento"><div><span class="pag" :class="'pag-' + o.pagamento">{{ o.situacao }}</span><small v-if="o.pago_em">{{ o.pago_em }}</small></div></td>
                <td data-label=""><a class="button button-sm" :href="o.url" target="_blank" :aria-label="'Abrir pedido ' + o.numero">Abrir</a></td>
              </tr>
            </tbody>
          </table>
          <div v-else-if="!pedidos.carregando && !pedidos.erro" class="vazio"><i class="ri-shopping-bag-3-line" aria-hidden="true"></i>{{ pedidos.busca ? 'Nenhum pedido encontrado.' : pedidos.filtro === 'aguardando' ? 'Nenhum pedido aguardando pagamento.' : 'Nenhum pedido aqui.' }}</div>
        </div>
        <div v-if="pedidos.itens.length" class="prod-pagination">
          <span class="esq"><strong>{{ num(pedidos.total) }}</strong> {{ pedidos.total === 1 ? 'pedido' : 'pedidos' }}</span>
          <button type="button" class="button button-sm" :disabled="pedidos.pagina <= 1 || pedidos.carregando" aria-label="Página anterior" @click="carregarPedidos(pedidos.pagina - 1)"><i class="ri-arrow-left-s-line"></i></button>
          <span class="meio">{{ num(pedidos.pagina) }} de {{ num(pedidos.paginas) }}</span>
          <button type="button" class="button button-sm" :disabled="pedidos.pagina >= pedidos.paginas || pedidos.carregando" aria-label="Próxima página" @click="carregarPedidos(pedidos.pagina + 1)"><i class="ri-arrow-right-s-line"></i></button>
        </div>
      </div>

      <!-- CONTEÚDO DA ABA 3: FOTOS DE ARTISTAS -->
      <div v-show="activeTab === 'fotos'" class="painel-aba">
        <div class="linha-topo">
          <div class="busca" style="flex: 1 1 280px; max-width: 460px;"><i class="ri-search-line" aria-hidden="true"></i>
          <input type="search" v-model="fotosBusca" @input="debouncedFotos" placeholder="Digite o nome do artista" aria-label="Buscar artista"></div>
          <p>Arraste uma imagem JPG, PNG ou WebP para cima do artista. Ela aparece na página dele e nos MIDIs sem capa própria.</p>
        </div>
        <div v-if="fotosArtistas.length" class="fotos-grid">
          <div v-for="a in fotosArtistas" :key="a.id" class="foto-card" :class="{ arrastando: a.arrastando }"
               @dragover.prevent="a.arrastando = true" @dragleave="a.arrastando = false" @drop.prevent="soltarFotoArtista($event, a)">
            <div class="foto-img">
              <span v-if="a.salvando" class="save-spinner"></span>
              <img v-else-if="a.foto" :src="a.foto" :alt="a.nome">
              <i v-else class="ri-user-line" aria-hidden="true"></i>
            </div>
            <strong>{{ a.nome }}</strong>
            <div class="foto-acoes">
              <label class="button button-sm" :class="{ 'is-disabled': a.salvando  }">
                {{ a.foto ? 'Trocar' : 'Enviar foto' }}
                <input type="file" accept="image/jpeg,image/png,image/webp" :aria-label="'Foto de ' + a.nome" @change="enviarFotoArtista($event, a)" :disabled="a.salvando">
              </label>
              <button v-if="a.foto" type="button" class="button button-sm" @click="removerFotoArtista(a)" :disabled="a.salvando">Remover</button>
            </div>
          </div>
        </div>
        <div v-else class="vazio"><i class="ri-user-search-line" aria-hidden="true"></i>{{ fotosBuscou ? 'Nenhum artista encontrado.' : 'Busque um artista para ver ou trocar a foto.' }}</div>
      </div>

      <!-- E-MAILS -->
      <div v-show="activeTab === 'emails'" class="painel-aba emails">
        <p v-if="emails.erro" class="code-danger" role="alert">{{ emails.erro }} <button type="button" class="button button-sm" @click="carregarEmails">Tentar de novo</button></p>
        <div v-else-if="!emails.itens.length" class="vazio"><span class="save-spinner"></span></div>
        <template v-else>
          <nav class="emails-lista" aria-label="E-mails da loja">
            <button type="button" class="emails-item" :class="{ 'is-active': emails.aberto === 'aparencia' }" :aria-current="String(emails.aberto === 'aparencia')" @click="trocarEmail('aparencia')"><span><strong>Aparência</strong><small>Logo, cores e rodapé de todos</small></span></button>
            <template v-for="g in [['Para o cliente', emails.itens.filter(e => !e.para)], ['Para a loja', emails.itens.filter(e => e.para)]]">
              <h2>{{ g[0] }}</h2>
              <div v-for="e in g[1]" :key="e.id" class="emails-linha">
                <input type="checkbox" :checked="e.ligado" :disabled="e.salvando || e.id === 'customer_reset_password'" :aria-label="'Enviar: ' + e.nome"
                       :title="e.id === 'customer_reset_password' ? 'Precisa ficar ligado: é por ele que o cliente recupera a senha.' : e.ligado ? 'Ligado. Desmarque para não enviar.' : 'Desligado. Marque para enviar.'" @click.prevent="alternarEmail(e)">
                <button type="button" class="emails-item" :class="{ 'is-active': emails.aberto === e.id }" :aria-current="String(emails.aberto === e.id)" @click="trocarEmail(e.id)"><span><strong>{{ e.nome }}</strong><small v-if="!e.ligado">Desligado</small></span></button>
              </div>
            </template>
          </nav>

          <form v-if="emailAberto || emails.aberto === 'aparencia'" class="emails-form" @submit.prevent="salvarEmail">
            <template v-if="emailAberto">
              <div><h2>{{ emailAberto.nome }}</h2><p>{{ emailAberto.quando }}<template v-if="emailAberto.para"> Vai para {{ emailAberto.para }}.</template></p></div>
              <label>Assunto<input type="text" v-model="emails.rascunho.assunto" maxlength="150" required></label>
              <label>Título<input type="text" v-model="emails.rascunho.titulo" maxlength="80" required></label>
              <div class="campo">
                <span id="rotulo-mensagem">Mensagem final</span>
                <div class="acoes">
                  <button type="button" class="button button-sm" @mousedown.prevent @click="formatar('bold')"><i class="ri-bold" aria-hidden="true"></i> Negrito</button>
                  <button type="button" class="button button-sm" @mousedown.prevent @click="formatar('createLink')"><i class="ri-link" aria-hidden="true"></i> Link</button>
                </div>
                <div ref="mensagem" class="editor" contenteditable="true" role="textbox" aria-multiline="true" aria-labelledby="rotulo-mensagem"
                     @input="emails.rascunho.mensagem = $event.target.innerHTML" @paste.prevent="colarTexto"></div>
              </div>
              <p>Estes códigos viram os dados de verdade: <template v-if="!/account|password/.test(emailAberto.id)"><code>{order_number}</code> número do pedido, <code>{order_date}</code> data, </template><code>{store_email}</code> e-mail da loja.</p>
            </template>
            <template v-else>
              <div><h2>Aparência</h2><p>Vale para todos os e-mails da loja.</p></div>
              <div class="campo">
                <span>Logo</span>
                <div class="emails-logo" :style="{ background: emails.rascunho.topo }"><img v-if="emails.rascunho.logo" :src="emails.rascunho.logo" alt="Logo atual"></div>
                <div class="foto-acoes"><label class="button button-sm">Trocar logo<input type="file" accept="image/png,image/jpeg" @change="escolherLogo"></label></div>
              </div>
              <label class="cor">Cor do topo<input type="color" v-model="emails.rascunho.topo"></label>
              <label class="cor">Cor de destaque<input type="color" v-model="emails.rascunho.destaque"></label>
              <label>Rodapé<textarea v-model="emails.rascunho.rodape" rows="3" maxlength="400"></textarea></label>
            </template>
            <div class="acoes">
              <button type="submit" class="button primary" :disabled="!emailMudou || emails.salvando">{{ emails.salvando ? 'Salvando...' : 'Salvar' }}</button>
              <button v-if="emailMudou" type="button" class="button quieto" :disabled="emails.salvando" @click="abrirEmail(emails.aberto)">Desfazer</button>
              <span v-if="emailMudou" class="nao-salvo">Ainda não salvo</span>
            </div>
            <div class="campo emails-teste">
              <label>Enviar um teste para<input type="text" inputmode="email" v-model="emails.teste" @keydown.enter.prevent="testarEmail"></label>
              <button type="button" class="button" :disabled="emails.testando" @click="testarEmail">{{ emails.testando ? 'Enviando...' : 'Enviar teste' }}</button>
            </div>
          </form>

          <section class="emails-previa" aria-label="Prévia">
            <div v-if="emails.montando" class="carregando" role="status" aria-label="Montando a prévia"></div>
            <p>{{ emails.erroPrevia || 'Assunto: ' + emails.assunto }}</p>
            <!-- key: recriar o quadro evita que cada prévia entre no "voltar" do navegador. -->
            <iframe :key="previaHtml" title="Prévia do e-mail" sandbox="" :srcdoc="previaHtml"></iframe>
          </section>
        </template>
      </div>

      <cm-player v-if="player.url" :faixa="player" @trocar="tocarPar(player.par, $event)" @fechar="player = { url: '', titulo: '', par: null }"></cm-player>
    </div>
  </div>
</main>

<script src="<?php echo esc_url($painel_uri . '/vendor/vue-3.5.49.prod.js'); ?>"></script>
<script>window.cmidiPainel = <?php echo wp_json_encode(array('ajaxUrl' => $ajax_url, 'nonce' => $nonce, 'adminPostUrl' => admin_url('post.php'))); ?>;</script>
<script src="<?php echo esc_url($painel_uri . '/js/painel.js?ver=' . filemtime($painel_dir . '/js/painel.js')); ?>"></script>

<?php get_footer(); ?>
