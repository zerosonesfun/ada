/**
 * Ada Theme - Main Theme JavaScript
 *
 * @package AdaTheme
 * @author Billy Wilcosky
 * @since 1.0.0
 */

(function() {
	'use strict';

	// Initialize on DOM ready
	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', init);
	} else {
		init();
	}

	function init() {
		// Mobile menu toggle
		setupMobileMenu();
		
		// Smooth scrolling for anchor links
		setupSmoothScroll();
		
		// Retro-only cursor treatment
		if (document.body.classList.contains('ada-ui-retro')) {
			setupRetroCursor();
		}
	}

	function setupMobileMenu() {
		// Create mobile menu toggle button if needed
		var nav = document.querySelector('.main-navigation');
		if (!nav) return;
		
		// Check if we need mobile menu
		if (window.innerWidth <= 768) {
			var menuToggle = document.createElement('button');
			menuToggle.className = 'menu-toggle';
			menuToggle.setAttribute('aria-label', 'Toggle menu');
			menuToggle.setAttribute('aria-expanded', 'false');
			menuToggle.innerHTML = '☰';
			menuToggle.style.cssText = 'background: transparent; border: 1px solid var(--ada-border); color: var(--ada-text); padding: 0.5rem 1rem; cursor: pointer; font-size: 1.5rem;';
			
			var menu = nav.querySelector('ul');
			if (menu) {
				menu.style.display = 'none';
				menuToggle.addEventListener('click', function() {
					var isExpanded = menuToggle.getAttribute('aria-expanded') === 'true';
					menu.style.display = isExpanded ? 'none' : 'flex';
					menuToggle.setAttribute('aria-expanded', !isExpanded);
				});
				
				nav.insertBefore(menuToggle, nav.firstChild);
			}
		}
	}

	function setupSmoothScroll() {
		// Smooth scroll for anchor links
		document.querySelectorAll('a[href^="#"]').forEach(function(anchor) {
			anchor.addEventListener('click', function(e) {
				var href = this.getAttribute('href');
				if (href === '#') return;
				
				var target = document.querySelector(href);
				if (target) {
					e.preventDefault();
					target.scrollIntoView({
						behavior: 'smooth',
						block: 'start'
					});
				}
			});
		});
	}

	function setupRetroCursor() {
		// Add retro cursor effect
		document.body.style.cursor = 'crosshair';
		
		// Make links have pointer cursor
		document.querySelectorAll('a, button').forEach(function(el) {
			el.style.cursor = 'pointer';
		});
	}
})();

