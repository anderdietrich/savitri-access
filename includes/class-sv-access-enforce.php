<?php
/**
 * Aplicação das regras: esconde os menus, os widgets e a barra, e bloqueia o
 * acesso direto pela URL.
 *
 * Esconder o item do menu é só metade do trabalho: sem o bloqueio da URL,
 * qualquer usuário entra digitando o endereço na barra do navegador.
 *
 * @package savitri-access
 */

defined( 'ABSPATH' ) || exit;

/**
 * Concede, em tempo de execução, a capacidade exigida por um menu visível.
 *
 * O WordPress esconde o menu quando o usuário não tem a capacidade (o Leads
 * exige sv_leads_access). Sem esta concessão, marcar o item como visível no
 * Access não teria efeito nenhum.
 */
add_filter( 'user_has_cap', 'sv_access_filter_user_caps', 20, 4 );

/**
 * O usuário atual está restrito de alguma forma?
 *
 * @return bool
 */
function sv_access_user_is_restricted() {
	return (bool) sv_access_hidden_for_user();
}

/**
 * O conjunto de regras deixaria o usuário sem nenhum menu?
 *
 * Travar o acesso por completo é pior do que não aplicar a regra: o usuário
 * ficaria preso numa tela de erro sem caminho de volta. Nesse caso as regras
 * são ignoradas (proteção contra bloqueio acidental).
 *
 * @param array $hidden Recursos ocultos.
 * @return bool
 */
function sv_access_would_lock_out( $hidden ) {
	$registry  = sv_access_registry();
	$protected = sv_access_protected_keys();

	// Submenus por pai: um pai oculto leva os filhos, mas um pai visível com
	// filho visível é uma tela que a pessoa ainda alcança.
	$subs = array();

	foreach ( $registry as $key => $item ) {
		if ( 0 !== strpos( (string) $key, 'submenu:' ) ) {
			continue;
		}

		$parent = (string) ( $item['menu'] ?? '' );

		if ( '' !== $parent ) {
			$subs[ $parent ][] = (string) $key;
		}
	}

	$menus   = 0;
	$visible = 0;

	foreach ( array_keys( $registry ) as $key ) {
		$key = (string) $key;

		// Só menus de verdade: os recursos fixos (barra, widgets, painel)
		// não contam como menu restante.
		if ( 0 !== strpos( $key, 'menu:' ) ) {
			continue;
		}

		$parent = substr( $key, 5 );

		// Um pai protegido (o menu único "Savitri") não é uma tela: o que conta
		// é o que existe embaixo dele. Contá-lo como menu faria a limpeza
		// enxergar "nenhum menu visível" só porque os itens viraram submenus —
		// e aí a proteção contra travamento desligaria TODAS as regras.
		if ( in_array( $key, $protected, true ) ) {
			foreach ( (array) ( $subs[ $parent ] ?? array() ) as $sub_key ) {
				if ( ! isset( $hidden[ $sub_key ] ) ) {
					++$menus;
					++$visible;
					break;
				}
			}

			continue;
		}

		++$menus;

		if ( isset( $hidden[ $key ] ) ) {
			continue;
		}

		++$visible;

		// Pai visível sem submenu declarado: já conta. Com submenus, o pai
		// sozinho não é tela — quem manda são os filhos, que têm a própria
		// chave na regra.
	}

	return $menus > 0 && 0 === $visible;
}

/**
 * Esconde os menus e submenus no admin.
 *
 * Roda no fim do admin_menu para ver o menu já completo.
 *
 * @return void
 */
function sv_access_filter_menu() {
	global $menu, $submenu;

	if ( ! is_admin() || ! sv_access_user_is_restricted() ) {
		return;
	}

	// Fotografa o catálogo ANTES de mexer no menu. Sem isso, na requisição
	// seguinte o item recém-oculto já não estaria em $menu, sairia da lista da
	// tela e não poderia mais ser restaurado.
	sv_access_registry();

	$hidden = sv_access_hidden_for_user();

	// A ferramenta de permissões nunca se esconde DE UM ADMINISTRADOR: é o
	// caminho de volta dele. Para os demais, se o papel/usuário ocultou, vale.
	if ( current_user_can( 'manage_options' ) ) {
		foreach ( sv_access_protected_keys() as $protected ) {
			unset( $hidden[ $protected ] );
		}
	}

	if ( sv_access_would_lock_out( $hidden ) ) {
		// Regras ignoradas: o usuário ficaria sem nenhum menu.
		set_transient( 'sv_access_lockout_warning', 1, HOUR_IN_SECONDS );

		return;
	}

	// Alguns plugins registram um segundo item de topo só como âncora de
	// notificação, reaproveitando o slug de um submenu (o Yoast faz isso com
	// "Academia": menu:wpseo_page_academy e submenu de wpseo_dashboard).
	// Se o PAI está oculto, esse item órfão também precisa sair — senão o menu
	// reaparece no painel mesmo com o plugin marcado como oculto.
	foreach ( array_keys( $hidden ) as $key ) {
		$key = (string) $key;

		if ( 0 !== strpos( $key, 'submenu:' ) ) {
			continue;
		}

		$rest = substr( $key, 8 );
		$part = explode( '/', $rest, 2 );

		if ( count( $part ) < 2 || '' === $part[1] ) {
			continue;
		}

		if ( isset( $hidden[ 'menu:' . $part[0] ] ) ) {
			$hidden[ 'menu:' . $part[1] ] = 1;
		}
	}

	// Menus principais.
	if ( is_array( $menu ) ) {
		foreach ( $menu as $position => $item ) {
			$slug = isset( $item[2] ) ? (string) $item[2] : '';

			if ( '' !== $slug && isset( $hidden[ 'menu:' . $slug ] ) ) {
				unset( $menu[ $position ] );
			}
		}
	}

	// Submenus: por chave própria e junto com o pai escondido.
	if ( is_array( $submenu ) ) {
		foreach ( $submenu as $parent => $items ) {
			if ( isset( $hidden[ 'menu:' . $parent ] ) ) {
				unset( $submenu[ $parent ] );
				continue;
			}

			foreach ( (array) $items as $pos => $sub ) {
				$slug = isset( $sub[2] ) ? (string) $sub[2] : '';

				if ( '' !== $slug && isset( $hidden[ 'submenu:' . $parent . '/' . $slug ] ) ) {
					unset( $submenu[ $parent ][ $pos ] );
				}
			}
		}
	}
}
add_action( 'admin_menu', 'sv_access_filter_menu', 9999 );

/**
 * A página é filha de um menu pai (menus aninhados) em vez de ser topo?
 *
 * Com o menu único "Savitri", telas como sv-leads e sv-access existem só como
 * submenu. O WordPress monta a URL como admin.php?page=slug, mas a chave da
 * regra é submenu:savitri/slug — e é por ela que o bloqueio precisa olhar.
 *
 * @param string $page Slug da página.
 * @return bool
 */
function sv_access_page_has_parent( $page ) {
	global $submenu;

	$page = (string) $page;

	if ( '' === $page || ! is_array( $submenu ) ) {
		return false;
	}

	foreach ( $submenu as $parent => $items ) {
		foreach ( (array) $items as $item ) {
			if ( isset( $item[2] ) && $page === (string) $item[2] ) {
				return true;
			}
		}
	}

	return false;
}

/**
 * Descobre o recurso que corresponde à tela atual.
 *
 * @param string $pagenow Arquivo do admin em execução.
 * @return string[] Chaves de recurso candidatas.
 */
function sv_access_current_resources( $pagenow ) {
	$keys = array();
	$page = isset( $_GET['page'] ) ? sanitize_text_field( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

	if ( '' !== $page ) {
		// Tela de plugin ou de configurações: admin.php?page=slug.
		$keys[] = 'submenu:' . $pagenow . '/' . $page;
		$keys[] = 'menu:' . $page;

		foreach ( array_keys( sv_access_registry() ) as $key ) {
			if ( 0 !== strpos( $key, 'submenu:' ) ) {
				continue;
			}

			if ( false !== strpos( $key, '/' . $page ) ) {
				$keys[] = $key;
			}
		}

		// Com o menu único, a tela é filha de "savitri" e não de admin.php:
		// a chave gravada é submenu:savitri/<page>. Antes do menu único a
		// mesma tela era topo de menu, e a regra antiga esconde a URL por
		// menu:<page> — as duas formas contam.
		if ( sv_access_page_has_parent( $page ) ) {
			$keys[] = 'submenu:savitri/' . $page;
			$keys[] = 'submenu:' . $pagenow . '/' . $page;
		}

		return array_values( array_unique( $keys ) );
	}

	// Telas que pertencem a um menu (edit.php, upload.php...).
	$keys[] = 'menu:' . $pagenow;

	// O painel inicial.
	if ( 'index.php' === $pagenow ) {
		$keys[] = 'sv-access:dashboard';
	}

	return array_values( array_unique( $keys ) );
}

/**
 * A tela atual está bloqueada para o usuário?
 *
 * @return bool
 */
function sv_access_current_screen_blocked() {
	global $pagenow;

	if ( ! is_admin() || ! sv_access_user_is_restricted() || wp_doing_ajax() ) {
		return false;
	}

	$hidden = sv_access_hidden_for_user();

	if ( sv_access_would_lock_out( $hidden ) ) {
		return false;
	}

	foreach ( sv_access_current_resources( (string) $pagenow ) as $key ) {
		if ( isset( $hidden[ $key ] ) ) {
			return true;
		}
	}

	return false;
}

/**
 * Bloqueia o acesso direto à tela escondida.
 *
 * Roda no admin_menu (prioridade 9998), depois de os plugins registrarem os
 * menus e antes de a tela renderizar. No admin_init o menu ainda não existe,
 * então o catálogo viria incompleto.
 *
 * @return void
 */
function sv_access_block_direct_access() {
	if ( ! sv_access_current_screen_blocked() ) {
		return;
	}

	global $pagenow;

	// O painel escondido não deve virar um beco sem saída: manda para a tela
	// escolhida no Access ou, sem escolha, para o primeiro menu visível.
	if ( in_array( $pagenow, array( 'index.php' ), true ) ) {
		$target = sv_access_landing_url();

		if ( '' === $target ) {
			$target = sv_access_first_visible_url();
		}

		// Trava de segurança: se já viemos de um redirecionamento nosso e a
		// tela continua bloqueada, para aqui em vez de repetir para sempre.
		$loop = isset( $_GET['sv_access_redirected'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		if ( $target && ! $loop ) {
			wp_safe_redirect(
				add_query_arg( 'sv_access_redirected', '1', $target )
			);
			exit;
		}
	}

	wp_die(
		esc_html__( 'Esta área do painel não está disponível para o seu usuário.', 'savitri-access' ),
		esc_html__( 'Área não disponível', 'savitri-access' ),
		array( 'response' => 403 )
	);
}
add_action( 'admin_menu', 'sv_access_block_direct_access', 9998 );

/**
 * URL de uma tela do painel a partir do slug do menu.
 *
 * O WordPress guarda o destino dos menus em três formatos, e `admin_url($slug)`
 * só funciona no primeiro:
 *
 * 1. arquivo do admin com query  -> edit.php?post_type=page
 * 2. página de plugin            -> admin.php?page=sv-leads  (exige admin.php)
 * 3. URL absoluta                -> https://... (Elementor, WPForms)
 *
 * Usar admin_url() em todos levava a /wp-admin/sv-leads, que dá 404.
 *
 * @param string $slug Slug do menu.
 * @return string URL, ou string vazia se não houver como montar.
 */
function sv_access_menu_url( $slug ) {
	$slug = (string) $slug;

	if ( '' === $slug ) {
		return '';
	}

	// Já é URL absoluta.
	if ( preg_match( '#^https?://#i', $slug ) ) {
		return $slug;
	}

	// Caminho do próprio admin: só aplica quando é um arquivo .php do admin.
	if ( preg_match( '#^[\w\-]+\.php$#', $slug ) ) {
		return admin_url( $slug );
	}

	// Arquivo do admin com query string (edit.php?post_type=page).
	if ( preg_match( '#^[\w\-]+\.php\?#', $slug ) ) {
		return admin_url( $slug );
	}

	// Qualquer outra coisa é página de plugin/admin.php?page=slug.
	return admin_url( 'admin.php?page=' . rawurlencode( $slug ) );
}

/**
 * URL da tela de destino escolhida para o usuário atual.
 *
 * Devolve string vazia quando não há escolha válida — aí quem decide é o
 * "primeiro menu visível".
 *
 * @return string URL ou string vazia.
 */
function sv_access_landing_url() {
	$key = sv_access_landing_for_user();

	if ( '' === $key || 0 !== strpos( $key, 'menu:' ) ) {
		return '';
	}

	$slug = substr( $key, 5 );

	// O painel é a tela substituída: apontar para ele recria o laço.
	if ( '' === $slug || 'index.php' === $slug ) {
		return '';
	}

	global $menu;

	$hidden = sv_access_hidden_for_user();

	// A tela escolhida precisa existir no menu E estar visível para o usuário.
	if ( is_array( $menu ) ) {
		foreach ( $menu as $item ) {
			$item_slug = isset( $item[2] ) ? (string) $item[2] : '';

			if ( $item_slug !== $slug ) {
				continue;
			}

			if ( isset( $hidden[ 'menu:' . $slug ] ) ) {
				return '';
			}

			if ( isset( $item[1] ) && ! current_user_can( $item[1] ) ) {
				return '';
			}

			return sv_access_menu_url( $slug );
		}
	}

	return '';
}

/**
 * URL do primeiro menu visível para o usuário atual.
 *
 * @return string URL ou string vazia.
 */
function sv_access_first_visible_url() {
	global $menu;

	if ( ! is_array( $menu ) ) {
		return '';
	}

	$hidden = sv_access_hidden_for_user();

	foreach ( $menu as $item ) {
		$slug = isset( $item[2] ) ? (string) $item[2] : '';

		if ( '' === $slug || ! isset( $item[1] ) || ! current_user_can( $item[1] ) ) {
			continue;
		}

		// Nunca devolver o próprio painel: ele é justamente a tela que acabou
		// de ser bloqueada, e voltar para ela vira um laço de redirecionamento
		// (ERR_TOO_MANY_REDIRECTS).
		if ( 'index.php' === $slug || 'index.php' === basename( $slug ) ) {
			continue;
		}

		// Item oculto também não serve de destino.
		if ( isset( $hidden[ 'menu:' . $slug ] ) ) {
			continue;
		}

		// Separadores (separator1, separator2...) não são telas: levar para um
		// deles resulta em 404.
		if ( 0 === strpos( $slug, 'separator' ) ) {
			continue;
		}

		// Item sem título é enfeite do menu, não destino.
		$title = isset( $item[0] ) ? trim( wp_strip_all_tags( (string) $item[0] ) ) : '';

		if ( '' === $title ) {
			continue;
		}

		return sv_access_menu_url( $slug );
	}

	return '';
}

/**
 * Remove os widgets escondidos do painel.
 *
 * @return void
 */
function sv_access_filter_dashboard() {
	if ( ! is_admin() || ! sv_access_user_is_restricted() ) {
		return;
	}

	$hidden = sv_access_hidden_for_user();

	if ( ! isset( $hidden['sv-access:dashboard-widgets'] ) ) {
		return;
	}

	global $wp_meta_boxes;

	foreach ( array_keys( sv_access_dashboard_widgets() ) as $id ) {
		remove_meta_box( $id, 'dashboard', 'normal' );
		remove_meta_box( $id, 'dashboard', 'side' );
		remove_meta_box( $id, 'dashboard', 'column3' );
		remove_meta_box( $id, 'dashboard', 'column4' );
	}

	// Widgets que o próprio WordPress registra com contextos variados.
	if ( is_array( $wp_meta_boxes['dashboard'] ?? null ) ) {
		foreach ( array_keys( $wp_meta_boxes['dashboard'] ) as $context ) {
			foreach ( (array) $wp_meta_boxes['dashboard'][ $context ] as $priority => $boxes ) {
				foreach ( array_keys( (array) $boxes ) as $box ) {
					unset( $wp_meta_boxes['dashboard'][ $context ][ $priority ][ $box ] );
				}
			}
		}
	}
}
add_action( 'wp_dashboard_setup', 'sv_access_filter_dashboard', 9999 );

/**
 * Esconde a barra de administração no site.
 *
 * @param bool $show Valor atual.
 * @return bool
 */
function sv_access_filter_admin_bar( $show ) {
	if ( ! $show || ! sv_access_user_is_restricted() ) {
		return $show;
	}

	$hidden = sv_access_hidden_for_user();

	return isset( $hidden['sv-access:admin-bar'] ) ? false : $show;
}
add_filter( 'show_admin_bar', 'sv_access_filter_admin_bar', 9999 );

/**
 * Aviso ao administrador quando uma regra foi ignorada para não travar o acesso.
 *
 * @return void
 */
function sv_access_lockout_notice() {
	if ( ! current_user_can( 'manage_options' ) || ! get_transient( 'sv_access_lockout_warning' ) ) {
		return;
	}

	delete_transient( 'sv_access_lockout_warning' );

	echo '<div class="notice notice-warning"><p>';
	esc_html_e( 'Savitri Access: uma regra escondia todos os menus de um usuário e foi ignorada para não bloquear o acesso. Ajuste a permissão em Savitri Access.', 'savitri-access' );
	echo '</p></div>';
}
add_action( 'admin_notices', 'sv_access_lockout_notice' );
