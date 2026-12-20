<?php
/**
 * Tela do Savitri Access: escolher um papel ou usuário e marcar o que ele vê.
 *
 * Mesma linguagem visual do painel do Savitri Bridge, escopada em .sv-app.
 *
 * @package savitri-access
 */

defined( 'ABSPATH' ) || exit;

/**
 * Menu no wp-admin.
 *
 * @return void
 */
function sv_access_menu() {
	$parent = sv_access_parent_slug();

	// O "Savitri" é registrado por este plugin se nenhum outro fez antes.
	sv_access_register_parent();

	add_submenu_page(
		$parent,
		__( 'Savitri Access', 'savitri-access' ),
		__( 'Access', 'savitri-access' ),
		'manage_options',
		'sv-access',
		'sv_access_render'
	);
}
add_action( 'admin_menu', 'sv_access_menu' );

/**
 * Slug do menu pai, compartilhado com Leads e Bridge.
 *
 * @return string
 */
function sv_access_parent_slug() {
	return 'savitri';
}

/**
 * Registra o menu pai se ainda não existe.
 *
 * @return void
 */
function sv_access_register_parent() {
	$slug = sv_access_parent_slug();

	if ( ! empty( $GLOBALS['sv_savitri_parent'] ) ) {
		return;
	}

	global $menu;

	if ( is_array( $menu ) ) {
		foreach ( $menu as $item ) {
			if ( isset( $item[2] ) && $slug === (string) $item[2] ) {
				$GLOBALS['sv_savitri_parent'] = true;

				return;
			}
		}
	}

	// 'read': é um atalho; a limpeza em sv_access_order_parent_menu() tira o
	// pai de quem não alcança nenhuma das telas.
	// O ícone é a logo da Savitri, não um dashicon: o CSS de
	// sv_access_menu_icon_css() a pinta com a cor do item e no tamanho dos
	// outros ícones. A URL também serve de reserva se a máscara não pintar.
	add_menu_page(
		__( 'Savitri', 'savitri-access' ),
		__( 'Savitri', 'savitri-access' ),
		'read',
		$slug,
		'sv_access_render',
		SV_ACCESS_URL . 'assets/img/savitri.svg',
		58
	);

	$GLOBALS['sv_savitri_parent'] = true;
}

/**
 * Tira o item duplicado do pai e fixa a ordem Leads → Access → Bridge.
 *
 * @return void
 */
function sv_access_order_parent_menu() {
	global $submenu;

	$parent = sv_access_parent_slug();

	if ( empty( $submenu[ $parent ] ) || ! is_array( $submenu[ $parent ] ) ) {
		return;
	}

	foreach ( $submenu[ $parent ] as $pos => $item ) {
		if ( isset( $item[2] ) && $parent === (string) $item[2] ) {
			unset( $submenu[ $parent ][ $pos ] );
		}
	}

	$order = array( 'sv-leads', 'sv-access', 'sv-bridge' );

	usort(
		$submenu[ $parent ],
		static function ( $a, $b ) use ( $order ) {
			$ia = array_search( (string) ( $a[2] ?? '' ), $order, true );
			$ib = array_search( (string) ( $b[2] ?? '' ), $order, true );

			return ( false === $ia ? 99 : $ia ) <=> ( false === $ib ? 99 : $ib );
		}
	);
}
add_action( 'admin_menu', 'sv_access_order_parent_menu', 9999 );

/**
 * Estilos.
 *
 * @param string $hook Hook da tela.
 * @return void
 */
function sv_access_assets( $hook ) {
	// Com o menu pai "Savitri" o hook passa a ser savitri_page_sv-access.
	if ( ! in_array( $hook, array( 'toplevel_page_sv-access', 'savitri_page_sv-access' ), true ) ) {
		return;
	}

	wp_enqueue_style( 'sv-access', SV_ACCESS_URL . 'assets/admin.css', array(), SV_ACCESS_VERSION );

	wp_enqueue_script( 'sv-access-notices', SV_ACCESS_URL . 'assets/notices.js', array(), SV_ACCESS_VERSION, true );
}
add_action( 'admin_enqueue_scripts', 'sv_access_assets' );

/**
 * URL da tela com parâmetros.
 *
 * @param array $args Parâmetros.
 * @return string
 */
function sv_access_url( $args = array() ) {
	return add_query_arg( array_merge( array( 'page' => 'sv-access' ), $args ), admin_url( 'admin.php' ) );
}

/**
 * Salva as escolhas do formulário.
 *
 * @return void
 */
function sv_access_handle_save() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Sem permissão.', 'savitri-access' ), 403 );
	}

	check_admin_referer( 'sv_access_save' );

	$scope  = isset( $_POST['scope'] ) ? sanitize_key( wp_unslash( $_POST['scope'] ) ) : '';
	$id     = isset( $_POST['scope_id'] ) ? sanitize_text_field( wp_unslash( $_POST['scope_id'] ) ) : '';
	$hidden = isset( $_POST['hidden'] ) ? (array) wp_unslash( $_POST['hidden'] ) : array();

	// Limpeza própria: sanitize_text_field() remove %XX e estraga slugs que
	// são URLs (Elementor, WPForms), fazendo o item voltar sem marcação.
	$hidden = array_map( 'sv_access_clean_key', $hidden );

	// Tela de destino: campo próprio (combobox), não faz parte da lista hidden[].
	$landing = isset( $_POST['sv_landing'] ) ? sv_access_clean_key( wp_unslash( $_POST['sv_landing'] ) ) : '';

	$rejected = sv_access_rejected_keys( $hidden );
	$ok       = sv_access_save_scope( $scope, $id, $hidden );

	if ( $ok ) {
		sv_access_save_landing( $scope, $id, $landing );
	}

	if ( $ok && $rejected ) {
		// Guarda as chaves recusadas para explicar na volta, em vez de perder
		// a marcação sem aviso.
		set_transient(
			'sv_access_rejected_' . get_current_user_id(),
			array_slice( $rejected, 0, 6 ),
			MINUTE_IN_SECONDS * 5
		);
	}

	wp_safe_redirect(
		add_query_arg(
			'sv_msg',
			$ok ? 'saved' : 'error',
			sv_access_url( array( 'scope' => $scope, 'id' => $id ) )
		)
	);
	exit;
}
add_action( 'admin_post_sv_access_save', 'sv_access_handle_save' );

/**
 * Salva por AJAX: a tela aplica a alteração na hora, sem passar pelo botão.
 *
 * Reusa o mesmo nonce e as mesmas funções do envio normal, para as duas
 * portas não divergirem com o tempo.
 *
 * @return void
 */
function sv_access_ajax_save() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'msg' => __( 'Sem permissão.', 'savitri-access' ) ), 403 );
	}

	check_ajax_referer( 'sv_access_save' );

	$scope  = isset( $_POST['scope'] ) ? sanitize_key( wp_unslash( $_POST['scope'] ) ) : '';
	$id     = isset( $_POST['scope_id'] ) ? sanitize_text_field( wp_unslash( $_POST['scope_id'] ) ) : '';
	$hidden = isset( $_POST['hidden'] ) ? (array) wp_unslash( $_POST['hidden'] ) : array();
	$hidden = array_map( 'sv_access_clean_key', $hidden );

	$landing = isset( $_POST['sv_landing'] ) ? sv_access_clean_key( wp_unslash( $_POST['sv_landing'] ) ) : '';

	if ( ! sv_access_save_scope( $scope, $id, $hidden ) ) {
		wp_send_json_error( array( 'msg' => __( 'Não foi possível salvar.', 'savitri-access' ) ) );
	}

	sv_access_save_landing( $scope, $id, $landing );

	wp_send_json_success( array( 'ocultos' => count( sv_access_scope_hidden( $scope, $id ) ) ) );
}
add_action( 'wp_ajax_sv_access_ajax', 'sv_access_ajax_save' );

/**
 * Lista de usuários restringíveis.
 *
 * @return array<int,array{id:int,name:string,login:string,roles:string}>
 */
function sv_access_user_list() {
	$out   = array();
	$users = get_users(
		array(
			'number'  => 200,
			'orderby' => 'display_name',
			'fields'  => array( 'ID', 'display_name', 'user_login' ),
		)
	);

	foreach ( $users as $user ) {
		$wp_user = get_userdata( $user->ID );

		if ( ! $wp_user ) {
			continue;
		}

		$names = array();

		foreach ( (array) $wp_user->roles as $role ) {
			$names[] = sv_access_roles()[ $role ] ?? $role;
		}

		$out[] = array(
			'id'    => (int) $user->ID,
			'name'  => (string) $user->display_name,
			'login' => (string) $user->user_login,
			'roles' => implode( ', ', $names ),
		);
	}

	return $out;
}

/**
 * Escopo selecionado na tela.
 *
 * @return array{scope:string,id:string,label:string}
 */
function sv_access_current_scope() {
	$scope = isset( $_GET['scope'] ) ? sanitize_key( wp_unslash( $_GET['scope'] ) ) : 'role';
	$id    = isset( $_GET['id'] ) ? sanitize_text_field( wp_unslash( $_GET['id'] ) ) : '';

	if ( ! in_array( $scope, array( 'role', 'user' ), true ) ) {
		$scope = 'role';
	}

	if ( 'role' === $scope ) {
		$roles = sv_access_roles();

		if ( ! isset( $roles[ $id ] ) ) {
			$id = array_key_first( $roles );
		}

		return array(
			'scope' => 'role',
			'id'    => (string) $id,
			'label' => (string) ( $roles[ $id ] ?? '' ),
		);
	}

	$id = (string) absint( $id );
	$u  = $id ? get_userdata( (int) $id ) : false;

	if ( ! $u ) {
		$list = sv_access_user_list();
		$id   = $list ? (string) $list[0]['id'] : '';
	}

	return array(
		'scope' => 'user',
		'id'    => (string) $id,
		'label' => (string) ( $id ? get_userdata( (int) $id )->display_name : '' ),
	);
}

/**
 * Recursos ocultos do escopo atual.
 *
 * @param string $scope Escopo.
 * @param string $id    Identificador.
 * @return array<string,int>
 */
function sv_access_scope_hidden( $scope, $id ) {
	$rules = sv_access_get_rules();

	if ( 'role' === $scope ) {
		return isset( $rules['roles'][ $id ] ) ? (array) $rules['roles'][ $id ] : array();
	}

	return isset( $rules['users'][ (int) $id ] ) ? (array) $rules['users'][ (int) $id ] : array();
}

/**
 * Desenha a tela.
 *
 * @return void
 */
function sv_access_render() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$current  = sv_access_current_scope();
	$hidden   = sv_access_scope_hidden( $current['scope'], $current['id'] );

	// Herdado do papel: numa regra de usuário, aparece marcado e travado, para
	// ninguém achar que a marcação "sumiu" ao salvar.
	$inherited = array();

	if ( 'user' === $current['scope'] && $current['id'] ) {
		$u = get_userdata( (int) $current['id'] );

		if ( $u ) {
			$rules = sv_access_get_rules();

			foreach ( (array) $u->roles as $role ) {
				foreach ( array_keys( (array) ( $rules['roles'][ $role ] ?? array() ) ) as $rk ) {
					$inherited[ $rk ] = 1;
				}
			}

			// Pai oculto pelo papel esconde os submenus dele no menu do usuário,
			// então eles aparecem como herdados também — senão a tela mentiria.
			$inherited = sv_access_expand_parents( $inherited );
		}
	}
	// O que o escopo não pode acessar nem aparece como opção: marcar como
	// oculto um menu que ele já não vê não muda nada, e só confunde.
	$inacessivel = $current['id'] ? sv_access_inaccessible_keys( $current['scope'], $current['id'] ) : array();

	$grouped = sv_access_registry_grouped();

	if ( $inacessivel ) {
		foreach ( array( 'menus', 'dashboard', 'chrome' ) as $grp ) {
			foreach ( array_keys( (array) ( $grouped[ $grp ] ?? array() ) ) as $gk ) {
				if ( isset( $inacessivel[ $gk ] ) ) {
					unset( $grouped[ $grp ][ $gk ] );
					continue;
				}

				// Submenus do item: tira os que ele não alcança.
				if ( ! empty( $grouped[ $grp ][ $gk ]['subs'] ) ) {
					foreach ( array_keys( (array) $grouped[ $grp ][ $gk ]['subs'] ) as $sk ) {
						if ( isset( $inacessivel[ $sk ] ) ) {
							unset( $grouped[ $grp ][ $gk ]['subs'][ $sk ] );
						}
					}
				}
			}

			// Grupo que ficou vazio não vira card vazio.
			if ( empty( $grouped[ $grp ] ) ) {
				unset( $grouped[ $grp ] );
			}
		}
	}

	// Contagem visível: só o que a tela realmente mostra.
	$total = count( sv_access_registry() ) - count( $inacessivel );

	$ocultos = 0;

	foreach ( array_keys( $hidden ) as $hk ) {
		if ( ! isset( $inacessivel[ $hk ] ) ) {
			++$ocultos;
		}
	}

	$herdados = 0;

	foreach ( array_keys( $inherited ) as $ik ) {
		if ( ! isset( $inacessivel[ $ik ] ) ) {
			++$herdados;
		}
	}
	$msg      = isset( $_GET['sv_msg'] ) ? sanitize_key( wp_unslash( $_GET['sv_msg'] ) ) : '';
	$roles    = sv_access_roles();
	$usuarios = sv_access_user_list();

	// Os menus só aparecem depois de "Abrir": a tela abre limpa, só com a
	// escolha de quem ajustar, em vez de despejar 80 recursos de um papel
	// que talvez nem seja o que ele queria ver.
	$aberto = ! empty( $_GET['open'] );
	?>
	<div class="wrap sv-app">

		<header class="sv-hero">
			<div class="sv-hero__text">
				<p class="sv-hero__eyebrow"><?php esc_html_e( 'Savitri Access', 'savitri-access' ); ?></p>
				<h1><?php esc_html_e( 'Permissões do painel', 'savitri-access' ); ?></h1>
				<p><?php esc_html_e( 'Escolha o que cada papel ou pessoa enxerga no admin. O que ficar de fora também deixa de abrir pela URL.', 'savitri-access' ); ?></p>
			</div>
			<div class="sv-hero__meta">
				<span class="sv-pill <?php echo $ocultos > 0 ? 'sv-pill--pending' : 'sv-pill--current'; ?>" id="sv-pill-hidden" data-count="<?php echo esc_attr( (string) $ocultos ); ?>">
					<span class="sv-pill__dot"></span>
					<span id="sv-pill-hidden-text"><?php
						printf(
							/* translators: %s: quantidade de itens ocultos */
							esc_html( _n( '%s item oculto', '%s itens ocultos', $ocultos, 'savitri-access' ) ),
							esc_html( number_format_i18n( $ocultos ) )
						);
					?></span>
				</span>
				<span class="sv-pill">
					<span class="sv-pill__dot"></span>
					<?php
					printf(
						/* translators: %s: total de recursos */
						esc_html( _n( '%s recurso', '%s recursos', $total, 'savitri-access' ) ),
						esc_html( number_format_i18n( $total ) )
					);
					?>
				</span>
				<?php sv_access_render_version_pill(); ?>
			</div>
		</header>

		<?php sv_access_render_captured_notices(); ?>
		<?php sv_access_render_page_notices( isset( $_GET['sv_access_notice'] ) ? sanitize_key( wp_unslash( $_GET['sv_access_notice'] ) ) : '' ); ?>

		<?php if ( 'saved' === $msg ) : ?>
			<div class="sv-alert sv-alert--ok"><span class="sv-alert__body"><?php esc_html_e( 'Permissões atualizadas.', 'savitri-access' ); ?></span></div>
		<?php elseif ( 'error' === $msg ) : ?>
			<div class="sv-alert sv-alert--error"><span class="sv-alert__body"><?php esc_html_e( 'Não foi possível salvar. Confira o papel ou usuário escolhido.', 'savitri-access' ); ?></span></div>
		<?php endif; ?>

		<?php $sv_rejected = get_transient( 'sv_access_rejected_' . get_current_user_id() ); ?>
		<?php if ( $sv_rejected ) : ?>
			<?php delete_transient( 'sv_access_rejected_' . get_current_user_id() ); ?>
			<div class="sv-alert sv-alert--warn">
				<span class="sv-alert__body">
					<strong><?php esc_html_e( 'Alguns itens não puderam ser salvos:', 'savitri-access' ); ?></strong>
					<code><?php echo esc_html( implode( ', ', (array) $sv_rejected ) ); ?></code>
					<?php esc_html_e( 'Isso normalmente acontece com um menu criado por um plugin desativado. Salve de novo depois de recarregar a tela.', 'savitri-access' ); ?>
				</span>
			</div>
		<?php endif; ?>

		<div class="sv-grid">
			<div>
				<section class="sv-card">
					<div class="sv-card__head">
						<div>
							<h2 class="sv-card__title"><?php esc_html_e( 'Quem você quer ajustar?', 'savitri-access' ); ?></h2>
							<p class="sv-card__hint"><?php esc_html_e( 'Uma regra de papel vale para todo mundo naquele papel. Uma regra de usuário soma restrições à do papel.', 'savitri-access' ); ?></p>
						</div>
					</div>
					<div class="sv-card__body">
						<form method="get" class="sv-picker">
							<input type="hidden" name="page" value="sv-access">
							<input type="hidden" name="open" value="1">

							<label class="sv-picker__field">
								<span><?php esc_html_e( 'Tipo', 'savitri-access' ); ?></span>
								<select name="scope" id="sv-scope">
									<option value="role" <?php selected( $current['scope'], 'role' ); ?>><?php esc_html_e( 'Papel', 'savitri-access' ); ?></option>
									<option value="user" <?php selected( $current['scope'], 'user' ); ?>><?php esc_html_e( 'Usuário', 'savitri-access' ); ?></option>
								</select>
							</label>

							<?php if ( 'user' === $current['scope'] ) : ?>
								<label class="sv-picker__field sv-picker__field--wide">
									<span><?php esc_html_e( 'Usuário', 'savitri-access' ); ?></span>
									<select name="id">
										<?php if ( ! $usuarios ) : ?>
											<option value=""><?php esc_html_e( 'Nenhum usuário restringível', 'savitri-access' ); ?></option>
										<?php endif; ?>
										<?php foreach ( $usuarios as $u ) : ?>
											<option value="<?php echo esc_attr( (string) $u['id'] ); ?>" <?php selected( $current['id'], (string) $u['id'] ); ?>>
												<?php echo esc_html( $u['name'] . ' (' . $u['login'] . ') — ' . $u['roles'] ); ?>
											</option>
										<?php endforeach; ?>
									</select>
								</label>
							<?php else : ?>
								<label class="sv-picker__field sv-picker__field--wide">
									<span><?php esc_html_e( 'Papel', 'savitri-access' ); ?></span>
									<select name="id">
										<?php foreach ( $roles as $key => $label ) : ?>
											<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $current['id'], (string) $key ); ?>>
												<?php echo esc_html( $label ); ?>
											</option>
										<?php endforeach; ?>
									</select>
								</label>
							<?php endif; ?>

							<button type="submit" class="button"><?php esc_html_e( 'Abrir', 'savitri-access' ); ?></button>
						</form>
					</div>
				</section>

				<?php if ( ! $aberto ) : ?>
					<section class="sv-card sv-empty-open">
						<div class="sv-card__body">
							<p class="sv-empty-open__title"><?php esc_html_e( 'Escolha o tipo e o responsável e clique em "Abrir".', 'savitri-access' ); ?></p>
							<p class="sv-empty-open__hint"><?php esc_html_e( 'Os menus, os ajustes do painel e os botões da barra aparecem aqui depois disso — só os que se aplicam a quem você escolheu.', 'savitri-access' ); ?></p>
						</div>
					</section>
				<?php else : ?>
				<form method="post" data-sv-autosave action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="sv_access_save">
					<input type="hidden" name="scope" value="<?php echo esc_attr( $current['scope'] ); ?>">
					<input type="hidden" name="scope_id" value="<?php echo esc_attr( $current['id'] ); ?>">
					<?php wp_nonce_field( 'sv_access_save' ); ?>

					<section class="sv-card">
						<div class="sv-card__head">
							<div>
								<h2 class="sv-card__title"><?php esc_html_e( 'Menus do painel', 'savitri-access' ); ?></h2>
								<p class="sv-card__hint"><?php esc_html_e( 'Marque o que deve ficar oculto. O que estiver marcado desaparece do menu e também não abre pela URL.', 'savitri-access' ); ?></p>
								<?php if ( $current['id'] && get_userdata( (int) $current['id'] ) && user_can( get_userdata( (int) $current['id'] ), 'manage_options' ) ) : ?>
						<p class="sv-card__hint sv-card__hint--note">
							<?php esc_html_e( 'Este usuário é administrador: pode esconder tudo, menos o próprio Savitri Access — que fica sempre visível para não travar o caminho de volta.', 'savitri-access' ); ?>
						</p>
					<?php endif; ?>

					<?php if ( 'user' === $current['scope'] && $herdados > 0 ) : ?>
									<p class="sv-card__hint sv-card__hint--note">
										<?php
										printf(
											/* translators: %s: quantidade de itens herdados */
											esc_html( _n( '%s item já vem oculto pelo papel deste usuário — aparece marcado e não pode ser liberado aqui.', '%s itens já vêm ocultos pelo papel deste usuário — aparecem marcados e não podem ser liberados aqui.', $herdados, 'savitri-access' ) ),
											esc_html( number_format_i18n( $herdados ) )
										);
										?>
									</p>
								<?php endif; ?>
							</div>
							<div class="sv-card__tools">
								<button type="button" class="button sv-btn--xs sv-toggle" data-target="sv-menus" data-state="show"><?php esc_html_e( 'Mostrar tudo', 'savitri-access' ); ?></button>
								<button type="button" class="button sv-btn--xs sv-toggle" data-target="sv-menus" data-state="hide"><?php esc_html_e( 'Ocultar tudo', 'savitri-access' ); ?></button>
							</div>
						</div>
						<div class="sv-card__body">
							<ul class="sv-tree" id="sv-menus">
								<?php foreach ( ( $grouped['menus'] ?? array() ) as $key => $item ) : ?>
									<li class="sv-tree__node" data-parent-key="<?php echo esc_attr( $key ); ?>">
										<label class="sv-check<?php echo isset( $inherited[ $key ] ) ? ' is-locked' : ''; ?>">
											<input type="checkbox" name="hidden[]" value="<?php echo esc_attr( $key ); ?>"<?php echo ! empty( $item['subs'] ) ? ' data-has-subs="1"' : ''; ?> <?php checked( isset( $hidden[ $key ] ) || isset( $inherited[ $key ] ) ); ?> <?php echo isset( $inherited[ $key ] ) ? 'data-inherited="1" disabled' : ''; ?>>
											<span class="sv-check__box" aria-hidden="true"></span>
											<span class="sv-check__text">
												<strong><?php echo esc_html( (string) $item['label'] ); ?></strong>
												<code><?php echo esc_html( (string) $item['menu'] ); ?></code>
												<?php if ( isset( $inherited[ $key ] ) ) : ?>
													<em class="sv-check__from"><?php esc_html_e( 'Oculto pelo papel', 'savitri-access' ); ?></em>
												<?php endif; ?>
											</span>
										</label>

										<?php if ( ! empty( $item['subs'] ) ) : ?>
											<ul class="sv-tree__subs" data-subs-of="<?php echo esc_attr( $key ); ?>">
												<?php foreach ( $item['subs'] as $skey => $sub ) : ?>
													<li>
														<label class="sv-check sv-check--sub<?php echo isset( $inherited[ $skey ] ) ? ' is-locked' : ''; ?>">
															<input type="checkbox" name="hidden[]" value="<?php echo esc_attr( $skey ); ?>" <?php checked( isset( $hidden[ $skey ] ) || isset( $inherited[ $skey ] ) ); ?> <?php echo isset( $inherited[ $skey ] ) ? 'data-inherited="1" disabled' : ''; ?>>
															<span class="sv-check__box" aria-hidden="true"></span>
															<span class="sv-check__text">
																<?php echo esc_html( (string) $sub['label'] ); ?>
																<?php if ( isset( $inherited[ $skey ] ) ) : ?>
																	<em class="sv-check__from"><?php esc_html_e( 'Oculto pelo papel', 'savitri-access' ); ?></em>
																<?php endif; ?>
															</span>
														</label>
													</li>
												<?php endforeach; ?>
											</ul>
										<?php endif; ?>
									</li>
								<?php endforeach; ?>
							</ul>
						</div>
					</section>

					<section class="sv-card">
						<div class="sv-card__head">
							<div>
								<h2 class="sv-card__title"><?php esc_html_e( 'Painel e barra', 'savitri-access' ); ?></h2>
								<p class="sv-card__hint"><?php esc_html_e( 'Ajustes que não são menus.', 'savitri-access' ); ?></p>
							</div>
						</div>
						<div class="sv-card__body">
							<?php
							$sv_landing = sv_access_landing_key( $current['scope'], $current['id'] );
							$sv_menus   = sv_access_landing_options( $current['scope'], $current['id'], $hidden );
							?>

							<div class="sv-field sv-field--select">
								<label for="sv-landing">
									<strong><?php esc_html_e( 'Ao entrar no painel, abrir', 'savitri-access' ); ?></strong>
								</label>
								<select name="sv_landing" id="sv-landing">
									<option value="" <?php selected( $sv_landing, '' ); ?>>
										<?php esc_html_e( 'Automático (o primeiro menu que ele enxerga)', 'savitri-access' ); ?>
									</option>
									<?php foreach ( $sv_menus as $sv_key => $sv_label ) : ?>
										<option value="<?php echo esc_attr( $sv_key ); ?>" <?php selected( $sv_landing, $sv_key ); ?>>
											<?php echo esc_html( $sv_label ); ?>
										</option>
									<?php endforeach; ?>
								</select>
								<p class="sv-field__hint">
									<?php esc_html_e( 'Só vale quando o Painel inicial está oculto para este escopo. A lista mostra apenas as telas que ficam visíveis para quem você está configurando agora — marque as ocultações, salve e volte aqui para escolher entre as restantes.', 'savitri-access' ); ?>
								</p>
							</div>

							<ul class="sv-tree">
								<?php foreach ( ( $grouped['dashboard'] ?? array() ) as $key => $item ) : ?>
									<li class="sv-tree__node" data-parent-key="<?php echo esc_attr( $key ); ?>">
										<label class="sv-check">
											<input type="checkbox" name="hidden[]" value="<?php echo esc_attr( $key ); ?>" <?php checked( isset( $hidden[ $key ] ) ); ?>>
											<span class="sv-check__box" aria-hidden="true"></span>
											<span class="sv-check__text">
												<strong><?php echo esc_html( (string) $item['label'] ); ?></strong>
												<em><?php echo esc_html( (string) ( $item['note'] ?? '' ) ); ?></em>
											</span>
										</label>
									</li>
								<?php endforeach; ?>

								<?php foreach ( ( $grouped['chrome'] ?? array() ) as $key => $item ) : ?>
									<li class="sv-tree__node" data-parent-key="<?php echo esc_attr( $key ); ?>">
										<label class="sv-check">
											<input type="checkbox" name="hidden[]" value="<?php echo esc_attr( $key ); ?>" <?php checked( isset( $hidden[ $key ] ) ); ?>>
											<span class="sv-check__box" aria-hidden="true"></span>
											<span class="sv-check__text">
												<strong><?php echo esc_html( (string) $item['label'] ); ?></strong>
												<em><?php echo esc_html( (string) ( $item['note'] ?? '' ) ); ?></em>
											</span>
										</label>
									</li>
								<?php endforeach; ?>
							</ul>
						</div>
					</section>

					<?php
					$bar_items = sv_access_admin_bar_items();
					$bar_off   = isset( $hidden['sv-access:admin-bar'] );
					?>

					<section class="sv-card">
						<div class="sv-card__head">
							<div>
								<h2 class="sv-card__title"><?php esc_html_e( 'Botões da barra do topo', 'savitri-access' ); ?></h2>
								<p class="sv-card__hint">
									<?php esc_html_e( 'A barra que aparece no topo do painel (e no site, para quem está logado). Marque o que deve desaparecer dela.', 'savitri-access' ); ?>
								</p>
							</div>
						</div>
						<div class="sv-card__body">
							<?php if ( $bar_off ) : ?>
								<p class="sv-card__hint sv-card__hint--note">
									<?php esc_html_e( 'A barra inteira já está oculta para este escopo — os botões abaixo não têm efeito enquanto isso.', 'savitri-access' ); ?>
								</p>
							<?php endif; ?>

							<ul class="sv-tree sv-tree--bar">
								<?php foreach ( $bar_items as $bar_id => $bar_label ) : ?>
									<?php $bar_key = sv_access_admin_bar_key( $bar_id ); ?>
									<li class="sv-tree__node">
										<label class="sv-check<?php echo isset( $inherited[ $bar_key ] ) ? ' is-locked' : ''; ?>">
											<input type="checkbox" name="hidden[]" value="<?php echo esc_attr( $bar_key ); ?>" <?php checked( isset( $hidden[ $bar_key ] ) || isset( $inherited[ $bar_key ] ) ); ?> <?php echo isset( $inherited[ $bar_key ] ) ? 'data-inherited="1" disabled' : ''; ?>>
											<span class="sv-check__box" aria-hidden="true"></span>
											<span class="sv-check__text">
												<strong><?php echo esc_html( (string) $bar_label ); ?></strong>
												<code><?php echo esc_html( (string) $bar_id ); ?></code>
												<?php if ( isset( $inherited[ $bar_key ] ) ) : ?>
													<em class="sv-check__from"><?php esc_html_e( 'Oculto pelo papel', 'savitri-access' ); ?></em>
												<?php endif; ?>
											</span>
										</label>
									</li>
								<?php endforeach; ?>
							</ul>
						</div>
					</section>

					<p class="sv-submit">
						<button type="submit" class="button button-primary">
							<?php esc_html_e( 'Salvar agora', 'savitri-access' ); ?>
						</button>
						<span class="sv-saved" id="sv-saved" role="status" aria-live="polite"><?php esc_html_e( 'Cada alteração já é aplicada sozinha.', 'savitri-access' ); ?></span>
						<span class="sv-submit__hint">
							<?php
							printf(
								/* translators: %s: nome do papel ou usuário */
								esc_html__( 'Aplicado a: %s', 'savitri-access' ),
								esc_html( $current['label'] )
							);
							?>
						</span>
					</p>
				</form>
				<?php endif; ?>
			</div>

			<aside class="sv-side">
				<section class="sv-card">
					<div class="sv-card__head">
						<h2 class="sv-card__title"><?php esc_html_e( 'Como funciona', 'savitri-access' ); ?></h2>
					</div>
					<div class="sv-card__body">
						<ul class="sv-steps">
							<li><?php esc_html_e( 'O que você marca como oculto some do menu do usuário.', 'savitri-access' ); ?></li>
							<li><?php esc_html_e( 'Se ele digitar o endereço da tela, recebe "área não disponível".', 'savitri-access' ); ?></li>
							<li><?php esc_html_e( 'A regra de usuário soma restrições à regra do papel.', 'savitri-access' ); ?></li>
							<li><?php esc_html_e( 'Administradores nunca são restringidos.', 'savitri-access' ); ?></li>
						</ul>
					</div>
				</section>

				<section class="sv-card">
					<div class="sv-card__head">
						<h2 class="sv-card__title"><?php esc_html_e( 'Proteções', 'savitri-access' ); ?></h2>
					</div>
					<div class="sv-card__body">
						<ul class="sv-checks">
							<li><?php esc_html_e( 'Não deixa o usuário sem nenhum menu', 'savitri-access' ); ?></li>
							<li><?php esc_html_e( 'Administrador sempre com acesso total', 'savitri-access' ); ?></li>
							<li><?php esc_html_e( 'Nonce e permissão em cada alteração', 'savitri-access' ); ?></li>
							<li><?php esc_html_e( 'Regras por chave estável, não por posição', 'savitri-access' ); ?></li>
						</ul>
					</div>
				</section>

				<section class="sv-card">
					<div class="sv-card__head">
						<h2 class="sv-card__title"><?php esc_html_e( 'Resumo', 'savitri-access' ); ?></h2>
					</div>
					<div class="sv-card__body">
						<dl class="sv-info">
							<div class="sv-info__row">
								<dt><?php esc_html_e( 'Escopo', 'savitri-access' ); ?></dt>
								<dd><?php echo esc_html( 'role' === $current['scope'] ? __( 'Papel', 'savitri-access' ) : __( 'Usuário', 'savitri-access' ) ); ?></dd>
							</div>
							<div class="sv-info__row">
								<dt><?php esc_html_e( 'Aplicado a', 'savitri-access' ); ?></dt>
								<dd><?php echo esc_html( $current['label'] ); ?></dd>
							</div>
							<div class="sv-info__row">
								<dt><?php esc_html_e( 'Ocultos neste escopo', 'savitri-access' ); ?></dt>
								<dd><span id="sv-sum-hidden"><?php echo esc_html( number_format_i18n( $ocultos ) ); ?></span> <?php esc_html_e( 'de', 'savitri-access' ); ?> <?php echo esc_html( number_format_i18n( $total ) ); ?></dd>
							</div>
							<?php if ( 'user' === $current['scope'] ) : ?>
								<div class="sv-info__row">
									<dt><?php esc_html_e( 'Vindos do papel', 'savitri-access' ); ?></dt>
									<dd><?php echo esc_html( number_format_i18n( $herdados ) ); ?></dd>
								</div>
							<?php endif; ?>
						</dl>
					</div>
				</section>
			</aside>
		</div>
	</div>

	<script>
	(function () {
		/**
		 * Marca/desmarca o item pai e todos os submenus dele.
		 *
		 * Sem isso, esconder "Configurações" deixaria os submenus para trás,
		 * e o usuário veria metade do menu.
		 */
		function cascadeFrom(input) {
			var node = input.closest('.sv-tree__node');
			if (!node) { return; }

			var key = node.dataset.parentKey;
			if (!key) { return; }

			var subs = node.querySelector('[data-subs-of="' + key + '"]');
			if (!subs) { return; }

			var state = input.checked;

			subs.querySelectorAll('input[type="checkbox"]').forEach(function (sub) {
				// Herdado do papel fica como está: quem manda nele é o papel.
				if (sub.disabled || sub.dataset.inherited) { return; }
				sub.checked = state;
			});
		}

		/**
		 * Quando todos os filhos ficam marcados, o pai também fica;
		 * quando algum é desmarcado, o pai deixa de estar marcado.
		 */
		function reflectChildren(input) {
			var subs = input.closest('[data-subs-of]');
			if (!subs) { return; }

			var node = subs.closest('.sv-tree__node');
			var parent = node ? node.querySelector(':scope > .sv-check > input[type="checkbox"]') : null;

			if (!parent || parent.disabled || parent.dataset.inherited) { return; }

			var boxes = [].slice.call(subs.querySelectorAll('input[type="checkbox"]')).filter(function (c) {
				return !c.disabled && !c.dataset.inherited;
			});

			if (!boxes.length) { return; }

			parent.checked = boxes.every(function (c) { return c.checked; });
		}

		/**
		 * Mantém a pill do topo e o resumo iguais ao que está marcado na tela.
		 */
		function refreshCount() {
			var marked = [].slice.call(document.querySelectorAll('.sv-tree input[name="hidden[]"]')).filter(function (c) {
				return c.checked;
			}).length;

			var pill = document.getElementById('sv-pill-hidden');
			var text = document.getElementById('sv-pill-hidden-text');
			var sum  = document.getElementById('sv-sum-hidden');

			if (text) {
				text.textContent = 1 === marked
					? '1 item oculto'
					: marked + ' itens ocultos';
			}

			if (sum) {
				sum.textContent = marked;
			}

			if (pill) {
				pill.dataset.count = marked;
				pill.classList.toggle('sv-pill--pending', marked > 0);
				pill.classList.toggle('sv-pill--current', 0 === marked);
			}
		}

		document.querySelectorAll('.sv-tree input[type="checkbox"]').forEach(function (input) {
			input.addEventListener('change', function () {
				if (input.dataset.hasSubs) {
					cascadeFrom(input);
				} else {
					reflectChildren(input);
				}

				refreshCount();
			});
		});

		refreshCount();

		/* ---------- salvamento automático ---------- */

		var form = document.querySelector('form[data-sv-autosave]');
		var aviso = document.getElementById('sv-saved');
		var timer = null;
		var enviando = false;
		var pendente = false;

		function mostra(classe, texto) {
			if (!aviso) { return; }
			aviso.className = 'sv-saved ' + (classe ? 'is-' + classe : '');
			aviso.textContent = texto;
		}

		function enviar() {
			if (!form) { return; }

			if (enviando) { pendente = true; return; }

			enviando = true;
			mostra('', 'Aplicando…');

			var dados = new FormData(form);
			dados.append('action', 'sv_access_ajax');

			fetch(window.ajaxurl, {
				method: 'POST',
				credentials: 'same-origin',
				body: dados
			})
				.then(function (r) { return r.json(); })
				.then(function (r) {
					enviando = false;

					if (r && r.success) {
						mostra('ok', 'Aplicado agora.');
						setTimeout(function () {
							if (!pendente) { mostra('', 'Cada alteração já é aplicada sozinha.'); }
						}, 2500);
					} else {
						mostra('erro', (r && r.data && r.data.msg) || 'Não foi possível aplicar.');
					}

					if (pendente) { pendente = false; enviar(); }
				})
				.catch(function () {
					enviando = false;
					mostra('erro', 'Sem conexão: a alteração não foi aplicada. Salve de novo.');
				});
		}

		function agenda() {
			clearTimeout(timer);
			timer = setTimeout(enviar, 400);
		}

		if (form) {
			form.addEventListener('change', function (ev) {
				var alvo = ev.target;

				// O botão de envio não conta como alteração.
				if (alvo.type === 'submit' || alvo.tagName === 'BUTTON') { return; }

				agenda();
			});

			// O envio normal continua existindo como escape: se o AJAX
			// falhar, o botão "Salvar agora" grava do jeito antigo.
			form.addEventListener('submit', function () {
				enviando = false;
			});
		}

		document.querySelectorAll('.sv-toggle').forEach(function (btn) {
			btn.addEventListener('click', function () {
				var box = document.getElementById(btn.dataset.target);
				if (!box) { return; }

				// Caixa marcada = recurso oculto: "Mostrar tudo" desmarca, "Ocultar tudo" marca.
				var hide = 'hide' === btn.dataset.state;

				box.querySelectorAll('input[type="checkbox"]').forEach(function (input) {
					// Herdado do papel: permanece marcado, não é alterado aqui.
					if (!input.disabled && !input.dataset.inherited) { input.checked = hide; }
				});

				refreshCount();

				// "Mostrar tudo" e "Ocultar tudo" mudam a regra inteira:
				// aplicar na hora, senão a tela mente até alguém salvar.
				if (form) { agenda(); }
			});
		});
	})();
	</script>
	<?php
}
