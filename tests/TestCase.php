<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function browser(?\App\Models\User $user = null): static
    {
        $this->app['auth']->forgetGuards();
        $this->app['auth']->shouldUse('web');
        $session = app('session')->driver();
        $session->invalidate();
        $session->regenerateToken();
        if ($user) {
            $session->put([auth('web')->getName() => $user->id, 'version' => (int) $user->web_session_version, 'partition' => 'test-browser', 'started' => now()->timestamp]);
        }
        request()->attributes->set('web_session_created', true);
        $session->save();
        request()->attributes->remove('web_session_created');
        $session->flush();
        $this->app['auth']->forgetGuards();

        return $this->withCredentials()->withCookie(config('session.cookie'), $session->getId())
            ->withHeaders(['Origin' => 'http://localhost', 'X-Login-Context' => 'test-browser']);
    }
}
