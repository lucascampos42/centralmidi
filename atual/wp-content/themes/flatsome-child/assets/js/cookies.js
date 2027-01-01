/* Aviso de cookies. Quem segura os scripts é inc/cmidi-cookies.php. */
(() => {
  const NOME = 'cm_cookies';
  const aviso = document.getElementById('cm-cookies');
  if (!aviso) return;
  const ligados = () => document.cookie.split('; ').includes(`${NOME}=sim`);

  const ligar = () => document.querySelectorAll('script[data-cm-src]').forEach((parado) => {
    const novo = document.createElement('script');
    [...parado.attributes].forEach(({ name, value }) => novo.setAttribute(name === 'data-cm-src' ? 'src' : name, value));
    novo.async = false; // mantém a ordem da página
    parado.replaceWith(novo);
  });

  const apagar = () => document.cookie.split('; ').map((c) => c.split('=')[0]).filter((n) => /^(_ga|_gcl|__gads|__gpi|__eoi|tk_)/.test(n)).forEach((n) => {
    const dominio = location.hostname.replace(/^www\./, '');
    ['', `; domain=${dominio}`, `; domain=.${dominio}`].forEach((d) => { document.cookie = `${n}=; path=/; max-age=0${d}`; });
  });

  document.addEventListener('click', (evento) => {
    if (evento.target.closest('[data-cm-cookies-abrir]')) {
      aviso.hidden = false;
      aviso.querySelector('button').focus();
      return;
    }
    const botao = evento.target.closest('[data-cm-cookies]');
    if (!botao) return;
    const estavam = ligados();
    const escolha = botao.dataset.cmCookies;
    document.cookie = `${NOME}=${escolha}; path=/; max-age=${180 * 86400}; samesite=lax${location.protocol === 'https:' ? '; secure' : ''}`;
    aviso.hidden = true;
    if (escolha === 'sim') ligar();
    else {
      apagar();
      if (estavam) location.reload(); // só recarregando os scripts já ligados param
    }
  });
})();
