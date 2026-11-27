<?php
/**
 * Testes da barra de administração: catálogo e ocultação por botão.
 *
 * @package savitri-access
 */

group( 'Barra: catálogo de botões' );

$items = sv_access_admin_bar_core_items();

ok( isset( $items['search'] ), 'busca está no catálogo' );
ok( isset( $items['comments'] ), 'comentários está no catálogo' );
ok( isset( $items['new-content'] ), 'novo está no catálogo' );
ok( isset( $items['my-account'] ), 'minha conta está no catálogo' );
ok( isset( $items['site-name'] ), 'nome do site está no catálogo' );
ok( isset( $items['wp-logo'] ), 'logo do WordPress está no catálogo' );
ok( count( $items ) >= 10, 'catálogo cobre os botões principais do core' );

group( 'Barra: chave e validação' );

eq( 'adminbar:search', sv_access_admin_bar_key( 'search' ), 'chave do botão é adminbar:<id>' );

ok( sv_access_is_valid_key( 'adminbar:search' ), 'adminbar:search é válido' );
ok( sv_access_is_valid_key( 'adminbar:my-account' ), 'adminbar:my-account é válido' );
ok( sv_access_is_valid_key( 'adminbar:wpseo-menu' ), 'adminbar com id de plugin é válido' );

ok( ! sv_access_is_valid_key( 'adminbar:' ), 'adminbar sem id é recusado' );
ok( ! sv_access_is_valid_key( 'adminbar:a/b' ), 'adminbar não aceita barra' );
ok( ! sv_access_is_valid_key( 'adminbar:../x' ), 'adminbar com travessia é recusado' );
ok( ! sv_access_is_valid_key( 'adminbar:<script>' ), 'adminbar com HTML é recusado' );

group( 'Barra: normalização mantém a chave' );

$n = sv_access_normalize_hidden( array( 'adminbar:search', 'adminbar:comments' ) );
ok( isset( $n['adminbar:search'] ), 'adminbar:search sobrevive à normalização' );
ok( isset( $n['adminbar:comments'] ), 'adminbar:comments sobrevive à normalização' );

group( 'Barra: itens de plugin entram no catálogo' );

$GLOBALS['sv_access_admin_bar_nodes'] = array( 'wpseo-menu' => 'SEO' );
$with_plugin = sv_access_admin_bar_items();
ok( isset( $with_plugin['wpseo-menu'] ), 'nó de plugin aparece no catálogo' );
eq( 'SEO', $with_plugin['wpseo-menu'], 'rótulo do plugin é usado' );
ok( isset( $with_plugin['search'] ), 'core continua no catálogo junto' );

$GLOBALS['sv_access_admin_bar_nodes'] = array();

group( 'Barra: remove o botão marcado' );

$bar = new WP_Admin_Bar();
$bar->add_node( array( 'id' => 'search', 'title' => 'Busca' ) );
$bar->add_node( array( 'id' => 'comments', 'title' => 'Comentários' ) );
$bar->add_node( array( 'id' => 'new-content', 'title' => 'Novo' ) );

$GLOBALS['__options'] = array(
	'sv_access_rules' => array(
		'roles' => array(),
		'users' => array( 10 => array( 'adminbar:search' => 1, 'adminbar:new-content' => 1 ) ),
	),
);
$GLOBALS['__user'] = sv_user( 'editor', 10 );

sv_access_capture_admin_bar( $bar );

ok( ! $bar->has_node( 'search' ), 'botão marcado sai da barra' );
ok( ! $bar->has_node( 'new-content' ), 'segundo botão marcado também sai' );
ok( $bar->has_node( 'comments' ), 'botão não marcado permanece' );

group( 'Barra: nada marcado, nada removido' );

$bar2 = new WP_Admin_Bar();
$bar2->add_node( array( 'id' => 'search', 'title' => 'Busca' ) );
$bar2->add_node( array( 'id' => 'comments', 'title' => 'Comentários' ) );

$GLOBALS['__options'] = array(
	'sv_access_rules' => array( 'roles' => array( 'editor' => array() ), 'users' => array() ),
);

sv_access_capture_admin_bar( $bar2 );

ok( $bar2->has_node( 'search' ), 'sem marcação a busca fica' );
ok( $bar2->has_node( 'comments' ), 'sem marcação os comentários ficam' );

group( 'Barra: barra inteira oculta dispensa os botões' );

$bar3 = new WP_Admin_Bar();
$bar3->add_node( array( 'id' => 'search', 'title' => 'Busca' ) );

$GLOBALS['__options'] = array(
	'sv_access_rules' => array(
		'roles' => array(),
		'users' => array(
			10 => array(
				'sv-access:admin-bar' => 1,
				'adminbar:search'     => 1,
			),
		),
	),
);

sv_access_capture_admin_bar( $bar3 );

// Com a barra inteira oculta nada é renderizado; remover o nó é inofensivo,
// mas o filtro de show_admin_bar é quem manda.
ok( true, 'sem erro ao combinar barra inteira com botões' );

$GLOBALS['__options'] = array();
$GLOBALS['sv_access_admin_bar_nodes'] = array();

group( 'Barra: CSS cobre a lateral do painel (WP 7)' );

// No WP 7 a barra também é desenhada na lateral, sem disparar admin_bar_menu.
// O CSS por id do nó resolve os dois casos.
$GLOBALS['__options'] = array(
	'sv_access_rules' => array(
		'roles' => array(),
		'users' => array( 10 => array( 'adminbar:wp-logo' => 1, 'adminbar:search' => 1 ) ),
	),
);
$GLOBALS['__user'] = sv_user( 'editor', 10 );

ob_start();
sv_access_admin_bar_css();
$css = (string) ob_get_clean();

ok( false !== strpos( $css, '#wp-admin-bar-wp-logo' ), 'CSS esconde o logo' );
ok( false !== strpos( $css, '#wp-admin-bar-search' ), 'CSS esconde a busca' );
ok( false === strpos( $css, '#wp-admin-bar-comments' ), 'não esconde o que não foi marcado' );
ok( false !== strpos( $css, 'display:none' ), 'a regra realmente esconde' );
ok( false !== strpos( $css, '!important' ), 'usa important para vencer o core' );

group( 'Barra: CSS ignora id malicioso' );

$GLOBALS['__options'] = array(
	'sv_access_rules' => array(
		'roles' => array(),
		'users' => array( 10 => array( 'adminbar:a{b}' => 1, 'adminbar:x y' => 1 ) ),
	),
);

ob_start();
sv_access_admin_bar_css();
$css2 = (string) ob_get_clean();

ok( false === strpos( $css2, '{b}' ), 'id com chave não entra no CSS' );
ok( false === strpos( $css2, 'x y' ), 'id com espaço não entra no CSS' );

group( 'Barra: remoção funciona mesmo com a barra inteira marcada' );

// O bug reportado: sv-access:admin-bar marcado fazia o código sair cedo e não
// remover nenhum botão.
$bar4 = new WP_Admin_Bar();
$bar4->add_node( array( 'id' => 'wp-logo', 'title' => 'logo' ) );
$bar4->add_node( array( 'id' => 'comments', 'title' => 'c' ) );

$GLOBALS['__options'] = array(
	'sv_access_rules' => array(
		'roles' => array(),
		'users' => array(
			10 => array(
				'sv-access:admin-bar' => 1,
				'adminbar:wp-logo'    => 1,
			),
		),
	),
);
$GLOBALS['__user'] = sv_user( 'editor', 10 );

sv_access_remove_admin_bar_nodes( $bar4, (array) $bar4->get_nodes() );

ok( ! $bar4->has_node( 'wp-logo' ), 'remove o botão mesmo com a barra inteira marcada' );
ok( $bar4->has_node( 'comments' ), 'o não marcado permanece' );

$GLOBALS['__options'] = array();

group( 'Barra: botão só com ícone entra no catálogo (caso LiteSpeed)' );

// O LiteSpeed desenha o botão apenas como ícone, sem texto. Antes, o nó era
// descartado pelo título vazio: ele aparecia na barra e não na tela, então
// não havia como ocultá-lo.
$GLOBALS['__options'] = array();

$bar_icon = new WP_Admin_Bar();
$bar_icon->add_node(
	array(
		'id'    => 'litespeed-menu',
		'title' => '<span class="ab-icon" title="LiteSpeed Cache Purge All - LSCache"></span>',
	)
);
$bar_icon->add_node(
	array(
		'id'     => 'litespeed-purge-all',
		'title'  => 'Limpar tudo',
		'parent' => 'litespeed-menu',
	)
);

sv_access_capture_admin_bar( $bar_icon );

$cat = sv_access_admin_bar_items();

ok( isset( $cat['litespeed-menu'] ), 'botão só-ícone entra no catálogo' );
eq( 'LiteSpeed Cache Purge All - LSCache', $cat['litespeed-menu'], 'nome vem do atributo title da marcação' );
ok( ! isset( $cat['litespeed-purge-all'] ), 'submenu do plugin não vira item de topo' );

// Sem title nem aria-label, o ID vira o rótulo — melhor que ficar de fora.
$bar_icon2 = new WP_Admin_Bar();
$bar_icon2->add_node( array( 'id' => 'sem-nome', 'title' => '<span class="ab-icon"></span>' ) );
sv_access_capture_admin_bar( $bar_icon2 );

$cat2 = sv_access_admin_bar_items();
ok( isset( $cat2['sem-nome'] ), 'só-ícone sem rótulo também entra no catálogo' );

// E o botão marcado realmente sai da barra.
$GLOBALS['__options'] = array(
	'sv_access_rules' => array(
		'roles' => array(),
		'users' => array( 10 => array( 'adminbar:litespeed-menu' => 1 ) ),
	),
);
$GLOBALS['__user'] = sv_user( 'editor', 10 );

$bar_icon3 = new WP_Admin_Bar();
$bar_icon3->add_node( array( 'id' => 'litespeed-menu', 'title' => '<span class="ab-icon" title="LiteSpeed"></span>' ) );
$bar_icon3->add_node( array( 'id' => 'search', 'title' => 'Busca' ) );

sv_access_capture_admin_bar( $bar_icon3 );

ok( ! $bar_icon3->has_node( 'litespeed-menu' ), 'botão só-ícone marcado sai da barra' );
ok( $bar_icon3->has_node( 'search' ), 'os demais continuam' );

$GLOBALS['__options'] = array();
$GLOBALS['sv_access_admin_bar_nodes'] = array();

group( 'Barra: itens da direita entram no catálogo (caso Ctrl+K)' );

// Na barra, os botões da direita são filhos de "top-secondary"/"top-menu".
// Filtrar só nó de topo deixava a paleta de comandos (Ctrl+K) de fora: ela
// aparecia no painel e não na lista, sem como ocultar.
$GLOBALS['__options'] = array();

$bar_cp = new WP_Admin_Bar();
$bar_cp->add_node( array( 'id' => 'top-secondary', 'title' => '' ) );
$bar_cp->add_node(
	array(
		'parent' => 'top-secondary',
		'id'     => 'command-palette',
		'title'  => '<span class="ab-icon" aria-hidden="true"></span><span class="ab-label"><kbd>Ctrl+K</kbd></span>',
	)
);
$bar_cp->add_node( array( 'id' => 'search', 'title' => '<form id="adminbarsearch"></form>', 'parent' => 'top-secondary' ) );

sv_access_capture_admin_bar( $bar_cp );
$cat_cp = sv_access_admin_bar_items();

ok( isset( $cat_cp['command-palette'] ), 'paleta de comandos (Ctrl+K) entra no catálogo' );
ok( isset( $cat_cp['search'] ), 'busca entra no catálogo' );
ok( false === strpos( (string) $cat_cp['search'], 'Ctrl+K' ), 'busca não é rotulada como Ctrl+K' );

// O nó marcado realmente sai da barra.
$GLOBALS['__options'] = array(
	'sv_access_rules' => array(
		'roles' => array(),
		'users' => array( 10 => array( 'adminbar:command-palette' => 1 ) ),
	),
);
$GLOBALS['__user'] = sv_user( 'editor', 10 );

$bar_cp2 = new WP_Admin_Bar();
$bar_cp2->add_node( array( 'id' => 'top-secondary', 'title' => '' ) );
$bar_cp2->add_node( array( 'parent' => 'top-secondary', 'id' => 'command-palette', 'title' => 'Ctrl+K' ) );
$bar_cp2->add_node( array( 'parent' => 'top-secondary', 'id' => 'my-account', 'title' => 'Conta' ) );

sv_access_capture_admin_bar( $bar_cp2 );

ok( ! $bar_cp2->has_node( 'command-palette' ), 'Ctrl+K marcado sai da barra' );
ok( $bar_cp2->has_node( 'my-account' ), 'os demais da direita continuam' );

$GLOBALS['__options'] = array();
$GLOBALS['sv_access_admin_bar_nodes'] = array();
