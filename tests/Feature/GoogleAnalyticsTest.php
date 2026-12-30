<?php namespace Tests\Feature;

use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Neonbug\Common\Repositories\GoogleAnalyticsRepository;
use Tests\TestCase;

class GoogleAnalyticsTest extends TestCase
{
	private $key_file = null;

	protected function tearDown(): void
	{
		if ($this->key_file !== null) unlink($this->key_file);
		parent::tearDown();
	}

	public function testDailyVisitsAreReadFromGoogle()
	{
		$yesterday = date('Ymd', strtotime('-1 day'));
		$requests = [];

		$rows = $this->getRows([ 'rows' => [ [
			'dimensionValues' => [ [ 'value' => $yesterday ] ],
			'metricValues'    => [ [ 'value' => '5' ], [ 'value' => '12' ] ],
		] ] ], $requests);

		$this->assertCount(30, $rows);
		$this->assertSame([ 'date' => $yesterday, 'sessions' => 5, 'views' => 12 ], $rows[29]);
		$this->assertSame(0, $rows[28]['views']);
		$this->assertSame('https://analyticsdata.googleapis.com/v1beta/properties/123456:runReport',
			(string)$requests[1]['request']->getUri());
		$this->assertSame('Bearer test-token', $requests[1]['request']->getHeaderLine('Authorization'));
	}

	public function testDaysWithoutVisitsAreZero()
	{
		$requests = [];
		$rows = $this->getRows([ 'rowCount' => 0 ], $requests);

		$this->assertCount(30, $rows);
		$this->assertSame(0, array_sum(array_column($rows, 'sessions')));
	}

	public function testVisitsAreCountedOnlyWhenConfigured()
	{
		config([ 'neonbug.common.analytics.measurement_id' => '' ]);
		$this->assertStringNotContainsString('googletagmanager.com', view('layouts.master')->render());

		config([ 'neonbug.common.analytics.measurement_id' => 'G-TEST123' ]);
		$html = view('layouts.master')->render();
		$this->assertStringContainsString('https://www.googletagmanager.com/gtag/js?id=G-TEST123', $html);
		$this->assertStringContainsString('gtag(\'config\', "G-TEST123", {"client_id":"', $html);
	}

	private function getRows(array $report, array &$requests)
	{
		$stack = HandlerStack::create(new MockHandler([
			new Response(200, [ 'Content-Type' => 'application/json' ],
				json_encode([ 'access_token' => 'test-token', 'expires_in' => 3600 ])),
			new Response(200, [], json_encode($report)),
		]));
		$stack->push(Middleware::history($requests));

		$repo = new GoogleAnalyticsRepository($this->createKeyFile(), new Client([ 'handler' => $stack ]));
		return $repo->getDailyForLastThirtyDays('123456');
	}

	private function createKeyFile()
	{
		// on Windows, PHP doesn't always find its OpenSSL config by itself
		$options = [ 'private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA ];
		$config = dirname(PHP_BINARY) . '/extras/ssl/openssl.cnf';
		if (is_file($config)) $options['config'] = $config;

		openssl_pkey_export(openssl_pkey_new($options), $private_key, null, $options);

		$this->key_file = tempnam(sys_get_temp_dir(), 'ga');
		file_put_contents($this->key_file, json_encode([
			'type'         => 'service_account',
			'client_email' => 'test@example.com',
			'private_key'  => $private_key,
		]));

		return $this->key_file;
	}
}
