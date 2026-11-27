<?php
/**
 * Regras salvas: quais recursos cada papel e cada usuário pode ver.
 *
 * Estrutura da option `sv_access_rules`:
 *
 *     array(
 *         'roles' => array( 'editor' => array( 'menu:edit.php' => 1, ... ) ),
 *         'users' => array( 12 => array( 'menu:tools.php' => 1, ... ) ),
 *     )
 *
 * Um recurso marcado como 1 está OCULTO. Ausente = visível.
 *
 * @package savitri-access
 */

defined( 'ABSPATH' ) || exit;

/**
 * Uma chave de recurso é válida?
 *
 * Aceita qualquer slug que o WordPress realmente usa, inclusive os que levam
 * query string (`edit.php?post_type=page`) e os de submenu que repetem o pai.
 * A validação é por FORMA, não por lista fechada: o catálogo de menus varia
 * conforme os plugins instalados.
 *
 * @param string $key Chave candidata.
 * @return bool
 */
function sv_access_is_valid_key( $key ) {
	$key = (string) $key;

	// Recursos fixos do próprio plugin.
	if ( isset( sv_access_core_resources()[ $key ] ) ) {
		return true;
	}

	if ( ! preg_match( '/^(menu|submenu|adminbar):./', $key ) ) {
		return false;
	}

	// Alguns plugins (Elementor, WPForms) usam uma URL inteira como slug do
	// menu. Ela traz % & = ? # e : — recusar isso fazia o item voltar sem
	// marcação, porque a chave era descartada em silêncio ao salvar.
	//
	// A chave nunca é usada como caminho nem como URL: serve só para comparar
	// com o slug do menu. Por isso aceitá-la é seguro, desde que não carregue
	// travessia, tag ou esquema executável.
	if ( ! preg_match( '#^[A-Za-z0-9_\-.:/?=&%+\#,\[\]~]*$#', $key ) ) {
		return false;
	}

	// Travessia de diretório e esquemas executáveis nunca são slugs legítimos.
	if ( preg_match( '#\.\.#', $key ) || preg_match( '#^\s*(javascript|data|vbscript)\s*:#i', $key ) ) {
		return false;
	}

	// Nada de HTML dentro da chave.
	if ( preg_match( '#<|>|"|\'#', $key ) ) {
		return false;
	}

	// Botão da barra: o ID do nó, sem barra.
	if ( preg_match( '#^adminbar:(.+)$#', $key, $m ) ) {
		return '' !== trim( $m[1] ) && false === strpos( $m[1], '/' );
	}

	// Precisa ter um corpo depois do prefixo e, no submenu, as duas partes.
	if ( preg_match( '/^menu:(.+)$/', $key, $m ) ) {
		return '' !== trim( $m[1], '/' );
	}

	if ( preg_match( '#^submenu:([^/]+)/(.+)$#', $key, $m ) ) {
		return '' !== trim( $m[1] ) && '' !== trim( $m[2] );
	}

	return false;
}

/**
 * Regras de todos os escopos.
 *
 * @return array{roles:array<string,array<string,int>>,users:array<int,array<string,int>>}
 */
function sv_access_get_rules() {
	$rules = get_option( 'sv_access_rules', array() );

	if ( ! is_array( $rules ) ) {
		$rules = array();
	}

	return array(
		'roles' => isset( $rules['roles'] ) && is_array( $rules['roles'] ) ? $rules['roles'] : array(),
		'users' => isset( $rules['users'] ) && is_array( $rules['users'] ) ? $rules['users'] : array(),
	);
}

/**
 * Limpa uma chave de recurso sem estragar URLs.
 *
 * sanitize_text_field() remove sequências %XX, o que transforma
 * "customize.php?return=%2Fwp-admin%2F..." em "customize.php?return=wp-admin...".
 * Como a chave é comparada com o slug exato do menu, isso quebrava o casamento
 * e o item voltava sem marcação.
 *
 * @param string $key Chave bruta.
 * @return string
 */
function sv_access_clean_key( $key ) {
	$key = wp_strip_all_tags( (string) $key );
	$key = preg_replace( '#[\x00-\x1F\x7F]#', '', (string) $key );

	return trim( (string) $key );
}

/**
 * Normaliza a lista de recursos ocultos de um escopo.
 *
 * @param mixed $hidden Lista salva.
 * @return array<string,int>
 */
function sv_access_normalize_hidden( $hidden ) {
	$out = array();

	if ( ! is_array( $hidden ) ) {
		return $out;
	}

	foreach ( $hidden as $key => $value ) {
		// Aceita tanto lista (chave numérica, valor = recurso) quanto mapa.
		$resource = is_int( $key ) ? (string) $value : (string) $key;
		$resource = sv_access_clean_key( $resource );

		if ( sv_access_is_valid_key( $resource ) ) {
			$out[ $resource ] = 1;
		}
	}

	return $out;
}

/**
 * Expande uma lista de recursos ocultos incluindo os submenus do pai.
 *
 * Marcar o pai tem o mesmo efeito de marcar todos os filhos. O JS da tela já
 * faz isso na hora do clique; esta expansão garante o mesmo resultado quando o
 * JavaScript não roda (ou quando o envio vem de outro lugar).
 *
 * @param array $hidden  Recursos ocultos.
 * @param array $catalog Catálogo de recursos; por padrão o do admin.
 * @return array<string,int>
 */
function sv_access_expand_parents( $hidden, $catalog = null ) {
	if ( ! is_array( $hidden ) || ! $hidden ) {
		return is_array( $hidden ) ? $hidden : array();
	}

	if ( null === $catalog ) {
		$catalog = sv_access_registry();
	}

	$out = $hidden;

	foreach ( array_keys( $hidden ) as $key ) {
		if ( 0 !== strpos( (string) $key, 'menu:' ) ) {
			continue;
		}

		$menu = substr( (string) $key, 5 );

		foreach ( $catalog as $child => $item ) {
			if ( 'submenus' !== ( $item['group'] ?? '' ) ) {
				continue;
			}

			if ( (string) ( $item['menu'] ?? '' ) === $menu ) {
				$out[ $child ] = 1;
			}
		}
	}

	return $out;
}

/**
 * Chaves que foram descartadas numa normalização.
 *
 * Serve para a tela avisar em vez de perder a marcação em silêncio.
 *
 * @param mixed $hidden Lista recebida.
 * @return string[]
 */
function sv_access_rejected_keys( $hidden ) {
	$out = array();

	if ( ! is_array( $hidden ) ) {
		return $out;
	}

	foreach ( $hidden as $key => $value ) {
		$resource = sv_access_clean_key( is_int( $key ) ? (string) $value : (string) $key );

		if ( '' !== $resource && ! sv_access_is_valid_key( $resource ) ) {
			$out[] = $resource;
		}
	}

	return $out;
}

/**
 * Salva as regras de um escopo.
 *
 * @param string $scope 'role' ou 'user'.
 * @param string $id    Slug do papel ou ID do usuário.
 * @param array  $hidden Lista de recursos ocultos.
 * @return bool
 */
function sv_access_save_scope( $scope, $id, $hidden ) {
	$rules = sv_access_get_rules();
	$clean = sv_access_expand_parents( sv_access_normalize_hidden( $hidden ) );

	if ( 'role' === $scope ) {
		if ( ! isset( sv_access_roles()[ $id ] ) ) {
			return false;
		}

		// Guarda o escopo mesmo vazio: é o que marca que ele é gerenciado
		// pelo Access (e por isso pode receber as capacidades dos menus).
		$rules['roles'][ $id ] = $clean;
	} elseif ( 'user' === $scope ) {
		$user_id = (int) $id;

		if ( ! $user_id || ! get_userdata( $user_id ) ) {
			return false;
		}

		$rules['users'][ $user_id ] = $clean;
	} else {
		return false;
	}

	update_option( 'sv_access_rules', $rules, false );

	return true;
}

/**
 * Tela de destino configurada para cada escopo.
 *
 * Fica em option própria para não misturar com as regras de ocultação: aqui o
 * valor é UM recurso (a tela onde o usuário cai ao entrar no painel), não uma
 * lista.
 *
 * @return array{roles:array<string,string>,users:array<int,string>}
 */
function sv_access_get_landings() {
	$stored = get_option( 'sv_access_landings', array() );

	if ( ! is_array( $stored ) ) {
		$stored = array();
	}

	return array(
		'roles' => isset( $stored['roles'] ) && is_array( $stored['roles'] ) ? $stored['roles'] : array(),
		'users' => isset( $stored['users'] ) && is_array( $stored['users'] ) ? $stored['users'] : array(),
	);
}

/**
 * Tela de destino gravada para um escopo.
 *
 * @param string $scope 'role' ou 'user'.
 * @param string $id    Slug do papel ou ID do usuário.
 * @return string Chave do recurso, ou string vazia para "automático".
 */
function sv_access_landing_key( $scope, $id ) {
	$all = sv_access_get_landings();

	if ( 'role' === $scope ) {
		return isset( $all['roles'][ $id ] ) ? (string) $all['roles'][ $id ] : '';
	}

	if ( 'user' === $scope ) {
		return isset( $all['users'][ (int) $id ] ) ? (string) $all['users'][ (int) $id ] : '';
	}

	return '';
}

/**
 * Grava a tela de destino de um escopo.
 *
 * @param string $scope 'role' ou 'user'.
 * @param string $id    Slug do papel ou ID do usuário.
 * @param string $key   Chave do recurso; vazio remove a escolha.
 * @return bool
 */
function sv_access_save_landing( $scope, $id, $key ) {
	$all = sv_access_get_landings();
	$key = sv_access_clean_key( $key );

	// Só aceita menu de verdade, e nunca o próprio painel: ele é a tela que
	// está sendo substituída, então apontar para ela recriaria o laço.
	if ( '' !== $key ) {
		if ( ! sv_access_is_valid_key( $key ) || 0 !== strpos( $key, 'menu:' ) ) {
			return false;
		}

		if ( 'menu:index.php' === $key ) {
			return false;
		}
	}

	if ( 'role' === $scope ) {
		if ( ! isset( sv_access_roles()[ $id ] ) ) {
			return false;
		}

		if ( '' === $key ) {
			unset( $all['roles'][ $id ] );
		} else {
			$all['roles'][ $id ] = $key;
		}
	} elseif ( 'user' === $scope ) {
		$user_id = (int) $id;

		if ( ! $user_id || ! get_userdata( $user_id ) ) {
			return false;
		}

		if ( '' === $key ) {
			unset( $all['users'][ $user_id ] );
		} else {
			$all['users'][ $user_id ] = $key;
		}
	} else {
		return false;
	}

	update_option( 'sv_access_landings', $all, false );

	return true;
}

/**
 * Capacidades efetivas de um escopo (papel ou usuário).
 *
 * É a mesma leitura usada pela combobox: para papel, as do próprio papel; para
 * usuário, `allcaps` (que já inclui as herdadas do papel), com fallback pelos
 * papéis quando `allcaps` vem vazio.
 *
 * @param string $scope 'role' ou 'user'.
 * @param string $id    Slug do papel ou ID do usuário.
 * @return array<string,bool>
 */
function sv_access_scope_caps( $scope, $id ) {
	$caps = array();

	if ( 'role' === $scope ) {
		$role = function_exists( 'get_role' ) ? get_role( (string) $id ) : null;

		$caps = ( $role && ! empty( $role->capabilities ) ) ? (array) $role->capabilities : array();
	} else {
		$user = function_exists( 'get_userdata' ) ? get_userdata( (int) $id ) : null;

		if ( $user ) {
			$caps = (array) ( $user->allcaps ?? array() );

			if ( ! $caps ) {
				$caps = (array) ( $user->caps ?? array() );

				foreach ( (array) ( $user->roles ?? array() ) as $role_slug ) {
					$role_obj = function_exists( 'get_role' ) ? get_role( $role_slug ) : null;

					if ( $role_obj && ! empty( $role_obj->capabilities ) ) {
						$caps += (array) $role_obj->capabilities;
					}
				}
			}

			$caps['read'] = true;
		}
	}

	return $caps;
}

/**
 * O escopo tem a capacidade exigida?
 *
 * Capacidade vazia conta como acessível: o item do menu não exige nada.
 *
 * @param array<string,bool> $caps Capacidades do escopo.
 * @param string             $cap  Capacidade exigida.
 * @return bool
 */
function sv_access_scope_has_cap( $caps, $cap ) {
	$cap = (string) $cap;

	if ( '' === $cap ) {
		return true;
	}

	return ! empty( $caps[ $cap ] );
}

/**
 * Capacidades do escopo depois dos filtros de permissão do WordPress.
 *
 * Plugins como o Site Kit concedem as capacidades deles por filtro
 * (`user_has_cap`) e nunca as gravam no papel nem em `allcaps`. Olhando só o
 * mapa gravado, o item deles parecia fora do alcance e a tela o escondia da
 * listagem — daí não haver como ocultá-lo.
 *
 * Aqui os filtros rodam com as capacidades do ESCOPO como ponto de partida:
 * quem só recebe a capacidade porque tem `manage_options` não recebe nada
 * quando o escopo não tem, e sai o mesmo resultado de antes.
 *
 * @param array<string,mixed> $caps Capacidades do escopo.
 * @param string              $cap  Capacidade a testar.
 * @return array<string,mixed>
 */
function sv_access_caps_with_filters( $caps, $cap ) {
	$caps = is_array( $caps ) ? $caps : array();

	if ( ! function_exists( 'apply_filters' ) ) {
		return $caps;
	}

	$user = function_exists( 'wp_get_current_user' ) ? wp_get_current_user() : null;
	$uid  = ( $user && isset( $user->ID ) ) ? (int) $user->ID : 0;

	// Assinatura do core: ( $allcaps, $cap, $args, $user ).
	// $args é array( capacidade pedida, ID do usuário, ...extras ) — filtros de
	// terceiros leem essas posições, e trocá-las quebra a tela de quem chama.
	$args = array( (string) $cap, $uid );

	try {
		$filtered = apply_filters( 'user_has_cap', $caps, $caps, $args, $user );
	} catch ( \Throwable $e ) {
		// Um filtro de terceiro que quebre não pode derrubar a tela do Access:
		// sem a resposta dele, vale o mapa gravado.
		return $caps;
	}

	return is_array( $filtered ) ? $filtered : $caps;
}

/**
 * Se o escopo alcança uma capacidade, considerando os filtros do WordPress.
 *
 * @param string $scope 'role' ou 'user'.
 * @param string $id    Slug do papel ou ID do usuário.
 * @param string $cap   Capacidade exigida pelo item.
 * @return bool
 */
function sv_access_scope_reaches_cap( $scope, $id, $cap ) {
	$cap = (string) $cap;

	if ( '' === $cap ) {
		return true;
	}

	$caps = sv_access_scope_caps( $scope, $id );

	if ( sv_access_scope_has_cap( $caps, $cap ) ) {
		return true;
	}

	$filtered = sv_access_caps_with_filters( $caps, $cap );

	return ! empty( $filtered[ $cap ] );
}

/**
 * Itens que o escopo NÃO consegue acessar.
 *
 * Serve para a tela não oferecer caixas que não fazem sentido: um Autor não vê
 * Configurações nem Ferramentas, então marcá-las como "ocultas" não muda nada.
 *
 * @param string $scope 'role' ou 'user'.
 * @param string $id    Slug do papel ou ID do usuário.
 * @return array<string,bool> Chave do recurso => true.
 */
function sv_access_inaccessible_keys( $scope, $id ) {
	$caps = sv_access_scope_caps( $scope, $id );
	$out  = array();

	unset( $caps );

	foreach ( sv_access_registry() as $key => $item ) {
		$cap = (string) ( $item['cap'] ?? '' );

		if ( ! sv_access_scope_reaches_cap( $scope, $id, $cap ) ) {
			$out[ (string) $key ] = true;
		}
	}

	return $out;
}

/**
 * Telas que podem ser escolhidas como destino, para um escopo.
 *
 * Mostra apenas menus de primeiro nível que aquele escopo REALMENTE enxerga:
 * nem ocultos pela regra (própria ou herdada), nem os que exigem capacidade
 * que o papel não tem. Assim não é possível escolher um destino que daria 403.
 *
 * @param string $scope  'role' ou 'user'.
 * @param string $id     Slug do papel ou ID do usuário.
 * @param array  $hidden Recursos ocultos do escopo (opcional; calcula se faltar).
 * @return array<string,string> Chave do recurso => rótulo.
 */
function sv_access_landing_options( $scope, $id, $hidden = null ) {
	global $menu;

	$out = array();

	if ( ! is_array( $menu ) ) {
		return $out;
	}

	if ( ! is_array( $hidden ) ) {
		$hidden = sv_access_hidden_for_scope( $scope, $id );
	}

	$caps = sv_access_scope_caps( $scope, $id );

	// O Access concede sv_leads_access a quem é gerenciado: a combobox deve
	// refletir o que a pessoa realmente vai poder abrir.
	foreach ( sv_access_required_caps() as $key => $needed ) {
		if ( isset( $hidden[ $key ] ) ) {
			continue;
		}

		foreach ( (array) $needed as $cap ) {
			$caps[ $cap ] = true;
		}
	}

	$can = static function ( $cap ) use ( $caps, $scope, $id ) {
		// Mesma razão de sv_access_scope_reaches_cap(): um plugin pode conceder
		// a capacidade por filtro sem gravá-la no usuário.
		return sv_access_scope_reaches_cap( $scope, $id, $cap );
	};

	foreach ( $menu as $item ) {
		$slug  = isset( $item[2] ) ? (string) $item[2] : '';
		$title = isset( $item[0] ) ? trim( wp_strip_all_tags( (string) $item[0] ) ) : '';

		if ( '' === $slug || '' === $title ) {
			continue;
		}

		// O painel é a tela que está sendo substituída.
		if ( 'index.php' === $slug ) {
			continue;
		}

		// Separadores não são telas.
		if ( 0 === strpos( $slug, 'separator' ) ) {
			continue;
		}

		// Oculto para este escopo: não pode ser destino.
		if ( isset( $hidden[ 'menu:' . $slug ] ) ) {
			continue;
		}

		// Sem capacidade para abrir: daria 403.
		if ( ! $can( isset( $item[1] ) ? (string) $item[1] : '' ) ) {
			continue;
		}

		$out[ 'menu:' . $slug ] = $title;
	}

	return $out;
}

/**
 * Mapa das chaves antigas para as do menu único "Savitri".
 *
 * Quando Leads, Access e Bridge passaram a viver sob um menu pai, os itens
 * de topo viraram submenus: as chaves gravadas nas regras apontavam para telas
 * que não existem mais. Sem esta troca, uma regra salva deixaria de valer em
 * silêncio — e o item reapareceria para quem deveria estar sem ele.
 *
 * @return array<string,string>
 */
function sv_access_renamed_keys() {
	return array(
		'menu:sv-leads'                            => 'submenu:savitri/sv-leads',
		'submenu:sv-leads/sv-leads'                => 'submenu:savitri/sv-leads',
		'submenu:sv-leads/sv-leads-settings'       => 'submenu:savitri/sv-leads-settings',
		'menu:sv-access'                           => 'submenu:savitri/sv-access',
		'submenu:options-general.php/sv-bridge'    => 'submenu:savitri/sv-bridge',
		'menu:sv-bridge'                           => 'submenu:savitri/sv-bridge',
	);
}

/**
 * Traduz chaves antigas para as do menu único.
 *
 * A migração roda no admin, mas a leitura precisa valer sempre: um script, o
 * filtro de menu ou uma regra gravada antes da migração não podem depender
 * dela para funcionar.
 *
 * @param array<string,mixed>|null $hidden Marcadores ocultos.
 * @return array<string,mixed>
 */
function sv_access_alias_keys( $hidden ) {
	if ( ! is_array( $hidden ) || ! $hidden ) {
		return is_array( $hidden ) ? $hidden : array();
	}

	$map = sv_access_renamed_keys();

	// Um sentido só: a chave antiga continua valendo como a nova. O contrário
	// não vale — espelhar a nova na antiga faria uma regra do menu único
	// esconder telas que não existem mais e confundir a contagem da tela.
	foreach ( $map as $old_key => $new_key ) {
		if ( isset( $hidden[ $old_key ] ) ) {
			$hidden[ $new_key ] = 1;
		}
	}

	return $hidden;
}

/**
 * Migra as regras e os destinos salvos para as chaves do menu único.
 *
 * Roda uma vez por versão do mapa; é idempotente e nunca apaga uma marcação.
 *
 * @return bool Se algo mudou.
 */
function sv_access_migrate_renamed_keys() {
	$version = '2026-11-savitri-menu';
	$done    = (string) get_option( 'sv_access_renamed_keys', '' );

	if ( $version === $done ) {
		return false;
	}

	$map     = sv_access_renamed_keys();
	$changed = false;

	$rules = sv_access_get_rules();
	$dirty = false;

	foreach ( array( 'roles', 'users' ) as $scope ) {
		if ( empty( $rules[ $scope ] ) || ! is_array( $rules[ $scope ] ) ) {
			continue;
		}

		foreach ( $rules[ $scope ] as $id => $keys ) {
			if ( ! is_array( $keys ) ) {
				continue;
			}

			$new_keys = array();

			foreach ( array_keys( $keys ) as $key ) {
				$key = (string) $key;

				if ( isset( $map[ $key ] ) ) {
					$new_keys[ $map[ $key ] ] = 1;
					$changed                  = true;

					continue;
				}

				$new_keys[ $key ] = 1;
			}

			$rules[ $scope ][ $id ] = $new_keys;
			$dirty                  = true;
		}
	}

	if ( $dirty ) {
		update_option( 'sv_access_rules', $rules, false );
	}

	// Os destinos ("ao entrar no painel, abrir") apontam para menu:<slug>.
	$landings = sv_access_get_landings();
	$l_dirty  = false;

	foreach ( array( 'roles', 'users' ) as $scope ) {
		if ( empty( $landings[ $scope ] ) || ! is_array( $landings[ $scope ] ) ) {
			continue;
		}

		foreach ( $landings[ $scope ] as $id => $slug ) {
			$slug = (string) $slug;

			$alvo = array(
				'menu:sv-leads'  => 'menu:sv-leads',
				'menu:sv-access' => 'menu:sv-access',
				'menu:sv-bridge' => 'menu:sv-bridge',
			);

			// O destino é sempre um menu de topo; sob o menu único quem recebe
			// o clique é o próprio "Savitri".
			if ( isset( $alvo[ $slug ] ) ) {
				$landings[ $scope ][ $id ] = 'menu:savitri';
				$l_dirty                   = true;
			}
		}
	}

	if ( $l_dirty ) {
		update_option( 'sv_access_landings', $landings, false );
	}

	update_option( 'sv_access_renamed_keys', $version, false );

	return $changed || $l_dirty;
}

add_action( 'admin_init', 'sv_access_migrate_renamed_keys', 20 );

/**
 * Recursos ocultos de um escopo, sem depender do usuário logado.
 *
 * @param string $scope 'role' ou 'user'.
 * @param string $id    Slug do papel ou ID do usuário.
 * @return array<string,int>
 */
function sv_access_hidden_for_scope( $scope, $id ) {
	$rules  = sv_access_get_rules();
	$hidden = array();

	if ( 'role' === $scope ) {
		if ( isset( $rules['roles'][ $id ] ) && is_array( $rules['roles'][ $id ] ) ) {
			$hidden = $rules['roles'][ $id ];
		}

		return sv_access_alias_keys( $hidden );
	}

	$user_id = (int) $id;
	$user    = function_exists( 'get_userdata' ) ? get_userdata( $user_id ) : null;

	if ( $user ) {
		foreach ( (array) ( $user->roles ?? array() ) as $role ) {
			if ( isset( $rules['roles'][ $role ] ) && is_array( $rules['roles'][ $role ] ) ) {
				$hidden += $rules['roles'][ $role ];
			}
		}
	}

	if ( isset( $rules['users'][ $user_id ] ) && is_array( $rules['users'][ $user_id ] ) ) {
		$hidden += $rules['users'][ $user_id ];
	}

	return sv_access_alias_keys( $hidden );
}

/**
 * Tela de destino efetiva de um usuário.
 *
 * A regra do usuário vence a do papel; sem nenhuma das duas, é "automático".
 *
 * @param WP_User|null $user Usuário.
 * @return string Chave do recurso, ou string vazia.
 */
function sv_access_landing_for_user( $user = null ) {
	$user = $user instanceof WP_User ? $user : wp_get_current_user();

	if ( ! $user || ! $user->ID ) {
		return '';
	}

	$all = sv_access_get_landings();

	if ( ! empty( $all['users'][ $user->ID ] ) ) {
		return (string) $all['users'][ $user->ID ];
	}

	foreach ( (array) ( $user->roles ?? array() ) as $role ) {
		if ( ! empty( $all['roles'][ $role ] ) ) {
			return (string) $all['roles'][ $role ];
		}
	}

	return '';
}

/**
 * Capacidades que o Access pode conceder, por recurso.
 *
 * Alguns menus exigem uma capacidade que o papel não tem (o Leads, por
 * exemplo, exige sv_leads_access). Sem isso, marcar o item como visível não
 * faria nada: o WordPress esconderia o menu antes.
 *
 * @return array<string,string[]>
 */
function sv_access_required_caps() {
	// Só as telas que a capacidade destrava de fato. A de configurações do
	// Leads exige manage_options: listá-la aqui concederia a capacidade mesmo
	// com o Leads oculto, e o menu reapareceria.
	$map = array(
		'submenu:savitri/sv-leads' => array( 'sv_leads_access' ),
	);

	/**
	 * Permite a outros plugins declararem a capacidade de um menu.
	 *
	 * @param array<string,string[]> $map Recurso => capacidades.
	 */
	return (array) apply_filters( 'sv_access_required_caps', $map );
}

/**
 * Uma chave de submenu está oculta porque o menu pai está?
 *
 * @param string $key    Chave do recurso.
 * @param array  $hidden Recursos ocultos.
 * @return bool
 */
function sv_access_key_is_hidden_by_parent( $key, $hidden ) {
	if ( 0 !== strpos( (string) $key, 'submenu:' ) ) {
		return false;
	}

	$rest   = substr( (string) $key, 8 );
	$parent = explode( '/', $rest )[0];

	return isset( $hidden[ 'menu:' . $parent ] );
}

/**
 * O usuário está sob gestão do Access?
 *
 * Considera gerenciado quem tem uma regra de usuário ou de papel gravada —
 * mesmo que a regra esteja vazia (nada oculto).
 *
 * @param WP_User $user Usuário.
 * @return bool
 */
function sv_access_user_is_managed( $user ) {
	if ( ! $user instanceof WP_User || ! $user->ID ) {
		return false;
	}

	$rules = sv_access_get_rules();

	if ( isset( $rules['users'][ $user->ID ] ) ) {
		return true;
	}

	foreach ( (array) ( $user->roles ?? array() ) as $role ) {
		if ( isset( $rules['roles'][ $role ] ) ) {
			return true;
		}
	}

	return false;
}

/**
 * Capacidades que devem ser concedidas a um usuário.
 *
 * Regra: para cada recurso que exige capacidade, se ele NÃO está oculto,
 * a capacidade é concedida.
 *
 * @param WP_User $user Usuário.
 * @return array<string,bool>
 */
function sv_access_grantable_caps( $user ) {
	static $running = false;

	// O cálculo usa user_can(), que dispara o filtro de capacidades. Sem esta
	// trava, a chamada entraria em recursão.
	if ( $running ) {
		return array();
	}

	$running = true;
	$caps    = array();

	// Só concede a quem é gerenciado pelo Access (tem regra de papel ou de
	// usuário). Sem isso, todo mundo — inclusive Assinante — ganharia a
	// capacidade e veria os dados dos leads.
	if ( ! sv_access_user_is_managed( $user ) ) {
		$running = false;

		return array();
	}

	$hidden = sv_access_hidden_for_user( $user );

	foreach ( sv_access_required_caps() as $key => $needed ) {
		// O pai oculto esconde os submenus: a capacidade não é concedida.
		if ( isset( $hidden[ $key ] ) || sv_access_key_is_hidden_by_parent( $key, $hidden ) ) {
			continue;
		}

		foreach ( (array) $needed as $cap ) {
			$caps[ $cap ] = true;
		}
	}

	$running = false;

	return $caps;
}

/**
 * Concede as capacidades dos menus visíveis.
 *
 * @param array   $allcaps Capacidades do usuário.
 * @param array   $caps    Capacidades pedidas.
 * @param array   $args    Argumentos.
 * @param WP_User $user    Usuário.
 * @return array
 */
function sv_access_filter_user_caps( $allcaps, $caps, $args, $user = null ) {
	if ( ! $user instanceof WP_User || ! $user->ID ) {
		return $allcaps;
	}

	$grantable = sv_access_grantable_caps( $user );

	if ( ! $grantable ) {
		return $allcaps;
	}

	foreach ( (array) $caps as $cap ) {
		if ( isset( $grantable[ $cap ] ) ) {
			$allcaps[ $cap ] = true;
		}
	}

	return $allcaps;
}

/**
 * Recursos ocultos de um usuário: a união do papel com a regra individual.
 *
 * A regra individual soma restrições; ela não devolve acesso que o papel
 * já esconde.
 *
 * @param WP_User|null $user Usuário.
 * @return array<string,int>
 */
function sv_access_hidden_for_user( $user = null ) {
	$user = $user instanceof WP_User ? $user : wp_get_current_user();

	if ( ! $user || ! $user->ID ) {
		return array();
	}

	$rules   = sv_access_get_rules();
	$hidden  = array();
	$r_roles = isset( $user->roles ) ? (array) $user->roles : array();

	foreach ( $r_roles as $role ) {
		if ( isset( $rules['roles'][ $role ] ) ) {
			$hidden += $rules['roles'][ $role ];
		}
	}

	if ( isset( $rules['users'][ $user->ID ] ) ) {
		$hidden += $rules['users'][ $user->ID ];
	}

	// Chaves gravadas antes do menu único continuam valendo.
	$hidden = sv_access_alias_keys( $hidden );

	// Administrador: pode esconder quase tudo, menos a própria ferramenta de
	// permissões — senão ele se tranca fora sem caminho de volta pelo painel.
	if ( user_can( $user, 'manage_options' ) ) {
		foreach ( sv_access_protected_keys() as $protected ) {
			unset( $hidden[ $protected ] );
		}
	}

	return $hidden;
}

/**
 * Um recurso está oculto para o usuário atual?
 *
 * @param string $resource Chave do recurso.
 * @return bool
 */
function sv_access_is_hidden( $resource ) {
	$hidden = sv_access_hidden_for_user();

	return isset( $hidden[ $resource ] );
}
