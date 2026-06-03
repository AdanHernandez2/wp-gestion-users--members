<?php

/**
 * Plugin Name:  Gestión de Usuarios Miembros
 * Description:  Facilita la administración y el registro manual de usuarios desde el panel de control de WordPress, integrándose directamente con el plugin "Ultimate Member".
 * Version:      1.4.0
 * Author:       Taxi en Alicante
 * License:      GPL-2.0+
 * Text Domain:  wp-gestion-users-members
 * Domain Path:  /languages
 *
 * @package GestionUsuariosMiembros
 */

// Bloqueo de acceso directo al archivo.
defined('ABSPATH') || exit;

/**
 * =============================================================================
 * CLASE PRINCIPAL DEL PLUGIN
 * =============================================================================
 */
class GUM_Plugin
{

	/**
	 * Slug del plugin usado como prefijo.
	 *
	 * @var string
	 */
	private $slug = 'gum';

	/**
	 * -------------------------------------------------------------------------
	 * VALORES POR DEFECTO MODIFICABLES
	 * -------------------------------------------------------------------------
	 * Cambia estos valores si en el futuro necesitas otro rol o estado distinto
	 * para los usuarios creados manualmente.
	 * -------------------------------------------------------------------------
	 */

	/**
	 * Rol por defecto asignado a los nuevos usuarios creados desde el plugin.
	 *
	 * @var string
	 */
	private $rol_por_defecto = 'subscriber';

	/**
	 * Estado por defecto (Ultimate Member) asignado a los nuevos usuarios.
	 *
	 * @var string
	 */
	private $estado_por_defecto = 'awaiting_admin_review';

	/**
	 * Capacidad requerida para ver las páginas del plugin.
	 *
	 * @var string
	 */
	private $capacidad_requerida = 'manage_options';

	/**
	 * Constructor: engancha los hooks de WordPress.
	 */
	public function __construct()
	{
		add_action('admin_menu', array($this, 'registrar_menu_admin'));
		add_action('admin_init', array($this, 'procesar_registro_usuario'));
		add_action('admin_init', array($this, 'procesar_editar_usuario'));
		add_action('admin_enqueue_scripts', array($this, 'encolar_assets_admin'));
		add_action('wp_ajax_gum_cambiar_estado', array($this, 'ajax_cambiar_estado'));
		add_action('wp_ajax_gum_validar_campo', array($this, 'ajax_validar_campo'));
		add_action('wp_ajax_gum_eliminar_usuario', array($this, 'ajax_eliminar_usuario'));
		add_action('wp_ajax_gum_enviar_reset', array($this, 'ajax_enviar_reset_password'));
	}

	/**
	 * Registra el menú y submenús en el panel de administración.
	 */
	public function registrar_menu_admin()
	{
		// Menú principal.
		add_menu_page(
			'Gestión de Usuarios Miembros',       // Título de la página.
			'Gestión Usuarios',                    // Texto del menú.
			$this->capacidad_requerida,            // Capacidad requerida.
			$this->slug . '-usuarios',             // Slug del menú.
			array($this, 'render_lista_usuarios'), // Callback (submenú 1 por defecto).
			'dashicons-admin-users',               // Icono.
			30                                     // Posición.
		);

		// Submenú 1: Lista de Usuarios.
		add_submenu_page(
			$this->slug . '-usuarios',
			'Lista de Usuarios',
			'Lista de Usuarios',
			$this->capacidad_requerida,
			$this->slug . '-usuarios',
			array($this, 'render_lista_usuarios')
		);

		// Submenú 2: Agregar Nuevo.
		add_submenu_page(
			$this->slug . '-usuarios',
			'Agregar Nuevo Usuario',
			'Agregar Nuevo',
			$this->capacidad_requerida,
			$this->slug . '-nuevo',
			array($this, 'render_agregar_nuevo')
		);

		// Submenú 3: Editar Usuario (oculto del menú, accesible desde el listado).
		add_submenu_page(
			null,
			'Editar Usuario',
			'Editar Usuario',
			$this->capacidad_requerida,
			$this->slug . '-editar',
			array($this, 'render_editar_usuario')
		);
	}

	/**
	 * Encola los assets JS/CSS en las páginas del plugin.
	 *
	 * @param string $hook Hook de la página actual.
	 */
	public function encolar_assets_admin($hook)
	{
		// Solo cargar en páginas del plugin.
		if (false === strpos($hook, $this->slug)) {
			return;
		}

		// CSS básico inyectado inline.
		add_action('admin_head', array($this, 'estilos_inline'));

		wp_enqueue_script(
			$this->slug . '-admin-js',
			plugin_dir_url(__FILE__) . 'assets/admin.js',
			array('jquery'),
			'1.4.0',
			true
		);

		wp_localize_script(
			$this->slug . '-admin-js',
			'gum_ajax',
			array(
				'ajax_url'      => admin_url('admin-ajax.php'),
				'nonce'         => wp_create_nonce('gum_ajax_nonce'),
				'confirm_text'  => __('¿Estás seguro de realizar esta acción?', 'wp-gestion-users-members'),
				'checking_text' => __('Verificando...', 'wp-gestion-users-members'),
			)
		);
	}

	/**
	 * Estilos CSS inline para las páginas del plugin.
	 */
	public function estilos_inline()
	{
?>
		<style>
			.gum-status-badge {
				display: inline-block;
				padding: 2px 8px;
				border-radius: 3px;
				font-size: 12px;
				font-weight: 600;
			}

			.gum-status-approved {
				background: #c6e1c6;
				color: #5b841b;
			}

			.gum-status-awaiting_admin_review,
			.gum-status-awaiting_email_confirmation {
				background: #f0e68c;
				color: #8a6d3b;
			}

			.gum-status-rejected {
				background: #ebccd1;
				color: #a94442;
			}

			.gum-status-inactive {
				background: #d9edf7;
				color: #31708f;
			}

			.gum-acciones {
				display: flex;
				gap: 5px;
			}

			.gum-filtros {
				margin: 15px 0;
				display: flex;
				gap: 10px;
				align-items: flex-end;
				flex-wrap: wrap;
			}

			.gum-filtros label {
				margin-right: 5px;
			}

			.gum-filtros .button {
				margin-left: 0;
			}

			.gum-password-wrapper {
				display: inline-flex;
				align-items: center;
			}

			.gum-toggle-password {
				margin-left: 5px;
				cursor: pointer;
				border: 1px solid #8c8f94;
				background: #f0f0f1;
				padding: 4px 10px;
				border-radius: 3px;
				font-size: 13px;
				line-height: 1.4;
			}

			.gum-toggle-password:hover {
				background: #dcdcde;
			}

			.gum-validation-msg {
				display: block;
				margin-top: 4px;
				font-size: 12px;
			}

			.gum-validation-msg.error {
				color: #d63638;
			}

			.gum-validation-msg.success {
				color: #00a32a;
			}

			.gum-validation-msg.checking {
				color: #646970;
			}

			.gum-accion-eliminar {
				color: #b32d2e !important;
				border-color: #b32d2e !important;
			}

			.gum-accion-eliminar:hover {
				color: #fff !important;
				background: #b32d2e !important;
				border-color: #b32d2e !important;
			}

			.gum-reset-msg {
				display: inline-block;
				margin-left: 10px;
				font-weight: 600;
			}

			.gum-reset-msg.success {
				color: #00a32a;
			}

			.gum-reset-msg.error {
				color: #d63638;
			}
		</style>
	<?php
	}

	// =========================================================================
	// VISTA: AGREGAR NUEVO USUARIO
	// =========================================================================

	/**
	 * Renderiza la vista "Agregar Nuevo".
	 */
	public function render_agregar_nuevo()
	{
		// Mostrar mensaje de éxito tras registro.
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		if (isset($_GET['gum_success']) && '1' === $_GET['gum_success']) {
			add_settings_error(
				'gum_messages_form',
				'gum_success',
				__('Usuario registrado correctamente.', 'wp-gestion-users-members'),
				'success'
			);
		}
		// phpcs:enable

		settings_errors('gum_messages_form');

		$form_action = add_query_arg(
			array(
				'page'   => $this->slug . '-nuevo',
				'action' => 'crear_usuario',
			),
			admin_url('admin.php')
		);
	?>
		<div class="wrap">
			<h1><?php echo esc_html(get_admin_page_title()); ?></h1>

			<form method="post" action="<?php echo esc_url($form_action); ?>" novalidate>
				<?php wp_nonce_field('gum_crear_usuario', 'gum_nonce'); ?>
				<table class="form-table" role="presentation">
					<tbody>
						<tr>
							<th scope="row">
								<label for="gum_nif"><?php esc_html_e('NIF (Nombre de usuario)', 'wp-gestion-users-members'); ?> <span class="required">*</span></label>
							</th>
							<td>
								<input type="text" name="gum_nif" id="gum_nif" class="regular-text" required maxlength="60" value="<?php echo isset($_POST['gum_nif']) ? esc_attr(sanitize_text_field(wp_unslash($_POST['gum_nif']))) : ''; ?>" />
								<p class="description"><?php esc_html_e('Se usará como nombre de usuario para iniciar sesión.', 'wp-gestion-users-members'); ?></p>
								<span class="gum-validation-msg" data-campo="nif"></span>
							</td>
						</tr>
						<tr>
							<th scope="row">
								<label for="gum_nombre"><?php esc_html_e('Nombre', 'wp-gestion-users-members'); ?> <span class="required">*</span></label>
							</th>
							<td>
								<input type="text" name="gum_nombre" id="gum_nombre" class="regular-text" required value="<?php echo isset($_POST['gum_nombre']) ? esc_attr(sanitize_text_field(wp_unslash($_POST['gum_nombre']))) : ''; ?>" />
							</td>
						</tr>
						<tr>
							<th scope="row">
								<label for="gum_apellidos"><?php esc_html_e('Apellidos', 'wp-gestion-users-members'); ?> <span class="required">*</span></label>
							</th>
							<td>
								<input type="text" name="gum_apellidos" id="gum_apellidos" class="regular-text" required value="<?php echo isset($_POST['gum_apellidos']) ? esc_attr(sanitize_text_field(wp_unslash($_POST['gum_apellidos']))) : ''; ?>" />
							</td>
						</tr>
						<tr>
							<th scope="row">
								<label for="gum_email"><?php esc_html_e('Dirección de correo electrónico', 'wp-gestion-users-members'); ?> <span class="required">*</span></label>
							</th>
							<td>
								<input type="email" name="gum_email" id="gum_email" class="regular-text" required value="<?php echo isset($_POST['gum_email']) ? esc_attr(sanitize_email(wp_unslash($_POST['gum_email']))) : ''; ?>" />
								<span class="gum-validation-msg" data-campo="email"></span>
							</td>
						</tr>
						<tr>
							<th scope="row">
								<label for="gum_password"><?php esc_html_e('Contraseña', 'wp-gestion-users-members'); ?> <span class="required">*</span></label>
							</th>
							<td>
								<div class="gum-password-wrapper">
									<input type="password" name="gum_password" id="gum_password" class="regular-text" required autocomplete="new-password" />
									<button type="button" class="gum-toggle-password" onclick="var p=document.getElementById('gum_password');var t=this;if(p.type==='password'){p.type='text';t.textContent='<?php echo esc_js(__('Ocultar', 'wp-gestion-users-members')); ?>';}else{p.type='password';t.textContent='<?php echo esc_js(__('Mostrar', 'wp-gestion-users-members')); ?>';}"><?php esc_html_e('Mostrar', 'wp-gestion-users-members'); ?></button>
								</div>
							</td>
						</tr>
						<tr>
							<th scope="row">
								<label for="gum_licencia"><?php esc_html_e('Licencia / Matrícula', 'wp-gestion-users-members'); ?></label>
							</th>
							<td>
								<input type="text" name="gum_licencia" id="gum_licencia" class="regular-text" value="<?php echo isset($_POST['gum_licencia']) ? esc_attr(sanitize_text_field(wp_unslash($_POST['gum_licencia']))) : ''; ?>" />
								<p class="description"><?php esc_html_e('Matrícula del vehículo del taxista.', 'wp-gestion-users-members'); ?></p>
								<span class="gum-validation-msg" data-campo="licencia"></span>
							</td>
						</tr>
					</tbody>
				</table>

				<p class="submit">
					<?php submit_button(__('Registrar Usuario', 'wp-gestion-users-members'), 'primary', 'gum_submit', false); ?>
				</p>
			</form>
		</div>
	<?php
	}

	/**
	 * Procesa el formulario de creación de usuario.
	 */
	public function procesar_registro_usuario()
	{
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		if (! isset($_GET['action']) || 'crear_usuario' !== $_GET['action']) {
			return;
		}
		if (! isset($_GET['page']) || $this->slug . '-nuevo' !== $_GET['page']) {
			return;
		}
		// phpcs:enable

		if (! isset($_POST['gum_submit'])) {
			return;
		}

		// Verificar nonce.
		if (! isset($_POST['gum_nonce']) || ! wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['gum_nonce'])), 'gum_crear_usuario')) {
			wp_die(esc_html__('Error de seguridad. Por favor, recarga la página e inténtalo de nuevo.', 'wp-gestion-users-members'));
		}

		// Recoger y sanitizar datos.
		$nif       = isset($_POST['gum_nif']) ? sanitize_text_field(wp_unslash($_POST['gum_nif'])) : '';
		$nombre    = isset($_POST['gum_nombre']) ? sanitize_text_field(wp_unslash($_POST['gum_nombre'])) : '';
		$apellidos = isset($_POST['gum_apellidos']) ? sanitize_text_field(wp_unslash($_POST['gum_apellidos'])) : '';
		$email     = isset($_POST['gum_email']) ? sanitize_email(wp_unslash($_POST['gum_email'])) : '';
		$password  = isset($_POST['gum_password']) ? wp_unslash($_POST['gum_password']) : ''; // No sanitizar contraseña.
		$licencia  = isset($_POST['gum_licencia']) ? sanitize_text_field(wp_unslash($_POST['gum_licencia'])) : '';

		// Validar campos obligatorios.
		$errores = array();

		if (empty($nif)) {
			$errores[] = __('El campo NIF (Nombre de usuario) es obligatorio.', 'wp-gestion-users-members');
		}
		if (empty($nombre)) {
			$errores[] = __('El campo Nombre es obligatorio.', 'wp-gestion-users-members');
		}
		if (empty($apellidos)) {
			$errores[] = __('El campo Apellidos es obligatorio.', 'wp-gestion-users-members');
		}
		if (empty($email)) {
			$errores[] = __('El campo Correo electrónico es obligatorio.', 'wp-gestion-users-members');
		} elseif (! is_email($email)) {
			$errores[] = __('La dirección de correo electrónico no es válida.', 'wp-gestion-users-members');
		}
		if (empty($password)) {
			$errores[] = __('El campo Contraseña es obligatorio.', 'wp-gestion-users-members');
		}

		// Validar unicidad: NIF (nombre de usuario) y email.
		if (! empty($nif) && username_exists($nif)) {
			$errores[] = __('El nombre de usuario (NIF) ya existe. Por favor, elige otro.', 'wp-gestion-users-members');
		}
		if (! empty($email) && email_exists($email)) {
			$errores[] = __('El correo electrónico ya está registrado.', 'wp-gestion-users-members');
		}
		if (! empty($licencia)) {
			global $wpdb;
			$existe_matricula = $wpdb->get_var($wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->usermeta} WHERE meta_key = %s AND meta_value = %s",
				'meta:licencia',
				$licencia
			));
			if (intval($existe_matricula) > 0) {
				$errores[] = __('La matrícula ingresada ya está registrada en otro usuario.', 'wp-gestion-users-members');
			}
		}

		if (! empty($errores)) {
			foreach ($errores as $error) {
				add_settings_error(
					'gum_messages_form',
					'gum_error',
					$error,
					'error'
				);
			}
			return;
		}

		// Crear usuario con wp_insert_user.
		$user_data = array(
			'user_login' => $nif,
			'user_email' => $email,
			'user_pass'  => $password,
			'first_name' => $nombre,
			'last_name'  => $apellidos,
			'role'       => $this->rol_por_defecto,
		);

		$user_id = wp_insert_user($user_data);

		if (is_wp_error($user_id)) {
			add_settings_error(
				'gum_messages_form',
				'gum_error',
				$user_id->get_error_message(),
				'error'
			);
			return;
		}

		// Guardar metadatos adicionales.
		update_user_meta($user_id, 'nif', $nif);
		update_user_meta($user_id, 'first_name', $nombre);
		update_user_meta($user_id, 'last_name', $apellidos);

		// CORRECCIÓN 1: La base de datos usa la meta_key exacta 'meta:licencia'.
		// Si cambia la nomenclatura en el futuro, modifica este string.
		update_user_meta($user_id, 'meta:licencia', $licencia);

		// Integración Ultimate Member: estado de cuenta pendiente de revisión por defecto.
		// --------------------------------------
		// Si deseas cambiar el estado por defecto, modifica la propiedad
		// $this->estado_por_defecto al inicio de esta clase.
		update_user_meta($user_id, 'account_status', $this->estado_por_defecto);

		// Enviar notificaciones por correo electrónico.
		// wp_new_user_notification() envía al admin y/o al usuario.
		wp_new_user_notification($user_id, null, 'both');

		// Si Ultimate Member está activo, enviar su email de "pendiente de revisión".
		if (function_exists('UM') && 'awaiting_admin_review' === $this->estado_por_defecto) {
			um_fetch_user($user_id);
			UM()->mail()->send(um_user('user_email'), 'pending_email');
			UM()->mail()->send(um_admin_email(), 'notification_review');
		}

		// CORRECCIÓN 2: Limpiar la caché de Ultimate Member para que los
		// directorios públicos del frontend reflejen el cambio inmediatamente.
		// Ultimate Member almacena los datos de usuario en un array serializado
		// bajo 'um_member_directory_data'. Limpiar solo 'account_status' sin
		// vaciar esta caché rompe la sincronización en el frontend.
		$this->limpiar_cache_um($user_id);

		// Redirigir para evitar reenvíos y mostrar mensaje de éxito.
		$redirect_url = add_query_arg(
			array(
				'page'        => $this->slug . '-nuevo',
				'gum_success' => '1',
			),
			admin_url('admin.php')
		);

		wp_safe_redirect($redirect_url);
		exit;
	}

	// =========================================================================
	// VISTA: LISTA DE USUARIOS + FILTROS + TABLA
	// =========================================================================

	/**
	 * Renderiza la vista "Lista de Usuarios".
	 */
	public function render_lista_usuarios()
	{
		// Recoger parámetros de filtro.
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$busqueda      = isset($_GET['gum_busqueda']) ? sanitize_text_field(wp_unslash($_GET['gum_busqueda'])) : '';
		$rol_filtro    = isset($_GET['gum_rol']) ? sanitize_text_field(wp_unslash($_GET['gum_rol'])) : '';
		$estado_filtro = isset($_GET['gum_estado']) ? sanitize_text_field(wp_unslash($_GET['gum_estado'])) : '';
		$paged         = isset($_GET['paged']) ? max(1, intval($_GET['paged'])) : 1;
		// phpcs:enable

		$usuarios_por_pagina = 20;

		// Construir WP_User_Query.
		$args = array(
			'number'  => $usuarios_por_pagina,
			'paged'   => $paged,
			'orderby' => 'ID',
			'order'   => 'DESC',
		);

		// Filtro por búsqueda (nombre, apellido, email, matrícula).
		// La búsqueda de matrícula se maneja aparte mediante meta_query ya que
		// WP_User_Query solo busca en columnas nativas.
		if (! empty($busqueda)) {
			$args['search']         = '*' . $busqueda . '*';
			$args['search_columns'] = array('user_login', 'user_nicename', 'user_email', 'display_name');
		}

		// Filtro por rol.
		if (! empty($rol_filtro)) {
			$args['role'] = $rol_filtro;
		}

		// Filtro por estado de Ultimate Member.
		if (! empty($estado_filtro)) {
			$args['meta_key']   = 'account_status';
			$args['meta_value'] = $estado_filtro;
		}

		// Aplicar búsqueda por matrícula (meta:licencia) si el filtro de estado
		// no está activo para evitar conflictos de meta_key.
		if (! empty($busqueda) && empty($estado_filtro)) {
			// Guardamos la búsqueda original y ampliamos la consulta con meta_query.
			$busqueda_matricula = $busqueda;
			unset($args['search']);
			unset($args['search_columns']);

			$args['meta_query'] = array(
				'relation' => 'OR',
				array(
					'key'     => 'meta:licencia',
					'value'   => $busqueda_matricula,
					'compare' => 'LIKE',
				),
				array(
					'key'     => 'first_name',
					'value'   => $busqueda_matricula,
					'compare' => 'LIKE',
				),
				array(
					'key'     => 'last_name',
					'value'   => $busqueda_matricula,
					'compare' => 'LIKE',
				),
			);

			// También buscamos por login y email usando los parámetros estándar.
			// Combinamos con una búsqueda nativa alternativa: añadimos el término
			// como search_field para que no se pierda la búsqueda por usuario/email.
			add_action('pre_user_query', array($this, 'ampliar_busqueda_usuarios'));
		}

		// Obtener usuarios.
		$user_query  = new WP_User_Query($args);
		$usuarios    = $user_query->get_results();
		$total_users = $user_query->get_total();
		$total_pages = ceil($total_users / $usuarios_por_pagina);

		// Quitar el filtro después de la consulta.
		if (! empty($busqueda) && empty($estado_filtro)) {
			remove_action('pre_user_query', array($this, 'ampliar_busqueda_usuarios'));
		}

		// Obtener roles de WordPress para el dropdown de filtro.
		global $wp_roles;
		$roles_disponibles = $wp_roles->get_names();

		// Estados de Ultimate Member para el dropdown de filtro.
		$estados_um = array(
			'approved'                    => __('Aprobado', 'wp-gestion-users-members'),
			'awaiting_admin_review'       => __('Pendiente de revisión', 'wp-gestion-users-members'),
			'awaiting_email_confirmation' => __('Pendiente de email', 'wp-gestion-users-members'),
			'rejected'                    => __('Rechazado', 'wp-gestion-users-members'),
			'inactive'                    => __('Inactivo', 'wp-gestion-users-members'),
		);
	?>
		<div class="wrap">
			<h1><?php echo esc_html(get_admin_page_title()); ?></h1>

			<!-- ========== SECCIÓN DE FILTROS ========== -->
			<form method="get" class="gum-filtros">
				<input type="hidden" name="page" value="<?php echo esc_attr($this->slug . '-usuarios'); ?>" />

				<div>
					<label for="gum_busqueda"><?php esc_html_e('Buscar:', 'wp-gestion-users-members'); ?></label>
					<input type="text" name="gum_busqueda" id="gum_busqueda" class="regular-text" placeholder="<?php esc_attr_e('Nombre, apellido, correo o matrícula...', 'wp-gestion-users-members'); ?>" value="<?php echo esc_attr($busqueda); ?>" />
				</div>

				<div>
					<label for="gum_rol"><?php esc_html_e('Rol:', 'wp-gestion-users-members'); ?></label>
					<select name="gum_rol" id="gum_rol">
						<option value=""><?php esc_html_e('Todos los roles', 'wp-gestion-users-members'); ?></option>
						<?php foreach ($roles_disponibles as $rol_key => $rol_name) : ?>
							<option value="<?php echo esc_attr($rol_key); ?>" <?php selected($rol_filtro, $rol_key); ?>>
								<?php echo esc_html($rol_name); ?>
							</option>
						<?php endforeach; ?>
					</select>
				</div>

				<div>
					<label for="gum_estado"><?php esc_html_e('Estado UM:', 'wp-gestion-users-members'); ?></label>
					<select name="gum_estado" id="gum_estado">
						<option value=""><?php esc_html_e('Todos los estados', 'wp-gestion-users-members'); ?></option>
						<?php foreach ($estados_um as $est_key => $est_name) : ?>
							<option value="<?php echo esc_attr($est_key); ?>" <?php selected($estado_filtro, $est_key); ?>>
								<?php echo esc_html($est_name); ?>
							</option>
						<?php endforeach; ?>
					</select>
				</div>

				<div>
					<?php submit_button(__('Filtrar', 'wp-gestion-users-members'), 'secondary', 'gum_filtrar', false); ?>
					<a href="<?php echo esc_url(add_query_arg(array('page' => $this->slug . '-usuarios'), admin_url('admin.php'))); ?>" class="button">
						<?php esc_html_e('Limpiar', 'wp-gestion-users-members'); ?>
					</a>
				</div>
			</form>

			<!-- ========== TABLA DE USUARIOS ========== -->
			<table class="wp-list-table widefat fixed striped users">
				<thead>
					<tr>
						<th scope="col"><?php esc_html_e('Usuario / NIF', 'wp-gestion-users-members'); ?></th>
						<th scope="col"><?php esc_html_e('Nombre Completo', 'wp-gestion-users-members'); ?></th>
						<th scope="col"><?php esc_html_e('Correo Electrónico', 'wp-gestion-users-members'); ?></th>
						<th scope="col"><?php esc_html_e('Licencia / Matrícula', 'wp-gestion-users-members'); ?></th>
						<th scope="col"><?php esc_html_e('Estado', 'wp-gestion-users-members'); ?></th>
						<th scope="col"><?php esc_html_e('Acciones', 'wp-gestion-users-members'); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php if (! empty($usuarios)) : ?>
						<?php foreach ($usuarios as $usuario) : ?>
							<?php
							$user_id         = $usuario->ID;
							$nif_val         = get_user_meta($user_id, 'nif', true);
							$nombre_completo = trim($usuario->first_name . ' ' . $usuario->last_name);
							// CORRECCIÓN 1: Leer de la meta_key exacta 'meta:licencia'.
							$licencia_val    = get_user_meta($user_id, 'meta:licencia', true);
							$account_status  = get_user_meta($user_id, 'account_status', true);

							if (empty($account_status)) {
								$account_status = 'approved'; // Asumir aprobado si no tiene meta.
							}

							$status_label = isset($estados_um[$account_status])
								? $estados_um[$account_status]
								: ucfirst($account_status);

							$status_class = 'gum-status-' . esc_attr($account_status);
							?>
							<tr>
								<td>
									<strong><?php echo esc_html($usuario->user_login); ?></strong>
									<?php if (! empty($nif_val)) : ?>
										<br /><small><?php echo esc_html($nif_val); ?></small>
									<?php endif; ?>
								</td>
								<td><?php echo esc_html($nombre_completo); ?></td>
								<td><?php echo esc_html($usuario->user_email); ?></td>
								<td><?php echo esc_html($licencia_val); ?></td>
								<td>
									<span class="gum-status-badge <?php echo esc_attr($status_class); ?>">
										<?php echo esc_html($status_label); ?>
									</span>
								</td>
								<td class="gum-acciones">
									<?php if ('approved' !== $account_status && 'inactive' !== $account_status) : ?>
										<button type="button"
											class="button button-small gum-accion-estado"
											data-user-id="<?php echo esc_attr($user_id); ?>"
											data-nuevo-estado="approved"
											data-nonce="<?php echo esc_attr(wp_create_nonce('gum_ajax_nonce')); ?>">
											<?php esc_html_e('Aprobar', 'wp-gestion-users-members'); ?>
										</button>
									<?php endif; ?>

									<?php if ('inactive' !== $account_status) : ?>
										<button type="button"
											class="button button-small gum-accion-estado"
											data-user-id="<?php echo esc_attr($user_id); ?>"
											data-nuevo-estado="inactive"
											data-nonce="<?php echo esc_attr(wp_create_nonce('gum_ajax_nonce')); ?>">
											<?php esc_html_e('Desactivar', 'wp-gestion-users-members'); ?>
										</button>
									<?php endif; ?>

									<?php if ('inactive' === $account_status) : ?>
										<button type="button"
											class="button button-small gum-accion-estado"
											data-user-id="<?php echo esc_attr($user_id); ?>"
											data-nuevo-estado="approved"
											data-nonce="<?php echo esc_attr(wp_create_nonce('gum_ajax_nonce')); ?>">
											<?php esc_html_e('Activar', 'wp-gestion-users-members'); ?>
										</button>
									<?php endif; ?>

									<a href="<?php echo esc_url(add_query_arg(array('page' => $this->slug . '-editar', 'user_id' => $user_id), admin_url('admin.php'))); ?>" class="button button-small">
										<?php esc_html_e('Editar', 'wp-gestion-users-members'); ?>
									</a>

									<button type="button"
										class="button button-small gum-accion-eliminar"
										data-user-id="<?php echo esc_attr($user_id); ?>"
										data-nonce="<?php echo esc_attr(wp_create_nonce('gum_ajax_nonce')); ?>">
										<?php esc_html_e('Eliminar', 'wp-gestion-users-members'); ?>
									</button>
								</td>
							</tr>
						<?php endforeach; ?>
					<?php else : ?>
						<tr>
							<td colspan="6" style="text-align:center; padding: 20px;">
								<?php esc_html_e('No se encontraron usuarios.', 'wp-gestion-users-members'); ?>
							</td>
						</tr>
					<?php endif; ?>
				</tbody>
			</table>

			<!-- ========== PAGINACIÓN ========== -->
			<?php if ($total_pages > 1) : ?>
				<div class="tablenav bottom">
					<div class="tablenav-pages">
						<?php
						$base_url = add_query_arg(
							array(
								'page'         => $this->slug . '-usuarios',
								'gum_busqueda' => $busqueda,
								'gum_rol'      => $rol_filtro,
								'gum_estado'   => $estado_filtro,
							),
							admin_url('admin.php')
						);

						echo '<span class="displaying-num">' . esc_html(
							sprintf(
								/* translators: %s: número total de usuarios */
								__('%s usuarios', 'wp-gestion-users-members'),
								number_format_i18n($total_users)
							)
						) . '</span>';

						// Paginación simple.
						$page_links = paginate_links(
							array(
								'base'      => add_query_arg('paged', '%#%', $base_url),
								'format'    => '',
								'prev_text' => '&laquo;',
								'next_text' => '&raquo;',
								'total'     => $total_pages,
								'current'   => $paged,
							)
						);

						if ($page_links) {
							echo '<span class="pagination-links">' . wp_kses_post($page_links) . '</span>';
						}
						?>
					</div>
				</div>
			<?php endif; ?>
		</div>
<?php
	}

	/**
	 * Amplía la consulta SQL de WP_User_Query para buscar también por
	 * los campos login y email cuando hay una meta_query activa.
	 *
	 * Se usa como filtro en pre_user_query para combinar búsqueda por
	 * metadatos (matrícula, nombre, apellido) con búsqueda por campos
	 * nativos de la tabla users.
	 *
	 * @param WP_User_Query $query La consulta de usuarios.
	 */
	public function ampliar_busqueda_usuarios($query)
	{
		global $wpdb;

		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		if (! isset($_GET['gum_busqueda']) || empty($_GET['gum_busqueda'])) {
			return;
		}
		$termino = sanitize_text_field(wp_unslash($_GET['gum_busqueda']));
		// phpcs:enable

		if (empty($termino)) {
			return;
		}

		$like = '%' . $wpdb->esc_like($termino) . '%';

		// Modificar la cláusula WHERE para añadir búsqueda por user_login y user_email.
		$query->query_where .= $wpdb->prepare(
			" OR {$wpdb->users}.user_login LIKE %s OR {$wpdb->users}.user_email LIKE %s ",
			$like,
			$like
		);
	}

	/**
	 * Limpia la caché de Ultimate Member para un usuario concreto.
	 *
	 * CORRECCIÓN 2: Ultimate Member almacena el estado del usuario de forma
	 * duplicada en un array serializado bajo 'um_member_directory_data'.
	 * Modificar solo 'account_status' sin limpiar esta caché rompe los
	 * directorios del frontend. Este método se llama siempre tras cualquier
	 * cambio de estado para mantener la sincronización.
	 *
	 * @param int $user_id ID del usuario cuya caché se debe limpiar.
	 */
	private function limpiar_cache_um($user_id)
	{
		if (function_exists('UM')) {
			UM()->user()->remove_cache($user_id);
		}
	}

	// =========================================================================
	// AJAX: VALIDAR CAMPOS EN TIEMPO REAL (FORMULARIO DE REGISTRO)
	// =========================================================================

	/**
	 * Verifica vía AJAX si un NIF, email o matrícula ya están en uso.
	 */
	public function ajax_validar_campo()
	{
		if (! isset($_POST['nonce']) || ! wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'gum_ajax_nonce')) {
			wp_send_json_error(array('message' => __('Error de seguridad.', 'wp-gestion-users-members')));
		}

		if (! current_user_can($this->capacidad_requerida)) {
			wp_send_json_error(array('message' => __('Sin permisos.', 'wp-gestion-users-members')));
		}

		$campo = isset($_POST['campo']) ? sanitize_text_field(wp_unslash($_POST['campo'])) : '';
		$valor = isset($_POST['valor']) ? sanitize_text_field(wp_unslash($_POST['valor'])) : '';

		if (empty($valor)) {
			wp_send_json_success(array('disponible' => true, 'message' => ''));
		}

		$en_uso = false;
		$mensaje = '';

		switch ($campo) {
			case 'nif':
				if (username_exists($valor)) {
					$en_uso = true;
					$mensaje = __('Este nombre de usuario ya está en uso.', 'wp-gestion-users-members');
				}
				break;

			case 'email':
				if (! is_email($valor)) {
					$en_uso = true;
					$mensaje = __('El formato del correo no es válido.', 'wp-gestion-users-members');
				} elseif (email_exists($valor)) {
					$en_uso = true;
					$mensaje = __('Este correo electrónico ya está registrado.', 'wp-gestion-users-members');
				}
				break;

			case 'licencia':
				global $wpdb;
				$existe = $wpdb->get_var($wpdb->prepare(
					"SELECT COUNT(*) FROM {$wpdb->usermeta} WHERE meta_key = %s AND meta_value = %s",
					'meta:licencia',
					$valor
				));
				if (intval($existe) > 0) {
					$en_uso = true;
					$mensaje = __('Esta matrícula ya está registrada.', 'wp-gestion-users-members');
				}
				break;

			default:
				wp_send_json_error(array('message' => __('Campo no válido.', 'wp-gestion-users-members')));
		}

		if ($en_uso) {
			wp_send_json_success(array('disponible' => false, 'message' => $mensaje));
		} else {
			$mensaje_ok = '';
			switch ($campo) {
				case 'nif':
					$mensaje_ok = __('Nombre de usuario disponible.', 'wp-gestion-users-members');
					break;
				case 'email':
					$mensaje_ok = __('Correo electrónico disponible.', 'wp-gestion-users-members');
					break;
				case 'licencia':
					$mensaje_ok = __('Matrícula disponible.', 'wp-gestion-users-members');
					break;
			}
			wp_send_json_success(array('disponible' => true, 'message' => $mensaje_ok));
		}
	}

	// =========================================================================
	// AJAX: CAMBIAR ESTADO DE USUARIO (ACCIONES RÁPIDAS)
	// =========================================================================

	/**
	 * Procesa vía AJAX el cambio de estado (account_status) de un usuario.
	 */
	public function ajax_cambiar_estado()
	{
		// Verificar nonce.
		if (! isset($_POST['nonce']) || ! wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'gum_ajax_nonce')) {
			wp_send_json_error(array('message' => __('Error de seguridad.', 'wp-gestion-users-members')));
		}

		// Verificar permisos.
		if (! current_user_can($this->capacidad_requerida)) {
			wp_send_json_error(array('message' => __('No tienes permisos suficientes.', 'wp-gestion-users-members')));
		}

		// Sanitizar datos.
		$user_id      = isset($_POST['user_id']) ? intval($_POST['user_id']) : 0;
		$nuevo_estado = isset($_POST['nuevo_estado']) ? sanitize_text_field(wp_unslash($_POST['nuevo_estado'])) : '';

		if ($user_id <= 0) {
			wp_send_json_error(array('message' => __('ID de usuario no válido.', 'wp-gestion-users-members')));
		}

		// Validar estado permitido.
		$estados_permitidos = array('approved', 'awaiting_admin_review', 'awaiting_email_confirmation', 'rejected', 'inactive');
		if (! in_array($nuevo_estado, $estados_permitidos, true)) {
			wp_send_json_error(array('message' => __('Estado no permitido.', 'wp-gestion-users-members')));
		}

		// Actualizar el meta de Ultimate Member.
		update_user_meta($user_id, 'account_status', $nuevo_estado);

		// CORRECCIÓN 2: Limpiar caché de UM tras cada cambio de estado para
		// que los directorios públicos del frontend se actualicen al instante.
		$this->limpiar_cache_um($user_id);

		// Enviar email de aprobación si el nuevo estado es 'approved'.
		if ('approved' === $nuevo_estado && function_exists('UM')) {
			um_fetch_user($user_id);
			UM()->mail()->send(um_user('user_email'), 'approved_email');
		}

		wp_send_json_success(
			array(
				'message'      => __('Estado actualizado correctamente y caché de UM sincronizada.', 'wp-gestion-users-members'),
				'user_id'      => $user_id,
				'nuevo_estado' => $nuevo_estado,
			)
		);
	}

	// =========================================================================
	// AJAX: ENVIAR CORREO DE RESTABLECIMIENTO DE CONTRASEÑA
	// =========================================================================

	public function ajax_enviar_reset_password()
	{
		if (! isset($_POST['nonce']) || ! wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'gum_ajax_nonce')) {
			wp_send_json_error(array('message' => __('Error de seguridad.', 'wp-gestion-users-members')));
		}

		if (! current_user_can($this->capacidad_requerida)) {
			wp_send_json_error(array('message' => __('Sin permisos.', 'wp-gestion-users-members')));
		}

		$user_id = isset($_POST['user_id']) ? intval($_POST['user_id']) : 0;

		if ($user_id <= 0) {
			wp_send_json_error(array('message' => __('ID de usuario no válido.', 'wp-gestion-users-members')));
		}

		$usuario = get_userdata($user_id);
		if (! $usuario) {
			wp_send_json_error(array('message' => __('El usuario no existe.', 'wp-gestion-users-members')));
		}

		$user_login = $usuario->user_login;
		$user_email = $usuario->user_email;
		$key = get_password_reset_key($usuario);

		if (is_wp_error($key)) {
			wp_send_json_error(array('message' => $key->get_error_message()));
		}

		$reset_url = network_site_url("wp-login.php?action=rp&key=$key&login=" . rawurlencode($user_login), 'login');

		$message  = sprintf(__('Alguien solicitó restablecer la contraseña para tu cuenta en %s.', 'wp-gestion-users-members'), get_bloginfo('name')) . "\r\n\r\n";
		$message .= __('Si hiciste esta solicitud, haz clic en el siguiente enlace:', 'wp-gestion-users-members') . "\r\n";
		$message .= $reset_url . "\r\n\r\n";
		$message .= __('Si no hiciste esta solicitud, ignora este correo.', 'wp-gestion-users-members') . "\r\n";

		$subject = sprintf(__('[%s] Restablecer contraseña', 'wp-gestion-users-members'), get_bloginfo('name'));
		$sent = wp_mail($user_email, $subject, $message);

		if (! $sent) {
			wp_send_json_error(array('message' => __('No se pudo enviar el correo. Verifica la configuración SMTP.', 'wp-gestion-users-members')));
		}

		wp_send_json_success(
			array(
				'message' => __('Correo de restablecimiento enviado correctamente.', 'wp-gestion-users-members'),
			)
		);
	}

	// =========================================================================
	// AJAX: ELIMINAR USUARIO
	// =========================================================================

	public function ajax_eliminar_usuario()
	{
		if (! isset($_POST['nonce']) || ! wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'gum_ajax_nonce')) {
			wp_send_json_error(array('message' => __('Error de seguridad.', 'wp-gestion-users-members')));
		}

		if (! current_user_can($this->capacidad_requerida)) {
			wp_send_json_error(array('message' => __('Sin permisos.', 'wp-gestion-users-members')));
		}

		$user_id = isset($_POST['user_id']) ? intval($_POST['user_id']) : 0;

		if ($user_id <= 0) {
			wp_send_json_error(array('message' => __('ID de usuario no válido.', 'wp-gestion-users-members')));
		}

		$usuario = get_userdata($user_id);
		if (! $usuario) {
			wp_send_json_error(array('message' => __('El usuario no existe.', 'wp-gestion-users-members')));
		}

		if (! wp_delete_user($user_id)) {
			wp_send_json_error(array('message' => __('Error al eliminar el usuario.', 'wp-gestion-users-members')));
		}

		$this->limpiar_cache_um($user_id);

		wp_send_json_success(
			array(
				'message' => __('Usuario eliminado correctamente.', 'wp-gestion-users-members'),
				'user_id' => $user_id,
			)
		);
	}

	// =========================================================================
	// VISTA: EDITAR USUARIO
	// =========================================================================

	public function render_editar_usuario()
	{
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$user_id = isset($_GET['user_id']) ? intval($_GET['user_id']) : 0;
		// phpcs:enable

		if ($user_id <= 0) {
			wp_die(esc_html__('ID de usuario no válido.', 'wp-gestion-users-members'));
		}

		$usuario = get_userdata($user_id);
		if (! $usuario) {
			wp_die(esc_html__('El usuario no existe.', 'wp-gestion-users-members'));
		}

		// Mostrar mensaje de éxito tras guardar.
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		if (isset($_GET['gum_success']) && '1' === $_GET['gum_success']) {
			add_settings_error(
				'gum_messages_edit',
				'gum_success',
				__('Usuario actualizado correctamente.', 'wp-gestion-users-members'),
				'success'
			);
		}
		// phpcs:enable

		settings_errors('gum_messages_edit');

		$nif_actual      = $usuario->user_login;
		$nombre_actual   = isset($_POST['gum_nombre']) ? sanitize_text_field(wp_unslash($_POST['gum_nombre'])) : $usuario->first_name;
		$apellidos_actual = isset($_POST['gum_apellidos']) ? sanitize_text_field(wp_unslash($_POST['gum_apellidos'])) : $usuario->last_name;
		$email_actual    = isset($_POST['gum_email']) ? sanitize_email(wp_unslash($_POST['gum_email'])) : $usuario->user_email;
		$licencia_actual = isset($_POST['gum_licencia']) ? sanitize_text_field(wp_unslash($_POST['gum_licencia'])) : get_user_meta($user_id, 'meta:licencia', true);

		$form_action = add_query_arg(
			array(
				'page'    => $this->slug . '-editar',
				'user_id' => $user_id,
				'action'  => 'actualizar_usuario',
			),
			admin_url('admin.php')
		);
		?>
		<div class="wrap">
			<h1><?php esc_html_e('Editar Usuario', 'wp-gestion-users-members'); ?> — <?php echo esc_html($nif_actual); ?></h1>

			<form method="post" action="<?php echo esc_url($form_action); ?>" novalidate>
				<?php wp_nonce_field('gum_editar_usuario', 'gum_nonce_edit'); ?>
				<input type="hidden" name="gum_user_id" value="<?php echo esc_attr($user_id); ?>" />
				<table class="form-table" role="presentation">
					<tbody>
						<tr>
							<th scope="row">
								<label><?php esc_html_e('NIF (Nombre de usuario)', 'wp-gestion-users-members'); ?></label>
							</th>
							<td>
								<input type="text" class="regular-text" disabled value="<?php echo esc_attr($nif_actual); ?>" />
								<p class="description"><?php esc_html_e('El nombre de usuario no se puede modificar.', 'wp-gestion-users-members'); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row">
								<label for="gum_nombre"><?php esc_html_e('Nombre', 'wp-gestion-users-members'); ?> <span class="required">*</span></label>
							</th>
							<td>
								<input type="text" name="gum_nombre" id="gum_nombre" class="regular-text" required value="<?php echo esc_attr($nombre_actual); ?>" />
							</td>
						</tr>
						<tr>
							<th scope="row">
								<label for="gum_apellidos"><?php esc_html_e('Apellidos', 'wp-gestion-users-members'); ?> <span class="required">*</span></label>
							</th>
							<td>
								<input type="text" name="gum_apellidos" id="gum_apellidos" class="regular-text" required value="<?php echo esc_attr($apellidos_actual); ?>" />
							</td>
						</tr>
						<tr>
							<th scope="row">
								<label for="gum_email"><?php esc_html_e('Correo electrónico', 'wp-gestion-users-members'); ?> <span class="required">*</span></label>
							</th>
							<td>
								<input type="email" name="gum_email" id="gum_email" class="regular-text" required value="<?php echo esc_attr($email_actual); ?>" />
							</td>
						</tr>
						<tr>
							<th scope="row">
								<label for="gum_licencia"><?php esc_html_e('Licencia / Matrícula', 'wp-gestion-users-members'); ?></label>
							</th>
							<td>
								<input type="text" name="gum_licencia" id="gum_licencia" class="regular-text" value="<?php echo esc_attr($licencia_actual); ?>" />
							</td>
						</tr>
						<tr>
							<th scope="row">
								<label for="gum_password_new"><?php esc_html_e('Nueva contraseña', 'wp-gestion-users-members'); ?></label>
							</th>
							<td>
								<input type="password" name="gum_password_new" id="gum_password_new" class="regular-text" autocomplete="new-password" />
								<p class="description"><?php esc_html_e('Dejar en blanco para no modificar la contraseña.', 'wp-gestion-users-members'); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row">
								<label><?php esc_html_e('Restablecer contraseña', 'wp-gestion-users-members'); ?></label>
							</th>
							<td>
								<button type="button" class="button gum-btn-reset-password" data-user-id="<?php echo esc_attr($user_id); ?>" data-nonce="<?php echo esc_attr(wp_create_nonce('gum_ajax_nonce')); ?>">
									<?php esc_html_e('Enviar correo de restablecimiento', 'wp-gestion-users-members'); ?>
								</button>
								<span class="gum-reset-msg"></span>
							</td>
						</tr>
					</tbody>
				</table>

				<p class="submit">
					<?php submit_button(__('Guardar Cambios', 'wp-gestion-users-members'), 'primary', 'gum_submit_edit', false); ?>
					<a href="<?php echo esc_url(add_query_arg(array('page' => $this->slug . '-usuarios'), admin_url('admin.php'))); ?>" class="button"><?php esc_html_e('Volver al listado', 'wp-gestion-users-members'); ?></a>
				</p>
			</form>
		</div>
		<?php
	}

	// =========================================================================
	// PROCESAR EDICIÓN DE USUARIO
	// =========================================================================

	public function procesar_editar_usuario()
	{
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		if (! isset($_GET['action']) || 'actualizar_usuario' !== $_GET['action']) {
			return;
		}
		if (! isset($_GET['page']) || $this->slug . '-editar' !== $_GET['page']) {
			return;
		}
		// phpcs:enable

		if (! isset($_POST['gum_submit_edit'])) {
			return;
		}

		if (! isset($_POST['gum_nonce_edit']) || ! wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['gum_nonce_edit'])), 'gum_editar_usuario')) {
			wp_die(esc_html__('Error de seguridad. Por favor, recarga la página e inténtalo de nuevo.', 'wp-gestion-users-members'));
		}

		$user_id = isset($_POST['gum_user_id']) ? intval($_POST['gum_user_id']) : 0;
		$usuario = get_userdata($user_id);
		if (! $usuario) {
			wp_die(esc_html__('El usuario no existe.', 'wp-gestion-users-members'));
		}

		$nombre     = isset($_POST['gum_nombre']) ? sanitize_text_field(wp_unslash($_POST['gum_nombre'])) : '';
		$apellidos  = isset($_POST['gum_apellidos']) ? sanitize_text_field(wp_unslash($_POST['gum_apellidos'])) : '';
		$email      = isset($_POST['gum_email']) ? sanitize_email(wp_unslash($_POST['gum_email'])) : '';
		$licencia   = isset($_POST['gum_licencia']) ? sanitize_text_field(wp_unslash($_POST['gum_licencia'])) : '';
		$password   = isset($_POST['gum_password_new']) ? wp_unslash($_POST['gum_password_new']) : '';

		$errores = array();

		if (empty($nombre)) {
			$errores[] = __('El campo Nombre es obligatorio.', 'wp-gestion-users-members');
		}
		if (empty($apellidos)) {
			$errores[] = __('El campo Apellidos es obligatorio.', 'wp-gestion-users-members');
		}
		if (empty($email)) {
			$errores[] = __('El campo Correo electrónico es obligatorio.', 'wp-gestion-users-members');
		} elseif (! is_email($email)) {
			$errores[] = __('La dirección de correo electrónico no es válida.', 'wp-gestion-users-members');
		}

		if ($email !== $usuario->user_email && email_exists($email)) {
			$errores[] = __('El correo electrónico ya está registrado por otro usuario.', 'wp-gestion-users-members');
		}

		$licencia_actual = get_user_meta($user_id, 'meta:licencia', true);
		if (! empty($licencia) && $licencia !== $licencia_actual) {
			global $wpdb;
			$existe = $wpdb->get_var($wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->usermeta} WHERE meta_key = %s AND meta_value = %s",
				'meta:licencia',
				$licencia
			));
			if (intval($existe) > 0) {
				$errores[] = __('La matrícula ingresada ya está registrada en otro usuario.', 'wp-gestion-users-members');
			}
		}

		if (! empty($errores)) {
			foreach ($errores as $error) {
				add_settings_error(
					'gum_messages_edit',
					'gum_error',
					$error,
					'error'
				);
			}
			return;
		}

		$user_data = array(
			'ID'         => $user_id,
			'first_name' => $nombre,
			'last_name'  => $apellidos,
			'user_email' => $email,
			'display_name' => trim($nombre . ' ' . $apellidos),
		);

		if (! empty($password)) {
			$user_data['user_pass'] = $password;
		}

		$result = wp_update_user($user_data);

		if (is_wp_error($result)) {
			add_settings_error(
				'gum_messages_edit',
				'gum_error',
				$result->get_error_message(),
				'error'
			);
			return;
		}

		update_user_meta($user_id, 'first_name', $nombre);
		update_user_meta($user_id, 'last_name', $apellidos);
		update_user_meta($user_id, 'meta:licencia', $licencia);

		$this->limpiar_cache_um($user_id);

		$redirect_url = add_query_arg(
			array(
				'page'        => $this->slug . '-editar',
				'user_id'     => $user_id,
				'gum_success' => '1',
			),
			admin_url('admin.php')
		);

		wp_safe_redirect($redirect_url);
		exit;
	}
}

// Iniciar el plugin.
new GUM_Plugin();
