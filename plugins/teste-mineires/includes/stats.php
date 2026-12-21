<?php
/**
 * Estatísticas do teste: quantos começaram, quantos terminaram, quantos
 * passaram, e o que aconteceu depois (cartão, impressão, compra).
 *
 * A conta fica em tm_stats_compute(), uma função pura que recebe as linhas
 * da tabela de tentativas — assim dá para testar sem o WordPress.
 *
 * @package TesteMineires
 */

defined( 'ABSPATH' ) || exit;

/* -------------------------------------------------------------------------
 * 1. Menu
 * ---------------------------------------------------------------------- */

function tm_stats_menu() {
	add_submenu_page(
		'edit.php?post_type=tm_question',
		__( 'Estatísticas do teste', 'teste-mineires' ),
		__( 'Estatísticas', 'teste-mineires' ),
		'manage_options',
		'tm-stats',
		'tm_stats_page'
	);
}
add_action( 'admin_menu', 'tm_stats_menu', 12 );

/* -------------------------------------------------------------------------
 * 2. A conta
 * ---------------------------------------------------------------------- */

/** Os períodos que o painel oferece: chave => dias (0 = desde o começo). */
function tm_stats_periodos() {
	return array(
		'hoje' => array( 'rotulo' => __( 'Hoje', 'teste-mineires' ), 'dias' => 1 ),
		'7'    => array( 'rotulo' => __( '7 dias', 'teste-mineires' ), 'dias' => 7 ),
		'30'   => array( 'rotulo' => __( '30 dias', 'teste-mineires' ), 'dias' => 30 ),
		'90'   => array( 'rotulo' => __( '90 dias', 'teste-mineires' ), 'dias' => 90 ),
		'tudo' => array( 'rotulo' => __( 'Tudo', 'teste-mineires' ), 'dias' => 0 ),
	);
}

/** Uma data do banco (UTC) no fuso do site. */
function tm_stats_data( $texto, $tz ) {
	if ( empty( $texto ) || '0000-00-00 00:00:00' === $texto ) {
		return null;
	}

	try {
		$d = new DateTime( $texto, new DateTimeZone( 'UTC' ) );
		$d->setTimezone( $tz );

		return $d;
	} catch ( Exception $e ) {
		return null;
	}
}

/**
 * Soma as linhas e devolve tudo o que o painel mostra.
 *
 * @param object[]     $rows         Linhas da tabela de tentativas.
 * @param DateTimeZone $tz           Fuso do site.
 * @param int          $agora        Hora de agora (timestamp).
 * @param int          $dias_grafico Quantos dias o gráfico mostra.
 * @param int          $abandono_h   Depois de quantas horas sem terminar conta como abandono.
 * @return array
 */
function tm_stats_compute( $rows, $tz, $agora, $dias_grafico = 30, $abandono_h = 2 ) {
	$r = array(
		'comecaram'        => 0,
		'concluiram'       => 0,
		'em_andamento'     => 0,
		'abandonaram'      => 0,
		'aprovados'        => 0,
		'reprovados'       => 0,
		'taxa'             => 0,
		'pessoas'          => 0,
		'pessoas_aprovadas' => 0,
		'sem_compra'       => 0,
		'compraram'        => 0,
		'tentativas_pessoa' => 0,
		'media_acertos'    => 0,
		'cartoes'          => 0,
		'impressos'        => 0,
		'por_dia'          => array(),
		'histograma'       => array(),
		'ufs'              => array(),
		'cidades'          => array(),
	);

	// O gráfico sempre mostra todos os dias da janela, mesmo os vazios.
	$hoje = new DateTime( '@' . (int) $agora );
	$hoje->setTimezone( $tz );

	for ( $i = $dias_grafico - 1; $i >= 0; $i-- ) {
		$d = clone $hoje;
		$d->modify( '-' . $i . ' day' );
		$r['por_dia'][ $d->format( 'Y-m-d' ) ] = array( 'fez' => 0, 'passou' => 0, 'reprovou' => 0 );
	}

	$emails        = array();
	$aprovados_em  = array();
	$compradores   = array();
	$soma_acertos  = 0;
	$conta_acertos = 0;

	foreach ( (array) $rows as $row ) {
		++$r['comecaram'];

		$email = strtolower( trim( (string) $row->email ) );

		if ( '' !== $email ) {
			$emails[ $email ] = true;
		}

		$terminou = ! empty( $row->finished_at );
		$passou   = $terminou && (int) $row->passed === 1;

		if ( $terminou ) {
			++$r['concluiram'];

			if ( $passou ) {
				++$r['aprovados'];

				if ( '' !== $email ) {
					$aprovados_em[ $email ] = true;
				}
			} else {
				++$r['reprovados'];
			}

			$nota = (int) $row->score;

			$r['histograma'][ $nota ] = isset( $r['histograma'][ $nota ] ) ? $r['histograma'][ $nota ] + 1 : 1;

			$soma_acertos += $nota;
			++$conta_acertos;
		} else {
			$ini = tm_stats_data( $row->started_at, $tz );

			if ( $ini && ( (int) $agora - $ini->getTimestamp() ) > $abandono_h * 3600 ) {
				++$r['abandonaram'];
			} else {
				++$r['em_andamento'];
			}
		}

		if ( $passou && ! empty( $row->emitted_at ) ) {
			++$r['cartoes'];
		}

		if ( $passou && ! empty( $row->printed_at ) ) {
			++$r['impressos'];
		}

		if ( $passou && (int) $row->used_order > 0 && '' !== $email ) {
			$compradores[ $email ] = true;
		}

		// O dia vale pela hora em que a pessoa começou.
		$dia = tm_stats_data( $row->started_at ? $row->started_at : $row->finished_at, $tz );

		if ( $dia && isset( $r['por_dia'][ $dia->format( 'Y-m-d' ) ] ) ) {
			$k = $dia->format( 'Y-m-d' );

			++$r['por_dia'][ $k ]['fez'];

			if ( $terminou ) {
				++$r['por_dia'][ $k ][ $passou ? 'passou' : 'reprovou' ];
			}
		}

		// De onde vêm e onde moram — só de quem terminou.
		if ( $terminou && ! empty( $row->data ) ) {
			$dados = json_decode( $row->data, true );

			if ( is_array( $dados ) ) {
				if ( ! empty( $dados['origem_uf'] ) ) {
					$uf = strtoupper( trim( (string) $dados['origem_uf'] ) );

					$r['ufs'][ $uf ] = isset( $r['ufs'][ $uf ] ) ? $r['ufs'][ $uf ] + 1 : 1;
				}

				if ( ! empty( $dados['cidade_atual'] ) ) {
					$c = trim( (string) $dados['cidade_atual'] );
					$c = function_exists( 'mb_convert_case' ) ? mb_convert_case( $c, MB_CASE_TITLE, 'UTF-8' ) : ucwords( $c );
					$k = function_exists( 'mb_strtolower' ) ? mb_strtolower( $c, 'UTF-8' ) : strtolower( $c );

					if ( ! isset( $r['cidades'][ $k ] ) ) {
						$r['cidades'][ $k ] = array( 'nome' => $c, 'n' => 0 );
					}

					++$r['cidades'][ $k ]['n'];
				}
			}
		}
	}

	$r['pessoas']           = count( $emails );
	$r['pessoas_aprovadas'] = count( $aprovados_em );
	$r['compraram']         = count( array_intersect_key( $compradores, $aprovados_em ) );
	$r['sem_compra']        = $r['pessoas_aprovadas'] - $r['compraram'];
	$r['taxa']              = $r['concluiram'] ? $r['aprovados'] * 100 / $r['concluiram'] : 0;
	$r['tentativas_pessoa'] = $r['pessoas'] ? $r['comecaram'] / $r['pessoas'] : 0;
	$r['media_acertos']     = $conta_acertos ? $soma_acertos / $conta_acertos : 0;

	ksort( $r['histograma'] );
	arsort( $r['ufs'] );

	uasort( $r['cidades'], static function ( $a, $b ) {
		return $b['n'] <=> $a['n'];
	} );

	return $r;
}

/** Percentual com uma casa só quando precisa. */
function tm_stats_pct( $parte, $todo ) {
	if ( ! $todo ) {
		return '0%';
	}

	$v = $parte * 100 / $todo;

	return ( abs( $v - round( $v ) ) < 0.05 ? number_format( $v, 0, ',', '.' ) : number_format( $v, 1, ',', '.' ) ) . '%';
}

/* -------------------------------------------------------------------------
 * 3. A página
 * ---------------------------------------------------------------------- */

/** Gráfico de barras por dia: aprovados em bordô, reprovados em cinza. */
function tm_stats_grafico( $por_dia ) {
	$dias = count( $por_dia );
	$max  = 1;

	foreach ( $por_dia as $d ) {
		$max = max( $max, $d['passou'] + $d['reprovou'] );
	}

	$l   = 900;
	$a   = 220;
	$pad = 28;
	$w   = ( $l - 2 * $pad ) / max( 1, $dias );
	$u   = ( $a - $pad - 24 ) / $max;

	$svg  = '<svg viewBox="0 0 ' . $l . ' ' . $a . '" role="img" aria-label="' . esc_attr__( 'Provas por dia', 'teste-mineires' ) . '" style="width:100%;height:auto;max-width:900px">';
	$svg .= '<line x1="' . $pad . '" y1="' . ( $a - $pad ) . '" x2="' . ( $l - $pad ) . '" y2="' . ( $a - $pad ) . '" stroke="#c3c4c7" />';
	$svg .= '<text x="' . $pad . '" y="14" font-size="11" fill="#646970">' . esc_html( $max ) . '</text>';

	$i = 0;

	foreach ( $por_dia as $dia => $d ) {
		$x   = $pad + $i * $w + $w * .15;
		$bw  = $w * .7;
		$hp  = $d['passou'] * $u;
		$hr  = $d['reprovou'] * $u;
		$base = $a - $pad;
		$tip = sprintf(
			/* translators: 1: data, 2: aprovados, 3: reprovados */
			__( '%1$s — %2$d aprovados, %3$d reprovados', 'teste-mineires' ),
			substr( $dia, 8, 2 ) . '/' . substr( $dia, 5, 2 ),
			$d['passou'],
			$d['reprovou']
		);

		$svg .= '<g><title>' . esc_html( $tip ) . '</title>';

		if ( $hr > 0 ) {
			$svg .= '<rect x="' . round( $x, 1 ) . '" y="' . round( $base - $hp - $hr, 1 ) . '" width="' . round( $bw, 1 ) . '" height="' . round( $hr, 1 ) . '" fill="#b9b2a6" />';
		}

		if ( $hp > 0 ) {
			$svg .= '<rect x="' . round( $x, 1 ) . '" y="' . round( $base - $hp, 1 ) . '" width="' . round( $bw, 1 ) . '" height="' . round( $hp, 1 ) . '" fill="#7d2436" />';
		}

		$svg .= '</g>';

		// Um rótulo a cada poucos dias, para não amontoar.
		$passo = $dias > 40 ? 10 : ( $dias > 14 ? 5 : 1 );

		if ( 0 === $i % $passo || $i === $dias - 1 ) {
			$svg .= '<text x="' . round( $x + $bw / 2, 1 ) . '" y="' . ( $a - 8 ) . '" font-size="11" text-anchor="middle" fill="#646970">' . esc_html( substr( $dia, 8, 2 ) . '/' . substr( $dia, 5, 2 ) ) . '</text>';
		}

		++$i;
	}

	return $svg . '</svg>';
}

/** Uma lista "nome — barra — número". */
function tm_stats_barras( $itens, $total, $cor = '#7d2436' ) {
	if ( ! $itens ) {
		return '<p class="description">' . esc_html__( 'Ainda sem dados.', 'teste-mineires' ) . '</p>';
	}

	$max = max( $itens );
	$out = '<table class="tm-st-barras">';

	foreach ( $itens as $nome => $n ) {
		$out .= '<tr><td class="n">' . esc_html( $nome ) . '</td>'
			. '<td class="b"><span style="width:' . round( $n * 100 / $max ) . '%;background:' . esc_attr( $cor ) . '"></span></td>'
			. '<td class="v">' . esc_html( $n ) . ' <small>' . esc_html( tm_stats_pct( $n, $total ) ) . '</small></td></tr>';
	}

	return $out . '</table>';
}

/** Lista de perguntas com o percentual de acerto: o texto em cima, a barra embaixo. */
function tm_stats_tabela_perguntas( $lista ) {
	if ( ! $lista ) {
		echo '<p class="description">' . esc_html__( 'Ainda sem respostas suficientes. Elas passam a ser contadas a partir das provas feitas depois desta atualização.', 'teste-mineires' ) . '</p>';
		return;
	}

	echo '<div class="tm-st-perg">';

	foreach ( $lista as $q ) {
		$texto = tm_question_text( $q['question_id'] );
		$cor   = $q['acerto'] < 40 ? '#b32d2e' : ( $q['acerto'] < 70 ? '#dba617' : '#1a7f37' );

		echo '<div class="tm-st-perg__item"><p>' . esc_html( $texto ) . '</p>'
			. '<div class="tm-st-perg__linha"><span class="b"><span style="width:' . max( 2, (int) round( $q['acerto'] ) ) . '%;background:' . esc_attr( $cor ) . '"></span></span>'
			. '<span class="v">' . esc_html( round( $q['acerto'] ) ) . '% <small>' . esc_html( sprintf( /* translators: %d: respostas */ __( 'de %d respostas', 'teste-mineires' ), $q['n'] ) ) . '</small></span></div></div>';
	}

	echo '</div>';
}

function tm_stats_page() {
	global $wpdb;

	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	// Lembrete para quem passou e não comprou.
	$aviso = '';

	if ( isset( $_POST['tm_lembrete'] ) && check_admin_referer( 'tm_lembrete' ) ) {
		$r     = tm_send_reminders( 40 );
		$aviso = sprintf(
			/* translators: 1: enviados, 2: falhas */
			_n( '%1$d lembrete enviado.', '%1$d lembretes enviados.', $r['enviados'], 'teste-mineires' ),
			$r['enviados']
		);

		if ( $r['falhas'] ) {
			/* translators: %d: falhas */
			$aviso .= ' ' . sprintf( __( '%d não saíram — confira o envio de e-mail do site.', 'teste-mineires' ), $r['falhas'] );
		}
	}

	$periodos = tm_stats_periodos();
	$escolha  = isset( $_GET['periodo'] ) ? sanitize_key( wp_unslash( $_GET['periodo'] ) ) : '30'; // phpcs:ignore WordPress.Security.NonceVerification

	if ( ! isset( $periodos[ $escolha ] ) ) {
		$escolha = '30';
	}

	$tz    = wp_timezone();
	$agora = time();
	$dias  = (int) $periodos[ $escolha ]['dias'];

	// "Hoje" conta desde a meia-noite do site, não as últimas 24 h.
	$onde  = '';
	$desde = '';

	if ( $dias > 0 ) {
		$ini = new DateTime( '@' . $agora );
		$ini->setTimezone( $tz );
		$ini->setTime( 0, 0, 0 );
		$ini->modify( '-' . ( $dias - 1 ) . ' day' );
		$ini->setTimezone( new DateTimeZone( 'UTC' ) );

		$desde = $ini->format( 'Y-m-d H:i:s' );
		$onde  = $wpdb->prepare( ' WHERE COALESCE(started_at, finished_at) >= %s', $desde );
	}

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL
	$rows = $wpdb->get_results( 'SELECT email, passed, score, started_at, finished_at, emitted_at, printed_at, used_order, data FROM ' . tm_table() . $onde );

	$grafico = ( 0 === $dias || $dias > 30 ) ? 30 : max( 7, $dias );
	$s       = tm_stats_compute( $rows, $tz, $agora, $grafico );

	$total_q = tm_total_questions();
	$minimo  = tm_pass_mark();

	$ranking   = tm_stats_ranking( tm_stats_respostas( $desde ), 5 );
	$a_lembrar = tm_reminder_count();
	?>
	<style>
		.tm-st{max-width:1100px}
		.tm-st-filtro{display:flex;gap:6px;margin:14px 0 18px;flex-wrap:wrap}
		.tm-st-filtro a{padding:6px 14px;border:1px solid #c3c4c7;border-radius:999px;background:#fff;text-decoration:none;color:#1d2327}
		.tm-st-filtro a.on{background:#7d2436;border-color:#7d2436;color:#fff}
		.tm-st-cards{display:grid;grid-template-columns:repeat(auto-fit,minmax(190px,1fr));gap:12px;margin-bottom:18px}
		.tm-st-card{background:#fff;border:1px solid #dcdcde;border-radius:8px;padding:16px 18px}
		.tm-st-card b{display:block;font-size:30px;line-height:1.1;color:#1d2327}
		.tm-st-card span{display:block;margin-top:6px;color:#50575e}
		.tm-st-card small{display:block;margin-top:4px;color:#787c82}
		.tm-st-card.ok b{color:#1a7f37}
		.tm-st-card.no b{color:#b32d2e}
		.tm-st-caixa{background:#fff;border:1px solid #dcdcde;border-radius:8px;padding:16px 18px;margin-bottom:18px}
		.tm-st-caixa h2{margin:0 0 10px;font-size:15px}
		.tm-st-dois{display:grid;grid-template-columns:repeat(auto-fit,minmax(320px,1fr));gap:18px}
		.tm-st-barras{width:100%;border-collapse:collapse}
		.tm-st-barras td{padding:4px 6px;vertical-align:middle}
		.tm-st-barras .n{width:34%;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;max-width:160px}
		.tm-st-barras .b{width:48%}
		.tm-st-barras .b span{display:block;height:12px;border-radius:6px;min-width:3px}
		.tm-st-barras .v{text-align:right;white-space:nowrap}
		.tm-st-barras small{color:#787c82}
		.tm-st-perg__item{padding:8px 0;border-top:1px solid #f0f0f1}
		.tm-st-perg__item:first-child{border-top:0;padding-top:0}
		.tm-st-perg__item p{margin:0 0 6px;line-height:1.4}
		.tm-st-perg__linha{display:flex;align-items:center;gap:10px}
		.tm-st-perg__linha .b{flex:1;display:block}
		.tm-st-perg__linha .b span{display:block;height:10px;border-radius:5px}
		.tm-st-perg__linha .v{white-space:nowrap}
		.tm-st-perg__linha small{color:#787c82}
		.tm-st-leg{display:flex;gap:16px;margin-top:6px;color:#50575e;font-size:12px}
		.tm-st-leg i{display:inline-block;width:10px;height:10px;border-radius:2px;margin-right:5px}
	</style>

	<div class="wrap tm-st">
		<h1><?php esc_html_e( 'Estatísticas do teste', 'teste-mineires' ); ?></h1>

		<?php if ( $aviso ) : ?>
			<div class="notice notice-success is-dismissible"><p><?php echo esc_html( $aviso ); ?></p></div>
		<?php endif; ?>

		<p class="description">
			<?php
			printf(
				/* translators: 1: total de perguntas, 2: mínimo para passar */
				esc_html__( 'A prova tem %1$d perguntas e quem acerta %2$d ou mais passa.', 'teste-mineires' ),
				(int) $total_q,
				(int) $minimo
			);
			?>
		</p>

		<nav class="tm-st-filtro" aria-label="<?php esc_attr_e( 'Período', 'teste-mineires' ); ?>">
			<?php foreach ( $periodos as $chave => $p ) : ?>
				<a class="<?php echo (string) $chave === (string) $escolha ? 'on' : ''; ?>"
					href="<?php echo esc_url( add_query_arg( array( 'post_type' => 'tm_question', 'page' => 'tm-stats', 'periodo' => $chave ), admin_url( 'edit.php' ) ) ); ?>">
					<?php echo esc_html( $p['rotulo'] ); ?>
				</a>
			<?php endforeach; ?>
		</nav>

		<div class="tm-st-cards">
			<div class="tm-st-card">
				<b><?php echo esc_html( number_format_i18n( $s['comecaram'] ) ); ?></b>
				<span><?php esc_html_e( 'começaram a prova', 'teste-mineires' ); ?></span>
				<small><?php echo esc_html( sprintf( __( '%d pessoas diferentes', 'teste-mineires' ), $s['pessoas'] ) ); ?></small>
			</div>
			<div class="tm-st-card">
				<b><?php echo esc_html( number_format_i18n( $s['concluiram'] ) ); ?></b>
				<span><?php esc_html_e( 'terminaram', 'teste-mineires' ); ?></span>
				<small>
					<?php
					echo esc_html( sprintf(
						/* translators: 1: abandonos, 2: em andamento */
						__( '%1$d abandonaram · %2$d fazendo agora', 'teste-mineires' ),
						$s['abandonaram'],
						$s['em_andamento']
					) );
					?>
				</small>
			</div>
			<div class="tm-st-card ok">
				<b><?php echo esc_html( number_format_i18n( $s['aprovados'] ) ); ?></b>
				<span><?php esc_html_e( 'passaram', 'teste-mineires' ); ?></span>
				<small><?php echo esc_html( tm_stats_pct( $s['aprovados'], $s['concluiram'] ) . ' ' . __( 'de quem terminou', 'teste-mineires' ) ); ?></small>
			</div>
			<div class="tm-st-card no">
				<b><?php echo esc_html( number_format_i18n( $s['reprovados'] ) ); ?></b>
				<span><?php esc_html_e( 'não passaram', 'teste-mineires' ); ?></span>
				<small><?php echo esc_html( tm_stats_pct( $s['reprovados'], $s['concluiram'] ) . ' ' . __( 'de quem terminou', 'teste-mineires' ) ); ?></small>
			</div>
			<div class="tm-st-card">
				<b><?php echo esc_html( number_format( $s['media_acertos'], 1, ',', '.' ) ); ?></b>
				<span><?php esc_html_e( 'acertos em média', 'teste-mineires' ); ?></span>
				<small><?php echo esc_html( sprintf( __( 'de %d perguntas', 'teste-mineires' ), $total_q ) ); ?></small>
			</div>
			<div class="tm-st-card">
				<b><?php echo esc_html( number_format( $s['tentativas_pessoa'], 1, ',', '.' ) ); ?></b>
				<span><?php esc_html_e( 'provas por pessoa', 'teste-mineires' ); ?></span>
				<small><?php esc_html_e( 'quem erra costuma tentar de novo', 'teste-mineires' ); ?></small>
			</div>
		</div>

		<div class="tm-st-caixa">
			<h2><?php esc_html_e( 'Depois da prova', 'teste-mineires' ); ?></h2>
			<div class="tm-st-cards" style="margin-bottom:0">
				<div class="tm-st-card">
					<b><?php echo esc_html( number_format_i18n( $s['pessoas_aprovadas'] ) ); ?></b>
					<span><?php esc_html_e( 'pessoas aprovadas', 'teste-mineires' ); ?></span>
					<small><?php esc_html_e( 'contando cada e-mail uma vez', 'teste-mineires' ); ?></small>
				</div>
				<div class="tm-st-card ok">
					<b><?php echo esc_html( number_format_i18n( $s['compraram'] ) ); ?></b>
					<span><?php esc_html_e( 'compraram o cartão', 'teste-mineires' ); ?></span>
					<small><?php echo esc_html( tm_stats_pct( $s['compraram'], $s['pessoas_aprovadas'] ) . ' ' . __( 'dos aprovados', 'teste-mineires' ) ); ?></small>
				</div>
				<div class="tm-st-card">
					<b><?php echo esc_html( number_format_i18n( $s['sem_compra'] ) ); ?></b>
					<span><?php esc_html_e( 'aprovados que ainda não compraram', 'teste-mineires' ); ?></span>
					<small><?php esc_html_e( 'bons para um lembrete por e-mail', 'teste-mineires' ); ?></small>
				</div>
				<div class="tm-st-card">
					<b><?php echo esc_html( number_format_i18n( $s['cartoes'] ) ); ?></b>
					<span><?php esc_html_e( 'cartões na fila de impressão', 'teste-mineires' ); ?></span>
					<small><?php echo esc_html( sprintf( __( '%d já impressos', 'teste-mineires' ), $s['impressos'] ) ); ?></small>
				</div>
			</div>
		</div>

		<div class="tm-st-caixa">
			<h2><?php esc_html_e( 'Lembrete para quem passou e não comprou', 'teste-mineires' ); ?></h2>
			<?php if ( $a_lembrar ) : ?>
				<form method="post" style="display:flex;gap:14px;align-items:center;flex-wrap:wrap">
					<?php wp_nonce_field( 'tm_lembrete' ); ?>
					<span>
						<?php
						echo esc_html( sprintf(
							/* translators: %d: pessoas */
							_n( '%d pessoa passou há mais de um dia, ainda tem a aprovação valendo e não pediu o cartão.', '%d pessoas passaram há mais de um dia, ainda têm a aprovação valendo e não pediram o cartão.', $a_lembrar, 'teste-mineires' ),
							$a_lembrar
						) );
						?>
					</span>
					<button type="submit" name="tm_lembrete" value="1" class="button button-primary" onclick="return confirm('<?php echo esc_js( __( 'Mandar o e-mail de lembrete agora? Cada pessoa recebe uma vez só.', 'teste-mineires' ) ); ?>')">
						<?php esc_html_e( 'Enviar lembrete', 'teste-mineires' ); ?>
					</button>
				</form>
				<p class="description" style="margin-top:8px"><?php esc_html_e( 'O e-mail avisa que falta pedir o cartão, diz até quando a aprovação vale e traz o botão para pedir. Saem até 40 por vez. Quem pagou mas não teve o pedido ligado à aprovação também pode receber — o texto avisa que, nesse caso, é só ignorar.', 'teste-mineires' ); ?></p>
			<?php else : ?>
				<p class="description" style="margin:0"><?php esc_html_e( 'Ninguém esperando: todo mundo que passou já pediu o cartão ou já foi lembrado.', 'teste-mineires' ); ?></p>
			<?php endif; ?>
		</div>

		<div class="tm-st-caixa">
			<h2>
				<?php
				echo esc_html( sprintf(
					/* translators: %d: dias */
					__( 'Provas por dia — últimos %d dias', 'teste-mineires' ),
					$grafico
				) );
				?>
			</h2>
			<?php echo tm_stats_grafico( $s['por_dia'] ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
			<div class="tm-st-leg">
				<span><i style="background:#7d2436"></i><?php esc_html_e( 'passaram', 'teste-mineires' ); ?></span>
				<span><i style="background:#b9b2a6"></i><?php esc_html_e( 'não passaram', 'teste-mineires' ); ?></span>
			</div>
		</div>

		<div class="tm-st-dois">
			<div class="tm-st-caixa">
				<h2><?php esc_html_e( 'Quantos acertos cada um fez', 'teste-mineires' ); ?></h2>
				<?php
				$hist = array();

				for ( $i = 0; $i <= $total_q; $i++ ) {
					if ( isset( $s['histograma'][ $i ] ) ) {
						$hist[ $i . ( $i >= $minimo ? ' ✓' : '' ) ] = $s['histograma'][ $i ];
					}
				}

				echo tm_stats_barras( $hist, $s['concluiram'] ); // phpcs:ignore WordPress.Security.EscapeOutput
				?>
				<p class="description"><?php esc_html_e( '✓ marca as notas que passam.', 'teste-mineires' ); ?></p>
			</div>

			<div class="tm-st-caixa">
				<h2><?php esc_html_e( 'De que estado vêm', 'teste-mineires' ); ?></h2>
				<?php echo tm_stats_barras( array_slice( $s['ufs'], 0, 10, true ), $s['concluiram'], '#2c7a8f' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
			</div>

			<div class="tm-st-caixa">
				<h2><?php esc_html_e( 'Onde moram hoje', 'teste-mineires' ); ?></h2>
				<?php
				$cid = array();

				foreach ( array_slice( $s['cidades'], 0, 10, true ) as $c ) {
					$cid[ $c['nome'] ] = $c['n'];
				}

				echo tm_stats_barras( $cid, $s['concluiram'], '#2c7a8f' ); // phpcs:ignore WordPress.Security.EscapeOutput
				?>
			</div>
		</div>

		<div class="tm-st-dois" style="grid-template-columns:repeat(auto-fit,minmax(460px,1fr))">
			<div class="tm-st-caixa">
			<h2><?php esc_html_e( 'Perguntas que mais derrubam', 'teste-mineires' ); ?></h2>
			<?php tm_stats_tabela_perguntas( array_slice( $ranking, 0, 10 ) ); ?>
			<p class="description"><?php esc_html_e( 'Só entram perguntas respondidas pelo menos 5 vezes. Muita gente errando a mesma pode ser pergunta difícil demais, ou resposta errada no cadastro.', 'teste-mineires' ); ?></p>
		</div>

		<div class="tm-st-caixa">
			<h2><?php esc_html_e( 'Perguntas mais fáceis', 'teste-mineires' ); ?></h2>
			<?php tm_stats_tabela_perguntas( array_reverse( array_slice( $ranking, -5 ) ) ); ?>
		</div>
		</div>
	</div>
	<?php
}
