<?php
/**
 * Avisos e status de versão no painel, no mesmo desenho do Savitri Bridge.
 *
 * Duas coisas moram aqui:
 *
 * 1. Os avisos do wp-admin (inclusive os que outros plugins imprimem, como
 *    "Todos os caches foram limpos.") são recolhidos no topo da tela e
 *    redesenhados no cartão do painel, com o X para fechar.
 * 2. A pílula de versão do cabeçalho: "Atualizado", "Atualização pendente",
 *    "Sem verificação" e "vX instalada", com o botão de verificar agora.
 *
 * @package savitri-access
 */

defined( 'ABSPATH' ) || exit;

/**
 * Recolhe os avisos de outros plugins antes que o wp-admin os imprima.
 *
 * Roda em current_screen, que vem antes de admin_notices na tela. Os callbacks
 * são chamados dentro de um buffer para não perder o HTML.
 *
 * @return void
 */
function sv_access_capture_notices() {
	global $wp_filter;

	if ( ! is_admin() || ! function_exists( 'get_current_screen' ) ) {
		return;
	}

	$screen = get_current_screen();

	if ( ! $screen || false === strpos( (string) $screen->id, 'sv-access' ) ) {
		return;
	}

	$captured = array();

	foreach ( array( 'admin_notices', 'all_admin_notices' ) as $hook ) {
		if ( empty( $wp_filter[ $hook ] ) || empty( $wp_filter[ $hook ]->callbacks ) ) {
			continue;
		}

		$callbacks = $wp_filter[ $hook ]->callbacks;
		ksort( $callbacks );

		foreach ( $callbacks as $list ) {
			foreach ( $list as $cb ) {
				if ( ! isset( $cb['function'] ) || ! is_callable( $cb['function'] ) ) {
					continue;
				}

				ob_start();
				call_user_func_array( $cb['function'], array() );
				$html = trim( (string) ob_get_clean() );

				if ( '' !== $html ) {
					$captured[] = $html;
				}
			}
		}

		remove_all_actions( $hook );
	}

	$GLOBALS['sv_access_captured_notices'] = $captured;
}
add_action( 'current_screen', 'sv_access_capture_notices' );

/**
 * Tipo do aviso, a partir das classes do wp-admin.
 *
 * @param string $html HTML do aviso.
 * @return string ok|error|warn|info
 */
function sv_access_notice_type( $html ) {
	if ( false !== strpos( $html, 'notice-error' ) || false !== strpos( $html, 'notice-danger' ) ) {
		return 'error';
	}

	if ( false !== strpos( $html, 'notice-warning' ) || false !== strpos( $html, 'notice-warn' ) ) {
		return 'warn';
	}

	if ( false !== strpos( $html, 'notice-info' ) ) {
		return 'info';
	}

	return 'ok';
}

/**
 * Tira o que é do wp-admin de dentro de um aviso capturado: a div externa
 * (o nosso bloco já é o cartão) e o botão de dispensar original (temos o nosso).
 *
 * @param string $html HTML do aviso.
 * @return string Conteúdo interno.
 */
function sv_access_notice_inner( $html ) {
	$html = (string) $html;

	$html = preg_replace( '#<button[^>]*notice-dismiss[^>]*>.*?</button>#is', '', $html );
	$html = preg_replace( '#<button[^>]*notice-dismiss[^>]*/?>#is', '', $html );
	$html = preg_replace( '#<span[^>]*class="[^"]*dashicons[^"]*"[^>]*>\s*</span>#is', '', $html );
	$html = preg_replace( '#^\s*<div[^>]*class="[^"]*\bnotice\b[^"]*"[^>]*>#is', '', $html );
	$html = preg_replace( '#</div>\s*$#is', '', $html );

	return trim( $html );
}

/**
 * Botão de fechar dos avisos.
 *
 * @return void
 */
function sv_access_close_button() {
	printf(
		'<button type="button" class="sv-alert__close" aria-label="%s" title="%s"><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg></button>',
		esc_attr__( 'Fechar aviso', 'savitri-access' ),
		esc_attr__( 'Fechar aviso', 'savitri-access' )
	);
}

/**
 * Imprime um aviso no layout do painel.
 *
 * @param string $type ok|error|warn|info.
 * @param string $body Texto simples (escapado) ou HTML já tratado.
 * @param bool   $html O corpo é HTML?
 * @return void
 */
function sv_access_render_alert( $type, $body, $html = false ) {
	printf( '<div class="sv-alert sv-alert--%s">', esc_attr( $type ) );

	if ( $html ) {
		echo '<div class="sv-alert__body">' . wp_kses_post( $body ) . '</div>';
	} else {
		echo '<p>' . esc_html( $body ) . '</p>';
	}

	sv_access_close_button();
	echo '</div>';
}

/**
 * Desenha os avisos recolhidos de outros plugins.
 *
 * @return void
 */
function sv_access_render_captured_notices() {
	echo '<div class="sv-extra-notices" id="sv-extra-notices" hidden></div>';

	foreach ( (array) ( $GLOBALS['sv_access_captured_notices'] ?? array() ) as $outro ) {
		sv_access_render_alert( sv_access_notice_type( $outro ), sv_access_notice_inner( $outro ), true );
	}
}

/**
 * Pílula de status da versão, para o cabeçalho.
 *
 * @return void
 */
function sv_access_render_version_pill() {
	$update = sv_access_update_status();

	if ( ! $update['ok'] ) {
		$classe = 'sv-pill--unknown';
		$rotulo = __( 'Sem verificação', 'savitri-access' );
		$titulo = $update['error'];
	} elseif ( $update['newer'] ) {
		$classe = 'sv-pill--pending';
		$rotulo = __( 'Atualização pendente', 'savitri-access' );
		$titulo = sprintf(
			/* translators: %s: versão publicada */
			__( 'Versão %s disponível no repositório.', 'savitri-access' ),
			$update['latest']
		);
	} else {
		$classe = 'sv-pill--current';
		$rotulo = __( 'Atualizado', 'savitri-access' );
		$titulo = __( 'Você está na versão mais recente publicada.', 'savitri-access' );
	}
	?>
	<span class="sv-pill <?php echo esc_attr( $classe ); ?>" title="<?php echo esc_attr( $titulo ); ?>">
		<span class="sv-pill__dot"></span>
		<?php echo esc_html( $rotulo ); ?>
	</span>
	<span class="sv-pill">
		<?php
		printf(
			/* translators: %s: versão instalada */
			esc_html__( 'v%s instalada', 'savitri-access' ),
			esc_html( SV_ACCESS_VERSION )
		);
		?>
	</span>
	<?php if ( $update['ok'] && $update['newer'] ) : ?>
		<a class="sv-hero__update" href="<?php echo esc_url( sv_access_upgrade_url() ); ?>">
			<span class="sv-hero__update-icon" aria-hidden="true">&#8593;</span>
			<?php
			printf(
				/* translators: %s: versão publicada */
				esc_html__( 'Atualizar para %s', 'savitri-access' ),
				esc_html( $update['latest'] )
			);
			?>
		</a>
	<?php endif; ?>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="sv-hero__check">
		<input type="hidden" name="action" value="sv_access_check">
		<?php wp_nonce_field( 'sv_access_check' ); ?>
		<button type="submit" class="sv-icon-btn" title="<?php esc_attr_e( 'Verificar se há versão mais nova', 'savitri-access' ); ?>" aria-label="<?php esc_attr_e( 'Verificar se há versão mais nova', 'savitri-access' ); ?>">
			<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12a9 9 0 1 1-2.64-6.36"/><path d="M21 3v6h-6"/></svg>
		</button>
	</form>
	<?php
}

/**
 * URL da tela, para voltar com um aviso.
 *
 * @param array $args Argumentos extras.
 * @return string
 */
function sv_access_admin_self_url( $args = array() ) {
	return add_query_arg(
		array_merge( array( 'page' => 'sv-access' ), $args ),
		admin_url( 'admin.php' )
	);
}

/**
 * Volta para a tela com um aviso.
 *
 * @param string $notice Código do aviso.
 * @return void
 */
function sv_access_back_with_notice( $notice ) {
	wp_safe_redirect( sv_access_admin_self_url( array( 'sv_access_notice' => $notice ) ) );
	exit;
}

/**
 * Ação: consultar o GitHub agora, sem esperar o cache.
 *
 * @return void
 */
function sv_access_admin_check_updates() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Sem permissão.', 'savitri-access' ) );
	}

	check_admin_referer( 'sv_access_check' );

	$status = sv_access_update_status( true );

	if ( ! $status['ok'] ) {
		set_transient( 'sv_access_update_error', $status['error'], 5 * MINUTE_IN_SECONDS );
		sv_access_back_with_notice( 'update_error' );
	}

	if ( $status['newer'] ) {
		// Faz o WordPress recalcular o aviso de atualização com a versão nova.
		delete_site_transient( 'update_plugins' );
		sv_access_back_with_notice( 'update_found' );
	}

	sv_access_back_with_notice( 'update_current' );
}
add_action( 'admin_post_sv_access_check', 'sv_access_admin_check_updates' );

/**
 * Avisos desta tela, a partir do código na URL.
 *
 * @param string $notice Código.
 * @return void
 */
function sv_access_render_page_notices( $notice ) {
	$erro = get_transient( 'sv_access_update_error' );

	if ( $erro ) {
		delete_transient( 'sv_access_update_error' );
	}

	$avisos = array(
		'update_found'   => array( 'ok', __( 'Nova versão encontrada. Atualize seu Plugin!', 'savitri-access' ) ),
		'update_current' => array( 'ok', __( 'Você está na versão mais recente publicada.', 'savitri-access' ) ),
		'update_error'   => array( 'error', $erro ? (string) $erro : __( 'Não foi possível consultar o GitHub.', 'savitri-access' ) ),
	);

	if ( isset( $avisos[ $notice ] ) ) {
		sv_access_render_alert( $avisos[ $notice ][0], $avisos[ $notice ][1] );
	}
}
