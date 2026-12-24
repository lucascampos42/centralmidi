/**
 * Player de demonstrações: barra fixa, fila de reprodução e mini-player do produto.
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
  const volume = el('cm-volume-slider');

  const CHAVE_VOLUME = 'cm-player-volume';
  const CHAVE_ESTADO = 'cm-player-state';

  let fila = [];
  let posicao = -1;
  let faixa = null;

  /* ---------- Faixas ---------- */

  // Todo cartão e o botão da página do produto trazem os dados em data-*.
  function lerFaixa(origem) {
    const dados = origem.dataset;
    return {
      audio: dados.audio || '',
      titulo: dados.title || 'Música sem título',
      artista: dados.artist || 'Central MIDI',
      id: dados.id || '',
      capa: origem.querySelector('.cm-musica-capa img')?.src || '',
      card: origem.closest('.cm-product-player-box') || origem,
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
    marcarCartao(faixa?.card, tocando);
  }

  function mostrarTempo() {
    const { currentTime, duration } = audio;
    const temDuracao = Number.isFinite(duration) && duration > 0;
    const atual = formatarTempo(currentTime);
    const total = formatarTempo(duration);
    const largura = `${temDuracao ? (currentTime / duration) * 100 : 0}%`;

    el('cm-current-time').textContent = atual;
    el('cm-duration-time').textContent = total;
    el('cm-progress-fill').style.width = largura;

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

  function mostrarFaixa() {
    titulo.textContent = faixa.titulo;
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
    seloFila.style.display = fila.length ? 'flex' : 'none';

    itensFila.replaceChildren(...fila.map((item, indice) => {
      const linha = document.createElement('div');
      linha.className = 'cm-playlist-item';
      linha.classList.toggle('active', indice === posicao);
      linha.dataset.indice = indice;
      linha.innerHTML = `
        <span class="cm-playlist-item-idx">${indice + 1}</span>
        <div class="cm-playlist-item-info">
          <div class="cm-playlist-item-title"></div>
          <div class="cm-playlist-item-artist"></div>
        </div>
        <i class="ri-volume-up-fill cm-playlist-item-icon"></i>`;
      linha.querySelector('.cm-playlist-item-title').textContent = item.titulo;
      linha.querySelector('.cm-playlist-item-artist').textContent = item.artista;
      return linha;
    }));
    itensFila.querySelector('.active')?.scrollIntoView({ block: 'nearest' });
  }

  function mostrarGaveta(aberta) {
    gaveta.classList.toggle('is-open', aberta);
    gaveta.style.display = aberta ? 'flex' : 'none';
    if (aberta) mostrarFila();
  }

  function mostrarVolume(valor) {
    const nivel = valor === 0 ? 'mute' : valor < 0.5 ? 'down' : 'up';
    el('cm-volume-icon').className = `ri-volume-${nivel}-line`;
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
    mostrarGaveta(false);
    barra.classList.add('hidden');
    document.body.classList.remove('cm-player-active');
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
    const cartoes = new Map([...document.querySelectorAll('.cm-track-card[data-audio], .cm-single-play-btn[data-audio]')]
      .map((origem) => [origem.dataset.audio, origem.closest('.cm-product-player-box') || origem]));
    fila.forEach((item) => { item.card = cartoes.get(item.audio) || null; });
  }

  function retomarEstado(estado) {
    fila = estado.fila;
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
    if (indice === posicao) alternar();
    else tocarDaFila(indice);
  });

  el('cm-btn-main-play').addEventListener('click', alternar);
  el('cm-btn-stop').addEventListener('click', parar);
  el('cm-btn-next').addEventListener('click', proxima);
  el('cm-btn-prev').addEventListener('click', anterior);
  el('cm-btn-close-player').addEventListener('click', fechar);
  el('cm-btn-toggle-playlist').addEventListener('click', () => mostrarGaveta(!gaveta.classList.contains('is-open')));
  el('cm-btn-close-playlist').addEventListener('click', () => mostrarGaveta(false));
  progresso.addEventListener('click', (evento) => pularPara(evento, progresso));

  // Barra do mini-player da página do produto.
  document.addEventListener('click', (evento) => {
    const trilho = evento.target.closest('.cm-product-progress-wrap');
    if (trilho) pularPara(evento, trilho);
  });
  document.addEventListener('keydown', (evento) => {
    const salto = { ArrowRight: 5, ArrowLeft: -5 }[evento.key];
    if (!salto || !evento.target.closest('.cm-product-progress-wrap') || !Number.isFinite(audio.duration)) return;
    evento.preventDefault();
    audio.currentTime = Math.min(audio.duration, Math.max(0, audio.currentTime + salto));
  });

  // Outra página entrou no <main> com a música tocando (navegacao.js).
  document.addEventListener('cmidi:pagina', () => {
    religarCartoes();
    mostrarTocando(!audio.paused);
    mostrarTempo();
  });

  volume.addEventListener('input', () => {
    audio.volume = volume.valueAsNumber;
    mostrarVolume(audio.volume);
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
      play: tocarAudio,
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
  volume.value = volumeInicial;
  mostrarVolume(volumeInicial);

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
