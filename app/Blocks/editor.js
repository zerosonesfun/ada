/**
 * Ada Theme - Ada Nav Block Editor Script
 *
 * @package AdaTheme
 * @author Billy Wilcosky
 * @since 1.0.0
 */

(function() {
	'use strict';

	// Block is server-rendered via PHP render_callback
	// This minimal script ensures the block appears in the inserter
	// The block is registered server-side, but WordPress requires
	// an editor script for it to show up in the block inserter
	
	if (typeof wp !== 'undefined' && wp.blocks && wp.blockEditor) {
		// Block registration happens server-side
		// This file just needs to exist and load for WordPress to recognize it
		console.log('Ada Nav block editor script loaded');
	}
})();

