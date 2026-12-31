<?php

namespace App\Services;

use Illuminate\Session\DatabaseSessionHandler;

class WebSessionHandler extends DatabaseSessionHandler
{
    protected function expired($session)
    {
        return isset($session->last_activity) && $session->last_activity <= now()->subMinutes($this->minutes)->timestamp;
    }

    public function lockActive(string $id): bool
    {
        // A concurrent ordinary logout deletes the row without changing the account version.
        $row = $this->getQuery()->where('id', $id)->lockForUpdate()->first(['last_activity']);

        return $row && ! $this->expired($row);
    }

    public function write($sessionId, $data): bool
    {
        if (request()->attributes->get('session_write_failed')) {
            return false;
        }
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

    protected function performUpdate($sessionId, $payload)
    {
        // A late response must not replace the rotated cookies with an already deleted ID.
        $query = $this->getQuery()->where('id', $sessionId)
            ->where('last_activity', '>', now()->subMinutes($this->minutes)->timestamp);
        if (! $query->update($payload) && ! $query->exists()) {
            request()->attributes->set('stale_session', true);
        }
    }

    protected function performInsert($sessionId, $payload)
    {
        // Only explicit CSRF initialization and ID rotation may create rows.
        if (! request()->is('sanctum/csrf-cookie') && ! request()->attributes->get('web_session_created')) {
            request()->attributes->set('stale_session', true);

            return false;
        }

        // Do not swallow insert failures when handing out a new credential.
        return $this->getQuery()->insert(['id' => $sessionId] + $payload);
    }
}
