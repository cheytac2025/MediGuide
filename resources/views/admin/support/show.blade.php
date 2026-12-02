@extends('layouts.admin')

@section('title', 'Support Conversation')

@section('content')
    <section class="mg-support-chat">
        @if (session('status'))
            <div class="mg-front-desk-status" role="status">{{ session('status') }}</div>
        @endif

        <header class="mg-front-desk-head">
            <div>
                <p class="mg-support-back">
                    <a href="{{ route('admin.support.index') }}">← Support Inbox</a>
                </p>
                <h1 class="mg-greeting">{{ $conversation->subject ?: 'Support Conversation' }}</h1>
                <p class="mg-greeting-sub">
                    Patient: {{ $patientSummary['name'] }}
                    · Status: <strong>{{ $conversation->status->label() }}</strong>
                    @if ($conversation->assignedAdmin)
                        · Assigned: {{ $conversation->assignedAdmin->name }}
                    @endif
                </p>
                <p class="mg-appt-muted">Account email is available for support identity only. Clinical records are not shown here.</p>
            </div>
            <div class="mg-front-desk-tools">
                @if ($conversation->status->isOpen())
                    @if ($conversation->status->value !== 'human_active' || (int) $conversation->assigned_admin_user_id !== (int) auth()->id())
                        <form method="post" action="{{ route('admin.support.accept', $conversation) }}">
                            @csrf
                            <button type="submit" class="mg-front-desk-clear">
                                {{ in_array($conversation->status->value, ['ai_active', 'escalated'], true) ? 'Take Over' : 'Accept' }}
                            </button>
                        </form>
                    @endif
                    <form method="post" action="{{ route('admin.support.resolve', $conversation) }}">
                        @csrf
                        <button type="submit" class="mg-front-desk-clear">Mark Resolved</button>
                    </form>
                @else
                    <form method="post" action="{{ route('admin.support.reopen', $conversation) }}">
                        @csrf
                        <button type="submit" class="mg-front-desk-clear">Reopen</button>
                    </form>
                @endif
            </div>
        </header>

        <div class="mg-chat-shell mg-panel">
            <div class="mg-chat-log" aria-live="polite">
                @foreach ($messages as $message)
                    @php
                        $rowClass = match ($message->sender_type->value) {
                            'patient' => 'mg-chat-row-patient',
                            'admin' => 'mg-chat-row-ai mg-chat-row-admin',
                            'system' => 'mg-chat-row-ai mg-chat-row-system',
                            default => 'mg-chat-row-ai',
                        };
                    @endphp
                    <article class="mg-chat-row {{ $rowClass }}">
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
                            <span class="mg-chat-avatar mg-chat-avatar-patient">P</span>
                        @endif
                    </article>
                @endforeach
            </div>

            @if ($conversation->status->isOpen())
                <form method="post" action="{{ route('admin.support.reply', $conversation) }}" class="mg-composer mg-front-desk-composer" onsubmit="if (this.dataset.pending === '1') return false; this.dataset.pending = '1';">
                    @csrf
                    <input type="hidden" name="client_message_id" value="{{ old('client_message_id', (string) \Illuminate\Support\Str::uuid()) }}">
                    <label class="visually-hidden" for="adminSupportReply">Reply to patient</label>
                    <textarea
                        id="adminSupportReply"
                        class="mg-composer-input"
                        name="message"
                        rows="3"
                        maxlength="{{ $maxLength }}"
                        placeholder="Reply as administrator..."
                        required
                    ></textarea>
                    <div class="mg-composer-row">
                        <p class="mg-front-desk-count">Replying takes over AI conversations automatically.</p>
                        <div class="mg-composer-actions">
                            <button type="submit" class="mg-send-btn" aria-label="Send reply">
                                <x-patient.icon name="send" width="18" height="18" />
                            </button>
                        </div>
                    </div>
                </form>
            @endif
        </div>
    </section>
@endsection

@push('scripts')
    <script src="{{ asset('js/support-admin.js') }}"></script>
    <script type="application/json" data-mg-support-admin-config>
        {!! json_encode([
            'heartbeatUrl' => route('admin.support.heartbeat'),
            'csrf' => csrf_token(),
            'shouldHeartbeat' => $availability->status->value === 'available',
            'intervalMs' => 30000,
        ], JSON_THROW_ON_ERROR) !!}
    </script>
@endpush
