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

	// KCFinder only works if this route returns the expected response
	public function testFileBrowserRequiresLogin()
	{
		$headers = [ 'X-Requested-With' => 'XMLHttpRequest' ];
		$this->get('/admin/file-browser', $headers)->assertStatus(401);
		$this->login();
		$this->assertSame('file-browser-allowed', $this->get('/admin/file-browser', $headers)->assertStatus(200)->getContent());
		$this->get('/en/admin/logout');
		$this->get('/admin/file-browser', $headers)->assertStatus(401);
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
