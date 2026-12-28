<?php
/**
 * Regression checks executed by WP-CLI in a disposable WordPress install.
 * Test artwork is original; no network, customer media or live sites involved.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit( 1 );
}

function sgsvg_test_require( $condition, $label ) {
	if ( ! $condition ) {
		WP_CLI::error( $label );
	}
}

require_once ABSPATH . 'wp-admin/includes/file.php';
require_once ABSPATH . 'wp-admin/includes/media.php';
require_once ABSPATH . 'wp-admin/includes/image.php';

$expected_upgrade = array(
	'enable_optimization'     => 0,
	'enable_inline_rendering' => 1,
	'allowed_roles'           => array( 'administrator', 'editor' ),
);
sgsvg_test_require( get_option( 'sgsvg_settings' ) === $expected_upgrade, 'Upgrade must keep the exact settings saved by 1.1.10' );
$plugin_path = WP_PLUGIN_DIR . '/saniglyph-svg/';
$header = get_file_data( $plugin_path . 'saniglyph-svg.php', array( 'version' => 'Version' ) );
$readme = file_get_contents( $plugin_path . 'readme.txt' );
sgsvg_test_require( SGSVG_VERSION === $header['version'] && preg_match( '/^Stable tag:\s*(\S+)\s*$/m', $readme, $stable ) && SGSVG_VERSION === $stable[1], 'Candidate runtime, header and stable tag agree' );

$sanitizer = SGSVG_SVG_Sanitizer::get_instance();
$optimizer = SGSVG_SVG_Optimizer::get_instance();

$art = array(
	'rectangle' => '<rect x="2" y="2" width="60" height="24" rx="4" fill="#246"/>' ,
	'circle' => '<circle cx="20" cy="20" r="10" fill="#fc3"/>',
	'ellipse' => '<ellipse cx="32" cy="16" rx="20" ry="10" fill="none" stroke="#421"/>',
	'polygon' => '<polygon points="0,30 20,0 40,30" fill="#080"/>',
	'polyline' => '<polyline points="2,28 20,4 40,28" fill="none" stroke="#a33"/>',
	'path' => '<path d="M0 0H64V32H0Z" fill-rule="evenodd" fill="#456"/>',
	'line' => '<line x1="2" y1="2" x2="62" y2="30" stroke="#135" stroke-width="2"/>',
	'transform' => '<g transform="translate(4 2)"><rect width="24" height="10"/></g>',
	'linear-gradient' => '<defs><linearGradient id="g"><stop offset="0" stop-color="#fff"/><stop offset="1" stop-color="#123"/></linearGradient></defs><rect width="64" height="32" fill="url(#g)"/>',
	'radial-gradient' => '<defs><radialGradient id="g"><stop offset="0" stop-color="#fff"/><stop offset="1" stop-color="#333"/></radialGradient></defs><circle cx="16" cy="16" r="16" fill="url(#g)"/>',
	'clipping' => '<defs><clipPath id="cl"><circle cx="16" cy="16" r="12"/></clipPath></defs><rect width="64" height="32" clip-path="url(#cl)"/>',
	'mask' => '<defs><mask id="m"><rect width="64" height="32" fill="white"/></mask></defs><rect width="64" height="32" mask="url(#m)"/>',
	'pattern' => '<defs><pattern id="p" width="8" height="8" patternUnits="userSpaceOnUse"><circle cx="4" cy="4" r="2"/></pattern></defs><rect width="64" height="32" fill="url(#p)"/>',
	'marker' => '<defs><marker id="m" markerWidth="4" markerHeight="4" refX="2" refY="2"><path d="M0 0L4 2L0 4Z"/></marker></defs><line x1="2" y1="12" x2="40" y2="12" stroke="black" marker-end="url(#m)"/>',
	'filter' => '<defs><filter id="b"><feGaussianBlur stdDeviation="1"/></filter></defs><circle cx="16" cy="16" r="10" filter="url(#b)"/>',
	'symbol-use' => '<defs><symbol id="s" viewBox="0 0 16 16"><rect width="16" height="16"/></symbol></defs><use href="#s" width="16" height="16"/>',
	'inline-style' => '<rect width="50" height="20" style="fill:#fff;stroke:#123;stroke-width:2"/>',
	'class-style' => '<style>.art{fill:#246;stroke:#abc}</style><rect class="art" width="32" height="24"/>',
	'stroke-dashes' => '<path d="M2 16H62" stroke="#343" stroke-dasharray="3 2" stroke-linecap="round" vector-effect="non-scaling-stroke"/>',
	'text' => '<text x="4" y="20" font-family="sans-serif" font-size="12" xml:space="preserve">A  B</text>',
	'tspan' => '<text x="2" y="20"><tspan>One</tspan> <tspan>Two</tspan></text>',
	'accessible' => '<title id="t">Ocean  wave</title><desc>Two curves</desc><path aria-labelledby="t" d="M0 15Q16 0 32 15T64 15"/>',
	'comment' => '<!-- Original > < note --><rect width="24" height="16"/>',
	'metadata-cdata' => '<metadata><![CDATA[Original > < note]]></metadata><rect width="24" height="16"/>',
);
sgsvg_test_require( 24 === count( $art ), 'Exactly 24 artwork fixtures' );
foreach ( $art as $name => $markup ) {
	$svg = '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 32">' . "\n  " . $markup . "\n</svg>";
	sgsvg_test_require( $svg === $sanitizer->sanitize( $svg ), "Accepted and preserved: $name" );
	sgsvg_test_require( $svg === $optimizer->optimize( $svg ), "Optimization disabled: $name" );
	$settings = $expected_upgrade;
	$settings['enable_optimization'] = 1;
	update_option( 'sgsvg_settings', $settings );
	$optimized = $optimizer->optimize( $svg );
	sgsvg_test_require( $optimized === $sanitizer->sanitize( $optimized ), "Optimized file remains valid: $name" );
	if ( in_array( $name, array( 'text', 'tspan', 'accessible', 'comment', 'metadata-cdata' ), true ) ) {
		sgsvg_test_require( $svg === $optimized, "Preserve significant content byte for byte: $name" );
	}
	$before = new DOMDocument();
	$after = new DOMDocument();
	$before->preserveWhiteSpace = false;
	$after->preserveWhiteSpace = false;
	sgsvg_test_require( $before->loadXML( $svg ) && $after->loadXML( $optimized ) && $before->C14N( false, true ) === $after->C14N( false, true ), "DOM equivalence: $name" );
	update_option( 'sgsvg_settings', $expected_upgrade );
}
foreach ( array( '', '<svg', '<not-svg/>', '<svg xmlns="urn:other"/>', '<svg><unsupported/></svg>', '<svg><rect extra="value"/></svg>', '<svg><use href="https://example.test/art.svg"/></svg>' ) as $rejected ) {
	sgsvg_test_require( false === $sanitizer->sanitize( $rejected ), 'Unsupported or invalid artwork rejected' );
}

$admin = get_user_by( 'login', 'ci-admin' );
$editor = wp_insert_user( array( 'user_login' => 'sgsvg-editor', 'user_pass' => wp_generate_password(), 'role' => 'editor' ) );
$author = wp_insert_user( array( 'user_login' => 'sgsvg-author', 'user_pass' => wp_generate_password(), 'role' => 'author' ) );
$subscriber = wp_insert_user( array( 'user_login' => 'sgsvg-subscriber', 'user_pass' => wp_generate_password(), 'role' => 'subscriber' ) );
sgsvg_test_require( $admin && ! is_wp_error( $editor ) && ! is_wp_error( $author ) && ! is_wp_error( $subscriber ), 'Test users created' );
$uploader = SGSVG_SVG_Uploader::get_instance();
foreach ( array( $admin->ID => true, $editor => true, $author => false, $subscriber => false, 0 => false ) as $user_id => $allowed ) {
	wp_set_current_user( $user_id );
	$mimes = $uploader->enable_svg_upload( array() );
	sgsvg_test_require( $allowed === isset( $mimes['svg'] ), 'Upload role and capability decision' );
	$mime_file = wp_tempnam( 'mime.svg' );
	sgsvg_test_require( is_string( $mime_file ), 'MIME test temporary file' );
	file_put_contents( $mime_file, '<svg xmlns="http://www.w3.org/2000/svg"><rect width="16" height="16"/></svg>' );
	$claimed = array( 'ext' => 'svg', 'type' => 'image/svg+xml', 'proper_filename' => false );
	$checked = $uploader->fix_mime_type_svg( $claimed, $mime_file, 'test.svg', array() );
	sgsvg_test_require( $allowed === ( 'image/svg+xml' === $checked['type'] ), 'Filetype filter checks current user permission' );
	file_put_contents( $mime_file, '<svg><unsupported/></svg>' );
	$checked = $uploader->fix_mime_type_svg( $claimed, $mime_file, 'test.svg', array() );
	sgsvg_test_require( false === $checked['ext'] && false === $checked['type'], 'Unsupported filetype is not confirmed' );
	unlink( $mime_file );
	$result = $uploader->sanitize_svg_upload( array( 'name' => 'test.svg', 'tmp_name' => '' ) );
	sgsvg_test_require( ! empty( $result['error'] ), 'Missing upload or forbidden user rejected' );
}

wp_set_current_user( $admin->ID );
function sgsvg_test_sideload( $name, $svg ) {
	$file = wp_tempnam( $name );
	sgsvg_test_require( is_string( $file ) && strlen( $svg ) === file_put_contents( $file, $svg ), 'Fixture temp file written' );
	$result = media_handle_sideload( array( 'name' => $name, 'tmp_name' => $file ), 0 );
	if ( file_exists( $file ) ) {
		unlink( $file );
	}
	return $result;
}

$svg = '<svg xmlns="http://www.w3.org/2000/svg" width="100%" height="100%" viewBox="0 0 240 120"><title>Original icon</title><rect width="240" height="120" fill="#246"/></svg>';
$attachment_id = sgsvg_test_sideload( 'artwork.svg', $svg );
sgsvg_test_require( ! is_wp_error( $attachment_id ), 'WordPress sideload accepts approved artwork' );
sgsvg_test_require( $svg === file_get_contents( get_attached_file( $attachment_id ) ), 'Stored original matches exactly' );
$meta = wp_get_attachment_metadata( $attachment_id );
sgsvg_test_require( 240 === (int) $meta['width'] && 120 === (int) $meta['height'], 'Relative dimensions use viewBox' );
$media = wp_prepare_attachment_for_js( $attachment_id );
sgsvg_test_require( 240 === $media['sizes']['full']['width'] && 120 === $media['sizes']['full']['height'], 'Media Library preview dimensions' );
$shortcode = do_shortcode( '[saniglyph_svg id="' . $attachment_id . '" class="fixture-icon" width="80"]' );
sgsvg_test_require( false !== strpos( $shortcode, '<svg' ) && false !== strpos( $shortcode, 'fixture-icon' ) && false !== strpos( $shortcode, 'Original icon' ), 'Inline shortcode preserves approved artwork and attributes' );
$block = render_block( array( 'blockName' => 'saniglyph-svg/inline-svg', 'attrs' => array( 'attachmentId' => $attachment_id ), 'innerBlocks' => array(), 'innerHTML' => '', 'innerContent' => array() ) );
sgsvg_test_require( false !== strpos( $block, 'wp-block-saniglyph-svg-inline-svg' ) && false !== strpos( $block, '<svg' ) && false !== strpos( $block, 'Original icon' ), 'Dynamic block renders SVG inside its registered wrapper' );
$settings = $expected_upgrade;
$settings['enable_inline_rendering'] = 0;
update_option( 'sgsvg_settings', $settings );
sgsvg_test_require( false !== strpos( do_shortcode( '[saniglyph_svg id="' . $attachment_id . '"]' ), '<img' ), 'Inline disabled falls back to image' );
update_option( 'sgsvg_settings', $expected_upgrade );

$absolute_id = sgsvg_test_sideload( 'absolute.svg', '<svg xmlns="http://www.w3.org/2000/svg" width="2in" height="72pt"><rect width="10" height="10"/></svg>' );
sgsvg_test_require( ! is_wp_error( $absolute_id ), 'Absolute dimension sideload accepted' );
$absolute_meta = wp_get_attachment_metadata( $absolute_id );
sgsvg_test_require( 192 === (int) $absolute_meta['width'] && 96 === (int) $absolute_meta['height'], 'Physical length converted to CSS pixels' );
$partial_id = sgsvg_test_sideload( 'partial.svg', '<svg xmlns="http://www.w3.org/2000/svg" width="120" height="100%" viewBox="0 0 240 120"><rect width="10" height="10"/></svg>' );
sgsvg_test_require( ! is_wp_error( $partial_id ), 'Mixed dimension sideload accepted' );
$partial_meta = wp_get_attachment_metadata( $partial_id );
sgsvg_test_require( 120 === (int) $partial_meta['width'] && 60 === (int) $partial_meta['height'], 'Explicit width preserved with viewBox ratio' );

$bad = sgsvg_test_sideload( 'unsupported.svg', '<svg xmlns="http://www.w3.org/2000/svg"><unsupported/></svg>' );
sgsvg_test_require( is_wp_error( $bad ), 'WordPress rejects unsupported upload' );
wp_set_current_user( $editor );
$editor_id = sgsvg_test_sideload( 'editor.svg', $svg );
sgsvg_test_require( ! is_wp_error( $editor_id ), 'Allowed editor can sideload' );
wp_set_current_user( $author );
sgsvg_test_require( is_wp_error( sgsvg_test_sideload( 'author.svg', $svg ) ), 'Disallowed author cannot sideload' );
wp_set_current_user( $admin->ID );
foreach ( array( $attachment_id, $absolute_id, $partial_id, $editor_id ) as $id ) {
	wp_delete_attachment( $id, true );
}
sgsvg_test_require( get_option( 'sgsvg_settings' ) === $expected_upgrade, 'Test restores prior options' );
WP_CLI::success( '24 artwork fixtures, 7 rejection cases, 5 role decisions, upload, preview, dimension, shortcode, block, fallback and settings upgrade checks passed.' );
