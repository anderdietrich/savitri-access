<?php
/**
 * Casos da tela: catálogo, marcação e escopo.
 */

// Capacidades reais dos papéis usados nos cenários. Sem isso a tela filtra
// quase tudo (o que é o comportamento novo e correto, mas não serve aqui).
$GLOBALS['__role_caps'] = array(
	'administrator' => array(
		'manage_options' => true, 'activate_plugins' => true, 'list_users' => true,
		'switch_themes' => true, 'edit_pages' => true, 'read' => true,
		'edit_posts' => true, 'upload_files' => true, 'moderate_comments' => true,
		'edit_theme_options' => true,
	),
	'editor' => array(
		'moderate_comments' => true, 'edit_pages' => true, 'edit_posts' => true,
		'upload_files' => true, 'read' => true, 'switch_themes' => true,
		'edit_theme_options' => true,
	),
	'author' => array( 'edit_posts' => true, 'upload_files' => true, 'read' => true ),
	'subscriber' => array( 'read' => true ),
);

// Usuários dos cenários: allcaps com as capacidades do papel, como no WP.
$GLOBALS['__users'][10] = new WP_User( 10, array( 'editor' ), array(), 'Usuário 10', 'user10', $GLOBALS['__role_caps']['editor'] );
$GLOBALS['__users'][11] = new WP_User( 11, array( 'author' ), array(), 'Usuário 11', 'user11', $GLOBALS['__role_caps']['author'] );
$GLOBALS['__users'][13] = new WP_User( 13, array( 'subscriber' ), array(), 'Usuário 13', 'user13', $GLOBALS['__role_caps']['subscriber'] );

group( 'Catálogo de recursos' );

sv_fake_menu();
sv_access_registry_flush();
$registry = sv_access_registry();

ok( isset( $registry['menu:plugins.php'] ), 'menu presente no catálogo' );
ok( isset( $registry['submenu:options-general.php/options-writing.php'] ), 'submenu presente no catálogo' );
ok( isset( $registry['sv-access:admin-bar'] ), 'recurso fixo da barra presente' );
ok( isset( $registry['sv-access:dashboard-widgets'] ), 'recurso fixo dos widgets presente' );

eq( 'Plugins', $registry['menu:plugins.php']['label'], 'rótulo do menu sem HTML' );
eq( 'menus', $registry['menu:plugins.php']['group'], 'menu no grupo menus' );
eq( 'submenus', $registry['submenu:options-general.php/options-writing.php']['group'], 'submenu no grupo submenus' );

// Chaves são estáveis: o slug, não a posição.
$GLOBALS['menu'] = array_reverse( $GLOBALS['menu'], true );
sv_access_registry_flush();
$registry2         = sv_access_registry();
ok( isset( $registry2['menu:plugins.php'] ), 'chave continua a mesma se o menu muda de posição' );

group( 'Agrupamento para a tela' );

sv_fake_menu();
sv_access_registry_flush();
$grouped = sv_access_registry_grouped();

ok( isset( $grouped['menus'] ), 'grupo de menus existe' );
ok( isset( $grouped['dashboard']['sv-access:dashboard'] ), 'tela inicial fica no grupo painel, não em menus' );
ok( isset( $grouped['menus']['menu:plugins.php'] ), 'menu Plugins no grupo' );
ok( isset( $grouped['menus']['menu:options-general.php']['subs'] ), 'submenus ficam sob o menu pai' );
ok( isset( $grouped['menus']['menu:options-general.php']['subs']['submenu:options-general.php/options-writing.php'] ), 'submenu ligado ao pai' );

group( 'Marcação da tela' );

// Um Editor vê Páginas; Plugins não (e por isso nem aparece mais na lista).
$GLOBALS['__options'] = array(
	'sv_access_rules' => array(
		'roles' => array( 'editor' => array( 'menu:edit.php?post_type=page' => 1 ) ),
		'users' => array(),
	),
);
// A tela é do administrador do site.
$GLOBALS['__user'] = sv_user( 'administrator', 12, true );

group( 'Bloco só abre depois do Abrir' );

// Sem o sinalizador, a tela mostra só a escolha: nada de 80 recursos na cara
// de quem ainda não disse o que quer ajustar.
$_GET = array( 'page' => 'sv-access' );
ob_start();
sv_access_render();
$fechado = ob_get_clean();

// Campo de verdade, não o seletor de JavaScript que também cita o nome.
ok( false === strpos( $fechado, 'type="checkbox" name="hidden[]"' ), 'fechado: nenhum recurso é listado' );
ok( false !== strpos( $fechado, 'sv-empty-open' ), 'fechado: mostra o aviso de escolher e abrir' );
ok( false !== strpos( $fechado, 'value="1"' ) && false !== strpos( $fechado, 'name="open"' ), 'fechado: o Abrir leva o sinalizador' );
ok( false !== strpos( $fechado, 'sv-picker' ), 'fechado: o seletor continua na tela' );

$_GET = array( 'page' => 'sv-access', 'scope' => 'role', 'id' => 'editor', 'open' => '1' );

ob_start();
sv_access_render();
$html = (string) ob_get_clean();


ok( false !== strpos( $html, 'class="wrap sv-app"' ), 'tela usa o escopo .sv-app' );
ok( false !== strpos( $html, 'class="sv-hero"' ), 'hero presente' );
ok( false !== strpos( $html, 'sv-hero__eyebrow' ), 'eyebrow presente' );
ok( false !== strpos( $html, 'sv-pill' ), 'pills de estado presentes' );
ok( false !== strpos( $html, 'sv-pill--pending' ), 'pill âmbar quando há itens ocultos' );
ok( false !== strpos( $html, 'sv-grid' ), 'layout em duas colunas' );
ok( false !== strpos( $html, 'sv-side' ), 'coluna lateral presente' );
ok( false !== strpos( $html, 'sv-card' ), 'cards presentes' );
ok( false !== strpos( $html, 'sv-tree' ), 'árvore de recursos presente' );
ok( false !== strpos( $html, 'sv-check' ), 'itens clicáveis presentes' );
ok( false !== strpos( $html, 'sv-checks' ), 'lista de proteções presente' );
ok( false !== strpos( $html, 'sv-steps' ), 'passos explicativos presentes' );
ok( false !== strpos( $html, 'sv-picker' ), 'seletor de escopo presente' );

ok( false !== strpos( $html, 'name="hidden[]" value="menu:edit.php?post_type=page"' ), 'checkbox com a chave estável do recurso' );

// O ponto deste ajuste: item fora do alcance do papel não vira opção.
ok( false === strpos( $html, 'value="menu:plugins.php"' ), 'menu fora do alcance do papel não aparece como opção' );
ok( false === strpos( $html, 'value="menu:options-general.php"' ), 'Configurações não aparece como opção para Editor' );
ok( false !== strpos( $html, 'name="scope" value="role"' ), 'escopo viaja no formulário' );
ok( false !== strpos( $html, 'name="scope_id" value="editor"' ), 'identificador do escopo viaja no formulário' );
ok( false !== strpos( $html, 'name="_wpnonce"' ), 'nonce presente' );
ok( false !== strpos( $html, 'Salvar agora' ), 'botão de salvar presente' );

// A regra salva aparece marcada.
preg_match( '/<input[^>]*value="menu:edit\.php\?post_type=page"[^>]*>/', $html, $m );
ok( ! empty( $m[0] ) && preg_match( '/\bchecked\b/', $m[0] ), 'recurso oculto vem marcado' );

preg_match( '/<input[^>]*value="menu:edit\.php"[^>]*>/', $html, $m2 );
ok( ! empty( $m2[0] ) && ! preg_match( '/\bchecked\b/', $m2[0] ), 'recurso visível vem desmarcado' );

group( 'Estado do hero' );

$GLOBALS['__options'] = array();
$GLOBALS['__user'] = sv_user( 'administrator', 12, true );
$_GET = array( 'page' => 'sv-access', 'scope' => 'role', 'id' => 'editor', 'open' => '1' );
ob_start();
sv_access_render();
$html = (string) ob_get_clean();

ok( (bool) preg_match( '/class="sv-pill sv-pill--current" id="sv-pill-hidden"/', $html ), 'sem nada oculto a pill fica verde' );
ok( ! preg_match( '/class="sv-pill sv-pill--pending" id="sv-pill-hidden"/', $html ), 'sem nada oculto não há pill âmbar' );

group( 'Escopo de usuário' );

$GLOBALS['__options'] = array(
	'sv_access_rules' => array(
		'roles' => array( 'author' => array( 'menu:upload.php' => 1 ) ),
		'users' => array( 11 => array( 'menu:edit.php' => 1 ) ),
	),
);
$GLOBALS['__user'] = sv_user( 'administrator', 12, true );
$_GET = array( 'page' => 'sv-access', 'scope' => 'user', 'id' => '11', 'open' => '1' );

ob_start();
sv_access_render();
$html = (string) ob_get_clean();


ok( false !== strpos( $html, 'name="scope" value="user"' ), 'escopo de usuário no formulário' );
ok( (bool) preg_match( '/value="11"\s+selected/', $html ), 'usuário selecionado corretamente' );
ok( false !== strpos( $html, 'Usuário 11' ), 'nome do usuário aparece na lista' );
preg_match( '/<input[^>]*value="menu:edit\.php"[^>]*>/', $html, $m );
ok( ! empty( $m[0] ) && preg_match( '/\bchecked\b/', $m[0] ), 'restrição do usuário vem marcada' );

group( 'Escopo padrão e valores inválidos' );

$_GET = array( 'page' => 'sv-access', 'open' => '1' );
$cur  = sv_access_current_scope();
eq( 'role', $cur['scope'], 'sem parâmetro abre em papel' );
eq( 'administrator', $cur['id'], 'primeiro papel da lista (administrador) selecionado por padrão' );

$_GET = array( 'page' => 'sv-access', 'scope' => 'inventado', 'id' => 'editor', 'open' => '1' );
eq( 'role', sv_access_current_scope()['scope'], 'escopo inválido cai em papel' );


$_GET = array( 'page' => 'sv-access', 'scope' => 'user', 'id' => '999', 'open' => '1' );
$cur = sv_access_current_scope();
ok( '999' !== $cur['id'], 'usuário inexistente cai num válido' );

group( 'Salvamento da tela' );

$GLOBALS['__options'] = array();
$GLOBALS['__user']    = sv_user( 'administrator', 12, true );
$_POST = array(
	'scope'    => 'role',
	'scope_id' => 'author',
	'hidden'   => array( 'menu:tools.php', 'menu:media.php' ),
);
$GLOBALS['__redirect'] = '';

try {
	sv_access_handle_save();
} catch ( Redirect_Exception $e ) {
	// esperado
}

$rules = sv_access_get_rules();
ok( isset( $rules['roles']['author'] ), 'papel salvo pela tela' );
eq( 2, count( $rules['roles']['author'] ), 'dois recursos gravados' );
ok( false !== strpos( (string) $GLOBALS['__redirect'], 'sv_msg=saved' ), 'redireciona com sucesso' );

// Sem os campos, limpa a regra.
$_POST = array( 'scope' => 'role', 'scope_id' => 'author' );
try {
	sv_access_handle_save();
} catch ( Redirect_Exception $e ) {
	// esperado
}
$rules = sv_access_get_rules();
ok( isset( $rules['roles']['author'] ) && 0 === count( $rules['roles']['author'] ), 'salvar sem marcar nada limpa as marcações' );

group( 'Lista de usuários restringíveis' );

$list = sv_access_user_list();
$ids  = array_column( $list, 'id' );

ok( in_array( 10, $ids, true ), 'editor aparece na lista' );
ok( in_array( 12, $ids, true ), 'administrador aparece na lista (pode ser configurado)' );
ok( count( $list ) >= 3, 'lista tem os demais usuários' );

group( 'Coerência visual: marcado significa oculto' );

$GLOBALS['__options'] = array(
	'sv_access_rules' => array( 'roles' => array( 'editor' => array( 'menu:plugins.php' => 1 ) ), 'users' => array() ),
);
$GLOBALS['__user'] = sv_user( 'administrator', 12, true );
$_GET = array( 'page' => 'sv-access', 'scope' => 'role', 'id' => 'editor', 'open' => '1' );

ob_start();
sv_access_render();
$html = (string) ob_get_clean();

ok( false !== strpos( $html, 'deve ficar oculto' ), 'texto diz que marcar = ocultar' );
ok( false === strpos( $html, 'Desmarque o que não deve aparecer' ), 'texto invertido não aparece mais' );
ok( false === strpos( $html, 'você desmarca some' ), 'passo do "como funciona" também coerente' );
ok( false !== strpos( $html, "'hide' === btn.dataset.state" ) || false !== strpos( $html, "\"hide\" === btn.dataset.state" ) || preg_match( '/var hide = \'hide\' === btn\.dataset\.state/', $html ), 'JS usa "ocultar" como marcar' );

group( 'Herdado do papel aparece na regra de usuário' );

// O usuário 10 é editor; o papel editor já oculta Páginas.
// (Plugins/Ferramentas não servem aqui: um Editor não os acessa, então a tela
// nem os mostra — é o comportamento novo.)
$GLOBALS['__options'] = array(
	'sv_access_rules' => array(
		'roles' => array( 'editor' => array( 'menu:edit.php?post_type=page' => 1 ) ),
		'users' => array( 10 => array( 'menu:edit.php' => 1 ) ),
	),
);
$GLOBALS['__user'] = sv_user( 'administrator', 12, true );
$_GET = array( 'page' => 'sv-access', 'scope' => 'user', 'id' => '10', 'open' => '1' );

ob_start();
sv_access_render();
$html = (string) ob_get_clean();

// O que vem do papel vem marcado (senão parece que "sumiu").
preg_match( '/<input[^>]*value="menu:edit\.php\?post_type=page"[^>]*>/', $html, $m );
ok( ! empty( $m[0] ) && preg_match( '/\bchecked\b/', $m[0] ), 'item herdado do papel vem marcado' );
ok( false !== strpos( $html, 'Oculto pelo papel' ), 'marcação explica que vem do papel' );

preg_match( '/<input[^>]*value="menu:edit\.php"[^>]*>/', $html, $m2 );
ok( ! empty( $m2[0] ) && preg_match( '/\bchecked\b/', $m2[0] ), 'item próprio do usuário vem marcado' );

preg_match( '/<input[^>]*value="menu:upload\.php"[^>]*>/', $html, $m3 );
ok( ! empty( $m3[0] ) && ! preg_match( '/\bchecked\b/', $m3[0] ), 'item livre vem desmarcado' );

ok( false !== strpos( $html, 'is-locked' ), 'item herdado recebe marcação de travado' );
ok( false !== strpos( $html, 'data-inherited="1"' ), 'JS sabe quais não deve alterar' );
ok( false !== strpos( $html, 'Oculto pelo papel' ), 'aviso presente no item' );

group( 'Contagem separada de herdados' );

ok( false !== strpos( $html, 'já vêm ocultos pelo papel' ), 'resumo avisa quantos vêm do papel' );
ok( false !== strpos( $html, 'Vindos do papel' ), 'resumo lista o campo de herdados' );
ok( false !== strpos( $html, 'Ocultos neste escopo' ), 'resumo distingue ocultos do escopo' );

group( 'Itens herdados não são reenviados no save' );

$GLOBALS['__options'] = array(
	'sv_access_rules' => array(
		'roles' => array( 'editor' => array( 'menu:edit.php?post_type=page' => 1 ) ),
		'users' => array( 10 => array( 'menu:edit.php' => 1 ) ),
	),
);
$GLOBALS['__user'] = sv_user( 'administrator', 12, true );
$_GET = array( 'page' => 'sv-access', 'scope' => 'user', 'id' => '10', 'open' => '1' );

ob_start();
sv_access_render();
$html = (string) ob_get_clean();

// O checkbox herdado fica desabilitado, então o navegador não o envia:
// a regra do papel continua dona daquele item.
preg_match( '/<input[^>]*value="menu:edit\.php\?post_type=page"[^>]*>/', $html, $m );
ok( ! empty( $m[0] ) && false !== strpos( $m[0], 'disabled' ), 'item herdado fica desabilitado (não é enviado)' );

preg_match( '/<input[^>]*value="menu:edit\.php"[^>]*>/', $html, $m2 );
ok( ! empty( $m2[0] ) && false === strpos( $m2[0], 'disabled' ), 'item próprio continua editável' );

// Simula o POST como o navegador enviaria: só o que está habilitado.
$GLOBALS['__options'] = array(
	'sv_access_rules' => array(
		'roles' => array( 'editor' => array( 'menu:plugins.php' => 1 ) ),
		'users' => array( 10 => array( 'menu:tools.php' => 1 ) ),
	),
);
$_POST = array( 'scope' => 'user', 'scope_id' => '10', 'hidden' => array( 'menu:tools.php', 'menu:upload.php' ) );
$GLOBALS['__redirect'] = '';
try { sv_access_handle_save(); } catch ( Redirect_Exception $e ) {}

$rules = sv_access_get_rules();
ok( isset( $rules['users'][10]['menu:upload.php'] ), 'novo item marcado foi salvo' );
ok( isset( $rules['users'][10]['menu:tools.php'] ), 'item anterior mantido' );
ok( ! isset( $rules['users'][10]['menu:plugins.php'] ), 'herdado não é copiado para a regra do usuário' );
ok( isset( $rules['roles']['editor']['menu:plugins.php'] ), 'regra do papel intacta' );

group( 'Marcação em cascata: ganchos para o JS' );

$GLOBALS['__options'] = array( 'sv_access_rules' => array( 'roles' => array(), 'users' => array() ) );
$GLOBALS['__user'] = sv_user( 'administrator', 12, true );
$_GET = array( 'page' => 'sv-access', 'scope' => 'role', 'id' => 'editor', 'open' => '1' );

sv_fake_menu();
sv_access_registry_flush();

ob_start();
sv_access_render();
$html = (string) ob_get_clean();

// O Editor não acessa Configurações, então usamos Páginas (que tem submenu no
// fake e é acessível a ele).
ok( (bool) preg_match( '/data-parent-key="menu:edit\.php\?post_type=page"/', $html ), 'nó pai identificado' );
ok( (bool) preg_match( '/data-subs-of="menu:edit\.php\?post_type=page"/', $html ), 'lista de filhos ligada ao pai' );
ok( false !== strpos( $html, 'data-has-subs="1"' ), 'pai marca que tem filhos' );

preg_match( '/<input[^>]*data-has-subs="1"[^>]*value="menu:edit\.php\?post_type=page"[^>]*>|<input[^>]*value="menu:edit\.php\?post_type=page"[^>]*data-has-subs="1"[^>]*>/', $html, $m );
ok( ! empty( $m[0] ), 'o pai com filhos tem o atributo no próprio input' );

ok( false !== strpos( $html, 'function cascadeFrom' ), 'JS tem a função de cascata' );
ok( false !== strpos( $html, 'function reflectChildren' ), 'JS reflete os filhos no pai' );
ok( false !== strpos( $html, 'querySelectorAll(\'.sv-tree input[type="checkbox"]\')' ) || false !== strpos( $html, 'sv-tree input' ), 'JS liga o evento em toda a árvore' );

group( 'Cascata respeita o herdado e o travado' );

$GLOBALS['__options'] = array(
	'sv_access_rules' => array(
		'roles' => array( 'editor' => array( 'menu:plugins.php' => 1 ) ),
		'users' => array(),
	),
);
$_GET = array( 'page' => 'sv-access', 'scope' => 'user', 'id' => '10', 'open' => '1' );

ob_start();
sv_access_render();
$html = (string) ob_get_clean();

// O JS pula input desabilitado/herdado: a regra do papel continua mandando.
ok( false !== strpos( $html, 'if (sub.disabled || sub.dataset.inherited) { return; }' ), 'cascata não mexe em item herdado' );
ok( false !== strpos( $html, 'parent.disabled || parent.dataset.inherited' ), 'pai herdado não é alterado pelos filhos' );

group( 'Herdado atravessa a cascata' );

// O papel oculta "Aparência"; os submenus dela somem no menu do usuário.
$GLOBALS['__options'] = array(
	'sv_access_rules' => array(
		'roles' => array( 'editor' => array( 'menu:themes.php' => 1 ) ),
		'users' => array(),
	),
);
$GLOBALS['__user'] = sv_user( 'administrator', 12, true );
$_GET = array( 'page' => 'sv-access', 'scope' => 'user', 'id' => '10', 'open' => '1' );
sv_fake_menu();
sv_access_registry_flush();

ob_start();
sv_access_render();
$html = (string) ob_get_clean();

preg_match( '/<input[^>]*value="menu:themes\.php"[^>]*>/', $html, $pai );
ok( ! empty( $pai[0] ) && preg_match( '/\bchecked\b/', $pai[0] ), 'pai herdado vem marcado' );
ok( ! empty( $pai[0] ) && preg_match( '/\bdisabled\b/', $pai[0] ), 'pai herdado vem travado' );

// O Editor não vê Configurações; Páginas serve como prova (tem submenu no fake).
$GLOBALS['__options'] = array(
	'sv_access_rules' => array(
		'roles' => array( 'editor' => array( 'menu:edit.php?post_type=page' => 1 ) ),
		'users' => array(),
	),
);
ob_start();
sv_access_render();
$html = (string) ob_get_clean();

preg_match( '/<input[^>]*value="submenu:edit\.php\?post_type=page\/post-new\.php\?post_type=page"[^>]*>/', $html, $filho );
ok( ! empty( $filho[0] ) && preg_match( '/\bchecked\b/', $filho[0] ), 'filho do pai herdado vem marcado' );
ok( ! empty( $filho[0] ) && preg_match( '/\bdisabled\b/', $filho[0] ), 'filho do pai herdado vem travado' );

group( 'Contador acompanha a marcação' );

$GLOBALS['__options'] = array( 'sv_access_rules' => array( 'roles' => array(), 'users' => array() ) );
$GLOBALS['__user'] = sv_user( 'administrator', 12, true );
$_GET = array( 'page' => 'sv-access', 'scope' => 'role', 'id' => 'editor', 'open' => '1' );
sv_fake_menu();
sv_access_registry_flush();

ob_start();
sv_access_render();
$html = (string) ob_get_clean();

ok( false !== strpos( $html, 'id="sv-pill-hidden"' ), 'pill do topo é atualizável' );
ok( false !== strpos( $html, 'id="sv-sum-hidden"' ), 'número do resumo é atualizável' );
ok( false !== strpos( $html, 'function refreshCount' ), 'JS tem a função de recálculo' );
ok( false !== strpos( $html, "pill.classList.toggle('sv-pill--pending'" ), 'pill troca de estado ao marcar' );
ok( false !== strpos( $html, 'refreshCount();' ), 'contagem recalculada ao carregar e nos botões' );

group( 'Administrador configurável na tela' );

$GLOBALS['__options'] = array( 'sv_access_rules' => array( 'roles' => array(), 'users' => array() ) );
$GLOBALS['__user'] = sv_user( 'administrator', 12, true );
$_GET = array( 'page' => 'sv-access', 'scope' => 'user', 'id' => '12', 'open' => '1' );
sv_fake_menu();
sv_access_registry_flush();

ob_start();
sv_access_render();
$html = (string) ob_get_clean();

ok( false !== strpos( $html, 'é administrador' ), 'tela avisa que o usuário é administrador' );
ok( false !== strpos( $html, 'menos o próprio Savitri Access' ), 'aviso explica a proteção' );

// O menu do Access continua listado para poder ser marcado (mesmo que não valha).
preg_match( '/<input[^>]*value="menu:sv-access"[^>]*>/', $html, $m );
ok( ! empty( $m[0] ), 'item do Savitri Access aparece na lista' );

group( 'Administrador: a ferramenta não se esconde de verdade' );

$GLOBALS['__options'] = array(
	'sv_access_rules' => array( 'roles' => array(), 'users' => array( 12 => array( 'menu:sv-access' => 1, 'menu:tools.php' => 1 ) ) ),
);
$GLOBALS['__user'] = sv_user( 'administrator', 12, true );
sv_fake_menu();
sv_access_registry_flush();

sv_access_filter_menu();

$slugs = array();
foreach ( $GLOBALS['menu'] as $item ) {
	$slugs[] = $item[2];
}

ok( in_array( 'sv-access', $slugs, true ), 'menu do Access continua no painel do administrador' );
ok( ! in_array( 'tools.php', $slugs, true ), 'Ferramentas foi escondido conforme a regra' );

group( 'Opções fora do alcance do papel (pedido do Anderson)' );

// A Nádia é Autora: Configurações, Ferramentas, Plugins e Usuários exigem
// manage_options. Não devem nem aparecer como opção de ocultar.
$GLOBALS['__options'] = array( 'sv_access_rules' => array( 'roles' => array( 'author' => array() ), 'users' => array() ) );
$GLOBALS['__user']    = sv_user( 'administrator', 12, true );
$_GET = array( 'page' => 'sv-access', 'scope' => 'role', 'id' => 'author', 'open' => '1' );

sv_fake_menu();
sv_access_registry_flush();

ob_start();
sv_access_render();
$html = (string) ob_get_clean();

ok( false === strpos( $html, 'value="menu:options-general.php"' ), 'Configurações não aparece para Autor' );
ok( false === strpos( $html, 'value="menu:tools.php"' ), 'Ferramentas não aparece para Autor' );
ok( false === strpos( $html, 'value="menu:plugins.php"' ), 'Plugins não aparece para Autor' );
ok( false === strpos( $html, 'value="menu:users.php"' ), 'Usuários não aparece para Autor' );

// Mas o que ele vê continua disponível.
ok( false !== strpos( $html, 'value="menu:edit.php"' ), 'Posts continua disponível para Autor' );
ok( false !== strpos( $html, 'value="menu:upload.php"' ), 'Mídia continua disponível para Autor' );

group( 'Opções fora do alcance: função de base' );

$GLOBALS['__role_caps'] = array(
	'author' => array( 'edit_posts' => true, 'upload_files' => true, 'read' => true ),
);
sv_fake_menu();
sv_access_registry_flush();

$inac = sv_access_inaccessible_keys( 'role', 'author' );

ok( isset( $inac['menu:options-general.php'] ), 'Configurações marcada como inacessível' );
ok( isset( $inac['menu:tools.php'] ), 'Ferramentas marcada como inacessível' );
ok( ! isset( $inac['menu:edit.php'] ), 'Posts acessível' );

// Administrador não perde nada.
$GLOBALS['__role_caps']['administrator'] = array(
	'manage_options' => true, 'activate_plugins' => true, 'list_users' => true,
	'switch_themes' => true, 'edit_pages' => true, 'read' => true,
	'edit_posts' => true, 'upload_files' => true, 'moderate_comments' => true,
	'edit_theme_options' => true,
);

$inac_admin = sv_access_inaccessible_keys( 'role', 'administrator' );
ok( ! isset( $inac_admin['menu:options-general.php'] ), 'administrador acessa Configurações' );
ok( ! isset( $inac_admin['menu:plugins.php'] ), 'administrador acessa Plugins' );

group( 'Opções fora do alcance: contagem da tela' );

$GLOBALS['__options'] = array( 'sv_access_rules' => array( 'roles' => array( 'author' => array( 'menu:tools.php' => 1 ) ), 'users' => array() ) );
$_GET = array( 'page' => 'sv-access', 'scope' => 'role', 'id' => 'author', 'open' => '1' );

ob_start();
sv_access_render();
$html2 = (string) ob_get_clean();

// Ferramentas está "oculta" na regra, mas não é exibida: não deve contar.
ok( (bool) preg_match( '/id="sv-pill-hidden" data-count="0"/', $html2 ), 'item inacessível não entra na contagem de ocultos' );

$GLOBALS['__options'] = array();

group( 'Capacidade concedida por filtro (caso Site Kit)' );

// O Site Kit registra o menu com googlesitekit_view_dashboard e concede essa
// capacidade por filtro (user_has_cap), sem gravá-la em papel nem em allcaps.
// Antes, o item saía da listagem como "fora do alcance" e não havia como
// ocultá-lo — o menino continuava aparecendo para quem tinha a regra.
$GLOBALS['__role_caps'] = array(
	'author' => array( 'edit_posts' => true, 'upload_files' => true, 'read' => true ),
);

$GLOBALS['menu'] = array(
	array( 'Posts', 'edit_posts', 'edit.php' ),
	array( 'Site Kit', 'googlesitekit_view_dashboard', 'googlesitekit-dashboard' ),
);
$GLOBALS['submenu'] = array();

sv_access_registry_flush();

// Sem filtro: o papel realmente não alcança a capacidade.
$inac_sem = sv_access_inaccessible_keys( 'role', 'author' );
ok( isset( $inac_sem['menu:googlesitekit-dashboard'] ), 'sem o filtro, Site Kit fica fora do alcance' );

// Com o filtro do Site Kit simulado, o papel passa a alcançar.
// Fiel à assinatura do core: ( $allcaps, $cap, $args, $user ). O Site Kit só
// olha $allcaps e $args; o Yoast (allow_custom_field_edits) lê $args[1] como o
// ID do usuário — é essa ordem que precisa ser respeitada.
$GLOBALS['__filters']['user_has_cap'] = array(
	static function ( $allcaps, $cap, $args, $user ) {
		if ( ! is_array( $args ) || ! isset( $args[1] ) || ! is_numeric( $args[1] ) ) {
			throw new Exception( 'args fora do formato do core' );
		}

		if ( $user && is_object( $user ) && isset( $user->ID ) && (int) $user->ID === (int) $args[1] ) {
			$allcaps['googlesitekit_view_dashboard'] = true;
		}

		return $allcaps;
	},
);

$inac_com = sv_access_inaccessible_keys( 'role', 'author' );
ok( ! isset( $inac_com['menu:googlesitekit-dashboard'] ), 'o filtro do plugin torna o item alcançável' );

// E o item aparece na tela, pronto para ser marcado.
$_GET = array( 'page' => 'sv-access', 'scope' => 'role', 'id' => 'author', 'open' => '1' );
ob_start();
sv_access_render();
$html_sk = (string) ob_get_clean();

ok( false !== strpos( $html_sk, 'value="menu:googlesitekit-dashboard"' ), 'Site Kit aparece na listagem para ser ocultado' );

// Um item que o escopo realmente não alcança continua escondido.
$GLOBALS['menu'][] = array( 'Configurações', 'manage_options', 'options-general.php' );
sv_access_registry_flush();

$_GET = array( 'page' => 'sv-access', 'scope' => 'role', 'id' => 'author', 'open' => '1' );
ob_start();
sv_access_render();
$html_sk2 = (string) ob_get_clean();

ok( false === strpos( $html_sk2, 'value="menu:options-general.php"' ), 'item de fato fora do alcance continua escondido' );

unset( $GLOBALS['__filters']['user_has_cap'] );
