/**
 * Ada Theme - Custom Retro Dialogs
 *
 * @package AdaTheme
 * @author Billy Wilcosky
 * @since 1.0.0
 */

(function($) {
	'use strict';

	const AdaDialogs = {
		init: function() {
			this.createDialogHTML();
		},

		createDialogHTML: function() {
			if ($('#ada-dialog-overlay').length) {
				return; // Already exists
			}

			const dialogHTML = `
				<div id="ada-dialog-overlay" class="ada-dialog-overlay" style="display: none;">
					<div class="ada-dialog-container">
						<div class="ada-dialog-header">
							<h3 class="ada-dialog-title"></h3>
							<button type="button" class="ada-dialog-close" aria-label="Close">&times;</button>
						</div>
						<div class="ada-dialog-body">
							<p class="ada-dialog-message"></p>
						</div>
						<div class="ada-dialog-footer">
							<button type="button" class="ada-ats-button ada-dialog-btn-ok">OK</button>
							<button type="button" class="ada-ats-button ada-dialog-btn-cancel" style="display: none;">Cancel</button>
						</div>
					</div>
				</div>
			`;

			$('body').append(dialogHTML);
			this.setupEventHandlers();
		},

		setupEventHandlers: function() {
			$(document).on('click', '.ada-dialog-close, .ada-dialog-overlay', function(e) {
				if (e.target === this || $(e.target).hasClass('ada-dialog-close')) {
					$('#ada-dialog-overlay').hide();
				}
			});

			$(document).on('click', '.ada-dialog-btn-ok', function() {
				if (AdaDialogs.currentCallback) {
					AdaDialogs.currentCallback(true);
					AdaDialogs.currentCallback = null;
				}
				$('#ada-dialog-overlay').hide();
			});

			$(document).on('click', '.ada-dialog-btn-cancel', function() {
				if (AdaDialogs.currentCallback) {
					AdaDialogs.currentCallback(false);
					AdaDialogs.currentCallback = null;
				}
				$('#ada-dialog-overlay').hide();
			});

			// Prevent closing when clicking inside dialog
			$(document).on('click', '.ada-dialog-container', function(e) {
				e.stopPropagation();
			});
		},

		alert: function(message, title) {
			return new Promise(function(resolve) {
				AdaDialogs.currentCallback = resolve;
				$('.ada-dialog-title').text(title || 'Alert');
				$('.ada-dialog-message').text(message);
				$('.ada-dialog-btn-cancel').hide();
				$('.ada-dialog-btn-ok').text('OK').show();
				$('#ada-dialog-overlay').show();
				$('.ada-dialog-btn-ok').focus();
			});
		},

		confirm: function(message, title) {
			return new Promise(function(resolve) {
				AdaDialogs.currentCallback = resolve;
				$('.ada-dialog-title').text(title || 'Confirm');
				$('.ada-dialog-message').text(message);
				$('.ada-dialog-btn-cancel').show().text('Cancel');
				$('.ada-dialog-btn-ok').text('OK').show();
				$('#ada-dialog-overlay').show();
				$('.ada-dialog-btn-ok').focus();
			});
		}
	};

	// Initialize on DOM ready
	$(document).ready(function() {
		AdaDialogs.init();
	});

	// Make available globally
	window.AdaDialogs = AdaDialogs;

})(jQuery);

