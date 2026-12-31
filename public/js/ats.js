/**
 * Ada Theme - ATS JavaScript
 *
 * @package AdaTheme
 * @author Billy Wilcosky
 * @since 1.0.0
 */

(function($) {
	'use strict';

	// Custom alert/confirm functions using retro dialogs
	const adaAlert = function(message, title) {
		if (typeof AdaDialogs !== 'undefined') {
			return AdaDialogs.alert(message, title);
		}
		// Fallback to browser alert if dialogs not loaded
		alert(message);
		return Promise.resolve();
	};

	const adaConfirm = function(message, title) {
		if (typeof AdaDialogs !== 'undefined') {
			return AdaDialogs.confirm(message, title);
		}
		// Fallback to browser confirm if dialogs not loaded
		return Promise.resolve(confirm(message));
	};

	const AdaATS = {
		currentSelectedRequisitionId: null, // Track currently selected requisition
		formSessionKey: null, // Session key for form submissions

		/**
		 * Append REST nonce so gated resume links work in a new tab (cookie auth).
		 */
		gatedResumeUrl: function(url) {
			if (!url) {
				return '';
			}
			if (typeof adaATS === 'undefined' || !adaATS.nonce) {
				return url;
			}
			if (url.indexOf('_wpnonce=') !== -1) {
				return url;
			}
			const sep = url.indexOf('?') >= 0 ? '&' : '?';
			return url + sep + '_wpnonce=' + encodeURIComponent(adaATS.nonce);
		},
		
		/**
		 * Generate a unique session key for form submissions
		 * Format: random string + timestamp
		 */
		generateSessionKey: function() {
			const random = Math.random().toString(36).substring(2, 15) + Math.random().toString(36).substring(2, 15);
			const timestamp = Date.now();
			return random + '_' + timestamp;
		},
		
		init: function() {
			// Only load data if we're on the appropriate pages
			if ($('#ada-candidates-list').length) {
				this.initCandidateFiltersUi();
				this.loadCandidates();
			}
			if ($('#ada-requisitions-list').length) {
				this.loadRequisitions();
			}
			if ($('#ada-ats-dashboard').length || $('.ada-ats-dashboard').length) {
				this.loadDashboard();
			}
			if ($('#ada-points-history-list').length) {
				this.loadPointsHistory();
			}
			if ($('#ada-requisition-candidates-container').length) {
				this.initRequisitionCandidates();
			}
			if ($('#ada-jobs-list').length || $('#ada-job-content').length) {
				this.initPublicJobs();
			}
			this.setupEventHandlers();
		},

		initCandidateFiltersUi: function() {
			this.candidateTagSuggestions = [];
			const tagDataEl = document.getElementById('ada-candidate-tags-data');
			if (tagDataEl) {
				try {
					const parsed = JSON.parse(tagDataEl.textContent || '[]');
					if (Array.isArray(parsed)) {
						this.candidateTagSuggestions = parsed.filter(function(t) {
							return typeof t === 'string' && t.trim().length > 0;
						});
					}
				} catch (e) {
					this.candidateTagSuggestions = [];
				}
			}

			this.setupSearchHelpPopover();
			this.setupTagAutocomplete();
		},

		setupSearchHelpPopover: function() {
			const $toggle = $('#ada-search-help-toggle');
			const $popover = $('#ada-search-help-popover');
			if (!$toggle.length || !$popover.length) {
				return;
			}

			const closeHelp = function() {
				$popover.attr('hidden', true);
				$toggle.attr('aria-expanded', 'false');
			};

			$toggle.off('click.adaSearchHelp').on('click.adaSearchHelp', function(e) {
				e.preventDefault();
				e.stopPropagation();
				const isOpen = !$popover.attr('hidden');
				if (isOpen) {
					closeHelp();
				} else {
					$popover.removeAttr('hidden');
					$toggle.attr('aria-expanded', 'true');
				}
			});

			$(document).off('click.adaSearchHelp').on('click.adaSearchHelp', function(e) {
				if ($(e.target).closest('#ada-search-help-toggle, #ada-search-help-popover').length) {
					return;
				}
				closeHelp();
			});

			$(document).off('keydown.adaSearchHelp').on('keydown.adaSearchHelp', function(e) {
				if (e.key === 'Escape' || e.keyCode === 27) {
					closeHelp();
				}
			});
		},

		setupTagAutocomplete: function() {
			const $input = $('#ada-filter-tag');
			const $list = $('#ada-tag-suggestions');
			if (!$input.length || !$list.length) {
				return;
			}

			const self = this;
			let activeIndex = -1;

			const closeList = function() {
				$list.attr('hidden', true).empty();
				$input.attr('aria-expanded', 'false');
				activeIndex = -1;
			};

			const renderList = function(matches) {
				$list.empty();
				if (!matches.length) {
					closeList();
					return;
				}

				matches.slice(0, 12).forEach(function(tag, index) {
					const $item = $('<li role="option" class="ada-tag-suggestion-item"></li>');
					$item.attr('data-index', index).attr('data-value', tag).text(tag);
					if (index === activeIndex) {
						$item.addClass('is-active').attr('aria-selected', 'true');
					}
					$list.append($item);
				});
				$list.removeAttr('hidden');
				$input.attr('aria-expanded', 'true');
			};

			const filterTags = function(query) {
				const q = (query || '').trim().toLowerCase();
				const source = self.candidateTagSuggestions || [];
				if (!q) {
					return source.slice(0, 12);
				}
				return source.filter(function(tag) {
					return tag.toLowerCase().indexOf(q) !== -1;
				});
			};

			const selectTag = function(tag) {
				$input.val(tag);
				closeList();
				$input.trigger('focus');
			};

			$input.off('.adaTagAc')
				.on('focus.adaTagAc input.adaTagAc', function() {
					activeIndex = -1;
					renderList(filterTags($input.val()));
				})
				.on('blur.adaTagAc', function() {
					// Delay so click on a suggestion still registers.
					setTimeout(closeList, 150);
				})
				.on('keydown.adaTagAc', function(e) {
					const matches = filterTags($input.val());
					const isOpen = !$list.attr('hidden') && $list.find('.ada-tag-suggestion-item').length;

					if (e.key === 'ArrowDown' || e.keyCode === 40) {
						e.preventDefault();
						if (!matches.length) {
							return;
						}
						activeIndex = Math.min(activeIndex + 1, Math.min(matches.length, 12) - 1);
						if (activeIndex < 0) {
							activeIndex = 0;
						}
						renderList(matches);
						return;
					}

					if (e.key === 'ArrowUp' || e.keyCode === 38) {
						if (!isOpen) {
							return;
						}
						e.preventDefault();
						activeIndex = Math.max(activeIndex - 1, 0);
						renderList(matches);
						return;
					}

					if ((e.key === 'Enter' || e.keyCode === 13) && isOpen && activeIndex >= 0) {
						e.preventDefault();
						e.stopPropagation();
						const value = matches[activeIndex];
						if (value) {
							selectTag(value);
						}
						return;
					}

					if (e.key === 'Escape' || e.keyCode === 27) {
						if (isOpen) {
							e.preventDefault();
							closeList();
						}
						return;
					}

					if (e.key === 'Enter' || e.keyCode === 13) {
						e.preventDefault();
						closeList();
						AdaATS.filterCandidates(e);
					}
				});

			$list.off('mousedown.adaTagAc').on('mousedown.adaTagAc', '.ada-tag-suggestion-item', function(e) {
				e.preventDefault();
				selectTag($(this).data('value'));
			});
		},

		setupEventHandlers: function() {
			// Filter candidates
			$('#ada-filter-candidates-apply').on('click', this.filterCandidates.bind(this));
			$('#ada-filter-candidates-clear').on('click', this.clearCandidateFilters.bind(this));
			$('#ada-filter-search').on('keydown', function(e) {
				if (e.key === 'Enter' || e.keyCode === 13) {
					e.preventDefault();
					AdaATS.filterCandidates(e);
				}
			});
			
			// Filter requisitions
			$('#ada-filter-requisitions-apply').on('click', this.filterRequisitions.bind(this));
			
			// Clear requisition filter
			$('#ada-filter-requisitions-clear').on('click', function() {
				$('#ada-filter-requisition-id').val('');
				$('#ada-filter-requisition-status').val('');
				AdaATS.loadRequisitions(1, false);
			});
			
			// Load more candidates
			$('#ada-load-more-candidates').on('click', function() {
				const page = $(this).data('page') || 2;
				AdaATS.loadCandidates(page, true);
			});
			
			// Load more requisitions
			$('#ada-load-more-requisitions').on('click', function() {
				const page = $(this).data('page') || 2;
				AdaATS.loadRequisitions(page, true);
			});
			
			// Update candidate status
			$('#ada-update-status').on('click', this.updateCandidateStatus.bind(this));
			
			// Submit requisition
			$('#ada-requisition-form').on('submit', this.submitRequisition.bind(this));
			
			// Spend points
			$('#ada-spend-points-form').on('submit', this.spendPoints.bind(this));
			
			// Approve requisition - use off() first to prevent duplicate handlers
			$('#ada-approve-btn').off('click').on('click', this.approveRequisition.bind(this));
			
			// Deny requisition - use off() first to prevent duplicate handlers
			$('#ada-deny-btn').off('click').on('click', this.denyRequisition.bind(this));
			
			// Candidate editing
			$('.ada-edit-toggle').on('click', this.toggleEditMode.bind(this));
			$('.ada-cancel-edit').on('click', this.cancelEditMode.bind(this));
			$('#ada-edit-contact-form').on('submit', this.saveContactInfo.bind(this));
			$('#ada-edit-application-form').on('submit', this.saveApplicationFields.bind(this));
			$('#ada-upload-resume-btn').on('click', function() {
				$('#ada-resume-upload').click();
			});
			$('#ada-resume-upload').on('change', this.uploadResume.bind(this));
			$(document).on('click', '.ada-delete-resume', this.deleteResume.bind(this));
			$(document).on('click', '.ada-parsed-resume-toggle', this.toggleParsedResume.bind(this));
			$(document).on('click', '.ada-alert-candidate-link', this.alertIncompleteCandidate.bind(this));
			
			// Email candidate modal
			$('#ada-contact-candidate-btn').on('click', this.openEmailModal.bind(this));
			$('.ada-email-modal-close, .ada-email-modal-cancel, .ada-email-modal-overlay').on('click', function(e) {
				if (e.target === this || $(e.target).hasClass('ada-email-modal-close') || $(e.target).hasClass('ada-email-modal-cancel')) {
					$('#ada-email-candidate-modal-overlay').hide();
				}
			});
			$('.ada-email-modal-container').on('click', function(e) {
				e.stopPropagation();
			});
			$('#ada-email-candidate-form').on('submit', this.sendEmailToCandidate.bind(this));
			
			// Close modal on ESC key for accessibility
			$(document).on('keydown', function(e) {
				if (e.key === 'Escape' && $('#ada-email-candidate-modal-overlay').is(':visible')) {
					$('#ada-email-candidate-modal-overlay').hide();
				}
			});
			
			// Load candidate detail from URL
			// First check for data attribute on candidate detail div
			let candidateId = $('.ada-ats-candidate-detail').data('candidate-id');
			
			// Check for ID in path (e.g., /ats/candidate/123)
			if (!candidateId) {
				const pathMatch = window.location.pathname.match(/\/ats\/candidate\/(\d+)/);
				candidateId = pathMatch ? pathMatch[1] : null;
			}
			
			// Fallback to query string (e.g., /ats/candidate?id=123)
			if (!candidateId) {
				const urlParams = new URLSearchParams(window.location.search);
				candidateId = urlParams.get('id');
			}
			
			if (candidateId) {
				this.loadCandidate(candidateId);
			}

			// Notes
			$('#ada-add-note-form').on('submit', function(e) {
				e.preventDefault();
				const candidateId = $('.ada-ats-candidate-detail').data('candidate-id');
				let noteContent = $('#ada-note-content').val();
				if (typeof AdaQuill !== 'undefined' && AdaQuill.editors['ada-note-content']) {
					noteContent = AdaQuill.getContent('ada-note-content');
				}
				if (noteContent && candidateId) {
					AdaATS.addNote(candidateId, noteContent);
				}
			});

			// Rating
			$(document).on('click', '.ada-star', function() {
				const rating = parseInt($(this).data('rating'));
				const candidateId = $('.ada-ats-candidate-detail').data('candidate-id');
				if (candidateId) {
					AdaATS.setRating(candidateId, rating);
				}
			});

			// Tags
			$('#ada-save-tags').on('click', function() {
				const candidateId = $('.ada-ats-candidate-detail').data('candidate-id');
				const tags = $('#ada-candidate-tags').val();
				if (candidateId) {
					AdaATS.saveTags(candidateId, tags);
				}
			});

			// Tag delete button (delegated event handler for dynamically added buttons)
			$(document).on('click', '.ada-tag-delete', function(e) {
				e.preventDefault();
				e.stopPropagation();
				const candidateId = parseInt($(this).data('candidate-id'));
				const tag = $(this).data('tag');
				if (candidateId && tag) {
					AdaATS.deleteTag(candidateId, tag);
				}
			});

			// Recruiter assignment
			$('#ada-save-recruiter').on('click', function() {
				const candidateId = $('.ada-ats-candidate-detail').data('candidate-id');
				const recruiterId = $('#ada-assign-recruiter').val();
				if (candidateId) {
					AdaATS.assignRecruiter(candidateId, recruiterId);
				}
			});

			// Timeline load more
			$(document).on('click', '#ada-timeline-load-more', function() {
				const page = $(this).data('page') || 2;
				const candidateId = $(this).data('candidate-id') || $('.ada-ats-candidate-detail').data('candidate-id');
				if (candidateId) {
					AdaATS.loadTimeline(candidateId, page, true);
				}
			});

			// Bulk actions
			$('#ada-bulk-action-select').on('change', function() {
				const action = $(this).val();
				$('#ada-bulk-action-options > div').hide();
				if (action === 'update_status') {
					$('#ada-bulk-status-option').show();
				} else if (action === 'assign_recruiter') {
					$('#ada-bulk-recruiter-option').show();
				} else if (action === 'assign_requisition') {
					$('#ada-bulk-requisition-option').show();
				}
				$('#ada-bulk-action-options').toggle(action !== '');
			});

			$('#ada-apply-bulk-action').on('click', function() {
				const selectedIds = [];
				$('.ada-candidate-checkbox:checked').each(function() {
					selectedIds.push(parseInt($(this).data('candidate-id')));
				});

				if (selectedIds.length === 0) {
					adaAlert('Please select at least one candidate');
					return;
				}

				const action = $('#ada-bulk-action-select').val();
				if (!action) {
					adaAlert('Please select an action');
					return;
				}

				let actionData = {};
				if (action === 'update_status') {
					actionData.status = $('#ada-bulk-status').val();
				} else if (action === 'assign_recruiter') {
					actionData.recruiter_id = $('#ada-bulk-recruiter').val();
				} else if (action === 'assign_requisition') {
					actionData.requisition_id = $('#ada-bulk-requisition').val();
				}

				AdaATS.bulkUpdate(selectedIds, action, actionData);
			});

			$('#ada-cancel-bulk-action').on('click', function() {
				AdaATS.hideBulkActions();
			});

			// Export
			$('#ada-export-candidates').on('click', function() {
				AdaATS.exportCandidates();
			});

			// Candidate checkboxes for bulk actions
			$(document).on('change', '.ada-candidate-checkbox', function() {
				const checkedCount = $('.ada-candidate-checkbox:checked').length;
				if (checkedCount > 0) {
					AdaATS.showBulkActions();
				} else {
					AdaATS.hideBulkActions();
				}
			});
		},

		loadCandidates: function(page, append) {
			if (!$('#ada-candidates-list').length) {
				return;
			}

			// Check if adaATS is defined
			if (typeof adaATS === 'undefined' || !adaATS.ajaxUrl || !adaATS.ajaxNonce) {
				$('#ada-candidates-list').html('<p>Error: AJAX not configured</p>');
				return;
			}

			page = page || 1;
			append = append || false;

			// Get current filters
			const requisitionId = $('#ada-filter-requisition-id').val() || '';
			// Status filter removed - status is now per-requisition
			const search = $('#ada-filter-search').val() || '';
			const tag = $('#ada-filter-tag').val() || '';
			const recruiterId = $('#ada-filter-recruiter').val() || '';

			$.ajax({
				url: adaATS.ajaxUrl,
				type: 'POST',
				data: {
					action: 'ada_get_candidates',
					nonce: adaATS.ajaxNonce,
					requisition_id: requisitionId,
					status: '', // Status filter removed
					search: search,
					tag: tag,
					recruiter_id: recruiterId,
					page: page,
				},
				success: function(response) {
					if (response.success) {
						if (append && response.data.candidates) {
							AdaATS.appendCandidates(response.data.candidates);
						} else {
							AdaATS.renderCandidates(response.data);
						}
						
						// Show/hide load more button
						if (response.data && response.data.has_more) {
							$('#ada-candidates-load-more').show();
							$('#ada-load-more-candidates').data('page', page + 1);
						} else {
							$('#ada-candidates-load-more').hide();
						}
					} else {
						if (!append) {
							const errorMsg = response.data && response.data.message ? this.escapeHtml(response.data.message) : 'Unknown error';
							$('#ada-candidates-list').html('<p>Error loading candidates: ' + errorMsg + '</p>');
						}
					}
				},
				error: function(xhr, status, error) {
					if (!append) {
						console.error('Error loading candidates:', status, error, xhr);
						$('#ada-candidates-list').html('<p>Error loading candidates. Please check console for details.</p>');
					}
				}
			});
		},

		filterCandidates: function(e) {
			if (e) {
				e.preventDefault();
			}
			// Reset to page 1 when filtering
			AdaATS.loadCandidates(1, false);
		},

		clearCandidateFilters: function() {
			$('#ada-filter-requisition-id').val('');
			// Status filter removed
			// $('#ada-filter-status').val('');
			$('#ada-filter-search').val('');
			$('#ada-filter-tag').val('');
			$('#ada-filter-recruiter').val('');
			this.loadCandidates(1, false);
		},

		renderCandidates: function(data) {
			const candidates = data.candidates || data;
			
			if (!candidates || candidates.length === 0) {
				$('#ada-candidates-list').html('<p>No candidates found</p>');
				$('#ada-candidates-load-more').hide();
				return;
			}

			let html = '';
			const canEdit = adaATS.canEdit || false;
			const self = this;
			candidates.forEach(function(candidate) {
				// Round average rating to nearest integer for display
				const displayRating = candidate.rating ? Math.round(candidate.rating) : 0;
				const ratingStars = displayRating > 0 ? '★'.repeat(displayRating) + '☆'.repeat(5 - displayRating) : '';
			let tags = Array.isArray(candidate.tags) ? candidate.tags : (candidate.tags ? [candidate.tags] : []);
			// Filter out any serialized PHP strings that might have slipped through
			tags = tags.filter(t => {
				if (typeof t !== 'string') return false;
				// Check if it looks like a serialized PHP string
				if (/^a:\d+:\{/.test(t)) return false;
				return t.trim().length > 0;
			});
				const tagsHtml = tags.length > 0 
				? self.renderTags(tags, candidate.id, false) 
					: '';
				const checkbox = canEdit ? `<input type="checkbox" class="ada-candidate-checkbox" data-candidate-id="${candidate.id}">` : '';
				// Show incomplete application indicator
				const incompleteBadge = candidate.application_incomplete 
					? '<span class="ada-incomplete-badge">⚠ Incomplete Application</span>' 
					: '';
				html += `
					<div class="ada-ats-candidate-item">
						${checkbox}
						<div class="ada-candidate-content">
							<h3>
								<a href="/ats/candidate/${candidate.id}">${self.escapeHtml(candidate.name || 'Unnamed')}</a>
								${incompleteBadge}
								${ratingStars ? '<span class="ada-candidate-rating-inline">' + ratingStars + '</span>' : ''}
							</h3>
							<!-- Status removed - status is now per-requisition, shown only on detail page -->
							${candidate.email ? '<p>Email: ' + self.escapeHtml(candidate.email) + '</p>' : ''}
							${tagsHtml}
						</div>
					</div>
				`;
			});

			$('#ada-candidates-list').html(html);
		},

		appendCandidates: function(candidates) {
			if (!candidates || candidates.length === 0) {
				return;
			}

			const canEdit = adaATS.canEdit || false;
			const self = this;
			let html = '';
			candidates.forEach(function(candidate) {
				// Round average rating to nearest integer for display
				const displayRating = candidate.rating ? Math.round(candidate.rating) : 0;
				const ratingStars = displayRating > 0 ? '★'.repeat(displayRating) + '☆'.repeat(5 - displayRating) : '';
			let tags = Array.isArray(candidate.tags) ? candidate.tags : (candidate.tags ? [candidate.tags] : []);
			// Filter out any serialized PHP strings that might have slipped through
			tags = tags.filter(t => {
				if (typeof t !== 'string') return false;
				// Check if it looks like a serialized PHP string
				if (/^a:\d+:\{/.test(t)) return false;
				return t.trim().length > 0;
			});
				const tagsHtml = tags.length > 0 
				? self.renderTags(tags, candidate.id, false) 
					: '';
				const checkbox = canEdit ? `<input type="checkbox" class="ada-candidate-checkbox" data-candidate-id="${candidate.id}">` : '';
				// Show incomplete application indicator
				const incompleteBadge = candidate.application_incomplete 
					? '<span class="ada-incomplete-badge">⚠ Incomplete Application</span>' 
					: '';
				html += `
					<div class="ada-ats-candidate-item">
						${checkbox}
						<div class="ada-candidate-content">
							<h3>
								<a href="/ats/candidate/${candidate.id}">${self.escapeHtml(candidate.name || 'Unnamed')}</a>
								${incompleteBadge}
								${ratingStars ? '<span class="ada-candidate-rating-inline">' + ratingStars + '</span>' : ''}
							</h3>
							<!-- Status removed - status is now per-requisition, shown only on detail page -->
							${candidate.email ? '<p>Email: ' + self.escapeHtml(candidate.email) + '</p>' : ''}
							${tagsHtml}
						</div>
					</div>
				`;
			});

			$('#ada-candidates-list').append(html);
		},

		loadCandidate: function(candidateId, requisitionId) {
			// Check if adaATS is defined
			if (typeof adaATS === 'undefined' || !adaATS.ajaxUrl || !adaATS.ajaxNonce) {
				$('#ada-candidate-loading').html('<p>Error: AJAX not configured</p>');
				return;
			}

			// If no requisition_id provided, first load candidate to get requisitions, then reload with oldest
			if (!requisitionId) {
				$.ajax({
					url: adaATS.ajaxUrl,
					type: 'POST',
					data: {
						action: 'ada_get_candidate',
						nonce: adaATS.ajaxNonce,
						candidate_id: candidateId,
						requisition_id: 0,
					},
					success: function(response) {
						if (response.success) {
							const candidate = response.data;
							// If candidate has requisitions, automatically load with oldest requisition
							if (candidate.requisitions && candidate.requisitions.length > 0) {
								// Sort by date and use oldest
								const sorted = candidate.requisitions.slice().sort(function(a, b) {
									const dateA = a.post_date ? new Date(a.post_date) : new Date(0);
									const dateB = b.post_date ? new Date(b.post_date) : new Date(0);
									return dateA - dateB; // Oldest first
								});
								const oldestReqId = sorted[0].id;
								// Reload with oldest requisition to get proper status
								AdaATS.loadCandidate(candidateId, oldestReqId);
							} else {
								// No requisitions, just render as-is
								AdaATS.renderCandidate(candidate);
							}
						} else {
							$('#ada-candidate-loading').html('<p>Error loading candidate</p>');
						}
					},
					error: function() {
						$('#ada-candidate-loading').html('<p>Error loading candidate</p>');
					}
				});
				return;
			}

			// Load candidate with specific requisition_id
			$.ajax({
				url: adaATS.ajaxUrl,
				type: 'POST',
				data: {
					action: 'ada_get_candidate',
					nonce: adaATS.ajaxNonce,
					candidate_id: candidateId,
					requisition_id: requisitionId,
				},
				success: function(response) {
					if (response.success) {
						AdaATS.renderCandidate(response.data);
					} else {
						$('#ada-candidate-loading').html('<p>Error loading candidate</p>');
					}
				},
				error: function() {
					$('#ada-candidate-loading').html('<p>Error loading candidate</p>');
				}
			});
		},

		loadCandidateForRequisition: function(candidateId, requisitionId) {
			// Load candidate data for a specific requisition
			this.loadCandidate(candidateId, requisitionId);
		},

		renderCandidate: function(candidate) {
			$('#ada-candidate-loading').hide();
			$('#ada-candidate-content').show();
			
			$('#ada-candidate-name').text(candidate.name || 'Unnamed');
			
			// Render rating in header (big stars) - show average rating
			if (candidate.rating !== undefined && candidate.rating > 0) {
				// Round average to nearest integer for display
				const displayRating = Math.round(candidate.rating);
				this.updateRatingDisplay(displayRating, '#ada-candidate-rating-header');
			} else {
				this.updateRatingDisplay(0, '#ada-candidate-rating-header');
			}
			
			// Contact info
			$('#ada-candidate-email').text(candidate.email || 'N/A');
			$('#ada-candidate-phone').text(candidate.phone || 'N/A');
			$('#ada-edit-email').val(candidate.email || '');
			$('#ada-edit-phone').val(candidate.phone || '');
			
			// Determine which requisition to use - prefer current, otherwise use oldest
			let currentReqId = candidate.current_requisition_id;
			if (!currentReqId && candidate.requisitions && candidate.requisitions.length > 0) {
				// Sort by date and use oldest
				const sorted = candidate.requisitions.slice().sort(function(a, b) {
					const dateA = a.post_date ? new Date(a.post_date) : new Date(0);
					const dateB = b.post_date ? new Date(b.post_date) : new Date(0);
					return dateA - dateB; // Oldest first
				});
				currentReqId = sorted[0].id;
			}
			
			// If we have a requisition ID, load it now (before renderCandidateRequisitions auto-loads)
			// This ensures status and timeline are loaded for the oldest req
			if (currentReqId) {
				// Get candidate status - use requisition status, then global status
				const status = candidate.requisition_status || candidate.status;
				
				// Set the status in the select box (will default to first available if empty/invalid)
				this.setCandidateStatus(status, currentReqId);
			}
			
			// Render application fields (wrap in try-catch to prevent blocking other sections)
			try {
				this.renderApplicationFields(candidate);
			} catch (error) {
				console.error('Error rendering application fields:', error);
				$('#ada-candidate-application').html('<p>Error loading application fields</p>');
			}
			
			// Render requisitions (always render, even if other sections fail)
			try {
				this.renderCandidateRequisitions(candidate);
			} catch (error) {
				console.error('Error rendering requisitions:', error);
				$('#ada-candidate-requisitions').html('<p>Error loading requisitions</p>');
			}
			
			// Render resume
			this.renderResume(candidate);
			
			// Render notes
			if (candidate.notes) {
				this.renderNotes(candidate.notes);
			}
			
			// Render tags
			let tags = Array.isArray(candidate.tags) ? candidate.tags : (candidate.tags ? [candidate.tags] : []);
			// Filter out any serialized PHP strings that might have slipped through
			tags = tags.filter(t => {
				if (typeof t !== 'string') return false;
				// Check if it looks like a serialized PHP string
				if (/^a:\d+:\{/.test(t)) return false;
				return t.trim().length > 0;
			});
			// Display existing tags above input (don't populate input box)
			if (tags.length > 0) {
				const canEdit = adaATS.canEdit || false;
				const tagsHtml = this.renderTags(tags, candidate.id, canEdit);
				$('#ada-candidate-tags-display').html(tagsHtml);
			} else {
				$('#ada-candidate-tags-display').html('');
			}
			// Clear the input box (it's for new tags only)
			$('#ada-candidate-tags').val('');
			
			// Render assigned recruiter
			if (candidate.assigned_recruiter) {
				$('#ada-assign-recruiter').val(candidate.assigned_recruiter);
			}
			
			// Load timeline — prefer per-requisition (merged with global server-side); avoid treating [] as truthy.
			const timeline = (candidate.requisition_timeline && candidate.requisition_timeline.length)
				? candidate.requisition_timeline
				: (candidate.timeline && candidate.timeline.length ? candidate.timeline : []);
			if (timeline.length > 0) {
				this.renderTimeline(timeline, false);
			} else {
				this.loadTimeline(candidate.id, 1, false);
			}
			
			// Store candidate data for editing
			this.currentCandidate = candidate;
		},

		renderApplicationFields: function(candidate) {
			// Get application fields from settings
			const applicationFields = adaATS.applicationFields || [];
			const self = this;
			
			let viewHtml = '';
			let editHtml = '';
			
			applicationFields.forEach(function(field) {
				const fieldName = field.name || '';
				const fieldLabel = field.label || fieldName;
				const normalizedName = String(fieldName).toLowerCase();
				const isResumeField = normalizedName === 'resume' || normalizedName === 'resume_url' || normalizedName === 'resume_field' || (field.type === 'file' && normalizedName.includes('resume'));
				
				// Skip name, email, and phone: they belong to Contact Information.
				// Skip resume fields: the Resume section already has the view link.
				if (fieldName === 'name' || fieldName === 'email' || fieldName === 'phone' || isResumeField) {
					return;
				}
				
				const fieldValue = candidate[fieldName] || '';
				const safeLabel = self.escapeHtml(fieldLabel);
				const safeName = self.escapeHtml(fieldName);
				
				// View mode - Quill HTML is stored via wp_kses_post server-side; plain text is escaped.
				const isHTML = fieldValue && (String(fieldValue).includes('<') || String(fieldValue).includes('&lt;'));
				const displayValue = fieldValue
					? (isHTML ? fieldValue : self.escapeHtml(String(fieldValue)))
					: 'N/A';
				
				// Block HTML cannot live inside a paragraph/span, or the browser
				// lifts lists and paragraphs out of the formatted-text wrapper.
				if (isHTML && displayValue !== 'N/A') {
					viewHtml += `
						<div class="ada-application-field">
							<strong>${safeLabel}:</strong>
							<div class="ada-field-value ada-formatted-text" data-field="${safeName}">${displayValue}</div>
						</div>
					`;
				} else {
					viewHtml += `
						<p><strong>${safeLabel}:</strong> <span class="ada-field-value ada-formatted-text" data-field="${safeName}">${displayValue}</span></p>
					`;
				}
				
				// Edit mode
				let inputHtml = '';
				if (field.type === 'textarea') {
					inputHtml = `<textarea name="${safeName}" id="ada-edit-${safeName}" class="ada-edit-field ada-quill-editor" data-field="${safeName}">${self.escapeHtml(String(fieldValue))}</textarea>`;
				} else if (field.type === 'select') {
					const options = Array.isArray(field.options) ? field.options : (field.options || '').split('\n').filter(opt => opt.trim());
					inputHtml = `<select name="${safeName}" class="ada-edit-field" data-field="${safeName}">`;
					inputHtml += '<option value="">-- Select --</option>';
					options.forEach(function(opt) {
						const optValue = typeof opt === 'string' ? opt.trim() : opt;
						const safeOpt = self.escapeHtml(String(optValue));
						inputHtml += `<option value="${safeOpt}" ${fieldValue === optValue ? 'selected' : ''}>${safeOpt}</option>`;
					});
					inputHtml += '</select>';
				} else if (field.type === 'checkbox') {
					inputHtml = `<input type="checkbox" name="${safeName}" class="ada-edit-field" data-field="${safeName}" ${fieldValue ? 'checked' : ''} value="1">`;
				} else {
					const inputType = field.type === 'email' ? 'email' : field.type === 'number' ? 'number' : field.type === 'date' ? 'date' : field.type === 'url' ? 'url' : 'text';
					inputHtml = `<input type="${inputType}" name="${safeName}" class="ada-edit-field" data-field="${safeName}" value="${self.escapeHtml(String(fieldValue))}">`;
				}
				
				editHtml += `
					<label>
						${safeLabel}:
						${inputHtml}
					</label>
				`;
			});
			
			if (!viewHtml) {
				viewHtml = '<p>No application fields</p>';
			}
			
			$('#ada-candidate-application').html(viewHtml);
			$('#ada-application-fields-edit').html(editHtml || '<p>No editable fields</p>');
			
			// Initialize Quill editors for textareas
			setTimeout(function() {
				if (typeof AdaQuill !== 'undefined') {
					AdaQuill.initTextareas();
				}
			}, 100);
		},

		renderCandidateRequisitions: function(candidate) {
			// Ensure requisitions is an array
			let requisitions = candidate.requisitions;
			if (!requisitions) {
				requisitions = [];
			}
			if (!Array.isArray(requisitions)) {
				// If it's not an array, try to convert it
				if (typeof requisitions === 'object' && requisitions !== null) {
					requisitions = Object.values(requisitions);
				} else {
					requisitions = [];
				}
			}
			
			if (requisitions.length === 0) {
				$('#ada-candidate-requisitions').html('<p>No requisitions found</p>');
				return;
			}
			
			// Sort requisitions by date (oldest first)
			const sortedRequisitions = requisitions.slice().sort(function(a, b) {
				const dateA = a.post_date ? new Date(a.post_date) : new Date(0);
				const dateB = b.post_date ? new Date(b.post_date) : new Date(0);
				return dateA - dateB; // Oldest first
			});
			
			// Get oldest requisition ID for default selection
			const oldestReqId = sortedRequisitions.length > 0 ? sortedRequisitions[0].id : null;
			
			// Check if there's already a selected requisition (preserve user's selection)
			const existingSelect = $('#ada-requisition-select');
			const currentlySelectedReqId = existingSelect.length > 0 ? existingSelect.val() : null;
			
			// Determine which requisition to select:
			// 1. Use candidate's current_requisition_id if set (from backend response)
			// 2. Use tracked currentSelectedRequisitionId if set
			// 3. Preserve user's current selection from DOM if valid
			// 4. Otherwise use oldest
			let selectedReqId = oldestReqId;
			const candidateCurrentReqId = candidate.current_requisition_id;
			
			if (candidateCurrentReqId && requisitions.some(function(r) { return r.id == candidateCurrentReqId; })) {
				// Use the requisition that was just loaded
				selectedReqId = candidateCurrentReqId;
				this.currentSelectedRequisitionId = candidateCurrentReqId;
			} else if (this.currentSelectedRequisitionId && requisitions.some(function(r) { return r.id == this.currentSelectedRequisitionId; }.bind(this))) {
				// Use tracked selection
				selectedReqId = this.currentSelectedRequisitionId;
			} else if (currentlySelectedReqId && requisitions.some(function(r) { return r.id == currentlySelectedReqId; })) {
				// Preserve user's selection if it's valid
				selectedReqId = currentlySelectedReqId;
				this.currentSelectedRequisitionId = currentlySelectedReqId;
			} else if (oldestReqId) {
				// Use oldest as default
				selectedReqId = oldestReqId;
				this.currentSelectedRequisitionId = oldestReqId;
			}
			
			let html = '<div class="ada-requisitions-list">';
			html += '<label for="ada-requisition-select" style="display: block; margin-bottom: 0.5rem;">';
			html += '<strong>' + this.escapeHtml('View Requisition:') + '</strong>';
			html += '<select id="ada-requisition-select" class="ada-ats-input" style="margin-left: 0.5rem; max-width: 400px;">';
			html += '<option value="">-- Select a requisition --</option>';
			
			sortedRequisitions.forEach(function(req) {
				const reqTitle = req.title || 'Requisition #' + req.id;
				const reqStatus = req.status || 'unknown';
				const recruiterInfo = req.assigned_recruiter_name ? ' - Recruiter: ' + this.escapeHtml(req.assigned_recruiter_name) : '';
				const selected = req.id == selectedReqId ? ' selected' : '';
				html += '<option value="' + req.id + '"' + selected + '>';
				html += 'Req #' + req.id + ': ' + this.escapeHtml(reqTitle) + ' (' + this.escapeHtml(reqStatus) + ')' + recruiterInfo;
				html += '</option>';
			}.bind(this));
			
			html += '</select>';
			html += '</label>';
			html += '<p style="margin-top: 0.5rem; font-size: 0.9rem; opacity: 0.8;">';
			html += this.escapeHtml('This candidate has applied to ' + requisitions.length + ' requisition' + (requisitions.length > 1 ? 's' : '') + '.');
			html += '</p>';
			html += '</div>';
			
			$('#ada-candidate-requisitions').html(html);
			
			// Explicitly set the selected value after regenerating HTML to ensure it persists
			if (selectedReqId) {
				$('#ada-requisition-select').val(selectedReqId);
			}
			
			// Auto-load selected requisition when this render has no per-req status/timeline yet.
			// Capture prior selection before oldestReqId was assigned to currentSelectedRequisitionId above.
			const wasAlreadyLoaded = candidateCurrentReqId && candidateCurrentReqId == selectedReqId;
			const hasRequisitionStatus = candidate.requisition_status !== undefined && candidate.requisition_status !== null;
			const needsReqReload = selectedReqId && !hasRequisitionStatus && !wasAlreadyLoaded
				&& !(candidate.requisition_timeline && candidate.requisition_timeline.length);

			if (needsReqReload) {
				const candidateId = $('.ada-ats-candidate-detail').data('candidate-id');
				if (candidateId) {
					AdaATS.loadCandidateForRequisition(candidateId, selectedReqId);
				}
			}
			
			// Handle requisition selection - load candidate data for that requisition
			$('#ada-requisition-select').off('change').on('change', function() {
				const reqId = $(this).val();
				const candidateId = $('.ada-ats-candidate-detail').data('candidate-id');
				if (reqId && candidateId) {
					// Track the selected requisition
					AdaATS.currentSelectedRequisitionId = reqId;
					// Load candidate data for this specific requisition
					AdaATS.loadCandidateForRequisition(candidateId, reqId);
				}
			});
		},

		renderResume: function(candidate) {
			let html = '';
			
			// Show incomplete application status
			if (candidate.application_incomplete) {
				html += '<div class="ada-incomplete-application-notice">';
				html += '<strong>⚠ ' + this.escapeHtml('Incomplete Application') + '</strong><br>';
				html += '<span>' + this.escapeHtml('This candidate uploaded a resume but did not complete the full application form.') + '</span><br>';
				html += '<a href="#" class="ada-alert-candidate-link" data-candidate-id="' + candidate.id + '">' + this.escapeHtml('Alert Candidate') + '</a>';
				html += '</div>';
			}
			
			if (candidate.resume_url) {
				html += '<p><a href="' + this.escapeHtml(this.gatedResumeUrl(candidate.resume_url)) + '" target="_blank" rel="noopener noreferrer" class="ada-resume-link">View Resume</a></p>';
				html += this.renderParsedResume(candidate);
				
				if (adaATS.canEdit) {
					html += '<button type="button" class="ada-ats-button ada-delete-resume" style="margin-top: 1rem;">Delete Resume</button>';
				}
			} else {
				html += '<p>No resume uploaded</p>';
			}
			
			$('#ada-candidate-resume').html(html);
		},

		hasParsedResumeSections: function(sections) {
			if (!sections || typeof sections !== 'object') {
				return false;
			}

			return ['beginning', 'experience', 'education', 'other'].some(function(key) {
				return sections[key] && String(sections[key]).trim();
			});
		},

		renderParsedResume: function(candidate) {
			const sections = candidate.parsed_resume_sections;
			const hasSections = this.hasParsedResumeSections(sections);
			const fallbackText = candidate.parsed_resume_text ? String(candidate.parsed_resume_text).trim() : '';

			if (!hasSections && !fallbackText) {
				return '';
			}

			const sectionLabels = {
				beginning: 'Beginning',
				experience: 'Work Experience',
				education: 'Education',
				other: 'Other'
			};
			let bodyHtml = '';

			if (hasSections) {
				['beginning', 'experience', 'education', 'other'].forEach(function(key) {
					const sectionText = sections[key] ? String(sections[key]).trim() : '';
					if (!sectionText) {
						return;
					}

					bodyHtml += '<section class="ada-parsed-resume-section">';
					bodyHtml += '<h4>' + this.escapeHtml(sectionLabels[key]) + '</h4>';
					bodyHtml += '<div class="ada-parsed-resume-section-body">' + this.escapeHtml(sectionText) + '</div>';
					bodyHtml += '</section>';
				}.bind(this));
			} else {
				bodyHtml += '<div class="ada-parsed-resume-section-body">' + this.escapeHtml(fallbackText) + '</div>';
			}

			let html = '<div class="ada-parsed-resume">';
			html += '<button type="button" class="ada-parsed-resume-toggle" aria-expanded="false" aria-controls="ada-parsed-resume-panel">';
			html += this.escapeHtml('Show parsed resume');
			html += '</button>';
			html += '<div id="ada-parsed-resume-panel" class="ada-parsed-resume-text" hidden>';
			html += bodyHtml;
			html += '</div>';
			html += '</div>';

			return html;
		},

		toggleParsedResume: function(e) {
			e.preventDefault();

			const $toggle = $(e.currentTarget);
			const panelId = $toggle.attr('aria-controls');
			const $panel = panelId ? $('#' + panelId) : $();
			if (!$panel.length) {
				return;
			}

			const expanded = $toggle.attr('aria-expanded') === 'true';
			$toggle.attr('aria-expanded', expanded ? 'false' : 'true');
			$toggle.text(expanded ? 'Show parsed resume' : 'Hide parsed resume');

			if (expanded) {
				$panel.attr('hidden', true);
			} else {
				$panel.removeAttr('hidden');
			}
		},

		renderTimeline: function(timeline, append) {
			append = append || false;
			
			if (!timeline || !Array.isArray(timeline) || timeline.length === 0) {
				if (!append) {
					$('#ada-candidate-timeline').html('<p>No timeline events</p>');
				}
				return;
			}
			
				let timelineHtml = '';
				timeline.forEach(function(event) {
					if (!event || typeof event !== 'object') {
						return; // Skip invalid events
					}
					
					const user = event.user_name || event.user_id || 'System';
					let formattedDate = 'Unknown date';
					
					if (event.time) {
						try {
							const date = new Date(event.time);
							if (!isNaN(date.getTime())) {
								formattedDate = date.toLocaleDateString() + ' ' + date.toLocaleTimeString();
							} else {
								// Fallback: try to format MySQL datetime string
								formattedDate = event.time;
							}
						} catch (e) {
							formattedDate = event.time || 'Unknown date';
						}
					}
					
					const actionLabel = event.action ? event.action.replace(/_/g, ' ').replace(/\b\w/g, l => l.toUpperCase()) : 'Event';
					
					timelineHtml += `
						<div class="ada-ats-timeline-item">
						<strong>${this.escapeHtml(actionLabel)}</strong>
						<p><strong>By:</strong> ${this.escapeHtml(user)} | <strong>Date:</strong> ${this.escapeHtml(formattedDate)}</p>
						${event.notes ? '<p>' + this.escapeHtml(event.notes) + '</p>' : ''}
						</div>
					`;
			}.bind(this));
				
			if (append) {
				$('#ada-candidate-timeline').append(timelineHtml);
			} else {
					$('#ada-candidate-timeline').html(timelineHtml);
			}
		},

		loadTimeline: function(candidateId, page, append) {
			if (typeof adaATS === 'undefined' || !adaATS.ajaxUrl || !adaATS.ajaxNonce) {
				if (!append) {
					$('#ada-candidate-timeline').html('<p>Error: AJAX not configured</p>');
				}
				return;
			}

			page = page || 1;
			append = append || false;

			const reqId = this.currentSelectedRequisitionId || $('#ada-requisition-select').val() || 0;

			$.ajax({
				url: adaATS.ajaxUrl,
				type: 'POST',
				data: {
					action: 'ada_get_candidate_timeline',
					nonce: adaATS.ajaxNonce,
					candidate_id: candidateId,
					requisition_id: reqId,
					page: page,
				},
				success: function(response) {
					if (response.success && response.data) {
						AdaATS.renderTimeline(response.data.timeline, append);
						
						// Show/hide load more button
						if (response.data.has_more) {
							if ($('#ada-timeline-load-more').length === 0) {
								$('#ada-candidate-timeline').after('<button type="button" id="ada-timeline-load-more" class="ada-ats-button" style="margin-top: 1rem;">Load More Timeline Events</button>');
							}
							$('#ada-timeline-load-more').data('page', page + 1).data('candidate-id', candidateId).show();
				} else {
							$('#ada-timeline-load-more').hide();
				}
			} else {
						if (!append) {
				$('#ada-candidate-timeline').html('<p>No timeline events</p>');
			}
					}
				},
				error: function() {
					if (!append) {
						$('#ada-candidate-timeline').html('<p>Error loading timeline</p>');
					}
				}
			});
		},

		updateCandidateStatus: function(e) {
			e.preventDefault();
			
			if (typeof adaATS === 'undefined' || !adaATS.ajaxUrl || !adaATS.ajaxNonce) {
				adaAlert('Error: AJAX not configured');
				return;
			}

			// Get candidate ID using the helper function or from data attribute
			let candidateId = this.getCandidateId();
			
			const status = $('#ada-candidate-status-select').val();

			if (!candidateId || !status) {
				adaAlert('Invalid data');
				return;
			}

			// Get requisition ID from status select or requisition select
			const requisitionId = $('#ada-candidate-status-select').data('requisition-id') || $('#ada-requisition-select').val();
			
			if (!requisitionId) {
				adaAlert('Please select a requisition first', 'Error');
				return;
			}

			$.ajax({
				url: adaATS.ajaxUrl,
				type: 'POST',
				data: {
					action: 'ada_update_candidate_status',
					nonce: adaATS.ajaxNonce,
					candidate_id: candidateId,
					status: status,
					requisition_id: requisitionId,
				},
				success: function(response) {
					if (response.success) {
						// Reload candidate for this requisition (which will reload timeline)
						AdaATS.loadCandidate(candidateId, requisitionId);
						adaAlert('Status updated');
					} else {
						adaAlert('Error: ' + (response.data.message || 'Unknown error'));
					}
				},
				error: function() {
					adaAlert('Error updating status');
				}
			});
		},

		loadRequisitions: function(page, append) {
			if (!$('#ada-requisitions-list').length) {
				return;
			}

			// Check if adaATS is defined
			if (typeof adaATS === 'undefined' || !adaATS.ajaxUrl || !adaATS.ajaxNonce) {
				$('#ada-requisitions-list').html('<p>Error: AJAX not configured</p>');
				return;
			}

			page = page || 1;
			append = append || false;

			// Get filters
			const requisitionId = $('#ada-filter-requisition-id').val() || '';
			const status = $('#ada-filter-requisition-status').val() || '';
			const hiringManagerId = $('#ada-filter-hiring-manager').val() || '';

			$.ajax({
				url: adaATS.ajaxUrl,
				type: 'POST',
				data: {
					action: 'ada_get_requisitions',
					nonce: adaATS.ajaxNonce,
					requisition_id: requisitionId,
					status: status,
					hiring_manager_id: hiringManagerId,
					page: page,
				},
				success: function(response) {
					if (response.success) {
						if (append && response.data.requisitions) {
							AdaATS.appendRequisitions(response.data.requisitions);
						} else {
							AdaATS.renderRequisitions(response.data);
						}
						
						// Show/hide load more button
						if (response.data.has_more) {
							$('#ada-requisitions-load-more').show();
							$('#ada-load-more-requisitions').data('page', page + 1);
						} else {
							$('#ada-requisitions-load-more').hide();
						}
					} else {
						if (!append) {
							$('#ada-requisitions-list').html('<p>Error loading requisitions</p>');
						}
					}
				},
				error: function() {
					if (!append) {
						$('#ada-requisitions-list').html('<p>Error loading requisitions</p>');
					}
				}
			});
		},

		filterRequisitions: function(e) {
			e.preventDefault();
			// Reset to page 1 when filtering
			AdaATS.loadRequisitions(1, false);
		},

		renderRequisitions: function(data) {
			const requisitions = data.requisitions || data;
			
			if (!requisitions || requisitions.length === 0) {
				$('#ada-requisitions-list').html('<p>No requisitions found</p>');
				$('#ada-requisitions-load-more').hide();
				return;
			}

			let html = '';
			requisitions.forEach(function(requisition) {
				html += `
					<div class="ada-ats-requisition-item">
						<h3><a href="/ats/requisition/${requisition.id}">#${requisition.id} - ${this.escapeHtml(requisition.title || 'Untitled')}</a></h3>
						<p>Status: ${this.escapeHtml(requisition.status || 'N/A')}</p>
						${requisition.hiring_manager_name ? '<p><strong>Hiring Manager:</strong> ' + this.escapeHtml(requisition.hiring_manager_name) + '</p>' : ''}
						${requisition.assigned_recruiter_name ? '<p><strong>Assigned Recruiter:</strong> ' + this.escapeHtml(requisition.assigned_recruiter_name) + '</p>' : ''}
						${requisition.location ? '<p>Location: ' + this.escapeHtml(requisition.location) + '</p>' : ''}
						${requisition.department ? '<p>Department: ' + this.escapeHtml(requisition.department) + '</p>' : ''}
						${requisition.salary_range ? '<p>Salary Range: ' + this.escapeHtml(requisition.salary_range) + '</p>' : ''}
					</div>
				`;
			}.bind(this));

			$('#ada-requisitions-list').html(html);
		},

		appendRequisitions: function(requisitions) {
			if (!requisitions || requisitions.length === 0) {
				return;
			}

			let html = '';
			requisitions.forEach(function(requisition) {
				html += `
					<div class="ada-ats-requisition-item">
						<h3><a href="/ats/requisition/${requisition.id}">#${requisition.id} - ${this.escapeHtml(requisition.title || 'Untitled')}</a></h3>
						<p>Status: ${this.escapeHtml(requisition.status || 'N/A')}</p>
						${requisition.hiring_manager_name ? '<p><strong>Hiring Manager:</strong> ' + this.escapeHtml(requisition.hiring_manager_name) + '</p>' : ''}
						${requisition.assigned_recruiter_name ? '<p><strong>Assigned Recruiter:</strong> ' + this.escapeHtml(requisition.assigned_recruiter_name) + '</p>' : ''}
						${requisition.location ? '<p>Location: ' + this.escapeHtml(requisition.location) + '</p>' : ''}
						${requisition.department ? '<p>Department: ' + this.escapeHtml(requisition.department) + '</p>' : ''}
						${requisition.salary_range ? '<p>Salary Range: ' + this.escapeHtml(requisition.salary_range) + '</p>' : ''}
					</div>
				`;
			}.bind(this));

			$('#ada-requisitions-list').append(html);
		},

		submitRequisition: function(e) {
			e.preventDefault();
			
			// Build form data dynamically from all fields in the form
			const formData = {};
			const form = $('#ada-requisition-form');
			
			// Get all form fields dynamically
			form.find('input, select, textarea').each(function() {
				const $field = $(this);
				const fieldName = $field.attr('name');
				const fieldType = $field.attr('type');
				
				if (!fieldName) {
					return; // Skip fields without names
				}
				
				let fieldValue;
				
				// Handle different field types
				if (fieldType === 'checkbox') {
					fieldValue = $field.is(':checked') ? '1' : '';
				} else if (fieldType === 'file') {
					// File uploads need special handling - skip for now
					// (would need to use FormData instead of JSON)
					return;
				} else if ($field.hasClass('ada-quill-editor')) {
					// Handle Quill editor fields
					const editorId = $field.attr('id');
					if (typeof AdaQuill !== 'undefined' && AdaQuill.editors && AdaQuill.editors[editorId]) {
						fieldValue = AdaQuill.getContent(editorId);
					} else {
						fieldValue = $field.val();
					}
				} else {
					fieldValue = $field.val();
				}
				
				// Only include fields with values (unless required)
				if (fieldValue || $field.prop('required')) {
					formData[fieldName] = fieldValue || '';
				}
			});

			$.ajax({
				url: adaATS.apiUrl + 'requisition/submit',
				type: 'POST',
				contentType: 'application/json',
				data: JSON.stringify(formData),
				headers: {
					'X-WP-Nonce': adaATS.nonce,
				},
				success: function(response) {
					if (response.success) {
						adaAlert('Requisition submitted successfully').then(function() {
							// Redirect to dashboard after successful submission
							// adaATS.apiUrl is like: http://localhost:10013/wp-json/ada/v1/
							// We need: http://localhost:10013/ats/dashboard
							const baseUrl = adaATS.apiUrl.replace(/\/wp-json\/ada\/v1\/?$/, '');
							window.location.href = baseUrl + '/ats/dashboard';
						});
					} else {
						adaAlert('Error: ' + (response.message || 'Unknown error'));
					}
				},
				error: function() {
					adaAlert('Error submitting requisition');
				}
			});
		},

		loadDashboard: function() {
			// Only load if we're on the dashboard page
			if (!$('#ada-ats-dashboard').length && !$('.ada-ats-dashboard').length) {
				return;
			}

			// Don't load stats if this is an approver-only dashboard (has approver message)
			if ($('.ada-ats-approver-message').length) {
				return;
			}

			// Check if adaATS is defined
			if (typeof adaATS === 'undefined' || !adaATS.ajaxUrl || !adaATS.ajaxNonce) {
				$('#ada-stat-candidates').text('0');
				$('#ada-stat-requisitions').text('0');
				$('#ada-stat-hires-month').text('0');
				$('#ada-stat-time-hire').text('0');
				return;
			}

			// Load dashboard stats
			$.ajax({
				url: adaATS.ajaxUrl,
				type: 'POST',
				data: {
					action: 'ada_get_dashboard_stats',
					nonce: adaATS.ajaxNonce,
				},
				success: function(response) {
					if (response.success) {
						// Update candidate count
						if (response.data.candidates_count !== undefined) {
							$('#ada-stat-candidates').text(response.data.candidates_count);
						}
						
						// Update requisition count
						if (response.data.requisitions_count !== undefined) {
							$('#ada-stat-requisitions').text(response.data.requisitions_count);
						}
						
						// Update hires this month
						if (response.data.hires_this_month !== undefined) {
							$('#ada-stat-hires-month').text(response.data.hires_this_month);
						}
						
						// Update pipeline metrics
						if (response.data.status_counts) {
							AdaATS.renderPipelineMetrics(response.data.status_counts);
						}
						
						// Update average time to status metrics
						if (response.data.avg_time_to_status) {
							AdaATS.renderTimeToStatusMetrics(response.data.avg_time_to_status);
						}
						
						// Load recent activity
						AdaATS.loadRecentActivity();
					} else {
						$('#ada-stat-candidates').text('0');
						$('#ada-stat-requisitions').text('0');
						$('#ada-stat-hires-month').text('0');
						$('#ada-stat-time-hire').text('0');
					}
				},
				error: function() {
					$('#ada-stat-candidates').text('0');
					$('#ada-stat-requisitions').text('0');
				}
			});
		},

		loadRecentActivity: function() {
			if (!$('#ada-recent-activity-list').length) {
				return;
			}

			// Check if adaATS is defined
			if (typeof adaATS === 'undefined' || !adaATS.ajaxUrl || !adaATS.ajaxNonce) {
				$('#ada-recent-activity-list').html('<p>Error: AJAX not configured</p>');
				return;
			}

			const self = this;
			$.ajax({
				url: adaATS.ajaxUrl,
				type: 'POST',
				data: {
					action: 'ada_get_recent_activity',
					nonce: adaATS.ajaxNonce,
				},
				success: function(response) {
					if (response.success && response.data && response.data.length > 0) {
						let html = '';
						response.data.forEach(function(activity) {
							html += `
								<div class="ada-ats-activity-item">
									<div class="ada-activity-content">
										<div class="ada-activity-header">
											<strong class="ada-activity-title">${self.escapeHtml(activity.title || '')}</strong>
											<time class="ada-activity-time">${self.escapeHtml(activity.time || '')}</time>
										</div>
										<div class="ada-activity-description">${self.escapeHtml(activity.description || '')}</div>
									</div>
								</div>
							`;
						});
						$('#ada-recent-activity-list').html(html);
					} else {
						$('#ada-recent-activity-list').html('<p class="ada-no-activity">No recent activity</p>');
					}
				},
				error: function() {
					$('#ada-recent-activity-list').html('<p>Error loading activity</p>');
				}
			});
		},

		spendPoints: function(e) {
			e.preventDefault();
			
			const points = parseInt($('#ada-spend-points-amount').val());
			let message = $('#ada-spend-points-message').val();
			// Get Quill content if available
			if (typeof AdaQuill !== 'undefined' && AdaQuill.editors['ada-spend-points-message']) {
				message = AdaQuill.getContent('ada-spend-points-message');
			}

			if (!points || !message) {
				adaAlert('Please fill in all fields');
				return;
			}

			$.ajax({
				url: adaATS.ajaxUrl,
				type: 'POST',
				data: {
					action: 'ada_spend_points',
					nonce: adaATS.ajaxNonce,
					points: points,
					message: message,
				},
				success: function(response) {
					if (response.success) {
						adaAlert('Points spent successfully').then(function() {
							$('#ada-points-total').text(response.data.points);
							if ($('#ada-dashboard-points').length) {
								$('#ada-dashboard-points').text(response.data.points);
							}
							$('#ada-spend-points-form')[0].reset();
							AdaATS.loadPointsHistory(); // Reload history
						});
					} else {
						adaAlert('Error: ' + (response.data.message || 'Unknown error'));
					}
				},
				error: function() {
					adaAlert('Error spending points');
				}
			});
		},

		loadPointsHistory: function() {
			if (!$('#ada-points-history-list').length) {
				return;
			}

			// Check if adaATS is defined
			if (typeof adaATS === 'undefined' || !adaATS.ajaxUrl || !adaATS.ajaxNonce) {
				$('#ada-points-history-list').html('<p>Error: AJAX not configured</p>');
				return;
			}

			$.ajax({
				url: adaATS.ajaxUrl,
				type: 'POST',
				data: {
					action: 'ada_get_points_history',
					nonce: adaATS.ajaxNonce,
				},
				success: function(response) {
					if (response.success && response.data.history && response.data.history.length > 0) {
						let html = '<ul class="ada-ats-history-items">';
						response.data.history.forEach(function(item) {
							const pointsClass = item.points > 0 ? 'ada-points-earned' : 'ada-points-spent';
							const pointsSign = item.points > 0 ? '+' : '';
							html += `
								<li class="ada-ats-history-item">
									<div class="ada-history-action">${item.action}</div>
									<div class="ada-history-details">
										<span class="ada-history-points ${pointsClass}">${pointsSign}${item.points}</span>
										<span class="ada-history-time">${item.time}</span>
									</div>
									<div class="ada-history-total">Total: ${item.total}</div>
								</li>
							`;
						});
						html += '</ul>';
						$('#ada-points-history-list').html(html);
					} else {
						$('#ada-points-history-list').html('<p>No points history available.</p>');
					}
				},
				error: function() {
					$('#ada-points-history-list').html('<p>Error loading points history.</p>');
				}
			});
		},

		approveRequisition: function(e) {
			if (typeof adaATS === 'undefined' || !adaATS.ajaxUrl || !adaATS.ajaxNonce) {
				adaAlert('Error: AJAX not configured');
				return;
			}
			e.preventDefault();
			
			const requisitionId = $('#ada-approve-requisition-form input[name="requisition_id"]').val();
			const recruiterId = $('#ada-approve-recruiter').val();
			const postStatus = $('#ada-approve-post-status').val() || 'approved';
			
			if (!recruiterId) {
				adaAlert('Please select a recruiter to assign.');
				return;
			}
			
			$.ajax({
				url: adaATS.ajaxUrl,
				type: 'POST',
				data: {
					action: 'ada_approve_requisition',
					nonce: adaATS.ajaxNonce,
					requisition_id: requisitionId,
					recruiter_id: recruiterId,
					approved: true,
					post_status: postStatus,
				},
				success: function(response) {
					if (response.success) {
						// Show alert but ensure reload happens regardless
						const alertPromise = adaAlert('Requisition approved and recruiter assigned.');
						
						// Set a timeout as backup to ensure reload happens
						const reloadTimeout = setTimeout(function() {
							window.location.reload(true); // Force reload from server
						}, 2000);
						
						// If promise resolves, clear timeout and reload
						if (alertPromise && typeof alertPromise.then === 'function') {
							alertPromise.then(function() {
								clearTimeout(reloadTimeout);
								window.location.reload(true);
							}).catch(function() {
								clearTimeout(reloadTimeout);
								window.location.reload(true);
							});
						}
					} else {
						adaAlert('Error: ' + (response.data.message || 'Unknown error'));
					}
				},
				error: function() {
					adaAlert('Error approving requisition');
				}
			});
		},

		denyRequisition: function(e) {
			e.preventDefault();
			
			adaConfirm('Are you sure you want to deny this requisition?', 'Confirm Denial').then(function(confirmed) {
				if (!confirmed) {
					return;
				}
			
				const requisitionId = $('#ada-approve-requisition-form input[name="requisition_id"]').val();
				
				$.ajax({
					url: adaATS.ajaxUrl,
					type: 'POST',
					data: {
						action: 'ada_approve_requisition',
						nonce: adaATS.ajaxNonce,
						requisition_id: requisitionId,
						approved: false,
					},
					success: function(response) {
						if (response.success) {
							adaAlert('Requisition denied.').then(function() {
								location.reload();
							});
						} else {
							adaAlert('Error: ' + (response.data.message || 'Unknown error'));
						}
					},
					error: function() {
						adaAlert('Error denying requisition');
					}
				});
			});
		},

		toggleEditMode: function(e) {
			const section = $(e.target).data('section');
			$(`#ada-candidate-${section}-view`).hide();
			$(`#ada-candidate-${section}-edit`).show();
		},

		cancelEditMode: function(e) {
			const section = $(e.target).data('section');
			$(`#ada-candidate-${section}-view`).show();
			$(`#ada-candidate-${section}-edit`).hide();
		},

		saveContactInfo: function(e) {
			e.preventDefault();
			const candidateId = this.getCandidateId();
			const email = $('#ada-edit-email').val();
			const phone = $('#ada-edit-phone').val();
			
			// Save email
			this.updateCandidateField(candidateId, 'email', email, function() {
				// Save phone
				AdaATS.updateCandidateField(candidateId, 'phone', phone, function() {
					adaAlert('Contact information updated').then(function() {
						// Hide edit mode and show view mode
						$('#ada-candidate-contact-edit').hide();
						$('#ada-candidate-contact-view').show();
						// Reload candidate to refresh data
						AdaATS.loadCandidate(candidateId);
					});
				});
			});
		},

		saveApplicationFields: function(e) {
			e.preventDefault();
			const candidateId = this.getCandidateId();
			const fields = {};
			
			$('#ada-edit-application-form .ada-edit-field').each(function() {
				const fieldName = $(this).data('field');
				const fieldId = $(this).attr('id');
				let fieldValue;
				if ($(this).is(':checkbox')) {
					fieldValue = $(this).is(':checked') ? '1' : '0';
				} else if ($(this).is('textarea') && typeof AdaQuill !== 'undefined' && AdaQuill.editors[fieldId]) {
					// Get HTML content from Quill
					fieldValue = AdaQuill.getContent(fieldId);
				} else {
					fieldValue = $(this).val();
				}
				fields[fieldName] = fieldValue;
			});
			
			// Save all fields sequentially
			const fieldNames = Object.keys(fields);
			if (fieldNames.length === 0) {
				adaAlert('No fields to save');
				return;
			}
			
			let currentIndex = 0;
			const saveNext = function() {
				if (currentIndex >= fieldNames.length) {
					adaAlert('Application fields updated').then(function() {
						// Hide edit mode and show view mode
						$('#ada-candidate-application-edit').hide();
						$('#ada-candidate-application-view').show();
						// Reload candidate to refresh data
						AdaATS.loadCandidate(candidateId);
					});
					return;
				}
				
				const fieldName = fieldNames[currentIndex];
				AdaATS.updateCandidateField(candidateId, fieldName, fields[fieldName], function() {
					currentIndex++;
					saveNext();
				});
			};
			
			saveNext();
		},

		updateCandidateField: function(candidateId, fieldName, fieldValue, callback) {
			$.ajax({
				url: adaATS.ajaxUrl,
				type: 'POST',
				data: {
					action: 'ada_update_candidate_field',
					nonce: adaATS.ajaxNonce,
					candidate_id: candidateId,
					field_name: fieldName,
					field_value: fieldValue,
				},
				success: function(response) {
					if (response.success) {
						if (callback) callback();
					} else {
						adaAlert('Error: ' + (response.data.message || 'Unknown error'));
					}
				},
				error: function() {
					adaAlert('Error updating field');
				}
			});
		},

		uploadResume: function(e) {
			const file = e.target.files[0];
			if (!file) return;
			
			const candidateId = this.getCandidateId();
			const self = this;
			
			// Use REST API endpoint for parsing
			const formData = new FormData();
			formData.append('resume', file);
			formData.append('candidate_id', candidateId);
			formData.append('nonce', adaATS.nonce);
			
			// Show loading
			const statusDiv = $('#ada-resume-upload-status');
			if (statusDiv.length === 0) {
				$('#ada-candidate-resume').after('<div id="ada-resume-upload-status" style="margin-top: 0.5rem;"></div>');
			}
			$('#ada-resume-upload-status').html('<span class="ada-status-ok">Uploading and parsing resume...</span>').show();
			
			$.ajax({
				url: adaATS.apiUrl + 'upload-resume',
				type: 'POST',
				data: formData,
				processData: false,
				contentType: false,
				beforeSend: function(xhr) {
					xhr.setRequestHeader('X-WP-Nonce', adaATS.nonce);
				},
				success: function(response) {
					// REST API returns data in response.data or directly
					const responseData = response.data || response;
					const isSuccess = response.success || responseData.success || (responseData.candidate_id && responseData.candidate_id > 0);
					
					if (isSuccess) {
						const message = responseData.parsed ? 'Resume uploaded and parsed successfully!' : 'Resume uploaded successfully!';
						$('#ada-resume-upload-status').html('<span class="ada-status-ok">✓ ' + self.escapeHtml(message) + '</span>').show();
						// Reload candidate to show parsed text and tags
						setTimeout(function() {
							AdaATS.loadCandidate(candidateId);
						}, 500);
					} else {
						const errorMsg = responseData.message || response.message || 'Unknown error';
						$('#ada-resume-upload-status').html('<span class="ada-status-error">Error: ' + self.escapeHtml(errorMsg) + '</span>').show();
						adaAlert('Error: ' + errorMsg);
					}
				},
				error: function(xhr) {
					let errorMsg = 'Error uploading resume';
					if (xhr.responseJSON && xhr.responseJSON.message) {
						errorMsg = self.escapeHtml(xhr.responseJSON.message);
					}
					$('#ada-resume-upload-status').html('<span class="ada-status-error">' + errorMsg + '</span>').show();
					adaAlert(errorMsg);
				}
			});
			
			// Reset file input
			$('#ada-resume-upload').val('');
		},

		deleteResume: function(e) {
			const self = this;
			adaConfirm('Are you sure you want to delete this resume?', 'Confirm Delete').then(function(confirmed) {
				if (!confirmed) {
					return;
				}
			
			const candidateId = self.getCandidateId();
			
			$.ajax({
				url: adaATS.ajaxUrl,
				type: 'POST',
				data: {
					action: 'ada_delete_candidate_resume',
					nonce: adaATS.ajaxNonce,
					candidate_id: candidateId,
				},
				success: function(response) {
					if (response.success) {
						adaAlert('Resume deleted').then(function() {
							AdaATS.loadCandidate(candidateId);
						});
					} else {
						adaAlert('Error: ' + (response.data.message || 'Unknown error'));
					}
				},
				error: function() {
					adaAlert('Error deleting resume');
				}
			});
			});
		},

		openEmailModal: function() {
			const candidateId = this.getCandidateId();
			if (!candidateId) {
				adaAlert('Unable to determine candidate ID.');
				return;
			}
			
			// Get candidate email from current candidate data or DOM
			const candidateEmail = this.currentCandidate?.email || $('#ada-candidate-email').text().trim();
			if (!candidateEmail || candidateEmail === 'N/A') {
				const msg = adaATS.i18n?.candidateEmailNotAvailable || 'Candidate email address not available.';
				adaAlert(msg);
				return;
			}
			
			// Set candidate ID and email in form
			$('#ada-email-candidate-id').val(candidateId);
			$('#ada-email-candidate-email').val(candidateEmail);
			
			// Clear form fields
			$('#ada-email-candidate-subject').val('');
			// Clear Quill editor if it exists
			if (typeof AdaQuill !== 'undefined' && AdaQuill.editors['ada-email-candidate-message']) {
				AdaQuill.editors['ada-email-candidate-message'].setContents([]);
			} else {
				$('#ada-email-candidate-message').val('');
			}
			
			// Initialize Quill editor if not already initialized (it should auto-init, but ensure it's ready)
			setTimeout(function() {
				if (typeof AdaQuill !== 'undefined') {
					AdaQuill.initTextareas();
				}
				
				// Show modal and focus on subject field for accessibility
				$('#ada-email-candidate-modal-overlay').show();
				setTimeout(function() {
					$('#ada-email-candidate-subject').focus();
				}, 100);
			}, 50);
		},

		sendEmailToCandidate: function(e) {
			e.preventDefault();
			
			const i18n = adaATS.i18n || {};
			const candidateId = $('#ada-email-candidate-id').val();
			const subject = $('#ada-email-candidate-subject').val().trim();
			
			// Get message content from Quill editor if available, otherwise from textarea
			let message = '';
			if (typeof AdaQuill !== 'undefined' && AdaQuill.editors['ada-email-candidate-message']) {
				message = AdaQuill.getContent('ada-email-candidate-message').trim();
			} else {
				message = $('#ada-email-candidate-message').val().trim();
			}
			
			if (!candidateId) {
				adaAlert(i18n.candidateIdRequired || 'Candidate ID is required.');
				return;
			}
			
			if (!subject) {
				adaAlert(i18n.subjectRequired || 'Please enter an email subject.');
				return;
			}
			
			if (!message) {
				adaAlert(i18n.messageRequired || 'Please enter an email message.');
				return;
			}
			
			const self = this;
			
			$.ajax({
				url: adaATS.ajaxUrl,
				type: 'POST',
				data: {
					action: 'ada_send_email_to_candidate',
					nonce: adaATS.ajaxNonce,
					candidate_id: candidateId,
					subject: subject,
					message: message,
				},
				success: function(response) {
					if (response.success) {
						const successMsg = response.data?.message || i18n.emailSentSuccess || 'Email sent successfully!';
						adaAlert(successMsg).then(function() {
							// Close modal and reload candidate to show timeline event
							$('#ada-email-candidate-modal-overlay').hide();
							self.loadCandidate(candidateId);
						});
					} else {
						const errorMsg = response.data?.message || i18n.emailSendFailed || 'Failed to send email.';
						adaAlert(errorMsg);
					}
				},
				error: function() {
					const errorMsg = i18n.emailError || 'An error occurred while sending the email.';
					adaAlert(errorMsg);
				}
			});
		},

		alertIncompleteCandidate: function(e) {
			e.preventDefault();
			const self = this;
			const candidateId = $(e.target).data('candidate-id') || this.getCandidateId();
			
			if (!candidateId) {
				adaAlert('Error: Candidate ID not found');
				return;
			}
			
			adaConfirm('Send an email alert to this candidate about their incomplete application?', 'Alert Candidate').then(function(confirmed) {
				if (!confirmed) {
					return;
				}
				
				$.ajax({
					url: adaATS.ajaxUrl,
					type: 'POST',
					data: {
						action: 'ada_alert_incomplete_candidate',
						nonce: adaATS.ajaxNonce,
						candidate_id: candidateId,
					},
					success: function(response) {
						if (response.success) {
							adaAlert('Alert email sent successfully to candidate').then(function() {
								// Reload candidate to show timeline event
								AdaATS.loadCandidate(candidateId);
							});
						} else {
							adaAlert('Error: ' + (response.data.message || 'Unknown error'));
						}
					},
					error: function() {
						adaAlert('Error sending alert email');
				}
			});
			});
		},

		getCandidateId: function() {
			const candidateId = $('.ada-ats-candidate-detail').data('candidate-id');
			if (candidateId) return candidateId;
			
			const pathMatch = window.location.pathname.match(/\/ats\/candidate\/(\d+)/);
			if (pathMatch) return pathMatch[1];
			
			const urlParams = new URLSearchParams(window.location.search);
			return urlParams.get('id');
		},

		// Notes system
		addNote: function(candidateId, noteContent) {
			if (typeof adaATS === 'undefined' || !adaATS.ajaxUrl || !adaATS.ajaxNonce) {
				adaAlert('Error: AJAX not configured');
				return;
			}

			$.ajax({
				url: adaATS.ajaxUrl,
				type: 'POST',
				data: {
					action: 'ada_add_candidate_note',
					nonce: adaATS.ajaxNonce,
					candidate_id: candidateId,
					note_content: noteContent,
				},
				success: function(response) {
					if (response.success) {
						$('#ada-note-content').val('');
						if (typeof AdaQuill !== 'undefined' && AdaQuill.editors['ada-note-content']) {
							AdaQuill.setContent('ada-note-content', '');
						}
						// Reload notes list
						if (response.data.notes) {
							AdaATS.renderNotes(response.data.notes);
						}
						// Reload timeline to show new event
						AdaATS.loadTimeline(candidateId, 1, false);
					} else {
						adaAlert(response.data.message || 'Failed to add note');
					}
				},
				error: function() {
					adaAlert('Error adding note');
				}
			});
		},

		renderNotes: function(notes) {
			// Ensure notes is an array
			if (!notes || !Array.isArray(notes) || notes.length === 0) {
				$('#ada-candidate-notes-list').html('<p>No notes yet</p>');
				return;
			}

			let html = '';
			notes.forEach(function(note) {
				const date = new Date(note.time);
				const formattedDate = date.toLocaleString();
				html += `
					<div class="ada-note-item">
						<div class="ada-note-header">
							<strong>${this.escapeHtml(note.user_name)}</strong>
							<small>${formattedDate}</small>
						</div>
						<div class="ada-note-content ada-formatted-text">${note.content}</div>
					</div>
				`;
			}.bind(this));

			$('#ada-candidate-notes-list').html(html);
		},

		// Rating system
		setRating: function(candidateId, rating) {
			if (typeof adaATS === 'undefined' || !adaATS.ajaxUrl || !adaATS.ajaxNonce) {
				adaAlert('Error: AJAX not configured');
				return;
			}

			$.ajax({
				url: adaATS.ajaxUrl,
				type: 'POST',
				data: {
					action: 'ada_set_candidate_rating',
					nonce: adaATS.ajaxNonce,
					candidate_id: candidateId,
					rating: rating,
				},
				success: function(response) {
					if (response.success) {
						// Update display with average rating (rounded)
						const avgRating = response.data.rating || rating;
						const displayRating = Math.round(avgRating);
						AdaATS.updateRatingDisplay(displayRating, '#ada-candidate-rating-header');
						// Reload candidate to get updated average
						AdaATS.loadCandidate(candidateId);
						// Reload timeline to show new event
						AdaATS.loadTimeline(candidateId, 1, false);
					} else {
						adaAlert(response.data.message || 'Failed to update rating');
					}
				},
				error: function() {
					adaAlert('Error updating rating');
				}
			});
		},

		updateRatingDisplay: function(rating, selector) {
			selector = selector || '#ada-candidate-rating-header';
			$(selector + ' .ada-star').each(function() {
				const starRating = parseInt($(this).data('rating'));
				if (starRating <= rating) {
					$(this).addClass('active');
				} else {
					$(this).removeClass('active');
				}
			});
		},

		// Tags system
		renderTags: function(tags, candidateId, canDelete) {
			canDelete = canDelete !== false; // Default to true if not specified
			if (!Array.isArray(tags) || tags.length === 0) {
				return '';
			}
			const self = this;
			return '<div class="ada-candidate-tags">' + tags.map(t => {
				const tagText = this.escapeHtml(t.trim());
				const deleteBtn = canDelete ? `<button type="button" class="ada-tag-delete" data-tag="${this.escapeHtml(t.trim())}" data-candidate-id="${candidateId}" aria-label="Delete tag ${tagText}">&times;</button>` : '';
				return `<span class="ada-tag">${tagText}${deleteBtn}</span>`;
			}).join('') + '</div>';
		},

		deleteTag: function(candidateId, tag) {
			if (typeof adaATS === 'undefined' || !adaATS.ajaxUrl || !adaATS.ajaxNonce) {
				adaAlert('Error: AJAX not configured');
				return;
			}

			const self = this;
			adaConfirm(
				`Are you sure you want to delete the tag "${tag}"?`,
				'Delete Tag'
			).then(function(confirmed) {
				if (!confirmed) {
					return;
				}

				$.ajax({
					url: adaATS.ajaxUrl,
					type: 'POST',
					data: {
						action: 'ada_delete_candidate_tag',
						nonce: adaATS.ajaxNonce,
						candidate_id: candidateId,
						tag: tag,
					},
					success: function(response) {
						if (response.success) {
							// Update tags display
							const tags = response.data.tags || [];
							if (tags.length > 0) {
								const tagsHtml = self.renderTags(tags, candidateId, true);
								$('#ada-candidate-tags-display').html(tagsHtml);
							} else {
								$('#ada-candidate-tags-display').html('');
							}
							// Reload timeline to show deletion event
							AdaATS.loadTimeline(candidateId, 1, false);
						} else {
							adaAlert(response.data.message || 'Failed to delete tag');
						}
					},
					error: function() {
						adaAlert('Error deleting tag');
					}
				});
			});
		},

		saveTags: function(candidateId, tags) {
			if (typeof adaATS === 'undefined' || !adaATS.ajaxUrl || !adaATS.ajaxNonce) {
				adaAlert('Error: AJAX not configured');
				return;
			}

			const tagsArray = tags.split(',').map(t => t.trim()).filter(t => t);
			const self = this;
			$.ajax({
				url: adaATS.ajaxUrl,
				type: 'POST',
				data: {
					action: 'ada_set_candidate_tags',
					nonce: adaATS.ajaxNonce,
					candidate_id: candidateId,
					tags: tagsArray,
				},
				success: function(response) {
					if (response.success) {
						// Update tags display
						const updatedTags = response.data.tags || tagsArray;
						if (updatedTags.length > 0) {
							const tagsHtml = self.renderTags(updatedTags, candidateId, true);
							$('#ada-candidate-tags-display').html(tagsHtml);
						} else {
							$('#ada-candidate-tags-display').html('');
						}
						// Reload timeline to show new event
						AdaATS.loadTimeline(candidateId, 1, false);
					} else {
						adaAlert(response.data.message || 'Failed to update tags');
					}
				},
				error: function() {
					adaAlert('Error updating tags');
				}
			});
		},

		// Recruiter assignment
		assignRecruiter: function(candidateId, recruiterId) {
			if (typeof adaATS === 'undefined' || !adaATS.ajaxUrl || !adaATS.ajaxNonce) {
				adaAlert('Error: AJAX not configured');
				return;
			}

			$.ajax({
				url: adaATS.ajaxUrl,
				type: 'POST',
				data: {
					action: 'ada_assign_candidate_recruiter',
					nonce: adaATS.ajaxNonce,
					candidate_id: candidateId,
					recruiter_id: recruiterId,
				},
				success: function(response) {
					if (response.success) {
						// Reload timeline to show new event
						AdaATS.loadTimeline(candidateId, 1, false);
					} else {
						adaAlert(response.data.message || 'Failed to assign recruiter');
					}
				},
				error: function() {
					adaAlert('Error assigning recruiter');
				}
			});
		},

		// Bulk actions
		bulkUpdate: function(candidateIds, action, actionData) {
			$.ajax({
				url: adaATS.ajaxUrl,
				type: 'POST',
				data: Object.assign({
					action: 'ada_bulk_update_candidates',
					nonce: adaATS.ajaxNonce,
					candidate_ids: candidateIds,
					bulk_action: action,
				}, actionData),
				success: function(response) {
					if (response.success) {
						adaAlert(response.data.message).then(function() {
							AdaATS.loadCandidates(1, false);
							AdaATS.hideBulkActions();
						});
					} else {
						adaAlert(response.data.message || 'Failed to update candidates');
					}
				},
				error: function() {
					adaAlert('Error updating candidates');
				}
			});
		},

		showBulkActions: function() {
			$('#ada-bulk-actions').show();
		},

		hideBulkActions: function() {
			$('#ada-bulk-actions').hide();
			$('.ada-candidate-checkbox:checked').prop('checked', false);
			$('#ada-bulk-action-select').val('');
			$('#ada-bulk-action-options').hide();
		},

		// Export
		exportCandidates: function() {
			const requisitionId = $('#ada-filter-requisition-id').val() || '';
			const status = $('#ada-filter-status').val() || '';
			const search = $('#ada-filter-search').val() || '';
			const tag = $('#ada-filter-tag').val() || '';
			const recruiterId = $('#ada-filter-recruiter').val() || '';

			const url = adaATS.ajaxUrl + '?action=ada_export_candidates&nonce=' + adaATS.ajaxNonce +
				'&requisition_id=' + encodeURIComponent(requisitionId) +
				'&status=' + encodeURIComponent(status) +
				'&search=' + encodeURIComponent(search) +
				'&tag=' + encodeURIComponent(tag) +
				'&recruiter_id=' + encodeURIComponent(recruiterId);

			window.location.href = url;
		},

		// Pipeline metrics
		renderTimeToStatusMetrics: function(timeToStatus) {
			if (!timeToStatus || typeof timeToStatus !== 'object') {
				$('#ada-time-to-status-grid').html('<p>No data available</p>');
				return;
			}

			let html = '';
			
			// Build dynamic status labels and order from configured statuses (not hardcoded)
			const statusLabels = {};
			const statusOrder = [];
			
			// Use configured statuses from adaATS if available
			if (typeof adaATS !== 'undefined' && adaATS.statuses && Array.isArray(adaATS.statuses)) {
				adaATS.statuses.forEach(function(statusObj) {
					const slug = statusObj.slug || '';
					const name = statusObj.name || '';
					if (slug) {
						statusLabels[slug] = name;
						statusOrder.push(slug);
					}
					// Also add substeps if they exist
					if (statusObj.steps && Array.isArray(statusObj.steps)) {
						statusObj.steps.forEach(function(step) {
							const stepSlug = step.slug || '';
							const stepName = step.name || '';
							if (stepSlug) {
								statusLabels[stepSlug] = stepName;
								statusOrder.push(stepSlug);
							}
						});
					}
				});
			}

			// Sort by status order (from configured statuses)
			const sortedStatuses = Object.keys(timeToStatus).sort(function(a, b) {
				const indexA = statusOrder.indexOf(a);
				const indexB = statusOrder.indexOf(b);
				if (indexA === -1 && indexB === -1) return a.localeCompare(b);
				if (indexA === -1) return 1;
				if (indexB === -1) return -1;
				return indexA - indexB;
			});

			sortedStatuses.forEach(function(statusSlug) {
				const data = timeToStatus[statusSlug];
				if (!data || data.avg_days === undefined) {
					return;
				}

				const statusLabel = statusLabels[statusSlug] || statusSlug.replace(/_/g, ' ').replace(/\b\w/g, l => l.toUpperCase());
				const avgDays = data.avg_days || 0;
				const sampleSize = data.sample_size || 0;

				// Skip stats with no data (n=0)
				if (sampleSize === 0) {
					return;
				}

				html += `
					<div class="ada-status-count-item">
						<h3>${this.escapeHtml(statusLabel)}</h3>
						<span class="ada-status-count-value">${avgDays.toFixed(1)}</span>
						<small>days (n=${sampleSize})</small>
					</div>
				`;
			}.bind(this));

			if (html) {
				$('#ada-time-to-status-grid').html(html);
			} else {
				$('#ada-time-to-status-grid').html('<p>No time data available</p>');
			}
		},

		renderPipelineMetrics: function(statusCounts) {
			if (!statusCounts || Object.keys(statusCounts).length === 0) {
				$('#ada-pipeline-status-counts').html('<p>No data available</p>');
				return;
			}

			let html = '';
			for (const [status, count] of Object.entries(statusCounts)) {
				html += `
					<div class="ada-status-count-item">
						<strong>${this.escapeHtml(status.charAt(0).toUpperCase() + status.slice(1))}</strong>
						<span class="ada-status-count-value">${count}</span>
					</div>
				`;
			}

			$('#ada-pipeline-status-counts').html(html);
		},

		// Escape HTML to prevent XSS
		getFirstAvailableStatus: function() {
			const statusSelect = $('#ada-candidate-status-select');
			if (!statusSelect.length) {
				return '';
			}
			const firstOption = statusSelect.find('option').first();
			if (firstOption.length && firstOption.val()) {
				return firstOption.val();
			}
			return '';
		},

		setCandidateStatus: function(status, requisitionId) {
			const statusSelect = $('#ada-candidate-status-select');
			if (!statusSelect.length) {
				return;
			}
			
			// Set requisition ID
			if (requisitionId) {
				statusSelect.data('requisition-id', requisitionId);
			}
			
			// Try to set the status
			if (status) {
				statusSelect.val(status);
			}
			
			// If status wasn't set (doesn't exist in dropdown) or is empty, use first available
			if (!statusSelect.val()) {
				const firstStatus = this.getFirstAvailableStatus();
				if (firstStatus) {
					statusSelect.val(firstStatus);
				}
			}
		},

		escapeHtml: function(text) {
			if (text == null) {
				return '';
			}
			const map = {
				'&': '&amp;',
				'<': '&lt;',
				'>': '&gt;',
				'"': '&quot;',
				"'": '&#039;'
			};
			return String(text).replace(/[&<>"']/g, function(m) { return map[m]; });
		},

		// Public Jobs functionality
		initPublicJobs: function() {
			if (!$('#ada-jobs-list').length && !$('#ada-job-content').length) {
				return;
			}

			// If on job detail page, load single job
			const jobId = $('.ada-ats-job-detail-public').data('job-id');
			if (jobId) {
				this.loadPublicJob(jobId);
				return;
			}

			this.bindPublicJobFilters();
			this.hydratePublicJobFilters(function() {
				AdaATS.loadPublicJobs(1, false);
			});
		},

		bindPublicJobFilters: function() {
			$(document).off('click.adaJobsFilter', '#ada-filter-jobs-apply').on('click.adaJobsFilter', '#ada-filter-jobs-apply', function(e) {
				e.preventDefault();
				AdaATS.loadPublicJobs(1, false);
			});

			$(document).off('click.adaJobsFilter', '#ada-filter-jobs-clear').on('click.adaJobsFilter', '#ada-filter-jobs-clear', function(e) {
				e.preventDefault();
				$('#ada-job-search').val('');
				$('.ada-ats-input[id^="ada-filter-"], select.ada-ats-input[id^="ada-filter-"]').each(function() {
					$(this).val('');
				});
				AdaATS.loadPublicJobs(1, false);
			});

			$(document).off('click.adaJobsFilter', '#ada-load-more-jobs').on('click.adaJobsFilter', '#ada-load-more-jobs', function(e) {
				e.preventDefault();
				const page = parseInt($(this).data('page'), 10) || 2;
				AdaATS.loadPublicJobs(page, true);
			});

			$(document).off('keydown.adaJobsFilter', '#ada-job-search').on('keydown.adaJobsFilter', '#ada-job-search', function(e) {
				if (e.key === 'Enter') {
					e.preventDefault();
					AdaATS.loadPublicJobs(1, false);
				}
			});
		},

		hydratePublicJobFilters: function(done) {
			const finish = typeof done === 'function' ? done : function() {};
			if (typeof adaATS === 'undefined' || !adaATS.apiUrl) {
				finish();
				return;
			}

			$.ajax({
				url: adaATS.apiUrl + 'jobs/filters',
				type: 'GET',
				success: function(filters) {
					if (!filters || typeof filters !== 'object') {
						finish();
						return;
					}

					Object.keys(filters).forEach(function(fieldName) {
						const data = filters[fieldName];
						const $input = $('#ada-filter-' + fieldName);
						if (!$input.length || !data || data.values == null) {
							return;
						}

						const values = data.values;
						const isMap = values && !Array.isArray(values) && typeof values === 'object';
						const hasValues = isMap ? Object.keys(values).length > 0 : (Array.isArray(values) && values.length > 0);
						if (!hasValues) {
							return;
						}

						const current = $input.val() || '';
						const $select = $('<select>', {
							id: $input.attr('id'),
							'class': 'ada-ats-input'
						});
						$select.append($('<option>', { value: '', text: 'All' }));

						if (isMap) {
							Object.keys(values).forEach(function(key) {
								$select.append($('<option>', { value: key, text: values[key] }));
							});
						} else {
							values.forEach(function(value) {
								$select.append($('<option>', { value: value, text: value }));
							});
						}

						$select.val(current);
						$input.replaceWith($select);
					});

					finish();
				},
				error: function() {
					finish();
				}
			});
		},

		loadPublicJobs: function(page, append) {
			if (!$('#ada-jobs-list').length) {
				return;
			}

			page = page || 1;
			append = append || false;

			// Get filters - dynamically get all filter inputs
			const search = $('#ada-job-search').val() || '';
			const filters = {};
			$('.ada-ats-input[id^="ada-filter-"]').each(function() {
				const fieldName = $(this).attr('id').replace('ada-filter-', '');
				const value = $(this).val();
				if (value) {
					filters[fieldName] = value;
				}
			});

			// Build URL with filters
			let url = adaATS.apiUrl + 'jobs?page=' + page + '&per_page=25';
			if (search) {
				url += '&search=' + encodeURIComponent(search);
			}
			for (const [fieldName, value] of Object.entries(filters)) {
				url += '&' + encodeURIComponent(fieldName) + '=' + encodeURIComponent(value);
			}

			$.ajax({
				url: url,
				type: 'GET',
				success: function(response, textStatus, xhr) {
					// REST API returns array directly
					if (Array.isArray(response)) {
						if (append) {
							AdaATS.appendPublicJobs(response);
						} else {
							AdaATS.renderPublicJobs(response);
						}

						// Check if there are more pages from headers
						const total = parseInt(xhr.getResponseHeader('X-WP-Total') || 0);
						const totalPages = parseInt(xhr.getResponseHeader('X-WP-TotalPages') || 0);
						if (page < totalPages) {
							$('#ada-jobs-load-more').show();
							$('#ada-load-more-jobs').data('page', page + 1);
						} else {
							$('#ada-jobs-load-more').hide();
						}
					} else {
						if (!append) {
							$('#ada-jobs-list').html('<p>Error loading jobs</p>');
						}
					}
				},
				error: function() {
					if (!append) {
						$('#ada-jobs-list').html('<p>Error loading jobs</p>');
					}
				}
			});
		},

		buildPublicJobItem: function(job) {
			const date = new Date(job.date);
			const formattedDate = date.toLocaleDateString();
			const jobUrl = '/ats/job/' + encodeURIComponent(job.id);
			return `
				<div class="ada-ats-job-item">
					<h3><a href="${jobUrl}">${this.escapeHtml(job.title)}</a></h3>
					<div class="ada-ats-job-item-action">
						<a href="${jobUrl}" class="ada-ats-button">View Details & Apply</a>
					</div>
					<div class="ada-ats-job-item-body">
						${job.location ? '<p><strong>Location:</strong> ' + this.escapeHtml(job.location) + '</p>' : ''}
						${job.department ? '<p><strong>Department:</strong> ' + this.escapeHtml(job.department) + '</p>' : ''}
						${job.salary_range ? '<p><strong>Salary Range:</strong> ' + this.escapeHtml(job.salary_range) + '</p>' : ''}
						${job.description_excerpt ? '<p>' + this.escapeHtml(job.description_excerpt) + '</p>' : ''}
						<p><small>Posted: ${formattedDate}</small></p>
					</div>
				</div>
			`;
		},

		renderPublicJobs: function(jobs) {
			if (!jobs || jobs.length === 0) {
				$('#ada-jobs-list').html('<p>No jobs found</p>');
				$('#ada-jobs-load-more').hide();
				return;
			}

			let html = '';
			jobs.forEach(function(job) {
				html += this.buildPublicJobItem(job);
			}.bind(this));

			$('#ada-jobs-list').html(html);
		},

		appendPublicJobs: function(jobs) {
			if (!jobs || jobs.length === 0) {
				return;
			}

			let html = '';
			jobs.forEach(function(job) {
				html += this.buildPublicJobItem(job);
			}.bind(this));

			$('#ada-jobs-list').append(html);
		},

		loadPublicJob: function(jobId) {
			$.ajax({
				url: adaATS.apiUrl + 'jobs?job_id=' + encodeURIComponent(jobId),
				type: 'GET',
				success: function(response) {
					if (response.id) {
						AdaATS.renderPublicJob(response);
					} else {
						// Check if it's a WP_Error response
						if (response.code === 'job_not_available' || response.message) {
							const message = response.message || 'This job is no longer available. Please take a look at our other opportunities.';
							const baseUrl = adaATS.apiUrl.replace(/\/wp-json\/ada\/v1\/?$/, '');
							$('#ada-job-content').html(
								'<div class="ada-job-not-available">' +
								'<p>' + this.escapeHtml(message) + '</p>' +
								'<p><a href="' + baseUrl + '/ats/jobs">View Other Opportunities</a></p>' +
								'</div>'
							);
						} else {
							$('#ada-job-content').html('<p>Job not found</p>');
						}
					}
				}.bind(this),
				error: function(xhr, status, error) {
					// Check if it's a job_not_available error
					let errorMessage = 'Error loading job';
					let showLink = false;
					
					if (xhr.responseJSON) {
						const response = xhr.responseJSON;
						if (response.code === 'job_not_available' || (response.message && response.message.includes('no longer available'))) {
							errorMessage = response.message || 'This job is no longer available. Please take a look at our other opportunities.';
							showLink = true;
						}
					}
					
					const baseUrl = adaATS.apiUrl.replace(/\/wp-json\/ada\/v1\/?$/, '');
					let html = '<div class="ada-job-not-available"><p>' + this.escapeHtml(errorMessage) + '</p>';
					if (showLink) {
						html += '<p><a href="' + baseUrl + '/ats/jobs">View Other Opportunities</a></p>';
					}
					html += '</div>';
					$('#ada-job-content').html(html);
				}.bind(this)
			});
		},

		renderPublicJob: function(job) {
			$('#ada-job-title').text(job.title || 'Job Details');
			
			let html = '';
			if (job.location) {
				html += '<p><strong>Location:</strong> ' + this.escapeHtml(job.location) + '</p>';
			}
			if (job.department) {
				html += '<p><strong>Department:</strong> ' + this.escapeHtml(job.department) + '</p>';
			}
			if (job.salary_range) {
				html += '<p><strong>Salary Range:</strong> ' + this.escapeHtml(job.salary_range) + '</p>';
			}
			if (job.description) {
				html += '<div class="ada-job-description ada-formatted-text">' + job.description + '</div>';
			}

			$('#ada-job-content').html(html);
			$('#ada-job-apply-section').show();

			// Render application form (pass job object to include knockout_questions)
			if (job.application_fields) {
				this.renderPublicApplicationForm(job.id, job.application_fields, job.knockout_questions);
			}
		},

		renderPublicApplicationForm: function(jobId, applicationFields, knockoutQuestions) {
			let html = '';
			applicationFields.forEach(function(field) {
				const fieldName = field.name || '';
				const fieldLabel = field.label || fieldName;
				const fieldType = field.type || 'text';
				const isRequired = field.required || false;

				html += '<label style="display: block; margin-bottom: 0.5rem;">';
				html += '<span style="display: inline-block;">' + this.escapeHtml(fieldLabel) + (isRequired ? ' <span class="required">*</span>' : '') + '</span>';
				
				if (fieldType === 'textarea') {
					html += '<textarea name="' + this.escapeHtml(fieldName) + '" class="ada-quill-editor" rows="4"' + (isRequired ? ' required' : '') + '></textarea>';
				} else if (fieldType === 'select') {
					html += '<select name="' + this.escapeHtml(fieldName) + '"' + (isRequired ? ' required' : '') + '>';
					html += '<option value="">-- Select --</option>';
					const options = field.options || [];
					if (typeof options === 'string') {
						options.split('\n').forEach(function(opt) {
							opt = opt.trim();
							if (opt) {
								html += '<option value="' + this.escapeHtml(opt) + '">' + this.escapeHtml(opt) + '</option>';
							}
						}.bind(this));
					} else if (Array.isArray(options)) {
						options.forEach(function(opt) {
							html += '<option value="' + this.escapeHtml(opt) + '">' + this.escapeHtml(opt) + '</option>';
						}.bind(this));
					}
					html += '</select>';
				} else if (fieldType === 'file') {
					// Special handling for resume field - check if field name contains "resume" (case-insensitive)
					const isResumeField = fieldName.toLowerCase().includes('resume');
					if (isResumeField) {
						const fieldId = 'ada-resume-upload-' + fieldName.replace(/[^a-z0-9]/gi, '-').toLowerCase();
						const btnId = 'ada-upload-resume-btn-' + fieldName.replace(/[^a-z0-9]/gi, '-').toLowerCase();
						const statusId = 'ada-resume-upload-status-' + fieldName.replace(/[^a-z0-9]/gi, '-').toLowerCase();
						
						html += '<div class="ada-resume-upload-wrapper" style="display: flex; flex-direction: column; gap: 0.5rem;">';
						html += '<input type="file" name="' + this.escapeHtml(fieldName) + '" id="' + fieldId + '" class="ada-public-resume-input" data-field-name="' + this.escapeHtml(fieldName) + '" accept=".pdf,.doc,.docx"' + (isRequired ? ' required' : '') + '>';
						html += '<button type="button" id="' + btnId + '" class="ada-ats-button ada-public-resume-upload-btn ada-resume-upload-btn-hidden" data-field-name="' + this.escapeHtml(fieldName) + '" style="max-width: 200px;">Upload Resume</button>';
						html += '<small>PDF or Word document, max 5MB</small>';
						html += '<div id="' + statusId + '" class="ada-resume-upload-status" data-field-name="' + this.escapeHtml(fieldName) + '" style="display: none; margin-top: 0.5rem;"></div>';
						html += '</div>';
					} else {
						html += '<input type="file" name="' + this.escapeHtml(fieldName) + '" accept=".pdf,.doc,.docx"' + (isRequired ? ' required' : '') + '>';
						html += '<small>PDF or Word document, max 5MB</small>';
					}
				} else {
					html += '<input type="' + this.escapeHtml(fieldType) + '" name="' + this.escapeHtml(fieldName) + '" class="ada-ats-input"' + (isRequired ? ' required' : '') + '>';
				}
				html += '</label>';
			}.bind(this));

			// Add knock-out questions if they exist
			if (knockoutQuestions && knockoutQuestions.length > 0) {
				html += '<div class="ada-knockout-questions-section" style="margin-top: 1.5rem;">';
				html += '<h3 style="margin-bottom: 1rem;">' + this.escapeHtml('Please answer the following questions:') + '</h3>';
				knockoutQuestions.forEach(function(question, index) {
					html += '<label style="display: block; margin-bottom: 1rem;">';
					html += '<span style="display: block; margin-bottom: 0.5rem;">' + this.escapeHtml(question.question) + ' <span class="required">*</span></span>';
					html += '<select name="knockout_answers[' + index + ']" class="ada-ats-input" required>';
					html += '<option value="">-- Select --</option>';
					if (question.options && Array.isArray(question.options)) {
						question.options.forEach(function(option) {
							html += '<option value="' + this.escapeHtml(option) + '">' + this.escapeHtml(option) + '</option>';
						}.bind(this));
					}
					html += '</select>';
					html += '</label>';
				}.bind(this));
				html += '</div>';
			}

			// Add Turnstile widget if site key is configured
			if (adaATS.turnstileSiteKey) {
				html += '<div class="cf-turnstile" data-sitekey="' + this.escapeHtml(adaATS.turnstileSiteKey) + '" data-theme="dark" style="margin: 1rem 0;"></div>';
			}

			// Generate session key for this form instance
			this.formSessionKey = this.generateSessionKey();
			html = '<input type="hidden" name="form_session_key" value="' + this.formSessionKey + '">' + html;

			$('#ada-application-fields').html(html);
			
			// Add class to form for submit handler
			$('#ada-job-apply-form').addClass('ada-public-application-form').attr('data-job-id', jobId);

			// Initialize Quill editors
			if (typeof AdaQuill !== 'undefined') {
				$('.ada-quill-editor').each(function() {
					const textarea = $(this);
					const name = textarea.attr('name');
					if (name && !AdaQuill.editors[name]) {
						AdaQuill.initEditor(name, textarea);
					}
				});
			}

			// Handle resume file selection - show upload button (works for any field with "resume" in the name)
			const self = this;
			// Use event delegation to handle any resume field dynamically
			setTimeout(function() {
				// Handle file input change - use event delegation on the container
				$('#ada-application-fields').off('change', '.ada-public-resume-input').on('change', '.ada-public-resume-input', function() {
					const fileInput = this;
					const fieldName = $(this).data('field-name') || $(this).attr('name');
					const fieldId = $(this).attr('id');
					const btnId = fieldId.replace('ada-resume-upload-', 'ada-upload-resume-btn-');
					const statusId = fieldId.replace('ada-resume-upload-', 'ada-resume-upload-status-');
					const uploadBtn = $('#' + btnId);
					const statusDiv = $('#' + statusId);
					
					if (fileInput.files && fileInput.files.length > 0) {
						const file = fileInput.files[0];
						
						// Validate file type
						const allowedTypes = ['application/pdf', 'application/msword', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'];
						if (!allowedTypes.includes(file.type)) {
							statusDiv.html('<span class="ada-status-error">Invalid file type. Please select a PDF or Word document.</span>').show();
							fileInput.value = '';
							uploadBtn.hide();
							return;
						}
						
						// Validate file size (5MB max)
						if (file.size > 5 * 1024 * 1024) {
							statusDiv.html('<span class="ada-status-error">File size exceeds 5MB limit.</span>').show();
							fileInput.value = '';
							uploadBtn.hide();
							return;
						}
						
						// Show upload button and clear any previous status
						uploadBtn.removeClass('ada-resume-upload-btn-hidden').show();
						statusDiv.hide();
					} else {
						uploadBtn.hide();
						statusDiv.hide();
					}
				});

				// Handle upload button click - use event delegation
				$('#ada-application-fields').off('click', '.ada-public-resume-upload-btn').on('click', '.ada-public-resume-upload-btn', function() {
					const uploadBtn = $(this);
					const fieldName = uploadBtn.data('field-name');
					const btnId = uploadBtn.attr('id');
					const fieldId = btnId.replace('ada-upload-resume-btn-', 'ada-resume-upload-');
					const statusId = btnId.replace('ada-upload-resume-btn-', 'ada-resume-upload-status-');
					const fileInput = document.getElementById(fieldId);
					const statusDiv = $('#' + statusId);
					
					if (!fileInput || !fileInput.files || fileInput.files.length === 0) {
						adaAlert('Please select a resume file first.');
						return;
					}
					
					const file = fileInput.files[0];
					
					// Check Turnstile before uploading
					if (adaATS.turnstileSiteKey) {
						const turnstileResponse = self.getTurnstileResponse();
						if (!turnstileResponse) {
							adaAlert('Please complete the security verification before uploading your resume.');
							return;
						}
					}
					
					// Disable button and show loading
					uploadBtn.prop('disabled', true).text('Uploading...');
					statusDiv.html('<span class="ada-status-ok">Uploading and parsing resume...</span>').show();
					
					// Upload and parse
					self.uploadResumeForParsing(jobId, file, function() {
						// Re-enable button on completion
						uploadBtn.prop('disabled', false).text('Upload Resume');
					}, statusDiv, uploadBtn);
				});
			}, 100);
		},

		getTurnstileResponse: function() {
			if (!adaATS.turnstileSiteKey || typeof turnstile === 'undefined') {
				return null;
			}
			return turnstile.getResponse();
		},

		uploadResumeForParsing: function(jobId, file, callback, statusDiv, uploadBtn) {
			const formData = new FormData();
			formData.append('resume', file);
			formData.append('requisition_id', jobId);
			formData.append('nonce', adaATS.nonce);

			const emailField = document.querySelector('#ada-job-apply-form input[name="email"]');
			if (emailField && emailField.value) {
				formData.append('email', emailField.value);
			}
			
			// Add session key if available
			const sessionKey = this.formSessionKey || $('#ada-job-apply-form input[name="form_session_key"]').val();
			if (sessionKey) {
				formData.append('form_session_key', sessionKey);
			}
			
			// Add Turnstile token if available
			if (adaATS.turnstileSiteKey && typeof turnstile !== 'undefined') {
				const turnstileResponse = this.getTurnstileResponse();
				if (turnstileResponse) {
					formData.append('cf-turnstile-response', turnstileResponse);
				}
			}

			// Use provided statusDiv and uploadBtn, or fallback to default selectors
			if (!statusDiv) {
				statusDiv = $('#ada-public-resume-upload-status');
			}
			if (!uploadBtn) {
				uploadBtn = $('#ada-public-upload-resume-btn');
			}

			const self = this;
			
			// Helper function to update status with step
			const updateStatus = function(step, isError = false) {
				const cls = isError ? 'ada-status-error' : 'ada-status-ok';
				const icon = isError ? '✗' : '✓';
				statusDiv.html('<span class="' + cls + '">' + icon + ' ' + self.escapeHtml(step) + '</span>').show();
			};
			
			// Show initial upload step
			updateStatus('Uploading resume...');
			
			$.ajax({
				url: adaATS.apiUrl + 'upload-resume',
				type: 'POST',
				data: formData,
				processData: false,
				contentType: false,
				xhr: function() {
					const xhr = new window.XMLHttpRequest();
					// Track upload progress
					xhr.upload.addEventListener('progress', function(e) {
						if (e.lengthComputable) {
							const percentComplete = (e.loaded / e.total) * 100;
							if (percentComplete < 100) {
								updateStatus('Uploading resume... (' + Math.round(percentComplete) + '%)');
							}
						}
					}, false);
					return xhr;
				},
				success: function(response) {
					// REST API wraps data in response.data or returns directly
					const responseData = response.data || response;
					const isSuccess = response.success || responseData.success || (responseData.candidate_id && responseData.candidate_id > 0);
					
					if (isSuccess) {
						updateStatus('Resume uploaded.');

						// Keep candidate_id so the later apply merges into this incomplete record.
						const uploadedCandidateId = responseData.candidate_id || response.candidate_id;
						if (uploadedCandidateId) {
							let $hidden = $('#ada-job-apply-form input[name="candidate_id"]');
							if ($hidden.length === 0) {
								$('#ada-job-apply-form').prepend('<input type="hidden" name="candidate_id" value="">');
								$hidden = $('#ada-job-apply-form input[name="candidate_id"]');
							}
							$hidden.val(uploadedCandidateId);
						}
						
						// Get detailed extraction info
						const extractionDetails = responseData.extraction_details || {};
						const contactInfo = responseData.contact_info || response.contact_info || {};
						const skills = responseData.skills || [];
						const detectedFields = responseData.detected_fields || [];
						const isParsed = responseData.parsed || response.parsed || false;
						
						if (isParsed) {
							// Sequential step display
							const steps = [];
							let stepIndex = 0;
							
							steps.push({ msg: 'Parsing resume...', delay: 500 });
							steps.push({ msg: 'Saving extracted text...', delay: 500 });
							
							if (skills && skills.length > 0) {
								steps.push({ msg: 'Pulling out skills... (' + skills.length + ' found)', delay: 500 });
							} else {
								steps.push({ msg: 'Pulling out skills... (none found)', delay: 500 });
							}
							
							// Get application fields
							const applicationFields = adaATS.applicationFields || [];
							if (applicationFields.length > 0) {
								const fieldNames = applicationFields.map(function(f) {
									return f.label || f.name;
								}).join(', ');
								steps.push({ msg: 'Looking at the application fields...', delay: 500 });
								steps.push({ msg: 'These fields were detected: ' + fieldNames, delay: 500 });
							}
							
							// Add contact info steps
							const contactSteps = [];
							if (contactInfo.name && $('input[name="name"]').length) {
								const nameField = $('input[name="name"]');
								if (!nameField.val() || nameField.val().trim() === '') {
									contactSteps.push({ msg: 'I see a name in the extracted resume text...', delay: 500 });
									contactSteps.push({ 
										msg: 'Populating the name field...', 
										delay: 500,
										action: function() { nameField.val(contactInfo.name); }
									});
								}
							}
							
							if (contactInfo.email && $('input[name="email"]').length) {
								const emailField = $('input[name="email"]');
								if (!emailField.val() || emailField.val().trim() === '') {
									contactSteps.push({ msg: 'I see an email...', delay: 500 });
									contactSteps.push({ 
										msg: 'Populating the email field...', 
										delay: 500,
										action: function() { emailField.val(contactInfo.email); }
									});
								}
							}
							
							if (contactInfo.phone && $('input[name="phone"]').length) {
								const phoneField = $('input[name="phone"]');
								if (!phoneField.val() || phoneField.val().trim() === '') {
									contactSteps.push({ msg: 'I see a phone number...', delay: 500 });
									contactSteps.push({ 
										msg: 'Populating the phone field...', 
										delay: 500,
										action: function() { phoneField.val(contactInfo.phone); }
									});
								}
							}
							
							// Add contact steps to main steps
							steps.push.apply(steps, contactSteps);
							
							// Final success step
							steps.push({ 
								msg: 'Success!', 
								delay: 1000,
								action: function() {
							uploadBtn.hide();
									if (adaATS.turnstileSiteKey && typeof turnstile !== 'undefined') {
										turnstile.reset();
									}
									if (callback) {
										callback();
									}
								}
							});
							
							// Execute steps sequentially
							function executeNextStep() {
								if (stepIndex < steps.length) {
									const step = steps[stepIndex];
									updateStatus(step.msg);
									if (step.action) {
										step.action();
									}
									stepIndex++;
									setTimeout(executeNextStep, step.delay);
								}
							}
							
							executeNextStep();
						} else {
							// Parsing failed but upload succeeded
							const parseError = responseData.parse_error || response.parse_error || 'Unknown error';
							setTimeout(function() {
								updateStatus('Parsing resume... (failed)');
								setTimeout(function() {
									updateStatus('Success! (Resume uploaded but could not be parsed: ' + self.escapeHtml(parseError) + ')');
							uploadBtn.hide();
						
						if (adaATS.turnstileSiteKey && typeof turnstile !== 'undefined') {
							turnstile.reset();
						}
									
									if (callback) {
										callback();
									}
								}, 500);
							}, 500);
						}
					} else {
						const errorMsg = response.message || responseData.message || 'Failed to upload resume';
						updateStatus('Error: ' + self.escapeHtml(errorMsg), true);
					
					if (callback) {
						callback();
						}
					}
				},
				error: function(xhr) {
					const errorMsg = xhr.responseJSON?.message ? self.escapeHtml(xhr.responseJSON.message) : 'Error uploading resume';
					updateStatus('Error: ' + errorMsg, true);
					
					if (callback) {
						callback();
					}
				}
			});
		},

	submitPublicApplication: function(jobId, formData) {
			// Check Turnstile before submitting
			if (adaATS.turnstileSiteKey) {
				const turnstileResponse = this.getTurnstileResponse();
				if (!turnstileResponse) {
					adaAlert('Please complete the security verification before submitting your application.');
					return;
				}
			}

			// Handle file uploads
			// Check if resume was already uploaded (look for hidden field or status indicator)
			const resumeStatus = formData.find('.ada-resume-upload-status');
			const resumeAlreadyUploaded = resumeStatus.length > 0 && resumeStatus.is(':visible') && resumeStatus.text().includes('Success');
			
			const fileInput = formData.find('input[type="file"][name="resume"]')[0];
			// Only treat as having file if it's a new upload (not already uploaded)
			const hasFile = !resumeAlreadyUploaded && fileInput && fileInput.files && fileInput.files.length > 0;

			if (hasFile) {
				// Use FormData for file uploads
				const fd = new FormData();
				fd.append('requisition_id', jobId);
				fd.append('resume', fileInput.files[0]);
				fd.append('nonce', adaATS.nonce);
				
				// Add session key if available
				const sessionKey = this.formSessionKey || formData.find('input[name="form_session_key"]').val();
				if (sessionKey) {
					fd.append('form_session_key', sessionKey);
				}

				// Collect knock-out answers
				const knockoutAnswers = {};
				formData.find('select[name^="knockout_answers"]').each(function() {
					const input = $(this);
					const name = input.attr('name');
					const match = name.match(/knockout_answers\[(\d+)\]/);
					if (match && match[1]) {
						knockoutAnswers[match[1]] = input.val();
					}
				});
				if (Object.keys(knockoutAnswers).length > 0) {
					fd.append('knockout_answers', JSON.stringify(knockoutAnswers));
				}

				// Add other form fields (including session key)
				formData.serializeArray().forEach(function(item) {
					if (item.name !== 'resume' && item.name !== 'nonce' && !item.name.startsWith('knockout_answers')) {
						fd.append(item.name, item.value);
					}
				});
				
				// Ensure session key is included if not already in form
				if (!fd.has('form_session_key')) {
					const sessionKey = this.formSessionKey || formData.find('input[name="form_session_key"]').val();
					if (sessionKey) {
						fd.append('form_session_key', sessionKey);
					}
				}

				// Get Quill content
				$('.ada-quill-editor').each(function() {
					const name = $(this).attr('name');
					if (name && typeof AdaQuill !== 'undefined' && AdaQuill.editors[name]) {
						fd.append(name, AdaQuill.getContent(name));
					}
				});

				// Add Turnstile token
				if (adaATS.turnstileSiteKey && typeof turnstile !== 'undefined') {
					const turnstileResponse = this.getTurnstileResponse();
					if (turnstileResponse) {
						fd.append('cf-turnstile-response', turnstileResponse);
					}
				}

				$.ajax({
					url: adaATS.apiUrl + 'apply',
					type: 'POST',
					data: fd,
					processData: false,
					contentType: false,
					beforeSend: function(xhr) {
						// Add nonce to header as well
						if (adaATS.nonce) {
							xhr.setRequestHeader('X-WP-Nonce', adaATS.nonce);
						}
					},
					success: function(response) {
						if (response.success || response.id) {
							adaAlert('Application submitted successfully!').then(function() {
								window.location.href = '/ats/jobs';
							});
						} else {
							adaAlert('Error: ' + (response.message || 'Failed to submit application'));
						}
					},
					error: function(xhr) {
						const errorMsg = xhr.responseJSON?.message || 'Error submitting application';
						adaAlert('Error: ' + errorMsg);
					}
				});
			} else {
				// No file, use JSON
				const data = {};
				
				// Collect knock-out answers
				const knockoutAnswers = {};
				formData.find('select[name^="knockout_answers"]').each(function() {
					const input = $(this);
					const name = input.attr('name');
					const match = name.match(/knockout_answers\[(\d+)\]/);
					if (match && match[1]) {
						knockoutAnswers[match[1]] = input.val();
					}
				});
				if (Object.keys(knockoutAnswers).length > 0) {
					data.knockout_answers = knockoutAnswers;
				}

				formData.serializeArray().forEach(function(item) {
					if (!item.name.startsWith('knockout_answers')) {
					data[item.name] = item.value;
					}
				});

				// Get Quill content
				$('.ada-quill-editor').each(function() {
					const name = $(this).attr('name');
					if (name && typeof AdaQuill !== 'undefined' && AdaQuill.editors[name]) {
						data[name] = AdaQuill.getContent(name);
					}
				});

				data.requisition_id = jobId;
				data.nonce = adaATS.nonce;
				
				// Ensure session key is included (from form or stored value)
				if (!data.form_session_key) {
					const sessionKey = this.formSessionKey || formData.find('input[name="form_session_key"]').val();
					if (sessionKey) {
						data.form_session_key = sessionKey;
					}
				}

				// Add Turnstile token
				if (adaATS.turnstileSiteKey && typeof turnstile !== 'undefined') {
					const turnstileResponse = this.getTurnstileResponse();
					if (turnstileResponse) {
						data['cf-turnstile-response'] = turnstileResponse;
					}
				}

				$.ajax({
					url: adaATS.apiUrl + 'apply',
					type: 'POST',
					contentType: 'application/json',
					data: JSON.stringify(data),
					beforeSend: function(xhr) {
						// Add nonce to header as well
						if (adaATS.nonce) {
							xhr.setRequestHeader('X-WP-Nonce', adaATS.nonce);
						}
					},
					success: function(response) {
						if (response.success || response.id) {
							adaAlert('Application submitted successfully!').then(function() {
								window.location.href = '/ats/jobs';
							});
						} else {
							adaAlert('Error: ' + (response.message || 'Failed to submit application'));
						}
					},
					error: function(xhr) {
						const errorMsg = xhr.responseJSON?.message || 'Error submitting application';
						adaAlert('Error: ' + errorMsg);
					}
				});
			}
	},

	initRequisitionCandidates: function() {
		// Get requisition ID from URL or data attribute
		const requisitionId = this.getRequisitionId();
		if (!requisitionId) {
			return;
		}

		// Initialize candidates table
		this.requisitionCandidatesPage = 1;
		this.requisitionCandidatesSearch = '';
		this.requisitionCandidatesStatus = '';
		this.requisitionCandidatesOrderby = 'date';
		this.requisitionCandidatesOrder = 'DESC';

		// Load initial candidates
		this.loadRequisitionCandidates(requisitionId, 1, false);

		// Setup event handlers
		const self = this;
		$('#ada-candidates-search-btn').on('click', function() {
			self.requisitionCandidatesPage = 1;
			self.requisitionCandidatesSearch = $('#ada-candidates-search').val();
			self.requisitionCandidatesStatus = $('#ada-candidates-status-filter').val();
			self.loadRequisitionCandidates(requisitionId, 1, false);
		});

		$('#ada-candidates-clear-btn').on('click', function() {
			$('#ada-candidates-search').val('');
			$('#ada-candidates-status-filter').val('');
			self.requisitionCandidatesPage = 1;
			self.requisitionCandidatesSearch = '';
			self.requisitionCandidatesStatus = '';
			self.loadRequisitionCandidates(requisitionId, 1, false);
		});

		$('#ada-candidates-search').on('keypress', function(e) {
			if (e.which === 13) {
				$('#ada-candidates-search-btn').click();
			}
		});

		$('#ada-candidates-load-more').on('click', function() {
			self.requisitionCandidatesPage++;
			self.loadRequisitionCandidates(requisitionId, self.requisitionCandidatesPage, true);
		});

		// Table header sorting
		$('#ada-requisition-candidates-table thead th[data-sort]').on('click', function() {
			const sortField = $(this).data('sort');
			if (self.requisitionCandidatesOrderby === sortField) {
				self.requisitionCandidatesOrder = self.requisitionCandidatesOrder === 'ASC' ? 'DESC' : 'ASC';
			} else {
				self.requisitionCandidatesOrderby = sortField;
				self.requisitionCandidatesOrder = 'DESC';
			}
			self.requisitionCandidatesPage = 1;
			self.loadRequisitionCandidates(requisitionId, 1, false);
		});
	},

	getRequisitionId: function() {
		// Try to get from URL
		const path = window.location.pathname;
		const match = path.match(/\/ats\/requisition\/(\d+)/);
		if (match && match[1]) {
			return parseInt(match[1], 10);
		}
		// Try data attribute
		const reqId = $('.ada-ats-requisition-detail').data('requisition-id');
		if (reqId) {
			return parseInt(reqId, 10);
		}
		return null;
	},

	loadRequisitionCandidates: function(requisitionId, page, append) {
		append = append || false;

		if (!requisitionId) {
			return;
		}

		if (!append) {
			$('#ada-requisition-candidates-loading').show();
			$('#ada-requisition-candidates-tbody').html('<tr><td colspan="6">Loading...</td></tr>');
		}

		$.ajax({
			url: adaATS.ajaxUrl,
			type: 'POST',
			data: {
				action: 'ada_get_requisition_candidates',
				nonce: adaATS.ajaxNonce,
				requisition_id: requisitionId,
				page: page,
				per_page: 25,
				search: this.requisitionCandidatesSearch || '',
				status: this.requisitionCandidatesStatus || '',
				orderby: this.requisitionCandidatesOrderby || 'date',
				order: this.requisitionCandidatesOrder || 'DESC',
			},
			success: function(response) {
				$('#ada-requisition-candidates-loading').hide();
				if (response.success) {
					if (append && response.data.candidates) {
						AdaATS.appendRequisitionCandidates(response.data.candidates);
					} else {
						AdaATS.renderRequisitionCandidates(response.data);
					}

					// Show/hide load more button
					if (response.data && response.data.has_more) {
						$('#ada-candidates-load-more').show();
					} else {
						$('#ada-candidates-load-more').hide();
					}
				} else {
					if (!append) {
						const errorMsg = response.data && response.data.message ? AdaATS.escapeHtml(response.data.message) : 'Unknown error';
						$('#ada-requisition-candidates-tbody').html('<tr><td colspan="6">Error: ' + errorMsg + '</td></tr>');
					}
				}
			},
			error: function() {
				$('#ada-requisition-candidates-loading').hide();
				if (!append) {
					$('#ada-requisition-candidates-tbody').html('<tr><td colspan="6">Error loading candidates</td></tr>');
				}
			}
		});
	},

	renderRequisitionCandidates: function(data) {
		const candidates = data.candidates || [];
		const canUpdateStatus = adaATS.canEdit || false;

		if (candidates.length === 0) {
			$('#ada-requisition-candidates-tbody').html('<tr><td colspan="6">No candidates found</td></tr>');
			return;
		}

		let html = '';
		const self = this;
		candidates.forEach(function(candidate) {
			html += self.renderRequisitionCandidateRow(candidate, canUpdateStatus);
		});

		$('#ada-requisition-candidates-tbody').html(html);
		this.attachRequisitionCandidateHandlers();
	},

	appendRequisitionCandidates: function(candidates) {
		const canUpdateStatus = adaATS.canEdit || false;
		let html = '';
		const self = this;
		candidates.forEach(function(candidate) {
			html += self.renderRequisitionCandidateRow(candidate, canUpdateStatus);
		});

		$('#ada-requisition-candidates-tbody').append(html);
		this.attachRequisitionCandidateHandlers();
	},

	renderRequisitionCandidateRow: function(candidate, canUpdateStatus) {
		const name = candidate.name || '';
		const nameParts = name.split(' ', 2);
		const firstName = nameParts[0] || '';
		const lastName = nameParts[1] || '';
		// Use first available status as fallback instead of hardcoded 'review'
		const firstStatus = this.getFirstAvailableStatus();
		const status = candidate.status || firstStatus || '';
		const dateApplied = candidate.date_applied || '';
		const email = candidate.email || '';
		const phone = candidate.phone || '';
		const resumeUrl = candidate.resume_url || '';
		const candidateId = candidate.id || 0;

		// Build status dropdown if user can update
		let statusHtml = '';
		if (canUpdateStatus) {
			const allStatuses = adaATS.statuses || [];
			const requisitionId = this.getRequisitionId();
			statusHtml = '<select class="ada-candidate-status-select ada-ats-input" data-candidate-id="' + candidateId + '" data-requisition-id="' + requisitionId + '">';
			allStatuses.forEach(function(statusObj) {
				const statusName = statusObj.name || '';
				const statusSlug = statusObj.slug || '';
				const steps = statusObj.steps || [];
				if (statusSlug) {
					statusHtml += '<option value="' + this.escapeHtml(statusSlug) + '"' + (statusSlug === status ? ' selected' : '') + '>' + this.escapeHtml(statusName) + '</option>';
					if (steps && steps.length > 0) {
						steps.forEach(function(step) {
							const stepName = step.name || '';
							const stepSlug = step.slug || '';
							if (stepSlug) {
								statusHtml += '<option value="' + this.escapeHtml(stepSlug) + '"' + (stepSlug === status ? ' selected' : '') + '>— ' + this.escapeHtml(statusName) + ': ' + this.escapeHtml(stepName) + '</option>';
							}
						}.bind(this));
					}
				}
			}.bind(this));
			statusHtml += '</select>';
		} else {
			statusHtml = this.escapeHtml(status);
		}

		// Build resume link
		let resumeHtml = '—';
		if (resumeUrl) {
			resumeHtml = '<a href="' + this.escapeHtml(this.gatedResumeUrl(resumeUrl)) + '" target="_blank" rel="noopener noreferrer" class="ada-resume-link">View</a>';
		}

		return '<tr>' +
			'<td class="ada-requisition-candidate-name-cell"><a href="/ats/candidate/' + candidateId + '">' + this.escapeHtml(firstName) + ' ' + this.escapeHtml(lastName) + '</a></td>' +
			'<td class="ada-requisition-candidate-status-cell">' + statusHtml + '</td>' +
			'<td class="ada-requisition-candidate-date-cell">' + this.escapeHtml(dateApplied) + '</td>' +
			'<td class="ada-requisition-candidate-email-cell">' + this.escapeHtml(email) + '</td>' +
			'<td class="ada-requisition-candidate-phone-cell">' + this.escapeHtml(phone) + '</td>' +
			'<td class="ada-requisition-candidate-resume-cell">' + resumeHtml + '</td>' +
			'</tr>';
	},

	attachRequisitionCandidateHandlers: function() {
		const self = this;
		$('.ada-candidate-status-select').off('change').on('change', function() {
			const select = $(this);
			const candidateId = select.data('candidate-id');
			const requisitionId = select.data('requisition-id') || self.getRequisitionId();
			const newStatus = select.val();

			if (!candidateId || !newStatus || !requisitionId) {
				return;
			}

			// Disable select during update
			select.prop('disabled', true);

			$.ajax({
				url: adaATS.ajaxUrl,
				type: 'POST',
				data: {
					action: 'ada_update_candidate_status_inline',
					nonce: adaATS.ajaxNonce,
					candidate_id: candidateId,
					requisition_id: requisitionId,
					status: newStatus,
				},
				success: function(response) {
					select.prop('disabled', false);
					if (response.success) {
						// Status updated successfully
					} else {
						adaAlert('Error: ' + (response.data && response.data.message ? response.data.message : 'Failed to update status'));
						// Reload to get correct status
						const requisitionId = self.getRequisitionId();
						if (requisitionId) {
							self.loadRequisitionCandidates(requisitionId, self.requisitionCandidatesPage, false);
						}
					}
				},
				error: function() {
					select.prop('disabled', false);
					adaAlert('Error updating status');
					// Reload to get correct status
					const requisitionId = self.getRequisitionId();
					if (requisitionId) {
						self.loadRequisitionCandidates(requisitionId, self.requisitionCandidatesPage, false);
					}
				}
			});
		});
	}
	};

	// Initialize when DOM is ready
	$(document).ready(function() {
		if (typeof adaATS !== 'undefined' && adaATS.ajaxUrl && adaATS.ajaxNonce) {
			AdaATS.init();
		} else if (typeof adaATS !== 'undefined' && adaATS.apiUrl) {
			// Public jobs page - minimal initialization
			AdaATS.initPublicJobs();
		} else {
			// Fallback minimal adaATS object
			window.adaATS = window.adaATS || {
				ajaxUrl: '',
				ajaxNonce: '',
				apiUrl: '',
				nonce: '',
				canEdit: false,
			};
			console.warn('AdaATS: AJAX configuration not found. Some features may not work.');
			if ($('#ada-application-fields').length) {
				AdaATS.initPublicJobs();
			}
		}
	});

	// Public jobs form submission
	$(document).on('submit', '.ada-public-application-form', function(e) {
		e.preventDefault();
		const form = $(this);
		const jobId = form.data('job-id');
		if (jobId && typeof AdaATS !== 'undefined' && AdaATS.submitPublicApplication) {
			AdaATS.submitPublicApplication(jobId, $(this));
		}
	});

})(jQuery);


