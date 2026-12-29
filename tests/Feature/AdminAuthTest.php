<?php namespace Tests\Feature;

use Tests\TestCase;

class AdminAuthTest extends TestCase {

	public function testGuestIsRedirectedToLogin()
	{
		$response = $this->get('/en/admin');
		$response->assertStatus(302);
		$this->assertStringContainsString('/en/admin/login?return_url=', $response->headers->get('Location'));
	}

	public function testLoginAndLogout()
	{
		$this->login()->assertRedirect(route('admin-home'));
		$this->assertAuthenticated();

		// dashboard has a menu with all installed packages
		$dashboard = $this->get('/en/admin')->assertStatus(200);
		foreach (self::installedPackages() as $package)
		{
			if ($package != 'common') $dashboard->assertSee('/en/admin/' . $package . '/list');
		}

		$this->get('/en/admin/logout')->assertRedirect(route('admin-login'));
		$this->assertGuest();
	}

	public function testAjaxLogin()
	{
		$headers = [ 'X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json' ];
		$token = $this->csrfToken();

		$this->post('/en/admin/login', [ 'username' => 'admin', 'password' => 'wrong', '_token' => $token ], $headers)
			->assertStatus(422);
		$this->post('/en/admin/login', [ 'username' => 'admin', 'password' => 'admin', '_token' => $token ], $headers)
			->assertStatus(200)->assertJson([ 'success' => true ]);
	}

	public function testWrongPasswordIsRejected()
	{
		$this->login('admin', 'wrong')->assertStatus(302)->assertSessionHasErrors('username');
		$this->assertGuest();
	}

	public function testDefaultPasswordIsRandom()
	{
		$this->assertNotEmpty(self::$default_password_hash);
		$this->assertFalse(password_verify('admin', self::$default_password_hash));
	}

	public function testRepeatedWrongPasswordsAreBlocked()
	{
		$wrong = [ 'username' => 'Wrong username or password' ];
		for ($i=0; $i<5; $i++) $this->login('admin', 'wrong')->assertSessionHasErrors($wrong);

		// even the right password doesn't work now
		$this->login()->assertStatus(302);
		$this->assertStringContainsString('Too many', session('errors')->first('username'));
		$this->login('ADMIN')->assertStatus(302);
		$this->assertStringContainsString('Too many', session('errors')->first('username'));
		$this->assertGuest();
		$this->post('/en/admin/login', [ 'username' => 'admin', 'password' => 'admin', '_token' => $this->csrfToken() ],
			[ 'X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json' ])
			->assertStatus(429)->assertJsonStructure([ 'username' ]);

		// other users and addresses aren't blocked
		$this->login('other', 'wrong')->assertSessionHasErrors($wrong);
		$this->withServerVariables([ 'REMOTE_ADDR' => '10.0.0.1' ]);
		$this->login()->assertRedirect(route('admin-home'));
		$this->get('/en/admin/logout');

		$this->withServerVariables([ 'REMOTE_ADDR' => '127.0.0.1' ]);
		$this->travel(61)->seconds();
		$this->login()->assertRedirect(route('admin-home'));
	}

	public function testSuccessfulLoginResetsFailedAttempts()
	{
		for ($round=0; $round<2; $round++)
		{
			for ($i=0; $i<4; $i++) $this->login('admin', 'wrong');
			$this->login()->assertRedirect(route('admin-home'));
			$this->get('/en/admin/logout');
		}
	}

	public function testReturnUrlHasToBeLocal()
	{
		$root = 'http://' . parse_url(url('/'), PHP_URL_HOST);

		foreach ([ $root . '/en/admin/user/list?a=1', '/en/admin/user/list', $root ] as $url)
		{
			$this->assertSame(url($url), $this->loginAndReturn($url));
		}

		foreach ([ 'https://example.org/', '//example.org', '/\\example.org', "/\t/example.org", '\\\\example.org',
			$root . '.example.org/', $root . '@example.org/', 'javascript:alert(1)', 'example.org',
			[ 'https://example.org/' ] ] as $url)
		{
			$this->assertSame(route('admin-home'), $this->loginAndReturn($url), json_encode($url));
		}

		// failed login doesn't keep it either
		$location = $this->post('/en/admin/login', [ 'username' => 'admin', 'password' => 'wrong',
			'return_url' => 'https://example.org/', '_token' => $this->csrfToken() ])->headers->get('Location');
		$this->assertStringNotContainsString('example.org', $location);
	}

	private function loginAndReturn($url)
	{
		$location = $this->post('/en/admin/login', [ 'username' => 'admin', 'password' => 'admin', 'return_url' => $url,
			'_token' => $this->csrfToken() ])->assertStatus(302)->headers->get('Location');
		$this->assertAuthenticated();
		$this->get('/en/admin/logout');
		return $location;
	}

	public function testMissingCsrfTokenIsRejected()
	{
		$this->get('/en/admin/login');
		$this->post('/en/admin/login', [ 'username' => 'admin', 'password' => 'admin' ])
			->assertStatus(302)->assertSessionHasErrors('general');
		$this->assertGuest();
	}

	// scripts (e.g. gallery uploads) send the token from an encrypted cookie
	public function testCsrfTokenFromCookieIsAccepted()
	{
		$this->login();
		$cookie = $this->findCookie($this->get('/en/admin'), 'XSRF-TOKEN');
		$this->post('/en/admin/check-token', [], [ 'X-XSRF-TOKEN' => $cookie->getValue() ])
			->assertStatus(200)->assertJson([ 'success' => true ]);
		$this->post('/en/admin/check-token', [], [ 'X-XSRF-TOKEN' => 'invalid' ])->assertStatus(302);
	}

	// admin pages stay open after the session expires, so main.js logs in again with tokens from these responses
	public function testLoginWithTokensForScripts()
	{
		$headers = [ 'X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json' ];
		$token = $this->get('/en/admin/token')->assertStatus(200)->json('token');

		$token = $this->post('/en/admin/login', [ 'username' => 'admin', 'password' => 'admin' ], 
				$headers + [ 'X-CSRF-TOKEN' => $token ])
			->assertStatus(200)->assertJson([ 'success' => true ])->json('token');

		$this->post('/en/admin/check-token', [], $headers + [ 'X-CSRF-TOKEN' => $token ])
			->assertStatus(200)->assertJson([ 'success' => true ]);
	}

	// main.js shows the login dialog when public/check-token.php returns false
	public function testCheckTokenScript()
	{
		config([ 'session.cookie' => 'custom_session' ]);
		$this->app['session']->forgetDrivers();
		$this->login();
		$response = $this->get('/en/admin')->assertStatus(200);

		$expirations = [];
		$cookies     = [];
		foreach ($response->headers->getCookies() as $cookie)
		{
			$expirations[$cookie->getName()] = $cookie->getExpiresTime();
			$cookies[$cookie->getName()]     = $cookie->getValue();
		}

		$this->assertTrue($this->runCheckTokenScript($cookies));
		$this->assertFalse($this->runCheckTokenScript([]));

		// the script only checks one of the cookies, so they have to expire together
		$this->assertArrayHasKey('custom_session', $expirations);
		$this->assertEqualsWithDelta($expirations['custom_session'], $expirations['XSRF-TOKEN'], 5);
	}

	private function runCheckTokenScript(array $cookies)
	{
		$original = $_COOKIE;
		$_COOKIE = $cookies;
		ob_start();
		require __DIR__ . '/../../public/check-token.php';
		$_COOKIE = $original;
		return json_decode(ob_get_clean());
	}

	public function testEncryptedSession()
	{
		config([ 'session.encrypt' => true, 'session.driver' => 'file' ]);
		$this->app['session']->forgetDrivers();

		$session = $this->app['session']->driver();
		$session->put('secret', 'plain-value');
		$session->save();
		$this->app['session']->forgetDrivers();

		$file = config('session.files') . '/' . $session->getId();
		$contents = file_get_contents($file);
		$restored = $this->app['session']->driver();
		$restored->setId($session->getId());
		$restored->start();
		unlink($file);

		$this->assertStringNotContainsString('plain-value', $contents);
		$this->assertSame('plain-value', $restored->get('secret'));
		$this->assertFalse($restored->has('_token')); // token is only created when it's needed
		$this->assertNotEmpty($restored->token());
	}

	// session cookie is only set once there's something worth remembering in the session
	public function testSessionCookieIsSetAfterLogin()
	{
		$this->assertNotNull($this->findCookie($this->login(), config('session.cookie')));
	}

	private function findCookie($response, $name)
	{
		foreach ($response->headers->getCookies() as $cookie)
		{
			if ($cookie->getName() == $name) return $cookie;
		}
		return null;
	}

}
