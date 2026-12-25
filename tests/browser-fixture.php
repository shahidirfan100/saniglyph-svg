<?php
/**
 * Create synthetic artwork and a Gutenberg test post in disposable CI.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit( 1 );
}
require_once ABSPATH . 'wp-admin/includes/file.php';
require_once ABSPATH . 'wp-admin/includes/media.php';
require_once ABSPATH . 'wp-admin/includes/image.php';
wp_set_current_user( get_user_by( 'login', 'ci-admin' )->ID );
$svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 240 120" role="img" aria-labelledby="label"><title id="label">Gradient study</title><defs><linearGradient id="gradient"><stop offset="0" stop-color="#1976d2"/><stop offset="1" stop-color="#26a69a"/></linearGradient></defs><rect x="8" y="8" width="224" height="104" rx="16" fill="url(#gradient)"/><path d="M36 85L80 37L124 85L168 37L204 85" fill="none" stroke="#ffffff" stroke-width="5" stroke-linecap="round"/></svg>';
$tmp = wp_tempnam( 'sgsvg-gradient-study.svg' );
file_put_contents( $tmp, $svg );
$id = media_handle_sideload( array( 'name' => 'sgsvg-gradient-study.svg', 'tmp_name' => $tmp ), 0 );
if ( is_wp_error( $id ) ) {
	WP_CLI::error( $id->get_error_message() );
}
$url = wp_get_attachment_url( $id );
$attributes = wp_json_encode( array( 'attachmentId' => $id, 'mediaUrl' => $url, 'width' => '240' ) );
$post = wp_insert_post(
	array(
		'post_title' => 'SaniGlyph artwork preview',
		'post_status' => 'publish',
		'post_type' => 'post',
		'post_content' => '<!-- wp:saniglyph-svg/inline-svg ' . $attributes . ' /-->',
	),
	true
);
if ( is_wp_error( $post ) ) {
	WP_CLI::error( $post->get_error_message() );
}
echo wp_json_encode( array( 'attachment' => $id, 'media' => $url, 'post' => $post, 'permalink' => get_permalink( $post ) ) );
