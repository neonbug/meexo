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
