<?php
/**
 * Manutenção do teste: o que cada pergunta faz com as pessoas, o lembrete
 * para quem passou e não comprou, e a limpeza de dados antigos.
 *
 * @package TesteMineires
 */

defined( 'ABSPATH' ) || exit;

/* -------------------------------------------------------------------------
 * 1. Resposta por resposta
 * ---------------------------------------------------------------------- */

/** Nome da tabela de respostas. */
function tm_answers_table() {
	global $wpdb;
	return $wpdb->prefix . 'tm_answers';
}

/**
 * Anota uma resposta. Serve para descobrir quais perguntas derrubam mais
 * gente — nada aqui muda o resultado da prova.
 *
 * @param int $attempt_id  Tentativa.
 * @param int $question_id Pergunta.
 * @param int $position    Posição da pergunta na prova (0, 1, 2…).
 * @param int $result      1 = acertou, 0 = errou, 2 = não respondeu a tempo.
 */
function tm_log_answer( $attempt_id, $question_id, $position, $result ) {
	global $wpdb;

	if ( ! $attempt_id || ! $question_id ) {
		return;
	}

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$wpdb->insert( tm_answers_table(), array(
		'attempt_id'  => (int) $attempt_id,
		'question_id' => (int) $question_id,
		'position'    => (int) $position,
		'result'      => (int) $result,
		'answered_at' => gmdate( 'Y-m-d H:i:s' ),
	) );
}

/**
 * Ordena as perguntas da mais difícil para a mais fácil.
 *
 * @param object[] $linhas Cada linha: question_id, n, certas, erradas, sem_resposta.
 * @param int      $minimo Perguntas respondidas menos vezes que isso ficam de fora,
 *                         porque duas respostas não provam nada.
 * @return array[] question_id, n, certas, erradas, sem_resposta, acerto (0–100).
 */
function tm_stats_ranking( $linhas, $minimo = 5 ) {
	$lista = array();

	foreach ( (array) $linhas as $l ) {
		$n = (int) $l->n;

		if ( $n < $minimo ) {
			continue;
		}

		$lista[] = array(
			'question_id'  => (int) $l->question_id,
			'n'            => $n,
			'certas'       => (int) $l->certas,
			'erradas'      => (int) $l->erradas,
			'sem_resposta' => (int) $l->sem_resposta,
			'acerto'       => (int) $l->certas * 100 / $n,
		);
	}

	usort( $lista, static function ( $a, $b ) {
		return array( $a['acerto'], -$a['n'] ) <=> array( $b['acerto'], -$b['n'] );
	} );

	return $lista;
}

/** As linhas que alimentam o ranking, no período pedido. */
function tm_stats_respostas( $desde_utc = '' ) {
	global $wpdb;

	$onde = '';

	if ( '' !== $desde_utc ) {
		$onde = $wpdb->prepare( ' WHERE a.answered_at >= %s', $desde_utc );
	}

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL
	return $wpdb->get_results(
		'SELECT a.question_id AS question_id, COUNT(*) AS n,'
		. ' SUM(CASE WHEN a.result = 1 THEN 1 ELSE 0 END) AS certas,'
		. ' SUM(CASE WHEN a.result = 0 THEN 1 ELSE 0 END) AS erradas,'
		. ' SUM(CASE WHEN a.result = 2 THEN 1 ELSE 0 END) AS sem_resposta'
		. ' FROM ' . tm_answers_table() . ' a' . $onde . ' GROUP BY a.question_id'
	);
}

/* -------------------------------------------------------------------------
 * 2. Lembrete para quem passou e não comprou
 * ---------------------------------------------------------------------- */

/** Quanto tempo depois de passar o lembrete pode sair (horas). */
function tm_reminder_after_hours() {
	return (int) apply_filters( 'tm_reminder_after_hours', 24 );
}

/** Condição SQL de quem merece o lembrete. */
function tm_reminder_where() {
	global $wpdb;

	$t = tm_table();

	return $wpdb->prepare(
		"t.passed = 1 AND t.used_order = 0 AND t.reminded_at IS NULL AND t.email <> ''"
		. ' AND t.expires_at > %s AND t.finished_at <= %s'
		// quem já comprou, em qualquer aprovação, não precisa de lembrete
		. " AND NOT EXISTS ( SELECT 1 FROM {$t} b WHERE b.email = t.email AND b.used_order > 0 )"
		// um lembrete por e-mail: só a aprovação mais recente
		. " AND t.id = ( SELECT MAX(l.id) FROM {$t} l WHERE l.email = t.email AND l.passed = 1 )",
		gmdate( 'Y-m-d H:i:s' ),
		gmdate( 'Y-m-d H:i:s', time() - tm_reminder_after_hours() * HOUR_IN_SECONDS )
	);
}

/** Quantos estão esperando um lembrete. */
function tm_reminder_count() {
	global $wpdb;

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL
	return (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . tm_table() . ' t WHERE ' . tm_reminder_where() );
}

/** O e-mail do lembrete. */
function tm_send_reminder_email( $attempt ) {
	$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
	$link = tm_unlock_link( $attempt );
	$nome = $attempt->name ? $attempt->name : __( 'candidato', 'teste-mineires' );
	$ate  = $attempt->expires_at ? date_i18n( 'd/m/Y', strtotime( $attempt->expires_at . ' +0000' ) ) : '';

	$subject = sprintf(
		/* translators: %s: nome do site */
		__( '[%s] Seu UAI Card ainda está esperando por você', 'teste-mineires' ),
		$site
	);

	$body = '<div style="background:#f6eedf;padding:24px"><div style="max-width:520px;margin:0 auto;background:#fff;border:1px solid #e3d5bd;border-radius:8px;padding:24px;font:400 15px/1.6 Arial,sans-serif;color:#2a1f23">'
		. '<p style="margin:0 0 6px;font:600 11px/1 Arial,sans-serif;letter-spacing:.14em;text-transform:uppercase;color:#7d2436">' . esc_html__( 'Secretaria de Imigração de Minas Gerais', 'teste-mineires' ) . '</p>'
		. '<h2 style="margin:0 0 12px;font:600 20px/1.3 Georgia,serif;color:#5d1927">' . esc_html__( 'Falta só pedir o seu cartão', 'teste-mineires' ) . '</h2>'
		. '<p>' . esc_html( sprintf(
			/* translators: %s: nome */
			__( '%s, você passou na prova de mineiridade, mas o seu UAI Card ainda não foi pedido.', 'teste-mineires' ),
			$nome
		) ) . '</p>'
		. ( $ate ? '<p>' . esc_html( sprintf(
			/* translators: %s: data */
			__( 'A sua aprovação vale até %s. Depois disso é preciso fazer a prova de novo.', 'teste-mineires' ),
			$ate
		) ) . '</p>' : '' )
		. '<p style="margin:22px 0"><a href="' . esc_url( $link ) . '" style="display:inline-block;background:#7d2436;color:#fff;text-decoration:none;padding:14px 22px;border-radius:999px;font-weight:600">'
		. esc_html__( 'Pedir meu UAI Card', 'teste-mineires' ) . '</a></p>'
		. '<p style="font-size:12px;color:#7a6a6e">' . esc_html__( 'Não compartilhe este link: ele libera a emissão de um cartão. O UAI Card é um documento afetivo, sem valor legal. Se você já pediu o seu, pode ignorar esta mensagem.', 'teste-mineires' ) . '</p>'
		. '</div></div>';

	return wp_mail( $attempt->email, $subject, $body, array( 'Content-Type: text/html; charset=UTF-8' ) );
}

/**
 * Manda o lembrete para quem está esperando. Cada pessoa recebe uma vez só.
 *
 * @param int $limite Quantos no máximo, para não estourar o limite de envio da hospedagem.
 * @return array enviados, falhas.
 */
function tm_send_reminders( $limite = 40 ) {
	global $wpdb;

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL
	$linhas = $wpdb->get_results( 'SELECT t.* FROM ' . tm_table() . ' t WHERE ' . tm_reminder_where() . ' ORDER BY t.finished_at ASC LIMIT ' . (int) $limite );

	$r = array( 'enviados' => 0, 'falhas' => 0 );

	foreach ( (array) $linhas as $a ) {
		// Marca antes de mandar: se o servidor travar no meio, ninguém recebe duas vezes.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->update( tm_table(), array( 'reminded_at' => gmdate( 'Y-m-d H:i:s' ) ), array( 'id' => (int) $a->id ) );

		if ( tm_send_reminder_email( $a ) ) {
			++$r['enviados'];
		} else {
			++$r['falhas'];
		}
	}

	return $r;
}

/* -------------------------------------------------------------------------
 * 3. Limpeza de dados antigos
 * ---------------------------------------------------------------------- */

/** Depois de quantos dias as provas que não passaram são apagadas. 0 = nunca. */
function tm_retention_days() {
	return max( 0, (int) tm_opt( 'tm_retention_days', 0 ) );
}

/**
 * Apaga as provas que NÃO passaram (e as abandonadas) mais antigas que $dias,
 * com a foto e as respostas. Quem passou nunca entra aqui: o cartão depende
 * desses dados.
 *
 * @param int $dias Idade mínima.
 * @return array provas, fotos.
 */
function tm_purge_old( $dias ) {
	global $wpdb;

	$r = array( 'provas' => 0, 'fotos' => 0 );

	if ( $dias < 1 ) {
		return $r;
	}

	$corte = gmdate( 'Y-m-d H:i:s', time() - $dias * DAY_IN_SECONDS );
	$t     = tm_table();

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL
	$ids = $wpdb->get_results( $wpdb->prepare(
		"SELECT id, photo_id FROM {$t} WHERE passed = 0 AND COALESCE(finished_at, started_at) < %s LIMIT 500",
		$corte
	) );

	foreach ( (array) $ids as $l ) {
		if ( (int) $l->photo_id > 0 && function_exists( 'wp_delete_attachment' ) ) {
			// só apaga se for foto de candidato e nenhuma outra prova usar a mesma
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$outras = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$t} WHERE photo_id = %d AND id <> %d", (int) $l->photo_id, (int) $l->id ) );

			if ( ! $outras && get_post_meta( (int) $l->photo_id, '_tm_candidate_photo', true ) && wp_delete_attachment( (int) $l->photo_id, true ) ) {
				++$r['fotos'];
			}
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->delete( tm_answers_table(), array( 'attempt_id' => (int) $l->id ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->delete( $t, array( 'id' => (int) $l->id ) );

		++$r['provas'];
	}

	return $r;
}

/** Rotina diária: aplica a regra de retenção, se estiver ligada. */
function tm_run_daily() {
	$dias = tm_retention_days();

	if ( ! $dias ) {
		return;
	}

	$r = tm_purge_old( $dias );

	if ( $r['provas'] ) {
		update_option( 'tm_last_purge', array( 'quando' => gmdate( 'Y-m-d H:i:s' ), 'provas' => $r['provas'], 'fotos' => $r['fotos'] ), false );
	}
}
add_action( 'tm_daily', 'tm_run_daily' );

/** Agenda a rotina diária (o WordPress dispara sozinho). */
function tm_schedule_daily() {
	if ( ! wp_next_scheduled( 'tm_daily' ) ) {
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'tm_daily' );
	}
}

/** Desliga a rotina diária. */
function tm_unschedule_daily() {
	wp_clear_scheduled_hook( 'tm_daily' );
}
