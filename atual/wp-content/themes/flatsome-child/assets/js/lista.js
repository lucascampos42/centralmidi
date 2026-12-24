/**
 * Rolagem infinita das listas: busca a próxima página comum e aproveita os cartões dela.
 */
(() => {
  'use strict';

  function iniciar() {
    const grade = document.getElementById('cm-infinite-grid');
    const sentinela = document.getElementById('cm-infinite-sentinel');
    const carregando = document.getElementById('cm-infinite-loader');
    const paginacao = () => document.querySelector('.cm-pagination-fallback');
    if (!grade || !sentinela || !paginacao()) return;

    document.body.classList.add('cm-infinite-active');

    async function carregarProxima() {
      const link = paginacao()?.querySelector('a.next');
      if (!link) {
        observador.disconnect();
        return;
      }

      observador.unobserve(sentinela);
      carregando.style.display = '';
      try {
        const resposta = await fetch(link.href);
        if (!resposta.ok) throw new Error(`HTTP ${resposta.status}`);
        const pagina = new DOMParser().parseFromString(await resposta.text(), 'text/html');
        const cartoes = [...pagina.querySelectorAll('#cm-infinite-grid > *')];
        if (!cartoes.length) throw new Error('Página sem cartões');

        grade.append(...cartoes);
        paginacao().replaceWith(pagina.querySelector('.cm-pagination-fallback'));
        window.cmidiCarrinho?.atualizarTodos(grade);

        const mostrados = document.getElementById('cm-shown-count');
        if (mostrados) mostrados.textContent = grade.children.length.toLocaleString('pt-BR');
        // Observar de novo dispara outra carga se o fim da lista ainda estiver na tela.
        observador.observe(sentinela);
      } catch {
        // Sem a próxima página, volta a paginação comum.
        observador.disconnect();
        document.body.classList.remove('cm-infinite-active');
      } finally {
        carregando.style.display = 'none';
      }
    }

    const observador = new IntersectionObserver(([entrada]) => {
      if (entrada.isIntersecting) carregarProxima();
    }, { rootMargin: '350px 0px' });
    observador.observe(sentinela);
  }

  document.addEventListener('cmidi:pagina', iniciar);
  iniciar();
})();
