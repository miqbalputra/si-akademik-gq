@if (app(\App\Services\UserPresence::class)->isEnabled())
    <meta name="gq-presence" content="{{ $heartbeatUrl }}"
          data-interval="{{ \App\Services\UserPresence::HEARTBEAT_SECONDS }}"
          data-csrf="{{ csrf_token() }}">
    @vite('resources/js/user-presence.js')
@endif
