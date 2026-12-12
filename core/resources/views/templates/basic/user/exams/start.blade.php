@extends('Template::layouts.frontend')

@section('content')
    @php
        $canViewOriginalSource = (bool) (auth()->user()?->can_view_original_source ?? false);
        $optionLetters = range('A', 'Z');
        $sessionAnswers = [];
        $sessionAnswerData = [];
        $availableQuestionCount = $availableQuestionCount ?? $questionCount;
        $securityUser = auth()->user();
        $securityUserName = trim(collect([$securityUser?->firstname, $securityUser?->lastname])->filter()->implode(' '));
        $securityIdentity = $securityUserName ?: ($securityUser?->username ?: ($securityUser?->email ?: 'Exam user'));
        $securityWatermarkValues = [
            'site_name' => gs('site_name'),
            'user_id' => $securityUser?->id,
            'username' => $securityUser?->username ?: $securityIdentity,
            'email' => $securityUser?->email,
            'session_id' => $attendExam->id,
            'exam_title' => __($attendExam->exam_settings['custom_title'] ?? $exam->title),
        ];
        $securityWatermarkLines = collect($securityWatermarkSettings['lines'] ?? [])
            ->map(fn ($line) => \App\Support\ExamWatermarkSettings::render($line, $securityWatermarkValues))
            ->filter()
            ->values();
        $securityWatermarkDensity = (int) ($securityWatermarkSettings['density'] ?? 4);
        $securityWatermarkOpacity = ((int) ($securityWatermarkSettings['opacity'] ?? 20)) / 100;
    @endphp
    <section class="exam-section exam-take-page exam-flow my-60 {{ ($isSimulation ?? false) ? 'is-simulation' : '' }} {{ ($preventBack ?? false) ? 'is-prevent-back' : '' }}">
        <div class="container">
            <form action="{{ route('user.exam.submit', $attendExam->id) }}" method="POST" id="examForm">
                @csrf
                <input type="hidden" name="exam_access_token" value="{{ $examAccessToken }}">
                <input type="hidden" name="exam_access_expires" value="{{ $examAccessTokenExpires }}">
                <header class="exam-flow-header">
                    <div class="exam-flow-heading">
                        <span class="exam-kicker">{{ __(!empty($attendExam->exam_settings['is_custom']) ? 'Custom Practice' : ($exam->category?->name ?? 'Exam')) }}</span>
                        <h2>{{ __($attendExam->exam_settings['custom_title'] ?? $exam->title) }}</h2>
                    </div>
                    <div class="exam-flow-tools">
                        <span class="badge badge--danger d-none" id="examOfflineBanner" role="status" style="font-size: .78rem; padding: 5px 10px;">
                            <i class="las la-wifi me-1" aria-hidden="true"></i><span id="examOfflineBannerText">@lang('Offline')</span>
                        </span>
                        <div class="exam-clock {{ $sessionRemaining === null ? 'd-none' : '' }}"><i class="las la-stopwatch"></i> <span class="exam-countdown-time__hrs">00</span>:<span class="exam-countdown-time__min">00</span>:<span class="exam-countdown-time__sec">00</span></div>
                        @if ($showLiveScore)
                            <span class="exam-live-score" id="liveScore"><strong>Score: {{ $liveScore['correct'] }}/{{ $liveScore['total_questions'] }}</strong><b>{{ number_format($liveScore['percentage'], 2) }}%</b><small data-live-progress>Attempted: {{ $liveScore['attempted'] }}/{{ $liveScore['total_questions'] }}</small></span>
                        @endif
                        <button type="button" class="btn btn--dark btn--sm exam-pause-toggle" id="examPauseToggle" aria-label="@lang('Pause exam')" title="@lang('Pause exam')" aria-pressed="false"><i class="las la-pause" aria-hidden="true"></i><span class="exam-pause-label">@lang('Pause exam')</span></button><button type="button" class="btn btn--dark btn--sm exam-fullscreen-toggle" id="examFullscreenToggle" data-enter-label="@lang('Full screen')" data-exit-label="@lang('Exit full screen')" aria-label="@lang('Enter full screen')" title="@lang('Full screen')" aria-pressed="false">
                            <i class="las la-expand" data-fullscreen-icon aria-hidden="true"></i>
                            <span class="exam-fullscreen-label" data-fullscreen-label>@lang('Full screen')</span>
                        </button>
                        <span class="question-verify-badge {{ !empty($question->verified_at) ? 'is-verified' : 'is-unverified' }}" id="examVerifyBadge" data-exam-verify-badge>@if (!empty($question->verified_at))<i class="las la-check-circle" aria-hidden="true"></i> @lang('Verified')@else<i class="las la-exclamation-circle" aria-hidden="true"></i> @lang('Unverified')@endif</span>
                    </div>
                </header>

                @if (($securityWatermarkSettings['enabled'] ?? true) && $securityWatermarkLines->isNotEmpty())
                    <div class="exam-security-watermark" id="examSecurityWatermark" aria-hidden="true" style="--watermark-columns: {{ $securityWatermarkLines->count() }}; --watermark-opacity: {{ $securityWatermarkOpacity }};">
                        @for ($watermarkRow = 0; $watermarkRow < $securityWatermarkDensity; $watermarkRow++)
                            @foreach ($securityWatermarkLines as $watermarkLine)
                                <span>{{ $watermarkLine }}</span>
                            @endforeach
                        @endfor
                    </div>
                @endif

                <div class="exam-flow-layout">
                    <main class="exam-flow-main">
                        <div id="examQuestionContainer">
                            @include('Template::user.exams.partials.question', ['question' => $question, 'questionIndex' => $sessionIndex, 'savedAnswer' => $savedAnswer, 'savedDragData' => $savedDragData, 'revealed' => in_array($sessionIndex, $sessionRevealed), 'dragFeedback' => $dragFeedback, 'verifyUrl' => route('user.exam.question.verify', $attendExam->id, false), 'unverifyUrl' => route('user.exam.question.unverify', $attendExam->id, false)])
                        </div>

                        <div class="exam-flow-footer"><button type="button" class="btn btn--dark {{ ($preventBack ?? false) ? 'd-none' : '' }}" id="previousQuestion" @if ($preventBack ?? false) hidden aria-hidden="true" tabindex="-1" @endif><i class="las la-arrow-left" aria-hidden="true"></i><span>@lang('Previous')</span></button>@if ($canViewOriginalSource)<button type="button" class="btn btn--sm exam-source-toggle exam-source-icon-btn d-none" id="footerSourceAction" title="@lang('Original Source')" aria-label="@lang('Original Source')"><i class="las la-file-image" aria-hidden="true"></i></button>@endif<div class="exam-flow-center-actions">@if ($showAnswers)<button type="button" class="btn btn--sm btn-outline--info" id="showAnswer"><i class="las la-lightbulb" aria-hidden="true"></i><span>@lang('Show Answer')</span></button>@endif<button type="button" class="btn btn--sm btn-outline--warning" id="markReview"><i class="las la-flag"></i><span>@lang('Mark for Review')</span></button>@if ($canViewOriginalSource)<button type="button" class="btn btn--sm btn-outline--success d-none" id="footerVerifyAction"><i class="las la-check-circle" aria-hidden="true"></i><span>@lang('Mark as Verified')</span></button>@endif</div><div class="exam-flow-navigation"><button type="button" class="btn btn--base {{ $sessionIndex >= $questionCount - 1 ? 'd-none' : '' }}" id="nextQuestion" @if ($sessionIndex >= $questionCount - 1) hidden @endif>@lang('Next')</button><button type="submit" class="btn btn--base {{ $sessionIndex >= $questionCount - 1 ? '' : 'd-none' }}" id="submitExam" @if ($sessionIndex < $questionCount - 1) hidden @endif>@lang('Submit Exam')</button></div></div>
                    </main>
                    <aside class="exam-flow-sidebar" id="examQuestionSidebar"><div class="exam-question-nav"><div class="exam-question-nav-title">@lang('Questions')</div><div class="exam-question-nav-grid">@for ($key = 0; $key < $availableQuestionCount; $key++)@if ($key < $questionCount)<button type="button" class="question-nav-item {{ $key === $sessionIndex ? 'is-current' : '' }} {{ in_array($key, $sessionIncorrect, true) ? 'is-incorrect' : '' }} {{ in_array($key, $sessionUnverified ?? [], true) ? 'is-unverified' : '' }}" data-go-to="{{ $key }}" @if (in_array($key, $sessionUnverified ?? [], true)) title="@lang('Unverified question')" aria-label="@lang('Question :number, unverified', ['number' => $key + 1])" @endif>{{ $key + 1 }}</button>@else<button type="button" class="question-nav-item is-locked" disabled aria-label="@lang('Question :number is locked', ['number' => $key + 1])"><i class="las la-lock" aria-hidden="true"></i><span>{{ $key + 1 }}</span></button>@endif @endfor</div>@unless ($isSimulation ?? false)<div class="exam-nav-legend"><span class="legend-item"><span class="legend-chip">1</span> @lang('Not attempted')</span><span class="legend-item"><span class="legend-chip is-answered">1</span> @lang('Answered')</span><span class="legend-item"><span class="legend-chip is-review">1</span> @lang('Review')</span><span class="legend-item"><span class="legend-chip is-incorrect">1</span> @lang('Incorrect')</span><span class="legend-item"><span class="legend-chip"><span class="legend-badge is-unverified"></span>1</span> @lang('Unverified')</span><span class="legend-item"><span class="legend-chip"><i class="las la-lock" aria-hidden="true"></i></span> @lang('Locked')</span></div>@endunless</div></aside>
                </div>
                <div class="exam-mobile-toolbar" id="examMobileToolbar">
                    <div class="exam-mobile-toolbar-top">
                        <div class="exam-mobile-status-slot" id="examMobileStatusSlot"></div>
                        <button type="button" class="btn btn--dark exam-mobile-nav-toggle" id="mobileQuestionNavToggle" aria-expanded="false" aria-controls="mobileQuestionNavDrawer">
                            <i class="las la-list-ul" aria-hidden="true"></i><span>@lang('Questions')</span>
                        </button>
                    </div>
                    <div class="exam-mobile-question-drawer" id="mobileQuestionNavDrawer" hidden></div>
                    <div class="exam-mobile-actions-slot" id="examMobileActionsSlot"></div>
                </div>
                <div class="exam-pause-overlay" id="examPauseDialog" hidden aria-hidden="true">
                    <section class="exam-pause-card" role="dialog" aria-modal="true" aria-labelledby="examPauseTitle">
                        <span class="exam-pause-icon" aria-hidden="true"><i class="las la-pause"></i></span>
                        <h2 id="examPauseTitle">@lang('Exam paused')</h2>
                        <p>@lang('The timer is paused. Resume when you are ready.')</p>
                        <button type="button" class="btn btn--base exam-resume-button" id="resumeExam">@lang('Resume exam')</button>
                    </section>
                </div>
                <div class="exam-action-loader" id="examActionLoader" hidden aria-hidden="true">
                    <div class="exam-action-loader__backdrop"></div>
                    <div class="exam-action-loader__card" role="status" aria-live="polite">
                        <span class="exam-action-loader__spinner" aria-hidden="true"><i></i></span>
                        <span class="exam-action-loader__copy"><strong id="examActionLoaderTitle">@lang('Working on it')</strong><span id="examActionLoaderDetail">@lang('Please wait while this finishes.')</span></span>
                        <span class="exam-action-loader__dots" aria-hidden="true"><i></i><i></i><i></i></span>
                    </div>
                </div>
                <div class="exam-security-overlay" id="examSecurityOverlay" hidden aria-hidden="true">
                    <div class="exam-security-overlay__backdrop"></div>
                    <section class="exam-security-overlay__card" role="alertdialog" aria-modal="true" aria-labelledby="examSecurityTitle" aria-describedby="examSecurityText">
                        <span class="exam-security-overlay__icon" aria-hidden="true"><i class="las la-shield-alt"></i></span>
                        <h2 id="examSecurityTitle">@lang('Exam screen protected')</h2>
                        <p id="examSecurityText">@lang('Copying, printing, screen capture, and leaving the exam window are restricted. Your exam has been paused.')</p>
                        <button type="button" class="btn btn--base" id="resumeFromSecurityOverlay">@lang('Return to exam')</button>
                    </section>
                </div>
                <div class="exam-submit-confirmation" id="examSubmitConfirmation" hidden aria-hidden="true">
                    <div class="exam-submit-confirmation__backdrop" data-submit-confirmation-cancel></div>
                    <section class="exam-submit-confirmation__card" role="dialog" aria-modal="true" aria-labelledby="examSubmitConfirmationTitle" aria-describedby="examSubmitConfirmationText">
                        <span class="exam-submit-confirmation__icon" aria-hidden="true"><i class="las la-check-circle"></i></span>
                        <h2 id="examSubmitConfirmationTitle">@lang('Submit exam?')</h2>
                        <p id="examSubmitConfirmationText">@lang('Are you sure you want to submit this exam?')</p>
                        <div class="exam-submit-confirmation__actions">
                            <button type="button" class="btn btn--dark" data-submit-confirmation-cancel>@lang('Cancel')</button>
                            <button type="button" class="btn btn--base" id="confirmSubmitExam">@lang('Submit exam')</button>
                        </div>
                    </section>
                </div>
            </form>
            <div class="source-modal" id="sourceModal" hidden>
                <div class="source-modal__box" data-source-modal-box>
                    <section class="exam-image-viewer exam-source-viewer" data-exam-image-viewer data-zoom="1" aria-label="@lang('Original source image')">
                        <div class="exam-image-toolbar" data-source-modal-drag>
                            <strong class="exam-image-title">@lang('Original Source')</strong>
                            <div class="exam-image-controls">
                                <button type="button" class="btn btn--dark btn--sm" data-zoom-action="out" aria-label="@lang('Zoom out')" title="@lang('Zoom out')">−</button>
                                <span class="exam-image-zoom-level" data-zoom-level aria-live="polite">100%</span>
                                <button type="button" class="btn btn--dark btn--sm" data-zoom-action="in" aria-label="@lang('Zoom in')" title="@lang('Zoom in')">+</button>
                                <button type="button" class="btn btn--dark btn--sm" data-zoom-action="reset">@lang('Reset')</button>
                                <button type="button" class="btn btn--dark btn--sm source-modal__close" data-source-modal-close aria-label="@lang('Close')"><i class="las la-times" aria-hidden="true"></i></button>
                            </div>
                        </div>
                        <div class="exam-exhibit exam-image-frame" data-image-state="loading" aria-busy="true">
                            <div class="exam-image-loader" data-image-loader role="status" aria-live="polite">
                                <span class="exam-image-loader__spinner" aria-hidden="true"></span>
                                <span data-image-loader-label>@lang('Loading original source')</span>
                            </div>
                            <img src="" alt="@lang('Original source')" data-zoom-image>
                        </div>
                    </section>
                    <button type="button" class="source-modal__resize" data-source-modal-resize title="@lang('Resize')" aria-label="@lang('Resize')"></button>
                </div>
            </div>
        </div>
    </section>
@endsection



@push('style')
    <style>
        .question-original-order {
            font-size: 0.78rem;
            font-weight: 600;
            letter-spacing: 0.02em;
            color: hsl(var(--white) / 0.55);
        }
        .question-verify-badge {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            font-size: 0.72rem;
            font-weight: 700;
            letter-spacing: 0.03em;
            text-transform: uppercase;
            padding: 2px 8px;
            border-radius: 999px;
            border: 1px solid hsl(var(--white) / 0.16);
        }
        .question-verify-badge.is-verified {
            color: hsl(142 70% 55%);
            border-color: hsl(142 70% 45% / 0.5);
            background: hsl(142 70% 45% / 0.12);
        }
        .question-verify-badge.is-unverified {
            color: hsl(38 92% 60%);
            border-color: hsl(38 92% 50% / 0.45);
            background: hsl(38 92% 50% / 0.1);
        }

        /* Current bubble must be unmistakable on the board. */
        .question-nav-item.is-current {
            background: hsl(var(--base)) !important;
            border-color: hsl(var(--white)) !important;
            box-shadow: 0 0 0 2px hsl(var(--section-bg)), 0 0 0 4px hsl(var(--base));
            color: hsl(var(--black)) !important;
            font-weight: 800;
            transform: scale(1.08);
            z-index: 1;
        }
        .question-nav-item.is-unverified {
            position: relative;
        }
        .question-nav-item.is-unverified::after {
            content: '';
            position: absolute;
            top: -7px;
            right: -7px;
            width: 16px;
            height: 16px;
            border-radius: 50%;
            background-color: hsl(0 72% 51%);
            background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='white' stroke-width='4.2' stroke-linecap='round'%3E%3Cpath d='M6 6l12 12M18 6L6 18'/%3E%3C/svg%3E");
            background-size: 9px 9px;
            background-position: center;
            background-repeat: no-repeat;
            border: 2px solid hsl(var(--section-bg));
            box-shadow: 0 1px 4px hsl(0 0% 0% / 0.45);
            z-index: 2;
        }
        /* Simulation board is deliberately neutral: answered bubbles use a
           plain filled style so nothing reveals correct or incorrect. */
        .is-simulation .question-nav-item.is-answered {
            background: hsl(220 18% 62% / 0.22);
            border-color: hsl(220 18% 62%);
            color: hsl(220 25% 82%);
        }
        .is-simulation .question-nav-item.is-incorrect {
            background: hsl(220 18% 62% / 0.22);
            border-color: hsl(220 18% 62%);
            color: hsl(220 25% 82%);
        }
        /* Review marking reveals nothing about correctness, so it stays
           amber in simulation and wins over the neutral answered style. */
        .is-simulation .question-nav-item.is-review {
            background: hsl(var(--warning) / 0.18);
            border-color: hsl(var(--warning));
            color: hsl(var(--warning));
        }
        /* No Previous button and no empty slot: the remaining actions
           stretch to the left edge and Next stays at the right edge. */
        .is-prevent-back #previousQuestion {
            display: none !important;
        }
        @media (min-width: 992px) {
            .is-prevent-back .exam-flow-footer {
                grid-template-columns: auto 1fr auto;
            }
            .is-prevent-back .exam-flow-navigation {
                grid-column: 3;
                justify-self: end;
            }
        }
        .exam-nav-legend {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 9px 10px;
            align-items: center;
        }
        .legend-item {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            white-space: nowrap;
        }
        .legend-chip {
            position: relative;
            width: 20px;
            height: 20px;
            border-radius: 5px;
            background: hsl(var(--body-bg));
            border: 1px solid hsl(var(--border-color));
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 0.62rem;
            color: hsl(var(--text-color) / 0.55);
        }
        .legend-chip.is-answered {
            background: hsl(var(--success) / 0.15);
            border-color: hsl(var(--success));
            color: hsl(var(--success));
        }
        .legend-chip.is-review {
            background: hsl(var(--warning) / 0.15);
            border-color: hsl(var(--warning));
            color: hsl(var(--warning));
        }
        .legend-chip.is-incorrect {
            background: hsl(var(--danger) / 0.15);
            border-color: hsl(var(--danger));
            color: hsl(var(--danger));
        }
        .legend-chip .legend-badge.is-unverified {
            background-color: hsl(0 72% 51%);
            background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='white' stroke-width='4.2' stroke-linecap='round'%3E%3Cpath d='M6 6l12 12M18 6L6 18'/%3E%3C/svg%3E");
        }
        .legend-chip .legend-badge {
            position: absolute;
            top: -6px;
            right: -6px;
            width: 13px;
            height: 13px;
            border-radius: 50%;
            background-color: hsl(199 89% 48%);
            background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='white' stroke-width='4.2' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='M4 12.8l5.4 5.4L20 6.8'/%3E%3C/svg%3E");
            background-size: 7px 7px;
            background-position: center;
            background-repeat: no-repeat;
            border: 2px solid hsl(var(--section-bg));
        }
        .exam-clock.is-sync-hold {
            opacity: 0.55;
        }
        .exam-verify-row {
            margin-top: 8px;
            display: flex;
            align-items: center;
            gap: 8px;
            flex-wrap: wrap;
        }
        .exam-verify-meta {
            font-size: 0.78rem;
            color: hsl(var(--white) / 0.6);
        }
        .exam-source-icon-btn {
            width: 34px;
            height: 34px;
            padding: 0;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 1.05rem;
            line-height: 1;
        }
        .source-modal {
            position: fixed;
            inset: 0;
            z-index: 2100;
            pointer-events: none;
        }
        .source-modal[hidden] {
            display: none;
        }
        .source-modal__box {
            pointer-events: auto;
            position: absolute;
            left: 50%;
            top: 50%;
            transform: translate(-50%, -50%);
            width: auto;
            min-width: min(280px, 92vw);
            max-width: 92vw;
            max-height: 88dvh;
            display: flex;
            flex-direction: column;
            border-radius: 12px;
            border: 1px solid hsl(var(--white) / 0.16);
            background: hsl(var(--black, 0 0% 6%) / 0.97);
            box-shadow: 0 24px 60px hsl(0 0% 0% / 0.55);
            overflow: hidden;
        }
        .source-modal__box.is-dragged {
            transform: none;
        }
        .source-modal__head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            padding: 10px 12px;
            border-bottom: 1px solid hsl(var(--white) / 0.12);
            cursor: move;
            touch-action: none;
            user-select: none;
        }
        .source-modal__title {
            font-size: 0.9rem;
            color: hsl(var(--base));
            text-transform: uppercase;
            letter-spacing: 0.04em;
        }
        .source-modal .exam-image-frame {
            max-height: calc(88dvh - 92px);
            overflow: auto;
        }
        .source-modal .exam-image-toolbar {
            cursor: move;
            touch-action: none;
            user-select: none;
        }
        .exam-flow-footer > #previousQuestion {
            justify-self: start;
        }
        @media (min-width: 992px) {
            .exam-flow-footer {
                grid-template-columns: auto auto 1fr auto;
            }
            .exam-flow-footer .exam-flow-center-actions {
                justify-content: flex-start;
            }
        }
        .exam-flow-footer .exam-source-icon-btn {
            width: 44px;
        }
        @media (max-width: 991px) {
            .exam-mobile-actions-slot #footerSourceAction {
                grid-column: 1 / -1;
                grid-row: 3;
                justify-self: start;
            }
        }
        .exam-flow-footer .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            height: 44px;
            padding-top: 0;
            padding-bottom: 0;
        }
        .exam-flow-footer .exam-flow-center-actions,
        .exam-flow-footer .exam-flow-navigation {
            align-items: center;
        }
        .exam-verify-row:empty {
            display: none;
        }
        .source-modal__box.is-resized {
            max-width: 96vw;
            max-height: 92dvh;
        }
        .source-modal__box.is-resized .exam-image-viewer {
            display: flex;
            flex-direction: column;
            flex: 1 1 auto;
            min-height: 0;
        }
        .source-modal__box.is-resized .exam-image-frame {
            flex: 1 1 auto;
            min-height: 0;
            max-height: none;
        }
        .source-modal__resize {
            position: absolute;
            right: 1px;
            bottom: 1px;
            width: 20px;
            height: 20px;
            padding: 0;
            border: 0;
            background: repeating-linear-gradient(135deg, hsl(var(--white) / 0.38) 0, hsl(var(--white) / 0.38) 1.5px, transparent 1.5px, transparent 6.5px);
            clip-path: polygon(100% 0, 100% 100%, 0 100%);
            cursor: nwse-resize;
            touch-action: none;
            z-index: 5;
            opacity: 0.75;
        }
        .source-modal__resize:hover {
            opacity: 1;
        }
        .source-modal .exam-image-loader {
            background: hsl(0 0% 100% / 0.97);
            color: #000;
        }
        .source-modal .exam-image-loader__spinner {
            border-color: rgb(0 0 0 / 0.18);
            border-top-color: #000;
        }
        .source-modal .exam-image-loader.is-error {
            color: #b00020;
        }
        .source-modal .exam-image-loader.is-error .exam-image-loader__spinner {
            border-color: rgb(176 0 32 / 0.35);
            border-top-color: #b00020;
        }
        .source-modal .exam-image-frame[data-image-state="loading"] img,
        .source-modal .exam-image-frame[data-image-state="error"] img {
            visibility: hidden;
        }
    </style>
@endpush

@push('script')
        <script>
            (function(){
                'use strict';
                const form=document.getElementById('examForm');
                const container=document.getElementById('examQuestionContainer');
                const flowHeader=document.querySelector('.exam-flow-header');
                const flowLayout=document.querySelector('.exam-flow-layout');
                const flowMain=document.querySelector('.exam-flow-main');
                const flowTools=document.querySelector('.exam-flow-tools');
                const examSurface=document.querySelector('.exam-take-page');
                const fullscreenToggle=document.getElementById('examFullscreenToggle');
                const pauseButton=document.getElementById('examPauseToggle');
                const pauseDialog=document.getElementById('examPauseDialog');
                const resumeButton=document.getElementById('resumeExam');
                const actionLoader=document.getElementById('examActionLoader');
                const actionLoaderTitle=document.getElementById('examActionLoaderTitle');
                const actionLoaderDetail=document.getElementById('examActionLoaderDetail');
                const securityOverlay=document.getElementById('examSecurityOverlay');
                const securityOverlayText=document.getElementById('examSecurityText');
                const resumeFromSecurityOverlay=document.getElementById('resumeFromSecurityOverlay');
                const submitConfirmation=document.getElementById('examSubmitConfirmation');
                const confirmSubmitButton=document.getElementById('confirmSubmitExam');
                const flowFooter=document.querySelector('.exam-flow-footer');
                const flowSidebar=document.getElementById('examQuestionSidebar');
                const mobileToolbar=document.getElementById('examMobileToolbar');
                const mobileStatusSlot=document.getElementById('examMobileStatusSlot');
                const mobileActionsSlot=document.getElementById('examMobileActionsSlot');
                const mobileQuestionNavDrawer=document.getElementById('mobileQuestionNavDrawer');
                const mobileQuestionNavToggle=document.getElementById('mobileQuestionNavToggle');
                const mobileLayoutQuery=window.matchMedia('(max-width: 767px)');
                function showActionLoader(title,detail='@lang('Please wait while this finishes.')'){
                    if(!actionLoader)return;
                    if(actionLoaderTitle)actionLoaderTitle.textContent=title;
                    if(actionLoaderDetail)actionLoaderDetail.textContent=detail;
                    actionLoader.hidden=false;
                    actionLoader.setAttribute('aria-hidden','false');
                    requestAnimationFrame(()=>{if(actionLoader.getAttribute('aria-hidden')==='false')actionLoader.classList.add('is-visible')});
                }
                function hideActionLoader(){
                    if(!actionLoader)return;
                    actionLoader.classList.remove('is-visible');
                    actionLoader.setAttribute('aria-hidden','true');
                    actionLoader.hidden=true;
                }
                function showSubmitConfirmation(){
                    if(!submitConfirmation||submitting||submittedByTimer)return;
                    submitConfirmation.hidden=false;
                    submitConfirmation.setAttribute('aria-hidden','false');
                    requestAnimationFrame(()=>submitConfirmation.classList.add('is-visible'));
                    window.setTimeout(()=>confirmSubmitButton?.focus(),0);
                }
                function hideSubmitConfirmation(){
                    if(!submitConfirmation)return;
                    submitConfirmation.classList.remove('is-visible');
                    submitConfirmation.setAttribute('aria-hidden','true');
                    submitConfirmation.hidden=true;
                }
                let fallbackFullscreen=false;
                const nativeFullscreenElement=()=>document.fullscreenElement||document.webkitFullscreenElement||document.msFullscreenElement||null;
                const isExamFullscreen=()=>fallbackFullscreen||nativeFullscreenElement()===examSurface;
                const examToastWrapperClasses=['iziToast-wrapper-topRight','iziToast-wrapper-topCenter'];
                const syncExamToastWrappers=()=>{
                    if(!examSurface)return;
                    const inFullscreen=isExamFullscreen();
                    document.querySelectorAll('.iziToast-wrapper').forEach(wrapper=>{
                        if(inFullscreen){if(wrapper.parentElement!==examSurface)examSurface.appendChild(wrapper)}
                        else if(wrapper.parentElement&&wrapper.parentElement!==document.body)document.body.appendChild(wrapper);
                    });
                    if(!inFullscreen)return;
                    examToastWrapperClasses.forEach(positionClass=>{
                        if(document.querySelector('.iziToast-wrapper.'+positionClass))return;
                        const wrapper=document.createElement('div');
                        wrapper.classList.add('iziToast-wrapper',positionClass);
                        examSurface.appendChild(wrapper);
                    });
                };
                const requestExamFullscreen=()=>{
                    const target=examSurface||document.documentElement;
                    const request=target?.requestFullscreen||target?.webkitRequestFullscreen||target?.msRequestFullscreen;
                    if(!request)throw new Error('Fullscreen is not available in this browser.');
                    try{return request.call(target,{navigationUI:'hide'})}
                    catch(error){return request.call(target)}
                };
                const exitExamFullscreen=()=>{
                    const exit=document.exitFullscreen||document.webkitExitFullscreen||document.msExitFullscreen;
                    if(!exit)throw new Error('Fullscreen is not available in this browser.');
                    return exit.call(document);
                };
                const enterFallbackFullscreen=()=>{
                    fallbackFullscreen=true;
                    examSurface?.classList.add('is-exam-fullscreen-fallback');
                    document.documentElement.classList.add('has-exam-fullscreen-fallback');
                    document.body.classList.add('has-exam-fullscreen-fallback');
                    hasEnteredFullscreen=true;
                    syncExamToastWrappers();
                    syncFullscreenToggle();
                };
                const leaveFallbackFullscreen=()=>{
                    fallbackFullscreen=false;
                    examSurface?.classList.remove('is-exam-fullscreen-fallback');
                    document.documentElement.classList.remove('has-exam-fullscreen-fallback');
                    document.body.classList.remove('has-exam-fullscreen-fallback');
                    hasEnteredFullscreen=false;
                    syncExamToastWrappers();
                    syncFullscreenToggle();
                };
                function syncFullscreenToggle(){
                    if(!fullscreenToggle)return;
                    const isFullscreen=isExamFullscreen();
                    const label=isFullscreen?fullscreenToggle.dataset.exitLabel:fullscreenToggle.dataset.enterLabel;
                    const labelNode=fullscreenToggle.querySelector('[data-fullscreen-label]');
                    const icon=fullscreenToggle.querySelector('[data-fullscreen-icon]');
                    if(labelNode)labelNode.textContent=label;
                    if(icon){icon.classList.toggle('la-expand',!isFullscreen);icon.classList.toggle('la-compress',isFullscreen)}
                    fullscreenToggle.setAttribute('aria-label',label);
                    fullscreenToggle.setAttribute('title',label);
                    fullscreenToggle.setAttribute('aria-pressed',String(isFullscreen));
                }
                fullscreenToggle?.addEventListener('click',async()=>{
                    const isFullscreen=isExamFullscreen();
                    showActionLoader(isFullscreen?'@lang('Leaving full screen')':'@lang('Opening full screen')','@lang('Updating your exam view.')');
                    try{
                        if(isFullscreen){
                            if(fallbackFullscreen)leaveFallbackFullscreen();
                            else await exitExamFullscreen();
                        }else{
                            try{await requestExamFullscreen()}
                            catch(error){enterFallbackFullscreen()}
                        }
                    }catch(error){notify('error','@lang('Unable to change fullscreen mode right now. Please try again.')')}
                    finally{hideActionLoader()}
                });
                const handleFullscreenChange=()=>{
                    syncExamToastWrappers();
                    syncFullscreenToggle();
                    const isFullscreen=isExamFullscreen();
                    if(isFullscreen){
                        hasEnteredFullscreen=true;
                        return;
                    }
                    if(examSecurityEnabled&&hasEnteredFullscreen&&!submitting&&!submittedByTimer){
                        setPaused(true,false);
                        showSecurityOverlay('fullscreen_exit',{},false,false);
                        persistSession();
                    }
                };
                document.addEventListener('fullscreenchange',handleFullscreenChange);
                document.addEventListener('webkitfullscreenchange',handleFullscreenChange);
                syncFullscreenToggle();
                function arrangeMobileExam(){
                    if(mobileLayoutQuery.matches){
                        mobileStatusSlot?.append(flowTools);
                        mobileActionsSlot?.append(flowFooter);
                        mobileQuestionNavDrawer?.append(flowSidebar);
                    }else{
                        flowHeader?.append(flowTools);
                        flowMain?.append(flowFooter);
                        flowLayout?.append(flowSidebar);
                        if(mobileQuestionNavDrawer)mobileQuestionNavDrawer.hidden=true;
                        mobileQuestionNavToggle?.setAttribute('aria-expanded','false');
                    }
                }
                arrangeMobileExam();
                mobileLayoutQuery.addEventListener?.('change',arrangeMobileExam);
                const nav=[...document.querySelectorAll('.question-nav-item:not(.is-locked)')];
                const prev=document.getElementById('previousQuestion');
                const next=document.getElementById('nextQuestion');
                const submit=document.getElementById('submitExam');
                const review=document.getElementById('markReview');
                const showAnswer=document.getElementById('showAnswer');
                const scoreBox=document.getElementById('liveScore');
                // The enabled navigation items are the authoritative flow. Locked
                // questions must never affect the last-question decision.
                const totalQuestions=nav.length||Number(@json($questionCount));
                const isSimulation=Boolean(@json($isSimulation ?? false));
                const preventBack=Boolean(@json($preventBack ?? false));
                const questionUrl='{{ route('user.exam.question', ['id' => $attendExam->id, 'index' => '__INDEX__'], false) }}';
                const answerUrl='{{ route('user.exam.answer.reveal', ['id' => $attendExam->id, 'index' => '__INDEX__'], false) }}';
                const checkUrl='{{ route('user.exam.answer.check', ['id' => $attendExam->id, 'index' => '__INDEX__'], false) }}';
                const dragConfirmUrl='{{ route('user.exam.drag-drop.confirm', ['id' => $attendExam->id, 'index' => '__INDEX__'], false) }}';
                const saveUrl='{{ route('user.exam.session.save', $attendExam->id, false) }}';
                const securityEventUrl='{{ route('user.exam.security.event', $attendExam->id, false) }}';
                let csrfToken=document.querySelector('meta[name="csrf-token"]')?.content||'{{ csrf_token() }}';
                let examAccessToken=@json($examAccessToken);
                let examAccessExpires=@json($examAccessTokenExpires);
                const examSecurityEnabled=Boolean(@json($examSecurityEnabled));
                const examAccessHeaders=(extra={})=>({'X-Exam-Access':examAccessToken,'X-Exam-Access-Expires':String(examAccessExpires),...extra});
                let current=Number(@json($sessionIndex))||0;
                let reviewed=new Set((@json($sessionFlagged)||[]).map(Number));
                let revealed=new Set((@json($sessionRevealed)||[]).map(Number));
                let attemptedIndexes=new Set((@json($sessionAttempted)||[]).map(Number));
                let committed=new Set((@json($sessionCommitted)||[]).map(Number));
                let incorrectIndexes=new Set(isSimulation?[]:(@json($sessionIncorrect)||[]).map(Number));
                const recheckable=new Set((@json($sessionIncorrect)||[]).map(Number));
                const recheckSeq=new Map();
                let answeredIndexes=new Set((@json($answeredIndexes)||[]).map(Number));
                let secondsRemaining=@json($sessionRemaining);
                let timerPaused=Boolean(@json($sessionPaused))||document.hidden,loading=false,submitting=false,submittedByTimer=false;
                let sessionSaveRequest=null,sessionSaveLatest=null,dragConfirmationPending=false,hasEnteredFullscreen=false,securityOverlayOpen=false,securityNoticeTimer=null,lastScreenCaptureShortcutAt=0;
                const securityEventCooldowns=new Map();
                function logSecurityEvent(event,metadata={}){
                    if(!examSecurityEnabled)return;
                    const now=Date.now(),last=securityEventCooldowns.get(event)||0;
                    if(now-last<1500||!securityEventUrl)return;
                    securityEventCooldowns.set(event,now);
                    fetch(securityEventUrl,{method:'POST',keepalive:true,headers:examAccessHeaders({'Content-Type':'application/json','Accept':'application/json','X-CSRF-TOKEN':csrfToken,'X-Requested-With':'XMLHttpRequest'}),body:JSON.stringify({event,metadata})}).then(async r=>{const d=await r.json().catch(()=>({}));if(d?.suspended||d?.account_suspended||(r.status===403&&d?.redirect_url)){notify('error',d?.message||'@lang('Your account has been suspended due to exam security violations.')');window.setTimeout(()=>{window.location.href=d?.redirect_url||'{{ route('user.authorization') }}'},900)}}).catch(()=>null);
                }
                function showSecurityOverlay(event,metadata={},temporary=false,shouldLog=true){
                    if(!examSecurityEnabled||!securityOverlay)return;
                    if(securityNoticeTimer)window.clearTimeout(securityNoticeTimer);
                    securityOverlayOpen=true;
                    const securityMessages={
                        screen_capture:'Screen capture is restricted to protect exam content.',
                        copy:'Copying exam content is restricted.',
                        cut:'Cutting exam content is restricted.',
                        paste:'Pasting into the exam is restricted.',
                        contextmenu:'Inspection and context-menu actions are restricted.',
                        print_attempt:'Printing exam content is restricted.',
                        shortcut_attempt:'This shortcut was blocked while protecting exam content.',
                        devtools_suspected:'Developer tools were detected. Please keep the exam content protected.',
                        visibility_hidden:'Your exam is paused because the exam tab is no longer active. Return to continue.',
                        window_blur:'Your exam is paused while the exam window is not active. Return to continue.',
                        fullscreen_exit:'Your exam is paused because full-screen mode was exited.'
                    };
                    if(securityOverlayText)securityOverlayText.textContent=securityMessages[event]||'This exam content is protected.';
                    securityOverlay.hidden=false;
                    securityOverlay.setAttribute('aria-hidden','false');
                    requestAnimationFrame(()=>securityOverlay.classList.add('is-visible'));
                    if(shouldLog)logSecurityEvent(event,metadata);
                    if(temporary)securityNoticeTimer=window.setTimeout(hideSecurityOverlay,2600);
                }
                function hideSecurityOverlay(){
                    if(!securityOverlay)return;
                    securityOverlayOpen=false;
                    securityOverlay.classList.remove('is-visible');
                    securityOverlay.setAttribute('aria-hidden','true');
                    securityOverlay.hidden=true;
                }
                function isScreenCaptureKey(event){
                    const key=String(event?.key||'').toLowerCase();
                    return event?.code==='PrintScreen'||['printscreen','snapshot','prtsc'].includes(key);
                }
                function isWindowsScreenCaptureShortcut(event){
                    const key=String(event?.key||'').toLowerCase();
                    const osModifier=Boolean(event?.metaKey||event?.getModifierState?.('OS')||event?.getModifierState?.('Win'));
                    return osModifier&&event?.shiftKey&&key==='s';
                }
                const step=()=>container?.querySelector('.exam-step');
                function hasAnswer(node=step()){
                    if(!node)return false;
                    const choice=[...node.querySelectorAll('.answer-input')].some(input=>input.checked);
                    const drag=node.querySelector('.drag-answer-data');
                    try{return choice||Boolean(drag&&Object.keys(JSON.parse(drag.value||'{}')).length)}catch(e){return choice}
                }
                function requiredActionComplete(node=step()){
                    if(!node)return false;
                    const inputs=[...node.querySelectorAll('.answer-input')];
                    if(inputs.length){
                        const selected=inputs.filter(input=>input.checked).length;
                        return inputs.some(input=>input.type==='checkbox')
                            ? selected===Math.max(1,Number(node.dataset.requiredSelections)||2)
                            : selected===1;
                    }
                    const drag=node.querySelector('.drag-question');
                    if(drag){
                        const targets=drag.querySelectorAll('.drag-target').length;
                        try{return targets>0&&Object.keys(JSON.parse(drag.querySelector('.drag-answer-data')?.value||'{}')).length===targets&&committed.has(current)}catch(e){return false}
                    }
                    return false;
                }
                function currentPayload(){
                    const node=step(),inputs=[...(node?.querySelectorAll('.answer-input')||[])],checked=inputs.filter(input=>input.checked).map(input=>Number(input.value)),drag=node?.querySelector('.drag-answer-data');
                    let answer=checked.length?(inputs.some(input=>input.type==='checkbox')?checked:checked[0]):null,answerData=null;
                    if(drag){try{const parsed=JSON.parse(drag.value||'{}');if(Object.keys(parsed).length){answerData=parsed;answer=1}}catch(e){}}
                    if(node?.dataset.answerBeforeReveal){
                        const submitted=JSON.parse(node.dataset.answerBeforeReveal);
                        answer=submitted.answer;
                        answerData=submitted.answerData;
                    }
                    return {questionId:node?.dataset.questionId||null,answer,answerData};
                }
                function sessionPayload(targetIndex=current){
                    const payload=currentPayload();
                    return {question_id:payload.questionId,current_question:targetIndex,remaining_seconds:secondsRemaining,is_paused:timerPaused,answer:payload.answer,answer_data:payload.answerData,attempted_questions:[...attemptedIndexes],flagged_questions:[...reviewed],revealed_questions:[...revealed],committed_questions:[...committed]};
                }
                function updateScore(score){
                    if(!scoreBox||!score)return;
                    const total=Number(score.total_questions||0),correct=Math.min(total,Number(score.correct||0)),answered=Math.min(total,Number(score.answered||0));
                    const scorePercentage=Number.isFinite(Number(score.percentage))?Number(score.percentage):(total?correct*100/total:0);
                    const attempted=Math.min(total,Number(score.attempted??answered));
                    scoreBox.innerHTML='<strong>Score: '+correct+'/'+total+'</strong><b>'+scorePercentage.toFixed(2)+'%</b><small data-live-progress>Attempted: '+attempted+'/'+total+'</small>';
                }
                function updateDragScore(isCorrect){
                    if(!scoreBox)return;
                    const parts=scoreBox.querySelector('strong')?.textContent.match(/(\d+)\s*\/\s*(\d+)/);
                    if(!parts)return;
                    const currentCorrect=Number(parts[1])||0;
                    const total=Number(parts[2])||0;
                    const progressParts=scoreBox.querySelector('[data-live-progress]')?.textContent.match(/(\d+)\s*\/\s*(\d+)/i);
                    const currentAttempted=Number(progressParts?.[1]||0);
                    const attempted=Math.min(total, currentAttempted+1);
                    const correct=Math.min(total, currentCorrect+(isCorrect?1:0));
                    attemptedIndexes.add(current);
                    updateScore({correct,total_questions:total,answered:attempted,attempted,percentage:total?correct*100/total:0});
                }
                function updatePauseDialog(){
                    if(!pauseDialog)return;
                    pauseDialog.hidden=!timerPaused;
                    pauseDialog.setAttribute('aria-hidden',String(!timerPaused));
                    pauseButton?.setAttribute('aria-pressed',String(timerPaused));
                }
                function setPaused(paused,shouldPersist=true){
                    if(submitting||submittedByTimer)return;
                    const nextState=Boolean(paused),changed=timerPaused!==nextState;
                    timerPaused=nextState;
                    updatePauseDialog();
                    renderClock();
                    if(shouldPersist&&changed)persistSession();
                }
                async function handlePauseAction(paused){
                    if(loading||submitting||dragConfirmationPending)return;
                    const changed=timerPaused!==Boolean(paused);
                    setPaused(paused,false);
                    if(!changed)return;
                    showActionLoader(paused?'@lang('Pausing exam')':'@lang('Resuming exam')','@lang('Saving your exam progress.')');
                    try{await persistSession()}
                    finally{hideActionLoader()}
                }
                pauseButton?.addEventListener('click',()=>handlePauseAction(true));
                resumeButton?.addEventListener('click',()=>handlePauseAction(false));
                function fetchJsonWithTimeout(url,options,timeoutMs){
                    const controller=new AbortController();
                    let timeoutId;
                    const request=(async()=>{
                        const response=await fetch(url,{...options,signal:controller.signal});
                        const payload=await response.json();
                        return {response,payload};
                    })();
                    const timeout=new Promise((resolve,reject)=>{
                        timeoutId=window.setTimeout(()=>{controller.abort();reject(new Error('Request timed out'))},timeoutMs);
                    });
                    return Promise.race([request,timeout]).finally(()=>window.clearTimeout(timeoutId));
                }
                function waitForScorePaint(){
                    return new Promise(resolve=>requestAnimationFrame(()=>requestAnimationFrame(resolve)));
                }
                const offlineBanner=document.getElementById('examOfflineBanner');
                const offlineBannerText=document.getElementById('examOfflineBannerText');
                const backupKey='dumps_exam_backup_'+String(@json($attendExam->id));
                let syncHold=false;
                function retryPendingImages(){
                    document.querySelectorAll('[data-exam-image-viewer]').forEach(viewer=>{if(typeof viewer.__retryImage==='function')viewer.__retryImage()});
                }
                function setOfflineState(isOffline,customText){
                    if(!offlineBanner)return;
                    syncHold=Boolean(isOffline);
                    document.querySelector('.exam-clock')?.classList.toggle('is-sync-hold',syncHold);
                    if(!isOffline)retryPendingImages();
                    if(isOffline){
                        if(customText&&offlineBannerText)offlineBannerText.textContent=customText;
                        offlineBanner.classList.remove('d-none');
                    }else{
                        offlineBanner.classList.add('d-none');
                    }
                }
                window.addEventListener('offline',()=>{
                    setOfflineState(true,'@lang('Offline')');
                    notify('error','@lang('Internet connection lost. Reconnect to save and continue.')');
                });
                window.addEventListener('online',async()=>{
                    setOfflineState(false);
                    notify('success','@lang('Internet reconnected. Syncing your exam progress...')');
                    await persistSession(current);
                });
                if(!navigator.onLine){
                    setOfflineState(true,'@lang('Offline')');
                }
                async function persistSession(targetIndex=current){
                    if(!saveUrl||!form||!step()||dragConfirmationPending)return null;
                    sessionSaveLatest=sessionPayload(targetIndex);
                    try{localStorage.setItem(backupKey,JSON.stringify({at:Date.now(),payload:sessionSaveLatest}))}catch(e){}
                    if(!navigator.onLine){
                        setOfflineState(true,'@lang('Offline')');
                        return null;
                    }
                    // Coalesce timer/focus events into one in-flight request. The
                    // old serial queue could build a backlog and make the final
                    // time-up submit collide with stale session saves.
                    if(sessionSaveRequest)return sessionSaveRequest;
                    sessionSaveRequest=(async()=>{
                        let responsePayload=null;
                        try{
                            while(sessionSaveLatest){
                                const payloadToSave=sessionSaveLatest;
                                sessionSaveLatest=null;
                                const {response,payload}=await fetchJsonWithTimeout(saveUrl,{method:'POST',keepalive:true,headers:examAccessHeaders({'Content-Type':'application/json','Accept':'application/json','X-CSRF-TOKEN':csrfToken,'Cache-Control':'no-cache'}),body:JSON.stringify(payloadToSave)},12000);
                                if(response.status===403||response.status===419){
                                    setOfflineState(true,'@lang('Session refreshed')');
                                    window.location.reload();
                                    return null;
                                }
                                responsePayload=response.ok?payload:null;
                                if(responsePayload?.success){
                                    setOfflineState(false);
                                    if(responsePayload.exam_access_token)examAccessToken=responsePayload.exam_access_token;
                                    if(responsePayload.exam_access_expires)examAccessExpires=responsePayload.exam_access_expires;
                                    if(responsePayload.csrf_token)csrfToken=responsePayload.csrf_token;
                                    try{localStorage.removeItem(backupKey)}catch(e){}
                                    updateScore(responsePayload.live_score);
                                }else{
                                    setOfflineState(true,'@lang('Sync error')');
                                }
                            }
                        }catch(error){
                            responsePayload=null;
                            setOfflineState(true,'@lang('Sync error')');
                        }
                        finally{sessionSaveRequest=null}
                        return responsePayload;
                    })();
                    return sessionSaveRequest;
                }
                function keepQuestionInView(){
                    if(document.fullscreenElement===examSurface&&examSurface){
                        examSurface.scrollTo({top:0,behavior:'smooth'});
                        return;
                    }
                    const targetEl=examSurface||container;
                    const rect=targetEl.getBoundingClientRect();
                    const headerHeight=parseFloat(getComputedStyle(document.documentElement).getPropertyValue('--header-h'))||70;
                    const topOffset=mobileLayoutQuery.matches?Math.max(80,headerHeight+10):Math.max(20,headerHeight+12);
                    const targetTop=Math.max(0,window.scrollY+rect.top-topOffset);
                    window.scrollTo({top:targetTop,behavior:'smooth'});
                }
                function refresh(keepView=false){
                    nav.forEach((button,index)=>{const incorrect=incorrectIndexes.has(index);button.classList.toggle('is-current',index===current);button.classList.toggle('is-answered',answeredIndexes.has(index)&&!incorrect&&(index!==current||committed.has(index)||revealed.has(index)));button.classList.toggle('is-review',reviewed.has(index));button.classList.toggle('is-incorrect',!isSimulation&&incorrect&&(index!==current||committed.has(index)||revealed.has(index)));button.disabled=loading||preventBack});
                    const isLastQuestion=totalQuestions<=1||current>=totalQuestions-1;
                    const showNext=!isLastQuestion;
                    prev.disabled=loading||current===0;next.disabled=loading||!showNext;const readyForNext=requiredActionComplete();next.textContent=readyForNext?'@lang('Next')':'@lang('Skip')';next.setAttribute('aria-label',readyForNext?'@lang('Next')':'@lang('Skip')');next.setAttribute('aria-hidden',String(!showNext));next.classList.toggle('btn--dark',!readyForNext);next.classList.toggle('btn--base',readyForNext);next.classList.toggle('d-none',!showNext);next.hidden=!showNext;next.style.setProperty('display',showNext?'':'none','important');submit.classList.toggle('d-none',showNext);submit.hidden=showNext;submit.setAttribute('aria-hidden',String(showNext));submit.disabled=loading;submit.style.setProperty('display',showNext?'none':'','important');
                    review.disabled=loading;review.classList.toggle('btn--warning',reviewed.has(current));
                    review.innerHTML=reviewed.has(current)?'<i class="las la-flag"></i><span>@lang('Remove Review')</span>':'<i class="las la-flag"></i><span>@lang('Mark for Review')</span>';
                    if(showAnswer){showAnswer.disabled=loading||revealed.has(current);showAnswer.innerHTML=revealed.has(current)?'<i class="las la-check-circle" aria-hidden="true"></i><span>@lang('Answer revealed')</span>':'<i class="las la-lightbulb" aria-hidden="true"></i><span>@lang('Show Answer')</span>'}
                    if(keepView)keepQuestionInView();
                }
                function renderClock(){
                    const clock=document.querySelector('.exam-clock');
                    if(secondsRemaining===null||secondsRemaining===undefined){clock?.classList.add('d-none');return}
                    clock?.classList.remove('d-none');
                    const safe=Math.max(0,Number(secondsRemaining)||0);
                    document.querySelector('.exam-countdown-time__hrs').textContent=String(Math.floor(safe/3600)).padStart(2,'0');
                    document.querySelector('.exam-countdown-time__min').textContent=String(Math.floor((safe%3600)/60)).padStart(2,'0');
                    document.querySelector('.exam-countdown-time__sec').textContent=String(safe%60).padStart(2,'0');
                }
                function decorateExplanation(area){
                    if(!area)return;
                    area.querySelectorAll('.section-title-correct,.section-title-incorrect').forEach(heading=>{
                        if(heading.dataset.explanationDecorated)return;
                        heading.dataset.explanationDecorated='true';
                        const isCorrect=heading.classList.contains('section-title-correct');
                        heading.textContent=heading.textContent.replace(isCorrect?/^[✓✔]\s*/:/^[✗✘✕×]\s*/,'');
                        const icon=document.createElement('i');icon.className='las '+(isCorrect?'la-check-circle text--success':'la-times-circle text--danger');icon.setAttribute('aria-hidden','true');heading.prepend(icon);
                    });
                }
                function renderFeedback(payload,submittedPayload){
                    const node=step();if(!node)return;
                    node.dataset.answerBeforeReveal=JSON.stringify({answer:submittedPayload?.answer??null,answerData:submittedPayload?.answerData??null});
                    const correctIds=new Set((payload.correct_option_ids||[]).map(Number));
                    const originallySelectedIds=new Set([...node.querySelectorAll('.answer-input:checked')].map(input=>Number(input.value)));
                    node.querySelectorAll('.exam-qsn-item').forEach(label=>{
                        const input=label.querySelector('.answer-input');if(!input)return;
                        const optionId=Number(input.value),wasSelected=originallySelectedIds.has(optionId),isCorrect=correctIds.has(optionId);
                        input.checked=isCorrect;
                        label.classList.remove('correct-answer');label.classList.toggle('wrong-answer',wasSelected&&!isCorrect);input.disabled=true;
                    });
                    const drag=node.querySelector('.drag-question');
                    if(drag){
                        const submitted=JSON.parse(drag.querySelector('.drag-answer-data')?.value||'{}');
                        drag.querySelectorAll('.drag-target').forEach(target=>{
                            const key=target.dataset.target,expected=payload.correct_matches?.[key],actual=submitted[key];
                            const correct=expected!==undefined&&String(expected)===String(actual),wrong=actual!==undefined&&!correct;
                            target.classList.toggle('text--success',correct);target.classList.toggle('text--danger',wrong);
                        });
                        drag.querySelectorAll('.drag-item').forEach(item=>{item.draggable=false;item.setAttribute('aria-disabled','true')});
                        drag.querySelectorAll('.drag-reset,.drag-confirm,.remove-item-btn').forEach(button=>button.disabled=true);
                    }
                    let feedback=node.querySelector('.answer-feedback');
                    if(!feedback){feedback=document.createElement('div');node.append(feedback)}
                    feedback.className='mt-3 mb-3';feedback.setAttribute('role','status');
                    feedback.innerHTML='<span class="badge '+(payload.is_correct?'badge--success':'badge--danger')+'"><i class="las '+(payload.is_correct?'la-check-circle':'la-times-circle')+'" aria-hidden="true"></i> '+(payload.is_correct?'@lang('Correct')':'@lang('Incorrect — correct answer highlighted')')+'</span>';
                    let explanation=node.querySelector('.exam-explanation');
                    if(!explanation){explanation=document.createElement('div');explanation.className='exam-explanation';node.append(explanation)}
                    explanation.innerHTML=payload.explanation||'';explanation.classList.add('is-visible');decorateExplanation(explanation);
                }
                async function revealCurrent(force=false){
                    const isForced=force===true;
                    if(loading&&!isForced)return false;
                    if(!navigator.onLine){
                        setOfflineState(true,'@lang('No internet connection. Reconnect to check this answer.')');
                        notify('error','@lang('No internet connection. Please reconnect and try again.')');
                        return false;
                    }
                    const ownsLoading=!isForced;
                    if(ownsLoading){loading=true;refresh();showActionLoader('@lang('Checking answer')','@lang('Your answer is being checked.')')}
                    const payload=currentPayload();
                    try{
                        const {response,payload:result}=await fetchJsonWithTimeout(answerUrl.replace('__INDEX__',String(current)),{method:'POST',headers:examAccessHeaders({'Content-Type':'application/json','Accept':'application/json','X-CSRF-TOKEN':csrfToken,'X-Requested-With':'XMLHttpRequest'}),body:JSON.stringify({answer:payload.answer,answer_data:payload.answerData})},12000);
                        if(!response.ok)throw new Error('Unable to check this answer');
                        setOfflineState(false);
                        const wasAnswered=hasAnswer();revealed.add(current);committed.add(current);attemptedIndexes.add(current);if(wasAnswered)answeredIndexes.add(current);
                        if(result.is_correct)incorrectIndexes.delete(current);else if(wasAnswered)incorrectIndexes.add(current);else incorrectIndexes.delete(current);
                        renderFeedback(result,payload);updateScore(result.live_score);refresh();await persistSession();return true;
                    }catch(error){notify('error',!navigator.onLine?'@lang('No internet connection. Please reconnect and try again.')':'@lang('Unable to check this answer. Please try again.')');return false}
                    finally{if(ownsLoading){loading=false;refresh();hideActionLoader()}}
                }
                async function recheckIndex(index,payload,isDrag){
                    if(isSimulation)return;
                    if(revealed.has(index)||committed.has(index))return;
                    if(isDrag)return;
                    const answered=Array.isArray(payload.answer)?payload.answer.length>0:(payload.answer!==null&&payload.answer!==undefined&&payload.answer!=='');
                    if(!answered){incorrectIndexes.delete(index);refresh();return}
                    const seq=(recheckSeq.get(index)||0)+1;recheckSeq.set(index,seq);
                    try{
                        const {response,payload:result}=await fetchJsonWithTimeout(checkUrl.replace('__INDEX__',String(index)),{method:'POST',headers:examAccessHeaders({'Content-Type':'application/json','Accept':'application/json','X-CSRF-TOKEN':csrfToken,'X-Requested-With':'XMLHttpRequest'}),body:JSON.stringify({answer:payload.answer,answer_data:payload.answerData})},5000);
                        if(!response.ok||recheckSeq.get(index)!==seq)return;
                        if(result.is_correct)incorrectIndexes.delete(index);else incorrectIndexes.add(index);
                        recheckable.add(index);
                        if(result.live_score)updateScore(result.live_score);
                        refresh();
                    }catch(error){/* Keep the current nav colour when the check cannot run. */}
                }
                function bindDrag(){
                    const question=document.querySelector('.drag-question');
                    if(!question)return;
                    const hidden=question.querySelector('.drag-answer-data');
                    const answerInput=question.querySelector('input[name^="answer["]');
                    const initial=JSON.parse(hidden?.value||'{}');
                    const placements={...initial};
                    const items=[...question.querySelectorAll('.drag-item')];
                    const targets=[...question.querySelectorAll('.drag-target')];
                    const confirmButton=question.querySelector('.drag-confirm');
                    const feedbackBox=question.querySelector('.drag-answer-feedback');
                    let selected=null,dragged=null,checking=false,feedback=null;
                    try{feedback=JSON.parse(question.dataset.dragFeedback||'null')}catch(error){feedback=null}
                    const targetForItem=item=>Object.keys(placements).find(target=>placements[target]===item)||null;
                    const render=(persist=false)=>{
                        const assigned=Object.values(placements),count=Object.keys(placements).length,confirmed=committed.has(current);
                        items.forEach(item=>{
                            const placed=assigned.includes(item.dataset.item);
                            item.classList.toggle('is-placed',placed);
                            item.classList.toggle('is-assigned',placed);
                            item.classList.toggle('is-selected',selected===item.dataset.item&&!placed);
                            item.draggable=!placed&&!confirmed&&!checking;
                        });
                        targets.forEach(target=>{
                            const name=target.dataset.target,item=placements[name],slot=target.querySelector('.drag-target-slot');
                            const slotResult=feedback?.slot_results?.[name];
                            const status=slotResult?.status||'';
                            target.classList.toggle('ready-for-drop',Boolean(selected&&!item&&!confirmed&&!checking));
                            target.classList.toggle('filled',Boolean(item));
                            target.classList.toggle('is-match-correct',status==='correct');
                            target.classList.toggle('is-match-wrong',status==='wrong');
                            target.classList.toggle('is-match-missing',status==='missing');
                            if(item){
                                const wrapper=document.createElement('div');
                                wrapper.className='assigned-item'+(status==='correct'?' is-match-correct':status==='wrong'?' is-match-wrong':'');
                                const text=document.createElement('span');
                                text.className='assigned-text';
                                text.textContent=item;
                                wrapper.append(text);
                                if(status==='correct'||status==='wrong'){
                                    const indicator=document.createElement('span');
                                    indicator.className='drag-match-indicator '+(status==='correct'?'is-correct':'is-wrong');
                                    indicator.setAttribute('aria-label',status==='correct'?'@lang('Correct')':'@lang('Incorrect')');
                                    indicator.textContent=status==='correct'?'✓':'✕';
                                    wrapper.append(indicator);
                                }
                                if(!confirmed){
                                    const remove=document.createElement('button');
                                    remove.type='button';
                                    remove.className='remove-item-btn';
                                    remove.title='@lang('Remove item')';
                                    remove.textContent='✕';
                                    remove.addEventListener('click',event=>{
                                        event.stopPropagation();
                                        if(checking||committed.has(current))return;
                                        delete placements[name];
                                        selected=null;
                                        render();
                                    });
                                    wrapper.append(remove);
                                }
                                slot.replaceChildren(wrapper);
                            }else{
                                const placeholder=document.createElement('span');
                                placeholder.className='drop-placeholder drag-placeholder';
                                placeholder.innerHTML='<span class="empty-hint">@lang('Drop item here')</span>';
                                slot.replaceChildren(placeholder);
                            }
                            target.setAttribute('aria-disabled',confirmed||checking?'true':'false');
                            target.querySelector('.drag-slot-correction')?.remove();
                            if(status!=='correct'&&slotResult?.correct_item){
                                const correction=document.createElement('div');
                                correction.className='drag-slot-correction';
                                const label=document.createElement('strong');
                                label.textContent='@lang('Correct:')';
                                const correctText=document.createElement('span');
                                correctText.textContent=slotResult.correct_item;
                                correction.append(label,correctText);
                                target.append(correction);
                            }
                        });
                        question.querySelector('.drag-item-count').textContent=(items.length-count)+' @lang('left')';
                        question.querySelector('.drag-match-count').textContent=count+' / '+targets.length+' @lang('assigned')';
                        question.querySelector('.drag-reset').classList.toggle('d-none',count===0||committed.has(current)||checking);
                        if(confirmButton){
                            const confirmed=committed.has(current);
                            confirmButton.disabled=checking||confirmed||count===0;
                            confirmButton.innerHTML=checking
                                ? '<span class="drag-action-icon" aria-hidden="true">…</span><span>@lang('Checking matches...')</span>'
                                : confirmed
                                    ? '<span class="drag-action-icon" aria-hidden="true">✓</span><span>@lang('Matches confirmed')</span>'
                                    : '<span class="drag-action-icon" aria-hidden="true">✓</span><span>@lang('Confirm Drag & Drop Matches') (<span class="drag-confirm-count">'+count+'/'+targets.length+'</span>)</span>';
                        }
                        if(feedbackBox){
                            feedbackBox.hidden=!feedback||isSimulation;
                            feedbackBox.className='drag-answer-feedback'+(feedback?(feedback.is_correct?' is-correct':' is-wrong'):'');
                            feedbackBox.textContent=feedback
                                ? (feedback.is_correct?'✓ @lang('Correct')':'✕ @lang('Incorrect. Correct matches are shown below.')')
                                : '';
                        }
                        hidden.value=JSON.stringify(placements);
                        if(answerInput)answerInput.value=count?'1':'';
                        answeredIndexes[count?'add':'delete'](current);
                        refresh();
                        if(persist)persistSession();
                    };
                    const place=(name,item)=>{
                        if(checking||committed.has(current)||!item||!items.some(source=>source.dataset.item===item))return;
                        const old=targetForItem(item);
                        if(old&&old!==name)delete placements[old];
                        if(placements[name]){
                            const displaced=placements[name];
                            const displacedTarget=targetForItem(displaced);
                            if(displacedTarget)delete placements[displacedTarget];
                        }
                        placements[name]=item;
                        selected=null;
                        render();
                    };
                    async function confirmMatches(){
                        if(checking||committed.has(current)||!Object.keys(placements).length)return;
                        const confirmedIndex=current;
                        checking=true;
                        loading=true;
                        dragConfirmationPending=true;
                        render(false);
                        refresh();
                        showActionLoader('@lang('Checking matches')','@lang('Your matches are being checked.')');
                        const submitted={...placements};
                        try{
                            const {response,payload:result}=await fetchJsonWithTimeout(dragConfirmUrl.replace('__INDEX__',String(confirmedIndex)),{
                                method:'POST',
                                headers:examAccessHeaders({'Content-Type':'application/json','Accept':'application/json','X-CSRF-TOKEN':csrfToken,'X-Requested-With':'XMLHttpRequest'}),
                                body:JSON.stringify({answer:1,answer_data:submitted})
                            },6000);
                            if(!response.ok)throw new Error('Unable to confirm these matches.');
                            if(!result.success)throw new Error('Unable to confirm these matches.');
                            hideActionLoader();
                            feedback=result;
                            committed.add(confirmedIndex);
                            attemptedIndexes.add(confirmedIndex);
                            answeredIndexes.add(confirmedIndex);
                            if(!isSimulation){if(result.is_correct)incorrectIndexes.delete(confirmedIndex);else incorrectIndexes.add(confirmedIndex);}
                            question.classList.add('is-confirmed');
                            if(!isSimulation)updateDragScore(result.is_correct);
                        }catch(error){
                            notify('error','@lang('Unable to confirm these matches. Please try again.')');
                        }finally{
                            checking=false;
                            loading=false;
                            dragConfirmationPending=false;
                            hideActionLoader();
                            try{render(false)}finally{refresh()}
                        }
                    }
                    items.forEach(item=>{
                        item.addEventListener('dragstart',event=>{
                            if(checking||committed.has(current)||item.classList.contains('is-placed')){event.preventDefault();return}
                            dragged=item.dataset.item;
                            event.dataTransfer.effectAllowed='move';
                            event.dataTransfer.setData('text/plain',dragged);
                        });
                        item.addEventListener('dragend',()=>{
                            dragged=null;
                            targets.forEach(target=>target.classList.remove('is-over'));
                        });
                        item.addEventListener('click',()=>{
                            if(checking||committed.has(current))return;
                            if(item.classList.contains('is-placed')){
                                const target=targetForItem(item.dataset.item);
                                if(target){delete placements[target];render()}
                                return;
                            }
                            selected=selected===item.dataset.item?null:item.dataset.item;
                            render();
                        });
                    });
                    targets.forEach(target=>{
                        target.addEventListener('dragover',event=>{
                            if(checking||committed.has(current))return;
                            event.preventDefault();
                            target.classList.add('is-over');
                        });
                        target.addEventListener('dragleave',()=>target.classList.remove('is-over'));
                        target.addEventListener('drop',event=>{
                            if(checking||committed.has(current))return;
                            event.preventDefault();
                            target.classList.remove('is-over');
                            place(target.dataset.target,event.dataTransfer.getData('text/plain')||dragged);
                        });
                        target.addEventListener('click',()=>{
                            if(checking||committed.has(current))return;
                            if(selected)place(target.dataset.target,selected);
                            else if(placements[target.dataset.target]){delete placements[target.dataset.target];render()}
                        });
                    });
                    question.querySelector('.drag-reset').addEventListener('click',()=>{
                        if(checking||committed.has(current))return;
                        Object.keys(placements).forEach(key=>delete placements[key]);
                        selected=null;
                        render();
                    });
                    confirmButton?.addEventListener('click',confirmMatches);
                    render();
                }
                function bindImageViewers(root){
                    root.querySelectorAll('[data-exam-image-viewer]').forEach(viewer=>{
                        if(viewer.dataset.zoomBound)return;
                        viewer.dataset.zoomBound='true';
                        let zoom=1;
                        const output=viewer.querySelector('[data-zoom-level]');
                        const zoomIn=viewer.querySelector('[data-zoom-action="in"]');
                        const zoomOut=viewer.querySelector('[data-zoom-action="out"]');
                        const frame=viewer.querySelector('.exam-image-frame');
                        const image=viewer.querySelector('[data-zoom-image]');
                        const loader=frame?.querySelector('[data-image-loader]');
                        const setImageState=(state,label)=>{
                            if(!frame)return;
                            frame.dataset.imageState=state;
                            frame.setAttribute('aria-busy',state==='loading'?'true':'false');
                            if(loader){
                                loader.classList.toggle('is-error',state==='error');
                                loader.hidden=state==='ready';
                                const labelNode=loader.querySelector('[data-image-loader-label]');
                                if(labelNode&&label)labelNode.textContent=label;
                            }
                        };
                        const markReady=()=>setImageState('ready');
                        const markError=()=>setImageState('error','@lang('Exhibit could not be loaded')');
                        if(image){
                            if(image.complete){
                                image.naturalWidth>0?markReady():markError();
                            }else{
                                setImageState('loading');
                                image.addEventListener('load',markReady,{once:true});
                                image.addEventListener('error',markError,{once:true});
                            }
                            viewer.__retryImage=()=>{
                                if(!frame||frame.dataset.imageState==='ready')return;
                                if(image.complete&&image.naturalWidth>0){markReady();return}
                                setImageState('loading');
                                image.addEventListener('load',markReady,{once:true});
                                image.addEventListener('error',markError,{once:true});
                                const currentSrc=image.getAttribute('src');
                                if(currentSrc){image.src='';image.src=currentSrc}
                            };
                        }
                        let panPointer=null;
                        let panStart=null;
                        const stopPanning=event=>{
                            if(panPointer===null||(event&&event.pointerId!==panPointer))return;
                            panPointer=null;
                            panStart=null;
                            viewer.classList.remove('is-panning');
                        };
                        const update=(prevZoom=zoom)=>{
                            let cx=0.5,cy=0.5;
                            if(frame&&prevZoom>1&&frame.scrollWidth>0&&frame.scrollHeight>0){
                                cx=(frame.scrollLeft+frame.clientWidth/2)/frame.scrollWidth;
                                cy=(frame.scrollTop+frame.clientHeight/2)/frame.scrollHeight;
                            }
                            zoom=Number(zoom.toFixed(2));
                            // Measure 100% layout dimensions BEFORE adding .is-zoomed or mutating styles
                            if(zoom>1){
                                if(frame&&!frame.dataset.lockedHeight&&frame.clientHeight>0){
                                    frame.dataset.lockedHeight=String(frame.clientHeight);
                                }
                                if(image&&!image.dataset.baseWidth&&image.clientWidth>0){
                                    image.dataset.baseWidth=String(image.clientWidth);
                                }
                            }
                            viewer.dataset.zoom=String(zoom);
                            viewer.classList.toggle('is-zoomed',zoom>1);
                            if(output)output.textContent=Math.round(zoom*100)+'%';
                            if(zoomIn)zoomIn.disabled=zoom>=3.5;
                            if(zoomOut)zoomOut.disabled=zoom<=1;
                            if(frame){
                                if(zoom<=1){
                                    frame.style.height='';
                                    frame.style.maxHeight='';
                                    delete frame.dataset.lockedHeight;
                                }else if(frame.dataset.lockedHeight){
                                    frame.style.height=frame.dataset.lockedHeight+'px';
                                    frame.style.maxHeight=frame.dataset.lockedHeight+'px';
                                }
                            }
                            if(image){
                                if(zoom<=1){
                                    image.style.width='';
                                    image.style.height='';
                                    image.style.maxWidth='';
                                    image.style.maxHeight='';
                                    image.style.margin='';
                                    image.style.transform='';
                                    delete image.dataset.baseWidth;
                                }else{
                                    const baseW=Number(image.dataset.baseWidth)||image.clientWidth;
                                    image.style.maxWidth='none';
                                    image.style.maxHeight='none';
                                    image.style.width=Math.round(baseW*zoom)+'px';
                                    image.style.height='auto';
                                    image.style.margin='0 auto';
                                    image.style.transform='none';
                                }
                            }
                            if(frame){
                                if(zoom<=1){frame.scrollLeft=0;frame.scrollTop=0;stopPanning()}
                                else{
                                    requestAnimationFrame(()=>{
                                        frame.scrollLeft=Math.max(0,cx*frame.scrollWidth-frame.clientWidth/2);
                                        frame.scrollTop=Math.max(0,cy*frame.scrollHeight-frame.clientHeight/2);
                                    });
                                }
                            }
                        };
                        if(frame){
                            frame.addEventListener('pointerdown',event=>{
                                if(zoom<=1||event.button!==0||event.isPrimary===false)return;
                                panPointer=event.pointerId;
                                panStart={x:event.clientX,y:event.clientY,left:frame.scrollLeft,top:frame.scrollTop};
                                viewer.classList.add('is-panning');
                                frame.setPointerCapture(event.pointerId);
                                event.preventDefault();
                            });
                            frame.addEventListener('pointermove',event=>{
                                if(panPointer!==event.pointerId||!panStart)return;
                                frame.scrollLeft=panStart.left-(event.clientX-panStart.x);
                                frame.scrollTop=panStart.top-(event.clientY-panStart.y);
                                event.preventDefault();
                            });
                            frame.addEventListener('pointerup',stopPanning);
                            frame.addEventListener('pointercancel',stopPanning);
                            frame.addEventListener('lostpointercapture',stopPanning);
                        }
                        viewer.querySelectorAll('[data-zoom-action]').forEach(button=>button.addEventListener('click',()=>{
                            const prevZoom=zoom;
                            if(button.dataset.zoomAction==='in')zoom=Math.min(3.5,zoom+0.1);
                            else if(button.dataset.zoomAction==='out')zoom=Math.max(1,zoom-0.1);
                            else zoom=1;
                            update(prevZoom);
                        }));
                        update();
                    });
                    root.querySelectorAll('[data-exhibit-source-open]').forEach(button=>{
                        if(button.dataset.sourceBound)return;
                        button.dataset.sourceBound='true';
                        button.addEventListener('click',()=>{
                            const viewer=button.closest('[data-exam-image-viewer]');
                            const exImg=viewer?viewer.querySelector('[data-zoom-image]'):null;
                            let ds=null;
                            if(exImg){const r=exImg.getBoundingClientRect();if(r.width>0&&r.height>0)ds={width:r.width,height:r.height};}
                            openSourceModal(button.dataset.sourceUrl||'',button.dataset.sourceTitle||'@lang('Original Source')',ds);
                        });
                    });
                }
                const sourceModal=document.getElementById('sourceModal');
                const sourceModalBox=sourceModal?.querySelector('[data-source-modal-box]');
                const sourceModalTitle=sourceModal?.querySelector('[data-source-modal-title]');
                const sourceModalImg=sourceModal?.querySelector('[data-zoom-image]');
                const sourceModalFrame=sourceModal?.querySelector('.exam-image-frame');
                const sourceModalLoader=sourceModal?.querySelector('[data-image-loader]');
                let sourceModalDisplaySize=null;
                let sourceModalSavedSize=null;
                function fitSourceModalToImage(){
                    if(sourceModalSavedSize)return;
                    if(!sourceModalBox||!sourceModalImg||!sourceModalImg.naturalWidth||!sourceModalImg.naturalHeight)return;
                    const head=sourceModalBox.querySelector('.source-modal__head');
                    const toolbar=sourceModalBox.querySelector('.exam-image-toolbar');
                    const chromeW=8;
                    const chromeH=(head?head.offsetHeight:0)+(toolbar?toolbar.offsetHeight:50)+42;
                    const maxW=Math.max(200,Math.floor(window.innerWidth*0.92)-chromeW);
                    const maxH=Math.max(160,Math.floor(window.innerHeight*0.88)-chromeH);
                    const openMaxW=Math.min(maxW,Math.max(180,Math.floor(window.innerWidth*0.25)));
                    const openMaxH=Math.min(maxH,Math.max(140,Math.floor(window.innerHeight*0.30)));
                    let targetW;
                    if(sourceModalDisplaySize&&sourceModalDisplaySize.width>0){
                        targetW=Math.min(sourceModalDisplaySize.width,openMaxW);
                        const targetH=targetW*(sourceModalImg.naturalHeight/sourceModalImg.naturalWidth);
                        const hCap=sourceModalDisplaySize.height>0?Math.min(sourceModalDisplaySize.height,openMaxH):openMaxH;
                        if(targetH>hCap)targetW=hCap*(sourceModalImg.naturalWidth/sourceModalImg.naturalHeight);
                    }else{
                        const scale=Math.min(1,openMaxW/sourceModalImg.naturalWidth,openMaxH/sourceModalImg.naturalHeight);
                        targetW=sourceModalImg.naturalWidth*scale;
                    }
                    sourceModalBox.style.width=Math.round(targetW+chromeW)+'px';
                }
                function openSourceModal(url,title,displaySize){
                    if(!sourceModal||!url)return;
                    sourceModalDisplaySize=displaySize||null;
                    if(sourceModalTitle)sourceModalTitle.textContent=title||'@lang('Original Source')';
                    if(sourceModalImg){
                        sourceModalImg.onload=null;
                        sourceModalImg.onerror=null;
                        sourceModalImg.removeAttribute('src');
                    }
                    if(sourceModalBox){
                        if(sourceModalSavedSize){
                            sourceModalBox.classList.add('is-resized');
                            sourceModalBox.style.width=Math.min(sourceModalSavedSize.width,Math.floor(window.innerWidth*0.96))+'px';
                            sourceModalBox.style.height=Math.min(sourceModalSavedSize.height,Math.floor(window.innerHeight*0.92))+'px';
                        }else{
                            sourceModalBox.classList.remove('is-dragged');
                            sourceModalBox.classList.remove('is-resized');
                            sourceModalBox.style.left='';
                            sourceModalBox.style.top='';
                            sourceModalBox.style.width='';
                            sourceModalBox.style.height='';
                        }
                    }
                    if(sourceModalFrame){
                        sourceModalFrame.dataset.imageState='loading';
                        sourceModalFrame.setAttribute('aria-busy','true');
                    }
                    if(sourceModalLoader){
                        sourceModalLoader.hidden=false;
                        sourceModalLoader.classList.remove('is-error');
                        const lbl=sourceModalLoader.querySelector('[data-image-loader-label]');
                        if(lbl)lbl.textContent='@lang('Loading original source')';
                    }
                    if(sourceModalImg){
                        sourceModalImg.onload=()=>{
                            if(sourceModalFrame){sourceModalFrame.dataset.imageState='ready';sourceModalFrame.setAttribute('aria-busy','false')}
                            if(sourceModalLoader)sourceModalLoader.hidden=true;
                            requestAnimationFrame(fitSourceModalToImage);
                        };
                        sourceModalImg.onerror=()=>{
                            if(sourceModalFrame)sourceModalFrame.dataset.imageState='error';
                            if(sourceModalLoader){
                                sourceModalLoader.hidden=false;
                                sourceModalLoader.classList.add('is-error');
                                const lbl=sourceModalLoader.querySelector('[data-image-loader-label]');
                                if(lbl)lbl.textContent='@lang('Original source could not be loaded')';
                            }
                        };
                        sourceModalImg.src=url;
                        if(sourceModalImg.complete&&sourceModalImg.naturalWidth>0)sourceModalImg.onload();
                    }
                    sourceModal.hidden=false;
                    sourceModal.querySelector('[data-zoom-action="reset"]')?.click();
                }
                function closeSourceModal(){
                    if(sourceModal)sourceModal.hidden=true;
                    if(sourceModalImg){
                        sourceModalImg.onload=null;
                        sourceModalImg.onerror=null;
                        sourceModalImg.removeAttribute('src');
                    }
                    if(sourceModalFrame){
                        sourceModalFrame.dataset.imageState='loading';
                        sourceModalFrame.setAttribute('aria-busy','true');
                    }
                    if(sourceModalLoader){
                        sourceModalLoader.hidden=false;
                        sourceModalLoader.classList.remove('is-error');
                        const lbl=sourceModalLoader.querySelector('[data-image-loader-label]');
                        if(lbl)lbl.textContent='@lang('Loading original source')';
                    }
                }
                if(sourceModal&&sourceModalBox){
                    bindImageViewers(sourceModal);
                    sourceModal.querySelector('[data-source-modal-close]')?.addEventListener('click',closeSourceModal);
                    document.addEventListener('keydown',event=>{
                        if(event.key==='Escape'&&!sourceModal.hidden)closeSourceModal();
                    });
                    const dragHead=sourceModal.querySelector('[data-source-modal-drag]');
                    if(dragHead){
                        let dragState=null;
                        dragHead.addEventListener('pointerdown',event=>{
                            if(event.target.closest('button')||event.button!==0)return;
                            const rect=sourceModalBox.getBoundingClientRect();
                            sourceModalBox.classList.add('is-dragged');
                            sourceModalBox.style.left=rect.left+'px';
                            sourceModalBox.style.top=rect.top+'px';
                            dragState={dx:event.clientX-rect.left,dy:event.clientY-rect.top};
                            dragHead.setPointerCapture(event.pointerId);
                            event.preventDefault();
                        });
                        dragHead.addEventListener('pointermove',event=>{
                            if(!dragState)return;
                            const rect=sourceModalBox.getBoundingClientRect();
                            const maxX=Math.max(0,window.innerWidth-rect.width);
                            const maxY=Math.max(0,window.innerHeight-40);
                            sourceModalBox.style.left=Math.min(Math.max(0,event.clientX-dragState.dx),maxX)+'px';
                            sourceModalBox.style.top=Math.min(Math.max(0,event.clientY-dragState.dy),maxY)+'px';
                        });
                        const endDrag=()=>{dragState=null};
                        dragHead.addEventListener('pointerup',endDrag);
                        dragHead.addEventListener('pointercancel',endDrag);
                    }
                    const resizeGrip=sourceModal.querySelector('[data-source-modal-resize]');
                    if(resizeGrip){
                        let resizeState=null;
                        resizeGrip.addEventListener('pointerdown',event=>{
                            if(event.button!==0)return;
                            const rect=sourceModalBox.getBoundingClientRect();
                            sourceModalBox.classList.add('is-dragged');
                            sourceModalBox.style.left=rect.left+'px';
                            sourceModalBox.style.top=rect.top+'px';
                            sourceModalBox.style.width=rect.width+'px';
                            sourceModalBox.style.height=rect.height+'px';
                            sourceModalBox.classList.add('is-resized');
                            resizeState={x:event.clientX,y:event.clientY,w:rect.width,h:rect.height,left:rect.left,top:rect.top};
                            resizeGrip.setPointerCapture(event.pointerId);
                            event.preventDefault();
                        });
                        resizeGrip.addEventListener('pointermove',event=>{
                            if(!resizeState)return;
                            const maxW=Math.max(320,Math.min(Math.floor(window.innerWidth*0.96),window.innerWidth-resizeState.left));
                            const maxH=Math.max(240,Math.min(Math.floor(window.innerHeight*0.92),window.innerHeight-resizeState.top));
                            sourceModalBox.style.width=Math.round(Math.min(Math.max(320,resizeState.w+event.clientX-resizeState.x),maxW))+'px';
                            sourceModalBox.style.height=Math.round(Math.min(Math.max(240,resizeState.h+event.clientY-resizeState.y),maxH))+'px';
                        });
                        const endResize=()=>{
                            if(resizeState){
                                const rect=sourceModalBox.getBoundingClientRect();
                                sourceModalSavedSize={width:Math.round(rect.width),height:Math.round(rect.height)};
                            }
                            resizeState=null;
                        };
                        resizeGrip.addEventListener('pointerup',endResize);
                        resizeGrip.addEventListener('pointercancel',endResize);
                    }
                }
                const footerSourceBtn=document.getElementById('footerSourceAction');
                function syncFooterSource(node){
                    if(!footerSourceBtn)return;
                    const url=node?node.dataset.sourceUrl||'':'';
                    footerSourceBtn.dataset.sourceUrl=url;
                    footerSourceBtn.dataset.sourceTitle=node?.dataset.sourceTitle||'@lang('Original Source')';
                    footerSourceBtn.classList.toggle('d-none',!url);
                }
                footerSourceBtn?.addEventListener('click',()=>{
                    const node=step();if(!node)return;
                    const url=footerSourceBtn.dataset.sourceUrl||node.dataset.sourceUrl||'';if(!url)return;
                    const exImg=node.querySelector('.exam-image-viewer [data-zoom-image]');
                    let ds=null;
                    if(exImg){const r=exImg.getBoundingClientRect();if(r.width>0&&r.height>0)ds={width:r.width,height:r.height};}
                    if(!ds){const r=node.getBoundingClientRect();if(r.width>0)ds={width:r.width,height:0};}
                    openSourceModal(url,footerSourceBtn.dataset.sourceTitle||'@lang('Original Source')',ds);
                });
                const footerVerifyBtn=document.getElementById('footerVerifyAction');
                const headerVerifyBadge=document.getElementById('examVerifyBadge');
                function syncHeaderVerifyBadge(node){
                    if(!headerVerifyBadge)return;
                    const verified=node&&node.dataset.verifyVerified==='1';
                    headerVerifyBadge.classList.toggle('is-verified',!!verified);
                    headerVerifyBadge.classList.toggle('is-unverified',!verified);
                    headerVerifyBadge.innerHTML=verified?'<i class="las la-check-circle" aria-hidden="true"></i> '+'@lang('Verified')':'<i class="las la-exclamation-circle" aria-hidden="true"></i> '+'@lang('Unverified')';
                }
                function syncFooterVerify(node){
                    syncHeaderVerifyBadge(node);
                    if(!footerVerifyBtn)return;
                    const can=node&&node.dataset.verifyCan==='1';
                    const verified=node&&node.dataset.verifyVerified==='1';
                    const url=verified?node?.dataset.unverifyUrl:node?.dataset.verifyUrl;
                    if(!can||!url){footerVerifyBtn.classList.add('d-none');footerVerifyBtn.dataset.questionId='';footerVerifyBtn.dataset.verifyMode='';return}
                    footerVerifyBtn.dataset.questionId=node.dataset.questionId||'';
                    footerVerifyBtn.dataset.verifyMode=verified?'unverify':'verify';
                    footerVerifyBtn.dataset.verifyUrl=node.dataset.verifyUrl||'';
                    footerVerifyBtn.dataset.unverifyUrl=node.dataset.unverifyUrl||'';
                    footerVerifyBtn.className='btn btn--sm '+(verified?'btn-outline--danger':'btn-outline--success');
                    footerVerifyBtn.innerHTML=verified?'<i class="las la-times-circle" aria-hidden="true"></i><span>'+'@lang('Unverify')'+'</span>':'<i class="las la-check-circle" aria-hidden="true"></i><span>'+'@lang('Mark as Verified')'+'</span>';
                    footerVerifyBtn.classList.remove('d-none');
                }
                footerVerifyBtn?.addEventListener('click',async ()=>{
                    const node=step();if(!node)return;
                    const mode=footerVerifyBtn.dataset.verifyMode;
                    const url=mode==='unverify'?footerVerifyBtn.dataset.unverifyUrl:footerVerifyBtn.dataset.verifyUrl;
                    const questionId=Number(footerVerifyBtn.dataset.questionId||node.dataset.questionId||0);
                    if(!url||!questionId)return;
                    footerVerifyBtn.disabled=true;
                    try{
                        const response=await fetch(url,{method:'POST',headers:examAccessHeaders({'Content-Type':'application/json','Accept':'application/json','X-CSRF-TOKEN':csrfToken,'X-Requested-With':'XMLHttpRequest'}),body:JSON.stringify({question_id:questionId})});
                        const payload=await response.json().catch(()=>({}));
                        if(!response.ok||!payload.success)throw new Error('Verify toggle failed');
                        if(payload.exam_access_token)examAccessToken=payload.exam_access_token;
                        if(payload.exam_access_expires)examAccessExpires=payload.exam_access_expires;
                        if(payload.csrf_token)csrfToken=payload.csrf_token;
                        const badge=node.querySelector('[data-verify-badge]');
                        if(mode==='verify'){
                            node.dataset.verifyVerified='1';
                            if(badge){
                                badge.classList.remove('is-unverified');
                                badge.classList.add('is-verified');
                                badge.innerHTML='<i class="las la-check-circle" aria-hidden="true"></i> '+'@lang('Verified')';
                            }
                            notify('success','@lang('Question marked as verified.')');
                        }else{
                            node.dataset.verifyVerified='0';
                            if(badge){
                                badge.classList.remove('is-verified');
                                badge.classList.add('is-unverified');
                                badge.innerHTML='<i class="las la-exclamation-circle" aria-hidden="true"></i> '+'@lang('Unverified')';
                            }
                            notify('success','@lang('Question verification removed.')');
                        }
                        const navBtn=document.querySelector('.question-nav-item[data-go-to="'+current+'"]');
                        if(navBtn){
                            navBtn.classList.toggle('is-unverified',mode==='unverify');
                            if(mode==='unverify'){
                                navBtn.title='@lang('Unverified question')';
                                navBtn.setAttribute('aria-label','@lang('Question') '+(current+1)+', @lang('unverified')');
                            }else{
                                navBtn.removeAttribute('title');
                                navBtn.removeAttribute('aria-label');
                            }
                        }
                        syncFooterVerify(node);
                    }catch(error){
                        notify('error',mode==='unverify'?'@lang('Unable to unverify this question. Please try again.')':'@lang('Unable to verify this question. Please try again.')');
                    }
                    footerVerifyBtn.disabled=false;
                });
                function bindCurrent(){
                    const node=step();if(!node)return;
                    const multipleInputs=[...node.querySelectorAll('.answer-input[type="checkbox"]')];
                    const selectionLimit=Math.max(1,Number(node.dataset.requiredSelections)||2);
                    const checkedMultiple=multipleInputs.filter(input=>input.checked);
                    checkedMultiple.slice(selectionLimit).forEach(input=>{input.checked=false});
                    node.querySelectorAll('.answer-input').forEach(input=>{
                        input.disabled=committed.has(current);
                        input.addEventListener('change',()=>{
                            if(input.type==='checkbox'&&input.checked&&multipleInputs.filter(option=>option.checked).length>selectionLimit){input.checked=false;return}
                            if(hasAnswer())answeredIndexes.add(current);else answeredIndexes.delete(current);
                            refresh();persistSession()
                        })
                    });
                    bindImageViewers(node);syncFooterVerify(node);syncFooterSource(node);bindDrag();refresh();
                }
                async function loadQuestion(index,actionTitle='@lang('Loading question')'){
                    if(loading||index<0||index>=totalQuestions)return;
                    if(preventBack&&index<current)return;
                    if(!navigator.onLine){
                        setOfflineState(true,'@lang('No internet connection. Please reconnect before moving to the next question.')');
                        notify('error','@lang('No internet connection. Please reconnect and try again.')');
                        return;
                    }
                    if(index!==current)await recheckIndex(current,currentPayload(),!!step()?.querySelector('.drag-question'));
                    if(index!==current)attemptedIndexes.add(current);
                    if(index!==current&&requiredActionComplete())committed.add(current);
                    loading=true;container.classList.add('is-loading');refresh();showActionLoader(actionTitle,'@lang('Your exam is being saved and the question is loading.')');
                    try{
                        const saved=await persistSession(index);
                        if(!saved||!saved.success){
                            throw new Error('Save failed');
                        }
                        await waitForScorePaint();
                        const {response,payload}=await fetchJsonWithTimeout(questionUrl.replace('__INDEX__',String(index)),{headers:examAccessHeaders({Accept:'application/json','X-Requested-With':'XMLHttpRequest','Cache-Control':'no-cache'})},12000);
                        if(response.status===403||response.status===419){
                            window.location.reload();
                            return;
                        }
                        if(!response.ok)throw new Error('Question request failed');
                        setOfflineState(false);
                        container.innerHTML=payload.html;current=index;
                        if(payload.answered)answeredIndexes.add(index);else answeredIndexes.delete(index);
                        if(payload.revealed){revealed.add(index);committed.add(index)}
                        if(payload.live_score)updateScore(payload.live_score);
                        bindCurrent();
                        if(payload.revealed)await revealCurrent(true);
                        refresh(true);
                        await waitForScorePaint();
                    }catch(error){
                        const msg=error?.message==='Save failed'
                            ?'@lang('Unable to save your current answer. Please check your internet connection and try again.')'
                            :'@lang('Unable to load this question. Please check your internet connection and try again.')';
                        notify('error',msg);
                    }
                    finally{loading=false;container.classList.remove('is-loading');refresh();hideActionLoader()}
                }
                next.addEventListener('click',()=>{if(current>=totalQuestions-1){refresh();return}const canContinue=requiredActionComplete();loadQuestion(current+1,canContinue?'@lang('Loading next question')':'@lang('Skipping question')')});
                prev.addEventListener('click',()=>loadQuestion(current-1,'@lang('Loading previous question')'));
                mobileQuestionNavToggle?.addEventListener('click',()=>{
                    const isOpen=mobileQuestionNavDrawer?.hidden??true;
                    if(mobileQuestionNavDrawer)mobileQuestionNavDrawer.hidden=!isOpen;
                    mobileQuestionNavToggle.setAttribute('aria-expanded',String(isOpen));
                });
                nav.forEach(button=>button.addEventListener('click',()=>{
                    if(mobileQuestionNavDrawer)mobileQuestionNavDrawer.hidden=true;
                    mobileQuestionNavToggle?.setAttribute('aria-expanded','false');
                    loadQuestion(Number(button.dataset.goTo),'@lang('Opening question')');
                }));
                review.addEventListener('click',async()=>{
                    if(loading||submitting)return;
                    reviewed.has(current)?reviewed.delete(current):reviewed.add(current);
                    loading=true;refresh();showActionLoader('@lang('Saving review status')','@lang('Your exam progress is being saved.')');
                    try{await persistSession()}
                    finally{loading=false;refresh();hideActionLoader()}
                });
                showAnswer?.addEventListener('click',()=>revealCurrent(false));
                document.addEventListener('visibilitychange',()=>{
                    const wasPaused=timerPaused;
                    if(document.hidden&&!submitting&&!submittedByTimer){
                        setPaused(true,false);
                        showSecurityOverlay('visibility_hidden',{},false,false);
                        if(!wasPaused)persistSession();
                    }else{
                        updatePauseDialog();
                        renderClock();
                        if(wasPaused&&!document.hidden)persistSession();
                    }
                });
                function isExamContentTarget(target){
                    if(!examSecurityEnabled)return false;
                    const pageTarget=!target||target===document||target===document.body;
                    return Boolean(examSurface&&(pageTarget||examSurface.contains(target))&&!securityOverlay?.contains(target));
                }
                function handleBlockedInteraction(eventName,event,temporary=true){
                    if(eventName==='dragstart'&&event?.target?.closest('.drag-item'))return;
                    if(event)event.preventDefault();
                    showSecurityOverlay(eventName,{target:event?.target?.nodeName||null},temporary);
                }
                ['contextmenu','copy','cut','paste'].forEach(eventName=>{
                    document.addEventListener(eventName,event=>{
                        if(isExamContentTarget(event.target))handleBlockedInteraction(eventName,event,true);
                    },true);
                });
                document.addEventListener('keydown',event=>{
                    if(event.key==='Escape'&&!submitConfirmation?.hidden){hideSubmitConfirmation();return}
                    const key=String(event.key||'').toLowerCase();
                    const modifier=event.ctrlKey||event.metaKey;
                    const screenCaptureKey=isScreenCaptureKey(event);
                    const windowsScreenCaptureShortcut=isWindowsScreenCaptureShortcut(event);
                    if(screenCaptureKey||windowsScreenCaptureShortcut)lastScreenCaptureShortcutAt=Date.now();
                    const blocked=key==='f12'||screenCaptureKey||windowsScreenCaptureShortcut
                        ||(modifier&&['a','c','p','s','u','x'].includes(key))
                        ||(modifier&&event.shiftKey&&['i','j','c','s'].includes(key));
                    if(blocked&&isExamContentTarget(event.target)){
                        event.preventDefault();
                        event.stopPropagation();
                        const eventName=screenCaptureKey||windowsScreenCaptureShortcut
                            ?'screen_capture'
                            :(modifier&&key==='c'?'copy':modifier&&key==='x'?'cut':modifier&&key==='p'?'print_attempt':'shortcut_attempt');
                        const contentAttempt=['screen_capture','copy','cut','print_attempt'].includes(eventName);
                        if(contentAttempt){
                            setPaused(true,false);
                            showSecurityOverlay(eventName,{key,ctrl:event.ctrlKey,meta:event.metaKey,shift:event.shiftKey},false);
                            persistSession();
                        }else{
                            logSecurityEvent(eventName,{key,ctrl:event.ctrlKey,meta:event.metaKey,shift:event.shiftKey});
                        }
                    }
                },true);
                // Some operating systems expose PrintScreen on keyup only.
                // Keep a second lightweight hook so the protection notice and
                // dedicated screen-capture event still appear in that case.
                document.addEventListener('keyup',event=>{
                    const key=String(event.key||'').toLowerCase();
                    const screenCaptureKey=isScreenCaptureKey(event);
                    const windowsScreenCaptureShortcut=isWindowsScreenCaptureShortcut(event);
                    if(screenCaptureKey||windowsScreenCaptureShortcut)lastScreenCaptureShortcutAt=Date.now();
                    if(!screenCaptureKey||!isExamContentTarget(event.target)||submitting||submittedByTimer||securityOverlayOpen)return;
                    event.preventDefault();
                    setPaused(true,false);
                    showSecurityOverlay('screen_capture',{key,code:event.code||null},false);
                    persistSession();
                },true);
                window.addEventListener('beforeprint',()=>{
                    setPaused(true,false);
                    showSecurityOverlay('print_attempt',{},false);
                    persistSession();
                });
                window.addEventListener('blur',()=>{
                    if(!submitting&&!submittedByTimer){
                        const screenCaptureShortcut=Date.now()-lastScreenCaptureShortcutAt<1500;
                        const wasPaused=timerPaused;
                        setPaused(true,false);
                        showSecurityOverlay(screenCaptureShortcut?'screen_capture':'window_blur',screenCaptureShortcut?{source:'os_screenshot_shortcut'}:{},false,screenCaptureShortcut);
                        lastScreenCaptureShortcutAt=0;
                        if(!wasPaused)persistSession();
                    }
                });
                window.addEventListener('pagehide',()=>{
                    if(!submitting&&!submittedByTimer)persistSession();
                });
                window.addEventListener('beforeunload',()=>{
                    if(!submitting&&!submittedByTimer)persistSession();
                });
                resumeFromSecurityOverlay?.addEventListener('click',async()=>{
                    hideSecurityOverlay();
                    await handlePauseAction(false);
                });
                let devtoolsSuspected=false;
                window.setInterval(()=>{
                    const widthGap=Math.max(0,(window.outerWidth||0)-(window.innerWidth||0));
                    const suspected=widthGap>320&&!document.fullscreenElement&&document.visibilityState==='visible';
                    if(suspected&&!devtoolsSuspected&&!submitting&&!submittedByTimer){
                        devtoolsSuspected=true;
                        logSecurityEvent('devtools_suspected',{width_gap:widthGap});
                    }else if(!suspected){
                        devtoolsSuspected=false;
                    }
                },1500);
                async function submitExam(){
                    if(submitting)return;
                    if(!navigator.onLine){
                        setOfflineState(true,'@lang('No internet connection. Reconnect before submitting your exam.')');
                        notify('error','@lang('No internet connection. Please reconnect before submitting.')');
                        return;
                    }
                    submitting=true;
                    hideSubmitConfirmation();
                    attemptedIndexes.add(current);
                    showActionLoader('@lang('Submitting exam')','@lang('Your answers are being submitted.')');
                    form.querySelectorAll('button[type="submit"]').forEach(button=>{button.disabled=true;button.innerHTML='<i class="las la-spinner la-spin"></i> @lang('Submitting...')'});
                    await persistSession();
                    HTMLFormElement.prototype.submit.call(form);
                }
                submitConfirmation?.querySelectorAll('[data-submit-confirmation-cancel]').forEach(button=>button.addEventListener('click',hideSubmitConfirmation));
                confirmSubmitButton?.addEventListener('click',submitExam);
                form?.addEventListener('submit',async event=>{if(submittedByTimer){attemptedIndexes.add(current);showActionLoader('@lang('Submitting exam')','@lang('Your answers are being submitted.')');return}event.preventDefault();if(submitting)return;showSubmitConfirmation()});
                function tick(){if(secondsRemaining===null||secondsRemaining===undefined||timerPaused||syncHold||dragConfirmationPending)return;if(Number(secondsRemaining)<=0){if(!submittedByTimer){submittedByTimer=true;showActionLoader('@lang('Time is up')','@lang('Your exam is being submitted.')');persistSession().finally(()=>HTMLFormElement.prototype.submit.call(form))}return}secondsRemaining=Number(secondsRemaining)-1;renderClock();if(secondsRemaining%15===0)persistSession()}
                bindCurrent();renderClock();updatePauseDialog();if(timerPaused)persistSession();if(secondsRemaining!==null&&secondsRemaining!==undefined){tick();setInterval(tick,1000)}
                if(revealed.has(current))revealCurrent(false);
            })();
        </script>
@endpush
