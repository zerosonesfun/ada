/**
 * Ada Theme - Game Mode JavaScript
 *
 * @package AdaTheme
 * @author Billy Wilcosky
 * @since 1.0.0
 */

(function($) {
	'use strict';

	const AdaGameMode = {
		modal: null,
		candidates: [],
		selectedCandidate: null,
		selectedRequisition: null,
		conversations: [],
		endGameStatus: '',
		currentPage: 1,
		loading: false,
		hasMore: true,
		currentPoints: 0,
		messagesSentThisHour: [], // Track candidate IDs messaged within current hour
		gameModeStartTime: null,
		hourlyPointsInterval: null,
		availableRequisitions: [],
		selectedRequisitionId: 0, // 0 means "All requisitions"

		init: function() {
			$(document).ready(() => {
				this.setupEventHandlers();
			});
		},

		setupEventHandlers: function() {
			// Game Mode button
			$(document).on('click', '#ada-game-mode-btn', () => {
				this.openModal();
			});

			// Close modal
			$(document).on('click', '.ada-game-mode-close', () => {
				this.closeModal();
			});

			// Click outside to close
			$(document).on('click', '.ada-game-mode-overlay', (e) => {
				if (e.target === e.currentTarget) {
					this.closeModal();
				}
			});

			// Escape closes the dialog
			$(document).on('keydown.adaGameMode', (e) => {
				if (e.key === 'Escape' && this.modal && this.modal.is(':visible')) {
					this.closeModal();
				}
			});

			// Load more candidates
			$(document).on('click', '#ada-game-mode-load-more', () => {
				this.loadMoreCandidates();
			});

			// Requisition selector change
			$(document).on('change', '#ada-game-mode-req-selector', () => {
				const requisitionId = parseInt($('#ada-game-mode-req-selector').val()) || 0;
				this.selectedRequisitionId = requisitionId;
				// Reset and reload candidates
				this.currentPage = 1;
				this.loadCandidatesOnly(false);
			});

			// Mute button
			$(document).on('click', '#ada-game-mode-mute-btn', () => {
				this.toggleMute();
			});

			// Candidate click
			$(document).on('click', '.ada-game-mode-candidate', (e) => {
				const candidateId = $(e.currentTarget).data('candidate-id');
				this.selectCandidate(candidateId);
			});

			// Requisition select
			$(document).on('change', '#ada-game-mode-requisition-select', async (e) => {
				const requisitionId = parseInt($(e.target).val());
				if (!this.selectedCandidate || !requisitionId) {
					return;
				}
				this.selectedRequisition = requisitionId;
				await this.loadCandidateConversation();
			});

			// Send message
			$(document).on('click', '.ada-game-mode-choice', (e) => {
				const messageKey = $(e.currentTarget).data('message-key');
				this.sendMessage(messageKey);
			});

			// Hire button
			$(document).on('click', '#ada-game-mode-hire-btn', () => {
				this.hireCandidate();
			});
		},

		openModal: function() {
			this.loadInitialData();
		},

		loadInitialData: async function() {
			try {
				// Load requisitions, conversations, and points in parallel first
				const [requisitionsData, conversationsData, pointsData] = await Promise.all([
					this.fetchRequisitions(),
					this.fetchConversations(),
					this.fetchPoints()
				]);
				
				// Store requisitions
				this.availableRequisitions = requisitionsData.requisitions || [];
				
				// Handle conversations response - could be array or object
				if (Array.isArray(conversationsData)) {
					this.conversations = conversationsData;
					this.endGameStatus = '';
				} else {
					this.conversations = conversationsData.conversations || [];
					this.endGameStatus = conversationsData.end_game_status || '';
					this.allStatuses = conversationsData.all_statuses || []; // Store status structure for parent status lookup
				}
				
				// Set initial points
				this.currentPoints = pointsData.points || 0;

				// Create modal first (must exist before populating selector)
				this.createModal();
				
				// Populate requisition selector now that modal exists
				this.populateRequisitionSelector();
				
				// Now load candidates with selected requisition (0 = all)
				const candidatesData = await this.fetchCandidates(1, this.selectedRequisitionId);
				this.candidates = candidatesData.candidates || [];
				this.hasMore = candidatesData.has_more || false;
				this.currentPage = 1;
				
				this.updatePointsDisplay();
				this.renderGameUI();
				this.startGameModeTracking();
			} catch (error) {
				console.error('Error loading Game Mode:', error);
				console.error('Error details:', {
					message: error.message,
					stack: error.stack,
					apiUrl: adaGameMode ? adaGameMode.apiUrl : 'undefined'
				});
				alert('Error loading Game Mode: ' + (error.message || 'Unknown error') + '. Please check the console for details.');
			}
		},

		populateRequisitionSelector: function() {
			const selector = $('#ada-game-mode-req-selector');
			if (!selector.length) return;
			
			// Clear existing options except "All Requisitions"
			selector.find('option:not([value="0"])').remove();
			
			// Add requisition options with req # and title
			this.availableRequisitions.forEach(req => {
				selector.append(`<option value="${req.id}">Req #${req.id}: ${this.escapeHtml(req.title)}</option>`);
			});
		},

		createModal: function() {
			if (this.modal) {
				this.modal.remove();
			}

			this.previousActiveElement = document.activeElement;
			$('#ada-game-mode-btn').attr('aria-expanded', 'true');

			const modalHTML = `
				<div class="ada-game-mode-overlay" role="presentation">
					<audio id="ada-game-mode-soundtrack" loop autoplay>
						<source src="${typeof adaGameMode !== 'undefined' && adaGameMode.audioUrl ? adaGameMode.audioUrl : '../audio/foggy-day.mp3'}" type="audio/mpeg">
					</audio>
					<div class="ada-game-mode-modal" role="dialog" aria-modal="true" aria-labelledby="ada-game-mode-title" tabindex="-1">
						<div class="ada-game-mode-modal-header">
							<div class="ada-game-mode-header-left">
								<h2 id="ada-game-mode-title" class="screen-reader-text">Game Mode</h2>
								<button type="button" class="ada-game-mode-mute-btn" id="ada-game-mode-mute-btn" aria-label="Mute/Unmute">Mute</button>
								<div class="ada-game-mode-points-display" id="ada-game-mode-points-display">
									<span class="ada-game-mode-points-label">Points:</span>
									<span class="ada-game-mode-points-value" id="ada-game-mode-points-value">0</span>
								</div>
								<div class="ada-game-mode-requisition-filter" id="ada-game-mode-requisition-filter">
									<label for="ada-game-mode-req-selector" class="screen-reader-text">Filter by requisition</label>
									<select id="ada-game-mode-req-selector" class="ada-game-mode-select">
										<option value="0">All Requisitions</option>
									</select>
								</div>
							</div>
							<button type="button" class="ada-game-mode-close" aria-label="Close Game Mode"><span aria-hidden="true">×</span></button>
						</div>
						<div class="ada-game-mode-container">
							<div class="ada-game-mode-left">
								<div class="ada-game-mode-building-container">
									<div class="ada-game-mode-trees-left">
										<div class="ada-game-mode-tree"></div>
										<div class="ada-game-mode-tree"></div>
										<div class="ada-game-mode-tree"></div>
									</div>
									<div class="ada-game-mode-building-area">
										<div class="ada-game-mode-building"></div>
									</div>
									<div class="ada-game-mode-trees-right">
										<div class="ada-game-mode-tree"></div>
										<div class="ada-game-mode-tree"></div>
										<div class="ada-game-mode-tree"></div>
									</div>
									<div class="ada-game-mode-candidates-line" id="ada-game-mode-candidates-line"></div>
									<div class="ada-game-mode-candidate-info" id="ada-game-mode-candidate-info"></div>
									<button id="ada-game-mode-load-more" class="ada-game-mode-load-more-btn" style="display:none;">Load More</button>
								</div>
							</div>
							<div class="ada-game-mode-right">
								<div class="ada-game-mode-chat">
									<div class="ada-game-mode-chat-header">
										<h3 id="ada-game-mode-chat-title">Chat</h3>
										<button id="ada-game-mode-hire-btn" class="ada-game-mode-hire-btn" style="display:none;">Hire</button>
									</div>
									<div class="ada-game-mode-requisition-selector-container" id="ada-game-mode-requisition-selector-container" style="display:none;"></div>
									<div class="ada-game-mode-chat-messages" id="ada-game-mode-chat-messages"></div>
									<div class="ada-game-mode-chat-input" id="ada-game-mode-chat-input"></div>
								</div>
							</div>
						</div>
					</div>
				</div>
			`;

			$('body').append(modalHTML);
			this.modal = $('.ada-game-mode-overlay');
			const $dialog = this.modal.find('.ada-game-mode-modal');
			if ($dialog.length) {
				$dialog.trigger('focus');
			}
			$('body').css('overflow', 'hidden');
			
			// Set image backgrounds using theme URL
			const imagesUrl = typeof adaGameMode !== 'undefined' && adaGameMode.imagesUrl ? adaGameMode.imagesUrl : '../images/';
			$('.ada-game-mode-building').css('background-image', `url(${imagesUrl}building.png)`);
			$('.ada-game-mode-tree').css('background-image', `url(${imagesUrl}tree.png)`);
			$('.ada-game-mode-candidate-sprite').css('background-image', `url(${imagesUrl}person.png)`);
			
			// Start background music
			this.startBackgroundMusic();
		},
		
		startBackgroundMusic: function() {
			const audio = document.getElementById('ada-game-mode-soundtrack');
			if (audio) {
				// Try to play, but handle autoplay restrictions
				const playPromise = audio.play();
				if (playPromise !== undefined) {
					playPromise.catch(error => {
						// Autoplay was prevented - user interaction required
					});
				}
			}
		},

		renderGameUI: function() {
			const lineContainer = $('#ada-game-mode-candidates-line');
			lineContainer.empty();

			if (this.candidates.length === 0) {
				lineContainer.html('<p class="ada-game-mode-empty">No candidates in line</p>');
				return;
			}

			const candidateSize = 40;
			const minGap = 10; // Minimum gap between candidates
			const container = $('.ada-game-mode-building-container');
			const building = $('.ada-game-mode-building');
			const buildingArea = $('.ada-game-mode-building-area');
			
			if (!container.length || !building.length) {
				return;
			}

			const containerWidth = container.width();
			const containerHeight = container.height();
			const buildingOffset = building.offset();
			const containerOffset = container.offset();
			const buildingLeft = buildingOffset.left - containerOffset.left;
			const buildingTop = buildingOffset.top - containerOffset.top;
			const buildingWidth = building.outerWidth();
			const buildingHeight = building.outerHeight();
			const buildingCenterX = buildingLeft + buildingWidth / 2;
			const buildingBottom = buildingTop + buildingHeight;
			
			// Get tree positions to avoid overlapping
			const treePositions = this.getTreePositions(container, containerOffset);
			
			// Sort candidates by step (lower steps first for positioning)
			const sortedCandidates = [...this.candidates].sort((a, b) => {
				const stepA = a.step !== undefined ? a.step : -1;
				const stepB = b.step !== undefined ? b.step : -1;
				return stepB - stepA; // Higher steps first (so they get better positions)
			});
			
			const placedCandidates = []; // Track placed positions to avoid overlaps
			const imagesUrl = typeof adaGameMode !== 'undefined' && adaGameMode.imagesUrl ? adaGameMode.imagesUrl : '../images/';
			
			sortedCandidates.forEach((candidate, index) => {
				const step = candidate.step !== undefined ? candidate.step : 0;
				let position;
				
				if (step <= 1) {
					// Step 0-1: Random placement at bottom
					position = this.findRandomBottomPosition(
						candidateSize, minGap, containerWidth, containerHeight,
						buildingLeft, buildingTop, buildingWidth, buildingHeight,
						placedCandidates, treePositions
					);
				} else if (step <= 3) {
					// Step 2-3: Closer to building
					position = this.findNearBuildingPosition(
						candidateSize, minGap, containerWidth, containerHeight,
						buildingCenterX, buildingBottom,
						placedCandidates, treePositions, false
					);
				} else {
					// Step 4+: Very close to building (without touching)
					position = this.findNearBuildingPosition(
						candidateSize, minGap, containerWidth, containerHeight,
						buildingCenterX, buildingBottom,
						placedCandidates, treePositions, true
					);
				}
				
				if (position) {
					const candidateEl = $(`
						<div class="ada-game-mode-candidate" data-candidate-id="${candidate.id}" data-index="${index}" data-name="${this.escapeHtml(candidate.name)}" data-req-count="${candidate.req_count}" data-step="${step}" style="position: absolute; left: ${position.x}px; top: ${position.y}px;">
							<div class="ada-game-mode-candidate-sprite" style="background-image: url(${imagesUrl}person.png);"></div>
						</div>
					`);

					// Hover/tap to show info at bottom
					const candidateInfo = `I'm ${this.escapeHtml(candidate.name)}. I've applied to ${candidate.req_count} job${candidate.req_count !== 1 ? 's' : ''} here.`;
					candidateEl.on('mouseenter touchstart', () => {
						$('#ada-game-mode-candidate-info').text(candidateInfo).show();
					}).on('mouseleave touchend', () => {
						setTimeout(() => {
							if (!$('.ada-game-mode-candidate:hover').length && !$('.ada-game-mode-candidate:active').length) {
								$('#ada-game-mode-candidate-info').hide();
							}
						}, 100);
					});

					lineContainer.append(candidateEl);
					placedCandidates.push({
						x: position.x,
						y: position.y,
						size: candidateSize
					});
				}
			});

			// Show/hide load more button
			if (this.hasMore) {
				$('#ada-game-mode-load-more').show();
			} else {
				$('#ada-game-mode-load-more').hide();
			}
		},

		getTreePositions: function(container, containerOffset) {
			const treePositions = [];
			const trees = $('.ada-game-mode-tree');
			
			trees.each(function() {
				const tree = $(this);
				const treeOffset = tree.offset();
				const x = treeOffset.left - containerOffset.left;
				const y = treeOffset.top - containerOffset.top;
				const width = tree.outerWidth();
				const height = tree.outerHeight();
				
				treePositions.push({
					x: x,
					y: y,
					width: width,
					height: height
				});
			});
			
			return treePositions;
		},

		checkOverlap: function(x, y, size, existingPositions, treePositions, buildingLeft, buildingTop, buildingWidth, buildingHeight) {
			// Check overlap with other candidates
			for (const pos of existingPositions) {
				const dx = Math.abs(x - pos.x);
				const dy = Math.abs(y - pos.y);
				if (dx < size + 10 && dy < size + 10) {
					return true;
				}
			}
			
			// Check overlap with trees
			for (const tree of treePositions) {
				if (x < tree.x + tree.width + 5 &&
					x + size > tree.x - 5 &&
					y < tree.y + tree.height + 5 &&
					y + size > tree.y - 5) {
					return true;
				}
			}
			
			// Check overlap with building
			if (x < buildingLeft + buildingWidth + 5 &&
				x + size > buildingLeft - 5 &&
				y < buildingTop + buildingHeight + 5 &&
				y + size > buildingTop - 5) {
				return true;
			}
			
			return false;
		},

		findRandomBottomPosition: function(size, minGap, containerWidth, containerHeight, buildingLeft, buildingTop, buildingWidth, buildingHeight, placedCandidates, treePositions) {
			// Position in bottom 30% of visible area, ensuring all candidates are visible
			const bottomAreaStart = containerHeight * 0.65; // Start from 65% down
			const bottomAreaEnd = containerHeight - 100; // Leave space for info display
			const maxAttempts = 100;
			
			for (let attempt = 0; attempt < maxAttempts; attempt++) {
				const x = minGap + Math.random() * (containerWidth - size - minGap * 2);
				const y = bottomAreaStart + Math.random() * (bottomAreaEnd - bottomAreaStart - size);
				
				// Ensure within visible bounds
				if (y >= 0 && y <= bottomAreaEnd && x >= minGap && x <= containerWidth - size - minGap) {
					if (!this.checkOverlap(x, y, size, placedCandidates, treePositions, buildingLeft, buildingTop, buildingWidth, buildingHeight)) {
						return { x: x, y: y };
					}
				}
			}
			
			// Fallback: return a position in visible area
			return { x: minGap, y: Math.max(bottomAreaStart, containerHeight - 150) };
		},

		findNearBuildingPosition: function(size, minGap, containerWidth, containerHeight, buildingCenterX, buildingBottom, placedCandidates, treePositions, veryClose) {
			const buildingLeft = buildingCenterX - 100; // Approximate building bounds
			const buildingTop = buildingBottom - 200;
			const buildingWidth = 200;
			const buildingHeight = 200;
			
			const distanceFromBuilding = veryClose ? size + 15 : size + 50;
			const maxAttempts = 50;
			
			// Ensure candidates stay in visible area (not too high, not too low)
			const minY = 50; // Minimum Y to stay visible
			const maxY = containerHeight - 120; // Maximum Y (leave space for info display)
			
			for (let attempt = 0; attempt < maxAttempts; attempt++) {
				const angle = Math.random() * Math.PI * 2;
				const distance = veryClose ? distanceFromBuilding + Math.random() * 30 : distanceFromBuilding + Math.random() * 80;
				
				const x = buildingCenterX + Math.cos(angle) * distance - size / 2;
				const y = buildingBottom + Math.sin(angle) * distance - size;
				
				// Ensure within visible bounds
				if (x >= minGap && x <= containerWidth - size - minGap &&
					y >= minY && y <= maxY) {
					
					if (!this.checkOverlap(x, y, size, placedCandidates, treePositions, buildingLeft, buildingTop, buildingWidth, buildingHeight)) {
						return { x: x, y: y };
					}
				}
			}
			
			// Fallback - ensure visible
			const fallbackY = Math.max(minY, Math.min(maxY, buildingBottom - size - (veryClose ? 20 : 60)));
			return { x: buildingCenterX - size / 2, y: fallbackY };
		},

		selectCandidate: async function(candidateId) {
			try {
				// Remove pulse from previously selected candidate
				$('.ada-game-mode-candidate.selected').removeClass('selected');
				
				// Load candidate data
				const candidate = await this.fetchCandidate(candidateId);
				this.selectedCandidate = candidate;
				this.selectedRequisition = null;

				// Add pulse to selected candidate
				$(`.ada-game-mode-candidate[data-candidate-id="${candidateId}"]`).addClass('selected');

				// Clear chat
				this.clearChat();

				// Update chat header to show candidate name as link
				const candidateUrl = window.location.origin + `/ats/candidate/${candidateId}`;
				const chatTitleHTML = `Chat with <a href="${candidateUrl}" target="_blank" class="ada-game-mode-candidate-name-link">${this.escapeHtml(candidate.name)}</a>`;
				$('#ada-game-mode-chat-title').html(chatTitleHTML);

				// Show hire button
				this.showHireButton();

				// Always show requisition selector so user knows which req they're working with
				if (candidate.requisitions.length > 0) {
					this.showRequisitionSelector(candidate.requisitions);
					// Auto-select first requisition and load its conversation
					const firstRequisition = candidate.requisitions[0];
					this.selectedRequisition = firstRequisition.id;
					$('#ada-game-mode-requisition-select').val(this.selectedRequisition);
					await this.loadCandidateConversation();
				} else {
					// No requisitions, just show initial message
					this.addChatMessage('system', `Started conversation with ${candidate.name}`);
				}
			} catch (error) {
				alert('Error loading candidate. Please try again.');
			}
		},

		loadCandidateConversation: async function() {
			if (!this.selectedCandidate || !this.selectedRequisition) {
				return;
			}

			try {
				// Reload candidate data to ensure we have the latest status
				// This is important when candidate has multiple requisitions
				const freshCandidate = await this.fetchCandidate(this.selectedCandidate.id);
				if (freshCandidate) {
					this.selectedCandidate = freshCandidate;
				}

				// Get conversation history from candidate data (if loaded) or fetch it
				let history = [];
				const requisition = this.selectedCandidate.requisitions.find(r => r.id === this.selectedRequisition);
				if (requisition && requisition.conversation_history) {
					history = requisition.conversation_history;
				} else {
					// Fallback: fetch conversation history
					const historyData = await this.fetchConversationHistory(this.selectedCandidate.id, this.selectedRequisition);
					history = historyData.history || [];
				}

				if (history.length > 0) {
					// Restore conversation history
					history.forEach(msg => {
						this.addChatMessage(msg.type, msg.message);
					});
				} else {
					// New conversation - show initial message
					this.addChatMessage('system', `Started conversation with ${this.selectedCandidate.name}`);
				}

				// Load conversation choices for current status
				this.loadConversationChoices();
			} catch (error) {
				this.addChatMessage('system', `Started conversation with ${this.selectedCandidate.name}`);
				this.loadConversationChoices();
			}
		},

		showRequisitionSelector: function(requisitions) {
			const selectorContainer = $('#ada-game-mode-requisition-selector-container');
			const labelText = requisitions.length > 1 ? 'Choose a req:' : 'Requisition:';
			const selectHTML = `
				<div class="ada-game-mode-requisition-selector">
					<label>${labelText}</label>
					<select id="ada-game-mode-requisition-select" class="ada-game-mode-select" ${requisitions.length === 1 ? 'disabled' : ''}>
						${requisitions.map(req => `<option value="${req.id}">${this.escapeHtml(req.title)}</option>`).join('')}
					</select>
				</div>
			`;
			selectorContainer.html(selectHTML).show();
		},

		loadConversationChoices: async function(overrideStatus = null) {
			if (!this.selectedCandidate || !this.selectedRequisition) {
				return;
			}

			// Ensure conversations are loaded from settings only
			if (!this.conversations || this.conversations.length === 0) {
				this.addChatMessage('system', 'No conversation templates configured. Please configure Game Mode conversations in Settings > Gamification.');
				return;
			}

			// Get current status for this specific requisition
			// If overrideStatus is provided (from response.new_status), use it directly
			// Otherwise, get status from the selected requisition
			let candidateStatus = overrideStatus;
			
			if (!candidateStatus) {
				// Get status from the selected requisition (most accurate)
				const requisition = this.selectedCandidate.requisitions.find(r => r.id === this.selectedRequisition);
				if (requisition) {
					candidateStatus = requisition.status || '';
				} else {
					// Fallback to global status if requisition not found
					candidateStatus = this.selectedCandidate.status || '';
				}
			}
			
			// Normalize empty/null/undefined status to empty string
			if (!candidateStatus || candidateStatus === 'null' || candidateStatus === 'undefined') {
				candidateStatus = '';
			}
			
			// Get all statuses from conversations array (in order)
			const allStatuses = this.conversations.map(c => c.status).filter(s => s);
			
			// Find current status index in the conversations array
			let currentStatusIndex = -1;
			if (candidateStatus && candidateStatus !== '') {
				currentStatusIndex = allStatuses.indexOf(candidateStatus);
			}
			
			// Check if candidate is at or past the end game status (only if status is valid)
			if (this.endGameStatus && currentStatusIndex !== -1) {
				const endGameIndex = allStatuses.indexOf(this.endGameStatus);
				if (endGameIndex !== -1 && currentStatusIndex >= endGameIndex) {
					const chatInput = $('#ada-game-mode-chat-input');
					chatInput.html('<div class="ada-game-mode-conversation-ended"><p><strong>The conversation has ended.</strong></p><p>This candidate has reached the final step in the game. No further conversation choices are available.</p></div>');
					return;
				}
			}
			
			// Find conversation for current status - try exact match first, then parent status for substeps
			let conversation = null;
			
			if (candidateStatus && candidateStatus !== '') {
				// First, try exact status match (works for both main statuses and substeps)
				conversation = this.conversations.find(conv => conv.status === candidateStatus);
				
				// If no exact match and we have status structure, try parent status (for substeps)
				if (!conversation && this.allStatuses && this.allStatuses.length > 0) {
					const parentStatus = this.getParentStatus(candidateStatus);
					if (parentStatus && parentStatus !== candidateStatus) {
						// Try to find conversation for parent status
						conversation = this.conversations.find(conv => conv.status === parentStatus);
					}
				}
				
				// If still no match, try by index (in case status order matches conversation order)
				if (!conversation && currentStatusIndex !== -1 && currentStatusIndex < this.conversations.length) {
					conversation = this.conversations[currentStatusIndex];
					// Verify the status matches (double-check)
					if (conversation && conversation.status !== candidateStatus) {
						conversation = null;
					}
				}
			}
			
			// If no conversation found for current status, use first conversation (for new candidates)
			if (!conversation && this.conversations.length > 0) {
				conversation = this.conversations[0];
			}
			
			// If still no conversation, show error
			if (!conversation) {
				this.addChatMessage('system', 'No conversation templates configured. Please configure Game Mode conversations in Settings > Gamification.');
				return;
			}

			if (!conversation.choices || conversation.choices.length === 0) {
				this.addChatMessage('system', `No conversation choices configured for status "${candidateStatus}". Please configure templates in Settings > Gamification.`);
				return;
			}

			// Show conversation choices
			const chatInput = $('#ada-game-mode-chat-input');
			const candidateName = this.selectedCandidate.name;
			const siteTitle = adaGameMode.siteTitle || 'Company';

			let choicesHTML = `
				<div class="ada-game-mode-conversation-choices">
					<p><strong>Choose what to say to ${this.escapeHtml(candidateName)}:</strong></p>
			`;

			conversation.choices.forEach((choice, index) => {
				const choiceText = choice.text
					.replace('{candidate_name}', candidateName)
					.replace('{Site Title}', siteTitle);
				
				choicesHTML += `
					<button class="ada-game-mode-choice ada-ats-button" data-message-key="${choice.key}">
						${index + 1}. ${this.escapeHtml(choiceText)}
					</button>
				`;
			});

			choicesHTML += '</div>';
			chatInput.html(choicesHTML);
		},

		sendMessage: async function(messageKey) {
			if (!this.selectedCandidate || !this.selectedRequisition || !messageKey) {
				return;
			}

			// Find the message template
			let messageTemplate = null;
			for (const conv of this.conversations) {
				for (const choice of conv.choices || []) {
					if (choice.key === messageKey) {
						messageTemplate = choice;
						break;
					}
				}
				if (messageTemplate) break;
			}

			if (!messageTemplate) {
				return;
			}

			// Add recruiter message to chat immediately for better UX
			const recruiterText = messageTemplate.text
				.replace('{candidate_name}', this.selectedCandidate.name)
				.replace('{Site Title}', adaGameMode.siteTitle || 'Company');
			this.addChatMessage('recruiter', recruiterText);

			// Clear choices
			$('#ada-game-mode-chat-input').html('');

			// Send message to API (backend saves to conversation history)
			try {
				const response = await this.sendMessageToAPI(messageKey);
				
				// Track message sent for points bonus
				if (this.selectedCandidate && this.selectedCandidate.id) {
					await this.trackMessageSent(this.selectedCandidate.id);
				}
				
				// Add candidate response (backend already saved both messages to history)
				if (response.response) {
					this.addChatMessage('candidate', response.response);
				}

				// Handle rejection animation
				if (response.is_rejection) {
					this.animateRejection(this.selectedCandidate.id);
					// Clear selection after rejection
					setTimeout(async () => {
						const candidateId = this.selectedCandidate ? this.selectedCandidate.id : null;
						this.selectedCandidate = null;
						this.selectedRequisition = null;
						this.clearChat();
						// Check and remove candidate if finished in all reqs (don't reload all candidates)
						if (candidateId) {
							await this.checkAndRemoveCandidate(candidateId);
						}
					}, 2000);
				} else {
					// Reload candidate data to get fully updated status from server
					// This ensures we have the latest status for the selected requisition
					try {
						const updatedCandidate = await this.fetchCandidate(this.selectedCandidate.id);
						this.selectedCandidate = updatedCandidate;
						
						// Get the updated requisition status from the fresh candidate data
						const requisition = updatedCandidate.requisitions.find(r => r.id === this.selectedRequisition);
						if (!requisition) {
							// Requisition not found, can't continue
							return;
						}
						
						// Ensure status is updated (use response.new_status as final authority)
						const finalStatus = response.new_status || requisition.status || '';
						if (finalStatus) {
							requisition.status = finalStatus;
						}
						
						// Check if candidate reached final step (not rejected/hired, but final status)
						if (finalStatus) {
							// Get all statuses to determine if this is the final step
							const allStatuses = this.conversations.map(c => c.status).filter(s => s);
							const finalStatusIndex = allStatuses.length - 1;
							const currentStatusIndex = allStatuses.indexOf(finalStatus);
							
							// Check if this is the final step (before rejected/hired)
							// Final step is typically second-to-last (last is rejected)
							const isFinalStep = (currentStatusIndex === finalStatusIndex - 1) || 
												(currentStatusIndex === finalStatusIndex && !this.endGameStatus);
							
							// Check if candidate should walk into building (final step completed)
							if (isFinalStep) {
								const candidateId = this.selectedCandidate.id;
								// Animate candidate walking into building
								this.animateWalkIntoBuilding(candidateId);
								// Clear selection after animation
								setTimeout(async () => {
									this.selectedCandidate = null;
									this.selectedRequisition = null;
									this.clearChat();
									// Check and remove candidate if finished in all reqs (don't reload all candidates)
									await this.checkAndRemoveCandidate(candidateId);
								}, 3000);
								return; // Don't load more conversation choices
							}
						}
						
						// Load conversation choices for the updated status immediately
						// Pass the new status to ensure we load the correct conversation
						this.loadConversationChoices(finalStatus);
					} catch (error) {
						// Fallback: update status locally and try to load choices
						const requisition = this.selectedCandidate.requisitions.find(r => r.id === this.selectedRequisition);
						if (requisition && response.new_status) {
							requisition.status = response.new_status;
						}
						// Load conversation choices for the new status immediately
						if (response.new_status) {
							this.loadConversationChoices(response.new_status);
						} else {
							// If no new_status in response, reload candidate and try again
							this.loadCandidateConversation();
						}
					}
					
					// Update only this candidate's position (don't re-render all candidates)
					if (response.new_status && this.selectedCandidate) {
						await this.updateSingleCandidatePosition(this.selectedCandidate.id, response.new_status);
					}
				}
		} catch (error) {
			this.addChatMessage('system', 'Error sending message. Please try again.');
		}
		},

		hireCandidate: async function() {
			if (!this.selectedCandidate || !this.selectedRequisition) {
				alert('Please select a candidate and requisition first.');
				return;
			}

			try {
				const candidateId = this.selectedCandidate.id;
				const candidateName = this.selectedCandidate.name;
				
				await this.hireCandidateAPI();
				
				// Add chat message
				this.addChatMessage('system', `${candidateName} has been hired!`);

				// Animate candidate entering building, bouncing, then disappearing
				this.animateHire(candidateId);

				// Clear selection
				this.selectedCandidate = null;
				this.selectedRequisition = null;
				this.clearChat();
				
				// Reload candidates after animation (will automatically filter out if hired in all reqs)
				setTimeout(() => {
					this.loadCandidatesOnly();
				}, 4500); // After animation completes (2s move + 2.5s zoom/vanish = 4.5s total)
			} catch (error) {
				alert('Error hiring candidate. Please try again.');
			}
		},

		animateRejection: function(candidateId) {
			const candidateEl = $(`.ada-game-mode-candidate[data-candidate-id="${candidateId}"]`);
			if (!candidateEl.length) return;
			
			candidateEl.addClass('ada-game-mode-rejected');
			
			// Animation will play, then candidate will be removed when candidates list reloads
			// The backend filters out candidates rejected/hired in all requisitions
		},

		animateWalkIntoBuilding: function(candidateId) {
			const candidateEl = $(`.ada-game-mode-candidate[data-candidate-id="${candidateId}"]`);
			if (candidateEl.length === 0) {
				return;
			}

			const building = $('.ada-game-mode-building');
			if (building.length === 0) {
				candidateEl.remove();
				return;
			}

			// Get current position of candidate relative to the modal
			const candidateOffset = candidateEl.offset();
			const modalOffset = this.modal.offset();
			const candidateX = candidateOffset.left - modalOffset.left;
			const candidateY = candidateOffset.top - modalOffset.top;

			// Get target position (center of the building door) relative to the modal
			const buildingOffset = building.offset();
			const buildingWidth = building.outerWidth();
			const buildingHeight = building.outerHeight();
			const targetX = (buildingOffset.left - modalOffset.left) + (buildingWidth / 2) - (candidateEl.width() / 2);
			const targetY = (buildingOffset.top - modalOffset.top) + buildingHeight - (candidateEl.height() / 2);

			// Set initial position for absolute animation
			candidateEl.css({
				position: 'absolute',
				left: candidateX + 'px',
				top: candidateY + 'px',
				zIndex: 1000
			});

			// Apply animation class
			candidateEl.addClass('ada-game-mode-walking-into-building');

			// Set CSS variables for animation
			candidateEl[0].style.setProperty('--target-x', `${targetX - candidateX}px`);
			candidateEl[0].style.setProperty('--target-y', `${targetY - candidateY}px`);

			// Remove element after animation completes
			candidateEl.one('animationend', () => {
				candidateEl.remove();
				// Remove from candidates array
				this.candidates = this.candidates.filter(c => c.id !== candidateId);
			});
		},

		animateHire: function(candidateId) {
			const candidateEl = $(`.ada-game-mode-candidate[data-candidate-id="${candidateId}"]`);
			if (!candidateEl.length) return;
			
			const building = $('.ada-game-mode-building');
			if (building.length === 0) {
				candidateEl.remove();
				return;
			}
			
			// Get container for relative positioning
			const container = $('.ada-game-mode-building-container');
			if (!container.length) {
				candidateEl.remove();
				return;
			}
			
			// Get current position of candidate relative to the container
			const candidateOffset = candidateEl.offset();
			const containerOffset = container.offset();
			const candidateX = candidateOffset.left - containerOffset.left;
			const candidateY = candidateOffset.top - containerOffset.top;
			
			// Get target position (center of the building door) relative to the container
			const buildingOffset = building.offset();
			const buildingWidth = building.outerWidth();
			const buildingHeight = building.outerHeight();
			const targetX = (buildingOffset.left - containerOffset.left) + (buildingWidth / 2) - (candidateEl.width() / 2);
			const targetY = (buildingOffset.top - containerOffset.top) + buildingHeight - (candidateEl.height() / 2);
			
			// Set initial position for absolute animation
			candidateEl.css({
				position: 'absolute',
				left: candidateX + 'px',
				top: candidateY + 'px',
				zIndex: 1000
			});
			
			// First, animate to building door (2 seconds)
			candidateEl.animate({
				left: targetX + 'px',
				top: targetY + 'px'
			}, 2000, 'swing', function() {
				// After reaching building, start zoom out and vanish effect
				candidateEl.addClass('ada-game-mode-hired');
				
				// Remove element after animation completes (2 seconds for zoom/vanish)
				setTimeout(() => {
					candidateEl.remove();
					// Remove from candidates array
					this.candidates = this.candidates.filter(c => c.id !== candidateId);
				}, 2000);
			}.bind(this));
		},

		getParentStatus: function(statusSlug) {
			if (!statusSlug || !this.allStatuses || this.allStatuses.length === 0) {
				return '';
			}
			
			// Check if it's a main status or substep
			for (const status of this.allStatuses) {
				const slug = status.slug || '';
				
				// If it's the main status itself, return it
				if (slug === statusSlug) {
					return slug;
				}
				
				// Check if it's a substep of this status
				if (status.steps && Array.isArray(status.steps)) {
					for (const step of status.steps) {
						const stepSlug = step.slug || '';
						if (stepSlug === statusSlug) {
							return slug; // Return parent status
						}
					}
				}
			}
			
			return '';
		},

		addChatMessage: function(type, message) {
			const messagesContainer = $('#ada-game-mode-chat-messages');
			const messageClass = `ada-game-mode-message-${type}`;
			const messageHTML = `
				<div class="ada-game-mode-message ${messageClass}">
					<p>${this.escapeHtml(message)}</p>
				</div>
			`;
			messagesContainer.append(messageHTML);
			messagesContainer.scrollTop(messagesContainer[0].scrollHeight);
		},

		clearChat: function() {
			$('#ada-game-mode-chat-messages').empty();
			$('#ada-game-mode-chat-input').empty();
			$('#ada-game-mode-requisition-selector-container').hide().empty();
			$('#ada-game-mode-hire-btn').hide();
			$('#ada-game-mode-chat-title').text('Chat');
			$('#ada-game-mode-candidate-info').hide();
			// Remove pulse from selected candidate
			$('.ada-game-mode-candidate.selected').removeClass('selected');
		},

		showHireButton: function() {
			$('#ada-game-mode-hire-btn').show();
		},

		loadMoreCandidates: function() {
			if (this.loading || !this.hasMore) {
				return;
			}
			this.currentPage++;
			this.loadCandidatesOnly(false); // Replace, don't append
		},

		loadCandidatesOnly: async function(append = false) {
			if (this.loading) return;

			this.loading = true;
			try {
				const data = await this.fetchCandidates(this.currentPage, this.selectedRequisitionId);
				
				if (append) {
					this.candidates = [...this.candidates, ...(data.candidates || [])];
				} else {
					this.candidates = data.candidates || [];
					if (this.currentPage === 1) {
						// Only reset if explicitly loading page 1
					}
				}

				this.hasMore = data.has_more || false;
				this.renderGameUI();
			} catch (error) {
				// Error loading candidates
			} finally {
				this.loading = false;
			}
		},

		toggleMute: function() {
			const audio = document.getElementById('ada-game-mode-soundtrack');
			const muteBtn = $('#ada-game-mode-mute-btn');
			
			if (audio) {
				if (audio.muted) {
					audio.muted = false;
					muteBtn.text('Mute');
					muteBtn.attr('aria-label', 'Mute');
				} else {
					audio.muted = true;
					muteBtn.text('Unmute');
					muteBtn.attr('aria-label', 'Unmute');
				}
			}
		},

		closeModal: function() {
			if (this.modal) {
				// Stop background music
				const audio = document.getElementById('ada-game-mode-soundtrack');
				if (audio) {
					audio.pause();
					audio.currentTime = 0;
				}
				
				// Clear intervals
				if (this.hourlyPointsInterval) {
					clearInterval(this.hourlyPointsInterval);
					this.hourlyPointsInterval = null;
				}

				$('#ada-game-mode-btn').attr('aria-expanded', 'false');
				const returnFocus = this.previousActiveElement;
				
				this.modal.fadeOut(300, () => {
					this.modal.remove();
					this.modal = null;
					$('body').css('overflow', '');
					this.selectedCandidate = null;
					this.selectedRequisition = null;
					this.candidates = [];
					this.messagesSentThisHour = [];
					this.gameModeStartTime = null;
					if (returnFocus && typeof returnFocus.focus === 'function') {
						returnFocus.focus();
					}
				});
			}
		},

		// API Methods
		fetchRequisitions: async function() {
			const response = await fetch(`${adaGameMode.apiUrl}requisitions`, {
				headers: {
					'X-WP-Nonce': adaGameMode.nonce
				}
			});
			if (!response.ok) throw new Error('Failed to fetch requisitions');
			const data = await response.json();
			return data;
		},

		fetchCandidates: async function(page = 1, requisitionId = 0) {
			let url = `${adaGameMode.apiUrl}candidates?page=${page}&per_page=20`;
			if (requisitionId > 0) {
				url += `&requisition_id=${requisitionId}`;
			}
			const response = await fetch(url, {
				headers: {
					'X-WP-Nonce': adaGameMode.nonce
				}
			});
			if (!response.ok) throw new Error('Failed to fetch candidates');
			const data = await response.json();
			return data;
		},

		fetchCandidate: async function(candidateId) {
			const response = await fetch(`${adaGameMode.apiUrl}candidate/${candidateId}`, {
				headers: {
					'X-WP-Nonce': adaGameMode.nonce
				}
			});
			if (!response.ok) throw new Error('Failed to fetch candidate');
			const data = await response.json();
			return data;
		},

		fetchConversations: async function() {
			const response = await fetch(`${adaGameMode.apiUrl}conversations`, {
				headers: {
					'X-WP-Nonce': adaGameMode.nonce
				}
			});
			if (!response.ok) throw new Error('Failed to fetch conversations');
			const data = await response.json();
			
			// Handle both old format (array) and new format (object with conversations and end_game_status)
			if (Array.isArray(data)) {
				// Old format - just conversations array
				this.conversations = data;
				this.endGameStatus = '';
			} else {
				// New format - object with conversations and end_game_status
				this.conversations = data.conversations || [];
				this.endGameStatus = data.end_game_status || '';
			}
			
			return this.conversations;
		},

		fetchConversationHistory: async function(candidateId, requisitionId) {
			const response = await fetch(`${adaGameMode.apiUrl}conversation-history?candidate_id=${candidateId}&requisition_id=${requisitionId}`, {
				headers: {
					'X-WP-Nonce': adaGameMode.nonce
				}
			});
			if (!response.ok) throw new Error('Failed to fetch conversation history');
			const data = await response.json();
			return data;
		},

		sendMessageToAPI: async function(messageKey) {
			const response = await fetch(`${adaGameMode.apiUrl}send-message`, {
				method: 'POST',
				headers: {
					'Content-Type': 'application/json',
					'X-WP-Nonce': adaGameMode.nonce
				},
				body: JSON.stringify({
					candidate_id: this.selectedCandidate.id,
					requisition_id: this.selectedRequisition,
					message_key: messageKey
				})
			});
			if (!response.ok) throw new Error('Failed to send message');
			const data = await response.json();
			return data;
		},

		hireCandidateAPI: async function() {
			const response = await fetch(`${adaGameMode.apiUrl}hire`, {
				method: 'POST',
				headers: {
					'Content-Type': 'application/json',
					'X-WP-Nonce': adaGameMode.nonce
				},
				body: JSON.stringify({
					candidate_id: this.selectedCandidate.id,
					requisition_id: this.selectedRequisition
				})
			});
			if (!response.ok) throw new Error('Failed to hire candidate');
			const data = await response.json();
			return data;
		},

		fetchPoints: async function() {
			const response = await fetch(`${adaGameMode.apiUrl}points`, {
				headers: {
					'X-WP-Nonce': adaGameMode.nonce
				}
			});
			if (!response.ok) throw new Error('Failed to fetch points');
			const data = await response.json();
			return data;
		},

		refreshPoints: async function() {
			try {
				const pointsData = await this.fetchPoints();
				this.currentPoints = pointsData.points || 0;
				this.updatePointsDisplay();
			} catch (error) {
				// Error refreshing points
			}
		},

		updatePointsDisplay: function() {
			$('#ada-game-mode-points-value').text(this.currentPoints);
		},

		startGameModeTracking: function() {
			// Track game mode start time
			this.gameModeStartTime = Date.now();
			
			// Check for consecutive day bonus
			this.checkConsecutiveDayBonus();
			
			// Set up hourly points interval
			this.hourlyPointsInterval = setInterval(() => {
				this.awardHourlyPoints();
			}, 3600000); // Every hour (3600000 ms)
			
			// Award first hour point after 1 hour
			setTimeout(() => {
				this.awardHourlyPoints();
			}, 3600000);
		},

		checkConsecutiveDayBonus: async function() {
			try {
				const response = await fetch(`${adaGameMode.apiUrl}check-consecutive-day`, {
					method: 'POST',
					headers: {
						'Content-Type': 'application/json',
						'X-WP-Nonce': adaGameMode.nonce
					}
				});
				if (response.ok) {
					const data = await response.json();
					if (data.awarded && data.points) {
						this.currentPoints += data.points;
						this.updatePointsDisplay();
					}
					// Refresh points from server to ensure accuracy
					await this.refreshPoints();
				}
			} catch (error) {
				// Error checking consecutive day
			}
		},

		awardHourlyPoints: async function() {
			try {
				const response = await fetch(`${adaGameMode.apiUrl}award-hourly-points`, {
					method: 'POST',
					headers: {
						'Content-Type': 'application/json',
						'X-WP-Nonce': adaGameMode.nonce
					}
				});
				if (response.ok) {
					const data = await response.json();
					if (data.awarded && data.points) {
						this.currentPoints += data.points;
						this.updatePointsDisplay();
					}
					// Refresh points from server to ensure accuracy
					await this.refreshPoints();
				}
			} catch (error) {
				// Error awarding hourly points
			}
		},

		trackMessageSent: async function(candidateId) {
			const now = Date.now();
			const oneHourAgo = now - 3600000;
			
			// Clean up old messages (older than 1 hour)
			this.messagesSentThisHour = this.messagesSentThisHour.filter(msg => msg.time > oneHourAgo);
			
			// Check if this candidate was already messaged this hour
			const alreadyMessaged = this.messagesSentThisHour.some(msg => msg.candidateId === candidateId);
			
			if (!alreadyMessaged) {
				// Add to tracking
				this.messagesSentThisHour.push({
					candidateId: candidateId,
					time: now
				});
				
				// Check if we've reached 5 different candidates
				if (this.messagesSentThisHour.length >= 5) {
					// Award points for messaging 5 different candidates
					try {
						const response = await fetch(`${adaGameMode.apiUrl}award-message-bonus`, {
							method: 'POST',
							headers: {
								'Content-Type': 'application/json',
								'X-WP-Nonce': adaGameMode.nonce
							},
							body: JSON.stringify({
								count: this.messagesSentThisHour.length
							})
						});
						if (response.ok) {
							const data = await response.json();
							if (data.awarded && data.points) {
								this.currentPoints += data.points;
								this.updatePointsDisplay();
								// Reset tracking after awarding
								this.messagesSentThisHour = [];
								// Refresh points from server to ensure accuracy
								await this.refreshPoints();
							}
						}
					} catch (error) {
						// Error awarding message bonus
					}
				}
			}
		},

		updateSingleCandidatePosition: async function(candidateId, newStatus) {
			// Get the candidate element
			const candidateEl = $(`.ada-game-mode-candidate[data-candidate-id="${candidateId}"]`);
			if (!candidateEl.length) {
				return;
			}

			// Reload candidate data to get all requisitions and calculate highest step
			// (like backend does - uses highest status across ALL requisitions)
			try {
				const updatedCandidate = await this.fetchCandidate(candidateId);
				if (!updatedCandidate || !updatedCandidate.requisitions) {
					return;
				}

				// Get all statuses to determine steps
				const allStatuses = this.conversations.map(c => c.status).filter(s => s);
				
				// Calculate highest step across all requisitions (like backend)
				let highestStep = 0;
				let highestStatus = '';
				
				for (const req of updatedCandidate.requisitions) {
					const status = req.status || '';
					if (status) {
						const statusIndex = allStatuses.indexOf(status);
						if (statusIndex !== -1 && statusIndex > highestStep) {
							highestStep = statusIndex;
							highestStatus = status;
						}
					}
				}

				// Update candidate data in array
				const candidateIndex = this.candidates.findIndex(c => c.id === candidateId);
				if (candidateIndex !== -1) {
					this.candidates[candidateIndex].status = highestStatus;
					this.candidates[candidateIndex].step = highestStep;
				}

				// Update the data attribute
				candidateEl.attr('data-step', highestStep);

				// Calculate new position based on step
				const container = $('.ada-game-mode-building-container');
				const building = $('.ada-game-mode-building');
				if (!container.length || !building.length) {
					return;
				}

				const containerWidth = container.width();
				const containerHeight = container.height();
				const containerOffset = container.offset();
				const buildingOffset = building.offset();
				const buildingLeft = buildingOffset.left - containerOffset.left;
				const buildingTop = buildingOffset.top - containerOffset.top;
				const buildingWidth = building.outerWidth();
				const buildingHeight = building.outerHeight();
				const buildingCenterX = buildingLeft + buildingWidth / 2;
				const buildingBottom = buildingTop + buildingHeight;

				const candidateSize = 40;
				const minGap = 10;
				const treePositions = this.getTreePositions(container, containerOffset);

				// Get all other candidate positions (excluding this one)
				const otherCandidatePositions = [];
				$('.ada-game-mode-candidate').each(function() {
					const $el = $(this);
					if ($el.data('candidate-id') !== candidateId) {
						const offset = $el.offset();
						const left = offset.left - containerOffset.left;
						const top = offset.top - containerOffset.top;
						otherCandidatePositions.push({
							x: left,
							y: top,
							size: candidateSize
						});
					}
				});

				// Get current position to ensure forward movement only
				const currentOffset = candidateEl.offset();
				const currentLeft = currentOffset.left - containerOffset.left;
				const currentTop = currentOffset.top - containerOffset.top;
				
				// Get current step from data attribute
				const currentStep = parseInt(candidateEl.attr('data-step') || '0', 10);
				
				// Calculate distance from building center to current position
				const currentDistanceFromBuilding = Math.sqrt(
					Math.pow(currentLeft - buildingCenterX, 2) + 
					Math.pow(currentTop - buildingBottom, 2)
				);

				// Only calculate new position if step actually increased
				if (highestStep > currentStep) {
					let newPosition;
					
					// Calculate progressive position based on step
					const totalStatuses = Math.max(allStatuses.length, 1);
					const stepProgress = Math.min(highestStep / Math.max(totalStatuses - 1, 1), 1); // 0 to 1
					
					// Calculate target Y position (higher step = higher Y = closer to building)
					// Start at bottom of container, move upward as step increases
					const minY = 50; // Minimum Y to stay visible
					const maxY = containerHeight - 120; // Maximum Y
					const bottomAreaStart = containerHeight * 0.65; // Start from 65% down (for step 0-1)
					const topAreaEnd = buildingBottom - candidateSize - 30; // Very close to building (for high steps)
					
					// Calculate target Y based on step progress - ensure it's higher (closer to building) than current
					const idealTargetY = bottomAreaStart - (stepProgress * (bottomAreaStart - topAreaEnd));
					// Ensure we're moving forward (upward/closer to building)
					const targetY = Math.min(idealTargetY, currentTop - 10); // Always move up at least 10px
					const clampedY = Math.max(minY, Math.min(maxY, targetY));
					
					// Target X should move toward building center as step increases
					// Start with current X, gradually move toward building center
					const currentX = currentLeft;
					const idealCenterX = buildingCenterX - candidateSize / 2;
					const xProgress = stepProgress; // How much to move toward center
					const targetX = currentX + (idealCenterX - currentX) * xProgress;
					
					// Ensure within bounds
					const clampedX = Math.max(minGap, Math.min(containerWidth - candidateSize - minGap, targetX));
					
					newPosition = { x: clampedX, y: clampedY };
					
					// Calculate distance from building center to new position
					const newDistanceFromBuilding = Math.sqrt(
						Math.pow(newPosition.x - buildingCenterX, 2) + 
						Math.pow(newPosition.y - buildingBottom, 2)
					);
					
					// Only move if new position is closer to building (forward movement)
					// Require meaningful forward movement (at least 20px closer)
					if (newDistanceFromBuilding < currentDistanceFromBuilding - 20) {
						// Set high z-index so candidate can move close to building
						candidateEl.css('z-index', '100');

						// Animate to new position
						candidateEl.animate({
							left: newPosition.x + 'px',
							top: newPosition.y + 'px'
						}, 800, 'swing');
					}
				}
			} catch (error) {
				// Error updating candidate position - continue silently
			}
		},

		checkAndRemoveCandidate: async function(candidateId) {
			// Check if candidate is finished (rejected/hired in all requisitions)
			try {
				const candidate = await this.fetchCandidate(candidateId);
				if (!candidate || !candidate.requisitions) {
					return;
				}

				// Get all statuses to determine rejected/hired statuses
				// Use dynamic status detection from conversations array
				const allStatuses = this.conversations.map(c => c.status).filter(s => s);
				
				// Get rejected status - last status in the array (or find by name)
				let rejectedStatus = null;
				if (allStatuses.length > 0) {
					// First try to find a status with "rejected" in the name
					const statusConfig = typeof adaATS !== 'undefined' && adaATS.statuses ? adaATS.statuses : [];
					for (const statusObj of statusConfig) {
						const slug = statusObj.slug || '';
						const name = statusObj.name || '';
						if (slug && (slug.toLowerCase().indexOf('rejected') !== -1 || name.toLowerCase().indexOf('rejected') !== -1)) {
							rejectedStatus = slug;
							break;
						}
					}
					// If not found, use the last status
					if (!rejectedStatus) {
						rejectedStatus = allStatuses[allStatuses.length - 1];
					}
				}

				// Find hired status - look for status with "hire" or "hired" in name
				let hiredStatus = null;
				if (allStatuses.length > 0) {
					const statusConfig = typeof adaATS !== 'undefined' && adaATS.statuses ? adaATS.statuses : [];
					for (const statusObj of statusConfig) {
						const slug = statusObj.slug || '';
						const name = statusObj.name || '';
						if (slug && (slug.toLowerCase().indexOf('hire') !== -1 || name.toLowerCase().indexOf('hire') !== -1)) {
							hiredStatus = slug;
							break;
						}
					}
					// Fallback: check statuses array directly
					if (!hiredStatus) {
						for (const status of allStatuses) {
							const slugLower = status.toLowerCase();
							if (slugLower.indexOf('hire') !== -1) {
								hiredStatus = status;
								break;
							}
						}
					}
				}

				// Check if finished in ALL requisitions
				let allFinished = true;
				if (candidate.requisitions.length > 0) {
					for (const req of candidate.requisitions) {
						const status = req.status || '';
						const isRejected = (rejectedStatus && status === rejectedStatus);
						const isHired = (hiredStatus && status === hiredStatus);

						if (!isRejected && !isHired) {
							allFinished = false;
							break;
						}
					}
				} else {
					allFinished = false;
				}

				// If finished in all requisitions, remove the candidate
				if (allFinished) {
					const candidateEl = $(`.ada-game-mode-candidate[data-candidate-id="${candidateId}"]`);
					if (candidateEl.length) {
						// Remove from DOM
						candidateEl.fadeOut(500, function() {
							$(this).remove();
						});
					}

					// Remove from candidates array
					this.candidates = this.candidates.filter(c => c.id !== candidateId);
				}
			} catch (error) {
				// Error checking candidate, don't remove
			}
		},

		escapeHtml: function(text) {
			const map = {
				'&': '&amp;',
				'<': '&lt;',
				'>': '&gt;',
				'"': '&quot;',
				"'": '&#039;'
			};
			return String(text).replace(/[&<>"']/g, m => map[m]);
		}
	};

	// Initialize on document ready
	AdaGameMode.init();

	// Expose globally
	window.AdaGameMode = AdaGameMode;

})(jQuery);

