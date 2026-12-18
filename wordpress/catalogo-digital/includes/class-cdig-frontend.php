<?php
/**
 * Parte pública: a página do catálogo (/catalogo/), a janela sobre o site e o shortcode.
 */

defined( 'ABSPATH' ) || exit;

class Cdig_Frontend {

	/**
	 * Atributos que pedem aos otimizadores de JavaScript (LiteSpeed Cache, WP Rocket,
	 * Cloudflare Rocket Loader, Autoptimize) para não juntar, minificar nem atrasar o
	 * script: o clique no botão do catálogo precisa encontrá-lo carregado.
	 */
	const NO_OPTIMIZE = ' data-no-optimize="1" data-no-defer="1" data-no-minify="1" data-cfasync="false" nowprocket';

	public static function init() {
		add_action( 'parse_request', array( __CLASS__, 'route' ), 1 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_filter( 'script_loader_tag', array( __CLASS__, 'script_tag' ), 10, 2 );
		add_shortcode( 'catalogo_digital', array( __CLASS__, 'shortcode' ) );
	}

	/** O script da janela (e a configuração dele, que vem junto) fica de fora das otimizações. */
	public static function script_tag( $tag, $handle ) {
		if ( 'cdig-modal' !== $handle ) {
			return $tag;
		}
		return preg_replace( '/<script\b(?![^>]*data-no-optimize)/', '<script' . self::NO_OPTIMIZE, $tag );
	}

	/* ------------------------------------------------------------------ */
	/* Qual catálogo e em que endereço                                    */
	/* ------------------------------------------------------------------ */

	/**
	 * Catálogo pedido: um identificador (pasta), um código de idioma (pt, en, es) ou
	 * vazio (= o do idioma da página). Devolve os dados do catálogo ou null.
	 */
	public static function resolve( $want = '' ) {
		$books = Cdig_Books::all();
		if ( ! $books ) {
			return null;
		}
		$map = Cdig_Settings::get( 'books' );
		if ( '' !== $want && ! isset( $map[ $want ] ) ) {
			// identificador de uma pasta (ex.: folder-2027)
			return isset( $books[ $want ] ) ? $books[ $want ] : null;
		}
		$lang  = '' !== $want && 'default' !== $want ? $want : Cdig_Settings::current_lang();
		$tries = array( isset( $map[ $lang ] ) ? $map[ $lang ] : '', $lang, $map['default'] );
		foreach ( $tries as $id ) {
			if ( $id && isset( $books[ $id ] ) ) {
				return $books[ $id ];
			}
		}
		// nenhum configurado: o primeiro do mesmo idioma, ou o primeiro de todos
		foreach ( $books as $b ) {
			if ( isset( $b['lang'] ) && $b['lang'] === $lang ) {
				return $b;
			}
		}
		return reset( $books );
	}

	/** Endereço do catálogo do idioma da página atual. */
	public static function current_url() {
		$lang = Cdig_Settings::current_lang();
		$book = self::resolve( '' );
		$map  = Cdig_Settings::get( 'books' );
		if ( ! $book || $book['id'] === $map['default'] ) {
			return self::url();
		}
		return self::url( isset( $map[ $lang ] ) && $map[ $lang ] === $book['id'] ? $lang : $book['id'] );
	}

	/** Endereço público de um catálogo ('' = o do idioma do visitante). */
	public static function url( $id = '' ) {
		$slug = Cdig_Settings::get( 'slug' );
		if ( ! get_option( 'permalink_structure' ) ) {
			return add_query_arg( 'catalogo_digital', $id ? $id : $slug, home_url( '/' ) );
		}
		return home_url( user_trailingslashit( $slug . ( $id ? '/' . $id : '' ) ) );
	}

	/** Endereços de cada idioma configurado, para a janela sobre o site. */
	private static function lang_urls() {
		$out = array();
		foreach ( Cdig_Settings::get( 'books' ) as $lang => $id ) {
			if ( 'default' !== $lang && $id && Cdig_Books::get( $id ) ) {
				$out[ $lang ] = self::url( $lang );
			}
		}
		foreach ( Cdig_Books::all() as $id => $b ) {
			$out[ $id ] = self::url( $id );
		}
		return $out;
	}

	/* ------------------------------------------------------------------ */
	/* Página do catálogo                                                 */
	/* ------------------------------------------------------------------ */

	/**
	 * Atende /catalogo/, /catalogo/<id-ou-idioma>/, /<idioma>/catalogo/ e
	 * ?catalogo_digital=<id> (este último funciona com qualquer tipo de link permanente).
	 */
	public static function route( $wp ) {
		$want = null;
		if ( isset( $_GET['catalogo_digital'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			$want = sanitize_key( wp_unslash( $_GET['catalogo_digital'] ) ); // phpcs:ignore WordPress.Security.NonceVerification
			if ( Cdig_Settings::get( 'slug' ) === $want ) {
				$want = '';
			}
		} else {
			$path = trim( (string) $wp->request, '/' );
			if ( '' === $path ) {
				$path = self::request_path();
			}
			$slug = preg_quote( Cdig_Settings::get( 'slug' ), '#' );
			if ( '' === $path || ! preg_match( '#^(?:([a-z]{2})/)?' . $slug . '(?:/([a-z0-9_-]+))?$#', $path, $m ) ) {
				return;
			}
			$want = ! empty( $m[2] ) ? $m[2] : ( ! empty( $m[1] ) ? $m[1] : '' );
			// sem catálogo para este endereço: o WordPress segue normalmente (uma página
			// /catalogo/ que já exista no site, por exemplo, continua funcionando)
			if ( ! self::resolve( $want ) ) {
				return;
			}
		}
		self::render( $want );
	}

	/** Caminho pedido, relativo ao endereço do site (quando o WordPress não o calculou). */
	private static function request_path() {
		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$path = (string) wp_parse_url( $uri, PHP_URL_PATH );
		$home = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		if ( $home && 0 === strpos( $path, $home ) ) {
			$path = substr( $path, strlen( $home ) );
		}
		$path = trim( rawurldecode( $path ), '/' );
		return preg_replace( '#^index\.php/?#', '', $path );
	}

	private static function render( $want ) {
		$book = self::resolve( $want );
		if ( ! $book ) {
			status_header( 404 );
			nocache_headers();
			header( 'Content-Type: text/html; charset=utf-8' );
			$admin = current_user_can( 'manage_options' ) ? admin_url( 'admin.php?page=catalogo-digital' ) : '';
			echo '<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">';
			echo '<title>' . esc_html__( 'Catálogo não encontrado', 'catalogo-digital' ) . '</title>';
			echo '<div style="font:16px/1.5 system-ui,sans-serif;max-width:560px;margin:15vh auto;padding:0 20px;color:#333">';
			echo '<h1 style="font-size:22px">Catálogo não encontrado</h1>';
			echo '<p><a href="' . esc_url( home_url( '/' ) ) . '">' . esc_html( get_bloginfo( 'name' ) ) . '</a></p>';
			if ( $admin ) {
				echo '<p>Envie um catálogo em <a href="' . esc_url( $admin ) . '">Catálogo Digital</a>.</p>';
			}
			echo '</div>';
			exit;
		}

		$embed = isset( $_GET['embed'] ) ? sanitize_key( wp_unslash( $_GET['embed'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$lang  = isset( $book['lang'] ) && isset( Cdig_Settings::LANGS[ $book['lang'] ] ) ? $book['lang'] : 'pt';
		$ver   = isset( $book['version'] ) ? rawurlencode( (string) $book['version'] ) : '1';

		// endereço "oficial" desta página: pelo idioma, se este for o catálogo do idioma
		$map       = Cdig_Settings::get( 'books' );
		$canonical = self::url( isset( $map[ $lang ] ) && $map[ $lang ] === $book['id'] ? ( $map['default'] === $book['id'] ? '' : $lang ) : $book['id'] );

		// O book.json NÃO vai embutido: o visualizador sempre o busca atualizado. Assim, se
		// esta página ficar num cache (LiteSpeed, Cloudflare...), um catálogo novo enviado
		// com o mesmo identificador aparece certo mesmo antes de o cache ser limpo.
		$title = isset( $book['title'] ) ? (string) $book['title'] : get_bloginfo( 'name' );
		$data  = array(
			'base'              => $book['url'],
			'lang'              => $lang,
			'shareUrl'          => $canonical,
			'homeUrl'           => home_url( '/' ),
			'embed'             => '1' === $embed,
			'inline'            => 'inline' === $embed,
			'keepDocumentTitle' => true,
		);
		$pdf_over = Cdig_Settings::get( 'pdf' );
		if ( ! empty( $pdf_over[ $book['id'] ] ) ) {
			$data['pdf'] = $pdf_over[ $book['id'] ]; // PDF escolhido no painel, no lugar do que veio no .zip
		}
		$langs = self::lang_switch( $book );
		if ( count( $langs ) > 1 ) {
			$data['langs'] = $langs; // seletor PT / EN / ES no topo do catálogo
		}

		$view = array(
			'book'      => $book,
			'config'    => $data,
			'lang'      => $lang,
			'title'     => $title,
			'doc_title' => $title . ' – ' . get_bloginfo( 'name' ),
			'desc'      => isset( $book['description'] ) ? (string) $book['description'] : '',
			'canonical' => $canonical,
			'cover'     => file_exists( $book['dir'] . '/cover.jpg' ) ? $book['url'] . 'cover.jpg?v=' . $ver : '',
			'first'     => $book['url'] . str_replace( '{n}', '1', $book['sizes'][0]['path'] ) . '?v=' . $ver,
			'accent'    => Cdig_Settings::get( 'accent' ),
			'head'      => Cdig_Settings::get( 'head' ),
			'embed'     => $embed,
			'assets'    => CDIG_URL . 'viewer/',
			'asset_ver' => self::asset_version(),
		);

		// a página do catálogo já vem otimizada: os plugins de cache podem guardá-la, mas não
		// devem reescrever os scripts dela (juntar, atrasar até um clique etc.)
		if ( ! defined( 'LITESPEED_NO_OPTM' ) ) {
			define( 'LITESPEED_NO_OPTM', true );
		}
		if ( ! defined( 'DONOTROCKETOPTIMIZE' ) ) {
			define( 'DONOTROCKETOPTIMIZE', true );
		}
		if ( ! defined( 'DONOTMINIFY' ) ) {
			define( 'DONOTMINIFY', true );
		}
		add_filter( 'autoptimize_filter_noptimize', '__return_true' );

		status_header( 200 );
		header( 'Content-Type: text/html; charset=utf-8' );
		if ( $embed ) {
			header( 'X-Robots-Tag: noindex' );
		}
		self::template( 'viewer.php', $view );
		exit;
	}

	/**
	 * O mesmo catálogo nos outros idiomas, para o seletor do topo: só os catálogos
	 * configurados como "catálogo do idioma" (um catálogo avulso, como um folder, não tem).
	 */
	private static function lang_switch( $book ) {
		$map  = Cdig_Settings::get( 'books' );
		$out  = array();
		$seen = array();
		$in   = false;
		foreach ( Cdig_Settings::LANGS as $code => $name ) {
			$id = isset( $map[ $code ] ) ? $map[ $code ] : '';
			if ( ! $id || isset( $seen[ $id ] ) || ! Cdig_Books::get( $id ) ) {
				continue; // sem catálogo, ou o mesmo catálogo já listado em outro idioma
			}
			$seen[ $id ] = true;
			$in          = $in || $id === $book['id'];
			$out[] = array(
				'code' => $code,
				'name' => $name,
				'url'  => self::url( $map['default'] === $id ? '' : $code ),
			);
		}
		return $in ? $out : array();
	}

	/** Versão dos arquivos do visualizador (gravada por tools/build_plugin.py). */
	private static function asset_version() {
		$file = CDIG_DIR . 'viewer/version.txt';
		$ver  = is_readable( $file ) ? trim( (string) file_get_contents( $file ) ) : '';
		return $ver ? $ver : CDIG_VERSION;
	}

	public static function template( $name, $view ) {
		extract( $view, EXTR_SKIP ); // phpcs:ignore WordPress.PHP.DontExtract
		include CDIG_DIR . 'templates/' . $name;
	}

	/* ------------------------------------------------------------------ */
	/* Janela sobre o site                                                */
	/* ------------------------------------------------------------------ */

	public static function enqueue() {
		if ( ! Cdig_Books::all() ) {
			return;
		}
		$lang = Cdig_Settings::current_lang();
		wp_enqueue_script( 'cdig-modal', CDIG_URL . 'assets/modal.js', array(), cdig_asset_ver( 'assets/modal.js' ), array( 'in_footer' => true, 'strategy' => 'defer' ) );
		wp_add_inline_script(
			'cdig-modal',
			'window.CDIG=' . wp_json_encode(
				array(
					'url'      => self::current_url(),
					'urls'     => self::lang_urls(),
					'lang'     => $lang,
					'slug'     => Cdig_Settings::get( 'slug' ),
					'home'     => (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ),
					'takeover' => (bool) Cdig_Settings::get( 'takeover' ),
					'links'    => (bool) Cdig_Settings::get( 'links' ),
					'label'    => self::label( $lang, 'close' ),
				),
				JSON_HEX_TAG | JSON_HEX_AMP
			) . ';',
			'before'
		);
	}

	private static function label( $lang, $key ) {
		$t = array(
			'close' => array( 'pt' => 'Fechar catálogo', 'en' => 'Close catalog', 'es' => 'Cerrar catálogo' ),
			'open'  => array( 'pt' => 'Ver catálogo', 'en' => 'View catalog', 'es' => 'Ver catálogo' ),
			'frame' => array( 'pt' => 'Catálogo', 'en' => 'Catalog', 'es' => 'Catálogo' ),
		);
		return isset( $t[ $key ][ $lang ] ) ? $t[ $key ][ $lang ] : $t[ $key ]['pt'];
	}

	/* ------------------------------------------------------------------ */
	/* Shortcode                                                          */
	/* ------------------------------------------------------------------ */

	/**
	 * [catalogo_digital]                                  botão que abre o catálogo do idioma da página
	 * [catalogo_digital livro="en" texto="Catalog"]       outro catálogo / outro texto
	 * [catalogo_digital modo="link" pagina="12"]          link (abre na página 12)
	 * [catalogo_digital modo="embutido" altura="80vh"]    o catálogo dentro da página
	 */
	public static function shortcode( $atts ) {
		$a    = shortcode_atts(
			array(
				'livro'  => '',
				'modo'   => 'botao',
				'texto'  => '',
				'pagina' => '',
				'altura' => '80vh',
				'classe' => '',
			),
			$atts,
			'catalogo_digital'
		);
		$want = sanitize_key( $a['livro'] );
		$book = self::resolve( $want );
		if ( ! $book ) {
			return current_user_can( 'manage_options' ) ? '<p><em>[catalogo_digital: nenhum catálogo encontrado]</em></p>' : '';
		}
		$lang  = isset( $book['lang'] ) ? $book['lang'] : Cdig_Settings::current_lang();
		$id    = $want ? $want : '';
		$url   = $id ? self::url( $id ) : self::current_url();
		$page  = absint( $a['pagina'] );
		$hash  = $page > 1 ? '#p=' . $page : '';
		$text  = '' !== $a['texto'] ? $a['texto'] : self::label( $lang, 'open' );
		$class = trim( 'cdig-' . sanitize_html_class( $a['modo'] ) . ' ' . implode( ' ', array_map( 'sanitize_html_class', preg_split( '/\s+/', $a['classe'] ) ) ) );

		if ( 'embutido' === $a['modo'] ) {
			$height = preg_match( '/^\d+(\.\d+)?(px|vh|em|rem|%)$/', $a['altura'] ) ? $a['altura'] : '80vh';
			$src    = add_query_arg( 'embed', 'inline', $url ) . $hash;
			return sprintf(
				'<div class="%s" style="position:relative;height:%s;min-height:360px"><iframe src="%s" title="%s" loading="lazy" allow="fullscreen; clipboard-write; web-share" allowfullscreen style="position:absolute;inset:0;width:100%%;height:100%%;border:0;border-radius:6px"></iframe></div>',
				esc_attr( $class ),
				esc_attr( $height ),
				esc_url( $src ),
				esc_attr( isset( $book['title'] ) ? $book['title'] : self::label( $lang, 'frame' ) )
			);
		}
		if ( 'link' === $a['modo'] ) {
			return sprintf(
				'<a href="%s" class="%s" data-catalogo-digital="%s">%s</a>',
				esc_url( $url . $hash ),
				esc_attr( $class ),
				esc_attr( $id ),
				esc_html( $text )
			);
		}
		static $styled = false;
		$style = '';
		if ( ! $styled ) {
			$styled = true;
			$style  = '<style>.cdig-botao{display:inline-flex;align-items:center;gap:.5em;padding:.75em 1.4em;border:0;border-radius:6px;background:' . esc_attr( Cdig_Settings::get( 'accent' ) ) . ';color:#fff;font:inherit;font-weight:600;line-height:1.2;cursor:pointer;text-decoration:none;transition:filter .15s}.cdig-botao:hover{filter:brightness(1.1)}</style>';
		}
		return $style . sprintf(
			'<a href="%s" class="%s" role="button" data-catalogo-digital="%s"%s>%s</a>',
			esc_url( $url . $hash ),
			esc_attr( $class ),
			esc_attr( $id ),
			$page > 1 ? ' data-pagina="' . esc_attr( $page ) . '"' : '',
			esc_html( $text )
		);
	}
}
