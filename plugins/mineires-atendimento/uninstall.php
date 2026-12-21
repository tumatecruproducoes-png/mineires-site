<?php
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;
// As anotações de atendimento ficam guardadas (tabela ma_contatos); só a mensagem é apagada.
delete_option( 'ma_mensagem' );
