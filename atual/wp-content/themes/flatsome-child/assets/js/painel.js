/**
 * Painel /ferramentas-admin/ (Vue 2).
 */
const { ajaxUrl, nonce, adminPostUrl } = window.cmidiPainel;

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
