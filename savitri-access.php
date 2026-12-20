<?php
/**
 * Plugin Name:       Savitri Access
 * Description:       Controla quais recursos do painel do WordPress cada papel e cada usuário enxerga: oculta menus, submenus, widgets do dashboard e barra de administração, e bloqueia o acesso direto pela URL.
 * Version:           1.8.5
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Anderson Dietrich
 * License:           GPL-3.0-or-later
 * Text Domain:       savitri-access
 *
 * @package savitri-access
 */

defined( 'ABSPATH' ) || exit;

define( 'SV_ACCESS_VERSION', '1.8.5' );
define( 'SV_ACCESS_FILE', __FILE__ );
define( 'SV_ACCESS_DIR', plugin_dir_path( __FILE__ ) );
define( 'SV_ACCESS_URL', plugin_dir_url( __FILE__ ) );

require_once SV_ACCESS_DIR . 'includes/class-sv-access-rules.php';
require_once SV_ACCESS_DIR . 'includes/class-sv-access-registry.php';
require_once SV_ACCESS_DIR . 'includes/class-sv-access-enforce.php';
/**
 * Carrega um arquivo do plugin só se ele existir.
 *
 * Uma atualização parcial (arquivo principal novo chegando antes dos demais)
 * faria o require falhar e derrubaria o site inteiro com erro crítico. Assim,
 * no pior caso o recurso fica inativo, mas o site continua no ar.
 *
 * @param string $relative Caminho relativo dentro do plugin.
 * @return bool
 */
function sv_access_include( $relative ) {
	$path = SV_ACCESS_DIR . ltrim( (string) $relative, '/' );

	if ( ! file_exists( $path ) ) {
		if ( function_exists( 'error_log' ) ) { // phpcs:ignore WordPress.PHP.DevelopmentFunctions
			error_log( 'Savitri Access: arquivo ausente, recurso desativado -> ' . $path ); // phpcs:ignore
		}

		return false;
	}

	require_once $path;

	return true;
}

sv_access_include( 'includes/class-sv-access-admin-bar.php' );
require_once SV_ACCESS_DIR . 'includes/class-sv-access-admin.php';
require_once SV_ACCESS_DIR . 'includes/class-sv-access-menu-icon.php';

// Atualização pelo GitHub (repositório público anderdietrich/savitri-access).
require_once SV_ACCESS_DIR . 'includes/class-savitri-access-update.php';
require_once SV_ACCESS_DIR . 'includes/class-savitri-access-notices.php';

/**
 * Papéis editáveis, na ordem exibida.
 *
 * @return array<string,string>
 */
function sv_access_roles() {
	$roles = wp_roles()->roles;
	$out   = array();

	foreach ( $roles as $key => $role ) {
		$out[ $key ] = translate_user_role( (string) $role['name'] );
	}

	return $out;
}

/**
 * Recursos que NUNCA podem ficar ocultos de um administrador.
 *
 * Se ele se escondesse da própria ferramenta de permissões, não teria como
 * desfazer pelo painel.
 *
 * @return string[]
 */
function sv_access_protected_keys() {
	// Com o menu único, a ferramenta é um submenu de "Savitri". O pai também
	// fica protegido: escondê-lo levaria junto TODAS as telas dos plugins.
	return array( 'submenu:savitri/sv-access', 'menu:savitri', 'menu:sv-access' );
}

/**
 * O usuário pode ser restringido?
 *
 * Agora inclui o administrador: ele configura o que enxerga, menos a própria
 * ferramenta de permissões.
 *
 * @param WP_User|null $user Usuário.
 * @return bool
 */
function sv_access_can_restrict( $user = null ) {
	$user = $user instanceof WP_User ? $user : wp_get_current_user();

	return (bool) ( $user && $user->ID );
}
