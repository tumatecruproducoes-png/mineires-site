<?php
/**
 * Template Name: Enviar expressão
 *
 * @package LivroUnico
 */

defined( 'ABSPATH' ) || exit;

get_header();
get_template_part( 'template-parts/form-page', null, array( 'type' => 'enviar' ) );
get_footer();
