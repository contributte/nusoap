<?php declare(strict_types = 1);

// Router script for PHP built-in web server, see tests/Toolkit/HttpServer.php
// Answers every request with a non-SOAP HTTP error that carries an HTML body

$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);

if ($path === '/redirect') {
	header('Location: /unauthorized', true, 302);
	echo '<html><body>Moved</body></html>';
	return;
}

http_response_code(401);
echo '<html><body>Unauthorized</body></html>';
