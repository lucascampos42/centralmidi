/**
 * Envio dos formulários de contato e newsletter sem recarregar a página.
 */
(() => {
  'use strict';

  const { ajaxUrl = '/wp-admin/admin-ajax.php' } = window.centralMidiCart || {};

  async function enviar(formulario) {
    const botao = formulario.querySelector('[type="submit"]');
    const resposta = formulario.querySelector('.cm-form-response');
    const conteudoBotao = botao.innerHTML;

    function responder(sucesso, mensagem) {
      resposta.className = `cm-form-response ${sucesso ? 'cm-form-success' : 'cm-form-error'}`;
      resposta.textContent = mensagem;
      resposta.style.display = 'block';
    }

    const campos = new FormData(formulario);
    if (formulario.matches('.cm-news-form')) {
      campos.set('action', 'cmidi_newsletter');
    } else {
      campos.set('action', 'cmidi_submit_contact');
      campos.set('nonce', campos.get('cmidi_contact_nonce'));
      campos.set('hp_field', campos.get('cmidi_hp_website'));
    }

    botao.disabled = true;
    botao.innerHTML = '<i class="ri-loader-4-line ri-spin"></i> Enviando...';
    resposta.style.display = 'none';
    try {
      const { success, data } = await (await fetch(ajaxUrl, { method: 'POST', body: campos })).json();
      responder(success, data?.message || (success ? 'Mensagem enviada com sucesso!' : 'Erro ao enviar mensagem.'));
      if (success) formulario.reset();
    } catch {
      responder(false, 'Ocorreu uma instabilidade na conexão. Tente novamente ou use o WhatsApp.');
    } finally {
      botao.disabled = false;
      botao.innerHTML = conteudoBotao;
    }
  }

  // No document: o formulário fica no rodapé ou no miolo, que pode ser trocado (navegacao.js).
  document.addEventListener('submit', (evento) => {
    if (!evento.target.matches('#cm-native-contact-form, .cm-news-form')) return;
    evento.preventDefault();
    enviar(evento.target);
  });
})();
