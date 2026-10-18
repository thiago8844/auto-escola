<?php

namespace App\Providers;

use App\Services\AlertEngine;
use App\Services\Finance\FinanceAlerts;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Symfony\Component\Mailer\Bridge\Brevo\Transport\BrevoTransportFactory;
use Symfony\Component\Mailer\Transport\Dsn;
use Symfony\Contracts\HttpClient\HttpClientInterface;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Mail::extend('brevo', function () {
            $key = (string) config('services.brevo.key');

            if ($key === '') {
                throw new \RuntimeException('Configure BREVO_API_KEY para enviar e-mails pela Brevo.');
            }

            $client = app()->bound(HttpClientInterface::class) ? app(HttpClientInterface::class) : null;

            return (new BrevoTransportFactory(client: $client))->create(new Dsn('brevo+api', 'default', $key));
        });

        // Alertas financeiros entram na central de pendências (módulo 5) pelo ponto de extensão do motor.
        AlertEngine::register(fn (...$args) => app(FinanceAlerts::class)->detect(...$args));

        // Mínimo configurável: 3 em desenvolvimento e 8 em produção (ver config/autoescola.php).
        Password::defaults(fn () => Password::min((int) config('autoescola.password_min')));

        // O e-mail de redefinição também aponta para o web: /redefinir-senha?token=...&email=...
        ResetPassword::createUrlUsing(fn (object $notifiable, string $token): string => rtrim((string) config('autoescola.frontend_url'), '/')
            .'/redefinir-senha?token='.$token.'&email='.urlencode($notifiable->getEmailForPasswordReset()));

        // O e-mail de confirmação aponta para o frontend. Ele repassa expires e signature à API,
        // que valida a assinatura calculada sobre a rota da própria API.
        VerifyEmail::createUrlUsing(function (object $notifiable): string {
            $id = $notifiable->getKey();
            $hash = sha1($notifiable->getEmailForVerification());

            $signedUrl = URL::temporarySignedRoute(
                'verification.verify',
                now()->addMinutes((int) config('auth.verification.expire', 60)),
                ['id' => $id, 'hash' => $hash],
            );

            return rtrim((string) config('autoescola.frontend_url'), '/')
                ."/auth/email/verify/{$id}/{$hash}?".parse_url($signedUrl, PHP_URL_QUERY);
        });
    }
}
