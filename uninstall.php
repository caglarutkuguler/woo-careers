<?php
/**
 * Removes stored data, only when the site owner asked for it.
 *
 * @package Megventure\Woo\Careers
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

wp_clear_scheduled_hook( 'megv_jb_purge' );

$megv_jb_settings = get_option( 'megv_jb_settings' );
if ( ! is_array( $megv_jb_settings ) || empty( $megv_jb_settings['delete_data'] ) ) {
	return;
}

global $wpdb;

// The folder of encrypted CV files.
$megv_jb_token = get_option( 'megv_jb_dir_token' );
if ( $megv_jb_token && preg_match( '/^[a-f0-9]{24}$/D', $megv_jb_token ) ) {
	$megv_jb_uploads = wp_upload_dir( null, false );
	$megv_jb_dir     = apply_filters( 'megv_jb_cv_directory', $megv_jb_uploads['basedir'] . '/megv-careers-' . $megv_jb_token ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
	foreach ( array_merge( (array) glob( $megv_jb_dir . '/*.bin' ), array( $megv_jb_dir . '/.htaccess', $megv_jb_dir . '/index.php' ) ) as $megv_jb_file ) {
		if ( $megv_jb_file && is_file( $megv_jb_file ) ) {
			wp_delete_file( $megv_jb_file );
		}
	}
	if ( is_dir( $megv_jb_dir ) && 2 === count( (array) scandir( $megv_jb_dir ) ) ) {
		rmdir( $megv_jb_dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
	}
}

// Direct queries: the post types and taxonomies are not registered during uninstall.
// phpcs:disable WordPress.DB.DirectDatabaseQuery
$megv_jb_ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type IN ( %s, %s )", 'megv_jb_job', 'megv_jb_app' ) );
foreach ( $megv_jb_ids as $megv_jb_id ) {
	wp_delete_post( (int) $megv_jb_id, true );
}

foreach ( array( 'megv_jb_dept', 'megv_jb_loc' ) as $megv_jb_taxonomy ) {
	register_taxonomy( $megv_jb_taxonomy, 'post' );
	$megv_jb_terms = get_terms(
		array(
			'taxonomy'   => $megv_jb_taxonomy,
			'hide_empty' => false,
			'fields'     => 'ids',
		)
	);
	foreach ( is_array( $megv_jb_terms ) ? $megv_jb_terms : array() as $megv_jb_term ) {
		wp_delete_term( $megv_jb_term, $megv_jb_taxonomy );
	}
}

$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s", $wpdb->esc_like( '_transient_megv_jb_' ) . '%', $wpdb->esc_like( '_transient_timeout_megv_jb_' ) . '%' ) );
// phpcs:enable

foreach ( array( 'megv_jb_settings', 'megv_jb_dir_token', 'megv_jb_key', 'megv_jb_dept_children', 'megv_jb_loc_children' ) as $megv_jb_option ) {
	delete_option( $megv_jb_option );
}
