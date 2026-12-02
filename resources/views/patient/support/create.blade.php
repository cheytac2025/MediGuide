@extends('layouts.patient')

@section('title', 'New Support Conversation')

@section('content')
    <section class="mg-hero">
        <div class="mg-hero-copy">
            <h1 class="mg-greeting">New Support Conversation</h1>
            <p class="mg-greeting-sub">
                Describe your MediGuide account or appointment concern. Medical symptom questions belong in the AI Virtual Front Desk.
            </p>
        </div>
        <span class="mg-front-desk-badge">
            {{ $adminAvailable ? 'Human support available' : 'AI will assist if admins are unavailable' }}
        </span>
    </section>

    <section class="mg-panel">
        <form method="post" action="{{ route('patient.support.store') }}" class="mg-support-form" onsubmit="if (this.dataset.pending === '1') return false; this.dataset.pending = '1';">
            @csrf
            <input type="hidden" name="client_message_id" value="{{ old('client_message_id', (string) \Illuminate\Support\Str::uuid()) }}">

            <div class="mb-3">
                <label class="form-label" for="supportSubject">Subject (optional)</label>
                <input
                    id="supportSubject"
                    type="text"
                    name="subject"
                    class="form-control @error('subject') is-invalid @enderror"
                    maxlength="{{ config('support_chat.max_subject_length', 120) }}"
                    value="{{ old('subject') }}"
                >
                @error('subject')
                    <div class="invalid-feedback">{{ $message }}</div>
                @enderror
            </div>

            <div class="mb-3">
                <label class="form-label" for="supportMessage">How can we help?</label>
                <textarea
                    id="supportMessage"
                    name="message"
                    rows="5"
                    class="form-control @error('message') is-invalid @enderror"
                    maxlength="{{ $maxLength }}"
                    required
                >{{ old('message') }}</textarea>
                @error('message')
                    <div class="invalid-feedback">{{ $message }}</div>
                @enderror
            </div>

            <div class="d-flex gap-2 flex-wrap">
                <button type="submit" class="mg-appt-details">Start Conversation</button>
                <a href="{{ route('patient.support.index') }}" class="mg-appt-back">Cancel</a>
            </div>
        </form>
    </section>
@endsection
