<?php
/**
 * Banco de perguntas: tipo de conteúdo, campos e listagem no painel.
 *
 * @package TesteMineires
 */

defined( 'ABSPATH' ) || exit;

/** Registra o tipo "Perguntas do teste". */
function tm_register_question_cpt() {
	register_post_type( 'tm_question', array(
		'labels' => array(
			'name'               => __( 'Perguntas do teste', 'teste-mineires' ),
			'singular_name'      => __( 'Pergunta', 'teste-mineires' ),
			'menu_name'          => __( 'Teste de compra', 'teste-mineires' ),
			'add_new'            => __( 'Nova pergunta', 'teste-mineires' ),
			'add_new_item'       => __( 'Adicionar pergunta', 'teste-mineires' ),
			'edit_item'          => __( 'Editar pergunta', 'teste-mineires' ),
			'new_item'           => __( 'Nova pergunta', 'teste-mineires' ),
			'search_items'       => __( 'Buscar perguntas', 'teste-mineires' ),
			'not_found'          => __( 'Nenhuma pergunta cadastrada ainda.', 'teste-mineires' ),
			'all_items'          => __( 'Todas as perguntas', 'teste-mineires' ),
		),
		'public'              => false,
		'show_ui'             => true,
		'show_in_menu'        => true,
		'menu_icon'           => 'dashicons-forms',
		'menu_position'       => 27,
		'exclude_from_search' => true,
		'supports'            => array( 'title' ),
		'has_archive'         => false,
		'rewrite'             => false,
	) );
}
add_action( 'init', 'tm_register_question_cpt' );

/** Quantas perguntas estão publicadas. */
function tm_question_count() {
	$counts = wp_count_posts( 'tm_question' );
	return isset( $counts->publish ) ? (int) $counts->publish : 0;
}

/* -------------------------------------------------------------------------
 * Campos da pergunta
 * ---------------------------------------------------------------------- */

function tm_question_metabox() {
	add_meta_box(
		'tm_question_fields',
		__( 'Alternativas', 'teste-mineires' ),
		'tm_question_metabox_render',
		'tm_question',
		'normal',
		'high'
	);
}
add_action( 'add_meta_boxes', 'tm_question_metabox' );

function tm_question_metabox_render( $post ) {
	$options = get_post_meta( $post->ID, '_tm_options', true );
	$correct = (int) get_post_meta( $post->ID, '_tm_correct', true );

	if ( ! is_array( $options ) ) {
		$options = array( '', '', '', '' );
	}

	$options = array_pad( array_slice( $options, 0, 4 ), 4, '' );

	wp_nonce_field( 'tm_save_question', 'tm_question_nonce' );
	?>
	<style>
		.tm-opt { display: flex; align-items: center; gap: 12px; margin: 0 0 10px; }
		.tm-opt input[type="text"] { flex: 1; }
		.tm-opt label { display: flex; align-items: center; gap: 6px; white-space: nowrap; font-weight: 600; }
		.tm-help { color: #666; margin-top: 12px; }
	</style>

	<p><strong><?php esc_html_e( 'Escreva a pergunta no título, acima. Aqui vão as quatro alternativas — marque a correta.', 'teste-mineires' ); ?></strong></p>

	<?php foreach ( $options as $i => $value ) : ?>
		<div class="tm-opt">
			<label>
				<input type="radio" name="tm_correct" value="<?php echo esc_attr( $i ); ?>" <?php checked( $correct, $i ); ?> />
				<?php echo esc_html( chr( 65 + $i ) ); ?>
			</label>
			<input type="text" name="tm_options[]" value="<?php echo esc_attr( $value ); ?>" placeholder="<?php esc_attr_e( 'Texto da alternativa', 'teste-mineires' ); ?>" />
		</div>
	<?php endforeach; ?>

	<p class="tm-help">
		<?php esc_html_e( 'A ordem das alternativas é embaralhada a cada teste, e o gabarito nunca é enviado ao navegador — não dá para descobrir a resposta olhando o código da página.', 'teste-mineires' ); ?>
	</p>
	<?php
}

function tm_save_question( $post_id ) {
	if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
		return;
	}

	if ( ! isset( $_POST['tm_question_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['tm_question_nonce'] ) ), 'tm_save_question' ) ) {
		return;
	}

	if ( ! current_user_can( 'edit_post', $post_id ) ) {
		return;
	}

	$options = isset( $_POST['tm_options'] ) ? (array) wp_unslash( $_POST['tm_options'] ) : array();
	$options = array_map( 'sanitize_text_field', $options );
	$options = array_pad( array_slice( $options, 0, 4 ), 4, '' );

	$correct = isset( $_POST['tm_correct'] ) ? absint( $_POST['tm_correct'] ) : 0;
	$correct = min( 3, max( 0, $correct ) );

	update_post_meta( $post_id, '_tm_options', $options );
	update_post_meta( $post_id, '_tm_correct', $correct );
}
add_action( 'save_post_tm_question', 'tm_save_question' );

/* -------------------------------------------------------------------------
 * Colunas na lista
 * ---------------------------------------------------------------------- */

function tm_question_columns( $columns ) {
	return array(
		'cb'         => isset( $columns['cb'] ) ? $columns['cb'] : '',
		'title'      => __( 'Pergunta', 'teste-mineires' ),
		'tm_answer'  => __( 'Resposta correta', 'teste-mineires' ),
		'tm_status'  => __( 'Situação', 'teste-mineires' ),
		'date'       => __( 'Criada em', 'teste-mineires' ),
	);
}
add_filter( 'manage_tm_question_posts_columns', 'tm_question_columns' );

function tm_question_column( $column, $post_id ) {
	if ( 'tm_answer' === $column ) {
		$options = get_post_meta( $post_id, '_tm_options', true );
		$correct = (int) get_post_meta( $post_id, '_tm_correct', true );

		if ( is_array( $options ) && isset( $options[ $correct ] ) && '' !== $options[ $correct ] ) {
			echo '<strong>' . esc_html( chr( 65 + $correct ) ) . '.</strong> ' . esc_html( $options[ $correct ] );
		} else {
			echo '—';
		}
	}

	if ( 'tm_status' === $column ) {
		if ( tm_question_is_valid( $post_id ) ) {
			echo '<span style="color:#1d6479;font-weight:600">' . esc_html__( 'Pronta', 'teste-mineires' ) . '</span>';
		} else {
			echo '<span style="color:#c4272c;font-weight:600">' . esc_html__( 'Incompleta', 'teste-mineires' ) . '</span>';
		}
	}
}
add_action( 'manage_tm_question_posts_custom_column', 'tm_question_column', 10, 2 );

/** A pergunta tem título e as quatro alternativas preenchidas? */
function tm_question_is_valid( $post_id ) {
	$title   = get_the_title( $post_id );
	$options = get_post_meta( $post_id, '_tm_options', true );

	if ( ! $title || ! is_array( $options ) || count( $options ) < 4 ) {
		return false;
	}

	foreach ( $options as $option ) {
		if ( '' === trim( (string) $option ) ) {
			return false;
		}
	}

	return true;
}

/** IDs das perguntas válidas e publicadas. */
function tm_valid_question_ids() {
	$ids = get_posts( array(
		'post_type'      => 'tm_question',
		'post_status'    => 'publish',
		'posts_per_page' => -1,
		'fields'         => 'ids',
		'no_found_rows'  => true,
	) );

	return array_values( array_filter( $ids, 'tm_question_is_valid' ) );
}

/** Aviso quando faltam perguntas. */
function tm_questions_notice() {
	$screen = get_current_screen();

	if ( ! $screen || false === strpos( $screen->id, 'tm_question' ) ) {
		return;
	}

	$valid  = count( tm_valid_question_ids() );
	$needed = tm_total_questions();

	if ( $valid >= $needed ) {
		return;
	}

	printf(
		'<div class="notice notice-warning"><p>%s</p></div>',
		esc_html( sprintf(
			/* translators: 1: perguntas prontas, 2: necessárias */
			__( 'O teste sorteia %2$d perguntas, mas só há %1$d prontas. Enquanto faltarem perguntas, o teste fica indisponível e ninguém consegue comprar.', 'teste-mineires' ),
			$valid,
			$needed
		) )
	);
}
add_action( 'admin_notices', 'tm_questions_notice' );
