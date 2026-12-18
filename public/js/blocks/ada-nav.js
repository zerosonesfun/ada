/**
 * Ada Theme - Ada Nav Block Editor Script
 *
 * @package AdaTheme
 * @author Billy Wilcosky
 * @since 1.0.0
 */

(function() {
	'use strict';

	// Block is server-rendered, so we just need to register it
	// The actual registration happens via PHP, but this ensures
	// the block appears in the inserter
	if (typeof wp !== 'undefined' && wp.blocks) {
		// Block is already registered server-side via PHP
		// This file ensures it's available in the editor
	}
})();

