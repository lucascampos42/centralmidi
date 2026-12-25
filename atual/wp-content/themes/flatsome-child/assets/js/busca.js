/**
 * Janela de busca com sugestões enquanto a pessoa digita.
 */
(() => {
  'use strict';

  const el = (id) => document.getElementById(id);
  const janela = el('cm-search-overlay');
  if (!janela) return;

  const campo = el('cm-search-input');
  const limpar = el('cm-search-clear');
  const caixa = el('cm-live-suggestions');
  const atalhos = el('cm-search-quick-tags');
  const { ajaxUrl = '/wp-admin/admin-ajax.php', homeUrl = '/' } = window.centralMidiCart || {};

  let espera = 0;
  let pedido = null;
  let selecionada = -1;
  let focoAnterior = null;

  const estaAberta = () => janela.classList.contains('is-active');

  const escapar = (texto) => String(texto ?? '').replace(/[&<>"']/g, (c) => `&#${c.charCodeAt(0)};`);

  function destacar(texto, termo) {
    const padrao = new RegExp(`(${termo.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')})`, 'gi');
    // Com um grupo na expressão, os trechos ímpares são os que casaram.
    return String(texto ?? '').split(padrao)
      .map((parte, i) => (i % 2 ? `<mark>${escapar(parte)}</mark>` : escapar(parte)))
      .join('');
  }

  /* ---------- Abrir e fechar ---------- */

  function abrir() {
    focoAnterior = document.activeElement;
    janela.classList.add('is-active');
    janela.setAttribute('aria-hidden', 'false');
    document.body.classList.add('cm-search-open');
    document.body.style.overflow = 'hidden';
    setTimeout(() => campo.select(), 100);
  }

  function fechar({ devolverFoco = true } = {}) {
    if (!estaAberta()) return;
    janela.classList.remove('is-active');
    janela.setAttribute('aria-hidden', 'true');
    document.body.classList.remove('cm-search-open');
    document.body.style.overflow = '';
    if (devolverFoco) focoAnterior?.focus();
  }

  /* ---------- Sugestões ---------- */

  function mostrarCaixa(html) {
    selecionada = -1;
    caixa.innerHTML = html;
    caixa.style.display = html ? 'block' : 'none';
    atalhos.style.display = html ? 'none' : '';
  }

  const ESQUELETO = `<div class="cm-sugg-skeleton">${`
    <div class="cm-skeleton-item">
      <div class="cm-skeleton-icon"></div>
      <div class="cm-skeleton-lines"><div class="cm-skeleton-line"></div><div class="cm-skeleton-line"></div></div>
    </div>`.repeat(4)}</div>`;

  const htmlVazio = (termo) => `
    <div class="cm-sugg-empty">
      <div class="cm-sugg-empty-icon"><i class="ri-search-eye-line"></i></div>
      <p class="cm-sugg-empty-title">Nenhum MIDI encontrado para "<strong>${escapar(termo)}</strong>"</p>
      <p class="cm-sugg-empty-hint">Tente buscar pelo nome do artista ou da música.</p>
      <a href="${escapar(homeUrl)}midis/" class="cm-sugg-empty-link"><i class="ri-apps-2-line"></i> Ver catálogo completo</a>
    </div>`;

  // price_html é o único campo que já chega como HTML, montado pelo WooCommerce.
  const htmlItem = (item, termo) => `
    <li class="cm-suggestion-item${item.da_casa ? ' cm-sugg--central' : ''}">
      <a href="${escapar(item.url)}" class="cm-suggestion-link">
        <div class="cm-sugg-icon"><i class="ri-play-circle-line"></i></div>
        <div class="cm-sugg-info">
          <div class="cm-sugg-title">${destacar(item.title, termo)}${item.codigo ? ` <span class="cm-codigo">${escapar(item.codigo)}</span>` : ''}</div>
          <div class="cm-sugg-meta">
            ${item.artist ? `<span class="cm-sugg-artist">${destacar(item.artist, termo)}</span>` : ''}
            ${item.genre ? `<span class="cm-sugg-genre">${escapar(item.genre)}</span>` : ''}
          </div>
        </div>
        ${item.price_html ? `<div class="cm-sugg-price">${item.price_html}</div>` : ''}
        <i class="ri-arrow-right-s-line" style="color:#64748b;font-size:18px;"></i>
      </a>
    </li>`;

  function htmlResultados({ results, total, search_url: urlTodos }, termo) {
    if (!results.length) return htmlVazio(termo);
    const todos = total > results.length ? `
      <a href="${escapar(urlTodos)}" class="cm-sugg-view-all">
        <span>Ver todos os ${total} resultados para "${escapar(termo)}"</span>
        <i class="ri-arrow-right-line"></i>
      </a>` : '';
    return `
      <div class="cm-suggestions-header">
        <span><i class="ri-music-2-line"></i> Músicas encontradas (${total})</span>
        <span style="font-size:11px;color:#94a3b8;text-transform:none;">Use as setas ↑↓ e Enter</span>
      </div>
      <ul class="cm-suggestions-list">${results.map((item) => htmlItem(item, termo)).join('')}</ul>${todos}`;
  }

  async function buscar(termo) {
    pedido = new AbortController();
    const { signal } = pedido;
    mostrarCaixa(ESQUELETO);
    try {
      const parametros = new URLSearchParams({ action: 'cmidi_ajax_live_search', query: termo });
      const resposta = await fetch(`${ajaxUrl}?${parametros}`, { signal });
      const { success, data } = await resposta.json();
      if (!success) throw new Error('Busca recusada');
      mostrarCaixa(htmlResultados(data, termo));
    } catch {
      // Cancelada porque a pessoa continuou digitando: a próxima busca cuida da tela.
      if (!signal.aborted) mostrarCaixa('');
    }
  }

  function aoDigitar() {
    const termo = campo.value.trim();
    limpar.style.display = termo ? 'block' : 'none';
    clearTimeout(espera);
    pedido?.abort();
    if (termo.length < 2) mostrarCaixa('');
    else espera = setTimeout(buscar, 260, termo);
  }

  function aoTeclar(evento) {
    const itens = [...caixa.querySelectorAll('.cm-suggestion-item')];
    if (!itens.length) return;

    const passo = { ArrowDown: 1, ArrowUp: -1 }[evento.key];
    if (passo) {
      evento.preventDefault();
      selecionada = selecionada < 0 && passo < 0 ? itens.length - 1 : (selecionada + passo + itens.length) % itens.length;
      itens.forEach((item, i) => item.classList.toggle('is-selected', i === selecionada));
      itens[selecionada].scrollIntoView({ block: 'nearest' });
    } else if (evento.key === 'Enter' && selecionada >= 0) {
      evento.preventDefault();
      itens[selecionada].querySelector('a').click();
    }
  }

  /* ---------- Eventos ---------- */

  campo.addEventListener('input', aoDigitar);
  campo.addEventListener('keydown', aoTeclar);
  limpar.addEventListener('click', () => {
    campo.value = '';
    aoDigitar();
    campo.focus();
  });
  el('cm-search-close').addEventListener('click', () => fechar());
  janela.querySelector('.cm-search-backdrop').addEventListener('click', () => fechar());
  document.addEventListener('cmidi:pagina', () => fechar({ devolverFoco: false }));

  document.addEventListener('click', (evento) => {
    if (!evento.target.closest('.cm-search-trigger-btn')) return;
    evento.preventDefault();
    abrir();
  });

  document.addEventListener('keydown', (evento) => {
    if (evento.key === 'Escape' && estaAberta()) {
      fechar();
    } else if (evento.key === '/' && !estaAberta() && !evento.target.closest('input, textarea, select, [contenteditable]')) {
      evento.preventDefault();
      abrir();
    }
  });
})();
