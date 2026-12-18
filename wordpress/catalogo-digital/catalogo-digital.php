<?php
/**
 * Plugin Name:       Catálogo Digital (Flipbook)
 * Description:       Catálogo em formato de livro: virada de página realista, busca no texto, zoom sempre nítido e celular. Abre em /catalogo/ ou numa janela sobre o site.
 * Version:           1.0.0
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            DheyTécnica
 * Text Domain:       catalogo-digital
 *
 * Os catálogos ficam em wp-content/uploads/catalogo-digital/<identificador>/ e são
 * enviados pelo menu "Catálogo Digital" (um .zip gerado por tools/pdf2book.py --zip).
 */

defined( 'ABSPATH' ) || exit;

define( 'CDIG_VERSION', '1.0.0' );
define( 'CDIG_FILE', __FILE__ );
define( 'CDIG_DIR', plugin_dir_path( __FILE__ ) );
define( 'CDIG_URL', plugin_dir_url( __FILE__ ) );

/** Versão de um arquivo do plugin para o ?ver= (muda a cada atualização do plugin). */
function cdig_asset_ver( $rel ) {
	$time = @filemtime( CDIG_DIR . $rel ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
	return CDIG_VERSION . ( $time ? '.' . $time : '' );
}

require_once CDIG_DIR . 'includes/class-cdig-settings.php';
require_once CDIG_DIR . 'includes/class-cdig-books.php';
require_once CDIG_DIR . 'includes/class-cdig-frontend.php';
require_once CDIG_DIR . 'includes/class-cdig-admin.php';

Cdig_Frontend::init();
Cdig_Admin::init();

register_activation_hook( __FILE__, array( 'Cdig_Books', 'prepare_storage' ) );
