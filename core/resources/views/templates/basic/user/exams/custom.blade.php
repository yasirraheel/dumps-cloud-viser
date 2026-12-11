@extends('Template::layouts.frontend')

@section('content')
    @php
        $examSettings = array_merge([
            'mode' => 'study',
            'question_order' => 'random',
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
                <div class="col-12 col-lg-10 col-xl-9">
                    <div class="custom--card">
                        <div class="card-header d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-2">
                            <div>
                                <span class="text--base fw-semibold">@lang('Custom Practice Studio')</span>
                                <h4 class="card-title mt-1">@lang('Custom Exam Builder')</h4>
                                <p class="text--white mb-0 mt-1">@lang('Combine exam banks, incorrect or marked pools, and keyword filters into one focused practice session.')</p>
                            </div>
                            <div class="text-md-end">
                                <span class="badge badge--base" id="customMatchBadge">@lang('0 questions matched')</span>
                            </div>
                        </div>

                        @if (!$hasActiveSubscription)
                            <div class="card-body">
                                <p class="text--white mb-3">@lang('An active subscription plan is required to build and launch custom exams.')</p>
                                <a href="{{ route('pricing') }}#pricing-plans" class="btn btn--base">@lang('View Plans')</a>
                            </div>
                        @elseif ($allowedExams->isEmpty())
                            <div class="card-body">
                                <p class="text--white mb-3">@lang('No exam banks are currently included in your plan.')</p>
                                <a href="{{ route('exams') }}" class="btn btn--base">@lang('Browse Exams')</a>
                            </div>
                        @else
                            <form action="{{ route('user.exam.custom.begin') }}" method="POST" id="customExamForm" data-exam-settings>
                                @csrf
                                <div class="card-body">
                                    <div class="mb-4">
                                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                                            <label class="form--label mb-0">@lang('1. Select Question Banks')</label>
                                            <div class="d-flex gap-2">
                                                <button type="button" class="btn btn--sm btn--dark" id="selectAllBanksBtn">@lang('Select All')</button>
                                                <button type="button" class="btn btn--sm btn--dark" id="clearAllBanksBtn">@lang('Clear')</button>
                                            </div>
                                        </div>
                                        <div class="row g-2">
                                            @foreach ($allowedExams as $bank)
                                                @php
                                                    $bankLimit = auth()->user()->plan?->questionLimitForExam($bank) ?? $bank->activeQuestionCount();
                                                @endphp
                                                <div class="col-12 col-md-6">
                                                    <div class="form--switch base justify-content-start flex-nowrap">
                                                        <input class="form-check-input custom-bank-checkbox" type="checkbox" name="exam_ids[]" value="{{ $bank->id }}" id="bank_{{ $bank->id }}" @checked(in_array($bank->id, (array) old('exam_ids', [])))>
                                                        <label class="form-check-label" for="bank_{{ $bank->id }}">
                                                            {{ __($bank->title) }} <small class="text--base">({{ $bankLimit }} Qs)</small>
                                                        </label>
                                                    </div>
                                                </div>
                                            @endforeach
                                        </div>
                                    </div>

                                    <div class="mb-4">
                                        <label class="form--label">@lang('2. Smart Review Pools')</label>
                                        <div class="row g-3">
                                            <div class="col-12 col-md-4">
                                                <div class="form--switch base justify-content-start flex-nowrap">
                                                    <input class="form-check-input custom-filter-input" type="checkbox" name="include_incorrect" value="1" id="includeIncorrect" @checked(old('include_incorrect'))>
                                                    <label class="form-check-label" for="includeIncorrect">@lang('Incorrect') ({{ $incorrectPoolCount }})</label>
                                                </div>
                                            </div>
                                            <div class="col-12 col-md-4">
                                                <div class="form--switch base justify-content-start flex-nowrap">
                                                    <input class="form-check-input custom-filter-input" type="checkbox" name="include_marked" value="1" id="includeMarked" @checked(old('include_marked'))>
                                                    <label class="form-check-label" for="includeMarked">@lang('Marked / Flagged') ({{ $markedPoolCount }})</label>
                                                </div>
                                            </div>
                                            <div class="col-12 col-md-4">
                                                <div class="form--switch base justify-content-start flex-nowrap">
                                                    <input class="form-check-input custom-filter-input" type="checkbox" name="exclude_correct" value="1" id="excludeCorrect" @checked(old('exclude_correct'))>
                                                    <label class="form-check-label" for="excludeCorrect">@lang('Exclude mastered')</label>
                                                </div>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="mb-4">
                                        <label class="form--label" for="customKeywordsInput">@lang('3. Keyword Filter (Optional)')</label>
                                        <textarea class="form--control custom-filter-input" name="keywords" id="customKeywordsInput" rows="2" placeholder="@lang('e.g. ospf area 0, bgp neighbor, vlan trunk')">{{ old('keywords') }}</textarea>
                                        <small class="text--white exam-settings-note">@lang('Separate OR groups with commas, semicolons, or new lines. Words inside one group must all match as whole words. If no bank is checked, keywords search across all allowed banks.')</small>
                                    </div>

                                    @php
                                        $limitOptions = [
                                            'all' => __('All matched questions'),
                                            '10'  => __('Up to 10 questions'),
                                            '25'  => __('Up to 25 questions'),
                                            '50'  => __('Up to 50 questions'),
                                            '75'  => __('Up to 75 questions'),
                                            '100' => __('Up to 100 questions'),
                                            '120' => __('Up to 120 questions'),
                                        ];
                                        $selectedLimit = (string) old('question_limit', 'all');
                                        $selectedLimitLabel = $limitOptions[$selectedLimit] ?? $limitOptions['all'];
                                    @endphp
                                    <div class="mb-4">
                                        <label class="form--label" for="questionLimitLabel">@lang('4. Question Count Limit')</label>
                                        <input type="hidden" name="question_limit" id="questionLimitValue" value="{{ $selectedLimit }}">
                                        <div class="row g-2 align-items-center">
                                            <div class="col-12 col-md-5">
                                                <div class="retake-action">
                                                    <button type="button" class="btn form--control sm-style retake-menu-trigger text-start justify-content-start w-100" id="questionLimitTrigger" data-menu-align="start" aria-expanded="false" aria-controls="questionLimitMenu">
                                                        <span id="questionLimitLabel">{{ $selectedLimitLabel }}</span><i class="las la-angle-down" aria-hidden="true"></i>
                                                    </button>
                                                    <div class="dropdown-menu retake-menu" id="questionLimitMenu" hidden>
                                                        @foreach ($limitOptions as $optVal => $optLabel)
                                                            <button type="button" class="dropdown-item {{ $selectedLimit === (string) $optVal ? 'text--base' : '' }}" data-limit-value="{{ $optVal }}" data-limit-label="{{ $optLabel }}">
                                                                <i class="las la-list-ol" aria-hidden="true"></i><span>{{ $optLabel }}</span>
                                                            </button>
                                                        @endforeach
                                                    </div>
                                                </div>
                                            </div>
                                            <div class="col-12 col-md-7">
                                                <small class="text--white exam-settings-note" id="customPreviewSummary">@lang('Select banks, pools, or enter keywords to preview matching questions.')</small>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="mb-4">
                                        <label class="form--label">@lang('5. Exam mode')</label>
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
                                        <small class="text--white exam-settings-note exam-settings-note--simulation" id="simulationNote" @if ($examSettings['mode'] !== 'simulation') hidden @endif>@lang('Simulation mode enforces your configured simulation timer and answer visibility rules on the matched question pool.')</small>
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
                                    </div>

                                    <div class="mb-3">
                                        <h6 class="text--base mb-2">@lang('Question order & display')</h6>
                                        <input type="hidden" name="question_order" id="questionOrder" value="{{ $examSettings['question_order'] }}">
                                        <div class="row g-3">
                                            <div class="col-12 col-md-6"><div class="form--switch base justify-content-start flex-nowrap"><input class="form-check-input" type="checkbox" id="randomizeQuestions" @checked($examSettings['question_order'] === 'random' || ($examSettings['mode'] === 'simulation' && $simulationSettings['force_random_questions']))><label class="form-check-label" for="randomizeQuestions">@lang('Randomize question order')</label></div></div>
                                            <div class="col-12 col-md-6"><div class="form--switch base justify-content-start flex-nowrap"><input class="form-check-input" type="checkbox" name="randomize_options" value="1" id="randomizeOptions" @checked($examSettings['mode'] === 'simulation' ? $simulationSettings['default_randomize_options'] : $examSettings['randomize_options'])><label class="form-check-label" for="randomizeOptions">@lang('Randomize answer options')</label></div></div>
                                            <div class="col-12 col-md-6"><div class="form--switch base justify-content-start flex-nowrap"><input class="form-check-input" type="checkbox" name="show_score_live" value="1" id="showLiveScore" @checked($examSettings['mode'] === 'simulation' ? $simulationSettings['default_live_score'] : $examSettings['show_score_live'])><label class="form-check-label" for="showLiveScore">@lang('Show live score and percentage')</label></div></div>
                                            <div class="col-12 col-md-6" id="preventBackRow"><div class="form--switch base justify-content-start flex-nowrap"><input class="form-check-input" type="checkbox" name="prevent_back" value="1" id="preventBackToggle" @checked($examSettings['mode'] === 'simulation' ? $simulationSettings['prevent_back'] : ($examSettings['prevent_back'] ?? false))><label class="form-check-label" for="preventBackToggle">@lang('Cannot go back to previous questions')</label></div></div>
                                            <div class="col-12 col-md-6" id="simulationFullRow" @if ($examSettings['mode'] !== 'simulation') hidden @endif><div class="form--switch base justify-content-start flex-nowrap"><input class="form-check-input" type="checkbox" name="simulation_full" value="1" id="simulationFullToggle" @checked($examSettings['simulation_full'] ?? false)><label class="form-check-label" for="simulationFullToggle">@lang('Use 100% questions (full bank)')</label></div></div>
                                            <div class="col-12 col-md-6"><div class="form--switch base justify-content-start flex-nowrap"><input class="form-check-input" type="checkbox" name="include_show_answer" value="1" id="includeShowAnswer" @checked($examSettings['mode'] === 'simulation' ? $simulationSettings['default_show_answer'] : $examSettings['include_show_answer'])><label class="form-check-label" for="includeShowAnswer">@lang('Include Show Answer button')</label></div></div>
                                        </div>
                                    </div>
                                </div>

                                <div class="card-footer d-flex flex-column flex-sm-row justify-content-end gap-2 px-3 pb-3 pt-2">
                                    <a href="{{ route('exams') }}" class="btn btn--dark">@lang('Cancel')</a>
                                    <button type="submit" class="btn btn--base d-inline-flex align-items-center justify-content-center gap-2" id="startCustomExamBtn"><span>@lang('Start Custom Exam')</span><i class="las la-arrow-right lh-1" aria-hidden="true"></i></button>
                                </div>
                            </form>
                        @endif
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
            const form = document.getElementById('customExamForm');
            if (!form) return;

            const previewUrl = @json(route('user.exam.custom.preview'));
            const csrfToken = @json(csrf_token());
            const matchBadge = document.getElementById('customMatchBadge');
            const previewSummary = document.getElementById('customPreviewSummary');
            const startBtn = document.getElementById('startCustomExamBtn');
            const bankCheckboxes = document.querySelectorAll('.custom-bank-checkbox');
            const filterInputs = document.querySelectorAll('.custom-filter-input, .custom-bank-checkbox');
            const selectAllBtn = document.getElementById('selectAllBanksBtn');
            const clearAllBtn = document.getElementById('clearAllBanksBtn');

            const modeValue = document.getElementById('examModeValue');
            const modeButtons = document.querySelectorAll('[data-exam-mode]');
            const timerValue = document.getElementById('timerValue');
            const timerLabel = document.getElementById('timerLabel');
            const timerTrigger = document.getElementById('timerTrigger');
            const timerMenu = document.getElementById('examTimerMenu');
            const limitValue = document.getElementById('questionLimitValue');
            const limitLabel = document.getElementById('questionLimitLabel');
            const limitTrigger = document.getElementById('questionLimitTrigger');
            const limitMenu = document.getElementById('questionLimitMenu');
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
                if (simulationNote) simulationNote.hidden = !simulation;
                const preventBackRow = document.getElementById('preventBackRow');
                if (preventBackRow) preventBackRow.hidden = false;

                if (simulation) {
                    if (simulationSettings.force_random_questions) {
                        randomizeQuestions.checked = true;
                        questionOrder.value = 'random';
                    }
                    randomizeQuestions.disabled = !!simulationSettings.force_random_questions;
                    randomizeOptions.disabled = !simulationSettings.allow_randomize_options;
                    randomizeOptions.checked = !!simulationSettings.default_randomize_options;
                    showLiveScore.disabled = !simulationSettings.allow_live_score;
                    showLiveScore.checked = !!simulationSettings.default_live_score;
                    includeShowAnswer.disabled = !simulationSettings.allow_show_answer;
                    includeShowAnswer.checked = !!simulationSettings.default_show_answer;
                    const preventBackToggle = document.getElementById('preventBackToggle');
                    if (preventBackToggle) { preventBackToggle.checked = !!simulationSettings.prevent_back; preventBackToggle.disabled = true; }
                    const simulationFullRow = document.getElementById('simulationFullRow');
                    if (simulationFullRow) simulationFullRow.hidden = false;
                    timerValue.value = simulationSettings.timer || 'ccna_120';
                    timerLabel.textContent = timerLabels[timerValue.value] || timerLabels.ccna_120;
                    timerTrigger.disabled = true;
                    window.ExamDropdown?.closeMenu(timerMenu, timerTrigger);
                } else {
                    randomizeQuestions.disabled = false;
                    randomizeOptions.disabled = false;
                    showLiveScore.disabled = false;
                    includeShowAnswer.disabled = false;
                    timerTrigger.disabled = false;
                    randomizeQuestions.checked = !!studyDefaults.randomizeQuestions;
                    questionOrder.value = randomizeQuestions.checked ? 'random' : 'original';
                    randomizeOptions.checked = !!studyDefaults.randomizeOptions;
                    showLiveScore.checked = !!studyDefaults.showLiveScore;
                    includeShowAnswer.checked = !!studyDefaults.includeShowAnswer;
                    const preventBackToggle = document.getElementById('preventBackToggle');
                    if (preventBackToggle) { preventBackToggle.checked = !!studyDefaults.preventBack; preventBackToggle.disabled = false; }
                    const simulationFullRow = document.getElementById('simulationFullRow');
                    if (simulationFullRow) simulationFullRow.hidden = true;
                    timerValue.value = studyDefaults.timer || 'not_timed';
                    timerLabel.textContent = studyDefaults.timerLabel || timerLabels.not_timed;
                }
            };

            modeButtons.forEach((button) => {
                button.addEventListener('click', () => applyMode(button.dataset.examMode));
            });

            randomizeQuestions?.addEventListener('change', () => {
                questionOrder.value = randomizeQuestions.checked ? 'random' : 'original';
            });

            timerMenu?.querySelectorAll('[data-timer-value]').forEach((option) => {
                option.addEventListener('click', () => {
                    timerValue.value = option.dataset.timerValue;
                    timerLabel.textContent = option.dataset.timerLabel;
                    timerMenu.querySelectorAll('.dropdown-item').forEach((item) => item.classList.remove('text--base'));
                    option.classList.add('text--base');
                    window.ExamDropdown?.closeMenu(timerMenu, timerTrigger);
                });
            });

            applyMode(modeValue?.value || 'study');

            let previewTimer = null;
            const refreshPreview = async () => {
                const payload = new FormData(form);
                try {
                    const response = await fetch(previewUrl, {
                        method: 'POST',
                        headers: {
                            'X-CSRF-TOKEN': csrfToken,
                            'Accept': 'application/json',
                        },
                        body: payload,
                    });
                    const data = await response.json();
                    if (!response.ok || !data.ok) {
                        throw new Error(data.message || 'Could not preview questions.');
                    }
                    const matched = Number(data.matched_count || 0);
                    const finalCount = Number(data.final_count || 0);
                    matchBadge.textContent = matched + (matched === 1 ? ' question matched' : ' questions matched');
                    previewSummary.textContent = matched > 0
                        ? (finalCount < matched
                            ? `Ready to start with ${finalCount} of ${matched} matched questions.`
                            : `Ready to start with ${matched} matched questions.`)
                        : 'No questions matched yet. Select banks, pools, or keywords.';
                    if (startBtn) startBtn.disabled = matched < 1;
                } catch (error) {
                    if (typeof notify === 'function') {
                        notify('error', error.message || 'Preview failed.');
                    }
                }
            };

            const queuePreview = () => {
                window.clearTimeout(previewTimer);
                previewTimer = window.setTimeout(refreshPreview, 240);
            };

            filterInputs.forEach((input) => {
                input.addEventListener('change', queuePreview);
                if (input.tagName === 'TEXTAREA' || input.tagName === 'INPUT' && input.type === 'text') {
                    input.addEventListener('input', queuePreview);
                }
            });

            limitMenu?.querySelectorAll('[data-limit-value]').forEach((option) => {
                option.addEventListener('click', () => {
                    if (limitValue && limitLabel) {
                        limitValue.value = option.dataset.limitValue;
                        limitLabel.textContent = option.dataset.limitLabel;
                        limitMenu.querySelectorAll('.dropdown-item').forEach((item) => item.classList.remove('text--base'));
                        option.classList.add('text--base');
                    }
                    limitMenu.hidden = true;
                    limitTrigger?.setAttribute('aria-expanded', 'false');
                    queuePreview();
                });
            });

            selectAllBtn?.addEventListener('click', () => {
                bankCheckboxes.forEach((cb) => { cb.checked = true; });
                queuePreview();
            });

            clearAllBtn?.addEventListener('click', () => {
                bankCheckboxes.forEach((cb) => { cb.checked = false; });
                queuePreview();
            });

            refreshPreview();
        });
    </script>
@endpush
