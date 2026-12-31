/**
 * Ada Theme - Embed JavaScript
 *
 * @package AdaTheme
 * @author Billy Wilcosky
 * @since 1.0.0
 */

(function() {
	'use strict';

	const AdaEmbed = {
		apiUrl: '',
		apiKey: '',
		jobs: [],
		currentPage: 1,
		perPage: 25,
		hasMore: false,
		searchQuery: '',
		currentJob: null,
		filters: {},
		filterOptions: {},
		formSessionKey: null,
		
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
			// Get API URL and key from script tag
			const script = document.querySelector('script[data-api-url]');
			if (!script) {
				return;
			}

			this.apiUrl = script.getAttribute('data-api-url');
			this.apiKey = script.getAttribute('data-api-key');

			this.createModal();
			this.initContainers();
		},

		initContainers: function() {
			const containers = document.querySelectorAll('.ada-job-embed');
			
			containers.forEach(container => {
				const jobId = container.getAttribute('data-job-id');
				
				if (jobId) {
					// Single job mode
					this.loadSingleJob(jobId, container);
				} else {
					// List/search mode
					this.initListMode(container);
				}
			});
		},

		loadSingleJob: function(jobId, container) {
			fetch(this.apiUrl + 'jobs?job_id=' + encodeURIComponent(jobId))
				.then(response => {
					// Check if response is an error
					if (!response.ok) {
						return response.json().then(data => {
							throw { isError: true, data: data, status: response.status };
						});
					}
					return response.json();
				})
				.then(data => {
					if (data.id) {
						container.innerHTML = this.renderJobCard(data);
						this.attachEventHandlers(container);
					} else {
						// Check if it's a WP_Error response
						if (data.code === 'job_not_available' || data.message) {
							const message = data.message || 'This job is no longer available. Please take a look at our other opportunities.';
							const baseUrl = this.apiUrl.replace(/\/wp-json\/ada\/v1\/?$/, '');
							container.innerHTML = 
								'<div class="ada-job-not-available">' +
								'<p>' + this.escapeHtml(message) + '</p>' +
								'<p><a href="' + baseUrl + '/ats/jobs">View Other Opportunities</a></p>' +
								'</div>';
						} else {
							container.innerHTML = '<p>Job not found</p>';
						}
					}
				})
				.catch(error => {
					console.error('Error loading job:', error);
					let errorMessage = 'Error loading job';
					let showLink = false;
					
					if (error.isError && error.data) {
						const data = error.data;
						if (data.code === 'job_not_available' || (data.message && data.message.includes('no longer available'))) {
							errorMessage = data.message || 'This job is no longer available. Please take a look at our other opportunities.';
							showLink = true;
						}
					}
					
					const baseUrl = this.apiUrl.replace(/\/wp-json\/ada\/v1\/?$/, '');
					let html = '<div class="ada-job-not-available"><p>' + this.escapeHtml(errorMessage) + '</p>';
					if (showLink) {
						html += '<p><a href="' + baseUrl + '/ats/jobs">View Other Opportunities</a></p>';
					}
					html += '</div>';
					container.innerHTML = html;
				});
		},

		initListMode: function(container) {
			// Load filter options first
			this.loadFilterOptions(container);
		},

		loadFilterOptions: function(container) {
			fetch(this.apiUrl + 'jobs/filters')
				.then(response => response.json())
				.then(data => {
					this.filterOptions = data;
					this.renderListMode(container);
				})
				.catch(error => {
					console.error('Error loading filter options:', error);
					// Render without filters if API fails
					this.renderListMode(container);
				});
		},

		renderListMode: function(container) {
			// Build filter HTML
			let filterHtml = '';
			if (Object.keys(this.filterOptions).length > 0) {
				filterHtml = '<div class="ada-job-filters">';
				for (const [fieldName, filterData] of Object.entries(this.filterOptions)) {
					// Check if values exist and is not empty (handle both arrays and objects)
					const hasValues = filterData.values && (
						Array.isArray(filterData.values) ? filterData.values.length > 0 : 
						typeof filterData.values === 'object' ? Object.keys(filterData.values).length > 0 : 
						false
					);
					
					if (hasValues) {
						filterHtml += `
							<label class="ada-job-filter-label">
								${this.escapeHtml(filterData.label)}:
								<select class="ada-job-filter-select" data-field="${this.escapeHtml(fieldName)}">
									<option value="">All</option>
						`;
						// Handle salary_range specially - it's an object with keys and labels
						if (fieldName === 'salary_range' && typeof filterData.values === 'object' && !Array.isArray(filterData.values)) {
							for (const [key, label] of Object.entries(filterData.values)) {
								filterHtml += `<option value="${this.escapeHtml(key)}">${this.escapeHtml(label)}</option>`;
							}
						} else if (Array.isArray(filterData.values)) {
							filterData.values.forEach(value => {
								filterHtml += `<option value="${this.escapeHtml(value)}">${this.escapeHtml(value)}</option>`;
							});
						}
						filterHtml += `
								</select>
							</label>
						`;
					}
				}
				filterHtml += '</div>';
			}

			// Render search and list interface
			container.innerHTML = `
				<div class="ada-job-list-container">
					<div class="ada-job-search">
						<input type="text" class="ada-job-search-input" placeholder="Search jobs..." />
						<button type="button" class="ada-job-search-button">Search</button>
						<button type="button" class="ada-job-clear-search" style="display:none;">Clear</button>
					</div>
					${filterHtml}
					<div class="ada-job-list"></div>
					<div class="ada-job-load-more-container" style="display:none;">
						<button type="button" class="ada-job-load-more">Load More</button>
					</div>
					<div class="ada-job-loading" style="display:none;">Loading jobs...</div>
					<div class="ada-job-no-results" style="display:none;">No jobs found</div>
				</div>
			`;

			// Attach event handlers
			const searchInput = container.querySelector('.ada-job-search-input');
			const searchButton = container.querySelector('.ada-job-search-button');
			const clearButton = container.querySelector('.ada-job-clear-search');
			const loadMoreButton = container.querySelector('.ada-job-load-more');
			const filterSelects = container.querySelectorAll('.ada-job-filter-select');

			searchButton.addEventListener('click', () => this.handleSearch(container));
			clearButton.addEventListener('click', () => this.handleClearSearch(container));
			loadMoreButton.addEventListener('click', () => this.loadMoreJobs(container));
			
			// Search on Enter key
			searchInput.addEventListener('keypress', (e) => {
				if (e.key === 'Enter') {
					this.handleSearch(container);
				}
			});

			// Filter change handlers
			filterSelects.forEach(select => {
				select.addEventListener('change', () => {
					this.handleFilterChange(container);
				});
			});

			// Load initial jobs
			this.loadJobs(container, 1, true);
		},

		handleFilterChange: function(container) {
			// Collect all filter values
			this.filters = {};
			const filterSelects = container.querySelectorAll('.ada-job-filter-select');
			filterSelects.forEach(select => {
				const fieldName = select.getAttribute('data-field');
				const value = select.value;
				if (value) {
					this.filters[fieldName] = value;
				}
			});

			// Reset to page 1 and reload
			this.currentPage = 1;
			this.loadJobs(container, 1, true);
		},

		handleSearch: function(container) {
			const searchInput = container.querySelector('.ada-job-search-input');
			this.searchQuery = searchInput.value.trim();
			this.currentPage = 1;
			this.loadJobs(container, 1, true);
			
			// Show clear button if there's a search query
			const clearButton = container.querySelector('.ada-job-clear-search');
			clearButton.style.display = this.searchQuery ? 'inline-block' : 'none';
		},

		handleClearSearch: function(container) {
			const searchInput = container.querySelector('.ada-job-search-input');
			searchInput.value = '';
			this.searchQuery = '';
			this.filters = {};
			
			// Clear filter selects
			const filterSelects = container.querySelectorAll('.ada-job-filter-select');
			filterSelects.forEach(select => {
				select.value = '';
			});
			
			this.currentPage = 1;
			this.loadJobs(container, 1, true);
			
			const clearButton = container.querySelector('.ada-job-clear-search');
			clearButton.style.display = 'none';
		},

		loadJobs: function(container, page, replace) {
			const jobList = container.querySelector('.ada-job-list');
			const loading = container.querySelector('.ada-job-loading');
			const noResults = container.querySelector('.ada-job-no-results');
			const loadMoreContainer = container.querySelector('.ada-job-load-more-container');

			loading.style.display = 'block';
			noResults.style.display = 'none';
			loadMoreContainer.style.display = 'none';

			if (replace) {
				jobList.innerHTML = '';
			}

			let url = this.apiUrl + 'jobs?page=' + page + '&per_page=' + this.perPage;
			if (this.searchQuery) {
				url += '&search=' + encodeURIComponent(this.searchQuery);
			}
			
			// Add filter parameters
			for (const [fieldName, value] of Object.entries(this.filters)) {
				if (value) {
					url += '&' + encodeURIComponent(fieldName) + '=' + encodeURIComponent(value);
				}
			}

			fetch(url)
				.then(response => {
					const total = parseInt(response.headers.get('X-WP-Total') || '0', 10);
					const totalPages = parseInt(response.headers.get('X-WP-TotalPages') || '0', 10);
					this.hasMore = page < totalPages;
					return response.json();
				})
				.then(data => {
					loading.style.display = 'none';

					if (data.length === 0) {
						if (page === 1) {
							noResults.style.display = 'block';
						}
					} else {
						data.forEach(job => {
							const jobElement = document.createElement('div');
							jobElement.className = 'ada-job-list-item';
							jobElement.innerHTML = this.renderJobListItem(job);
							jobList.appendChild(jobElement);

							// Attach click handler to view job details
							const viewButton = jobElement.querySelector('.ada-job-view-button');
							if (viewButton) {
								viewButton.addEventListener('click', () => this.showJobDetail(job, container));
							}
						});

						// Show load more button if there are more pages
						if (this.hasMore) {
							loadMoreContainer.style.display = 'block';
						}
					}
				})
				.catch(error => {
					console.error('Error loading jobs:', error);
					loading.style.display = 'none';
					jobList.innerHTML = '<p>Error loading jobs. Please try again.</p>';
				});
		},

		loadMoreJobs: function(container) {
			this.currentPage++;
			this.loadJobs(container, this.currentPage, false);
		},

		renderJobListItem: function(job) {
			const date = new Date(job.date);
			const formattedDate = date.toLocaleDateString();
			
			// Build additional fields display
			let additionalFields = '';
			if (job.department) {
				additionalFields += `<p class="ada-job-list-field"><strong>Department:</strong> ${this.escapeHtml(job.department)}</p>`;
			}
			if (job.salary_range) {
				additionalFields += `<p class="ada-job-list-field"><strong>Salary Range:</strong> ${this.escapeHtml(job.salary_range)}</p>`;
			}
			
			return `
				<div class="ada-job-list-item-content">
					<h3 class="ada-job-list-title">${this.escapeHtml(job.title)}</h3>
					${job.location ? `<p class="ada-job-list-location">${this.escapeHtml(job.location)}</p>` : ''}
					${additionalFields}
					${job.description_excerpt ? `<p class="ada-job-list-description">${this.escapeHtml(job.description_excerpt)}</p>` : ''}
					<p class="ada-job-list-date">Posted: ${formattedDate}</p>
					<button type="button" class="ada-job-view-button" data-job-id="${job.id}">View Details & Apply</button>
				</div>
			`;
		},

		showJobDetail: function(job, container) {
			// If we don't have full job data, fetch it
			if (!job.description || !job.knockout_questions) {
				fetch(this.apiUrl + 'jobs?job_id=' + encodeURIComponent(job.id))
					.then(response => response.json())
					.then(fullJob => {
						this.currentJob = fullJob;
						this.renderJobDetail(fullJob, container);
					})
					.catch(error => {
						console.error('Error loading job details:', error);
					});
			} else {
				this.currentJob = job;
				this.renderJobDetail(job, container);
			}
		},

		renderJobDetail: function(job, container) {
			const jobListContainer = container.querySelector('.ada-job-list-container');
			const jobDetail = document.createElement('div');
			jobDetail.className = 'ada-job-detail';
			jobDetail.innerHTML = `
				<button type="button" class="ada-job-back-button">← Back to Jobs</button>
				<div class="ada-job-detail-content">
					<h2 class="ada-job-detail-title">${this.escapeHtml(job.title)}</h2>
					${job.location ? `<p class="ada-job-detail-location">${this.escapeHtml(job.location)}</p>` : ''}
					<div class="ada-job-detail-description">${job.description || ''}</div>
					<button type="button" class="ada-job-apply-button" data-job-id="${job.id}">Apply Now</button>
					<div class="ada-job-application-form-container" style="display: none; margin-top: 2rem;"></div>
				</div>
			`;

			// Replace list with detail view
			jobListContainer.style.display = 'none';
			container.appendChild(jobDetail);

			// Attach event handlers
			const backButton = jobDetail.querySelector('.ada-job-back-button');
			const applyButton = jobDetail.querySelector('.ada-job-apply-button');
			const formContainer = jobDetail.querySelector('.ada-job-application-form-container');

			backButton.addEventListener('click', () => {
				jobDetail.remove();
				jobListContainer.style.display = 'block';
			});

			applyButton.addEventListener('click', () => {
				// Hide the apply button and show the form inline
				applyButton.style.display = 'none';
				formContainer.style.display = 'block';
				this.renderApplicationForm(job, formContainer);
			});
		},

		renderJobCard: function(job) {
			return `
				<div class="ada-job-card">
					<h3 class="ada-job-title">${this.escapeHtml(job.title)}</h3>
					${job.location ? `<p class="ada-job-location">${this.escapeHtml(job.location)}</p>` : ''}
					${job.description ? `<div class="ada-job-description">${job.description}</div>` : ''}
					<button class="ada-job-apply-button" data-job-id="${job.id}">Apply Now</button>
				</div>
			`;
		},

		attachEventHandlers: function(container) {
			const applyButton = container.querySelector('.ada-job-apply-button');
			if (applyButton) {
				applyButton.addEventListener('click', this.openApplicationForm.bind(this));
			}
		},

		openApplicationForm: function(e) {
			const jobId = e.target.getAttribute('data-job-id');
			const job = this.jobs.find(j => j.id == jobId) || this.currentJob;
			
			if (job && job.id == jobId) {
				this.showModal(job);
			} else {
				// Fetch job if not in cache
				fetch(this.apiUrl + 'jobs?job_id=' + encodeURIComponent(jobId))
					.then(response => response.json())
					.then(jobData => {
						this.showModal(jobData);
					})
					.catch(error => {
						console.error('Error loading job:', error);
					});
			}
		},

		renderApplicationForm: function(job, container) {
			// Build form fields dynamically based on application fields
			let formFields = '';
			
			// Get application fields from job data or use defaults
			const applicationFields = job.application_fields || [];
			
			if (applicationFields.length > 0) {
				// Use fields from settings
				applicationFields.forEach(function(field) {
					const fieldName = field.name;
					const fieldLabel = field.label || fieldName;
					const isRequired = field.required ? 'required' : '';
					
					let inputHtml = '';
					if (field.type === 'file') {
						// Check if this is a resume field
						const isResumeField = fieldName.toLowerCase().includes('resume');
						if (isResumeField) {
							const fieldId = 'ada-embed-resume-' + fieldName.replace(/[^a-z0-9]/gi, '-').toLowerCase();
							const btnId = 'ada-embed-upload-btn-' + fieldName.replace(/[^a-z0-9]/gi, '-').toLowerCase();
							const statusId = 'ada-embed-resume-status-' + fieldName.replace(/[^a-z0-9]/gi, '-').toLowerCase();
							inputHtml = `
								<div class="ada-resume-upload-wrapper" style="display: flex; flex-direction: column; gap: 0.5rem;">
									<input type="file" name="${fieldName}" id="${fieldId}" class="ada-embed-resume-input" data-field-name="${fieldName}" ${isRequired} accept=".pdf,.doc,.docx">
									<button type="button" id="${btnId}" class="ada-embed-resume-upload-btn" data-field-name="${fieldName}" data-job-id="${job.id}" style="display: none; max-width: 200px;">Upload Resume</button>
									<small>PDF or Word document, max 5MB</small>
									<div id="${statusId}" class="ada-embed-resume-status" data-field-name="${fieldName}" style="display: none; margin-top: 0.5rem;"></div>
								</div>
							`;
						} else {
							inputHtml = `<input type="file" name="${fieldName}" ${isRequired} accept=".pdf,.doc,.docx">`;
						}
					} else if (field.type === 'textarea') {
						inputHtml = `<textarea name="${fieldName}" rows="5" ${isRequired}></textarea>`;
					} else if (field.type === 'email') {
						inputHtml = `<input type="email" name="${fieldName}" ${isRequired}>`;
					} else if (field.type === 'select') {
						const options = Array.isArray(field.options) ? field.options : (field.options || '').split('\n').filter(opt => opt.trim());
						inputHtml = `<select name="${fieldName}" ${isRequired}>`;
						inputHtml += '<option value="">-- Select --</option>';
						options.forEach(function(opt) {
							const optValue = typeof opt === 'string' ? opt.trim() : opt;
							inputHtml += `<option value="${optValue}">${optValue}</option>`;
						});
						inputHtml += '</select>';
					} else {
						let inputType = 'text';
						if (field.type === 'number') {
							inputType = 'number';
						} else if (field.type === 'date') {
							inputType = 'date';
						} else if (field.type === 'url') {
							inputType = 'url';
						} else if (field.type === 'tel') {
							inputType = 'tel';
						}
						inputHtml = `<input type="${inputType}" name="${fieldName}" ${isRequired}>`;
					}
					
					formFields += `
						<label>
							${fieldLabel}:
							${inputHtml}
						</label>
					`;
				});
			} else {
				// Fallback to standard fields if no application fields configured
				formFields += `
					<label>
						Name:
						<input type="text" name="name" required>
					</label>
					<label>
						Email:
						<input type="email" name="email" required>
					</label>
					<label>
						Phone:
						<input type="tel" name="phone">
					</label>
					<label>
						Cover Letter:
						<textarea name="cover_letter" rows="5"></textarea>
					</label>
				`;
			}
			
			// Add knock-out questions if they exist
			let knockoutQuestionsHtml = '';
			if (job.knockout_questions && job.knockout_questions.length > 0) {
				knockoutQuestionsHtml = '<div class="ada-knockout-questions-section">';
				knockoutQuestionsHtml += '<h3>Please answer the following questions:</h3>';
				job.knockout_questions.forEach(function(question, index) {
					knockoutQuestionsHtml += `
						<label>
							${this.escapeHtml(question.question)}
							<select name="knockout_answers[${index}]" required>
								<option value="">-- Select --</option>
					`;
					question.options.forEach(function(option) {
						knockoutQuestionsHtml += `<option value="${this.escapeHtml(option)}">${this.escapeHtml(option)}</option>`;
					}.bind(this));
					knockoutQuestionsHtml += `
							</select>
						</label>
					`;
				}.bind(this));
				knockoutQuestionsHtml += '</div>';
			}
			
			// Generate session key for this form instance
			this.formSessionKey = this.generateSessionKey();
			
			container.innerHTML = `
				<h3>Apply for: ${this.escapeHtml(job.title)}</h3>
				<form class="ada-job-form" data-job-id="${job.id}">
					<input type="hidden" name="form_session_key" value="${this.formSessionKey}">
					${formFields}
					${knockoutQuestionsHtml}
					<button type="submit" class="ada-job-form-submit">Submit Application</button>
				</form>
			`;
			
			// Attach form handler
			const form = container.querySelector('.ada-job-form');
			form.addEventListener('submit', this.submitApplication.bind(this));
			
			// Attach resume upload handlers
			this.setupResumeUploadHandlers(container, job.id);
		},

		showModal: function(job) {
			const modal = document.getElementById('ada-job-modal');
			if (!modal) {
				this.createModal();
			}
			
			const modalContent = document.querySelector('.ada-job-modal-content');
			this.renderApplicationForm(job, modalContent);
			
			// Add close button for modal
			const closeBtn = document.createElement('button');
			closeBtn.className = 'ada-job-modal-close';
			closeBtn.setAttribute('aria-label', 'Close');
			closeBtn.innerHTML = '&times;';
			closeBtn.addEventListener('click', this.closeModal);
			modalContent.insertBefore(closeBtn, modalContent.firstChild);
			
			document.getElementById('ada-job-modal').classList.add('active');
		},
		
		setupResumeUploadHandlers: function(container, jobId) {
			const self = this;
			
			// Handle file input change - use event delegation
			container.addEventListener('change', function(e) {
				if (e.target.classList.contains('ada-embed-resume-input')) {
					const fileInput = e.target;
					const fieldName = fileInput.getAttribute('data-field-name');
					const fieldId = fileInput.getAttribute('id');
					const btnId = fieldId.replace('ada-embed-resume-', 'ada-embed-upload-btn-');
					const statusId = fieldId.replace('ada-embed-resume-', 'ada-embed-resume-status-');
					const uploadBtn = document.getElementById(btnId);
					const statusDiv = document.getElementById(statusId);
					
					if (fileInput.files && fileInput.files.length > 0) {
						const file = fileInput.files[0];
						
						// Validate file type
						const allowedTypes = ['application/pdf', 'application/msword', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'];
						if (!allowedTypes.includes(file.type)) {
							if (statusDiv) {
								statusDiv.innerHTML = '<span class="ada-status-error">Invalid file type. Please select a PDF or Word document.</span>';
								statusDiv.style.display = 'block';
							}
							fileInput.value = '';
							if (uploadBtn) uploadBtn.style.display = 'none';
							return;
						}
						
						// Validate file size (5MB max)
						if (file.size > 5 * 1024 * 1024) {
							if (statusDiv) {
								statusDiv.innerHTML = '<span class="ada-status-error">File size exceeds 5MB limit.</span>';
								statusDiv.style.display = 'block';
							}
							fileInput.value = '';
							if (uploadBtn) uploadBtn.style.display = 'none';
							return;
						}
						
						// Show upload button
						if (uploadBtn) {
							uploadBtn.style.display = 'block';
						}
						if (statusDiv) {
							statusDiv.style.display = 'none';
						}
					} else {
						if (uploadBtn) uploadBtn.style.display = 'none';
						if (statusDiv) statusDiv.style.display = 'none';
					}
				}
			});
			
			// Handle upload button click - use event delegation
			container.addEventListener('click', function(e) {
				if (e.target.classList.contains('ada-embed-resume-upload-btn')) {
					const uploadBtn = e.target;
					const fieldName = uploadBtn.getAttribute('data-field-name');
					const jobId = uploadBtn.getAttribute('data-job-id');
					const btnId = uploadBtn.getAttribute('id');
					const fieldId = btnId.replace('ada-embed-upload-btn-', 'ada-embed-resume-');
					const statusId = btnId.replace('ada-embed-upload-btn-', 'ada-embed-resume-status-');
					const fileInput = document.getElementById(fieldId);
					const statusDiv = document.getElementById(statusId);
					
					if (!fileInput || !fileInput.files || fileInput.files.length === 0) {
						if (typeof AdaDialogs !== 'undefined') {
							AdaDialogs.alert('Please select a resume file first.');
						} else {
							alert('Please select a resume file first.');
						}
						return;
					}
					
					const file = fileInput.files[0];
					
					// Disable button and show loading
					uploadBtn.disabled = true;
					uploadBtn.textContent = 'Uploading...';
					if (statusDiv) {
						statusDiv.innerHTML = '<span class="ada-status-ok">Uploading and parsing resume...</span>';
						statusDiv.style.display = 'block';
					}
					
					// Upload and parse
					self.uploadResumeForParsing(jobId, file, function() {
						// Re-enable button on completion
						uploadBtn.disabled = false;
						uploadBtn.textContent = 'Upload Resume';
					}, statusDiv, uploadBtn);
				}
			});
		},
		
		uploadResumeForParsing: function(jobId, file, callback, statusDiv, uploadBtn) {
			// Get session key from form
			const form = uploadBtn.closest('form') || document.querySelector('.ada-job-form');
			const sessionKey = this.formSessionKey || (form ? form.querySelector('input[name="form_session_key"]')?.value : null);
			const formData = new FormData();
			formData.append('resume', file);
			formData.append('requisition_id', jobId);

			const emailField = form ? form.querySelector('input[name="email"]') : null;
			if (emailField && emailField.value) {
				formData.append('email', emailField.value);
			}
			
			// Get nonce if available (may not be available on external sites)
			const nonce = this.getNonce();
			if (nonce) {
				formData.append('nonce', nonce);
			}
			
			const self = this;
			
			// Helper function to update status with step
			const updateStatus = function(step, isError = false) {
				const cls = isError ? 'ada-status-error' : 'ada-status-ok';
				const icon = isError ? '✗' : '✓';
				if (statusDiv) {
					statusDiv.innerHTML = '<span class="' + cls + '">' + icon + ' ' + self.escapeHtml(step) + '</span>';
					statusDiv.style.display = 'block';
				}
			};
			
			// Show initial upload step
			updateStatus('Uploading resume...');
			
			// Create XMLHttpRequest for upload progress tracking
			const xhr = new XMLHttpRequest();
			
			// Track upload progress
			xhr.upload.addEventListener('progress', function(e) {
				if (e.lengthComputable) {
					const percentComplete = (e.loaded / e.total) * 100;
					if (percentComplete < 100) {
						updateStatus('Uploading resume... (' + Math.round(percentComplete) + '%)');
					}
				}
			}, false);
			
			// Handle response
			xhr.onload = function() {
				if (xhr.status >= 200 && xhr.status < 300) {
					try {
						const response = JSON.parse(xhr.responseText);
						// REST API wraps data in response.data or returns directly
						const responseData = response.data || response;
						const isSuccess = response.success || responseData.success || (responseData.candidate_id && responseData.candidate_id > 0);
						
						if (isSuccess) {
							updateStatus('Resume uploaded.');

							// Keep candidate_id so the later apply merges into this incomplete record.
							const uploadedCandidateId = responseData.candidate_id || response.candidate_id;
							const formEl = uploadBtn ? uploadBtn.closest('form') : document.querySelector('.ada-application-form, form');
							if (uploadedCandidateId && formEl) {
								let hidden = formEl.querySelector('input[name="candidate_id"]');
								if (!hidden) {
									hidden = document.createElement('input');
									hidden.type = 'hidden';
									hidden.name = 'candidate_id';
									formEl.prepend(hidden);
								}
								hidden.value = String(uploadedCandidateId);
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
								
								// Get application fields from the form
								const form = uploadBtn ? uploadBtn.closest('form') : null;
								const applicationFields = form ? Array.from(form.querySelectorAll('label')).map(function(label) {
									const input = label.querySelector('input, select, textarea');
									return {
										name: input ? input.name : '',
										label: label.textContent.trim().replace(':', '')
									};
								}).filter(function(f) { return f.name; }) : [];
								
								if (applicationFields.length > 0) {
									const fieldNames = applicationFields.map(function(f) {
										return f.label || f.name;
									}).join(', ');
									steps.push({ msg: 'Looking at the application fields...', delay: 500 });
									steps.push({ msg: 'These fields were detected: ' + fieldNames, delay: 500 });
								}
								
								// Add contact info steps
								const contactSteps = [];
								if (contactInfo.name && form && form.querySelector('input[name="name"]')) {
									const nameField = form.querySelector('input[name="name"]');
									if (!nameField.value || nameField.value.trim() === '') {
										contactSteps.push({ msg: 'I see a name in the extracted resume text...', delay: 500 });
										contactSteps.push({ 
											msg: 'Populating the name field...', 
											delay: 500,
											action: function() { nameField.value = contactInfo.name; }
										});
									}
								}
								
								if (contactInfo.email && form && form.querySelector('input[name="email"]')) {
									const emailField = form.querySelector('input[name="email"]');
									if (!emailField.value || emailField.value.trim() === '') {
										contactSteps.push({ msg: 'I see an email...', delay: 500 });
										contactSteps.push({ 
											msg: 'Populating the email field...', 
											delay: 500,
											action: function() { emailField.value = contactInfo.email; }
										});
									}
								}
								
								if (contactInfo.phone && form && form.querySelector('input[name="phone"]')) {
									const phoneField = form.querySelector('input[name="phone"]');
									if (!phoneField.value || phoneField.value.trim() === '') {
										contactSteps.push({ msg: 'I see a phone number...', delay: 500 });
										contactSteps.push({ 
											msg: 'Populating the phone field...', 
											delay: 500,
											action: function() { phoneField.value = contactInfo.phone; }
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
										if (uploadBtn) {
											uploadBtn.style.display = 'none';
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
										if (uploadBtn) {
											uploadBtn.style.display = 'none';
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
					} catch (e) {
						console.error('Error parsing response:', e);
						updateStatus('Error: Invalid response from server', true);
						if (callback) {
							callback();
						}
					}
				} else {
					try {
						const errorResponse = JSON.parse(xhr.responseText);
						const errorMsg = errorResponse.message || errorResponse.data?.message || 'Error uploading resume';
						updateStatus('Error: ' + self.escapeHtml(errorMsg), true);
					} catch (e) {
						updateStatus('Error: ' + self.escapeHtml('Error uploading resume'), true);
					}
					if (callback) {
						callback();
					}
				}
			};
			
			xhr.onerror = function() {
				updateStatus('Error: Network error uploading resume', true);
				if (callback) {
					callback();
				}
			};
			
			// Send request
			// Add session key to form data
			if (sessionKey) {
				formData.append('form_session_key', sessionKey);
			}
			
			xhr.open('POST', this.apiUrl + 'upload-resume');
			if (nonce) {
				xhr.setRequestHeader('X-WP-Nonce', nonce);
			}
			xhr.send(formData);
		},

		createModal: function() {
			const modal = document.createElement('div');
			modal.id = 'ada-job-modal';
			modal.className = 'ada-job-modal';
			modal.innerHTML = '<div class="ada-job-modal-content"></div>';
			document.body.appendChild(modal);
			
			// Close on background click
			modal.addEventListener('click', function(e) {
				if (e.target === modal) {
					AdaEmbed.closeModal();
				}
			});
		},

		closeModal: function() {
			const modal = document.getElementById('ada-job-modal');
			if (modal) {
				modal.classList.remove('active');
			}
		},

		submitApplication: function(e) {
			e.preventDefault();
			
			const form = e.target;
			const formData = new FormData(form);
			const jobId = form.getAttribute('data-job-id');
			
			// Check if resume was already uploaded (look for status indicator)
			const resumeStatusDivs = form.querySelectorAll('.ada-embed-resume-status');
			let resumeAlreadyUploaded = false;
			resumeStatusDivs.forEach(function(statusDiv) {
				if (statusDiv.style.display !== 'none' && statusDiv.textContent.includes('Success')) {
					resumeAlreadyUploaded = true;
				}
			});
			
			// Check if form has file inputs with files selected (only if not already uploaded)
			const fileInputs = form.querySelectorAll('input[type="file"]');
			let hasFiles = false;
			fileInputs.forEach(function(input) {
				// Only treat as having file if it's a new upload (not already uploaded)
				if (input.files && input.files.length > 0 && !resumeAlreadyUploaded) {
					hasFiles = true;
				}
			});
			
			// Collect knock-out answers
			const knockoutAnswers = {};
			const knockoutInputs = form.querySelectorAll('select[name^="knockout_answers"]');
			knockoutInputs.forEach(function(input) {
				const match = input.name.match(/knockout_answers\[(\d+)\]/);
				if (match) {
					knockoutAnswers[match[1]] = input.value;
				}
			});
			
			if (hasFiles) {
				// Use FormData for file uploads
				const fd = new FormData();
				fd.append('requisition_id', jobId);
				
				// Add session key from form
				const sessionKeyInput = form.querySelector('input[name="form_session_key"]');
				const sessionKey = sessionKeyInput ? sessionKeyInput.value : this.formSessionKey;
				if (sessionKey) {
					fd.append('form_session_key', sessionKey);
				}
				
				// Add resume file
				const resumeInput = form.querySelector('input[type="file"][name*="resume"]');
				if (resumeInput && resumeInput.files && resumeInput.files.length > 0) {
					fd.append('resume', resumeInput.files[0]);
				}
				
				// Add knockout answers
				if (Object.keys(knockoutAnswers).length > 0) {
					fd.append('knockout_answers', JSON.stringify(knockoutAnswers));
				}
				
				// Add nonce
				const nonce = this.getNonce();
				if (nonce) {
					fd.append('nonce', nonce);
				}
				
				// Add all other form fields
				for (let pair of formData.entries()) {
					if (pair[0] !== 'resume' && pair[0] !== 'nonce' && !pair[0].startsWith('knockout_answers') && pair[0] !== 'form_session_key') {
						fd.append(pair[0], pair[1]);
					}
				}
				
				const headers = {};
				if (nonce) {
					headers['X-WP-Nonce'] = nonce;
				}
				
				fetch(this.apiUrl + 'apply', {
					method: 'POST',
					body: fd,
					headers: headers,
				})
				.then(response => response.json())
				.then(result => {
					if (result.success || result.id) {
						if (typeof AdaDialogs !== 'undefined') {
							AdaDialogs.alert('Application submitted successfully!');
						} else {
							alert('Application submitted successfully!');
						}
						// Close modal if it's open, otherwise just reset the form
						const modal = document.getElementById('ada-job-modal');
						if (modal && modal.classList.contains('active')) {
							this.closeModal();
						} else {
							// Reset form for inline display
							if (form) {
								form.reset();
							}
						}
					} else {
						const errorMsg = result.message || 'Error submitting application';
						if (typeof AdaDialogs !== 'undefined') {
							AdaDialogs.alert(errorMsg);
						} else {
							alert(errorMsg);
						}
					}
				})
				.catch(error => {
					console.error('Error:', error);
					if (typeof AdaDialogs !== 'undefined') {
						AdaDialogs.alert('Error submitting application');
					} else {
						alert('Error submitting application');
					}
				});
			} else {
				// Use JSON for text-only submissions
				// Get session key from form
				const sessionKeyInput = form.querySelector('input[name="form_session_key"]');
				const sessionKey = sessionKeyInput ? sessionKeyInput.value : this.formSessionKey;
				
				const data = {
					requisition_id: jobId,
					knockout_answers: knockoutAnswers,
					nonce: this.getNonce(),
				};
				
				// Add session key if available
				if (sessionKey) {
					data.form_session_key = sessionKey;
				}
				
				// Add all form fields
				for (let pair of formData.entries()) {
					if (pair[0] !== 'nonce' && pair[0] !== 'requisition_id' && !pair[0].startsWith('knockout_answers')) {
						data[pair[0]] = pair[1];
					}
				}
				
				fetch(this.apiUrl + 'apply', {
					method: 'POST',
					headers: {
						'Content-Type': 'application/json',
					},
					body: JSON.stringify(data),
				})
				.then(response => response.json())
				.then(result => {
					if (result.success || result.id) {
						if (typeof AdaDialogs !== 'undefined') {
							AdaDialogs.alert('Application submitted successfully!');
						} else {
							alert('Application submitted successfully!');
						}
						// Close modal if it's open, otherwise just reset the form
						const modal = document.getElementById('ada-job-modal');
						if (modal && modal.classList.contains('active')) {
							this.closeModal();
						} else {
							// Reset form for inline display
							if (form) {
								form.reset();
							}
						}
					} else {
						const errorMsg = result.message || 'Error submitting application';
						if (typeof AdaDialogs !== 'undefined') {
							AdaDialogs.alert(errorMsg);
						} else {
							alert(errorMsg);
						}
					}
				})
				.catch(error => {
					console.error('Error:', error);
					if (typeof AdaDialogs !== 'undefined') {
						AdaDialogs.alert('Error submitting application');
					} else {
						alert('Error submitting application');
					}
				});
			}
		},

		getNonce: function() {
			// Get nonce from meta tag or generate
			const nonceMeta = document.querySelector('meta[name="wp-rest-nonce"]');
			return nonceMeta ? nonceMeta.getAttribute('content') : '';
		},

		escapeHtml: function(text) {
			if (!text) return '';
			const div = document.createElement('div');
			div.textContent = text;
			return div.innerHTML;
		}
	};

	// Initialize when DOM is ready
	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', function() {
			AdaEmbed.init();
		});
	} else {
		AdaEmbed.init();
	}

})();
