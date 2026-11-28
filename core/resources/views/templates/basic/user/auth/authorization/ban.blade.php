@extends('Template::layouts.frontend')
@section('content')
    @php
        $bannedContent = getContent('banned.content', true);
        $examSecuritySuspension = \Illuminate\Support\Str::startsWith((string) $user->ban_reason, 'Automated exam security suspension:');
    @endphp
    <section class="my-120">
        <div class="container">
            <div class="row justify-content-center">
                <div class="col-md-6">
                    <div class="banned-image">
                        <img src="{{ frontendImage('banned', $bannedContent?->data_values?->image ?? '') }}" alt="image">
                    </div>
                    <div class="mt-5 text-center">
                        <h3 class="text--danger pb-2">{{ $examSecuritySuspension ? __('Exam access suspended') : __('You are banned') }}</h3>
                        @if ($examSecuritySuspension)
                            <p class="mb-3">{{ trim(str_replace('Automated exam security suspension:', '', (string) $user->ban_reason)) ?: __('Repeated content-protection violations were detected.') }} @lang('Please contact the admin team if you believe this was a mistake.')</p>
                        @endif
                        @unless ($examSecuritySuspension)
                            <p class="fw-bold mb-1">@lang('Reason'):</p>
                            <p>{{ $user->ban_reason }}</p>
                        @endunless
                    </div>
                </div>
            </div>
        </div>
    </section>
@endsection
@push('style')
    <style>
        .banned-image {
            max-width: 400px;
            text-align: center;
            margin: 0 auto;
        }

        .banned-image img {
            width: 100%;
        }
    </style>
@endpush
