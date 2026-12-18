<?php

namespace Tests\Feature;

use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Http\Request;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ApplicationVersionTest extends TestCase
{
    public function test_login_receives_the_configured_software_version(): void
    {
        config(['app.version' => '1.0.2']);

        $this->get(route('login'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('auth/Login')
            ->where('appVersion', '1.0.2'));
    }

    public function test_authenticated_pages_share_the_same_configured_version(): void
    {
        config(['app.version' => '1.0.2-rc.1']);
        $request = Request::create('/dashboard');
        $request->setLaravelSession(app('session.store'));

        $props = app(HandleInertiaRequests::class)->share($request);

        $this->assertSame('1.0.2-rc.1', $props['appVersion']);
    }
}
