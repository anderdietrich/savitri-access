<?php
/**
 * Barra de administração: catálogo dos botões e ocultação item por item.
 *
 * A barra do topo é montada por nós (WP_Admin_Bar), cada um com um ID próprio.
 * Esconder a barra inteira já existia; aqui a regra passa a valer por botão.
 *
 * @package savitri-access
 */

defined( 'ABSPATH' ) || exit;

/**
 * Botões padrão do WordPress que sempre aparecem na barra.
 *
 * A lista é fixa de propósito: o catálogo precisa existir também para quem
 * nunca viu a barra (um Autor, por exemplo), e o ID de cada nó do core é
 * estável entre versões.
 *
 * @return array<string,string> ID do nó => rótulo.
 */
function sv_access_admin_bar_core_items() {
	return array(
		'wp-logo'      => __( 'Logo do WordPress (menu "Sobre", "WordPress.org")', 'savitri-access' ),
		'site-name'    => __( 'Nome do site (leva ao site)', 'savitri-access' ),
		'search'       => __( 'Busca do site (campo de busca — só aparece fora do painel)', 'savitri-access' ),
		'command-palette' => __( 'Paleta de comandos (o botão "Ctrl+K" do painel)', 'savitri-access' ),
		'comments'     => __( 'Comentários (balão com o contador)', 'savitri-access' ),
		'new-content'  => __( 'Novo (atalho de + para criar conteúdo)', 'savitri-access' ),
		'my-account'   => __( 'Minha conta (avatar, perfil, sair)', 'savitri-access' ),
		'updates'      => __( 'Atualizações (seta com o número)', 'savitri-access' ),
		'customize'    => __( 'Personalizar (do site)', 'savitri-access' ),
		'edit'         => __( 'Editar (item da página que está sendo vista)', 'savitri-access' ),
		'archive'      => __( 'Arquivo (visão de arquivo do site)', 'savitri-access' ),
		'view-site'    => __( 'Visitar site', 'savitri-access' ),
		'site-editor'  => __( 'Editor do site', 'savitri-access' ),
		'recovery-mode' => __( 'Modo de recuperação', 'savitri-access' ),
	);
}

/**
 * Botões da barra oferecidos na tela.
 *
 * Junta os itens fixos do core com os nós que os plugins realmente
 * registraram nesta requisição, para que nenhum botão de plugin fique de fora.
 *
 * @return array<string,string> ID do nó => rótulo.
 */
function sv_access_admin_bar_items() {
	$items = sv_access_admin_bar_core_items();

	// Itens de plugin só entram se os nós existirem de fato. A tela lê a lista
	// salva, porque na hora de desenhá-la a barra ainda não foi montada.
	$nodes = $GLOBALS['sv_access_admin_bar_nodes'] ?? array();

	if ( ! is_array( $nodes ) || ! $nodes ) {
		$stored = get_option( 'sv_access_admin_bar_nodes', array() );
		$nodes  = is_array( $stored ) ? $stored : array();
	}

	foreach ( $nodes as $id => $label ) {
		$id = (string) $id;

		if ( '' === $id || isset( $items[ $id ] ) ) {
			continue;
		}

		$items[ $id ] = (string) $label;
	}

	/**
	 * Permite ajustar a lista de botões da barra mostrada na tela.
	 *
	 * @param array<string,string> $items ID do nó => rótulo.
	 */
	return (array) apply_filters( 'sv_access_admin_bar_items', $items );
}

/**
 * A chave de regra de um botão da barra.
 *
 * @param string $id ID do nó.
 * @return string
 */
function sv_access_admin_bar_key( $id ) {
	return 'adminbar:' . (string) $id;
}

/**
 * Rótulo de um botão que não tem texto próprio.
 *
 * Muitos plugins desenham o botão só como ícone (`<span class="ab-icon">`), sem
 * texto algum: o LiteSpeed, por exemplo. Descartar esses nós pelo título vazio
 * os tornava invisíveis na tela — e um botão fora da lista não pode ser
 * ocultado. O nome legível costuma estar no atributo `title` ou `aria-label`
 * da própria marcação.
 *
 * @param string $html Marcação do título do nó.
 * @param string $id   ID do nó, usado como último recurso.
 * @return string
 */
function sv_access_admin_bar_markup_label( $html, $id ) {
	$html = (string) $html;

	foreach ( array( 'title', 'aria-label' ) as $attr ) {
		if ( preg_match( '/\b' . $attr . '\s*=\s*"([^"]+)"/i', $html, $m ) ) {
			$label = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( $m[1] ) ) );

			if ( '' !== $label ) {
				return $label;
			}
		}

		if ( preg_match( "/\b" . $attr . "\s*=\s*'([^']+)'/i", $html, $m ) ) {
			$label = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( $m[1] ) ) );

			if ( '' !== $label ) {
				return $label;
			}
		}
	}

	// Sem nome na marcação: o ID é o que resta.
	$fallback = trim( str_replace( array( '-', '_' ), ' ', (string) $id ) );

	return '' !== $fallback ? ucfirst( $fallback ) : (string) $id;
}

/**
 * Registra os nós da barra para o catálogo e para a aplicação das regras.
 *
 * Fica pendurado no admin_bar_menu: é o único momento em que a barra inteira
 * (core + plugins) já está montada.
 *
 * @param WP_Admin_Bar $bar Barra.
 * @return void
 */
function sv_access_capture_admin_bar( $bar ) {
	if ( ! $bar instanceof WP_Admin_Bar ) {
		return;
	}

	$nodes = $bar->get_nodes();

	if ( ! is_array( $nodes ) ) {
		return;
	}

	// Guarda ID => rótulo para a tela poder listar os itens de plugin.
	$labels = array();

	foreach ( $nodes as $id => $node ) {
		$raw   = isset( $node->title ) ? (string) $node->title : '';
		$title = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( $raw ) ) );

		// Os nós de topo dos plugins viram itens da tela.
		$parent = isset( $node->parent ) ? (string) $node->parent : '';

		// Os grupos fixos da barra não são botões: são as gavetas onde os itens
		// ficam. Entram para que os filhos deles sejam visitados, mas não viram
		// item da tela.
		if ( in_array( (string) $id, array( 'top-primary', 'top-secondary', 'top-menu' ), true ) ) {
			continue;
		}

		// Itens de topo e os que moram nas gavetas da direita ("top-secondary"
		// e "top-menu") são botões de verdade. Sem incluir as gavetas, o nó da
		// paleta de comandos (Ctrl+K) nunca entrava na lista.
		if ( '' !== $parent && ! in_array( $parent, array( 'top-secondary', 'top-menu' ), true ) ) {
			continue;
		}

		// Botão só com ícone (LiteSpeed, por exemplo) não tem texto: o nome sai
		// da própria marcação. Sem isso o item nunca entraria na lista e não
		// haveria como ocultá-lo.
		if ( '' === $title ) {
			$title = sv_access_admin_bar_markup_label( $raw, (string) $id );
		}

		if ( '' === $title ) {
			continue;
		}

		$labels[ (string) $id ] = $title;
	}

	$GLOBALS['sv_access_admin_bar_nodes'] = $labels;

	// Guarda para a tela de configurações: ela é renderizada antes do rodapé,
	// onde a barra realmente é montada, então ali os nós ainda não existem.
	$saved = get_option( 'sv_access_admin_bar_nodes', array() );

	if ( ! is_array( $saved ) || $saved !== $labels ) {
		update_option( 'sv_access_admin_bar_nodes', $labels, false );
	}

	// Agora esconde o que estiver marcado.
	sv_access_remove_admin_bar_nodes( $bar, $nodes );
}
add_action( 'admin_bar_menu', 'sv_access_capture_admin_bar', 99999 );

/**
 * Esconde os botões marcados por CSS.
 *
 * Remover o nó em admin_bar_menu cobre a barra do topo, mas o WordPress 7
 * também desenha a barra na lateral do painel por um caminho que não dispara
 * aquele hook — ali o nó removido continuava aparecendo. O CSS vale nos dois
 * casos, porque cada nó sempre tem o id `wp-admin-bar-<id>`.
 *
 * @return void
 */
function sv_access_admin_bar_css() {
	$user = wp_get_current_user();

	if ( ! $user || ! $user->ID ) {
		return;
	}

	$hidden = sv_access_hidden_for_user( $user );

	if ( ! $hidden ) {
		return;
	}

	$selectors = array();

	foreach ( array_keys( $hidden ) as $key ) {
		if ( 0 !== strpos( (string) $key, 'adminbar:' ) ) {
			continue;
		}

		$id = substr( (string) $key, 9 );

		if ( '' === $id ) {
			continue;
		}

		// Só aceita id seguro: nada de espaço, aspas ou sinal de CSS.
		if ( ! preg_match( '/^[A-Za-z0-9_\-]+$/', $id ) ) {
			continue;
		}

		$selectors[] = '#wp-admin-bar-' . $id;
	}

	if ( ! $selectors ) {
		return;
	}

	printf(
		'<style id="sv-access-admin-bar">%s{display:none !important;}</style>' . "\n",
		esc_html( implode( ',', $selectors ) )
	);
}
add_action( 'admin_head', 'sv_access_admin_bar_css', 99 );
add_action( 'wp_head', 'sv_access_admin_bar_css', 99 );

/**
 * Remove da barra os nós marcados como ocultos.
 *
 * @param WP_Admin_Bar $bar   Barra.
 * @param array        $nodes Nós existentes.
 * @return void
 */
function sv_access_remove_admin_bar_nodes( $bar, $nodes ) {
	$user = wp_get_current_user();

	if ( ! $user || ! $user->ID ) {
		return;
	}

	$hidden = sv_access_hidden_for_user( $user );

	if ( ! $hidden ) {
		return;
	}

	// Nota: quando a barra inteira está marcada (sv-access:admin-bar), o filtro
	// show_admin_bar tenta escondê-la toda. Mesmo assim os botões marcados
	// continuam sendo removidos aqui: no WordPress 7 a barra também é
	// renderizada na lateral do painel, e o filtro sozinho não a tira de lá.
	// Remover nó por nó é inofensivo quando a barra já não aparece.

	// Fecha os pais ocultos: o WordPress já esconde os filhos junto, mas
	// marcar um pai precisa levar os filhos por inteiro.
	$remove = array();

	foreach ( array_keys( $hidden ) as $key ) {
		if ( 0 !== strpos( (string) $key, 'adminbar:' ) ) {
			continue;
		}

		$id = substr( (string) $key, 9 );

		if ( '' !== $id ) {
			$remove[ $id ] = true;
		}
	}

	if ( ! $remove ) {
		return;
	}

	foreach ( array_keys( $remove ) as $id ) {
		if ( isset( $nodes[ $id ] ) ) {
			$bar->remove_node( $id );
			continue;
		}

		// Nó inexistente: nada a fazer.
	}
}
