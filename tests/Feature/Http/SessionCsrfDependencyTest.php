<?php

namespace Tests\Feature\Http;

use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class SessionCsrfDependencyTest extends TestCase
{
    public function test_web_session_requires_a_matching_csrf_token_with_test_bypass_disabled(): void
    {
        $this->withMiddleware(ValidateCsrfToken::class);
        Route::post('/__test/dependency-csrf', static fn (Request $request) => response()->json(['accepted' => true]))->middleware('web');
        $environment = $this->app['env'];

        try {
            // Laravel bypasses CSRF in testing; exercise the actual middleware gate.
            $this->app['env'] = 'local';
            self::assertFalse($this->app->runningUnitTests());

            $this->withSession(['_token' => 'synthetic-session-token'])
                ->post('/__test/dependency-csrf')->assertStatus(419);
            $this->withSession(['_token' => 'synthetic-session-token'])
                ->post('/__test/dependency-csrf', ['_token' => 'wrong-token'])->assertStatus(419);
            $this->withSession(['_token' => 'synthetic-session-token'])
                ->post('/__test/dependency-csrf', ['_token' => 'synthetic-session-token'])
                ->assertOk()->assertJson(['accepted' => true]);
            $this->withSession(['_token' => 'synthetic-session-token'])
                ->withHeader('X-CSRF-TOKEN', 'synthetic-session-token')
                ->post('/__test/dependency-csrf')->assertOk();
        } finally {
            $this->app['env'] = $environment;
        }
    }
}
