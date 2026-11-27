<?php
/**
 * Catálogo de recursos do painel: menus, submenus, widgets e a barra.
 *
 * Tudo é identificado por uma chave estável (string), para a regra continuar
 * válida mesmo que o menu mude de posição ou de título.
 *
 * @package savitri-access
 */

defined( 'ABSPATH' ) || exit;

/**
 * Recursos que sempre existem, independentes de plugin ativo.
 *
 * @return array<string,array<string,mixed>>
 */
function sv_access_core_resources() {
	return array(
		'sv-access:dashboard'       => array(
			'label' => __( 'Painel (tela inicial do admin)', 'savitri-access' ),
			'group' => 'dashboard',
			'note'  => __( 'Se ficar oculto, o usuário é levado ao primeiro menu que ainda enxerga.', 'savitri-access' ),
			'menu'  => 'index.php',
		),
		'sv-access:dashboard-widgets' => array(
			'label' => __( 'Widgets do painel', 'savitri-access' ),
			'group' => 'dashboard',
			'note'  => __( 'Blocos como "No radar", "Atividade" e "Rascunho rápido".', 'savitri-access' ),
		),
		'sv-access:admin-bar'       => array(
			'label' => __( 'Barra de administração no topo do site', 'savitri-access' ),
			'group' => 'chrome',
			'note'  => __( 'A faixa preta que aparece no site para usuários logados.', 'savitri-access' ),
		),
	);
}

/**
 * Widgets do painel disponíveis.
 *
 * @return array<string,string>
 */
function sv_access_dashboard_widgets() {
	return array(
		'dashboard_activity'      => __( 'Atividade', 'savitri-access' ),
		'dashboard_right_now'     => __( 'No radar', 'savitri-access' ),
		'dashboard_site_health'   => __( 'Saúde do site', 'savitri-access' ),
		'dashboard_quick_press'   => __( 'Rascunho rápido', 'savitri-access' ),
		'dashboard_primary'       => __( 'Eventos e notícias do WordPress', 'savitri-access' ),
		'dashboard_php_nag'       => __( 'Aviso de versão do PHP', 'savitri-access' ),
		'dashboard_browser_nag'   => __( 'Aviso de navegador', 'savitri-access' ),
	);
}

/**
 * Monta o catálogo a partir do menu já registrado pelo WordPress.
 *
 * Precisa rodar depois que todos os plugins registraram os menus (admin_menu),
 * por isso é chamado no admin_init.
 *
 * @return array<string,array<string,mixed>>
 */
function sv_access_registry() {
	// O cache guarda o catálogo desta requisição; ele precisa ser montado depois
	// do admin_menu, quando os plugins já registraram seus menus.
	if ( isset( $GLOBALS['sv_access_registry_cache'] ) ) {
		return $GLOBALS['sv_access_registry_cache'];
	}

	global $menu, $submenu;

	$resources = sv_access_core_resources();

	if ( ! is_array( $menu ) || ! $menu ) {
		// Menu ainda não construído: devolve só o que é fixo, sem guardar em
		// cache, para a próxima chamada (mais tarde) montar o catálogo completo.
		return $resources;
	}

	foreach ( $menu as $item ) {
		$slug  = isset( $item[2] ) ? (string) $item[2] : '';
		$title = isset( $item[0] ) ? wp_strip_all_tags( (string) $item[0] ) : '';

		if ( '' === $slug || '' === trim( $title ) ) {
			continue;
		}

		$key = 'menu:' . $slug;

		$resources[ $key ] = array(
			'label' => trim( $title ),
			'group' => 'menus',
			'menu'  => $slug,
			'cap'   => isset( $item[1] ) ? (string) $item[1] : '',
		);

		if ( empty( $submenu[ $slug ] ) || ! is_array( $submenu[ $slug ] ) ) {
			continue;
		}

		foreach ( $submenu[ $slug ] as $sub ) {
			$sub_slug  = isset( $sub[2] ) ? (string) $sub[2] : '';
			$sub_title = isset( $sub[0] ) ? wp_strip_all_tags( (string) $sub[0] ) : '';

			if ( '' === $sub_slug || '' === trim( $sub_title ) ) {
				continue;
			}

			$resources[ 'submenu:' . $slug . '/' . $sub_slug ] = array(
				'label' => trim( $sub_title ),
				'group' => 'submenus',
				'parent' => trim( $title ),
				'menu'  => $slug,
				'sub'   => $sub_slug,
				'cap'   => isset( $sub[1] ) ? (string) $sub[1] : '',
			);
		}
	}

	$GLOBALS['sv_access_registry_cache'] = $resources;

	return $resources;
}

/**
 * Descarta o catálogo em cache.
 *
 * Serve para os testes e para quando um plugin muda o menu na mesma requisição.
 *
 * @return void
 */
function sv_access_registry_flush() {
	unset( $GLOBALS['sv_access_registry_cache'] );
}

/**
 * Agrupa o catálogo para exibição na tela.
 *
 * @return array<string,array<string,array<string,mixed>>>
 */
function sv_access_registry_grouped() {
	$resources = sv_access_registry();
	$out       = array();

	foreach ( $resources as $key => $item ) {
		$group = (string) ( $item['group'] ?? 'menus' );

		// Submenus ficam sob o menu pai, para a tela mostrar a árvore.
		if ( 'submenus' === $group ) {
			$parent_key = 'menu:' . $item['menu'];
			$out['menus'][ $parent_key ]['subs'][ $key ] = $item;
			continue;
		}

		if ( ! isset( $out[ $group ][ $key ] ) ) {
			$out[ $group ][ $key ] = $item;
		}
	}

	return $out;
}
