<?php

namespace App\Livewire\Admin;

use App\Services\Ai\FalClient;
use App\Support\Admin\Platform;

/** Provider connections: shows only whether a server credential exists. The key is never displayed or stored here. */
class Providers extends AdminPage
{
    protected string $page = 'providers';

    protected function with(): array
    {
        return [
            'falKey' => filled(config('cgstudio.ai.fal.key')),
            'enabled' => (bool) config('cgstudio.ai.enabled'),
            'live' => FalClient::configured(),
            'kill' => Platform::killSwitch(),
        ];
    }
}
