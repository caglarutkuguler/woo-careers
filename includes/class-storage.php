<?php
/**
 * CV files: encrypted before they reach the disk, under random names, in a folder closed to web requests
 * on Apache.
 *
 * @package Megventure\Woo\Careers
 */

namespace Megventure\Woo\Careers;

defined( 'ABSPATH' ) || exit;

/**
 * Encrypted file store.
 */
class Storage {

	/**
	 * Folder for CV files. The filter can move it outside the web root.
	 *
	 * @return string
	 */
	public static function directory() {
		$token = get_option( 'megv_jb_dir_token' );
		if ( ! $token ) {
			add_option( 'megv_jb_dir_token', bin2hex( random_bytes( 12 ) ), '', false );
			$token = get_option( 'megv_jb_dir_token' );
		}
		$uploads = wp_upload_dir( null, false );

		return untrailingslashit( apply_filters( 'megv_jb_cv_directory', $uploads['basedir'] . '/megv-careers-' . $token ) );
	}

	/**
	 * Encryption key, created on first use.
	 *
	 * @return string
	 */
	private static function key() {
		$key = get_option( 'megv_jb_key' );
		if ( ! $key ) {
			// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Binary key in a text column.
			add_option( 'megv_jb_key', base64_encode( random_bytes( 32 ) ), '', false );
			$key = get_option( 'megv_jb_key' );
		}
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- See above.
		$key = (string) base64_decode( (string) $key, true );

		// A damaged value is left alone, so that it can be restored from a backup.
		return SODIUM_CRYPTO_SECRETBOX_KEYBYTES === strlen( $key ) ? $key : '';
	}

	/**
	 * Path of a stored file; empty when the name is not one of ours.
	 *
	 * @param string $name Stored name.
	 * @return string
	 */
	private static function path( $name ) {
		return preg_match( '/^[a-f0-9]{32}\.bin$/D', (string) $name ) ? self::directory() . '/' . $name : '';
	}

	/**
	 * Encrypt and save.
	 *
	 * @param string $bytes Content.
	 * @return string Stored name, or empty on failure.
	 */
	public static function save( $bytes ) {
		$dir = self::directory();
		$key = self::key();
		if ( '' === $key || ! wp_mkdir_p( $dir ) ) {
			return '';
		}
		// phpcs:disable WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- WP_Filesystem may ask for FTP credentials during a visitor's request.
		if ( ! file_exists( $dir . '/.htaccess' ) ) {
			file_put_contents( $dir . '/.htaccess', "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n" );
		}
		if ( ! file_exists( $dir . '/index.php' ) ) {
			file_put_contents( $dir . '/index.php', "<?php\n// Silence is golden.\n" );
		}

		$name  = bin2hex( random_bytes( 16 ) ) . '.bin';
		$nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		$data  = $nonce . sodium_crypto_secretbox( $bytes, $nonce, $key );
		$done  = file_put_contents( $dir . '/' . $name, $data );
		// phpcs:enable

		return strlen( $data ) === $done ? $name : '';
	}

	/**
	 * Read and decrypt.
	 *
	 * @param string $name Stored name.
	 * @return string|false
	 */
	public static function read( $name ) {
		$path = self::path( $name );
		$key  = self::key();
		if ( '' === $path || '' === $key || ! is_readable( $path ) ) {
			return false;
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file.
		$data = file_get_contents( $path );
		if ( false === $data || strlen( $data ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ) {
			return false;
		}

		return sodium_crypto_secretbox_open(
			substr( $data, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ),
			substr( $data, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ),
			$key
		);
	}

	/**
	 * Delete a stored file.
	 *
	 * @param string $name Stored name.
	 */
	public static function delete( $name ) {
		$path = self::path( $name );
		if ( '' !== $path && file_exists( $path ) ) {
			wp_delete_file( $path );
		}
	}
}
