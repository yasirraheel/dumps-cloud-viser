@extends('admin.layouts.app')

@section('panel')
    <div class="row gy-4 exam-security-page">
        <div class="col-xl-8">
            <div class="card h-100">
                <div class="card-header">
                    <h5 class="card-title mb-0">@lang('Exam security controls')</h5>
                </div>
                <form action="{{ route('admin.exams.security.settings') }}" method="POST">
                    @csrf
                    <div class="card-body">
                        <div class="list-group">
                            <div class="list-group-item d-flex flex-wrap flex-sm-nowrap gap-3 justify-content-between align-items-center">
                                <div>
                                    <h6 class="mb-1">@lang('Security monitoring and enforcement')</h6>
                                    <p class="mb-0 text-muted small">@lang('Monitor attempts to copy, capture, print, or inspect protected exam content.')</p>
                                </div>
                                <div class="security-toggle flex-shrink-0">
                                    <input type="checkbox" id="examSecurityEnabled" name="exam_security_enabled" value="1" @checked((bool) $settings->exam_security_enabled)>
                                    <label for="examSecurityEnabled">
                                        <span class="security-toggle__track" aria-hidden="true"><span></span></span>
                                        <span class="security-toggle__copy">
                                            <strong>@lang('Protection')</strong>
                                            <small>{{ $settings->exam_security_enabled ? __('Enabled') : __('Disabled') }}</small>
                                        </span>
                                    </label>
                                </div>
                            </div>
                            <div class="list-group-item">
                                <label class="fw-bold mb-1" for="exam_security_violation_limit">@lang('Automatic suspension threshold')</label>
                                    <p class="text-muted small mb-3">@lang('Only content-protection events count toward suspension. Focus, blur, fullscreen, and page changes are ignored.')</p>
                                <select class="form-control" id="exam_security_violation_limit" name="exam_security_violation_limit">
                                    @foreach ([2, 4, 5, 10, 20] as $limit)
                                        <option value="{{ $limit }}" @selected((int) ($settings->exam_security_violation_limit ?? 5) === $limit)>{{ $limit }} @lang('violations')</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="list-group-item">
                                <div class="d-flex flex-wrap gap-3 justify-content-between align-items-center mb-2">
                                    <div>
                                        <h6 class="mb-1">@lang('Exam watermark')</h6>
                                        <p class="text-muted small mb-0">@lang('Show up to three configurable identity lines across protected exam screens.')</p>
                                    </div>
                                    <div class="security-toggle flex-shrink-0">
                                        <input type="checkbox" id="watermarkEnabled" name="watermark_enabled" value="1" @checked($watermarkSettings['enabled'])>
                                        <label for="watermarkEnabled">
                                            <span class="security-toggle__track" aria-hidden="true"><span></span></span>
                                            <span class="security-toggle__copy">
                                                <strong>@lang('Watermark')</strong>
                                                <small>{{ $watermarkSettings['enabled'] ? __('Enabled') : __('Disabled') }}</small>
                                            </span>
                                        </label>
                                    </div>
                                </div>
                                <div class="row g-3">
                                    @foreach (range(0, 2) as $lineIndex)
                                        <div class="col-12">
                                            <label class="fw-bold mb-1" for="watermarkLine{{ $lineIndex + 1 }}">@lang('Watermark line :number', ['number' => $lineIndex + 1])</label>
                                            <input class="form-control" type="text" id="watermarkLine{{ $lineIndex + 1 }}" name="watermark_line_{{ $lineIndex + 1 }}" value="{{ old('watermark_line_' . ($lineIndex + 1), $watermarkSettings['lines'][$lineIndex] ?? '') }}" maxlength="180">
                                        </div>
                                    @endforeach
                                    <div class="col-md-6">
                                        <label class="fw-bold mb-1" for="watermarkOpacity">@lang('Visibility')</label>
                                        <div class="input-group">
                                            <input class="form-control" type="number" id="watermarkOpacity" name="watermark_opacity" min="5" max="40" value="{{ old('watermark_opacity', $watermarkSettings['opacity']) }}" required>
                                            <span class="input-group-text">%</span>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="fw-bold mb-1" for="watermarkDensity">@lang('Density')</label>
                                        <select class="form-control" id="watermarkDensity" name="watermark_density">
                                            @foreach (range(1, 8) as $density)
                                                <option value="{{ $density }}" @selected((int) old('watermark_density', $watermarkSettings['density']) === $density)>{{ $density }} @lang('rows')</option>
                                            @endforeach
                                        </select>
                                    </div>
                                </div>
                                <p class="text-muted small mb-0 mt-3">@lang('Available placeholders: {site_name}, {user_id}, {username}, {email}, {session_id}, and {exam_title}.')</p>
                            </div>
                        </div>
                    </div>
                    <div class="card-footer">
                        <button type="submit" class="btn btn--primary w-100 h-45">
                            <i class="las la-save"></i> @lang('Save security settings')
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <div class="col-xl-4">
            <div class="security-summary-grid">
                <div class="security-summary-card">
                    <span class="security-summary-card__icon {{ $settings->exam_security_enabled ? 'bg--success' : 'bg--secondary' }}"><i class="las la-shield-alt"></i></span>
                    <span class="security-summary-card__content"><small>@lang('Protection status')</small><strong>{{ $settings->exam_security_enabled ? __('Enabled') : __('Disabled') }}</strong><em>@lang('Content protection')</em></span>
                </div>
                <div class="security-summary-card">
                    <span class="security-summary-card__icon bg--warning"><i class="las la-exclamation-triangle"></i></span>
                    <span class="security-summary-card__content"><small>@lang('Counted violations')</small><strong>{{ number_format($totalViolations) }}</strong><em>@lang('Across all exam sessions')</em></span>
                </div>
                <div class="security-summary-card">
                    <span class="security-summary-card__icon bg--danger"><i class="las la-user-slash"></i></span>
                    <span class="security-summary-card__content"><small>@lang('Auto-suspended')</small><strong>{{ number_format($suspendedUsers) }}</strong><em>@lang('Accounts reaching threshold')</em></span>
                </div>
            </div>
        </div>

        <div class="col-lg-12">
            <div class="card">
                <div class="card-header d-flex flex-wrap gap-2 justify-content-between align-items-center">
                    <div>
                        <h5 class="card-title mb-1">@lang('Security activity')</h5>
                        <p class="text-muted small mb-0">{{ number_format($affectedUsers) }} @lang('accounts have recorded counted security events')</p>
                    </div>
                    <span class="badge badge--warning">@lang('Threshold'): {{ (int) ($settings->exam_security_violation_limit ?? 5) }}</span>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive--sm table-responsive">
                        <table class="table table--light style--two">
                            <thead>
                                <tr>
                                    <th>@lang('User')</th>
                                    <th>@lang('Exam')</th>
                                    <th>@lang('Event')</th>
                                    <th>@lang('Violations')</th>
                                    <th>@lang('Details')</th>
                                    <th>@lang('IP / Browser')</th>
                                    <th>@lang('Recorded')</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($events as $event)
                                    @php
                                        $isViolation = in_array($event->event, \App\Http\Controllers\Admin\ExamSecurityController::VIOLATION_EVENTS, true);
                                        $isAudit = in_array($event->event, \App\Http\Controllers\Admin\ExamSecurityController::AUDIT_EVENTS, true);
                                        $eventLabels = [
                                            'screen_capture' => __('Screen capture attempt'),
                                            'contextmenu' => __('Inspection / context-menu attempt'),
                                            'copy' => __('Copy attempt'),
                                            'cut' => __('Cut attempt'),
                                            'paste' => __('Paste attempt'),
                                            'print_attempt' => __('Print attempt'),
                                            'shortcut_attempt' => __('Shortcut blocked (audit)'),
                                            'devtools_suspected' => __('Developer tools suspected (audit)'),
                                            'visibility_hidden' => __('Visibility change ignored'),
                                            'window_blur' => __('Window focus change ignored'),
                                            'fullscreen_exit' => __('Fullscreen change ignored'),
                                            'dragstart' => __('Drag event ignored'),
                                        ];
                                        $eventDetails = [
                                            'screen_capture' => __('A screen-capture key was blocked.'),
                                            'contextmenu' => __('An inspection or context-menu action was blocked.'),
                                            'copy' => __('Copying protected exam content was blocked.'),
                                            'cut' => __('Cutting protected exam content was blocked.'),
                                            'paste' => __('Pasting into the protected exam was blocked.'),
                                            'print_attempt' => __('Printing protected exam content was blocked.'),
                                            'shortcut_attempt' => __('A shortcut was blocked and recorded for review only.'),
                                            'devtools_suspected' => __('A possible developer-tools opening was recorded for review only.'),
                                        ];
                                        $eventLabel = $eventLabels[$event->event] ?? ucwords(str_replace('_', ' ', $event->event));
                                        $detailText = $eventDetails[$event->event] ?? __('No content-protection violation was counted.');
                                        $metadata = json_decode((string) $event->metadata, true);
                                        if (is_array($metadata) && $metadata) {
                                            $metadataText = collect($metadata)->map(function ($value, $key) {
                                                $value = is_scalar($value) ? $value : json_encode($value, JSON_UNESCAPED_SLASHES);
                                                return ucwords(str_replace('_', ' ', $key)) . ': ' . $value;
                                            })->implode(' · ');
                                            $detailText .= ' ' . $metadataText;
                                        }
                                        $eventName = trim(($event->firstname ?? '') . ' ' . ($event->lastname ?? '')) ?: ($event->username ?? $event->email ?? 'Unknown user');
                                    @endphp
                                    <tr>
                                        <td>
                                            <span class="fw-bold">{{ $eventName }}</span><br>
                                            <a class="small" href="{{ route('admin.users.detail', $event->user_id) }}"><span>@</span>{{ $event->username ?? 'user' }}</a>
                                        </td>
                                        <td>{{ __($event->exam_title ?? 'Exam session') }}<br><span class="small text-muted">#{{ $event->attend_exam_id }}</span></td>
                                        <td>
                                            <span class="badge {{ $isViolation ? 'badge--danger' : ($isAudit ? 'badge--warning' : 'badge--dark') }}">{{ $eventLabel }}</span>
                                            <span class="security-event-detail">{{ \Illuminate\Support\Str::limit($detailText, 150) }}</span>
                                        </td>
                                        <td>
                                            <span class="fw-bold">{{ number_format((int) $event->violation_count) }}</span>
                                            @if ((int) $event->user_status === \App\Constants\Status::USER_BAN)
                                                <br><span class="badge badge--danger">@lang('Suspended')</span>
                                            @endif
                                        </td>
                                        <td><span class="small text-muted">{{ $isViolation ? __('Counted content event') : ($isAudit ? __('Audit only') : __('Ignored')) }}</span></td>
                                        <td>{{ $event->ip_address ?: '—' }}<br><span class="small text-muted">{{ \Illuminate\Support\Str::limit($event->user_agent ?: '—', 42) }}</span></td>
                                        <td>{{ showDateTime($event->created_at) }}<br><span class="small text-muted">{{ diffForHumans($event->created_at) }}</span></td>
                                    </tr>
                                @empty
                                    <tr><td colspan="100%" class="text-center text-muted">{{ __($emptyMessage) }}</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
                @if ($events->hasPages())
                    <div class="card-footer py-4">{{ paginateLinks($events) }}</div>
                @endif
            </div>
        </div>
    </div>
@endsection

@push('breadcrumb-plugins')
    <form method="GET" class="security-filter-toolbar">
        <input type="search" name="search" value="{{ request('search') }}" class="form-control" placeholder="@lang('Search user')">
        <select name="event" class="form-control">
            <option value="">@lang('All events')</option>
            @foreach ($eventOptions as $eventOption)
                <option value="{{ $eventOption }}" @selected(request('event') === $eventOption)>{{ ucwords(str_replace('_', ' ', $eventOption)) }}</option>
            @endforeach
        </select>
        <button class="btn btn--primary" type="submit"><i class="las la-search"></i> @lang('Filter')</button>
    </form>
@endpush

@push('style')
    <style>
        .exam-security-page .list-group-item:first-child { padding: 1.25rem; }
        .security-toggle input { position: absolute; opacity: 0; pointer-events: none; }
        .security-toggle label { display: inline-flex; align-items: center; gap: .75rem; cursor: pointer; }
        .security-toggle__track { display: inline-flex; align-items: center; width: 3.2rem; height: 1.75rem; padding: .2rem; border: 1px solid #dfe3ea; border-radius: 999px; background: #e9edf3; transition: .2s ease; }
        .security-toggle__track span { width: 1.2rem; height: 1.2rem; border-radius: 50%; background: #fff; box-shadow: 0 1px 3px rgb(7 18 81 / 20%); transition: .2s ease; }
        .security-toggle input:checked + label .security-toggle__track { background: #28c76f; border-color: #28c76f; }
        .security-toggle input:checked + label .security-toggle__track span { transform: translateX(1.45rem); }
        .security-toggle__copy { display: grid; gap: .15rem; line-height: 1.15; }
        .security-toggle__copy strong { color: #071251; font-size: .9rem; }
        .security-toggle__copy small { color: #868e96; font-size: .75rem; }
        .security-summary-grid { display: grid; gap: 1rem; }
        .security-summary-card { display: flex; align-items: center; gap: 1rem; min-height: 104px; padding: 1.15rem; background: #fff; border: 1px solid rgb(7 18 81 / 8%); border-radius: .5rem; box-shadow: 0 6px 18px rgb(7 18 81 / 4%); }
        .security-summary-card__icon { display: grid; flex: 0 0 3rem; width: 3rem; height: 3rem; place-items: center; border-radius: .65rem; font-size: 1.35rem; }
        .security-summary-card__content { display: grid; min-width: 0; gap: .2rem; }
        .security-summary-card__content small { color: #868e96; font-size: .8rem; }
        .security-summary-card__content strong { color: #071251; font-size: 1.25rem; line-height: 1.1; }
        .security-summary-card__content em { color: #9aa1b2; font-size: .72rem; font-style: normal; }
        .security-event-detail { display: block; margin-top: .35rem; color: #868e96; font-size: .78rem; line-height: 1.35; }
        .security-filter-toolbar { display: flex; flex-wrap: wrap; align-items: center; justify-content: flex-end; gap: .5rem; }
        .security-filter-toolbar .form-control { min-width: 11rem; height: 2.8rem; }
        .security-filter-toolbar input.form-control { width: 13rem; }
        .security-filter-toolbar select.form-control { width: 11rem; }
        @media (max-width: 767px) {
            .security-filter-toolbar, .security-filter-toolbar .form-control, .security-filter-toolbar input.form-control, .security-filter-toolbar select.form-control { width: 100%; }
            .security-toggle { width: 100%; margin-top: .5rem; }
        }
    </style>
@endpush
