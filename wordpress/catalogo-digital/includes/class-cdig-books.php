<?php
/**
 * Catálogos instalados: cada um é uma pasta em uploads/catalogo-digital/<id>/ com o
 * book.json e as imagens geradas por tools/pdf2book.py.
 */

defined( 'ABSPATH' ) || exit;

class Cdig_Books {

	const DIR = 'catalogo-digital';

	/** Extensões aceitas dentro do .zip de um catálogo (o resto é descartado). */
	const ALLOWED = array( 'json', 'webp', 'jpg', 'jpeg', 'png', 'svg', 'pdf' );

	/** Pasta-base (sem barra no fim). */
	public static function base_dir() {
		$up = wp_upload_dir( null, false );
		return untrailingslashit( $up['basedir'] ) . '/' . self::DIR;
	}

	/** Endereço-base (sem barra no fim). */
	public static function base_url() {
		$up = wp_upload_dir( null, false );
		return set_url_scheme( untrailingslashit( $up['baseurl'] ) . '/' . self::DIR );
	}

	/**
	 * Identificador: letras minúsculas, números, hífen e sublinhado. Só números não vale
	 * (o PHP transformaria "2027" em chave numérica nas listas).
	 */
	public static function valid_id( $id ) {
		return is_string( $id ) && (bool) preg_match( '/^[a-z0-9][a-z0-9_-]{0,63}$/', $id ) && ! preg_match( '/^\d+$/', $id );
	}

	/** Cria a pasta dos catálogos com as regras de cache e tipos de arquivo. */
	public static function prepare_storage() {
		$dir = self::base_dir();
		if ( ! is_dir( $dir ) ) {
			wp_mkdir_p( $dir );
		}
		$ht = $dir . '/.htaccess';
		if ( is_dir( $dir ) && ( ! file_exists( $ht ) || false === strpos( (string) file_get_contents( $ht ), 'cdig:v2' ) ) ) {
			file_put_contents( $ht, self::htaccess() );
		}
		$up = $dir . '/.uploads';
		if ( ! is_dir( $up ) ) {
			wp_mkdir_p( $up );
		}
		if ( is_dir( $up ) && ! file_exists( $up . '/.htaccess' ) ) {
			file_put_contents( $up . '/.htaccess', "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n" );
			file_put_contents( $up . '/index.html', '' );
		}
		return is_dir( $dir ) && wp_is_writable( $dir );
	}

	private static function htaccess() {
		return <<<'HT'
# Catálogo Digital (cdig:v2) — gerado pelo plugin; pode ser apagado, ele é recriado.
<IfModule mod_mime.c>
	AddType image/webp .webp
	AddType image/svg+xml .svg
	AddType application/json .json
</IfModule>
<IfModule mod_deflate.c>
	<IfModule mod_filter.c>
		AddOutputFilterByType DEFLATE image/svg+xml application/json
	</IfModule>
</IfModule>
<IfModule mod_headers.c>
	# os endereços levam ?v=<versão>: as imagens podem ficar em cache por muito tempo
	<FilesMatch "\.(webp|jpe?g|png|svg)$">
		Header set Cache-Control "public, max-age=31536000, immutable"
	</FilesMatch>
	<FilesMatch "\.json$">
		Header set Cache-Control "no-cache"
	</FilesMatch>
	<FilesMatch "\.svg$">
		Header set Content-Security-Policy "default-src 'none'; style-src 'unsafe-inline'; img-src data:"
	</FilesMatch>
</IfModule>
HT;
	}

	/** Lê o book.json de um catálogo (ou null). */
	public static function get( $id ) {
		if ( ! self::valid_id( $id ) ) {
			return null;
		}
		$all = self::all();
		return isset( $all[ $id ] ) ? $all[ $id ] : null;
	}

	/** Todos os catálogos instalados: id => dados (book.json + id, url, dir). */
	public static function all( $fresh = false ) {
		static $cache = null;
		if ( null !== $cache && ! $fresh ) {
			return $cache;
		}
		$cache = array();
		$base  = self::base_dir();
		if ( ! is_dir( $base ) ) {
			return $cache;
		}
		foreach ( (array) glob( $base . '/*/book.json' ) as $file ) {
			$id = basename( dirname( $file ) );
			if ( ! self::valid_id( $id ) ) {
				continue;
			}
			$meta = json_decode( (string) file_get_contents( $file ), true );
			if ( ! self::valid_meta( $meta ) ) {
				continue;
			}
			$meta['id']  = $id;
			$meta['dir'] = dirname( $file );
			$meta['url'] = self::base_url() . '/' . $id . '/';
			$cache[ $id ] = $meta;
		}
		ksort( $cache );
		return $cache;
	}

	/** O book.json tem o mínimo para o visualizador funcionar? */
	public static function valid_meta( $m ) {
		if ( ! is_array( $m ) || empty( $m['pages'] ) || ! is_int( $m['pages'] ) || $m['pages'] < 1 || $m['pages'] > 2000 ) {
			return false;
		}
		if ( empty( $m['pageWidth'] ) || empty( $m['pageHeight'] ) || empty( $m['sizes'] ) || ! is_array( $m['sizes'] ) ) {
			return false;
		}
		foreach ( $m['sizes'] as $s ) {
			if ( ! is_array( $s ) || empty( $s['width'] ) || empty( $s['path'] ) || ! self::safe_path( $s['path'] ) ) {
				return false;
			}
		}
		return true;
	}

	/** Caminho relativo seguro (sem subir de pasta, sem endereço absoluto). */
	private static function safe_path( $p ) {
		return is_string( $p ) && '' !== $p && false === strpos( $p, '..' ) && false === strpos( $p, '\\' ) && '/' !== $p[0] && ! preg_match( '#^[a-z][a-z0-9+.-]*:#i', $p );
	}

	/** Tamanho ocupado pelo catálogo, em bytes. */
	public static function size( $id ) {
		$book = self::get( $id );
		if ( ! $book ) {
			return 0;
		}
		$total = 0;
		$it    = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $book['dir'], FilesystemIterator::SKIP_DOTS ) );
		foreach ( $it as $f ) {
			$total += $f->getSize();
		}
		return $total;
	}

	public static function delete( $id ) {
		$book = self::get( $id );
		if ( ! $book ) {
			return false;
		}
		self::rmtree( $book['dir'] );
		self::all( true );
		self::purge_caches( $id );
		return ! is_dir( $book['dir'] );
	}

	/**
	 * Catálogo trocado ou apagado: limpa o cache de páginas dos plugins mais comuns, para o
	 * título e a prévia de compartilhamento da página /catalogo/ acompanharem a versão nova.
	 */
	public static function purge_caches( $id ) {
		do_action( 'litespeed_purge_all' ); // LiteSpeed Cache (usado no site da DheyTécnica)
		if ( function_exists( 'rocket_clean_domain' ) ) {
			rocket_clean_domain();
		}
		if ( function_exists( 'w3tc_flush_all' ) ) {
			w3tc_flush_all();
		}
		if ( function_exists( 'wp_cache_clear_cache' ) ) {
			wp_cache_clear_cache();
		}
		do_action( 'cdig_book_changed', $id );
	}

	private static function rmtree( $dir ) {
		if ( ! is_dir( $dir ) ) {
			return;
		}
		$it = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ),
			RecursiveIteratorIterator::CHILD_FIRST
		);
		foreach ( $it as $f ) {
			if ( $f->isDir() && ! $f->isLink() ) {
				rmdir( $f->getPathname() );
			} else {
				unlink( $f->getPathname() );
			}
		}
		rmdir( $dir );
	}

	/* ------------------------------------------------------------------ */
	/* Envio em partes (o .zip pode passar do limite de upload do PHP)     */
	/* ------------------------------------------------------------------ */

	private static function upload_file( $token ) {
		return self::base_dir() . '/.uploads/' . $token . '.part';
	}

	public static function valid_token( $token ) {
		return is_string( $token ) && (bool) preg_match( '/^[a-f0-9]{16,64}$/', $token );
	}

	/** Acrescenta um pedaço ao arquivo do envio. Devolve o tamanho recebido até agora. */
	public static function append_chunk( $token, $offset, $tmp ) {
		if ( ! self::prepare_storage() ) {
			return new WP_Error( 'cdig_storage', 'A pasta de uploads do WordPress não aceita gravação.' );
		}
		$file = self::upload_file( $token );
		if ( 0 === $offset ) {
			self::cleanup_uploads();
			if ( file_exists( $file ) ) {
				unlink( $file );
			}
		}
		clearstatcache( true, $file );
		$have = file_exists( $file ) ? filesize( $file ) : 0;
		if ( $have !== $offset ) {
			// o navegador recomeça de onde o servidor parou ("have")
			return new WP_Error( 'cdig_offset', 'O envio saiu de ordem. Tente de novo.', array( 'status' => 409, 'have' => $have ) );
		}
		$want = filesize( $tmp );
		$in   = fopen( $tmp, 'rb' );
		$out  = fopen( $file, 'ab' );
		if ( ! $in || ! $out ) {
			if ( $in ) {
				fclose( $in );
			}
			if ( $out ) {
				fclose( $out );
			}
			return new WP_Error( 'cdig_write', 'Não foi possível gravar o arquivo enviado (permissões da pasta de uploads?).', array( 'status' => 500 ) );
		}
		$copied = stream_copy_to_stream( $in, $out );
		fclose( $in );
		fclose( $out );
		if ( false === $copied || $copied !== $want ) {
			if ( file_exists( $file ) ) {
				unlink( $file );
			}
			return new WP_Error( 'cdig_write', 'O servidor não conseguiu gravar o arquivo enviado (espaço em disco?).', array( 'status' => 507 ) );
		}
		clearstatcache( true, $file );
		return filesize( $file );
	}

	/** Envios abandonados (mais de um dia) são apagados. */
	private static function cleanup_uploads() {
		foreach ( (array) glob( self::base_dir() . '/.uploads/*.part' ) as $f ) {
			if ( is_file( $f ) && filemtime( $f ) < time() - DAY_IN_SECONDS ) {
				unlink( $f );
			}
		}
		foreach ( (array) glob( self::base_dir() . '/.tmp-*', GLOB_ONLYDIR ) as $d ) {
			if ( filemtime( $d ) < time() - DAY_IN_SECONDS ) {
				self::rmtree( $d );
			}
		}
	}

	/** Conclui um envio: confere o tamanho e instala o .zip. */
	public static function finish_upload( $token, $size, $id ) {
		$file = self::upload_file( $token );
		clearstatcache( true, $file );
		if ( ! file_exists( $file ) ) {
			return new WP_Error( 'cdig_missing', 'O arquivo enviado não foi encontrado. Envie de novo.' );
		}
		if ( filesize( $file ) !== $size ) {
			unlink( $file );
			return new WP_Error( 'cdig_size', 'O arquivo chegou incompleto. Envie de novo.' );
		}
		$result = self::install_zip( $file, $id );
		if ( file_exists( $file ) ) {
			unlink( $file );
		}
		return $result;
	}

	/* ------------------------------------------------------------------ */
	/* Instalação de um .zip                                              */
	/* ------------------------------------------------------------------ */

	/**
	 * Extrai e confere o .zip; se estiver tudo certo, ele substitui o catálogo com o
	 * mesmo identificador (os links continuam valendo). Devolve os dados do catálogo.
	 */
	public static function install_zip( $zip_file, $id ) {
		if ( ! self::valid_id( $id ) ) {
			return new WP_Error( 'cdig_id', 'Identificador inválido: use letras minúsculas, números e hífen (ex.: pt, en, catalogo-2027).' );
		}
		if ( ! self::prepare_storage() ) {
			return new WP_Error( 'cdig_storage', 'A pasta de uploads do WordPress não aceita gravação.' );
		}
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 300 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		}
		$base = self::base_dir();
		$tmp  = $base . '/.tmp-' . wp_generate_password( 12, false, false );
		wp_mkdir_p( $tmp );

		$res = self::extract( $zip_file, $tmp );
		if ( is_wp_error( $res ) ) {
			self::rmtree( $tmp );
			return $res;
		}

		// book.json na raiz do .zip ou numa única pasta dentro dele
		$root = $tmp;
		if ( ! file_exists( $root . '/book.json' ) ) {
			$subs = glob( $tmp . '/*/book.json' );
			if ( is_array( $subs ) && 1 === count( $subs ) ) {
				$root = dirname( $subs[0] );
			}
		}
		$meta = file_exists( $root . '/book.json' ) ? json_decode( (string) file_get_contents( $root . '/book.json' ), true ) : null;
		if ( ! self::valid_meta( $meta ) ) {
			self::rmtree( $tmp );
			return new WP_Error( 'cdig_book', 'O .zip não tem um catálogo válido (book.json). Gere-o com tools/pdf2book.py --zip.' );
		}
		$first = str_replace( '{n}', '1', $meta['sizes'][0]['path'] );
		if ( ! file_exists( $root . '/' . $first ) ) {
			self::rmtree( $tmp );
			return new WP_Error( 'cdig_pages', 'O .zip está incompleto: faltam as imagens das páginas.' );
		}

		// troca: a pasta antiga sai só depois que a nova está no lugar
		$dest = $base . '/' . $id;
		$old  = '';
		if ( is_dir( $dest ) ) {
			$old = $base . '/.tmp-old-' . $id . '-' . time();
			if ( ! rename( $dest, $old ) ) {
				self::rmtree( $tmp );
				return new WP_Error( 'cdig_move', 'Não foi possível substituir o catálogo anterior.' );
			}
		}
		if ( ! rename( $root, $dest ) ) {
			if ( $old ) {
				rename( $old, $dest );
			}
			self::rmtree( $tmp );
			return new WP_Error( 'cdig_move', 'Não foi possível gravar o catálogo.' );
		}
		if ( $old ) {
			self::rmtree( $old );
		}
		if ( is_dir( $tmp ) ) {
			self::rmtree( $tmp );
		}
		$all = self::all( true );
		self::purge_caches( $id );
		return isset( $all[ $id ] ) ? $all[ $id ] : new WP_Error( 'cdig_book', 'O catálogo foi gravado, mas não pôde ser lido.' );
	}

	/** Extrai só os tipos de arquivo esperados, recusando caminhos perigosos. */
	private static function extract( $zip_file, $dest ) {
		if ( class_exists( 'ZipArchive' ) ) {
			$zip = new ZipArchive();
			if ( true !== $zip->open( $zip_file ) ) {
				return new WP_Error( 'cdig_zip', 'O arquivo enviado não é um .zip válido.' );
			}
			$count = 0;
			for ( $i = 0; $i < $zip->numFiles; $i++ ) {
				$name = (string) $zip->getNameIndex( $i );
				$name = str_replace( '\\', '/', $name );
				if ( '' === $name || '/' === substr( $name, -1 ) ) {
					continue; // pasta
				}
				$ok = self::allowed_name( $name );
				if ( ! $ok ) {
					continue;
				}
				$target = $dest . '/' . $name;
				wp_mkdir_p( dirname( $target ) );
				$stat = $zip->statIndex( $i );
				$in   = $zip->getStream( $zip->getNameIndex( $i ) );
				if ( ! $in ) {
					$zip->close();
					return new WP_Error( 'cdig_zip', 'Não foi possível ler o .zip (' . esc_html( $name ) . ').' );
				}
				$out = fopen( $target, 'wb' );
				if ( ! $out ) {
					fclose( $in );
					$zip->close();
					return new WP_Error( 'cdig_write', 'Não foi possível gravar os arquivos do catálogo (permissões da pasta de uploads?).' );
				}
				$copied = stream_copy_to_stream( $in, $out );
				fclose( $in );
				fclose( $out );
				if ( false === $copied || ( is_array( $stat ) && $copied !== (int) $stat['size'] ) ) {
					$zip->close();
					return new WP_Error( 'cdig_write', 'O catálogo não foi gravado por inteiro (espaço em disco?): ' . esc_html( $name ) );
				}
				++$count;
			}
			$zip->close();
		} else {
			// sem a extensão zip do PHP: usa o extrator do próprio WordPress
			require_once ABSPATH . 'wp-admin/includes/file.php';
			if ( ! WP_Filesystem() ) {
				return new WP_Error( 'cdig_fs', 'O WordPress não conseguiu acessar os arquivos do servidor para extrair o .zip.' );
			}
			$res = unzip_file( $zip_file, $dest );
			if ( is_wp_error( $res ) ) {
				return $res;
			}
			$count = 0;
			$it    = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $dest, FilesystemIterator::SKIP_DOTS ) );
			foreach ( $it as $f ) {
				$rel = substr( str_replace( '\\', '/', $f->getPathname() ), strlen( $dest ) + 1 );
				if ( ! self::allowed_name( $rel ) ) {
					unlink( $f->getPathname() );
				} else {
					++$count;
				}
			}
		}
		if ( ! $count ) {
			return new WP_Error( 'cdig_zip', 'O .zip está vazio ou não tem arquivos de catálogo.' );
		}
		// SVG com script não entra (o texto das páginas é só desenho)
		$it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $dest, FilesystemIterator::SKIP_DOTS ) );
		foreach ( $it as $f ) {
			if ( 'svg' === strtolower( $f->getExtension() ) && ! self::svg_is_clean( $f->getPathname() ) ) {
				return new WP_Error( 'cdig_svg', 'O .zip tem um SVG com código (' . esc_html( $f->getFilename() ) . '): por segurança, o envio foi recusado.' );
			}
		}
		return true;
	}

	private static function allowed_name( $name ) {
		if ( false !== strpos( $name, '..' ) || '/' === $name[0] || preg_match( '#(^|/)(__MACOSX|\.)#', $name ) ) {
			return false;
		}
		if ( ! preg_match( '#^[A-Za-z0-9._/ -]+$#', $name ) ) {
			return false;
		}
		$ext = strtolower( pathinfo( $name, PATHINFO_EXTENSION ) );
		return in_array( $ext, self::ALLOWED, true );
	}

	private static function svg_is_clean( $file ) {
		$s = (string) file_get_contents( $file );
		return ! preg_match( '/<script|<foreignObject|\son[a-z]+\s*=|javascript:|<iframe|<embed|<object/i', $s );
	}
}
