<?php

namespace App\Services;

use Illuminate\Session\DatabaseSessionHandler;

class WebSessionHandler extends DatabaseSessionHandler
{
    protected function expired($session)
    {
        return isset($session->last_activity) && $session->last_activity <= now()->subMinutes($this->minutes)->timestamp;
    }

    public function write($sessionId, $data): bool
    {
        try {
            return parent::write($sessionId, $data);
        } catch (\Throwable $failure) {
            if (! request()->attributes->has('new_binggan')) {
                throw $failure;
            }
            request()->attributes->set('session_write_failed', true);
            report($failure);

            return false;
        }
    }

    protected function performInsert($sessionId, $payload)
    {
        // Only explicit CSRF initialization and ID rotation may create rows.
        if (! request()->is('sanctum/csrf-cookie') && ! request()->attributes->get('web_session_created')) {
            return false;
        }

        // Do not swallow insert failures when handing out a new credential.
        return $this->getQuery()->insert(['id' => $sessionId] + $payload);
    }
}
