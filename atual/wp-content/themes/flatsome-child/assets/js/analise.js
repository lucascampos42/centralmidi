/* Envia ao Google Analytics o que inc/cmidi-analise.php deixou na página. Sem "Aceitar" nos cookies, nada sai do site. */
(() => {
  const enviar = () => document.querySelectorAll('[data-cm-analise]').forEach((marca) => {
    if (typeof window.gtag === 'function') window.gtag('event', marca.dataset.cmAnalise, JSON.parse(marca.dataset.cmDados));
    marca.remove(); // cada página conta uma vez
  });
  enviar();
  document.addEventListener('cmidi:pagina', enviar);

  // Roda antes do aviso "added_to_cart", quando o Site Kit procura a música em wcdata.products.
  window.jQuery?.ajaxPrefilter((pedido, original, resposta) => {
    if (!/wc-ajax=add_to_cart/.test(pedido.url)) return;
    resposta.done((dados) => {
      const lista = window._googlesitekit?.wcdata?.products;
      if (lista && dados?.fragments?.cm_analise) lista.push(JSON.parse(dados.fragments.cm_analise));
    });
  });
})();
