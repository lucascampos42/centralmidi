/**
 * Desenho do volume da música em 200 barras (linha do tempo do player e do painel).
 */
(() => {
  'use strict';

  const prontas = new Map();

  async function calcular(url) {
    const resposta = await fetch(url);
    if (!resposta.ok) throw new Error('Demo indisponível');
    const som = await new OfflineAudioContext(1, 1, 22050).decodeAudioData(await resposta.arrayBuffer());
    const dados = som.getChannelData(0);
    const passo = Math.floor(dados.length / 200);
    const picos = Array.from({ length: 200 }, (_, i) => {
      let pico = 0;
      for (let k = i * passo; k < (i + 1) * passo; k += 8) pico = Math.max(pico, Math.abs(dados[k]));
      return pico;
    });
    const maior = Math.max(...picos) || 1;
    return picos.map((pico, i) => {
      const altura = Math.max(1, (pico / maior) * 19);
      return `M${i + 0.2} ${20 - altura}h.6v${2 * altura}h-.6z`;
    }).join('');
  }

  /**
   * @param {string} url Endereço da demo.
   * @returns {Promise<string>} Caminho SVG (viewBox 0 0 200 40); vazio se não der para desenhar.
   */
  window.cmidiOnda = (url) => {
    if (!prontas.has(url)) {
      prontas.set(url, calcular(url).catch(() => {
        prontas.delete(url);
        return '';
      }));
    }
    return prontas.get(url);
  };
})();
