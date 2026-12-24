<?php
/**
 * Template Name: Ferramentas Admin Vue
 */
if (!is_user_logged_in() || !current_user_can('manage_options')) {
  wp_redirect(wp_login_url(get_permalink()));
  exit;
}
get_header();
$ajax_url = admin_url('admin-ajax.php');
$nonce = wp_create_nonce('pa_admin_nonce');
?>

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
          <button type="button" class="tab-nav-btn" :class="{ 'is-active': activeTab === 'demos' }" @click="activeTab = 'demos'">
            <i class="ri-headphone-line" aria-hidden="true"></i> Demos
            <span v-if="demoAudit && demoAudit.pairs.length" class="tab-count">{{ demoAudit.pairs.length }} para conferir</span>
          </button>
          <button type="button" class="tab-nav-btn" :class="{ 'is-active': activeTab === 'fotos' }" @click="activeTab = 'fotos'">
            <i class="ri-image-line" aria-hidden="true"></i> Fotos de artistas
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
          <select v-model="filters.filtro_tipo" :class="{ ativo: filters.filtro_tipo }" aria-label="Filtrar por tipo">
            <option value="">Tipo</option>
            <option v-for="t in taxonomies.tipo" :key="t.id" :value="t.id">{{ t.name }}</option>
          </select>
          <select v-model="filters.filtro_demo" :class="{ ativo: filters.filtro_demo !== 'all' }" aria-label="Filtrar por demo">
            <option value="all">Demo</option>
            <option value="has">Com demo</option>
            <option value="none">Sem demo</option>
          </select>
          <button v-if="temFiltro" type="button" @click="clearFilters" class="button quieto">Limpar filtros</button>
          <button type="button" @click="checkDuplicates" class="button" :disabled="isCheckingDupes">
            <i class="ri-file-copy-line" aria-hidden="true"></i> {{ isCheckingDupes ? 'Verificando...' : 'Duplicidades' }}
          </button>
          <button type="button" @click="exportCSV" class="button" :disabled="isExporting">
            <i class="ri-download-line" aria-hidden="true"></i> {{ isExporting ? 'Exportando...' : 'Exportar CSV' }}
          </button>
        </div>

        <div class="tabela">
          <div v-if="isLoading" class="carregando" role="status" aria-label="Carregando"></div>
          <table v-if="products.length" class="results-table prod-table" :class="{ 'is-loading': isLoading }">
            <thead>
              <tr>
                <th style="width: 54px;"><span class="screen-reader-text">Ouvir</span></th>
                <th style="width: 24%;">Música</th>
                <th style="width: 15%;">Artista</th>
                <th>Classificação</th>
                <th style="width: 12%;">Gênero</th>
                <th style="min-width: 84px;">Tipo</th>
                <th style="min-width: 104px;">Mês</th>
                <th class="num" style="width: 90px;">Preço (R$)</th>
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
                <td data-label="Tipo">
                  <select v-model="p.tipo_ids[0]" class="cell-edit" aria-label="Tipo" @change="saveProduct(p, 'tipo')" :disabled="p.isSaving">
                    <option value="">Nenhum</option>
                    <option v-for="t in taxonomies.tipo" :key="t.id" :value="t.id">{{ t.name }}</option>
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
                        <input type="file" accept=".mp3,.mid,.midi,audio/mpeg" @change="uploadMissingDemoFile($event, m, idx)" style="display: none;" :disabled="m.isUploading">
                      </label>
                    </div>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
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

      <cm-player v-if="player.url" :faixa="player" @trocar="tocarPar(player.par, $event)" @fechar="player = { url: '', titulo: '', par: null }"></cm-player>
    </div>
  </div>
</main>

<style>
[v-cloak] { display: none; }
/* Só nesta página: a moldura da loja sai para o painel usar a tela inteira. */
#header, #footer, #top-link, .cmidi-whatsapp-float { display: none !important; }
#wrapper, html #main.admin-tools-page { margin: 0; padding: 0; }

.admin-tools-page {
  --cm-bg-body: #17191f; --cm-bg-card: #1e2128; --cm-bg-card-alt: #1e2128; --cm-bg-card-hover: #2c313b; --cm-bg-subtle: #252932; --cm-bg-input: #252932; --cm-bg-modal: #272b34;
  --cm-border-color: #383e4a; --cm-border-subtle: #282c35; --cm-text-primary: #f3f5f8; --cm-text-secondary: #d3d8e0; --cm-text-muted: #9da5b3; --cm-text-faint: #7d8594;
  --no-verde: #04130c; --cor-l: #7cc0ff; --cor-m: #ffc562; --cor-rlm: #c9a6ff;
}
[data-theme="light"] .admin-tools-page {
  --cm-bg-body: #f3f4f7; --cm-bg-card: #ffffff; --cm-bg-card-alt: #ffffff; --cm-bg-card-hover: #e6e9ef; --cm-bg-subtle: #f3f5f8; --cm-bg-input: #ffffff; --cm-bg-modal: #ffffff;
  --cm-border-color: #d5dae3; --cm-border-subtle: #eaedf2; --cm-text-primary: #12161e; --cm-text-secondary: #2b3240; --cm-text-muted: #596375; --cm-text-faint: #6f798a;
  --cor-l: #0b63b0; --cor-m: #8f5700; --cor-rlm: #6b3fc0;
}
html #main.admin-tools-page { background: var(--cm-bg-body); color: var(--cm-text-secondary); font-size: 14px; }
.painel { display: flex; flex-direction: column; height: calc(100vh - var(--wp-admin--admin-bar--height, 0px) - 1px); overflow: hidden; }
.painel-aba { flex: 1; min-height: 0; display: flex; flex-direction: column; gap: 16px; padding: 20px 28px; overflow: auto; }
.admin-tools-page p { margin: 0; color: var(--cm-text-muted); font-size: 14px; }
.admin-tools-page a { color: var(--cm-text-primary); }
.admin-tools-page a:hover { color: var(--cm-accent-primary); }
.admin-tools-page code { padding: 0; border: 0; background: none; color: var(--cm-text-muted); font-family: inherit; font-size: 13px; overflow-wrap: anywhere; }
.admin-tools-page :focus-visible { outline: 2px solid var(--cm-accent-primary); outline-offset: 2px; }

/* Barra do topo */
.barra { flex: none; display: flex; align-items: center; gap: 28px; height: 60px; padding: 0 28px; background: var(--cm-bg-card); border-bottom: 1px solid var(--cm-border-subtle); }
.barra .marca { font-size: 17px; font-weight: 700; letter-spacing: -.02em; white-space: nowrap; }
.barra-fim { display: flex; align-items: center; gap: 8px; margin-left: auto; }
.admin-tabs-nav { display: flex; gap: 4px; overflow-x: auto; }
.admin-tools-page .tab-nav-btn { flex: none; display: inline-flex; align-items: center; gap: 8px; height: 36px; min-height: 0; margin: 0; padding: 0 14px; border: 0; border-radius: 18px; background: none; color: var(--cm-text-muted); font-size: 14px; font-weight: 600; letter-spacing: 0; line-height: 1; text-transform: none; white-space: nowrap; cursor: pointer; transition: background .15s, color .15s; }
.admin-tools-page .tab-nav-btn:hover { color: var(--cm-text-primary); background: var(--cm-bg-subtle); }
.admin-tools-page .tab-nav-btn.is-active { background: var(--cm-bg-card-hover); color: var(--cm-text-primary); }
.tab-count { color: var(--cm-text-muted); font-size: 13px; font-weight: 500; font-variant-numeric: tabular-nums; }

/* Botões */
.admin-tools-page .button { display: inline-flex; align-items: center; justify-content: center; gap: 7px; height: 38px; min-height: 0; margin: 0; padding: 0 16px; border: 0; border-radius: 10px; background: var(--cm-bg-card-hover); color: var(--cm-text-primary); font-size: 14px; font-weight: 600; letter-spacing: 0; line-height: 1; text-transform: none; white-space: nowrap; box-shadow: none; cursor: pointer; transition: background .15s, transform .1s; }
.admin-tools-page .button:hover { background: var(--cm-border-color); color: var(--cm-text-primary); }
.admin-tools-page .button:active { transform: scale(.97); }
.admin-tools-page .button.primary { background: var(--cm-accent-primary); color: var(--no-verde); }
.admin-tools-page .button.primary:hover { background: var(--cm-accent-primary-hover); }
.admin-tools-page .button.quieto { background: none; color: var(--cm-text-muted); }
.admin-tools-page .button.quieto:hover { background: var(--cm-bg-card-hover); color: var(--cm-text-primary); }
.admin-tools-page .button-sm { height: 32px; padding: 0 12px; border-radius: 8px; font-size: 13px; }
.admin-tools-page .button.icone { width: 38px; padding: 0; font-size: 18px; }
.admin-tools-page .button:disabled, .is-disabled { opacity: .4; pointer-events: none; }
.admin-tools-page .btn-play { position: relative; display: inline-flex; align-items: center; justify-content: center; flex: none; width: 32px; height: 32px; min-height: 0; margin: 0; padding: 0; overflow: hidden; border: 0; border-radius: 50%; background: var(--cm-bg-card-hover); color: var(--cm-text-primary); font-size: 17px; line-height: 1; cursor: pointer; }
.admin-tools-page .btn-play:hover, .admin-tools-page .btn-play.playing { background: var(--cm-accent-primary); color: var(--no-verde); }

/* Capa com play */
.admin-tools-page .capa { border-radius: 7px; }
.capa:disabled { cursor: default; opacity: .5; }

/* Campos */
.admin-tools-page input[type="text"], .admin-tools-page input[type="search"], .admin-tools-page input[type="number"], .admin-tools-page select { width: 100%; min-width: 0; height: 38px; margin: 0; padding: 0 12px; border: 1px solid var(--cm-border-color); border-radius: 10px; background: var(--cm-bg-input); color: var(--cm-text-primary); font-size: 14px; line-height: normal; box-shadow: none; transition: border-color .15s, background .15s; }
.admin-tools-page input:focus, .admin-tools-page select:focus { border-color: var(--cm-accent-primary); outline: none; }
.admin-tools-page input::placeholder { color: var(--cm-text-faint); opacity: 1; }
.admin-tools-page input[type="number"] { appearance: textfield; -moz-appearance: textfield; }
.admin-tools-page input::-webkit-inner-spin-button { display: none; }
.admin-tools-page select { appearance: none; padding-right: 30px; text-overflow: ellipsis; background-image: linear-gradient(45deg, transparent 50%, var(--cm-text-faint) 50%), linear-gradient(-45deg, transparent 50%, var(--cm-text-faint) 50%); background-position: right 16px center, right 11px center; background-size: 5px 5px; background-repeat: no-repeat; cursor: pointer; }
.admin-tools-page select option { background: var(--cm-bg-modal); color: var(--cm-text-primary); }
.admin-tools-page input[type="checkbox"] { width: 18px; height: 18px; margin: 0; accent-color: var(--cm-accent-primary); cursor: pointer; vertical-align: middle; }

/* Filtros */
.filtros { flex: none; display: flex; flex-wrap: wrap; gap: 10px; align-items: center; }
.filtros > * { flex: 0 1 118px; }
.filtros > .button { flex: none; }
.filtros > .busca { flex: 1 1 200px; }
.busca { position: relative; }
.busca > i { position: absolute; left: 13px; top: 50%; transform: translateY(-50%); color: var(--cm-text-faint); font-size: 17px; pointer-events: none; }
.admin-tools-page .busca input { padding-left: 38px; }
.admin-tools-page .filtros .ativo { border-color: var(--cm-accent-primary); background-color: var(--cm-accent-primary-subtle); }

/* Busca de artista */
.artista-picker { position: relative; min-width: 118px; }
.admin-tools-page .artista-picker input { padding-right: 28px; text-overflow: ellipsis; }
.admin-tools-page .artista-limpar { position: absolute; right: 6px; top: 50%; transform: translateY(-50%); width: 20px; height: 20px; min-height: 0; margin: 0; padding: 0; border: 0; border-radius: 50%; background: var(--cm-bg-card-hover); color: var(--cm-text-muted); font-size: 14px; line-height: 1; cursor: pointer; }
.admin-tools-page .artista-limpar:hover { color: var(--cm-text-primary); }
.artista-opcoes { position: absolute; z-index: 60; top: 100%; left: 0; min-width: 100%; max-height: 260px; margin: 6px 0 0; padding: 6px; overflow-y: auto; list-style: none; background: var(--cm-bg-modal); border: 1px solid var(--cm-border-color); border-radius: 12px; box-shadow: 0 16px 40px rgba(0, 0, 0, .35); }
.artista-opcoes li { margin: 0; padding: 8px 10px; border-radius: 7px; color: var(--cm-text-primary); font-size: 13px; white-space: nowrap; cursor: pointer; }
.artista-opcoes li:hover { background: var(--cm-bg-card-hover); }
.artista-opcoes em { margin-left: 6px; color: var(--cm-text-faint); font-style: normal; }

/* Tabelas */
.tabela { position: relative; flex: 1; min-height: 240px; overflow: auto; background: var(--cm-bg-card); border-radius: 14px; scrollbar-width: thin; scrollbar-color: var(--cm-border-color) transparent; }
.results-table { width: 100%; margin: 0; border-collapse: separate; border-spacing: 0; }
.results-table th, .results-table td { height: 42px; padding: 0 6px; border-bottom: 1px solid var(--cm-border-subtle); color: var(--cm-text-secondary); font-size: 13px; text-align: left; vertical-align: middle; }
.results-table th { position: sticky; top: 0; z-index: 10; padding: 0 14px; background: var(--cm-bg-card-alt); color: var(--cm-text-muted); font-weight: 500; letter-spacing: 0; text-transform: none; white-space: nowrap; }
.results-table th:first-child, .results-table td:first-child { padding-left: 16px; }
.results-table th:last-child, .results-table td:last-child { padding-right: 16px; }
.results-table tbody tr { transition: background .12s; }
.results-table tbody tr:hover { background: var(--cm-bg-subtle); }
.results-table tbody tr.tocando { background: var(--cm-accent-primary-subtle); }
.results-table tbody tr:last-child td { border-bottom: 0; }
.results-table.is-loading { opacity: .45; pointer-events: none; }
.audit-tabela td { padding: 9px 14px; }
.admin-tools-page .results-table .cell-edit { height: 32px; padding: 0 8px; border-color: transparent; border-radius: 8px; background-color: transparent; font-size: 13px; text-overflow: ellipsis; }
.admin-tools-page .results-table select.cell-edit { padding-right: 22px; background-image: none; }
.admin-tools-page .results-table .cell-edit:hover, .admin-tools-page .results-table .cell-edit:focus { background-color: var(--cm-bg-card-hover); }
.admin-tools-page .results-table .cell-edit:focus { border-color: var(--cm-accent-primary); }
.admin-tools-page .prod-table .musica { color: var(--cm-text-primary); font-size: 14px; font-weight: 600; }
.admin-tools-page .prod-table .discreto { color: var(--cm-text-muted); }
.admin-tools-page .prod-table .preco { text-align: right; font-variant-numeric: tabular-nums; }
.prod-table .col-id { color: var(--cm-text-faint); font-variant-numeric: tabular-nums; }
.results-table .num { text-align: right; }
@media (hover: hover) {
  .prod-table .artista-limpar, .prod-table .abrir { opacity: 0; }
  .prod-table tr:hover .artista-limpar, .prod-table tr:hover .abrir, .prod-table tr:focus-within .artista-limpar, .prod-table tr:focus-within .abrir { opacity: 1; }
}
.fim { display: flex; align-items: center; justify-content: flex-end; gap: 8px; min-width: 44px; font-size: 17px; }
.salvo { color: var(--cm-accent-primary); }

/* Classificação: um clique, como os botões de canal de uma mesa */
.canais { display: inline-flex; gap: 4px; }
.admin-tools-page .canais button { height: 26px; min-width: 28px; min-height: 0; margin: 0; padding: 0 8px; border: 0; border-radius: 7px; background: var(--cm-bg-subtle); color: var(--cm-text-faint); font-size: 12px; font-weight: 700; letter-spacing: 0; line-height: 1; text-transform: none; cursor: pointer; transition: background .15s, color .15s; }
.admin-tools-page .canais button:hover { background: var(--cm-bg-card-hover); color: var(--cm-text-primary); }
.admin-tools-page .canais button[aria-pressed="true"] { background: color-mix(in srgb, var(--cor) 20%, transparent); color: var(--cor); }

/* Rodapé das tabelas */
.prod-pagination { flex: none; display: flex; flex-wrap: wrap; gap: 6px; align-items: center; color: var(--cm-text-muted); font-size: 14px; font-variant-numeric: tabular-nums; }
.prod-pagination strong { color: var(--cm-text-primary); }
.prod-pagination .meio { margin: 0 8px; }
.prod-pagination .esq { margin-right: auto; }
.prod-pagination label { display: inline-flex; align-items: center; gap: 8px; margin: 0 14px 0 0; color: var(--cm-text-muted); font-size: 14px; font-weight: 400; }
.admin-tools-page .prod-pagination select { width: 74px; height: 32px; border-radius: 8px; }

/* Demos */
.linha-topo { flex: none; display: flex; flex-wrap: wrap; gap: 12px 20px; align-items: center; justify-content: space-between; }
.secoes { display: flex; flex-wrap: wrap; gap: 8px; }
.admin-tools-page .secoes button { display: inline-flex; align-items: center; gap: 8px; height: 38px; min-height: 0; margin: 0; padding: 0 14px; border: 1px solid var(--cm-border-color); border-radius: 10px; background: none; color: var(--cm-text-secondary); font-size: 14px; font-weight: 500; letter-spacing: 0; line-height: 1; text-transform: none; cursor: pointer; }
.admin-tools-page .secoes button:hover { background: var(--cm-bg-subtle); }
.admin-tools-page .secoes button.is-active { border-color: transparent; background: var(--cm-accent-primary-subtle); color: var(--cm-accent-primary); font-weight: 600; }
.secoes strong { font-variant-numeric: tabular-nums; }
.secao { flex: 1; min-height: 0; display: flex; flex-direction: column; gap: 14px; }
.acoes { display: flex; flex-wrap: wrap; gap: 10px; align-items: center; }
.demo-cell { display: flex; gap: 12px; align-items: center; }
.demo-cell small { display: block; color: var(--cm-text-faint); font-size: 12px; }
.admin-tools-page .nova code, .admin-tools-page .code-success { color: var(--cm-text-primary); }
.admin-tools-page .code-danger { color: var(--cm-accent-danger); }
.badge-pill { display: inline-block; padding: 4px 9px; border-radius: 7px; background: var(--cm-bg-card-hover); color: var(--cm-text-secondary); font-size: 12px; font-weight: 600; }
.badge-pill.danger { color: var(--cm-accent-danger); }
.vazio { flex: 1; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 14px; min-height: 240px; padding: 32px; color: var(--cm-text-muted); font-size: 15px; text-align: center; }
.vazio > i { color: var(--cm-text-faint); font-size: 40px; line-height: 1; }
.lote-progresso { flex: none; width: 100%; height: 6px; accent-color: var(--cm-accent-primary); }
.table-more-hint { padding: 12px 16px; }
.admin-tools-page .results-table.orfaos-table td { padding: 5px 5px; }
.admin-tools-page .orfaos-table input:not([type="checkbox"]), .admin-tools-page .orfaos-table select { height: 34px; border-radius: 8px; font-size: 13px; }
.orfaos-table td:nth-child(2) { min-width: 220px; max-width: 340px; }
.orfaos-table td:nth-child(3) { min-width: 170px; }
.orfaos-table td:nth-child(4) { min-width: 200px; }
.orfaos-table td:nth-child(5) { min-width: 140px; }
.orfaos-table td:nth-child(6), .orfaos-table td:nth-child(7) { min-width: 120px; }
.orfaos-table td:nth-child(8) { min-width: 78px; }
.orfaos-table td:last-child { white-space: nowrap; }

/* Fotos */
.fotos-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(140px, 1fr)); gap: 24px 18px; }
.foto-card { display: flex; flex-direction: column; gap: 10px; }
.foto-card strong { flex: 1; color: var(--cm-text-primary); font-size: 14px; line-height: 1.35; }
.foto-img { display: flex; align-items: center; justify-content: center; aspect-ratio: 1; overflow: hidden; border-radius: 14px; background: var(--cm-bg-card); color: var(--cm-text-faint); font-size: 44px; outline: 2px solid transparent; outline-offset: 3px; transition: outline-color .15s; }
.foto-card.arrastando .foto-img { outline-color: var(--cm-accent-primary); }
.foto-img img { width: 100%; height: 100%; object-fit: cover; }
.foto-acoes { display: flex; gap: 8px; }
.admin-tools-page .foto-acoes input[type="file"], .admin-tools-page td input[type="file"] { position: absolute; width: 1px; height: 1px; opacity: 0; }
.admin-tools-page label.button:focus-within { outline: 2px solid var(--cm-accent-primary); outline-offset: 2px; }

/* Player */
.cm-admin-player { flex: none; display: flex; align-items: center; gap: 18px; height: 76px; padding: 0 28px; background: var(--cm-bg-modal); border-top: 1px solid var(--cm-border-subtle); }
.admin-tools-page .cm-admin-player > .btn-play { width: 44px; height: 44px; background: var(--cm-accent-primary); color: var(--no-verde); font-size: 24px; }
.cm-admin-player .titulo { flex: 0 1 300px; overflow: hidden; color: var(--cm-text-primary); font-weight: 600; text-overflow: ellipsis; white-space: nowrap; }
.onda { position: relative; flex: 1; min-width: 120px; height: 44px; }
.onda svg { position: absolute; inset: 0; width: 100%; height: 100%; }
.onda .fundo { fill: var(--cm-text-faint); opacity: .55; }
.onda .tocada { fill: var(--cm-accent-primary); }
.admin-tools-page .onda input { position: absolute; inset: 0; width: 100%; height: 100%; margin: 0; padding: 0; accent-color: var(--cm-accent-primary); cursor: pointer; }
.admin-tools-page .onda.pronta input { opacity: 0; }
.onda.pronta:focus-within { outline: 2px solid var(--cm-accent-primary); outline-offset: 3px; border-radius: 6px; }
.cm-admin-player time { color: var(--cm-text-muted); font-size: 13px; font-variant-numeric: tabular-nums; white-space: nowrap; }
.ab { display: flex; padding: 3px; border-radius: 10px; background: var(--cm-bg-body); }
.admin-tools-page .ab button { height: 32px; min-height: 0; margin: 0; padding: 0 16px; border: 0; border-radius: 8px; background: none; color: var(--cm-text-muted); font-size: 13px; font-weight: 600; letter-spacing: 0; line-height: 1; text-transform: none; cursor: pointer; }
.admin-tools-page .ab button.is-active { background: var(--cm-bg-card-hover); color: var(--cm-text-primary); }

/* Avisos */
.admin-toast { position: fixed; z-index: 9999; right: 28px; bottom: 96px; max-width: 420px; padding: 14px 18px; border-radius: 12px; background: var(--cm-text-primary); color: var(--cm-bg-body); font-size: 14px; font-weight: 600; box-shadow: 0 16px 40px rgba(0, 0, 0, .35); }
.admin-toast.error { background: #c62828; color: #fff; }
.toast-enter-active, .toast-leave-active { transition: opacity .2s, transform .2s; }
.toast-enter, .toast-leave-to { opacity: 0; transform: translateY(10px); }
.save-spinner { display: inline-block; flex: none; width: 15px; height: 15px; border: 2px solid var(--cm-border-color); border-top-color: var(--cm-accent-primary); border-radius: 50%; animation: cm-spin .8s linear infinite; }
.foto-img .save-spinner, .vazio .save-spinner { width: 30px; height: 30px; }
.carregando { position: absolute; z-index: 20; top: 0; left: 0; width: 30%; height: 3px; border-radius: 2px; background: var(--cm-accent-primary); animation: cm-corre 1s ease-in-out infinite; }
@keyframes cm-spin { to { transform: rotate(360deg); } }
@keyframes cm-corre { from { transform: translateX(-100%); } to { transform: translateX(340%); } }
@media (prefers-reduced-motion: reduce) { .admin-tools-page * { animation-duration: 3s !important; transition: none !important; } }

@media (max-width: 849px) {
  .painel { height: auto; min-height: calc(100vh - var(--wp-admin--admin-bar--height, 0px)); overflow: visible; }
  .barra { flex-wrap: wrap; gap: 8px; height: auto; padding: 12px 16px; }
  .admin-tabs-nav { order: 3; width: 100%; }
  .admin-tools-page .tab-nav-btn { padding: 0 11px; }
  .painel-aba { padding: 16px; overflow: visible; }
  .filtros > *, .filtros > .busca { flex: 1 1 140px; }
  .filtros > .busca { flex-basis: 100%; }
  .prod-table thead { display: none; }
  .prod-table tr { display: block; padding: 14px 16px; border-bottom: 1px solid var(--cm-border-color); }
  .prod-table td, .prod-table td:first-child, .prod-table td:last-child { display: grid; grid-template-columns: 92px minmax(0, 1fr); gap: 8px; align-items: center; height: auto; padding: 3px 0; border: 0; }
  .prod-table td::before { content: attr(data-label); color: var(--cm-text-muted); }
  .admin-tools-page .prod-table .preco { text-align: left; }
  .fim { justify-content: flex-start; }
  .cm-admin-player { position: sticky; z-index: 50; bottom: 0; flex-wrap: wrap; gap: 10px 14px; height: auto; padding: 12px 16px; }
  .cm-admin-player .titulo { flex: 1 1 40%; }
  .onda { order: 5; flex-basis: 70%; }
  .cm-admin-player time { order: 6; }
}
</style>

<script src="https://cdn.jsdelivr.net/npm/vue@2.6.14/dist/vue.min.js"></script>
<script>
const ajaxUrl = '<?php echo $ajax_url; ?>';
const nonce = '<?php echo $nonce; ?>';
const adminPostUrl = '<?php echo admin_url("post.php"); ?>';

// Componente separado: o tempo muda várias vezes por segundo e não pode redesenhar as tabelas.
Vue.component('cm-player', {
  props: ['faixa'],
  data() { return { tempo: 0, duracao: 0, tocando: false, erro: false, onda: '' }; },
  watch: {
    'faixa.url'() { this.carregar(); }
  },
  mounted() { this.carregar(); },
  beforeDestroy() { this.$refs.audio.pause(); },
  methods: {
    carregar() {
      const audio = this.$refs.audio;
      // Entre a demo atual e a nova do mesmo par, continua do mesmo ponto para comparar.
      const ponto = this.faixa.par && this.faixa.par === this.ultimoPar ? audio.currentTime : 0;
      this.ultimoPar = this.faixa.par;
      this.erro = false;
      this.desenharOnda(this.faixa.url);
      audio.src = this.faixa.url;
      audio.currentTime = ponto;
      audio.play().catch(() => {});
    },
    // Volume real da demo em 200 barras. Se falhar, fica a barra de tempo comum.
    async desenharOnda(url) {
      this.onda = '';
      try {
        const resp = await fetch(url);
        if (!resp.ok) return;
        const som = await new OfflineAudioContext(1, 1, 22050).decodeAudioData(await resp.arrayBuffer());
        if (url !== this.faixa.url) return;
        const dados = som.getChannelData(0);
        const passo = Math.floor(dados.length / 200);
        const picos = Array.from({ length: 200 }, (_, i) => {
          let pico = 0;
          for (let k = i * passo; k < (i + 1) * passo; k += 8) pico = Math.max(pico, Math.abs(dados[k]));
          return pico;
        });
        const maior = Math.max(...picos) || 1;
        this.onda = picos.map((p, i) => {
          const h = Math.max(1, p / maior * 19);
          return `M${i + .2} ${20 - h}h.6v${2 * h}h-.6z`;
        }).join('');
      } catch (e) {}
    },
    alternar() {
      const audio = this.$refs.audio;
      if (audio.paused) audio.play().catch(() => {});
      else audio.pause();
    },
    fmt(s) {
      s = Math.floor(s || 0);
      return Math.floor(s / 60) + ':' + String(s % 60).padStart(2, '0');
    }
  },
  template: `
    <div class="cm-admin-player" role="region" aria-label="Player de demo">
      <audio ref="audio" @timeupdate="tempo = $event.target.currentTime" @durationchange="duracao = $event.target.duration || 0"
             @play="tocando = true" @pause="tocando = false" @error="erro = true"></audio>
      <button type="button" class="btn-play" :aria-label="tocando ? 'Pausar' : 'Tocar'" @click="alternar"><i :class="tocando ? 'ri-pause-fill' : 'ri-play-fill'"></i></button>
      <span class="titulo" :title="faixa.titulo">{{ erro ? 'Não foi possível tocar: ' : '' }}{{ faixa.titulo }}</span>
      <div v-if="faixa.par" class="ab">
        <button type="button" :class="{ 'is-active': faixa.url === faixa.par.atual_url }" @click="$emit('trocar', 'atual')">Atual</button>
        <button type="button" :class="{ 'is-active': faixa.url === faixa.par.nova_url }" @click="$emit('trocar', 'nova')">Nova</button>
      </div>
      <div class="onda" :class="{ pronta: onda }">
        <svg v-if="onda" viewBox="0 0 200 40" preserveAspectRatio="none" aria-hidden="true">
          <path class="fundo" :d="onda"></path>
          <path class="tocada" :d="onda" :style="{ clipPath: 'inset(0 ' + (100 - tempo / (duracao || 1) * 100) + '% 0 0)', transformBox: 'view-box' }"></path>
        </svg>
        <input type="range" min="0" step="0.1" :max="duracao || 1" :value="tempo" aria-label="Posição" @input="$refs.audio.currentTime = $event.target.value">
      </div>
      <time>{{ fmt(tempo) }} / {{ fmt(duracao) }}</time>
      <button type="button" class="button quieto icone" aria-label="Fechar player" @click="$emit('fechar')"><i class="ri-close-line"></i></button>
    </div>`
});

new Vue({
  el: '#app',
  data: {
    activeTab: 'produtos',
    demoAudit: null,
    isAuditingDemos: false,
    isSwappingPairs: false,
    fotosBusca: '',
    fotosBuscou: false,
    fotosArtistas: [],
    isApplyingFixes: false,
    player: { url: '', titulo: '', par: null },
    demoSecao: 'pairs',
    classificacoes: [
      { valor: 'L', nome: 'Letra', cor: 'var(--cor-l)' },
      { valor: 'M', nome: 'Melodia', cor: 'var(--cor-m)' },
      { valor: 'RLM', nome: 'Letra e melodia', cor: 'var(--cor-rlm)' }
    ],
    lote: { feitas: 0, total: 0 },
    filtroArtista: { artista_busca: '', artista_opcoes: [] },
    orphansPage: 1,
    orphansLimit: 50,
    orphansSearch: '',
    stats: { total: 0, withDemo: 0 },
    products: [],
    toast: { show: false, message: '', type: 'success' },
    taxonomies: { product_cat: [], genero_musical: [], mes_de_lancamento: [], tipo: [] },
    filters: {
      filtro_artista: '',
      filtro_genero: '',
      filtro_mes: '',
      filtro_tipo: '',
      filtro_demo: 'all',
      filtro_demo_search: '',
      search: '',
      search_id: ''
    },
    limit: 20,
    currentPage: 1,
    totalPages: 1,
    totalProducts: 0,
    isLoading: false,
    isExporting: false,
    isCheckingDupes: false
  },
  computed: {
    selectedPairs() {
      return this.demoAudit && this.demoAudit.pairs ? this.demoAudit.pairs.filter(p => p.selected) : [];
    },
    temFiltro() {
      return Object.keys(this.filters).some(k => this.filters[k] && !(k === 'filtro_demo' && this.filters[k] === 'all'));
    },
    cartoesDemo() {
      const a = this.demoAudit;
      return [
        { secao: 'pairs', nome: 'Demos novas', total: a.pairs.length },
        { secao: 'orphans', nome: 'Sem produto', total: a.orphans.length },
        { secao: 'fixable', nome: 'Caminho errado', total: a.fixable.length },
        { secao: 'missing', nome: 'Sem arquivo', total: a.missing.length }
      ];
    },
    allAvailableMonths() {
      const list = [];
      const seen = new Set();
      const siglas = { 1: 'JAN', 2: 'FEV', 3: 'MAR', 4: 'ABR', 5: 'MAI', 6: 'JUN', 7: 'JUL', 8: 'AGO', 9: 'SET', 10: 'OUT', 11: 'NOV', 12: 'DEZ' };

      // 1. Termos já existentes na taxonomia
      if (this.taxonomies.mes_de_lancamento && this.taxonomies.mes_de_lancamento.length) {
        this.taxonomies.mes_de_lancamento.forEach(m => {
          list.push({
            value: m.id,
            label: m.name,
            sortKey: m.name
          });
          seen.add(m.name.toUpperCase().trim());
        });
      }

      // 2. Garante anos presentes e futuros (2025 até 2028) para permitir lançamentos futuros
      const currentYear = new Date().getFullYear();
      for (let y = 2025; y <= currentYear + 2; y++) {
        for (let m = 1; m <= 12; m++) {
          const label = siglas[m] + ' ' + y;
          if (!seen.has(label)) {
            list.push({
              value: m + ':' + y,
              label: label + ' (novo)',
              sortKey: label
            });
            seen.add(label);
          }
        }
      }

      // 3. Ordenação cronológica reversa (meses futuros e recentes no topo)
      const parseSort = (lbl) => {
        const parts = lbl.replace('(novo)', '').trim().split(' ');
        if (parts.length >= 2) {
          const ano = parseInt(parts[1], 10) || 0;
          const sig = parts[0].toUpperCase();
          const mesMap = { JAN: 1, FEV: 2, MAR: 3, ABR: 4, MAI: 5, JUN: 6, JUL: 7, AGO: 8, SET: 9, OUT: 10, NOV: 11, DEZ: 12 };
          const mes = mesMap[sig] || 0;
          return (ano * 100) + mes;
        }
        return 0;
      };

      list.sort((a, b) => parseSort(b.label) - parseSort(a.label));
      return list;
    },
    filteredOrphans() {
      if (!this.demoAudit || !this.demoAudit.orphans) return [];
      const q = (this.orphansSearch || '').toLowerCase().trim();
      if (!q) return this.demoAudit.orphans;
      return this.demoAudit.orphans.filter(o => {
        return (o.filename && o.filename.toLowerCase().includes(q)) ||
               (o.path && o.path.toLowerCase().includes(q)) ||
               (o.deduced_artist && o.deduced_artist.toLowerCase().includes(q)) ||
               (o.deduced_title && o.deduced_title.toLowerCase().includes(q));
      });
    },
    paginatedOrphans() {
      const list = this.filteredOrphans;
      const start = (this.orphansPage - 1) * this.orphansLimit;
      return list.slice(start, start + this.orphansLimit);
    },
    totalOrphansPages() {
      const len = this.filteredOrphans.length;
      return Math.max(1, Math.ceil(len / this.orphansLimit));
    }
  },
  watch: {
    activeTab(aba) {
      if (aba === 'demos' && !this.demoAudit && !this.isAuditingDemos) this.runDemoAudit();
    },
    filters: {
      handler() { this.debouncedLoad(); },
      deep: true
    }
  },
  created() {
    this.debouncedLoad = this.debounce(() => this.loadProducts(1), 300);
    this.debouncedFotos = this.debounce(() => this.buscarFotosArtistas(), 300);
    this.init();
  },
  methods: {
    async init() {
      await Promise.all([
        this.loadTaxonomy('genero_musical'),
        this.loadTaxonomy('mes_de_lancamento'),
        this.loadTaxonomy('tipo'),
        this.loadStats()
      ]);
      this.loadProducts(1);
    },
    async callApi(action, extra = {}) {
      const formData = new FormData();
      formData.append('action', action);
      formData.append('_wpnonce', nonce);
      Object.keys(extra).forEach(k => formData.append(k, extra[k]));
      const response = await fetch(ajaxUrl, { method: 'POST', body: formData });
      return response.json();
    },
    async loadStats() {
      const data = await this.callApi('pa_admin_stats');
      if (data.success) this.stats = data.data.results.stats;
    },
    async loadTaxonomy(tax) {
      const data = await this.callApi('pa_admin_get_taxonomy_terms', { taxonomy: tax });
      if (data.success) this.taxonomies[tax] = data.data;
    },
    async loadProducts(page) {
      this.isLoading = true;
      this.currentPage = page;
      const params = {
        page: this.currentPage,
        limit: this.limit,
        ...this.filters
      };
      const data = await this.callApi('pa_admin_list_products', params);
      if (data.success) {
        const d = data.data;
        this.products = d.results.map(p => ({
          ...p,
          // ids vindos do servidor. Adivinhar pelo nome apagava o termo em
          // produtos com mais de um, como o 1146331.
          artista_id: (p.artista_ids && p.artista_ids.length) ? p.artista_ids[0] : '',
          artista_ids: p.artista_ids || [],
          artista_busca: (p.artista && p.artista.length) ? p.artista[0] : '',
          artista_opcoes: [],
          isSaving: false,
          salvo: false
        }));
        this.totalPages = d.total_pages;
        this.totalProducts = d.total;
      }
      this.isLoading = false;
    },
    async saveProduct(p, field) {
      p.isSaving = true;
      let value;
      // Escolher um valor preserva os termos que existem mas nao aparecem no
      // select; escolher "Nenhum" limpa de proposito. O escolhido vai para a
      // FRENTE porque o backend trata o primeiro termo como o principal
      // (meta _centralmidi_artista e coluna artista_id da tabela).
      const mesclar = (atuais, escolhido) => {
        if (escolhido === '' || escolhido === null || escolhido === undefined) return [];
        return [escolhido].concat((atuais || []).filter(id => String(id) !== String(escolhido)));
      };

      if (field === 'product_cat') value = mesclar(p.artista_ids, p.artista_id);
      else if (field === 'genero_musical') value = mesclar(p.genero_ids, p.genero_ids[0]);
      else if (field === 'mes_de_lancamento') value = mesclar(p.mes_ids, p.mes_ids[0]);
      else if (field === 'tipo') value = mesclar(p.tipo_ids, p.tipo_ids[0]);
      else value = p[field === '_regular_price' ? 'preco' : (field === 'post_title' ? 'title' : field)];

      try {
        const data = await this.callApi('pa_admin_save_product', {
          product_id: p.id,
          field: field,
          value: value
        });
        
        if (data && data.success) {
          await this.sincronizarLinha(p, field);
          p.salvo = true;
          setTimeout(() => { p.salvo = false; }, 2500);
          return true;
        } else {
          this.showToast('Erro ao salvar!', 'error');
          return false;
        }
      } catch (e) {
        this.showToast('Erro de conexão!', 'error');
        return false;
      } finally {
        p.isSaving = false;
      }
    },
    // Relê a linha gravada para a tela refletir exatamente o que o backend
    // gravou (ordem dos artistas, termo principal, ids das taxonomias).
    async sincronizarLinha(p, field) {
      let data;
      try {
        data = await this.callApi('pa_admin_list_products', { search_id: p.id, page: 1, limit: 1 });
      } catch (e) {
        return;
      }
      if (!data || !data.success) return;
      const row = (data.data && data.data.results && data.data.results[0]) || null;
      if (!row || parseInt(row.id, 10) !== parseInt(p.id, 10)) return;

      if (field === 'product_cat') {
        p.artista_ids = row.artista_ids || [];
        p.artista = row.artista || [];
        p.artista_id = p.artista_ids.length ? p.artista_ids[0] : '';
        p.artista_busca = (p.artista.length) ? p.artista[0] : '';
      } else if (field === 'genero_musical') {
        p.genero_ids = row.genero_ids || [];
      } else if (field === 'mes_de_lancamento') {
        p.mes_ids = row.mes_ids || [];
      } else if (field === 'tipo') {
        p.tipo_ids = row.tipo_ids || [];
      } else if (field === 'rlm') {
        p.rlm = row.rlm;
      }
    },
    buscarArtista(p) {
      clearTimeout(p._timerArtista);
      const termo = (p.artista_busca || '').trim();
      p.artista_opcoes = [];
      if (termo.length < 2) return;
      p._timerArtista = setTimeout(async () => {
        const data = await this.callApi('pa_admin_buscar_artistas', { termo });
        if (data && data.success) p.artista_opcoes = data.data;
      }, 300);
    },
    async escolherArtista(p, o) {
      p.artista_id = o.id;
      p.artista_busca = o.name;
      p.artista_opcoes = [];
      await this.saveProduct(p, 'product_cat');
    },
    async limparArtista(p) {
      p.artista_id = '';
      p.artista_busca = '';
      p.artista_opcoes = [];
      await this.saveProduct(p, 'product_cat');
    },
    showToast(message, type = 'success') {
      this.toast.message = message;
      this.toast.type = type;
      this.toast.show = true;
      clearTimeout(this._toastTimer);
      this._toastTimer = setTimeout(() => { this.toast.show = false; }, 4000);
    },
    async salvarTexto(p, field, event) {
      const prop = field === 'post_title' ? 'title' : field;
      const anterior = p[prop];
      const valor = event.target.value.trim();
      if (valor === anterior || (field === 'post_title' && !valor)) {
        event.target.value = anterior;
        return;
      }
      p[prop] = valor;
      if (!(await this.saveProduct(p, field))) p[prop] = anterior;
      event.target.value = p[prop];
    },
    num(n) {
      return Number(n || 0).toLocaleString('pt-BR');
    },
    alternarTema() {
      // O botão da loja continua na página (escondido) e já grava a preferência.
      const botao = document.getElementById('cmidi-theme-toggle-btn');
      if (botao) botao.click();
    },
    async classificar(p, valor) {
      const anterior = p.rlm;
      p.rlm = anterior === valor ? '' : valor;
      if (!(await this.saveProduct(p, 'rlm'))) p.rlm = anterior;
    },
    filtrarPorArtista(artista) {
      this.filtroArtista.artista_busca = artista ? artista.name : '';
      this.filtroArtista.artista_opcoes = [];
      this.filters.filtro_artista = artista ? artista.id : '';
    },
    clearFilters() {
      this.filtrarPorArtista(null);
      Object.keys(this.filters).forEach(k => this.filters[k] = k === 'filtro_demo' ? 'all' : '');
      this.loadProducts(1);
    },
    async exportCSV() {
      this.isExporting = true;
      try {
        // Uma requisicao so: o PHP faz o streaming do CSV inteiro. Antes o
        // navegador batia 819 vezes para percorrer 81.852 produtos.
        const fd = new FormData();
        fd.append('action', 'pa_admin_export_csv');
        fd.append('_wpnonce', nonce);
        Object.keys(this.filters).forEach(k => {
          const v = this.filters[k];
          if (Array.isArray(v)) v.forEach(x => fd.append(k + '[]', x));
          else fd.append(k, v);
        });

        const resp = await fetch(ajaxUrl, { method: 'POST', body: fd, credentials: 'same-origin' });
        if (!resp.ok) throw new Error('HTTP ' + resp.status);
        const blob = await resp.blob();
        const a = document.createElement('a');
        a.href = URL.createObjectURL(blob);
        a.download = 'centralmidi-produtos.csv';
        document.body.appendChild(a);
        a.click();
        document.body.removeChild(a);
        URL.revokeObjectURL(a.href);
        this.showToast('CSV exportado!');
      } catch (e) {
        this.showToast('Erro ao exportar!', 'error');
      } finally {
        this.isExporting = false;
      }
    },
    async checkDuplicates() {
      this.isCheckingDupes = true;
      const data = await this.callApi('pa_admin_check_duplicates');
      if (data.success && data.data.length) {
        let csv = 'Tipo;Valor;ID;Produto;URL Demo\n';
        data.data.forEach(r => {
          csv += `${r.tipo};"${r.valor}";${r.id};"${r.nome}";"${r.url_demo}"\n`;
        });
        const blob = new Blob(['\ufeff' + csv], { type: 'text/csv;charset=utf-8;' });
        const a = document.createElement('a');
        a.href = URL.createObjectURL(blob);
        a.download = `duplicidades_${Date.now()}.csv`;
        a.click();
      } else {
        alert('Nenhuma duplicidade encontrada.');
      }
      this.isCheckingDupes = false;
    },
    tocar(url, titulo) {
      this.player = { url, titulo, par: null };
    },
    tocarPar(par, qual) {
      this.player = { url: par[qual + '_url'], titulo: par.title, par };
    },
    buscarArtistaOrphan(orphan) {
      clearTimeout(orphan._timerArtista);
      const termo = (orphan.artist_busca || '').trim();
      orphan.artist_opcoes = [];
      if (termo.length < 2) return;
      orphan._timerArtista = setTimeout(async () => {
        const data = await this.callApi('pa_admin_buscar_artistas', { termo });
        if (data && data.success) {
          this.$set(orphan, 'artist_opcoes', data.data);
        }
      }, 300);
    },
    escolherArtistaOrphan(orphan, opt) {
      orphan.artist_id = opt.id;
      orphan.artist_busca = opt.name;
      orphan.artist_opcoes = [];
    },
    limparArtistaOrphan(orphan) {
      orphan.artist_id = '';
      orphan.artist_busca = '';
      orphan.artist_opcoes = [];
    },
    async runDemoAudit() {
      this.isAuditingDemos = true;
      try {
        if (!this.taxonomies.product_cat.length) await this.loadTaxonomy('product_cat');
        const res = await this.callApi('cm_admin_audit_demos');
        if (res && res.success) {
          const audit = res.data;
          // Prepara campos reativos para cada órfão
          if (audit.orphans && audit.orphans.length) {
            const artistas = new Map();
            (this.taxonomies.product_cat || []).forEach(a => {
              const nome = a.name.toLowerCase().trim();
              if (!artistas.has(nome)) artistas.set(nome, a);
            });
            audit.orphans.forEach(o => {
              const matched = artistas.get((o.deduced_artist || '').toLowerCase().trim());
              o.artist_id = matched ? matched.id : '';
              o.artist_busca = matched ? matched.name : '';
              o.artist_opcoes = [];
              o.genre_id = '';

              // Dedução de RLM a partir do arquivo
              const fn = (o.filename || '').toUpperCase();
              if (fn.includes('RLM')) {
                o.rlm = 'RLM';
              } else if (fn.includes('_L.') || fn.endsWith('_L.MP3') || fn.includes('-L.') || fn.endsWith('-L.MP3')) {
                o.rlm = 'L';
              } else {
                o.rlm = 'M';
              }

              // Dedução do mês se estiver em subpasta tipo demos/052024/ ou demos/2024/
              o.mes_id = '';
              const matchMonth = o.path.match(/demos\/(\d{2})(\d{4})\//i);
              if (matchMonth) {
                const mesNum = parseInt(matchMonth[1], 10);
                const anoNum = parseInt(matchMonth[2], 10);
                // Procura na taxonomia existente primeiro
                let foundMes = null;
                if (this.taxonomies.mes_de_lancamento) {
                  foundMes = this.taxonomies.mes_de_lancamento.find(m => {
                    const mName = m.name.toLowerCase();
                    return mName.includes(anoNum.toString()) && (mName.startsWith(matchMonth[1]) || m.slug.includes(matchMonth[1] + anoNum));
                  });
                }
                if (foundMes) {
                  o.mes_id = foundMes.id;
                } else if (mesNum >= 1 && mesNum <= 12 && anoNum >= 2000) {
                  o.mes_id = mesNum + ':' + anoNum;
                }
              }

              o.publicado = true;
              o.price = '20.00';
              o.isCreating = false;
            });
          }
          (audit.pairs || []).forEach(p => {
            p.selected = false;
            p.isSwapping = false;
          });
          this.demoAudit = audit;
          const comItens = this.cartoesDemo.find(c => c.total);
          if (comItens && !this.cartoesDemo.find(c => c.secao === this.demoSecao).total) this.demoSecao = comItens.secao;
          this.showToast('Auditoria de demos concluída com sucesso!');
        } else {
          this.showToast(res.data || 'Erro ao auditar demos', 'error');
        }
      } catch (e) {
        this.showToast('Erro de conexão ao auditar demos', 'error');
      } finally {
        this.isAuditingDemos = false;
      }
    },
    async buscarFotosArtistas() {
      const termo = this.fotosBusca.trim();
      if (termo.length < 2) {
        this.fotosArtistas = [];
        this.fotosBuscou = false;
        return;
      }
      try {
        const res = await this.callApi('cm_admin_buscar_fotos_artistas', { termo });
        if (termo !== this.fotosBusca.trim()) return;
        this.fotosArtistas = (res && res.success ? res.data : []).map(a => ({ ...a, salvando: false, arrastando: false }));
        this.fotosBuscou = true;
      } catch (e) {
        this.showToast('Erro de conexão ao buscar artistas', 'error');
      }
    },
    async salvarFotoArtista(artista, extra) {
      artista.salvando = true;
      try {
        const res = await this.callApi('cm_admin_salvar_foto_artista', { id: artista.id, ...extra });
        if (res && res.success) {
          artista.foto = res.data.foto;
          this.showToast('Foto atualizada: ' + artista.nome);
        } else {
          this.showToast((res && res.data) || 'Erro ao salvar a foto', 'error');
        }
      } catch (e) {
        this.showToast('Erro de conexão ao salvar a foto', 'error');
      } finally {
        artista.salvando = false;
      }
    },
    enviarFotoArtista(event, artista) {
      const foto = event.target.files[0];
      event.target.value = '';
      if (foto) this.salvarFotoArtista(artista, { foto });
    },
    soltarFotoArtista(event, artista) {
      artista.arrastando = false;
      const foto = event.dataTransfer.files[0];
      if (foto && !artista.salvando) this.salvarFotoArtista(artista, { foto });
    },
    removerFotoArtista(artista) {
      if (confirm('Remover a foto de ' + artista.nome + '?')) this.salvarFotoArtista(artista, { remover: 1 });
    },
    selectAllPairs(checked) {
      this.demoAudit.pairs.forEach(p => { p.selected = checked; });
    },
    async swapPair(pair) {
      pair.isSwapping = true;
      try {
        const res = await this.callApi('cm_admin_swap_demo', { atual: pair.atual, nova: pair.nova });
        if (res && res.success) {
          this.demoAudit.pairs = this.demoAudit.pairs.filter(p => p.atual !== pair.atual);
          this.demoAudit.orphans = this.demoAudit.orphans.filter(o => o.path !== pair.nova);
          this.demoAudit.summary.orphans_count--;
          this.demoAudit.summary.total_disk_files--;
          this.showToast('Demo trocada: ' + pair.title);
          return true;
        }
        this.showToast((res && res.data) || 'Erro ao trocar demo', 'error');
      } catch (e) {
        this.showToast('Erro de conexão ao trocar demo', 'error');
      } finally {
        pair.isSwapping = false;
      }
      return false;
    },
    async swapSelectedPairs() {
      const lista = this.selectedPairs.slice();
      if (!confirm(`Trocar a demo de ${lista.length} produto(s)? As antigas vão para o backup.`)) return;
      this.lote = { feitas: 0, total: lista.length };
      this.isSwappingPairs = true;
      let ok = 0;
      let falhas = 0;
      for (const pair of lista) {
        // Outro par da mesma demo já foi trocado nesta rodada: fica para a próxima auditoria.
        if (this.demoAudit.pairs.includes(pair)) {
          if (await this.swapPair(pair)) ok++;
          else falhas++;
        }
        this.lote.feitas++;
        if (falhas >= 3) break;
      }
      this.isSwappingPairs = false;
      this.showToast(`${ok} demo(s) trocada(s)` + (falhas ? `, ${falhas} com erro.` : '.'), falhas ? 'error' : 'success');
    },
    async applyDemoFixes() {
      if (!confirm(`Deseja aplicar automaticamente as correções nos ${this.demoAudit.fixable.length} vínculos identificados?`)) {
        return;
      }
      this.isApplyingFixes = true;
      try {
        const res = await this.callApi('cm_admin_apply_demo_fixes');
        if (res && res.success) {
          this.showToast(res.data.message || 'Correções aplicadas com sucesso!');
          // Re-executa auditoria para atualizar métricas
          await this.runDemoAudit();
          this.loadProducts(this.currentPage);
        } else {
          this.showToast(res.data || 'Erro ao aplicar correções', 'error');
        }
      } catch (e) {
        this.showToast('Erro de conexão ao aplicar correções', 'error');
      } finally {
        this.isApplyingFixes = false;
      }
    },
    async applySingleFix(item, index) {
      this.$set(item, 'isFixing', true);
      try {
        const res = await this.callApi('cm_admin_apply_demo_fixes', {
          id: item.id,
          suggested: item.suggested
        });
        if (res && res.success) {
          this.showToast('Vínculo corrigido!');
          // Remove da lista de corrigíveis e incrementa os OKs
          this.demoAudit.fixable.splice(index, 1);
          this.demoAudit.summary.fixable_count--;
          this.demoAudit.summary.matched_exact++;
        } else {
          this.showToast(res.data || 'Erro ao corrigir vínculo', 'error');
        }
      } catch (e) {
        this.showToast('Erro de conexão ao corrigir vínculo', 'error');
      } finally {
        this.$set(item, 'isFixing', false);
      }
    },
    async createProductFromOrphan(orphan) {
      if (!orphan.deduced_title || !orphan.deduced_title.trim()) {
        alert('Por favor, informe o título da música.');
        return;
      }
      this.$set(orphan, 'isCreating', true);
      try {
        const res = await this.callApi('cm_admin_create_product_from_orphan', {
          path: orphan.path,
          title: orphan.deduced_title,
          artist_id: orphan.artist_id || 0,
          genre_id: orphan.genre_id || 0,
          mes_id: orphan.mes_id || '',
          rlm: orphan.rlm || 'M',
          price: orphan.price || '20.00',
          publicado: orphan.publicado ? 1 : 0
        });
        if (res && res.success) {
          this.showToast(res.data.message || 'Produto criado!');
          // Atualiza lista de taxonomias de mês caso um novo tenha sido criado
          if (orphan.mes_id && typeof orphan.mes_id === 'string' && orphan.mes_id.includes(':')) {
            this.loadTaxonomy('mes_de_lancamento');
          }
          // Remove da lista de órfãos procurando pelo caminho
          const realIdx = this.demoAudit.orphans.findIndex(item => item.path === orphan.path);
          if (realIdx !== -1) {
            this.demoAudit.orphans.splice(realIdx, 1);
          }
          this.demoAudit.summary.orphans_count--;
          this.demoAudit.summary.matched_exact++;
          this.demoAudit.summary.total_midis++;

          // Ajusta a página caso a última tenha esvaziado
          if (this.orphansPage > this.totalOrphansPages) {
            this.orphansPage = Math.max(1, this.totalOrphansPages);
          }
        } else {
          this.showToast(res.data || 'Erro ao criar produto', 'error');
        }
      } catch (e) {
        this.showToast('Erro de conexão ao criar produto', 'error');
      } finally {
        this.$set(orphan, 'isCreating', false);
      }
    },
    async excluirDemo(orphan) {
      if (!confirm(`Excluir "${orphan.filename}"?\n\nO mp3 será apagado da pasta sem_cadastro e não dá para desfazer.`)) return;
      this.$set(orphan, 'isCreating', true);
      try {
        const res = await this.callApi('cm_admin_excluir_demo', { path: orphan.path });
        if (res && res.success) {
          this.demoAudit.orphans = this.demoAudit.orphans.filter(o => o.path !== orphan.path);
          this.demoAudit.pairs = this.demoAudit.pairs.filter(p => p.nova !== orphan.path);
          this.demoAudit.summary.orphans_count--;
          this.demoAudit.summary.total_disk_files--;
          this.orphansPage = Math.min(this.orphansPage, this.totalOrphansPages);
          this.showToast('Demo excluída: ' + orphan.filename);
        } else {
          this.showToast((res && res.data) || 'Erro ao excluir demo', 'error');
        }
      } catch (e) {
        this.showToast('Erro de conexão ao excluir demo', 'error');
      } finally {
        this.$set(orphan, 'isCreating', false);
      }
    },
    exportOrphansCSV() {
      if (!this.demoAudit || !this.demoAudit.orphans.length) return;
      let csv = 'Caminho;Arquivo;Artista Sugerido;Música Sugerida;URL\n';
      this.demoAudit.orphans.forEach(o => {
        csv += `"${o.path}";"${o.filename}";"${o.deduced_artist}";"${o.deduced_title}";"${o.url}"\n`;
      });
      const blob = new Blob(['\ufeff' + csv], { type: 'text/csv;charset=utf-8;' });
      const a = document.createElement('a');
      a.href = URL.createObjectURL(blob);
      a.download = `demos_orfaos_${Date.now()}.csv`;
      a.click();
    },
    exportMissingCSV() {
      if (!this.demoAudit || !this.demoAudit.missing.length) return;
      let csv = 'ID MIDI;Product ID;Título;Caminho no Banco;Motivo\n';
      this.demoAudit.missing.forEach(m => {
        csv += `${m.id};${m.product_id};"${m.title}";"${m.demo_audio}";"${m.reason}"\n`;
      });
      const blob = new Blob(['\ufeff' + csv], { type: 'text/csv;charset=utf-8;' });
      const a = document.createElement('a');
      a.href = URL.createObjectURL(blob);
      a.download = `demos_faltantes_no_disco_${Date.now()}.csv`;
      a.click();
    },
    getEditPostUrl(productId) {
      return `${adminPostUrl}?post=${productId}&action=edit`;
    },
    async uploadMissingDemoFile(event, item, index) {
      const file = event.target.files && event.target.files[0];
      if (!file) return;

      this.$set(item, 'isUploading', true);
      const formData = new FormData();
      formData.append('action', 'cm_admin_upload_missing_demo');
      formData.append('_wpnonce', nonce);
      formData.append('product_id', item.product_id);
      formData.append('target_path', item.demo_audio || '');
      formData.append('demo_file', file);

      try {
        const response = await fetch(ajaxUrl, {
          method: 'POST',
          body: formData
        });
        const res = await response.json();

        if (res && res.success) {
          this.showToast(res.data.message || 'Upload concluído com sucesso!');
          // Remove da lista de faltantes e incrementa os exatos
          this.demoAudit.missing.splice(index, 1);
          this.demoAudit.summary.missing_count--;
          this.demoAudit.summary.matched_exact++;
        } else {
          this.showToast(res.data || 'Erro ao enviar arquivo', 'error');
        }
      } catch (err) {
        this.showToast('Erro de conexão ao realizar upload', 'error');
      } finally {
        this.$set(item, 'isUploading', false);
        // Limpa o input file para permitir novo upload se necessário
        event.target.value = '';
      }
    },
    debounce(fn, ms) {
      let timer;
      return function(...args) {
        clearTimeout(timer);
        timer = setTimeout(() => fn.apply(this, args), ms);
      };
    }
  }
});
</script>

<?php get_footer(); ?>
