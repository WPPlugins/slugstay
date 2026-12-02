(function ($) {
	'use strict';

	if (typeof slugstayAdmin === 'undefined') {
		return;
	}

	function showMessage(text, level) {
		var el = $('#slugstay-path-message');
		if (!text) {
			el.remove();
			return;
		}
		if (!el.length) {
			$('#slugstay-public-path').after('<div id="slugstay-path-message" class="slugstay-path-message"></div>');
			el = $('#slugstay-path-message');
		}
		el.removeClass('is-warning is-error')
			.addClass(level === 'warning' ? 'is-warning' : 'is-error')
			.text(text);
	}

	function publicUrlFromField() {
		var path = $.trim($('#slugstay-public-path').val() || '').replace(/^\/+|\/+$/g, '');
		if (!path) {
			return '';
		}
		var encoded = path.split('/').map(function (segment) {
			return encodeURIComponent(segment);
		}).join('/');
		return String(slugstayAdmin.homeUrl || '').replace(/\/$/, '') + '/' + encoded;
	}

	function copyText(text) {
		if (navigator.clipboard && window.isSecureContext) {
			return navigator.clipboard.writeText(text);
		}
		var deferred = $.Deferred();
		var input = $('<textarea readonly></textarea>');
		input.val(text).css({ position: 'fixed', left: '-9999px' }).appendTo(document.body);
		input[0].select();
		try {
			document.execCommand('copy');
			deferred.resolve();
		} catch (err) {
			deferred.reject(err);
		}
		input.remove();
		return deferred.promise();
	}

	$(function () {
		var frame;
		$('#slugstay-select-file').on('click', function (event) {
			event.preventDefault();
			if (typeof wp === 'undefined' || !wp.media) {
				return;
			}
			if (frame) {
				frame.open();
				return;
			}
			frame = wp.media({
				title: slugstayAdmin.i18n.selectTitle,
				button: { text: slugstayAdmin.i18n.useFile },
				multiple: false
			});
			frame.on('select', function () {
				var attachment = frame.state().get('selection').first().toJSON();
				if (attachment && attachment.url) {
					$('#slugstay-source-file').val(attachment.url);
				}
			});
			frame.open();
		});

		var timer = null;
		$('#slugstay-public-path').on('input', function () {
			var value = $(this).val();
			if (timer) {
				clearTimeout(timer);
			}
			if (!value) {
				showMessage('');
				return;
			}
			timer = setTimeout(function () {
				$.post(slugstayAdmin.ajaxUrl, {
					action: 'slugstay_check_path',
					nonce: slugstayAdmin.nonce,
					slug: value,
					post_id: $('#post_ID').val() || 0
				}).done(function (response) {
					if (!response || !response.success || !response.data) {
						return;
					}
					showMessage(response.data.message || '', response.data.level || 'error');
				});
			}, 500);
		});

		$(document).on('click', '.slugstay-copy-url', function (event) {
			event.preventDefault();
			var button = $(this);
			var url = button.attr('data-url') || publicUrlFromField();
			if (!url) {
				return;
			}
			var original = button.data('label') || button.text();
			button.data('label', original);
			copyText(url).done(function () {
				button.text(slugstayAdmin.i18n.copied);
				window.setTimeout(function () {
					button.text(original);
				}, 2000);
			});
		});
	});
})(jQuery);
