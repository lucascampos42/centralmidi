/**
 * Central MIDI - Navegação e Busca de Artistas via AJAX
 */

(function($) {
    'use strict';

    function iniciar() {
        var $wrapper = $('.cmidi-artistas-page-wrapper');
        if (!$wrapper.length) return;

        var $grid = $('#cmidi-artistas-grid');
        var $loading = $('#cmidi-loading-indicator');
        var $letterBtns = $('.cmidi-letter-btn');
        var $searchInput = $('#cmidi-artist-search-input');
        var $clearBtn = $('#cmidi-clear-search-btn');
        var $headingLetter = $('#cmidi-active-letter-label');
        var $headingText = $('#cmidi-active-heading');
        var $countBadge = $('#cmidi-active-count');

        var currentLetter = $('.cmidi-letter-btn.is-active').data('letter') || 'A';
        var searchTimeout = null;
        var activeAjax = null;

        // Função para carregar artistas via AJAX
        function loadArtistas(params, pushUrl) {
            if (activeAjax && activeAjax.readyState !== 4) {
                activeAjax.abort();
            }

            $loading.fadeIn(150);
            $grid.css('opacity', '0.4');

            params.action = 'cmidi_get_artistas';
            params.nonce = cmidiArtistasData.nonce;

            activeAjax = $.ajax({
                url: cmidiArtistasData.ajax_url,
                type: 'POST',
                data: params,
                dataType: 'json',
                success: function(response) {
                    if (response.success) {
                        $grid.html(response.data.html);
                        $countBadge.text(response.data.total + ' artistas encontrados');

                        if (params.search) {
                            $headingText.html('Resultados para <span class="cmidi-accent">"' + $('<div>').text(params.search).html() + '"</span>');
                        } else {
                            $headingText.html('Artistas com a letra <span class="cmidi-accent" id="cmidi-active-letter-label">' + response.data.letra + '</span>');
                        }

                        // Scroll suave até o início do grupo se estiver mais abaixo
                        var gridOffset = $('.cmidi-results-status-bar').offset().top - 180;
                        if ($(window).scrollTop() > gridOffset) {
                            $('html, body').animate({ scrollTop: gridOffset }, 300);
                        }
                    }
                },
                complete: function() {
                    $loading.fadeOut(150);
                    $grid.css('opacity', '1');
                }
            });

            if (pushUrl && params.search) {
                // Trocado no lugar: cada letra digitada não pode virar um passo do voltar.
                window.history.replaceState(window.history.state, '', pushUrl);
            } else if (pushUrl) {
                window.history.pushState({ letter: params.letra || '' }, '', pushUrl);
            }
            // Copiar e compartilhar no celular usam estes endereços, não o da barra.
            $('link[rel="canonical"]').attr('href', window.location.href);
            $('meta[property="og:url"]').attr('content', window.location.href);
        }

        // Clique em Letra do Alfabeto
        $letterBtns.on('click', function(e) {
            e.preventDefault();
            var $btn = $(this);
            if ($btn.prop('disabled') || $btn.hasClass('is-disabled') || $btn.hasClass('is-active')) {
                return;
            }

            var letter = $btn.data('letter');
            var url = $btn.data('url');

            $letterBtns.removeClass('is-active');
            $btn.addClass('is-active');

            currentLetter = letter;
            $searchInput.val('');
            $clearBtn.hide();

            loadArtistas({ letra: letter }, url);
        });

        // Busca em Tempo Real (Debounce)
        $searchInput.on('input', function() {
            var query = $.trim($(this).val());

            if (query.length > 0) {
                $clearBtn.show();
            } else {
                $clearBtn.hide();
            }

            clearTimeout(searchTimeout);
            searchTimeout = setTimeout(function() {
                if (query.length >= 2) {
                    $letterBtns.removeClass('is-active');
                    loadArtistas({ search: query }, '?busca=' + encodeURIComponent(query));
                } else if (query.length === 0) {
                    // Restaurar letra ativa
                    var $activeBtn = $letterBtns.filter('[data-letter="' + currentLetter + '"]');
                    if ($activeBtn.length) {
                        $activeBtn.addClass('is-active');
                        loadArtistas({ letra: currentLetter }, $activeBtn.data('url'));
                    }
                }
            }, 280);
        });

        // Botão Limpar Busca
        $clearBtn.on('click', function() {
            $searchInput.val('').trigger('input');
            $(this).hide();
            $searchInput.focus();
        });

        // Link com a busca pronta (?busca=), vindo de quem compartilhou ou do voltar
        function buscaDoEndereco() {
            var busca = new URLSearchParams(window.location.search).get('busca') || '';
            if (busca) $searchInput.val(busca).trigger('input');
            return busca;
        }
        buscaDoEndereco();

        // Suporte a Voltar/Avançar do Navegador (History API)
        $(window).off('popstate.cmidiArtistas').on('popstate.cmidiArtistas', function() {
            // O tema pode ter trocado o conteúdo sem recarregar (navegacao.js).
            if (!document.contains($wrapper[0]) || window.location.pathname.indexOf('/artistas') !== 0) return;
            var path = window.location.pathname.replace(/^\/|\/$/g, '');
            var parts = path.split('/');
            var letter = 'A';

            if (parts.length >= 2 && parts[0] === 'artistas') {
                letter = parts[1] === 'outros' ? '#' : parts[1].toUpperCase();
            }

            currentLetter = letter;
            $letterBtns.removeClass('is-active');
            $letterBtns.filter('[data-letter="' + letter + '"]').addClass('is-active');
            if (buscaDoEndereco()) return;
            $searchInput.val('');
            $clearBtn.hide();

            loadArtistas({ letra: letter }, null);
        });
    }

    $(iniciar);
    document.addEventListener('cmidi:pagina', iniciar);

})(jQuery);
