<?php
/**
 * Template Name: Quero comprar em lote
 *
 * @package LivroUnico
 */

defined( 'ABSPATH' ) || exit;

get_header();
get_template_part( 'template-parts/form-page', null, array( 'type' => 'lote' ) );
get_footer();
