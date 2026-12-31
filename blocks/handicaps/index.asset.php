<?php
/**
 * Script dependencies for the editor script (hand-written; there is no build step).
 *
 * @package ClubQuiver
 */

defined( 'ABSPATH' ) || exit;

return array(
	'dependencies' => array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-server-side-render', 'wp-i18n' ),
	'version'      => '0.1.0',
);
