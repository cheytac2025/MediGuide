@extends('layouts.patient')

@section('title', 'Help & Support')

@section('content')
    <section class="mg-hero">
        <div class="mg-hero-copy">
            <h1 class="mg-greeting">Help & Support</h1>
            <p class="mg-greeting-sub">
                Ask about MediGuide accounts, appointments, and navigation. Administrators respond when available; otherwise Claude AI assists.
            </p>
        </div>
        <div class="mg-front-desk-tools">
            <span class="mg-front-desk-badge">
                {{ $adminAvailable ? 'Human support available' : 'AI assistance active' }}
            </span>
            <a href="{{ route('patient.support.create') }}" class="mg-appt-details">New Conversation</a>
        </div>
    </section>

    <section class="mg-panel">
        <div class="mg-panel-head">
            <h2 class="mg-panel-title">
                <x-patient.icon name="help" />
                Your Support Conversations
            </h2>
        </div>

        @if ($conversations->isEmpty())
            <div class="mg-book-empty">
                <p>No support conversations yet. Start a conversation if you need help with bookings, login, or using MediGuide.</p>
                <a href="{{ route('patient.support.create') }}" class="mg-appt-details">Start Support Chat</a>
            </div>
        @else
            <div class="mg-staff-request-list">
                @foreach ($conversations as $conversation)
                    <a href="{{ route('patient.support.show', $conversation) }}" class="mg-staff-request-card mg-support-thread-card">
                        <div class="mg-support-thread-top">
                            <h3>{{ $conversation->subject ?: 'Support conversation' }}</h3>
                            <span class="mg-support-status mg-support-status-{{ $conversation->status->value }}">
                                {{ $conversation->status->label() }}
                            </span>
                        </div>
                        <p>
                            {{ $conversation->last_message_at?->timezone(config('app.timezone'))->format('M j, Y g:i A') ?? 'No messages yet' }}
                            · Handled by {{ strtoupper($conversation->handled_by->value) }}
                        </p>
                    </a>
                @endforeach
            </div>
        @endif
    </section>
@endsection
