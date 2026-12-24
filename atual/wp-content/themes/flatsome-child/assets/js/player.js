/**
 * Player de demonstrações: barra fixa (no celular abre em tela cheia), fila
 * de reprodução e mini-player do produto.
 */
(() => {
  'use strict';

  const el = (id) => document.getElementById(id);
  const audio = el('cm-audio-element');
  const barra = el('cm-global-player');
  if (!audio || !barra) return;

  const titulo = el('cm-player-title');
  const artista = el('cm-player-artist');
  const capa = el('cm-player-thumb-img');
  const semCapa = el('cm-player-thumb-placeholder');
  const comprar = el('cm-player-buy-link');
  const iconePlay = el('cm-main-play-icon');
  const gaveta = el('cm-playlist-drawer');
  const itensFila = el('cm-playlist-items');
  const seloFila = el('cm-playlist-badge');
  const progresso = el('cm-progress-bar');
  const trilho = el('cm-progress-container');
  const dica = el('cm-progress-dica');
  const volume = el('cm-volume-slider');
  const repetir = el('cm-btn-repetir');
  const mudo = el('cm-btn-mudo');
  const celular = matchMedia('(max-width: 960px)');

  const CHAVE_VOLUME = 'cm-player-volume';
  const CHAVE_ESTADO = 'cm-player-state';

  let fila = [];
  let posicao = -1;
  let faixa = null;
  let arrastandoTempo = false;

  /* ---------- Faixas ---------- */

  // Todo cartão e o botão da página do produto trazem os dados em data-*.
  function lerFaixa(origem) {
    const dados = origem.dataset;
    const produto = origem.closest('.cm-product-player-box');
    const preco = produto ? document.querySelector('.cm-buy-price') : origem.querySelector('.cm-musica-preco');
    return {
      audio: dados.audio || '',
      titulo: dados.title || 'Música sem título',
      artista: dados.artist || 'Central MIDI',
      id: dados.id || '',
      capa: origem.querySelector('.cm-musica-capa img')?.src || '',
      url: dados.url || (produto ? location.pathname : ''),
      // Em promoção o último valor é o que vale.
      preco: [...(preco?.querySelectorAll('.amount') || [])].at(-1)?.textContent.trim() || '',
      card: produto || origem,
    };
  }

  function formatarTempo(segundos) {
    if (!Number.isFinite(segundos) || segundos < 0) return '00:00';
    const doisDigitos = (n) => String(Math.floor(n)).padStart(2, '0');
    return `${doisDigitos(segundos / 60)}:${doisDigitos(segundos % 60)}`;
  }

  /* ---------- Tela ---------- */

  function marcarCartao(card, tocando) {
    if (!card) return;
    card.classList.toggle('playing', tocando);

    const rotulo = tocando ? 'Pausar Demonstração' : 'Ouvir Demo';
    card.querySelectorAll('.cm-play-trigger').forEach((botao) => {
      botao.classList.toggle('playing', tocando);
      botao.title = rotulo;
      botao.setAttribute('aria-label', rotulo);
      const texto = botao.querySelector('.cm-play-text-base');
      if (texto) texto.textContent = tocando ? 'Pausar' : 'Ouvir';
    });

    const status = card.querySelector('.cm-track-status-text');
    if (status) status.textContent = tocando ? 'Tocando a demonstração' : 'Ouvir a demonstração';
  }

  function mostrarTocando(tocando) {
    iconePlay.className = tocando ? 'ri-pause-fill' : 'ri-play-fill';
    barra.classList.toggle('is-tocando', tocando);
    marcarCartao(faixa?.card, tocando);
  }

  function mostrarTempo() {
    const { currentTime, duration } = audio;
    const temDuracao = Number.isFinite(duration) && duration > 0;
    const atual = formatarTempo(currentTime);
    const total = formatarTempo(duration);
    const largura = `${temDuracao ? (currentTime / duration) * 100 : 0}%`;

    el('cm-duration-time').textContent = total;
    barra.style.setProperty('--cm-progresso', largura);
    if (!arrastandoTempo) {
      progresso.max = temDuracao ? duration : 0;
      progresso.value = currentTime;
      mostrarPosicao();
    }

    const card = faixa?.card;
    if (!card?.classList.contains('cm-product-player-box')) return;
    card.querySelector('.cm-product-player-cur').textContent = atual;
    if (temDuracao) card.querySelector('.cm-product-player-dur').textContent = total;
    card.querySelector('.cm-product-progress-fill').style.width = largura;

    const slider = card.querySelector('.cm-product-progress-wrap');
    slider.setAttribute('aria-valuemin', '0');
    slider.setAttribute('aria-valuemax', String(temDuracao ? Math.round(duration) : 0));
    slider.setAttribute('aria-valuenow', String(Math.round(currentTime)));
    slider.setAttribute('aria-valuetext', `${atual} de ${total}`);
  }

  function mostrarPosicao() {
    const segundos = progresso.valueAsNumber;
    const atual = formatarTempo(segundos);
    el('cm-current-time').textContent = atual;
    trilho.style.setProperty('--cm-valor', `${(segundos / (Number(progresso.max) || 1)) * 100}%`);
    progresso.setAttribute('aria-valuetext', `${atual} de ${formatarTempo(audio.duration)}`);
  }

  // No celular só baixa a demo para desenhar quando a tela cheia mostra a linha do tempo.
  async function mostrarOnda() {
    const url = faixa?.audio;
    if (trilho.dataset.onda === url) return;
    delete trilho.dataset.onda;
    if (!url || navigator.connection?.saveData || (celular.matches && !barra.classList.contains('is-cheio'))) return;
    const onda = await window.cmidiOnda(url);
    if (!onda || url !== faixa?.audio) return;
    trilho.querySelectorAll('.cm-onda path').forEach((linha) => linha.setAttribute('d', onda));
    trilho.dataset.onda = url;
  }

  // Na página da música que está no player, a compra já fica à vista na barra.
  function marcarPaginaDaFaixa() {
    document.body.classList.toggle('cm-player-desta-musica', !!faixa?.card?.matches('.cm-product-player-box'));
  }

  function mostrarFaixa() {
    marcarPaginaDaFaixa();
    mostrarOnda();
    titulo.textContent = faixa.titulo;
    titulo.title = faixa.titulo;
    if (faixa.url) titulo.href = faixa.url;
    else titulo.removeAttribute('href');
    el('cm-player-price').textContent = faixa.preco || '';
    artista.textContent = faixa.artista;
    if (faixa.capa) capa.src = faixa.capa;
    capa.style.display = faixa.capa ? 'block' : 'none';
    semCapa.style.display = faixa.capa ? 'none' : 'flex';

    comprar.hidden = !faixa.id;
    comprar.dataset.product_id = faixa.id;
    window.cmidiCarrinho?.atualizar(comprar);

    barra.classList.remove('hidden');
    document.body.classList.add('cm-player-active');
    informarSistema();
  }

  function mostrarFila() {
    el('cm-playlist-count').textContent = fila.length;
    seloFila.textContent = fila.length;
    seloFila.hidden = !fila.length;

    itensFila.replaceChildren(...fila.map((item, indice) => {
      const linha = document.createElement('div');
      linha.className = 'cm-playlist-item';
      linha.classList.toggle('active', indice === posicao);
      linha.dataset.indice = indice;
      linha.innerHTML = `
        <span class="cm-playlist-item-idx">${indice + 1}</span>
        <button type="button" class="cm-playlist-item-info">
          <span class="cm-playlist-item-title"></span>
          <span class="cm-playlist-item-artist"></span>
        </button>
        <a class="cm-player-buy add_to_cart_button ajax_add_to_cart" title="Comprar" data-com-icone><i class="ri-shopping-cart-line"></i> <span>Comprar</span></a>
        <button type="button" class="cm-player-btn cm-playlist-remover" title="Tirar da fila" aria-label="Tirar da fila"><i class="ri-close-line"></i></button>`;
      const comprarItem = linha.querySelector('.cm-player-buy');
      comprarItem.hidden = !item.id;
      comprarItem.dataset.product_id = item.id;
      window.cmidiCarrinho?.atualizar(comprarItem);
      linha.querySelector('.cm-playlist-item-title').textContent = item.titulo;
      linha.querySelector('.cm-playlist-item-artist').textContent = item.artista;
      return linha;
    }));
  }

  function mostrarGaveta(aberta) {
    gaveta.classList.toggle('is-open', aberta);
    gaveta.style.display = aberta ? 'flex' : 'none';
    el('cm-btn-toggle-playlist').setAttribute('aria-expanded', aberta);
    if (!aberta) return;
    mostrarFila();
    itensFila.querySelector('.active')?.scrollIntoView({ block: 'nearest' });
  }

  // Tela cheia do celular.
  function mostrarCheio(cheio) {
    if (barra.classList.contains('is-cheio') === cheio) return;
    barra.classList.toggle('is-cheio', cheio);
    document.documentElement.classList.toggle('cm-player-aberto', cheio);
    if (cheio) mostrarOnda();
    else mostrarGaveta(false);
    el(cheio ? 'cm-btn-reduzir' : 'cm-player-cover').focus({ preventScroll: true });
  }

  function mostrarVolume() {
    const valor = audio.muted ? 0 : audio.volume;
    const nivel = valor === 0 ? 'mute' : valor < 0.5 ? 'down' : 'up';
    el('cm-volume-icon').className = `ri-volume-${nivel}-line`;
    mudo.setAttribute('aria-pressed', audio.muted);
    volume.value = valor;
    volume.style.setProperty('--cm-valor', `${valor * 100}%`);
  }

  function avisar(mensagem, tipo = 'info') {
    el('cmidi-toast')?.remove();
    const aviso = document.createElement('div');
    aviso.id = 'cmidi-toast';
    aviso.className = `cmidi-toast ${tipo}`;
    aviso.setAttribute('role', 'status');
    const texto = document.createElement('span');
    texto.textContent = mensagem;
    aviso.append(texto);
    document.body.append(aviso);

    setTimeout(() => aviso.classList.add('show'), 10);
    setTimeout(() => {
      aviso.classList.remove('show');
      setTimeout(() => aviso.remove(), 300);
    }, 3200);
  }

  // Tela de bloqueio do celular e teclas de mídia do teclado.
  function informarSistema() {
    if (!('mediaSession' in navigator)) return;
    navigator.mediaSession.metadata = new MediaMetadata({
      title: faixa.titulo,
      artist: faixa.artista,
      album: 'Central MIDI',
      artwork: faixa.capa ? [{ src: faixa.capa }] : [],
    });
  }

  /* ---------- Reprodução ---------- */

  function tocarAudio() {
    audio.play().catch((erro) => {
      // Trocar de faixa cancela o play anterior: não é falha.
      if (erro.name !== 'AbortError') mostrarTocando(false);
    });
  }

  function alternar() {
    if (!faixa) return;
    if (audio.paused) tocarAudio();
    else audio.pause();
  }

  function tocarDaFila(indice) {
    const nova = fila[indice];
    if (!nova) return;
    posicao = indice;

    if (faixa?.audio === nova.audio) {
      faixa = nova;
      if (audio.paused) tocarAudio();
    } else {
      marcarCartao(faixa?.card, false);
      faixa = nova;
      audio.src = nova.audio;
      mostrarFaixa();
      tocarAudio();
    }
    mostrarFila();
  }

  function tocarCartao(origem) {
    const nova = lerFaixa(origem);
    if (!nova.audio) {
      avisar('⚠️ Demonstração de áudio não disponível.', 'warning');
      return;
    }
    if (faixa?.audio === nova.audio) {
      // A faixa pode ter vindo de outra página, sem o cartão desta.
      faixa.card = nova.card;
      marcarPaginaDaFaixa();
      alternar();
      return;
    }
    const naFila = fila.findIndex((item) => item.audio === nova.audio);
    if (naFila === -1) fila = [nova];
    else fila[naFila].card = nova.card;
    tocarDaFila(Math.max(naFila, 0));
  }

  function tocarLista(botao) {
    const secao = botao.closest('.cm-month-section, .cm-archive-page, section') || document;
    const lista = [...secao.querySelectorAll('.cm-track-card')].map(lerFaixa).filter((item) => item.audio);
    if (!lista.length) {
      avisar('⚠️ Nenhuma demonstração encontrada nesta lista.', 'warning');
      return;
    }
    fila = lista;
    tocarDaFila(0);
    avisar(`🎵 Reproduzindo lista com ${lista.length} músicas`);
  }

  function mudarRepetir(ligado) {
    audio.loop = ligado;
    repetir.setAttribute('aria-pressed', ligado);
  }

  function parar() {
    audio.pause();
    audio.currentTime = 0;
    mostrarTempo();
  }

  function proxima() {
    if (posicao + 1 < fila.length) {
      tocarDaFila(posicao + 1);
    } else {
      parar();
      if (fila.length) avisar('■ Fim da playlist');
    }
  }

  function anterior() {
    if (audio.currentTime <= 3 && posicao > 0) {
      tocarDaFila(posicao - 1);
      return;
    }
    audio.currentTime = 0;
    if (faixa && audio.paused) tocarAudio();
  }

  function fechar() {
    parar();
    mostrarCheio(false);
    mostrarGaveta(false);
    // Sem isto, tocar a mesma música de novo daria som sem mostrar a barra.
    mostrarTocando(false);
    faixa = null;
    barra.classList.add('hidden');
    document.body.classList.remove('cm-player-active', 'cm-player-desta-musica');
  }

  function tirarDaFila(indice) {
    fila.splice(indice, 1);
    if (!fila.length) {
      fechar();
      return;
    }
    if (indice === posicao) {
      const tocava = !audio.paused;
      tocarDaFila(Math.min(indice, fila.length - 1));
      if (!tocava) audio.pause();
      return;
    }
    if (indice < posicao) posicao -= 1;
    mostrarFila();
  }

  function saltar(segundos) {
    if (Number.isFinite(audio.duration)) audio.currentTime = Math.min(audio.duration, Math.max(0, audio.currentTime + segundos));
  }

  function pularPara(evento, trilho) {
    if (!Number.isFinite(audio.duration)) return;
    const { left, width } = trilho.getBoundingClientRect();
    const ponto = Math.min(1, Math.max(0, (evento.clientX - left) / width));
    audio.currentTime = ponto * audio.duration;
  }

  /* ---------- Continuar na próxima página ---------- */

  function guardarEstado() {
    try {
      if (!faixa || barra.classList.contains('hidden')) {
        sessionStorage.removeItem(CHAVE_ESTADO);
        return;
      }
      // Guarda no máximo 200 faixas, sempre incluindo a atual.
      const inicio = Math.max(0, posicao - 100);
      sessionStorage.setItem(CHAVE_ESTADO, JSON.stringify({
        fila: fila.slice(inicio, inicio + 200).map((item) => ({ ...item, card: null })),
        posicao: posicao - inicio,
        tempo: audio.currentTime,
        tocando: !audio.paused,
        repetir: audio.loop,
      }));
    } catch { /* navegador sem armazenamento: só não continua a música */ }
  }

  function lerEstado() {
    try {
      const estado = JSON.parse(sessionStorage.getItem(CHAVE_ESTADO));
      return estado?.fila?.[estado.posicao] ? estado : null;
    } catch { return null; }
  }

  // As faixas da fila apontam para os cartões da página que está na tela.
  function religarCartoes() {
    const cartoes = new Map([...document.querySelectorAll('.cm-track-card[data-audio], .cm-faixa[data-audio], .cm-single-play-btn[data-audio]')]
      .map((origem) => [origem.dataset.audio, origem.closest('.cm-product-player-box') || origem]));
    fila.forEach((item) => { item.card = cartoes.get(item.audio) || null; });
  }

  function retomarEstado(estado) {
    fila = estado.fila;
    mudarRepetir(!!estado.repetir);
    religarCartoes();
    tocarDaFila(estado.posicao);
    audio.currentTime = estado.tempo || 0;
    // Se o navegador não deixar tocar sozinho, a faixa fica pausada no mesmo ponto.
    if (!estado.tocando) audio.pause();
  }

  /* ---------- Eventos ---------- */

  document.addEventListener('click', (evento) => {
    const play = evento.target.closest('.cm-play-trigger');
    if (play) {
      evento.preventDefault();
      tocarCartao(play.dataset.audio ? play : play.closest('[data-audio]') || play);
      return;
    }
    const lista = evento.target.closest('.cm-play-monthly-playlist');
    if (lista) {
      evento.preventDefault();
      tocarLista(lista);
    }
  });

  itensFila.addEventListener('click', (evento) => {
    const linha = evento.target.closest('.cm-playlist-item');
    if (!linha) return;
    const indice = Number(linha.dataset.indice);
    if (evento.target.closest('.cm-playlist-remover')) tirarDaFila(indice);
    else if (evento.target.closest('.cm-player-buy')) return; // o WooCommerce cuida da compra
    else if (indice === posicao) alternar();
    else tocarDaFila(indice);
  });

  el('cm-btn-main-play').addEventListener('click', alternar);
  el('cm-btn-stop').addEventListener('click', parar);
  el('cm-btn-next').addEventListener('click', proxima);
  el('cm-btn-prev').addEventListener('click', anterior);
  el('cm-btn-close-player').addEventListener('click', fechar);
  el('cm-btn-toggle-playlist').addEventListener('click', () => mostrarGaveta(!gaveta.classList.contains('is-open')));
  el('cm-btn-close-playlist').addEventListener('click', () => mostrarGaveta(false));
  el('cm-btn-reduzir').addEventListener('click', () => mostrarCheio(false));
  repetir.addEventListener('click', () => mudarRepetir(!audio.loop));
  mudo.addEventListener('click', () => {
    audio.muted = !audio.muted;
    // Volume já estava em zero: tirar do mudo precisa dar som.
    if (!audio.muted && !audio.volume) audio.volume = 0.8;
    mostrarVolume();
  });

  progresso.addEventListener('input', () => { arrastandoTempo = true; mostrarPosicao(); });
  progresso.addEventListener('change', () => {
    arrastandoTempo = false;
    if (faixa) audio.currentTime = progresso.valueAsNumber;
  });
  // No iPhone, tocar no trilho (sem arrastar a bolinha) não muda o valor sozinho.
  progresso.addEventListener('click', (evento) => pularPara(evento, progresso));
  progresso.addEventListener('pointermove', (evento) => {
    const { left, width } = progresso.getBoundingClientRect();
    const ponto = Math.min(1, Math.max(0, (evento.clientX - left) / width));
    dica.hidden = !Number.isFinite(audio.duration);
    dica.textContent = formatarTempo(ponto * audio.duration);
    dica.style.left = `${ponto * 100}%`;
  });
  ['pointerleave', 'pointercancel'].forEach((tipo) => progresso.addEventListener(tipo, () => { dica.hidden = true; }));

  // Celular: tocar na barra pequena abre a tela cheia. No computador a capa leva à página da música.
  let arrastou = false;
  barra.addEventListener('click', (evento) => {
    if (arrastou) {
      arrastou = false;
      evento.preventDefault();
      evento.stopPropagation();
      return;
    }
    const naCapa = evento.target.closest('.cm-player-cover');
    if (celular.matches && !barra.classList.contains('is-cheio')) {
      if (!naCapa && evento.target.closest('button, .cm-player-buy')) return;
      evento.preventDefault();
      mostrarCheio(true);
    } else if (naCapa) {
      titulo.click();
    }
  }, true);

  // Arrastar: para cima abre, para baixo reduz (tela cheia) ou fecha (barra pequena).
  let inicioY = null;
  barra.addEventListener('pointerdown', (evento) => {
    arrastou = false;
    const livre = celular.matches && evento.isPrimary && !evento.target.closest('input, .cm-playlist-drawer');
    inicioY = livre ? evento.clientY : null;
  });
  barra.addEventListener('pointermove', (evento) => {
    if (inicioY === null) return;
    const distancia = evento.clientY - inicioY;
    if (Math.abs(distancia) > 10) arrastou = true;
    if (arrastou) barra.style.transform = `translateY(${Math.max(distancia, barra.classList.contains('is-cheio') ? 0 : -20)}px)`;
  });
  barra.addEventListener('pointerup', (evento) => {
    if (inicioY === null) return;
    const distancia = evento.clientY - inicioY;
    inicioY = null;
    // Só o clique deste mesmo gesto é ignorado.
    setTimeout(() => { arrastou = false; });
    barra.style.transform = '';
    if (barra.classList.contains('is-cheio')) {
      if (distancia > 90) mostrarCheio(false);
    } else if (distancia < -30) mostrarCheio(true);
    else if (distancia > 35) fechar();
  });
  barra.addEventListener('pointercancel', () => { inicioY = null; barra.style.transform = ''; });
  celular.addEventListener('change', () => { mostrarCheio(false); mostrarOnda(); });

  // Atalhos: só quando o teclado não está em uso por um campo, botão ou carrossel.
  document.addEventListener('keydown', (evento) => {
    if (evento.key === 'Escape' && !barra.classList.contains('hidden')) {
      if (gaveta.classList.contains('is-open')) mostrarGaveta(false);
      else mostrarCheio(false);
      return;
    }
    if (!faixa || evento.defaultPrevented || evento.ctrlKey || evento.metaKey || evento.altKey || evento.shiftKey) return;
    if (evento.target.closest('a, button, input, textarea, select, summary, [contenteditable], [role], .flickity-enabled')
      && evento.target !== document.getElementById('main')) return;
    const acao = { ' ': alternar, ArrowRight: () => saltar(5), ArrowLeft: () => saltar(-5) }[evento.key];
    if (!acao) return;
    evento.preventDefault();
    acao();
  });

  // Barra do mini-player da página do produto.
  document.addEventListener('click', (evento) => {
    const trilho = evento.target.closest('.cm-product-progress-wrap');
    if (trilho) pularPara(evento, trilho);
  });
  document.addEventListener('keydown', (evento) => {
    const salto = { ArrowRight: 5, ArrowLeft: -5 }[evento.key];
    if (!salto || !evento.target.closest('.cm-product-progress-wrap')) return;
    evento.preventDefault();
    saltar(salto);
  });

  // Outra página entrou no <main> com a música tocando (navegacao.js).
  document.addEventListener('cmidi:pagina', () => {
    mostrarCheio(false);
    religarCartoes();
    marcarPaginaDaFaixa();
    mostrarTocando(!audio.paused);
    mostrarTempo();
  });

  volume.addEventListener('input', () => {
    audio.muted = false;
    audio.volume = volume.valueAsNumber;
    mostrarVolume();
    try { localStorage.setItem(CHAVE_VOLUME, volume.value); } catch { /* só não guarda */ }
  });

  audio.addEventListener('play', () => mostrarTocando(true));
  audio.addEventListener('pause', () => mostrarTocando(false));
  audio.addEventListener('timeupdate', mostrarTempo);
  audio.addEventListener('loadedmetadata', mostrarTempo);
  audio.addEventListener('ended', () => {
    if (posicao + 1 < fila.length) tocarDaFila(posicao + 1);
    else parar();
  });

  if ('mediaSession' in navigator) {
    const acoes = {
      play: () => { if (faixa) tocarAudio(); },
      pause: () => audio.pause(),
      previoustrack: anterior,
      nexttrack: proxima,
      seekto: ({ seekTime }) => { audio.currentTime = seekTime; },
    };
    Object.entries(acoes).forEach(([acao, executar]) => {
      try { navigator.mediaSession.setActionHandler(acao, executar); } catch { /* ação sem suporte */ }
    });
  }

  addEventListener('pagehide', () => {
    guardarEstado();
    audio.pause();
  });

  /* ---------- Início ---------- */

  let volumeInicial = 0.8;
  try { volumeInicial = Number(localStorage.getItem(CHAVE_VOLUME) ?? 0.8); } catch { /* usa o padrão */ }
  if (!(volumeInicial >= 0 && volumeInicial <= 1)) volumeInicial = 0.8;
  audio.volume = volumeInicial;
  mostrarVolume();

  window.cmidiPlayer = { tocando: () => !audio.paused };

  const estado = lerEstado();
  const playProduto = document.querySelector('.cm-product-player-box .cm-single-play-btn');
  if (estado && (estado.tocando || !playProduto)) {
    retomarEstado(estado);
  } else if (playProduto) {
    // Na página do produto a demonstração começa sozinha.
    setTimeout(() => { if (!faixa) tocarCartao(playProduto); }, 500);
  }
})();
