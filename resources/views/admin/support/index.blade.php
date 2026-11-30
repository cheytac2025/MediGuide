@extends('layouts.admin')

@section('title', 'Support Inbox')

@section('content')
    <section class="mg-hero">
        <div class="mg-hero-copy">
            <h1 class="mg-greeting">Support Inbox</h1>
            <p class="mg-greeting-sub">Respond to patient MediGuide concerns. Availability is separate from being logged in.</p>
        </div>
    </section>

    @if (session('status'))
        <div class="mg-front-desk-status" role="status">{{ session('status') }}</div>
    @endif

    <section class="mg-panel mb-3" data-mg-support-availability>
        <div class="mg-panel-head">
            <h2 class="mg-panel-title">Your Chat Availability</h2>
            <span class="mg-front-desk-badge" data-mg-availability-badge>
                {{ $effectivelyAvailable ? 'Effectively Available' : $availability->status->label() }}
            </span>
        </div>
        <form method="post" action="{{ route('admin.support.availability') }}" class="mg-support-availability-form">
            @csrf
            @method('PATCH')
            <div class="d-flex flex-wrap gap-2 align-items-center">
                @foreach (\App\Enums\AdminSupportAvailabilityStatus::cases() as $status)
                    <label class="mg-chip {{ $availability->status === $status ? 'is-selected' : '' }}">
                        <input
                            type="radio"
                            name="status"
                            value="{{ $status->value }}"
                            class="d-none"
                            @checked($availability->status === $status)
                            onchange="this.form.submit()"
                        >
                        {{ $status->label() }}
                    </label>
                @endforeach
                <span class="text-muted small">Heartbeat keeps Available status active. Login alone is not enough.</span>
            </div>
        </form>
    </section>

    <section class="mg-panel">
        <div class="mg-panel-head">
            <h2 class="mg-panel-title">Conversations</h2>
            <div class="mg-support-filters">
                @foreach (['all' => 'All', 'pending' => 'Pending', 'active' => 'Active', 'escalated' => 'Escalated', 'resolved' => 'Resolved'] as $key => $label)
                    <a
                        href="{{ route('admin.support.index', ['filter' => $key]) }}"
                        class="mg-chip {{ $filter === $key ? 'is-selected' : '' }}"
                    >
                        {{ $label }}
                        @if ($key !== 'all')
                            ({{ $counts[$key] ?? 0 }})
                        @endif
                    </a>
                @endforeach
            </div>
        </div>

        @if ($conversations->isEmpty())
            <p class="mg-book-empty">No conversations in this filter. Patient support requests will appear here.</p>
        @else
            <div class="mg-staff-request-list">
                @foreach ($conversations as $conversation)
                    <a href="{{ route('admin.support.show', $conversation) }}" class="mg-staff-request-card mg-support-thread-card">
                        <div class="mg-support-thread-top">
                            <h3>{{ $conversation->subject ?: 'Support conversation' }}</h3>
                            <span class="mg-support-status mg-support-status-{{ $conversation->status->value }}">
                                {{ $conversation->status->label() }}
                            </span>
                        </div>
                        <p>
                            Patient: {{ $conversation->patient?->name ?? 'Unknown' }}
                            · {{ $conversation->last_message_at?->timezone(config('app.timezone'))->format('M j, Y g:i A') }}
                        </p>
                    </a>
                @endforeach
            </div>

            <div class="mt-3">
                {{ $conversations->links() }}
            </div>
        @endif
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
