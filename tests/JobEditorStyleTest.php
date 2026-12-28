<?php
/**
 * Run with: php tests/JobEditorStyleTest.php
 *
 * Regression 1.0.1: the select lists of the "Job details" box stuck out of the block editor sidebar.
 * Static check of the rule that prevents it; the geometry itself is measured in a browser.
 *
 * @package Megventure\Woo\Careers
 */

// phpcs:disable

if ( 'cli' !== PHP_SAPI ) {
	exit;
}

$root = dirname( __DIR__ );
$css  = (string) @file_get_contents( $root . '/assets/job-editor.css' );
$jobs = (string) file_get_contents( $root . '/includes/class-jobs.php' );
$pass = 0;
$fail = 0;

foreach ( array(
	'select is sized with its padding'    => (bool) preg_match( '/#megv_jb_details select\.widefat[^{]*\{[^}]*box-sizing:\s*border-box/', $css ),
	'select cannot be wider than the box' => (bool) preg_match( '/#megv_jb_details select\.widefat[^{]*\{[^}]*max-width:\s*100%/', $css ),
	'long words wrap'                     => false !== strpos( $css, 'overflow-wrap: anywhere' ),
	'stylesheet is enqueued'              => false !== strpos( $jobs, "add_action( 'admin_enqueue_scripts', array( \$this, 'box_assets' ) )" ) && false !== strpos( $jobs, "'assets/job-editor.css'" ),
) as $label => $ok ) {
	if ( $ok ) {
		++$pass;
	} else {
		++$fail;
		echo "FAIL $label\n";
	}
}

echo "$pass passed, $fail failed\n";
exit( $fail ? 1 : 0 );
