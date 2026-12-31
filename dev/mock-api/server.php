<?php
/**
 * Router script for PHP's built-in web server:
 *
 *   php -S 127.0.0.1:8787 dev/mock-api/server.php
 *
 * See dev/mock-api/README.md for keys and options. Development only: this
 * folder is never included in the plugin package.
 *
 * @package ClubQuiver
 */

namespace ClubQuiver\MockApi;

if ( 'cli-server' !== PHP_SAPI ) {
	fwrite( STDERR, "Run with: php -S 127.0.0.1:8787 dev/mock-api/server.php\n" );
	exit( 1 );
}

require __DIR__ . '/src/Dataset.php';
require __DIR__ . '/src/MockApi.php';

$env  = getenv();
$seed = (int) ( $env['GR_MOCK_SEED'] ?? 1 );
$size = (int) ( $env['GR_MOCK_MEMBERS'] ?? 40 );
$api  = new MockApi( new Dataset( $seed, $size ), MockApi::options_from_env( $env ) );

// Rate-limit state has to outlive one request, so it lives in a temp file.
$state_file = $env['GR_MOCK_STATE_FILE'] ?? sys_get_temp_dir() . '/gr-mock-api-' . md5( __DIR__ ) . '.json';
$fh         = fopen( $state_file, 'c+' );
flock( $fh, LOCK_EX );
$hits = json_decode( (string) stream_get_contents( $fh ), true );
$hits = is_array( $hits ) ? $hits : array();

$headers = array();
foreach ( $_SERVER as $name => $value ) {
	if ( 0 === strpos( $name, 'HTTP_' ) ) {
		$headers[ str_replace( '_', '-', substr( $name, 5 ) ) ] = (string) $value;
	}
}

$response = $api->handle(
	$_SERVER['REQUEST_METHOD'] ?? 'GET',
	(string) parse_url( $_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH ),
	$_GET,
	$headers,
	microtime( true ),
	$hits
);

ftruncate( $fh, 0 );
rewind( $fh );
fwrite( $fh, (string) json_encode( $hits ) );
flock( $fh, LOCK_UN );
fclose( $fh );

http_response_code( $response['status'] );
foreach ( $response['headers'] as $name => $value ) {
	header( $name . ': ' . $value );
}
echo $response['body'];

error_log(
	sprintf(
		'[mock-api] %s %s -> %d%s',
		$_SERVER['REQUEST_METHOD'] ?? 'GET',
		$_SERVER['REQUEST_URI'] ?? '/',
		$response['status'],
		'' !== $response['role'] ? ' (' . $response['role'] . ')' : ''
	)
);
