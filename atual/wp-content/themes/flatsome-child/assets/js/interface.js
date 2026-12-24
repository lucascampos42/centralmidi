/**
 * Topo do site: tema claro/escuro, menu do celular, newsletter, topo fixo e voltar ao topo.
 */
(() => {
  'use strict';

  const el = (id) => document.getElementById(id);

  /* ---------- Tema claro / escuro ---------- */

  const CHAVE_TEMA = 'cmidi_user_theme';
  const sistemaClaro = matchMedia('(prefers-color-scheme: light)');

  function temaSalvo() {
    try { return localStorage.getItem(CHAVE_TEMA); } catch { return null; }
  }

  function aplicarTema(tema) {
    document.documentElement.dataset.theme = tema;
    document.body.classList.toggle('theme-light', tema === 'light');
  }

  // O <head> já definiu data-theme antes de a página aparecer; aqui só completa o <body>.
  aplicarTema(document.documentElement.dataset.theme || 'dark');

  sistemaClaro.addEventListener('change', () => {
    if (!temaSalvo()) aplicarTema(sistemaClaro.matches ? 'light' : 'dark');
  });

  document.addEventListener('click', (evento) => {
    if (!evento.target.closest('#cmidi-theme-toggle-btn, #cm-mobile-theme-btn')) return;
    const novo = document.documentElement.dataset.theme === 'dark' ? 'light' : 'dark';
    aplicarTema(novo);
    try { localStorage.setItem(CHAVE_TEMA, novo); } catch { /* vale só nesta página */ }
  });

  /* ---------- Menu do celular e newsletter ---------- */

  function criarJanela(janela, mostrar) {
    if (!janela) return null;
    let aberta = false;
    const mudar = (abrir) => {
      if (abrir === aberta) return;
      aberta = abrir;
      mostrar(abrir);
      janela.setAttribute('aria-hidden', String(!abrir));
      document.body.style.overflow = abrir ? 'hidden' : '';
    };
    document.addEventListener('keydown', (evento) => {
      if (evento.key === 'Escape') mudar(false);
    });
    document.addEventListener('cmidi:pagina', () => mudar(false));
    return mudar;
  }

  const menu = el('cm-mobile-fullscreen-menu');
  const abrirMenu = el('cm-mobile-menu-toggle');
  const mudarMenu = criarJanela(menu, (aberto) => {
    menu.classList.toggle('is-active', aberto);
    abrirMenu?.setAttribute('aria-expanded', String(aberto));
  });
  if (mudarMenu) {
    abrirMenu?.addEventListener('click', () => mudarMenu(true));
    el('cm-mobile-menu-close')?.addEventListener('click', () => mudarMenu(false));
    menu.querySelector('.cm-mobile-fullscreen-backdrop')?.addEventListener('click', () => mudarMenu(false));
  }

  const newsletter = el('cm-newsletter-modal');
  const mudarNewsletter = criarJanela(newsletter, (aberta) => {
    newsletter.style.display = aberta ? 'flex' : 'none';
  });
  if (mudarNewsletter) {
    el('cm-open-newsletter-btn')?.addEventListener('click', () => mudarNewsletter(true));
    el('cm-close-newsletter-modal')?.addEventListener('click', () => mudarNewsletter(false));
    newsletter.addEventListener('click', (evento) => {
      if (evento.target === newsletter) mudarNewsletter(false);
    });
  }

  document.querySelectorAll('.cm-mobile-accordion-toggle').forEach((botao) => {
    botao.addEventListener('click', () => {
      const abrir = botao.getAttribute('aria-expanded') !== 'true';
      botao.setAttribute('aria-expanded', String(abrir));
      botao.nextElementSibling?.classList.toggle('is-open', abrir);
    });
  });

  /* ---------- Submenus do computador ---------- */

  // O CSS abre o submenu; aqui só avisa o leitor de tela.
  document.querySelectorAll('.cm-has-dropdown').forEach((item) => {
    const link = item.querySelector('.cm-dropdown-toggle');
    if (!link) return;
    const avisar = (aberto) => link.setAttribute('aria-expanded', String(aberto));
    avisar(false);
    item.addEventListener('mouseenter', () => avisar(true));
    item.addEventListener('mouseleave', () => avisar(false));
    link.addEventListener('focus', () => avisar(true));
    item.addEventListener('focusout', (evento) => {
      if (!item.contains(evento.relatedTarget)) avisar(false);
    });
  });

  /* ---------- Topo fixo ---------- */

  const faixaTopo = el('cm-top-bar');
  const topo = el('cm-main-header');
  const casca = el('cm-main-header-wrapper');
  if (topo && casca) {
    const fixarTopo = () => {
      const limite = faixaTopo ? faixaTopo.offsetTop + faixaTopo.offsetHeight : casca.offsetTop;
      const fixo = scrollY > limite;
      if (fixo === topo.classList.contains('cm-is-fixed')) return;
      // Guarda a altura para o conteúdo não pular quando o topo sai do fluxo.
      casca.style.minHeight = fixo ? `${topo.offsetHeight}px` : '';
      topo.classList.toggle('cm-is-fixed', fixo);
    };
    addEventListener('scroll', fixarTopo, { passive: true });
    addEventListener('resize', () => {
      if (topo.classList.contains('cm-is-fixed')) casca.style.minHeight = `${topo.offsetHeight}px`;
    });
    fixarTopo();
  }

  /* ---------- Voltar ao topo ---------- */

  el('top-link')?.addEventListener('click', () => {
    const semMovimento = matchMedia('(prefers-reduced-motion: reduce)').matches;
    scrollTo({ top: 0, behavior: semMovimento ? 'auto' : 'smooth' });
  });

  /* ---------- Copiar a chave Pix ---------- */

  // No document: a home pode entrar depois, pela troca de página.
  document.addEventListener('click', async (evento) => {
    const botao = evento.target.closest('[data-copiar]');
    if (!botao) return;
    try {
      await navigator.clipboard.writeText(botao.dataset.copiar);
      botao.textContent = 'Copiado!';
    } catch {
      botao.textContent = 'Não copiou';
    }
    setTimeout(() => { botao.textContent = 'Copiar'; }, 2000);
  });
})();
