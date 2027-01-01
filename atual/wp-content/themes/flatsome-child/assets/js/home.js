/**
 * Home: abas dos meses, faixa Central MIDI e o que fica recolhido no celular.
 */
(() => {
  'use strict';

  function abrirMes(aba) {
    aba.parentElement.querySelectorAll('[role=tab]').forEach((outra) => {
      const aberta = outra === aba;
      outra.setAttribute('aria-selected', aberta);
      outra.tabIndex = aberta ? 0 : -1;
      document.getElementById(outra.getAttribute('aria-controls')).hidden = !aberta;
    });
  }

  document.addEventListener('click', (evento) => {
    const botao = evento.target.closest('.nh button');
    if (!botao) return;
    if (botao.matches('[role=tab]')) abrirMes(botao);
    else if (botao.matches('.nh-mais')) botao.closest('.nh-mes').classList.add('tudo');
    else if (botao.matches('.nh-filtrar')) botao.setAttribute('aria-expanded', botao.getAttribute('aria-expanded') === 'false');
    else if (botao.matches('.nh-estilos')) {
      botao.closest('.nh').querySelector('.nh-trilho').classList.add('tudo');
      botao.hidden = true;
    } else if (botao.matches('.nh-seta')) {
      const faixa = botao.closest('.nh').querySelector('.nh-cards');
      const semMovimento = matchMedia('(prefers-reduced-motion: reduce)').matches;
      faixa.scrollBy({ left: botao.dataset.lado * faixa.clientWidth * 0.9, behavior: semMovimento ? 'auto' : 'smooth' });
    }
  });

  document.addEventListener('keydown', (evento) => {
    const passo = { ArrowRight: 1, ArrowLeft: -1 }[evento.key];
    const aba = passo && evento.target.closest?.('.nh-abas [role=tab]');
    if (!aba) return;
    const abas = [...aba.parentElement.children];
    const proxima = abas.at((abas.indexOf(aba) + passo) % abas.length);
    abrirMes(proxima);
    proxima.focus();
  });

  // No celular os textos de boas-vindas abrem ao tocar no título.
  function recolherTextos() {
    if (!matchMedia('(max-width: 849px)').matches) return;
    document.querySelectorAll('.cm-inst-lista li > div:not(:has(.nh-ler))').forEach((bloco) => {
      const titulo = bloco.querySelector('h3');
      if (!titulo) return;
      const texto = document.createElement('details');
      const resumo = document.createElement('summary');
      const seta = document.createElement('i');
      texto.className = 'nh-ler';
      seta.className = 'ri-arrow-down-s-line';
      seta.setAttribute('aria-hidden', 'true');
      resumo.append(titulo.textContent, seta);
      titulo.remove();
      texto.append(resumo, ...bloco.childNodes);
      bloco.append(texto);
    });
  }

  recolherTextos();
  document.addEventListener('cmidi:pagina', recolherTextos);
})();
