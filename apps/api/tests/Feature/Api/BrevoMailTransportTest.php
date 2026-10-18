<?php

namespace Tests\Feature\Api;

use App\Models\User;
use App\Notifications\LessonConfirmation;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Contracts\HttpClient\HttpClientInterface;

class BrevoMailTransportTest extends ApiTestCase
{
    public function test_lesson_verification_and_password_emails_use_brevo_https_api(): void
    {
        $requests = [];
        $client = new MockHttpClient(function (string $method, string $url, array $options) use (&$requests): MockResponse {
            $requests[] = [
                'method' => $method,
                'url' => $url,
                'headers' => $options['headers'],
                'body' => json_decode($options['body'], true, flags: JSON_THROW_ON_ERROR),
            ];

            return new MockResponse('{"messageId":"<test@brevo.local>"}', [
                'http_code' => 201,
                'response_headers' => ['content-type: application/json'],
            ]);
        });

        $this->useBrevo($client);

        Notification::route('mail', 'aluna@example.com')
            ->notifyNow(new LessonConfirmation('Confirmação de aula', 'Aula amanhã às 10h.'));

        $user = User::factory()->unverified()->create(['email' => 'conta@example.com']);
        $user->sendEmailVerificationNotification();
        Password::sendResetLink(['email' => $user->email]);

        $this->assertCount(3, $requests);
        foreach ($requests as $request) {
            $this->assertSame('POST', $request['method']);
            $this->assertSame('https://api.brevo.com/v3/smtp/email', $request['url']);
            $this->assertSame('thiagoaxe4@gmail.com', $request['body']['sender']['email']);
            $this->assertNotEmpty($request['body']['htmlContent']);
            $this->assertStringContainsString('api-key: test-brevo-api-key', implode(' ', $request['headers']));
        }

        $this->assertSame('aluna@example.com', $requests[0]['body']['to'][0]['email']);
        $this->assertSame('conta@example.com', $requests[1]['body']['to'][0]['email']);
        $this->assertSame('conta@example.com', $requests[2]['body']['to'][0]['email']);
    }

    public function test_brevo_rejection_is_reported_instead_of_marking_an_email_as_sent(): void
    {
        $client = new MockHttpClient(new MockResponse('{"message":"Unauthorized"}', [
            'http_code' => 401,
            'response_headers' => ['content-type: application/json'],
        ]));
        $this->useBrevo($client);

        $this->expectException(TransportException::class);

        Notification::route('mail', 'aluna@example.com')
            ->notifyNow(new LessonConfirmation('Confirmação de aula', 'Aula amanhã às 10h.'));
    }

    public function test_lesson_email_is_recorded_as_failed_when_brevo_rejects_it(): void
    {
        $client = new MockHttpClient(new MockResponse('{"message":"Unauthorized"}', [
            'http_code' => 401,
            'response_headers' => ['content-type: application/json'],
        ]));
        $this->useBrevo($client);

        $owner = User::factory()->create();
        $organization = $this->organizationWithOwner('cfc', $owner);
        $instructor = $this->linkInstructor($organization);
        $enrollment = $this->enrollmentFor($organization);
        $enrollment->student->update(['email' => 'aluna@example.com']);
        [$start, $end] = $this->window();
        $lesson = $this->lessonFor($organization, $instructor, $enrollment, $start, $end);

        $this->actingAsUser($owner)
            ->postJson("{$this->prefix}/organizations/{$organization->getKey()}/lessons/{$lesson->getKey()}/communications/email")
            ->assertStatus(503)
            ->assertJsonPath('error', 'email_send_failed');

        $this->assertDatabaseHas('lesson_communications', [
            'lesson_id' => $lesson->getKey(),
            'channel' => 'email',
            'status' => 'failed',
        ]);
    }

    private function useBrevo(MockHttpClient $client): void
    {
        config([
            'mail.default' => 'brevo',
            'mail.from.address' => 'thiagoaxe4@gmail.com',
            'mail.from.name' => 'thiagodev',
            'services.brevo.key' => 'test-brevo-api-key',
        ]);

        $this->app->instance(HttpClientInterface::class, $client);
        Mail::purge('brevo');
    }
}
