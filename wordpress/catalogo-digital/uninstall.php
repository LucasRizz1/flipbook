<?php
/**
 * Ao excluir o plugin pelo painel: apaga as configurações.
 * Os catálogos enviados (wp-content/uploads/catalogo-digital/) ficam no servidor;
 * apague a pasta pelo gerenciador de arquivos se não forem mais usados.
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'cdig_settings' );
