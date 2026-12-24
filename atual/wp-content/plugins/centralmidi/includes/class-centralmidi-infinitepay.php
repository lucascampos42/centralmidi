<?php
/**
 * Pagamento pelo Checkout Integrado da InfinitePay (Pix e cartão em até 12x).
 * Documentação: https://www.infinitepay.io/checkout-documentacao
 *
 * O aviso (webhook) não tem assinatura e qualquer pessoa pode criar um link com a InfiniteTag da
 * loja. Por isso o pedido só é pago depois de o /payment_check confirmar pagamento e valor.
 */

defined('ABSPATH') || exit;

class CentralMidi_InfinitePay extends WC_Payment_Gateway {

    const API = 'https://api.checkout.infinitepay.io';
    const PREFIXO = 'centralmidi-';

    public function __construct() {
        $this->id                 = 'infinitepay';
        $this->has_fields         = false;
        $this->method_title       = 'InfinitePay';
        $this->method_description = 'Pix e cartão em até 12x na página segura da InfinitePay. Antes de ativar, ligue "Habilitar checkout integrado" nas Configurações do Checkout da sua conta InfinitePay.';

        $this->init_form_fields();
        $this->init_settings();
        $this->title       = $this->get_option('title');
        $this->description = $this->get_option('description');

        add_action('woocommerce_update_options_payment_gateways_' . $this->id, array($this, 'process_admin_options'));
        add_action('woocommerce_api_cmidi_infinitepay', array($this, 'receber'));
    }

    public function init_form_fields() {
        $this->form_fields = array(
            'enabled'     => array('title' => 'Ativar', 'type' => 'checkbox', 'label' => 'Mostrar a InfinitePay na finalização da compra', 'default' => 'no'),
            'handle'      => array('title' => 'InfiniteTag', 'type' => 'text', 'description' => 'O nome de usuário da conta InfinitePay, sem o $. Sem ele esta opção não aparece para o cliente.'),
            'api_key'     => array('title' => 'Chave da API (opcional)', 'type' => 'password', 'description' => 'Começa com inchk_. Com ela, cada link aceita um pagamento só e vence em 3 dias.'),
            'title'       => array('title' => 'Nome para o cliente', 'type' => 'text', 'default' => 'Pix ou cartão em até 12x (InfinitePay)'),
            'description' => array('title' => 'Explicação para o cliente', 'type' => 'textarea', 'default' => 'Você será levado à página segura da InfinitePay para pagar com Pix ou cartão.'),
        );
    }

    public function validate_handle_field($chave, $valor) {
        return ltrim(trim(sanitize_text_field(wp_unslash((string) $valor))), '$');
    }

    public function is_available() {
        // R$ 1,00 é o mínimo aceito pela InfinitePay.
        return parent::is_available()
            && $this->get_option('handle')
            && get_woocommerce_currency() === 'BRL'
            && $this->get_order_total() >= 1;
    }

    public function process_payment($order_id) {
        $pedido = wc_get_order($order_id);
        $dados  = array(
            'handle'       => $this->get_option('handle'),
            // Um item com o total: cupons e taxas do pedido já entram na conta.
            'items'        => array(array(
                'quantity'    => 1,
                'price'       => $this->centavos($pedido->get_total()),
                'description' => 'Pedido ' . $pedido->get_order_number() . ' - Central MIDI',
            )),
            'order_nsu'    => self::PREFIXO . $order_id,
            'redirect_url' => $this->endereco_retorno(),
            'webhook_url'  => $this->endereco_retorno(),
            'customer'     => array_filter(array(
                'name'         => trim($pedido->get_formatted_billing_full_name()),
                'email'        => $pedido->get_billing_email(),
                'phone_number' => $this->telefone($pedido->get_billing_phone()),
            )),
        );
        if ($this->get_option('api_key')) {
            $dados['options'] = array('single_payment' => true, 'valid_until' => wp_date('c', time() + 3 * DAY_IN_SECONDS));
        }

        $resposta = $this->chamar('/links', $dados);
        $link     = $resposta['url'] ?? $resposta['checkout_url'] ?? $resposta['link'] ?? '';
        if (!is_string($link) || strpos($link, 'https://') !== 0) {
            $this->registrar("Pedido {$order_id}: link não criado. " . ($resposta['error'] ?? 'Campos recebidos: ' . implode(', ', array_keys($resposta))));
            wc_add_notice('Não foi possível abrir a InfinitePay agora. Tente de novo ou escolha outra forma de pagamento.', 'error');
            return array('result' => 'failure');
        }

        $pedido->update_meta_data('_infinitepay_link', $link);
        $pedido->save();
        WC()->session->set('cmidi_infinitepay_pedido', $order_id);
        return array('result' => 'success', 'redirect' => $link);
    }

    /** Endereço único: a InfinitePay avisa por POST e devolve o cliente por GET. */
    public function receber() {
        $aviso = $_SERVER['REQUEST_METHOD'] === 'POST';
        $dados = $aviso ? json_decode(file_get_contents('php://input'), true) : wp_unslash($_GET);
        $dados = is_array($dados) ? $dados : array();
        $texto = function ($campo) use ($dados) {
            return isset($dados[$campo]) && is_scalar($dados[$campo]) ? sanitize_text_field((string) $dados[$campo]) : '';
        };

        $nsu    = $texto('order_nsu');
        $pedido = strpos($nsu, self::PREFIXO) === 0 ? wc_get_order(absint(substr($nsu, strlen(self::PREFIXO)))) : false;
        $pago   = $pedido instanceof WC_Order
            && $this->confirmar($pedido, $nsu, $texto('transaction_nsu'), $texto($aviso ? 'invoice_slug' : 'slug'));

        if ($aviso) {
            // Fora de 2xx a InfinitePay tenta de novo.
            wp_send_json(array('success' => $pago), $pago ? 200 : 400);
        }

        // A página do pedido tem dados do cliente: só abre com pagamento confirmado ou na sessão de quem comprou.
        $da_sessao = $pedido && WC()->session && (int) WC()->session->get('cmidi_infinitepay_pedido') === $pedido->get_id();
        nocache_headers();
        wp_safe_redirect($pago || $da_sessao ? $this->get_return_url($pedido) : home_url('/'));
        exit;
    }

    private function confirmar(WC_Order $pedido, $nsu, $transacao, $slug) {
        if ($transacao === '' || $slug === '') {
            return false;
        }
        $resposta = $this->chamar('/payment_check', array(
            'handle'          => $this->get_option('handle'),
            'order_nsu'       => $nsu,
            'transaction_nsu' => $transacao,
            'slug'            => $slug,
        ));
        if (($resposta['success'] ?? false) !== true || ($resposta['paid'] ?? false) !== true) {
            return false;
        }

        // O aviso e a volta do cliente chegam quase juntos: só um pode dar baixa.
        global $wpdb;
        $trava = 'cmidi_infinitepay_' . $pedido->get_id();
        if (!$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 10)', $trava))) {
            return false;
        }
        try {
            clean_post_cache($pedido->get_id());
            $pedido = wc_get_order($pedido->get_id());
            if ($pedido->get_transaction_id() === $transacao) {
                return true;
            }
            $valor = (int) ($resposta['amount'] ?? 0);
            if ($pedido->is_paid() || $pedido->has_status('refunded')) {
                $pedido->add_order_note("InfinitePay: chegou outro pagamento para este pedido ({$transacao}). Confira e estorne no app se for repetido.");
                $pedido->update_meta_data('_infinitepay_repetido', $transacao);
                $pedido->save();
                return true;
            }
            if ($valor < $this->centavos($pedido->get_total())) {
                $pedido->update_status('on-hold', sprintf('InfinitePay: valor pago (R$ %s) menor que o do pedido. Transação %s. Confira antes de liberar.', number_format($valor / 100, 2, ',', '.'), $transacao));
                return true;
            }
            $pedido->set_payment_method($this);
            $pedido->add_order_note(sprintf(
                'InfinitePay: pago com %s%s. Transação %s.',
                ($resposta['capture_method'] ?? '') === 'pix' ? 'Pix' : 'cartão',
                ($resposta['installments'] ?? 1) > 1 ? ' em ' . (int) $resposta['installments'] . 'x' : '',
                $transacao
            ));
            $pedido->payment_complete($transacao);
            return true;
        } finally {
            $wpdb->query($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $trava));
        }
    }

    private function chamar($caminho, array $dados) {
        $cabecalhos = array('Content-Type' => 'application/json');
        if ($this->get_option('api_key')) {
            $cabecalhos['X-Api-Key'] = $this->get_option('api_key');
        }
        $resposta = wp_remote_post(self::API . $caminho, array('timeout' => 20, 'headers' => $cabecalhos, 'body' => wp_json_encode($dados)));
        if (is_wp_error($resposta)) {
            $this->registrar($caminho . ': ' . $resposta->get_error_message());
            return array();
        }
        $corpo = json_decode(wp_remote_retrieve_body($resposta), true);
        return is_array($corpo) ? $corpo : array();
    }

    private function endereco_retorno() {
        return home_url('/wc-api/cmidi_infinitepay/');
    }

    private function centavos($valor) {
        return (int) round((float) $valor * 100);
    }

    private function telefone($telefone) {
        $digitos = preg_replace('/\D/', '', (string) $telefone);
        if (in_array(strlen($digitos), array(10, 11), true)) {
            $digitos = '55' . $digitos;
        }
        return in_array(strlen($digitos), array(12, 13), true) ? '+' . $digitos : '';
    }

    private function registrar($mensagem) {
        wc_get_logger()->error($mensagem, array('source' => 'infinitepay'));
    }
}
