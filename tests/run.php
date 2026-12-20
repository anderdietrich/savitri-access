<?php

if ( ! class_exists( 'WP_Error' ) ) {
	class WP_Error {
		private $c; private $m;
		public function __construct( $c = '', $m = '' ) { $this->c = $c; $this->m = $m; }
		public function get_error_code() { return $this->c; }
		public function get_error_message() { return $this->m; }
	}
}

function is_wp_error( $t ) { return $t instanceof WP_Error; }


/* --- stubs exigidos pelo updater/avisos (nenhuma chamada de rede nos testes) --- */
/**
 * --- atualização: a pasta do zip ---
 * Stubs mínimos para exercitar os filtros de instalação sem WordPress.
 */
if ( ! class_exists( 'WP_Error' ) ) {
	class WP_Error {
		public $code;
		public $message;
		public function __construct( $code = '', $message = '' ) { $this->code = $code; $this->message = $message; }
		public function get_error_code() { return $this->code; }
		public function get_error_message() { return $this->message; }
	}
}
if ( ! function_exists( 'trailingslashit' ) ) {
	function trailingslashit( $s ) { return rtrim( (string) $s, '/\\' ) . '/'; }
}
if ( ! class_exists( 'SV_Fake_FS' ) ) {
	class SV_Fake_FS {
		public $log = array();
		public $existe = array();
		public function exists( $p ) { return isset( $this->existe[ $p ] ) || file_exists( $p ); }
		public function mkdir( $p ) { $this->log[] = array( 'mkdir', $p ); return true; }
		public function delete( $p, $r = false ) { $this->log[] = array( 'delete', $p ); return true; }
		public function move( $de, $para ) { $this->log[] = array( 'move', $de, $para ); return true; }
	}
}

function wp_remote_get( $url, $args = array() ) {
	return array( 'code' => 404, 'body' => '{}' );
}
function wp_remote_retrieve_response_code( $r ) { return (int) ( $r['code'] ?? 0 ); }
function wp_remote_retrieve_body( $r ) { return (string) ( $r['body'] ?? '' ); }
function wp_enqueue_script( $a = '', $b = '', $c = array(), $d = '', $e = false ) { return true; }
function get_current_screen() { return null; }
function wp_kses_post( $t ) { return (string) $t; }
function wp_json_encode( $v ) { return json_encode( $v ); }

/**
 * Testes do Savitri Access, sem WordPress: stubs mínimos.
 *
 * Rode com: php tests/run.php
 */

define( 'ABSPATH', __DIR__ . '/' );
define( 'HOUR_IN_SECONDS', 3600 );

$GLOBALS['__options']    = array();
$GLOBALS['__transients'] = array();
$GLOBALS['__user']       = null;
$GLOBALS['__redirect']   = '';
$GLOBALS['__die']        = null;
$GLOBALS['__menu']       = array();
$GLOBALS['__submenu']    = array();

function __( $t, $d = null ) { return $t; }
function esc_html__( $t, $d = null ) { return htmlspecialchars( (string) $t, ENT_QUOTES ); }
function esc_attr__( $t, $d = null ) { return htmlspecialchars( (string) $t, ENT_QUOTES ); }
function esc_html_e( $t, $d = null ) { echo esc_html( $t ); }
function esc_attr_e( $t, $d = null ) { echo esc_attr( $t ); }
function esc_html( $t ) { return htmlspecialchars( (string) $t, ENT_QUOTES ); }
function esc_attr( $t ) { return htmlspecialchars( (string) $t, ENT_QUOTES ); }
function esc_url( $t ) { return htmlspecialchars( (string) $t, ENT_QUOTES ); }
function esc_url_raw( $t ) { return (string) $t; }
function wp_strip_all_tags( $t ) { return trim( preg_replace( '/<[^>]*>/', '', (string) $t ) ); }
function sanitize_text_field( $t ) { return trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( (string) $t ) ) ); }
function sanitize_key( $k ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $k ) ); }
function absint( $v ) { return abs( (int) $v ); }
function _n( $s, $p, $n, $d = null ) { return 1 === (int) $n ? $s : $p; }
function number_format_i18n( $n ) { return number_format( (float) $n, 0, ',', '.' ); }
function translate_user_role( $n ) { return $n; }
function get_option( $n, $d = false ) { return $GLOBALS['__options'][ $n ] ?? $d; }
function update_option( $n, $v, $a = null ) { $GLOBALS['__options'][ $n ] = $v; return true; }
function get_transient( $k ) { return $GLOBALS['__transients'][ $k ] ?? false; }
function set_transient( $k, $v, $e = 0 ) { $GLOBALS['__transients'][ $k ] = $v; return true; }
function delete_transient( $k ) { unset( $GLOBALS['__transients'][ $k ] ); return true; }
function admin_url( $p = '' ) { return 'https://example.com/wp-admin/' . ltrim( (string) $p, '/' ); }
function wp_roles() {
	return (object) array(
		'roles' => array(
			'administrator' => array( 'name' => 'Administrador' ),
			'editor'        => array( 'name' => 'Editor' ),
			'author'        => array( 'name' => 'Autor' ),
			'contributor'   => array( 'name' => 'Colaborador' ),
			'subscriber'    => array( 'name' => 'Assinante' ),
		),
	);
}
function wp_get_current_user() { return $GLOBALS['__user']; }
function get_userdata( $id ) {
	$u = $GLOBALS['__users'][ (int) $id ] ?? null;

	if ( ! $u ) {
		return false;
	}

	return $u instanceof WP_User ? $u : new WP_User( $u->ID ?? 0, $u->roles ?? array(), $u->caps ?? array(), $u->display_name ?? '', $u->user_login ?? '' );
}
function get_users( $args = array() ) {
	$out = array();

	foreach ( ( $GLOBALS['__users'] ?? array() ) as $u ) {
		$out[] = (object) array(
			'ID'           => is_object( $u ) ? $u->ID : $u['ID'],
			'display_name' => is_object( $u ) ? $u->display_name : $u['display_name'],
			'user_login'   => is_object( $u ) ? $u->user_login : $u['user_login'],
		);
	}

	return $out;
}
function user_can( $user, $cap ) {
	if ( ! $user ) {
		return false;
	}

	$caps = (array) ( $user->caps ?? array() );

	return ! empty( $caps[ $cap ] );
}
function current_user_can( $cap ) { return user_can( $GLOBALS['__user'], $cap ); }
function is_admin() { return $GLOBALS['__is_admin'] ?? true; }
function get_current_user_id() { return $GLOBALS['__user']->ID ?? 0; }
function wp_enqueue_editor() {}
function wp_doing_ajax() { return false; }
function add_action() {} function add_filter() {}
function apply_filters( $tag, $value ) {
	if ( empty( $GLOBALS['__filters'][ $tag ] ) ) {
		return $value;
	}

	$args = array_slice( func_get_args(), 1 );

	foreach ( (array) $GLOBALS['__filters'][ $tag ] as $cb ) {
		$value = call_user_func_array( $cb, $args );
	}

	return $value;
}
function get_role( $r ) {
	if ( isset( $GLOBALS['__role_caps'][ $r ] ) ) {
		return (object) array( 'name' => $r, 'capabilities' => $GLOBALS['__role_caps'][ $r ] );
	}

	return null;
}
function add_menu_page() {} function wp_enqueue_style() {}
function add_query_arg( ...$a ) {
	if ( 3 === count( $a ) ) { $p = array( $a[0] => $a[1] ); $u = $a[2]; }
	elseif ( is_array( $a[0] ) ) { $p = $a[0]; $u = $a[1] ?? ''; }
	else { $p = array( $a[0] => $a[1] ); $u = ''; }
	$p = array_filter( $p, fn( $v ) => '' !== $v && null !== $v );
	return $u . ( $p ? ( strpos( $u, '?' ) === false ? '?' : '&' ) . http_build_query( $p ) : '' );
}
function wp_unslash( $v ) { return is_array( $v ) ? array_map( 'wp_unslash', $v ) : ( is_string( $v ) ? stripslashes( $v ) : $v ); }
function wp_nonce_field() { echo '<input type="hidden" name="_wpnonce" value="n">'; }
function wp_verify_nonce() { return true; }
function check_admin_referer() { return true; }
function wp_safe_redirect( $u ) { $GLOBALS['__redirect'] = $u; throw new Redirect_Exception( (string) $u ); }
function wp_die( $m, $t = '', $a = array() ) {
	$GLOBALS['__die'] = array( 'msg' => (string) $m, 'code' => (int) ( $a['response'] ?? 0 ) );
	throw new Die_Exception( (string) $m );
}
function remove_meta_box() {}
function wp_cache_delete() {}
function wp_dashboard_setup() {}
function plugin_dir_path( $f ) { return dirname( $f ) . '/'; }
function plugin_dir_url( $f ) { return 'https://example.com/wp-content/plugins/' . basename( dirname( $f ) ) . '/'; }
function checked( $a, $b = true, $echo = true ) { $r = $a === $b ? ' checked' : ''; if ( $echo ) { echo $r; } return $r; }
function selected( $a, $b, $echo = true ) { $r = (string) $a === (string) $b ? ' selected' : ''; if ( $echo ) { echo $r; } return $r; }
function disabled( $a, $b = true, $echo = true ) { $r = $a === $b ? ' disabled' : ''; if ( $echo ) { echo $r; } return $r; }

/**
 * Espelho mínimo de WP_User: o código real usa instanceof WP_User.
 */
class WP_User {
	public $ID;
	public $roles;
	public $caps;
	public $allcaps;
	public $display_name;
	public $user_login;

	public function __construct( $id = 0, $roles = array(), $caps = array(), $name = '', $login = '', $allcaps = null ) {
		$this->ID           = (int) $id;
		$this->roles        = (array) $roles;
		$this->caps         = (array) $caps;

		// No WordPress, caps = capacidades diretas e allcaps = as efetivas
		// (incluindo as herdadas do papel). Espelhar as duas separa os testes
		// que antes passavam por acidente.
		$this->allcaps      = null === $allcaps ? (array) $caps : (array) $allcaps;
		$this->display_name = (string) $name;
		$this->user_login   = (string) $login;
	}
}

/**
 * Espelho mínimo de WP_Admin_Bar para os testes.
 */
class WP_Admin_Bar {
	private $nodes = array();

	public function add_node( $args ) {
		$args = (object) $args;
		$id   = isset( $args->id ) ? (string) $args->id : '';

		if ( '' === $id ) {
			return;
		}

		if ( ! isset( $args->title ) ) {
			$args->title = '';
		}

		if ( ! isset( $args->parent ) ) {
			$args->parent = '';
		}

		$this->nodes[ $id ] = $args;
	}

	public function get_nodes() {
		return $this->nodes;
	}

	public function has_node( $id ) {
		return isset( $this->nodes[ (string) $id ] );
	}

	public function remove_node( $id ) {
		unset( $this->nodes[ (string) $id ] );
	}
}

class Redirect_Exception extends Exception {}
class Die_Exception extends Exception {}

/**
 * Usuário de teste.
 *
 * @param string $role  Papel.
 * @param int    $id    ID.
 * @param bool   $admin É administrador (manage_options)?
 * @return object
 */
function sv_user( $role = 'editor', $id = 10, $admin = false ) {
	return new WP_User(
		$id,
		array( $role ),
		$admin ? array( 'manage_options' => true, 'edit_posts' => true ) : array( 'edit_posts' => true ),
		'Usuário ' . $id,
		'user' . $id
	);
}

/**
 * Monta um menu de admin falso, parecido com um site real.
 *
 * @return void
 */
function sv_fake_menu() {
	// Cada cenário remonta o menu, então o catálogo em cache precisa cair.
	if ( function_exists( 'sv_access_registry_flush' ) ) {
		sv_access_registry_flush();
	}

	$GLOBALS['menu'] = array(
		2  => array( 'Painel', 'read', 'index.php' ),
		5  => array( 'Posts', 'edit_posts', 'edit.php' ),
		10 => array( 'Mídia', 'upload_files', 'upload.php' ),
		15 => array( 'Páginas', 'edit_pages', 'edit.php?post_type=page' ),
		25 => array( 'Comentários', 'moderate_comments', 'edit-comments.php' ),
		59 => array( 'Aparência', 'switch_themes', 'themes.php' ),
		65 => array( 'Plugins', 'activate_plugins', 'plugins.php' ),
		70 => array( 'Usuários', 'list_users', 'users.php' ),
		75 => array( 'Ferramentas', 'manage_options', 'tools.php' ),
		80 => array( 'Configurações', 'manage_options', 'options-general.php' ),
		81 => array( 'Savitri Access', 'manage_options', 'sv-access' ),
		40 => array( 'Leads', 'sv_leads_access', 'sv-leads' ),
	);

	$GLOBALS['submenu'] = array(
		'sv-leads' => array(
			array( 'Todos os leads', 'sv_leads_access', 'sv-leads' ),
			array( 'Configurações', 'sv_leads_access', 'sv-leads-settings' ),
		),
		'options-general.php' => array(
			array( 'Geral', 'manage_options', 'options-general.php' ),
			array( 'Escrita', 'manage_options', 'options-writing.php' ),
			array( 'Leitura', 'manage_options', 'options-reading.php' ),
		),
		'edit.php?post_type=page' => array(
			array( 'Todas as páginas', 'edit_pages', 'edit.php?post_type=page' ),
			array( 'Adicionar nova', 'edit_pages', 'post-new.php?post_type=page' ),
		),
	);
}

$GLOBALS['__users'] = array(
	10 => sv_user( 'editor', 10 ),
	11 => sv_user( 'author', 11 ),
	12 => sv_user( 'administrator', 12, true ),
	13 => sv_user( 'subscriber', 13 ),
);

$GLOBALS['__user'] = sv_user( 'editor', 10 );

sv_fake_menu();

require_once __DIR__ . '/../savitri-access.php';

$GLOBALS['__pass'] = 0;
$GLOBALS['__fail'] = 0;

function ok( $cond, $label, $detail = '' ) {
	if ( $cond ) {
		$GLOBALS['__pass']++;
		echo "  ok   {$label}\n";
	} else {
		$GLOBALS['__fail']++;
		echo "  FAIL {$label}" . ( '' !== $detail ? " — {$detail}" : '' ) . "\n";
	}
}

function eq( $expected, $actual, $label ) {
	ok( $expected === $actual, $label, 'expect ' . var_export( $expected, true ) . ', got ' . var_export( $actual, true ) );
}

function group( $name ) { echo "\n== {$name}\n"; }

require __DIR__ . '/rules.php';
require __DIR__ . '/enforce.php';
require __DIR__ . '/admin.php';
require __DIR__ . '/adminbar.php';
require __DIR__ . '/landing.php';

group( 'Atualização: pasta do zip' );

// O caso real: o zip publicado veio como "a.zip", com a pasta "savitri-savitri-access/"
// (ou outra). Sem o filtro, o WordPress instalaria em plugins/<aquela pasta> e
// deixaria a antiga no lugar — foi o que obrigou a desativar e excluir à mão.
$GLOBALS['wp_filesystem'] = new SV_Fake_FS();

$r = sv_access_source_selection( '/tmp/upgrade/outra-pasta', '/tmp/upgrade/', null, array( 'plugin' => 'savitri-access/savitri-access.php' ) );
eq( '/tmp/upgrade/savitri-access', $r, 'pasta com nome diferente é renomeada para a do plugin' );
ok( in_array( array( 'move', '/tmp/upgrade/outra-pasta/', '/tmp/upgrade/savitri-access' ), $GLOBALS['wp_filesystem']->log, true ), 'a pasta é movida para o nome certo' );

// Já com o nome certo, nada é tocado.
$GLOBALS['wp_filesystem']->log = array();
$r = sv_access_source_selection( '/tmp/outro/savitri-access', '/tmp/outro/', null, array( 'plugin' => 'savitri-access/savitri-access.php' ) );
eq( '/tmp/outro/savitri-access', $r, 'pasta com o nome certo passa intacta' );
eq( 0, count( $GLOBALS['wp_filesystem']->log ), 'e nenhum arquivo é mexido' );

// Instalação de tema ou de pacote sem plugin: não interfere.
eq( '/x/y', sv_access_source_selection( '/x/y', '/x/', null, array() ), 'sem plugin no contexto, devolve o que veio' );
eq( '/x/y', sv_access_source_selection( '/x/y', '/x/', null, array( 'plugin' => 'savitri-access.php' ) ), 'arquivo solto na raiz: não mexe' );

// Depois da instalação, o destino é a pasta do plugin.
$up = new stdClass();
$up->result = array( 'destination' => '/wp-content/plugins/pasta-errada' );
sv_access_post_install( true, array( 'plugin' => 'savitri-access/savitri-access.php', 'destination' => '/wp-content/plugins/pasta-errada' ), $up );
eq( '/wp-content/plugins/savitri-access', $up->result['destination'], 'depois de instalar, o destino é a pasta do plugin' );
echo "\n----------------------------------------\n";
printf( "PASS: %d   FAIL: %d\n", $GLOBALS['__pass'], $GLOBALS['__fail'] );
exit( $GLOBALS['__fail'] > 0 ? 1 : 0 );
