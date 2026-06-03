(function ($) {
	'use strict';

	$(document).ready(function () {

	// === ACCIONES RÁPIDAS: CAMBIAR ESTADO VÍA AJAX ===
	$(document).on('click', '.gum-accion-estado', function (e) {
		e.preventDefault();

		var $boton      = $(this);
		var userId      = $boton.data('user-id');
		var nuevoEstado = $boton.data('nuevo-estado');
		var nonce       = $boton.data('nonce');

		if (!confirm(gum_ajax.confirm_text || '¿Estás seguro de realizar esta acción?')) {
			return;
		}

		$boton.prop('disabled', true).text('Procesando...');

		$.ajax({
			url: gum_ajax.ajax_url,
			type: 'POST',
			data: {
				action: 'gum_cambiar_estado',
				nonce: nonce,
				user_id: userId,
				nuevo_estado: nuevoEstado
			},
			success: function (response) {
				if (response.success) {
					location.reload();
				} else {
					alert(response.data.message || 'Error al actualizar el estado.');
					$boton.prop('disabled', false).text('Reintentar');
				}
			},
			error: function () {
				alert('Error de conexión. Inténtalo de nuevo.');
				$boton.prop('disabled', false).text('Reintentar');
			}
		});
	});

	// === VALIDACIÓN EN TIEMPO REAL DEL FORMULARIO DE REGISTRO ===
	var validationTimers = {};

	$('#gum_nif, #gum_email, #gum_licencia').on('input change', function () {
		var $input = $(this);
		var campo  = $input.attr('id').replace('gum_', '');
		var valor  = $.trim($input.val());
		var $msg   = $input.closest('td').find('.gum-validation-msg');

		if (validationTimers[campo]) {
			clearTimeout(validationTimers[campo]);
		}

		if (valor.length < 2 && campo !== 'licencia') {
			$msg.removeClass('error success checking').text('');
			return;
		}
		if (campo === 'licencia' && valor.length < 1) {
			$msg.removeClass('error success checking').text('');
			return;
		}

		$msg.removeClass('error success').addClass('checking').text(gum_ajax.checking_text || 'Verificando...');

		validationTimers[campo] = setTimeout(function () {
			$.ajax({
				url: gum_ajax.ajax_url,
				type: 'POST',
				data: {
					action: 'gum_validar_campo',
					nonce: gum_ajax.nonce,
					campo: campo,
					valor: valor
				},
				success: function (response) {
					if (response.success && response.data) {
						if (response.data.disponible) {
							$msg.removeClass('error checking').addClass('success').text(response.data.message);
						} else {
							$msg.removeClass('success checking').addClass('error').text(response.data.message);
						}
					}
				},
				error: function () {
					$msg.removeClass('success error checking').text('');
				}
			});
		}, 600);
	});

	// === ELIMINAR USUARIO ===
	$(document).on('click', '.gum-accion-eliminar', function (e) {
		e.preventDefault();

		var $boton = $(this);
		var userId = $boton.data('user-id');
		var nonce  = $boton.data('nonce');

		if (!confirm('¿Estás seguro de que deseas eliminar este usuario? Esta acción no se puede deshacer.')) {
			return;
		}

		$boton.prop('disabled', true).text('Eliminando...');

		$.ajax({
			url: gum_ajax.ajax_url,
			type: 'POST',
			data: {
				action: 'gum_eliminar_usuario',
				nonce: nonce,
				user_id: userId
			},
			success: function (response) {
				if (response.success) {
					location.reload();
				} else {
					alert(response.data.message || 'Error al eliminar el usuario.');
					$boton.prop('disabled', false).text('Eliminar');
				}
			},
			error: function () {
				alert('Error de conexión. Inténtalo de nuevo.');
				$boton.prop('disabled', false).text('Eliminar');
			}
		});
	});

	// === ENVIAR CORREO DE RESTABLECIMIENTO ===
	$(document).on('click', '.gum-btn-reset-password', function (e) {
		e.preventDefault();

		var $boton = $(this);
		var userId = $boton.data('user-id');
		var nonce  = $boton.data('nonce');
		var $msg   = $boton.siblings('.gum-reset-msg');

		$boton.prop('disabled', true).text('Enviando...');
		$msg.removeClass('success error').text('');

		$.ajax({
			url: gum_ajax.ajax_url,
			type: 'POST',
			data: {
				action: 'gum_enviar_reset',
				nonce: nonce,
				user_id: userId
			},
			success: function (response) {
				if (response.success) {
					$msg.removeClass('error').addClass('success').text(response.data.message);
				} else {
					$msg.removeClass('success').addClass('error').text(response.data.message || 'Error al enviar el correo.');
				}
				$boton.prop('disabled', false).text('Enviar correo de restablecimiento');
			},
			error: function () {
				$msg.removeClass('success').addClass('error').text('Error de conexión.');
				$boton.prop('disabled', false).text('Enviar correo de restablecimiento');
			}
		});
	});

	}); // end document.ready
})(jQuery);
