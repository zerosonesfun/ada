/**
 * Ada Theme - Quill Editor Integration
 *
 * @package AdaTheme
 * @author Billy Wilcosky
 * @since 1.0.0
 */

(function($) {
	'use strict';

	const AdaQuill = {
		editors: {},

		init: function() {
			// Wait for Quill to be available
			if (typeof Quill === 'undefined') {
				console.error('Quill is not loaded');
				return;
			}

			this.initTextareas();
		},

		initTextareas: function() {
			// Initialize all textareas that should use Quill
			$('textarea.ada-quill-editor, textarea[id*="description"], textarea[id*="message"], textarea[id*="cover_letter"], textarea[id*="application"]').each(function() {
				const textarea = $(this);
				const textareaId = textarea.attr('id') || 'quill-' + Math.random().toString(36).substr(2, 9);
				
				if (!textarea.attr('id')) {
					textarea.attr('id', textareaId);
				}

				// Skip if already initialized
				if (textarea.data('quill-initialized')) {
					return;
				}

				AdaQuill.initEditor(textareaId, textarea);
			});
		},

		initEditor: function(textareaId, textarea) {
			// Create container for Quill
			const containerId = textareaId + '-quill-container';
			const existingContainer = $('#' + containerId);
			
			if (existingContainer.length) {
				return; // Already initialized
			}

			// Hide original textarea
			textarea.hide();

			// Create Quill container
			const quillContainer = $('<div>', {
				id: containerId,
				class: 'ada-quill-container'
			});

			textarea.after(quillContainer);

			// Initialize Quill with retro-friendly config
			const quill = new Quill('#' + containerId, {
				theme: 'snow',
				modules: {
					toolbar: [
						[{ 'header': [1, 2, 3, false] }],
						['bold', 'italic', 'underline', 'strike'],
						[{ 'list': 'ordered'}, { 'list': 'bullet' }],
						['link'],
						['clean']
					]
				},
				placeholder: textarea.attr('placeholder') || '',
			});

			// Set initial content if textarea has value
			if (textarea.val()) {
				quill.root.innerHTML = textarea.val();
			}

			// Update textarea on content change
			quill.on('text-change', function() {
				textarea.val(quill.root.innerHTML);
			});

			// Store editor reference
			AdaQuill.editors[textareaId] = quill;
			textarea.data('quill-initialized', true);

			// Apply retro styling to Quill
			AdaQuill.styleQuill(containerId);
		},

		styleQuill: function(containerId) {
			// Apply theme styling to Quill editor via semantic CSS vars
			const container = $('#' + containerId);
			container.find('.ql-toolbar').css({
				'background': 'var(--ada-surface)',
				'border': '1px solid var(--ada-border)',
				'border-bottom': 'none',
			});
			container.find('.ql-container').css({
				'background': 'var(--ada-surface)',
				'border': '1px solid var(--ada-border)',
				'color': 'var(--ada-text)',
				'font-family': 'inherit',
			});
			container.find('.ql-editor').css({
				'color': 'var(--ada-text)',
				'min-height': '150px',
			});
			container.find('.ql-stroke, .ql-fill').css({
				'stroke': 'var(--ada-text)',
			});
			container.find('.ql-picker-label').css({
				'color': 'var(--ada-text)',
			});
		},

		getContent: function(textareaId) {
			if (AdaQuill.editors[textareaId]) {
				return AdaQuill.editors[textareaId].root.innerHTML;
			}
			return $('#' + textareaId).val();
		},

		setContent: function(textareaId, content) {
			if (AdaQuill.editors[textareaId]) {
				AdaQuill.editors[textareaId].root.innerHTML = content;
				$('#' + textareaId).val(content);
			} else {
				$('#' + textareaId).val(content);
			}
		}
	};

	// Initialize when DOM is ready
	$(document).ready(function() {
		// Wait a bit for Quill to load if it's being loaded asynchronously
		if (typeof Quill !== 'undefined') {
			AdaQuill.init();
		} else {
			// Try again after a short delay
			setTimeout(function() {
				if (typeof Quill !== 'undefined') {
					AdaQuill.init();
				}
			}, 500);
		}
	});

	// Re-initialize when new content is added
	$(document).on('DOMNodeInserted', function(e) {
		if ($(e.target).find('textarea').length || $(e.target).is('textarea')) {
			setTimeout(function() {
				AdaQuill.initTextareas();
			}, 100);
		}
	});

	// Make available globally
	window.AdaQuill = AdaQuill;

})(jQuery);

