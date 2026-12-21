<?php
/**
 * O método de entrega "Correios": calcula PAC e SEDEX do contrato no
 * carrinho, com prazo, e tem um preço de reserva para quando a API falhar —
 * assim o cliente nunca vê "não existem métodos de entrega".
 *
 * Este arquivo só é carregado quando o WooCommerce já definiu
 * WC_Shipping_Method (gancho woocommerce_shipping_init).
 *
 * @package MineiresCorreios
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'MC_Metodo_Frete' ) && class_exists( 'WC_Shipping_Method' ) ) {

	class MC_Metodo_Frete extends WC_Shipping_Method {

		public function __construct( $instance_id = 0 ) {
			$this->id                 = 'mineires_correios';
			$this->instance_id        = absint( $instance_id );
			$this->method_title       = __( 'Correios (contrato)', 'mineires-correios' );
			$this->method_description = __( 'Calcula o frete com o seu contrato dos Correios e dá o prazo de entrega.', 'mineires-correios' );
			$this->supports           = array( 'shipping-zones', 'instance-settings', 'instance-settings-modal' );

			$this->init_form_fields();
			$this->init_settings();

			$this->title = $this->get_option( 'title', __( 'Correios', 'mineires-correios' ) );

			add_action( 'woocommerce_update_options_shipping_' . $this->id . '_' . $this->instance_id, array( $this, 'process_admin_options' ) );
		}

		public function init_form_fields() {
			$this->instance_form_fields = array(
				'title'     => array(
					'title'   => __( 'Título', 'mineires-correios' ),
					'type'    => 'text',
					'default' => __( 'Correios', 'mineires-correios' ),
				),
				'servicos'  => array(
					'title'       => __( 'Serviços', 'mineires-correios' ),
					'type'        => 'textarea',
					'description' => __( 'Um por linha: código do serviço no seu contrato | nome que o cliente vê. Os códigos estão em Meu Correios → contrato. Exemplo de PAC e SEDEX: 03298|PAC e 03220|SEDEX (confira no seu contrato, pois variam).', 'mineires-correios' ),
					'default'     => "03298|PAC\n03220|SEDEX",
				),
				'prazo_extra' => array(
					'title'       => __( 'Dias a mais no prazo', 'mineires-correios' ),
					'type'        => 'number',
					'description' => __( 'O tempo que você leva para postar. Somado ao prazo dos Correios.', 'mineires-correios' ),
					'default'     => '2',
				),
				'manuseio'  => array(
					'title'       => __( 'Embalagem / manuseio (R$)', 'mineires-correios' ),
					'type'        => 'text',
					'description' => __( 'Somado ao frete de cada serviço.', 'mineires-correios' ),
					'default'     => '0',
				),
				'gratis_acima' => array(
					'title'       => __( 'Frete grátis acima de (R$)', 'mineires-correios' ),
					'type'        => 'text',
					'description' => __( 'Zero desliga. O frete sai grátis só no serviço mais barato.', 'mineires-correios' ),
					'default'     => '0',
				),
				'reserva'   => array(
					'title'       => __( 'Preço de reserva (R$)', 'mineires-correios' ),
					'type'        => 'text',
					'description' => __( 'Se a consulta aos Correios falhar, o cliente vê este valor fixo em vez de ficar sem opção de entrega. Zero desliga a reserva (e então o cliente pode ver "sem método de entrega").', 'mineires-correios' ),
					'default'     => '18',
				),
			);
		}

		/** Lê "03298|PAC" linha a linha. */
		public function servicos() {
			$lista = array();

			foreach ( preg_split( '/\r\n|\r|\n/', (string) $this->get_option( 'servicos', '' ) ) as $linha ) {
				$p = array_map( 'trim', explode( '|', $linha, 2 ) );

				if ( '' !== $p[0] && preg_match( '/^[0-9A-Za-z]{3,10}$/', $p[0] ) ) {
					$lista[ $p[0] ] = isset( $p[1] ) && '' !== $p[1] ? $p[1] : $p[0];
				}
			}

			return $lista;
		}

		public function calculate_shipping( $package = array() ) {
			$cep = mc_digitos( isset( $package['destination']['postcode'] ) ? $package['destination']['postcode'] : '' );

			if ( 8 !== strlen( $cep ) || ! mc_configurado() ) {
				return;
			}

			$itens = mc_itens_do_pacote( $package );

			if ( ! $itens ) {
				return;
			}

			$pacote   = mc_pacote_de_itens( $itens );
			$extra    = (int) $this->get_option( 'prazo_extra', 0 );
			$manuseio = mc_valor( $this->get_option( 'manuseio', 0 ) );
			$gratis   = mc_valor( $this->get_option( 'gratis_acima', 0 ) );
			$total    = isset( $package['contents_cost'] ) ? (float) $package['contents_cost'] : 0;
			$taxas    = array();

			foreach ( $this->servicos() as $codigo => $nome ) {
				$preco = mc_preco( $codigo, $cep, $pacote );

				if ( is_wp_error( $preco ) ) {
					mc_log( sprintf( 'Preço %s para %s: %s', $codigo, $cep, $preco->get_error_message() ) );
					continue;
				}

				$prazo = mc_prazo( $codigo, $cep );
				$rotulo = $nome;

				if ( ! is_wp_error( $prazo ) ) {
					$dias   = $prazo + $extra;
					$rotulo = sprintf( /* translators: 1: serviço, 2: dias */ _n( '%1$s (%2$d dia útil)', '%1$s (%2$d dias úteis)', $dias, 'mineires-correios' ), $nome, $dias );
				}

				$taxas[ $codigo ] = array( 'preco' => $preco + $manuseio, 'rotulo' => $rotulo );
			}

			if ( $taxas && $gratis > 0 && $total >= $gratis ) {
				// grátis só no mais barato
				uasort( $taxas, static function ( $a, $b ) { return $a['preco'] <=> $b['preco']; } );
				$primeiro = array_key_first( $taxas );
				$taxas[ $primeiro ]['preco']  = 0;
				$taxas[ $primeiro ]['rotulo'] .= ' — ' . __( 'frete grátis', 'mineires-correios' );
			}

			foreach ( $taxas as $codigo => $t ) {
				$this->add_rate( array(
					'id'        => $this->get_rate_id( $codigo ),
					'label'     => $t['rotulo'],
					'cost'      => $t['preco'],
					'meta_data' => array( 'mc_servico' => (string) $codigo ),
				) );
			}

			// A API falhou para todos os serviços: o cliente não fica sem entrega.
			if ( ! $taxas ) {
				$reserva = mc_valor( $this->get_option( 'reserva', 0 ) );

				if ( $reserva > 0 ) {
					$this->add_rate( array(
						'id'        => $this->get_rate_id( 'reserva' ),
						'label'     => $this->title,
						'cost'      => $reserva,
						'meta_data' => array( 'mc_servico' => (string) mc_cfg( 'servico_padrao', '03298' ) ),
					) );
				}
			}
		}
	}
}
