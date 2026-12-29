<?php namespace Tests\Feature;

use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class ContactFormTest extends TestCase {

	private $id;

	protected function setUp(): void
	{
		parent::setUp();
		$this->requirePackage('contact_form');

		config([ 'neonbug.contact_form.frontend.default.show_recaptcha' => false ]);
		$this->id = DB::table('contact_form')->insertGetId(
			[ 'recepients' => 'a@example.com, b@example.com', 'config' => 'default' ], 'id_contact_form');
	}

	public function testFormIsRendered()
	{
		$this->get('/en/contact-form/item/' . $this->id)->assertStatus(200)
			->assertSee('data-id-contact-form="' . $this->id . '"', false)->assertSee('name="email"', false);
	}

	public function testSubmittedFormIsMailed()
	{
		$messages = [];
		Event::listen(MessageSending::class, function($event) use (&$messages) { $messages[] = $event->message; });

		$this->submit([ 'email' => 'me@example.com', 'name' => 'Me', 'message' => 'Hello there' ])
			->assertStatus(200)->assertExactJson([ 'success' => true ]);

		$this->assertCount(1, $messages);
		$this->assertSame([ 'a@example.com', 'b@example.com' ], array_map(function($address) {
			return $address->getAddress();
		}, $messages[0]->getTo()));
		$this->assertSame(trans('contact_form::frontend.mail.subject'), $messages[0]->getSubject());
		$this->assertStringContainsString('Hello there', $messages[0]->getHtmlBody());
	}

	public function testMailFailureIsReported()
	{
		config([ 'mail.default' => 'smtp', 'mail.mailers.smtp.host' => '127.0.0.1', 'mail.mailers.smtp.port' => 1 ]);
		
		$this->submit([ 'email' => 'me@example.com', 'name' => 'Me', 'message' => 'Hello there' ])
			->assertStatus(200)->assertJson([ 'success' => false, 'error_code' => 4 ]);
	}
	
	public function testMissingFieldIsReported()
	{
		$this->submit([ 'email' => 'me@example.com' ])->assertStatus(200)
			->assertJson([ 'success' => false, 'error_code' => 3 ]);
	}

	private function submit(array $data)
	{
		$this->get('/en/contact-form/item/' . $this->id);
		return $this->post(route('contact_form::submit', [ $this->id ], false),
			$data + [ '_token' => $this->app['session']->token() ]);
	}

}
