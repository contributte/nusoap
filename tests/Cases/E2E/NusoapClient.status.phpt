<?php declare(strict_types = 1);

use Contributte\Tester\Toolkit;
use Tester\Assert;
use Tests\Toolkit\HttpServer;

require_once __DIR__ . '/../../bootstrap.php';
require_once __DIR__ . '/../../Toolkit/HttpServer.php';

$httpServer = new HttpServer(__DIR__ . '/../../fixtures/http/status-server.php');

// Test cURL reports the HTTP status of a 401 response with an HTML body (#159)
Toolkit::test(static function () use ($httpServer): void {
	$client = new nusoap_client($httpServer->getUrl('/unauthorized'));
	$client->setUseCURL(true);
	$client->call('sayHello', ['name' => 'World'], 'urn:TestService', 'urn:TestService#sayHello');

	Assert::contains('Unsupported HTTP response status 401', (string) $client->getError());
});

// Test redirect not followed by cURL is followed by nusoap and ends with the real HTTP status (#159)
Toolkit::test(static function () use ($httpServer): void {
	$client = new nusoap_client($httpServer->getUrl('/redirect'));
	$client->setUseCURL(true);
	$client->setCurlOption(CURLOPT_FOLLOWLOCATION, false);
	$client->call('sayHello', ['name' => 'World'], 'urn:TestService', 'urn:TestService#sayHello');

	Assert::contains('Unsupported HTTP response status 401', (string) $client->getError());
});
