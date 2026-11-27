<?php
/**
 * Casos da aplicação: esconder menu, bloquear URL, widgets e barra.
 */

/**
 * Prepara o cenário e roda o filtro de menu.
 *
 * @param array $hidden Recursos ocultos do usuário.
 * @return array{menu:array,submenu:array}
 */
function apply_menu_filter( $hidden ) {
	$GLOBALS['__options'] = array( 'sv_access_rules' => array( 'roles' => array(), 'users' => array() ) );

	if ( $hidden ) {
		$GLOBALS['__options']['sv_access_rules']['users'][10] = array_fill_keys( $hidden, 1 );
	}

	$GLOBALS['__user'] = sv_user( 'editor', 10 );
	sv_fake_menu();
	sv_access_registry_flush();

	sv_access_filter_menu();

	return array( 'menu' => $GLOBALS['menu'], 'submenu' => $GLOBALS['submenu'] );
}

group( 'Esconder menus' );

$r = apply_menu_filter( array( 'menu:plugins.php', 'menu:users.php' ) );

$slugs = array();
foreach ( $r['menu'] as $item ) {
	$slugs[] = $item[2];
}

ok( ! in_array( 'plugins.php', $slugs, true ), 'menu Plugins escondido' );
ok( ! in_array( 'users.php', $slugs, true ), 'menu Usuários escondido' );
ok( in_array( 'edit.php', $slugs, true ), 'menu Posts continua visível' );
ok( in_array( 'index.php', $slugs, true ), 'menu Painel continua visível' );
eq( 10, count( $r['menu'] ), 'sobraram 10 dos 12 menus' );

group( 'Sem regra, tudo visível' );

$r = apply_menu_filter( array() );
eq( 12, count( $r['menu'] ), 'nenhum menu escondido sem regra' );
eq( 3, count( $r['submenu']['options-general.php'] ), 'nenhum submenu escondido sem regra' );

group( 'Esconder submenu' );

$r = apply_menu_filter( array( 'submenu:options-general.php/options-writing.php' ) );
eq( 2, count( $r['submenu']['options-general.php'] ), 'um submenu removido' );

$subs = array();
foreach ( $r['submenu']['options-general.php'] as $s ) {
	$subs[] = $s[2];
}

ok( ! in_array( 'options-writing.php', $subs, true ), 'submenu Escrita escondido' );
ok( in_array( 'options-general.php', $subs, true ), 'submenu Geral visível' );

group( 'Menu pai escondido leva os submenus' );

$r = apply_menu_filter( array( 'menu:options-general.php' ) );
ok( ! isset( $r['submenu']['options-general.php'] ), 'submenus do pai escondido também saem' );

group( 'Proteção contra trancar o usuário fora' );

// Escondendo todos os menus, a regra é ignorada.
$all = array();
foreach ( array( 'index.php', 'edit.php', 'upload.php', 'edit.php?post_type=page', 'edit-comments.php', 'themes.php', 'plugins.php', 'users.php', 'tools.php', 'options-general.php', 'sv-access', 'sv-leads' ) as $slug ) {
	$all[] = 'menu:' . $slug;
}

$r = apply_menu_filter( $all );
// O menu do Access é protegido, então sobra ele: a regra já não zera nada.
ok( count( $r['menu'] ) >= 1, 'regra que zeraria o menu não deixa o usuário sem nada' );
ok( (bool) get_transient( 'sv_access_lockout_warning' ), 'aviso de bloqueio registrado para o admin' );

$GLOBALS['__transients'] = array();

// Escondendo todos menos dois (Access + um), a regra vale.
$quase = $all;
array_pop( $quase );
array_pop( $quase );
$r = apply_menu_filter( $quase );
eq( 2, count( $r['menu'] ), 'sobrando menus, a regra é aplicada' );

group( 'Bloqueio do acesso direto pela URL' );

/**
 * Simula a requisição de uma tela do admin.
 *
 * @param string $pagenow Arquivo do admin.
 * @param array  $get     Query string.
 * @param array  $hidden  Recursos ocultos.
 * @return string 'ok' | 'blocked' | 'redirect'
 */
function visit( $pagenow, $get = array(), $hidden = array() ) {
	$GLOBALS['__options'] = array(
		'sv_access_rules' => array(
			'roles' => array(),
			'users' => array( 10 => array_fill_keys( $hidden, 1 ) ),
		),
	);
	$GLOBALS['__user']     = sv_user( 'editor', 10 );
	sv_fake_menu();
	sv_access_registry_flush();
	$GLOBALS['__pagenow']  = $pagenow;
	$GLOBALS['__die']      = null;
	$GLOBALS['__redirect'] = '';
	$_GET                  = array_merge( array( 'page' => '' ), $get );
	$GLOBALS['pagenow']    = $pagenow;

	try {
		sv_access_block_direct_access();
	} catch ( Die_Exception $e ) {
		return 'blocked';
	} catch ( Redirect_Exception $e ) {
		return 'redirect';
	}

	return 'ok';
}

eq( 'blocked', visit( 'plugins.php', array(), array( 'menu:plugins.php' ) ), 'plugins.php direto é bloqueado' );
eq( 'blocked', visit( 'users.php', array(), array( 'menu:users.php' ) ), 'users.php direto é bloqueado' );
eq( 'ok', visit( 'edit.php', array(), array( 'menu:plugins.php' ) ), 'tela não restrita abre normalmente' );
eq( 'ok', visit( 'plugins.php', array(), array() ), 'sem regra, plugins.php abre' );

// Tela de plugin: admin.php?page=slug.
eq( 'blocked', visit( 'admin.php', array( 'page' => 'woocommerce' ), array( 'menu:woocommerce' ) ), 'tela de plugin bloqueada pela chave do menu' );
eq( 'ok', visit( 'admin.php', array( 'page' => 'outro-plugin' ), array( 'menu:woocommerce' ) ), 'outra tela de plugin abre' );

// Submenu específico.
eq( 'blocked', visit( 'options-writing.php', array(), array( 'menu:options-writing.php' ) ), 'submenu bloqueado pelo próprio slug' );

// Painel escondido manda para o primeiro menu visível em vez de beco sem saída.
$GLOBALS['menu'] = array_slice( $GLOBALS['menu'], 2, null, true );
eq( 'redirect', visit( 'index.php', array(), array( 'sv-access:dashboard' ) ), 'painel escondido redireciona em vez de morrer' );

// Administrador nunca é bloqueado, mesmo com regra gravada para o papel dele.
$GLOBALS['__options'] = array(
	'sv_access_rules' => array( 'roles' => array( 'editor' => array( 'menu:plugins.php' => 1 ) ), 'users' => array() ),
);
$GLOBALS['__user']  = sv_user( 'editor', 10 );
$GLOBALS['__die']   = null;
$GLOBALS['pagenow'] = 'plugins.php';
try {
	sv_access_block_direct_access();
	$state = 'ok';
} catch ( Die_Exception $e ) {
	$state = 'blocked';
}
eq( 'blocked', $state, 'usuário comum com o papel restrito é bloqueado' );

$GLOBALS['__user'] = sv_user( 'administrator', 12, true );
$GLOBALS['__die']  = null;
try {
	sv_access_block_direct_access();
	$state = 'ok';
} catch ( Die_Exception $e ) {
	$state = 'blocked';
}
eq( 'ok', $state, 'administrador passa mesmo com o papel restrito' );

group( 'Mensagem do bloqueio' );

$GLOBALS['__options'] = array(
	'sv_access_rules' => array( 'roles' => array(), 'users' => array( 10 => array( 'menu:plugins.php' => 1 ) ) ),
);
$GLOBALS['__user']  = sv_user( 'editor', 10 );
$GLOBALS['__die']   = null;
$GLOBALS['pagenow'] = 'plugins.php';
$_GET               = array();

try {
	sv_access_block_direct_access();
} catch ( Die_Exception $e ) {
	// esperado
}

ok( null !== $GLOBALS['__die'], 'wp_die foi chamado' );
eq( 403, $GLOBALS['__die']['code'], 'responde 403, não 200' );
ok( false !== strpos( (string) $GLOBALS['__die']['msg'], 'não está disponível' ), 'mensagem explica o motivo' );

group( 'Defesa em profundidade: a tela bloqueada não renderiza' );

// Mesmo com o menu intacto, a checagem da tela barra o acesso.
$GLOBALS['__options'] = array(
	'sv_access_rules' => array( 'roles' => array(), 'users' => array( 10 => array( 'menu:tools.php' => 1 ) ) ),
);
$GLOBALS['__user']  = sv_user( 'editor', 10 );
$GLOBALS['pagenow'] = 'tools.php';
$_GET               = array();

ok( sv_access_current_screen_blocked(), 'a tela atual é reconhecida como bloqueada' );

$GLOBALS['pagenow'] = 'edit.php';
ok( ! sv_access_current_screen_blocked(), 'tela permitida não é marcada como bloqueada' );

group( 'Widgets do painel' );

$GLOBALS['__options'] = array(
	'sv_access_rules' => array( 'roles' => array(), 'users' => array( 10 => array( 'sv-access:dashboard-widgets' => 1 ) ) ),
);
$GLOBALS['__user'] = sv_user( 'editor', 10 );

$GLOBALS['wp_meta_boxes'] = array(
	'dashboard' => array(
		'normal' => array(
			'core' => array(
				'dashboard_activity'  => array( 'id' => 'dashboard_activity' ),
				'dashboard_right_now' => array( 'id' => 'dashboard_right_now' ),
			),
		),
	),
);

sv_access_filter_dashboard();
ok( empty( $GLOBALS['wp_meta_boxes']['dashboard']['normal']['core'] ), 'widgets escondidos foram removidos' );

// Remonta os widgets: o filtro anterior esvaziou a lista.
$GLOBALS['wp_meta_boxes'] = array(
	'dashboard' => array(
		'normal' => array(
			'core' => array(
				'dashboard_activity'  => array( 'id' => 'dashboard_activity' ),
				'dashboard_right_now' => array( 'id' => 'dashboard_right_now' ),
			),
		),
	),
);

$GLOBALS['__options'] = array();
sv_access_filter_dashboard();
ok( ! empty( $GLOBALS['wp_meta_boxes']['dashboard']['normal']['core'] ), 'sem regra os widgets continuam' );

group( 'Barra de administração' );

$GLOBALS['__options'] = array(
	'sv_access_rules' => array( 'roles' => array(), 'users' => array( 10 => array( 'sv-access:admin-bar' => 1 ) ) ),
);
$GLOBALS['__user'] = sv_user( 'editor', 10 );
eq( false, sv_access_filter_admin_bar( true ), 'barra escondida para quem tem a regra' );

$GLOBALS['__options'] = array();
eq( true, sv_access_filter_admin_bar( true ), 'sem regra a barra continua' );

$GLOBALS['__user'] = sv_user( 'administrator', 12, true );
$GLOBALS['__options'] = array(
	'sv_access_rules' => array( 'roles' => array( 'editor' => array( 'sv-access:admin-bar' => 1 ) ), 'users' => array() ),
);
eq( true, sv_access_filter_admin_bar( true ), 'administrador mantém a barra' );

group( 'Site público não é afetado' );

$GLOBALS['__is_admin'] = false;
$GLOBALS['__options']  = array(
	'sv_access_rules' => array( 'roles' => array(), 'users' => array( 10 => array( 'menu:plugins.php' => 1 ) ) ),
);
$GLOBALS['__user'] = sv_user( 'editor', 10 );
sv_fake_menu();
sv_access_filter_menu();
eq( 12, count( $GLOBALS['menu'] ), 'fora do admin nenhum menu é filtrado' );
$GLOBALS['__is_admin'] = true;

group( 'Catálogo sobrevive ao próprio filtro' );

// Esconder um menu e, na mesma requisição, pedir o catálogo: o item oculto
// precisa continuar listado, senão nunca mais pode ser liberado.
$GLOBALS['__options'] = array(
	'sv_access_rules' => array(
		'roles' => array(),
		'users' => array( 10 => array( 'menu:options-general.php' => 1 ) ),
	),
);
$GLOBALS['__user'] = sv_user( 'editor', 10 );
sv_fake_menu();
sv_access_registry_flush();

sv_access_filter_menu();

// O menu saiu do painel...
$slugs = array();
foreach ( $GLOBALS['menu'] as $item ) {
	$slugs[] = $item[2];
}
ok( ! in_array( 'options-general.php', $slugs, true ), 'menu oculto sai do painel' );

// ...mas continua no catálogo.
$registry = sv_access_registry();
ok( isset( $registry['menu:options-general.php'] ), 'menu oculto continua no catálogo da tela' );
ok( isset( $registry['submenu:options-general.php/options-writing.php'] ), 'submenus ocultos também continuam' );

group( 'Item de topo órfão (âncora de notificação)' );

// O Yoast registra "Academia" como menu de topo reaproveitando o slug de um
// submenu de wpseo_dashboard. Com o pai oculto, esse item ficava no painel.
$GLOBALS['menu'][] = array( 'Yoast SEO 00 notificação', 'edit_posts', 'wpseo_page_academy', '', 'menu-top' );

$GLOBALS['__options'] = array(
	'sv_access_rules' => array(
		'roles' => array(),
		'users' => array(
			10 => array(
				'menu:wpseo_dashboard' => 1,
				'submenu:wpseo_dashboard/wpseo_page_academy' => 1,
			),
		),
	),
);
$GLOBALS['__user'] = sv_user( 'editor', 10 );
sv_access_registry_flush();

sv_access_filter_menu();

$slugs = array();
foreach ( $GLOBALS['menu'] as $item ) {
	$slugs[] = $item[2];
}

ok( ! in_array( 'wpseo_page_academy', $slugs, true ), 'âncora de notificação sai junto com o pai oculto' );
ok( ! in_array( 'wpseo_dashboard', $slugs, true ), 'menu principal do plugin continua oculto' );

group( 'Access só é protegido para administrador' );

$GLOBALS['__options'] = array(
	'sv_access_rules' => array(
		'roles' => array(),
		'users' => array( 10 => array( 'menu:sv-access' => 1 ) ),
	),
);
$GLOBALS['__user'] = sv_user( 'editor', 10 );
sv_fake_menu();
sv_access_registry_flush();
sv_access_filter_menu();

$slugs = array();
foreach ( $GLOBALS['menu'] as $item ) {
	$slugs[] = $item[2];
}
ok( ! in_array( 'sv-access', $slugs, true ), 'para usuário comum o menu do Access pode ser ocultado' );

// Administrador: nunca.
$GLOBALS['__options'] = array(
	'sv_access_rules' => array(
		'roles' => array(),
		'users' => array( 12 => array( 'menu:sv-access' => 1 ) ),
	),
);
$GLOBALS['__user'] = sv_user( 'administrator', 12, true );
sv_fake_menu();
sv_access_registry_flush();
sv_access_filter_menu();

$slugs = array();
foreach ( $GLOBALS['menu'] as $item ) {
	$slugs[] = $item[2];
}
ok( in_array( 'sv-access', $slugs, true ), 'administrador nunca perde o menu do Access' );

group( 'Painel oculto: destino do redirecionamento' );

// O bug que derrubou o painel da Nádia: o "primeiro menu visível" era o próprio
// Painel (index.php), então o redirecionamento voltava para a tela bloqueada e
// o navegador dava ERR_TOO_MANY_REDIRECTS.
$GLOBALS['__options'] = array(
	'sv_access_rules' => array(
		'roles' => array( 'author' => array( 'sv-access:dashboard' => 1 ) ),
	),
);
$GLOBALS['__user'] = sv_user( 'author', 10 );
sv_fake_menu();
sv_access_registry_flush();

$url = sv_access_first_visible_url();

ok( '' !== $url, 'há um destino quando o painel está oculto' );
ok( false === strpos( $url, 'index.php' ), 'o destino nunca é o próprio painel' );

// Com o painel oculto e o menu de Posts disponível, o destino é Posts.
ok( false !== strpos( $url, 'edit.php' ), 'o destino é o primeiro menu de verdade (Posts)' );

group( 'Painel oculto: nada visível, não redireciona em laço' );

// Só o painel e itens ocultos: não há destino válido.
$GLOBALS['__options'] = array(
	'sv_access_rules' => array(
		'roles' => array(
			'author' => array(
				'sv-access:dashboard'      => 1,
				'menu:edit.php'            => 1,
				'menu:upload.php'          => 1,
				'menu:edit-comments.php'   => 1,
				'menu:edit.php?post_type=page' => 1,
				'menu:themes.php'          => 1,
				'menu:plugins.php'         => 1,
				'menu:users.php'           => 1,
				'menu:tools.php'           => 1,
				'menu:options-general.php' => 1,
				'menu:sv-access'           => 1,
				'menu:sv-leads'            => 1,
			),
		),
	),
);
$GLOBALS['__user'] = sv_user( 'author', 10 );
sv_fake_menu();
sv_access_registry_flush();

eq( '', sv_access_first_visible_url(), 'sem menu visível não há destino (evita laço)' );

group( 'Painel oculto: item oculto não serve de destino' );

$GLOBALS['__options'] = array(
	'sv_access_rules' => array(
		'roles' => array(
			'author' => array(
				'sv-access:dashboard' => 1,
				'menu:edit.php'       => 1,
			),
		),
	),
);
// Dá ao usuário as capacidades reais de um Autor, para haver mais de um
// menu candidato e podermos provar que o oculto é pulado.
$GLOBALS['__user'] = new WP_User( 10, array( 'author' ), array( 'edit_posts' => true, 'upload_files' => true ) );
sv_fake_menu();
sv_access_registry_flush();

$url = sv_access_first_visible_url();
ok( false === strpos( $url, 'edit.php' ), 'Posts (oculto) não é escolhido como destino' );
ok( false !== strpos( $url, 'upload.php' ), 'escolhe o próximo menu visível (Mídia)' );

group( 'Painel oculto: separador não é destino' );

$GLOBALS['__options'] = array(
	'sv_access_rules' => array(
		'roles' => array( 'author' => array( 'sv-access:dashboard' => 1 ) ),
	),
);
$GLOBALS['__user'] = new WP_User( 10, array( 'author' ), array( 'edit_posts' => true, 'upload_files' => true ) );
sv_fake_menu();

// Separadores reais do WordPress: aparecem no menu mas não são telas.
array_unshift(
	$GLOBALS['menu'],
	array( '', 'read', 'separator1' ),
	array( '', 'read', 'separator2' )
);

sv_access_registry_flush();

$url = sv_access_first_visible_url();

ok( false === strpos( $url, 'separator' ), 'separador não é escolhido como destino' );
ok( false !== strpos( $url, 'edit.php' ), 'escolhe o primeiro menu real (Posts)' );
