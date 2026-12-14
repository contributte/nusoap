<?php declare(strict_types = 1);

use Contributte\Tester\Toolkit;
use Tester\Assert;

require_once __DIR__ . '/../../bootstrap.php';

// Test parseCookie parses a Set-Cookie value with all attributes
Toolkit::test(static function (): void {
	$http = new soap_transport_http('http://example.com/');

	Assert::same([
		'name' => 'SID',
		'value' => 'abc123',
		'domain' => 'example.com',
		'path' => '/app',
		'expires' => 'Wed, 01 Jan 2031 00:00:00 GMT',
		'secure' => true,
	], $http->parseCookie('SID=abc123; path=/app; domain=example.com; expires=Wed, 01 Jan 2031 00:00:00 GMT; secure'));
});

// Test parseCookie defaults path to / and keeps "=" inside the value
Toolkit::test(static function (): void {
	$http = new soap_transport_http('http://example.com/');

	Assert::same([
		'name' => 'token',
		'value' => 'a=b=c',
		'domain' => '',
		'path' => '/',
		'expires' => '',
		'secure' => false,
	], $http->parseCookie('token=a=b=c'));
});

// Test parseCookie reads attribute names case-insensitively (RFC 6265)
Toolkit::test(static function (): void {
	$http = new soap_transport_http('http://example.com/');

	Assert::same([
		'name' => 'SID',
		'value' => 'abc',
		'domain' => 'example.com',
		'path' => '/app',
		'expires' => 'Wed, 01 Jan 2031 00:00:00 GMT',
		'secure' => true,
	], $http->parseCookie('SID=abc; Path=/app; Domain=example.com; Expires=Wed, 01 Jan 2031 00:00:00 GMT; Secure; HttpOnly'));
});

// Test parseCookie does not read attributes from the cookie value
Toolkit::test(static function (): void {
	$http = new soap_transport_http('http://example.com/');

	Assert::same([
		'name' => 'redirect',
		'value' => 'path=/admin',
		'domain' => '',
		'path' => '/',
		'expires' => '',
		'secure' => false,
	], $http->parseCookie('redirect=path=/admin'));

	Assert::false($http->parseCookie('name=secure')['secure']);
});

// Test parseCookie returns an empty array for a cookie without name=value
Toolkit::test(static function (): void {
	$http = new soap_transport_http('http://example.com/');

	Assert::same([], $http->parseCookie('garbage'));
	Assert::same([], $http->parseCookie('=value'));
});

// Test getCookiesForRequest sends only cookies matching domain, path, expiry and security
Toolkit::test(static function (): void {
	$http = new soap_transport_http('http://api.example.com/app/service.php');

	$cookies = [
		['name' => 'plain', 'value' => '1'],
		['name' => 'domain', 'value' => '2', 'domain' => 'example.com'],
		['name' => 'otherDomain', 'value' => '3', 'domain' => 'example.org'],
		['name' => 'path', 'value' => '4', 'path' => '/app'],
		['name' => 'otherPath', 'value' => '5', 'path' => '/admin'],
		['name' => 'expired', 'value' => '6', 'expires' => 'Thu, 01 Jan 1970 00:00:01 GMT'],
		['name' => 'future', 'value' => '7', 'expires' => gmdate('D, d M Y H:i:s', time() + 3600) . ' GMT'],
		['name' => 'secure', 'value' => '8', 'secure' => true],
		'not-an-array',
	];

	Assert::same('plain=1; domain=2; path=4; future=7; ', $http->getCookiesForRequest($cookies));
	Assert::same('plain=1; domain=2; path=4; future=7; secure=8; ', $http->getCookiesForRequest($cookies, true));
});

// Test getCookiesForRequest with no cookies returns an empty string
Toolkit::test(static function (): void {
	$http = new soap_transport_http('http://example.com/');

	Assert::same('', $http->getCookiesForRequest(null));
	Assert::same('', $http->getCookiesForRequest([]));
});

// Test cookie domain matches the host or its subdomains only (RFC 6265)
Toolkit::test(static function (): void {
	$cookies = [
		['name' => 'exact', 'value' => '1', 'domain' => 'example.com'],
		['name' => 'dot', 'value' => '2', 'domain' => '.example.com'],
		['name' => 'sub', 'value' => '3', 'domain' => 'api.example.com'],
	];

	Assert::same('exact=1; dot=2; ', (new soap_transport_http('http://example.com/'))->getCookiesForRequest($cookies));
	Assert::same('exact=1; dot=2; sub=3; ', (new soap_transport_http('http://api.example.com/'))->getCookiesForRequest($cookies));
	Assert::same('exact=1; dot=2; ', (new soap_transport_http('http://www.EXAMPLE.com/'))->getCookiesForRequest($cookies));
	Assert::same('', (new soap_transport_http('http://notexample.com/'))->getCookiesForRequest($cookies));
});

// Test cookie path matches the request path at a segment boundary (RFC 6265)
Toolkit::test(static function (): void {
	$cookies = [
		['name' => 'root', 'value' => '1', 'path' => '/'],
		['name' => 'app', 'value' => '2', 'path' => '/app'],
		['name' => 'slash', 'value' => '3', 'path' => '/app/'],
		['name' => 'file', 'value' => '4', 'path' => '/app/service.php'],
	];

	Assert::same('root=1; app=2; slash=3; file=4; ', (new soap_transport_http('http://example.com/app/service.php?wsdl'))->getCookiesForRequest($cookies));
	Assert::same('root=1; app=2; ', (new soap_transport_http('http://example.com/app'))->getCookiesForRequest($cookies));
	Assert::same('root=1; ', (new soap_transport_http('http://example.com/application'))->getCookiesForRequest($cookies));
	Assert::same('root=1; ', (new soap_transport_http('http://example.com/APP/service.php'))->getCookiesForRequest($cookies));
	Assert::same('root=1; ', (new soap_transport_http('http://example.com'))->getCookiesForRequest($cookies));
});

// Test scopeCookie binds host-only cookies to the sending host and rejects a foreign Domain
Toolkit::test(static function (): void {
	$http = new soap_transport_http('http://a.example.com/');
	$hostOnly = $http->scopeCookie($http->parseCookie('SID=1'));

	Assert::same('a.example.com', $hostOnly['domain']);
	Assert::same('example.com', $http->scopeCookie($http->parseCookie('SID=1; Domain=example.com'))['domain']);
	Assert::same([], $http->scopeCookie($http->parseCookie('SID=1; Domain=b.example.org')));
	Assert::same('SID=1; ', $http->getCookiesForRequest([$hostOnly]));

	$other = new soap_transport_http('http://b.example.org/');
	Assert::same('', $other->getCookiesForRequest([$hostOnly]));

	// IP hosts only match exactly
	$ip = new soap_transport_http('http://10.0.0.1/');
	Assert::same([], $ip->scopeCookie($ip->parseCookie('SID=1; Domain=0.0.1')));
	Assert::same('10.0.0.1', $ip->scopeCookie($ip->parseCookie('SID=1; Domain=10.0.0.1'))['domain']);
});
