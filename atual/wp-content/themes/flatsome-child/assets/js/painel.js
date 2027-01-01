/**
 * Painel /ferramentas-admin/ (Vue 3).
 */
const { ajaxUrl, nonce, adminPostUrl } = window.cmidiPainel;

// Componente separado: o tempo muda várias vezes por segundo e não pode redesenhar as tabelas.
const cmPlayer = {
  emits: ['trocar', 'fechar'],
  props: ['faixa'],
  data() { return { tempo: 0, duracao: 0, tocando: false, erro: false, onda: '' }; },
  watch: {
    'faixa.url'() { this.carregar(); }
  },
  mounted() { this.carregar(); },
  beforeUnmount() { this.$refs.audio.pause(); },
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
    // Se falhar, fica a barra de tempo comum.
    async desenharOnda(url) {
      this.onda = '';
      const onda = await window.cmidiOnda(url);
      if (url === this.faixa.url) this.onda = onda;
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
};

const painel = Vue.createApp({
  components: { cmPlayer },
  data: () => ({
    activeTab: 'produtos',
    emails: { itens: [], aberto: '', aparencia: {}, rascunho: {}, original: '', assunto: '', html: '', erro: '', erroPrevia: '', teste: '', montando: false, salvando: false, testando: false },
    pedidos: { itens: [], total: 0, paginas: 1, pagina: 1, filtro: '', busca: '', carregando: false, erro: '' },
    precos: { aberto: false, itens: [], de: '', para: '', ultimo: null, ocupado: false },
    generos: { aberto: false, artista: '', itens: [], para: '', ultimo: null, ocupado: false },
    nomes: { aberto: false, de: '', para: '', previa: null, ultimo: null, ocupado: false },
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
    taxonomies: { product_cat: [], genero_musical: [], mes_de_lancamento: [] },
    filters: {
      filtro_artista: '',
      filtro_genero: '',
      filtro_mes: '',
      filtro_demo: 'all',
      filtro_demo_search: '',
      filtro_status: '',
      search: '',
      search_id: ''
    },
    ordem: '',
    limit: 20,
    currentPage: 1,
    totalPages: 1,
    totalProducts: 0,
    isLoading: false,
    isExporting: false,
    isCheckingDupes: false,
    lanc: { meses: [], pasta: '', itens: [], falhas: [], carregando: false, enviando: false, arrastando: false, feitos: 0, total: 0, filtro: '', busca: '', publicando: false, marcando: false, aviso: '' }
  }),
  computed: {
    mesAberto() {
      return this.lanc.meses.find(m => m.pasta === this.lanc.pasta);
    },
    prontas() {
      return this.lanc.itens.filter(o => o.pronta);
    },
    // Já mexidas por alguém e com artista e música: só falta marcar como prontas.
    ajustadas() {
      return this.lanc.itens.filter(o => !o.pronta && o.por && o.artist_id && o.deduced_title.trim());
    },
    itensDoMes() {
      const { filtro, itens } = this.lanc;
      const limpo = t => t.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
      const busca = limpo(this.lanc.busca.trim());
      return itens.filter(o => (!/^(pendentes|prontas)$/.test(filtro) || o.pronta === (filtro === 'prontas'))
        && (!busca || limpo([o.filename, o.artist_busca, o.deduced_title].join(' ')).includes(busca)));
    },
    // Quantas músicas a troca de preço vai mudar; quem já tem o preço novo não conta.
    precoAlvo() {
      const { itens, de, para } = this.precos;
      if (!(Number(para) >= 1)) return 0;
      return itens.reduce((n, i) => n + ((!de || i.valor === de) && i.valor !== Number(para).toFixed(2) ? i.total : 0), 0);
    },
    // Gêneros marcados que vão mudar; o que já é o gênero novo não conta.
    generosDe() {
      return this.generos.para ? this.generos.itens.filter(g => g.marcado && g.id !== Number(this.generos.para)) : [];
    },
    generoAlvo() {
      return this.generosDe.reduce((n, g) => n + g.total, 0);
    },
    telaLoja() {
      return this.activeTab === 'lancamentos' && this.lanc.filtro === 'loja';
    },
    // Qual lista a tabela de produtos mostra agora ('' = nenhuma).
    listaProdutos() {
      if (this.telaLoja) return this.mesAberto ? 'mes ' + this.mesAberto.termo : '';
      return this.activeTab === 'produtos' ? 'todos' : '';
    },
    emailAberto() {
      return this.emails.itens.find(e => e.id === this.emails.aberto);
    },
    emailMudou() {
      return !!this.emails.aberto && JSON.stringify(this.emails.rascunho) !== this.emails.original;
    },
    // A logo recém-escolhida ainda não está no servidor: entra na prévia por aqui.
    previaHtml() {
      const { html, rascunho, aparencia } = this.emails;
      return rascunho.arquivo && aparencia.logo ? html.split(aparencia.logo).join(rascunho.logo) : html;
    },
    // A tela atual em forma de endereço: atualizar, voltar e abrir em outro PC caem no mesmo lugar.
    rota() {
      const r = new URLSearchParams({ tela: this.activeTab });
      if (this.activeTab === 'lancamentos') {
        if (this.lanc.pasta) r.set('mes', this.lanc.pasta);
        if (this.lanc.filtro) r.set('ver', this.lanc.filtro);
      } else if (this.activeTab === 'pedidos') {
        r.set('ver', this.pedidos.filtro || 'todos');
        if (this.pedidos.pagina > 1) r.set('pagina', this.pedidos.pagina);
      } else if (this.activeTab === 'demos') {
        r.set('ver', this.demoSecao);
      } else if (this.activeTab === 'emails') {
        if (this.emails.aberto) r.set('ver', this.emails.aberto);
      } else if (this.activeTab === 'fotos') {
        if (this.fotosBusca) r.set('busca', this.fotosBusca);
      } else {
        Object.keys(this.filters).forEach(k => { if (this.filters[k] && this.filters[k] !== 'all') r.set(k, this.filters[k]); });
        if (this.filters.filtro_artista) r.set('artista', this.filtroArtista.artista_busca);
      }
      if (this.listaProdutos) {
        if (this.currentPage > 1) r.set('pagina', this.currentPage);
        if (Number(this.limit) !== 20) r.set('limite', this.limit);
        if (this.ordem) r.set('ordem', this.ordem);
      }
      return r.toString();
    },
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
      if (aba === 'emails' && !this.emails.itens.length) this.carregarEmails();
      if (aba === 'pedidos') this.carregarPedidos(this.pedidos.pagina);
      if (aba === 'lancamentos' && !this.lanc.carregando && !this.lanc.enviando) this.abrirMes(this.lanc.pasta);
    },
    'emails.rascunho': {
      handler() { if (this.emails.aberto) this.debouncedPrevia(); },
      deep: true
    },
    filters: {
      handler() { if (JSON.stringify(this.filters) !== this.filtrosCarregados) this.debouncedLoad(); },
      deep: true
    },
    listaProdutos(lista) {
      if (!lista) return;
      this.products = [];
      this.loadProducts(this.paginaRota || (lista === 'todos' && this.paginaProdutos) || 1);
      this.paginaRota = 0;
    },
    rota(nova) {
      const a = new URLSearchParams(location.search);
      const b = new URLSearchParams(nova);
      if (a.toString() === nova) return;
      // Mudou de tela, mês, lista ou página: entra no "voltar". Digitar um filtro só atualiza o endereço.
      const outroMes = a.get('mes') !== b.get('mes');
      const navegou = (a.get('tela') || 'produtos') !== b.get('tela') || (a.get('mes') && outroMes)
        || (a.get('ver') && !outroMes && a.get('ver') !== b.get('ver')) || (a.get('pagina') || '1') !== (b.get('pagina') || '1');
      history[navegou ? 'pushState' : 'replaceState'](null, '', '?' + nova);
    }
  },
  created() {
    this.debouncedLoad = this.debounce(() => this.loadProducts(1), 300);
    this.debouncedFotos = this.debounce(() => this.buscarFotosArtistas(), 300);
    this.debouncedPedidos = this.debounce(() => this.carregarPedidos(1), 400);
    this.debouncedPrevia = this.debounce(() => this.montarPrevia(), 400);
    this.aplicarRota();
    addEventListener('popstate', () => {
      if (this.lanc.enviando || this.lanc.publicando) history.pushState(null, '', '?' + this.rota);
      else this.aplicarRota();
    });
    this.init();
    addEventListener('beforeunload', (e) => { if (this.lanc.enviando || this.lanc.publicando || this.emailMudou || this.precos.ocupado || this.generos.ocupado || this.nomes.ocupado) e.preventDefault(); });
    // Mostra o que foi feito em outro computador.
    setInterval(() => {
      const l = this.lanc;
      if (this.activeTab === 'lancamentos' && !document.hidden && !l.carregando && !l.enviando && !l.publicando) this.abrirMes(l.pasta, true);
    }, 15000);
    setInterval(() => {
      if (this.activeTab === 'pedidos' && !document.hidden && !this.pedidos.carregando) this.carregarPedidos(this.pedidos.pagina, true);
    }, 60000);
  },
  methods: {
    async init() {
      await Promise.all([
        this.loadTaxonomy('genero_musical'),
        this.loadTaxonomy('mes_de_lancamento'),
        this.loadStats()
      ]);
      if (this.activeTab === 'produtos') {
        this.loadProducts(this.paginaRota || 1);
        this.paginaRota = 0;
      }
    },
    aplicarRota() {
      const r = new URLSearchParams(location.search);
      const tela = ['lancamentos', 'pedidos', 'demos', 'fotos', 'emails'].includes(r.get('tela')) ? r.get('tela') : 'produtos';
      const ver = r.get('ver') || '';
      const listaAntes = this.listaProdutos;
      const outraTela = this.activeTab !== tela;
      this.paginaRota = Math.max(1, parseInt(r.get('pagina'), 10) || 1);
      this.limit = [10, 50, 100].includes(Number(r.get('limite'))) ? Number(r.get('limite')) : 20;
      this.ordem = ['nome', 'menor', 'maior'].includes(r.get('ordem')) ? r.get('ordem') : '';
      this.activeTab = tela;
      if (tela === 'lancamentos') {
        const mes = /^\d{6}$/.test(r.get('mes')) ? r.get('mes') : '';
        if (!outraTela && mes !== this.lanc.pasta) this.abrirMes(mes); // vindo de outra tela, o watch abre
        this.lanc.pasta = mes;
        this.lanc.filtro = ['todas', 'pendentes', 'prontas', 'loja'].includes(ver) ? ver : '';
      } else if (tela === 'pedidos') {
        this.pedidos.filtro = ['aguardando', 'pagos', 'cancelados'].includes(ver) ? ver : '';
        this.pedidos.pagina = this.paginaRota;
        if (!outraTela) this.carregarPedidos(this.paginaRota); // vindo de outra tela, o watch carrega
        this.paginaRota = 0;
      } else if (tela === 'demos') {
        if (['pairs', 'orphans', 'fixable', 'missing'].includes(ver)) this.demoSecao = ver;
      } else if (tela === 'emails') {
        if (!this.emails.itens.length) this.emailRota = ver;
        else if (ver && ver !== this.emails.aberto && !this.trocarEmail(ver)) this.$nextTick(() => history.pushState(null, '', '?' + this.rota));
      } else if (tela === 'fotos') {
        this.fotosBusca = r.get('busca') || '';
        this.debouncedFotos();
      } else {
        Object.keys(this.filters).forEach(k => { this.filters[k] = r.get(k) || (k === 'filtro_demo' ? 'all' : ''); });
        this.filtroArtista.artista_busca = r.get('artista') || '';
        this.filtrosCarregados = JSON.stringify(this.filters);
      }
      // Mesma lista com outra página ou filtro: o watch não percebe.
      if (this.pronto && this.listaProdutos && this.listaProdutos === listaAntes) {
        this.loadProducts(this.paginaRota);
        this.paginaRota = 0;
      }
      this.pronto = true;
    },
    async callApi(action, extra = {}) {
      const formData = new FormData();
      formData.append('action', action);
      formData.append('_wpnonce', nonce);
      Object.keys(extra).forEach(k => formData.append(k, extra[k]));
      const response = await fetch(ajaxUrl, { method: 'POST', body: formData });
      if (response.status === 400 || response.status === 403) throw new Error('Sua sessão expirou. Recarregue a página.');
      return response.json();
    },
    async carregarPedidos(pagina, silencioso = false) {
      const ped = this.pedidos;
      const pedido = this.pedidoPedidos = (this.pedidoPedidos || 0) + 1;
      ped.pagina = pagina;
      if (!silencioso) ped.carregando = true;
      try {
        const res = await this.callApi('cm_admin_pedidos', { pagina, filtro: ped.filtro, busca: ped.busca });
        if (pedido !== this.pedidoPedidos) return; // já pediu outra lista
        if (!res || !res.success) throw new Error((res && res.data) || 'Não foi possível carregar os pedidos.');
        Object.assign(ped, res.data, { erro: '' });
      } catch (e) {
        if (pedido === this.pedidoPedidos) ped.erro = e instanceof TypeError || e instanceof SyntaxError ? 'Sem conexão com o servidor.' : e.message;
      } finally {
        if (pedido === this.pedidoPedidos) ped.carregando = false;
      }
    },
    filtrarPedidos(filtro) {
      Object.assign(this.pedidos, { filtro, itens: [] });
      this.carregarPedidos(1);
    },
    async chamarEmails(acao, extra) {
      try {
        const res = await this.callApi(acao, extra);
        if (!res || !res.success) throw new Error((res && res.data) || 'Não deu certo. Tente de novo.');
        return res.data || {};
      } catch (e) {
        throw e instanceof TypeError || e instanceof SyntaxError ? new Error('Sem conexão com o servidor.') : e;
      }
    },
    async carregarEmails() {
      this.emails.erro = '';
      try {
        const d = await this.chamarEmails('cm_admin_emails');
        Object.assign(this.emails, { teste: d.teste, aparencia: d.aparencia, itens: d.itens.map(e => ({ ...e, salvando: false })) });
        this.abrirEmail(this.emailRota || d.itens[0].id);
      } catch (e) {
        this.emails.erro = e.message;
      }
    },
    trocarEmail(id) {
      if (id === this.emails.aberto) return true;
      if (this.emailMudou && !confirm('As mudanças deste e-mail não foram salvas. Sair mesmo assim?')) return false;
      this.abrirEmail(id);
      // Em tela estreita a edição fica abaixo da lista.
      if (innerWidth < 850) this.$nextTick(() => document.querySelector('.emails-form').scrollIntoView());
      return true;
    },
    abrirEmail(id) {
      const em = this.emails;
      const item = em.itens.find(e => e.id === id) || (id === 'aparencia' ? null : em.itens[0]);
      em.rascunho = item ? { assunto: item.assunto, titulo: item.titulo, mensagem: item.mensagem } : { ...em.aparencia, arquivo: null };
      em.original = JSON.stringify(em.rascunho);
      em.aberto = item ? item.id : id;
      this.$nextTick(() => { if (this.$refs.mensagem) this.$refs.mensagem.innerHTML = em.rascunho.mensagem; });
    },
    dadosEmail() {
      const { arquivo, logo, ...campos } = this.emails.rascunho;
      return { id: this.emails.aberto, ...campos };
    },
    async montarPrevia() {
      const em = this.emails;
      const pedido = this.pedidoPrevia = (this.pedidoPrevia || 0) + 1;
      em.montando = true;
      try {
        const d = await this.chamarEmails('cm_admin_email_previa', this.dadosEmail());
        if (pedido === this.pedidoPrevia) Object.assign(em, { assunto: d.assunto, html: d.html, erroPrevia: '' });
      } catch (e) {
        if (pedido === this.pedidoPrevia) em.erroPrevia = e.message;
      } finally {
        if (pedido === this.pedidoPrevia) em.montando = false;
      }
    },
    async salvarEmail() {
      const em = this.emails;
      const { aberto, rascunho } = em;
      const enviado = JSON.stringify(rascunho);
      em.salvando = true;
      try {
        const d = await this.chamarEmails('cm_admin_email_salvar', { ...this.dadosEmail(), ...(rascunho.arquivo ? { logo: rascunho.arquivo } : {}) });
        const salvo = JSON.parse(enviado);
        if (aberto === 'aparencia') {
          em.aparencia = { topo: salvo.topo, destaque: salvo.destaque, rodape: salvo.rodape, logo: d.logo };
          if (em.aberto === aberto) this.abrirEmail(aberto);
        } else {
          Object.assign(em.itens.find(e => e.id === aberto), salvo);
          if (em.aberto === aberto) em.original = enviado; // o que foi digitado durante o envio continua por salvar
        }
        this.showToast('Salvo. Já vale para os próximos e-mails.');
      } catch (e) {
        this.showToast(e.message, 'error');
      } finally {
        em.salvando = false;
      }
    },
    async alternarEmail(item) {
      if (item.ligado && !confirm('Parar de enviar "' + item.nome + '"?')) return;
      item.salvando = true;
      try {
        await this.chamarEmails('cm_admin_email_salvar', { id: item.id, ligado: item.ligado ? '0' : '1' });
        item.ligado = !item.ligado;
        this.showToast(item.nome + (item.ligado ? ': ligado' : ': desligado'));
      } catch (e) {
        this.showToast(e.message, 'error');
      } finally {
        item.salvando = false;
      }
    },
    async testarEmail() {
      const em = this.emails;
      if (em.testando) return;
      em.testando = true;
      try {
        await this.chamarEmails('cm_admin_email_teste', { ...this.dadosEmail(), para: em.teste });
        this.showToast('Teste enviado para ' + em.teste + (em.rascunho.arquivo ? '. A logo nova só entra depois de salvar.' : ''));
      } catch (e) {
        this.showToast(e.message, 'error');
      } finally {
        em.testando = false;
      }
    },
    escolherLogo(evento) {
      const arquivo = evento.target.files[0];
      evento.target.value = '';
      if (!arquivo) return;
      if (!/^image\/(png|jpeg)$/.test(arquivo.type) || arquivo.size > 1048576) return this.showToast('Use uma imagem PNG ou JPG de até 1 MB.', 'error');
      const leitor = new FileReader();
      leitor.onload = () => { if (this.emails.aberto === 'aparencia') this.emails.rascunho = { ...this.emails.rascunho, logo: leitor.result, arquivo }; };
      leitor.readAsDataURL(arquivo);
    },
    formatar(comando) {
      let valor = null;
      if (comando === 'createLink') {
        if (!String(getSelection()) || !this.$refs.mensagem.contains(getSelection().anchorNode)) return this.showToast('Selecione antes o texto que vai virar link.', 'error');
        valor = (prompt('Endereço do link:', 'https://') || '').trim();
        if (!/^(https?:\/\/.|mailto:.|tel:.)/i.test(valor)) return;
      }
      this.$refs.mensagem.focus();
      document.execCommand('defaultParagraphSeparator', false, 'p');
      document.execCommand(comando, false, valor);
    },
    colarTexto(evento) {
      document.execCommand('insertText', false, evento.clipboardData.getData('text/plain'));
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
      const daLoja = this.telaLoja;
      const pedido = this.pedidoProdutos = (this.pedidoProdutos || 0) + 1;
      this.currentPage = page;
      if (daLoja && !this.mesAberto.termo) {
        this.products = [];
        return;
      }
      this.isLoading = true;
      if (!daLoja) {
        this.paginaProdutos = page;
        this.filtrosCarregados = JSON.stringify(this.filters);
      }
      const params = {
        page: this.currentPage,
        limit: this.limit,
        ordem: this.ordem,
        ...(daLoja ? { filtro_mes: this.mesAberto.termo, filtro_demo: 'all' } : this.filters)
      };
      const data = await this.callApi('pa_admin_list_products', params);
      if (pedido !== this.pedidoProdutos) return; // já pediu outra lista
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
      if (!daLoja && this.precos.aberto) this.contarPrecos();
      if (!daLoja && this.generos.aberto) this.contarGeneros();
      if (!daLoja) this.nomes.previa = null; // a prévia era da lista anterior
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
      else if (field === 'publicada') value = Number(p.publicada);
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
      } else if (field === 'rlm') {
        p.rlm = row.rlm;
      } else if (field === '_regular_price') {
        p.preco = row.preco; // com os centavos: 33 vira 33.00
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
    async alternarPublicada(p) {
      p.publicada = !p.publicada;
      if (!(await this.saveProduct(p, 'publicada'))) {
        p.publicada = !p.publicada;
        return;
      }
      this.showToast(p.publicada ? 'Publicada na loja' : 'Tirada da loja', 'success');
      if (this.telaLoja) this.mesAberto.lancadas += p.publicada ? 1 : -1;
      this.loadStats();
    },
    filtrarPorArtista(artista) {
      this.filtroArtista.artista_busca = artista ? artista.name : '';
      this.filtroArtista.artista_opcoes = [];
      this.filters.filtro_artista = artista ? artista.id : '';
    },
    ordenar(ordem) {
      this.ordem = ordem;
      this.loadProducts(1);
    },
    abrirPrecos() {
      this.precos.aberto = !this.precos.aberto;
      this.nomes.aberto = false;
      this.generos.aberto = false;
      if (this.precos.aberto) this.contarPrecos();
    },
    async contarPrecos() {
      const vez = this.vezPrecos = (this.vezPrecos || 0) + 1;
      this.precos.itens = [];
      try {
        const d = await this.chamarEmails('cm_admin_precos', { ...this.filters, fazer: 'contar' });
        if (vez !== this.vezPrecos) return; // a lista já mudou
        Object.assign(this.precos, d);
        if (!d.itens.some(i => i.valor === this.precos.de)) this.precos.de = '';
      } catch (e) {
        if (vez === this.vezPrecos) this.showToast(e.message, 'error');
      }
    },
    trocarPrecos() {
      const { de, para } = this.precos;
      const quais = this.temFiltro ? 'da lista filtrada' : 'DA LOJA INTEIRA (nenhum filtro escolhido)';
      if (!confirm('Trocar o preço de ' + this.num(this.precoAlvo) + (this.precoAlvo === 1 ? ' música ' : ' músicas ') + quais + (de ? ', de R$' + de : ', de qualquer preço,') + ' para R$' + Number(para).toFixed(2) + '?')) return;
      this.gravarPrecos({ ...this.filters, fazer: 'trocar', de, para, esperado: this.precoAlvo }, 'com o preço novo');
    },
    desfazerPrecos() {
      const u = this.precos.ultimo;
      if (!confirm('Devolver o preço antigo das ' + this.num(u.total) + ' músicas trocadas em ' + u.quando + '?')) return;
      this.gravarPrecos({ fazer: 'desfazer', lote: u.lote }, 'com o preço antigo de volta');
    },
    async gravarPrecos(dados, feito) {
      this.precos.ocupado = true;
      try {
        const { total } = await this.chamarEmails('cm_admin_precos', dados);
        this.precos.para = '';
        this.showToast(this.num(total) + (total === 1 ? ' música ' : ' músicas ') + feito);
      } catch (e) {
        this.showToast(e.message, 'error');
      } finally {
        this.precos.ocupado = false;
        this.loadProducts(this.currentPage);
      }
    },
    async abrirNomes() {
      this.nomes.aberto = !this.nomes.aberto;
      this.precos.aberto = false;
      this.generos.aberto = false;
      if (!this.nomes.aberto) return;
      try {
        this.nomes.ultimo = (await this.chamarEmails('cm_admin_nomes', { fazer: 'ultimo' })).ultimo;
      } catch (e) {
        this.showToast(e.message, 'error');
      }
    },
    async verNomes() {
      const nom = this.nomes;
      const pedido = JSON.stringify([nom.de, nom.para, this.filters]);
      nom.ocupado = true;
      try {
        const d = await this.chamarEmails('cm_admin_nomes', { ...this.filters, fazer: 'previa', de: nom.de, para: nom.para });
        // Se o texto ou o filtro mudou enquanto carregava, a resposta já não serve.
        if (pedido === JSON.stringify([nom.de, nom.para, this.filters])) nom.previa = d;
      } catch (e) {
        this.showToast(e.message, 'error');
      } finally {
        nom.ocupado = false;
      }
    },
    trocarNomes() {
      const { de, para, previa } = this.nomes;
      if (!confirm('Trocar "' + de + '" por ' + (para ? '"' + para + '"' : 'nada') + ' no nome de ' + this.num(previa.total) + (previa.total === 1 ? ' música?' : ' músicas?'))) return;
      this.gravarNomes({ ...this.filters, fazer: 'trocar', de, para, assinatura: previa.assinatura }, 'com o nome novo');
    },
    desfazerNomes() {
      const u = this.nomes.ultimo;
      if (!confirm('Devolver o nome antigo das ' + this.num(u.total) + ' músicas? As que foram renomeadas depois ficam como estão.')) return;
      this.gravarNomes({ fazer: 'desfazer', lote: u.lote }, 'com o nome antigo de volta');
    },
    async gravarNomes(dados, feito) {
      this.nomes.ocupado = true;
      try {
        const { total } = await this.chamarEmails('cm_admin_nomes', dados);
        this.showToast(this.num(total) + (total === 1 ? ' música ' : ' músicas ') + feito);
        this.nomes.ultimo = (await this.chamarEmails('cm_admin_nomes', { fazer: 'ultimo' })).ultimo;
      } catch (e) {
        this.showToast(e.message, 'error');
      } finally {
        this.nomes.ocupado = false;
        this.nomes.previa = null;
        this.loadProducts(this.currentPage);
      }
    },
    abrirGeneros() {
      this.generos.aberto = !this.generos.aberto;
      this.precos.aberto = false;
      this.nomes.aberto = false;
      if (this.generos.aberto) this.contarGeneros();
    },
    async contarGeneros() {
      const gen = this.generos;
      const vez = this.vezGeneros = (this.vezGeneros || 0) + 1;
      const artista = this.filters.filtro_artista;
      // Mudar de página ou filtro não desfaz o que a pessoa marcou para o mesmo artista.
      const marcas = new Map(gen.artista === artista ? gen.itens.map(g => [g.id, g.marcado]) : []);
      if (gen.artista !== artista) Object.assign(gen, { artista, itens: [], para: '' });
      try {
        const d = await this.chamarEmails('cm_admin_generos', { ...this.filters, fazer: 'contar' });
        if (vez !== this.vezGeneros) return; // a lista já mudou
        gen.ultimo = d.ultimo;
        gen.itens = d.itens.map(g => ({ ...g, marcado: marcas.get(g.id) ?? g.marcado }));
      } catch (e) {
        if (vez === this.vezGeneros) this.showToast(e.message, 'error');
      }
    },
    trocarGeneros() {
      const { para } = this.generos;
      const novo = this.taxonomies.genero_musical.find(t => t.id === para).name;
      const lista = this.generosDe.map(g => '• ' + g.nome + ': ' + this.num(g.total)).join('\n');
      if (!confirm('Passar para ' + novo + ' estas músicas de ' + this.filtroArtista.artista_busca + '?\n\n' + lista)) return;
      this.gravarGeneros({ ...this.filters, fazer: 'trocar', de: this.generosDe.map(g => g.id).join(','), para, esperado: this.generoAlvo }, 'no gênero ' + novo);
    },
    desfazerGeneros() {
      const u = this.generos.ultimo;
      if (!confirm('Devolver o gênero antigo das ' + this.num(u.total) + ' músicas de ' + u.artista + '? As que foram ajustadas depois ficam como estão.')) return;
      this.gravarGeneros({ fazer: 'desfazer', lote: u.lote }, 'com o gênero antigo de volta');
    },
    async gravarGeneros(dados, feito) {
      this.generos.ocupado = true;
      try {
        const { total } = await this.chamarEmails('cm_admin_generos', dados);
        this.generos.artista = ''; // conta e marca tudo de novo
        this.showToast(this.num(total) + (total === 1 ? ' música ' : ' músicas ') + feito);
      } catch (e) {
        this.showToast(e.message, 'error');
      } finally {
        this.generos.ocupado = false;
        this.loadProducts(this.currentPage);
      }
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
          orphan.artist_opcoes = data.data;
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
        if (!this.taxonomies.mes_de_lancamento.length) await this.loadTaxonomy('mes_de_lancamento');
        const hoje = new Date();
        const siglaHoje = ['JAN', 'FEV', 'MAR', 'ABR', 'MAI', 'JUN', 'JUL', 'AGO', 'SET', 'OUT', 'NOV', 'DEZ'][hoje.getMonth()] + ' ' + hoje.getFullYear();
        const mesAtual = (this.allAvailableMonths.find(m => m.label.replace(' (novo)', '').toUpperCase().trim() === siglaHoje) || { value: '' }).value;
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
              } else {
                o.mes_id = mesAtual;
              }

              o.publicado = true;
              o.price = '20.00';
              o.isCreating = false;
            });
            // Só ao carregar: assim a linha não muda de lugar enquanto se edita o nome.
            const { compare } = new Intl.Collator('pt-BR', { sensitivity: 'base', numeric: true });
            audit.orphans.sort((a, b) => compare(a.deduced_artist || '', b.deduced_artist || '') || compare(a.deduced_title || '', b.deduced_title || ''));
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
    /* ---------- Lançamentos do mês ---------- */

    async abrirMes(pasta, silencioso = false) {
      const lanc = this.lanc;
      if (!silencioso) lanc.carregando = true;
      if (pasta !== lanc.pasta) Object.assign(lanc, { itens: [], filtro: '' });
      lanc.pasta = pasta;
      const versao = this.versaoLanc;
      try {
        const res = await this.callApi('cm_admin_lancamentos', { pasta });
        if (lanc.pasta !== pasta || (silencioso && versao !== this.versaoLanc)) return; // mudou enquanto carregava
        if (!res || !res.success) throw new Error((res && res.data) || 'Erro ao carregar o mês');
        const antes = new Map(lanc.itens.map(o => [o.path, o]));
        const linha = document.activeElement.closest('[data-demo]');
        lanc.itens = res.data.itens.map(novo => {
          const o = antes.get(novo.path);
          if (!o) return { ...novo, artist_opcoes: [], isCreating: false };
          // A linha em que a pessoa está digitando não muda sozinha.
          if (!linha || linha.dataset.demo !== o.path) Object.assign(o, novo);
          return o;
        });
        lanc.meses = res.data.meses;
        lanc.pasta = res.data.pasta;
        // Mês já encerrado abre direto no que está na loja.
        if (!lanc.filtro) lanc.filtro = !lanc.itens.length && this.mesAberto.lancadas ? 'loja' : 'todas';
        lanc.aviso = '';
      } catch (e) {
        lanc.aviso = e instanceof TypeError || e instanceof SyntaxError ? 'Sem conexão com o servidor. Tentando de novo.' : e.message;
      } finally {
        if (!silencioso) lanc.carregando = false;
      }
    },
    async salvarLanc(o, ...campos) {
      const extra = { path: o.path };
      campos.forEach(c => { extra[c] = c === 'pronta' ? Number(o.pronta) : o[c]; });
      this.versaoLanc = (this.versaoLanc || 0) + 1;
      try {
        const res = await this.callApi('cm_admin_salvar_lancamento', extra);
        if (!res || !res.success) throw new Error((res && res.data) || 'Não foi possível salvar');
        o.pronta = res.data.pronta;
        o.por = res.data.por;
        o.nome_final = res.data.nome_final;
        if (campos.includes('price')) o.price = Number(o.price).toFixed(2);
        return true;
      } catch (e) {
        this.showToast('Não salvou: ' + e.message, 'error');
        return false;
      } finally {
        this.versaoLanc++;
      }
    },
    escolherArtistaLanc(o, artista) {
      this.escolherArtistaOrphan(o, artista);
      return this.salvarLanc(o, 'artist_id');
    },
    limparArtistaLanc(o) {
      this.limparArtistaOrphan(o);
      this.salvarLanc(o, 'artist_id');
    },
    async marcarPronta(o) {
      o.pronta = !o.pronta;
      if (!(await this.salvarLanc(o, 'pronta'))) o.pronta = !o.pronta;
    },
    async marcarAjustadas() {
      const { lanc } = this;
      const fila = this.ajustadas.slice();
      const total = fila.length;
      if (lanc.marcando || !total || !confirm(`Marcar como prontas as ${total} música(s) que já foram ajustadas em ${this.mesAberto.nome}?\n\nNada vai para a loja ainda.`)) return;
      Object.assign(lanc, { marcando: true, feitos: 0, total });
      let falhas = 0;
      const marcar = async () => {
        while (fila.length && falhas < 3) {
          const o = fila.shift();
          await this.marcarPronta(o);
          if (o.pronta) lanc.feitos++;
          else falhas++;
        }
      };
      await Promise.all([marcar(), marcar(), marcar()]);
      lanc.marcando = false;
      this.showToast(`${lanc.feitos} de ${total} marcada(s) como pronta(s)`, falhas ? 'error' : 'success');
    },
    soltarLancamentos(event) {
      this.lanc.arrastando = false;
      this.enviarLancamentos([...event.dataTransfer.files]);
    },
    escolherLancamentos(event) {
      const arquivos = [...event.target.files];
      event.target.value = '';
      this.enviarLancamentos(arquivos);
    },
    async enviarLancamentos(arquivos) {
      const lanc = this.lanc;
      if (!arquivos.length || !this.mesAberto) return;
      if (lanc.enviando || lanc.publicando) {
        this.showToast('Espere terminar o que está em andamento e envie de novo.', 'error');
        return;
      }
      const pasta = lanc.pasta;
      lanc.falhas = arquivos.filter(a => !/\.mp3$/i.test(a.name)).map(a => ({ nome: a.name, motivo: 'Não é MP3.' }));
      const fila = arquivos.filter(a => /\.mp3$/i.test(a.name));
      const total = fila.length;
      if (!total) return;
      Object.assign(lanc, { enviando: true, feitos: 0, total, filtro: 'todas', busca: '' });
      let enviados = 0;
      let jaEstavam = 0;
      const enviar = async () => {
        while (fila.length) {
          const demo = fila.shift();
          try {
            const res = await this.callApi('cm_admin_enviar_lancamento', { pasta, demo });
            if (!res || !res.success) throw new Error((res && res.data) || 'Erro ao enviar.');
            if (res.data.ja_estava) jaEstavam++;
            else enviados++;
          } catch (e) {
            lanc.falhas.push({ nome: demo.name, motivo: e instanceof TypeError || e instanceof SyntaxError ? 'Falha na conexão. Envie de novo.' : e.message });
          }
          lanc.feitos++;
        }
      };
      await Promise.all([enviar(), enviar(), enviar()]);
      lanc.enviando = false;
      this.showToast(`${enviados} enviado(s)` + (jaEstavam ? `, ${jaEstavam} já estava(m) na pasta` : ''), lanc.falhas.length ? 'error' : 'success');
      await this.abrirMes(pasta);
    },
    sugerirArtista(o) {
      if (o.artist_id || o.artist_busca || !o.deduced_artist) return;
      o.artist_busca = o.deduced_artist;
      this.buscarArtistaOrphan(o);
    },
    async criarArtista(o) {
      const nome = (o.artist_busca || o.deduced_artist).toUpperCase();
      o.isCreating = true;
      try {
        const busca = await this.callApi('pa_admin_buscar_artistas', { termo: nome });
        const parecidos = ((busca && busca.data) || []).slice(0, 6).map(a => '• ' + a.name).join('\n');
        if (!confirm(`Cadastrar o artista novo "${nome}"?` + (parecidos ? `\n\nJá existem:\n${parecidos}` : ''))) return;
        const res = await this.callApi('cm_admin_criar_artista', { nome });
        if (!res || !res.success) throw new Error((res && res.data) || 'Erro ao cadastrar o artista');
        // Vale também para as outras músicas dele na lista.
        this.lanc.itens.filter(i => i === o || (!i.artist_id && i.deduced_artist === o.deduced_artist)).forEach(i => this.escolherArtistaLanc(i, res.data));
      } catch (e) {
        this.showToast(e.message, 'error');
      } finally {
        o.isCreating = false;
      }
    },
    async publicarProntas() {
      const { lanc, mesAberto } = this;
      const fila = this.prontas.slice();
      if (lanc.publicando || !fila.length) return;
      const hoje = new Date();
      const futuro = Number(lanc.pasta.slice(2) + lanc.pasta.slice(0, 2)) > hoje.getFullYear() * 100 + hoje.getMonth() + 1;
      if (!confirm(`Colocar ${fila.length} música(s) de ${mesAberto.nome} na loja agora?`
        + (futuro ? `\n\nAtenção: ${mesAberto.nome} ainda não começou.` : ''))) return;
      Object.assign(lanc, { publicando: true, feitos: 0, total: fila.length, falhas: [] });
      for (const o of fila) {
        o.isCreating = true;
        try {
          const res = await this.callApi('cm_admin_publicar_lancamento', { path: o.path });
          if (!res || !res.success) throw new Error((res && res.data) || 'Erro ao publicar.');
          this.tirarDaLista(o);
          mesAberto.lancadas++;
        } catch (e) {
          lanc.falhas.push({ nome: o.filename, motivo: e instanceof TypeError || e instanceof SyntaxError ? 'Falha na conexão.' : e.message });
          if (lanc.falhas.length >= 3) break;
        } finally {
          o.isCreating = false;
        }
        lanc.feitos++;
      }
      const ok = fila.filter(o => !lanc.itens.includes(o)).length;
      lanc.publicando = false;
      this.showToast(`${ok} publicada(s) na loja`, lanc.falhas.length ? 'error' : 'success');
      this.loadTaxonomy('mes_de_lancamento');
      this.loadStats();
      this.abrirMes(lanc.pasta);
    },
    async excluirLancamento(o) {
      if (!confirm(`Tirar "${o.filename}" deste mês?\n\nO MP3 vai para a cópia de segurança.`)) return;
      o.isCreating = true;
      try {
        const res = await this.callApi('cm_admin_excluir_demo', { path: o.path });
        if (!res || !res.success) throw new Error((res && res.data) || 'Erro ao excluir');
        this.tirarDaLista(o);
        this.showToast('Tirada da lista: ' + o.filename);
      } catch (e) {
        this.showToast(e.message, 'error');
      } finally {
        o.isCreating = false;
      }
    },
    tirarDaLista(o) {
      this.lanc.itens = this.lanc.itens.filter(i => i !== o);
      this.mesAberto.pendentes--;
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
      item.isFixing = true;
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
        item.isFixing = false;
      }
    },
    async createProductFromOrphan(orphan) {
      if (!orphan.deduced_title || !orphan.deduced_title.trim()) {
        alert('Por favor, informe o título da música.');
        return;
      }
      orphan.isCreating = true;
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
        orphan.isCreating = false;
      }
    },
    async excluirDemo(orphan) {
      if (!confirm(`Excluir "${orphan.filename}"?\n\nO mp3 será apagado da pasta sem_cadastro e não dá para desfazer.`)) return;
      orphan.isCreating = true;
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
        orphan.isCreating = false;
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

      item.isUploading = true;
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
        item.isUploading = false;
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
// Os espaços entre botões e ícones escritos no PHP fazem parte do visual.
painel.config.compilerOptions.whitespace = 'preserve';
painel.mount('#app');
