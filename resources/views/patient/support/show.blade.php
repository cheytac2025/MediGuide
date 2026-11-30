@extends('layouts.patient')

@section('title', 'Support Chat')

@section('content')
    <section class="mg-support-chat" data-mg-support-chat>
        @if (session('status'))
            <div class="mg-front-desk-status" role="status">{{ session('status') }}</div>
        @endif

        <header class="mg-front-desk-head">
            <div>
                <p class="mg-support-back">
                    <a href="{{ route('patient.support.index') }}">← All conversations</a>
                </p>
                <h1 class="mg-greeting">{{ $conversation->subject ?: 'Support Chat' }}</h1>
                <p class="mg-greeting-sub">
                    Status: <strong data-mg-support-status>{{ $conversation->status->label() }}</strong>
                    @if ($conversation->assignedAdmin)
                        · Administrator: {{ $conversation->assignedAdmin->name }}
                    @endif
                </p>
            </div>
            <div class="mg-front-desk-tools">
                <span class="mg-front-desk-badge" data-mg-support-badge>
                    {{ $conversation->handled_by->value === 'human' || $conversation->handled_by->value === 'mixed' ? 'Human / AI Support' : ($conversation->status->value === 'awaiting_admin' ? 'Waiting for administrator' : 'AI-assisted support') }}
                </span>
                @if ($conversation->status->isOpen())
                    <form method="post" action="{{ route('patient.support.request-human', $conversation) }}">
                        @csrf
                        <button type="submit" class="mg-front-desk-clear">Request Human Help</button>
                    </form>
                    <form method="post" action="{{ route('patient.support.close', $conversation) }}">
                        @csrf
                        <button type="submit" class="mg-front-desk-clear">Close</button>
                    </form>
                @else
                    <form method="post" action="{{ route('patient.support.reopen', $conversation) }}">
                        @csrf
                        <button type="submit" class="mg-front-desk-clear">Reopen</button>
                    </form>
                @endif
            </div>
        </header>

        <div class="mg-chat-shell mg-panel">
            <div class="mg-chat-log" data-mg-support-log aria-live="polite">
                @foreach ($messages as $message)
                    @php
                        $rowClass = match ($message->sender_type->value) {
                            'patient' => 'mg-chat-row-patient',
                            'admin' => 'mg-chat-row-ai mg-chat-row-admin',
                            'system' => 'mg-chat-row-ai mg-chat-row-system',
                            default => 'mg-chat-row-ai',
                        };
                    @endphp
                    <article class="mg-chat-row {{ $rowClass }}" data-mg-message-id="{{ $message->id }}">
                        @if ($message->sender_type->value !== 'patient')
                            <span class="mg-chat-avatar" aria-hidden="true">
                                <x-patient.icon :name="$message->sender_type->value === 'admin' ? 'user' : ($message->sender_type->value === 'system' ? 'bell' : 'sparkle')" />
                            </span>
                        @endif
                        <div>
                            <div class="mg-support-meta">{{ $message->sender_type->label() }} · {{ $message->created_at?->timezone(config('app.timezone'))->format('M j, g:i A') }}</div>
                            <div class="mg-chat-bubble">{{ $message->body }}</div>
                        </div>
                        @if ($message->sender_type->value === 'patient')
                            <span class="mg-chat-avatar mg-chat-avatar-patient">{{ $patient['initials'] }}</span>
                        @endif
                    </article>
                @endforeach
            </div>

            @if ($conversation->status->isOpen())
                <form class="mg-composer mg-front-desk-composer" data-mg-support-form>
                    <label class="visually-hidden" for="mgSupportInput">Write a support message</label>
                    <textarea
                        id="mgSupportInput"
                        class="mg-composer-input"
                        name="message"
                        rows="2"
                        maxlength="{{ $maxLength }}"
                        placeholder="Type your support question..."
                        data-mg-support-input
                        required
                    ></textarea>
                    <div class="mg-composer-row">
                        <p class="mg-front-desk-count" data-mg-support-count>0 / {{ $maxLength }}</p>
                        <div class="mg-composer-actions">
                            <button type="submit" class="mg-send-btn" aria-label="Send message">
                                <x-patient.icon name="send" width="18" height="18" />
                            </button>
                        </div>
                    </div>
                </form>
            @endif

            <p class="mg-disclaimer mg-front-desk-disclaimer">
                Support Chat helps with MediGuide accounts and appointments. It does not diagnose or prescribe. For symptom guidance, use the AI Virtual Front Desk. For emergencies, contact local emergency services.
            </p>
        </div>
    </section>

    <script type="application/json" data-mg-support-config>
        {!! json_encode([
            'pollUrl' => $pollUrl,
            'pollIntervalMs' => $pollIntervalMs,
            'sendUrl' => $config['sendUrl'],
            'csrf' => $config['csrf'],
            'initials' => $config['initials'],
            'maxLength' => $config['maxLength'],
            'isOpen' => $config['isOpen'],
            'lastMessageId' => $messages->last()?->id ?? 0,
        ], JSON_THROW_ON_ERROR) !!}
    </script>
@endsection

@push('scripts')
    <script src="{{ asset('js/support-chat.js') }}"></script>
@endpush
