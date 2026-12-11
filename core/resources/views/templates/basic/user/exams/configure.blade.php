@extends('Template::layouts.frontend')

@section('content')
    @php
        $examSettings = array_merge([
            'mode' => 'study',
            'question_order' => 'original',
            'randomize_options' => false,
            'show_score_live' => true,
            'include_show_answer' => true,
            'timer' => 'not_timed',
        ], $examSettings ?? []);
        $simulationSettings = \App\Support\ExamSimulationSettings::normalize($simulationSettings ?? []);
        $timerLabels = [
            'not_timed' => __('No timer'),
            'ccna_120' => __('120 minutes'),
            '90_mins' => __('90 minutes'),
            '60_mins' => __('60 minutes'),
            '30s_per_q' => __('30 seconds per question'),
            '60s_per_q' => __('60 seconds per question'),
            '90s_per_q' => __('90 seconds per question'),
        ];
        $selectedTimerLabel = $timerLabels[$examSettings['timer']] ?? $timerLabels['not_timed'];
    @endphp
    <section class="exam-section my-60">
        <div class="container">
            <div class="row justify-content-center">
                <div class="col-12 col-lg-10 col-xl-8">
                    <div class="custom--card">
                        <div class="card-header">
                            <span class="text--base fw-semibold">{{ __($exam->category?->name ?? 'Exam') }}</span>
                            <h4 class="card-title mt-1">{{ __($exam->title) }}</h4>
                            <p class="text--white mb-0 mt-1">{{ $questionCount }} @lang('allowed questions')@if (($availableQuestionCount ?? $questionCount) > $questionCount) @lang('of') {{ $availableQuestionCount }} @lang('available')@endif · {{ getAmount($exam->pass_percentage) }}% @lang('pass mark')</p>
                        </div>

                        <form action="{{ route('user.exam.begin', $exam->slug) }}" method="POST" data-exam-settings>
                            @csrf
                            <div class="card-body">
                                <div class="mb-4">
                                    <label class="form--label">@lang('Exam mode')</label>
                                    <input type="hidden" name="mode" id="examModeValue" value="{{ $examSettings['mode'] }}">
                                    <div class="row g-2">
                                        <div class="col-12 col-md-6">
                                            <button type="button" class="btn w-100 text-start exam-mode-option {{ $examSettings['mode'] === 'study' ? 'is-active text--base' : '' }}" data-exam-mode="study" aria-pressed="{{ $examSettings['mode'] === 'study' ? 'true' : 'false' }}">
                                                <i class="las la-book-open me-1" aria-hidden="true"></i><span>@lang('Study mode')</span>
                                            </button>
                                        </div>
                                        <div class="col-12 col-md-6">
                                            @if ($simulationAllowed)
                                                <button type="button" class="btn w-100 text-start exam-mode-option {{ $examSettings['mode'] === 'simulation' ? 'is-active text--base' : '' }}" data-exam-mode="simulation" aria-pressed="{{ $examSettings['mode'] === 'simulation' ? 'true' : 'false' }}">
                                                    <i class="las la-stopwatch me-1" aria-hidden="true"></i><span>@lang('Simulation mode')</span>
                                                </button>
                                            @else
                                                <a class="btn w-100 text-start exam-mode-option is-locked" href="{{ route('pricing') }}#pricing-plans">
                                                    <i class="las la-lock me-1" aria-hidden="true"></i><span>@lang('Simulation mode')</span><small class="ms-1">@lang('Upgrade plan')</small>
                                                </a>
                                            @endif
                                        </div>
                                    </div>
                                    <small class="text--white exam-settings-note exam-settings-note--simulation" id="simulationNote" @if ($examSettings['mode'] !== 'simulation') hidden @endif>@if ($exam->isAggregate()){{ __('Simulation selects :min% to :max% random questions from the complete pool.', ['min' => $simulationSettings['question_min'], 'max' => $simulationSettings['question_max']]) }}@else{{ __('Simulation selects :min% to :max% random questions from this bank.', ['min' => $simulationSettings['question_min'], 'max' => $simulationSettings['question_max']]) }}@endif</small>
                                </div>

                                <div class="mb-4">
                                    <label class="form--label" for="timerLabel">@lang('Timer')</label>
                                    <input type="hidden" name="timer" id="timerValue" value="{{ $examSettings['timer'] }}">
                                    <div class="row">
                                        <div class="col-12 col-md-6">
                                            <div class="retake-action">
                                                <button type="button" class="btn form--control sm-style retake-menu-trigger text-start justify-content-start w-100" id="timerTrigger" data-menu-align="start" aria-expanded="false" aria-controls="examTimerMenu">
                                                    <span id="timerLabel">{{ $selectedTimerLabel }}</span><i class="las la-angle-down" aria-hidden="true"></i>
                                                </button>
                                                <div class="dropdown-menu retake-menu" id="examTimerMenu" hidden>
                                                    <button type="button" class="dropdown-item {{ $examSettings['timer'] === 'not_timed' ? 'text--base' : '' }}" data-timer-value="not_timed" data-timer-label="@lang('No timer')"><i class="las la-stopwatch" aria-hidden="true"></i><span>@lang('No timer')</span></button>
                                                    <button type="button" class="dropdown-item {{ $examSettings['timer'] === 'ccna_120' ? 'text--base' : '' }}" data-timer-value="ccna_120" data-timer-label="@lang('120 minutes')"><i class="las la-stopwatch" aria-hidden="true"></i><span>@lang('120 minutes')</span></button>
                                                    <button type="button" class="dropdown-item {{ $examSettings['timer'] === '90_mins' ? 'text--base' : '' }}" data-timer-value="90_mins" data-timer-label="@lang('90 minutes')"><i class="las la-stopwatch" aria-hidden="true"></i><span>@lang('90 minutes')</span></button>
                                                    <button type="button" class="dropdown-item {{ $examSettings['timer'] === '60_mins' ? 'text--base' : '' }}" data-timer-value="60_mins" data-timer-label="@lang('60 minutes')"><i class="las la-stopwatch" aria-hidden="true"></i><span>@lang('60 minutes')</span></button>
                                                    <button type="button" class="dropdown-item {{ $examSettings['timer'] === '30s_per_q' ? 'text--base' : '' }}" data-timer-value="30s_per_q" data-timer-label="@lang('30 seconds per question')"><i class="las la-hourglass-half" aria-hidden="true"></i><span>@lang('30 seconds per question')</span></button>
                                                    <button type="button" class="dropdown-item {{ $examSettings['timer'] === '60s_per_q' ? 'text--base' : '' }}" data-timer-value="60s_per_q" data-timer-label="@lang('60 seconds per question')"><i class="las la-hourglass-half" aria-hidden="true"></i><span>@lang('60 seconds per question')</span></button>
                                                    <button type="button" class="dropdown-item {{ $examSettings['timer'] === '90s_per_q' ? 'text--base' : '' }}" data-timer-value="90s_per_q" data-timer-label="@lang('90 seconds per question')"><i class="las la-hourglass-half" aria-hidden="true"></i><span>@lang('90 seconds per question')</span></button>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                    <small class="text--white exam-settings-note">@lang('The configured simulation timer is distributed across the full bank and scaled to the questions allowed by your plan.')</small>
                                </div>

                                <div class="mb-3">
                                    <h6 class="text--base mb-2">@lang('Question order')</h6>
                                    <input type="hidden" name="question_order" id="questionOrder" value="{{ $examSettings['question_order'] }}">
                                    <div class="form--switch base justify-content-start flex-nowrap">
                                        <input class="form-check-input" type="checkbox" id="randomizeQuestions" @checked($examSettings['question_order'] === 'random' || ($examSettings['mode'] === 'simulation' && $simulationSettings['force_random_questions']))>
                                        <label class="form-check-label" for="randomizeQuestions">@lang('Randomize question order')</label>
                                    </div>
                                </div>

                                <div class="mb-3" id="preventBackRow">
                                    <div class="form--switch base justify-content-start flex-nowrap">
                                        <input class="form-check-input" type="checkbox" name="prevent_back" value="1" id="preventBackToggle" @checked($examSettings['mode'] === 'simulation' ? $simulationSettings['prevent_back'] : ($examSettings['prevent_back'] ?? false))>
                                        <label class="form-check-label" for="preventBackToggle">@lang('Cannot go back to previous questions')</label>
                                    </div>
                                </div>
                                <div class="mb-3" id="simulationFullRow" @if ($examSettings['mode'] !== 'simulation') hidden @endif>
                                    <div class="form--switch base justify-content-start flex-nowrap">
                                        <input class="form-check-input" type="checkbox" name="simulation_full" value="1" id="simulationFullToggle" @checked($examSettings['simulation_full'] ?? false)>
                                        <label class="form-check-label" for="simulationFullToggle">@lang('Use 100% questions (full bank)')</label>
                                    </div>
                                </div>
                                <div class="mb-3">
                                    <h6 class="text--base mb-2">@lang('Answer and score display')</h6>
                                    <div class="row g-3">
                                        <div class="col-12 col-md-6"><div class="form--switch base justify-content-start flex-nowrap"><input class="form-check-input" type="checkbox" name="randomize_options" value="1" id="randomizeOptions" @checked($examSettings['mode'] === 'simulation' ? $simulationSettings['default_randomize_options'] : $examSettings['randomize_options'])><label class="form-check-label" for="randomizeOptions">@lang('Randomize answer options')</label></div></div>
                                        <div class="col-12 col-md-6"><div class="form--switch base justify-content-start flex-nowrap"><input class="form-check-input" type="checkbox" name="show_score_live" value="1" id="showLiveScore" @checked($examSettings['mode'] === 'simulation' ? $simulationSettings['default_live_score'] : $examSettings['show_score_live'])><label class="form-check-label" for="showLiveScore">@lang('Show live score and percentage')</label></div></div>
                                        <div class="col-12 col-md-6"><div class="form--switch base justify-content-start flex-nowrap"><input class="form-check-input" type="checkbox" name="include_show_answer" value="1" id="includeShowAnswer" @checked($examSettings['mode'] === 'simulation' ? $simulationSettings['default_show_answer'] : $examSettings['include_show_answer'])><label class="form-check-label" for="includeShowAnswer">@lang('Include Show Answer button')</label></div></div>
                                    </div>
                                </div>
                            </div>

                            <div class="card-footer d-flex flex-column flex-sm-row justify-content-end gap-2 px-3 pb-3 pt-2">
                                <a href="{{ route('user.exam.history') }}" class="btn btn--dark">@lang('Cancel')</a>
                                <button type="submit" class="btn btn--base">@lang('Start exam') <i class="las la-arrow-right" aria-hidden="true"></i></button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </section>
@endsection

@push('script')
    <script src="{{ asset('assets/templates/basic/js/exam-dropdown.js') }}" defer></script>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const modeValue = document.getElementById('examModeValue');
            const modeButtons = document.querySelectorAll('[data-exam-mode]');
            const timerValue = document.getElementById('timerValue');
            const timerLabel = document.getElementById('timerLabel');
            const timerTrigger = document.getElementById('timerTrigger');
            const timerMenu = document.getElementById('examTimerMenu');
            const randomizeQuestions = document.getElementById('randomizeQuestions');
            const questionOrder = document.getElementById('questionOrder');
            const randomizeOptions = document.getElementById('randomizeOptions');
            const showLiveScore = document.getElementById('showLiveScore');
            const includeShowAnswer = document.getElementById('includeShowAnswer');
            const simulationNote = document.getElementById('simulationNote');
            const simulationSettings = @json($simulationSettings);
            const timerLabels = @json($timerLabels);
            const studyDefaults = {
                timer: timerValue?.value,
                timerLabel: timerLabel?.textContent,
                randomizeQuestions: randomizeQuestions?.checked,
                randomizeOptions: randomizeOptions?.checked,
                showLiveScore: showLiveScore?.checked,
                includeShowAnswer: includeShowAnswer?.checked,
                preventBack: document.getElementById('preventBackToggle')?.checked,
            };

            const applyMode = (mode) => {
                const simulation = mode === 'simulation';
                modeValue.value = mode;
                modeButtons.forEach((button) => {
                    const active = button.dataset.examMode === mode;
                    button.classList.toggle('is-active', active);
                    button.classList.toggle('text--base', active);
                    button.setAttribute('aria-pressed', active ? 'true' : 'false');
                });
                simulationNote.hidden = !simulation;
                const preventBackRow = document.getElementById('preventBackRow');
                if (preventBackRow) preventBackRow.hidden = false;
                if (timerTrigger) {
                    timerTrigger.disabled = simulation;
                    if (simulation && timerMenu) {
                        timerMenu.hidden = true;
                        timerMenu.classList.remove('show');
                        timerTrigger.setAttribute('aria-expanded', 'false');
                    }
                }

                if (simulation) {
                    timerValue.value = simulationSettings.timer;
                    timerLabel.textContent = timerLabels[simulationSettings.timer] || timerLabel.textContent;
                    randomizeQuestions.checked = simulationSettings.force_random_questions ? true : randomizeQuestions.checked;
                    questionOrder.value = simulationSettings.force_random_questions ? 'random' : (randomizeQuestions.checked ? 'random' : 'original');
                    randomizeOptions.checked = simulationSettings.default_randomize_options;
                    showLiveScore.checked = simulationSettings.default_live_score;
                    includeShowAnswer.checked = simulationSettings.default_show_answer;
                    const preventBackToggle = document.getElementById('preventBackToggle');
                    if (preventBackToggle) { preventBackToggle.checked = !!simulationSettings.prevent_back; preventBackToggle.disabled = true; }
                    const simulationFullRow = document.getElementById('simulationFullRow');
                    if (simulationFullRow) simulationFullRow.hidden = false;
                    randomizeQuestions.disabled = simulationSettings.force_random_questions;
                    randomizeOptions.disabled = !simulationSettings.allow_randomize_options;
                    showLiveScore.disabled = !simulationSettings.allow_live_score;
                    includeShowAnswer.disabled = !simulationSettings.allow_show_answer;
                } else {
                    timerValue.value = studyDefaults.timer;
                    timerLabel.textContent = studyDefaults.timerLabel;
                    randomizeQuestions.checked = studyDefaults.randomizeQuestions;
                    questionOrder.value = randomizeQuestions.checked ? 'random' : 'original';
                    randomizeOptions.checked = studyDefaults.randomizeOptions;
                    showLiveScore.checked = studyDefaults.showLiveScore;
                    includeShowAnswer.checked = studyDefaults.includeShowAnswer;
                    const preventBackToggle = document.getElementById('preventBackToggle');
                    if (preventBackToggle) { preventBackToggle.checked = !!studyDefaults.preventBack; preventBackToggle.disabled = false; }
                    const simulationFullRow = document.getElementById('simulationFullRow');
                    if (simulationFullRow) simulationFullRow.hidden = true;
                    randomizeQuestions.disabled = false;
                    randomizeOptions.disabled = false;
                    showLiveScore.disabled = false;
                    includeShowAnswer.disabled = false;
                }
            };

            modeButtons.forEach((button) => button.addEventListener('click', () => applyMode(button.dataset.examMode)));
            randomizeQuestions?.addEventListener('change', () => {
                if (modeValue.value !== 'simulation') questionOrder.value = randomizeQuestions.checked ? 'random' : 'original';
            });
            applyMode(modeValue.value || 'study');
        });
    </script>
@endpush
