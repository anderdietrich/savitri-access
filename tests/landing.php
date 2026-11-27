<?php
/**
 * Testes da tela de destino ("ao entrar no painel, abrir").
 *
 * @package savitri-access
 */

group( 'Destino: gravação e leitura' );

$GLOBALS['__options'] = array();
$GLOBALS['__users']   = array(
	10 => sv_user( 'editor', 10 ),
	12 => sv_user( 'administrator', 12, true ),
);

ok( sv_access_save_landing( 'role', 'editor', 'menu:edit.php' ), 'salva destino para o papel' );
eq( 'menu:edit.php', sv_access_landing_key( 'role', 'editor' ), 'lê o destino do papel' );

ok( sv_access_save_landing( 'user', '10', 'menu:upload.php' ), 'salva destino para o usuário' );
eq( 'menu:upload.php', sv_access_landing_key( 'user', 10 ), 'lê o destino do usuário' );

// Vazio remove a escolha (volta a automático).
ok( sv_access_save_landing( 'user', '10', '' ), 'aceita limpar a escolha' );
eq( '', sv_access_landing_key( 'user', 10 ), 'escolha removida' );

group( 'Destino: recusas' );

ok( ! sv_access_save_landing( 'role', 'editor', 'menu:index.php' ), 'o próprio painel é recusado' );
ok( ! sv_access_save_landing( 'role', 'editor', 'lixo' ), 'chave inválida é recusada' );
ok( ! sv_access_save_landing( 'role', 'editor', 'submenu:a/b' ), 'submenu não serve (só menu de topo)' );
ok( ! sv_access_save_landing( 'role', 'naoexiste', 'menu:edit.php' ), 'papel inexistente é recusado' );
ok( ! sv_access_save_landing( 'user', '999', 'menu:edit.php' ), 'usuário inexistente é recusado' );

group( 'Destino: usuário vence o papel' );

$GLOBALS['__options'] = array();
sv_access_save_landing( 'role', 'editor', 'menu:edit.php' );

$u = sv_user( 'editor', 10 );
eq( 'menu:edit.php', sv_access_landing_for_user( $u ), 'sem regra própria, usa a do papel' );

sv_access_save_landing( 'user', '10', 'menu:upload.php' );
eq( 'menu:upload.php', sv_access_landing_for_user( $u ), 'regra do usuário vence a do papel' );

group( 'Destino: sem escolha é automático' );

$GLOBALS['__options'] = array();
eq( '', sv_access_landing_for_user( sv_user( 'editor', 10 ) ), 'sem configuração, nenhum destino' );

group( 'Destino: URL resolvida' );

$GLOBALS['__options'] = array(
	'sv_access_rules'    => array( 'roles' => array(), 'users' => array() ),
	'sv_access_landings' => array( 'roles' => array(), 'users' => array( 10 => 'menu:upload.php' ) ),
);
// Mídia exige upload_files: dá as capacidades reais ao usuário do cenário.
$GLOBALS['__user'] = new WP_User( 10, array( 'editor' ), array( 'edit_posts' => true, 'upload_files' => true ) );
sv_fake_menu();

$url = sv_access_landing_url();
ok( '' !== $url, 'resolve uma URL para a escolha' );
ok( false !== strpos( $url, 'upload.php' ), 'a URL é a da tela escolhida' );

group( 'Destino: escolha inválida cai para o automático' );

// Tela escolhida está oculta: não serve.
$GLOBALS['__options'] = array(
	'sv_access_rules'    => array(
		'roles' => array(),
		'users' => array( 10 => array( 'menu:upload.php' => 1 ) ),
	),
	'sv_access_landings' => array( 'roles' => array(), 'users' => array( 10 => 'menu:upload.php' ) ),
);
sv_fake_menu();

eq( '', sv_access_landing_url(), 'tela oculta não é usada como destino' );

// Escolha apontando para o painel: nunca (recriaria o laço).
$GLOBALS['__options'] = array(
	'sv_access_rules'    => array( 'roles' => array(), 'users' => array() ),
	'sv_access_landings' => array( 'roles' => array(), 'users' => array( 10 => 'menu:index.php' ) ),
);
sv_fake_menu();

eq( '', sv_access_landing_url(), 'painel nunca é destino, mesmo gravado à força' );

// Tela que não existe no menu (plugin desativado).
$GLOBALS['__options'] = array(
	'sv_access_rules'    => array( 'roles' => array(), 'users' => array() ),
	'sv_access_landings' => array( 'roles' => array(), 'users' => array( 10 => 'menu:nao-existe.php' ) ),
);
sv_fake_menu();

eq( '', sv_access_landing_url(), 'tela inexistente não é usada' );

$GLOBALS['__options'] = array();

group( 'URL do destino: os três formatos de slug' );

// O bug reportado: escolher Leads levava a /wp-admin/sv-leads (404).
eq(
	'https://example.com/wp-admin/admin.php?page=sv-leads',
	sv_access_menu_url( 'sv-leads' ),
	'página de plugin vira admin.php?page=slug'
);

eq(
	'https://example.com/wp-admin/edit.php',
	sv_access_menu_url( 'edit.php' ),
	'arquivo do admin vira /wp-admin/arquivo.php'
);

eq(
	'https://example.com/wp-admin/edit.php?post_type=page',
	sv_access_menu_url( 'edit.php?post_type=page' ),
	'arquivo do admin com query mantém a query'
);

eq(
	'https://elementor.com/app',
	sv_access_menu_url( 'https://elementor.com/app' ),
	'URL absoluta é devolvida como está'
);

eq( '', sv_access_menu_url( '' ), 'slug vazio não gera URL' );

group( 'URL do destino: Leads resolve para admin.php' );

$GLOBALS['__options'] = array(
	'sv_access_rules'    => array( 'roles' => array(), 'users' => array() ),
	'sv_access_landings' => array( 'roles' => array(), 'users' => array( 10 => 'menu:sv-leads' ) ),
);
$GLOBALS['__user'] = new WP_User( 10, array( 'editor' ), array( 'sv_leads_access' => true ) );
sv_fake_menu();

$url = sv_access_landing_url();

ok( false !== strpos( $url, 'admin.php?page=sv-leads' ), 'Leads é resolvido como admin.php?page=sv-leads' );
ok( false === strpos( $url, 'wp-admin/sv-leads' ), 'não gera o endereço inválido /wp-admin/sv-leads' );

group( 'Combobox: só telas visíveis' );

$GLOBALS['__options'] = array(
	'sv_access_rules' => array(
		'roles' => array(
			'author' => array( 'menu:edit-comments.php' => 1, 'menu:sv-leads' => 1 ),
		),
		'users' => array(),
	),
);
$GLOBALS['__user'] = new WP_User( 12, array( 'author' ), array( 'manage_options' => true ) );
sv_fake_menu();

// Dá ao papel Autor as capacidades reais (get_role é stub nos testes).
$GLOBALS['__role_caps'] = array(
	'author' => array( 'edit_posts' => true, 'upload_files' => true, 'read' => true ),
);

$opts = sv_access_landing_options( 'role', 'author' );

ok( isset( $opts['menu:edit.php'] ), 'Posts (visível) entra' );
ok( ! isset( $opts['menu:edit-comments.php'] ), 'Comentários (oculto) não entra' );
ok( ! isset( $opts['menu:sv-leads'] ), 'Leads (oculto) não entra' );
ok( ! isset( $opts['menu:index.php'] ), 'Painel nunca entra' );

// Capacidade: um Autor não abre Ferramentas nem Configurações.
$GLOBALS['__options'] = array(
	'sv_access_rules' => array( 'roles' => array( 'author' => array() ), 'users' => array() ),
);
sv_fake_menu();

$opts_author = sv_access_landing_options( 'role', 'author' );

ok( ! isset( $opts_author['menu:tools.php'] ), 'Ferramentas (sem capacidade) não entra' );
ok( ! isset( $opts_author['menu:options-general.php'] ), 'Configurações (sem capacidade) não entra' );

group( 'Combobox: escondido pelo papel não aparece na regra de usuário' );

$GLOBALS['__options'] = array(
	'sv_access_rules' => array(
		'roles' => array( 'author' => array( 'menu:upload.php' => 1 ) ),
		'users' => array( 11 => array() ),
	),
);
$GLOBALS['__users'][11] = sv_user( 'author', 11 );
sv_fake_menu();

$opts_user = sv_access_landing_options( 'user', '11' );

ok( ! isset( $opts_user['menu:upload.php'] ), 'Mídia oculta pelo papel não aparece' );
ok( isset( $opts_user['menu:edit.php'] ), 'o que o papel deixou visível aparece' );

$GLOBALS['__options'] = array();

group( 'Combobox: usuário sem capacidades próprias ainda vê telas' );

// O caso real reportado: a Nádia é Autora, então WP_User->caps (capacidades
// DIRETAS) é vazio e as efetivas ficam em allcaps. Lendo só caps, a lista saía
// vazia e a combobox mostrava apenas "Automático".
$GLOBALS['__options'] = array(
	'sv_access_rules' => array( 'roles' => array( 'author' => array() ), 'users' => array() ),
);
$GLOBALS['__role_caps'] = array(
	'author' => array( 'edit_posts' => true, 'upload_files' => true, 'read' => true ),
);

$GLOBALS['__users'][13] = new WP_User(
	13,
	array( 'author' ),
	array(),                                            // caps: nada direto
	'Autora',
	'autora',
	array( 'edit_posts' => true, 'upload_files' => true, 'read' => true )  // allcaps: efetivas
);
sv_fake_menu();

$opts = sv_access_landing_options( 'user', '13' );

ok( $opts, 'a lista não vem vazia para usuário sem capacidade direta' );
ok( isset( $opts['menu:edit.php'] ), 'Posts aparece para a autora' );
ok( isset( $opts['menu:upload.php'] ), 'Mídia aparece para a autora' );
ok( ! isset( $opts['menu:tools.php'] ), 'Ferramentas não aparece (sem capacidade)' );

group( 'Combobox: fallback pelos papéis quando allcaps está vazio' );

$GLOBALS['__users'][14] = new WP_User( 14, array( 'author' ), array(), 'Autora 2', 'autora2', array() );
$GLOBALS['__user'] = $GLOBALS['__users'][14];
sv_fake_menu();

$opts2 = sv_access_landing_options( 'user', '14' );

ok( isset( $opts2['menu:edit.php'] ), 'sem allcaps, usa as capacidades do papel' );

$GLOBALS['__options'] = array();
