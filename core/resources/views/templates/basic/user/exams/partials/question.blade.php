@php
    $optionLetters = range('A', 'Z');
    $type = $question->question_type ?? 'single_choice';
    $answerData = is_array($question->answer_data) ? $question->answer_data : [];
    $requiredSelectionCount = $type === 'multiple_selection'
        ? \App\Support\ExamScoreCalculator::requiredSelectionCount($question)
        : 1;
    $dragItems = $answerData['items'] ?? [];
    $dragTargets = $answerData['targets'] ?? [];
    $savedOptionIds = is_array($savedAnswer) ? array_map('intval', $savedAnswer) : (($savedAnswer !== null && $savedAnswer !== '') ? [(int) $savedAnswer] : []);
    $questionTitle = (string) $question->title;
    $questionTitleLines = preg_split('/\\R/u', trim($questionTitle)) ?: [];
    $nonEmptyQuestionTitleLines = array_values(array_filter(array_map('trim', $questionTitleLines), static fn ($line) => $line !== ''));
    $hasQuestionTitleListBreaks = preg_match('/\\R\\s*\\R/u', $questionTitle) === 1;
    $hasQuestionTitleListMarkers = preg_match('/(?:^|\\R)\\s*(?:\\*|•|-)\\s+\\S/u', $questionTitle) === 1;
    $questionTitleIsList = count($nonEmptyQuestionTitleLines) >= 4 && ($hasQuestionTitleListBreaks || $hasQuestionTitleListMarkers);
    $questionTitleIntro = $questionTitleIsList ? array_shift($nonEmptyQuestionTitleLines) : null;
    $questionTitleOutro = $questionTitleIsList ? array_pop($nonEmptyQuestionTitleLines) : null;
    $questionTitleItems = $questionTitleIsList
        ? array_map(static fn ($line) => preg_replace('/^(?:\\*|•|-)\\s*/u', '', $line), $nonEmptyQuestionTitleLines)
        : [];
    $canViewOriginalSource = (bool) (auth()->user()?->can_view_original_source ?? false);
    $originalSourceImage = $canViewOriginalSource ? $question->original_source_image : null;
    if ($canViewOriginalSource && !$originalSourceImage && $type === 'drag_drop' && ($exam->title ?? null) === 'Drag & Drop Special Bank') {
        $sourceOrder = (int) ($question->sort_order ?? 0);
        if ($sourceOrder >= 1 && $sourceOrder <= 21) {
            $originalSourceImage = "original_sources/d{$sourceOrder}.png";
        }
    }
    $originalSourceUrl = $originalSourceImage
        ? (\Illuminate\Support\Str::startsWith($originalSourceImage, ['http://', 'https://']) ? $originalSourceImage : asset($originalSourceImage))
        : null;
    $isVerified = !empty($question->verified_at);
    $verifierName = null;
    $verifiedAtLabel = null;
    if ($isVerified) {
        $verifiedAtLabel = $question->verified_at instanceof \Carbon\Carbon
            ? $question->verified_at->format('d M Y, h:i A')
            : (string) $question->verified_at;
        if ($canViewOriginalSource && !empty($question->verified_by)) {
            $verifierUser = \App\Models\User::whereKey($question->verified_by)->first(['firstname', 'lastname', 'username']);
            if ($verifierUser) {
                $verifierName = trim(($verifierUser->firstname ?? '') . ' ' . ($verifierUser->lastname ?? '')) ?: ($verifierUser->username ?? null);
            }
        }
    }
@endphp

<article class="exam-step exam-question-card is-active" data-index="{{ $questionIndex }}" data-question-id="{{ $question->id }}" data-question-type="{{ $type }}" data-required-selections="{{ $requiredSelectionCount }}" id="question-{{ $question->id }}">
    <div class="exam-question-meta"><span class="exam-question-number">{{ $questionIndex + 1 }}</span>@if ((int) ($question->sort_order ?? 0) > 0)<span class="question-original-order">@lang('Original') #{{ (int) $question->sort_order }}</span>@endif<span class="question-type-badge">{{ ucwords(str_replace('_', ' ', $type)) }}</span>@if (!empty($question->duplicate_reference))<span class="question-type-badge">{{ $question->duplicate_reference }}</span>@endif @if ($isVerified)<span class="question-verify-badge is-verified" data-verify-badge><i class="las la-check-circle" aria-hidden="true"></i> @lang('Verified')</span>@else<span class="question-verify-badge is-unverified" data-verify-badge><i class="las la-exclamation-circle" aria-hidden="true"></i> @lang('Unverified')</span>@endif</div>
    @if ($canViewOriginalSource)
        <div class="exam-verify-row" data-verify-row>
            @if ($isVerified)
                <span class="exam-verify-meta">@lang('Verified by') {{ $verifierName ?: __('Unknown') }}@if ($verifiedAtLabel) &middot; {{ $verifiedAtLabel }}@endif</span>
                @if (!empty($unverifyUrl))
                    <button type="button" class="btn btn--sm btn-outline--danger" data-unverify-question="{{ $question->id }}" data-unverify-url="{{ $unverifyUrl }}" data-verify-url="{{ $verifyUrl ?? '' }}"><i class="las la-times-circle" aria-hidden="true"></i> @lang('Unverify')</button>
                @endif
            @elseif (!empty($verifyUrl))
                <button type="button" class="btn btn--sm btn-outline--success" data-verify-question="{{ $question->id }}" data-verify-url="{{ $verifyUrl }}" data-unverify-url="{{ $unverifyUrl ?? '' }}"><i class="las la-check-circle" aria-hidden="true"></i> @lang('Mark as Verified')</button>
            @endif
        </div>
    @endif
    @if ($questionTitleIsList)
        <div class="exam-qsn-title exam-qsn-title--structured">
            <p>{{ $questionTitleIntro }}</p>
            <ul>
                @foreach ($questionTitleItems as $titleItem)
                    <li>{{ $titleItem }}</li>
                @endforeach
            </ul>
            <p>{{ $questionTitleOutro }}</p>
        </div>
    @else
        <h3 class="exam-qsn-title">{{ $questionTitle }}</h3>
    @endif

    @if ($question->exhibit_image)
        <section class="exam-image-viewer" data-exam-image-viewer data-zoom="1" aria-label="@lang('Exhibit image')">
            <div class="exam-image-toolbar">
                <strong class="exam-image-title">@lang('Exhibit')</strong>
                <div class="exam-image-controls">
                    <button type="button" class="btn btn--dark btn--sm" data-zoom-action="out" aria-label="@lang('Zoom out')" title="@lang('Zoom out')">−</button>
                    <span class="exam-image-zoom-level" data-zoom-level aria-live="polite">100%</span>
                    <button type="button" class="btn btn--dark btn--sm" data-zoom-action="in" aria-label="@lang('Zoom in')" title="@lang('Zoom in')">+</button>
                    <button type="button" class="btn btn--dark btn--sm" data-zoom-action="reset">@lang('Reset')</button>
                </div>
            </div>
            <div class="exam-exhibit exam-image-frame" data-image-state="loading" aria-busy="true">
                <div class="exam-image-loader" data-image-loader role="status" aria-live="polite">
                    <span class="exam-image-loader__spinner" aria-hidden="true"></span>
                    <span data-image-loader-label>@lang('Loading exhibit')</span>
                </div>
                <img src="{{ asset($question->exhibit_image) }}" alt="@lang('Question exhibit')" data-zoom-image>
            </div>
        </section>
    @endif
    @if ($originalSourceUrl)
        <div class="exam-source-toggle-row">
            <button type="button" class="btn btn--sm exam-source-toggle exam-source-icon-btn" data-source-open data-source-url="{{ $originalSourceUrl }}" data-source-title="@lang('Original Source')" title="@lang('Original Source')" aria-label="@lang('Original Source')">
                <i class="las la-file-image" aria-hidden="true"></i>
            </button>
        </div>
    @endif
    @if ($question->cli_snippet)
        <pre class="exam-cli-snippet"><code>{{ $question->cli_snippet }}</code></pre>
    @endif

    @if ($type === 'drag_drop')
        <div class="drag-question drag-drop-container" data-drag-question="{{ $question->id }}" data-drag-feedback="{{ json_encode($dragFeedback ?? null) }}">
            <div class="drag-drop-layout">
                <div class="drag-pool-column">
                    <div class="column-header"><span class="column-title">📋 @lang('Available items')</span><span class="column-count drag-item-count">{{ count($dragItems) }} @lang('left')</span></div>
                    <div class="items-pool drag-items">
                        @foreach ($dragItems as $item)
                            <div class="drag-item-card drag-item" draggable="true" data-item="{{ $item }}" title="@lang('Click to select or drag to a target')"><span class="drag-handle">⠿</span><span class="drag-text drag-item-text">{{ $item }}</span><span class="drag-assigned-badge"><span class="badge-used">@lang('Used')</span><span class="badge-recall">@lang('Recall') ✕</span></span></div>
                        @endforeach
                    </div>
                    <button type="button" class="btn btn-ui btn-reset-dd drag-reset d-none"><span class="drag-action-icon" aria-hidden="true">↺</span><span>@lang('Reset all matches')</span></button>
                </div>
                <div class="drag-targets-column">
                    <div class="column-header"><span class="column-title">🎯 @lang('Target slots')</span><span class="column-count drag-match-count">0 / {{ count($dragTargets) }} @lang('assigned')</span></div>
                    <div class="targets-list drag-targets">
                        @foreach (array_values($dragTargets) as $targetIndex => $target)
                            @php $targetLabel = is_scalar($target) ? (string) $target : ''; @endphp
                            <div class="target-slot-card drag-target" data-target="{{ $targetLabel }}">
                                <div class="target-label"><span class="target-num">{{ $targetIndex + 1 }}.</span><span class="target-name">{{ $targetLabel }}</span></div>
                                <div class="target-drop-zone drag-target-slot"><span class="drop-placeholder drag-placeholder"><span class="empty-hint">@lang('Drop item here')</span></span></div>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
            <div class="drag-answer-feedback" role="status" aria-live="polite" hidden></div>
            <div class="dd-confirm-wrapper"><button type="button" class="btn btn-ui btn-confirm-dd drag-confirm"><span class="drag-action-icon" aria-hidden="true">✓</span><span>@lang('Confirm Drag & Drop Matches') (<span class="drag-confirm-count">0/{{ count($dragTargets) }}</span>)</span></button></div>
            <input type="hidden" name="answer[{{ $question->id }}]" value="1"><input type="hidden" name="answer_data[{{ $question->id }}]" class="drag-answer-data" value='@json($savedDragData)'>
        </div>
    @else
        <div class="exam-qsn-list">
            @foreach ($question->options as $option)
                @php
                    $optionTitle = preg_replace('/^\s*[A-Z](?:[\.\)\:\-])\s*/i', '', (string) $option->title);
                    $displayOptionTitle = $optionTitle;
                    $isCliOption = preg_match('/^\s*(?:[\w.-]+(?:\([^)]*\))?[>#]|enable(?:\s+(?:secret|password)\b|\s*$)|line\s+(?:con(?:sole)?|vty)\b|interface\s+\S|router\s+\S|ip\s+(?:access-list|route|address|default-gateway)\b|switchport\s+\S|crypto\s+\S|hostname\s+\S|username\s+\S|service\s+\S|no\s+\S)/i', $optionTitle)
                        || preg_match('/\bgateway of last resort\b|\b[A-Z](?:\s+(?:E[12]|IA|EX))?\*?\s+\d{1,3}(?:\.\d{1,3}){3}\/\d+\b/i', $optionTitle);
                    if ($isCliOption) {
                        $displayOptionTitle = preg_replace('/\s*,\s+(?=(?:permit|deny|remark|ip\s+|ipv6\s+|access-class|interface|line|router|network|neighbor|switchport|spanning-tree|channel-group|encapsulation|standby|crypto|service|username|password|login|transport|exec-timeout|logging|no\s+|exit\b|end\b|shutdown\b|do\s+|show\s+))/i', "\n", trim($displayOptionTitle));
                        $displayOptionTitle = preg_replace('/\s+(?=(?:gateway of last resort\b|[A-Z](?:\s+(?:E[12]|IA|EX))?\*?\s+\d{1,3}(?:\.\d{1,3}){3}\/\d+\b))/i', "\n", trim($displayOptionTitle));
                        $displayOptionTitle = preg_replace('/\s+(?=[\w.-]+(?:\([^)]*\))?[>#])/', "\n", $displayOptionTitle);
                        $displayOptionTitle = preg_replace('/\s+(?=(?:line\s+(?:con(?:sole)?|vty)\b|interface\s+\S+|router\s+\S+))/', "\n", $displayOptionTitle);
                        $displayOptionTitle = preg_replace('/\s+(?=(?:password\s+\S+|login\b|transport\s+input\b|exec-timeout\b|access-class\b|logging\s+synchronous\b|authorization\b|privilege\s+level\b))/i', "\n  ", $displayOptionTitle);
                    }
                @endphp
                <label class="exam-qsn-item {{ $type === 'multiple_selection' ? 'exam-qsn-item--multiple' : '' }}" for="qsn-{{ $question->id }}-{{ $option->id }}">@if ($type === 'multiple_selection')<span class="exam-option-selection-mark" aria-hidden="true"></span>@endif<span class="exam-qsn-item__label">{{ $optionLetters[$loop->index] ?? $loop->iteration }}</span><span class="exam-option-text{{ $isCliOption ? ' exam-option-text--cli' : '' }}">{{ $displayOptionTitle }}</span><input type="{{ $type === 'multiple_selection' ? 'checkbox' : 'radio' }}" class="d-none answer-input" name="answer[{{ $question->id }}]{{ $type === 'multiple_selection' ? '[]' : '' }}" value="{{ $option->id }}" id="qsn-{{ $question->id }}-{{ $option->id }}" @checked(in_array($option->id, $savedOptionIds))></label>
            @endforeach
        </div>
    @endif

    @if ($revealed)
        <div class="alert d-none answer-feedback" role="status"></div>
        <div class="exam-explanation is-visible">{!! $question->explanationForDisplayedOptionOrder() ?: '<p>' . __('No explanation has been added yet.') . '</p>' !!}</div>
    @endif
</article>
