<?php
/**
 * Avisos e pílula de versão, no modo como a tela os monta.
 *
 * Cobre o que pode quebrar sem ninguém ver: o tipo deduzido das classes do
 * wp-admin, a limpeza do HTML de outro plugin, o escape do texto e as três
 * variantes da pílula.
 *
 * Rode com: php tests/notices.php
 */

if ( PHP_SAPI !== 'cli' ) {
	exit( 'Somente CLI.' );
}

define( 'ABSPATH', '/' );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'SV_ACCESS_VERSION', '1.8.2' );

$GLOBALS['transients'] = array();

function __( $s, $d = null ) { return $s; }
function esc_html__( $s, $d = null ) { return $s; }
function esc_attr__( $s, $d = null ) { return $s; }
function esc_html( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_attr( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function add_action() {}
function add_filter() {}
function get_transient( $k ) { return $GLOBALS['transients'][ $k ] ?? false; }
function set_transient( $k, $v, $t = 0 ) { $GLOBALS['transients'][ $k ] = $v; return true; }
function delete_transient( $k ) { unset( $GLOBALS['transients'][ $k ] ); return true; }
function delete_site_transient( $k ) { return true; }
function admin_url( $p = '' ) { return 'https://exemplo.test/wp-admin/' . $p; }
function wp_nonce_url( $u, $a = '' ) { return $u . '&_wpnonce=x'; }
function wp_nonce_field( $a = '', $b = '' ) { echo '<input type="hidden" value="nonce">'; }
function wp_kses_post( $t ) { return (string) $t; }
function esc_url( $u ) { return htmlspecialchars( (string) $u, ENT_QUOTES ); }
function esc_attr_e( $s, $d = null ) { echo htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_html_e( $s, $d = null ) { echo htmlspecialchars( (string) $s, ENT_QUOTES ); }
function add_query_arg( $args, $url = '' ) {
	if ( ! is_array( $args ) ) { return $url; }
	$sep = false === strpos( $url, '?' ) ? '?' : '&';
	$parts = array();
	foreach ( $args as $k => $v ) { $parts[] = rawurlencode( (string) $k ) . '=' . rawurlencode( (string) $v ); }
	return $url . $sep . implode( '&', $parts );
}
function wp_safe_redirect( $u ) { $GLOBALS['__redirect'] = $u; }
function current_user_can( $c ) { return true; }
function check_admin_referer( $a = '' ) { return true; }
function is_admin() { return true; }
function is_wp_error( $t ) { return $t instanceof WP_Error; }
function wp_remote_get( $u, $a = array() ) { return array( 'code' => 404, 'body' => '{}' ); }
function wp_remote_retrieve_response_code( $r ) { return (int) ( $r['code'] ?? 0 ); }
function wp_remote_retrieve_body( $r ) { return (string) ( $r['body'] ?? '' ); }

class WP_Error {
	private $c; private $m;
	public function __construct( $c = '', $m = '' ) { $this->c = $c; $this->m = $m; }
	public function get_error_code() { return $this->c; }
	public function get_error_message() { return $this->m; }
}

// A pílula consulta o updater: ele volta com "sem versão publicada" (404),
// que é justamente o estado "Sem verificação".
require_once __DIR__ . '/../includes/class-savitri-access-update.php';
require_once __DIR__ . '/../includes/class-savitri-access-notices.php';

$pass = 0; $fail = 0;
function check( $label, $cond, $extra = '' ) {
	global $pass, $fail;
	if ( $cond ) { $pass++; echo "  ok   $label\n"; } else { $fail++; echo "  FAIL $label" . ( '' !== $extra ? "  [$extra]" : '' ) . "\n"; }
}

function capturar( $fn ) {
	ob_start();
	$fn();
	return (string) ob_get_clean();
}

echo "== Tipo do aviso, pelas classes do wp-admin ==\n";
check( 'notice-error → error', 'error' === sv_access_notice_type( '<div class="notice notice-error">x</div>' ) );
check( 'notice-warning → warn', 'warn' === sv_access_notice_type( '<div class="notice notice-warning">x</div>' ) );
check( 'notice-info → info', 'info' === sv_access_notice_type( '<div class="notice notice-info">x</div>' ) );
check( 'notice-success → ok', 'ok' === sv_access_notice_type( '<div class="notice notice-success">x</div>' ) );
check( 'sem classe → ok', 'ok' === sv_access_notice_type( '<div class="updated">x</div>' ) );

echo "\n== Limpeza do aviso de outro plugin ==\n";
$html = '<div class="notice notice-success is-dismissible"><p>Todos os caches foram limpos.</p><button type="button" class="notice-dismiss"><span class="screen-reader-text">Dispensar</span></button></div>';
$limpo = sv_access_notice_inner( $html );
check( 'tirou o botão de dispensar', false === strpos( $limpo, 'notice-dismiss' ) );
check( 'tirou a div externa', false === strpos( $limpo, 'class="notice' ) );
check( 'manteve o texto', false !== strpos( $limpo, 'Todos os caches foram limpos.' ) );

$com_icon = '<div class="notice notice-info"><span class="dashicons dashicons-info"></span><p>Oi</p></div>';
check( 'tirou o dashicon solto', false === strpos( sv_access_notice_inner( $com_icon ), 'dashicons' ) );

echo "\n== O aviso impresso ==\n";
$out = capturar( function () { sv_access_render_alert( 'ok', 'Todos os caches foram limpos.' ); } );
check( 'tem a classe do tipo', false !== strpos( $out, 'sv-alert--ok' ) );
check( 'tem o texto', false !== strpos( $out, 'Todos os caches foram limpos.' ) );
check( 'tem o botão de fechar', false !== strpos( $out, 'sv-alert__close' ) );
check( 'a classe appears uma vez', 1 === substr_count( $out, 'sv-alert sv-alert--ok' ) );

$out = capturar( function () { sv_access_render_alert( 'error', '<b>negrito</b>' ); } );
check( 'texto simples é escapado', false !== strpos( $out, '&lt;b&gt;' ) );

$out = capturar( function () { sv_access_render_alert( 'info', '<b>negrito</b>', true ); } );
check( 'html passa quando pedido', false !== strpos( $out, '<b>negrito</b>' ) );

echo "\n== Pílula de versão ==\n";
$GLOBALS['transients'] = array();
$out = capturar( 'sv_access_render_version_pill' );
check( 'sem consulta → Sem verificação', false !== strpos( $out, 'Sem verificação' ) );
check( 'mostra a versão instalada', false !== strpos( $out, 'v1.8.2 instalada' ) );
check( 'tem o botão de verificar', false !== strpos( $out, 'value="sv_access_check"' ) );
check( 'sem aviso de atualização quando não sabe', false === strpos( $out, 'Atualizar para' ) );

echo "\n== Aviso de página, pelo código na URL ==\n";
$out = capturar( function () { sv_access_render_page_notices( 'update_current' ); } );
check( 'update_current diz que está atualizado', false !== strpos( $out, 'versão mais recente' ) );

$out = capturar( function () { sv_access_render_page_notices( 'update_error' ); } );
check( 'update_error sem transient usa texto padrão', false !== strpos( $out, 'Não foi possível consultar o GitHub.' ) );

$GLOBALS['transients']['sv_access_update_error'] = 'O GitHub respondeu 403.';
$out = capturar( function () { sv_access_render_page_notices( 'update_error' ); } );
check( 'update_error usa a mensagem guardada', false !== strpos( $out, 'O GitHub respondeu 403.' ) );
check( 'e apaga o transient', false === get_transient( 'sv_access_update_error' ) );

$out = capturar( function () { sv_access_render_page_notices( 'codigo_inventado' ); } );
check( 'código desconhecido não imprime nada', '' === trim( $out ) );

echo "\n== A URL de volta ==\n";
check( 'mantém a página', false !== strpos( sv_access_admin_self_url( array( 'sv_access_notice' => 'update_found' ) ), 'page=sv-access' ) );
check( 'leva o aviso', false !== strpos( sv_access_admin_self_url( array( 'sv_access_notice' => 'update_found' ) ), 'sv_access_notice=update_found' ) );

echo "\n----------------------------------------\n";
echo "passou: $pass   falhou: $fail\n";
exit( $fail > 0 ? 1 : 0 );
