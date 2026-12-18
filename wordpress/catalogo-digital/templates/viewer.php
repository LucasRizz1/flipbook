<?php
/**
 * Página do catálogo (tela inteira, sem o tema do site).
 *
 * Variáveis: $book, $config, $lang, $title, $doc_title, $desc, $canonical, $cover,
 * $first, $accent, $head, $embed, $assets, $asset_ver
 */

defined( 'ABSPATH' ) || exit;

$cdig_v   = rawurlencode( $asset_ver );
$cdig_app = CDIG_DIR . 'viewer/app.html';
?><!doctype html>
<html lang="<?php echo esc_attr( 'pt' === $lang ? 'pt-BR' : $lang ); ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, user-scalable=no, viewport-fit=cover">
<meta name="theme-color" content="#e9e9e9">
<title><?php echo esc_html( $doc_title ); ?></title>
<?php if ( $embed ) : ?>
<meta name="robots" content="noindex">
<?php endif; ?>
<link rel="canonical" href="<?php echo esc_url( $canonical ); ?>">
<?php if ( $desc ) : ?>
<meta name="description" content="<?php echo esc_attr( $desc ); ?>">
<?php endif; ?>
<meta property="og:type" content="website">
<meta property="og:site_name" content="<?php echo esc_attr( get_bloginfo( 'name' ) ); ?>">
<meta property="og:title" content="<?php echo esc_attr( $title ); ?>">
<?php if ( $desc ) : ?>
<meta property="og:description" content="<?php echo esc_attr( $desc ); ?>">
<?php endif; ?>
<meta property="og:url" content="<?php echo esc_url( $canonical ); ?>">
<?php if ( $cover ) : ?>
<meta property="og:image" content="<?php echo esc_url( $cover ); ?>">
<meta property="og:image:width" content="1200">
<meta property="og:image:height" content="630">
<meta name="twitter:card" content="summary_large_image">
<?php endif; ?>
<?php wp_site_icon(); ?>
<link rel="stylesheet" href="<?php echo esc_url( $assets . 'css/flipbook.css?ver=' . $cdig_v ); ?>">
<?php if ( $accent ) : ?>
<style>:root{--accent:<?php echo esc_html( $accent ); ?>}</style>
<?php endif; ?>
<link rel="modulepreload" href="<?php echo esc_url( $assets . 'js/flipbook.js?v=' . $cdig_v ); ?>">
<link rel="modulepreload" href="<?php echo esc_url( $assets . 'js/i18n.js?v=' . $cdig_v ); ?>">
<link rel="preload" as="image" href="<?php echo esc_url( $first ); ?>">
<script data-no-optimize="1" data-cfasync="false" nowprocket>window.FLIPBOOK_CONFIG=<?php echo wp_json_encode( $config, JSON_HEX_TAG | JSON_HEX_AMP ); ?>;
addEventListener('flipbook:page',function(e){var d={catalogo:<?php echo wp_json_encode( $book['id'], JSON_HEX_TAG | JSON_HEX_AMP ); ?>,pagina:e.detail.page};if(window.gtag)gtag('event','catalogo_pagina',d);else if(window.dataLayer)dataLayer.push(Object.assign({event:'catalogo_pagina'},d));});</script>
<?php
if ( $head ) {
	echo $head . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput -- código colado por um administrador (unfiltered_html)
}
?>
</head>
<body>
<?php
if ( is_readable( $cdig_app ) ) {
	readfile( $cdig_app );
} else {
	echo '<p style="font:16px system-ui;margin:40px">Visualizador ausente: reinstale o plugin Catálogo Digital.</p>';
}
?>
<script type="module" data-no-optimize="1" data-cfasync="false" nowprocket src="<?php echo esc_url( $assets . 'js/app.js?v=' . $cdig_v ); ?>"></script>
</body>
</html>
