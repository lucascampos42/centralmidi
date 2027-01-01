/**
 * Com uma demonstração tocando, troca só o <main> da página para a música não parar.
 * Sem música, em página que não dá para trocar ou em qualquer falha, a navegação é a comum.
 *
 * Depois da troca dispara `cmidi:pagina`: quem depende do conteúdo do <main> se religa aí.
 */
(() => {
  'use strict';

  // Carrinho, compra, conta e painel dependem de scripts próprios: sempre recarregam.
  const SEMPRE_RECARREGA = /\/(wp-admin|wp-login|cart|carrinho|checkout|finalizar-compra|my-account|minha-conta|ferramentas-admin)\b|\.(?!php)\w{2,4}$/;
  const CORPO_RECARREGA = '.woocommerce-cart, .woocommerce-checkout, .woocommerce-account';
  const SCRIPTS_PROPRIOS = /\/(themes\/flatsome-child|plugins\/centralmidi)\//;

  const chave = (url) => url.pathname + url.search;
  let atual = chave(location);
  let pedido = null;
  let trocou = false;

  function podeTrocar(url) {
    return url.origin === location.origin
      && !SEMPRE_RECARREGA.test(url.pathname)
      && !/[?&](add-to-cart|remove_item|wc-ajax|preview)=/.test(url.search);
  }

  function trocarConteudo(pagina) {
    const cabecalho = document.getElementById('header');
    const main = document.getElementById('main');
    const novoMain = pagina.getElementById('main');

    // Entre o cabeçalho e o <main> ficam só os avisos do WooCommerce.
    while (cabecalho.nextElementSibling !== main) cabecalho.nextElementSibling.remove();
    for (let aviso = novoMain.previousElementSibling; aviso && aviso.id !== 'header'; aviso = novoMain.previousElementSibling) {
      cabecalho.after(aviso);
    }
    main.replaceWith(novoMain);

    document.title = pagina.title;
    // Copiar e compartilhar no celular usam estes endereços, não o da barra.
    const ENDERECOS = 'link[rel="canonical"], meta[property="og:url"]';
    document.head.querySelectorAll(ENDERECOS).forEach((item) => item.remove());
    document.head.append(...pagina.querySelectorAll(ENDERECOS));
    const manter = ['cm-player-active', 'theme-light'].filter((classe) => document.body.classList.contains(classe));
    document.body.className = pagina.body.className.replace('woocommerce-no-js', 'woocommerce-js');
    document.body.classList.add(...manter);

    const itensNovos = pagina.querySelectorAll('.cm-nav-item');
    document.querySelectorAll('.cm-nav-item').forEach((item, i) => {
      item.classList.toggle('active', !!itensNovos[i]?.classList.contains('active'));
    });
  }

  function carregarArquivosQueFaltam(pagina) {
    pagina.querySelectorAll('link[rel="stylesheet"][id], style[id]').forEach((estilo) => {
      if (!document.getElementById(estilo.id)) document.head.append(document.importNode(estilo, true));
    });
    pagina.querySelectorAll('script[src][id]').forEach((script) => {
      if (document.getElementById(script.id) || !SCRIPTS_PROPRIOS.test(script.src)) return;
      [pagina.getElementById(`${script.id}-extra`), script].filter(Boolean).forEach((original) => {
        // Script copiado de outra página não executa: precisa ser criado de novo.
        const novo = document.createElement('script');
        [...original.attributes].forEach(({ name, value }) => novo.setAttribute(name, value));
        novo.textContent = original.textContent;
        novo.async = false;
        document.body.append(novo);
      });
    });
  }

  function posicaoAncora(hash) {
    const nome = decodeURIComponent(hash.slice(1));
    const ancora = nome && (document.getElementById(nome) || document.getElementsByName(nome)[0]);
    // O desconto do menu fixo já está na âncora (.scroll-to, em custom-style.css).
    return ancora ? ancora.getBoundingClientRect().top + scrollY : 0;
  }

  /**
   * @param {URL} url
   * @param {number|null} rolagem Posição a restaurar no voltar/avançar; null em clique novo.
   */
  async function navegar(url, rolagem = null) {
    pedido?.abort();
    const este = pedido = new AbortController();
    document.documentElement.classList.add('cm-navegando');
    try {
      const resposta = await fetch(url, { signal: este.signal });
      const pagina = new DOMParser().parseFromString(await resposta.text(), 'text/html');
      const destino = new URL(resposta.url);
      destino.hash = url.hash;
      if (!resposta.ok || !podeTrocar(destino) || !pagina.getElementById('main') || pagina.body.matches(CORPO_RECARREGA)) {
        throw new Error('Página precisa recarregar');
      }

      if (rolagem === null) {
        history.replaceState({ ...history.state, rolagem: scrollY }, '');
        history.pushState({}, '', destino);
      }
      history.scrollRestoration = 'manual';
      atual = chave(destino);
      trocou = true;
      trocarConteudo(pagina);
      document.dispatchEvent(new CustomEvent('cmidi:pagina'));
      carregarArquivosQueFaltam(pagina);

      const main = document.getElementById('main');
      window.Flatsome?.attach?.(main);
      main.tabIndex = -1;
      main.focus({ preventScroll: true });
      scrollTo({ top: rolagem ?? posicaoAncora(destino.hash), behavior: 'instant' });
    } catch {
      if (este.signal.aborted) return;
      if (rolagem === null) location.assign(url);
      else location.reload();
    } finally {
      if (pedido === este) document.documentElement.classList.remove('cm-navegando');
    }
  }

  function tentar(evento, url) {
    if (!window.cmidiPlayer?.tocando() || !podeTrocar(url)) return;
    evento.preventDefault();
    navegar(url);
  }

  // O Flatsome prende o clique em links com âncora da página em que carregou (ex.: /#contato)
  // e, depois de uma troca, o link não faria nada. Por isso este roda antes, na captura.
  document.addEventListener('click', (evento) => {
    const link = evento.target.closest('a[href*="#"]:not([href^="#"])');
    if (!link || link.target === '_blank' || evento.button || evento.ctrlKey || evento.metaKey || evento.shiftKey || evento.altKey) return;
    const url = new URL(link.href);
    if (!url.hash || chave(url) === chave(location) || !(trocou || window.cmidiPlayer?.tocando())) return;
    evento.stopPropagation();
    tentar(evento, url);
    if (evento.defaultPrevented) return;
    evento.preventDefault();
    location.assign(url);
  }, true);

  // No window, para rodar depois dos cliques que outros scripts já trataram no document.
  addEventListener('click', (evento) => {
    if (evento.defaultPrevented || evento.button || evento.ctrlKey || evento.metaKey || evento.shiftKey || evento.altKey) return;
    const link = evento.target.closest('a[href]');
    if (!link || (link.target && link.target !== '_self') || link.hasAttribute('download') || link.getAttribute('href').startsWith('#')) return;
    const url = new URL(link.href);
    // Âncora da própria página: o navegador só rola.
    if (url.hash && chave(url) === chave(location)) return;
    tentar(evento, url);
  });

  addEventListener('submit', (evento) => {
    const formulario = evento.target;
    if (evento.defaultPrevented || formulario.method !== 'get') return;
    const url = new URL(formulario.action);
    url.search = new URLSearchParams(new FormData(formulario));
    tentar(evento, url);
  });

  addEventListener('popstate', (evento) => {
    if (chave(location) === atual) return;
    // A página de artistas cuida do próprio histórico das letras.
    if (location.pathname.startsWith('/artistas') && document.querySelector('.cmidi-artistas-page-wrapper')) return;
    // O painel também.
    if (document.querySelector('.admin-tools-page')) return;
    navegar(new URL(location), evento.state?.rolagem ?? 0);
  });

  addEventListener('pagehide', () => { history.scrollRestoration = 'auto'; });
})();
