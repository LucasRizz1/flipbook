<?php
/**
 * Configurações do plugin (opção cdig_settings) e idioma da página atual.
 */

defined( 'ABSPATH' ) || exit;

class Cdig_Settings {

	const OPTION = 'cdig_settings';

	/** Idiomas da interface do visualizador. */
	const LANGS = array(
		'pt' => 'Português',
		'en' => 'English',
		'es' => 'Español',
	);

	public static function defaults() {
		return array(
			'slug'     => 'catalogo',
			// catálogo de cada idioma do site (identificador da pasta); 'default' = sem idioma
			'books'    => array(
				'default' => 'pt',
				'pt'      => 'pt',
				'en'      => 'en',
				'es'      => 'es',
			),
			'takeover' => 1, // abre este catálogo nos botões data-catalog-flipbook do tema
			'links'    => 1, // links para /catalogo/ abrem numa janela sobre o site
			'accent'   => '#0074ff',
			'pdf'      => array(), // identificador => endereço de um PDF (no lugar do que veio no .zip)
			'head'     => '',      // código extra no <head> do catálogo (ex.: Google Analytics)
		);
	}

	public static function get( $key = null ) {
		static $cache = null;
		if ( null === $cache || null === $key ) {
			$saved = get_option( self::OPTION, array() );
			$cache = self::merge( self::defaults(), is_array( $saved ) ? $saved : array() );
		}
		return null === $key ? $cache : ( isset( $cache[ $key ] ) ? $cache[ $key ] : null );
	}

	private static function merge( $base, $over ) {
		foreach ( $over as $k => $v ) {
			if ( is_array( $v ) && isset( $base[ $k ] ) && is_array( $base[ $k ] ) ) {
				$base[ $k ] = self::merge( $base[ $k ], $v );
			} else {
				$base[ $k ] = $v;
			}
		}
		return $base;
	}

	/** Limpa o que vem do formulário de configurações (o options.php já tirou as barras). */
	public static function sanitize( $in ) {
		$old = self::get();
		$out = self::defaults();
		$in  = is_array( $in ) ? $in : array();
		$str = function ( $v ) {
			return is_string( $v ) ? $v : '';
		};

		$slug        = isset( $in['slug'] ) ? sanitize_title( $str( $in['slug'] ) ) : $old['slug'];
		$out['slug'] = $slug ? $slug : 'catalogo';

		foreach ( array_keys( $out['books'] ) as $lang ) {
			$id                   = isset( $in['books'][ $lang ] ) ? sanitize_key( $str( $in['books'][ $lang ] ) ) : '';
			$out['books'][ $lang ] = Cdig_Books::valid_id( $id ) ? $id : '';
		}

		$out['takeover'] = empty( $in['takeover'] ) ? 0 : 1;
		$out['links']    = empty( $in['links'] ) ? 0 : 1;

		$accent        = isset( $in['accent'] ) ? sanitize_hex_color( $str( $in['accent'] ) ) : '';
		$out['accent'] = $accent ? $accent : $old['accent'];

		$out['pdf'] = array();
		if ( isset( $in['pdf'] ) && is_array( $in['pdf'] ) ) {
			foreach ( $in['pdf'] as $id => $url ) {
				$id  = sanitize_key( (string) $id );
				$url = esc_url_raw( trim( $str( $url ) ) );
				if ( $url && Cdig_Books::valid_id( $id ) ) {
					$out['pdf'][ $id ] = $url;
				}
			}
		}

		// código no <head>: só quem pode publicar HTML sem filtro
		if ( current_user_can( 'unfiltered_html' ) ) {
			$out['head'] = isset( $in['head'] ) ? trim( $str( $in['head'] ) ) : '';
		} else {
			$out['head'] = $old['head'];
		}
		return $out;
	}

	public static function update( $values ) {
		update_option( self::OPTION, self::merge( self::get(), $values ) );
		self::get( null ); // recarrega o cache
	}

	/**
	 * Idioma da página que está sendo vista (2 letras): Polylang, WPML, TranslatePress
	 * ou o idioma do WordPress.
	 */
	public static function current_lang() {
		$lang = '';
		if ( function_exists( 'pll_current_language' ) ) {
			$lang = (string) pll_current_language( 'slug' );
		}
		if ( ! $lang && has_filter( 'wpml_current_language' ) ) {
			$lang = (string) apply_filters( 'wpml_current_language', null );
		}
		if ( ! $lang && ! empty( $GLOBALS['TRP_LANGUAGE'] ) ) {
			$lang = (string) $GLOBALS['TRP_LANGUAGE'];
		}
		if ( ! $lang ) {
			$lang = function_exists( 'determine_locale' ) ? determine_locale() : get_locale();
		}
		return strtolower( substr( $lang, 0, 2 ) );
	}
}
