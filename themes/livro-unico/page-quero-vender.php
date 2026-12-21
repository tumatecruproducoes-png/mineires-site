<?php
/**
 * Template Name: Quero vender
 *
 * @package LivroUnico
 */

defined( 'ABSPATH' ) || exit;

get_header();
get_template_part( 'template-parts/form-page', null, array( 'type' => 'vender' ) );
get_footer();
