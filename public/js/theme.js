/**
 * Ada Theme - Main Theme JavaScript
 *
 * @package AdaTheme
 * @author Billy Wilcosky
 * @since 1.0.0
 */

(function() {
	'use strict';

	var mobileQuery = window.matchMedia('(max-width: 768px)');
	var nav = null;
	var menu = null;
	var menuHome = null;
	var menuNext = null;
	var toggle = null;
	var overlay = null;
	var drawer = null;
	var closeBtn = null;
	var isOpen = false;
	var lastFocus = null;
	var focusTimer = null;
	var inerted = [];

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', init);
	} else {
		init();
	}

	function init() {
		setupMobileMenu();
		setupSmoothScroll();

		if (document.body.classList.contains('ada-ui-retro')) {
			setupRetroCursor();
		}
	}

	function isMobile() {
		return mobileQuery.matches;
	}

	function getFocusable() {
		if (!drawer) {
			return [];
		}
		return Array.prototype.filter.call(
			drawer.querySelectorAll('a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])'),
			function(el) {
				return !el.hasAttribute('disabled') && el.getAttribute('aria-hidden') !== 'true';
			}
		);
	}

	function setBackgroundInert(shouldInert) {
		var i;
		var el;

		if (shouldInert) {
			inerted = [];
			for (i = 0; i < document.body.children.length; i++) {
				el = document.body.children[i];
				if (el === overlay || el === drawer || el.inert) {
					continue;
				}
				el.inert = true;
				inerted.push(el);
			}
			return;
		}

		for (i = 0; i < inerted.length; i++) {
			inerted[i].inert = false;
		}
		inerted = [];
	}

	function getNav() {
		return document.querySelector('.main-navigation') || document.querySelector('.ada-ats-top-nav');
	}

	function setupMobileMenu() {
		nav = getNav();
		if (!nav) {
			return;
		}

		menu = nav.querySelector('ul');
		if (!menu) {
			return;
		}

		menuHome = menu.parentNode;
		menuNext = menu.nextSibling;

		toggle = document.createElement('button');
		toggle.type = 'button';
		toggle.className = 'menu-toggle';
		toggle.setAttribute('aria-label', 'Open menu');
		toggle.setAttribute('aria-expanded', 'false');
		toggle.setAttribute('aria-controls', 'ada-mobile-nav-drawer');
		toggle.innerHTML = '<span class="menu-toggle-bars" aria-hidden="true"></span>';
		nav.appendChild(toggle);

		overlay = document.createElement('div');
		overlay.className = 'ada-mobile-nav-overlay';
		overlay.setAttribute('aria-hidden', 'true');

		drawer = document.createElement('div');
		drawer.id = 'ada-mobile-nav-drawer';
		drawer.className = 'ada-mobile-drawer';
		drawer.setAttribute('role', 'dialog');
		drawer.setAttribute('aria-modal', 'true');
		drawer.setAttribute('aria-label', 'Navigation');
		drawer.setAttribute('aria-hidden', 'true');
		drawer.inert = true;

		var drawerHeader = document.createElement('div');
		drawerHeader.className = 'ada-mobile-drawer-header';

		closeBtn = document.createElement('button');
		closeBtn.type = 'button';
		closeBtn.className = 'ada-mobile-drawer-close';
		closeBtn.setAttribute('aria-label', 'Close menu');
		closeBtn.textContent = 'Close';
		drawerHeader.appendChild(closeBtn);
		drawer.appendChild(drawerHeader);

		document.body.appendChild(overlay);
		document.body.appendChild(drawer);

		toggle.addEventListener('click', function() {
			if (isOpen) {
				closeDrawer();
			} else {
				openDrawer();
			}
		});
		closeBtn.addEventListener('click', closeDrawer);
		overlay.addEventListener('click', closeDrawer);

		drawer.addEventListener('click', function(e) {
			var link = e.target.closest('a');
			if (link) {
				closeDrawer();
			}
		});

		document.addEventListener('keydown', function(e) {
			var nodes;
			var first;
			var last;

			if (!isOpen) {
				return;
			}
			if (e.key === 'Escape' || e.keyCode === 27) {
				e.preventDefault();
				closeDrawer();
				return;
			}
			if (e.key !== 'Tab') {
				return;
			}

			nodes = getFocusable();
			if (!nodes.length) {
				return;
			}
			first = nodes[0];
			last = nodes[nodes.length - 1];
			if (e.shiftKey && document.activeElement === first) {
				e.preventDefault();
				last.focus();
			} else if (!e.shiftKey && document.activeElement === last) {
				e.preventDefault();
				first.focus();
			}
		});

		if (typeof mobileQuery.addEventListener === 'function') {
			mobileQuery.addEventListener('change', syncLayout);
		} else if (typeof mobileQuery.addListener === 'function') {
			mobileQuery.addListener(syncLayout);
		}
		window.addEventListener('resize', syncLayout);
		syncLayout();
	}

	function parkMenuInDrawer() {
		if (!menu || !drawer) {
			return;
		}
		menu.classList.add('ada-mobile-drawer-nav');
		if (menu.parentNode !== drawer) {
			drawer.appendChild(menu);
		}
	}

	function restoreMenuToNav() {
		if (!menu || !menuHome) {
			return;
		}
		menu.classList.remove('ada-mobile-drawer-nav');
		if (menu.parentNode === menuHome) {
			return;
		}
		if (menuNext && menuNext.parentNode === menuHome) {
			menuHome.insertBefore(menu, menuNext);
		} else {
			menuHome.appendChild(menu);
		}
	}

	function syncLayout() {
		if (!nav) {
			return;
		}

		if (isMobile()) {
			parkMenuInDrawer();
		} else {
			restoreMenuToNav();
			closeDrawer();
		}
	}

	function openDrawer() {
		if (!isMobile() || isOpen) {
			return;
		}

		parkMenuInDrawer();
		isOpen = true;
		lastFocus = document.activeElement;

		document.body.classList.add('ada-mobile-nav-open');
		toggle.setAttribute('aria-expanded', 'true');
		toggle.setAttribute('aria-label', 'Close menu');
		overlay.setAttribute('aria-hidden', 'false');
		drawer.setAttribute('aria-hidden', 'false');
		drawer.inert = false;
		setBackgroundInert(true);

		if (focusTimer) {
			window.clearTimeout(focusTimer);
		}
		focusTimer = window.setTimeout(function() {
			focusTimer = null;
			if (isOpen && closeBtn) {
				closeBtn.focus();
			}
		}, 20);
	}

	function closeDrawer() {
		if (!isOpen) {
			return;
		}

		isOpen = false;
		if (focusTimer) {
			window.clearTimeout(focusTimer);
			focusTimer = null;
		}
		document.body.classList.remove('ada-mobile-nav-open');
		toggle.setAttribute('aria-expanded', 'false');
		toggle.setAttribute('aria-label', 'Open menu');
		overlay.setAttribute('aria-hidden', 'true');
		drawer.setAttribute('aria-hidden', 'true');
		drawer.inert = true;
		setBackgroundInert(false);

		if (isMobile() && toggle && typeof toggle.focus === 'function') {
			toggle.focus();
		} else if (!isMobile()) {
			var restore = null;
			if (lastFocus && lastFocus !== toggle && typeof lastFocus.focus === 'function' && document.contains(lastFocus) && lastFocus.offsetParent !== null) {
				restore = lastFocus;
			} else if (menu) {
				restore = menu.querySelector('a');
			}
			if (restore && typeof restore.focus === 'function') {
				restore.focus();
			}
		}
	}

	function setupSmoothScroll() {
		document.querySelectorAll('a[href^="#"]').forEach(function(anchor) {
			anchor.addEventListener('click', function(e) {
				var href = this.getAttribute('href');
				if (href === '#') {
					return;
				}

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
		document.body.style.cursor = 'crosshair';
		document.querySelectorAll('a, button').forEach(function(el) {
			el.style.cursor = 'pointer';
		});
	}
})();
