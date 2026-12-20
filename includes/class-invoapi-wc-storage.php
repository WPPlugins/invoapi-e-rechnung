<?php
/**
 * Where generated invoices live: a folder in uploads that the web server will not serve.
 *
 * Invoices have to be kept for years (§ 147 AO), so nothing here ever deletes a
 * file — not even uninstalling the plugin.
 *
 * @package InvoapiERechnung
 */

defined( 'ABSPATH' ) || exit;

final class Invoapi_WC_Storage {

	public static function activate(): void {
		self::directory();
	}

	/** The protected folder, created on first use. */
	public static function directory(): string {
		$uploads = wp_upload_dir( null, false );
		$dir     = trailingslashit( $uploads['basedir'] ) . 'invoapi-rechnungen';
		if ( ! is_dir( $dir ) ) {
			wp_mkdir_p( $dir );
		}
		// Apache honours .htaccess; for nginx the random file names and the empty index keep files unguessable.
		if ( ! file_exists( $dir . '/.htaccess' ) ) {
			file_put_contents( $dir . '/.htaccess', "Require all denied\nDeny from all\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		}
		if ( ! file_exists( $dir . '/index.php' ) ) {
			file_put_contents( $dir . '/index.php', "<?php\n// Silence is golden.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		}
		return $dir;
	}

	/** Store the bytes; returns the stored file name (not a path). */
	public static function save( string $content, string $filename ): string {
		$safe   = sanitize_file_name( $filename );
		$stored = wp_generate_password( 16, false ) . '-' . $safe;
		file_put_contents( self::directory() . '/' . $stored, $content ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		return $stored;
	}

	/** Absolute path of a stored file, or null if it is missing or the name is not ours. */
	public static function path( string $stored ): ?string {
		if ( '' === $stored || basename( $stored ) !== $stored ) {
			return null;
		}
		$path = self::directory() . '/' . $stored;
		return is_file( $path ) ? $path : null;
	}
}
