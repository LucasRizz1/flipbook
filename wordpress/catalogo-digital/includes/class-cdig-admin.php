<?php
/**
 * Painel: menu "Catálogo Digital" — enviar, listar e excluir catálogos; configurações.
 */

defined( 'ABSPATH' ) || exit;

class Cdig_Admin {

	const PAGE = 'catalogo-digital';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
		add_action( 'rest_api_init', array( __CLASS__, 'rest' ) );
		add_action( 'admin_post_cdig_delete', array( __CLASS__, 'delete' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( CDIG_FILE ), array( __CLASS__, 'action_links' ) );
	}

	public static function menu() {
		$hook = add_menu_page(
			'Catálogo Digital',
			'Catálogo Digital',
			'manage_options',
			self::PAGE,
			array( __CLASS__, 'page' ),
			'dashicons-book-alt',
			26
		);
		add_action( 'load-' . $hook, array( __CLASS__, 'load' ) );
	}

	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=' . self::PAGE ) ) . '">Catálogos</a>' );
		return $links;
	}

	public static function register() {
		register_setting(
			'cdig',
			Cdig_Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( 'Cdig_Settings', 'sanitize' ),
				'default'           => Cdig_Settings::defaults(),
			)
		);
	}

	public static function load() {
		Cdig_Books::prepare_storage();
		wp_enqueue_media();
		wp_enqueue_style( 'cdig-admin', CDIG_URL . 'assets/admin.css', array(), cdig_asset_ver( 'assets/admin.css' ) );
		wp_enqueue_script( 'cdig-admin', CDIG_URL . 'assets/admin.js', array(), cdig_asset_ver( 'assets/admin.js' ), true );
		$max   = (int) wp_max_upload_size();
		$chunk = (int) min( 8 * MB_IN_BYTES, max( 256 * KB_IN_BYTES, floor( $max * 0.8 ) ) );
		wp_localize_script(
			'cdig-admin',
			'CDIG_ADMIN',
			array(
				'chunkUrl'   => esc_url_raw( rest_url( 'catalogo-digital/v1/chunk' ) ),
				'installUrl' => esc_url_raw( rest_url( 'catalogo-digital/v1/install' ) ),
				'nonce'      => wp_create_nonce( 'wp_rest' ),
				'chunk'      => $chunk,
				'books'      => array_keys( Cdig_Books::all() ),
			)
		);
	}

	/* ------------------------------------------------------------------ */
	/* API do envio (REST)                                                */
	/* ------------------------------------------------------------------ */

	public static function rest() {
		$can = function () {
			return current_user_can( 'manage_options' );
		};
		register_rest_route(
			'catalogo-digital/v1',
			'/chunk',
			array(
				'methods'             => 'POST',
				'permission_callback' => $can,
				'callback'            => array( __CLASS__, 'rest_chunk' ),
			)
		);
		register_rest_route(
			'catalogo-digital/v1',
			'/install',
			array(
				'methods'             => 'POST',
				'permission_callback' => $can,
				'callback'            => array( __CLASS__, 'rest_install' ),
			)
		);
	}

	public static function rest_chunk( WP_REST_Request $req ) {
		$token  = (string) $req->get_param( 'token' );
		$offset = (int) $req->get_param( 'offset' );
		$files  = $req->get_file_params();
		if ( ! Cdig_Books::valid_token( $token ) || $offset < 0 ) {
			return new WP_Error( 'cdig_bad', 'Pedido inválido.', array( 'status' => 400 ) );
		}
		if ( empty( $files['chunk']['tmp_name'] ) || ! empty( $files['chunk']['error'] ) || ! is_uploaded_file( $files['chunk']['tmp_name'] ) ) {
			return new WP_Error( 'cdig_chunk', 'Uma parte do arquivo não chegou ao servidor (limite de upload do PHP?).', array( 'status' => 400 ) );
		}
		$have = Cdig_Books::append_chunk( $token, $offset, $files['chunk']['tmp_name'] );
		if ( is_wp_error( $have ) ) {
			return self::with_status( $have, 500 );
		}
		return array( 'received' => $have );
	}

	/** Garante um código HTTP no erro, sem apagar os dados que ele já traz. */
	private static function with_status( WP_Error $err, $status ) {
		$data = $err->get_error_data();
		if ( ! is_array( $data ) || ! isset( $data['status'] ) ) {
			$err->add_data( array_merge( is_array( $data ) ? $data : array(), array( 'status' => $status ) ) );
		}
		return $err;
	}

	public static function rest_install( WP_REST_Request $req ) {
		$token = (string) $req->get_param( 'token' );
		$size  = (int) $req->get_param( 'size' );
		$id    = sanitize_key( (string) $req->get_param( 'id' ) );
		if ( ! Cdig_Books::valid_token( $token ) || $size < 1 ) {
			return new WP_Error( 'cdig_bad', 'Pedido inválido.', array( 'status' => 400 ) );
		}
		$book = Cdig_Books::finish_upload( $token, $size, $id );
		if ( is_wp_error( $book ) ) {
			return self::with_status( $book, 422 );
		}

		// primeiro catálogo de um idioma: passa a ser o desse idioma (e o padrão, se não houver)
		$map  = Cdig_Settings::get( 'books' );
		$all  = Cdig_Books::all();
		$lang = isset( $book['lang'] ) ? $book['lang'] : '';
		$set  = array();
		if ( $lang && isset( $map[ $lang ] ) && ( ! $map[ $lang ] || ! isset( $all[ $map[ $lang ] ] ) ) ) {
			$set[ $lang ] = $book['id'];
		}
		if ( ! $map['default'] || ! isset( $all[ $map['default'] ] ) ) {
			$set['default'] = $book['id'];
		}
		if ( $set ) {
			Cdig_Settings::update( array( 'books' => $set ) );
		}

		return array(
			'id'    => $book['id'],
			'title' => isset( $book['title'] ) ? $book['title'] : $book['id'],
			'pages' => $book['pages'],
			'url'   => Cdig_Frontend::url( $book['id'] ),
		);
	}

	/* ------------------------------------------------------------------ */
	/* Excluir                                                            */
	/* ------------------------------------------------------------------ */

	public static function delete() {
		$id = isset( $_POST['id'] ) ? sanitize_key( wp_unslash( $_POST['id'] ) ) : '';
		if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'cdig_delete_' . $id ) ) {
			wp_die( 'Sem permissão.' );
		}
		$ok = Cdig_Books::delete( $id );
		wp_safe_redirect( add_query_arg( array( 'page' => self::PAGE, 'cdig_msg' => $ok ? 'deleted' : 'delete_error' ), admin_url( 'admin.php' ) ) );
		exit;
	}

	/* ------------------------------------------------------------------ */
	/* Página                                                             */
	/* ------------------------------------------------------------------ */

	private static function when( $book ) {
		$v = isset( $book['version'] ) ? (string) $book['version'] : '';
		if ( preg_match( '/^(\d{4})(\d{2})(\d{2})(\d{2})(\d{2})/', $v, $m ) ) {
			return "$m[3]/$m[2]/$m[1] $m[4]:$m[5]";
		}
		return wp_date( 'd/m/Y H:i', filemtime( $book['dir'] . '/book.json' ) );
	}

	public static function page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$s     = Cdig_Settings::get();
		$books = Cdig_Books::all();
		$msg   = isset( $_GET['cdig_msg'] ) ? sanitize_key( wp_unslash( $_GET['cdig_msg'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$store = Cdig_Books::prepare_storage();
		$langs = Cdig_Settings::LANGS;
		?>
		<div class="wrap cdig-wrap">
			<h1 class="wp-heading-inline">Catálogo Digital</h1>
			<?php if ( $books ) : ?>
				<a href="<?php echo esc_url( Cdig_Frontend::url() ); ?>" class="page-title-action" target="_blank" rel="noopener">Ver no site</a>
			<?php endif; ?>
			<hr class="wp-header-end">
			<?php settings_errors(); // "Configurações salvas" (páginas de menu próprio não mostram sozinhas) ?>

			<?php if ( 'deleted' === $msg ) : ?>
				<div class="notice notice-success is-dismissible"><p>Catálogo excluído.</p></div>
			<?php elseif ( 'delete_error' === $msg ) : ?>
				<div class="notice notice-error is-dismissible"><p>Não foi possível excluir o catálogo.</p></div>
			<?php endif; ?>
			<?php if ( ! $store ) : ?>
				<div class="notice notice-error"><p>A pasta <code><?php echo esc_html( Cdig_Books::base_dir() ); ?></code> não pode ser criada ou não aceita gravação. Verifique as permissões da pasta de uploads.</p></div>
			<?php endif; ?>

			<div class="cdig-grid">
				<section class="cdig-card cdig-books">
					<h2>Catálogos instalados</h2>
					<?php if ( ! $books ) : ?>
						<p class="cdig-empty">Nenhum catálogo ainda. Envie o primeiro ao lado.</p>
					<?php else : ?>
						<table class="widefat striped">
							<thead><tr><th class="cdig-col-cover"></th><th>Catálogo</th><th>Idioma</th><th>Páginas</th><th>Tamanho</th><th>Gerado em</th><th></th></tr></thead>
							<tbody>
							<?php
							foreach ( $books as $id => $b ) :
								$cover = $b['url'] . str_replace( '{n}', '1', $b['sizes'][0]['path'] ) . '?v=' . rawurlencode( isset( $b['version'] ) ? $b['version'] : '' );
								$used  = array();
								foreach ( $s['books'] as $l => $bid ) {
									if ( $bid === $id ) {
										$used[] = 'default' === $l ? 'padrão' : $l;
									}
								}
								$link = Cdig_Frontend::url( $id );
								?>
								<tr>
									<td class="cdig-col-cover"><img src="<?php echo esc_url( $cover ); ?>" alt="" loading="lazy"></td>
									<td>
										<strong><?php echo esc_html( isset( $b['title'] ) ? $b['title'] : $id ); ?></strong>
										<div class="cdig-id">identificador: <code><?php echo esc_html( $id ); ?></code>
										<?php if ( $used ) : ?>
											· em uso: <?php echo esc_html( implode( ', ', $used ) ); ?>
										<?php endif; ?>
										</div>
									</td>
									<td><?php echo esc_html( isset( $b['lang'] ) ? strtoupper( $b['lang'] ) : '—' ); ?></td>
									<td><?php echo (int) $b['pages']; ?></td>
									<td><?php echo esc_html( size_format( Cdig_Books::size( $id ), 1 ) ); ?></td>
									<td><?php echo esc_html( self::when( $b ) ); ?></td>
									<td class="cdig-actions">
										<a class="button button-small" href="<?php echo esc_url( $link ); ?>" target="_blank" rel="noopener">Abrir</a>
										<button type="button" class="button button-small cdig-copy" data-url="<?php echo esc_attr( $link ); ?>">Copiar link</button>
										<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="cdig-del" data-title="<?php echo esc_attr( isset( $b['title'] ) ? $b['title'] : $id ); ?>">
											<input type="hidden" name="action" value="cdig_delete">
											<input type="hidden" name="id" value="<?php echo esc_attr( $id ); ?>">
											<?php wp_nonce_field( 'cdig_delete_' . $id ); ?>
											<button type="submit" class="button-link button-link-delete">Excluir</button>
										</form>
									</td>
								</tr>
							<?php endforeach; ?>
							</tbody>
						</table>
					<?php endif; ?>
				</section>

				<section class="cdig-card cdig-upload">
					<h2>Enviar catálogo</h2>
					<p>Envie o <strong>.zip</strong> gerado pelo conversor (<code>tools/pdf2book.py --zip</code>).
					Para <strong>atualizar</strong> um catálogo, use o mesmo identificador: o anterior é substituído e os links já compartilhados continuam funcionando.</p>
					<form id="cdig-upload-form">
						<p>
							<label for="cdig-file" class="cdig-label">Arquivo .zip</label>
							<input type="file" id="cdig-file" accept=".zip,application/zip" required>
						</p>
						<p>
							<label for="cdig-id" class="cdig-label">Identificador</label>
							<input type="text" id="cdig-id" class="regular-text" pattern="[a-z0-9][a-z0-9_\-]*" maxlength="64" required placeholder="pt">
							<span class="description">Use o código do idioma (<code>pt</code>, <code>en</code>, <code>es</code>) para o catálogo principal de cada idioma.</span>
						</p>
						<p class="cdig-replace" hidden>
							<span class="dashicons dashicons-update"></span> Já existe um catálogo com este identificador: ele será substituído.
						</p>
						<p>
							<button type="submit" class="button button-primary" id="cdig-send">Enviar</button>
						</p>
						<div class="cdig-progress" hidden><div class="cdig-bar"><i></i></div><span class="cdig-status"></span></div>
					</form>
				</section>
			</div>

			<form method="post" action="options.php" class="cdig-card cdig-settings">
				<?php settings_fields( 'cdig' ); ?>
				<h2>Configurações</h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="cdig-slug">Endereço</label></th>
						<td>
							<code><?php echo esc_html( home_url( '/' ) ); ?></code><input type="text" id="cdig-slug" name="cdig_settings[slug]" value="<?php echo esc_attr( $s['slug'] ); ?>" class="cdig-slug"><code>/</code>
							<p class="description">Outros idiomas: <code><?php echo esc_html( $s['slug'] ); ?>/en/</code>, <code><?php echo esc_html( $s['slug'] ); ?>/es/</code>. Uma página específica: acrescente <code>#p=12</code>.</p>
						</td>
					</tr>
					<tr>
						<th scope="row">Catálogo de cada idioma</th>
						<td>
							<?php
							$rows = array( 'default' => 'Padrão (idioma desconhecido)' ) + $langs;
							foreach ( $rows as $l => $label ) :
								?>
								<p class="cdig-lang">
									<label for="cdig-book-<?php echo esc_attr( $l ); ?>"><?php echo esc_html( $label ); ?></label>
									<select id="cdig-book-<?php echo esc_attr( $l ); ?>" name="cdig_settings[books][<?php echo esc_attr( $l ); ?>]">
										<option value="">— nenhum —</option>
										<?php foreach ( $books as $id => $b ) : ?>
											<option value="<?php echo esc_attr( $id ); ?>" <?php selected( $s['books'][ $l ], $id ); ?>><?php echo esc_html( ( isset( $b['title'] ) ? $b['title'] : $id ) . ' (' . $id . ')' ); ?></option>
										<?php endforeach; ?>
									</select>
								</p>
							<?php endforeach; ?>
							<p class="description">O idioma da página vem do Polylang, WPML ou TranslatePress (ou do idioma do WordPress).</p>
						</td>
					</tr>
					<tr>
						<th scope="row">Janela sobre o site</th>
						<td>
							<label><input type="checkbox" name="cdig_settings[links]" value="1" <?php checked( $s['links'] ); ?>> Links para o catálogo abrem numa janela sobre o site (em vez de sair da página)</label><br>
							<label><input type="checkbox" name="cdig_settings[takeover]" value="1" <?php checked( $s['takeover'] ); ?>> Os botões do catálogo antigo do tema (<code>data-catalog-flipbook</code>) abrem este catálogo</label>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="cdig-accent">Cor de destaque</label></th>
						<td><input type="color" id="cdig-accent" name="cdig_settings[accent]" value="<?php echo esc_attr( $s['accent'] ); ?>"> <span class="description">Usada nos botões e na página atual das miniaturas.</span></td>
					</tr>
					<?php if ( $books ) : ?>
					<tr>
						<th scope="row">PDF do botão "Baixar"</th>
						<td>
							<?php foreach ( $books as $id => $b ) : ?>
								<p class="cdig-pdf">
									<label for="cdig-pdf-<?php echo esc_attr( $id ); ?>"><code><?php echo esc_html( $id ); ?></code></label>
									<input type="url" id="cdig-pdf-<?php echo esc_attr( $id ); ?>" name="cdig_settings[pdf][<?php echo esc_attr( $id ); ?>]" value="<?php echo esc_attr( isset( $s['pdf'][ $id ] ) ? $s['pdf'][ $id ] : '' ); ?>" class="regular-text" placeholder="<?php echo esc_attr( ! empty( $b['pdf'] ) ? 'PDF que veio no .zip (' . $b['pdf'] . ')' : 'sem PDF' ); ?>">
									<button type="button" class="button cdig-media" data-target="cdig-pdf-<?php echo esc_attr( $id ); ?>">Biblioteca de mídia</button>
								</p>
							<?php endforeach; ?>
							<p class="description">Deixe em branco para usar o PDF que veio no .zip.</p>
						</td>
					</tr>
					<?php endif; ?>
					<?php if ( current_user_can( 'unfiltered_html' ) ) : ?>
					<tr>
						<th scope="row"><label for="cdig-head">Código no &lt;head&gt;</label></th>
						<td>
							<textarea id="cdig-head" name="cdig_settings[head]" rows="4" class="large-text code" placeholder="<!-- Google Analytics, Tag Manager... -->"><?php echo esc_textarea( $s['head'] ); ?></textarea>
							<p class="description">A página do catálogo não carrega o tema nem os plugins do site. Cole aqui o código de estatísticas, se quiser medir as visitas. Cada página vista gera o evento <code>catalogo_pagina</code>.</p>
						</td>
					</tr>
					<?php endif; ?>
				</table>
				<?php submit_button( 'Salvar configurações' ); ?>
			</form>

			<section class="cdig-card cdig-help">
				<h2>Como colocar o catálogo no site</h2>
				<ul>
					<li><strong>Link no menu:</strong> em Aparência › Menus, crie um link personalizado para <code><?php echo esc_html( Cdig_Frontend::url() ); ?></code>. Ele abre numa janela sobre o site (o endereço também funciona sozinho, para compartilhar).</li>
					<li><strong>Botão numa página:</strong> <code>[catalogo_digital]</code> · com outro texto: <code>[catalogo_digital texto="Conheça nossos produtos"]</code> · numa página específica: <code>[catalogo_digital pagina="12"]</code></li>
					<li><strong>Catálogo dentro da página:</strong> <code>[catalogo_digital modo="embutido" altura="80vh"]</code></li>
					<li><strong>Em qualquer HTML do tema:</strong> <code>&lt;button data-catalogo-digital&gt;Catálogo&lt;/button&gt;</code> (idioma da página) ou <code>data-catalogo-digital="en"</code> · por JavaScript: <code>CatalogoDigital.open('pt', 12)</code></li>
				</ul>
			</section>
		</div>
		<?php
	}
}
