<?php

namespace Tests\Feature;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use RuntimeException;
use Tests\TestCase;

class SensitiveRequestLoggingTest extends TestCase
{
    public function test_database_errors_redact_mobile_credentials_and_device_digest(): void
    {
        Route::post('/api/test/query-error', function () {
            throw new QueryException(
                'testing',
                'select * from missing_table where id=?',
                ['sql-secret'],
                new RuntimeException('database failed'),
            );
        });
        Log::spy();

        $this->postJson('/api/test/query-error', [
            'registration_device_digest' => str_repeat('a', 64),
            'installation_id' => 'installation-secret',
            'refresh_token' => 'session.secret',
            'password' => 'password-secret',
            'device_name' => 'Pixel Test',
            'nested' => ['legacy_token' => 'token-secret'],
        ])->assertStatus(500)->assertDontSee('sql-secret')->assertJsonMissingPath('error_message');

        Log::shouldHaveReceived('error')->once()->with('Request failed', [
            'route' => 'api/test/query-error', 'request_id' => null, 'exception_class' => QueryException::class,
        ]);
    }
}
