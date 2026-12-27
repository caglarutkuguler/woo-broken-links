<?php
/**
 * Assert tests of the decision class: php tests/RulesTest.php
 *
 * @package Megventure\Woo\BrokenLinks
 */

// phpcs:disable

if ( ! defined( 'ABSPATH' ) ) {
	// Outside WordPress only the command line test may load this file.
	if ( 'cli' !== PHP_SAPI ) {
		exit;
	}
	define( 'ABSPATH', __DIR__ );
}

require dirname( __DIR__ ) . '/includes/class-rules.php';

use Megventure\Woo\BrokenLinks\Rules as R;

$total  = 0;
$failed = 0;
$check  = static function ( $label, $ok ) use ( &$total, &$failed ) {
	++$total;
	if ( ! $ok ) {
		++$failed;
		echo "FAIL $label\n";
	}
};

// Splitting.
$check( 'split query', array( '/a/b', 'x=1' ) === R::split( '//a///b/?x=1#f' ) );
$check( 'home folder removed', '/old' === R::split( '/shop/old/', '/shop' )[0] );
$check( 'home folder only prefix of a name', '/shopping' === R::split( '/shopping', '/shop' )[0] );
$check( 'root', '/' === R::split( '/' )[0] );
$check( 'encoded space decoded', '/a b' === R::split( '/a%20b' )[0] );
$check( 'control characters removed', '/ab' === R::split( '/a%00%0Ab' )[0] );
$check( 'invalid utf-8 does not break', '/a' === R::split( '/a%FF' )[0] );

// Masking.
$check( 'email in path', '/u/{email}' === R::mask_path( '/u/jane.doe@example.com' ) );
$check( 'email in query', 'email={hidden}' === R::mask_query( 'email=jane%40example.com' ) );
$check( 'email under other key', 'q={email}' === R::mask_query( 'q=jane%40example.com' ) );
$check( 'token key', 'token={hidden}&page=2' === R::mask_query( 'token=abc&page=2' ) );
$check( 'order key', 'key={hidden}' === R::mask_query( 'key=wc_order_Ab12Cd34Ef56G' ) );
$check( 'random value', 'r={token}' === R::mask_query( 'r=aB3dE5gH7jK9mN1pQ' ) );
$check( 'hex value', 'h2={token}' === R::mask_query( 'h2=0123456789abcdef0123' ) );
$check( 'phone', 'q={number}' === R::mask_query( 'q=%2B90+532+123+45+67' ) );
$check( 'tracking dropped', 'id=5' === R::mask_query( 'utm_source=x&fbclid=abc&id=5' ) );
$check( 'uuid', '/dl/{token}' === R::mask_path( '/dl/123e4567-e89b-12d3-a456-426614174000' ) );
$check( 'after reset', '/reset/{token}' === R::mask_path( '/reset/ab12cd' ) );
$check( 'long slug stays', '/product/winter-jacket-2024-limited-edition-xl' === R::mask_path( '/product/winter-jacket-2024-limited-edition-xl' ) );
$check( 'sku slug stays', '/product/abc123' === R::mask_path( '/product/abc123' ) );
$check( 'date path stays', '/2024/05/post' === R::mask_path( '/2024/05/post' ) );

// Ignore patterns.
$patterns = array( '*.php', '/wp-*', '/.env*' );
$check( 'php ignored', R::ignored( '/x/shell.PHP', $patterns ) );
$check( 'wp ignored', R::ignored( '/wp-login', $patterns ) );
$check( 'env ignored', R::ignored( '/.env.bak', $patterns ) );
$check( 'product not ignored', ! R::ignored( '/product/x', $patterns ) );

$check( 'bot', R::is_bot( 'Mozilla/5.0 (compatible; Googlebot/2.1)' ) );
$check( 'empty agent is bot', R::is_bot( '' ) );
$check( 'browser', ! R::is_bot( 'Mozilla/5.0 (Windows NT 10.0) Firefox/140.0' ) );

// Targets: only this site.
$home = 'https://shop.test';
$check( 'path', '/a' === R::internal_target( '/a', $home ) );
$check( 'own url', '/a?x=1' === R::internal_target( 'https://SHOP.test/a?x=1', $home ) );
foreach ( array( 'https://evil.test/a', '//evil.test', '/\\evil.test', '\\\\evil.test', 'https://shop.test.evil.test/', 'https://shop.test@evil.test/', 'javascript:alert(1)', 'data:text/html,x', '/%2F%2Fevil.test', '/%5Cevil', 'evil.test', '/a b', '/wp-admin/', '/wp-login.php?redirect_to=x', '/a/../wp', '' ) as $bad ) {
	$check( "refused $bad", '' === R::internal_target( $bad, $home ) );
}
$check( 'sub folder install', '/a' === R::internal_target( 'https://shop.test/store/a', 'https://shop.test/store' ) );
$check( 'outside sub folder', '' === R::internal_target( 'https://shop.test/other/a', 'https://shop.test/store' ) );

// Loops.
$check( 'home source', 'home' === R::redirect_problem( '/', '/a', array() ) );
$check( 'same', 'same' === R::redirect_problem( '/a', '/A/', array() ) );
$check( 'same with query', 'same' === R::redirect_problem( '/a', '/a?x=1', array() ) );
$check( 'chain refused', 'chain' === R::redirect_problem( '/b', '/a', array( '/a' => true ) ) );
$check( 'masked source', 'masked' === R::redirect_problem( '/x/{email}', '/a', array() ) );
$check( 'no target', 'target' === R::redirect_problem( '/a', '', array() ) );
$check( 'fine', '' === R::redirect_problem( '/a', '/b', array() ) );

// Links.
$found = R::links( '<a href="/x">x</a><img src=\'y.jpg\'><a href="mailto:a@b.co">m</a><a href="#top">t</a><a href="javascript:void(0)">j</a><a href="/x">again</a><a data-href="/no">n</a><a href=https://o.test/p?a=1&amp;b=2>o</a>' );
$check( 'links', array( '/x', 'y.jpg', 'https://o.test/p?a=1&b=2' ) === $found );
$check( 'absolute root', 'https://shop.test/x' === R::absolute( '/x#a', 'https://shop.test/store', 'https://shop.test/store/p/' ) );
$check( 'absolute relative', 'https://shop.test/p/y.jpg' === R::absolute( 'y.jpg', $home, 'https://shop.test/p/' ) );
$check( 'protocol relative', 'https://o.test/a' === R::absolute( '//o.test/a', $home, $home ) );

$check( 'verdicts', 'ok' === R::verdict( 200 ) && 'missing' === R::verdict( 410 ) && 'error' === R::verdict( 500 ) && 'silent' === R::verdict( 0 ) && 'unchecked' === R::verdict( 403 ) );

// Report fields.
$ok = array( 'type' => 'other', 'message' => 'Something is broken here' );
$check( 'report fine', '' === R::report_problem( $ok ) );
$check( 'bad type', 'type' === R::report_problem( array( 'type' => 'x' ) + $ok ) );
$check( 'array input', 'type' === R::report_problem( array( 'type' => array( 'other' ) ) ) );
$check( 'short', 'short' === R::report_problem( array( 'message' => 'no' ) + $ok ) );
$check( 'long', 'long' === R::report_problem( array( 'message' => str_repeat( 'a', 1001 ) ) + $ok ) );
$check( 'links', 'links' === R::report_problem( array( 'message' => str_repeat( 'http://a.b ', 4 ) ) + $ok ) );
$check( 'email', 'email' === R::report_problem( $ok + array( 'email' => 'x@', 'consent' => '1' ) ) );
$check( 'consent', 'consent' === R::report_problem( $ok + array( 'email' => 'a@example.com' ) ) );
$check( 'consent given', '' === R::report_problem( $ok + array( 'email' => 'a@example.com', 'consent' => '1' ) ) );

foreach ( array( '1e5', 'Infinity', 'NaN', '-5', '5.5', 'abc', '99999999999999' ) as $bad ) {
	$check( "number $bad", 50 === R::bounded( $bad, 1, 100, 50 ) );
}
$check( 'number clamped', 100 === R::bounded( '5000', 1, 100, 50 ) );

// Posted record numbers.
foreach ( array( '-5', '1e3', 'INF', 'NaN', '5.5', '0', ' 5', "5\n", '05', 'abc', '', array( 1 ), str_repeat( '9', 25 ) ) as $bad ) {
	$check( 'id ' . var_export( $bad, true ), 0 === R::id( $bad ) );
}
$check( 'id fine', 42 === R::id( '42' ) );
$check( 'number with line end inside', 50 === R::bounded( "5\n5", 1, 100, 50 ) );
$check( 'number array', 50 === R::bounded( array(), 1, 100, 50 ) );

// Merging identical reports.
$where = array( 'other', '/a', 1, 0, 0, '' );
$check( 'same words', R::fingerprint( $where, "It  is\nBroken " ) === R::fingerprint( $where, 'it is broken' ) );
$check( 'other words', R::fingerprint( $where, 'it is broken' ) !== R::fingerprint( $where, 'it is not broken' ) );
$check( 'other page', R::fingerprint( $where, 'x' ) !== R::fingerprint( array( 'other', '/b', 1, 0, 0, '' ), 'x' ) );
$check( 'other e-mail', R::fingerprint( $where, 'x' ) !== R::fingerprint( array( 'other', '/a', 1, 0, 0, 'a@b.co' ), 'x' ) );

// Visitor text that leaves the shop.
$check( 'unlinked', 'see https[:]//evil.test and www[.]evil.test' === R::unlink_text( 'see https://evil.test and www.evil.test' ) );
$check( 'mailto', 'mailto:a%3Fcc%3Devil%26body%3Dx@example.com' === R::mailto( 'a?cc=evil&body=x@example.com' ) );
$check( 'mailto plain', 'mailto:jane.doe@example.com' === R::mailto( 'jane.doe@example.com' ) );

echo $total - $failed, '/', $total, " passed\n";
exit( $failed ? 1 : 0 );
