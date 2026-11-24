<?php

namespace Tests\Feature;

use App\Mail\ContactMessageMail;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class ContactFormTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ValidateCsrfToken::class);
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'first_name' => 'Juan',
            'last_name'  => 'Dela Cruz',
            'email'      => 'juan@example.com',
            'message'    => 'Hi! Do you have a solo room available next month?',
        ], $overrides);
    }

    public function test_message_is_emailed_to_the_admin_inbox(): void
    {
        Mail::fake();

        $this->postJson('/contact', $this->payload())->assertOk();

        Mail::assertSent(ContactMessageMail::class, function (ContactMessageMail $mail) {
            return $mail->hasTo('admin.jlmcozycabin@gmail.com')
                && $mail->hasReplyTo('juan@example.com')
                && $mail->body === 'Hi! Do you have a solo room available next month?';
        });
    }

    public function test_invalid_input_is_rejected(): void
    {
        Mail::fake();

        $this->postJson('/contact', $this->payload(['email' => 'not-an-email', 'message' => 'hi']))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['email', 'message']);

        Mail::assertNothingSent();
    }

    public function test_honeypot_submissions_are_silently_dropped(): void
    {
        Mail::fake();

        $this->postJson('/contact', $this->payload(['website' => 'http://spam.test']))->assertOk();

        Mail::assertNothingSent();
    }
}
