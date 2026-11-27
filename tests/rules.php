<?php
/**
 * Casos das regras: papéis, usuários, união e normalização.
 */

group( 'Papéis editáveis' );

$roles = sv_access_roles();
ok( isset( $roles['administrator'] ), 'administrador aparece na lista (pode ser configurado)' );
ok( isset( $roles['editor'], $roles['author'], $roles['subscriber'] ), 'demais papéis listados' );

group( 'Normalização da lista de recursos' );

$n = sv_access_normalize_hidden( array( 'menu:edit.php', 'submenu:options-general.php/options-writing.php' ) );
eq( 2, count( $n ), 'lista simples é aceita' );
ok( isset( $n['menu:edit.php'] ), 'menu válido mantido' );
ok( isset( $n['submenu:options-general.php/options-writing.php'] ), 'submenu válido mantido' );

$n = sv_access_normalize_hidden( array( 'menu:edit.php' => 1 ) );
ok( isset( $n['menu:edit.php'] ), 'formato mapa (chave => 1) também é aceito' );

$n = sv_access_normalize_hidden( array( 'lixo', '', 'menu:', 'menu:../etc/passwd', 'javascript:alert(1)' ) );
eq( 0, count( $n ), 'valores inválidos são descartados' );

$n = sv_access_normalize_hidden( array( 'sv-access:admin-bar', 'sv-access:inventado' ) );
ok( isset( $n['sv-access:admin-bar'] ), 'recurso fixo válido é aceito' );
ok( ! isset( $n['sv-access:inventado'] ), 'recurso fixo desconhecido é descartado' );

$n = sv_access_normalize_hidden( 'nao-e-array' );
eq( 0, count( $n ), 'valor que não é array vira lista vazia' );

group( 'Salvar por papel' );

$GLOBALS['__options'] = array();

ok( sv_access_save_scope( 'role', 'editor', array( 'menu:plugins.php', 'menu:users.php' ) ), 'salva regra de papel' );
$rules = sv_access_get_rules();
ok( isset( $rules['roles']['editor'] ), 'papel editor gravado' );
eq( 2, count( $rules['roles']['editor'] ), 'dois recursos ocultos' );

ok( ! sv_access_save_scope( 'role', 'inventado', array( 'menu:edit.php' ) ), 'papel inexistente é recusado' );
ok( sv_access_save_scope( 'role', 'administrator', array( 'menu:edit.php' ) ), 'administrador pode ser restringido agora' );

// Salvar lista vazia mantém o escopo marcado como gerenciado, sem nada oculto.
ok( sv_access_save_scope( 'role', 'editor', array() ), 'salvar vazio é aceito' );
$rules = sv_access_get_rules();
ok( isset( $rules['roles']['editor'] ), 'o papel continua registrado (é gerenciado pelo Access)' );
eq( 0, count( $rules['roles']['editor'] ), 'sem nada oculto' );

group( 'Salvar por usuário' );

$GLOBALS['__options'] = array();
ok( sv_access_save_scope( 'user', '11', array( 'menu:tools.php' ) ), 'salva regra de usuário' );
$rules = sv_access_get_rules();
ok( isset( $rules['users'][11] ), 'regra gravada com ID numérico' );

ok( ! sv_access_save_scope( 'user', '999', array( 'menu:tools.php' ) ), 'usuário inexistente é recusado' );
ok( ! sv_access_save_scope( 'user', '0', array( 'menu:tools.php' ) ), 'ID zero é recusado' );
ok( ! sv_access_save_scope( 'inventado', '11', array() ), 'escopo inválido é recusado' );

group( 'Regras efetivas do usuário' );

$GLOBALS['__options'] = array();
sv_access_save_scope( 'role', 'author', array( 'menu:tools.php', 'menu:comments.php' ) );
sv_access_save_scope( 'user', '11', array( 'menu:tools.php', 'menu:media.php' ) );

$GLOBALS['__user'] = sv_user( 'author', 11 );
$hidden = sv_access_hidden_for_user();
ok( isset( $hidden['menu:tools.php'] ), 'recurso do papel e do usuário presente' );
ok( isset( $hidden['menu:comments.php'] ), 'recurso só do papel presente' );
ok( isset( $hidden['menu:media.php'] ), 'recurso só do usuário presente' );
eq( 3, count( $hidden ), 'união sem duplicar (tools aparece nos dois)' );

// Usuário com outro papel não herda a regra do autor.
$GLOBALS['__user'] = sv_user( 'editor', 10 );
$outro = sv_access_hidden_for_user();
ok( ! isset( $outro['menu:comments.php'] ), 'regra de um papel não vaza para outro' );

group( 'Administrador: pode esconder, menos a própria ferramenta' );

$GLOBALS['__options'] = array();
$GLOBALS['__user']    = sv_user( 'administrator', 12, true );
eq( 0, count( sv_access_hidden_for_user() ), 'administrador sem regra não tem restrição' );

// Pode esconder menus normais.
sv_access_save_scope( 'role', 'administrator', array( 'menu:tools.php', 'menu:plugins.php' ) );
$GLOBALS['__user'] = sv_user( 'administrator', 12, true );
$h = sv_access_hidden_for_user();
ok( isset( $h['menu:tools.php'] ), 'administrador pode esconder Ferramentas' );
ok( isset( $h['menu:plugins.php'] ), 'administrador pode esconder Plugins' );

// Mas nunca o próprio Savitri Access.
sv_access_save_scope( 'role', 'administrator', array( 'menu:sv-access', 'menu:tools.php' ) );
$GLOBALS['__user'] = sv_user( 'administrator', 12, true );
$h = sv_access_hidden_for_user();
ok( ! isset( $h['menu:sv-access'] ), 'Savitri Access nunca fica oculto do administrador' );
ok( isset( $h['menu:tools.php'] ), 'o resto continua oculto' );
// Com o menu único a ferramenta virou submenu de "Savitri", e o pai também
// fica protegido: esconder o pai levaria junto todas as telas dos plugins.
ok( in_array( 'submenu:savitri/sv-access', sv_access_protected_keys(), true ), 'ferramenta protegida como submenu do menu único' );
ok( in_array( 'menu:savitri', sv_access_protected_keys(), true ), 'menu pai protegido do administrador' );
eq( 3, count( sv_access_protected_keys() ), 'só a ferramenta e o pai dela ficam protegidos' );

// Usuário comum NÃO tem essa proteção: se o papel dele ocultar o Access, vale.
sv_access_save_scope( 'role', 'editor', array( 'menu:sv-access' ) );
$GLOBALS['__user'] = sv_user( 'editor', 10 );
$h = sv_access_hidden_for_user();
ok( isset( $h['menu:sv-access'] ), 'para usuário comum a ferramenta pode ser ocultada pelo papel' );

group( 'Capacidades concedidas pelos menus visíveis' );

$GLOBALS['__options'] = array();
$GLOBALS['__user']    = sv_user( 'editor', 10 );

// Sem nenhuma regra, ninguém é gerenciado e nada é concedido.
eq( 0, count( sv_access_grantable_caps( $GLOBALS['__user'] ) ), 'usuário fora do Access não recebe capacidade' );

// Com o papel gerenciado e o Leads visível, a capacidade é concedida.
sv_access_save_scope( 'role', 'editor', array( 'menu:tools.php' ) );
$caps = sv_access_grantable_caps( $GLOBALS['__user'] );
ok( isset( $caps['sv_leads_access'] ), 'Leads visível concede a capacidade de acessar' );

// Ocultando o Leads, deixa de conceder.
sv_access_save_scope( 'role', 'editor', array( 'menu:sv-leads' ) );
$caps = sv_access_grantable_caps( $GLOBALS['__user'] );
ok( ! isset( $caps['sv_leads_access'] ), 'Leads oculto não concede a capacidade' );

// Submenu visível com o pai oculto também não concede.
sv_access_save_scope( 'role', 'editor', array( 'menu:sv-leads' ) );
eq( 0, count( sv_access_grantable_caps( $GLOBALS['__user'] ) ), 'pai oculto barra a capacidade dos submenus' );

group( 'Ninguém recebe capacidade sem ser gerenciado' );

$GLOBALS['__options'] = array(
	'sv_access_rules' => array( 'roles' => array( 'editor' => array( 'menu:tools.php' => 1 ) ), 'users' => array() ),
);
$GLOBALS['__user'] = sv_user( 'subscriber', 13 );
eq( 0, count( sv_access_grantable_caps( $GLOBALS['__user'] ) ), 'assinante sem regra não vê os leads' );

$GLOBALS['__user'] = sv_user( 'editor', 10 );
ok( isset( sv_access_grantable_caps( $GLOBALS['__user'] )['sv_leads_access'] ), 'editor gerenciado recebe' );

$GLOBALS['__options'] = array( 'sv_access_rules' => array( 'roles' => array(), 'users' => array() ) );
eq( 0, count( sv_access_grantable_caps( sv_user( 'editor', 10 ) ) ), 'sem regras, ninguém recebe' );

group( 'Usuário deslogado' );

$GLOBALS['__user'] = null;
eq( 0, count( sv_access_hidden_for_user() ), 'sem usuário não há restrição (nada quebra no site)' );

group( 'Chaves com query string (bug do menu Páginas)' );

// O menu Páginas do WordPress usa "edit.php?post_type=page". A validação
// antiga só aceitava letras, números, _ - . e barra: descartava a chave em
// silêncio, e o item voltava desmarcado depois de salvar.
ok( sv_access_is_valid_key( 'menu:edit.php?post_type=page' ), 'menu Páginas (post_type=page) é válido' );
ok( sv_access_is_valid_key( 'menu:edit.php?post_type=product' ), 'menu de custom post type é válido' );
ok( sv_access_is_valid_key( 'submenu:edit.php?post_type=page/edit.php?post_type=page' ), 'submenu com query string é válido' );
ok( sv_access_is_valid_key( 'submenu:edit.php?post_type=page/post-new.php?post_type=page' ), 'submenu de criação é válido' );
ok( sv_access_is_valid_key( 'menu:woocommerce' ), 'menu simples continua válido' );

$n = sv_access_normalize_hidden( array( 'menu:edit.php?post_type=page', 'menu:plugins.php' ) );
eq( 2, count( $n ), 'as duas chaves sobrevivem à normalização' );
ok( isset( $n['menu:edit.php?post_type=page'] ), 'chave com query string é preservada' );

group( 'Ainda recusa o que é perigoso' );

ok( ! sv_access_is_valid_key( 'menu:../../etc/passwd' ), 'travessia de diretório recusada' );
ok( ! sv_access_is_valid_key( 'javascript:alert(1)' ), 'esquema javascript recusado' );
ok( ! sv_access_is_valid_key( '' ), 'chave vazia recusada' );
ok( ! sv_access_is_valid_key( 'menu:' ), 'prefixo sem corpo recusado' );
ok( ! sv_access_is_valid_key( 'submenu:so-pai' ), 'submenu sem filho recusado' );
ok( ! sv_access_is_valid_key( 'menu:<script>alert(1)</script>' ), 'tag HTML recusada' );
ok( ! sv_access_is_valid_key( 'qualquer-coisa' ), 'sem prefixo recusado' );
// # passou a ser aceito: URLs de menu do Elementor/WPForms o usam.
ok( sv_access_is_valid_key( 'menu:a#frag' ), 'fragmento de URL aceito (slug pode ser URL)' );

group( 'Slugs que são URLs (Elementor/WPForms)' );

$url_key = 'submenu:elementor-home/https://savitribc.com.br/wp-admin/admin.php?page=elementor-app&ver=4.4.2&return_to=%2Fwp-content%2Fplugins%2Felementor%2F';
ok( sv_access_is_valid_key( $url_key ), 'chave com URL completa é aceita' );

// A limpeza não pode estragar a URL: %XX tem de sobreviver.
$clean = sv_access_clean_key( $url_key );
eq( $url_key, $clean, 'a limpeza preserva a URL intacta' );

// Casamento exato com a regra gravada.
$n = sv_access_normalize_hidden( array( $url_key ) );
ok( isset( $n[ $url_key ] ), 'a chave volta idêntica depois de limpar' );

// O caso real que voltava sem marcação: return= com valor percent-encoded.
$real = 'submenu:themes.php/customize.php?return=%2Fwp-admin%2Fadmin.php%3Fpage%3Dsv-access%26scope%3Duser%26id%3D3';
ok( sv_access_is_valid_key( $real ), 'customize.php?return=%2F... é válido' );
eq( $real, sv_access_clean_key( $real ), 'a URL percent-encoded sobrevive à limpeza' );

// Mascaramento do bug antigo: sanitize_text_field comia o %2F.
ok( sv_access_clean_key( $real ) !== 'submenu:themes.php/customize.php?return=wp-adminadmin.phppagesv-accessscopeuserid3', 'limpeza nova não reproduz a corrupção antiga' );
ok( sv_access_is_valid_key( 'sv-access:admin-bar' ), 'recurso fixo continua válido' );
ok( ! sv_access_is_valid_key( 'sv-access:inventado' ), 'recurso fixo desconhecido recusado' );

group( 'Nada é descartado em silêncio' );

$recusadas = sv_access_rejected_keys( array( 'menu:edit.php?post_type=page', 'menu:../../x', 'lixo' ) );
eq( 2, count( $recusadas ), 'duas chaves inválidas reportadas' );
ok( in_array( 'menu:../../x', $recusadas, true ), 'travessia reportada' );
ok( ! in_array( 'menu:edit.php?post_type=page', $recusadas, true ), 'chave válida não é reportada' );

group( 'Salvar preserva os dois escopos' );

$GLOBALS['__options'] = array();
sv_access_save_scope( 'user', '11', array( 'menu:tools.php' ) );
sv_access_save_scope( 'role', 'author', array( 'menu:media.php' ) );
$r = sv_access_get_rules();
ok( isset( $r['users'][11] ), 'salvar papel não apaga a regra do usuário' );
ok( isset( $r['roles']['author'] ), 'regra do papel gravada' );

sv_access_save_scope( 'role', 'author', array() );
$r = sv_access_get_rules();
ok( isset( $r['users'][11] ), 'limpar o papel não apaga o usuário' );
ok( isset( $r['roles']['author'] ) && 0 === count( $r['roles']['author'] ), 'papel limpo, mas segue gerenciado' );

group( 'Marcar o pai marca os filhos (no salvamento)' );

sv_fake_menu();
sv_access_registry_flush();
$catalog = sv_access_registry();

$h = sv_access_expand_parents( array( 'menu:options-general.php' => 1 ), $catalog );
ok( isset( $h['menu:options-general.php'] ), 'o pai continua na lista' );
ok( isset( $h['submenu:options-general.php/options-general.php'] ), 'filho "Geral" incluído' );
ok( isset( $h['submenu:options-general.php/options-writing.php'] ), 'filho "Escrita" incluído' );
eq( 4, count( $h ), 'pai + os três filhos de Configurações' );

// Menu sem filhos não ganha nada.
$h = sv_access_expand_parents( array( 'menu:plugins.php' => 1 ), $catalog );
eq( 1, count( $h ), 'menu sem submenu fica como está' );

// Filho marcado sozinho não marca o pai.
$h = sv_access_expand_parents( array( 'submenu:options-general.php/options-writing.php' => 1 ), $catalog );
eq( 1, count( $h ), 'marcar só o filho não arrasta o pai' );

// Lista vazia continua vazia.
eq( 0, count( sv_access_expand_parents( array(), $catalog ) ), 'lista vazia não quebra' );

// Menu de CPT com query string também expande.
$GLOBALS['submenu']['edit.php?post_type=page'] = array(
	array( 'Todas as páginas', 'edit_pages', 'edit.php?post_type=page' ),
	array( 'Adicionar nova', 'edit_pages', 'post-new.php?post_type=page' ),
);
sv_access_registry_flush();
$h = sv_access_expand_parents( array( 'menu:edit.php?post_type=page' => 1 ), sv_access_registry() );
ok( isset( $h['submenu:edit.php?post_type=page/post-new.php?post_type=page'] ), 'CPT: filho com query string incluído' );

group( 'Cascata aplicada ao salvar de verdade' );

$GLOBALS['__options'] = array();
sv_fake_menu();
sv_access_registry_flush();
sv_access_save_scope( 'role', 'editor', array( 'menu:options-general.php' ) );

$rules = sv_access_get_rules();
$salvos = $rules['roles']['editor'];
ok( isset( $salvos['submenu:options-general.php/options-writing.php'] ), 'salvar o pai gravou o filho' );
ok( isset( $salvos['submenu:options-general.php/options-general.php'] ), 'salvar o pai gravou todos os filhos' );
