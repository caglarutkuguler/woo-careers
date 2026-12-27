<?php
/**
 * Run with: php tests/RulesTest.php
 *
 * @package Megventure\Woo\Careers
 */

// phpcs:disable

namespace Megventure\Woo\Careers;

if ( 'cli' !== PHP_SAPI ) {
	exit;
}
if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ );
}
require dirname( __DIR__ ) . '/includes/class-rules.php';

$pass = 0;
$fail = 0;
function check( $label, $expected, $actual ) {
	global $pass, $fail;
	if ( $expected === $actual ) {
		++$pass;
	} else {
		++$fail;
		echo "FAIL $label: " . var_export( $actual, true ) . "\n";
	}
}

check( 'date ok', true, Rules::valid_date( '2028-02-29' ) );
check( 'date impossible', false, Rules::valid_date( '2027-02-29' ) );
check( 'date format', false, Rules::valid_date( '1.2.2027' ) );
check( 'date newline', false, Rules::valid_date( "2027-01-01\n" ) );
check( 'open no deadline', true, Rules::is_open( false, '', '2027-01-01' ) );
check( 'open on the day', true, Rules::is_open( false, '2027-01-01', '2027-01-01' ) );
check( 'closed next day', false, Rules::is_open( false, '2027-01-01', '2027-01-02' ) );
check( 'closed by hand', false, Rules::is_open( true, '', '2027-01-01' ) );

$ok = array( 'name' => 'Ada Test', 'email' => 'ada@example.com', 'phone' => '+90 (312) 000-00 00', 'message' => '', 'consent' => true );
check( 'fields ok', array(), Rules::field_problems( $ok ) );
check( 'fields empty', array( 'name' => 'required', 'email' => 'required', 'consent' => 'required' ), Rules::field_problems( array() ) );
check( 'bad email', 'invalid', Rules::field_problems( array( 'email' => 'a@b' ) + $ok )['email'] );
check( 'header injection', 'invalid', Rules::field_problems( array( 'email' => "a@example.com\r\nBcc: x@example.com" ) + $ok )['email'] );
check( 'letters in phone', 'invalid', Rules::field_problems( array( 'phone' => '555 abc 22' ) + $ok )['phone'] );
check( 'short phone', false, Rules::valid_phone( '123' ) );
check( 'exponent phone', false, Rules::valid_phone( '1e200' ) );
check( 'link in name', 'invalid', Rules::field_problems( array( 'name' => 'Buy http://x.example' ) + $ok )['name'] );
check( 'long name', 'long', Rules::field_problems( array( 'name' => str_repeat( 'ş', 101 ) ) + $ok )['name'] );
check( 'name of 100 multibyte', false, isset( Rules::field_problems( array( 'name' => str_repeat( 'ş', 100 ) ) + $ok )['name'] ) );
check( 'long message', 'long', Rules::field_problems( array( 'message' => str_repeat( 'a', 5001 ) ) + $ok )['message'] );
check( 'array value', 'required', Rules::field_problems( array( 'name' => array( 'x' ) ) + $ok )['name'] );

$pdf  = "%PDF-1.7\n1 0 obj << >> endobj\n%%EOF";
$doc  = "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1" . str_repeat( "\0", 64 );
$docx = "PK\x03\x04....[Content_Types].xml....word/document.xml....";
check( 'pdf', '', Rules::file_problem( 'cv.PDF', $pdf, 'application/pdf', 1000 ) );
check( 'doc', '', Rules::file_problem( 'cv.doc', $doc, 'application/msword', 1000 ) );
check( 'docx', '', Rules::file_problem( 'cv.docx', $docx, 'application/zip', 1000 ) );
check( 'no detector', '', Rules::file_problem( 'cv.pdf', $pdf, '', 1000 ) );
check( 'php', 'type', Rules::file_problem( 'cv.php', '<?php', 'text/x-php', 1000 ) );
check( 'double extension', 'type', Rules::file_problem( 'cv.pdf.php', $pdf, 'application/pdf', 1000 ) );
check( 'no extension', 'type', Rules::file_problem( 'pdf', $pdf, 'application/pdf', 1000 ) );
check( 'empty', 'empty', Rules::file_problem( 'cv.pdf', '', '', 1000 ) );
check( 'too big', 'size', Rules::file_problem( 'cv.pdf', $pdf, 'application/pdf', 10 ) );
check( 'renamed php', 'content', Rules::file_problem( 'cv.pdf', '<?php echo 1;', 'text/x-php', 1000 ) );
check( 'wrong mime', 'content', Rules::file_problem( 'cv.pdf', $pdf, 'text/html', 1000 ) );
check( 'plain zip as docx', 'content', Rules::file_problem( 'cv.docx', "PK\x03\x04evil.exe", 'application/zip', 1000 ) );
check( 'docx macro', 'active', Rules::file_problem( 'cv.docx', $docx . 'word/vbaProject.bin', 'application/zip', 1000 ) );
check( 'doc macro', 'active', Rules::file_problem( 'cv.doc', $doc . "_\0V\0B\0A\0_\0P\0R\0O\0J\0E\0C\0T", '', 1000 ) );
check( 'pdf script', 'active', Rules::file_problem( 'cv.pdf', $pdf . '<< /S /JavaScript /JS (x) >>', 'application/pdf', 1000 ) );
check( 'pdf launch', 'active', Rules::file_problem( 'cv.pdf', $pdf . '/Launch ', 'application/pdf', 1000 ) );
check( 'pdf similar word', '', Rules::file_problem( 'cv.pdf', $pdf . '/LaunchPad', 'application/pdf', 1000 ) );

check( 'recipients', array( 'a@example.com', 'b@example.com' ), Rules::recipients( 'a@example.com, nope; b@example.com a@example.com' ) );
check( 'recipients max', 5, count( Rules::recipients( 'a@x.io,b@x.io,c@x.io,d@x.io,e@x.io,f@x.io' ) ) );

$s = Rules::settings( false );
check( 'retention default', 180, $s['retention_days'] );
check( 'retention zero', 180, Rules::settings( array( 'retention_days' => '0' ) )['retention_days'] );
check( 'retention above range', 180, Rules::settings( array( 'retention_days' => '99999' ) )['retention_days'] );
check( 'retention top', 1095, Rules::settings( array( 'retention_days' => '1095' ) )['retention_days'] );
foreach ( array( '1e3', 'INF', 'NAN', '-5', '+5', '2.5', 'abc', '', ' 7', "7\n", '0x1A', str_repeat( '9', 40 ), INF, NAN, 2.5, true, array( 1 ), null ) as $i => $bad ) {
	check( "whole refuses $i", null, Rules::whole( $bad, 0, 1000000 ) );
}
check( 'whole ok', 7, Rules::whole( '7', 1, 10 ) );
check( 'id', 0, Rules::id( '1e3' ) );
check( 'id negative', 0, Rules::id( '-5' ) );
check( 'size exponent', 5, Rules::settings( array( 'cv_max_mb' => '1e9' ) )['cv_max_mb'] );
check( 'size negative', 5, Rules::settings( array( 'cv_max_mb' => '-5' ) )['cv_max_mb'] );
check( 'retention readable absent', true, Rules::retention_readable( array() ) );
check( 'retention readable', true, Rules::retention_readable( array( 'retention_days' => '30' ) ) );
check( 'retention unreadable', false, Rules::retention_readable( array( 'retention_days' => '1e3' ) ) );
check( 'settings unreadable', false, Rules::retention_readable( 'x' ) );

foreach ( array( '"a,b"@example.com', '"<x@evil.test>"@example.com', '"a b"@example.com', 'a@example.com,b@example.com', "a@example.com\nBcc: b@example.com" ) as $i => $bad ) {
	check( "address refused $i", false, Rules::plain_email( $bad ) );
}
foreach ( array( "o'brien@example.com", 'first.last+tag@sub.example.co', 'çağlar@example.com' ) as $i => $good ) {
	check( "address accepted $i", true, Rules::plain_email( $good ) );
}

$stamp = Rules::stamp( 7, 1000, 'k' );
check( 'stamp ok', 'ok', Rules::stamp_state( $stamp, 7, 'k', 1003, 3, 86400 ) );
check( 'stamp fast', 'fast', Rules::stamp_state( $stamp, 7, 'k', 1002, 3, 86400 ) );
check( 'stamp old', 'old', Rules::stamp_state( $stamp, 7, 'k', 1000 + 86401, 3, 86400 ) );
check( 'stamp other job', 'bad', Rules::stamp_state( $stamp, 8, 'k', 1010, 3, 86400 ) );
check( 'stamp other key', 'bad', Rules::stamp_state( $stamp, 7, 'x', 1010, 3, 86400 ) );
check( 'stamp moved in time', 'bad', Rules::stamp_state( '900' . substr( $stamp, 4 ), 7, 'k', 1010, 3, 86400 ) );
check( 'stamp missing', 'bad', Rules::stamp_state( '', 7, 'k', 1010, 3, 86400 ) );
check( 'stamp array', 'bad', Rules::stamp_state( array(), 7, 'k', 1010, 3, 86400 ) );

foreach ( array( 'cv.svg', 'cv.html', 'cv.pdf.svg', 'cv.php.', 'cv.phtml' ) as $name ) {
	check( "type $name", 'type', Rules::file_problem( $name, $pdf, 'application/pdf', 1000 ) );
}
check( 'svg renamed', 'content', Rules::file_problem( 'cv.pdf', '<svg xmlns="http://www.w3.org/2000/svg"/>', 'image/svg+xml', 1000 ) );
check( 'html renamed', 'content', Rules::file_problem( 'cv.pdf', '<!doctype html><script>1</script>', 'text/html', 1000 ) );
check( 'array setting ignored', '', Rules::settings( array( 'organization' => array() ) )['organization'] );

$job = array( 'title' => 'Developer', 'description' => '<p>Work.</p>', 'posted' => '2027-01-01', 'deadline' => '2027-02-01', 'open' => true, 'type' => 'FULL_TIME', 'mode' => 'onsite', 'locality' => 'Ankara', 'country' => 'TR', 'organization' => 'Acme', 'url' => 'https://example.com/' );
$ld  = Rules::job_posting( $job );
check( 'ld type', 'JobPosting', $ld['@type'] );
check( 'ld through', '2027-02-01T23:59:59', $ld['validThrough'] );
check( 'ld address', 'Ankara', $ld['jobLocation']['address']['addressLocality'] );
check( 'ld no salary', false, isset( $ld['baseSalary'] ) );
check( 'ld closed', null, Rules::job_posting( array( 'open' => false ) + $job ) );
check( 'ld no description', null, Rules::job_posting( array( 'description' => '<p>&nbsp;</p>' ) + $job ) );
$two = Rules::job_posting( array( 'locality' => array( 'Ankara', 'Izmir' ) ) + $job );
check( 'ld two places', 'Izmir', $two['jobLocation'][1]['address']['addressLocality'] );
check( 'ld no places', null, Rules::job_posting( array( 'locality' => array() ) + $job ) );
check( 'ld no place', null, Rules::job_posting( array( 'locality' => '' ) + $job ) );
check( 'ld remote without country', null, Rules::job_posting( array( 'mode' => 'remote', 'country' => '' ) + $job ) );
$remote = Rules::job_posting( array( 'mode' => 'remote', 'deadline' => '', 'type' => '' ) + $job );
check( 'ld remote', 'TELECOMMUTE', $remote['jobLocationType'] );
check( 'ld no made-up fields', false, isset( $remote['validThrough'] ) || isset( $remote['employmentType'] ) || isset( $remote['jobLocation'] ) );

echo "$pass passed, $fail failed\n";
exit( $fail ? 1 : 0 );
