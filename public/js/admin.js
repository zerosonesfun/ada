/**
 * Ada Theme - Admin JavaScript
 *
 * @package AdaTheme
 * @author Billy Wilcosky
 * @since 1.0.0
 */

(function($) {
	'use strict';

	const AdaAdmin = {
		init: function() {
			this.setupFormBuilders();
			this.setupApiKeyGenerator();
			this.setupMediaUploaders();
		},

		setupFormBuilders: function() {
			// Make form fields sortable
			$('.ada-form-builder').sortable({
				handle: '.ada-form-field',
				axis: 'y',
			});
		},

		setupApiKeyGenerator: function() {
			$('#ada-generate-api-key').on('click', function(e) {
				e.preventDefault();
				const apiKey = AdaAdmin.generateApiKey();
				$('#ada_api_key').val(apiKey);
			});
		},

		generateApiKey: function() {
			const chars = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789';
			let key = '';
			for (let i = 0; i < 32; i++) {
				key += chars.charAt(Math.floor(Math.random() * chars.length));
			}
			return key;
		},

		setupMediaUploaders: function() {
			$('#ada-upload-favicon, #ada-upload-logo').on('click', function(e) {
				e.preventDefault();
				
				const button = $(this);
				const inputId = button.attr('id').replace('upload-', '');
				const input = $('#' + inputId);
				
				const mediaUploader = wp.media({
					title: 'Choose File',
					button: {
						text: 'Use this file'
					},
					multiple: false
				});
				
				mediaUploader.on('select', function() {
					const attachment = mediaUploader.state().get('selection').first().toJSON();
					input.val(attachment.url);
				});
				
				mediaUploader.open();
			});
		}
	};

	// Initialize when DOM is ready
	$(document).ready(function() {
		AdaAdmin.init();
	});

})(jQuery);

