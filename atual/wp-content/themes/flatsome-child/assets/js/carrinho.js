/**
 * Botões "Comprar" / "No carrinho".
 * O WooCommerce faz a compra e avisa por eventos do jQuery, por isso a dependência.
 */
(($) => {
  'use strict';

  const { cartProductIds = [], cartUrl = '', inCartText = 'No carrinho' } = window.centralMidiCart || {};
  const noCarrinho = new Set(cartProductIds.map(Number));
  const conteudoOriginal = new WeakMap();

  function atualizar(botao) {
    const id = Number(botao.dataset.product_id);
    if (!id) return;
    if (!conteudoOriginal.has(botao)) conteudoOriginal.set(botao, botao.innerHTML);

    const dentro = noCarrinho.has(id);
    botao.classList.toggle('in-cart-button', dentro);
    botao.classList.toggle('add_to_cart_button', !dentro);
    botao.classList.toggle('ajax_add_to_cart', !dentro);
    botao.href = dentro ? cartUrl : `?add-to-cart=${id}`;
    if (dentro && 'comIcone' in botao.dataset) botao.innerHTML = `<i class="ri-check-line"></i> <span>${inCartText}</span>`;
    else if (dentro) botao.textContent = inCartText;
    else botao.innerHTML = conteudoOriginal.get(botao);
  }

  function atualizarTodos(raiz = document) {
    raiz.querySelectorAll('a.add_to_cart_button[data-product_id], a.in-cart-button[data-product_id]').forEach(atualizar);
  }

  $(document.body).on('added_to_cart removed_from_cart', (evento, fragmentos, hash, $botao) => {
    const id = Number($botao?.data('product_id'));
    if (!id) return;
    if (evento.type === 'added_to_cart') noCarrinho.add(id);
    else noCarrinho.delete(id);
    atualizarTodos();
  });

  // Some com a linha na hora, sem esperar o servidor.
  document.addEventListener('click', (evento) => {
    const linha = evento.target.closest('.woocommerce-cart-form .product-remove a.remove')?.closest('tr.cart_item');
    if (linha) Object.assign(linha.style, { opacity: '0.3', pointerEvents: 'none' });
  });

  document.addEventListener('cmidi:pagina', () => atualizarTodos());
  window.cmidiCarrinho = { atualizar, atualizarTodos };
  atualizarTodos();
})(window.jQuery);
