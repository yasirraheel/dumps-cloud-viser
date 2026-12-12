@extends('Template::layouts.frontend')

@section('content')
    @php
        $securityUser = auth()->user();
        $securityUserName = trim(collect([$securityUser?->firstname, $securityUser?->lastname])->filter()->implode(' '));
        $securityIdentity = $securityUserName ?: ($securityUser?->username ?: ($securityUser?->email ?: 'Exam user'));
        $securityWatermarkValues = [
            'site_name' => gs('site_name'),
            'user_id' => $securityUser?->id,
            'username' => $securityUser?->username ?: $securityIdentity,
            'email' => $securityUser?->email,
            'session_id' => 'Labs',
            'exam_title' => __($exam->title),
        ];
        $securityWatermarkLines = collect($securityWatermarkSettings['lines'] ?? [])
            ->map(fn ($line) => \App\Support\ExamWatermarkSettings::render($line, $securityWatermarkValues))
            ->filter()
            ->values();
        if ($securityWatermarkLines->isEmpty()) {
            $securityWatermarkLines = collect(array_filter([
                $securityWatermarkValues['email'] ?: $securityWatermarkValues['username'],
                $securityWatermarkValues['exam_title'],
            ]))->values();
        }
        $securityWatermarkDensity = (int) ($securityWatermarkSettings['density'] ?? 4);
        $securityWatermarkOpacity = ((int) ($securityWatermarkSettings['opacity'] ?? 20)) / 100;

        // Original source for a lab image, same system as the question banks:
        // only users with can_view_original_source see it. The recovered
        // originals live in original_sources/labs/ under the same file name
        // as the cleaned lab_assets image, as .webp. Returns null when the
        // user may not view it or no original file exists.
        $canViewOriginalSource = (bool) ($canViewOriginalSource ?? false);
        $labOriginalUrl = function ($path) use ($canViewOriginalSource) {
            if (!$canViewOriginalSource || !is_string($path) || $path === '') return null;
            $base = pathinfo($path, PATHINFO_FILENAME);
            if ($base === '') return null;
            $file = "original_sources/labs/{$base}.webp";
            return file_exists(base_path('../' . $file)) ? asset($file) : null;
        };

        $labVerifierNames = [];
        if ($canViewOriginalSource) {
            $labVerifierIds = $labs->pluck('verified_by')->filter()->unique()->values()->all();
            if ($labVerifierIds) {
                foreach (\App\Models\User::whereIn('id', $labVerifierIds)->get(['id', 'firstname', 'lastname', 'username']) as $labVerifier) {
                    $labVerifierNames[(int) $labVerifier->id] = trim(($labVerifier->firstname ?? '') . ' ' . ($labVerifier->lastname ?? '')) ?: ($labVerifier->username ?? '');
                }
            }
        }

        $labsPayload = $labs->values()->map(function ($lab, $idx) use ($allowedLabCount, $labOriginalUrl, $canViewOriginalSource, $labVerifierNames) {
            $tasks = is_array($lab->tasks) ? $lab->tasks : [];
            $pickImages = function ($task, $pluralKey, $singleKey) {
                $arr = is_array($task[$pluralKey] ?? null) ? array_values(array_filter($task[$pluralKey])) : [];
                if ($arr) return $arr;
                return !empty($task[$singleKey]) ? [$task[$singleKey]] : [];
            };
            $taskOriginals = [];
            $solutionOriginals = [];
            foreach ($tasks as $task) {
                $taskOriginals[] = array_values(array_filter(array_map(
                    fn ($img) => $labOriginalUrl($img),
                    $pickImages($task, 'taskImages', 'taskImage')
                )));
                $solutionOriginals[] = array_values(array_filter(array_map(
                    fn ($img) => $labOriginalUrl($img),
                    $pickImages($task, 'solutionImages', 'solutionImage')
                )));
            }
            return [
                'index' => $idx,
                'id' => $lab->id,
                'lab_number' => (int) $lab->lab_number,
                'title' => (string) $lab->title,
                'item_label' => (string) ($lab->item_label ?: 'Complete the tasks below'),
                'topology_image' => (string) ($lab->topology_image ?? ''),
                'topology_original' => $labOriginalUrl($lab->topology_image ?? ''),
                'tasks' => $tasks,
                'task_originals' => $taskOriginals,
                'solution_originals' => $solutionOriginals,
                'verified' => !empty($lab->verified_at),
                'verified_by_name' => ($canViewOriginalSource && !empty($lab->verified_by)) ? ($labVerifierNames[(int) $lab->verified_by] ?? '') : '',
                'verified_at_label' => !empty($lab->verified_at) ? ($lab->verified_at instanceof \Carbon\Carbon ? $lab->verified_at->format('d M Y, h:i A') : (string) $lab->verified_at) : '',
                'locked' => ($idx + 1) > $allowedLabCount,
            ];
        })->all();

        $initialLabVerified = (bool) ($labsPayload[$initialLabIndex ?? 0]['verified'] ?? false);
    @endphp

    <section class="exam-section exam-take-page exam-flow my-60" id="labSimulatorRoot">
        <div class="container">
            <header class="exam-flow-header">
                <div class="exam-flow-heading">
                    <span class="exam-kicker">{{ __($exam->category?->name ?? 'Exam') }}</span>
                    <h2>{{ __($exam->title) }}</h2>
                </div>
                <div class="exam-flow-tools">
                    <span class="exam-live-score" id="labCounterBadge">
                        <strong>Lab <span id="labCurrentNum">1</span>/{{ $totalLabs }}</strong>
                        <small>{{ $allowedLabCount }}/{{ $totalLabs }} @lang('Unlocked')</small>
                    </span>
                    <button type="button" class="btn btn--sm btn-outline--info" id="labScratchToggle">
                        <i class="las la-terminal" aria-hidden="true"></i>
                        <span>@lang('CLI & Notes')</span>
                    </button>
                    <button type="button" class="btn btn--dark btn--sm exam-fullscreen-toggle" id="examFullscreenToggle"
                        data-enter-label="@lang('Full screen')" data-exit-label="@lang('Exit full screen')"
                        aria-label="@lang('Enter full screen')" title="@lang('Full screen')" aria-pressed="false">
                        <i class="las la-expand" data-fullscreen-icon aria-hidden="true"></i>
                        <span class="exam-fullscreen-label" data-fullscreen-label>@lang('Full screen')</span>
                    </button>
                    <span class="question-verify-badge {{ $initialLabVerified ? 'is-verified' : 'is-unverified' }}" id="labVerifyBadge" data-lab-verify-badge>@if ($initialLabVerified)<i class="las la-check-circle" aria-hidden="true"></i> @lang('Verified')@else<i class="las la-exclamation-circle" aria-hidden="true"></i> @lang('Unverified')@endif</span>
                </div>
            </header>

            @if (($securityWatermarkSettings['enabled'] ?? true) && $securityWatermarkLines->isNotEmpty())
                <div class="exam-security-watermark" id="examSecurityWatermark" aria-hidden="true"
                    style="--watermark-columns: {{ $securityWatermarkLines->count() }}; --watermark-opacity: {{ $securityWatermarkOpacity }};">
                    @for ($watermarkRow = 0; $watermarkRow < $securityWatermarkDensity; $watermarkRow++)
                        @foreach ($securityWatermarkLines as $watermarkLine)
                            <span>{{ $watermarkLine }}</span>
                        @endforeach
                    @endfor
                </div>
            @endif

            <div class="exam-security-overlay" id="examSecurityOverlay" hidden aria-hidden="true">
                <div class="exam-security-overlay__backdrop"></div>
                <section class="exam-security-overlay__card" role="alertdialog" aria-modal="true"
                    aria-labelledby="examSecurityTitle" aria-describedby="examSecurityText">
                    <span class="exam-security-overlay__icon" aria-hidden="true"><i class="las la-shield-alt"></i></span>
                    <h2 id="examSecurityTitle">@lang('Exam screen protected')</h2>
                    <p id="examSecurityText">@lang('Copying, printing, screen capture, and leaving the exam window are restricted.')</p>
                    <button type="button" class="btn btn--base" id="resumeFromSecurityOverlay">@lang('Return to lab')</button>
                </section>
            </div>

            <div class="exam-flow-layout">
                <main class="exam-flow-main">
                    <div id="examQuestionContainer">
                        <div class="exam-question-card">
                            <div class="lab-split-grid">
                                {{-- Left: Tasks + Topology --}}
                                <div class="lab-split-left">
                                    <div class="lab-pane-box lab-pane-tasks">
                                        <div class="lab-pane-head">
                                            <span>@lang('Tasks')</span>
                                            <div class="lab-topo-controls" id="taskZoomControls">
                                                <button type="button" id="taskZoomOut" title="Zoom Out">&minus;</button>
                                                <span id="taskZoomLabel">100%</span>
                                                <button type="button" id="taskZoomIn" title="Zoom In">+</button>
                                                <button type="button" id="taskZoomReset" title="Reset Zoom"><i class="las la-undo"></i></button>
                                                <button type="button" id="taskBlurBtn" title="Blur/Show"><i class="las la-eye"></i></button>
                                            </div>
                                        </div>
                                        <div class="lab-task-list" id="labTaskList"></div>
                                    </div>
                                    <div class="lab-pane-box lab-pane-topo">
                                        <div class="lab-pane-head">
                                            <span>@lang('Lab') #<b id="labTopoNumber">1</b> &middot; @lang('Topology')</span>
                                            <button type="button" class="btn btn--sm btn-outline--info lab-source-icon-btn d-none" id="labTopoOriginalBtn" data-source-open data-source-url="" data-source-title="@lang('Original Source') - @lang('Topology')" title="@lang('Original Source')" aria-label="@lang('Original Source')">
                                                <i class="las la-file-image" aria-hidden="true"></i>
                                            </button>
                                            <div class="lab-topo-controls">
                                                <button type="button" id="topoZoomOut" title="Zoom Out">&minus;</button>
                                                <span id="topoZoomLabel">100%</span>
                                                <button type="button" id="topoZoomIn" title="Zoom In">+</button>
                                                <button type="button" id="topoZoomReset" title="Reset Zoom"><i class="las la-undo"></i></button>
                                                <button type="button" id="topoBlurBtn" title="Blur/Show"><i class="las la-eye"></i></button>
                                            </div>
                                        </div>
                                        <div class="lab-topo-stage" id="labTopoStage">
                                            <img id="labTopoImg" src="" alt="Lab topology" loading="lazy">
                                        </div>
                                    </div>
                                </div>

                                {{-- Right: Solution --}}
                                <div class="lab-split-right">
                                    <div class="lab-pane-box lab-pane-solution">
                                        <div class="lab-pane-head">
                                            <span>@lang('Solution') (<b id="labRevealedCount">0/1</b>)</span>
                                            <button type="button" class="btn btn--dark btn--sm" id="labSolutionsBlurBtn" title="@lang('Blur/Show solutions')">
                                                <i class="las la-eye" aria-hidden="true"></i>
                                            </button>
                                        </div>
                                        <div class="lab-solution-scroll" id="labSolutionScroll"></div>
                                    </div>
                                </div>
                            </div>

                        </div>
                    </div>

                    <div class="exam-flow-footer">
                        <button type="button" class="btn btn--dark" id="labPrevBtn">
                            <i class="las la-arrow-left" aria-hidden="true"></i>
                            <span>@lang('Previous')</span>
                        </button>
                        <div class="exam-flow-center-actions">
                            @if ($showAnswers)
                                <button type="button" class="btn btn--sm btn-outline--info" id="labToggleAllSolutions">
                                    <i class="las la-lightbulb" aria-hidden="true"></i>
                                    <span id="labToggleAllSolutionsLabel">@lang('Show Answer')</span>
                                </button>
                            @endif
                            <button type="button" class="btn btn--sm btn-outline--warning" id="labMarkReview">
                                <i class="las la-flag" aria-hidden="true"></i>
                                <span>@lang('Mark for Review')</span>
                            </button>
                            <div class="exam-verify-row d-none" id="labVerifyRow" data-lab-verify-row></div>
                        </div>
                        <div class="exam-flow-navigation">
                            <button type="button" class="btn btn--base" id="labNextBtn">@lang('Next')</button>
                            <a href="{{ route('exams') }}" class="btn btn--dark d-none" id="labExitBtn">@lang('Finish')</a>
                        </div>
                    </div>
                </main>

                <aside class="exam-flow-sidebar" id="examQuestionSidebar">
                    <div class="exam-question-nav">
                        <div class="exam-question-nav-title">@lang('Labs')</div>
                        <div class="exam-question-nav-grid" id="labNavGrid">
                            @foreach ($labs as $idx => $lab)
                                @php $isLocked = ($idx + 1) > $allowedLabCount; @endphp
                                @if ($isLocked)
                                    <button type="button" class="question-nav-item is-locked" data-lab-locked="{{ $idx }}"
                                        title="@lang('Upgrade your plan to unlock this lab')">
                                        <i class="las la-lock" aria-hidden="true"></i>
                                        <span>{{ $lab->lab_number ?: ($idx + 1) }}</span>
                                    </button>
                                @else
                                    <button type="button" class="question-nav-item {{ $idx === ($initialLabIndex ?? 0) ? 'is-current' : '' }} {{ empty($lab->verified_at) ? 'is-unverified' : '' }}"
                                        data-lab-go="{{ $idx }}" @if (empty($lab->verified_at)) title="@lang('Unverified lab')" @endif>
                                        {{ $lab->lab_number ?: ($idx + 1) }}
                                    </button>
                                @endif
                            @endforeach
                        </div>
                        <div class="exam-nav-legend">
                            <span class="legend-item"><span class="legend-chip">1</span> @lang('Not viewed')</span>
                            <span class="legend-item"><span class="legend-chip is-answered">1</span> @lang('Viewed')</span>
                            <span class="legend-item"><span class="legend-chip is-review">1</span> @lang('Review')</span>
                            <span class="legend-item"><span class="legend-chip"><span class="legend-badge is-unverified"></span>1</span> @lang('Unverified')</span>
                            <span class="legend-item"><span class="legend-chip"><i class="las la-lock" aria-hidden="true"></i></span> @lang('Locked')</span>
                        </div>
                        @if ($allowedLabCount < $totalLabs)
                            <div class="mt-3">
                                <a href="{{ route('pricing') }}" class="btn btn--base btn--sm w-100">
                                    <i class="las la-crown" aria-hidden="true"></i> @lang('Unlock All :count Labs', ['count' => $totalLabs])
                                </a>
                            </div>
                        @endif
                    </div>
                </aside>
            </div>
        </div>

        {{-- CLI & Notes Modal (Dark Theme) --}}
        <div class="lab-modal-backdrop d-none" id="labScratchBackdrop" style="pointer-events:none;background:transparent;">
            <div class="lab-modal-dialog" id="labScratchDialog" role="dialog" aria-modal="false" aria-label="@lang('CLI and Notes Workspace')" style="pointer-events:auto;position:fixed;right:24px;bottom:84px;margin:0;box-shadow:0 20px 50px rgba(0,0,0,0.65);">
                <div class="lab-modal-header" id="labScratchHeader" style="cursor:move;user-select:none;" title="@lang('Drag to move')">
                    <div>
                        <span class="exam-kicker">@lang('Workspace')</span>
                        <h5 class="mb-0">@lang('Cisco IOS CLI & Lab Notes')</h5>
                    </div>
                    <button type="button" class="btn btn--dark btn--sm" id="labScratchClose" aria-label="@lang('Close')">
                        <i class="las la-times" aria-hidden="true"></i>
                    </button>
                </div>
                <div class="lab-scratch-tabs">
                    <button type="button" class="btn btn--sm btn--base" data-scratch-tab="cli">
                        <i class="las la-terminal" aria-hidden="true"></i> @lang('CLI Simulator')
                    </button>
                    <button type="button" class="btn btn--sm btn--dark" data-scratch-tab="notes">
                        <i class="las la-sticky-note" aria-hidden="true"></i> @lang('Lab Notes')
                    </button>
                </div>
                <div class="lab-scratch-body">
                    <div id="labCliPane">
                        <div class="lab-cli-output" id="labCliOutput"></div>
                        <div class="lab-cli-input-row">
                            <span class="lab-cli-prompt" id="labCliPrompt">Router&gt;</span>
                            <input type="text" class="lab-cli-input" id="labCliInput" autocomplete="off"
                                placeholder="@lang('Type Cisco IOS command (help, enable, conf t, show run, clear)...')">
                        </div>
                    </div>
                    <div id="labNotesPane" class="d-none">
                        <textarea class="form--control lab-notes-textarea" id="labNotesTextarea" rows="10"
                            placeholder="@lang('Write your configuration notes or verification commands for this lab...')"></textarea>
                    </div>
                </div>
                <button type="button" class="lab-scratch-resize" data-scratch-resize title="@lang('Resize')" aria-label="@lang('Resize')"></button>
            </div>
        </div>

        {{-- Original Source Modal: one draggable, zoomable viewer for every lab image --}}
        <div class="source-modal" id="labSourceModal" hidden>
            <div class="source-modal__box" data-source-modal-box>
                <section class="exam-image-viewer exam-source-viewer" data-exam-image-viewer data-zoom="1" aria-label="@lang('Original source image')">
                    <div class="exam-image-toolbar" data-source-modal-drag>
                        <strong class="exam-image-title">@lang('Original Source')</strong>
                        <div class="exam-image-controls">
                            <button type="button" class="btn btn--dark btn--sm" data-zoom-action="out" aria-label="@lang('Zoom out')" title="@lang('Zoom out')">&minus;</button>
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
    </section>
@endsection

@push('style')
    <style>
        .lab-original-row {
            margin: 6px 0 2px;
        }
        .lab-source-icon-btn {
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
        .exam-verify-row {
            margin-top: 8px;
            display: flex;
            align-items: center;
            gap: 8px;
            flex-wrap: wrap;
        }
        .exam-flow-footer .exam-verify-row {
            margin: 0;
        }
        .exam-flow-footer > #labPrevBtn {
            justify-self: start;
        }
        @media (min-width: 992px) {
            .exam-flow-footer {
                grid-template-columns: auto 1fr auto;
            }
            .exam-flow-footer .exam-flow-center-actions {
                justify-content: flex-start;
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
        .exam-verify-meta {
            font-size: 0.78rem;
            color: hsl(var(--white) / 0.6);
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
        .lab-split-grid {
            display: grid;
            grid-template-columns: minmax(0, 48%) minmax(0, 52%);
            gap: 12px;
            align-items: stretch;
        }
        @media (max-width: 991px) {
            .lab-split-grid {
                grid-template-columns: 1fr;
            }
        }
        .lab-split-left,
        .lab-split-right {
            display: flex;
            flex-direction: column;
            gap: 10px;
            min-width: 0;
        }
        .lab-pane-box {
            border-radius: 10px;
            border: 1px solid hsl(var(--white) / 0.12);
            background: hsl(var(--black, 0 0% 5%) / 0.28);
            padding: 10px 12px;
            display: flex;
            flex-direction: column;
        }
        .lab-pane-tasks {
            flex: 0 1 auto;
        }
        .lab-pane-topo {
            flex: 1;
            min-height: 240px;
        }
        .lab-pane-solution {
            height: 100%;
            min-height: 550px;
            max-height: 620px;
        }
        .exam-take-page:fullscreen .lab-pane-solution {
            max-height: calc(100dvh - 230px);
        }
        .lab-pane-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
            padding-bottom: 8px;
            margin-bottom: 8px;
            border-bottom: 1px solid hsl(var(--white) / 0.1);
            font-size: 0.85rem;
        }
        .lab-pane-head > span {
            text-transform: uppercase;
            font-weight: 700;
            letter-spacing: 0.05em;
            color: hsl(var(--base));
            font-size: 0.78rem;
        }
        .lab-topo-controls {
            display: inline-flex;
            align-items: center;
            gap: 5px;
        }
        .lab-topo-controls button {
            min-width: 26px;
            height: 26px;
            border-radius: 6px;
            border: 1px solid hsl(var(--white) / 0.18);
            background: hsl(var(--white) / 0.06);
            color: hsl(var(--white));
            cursor: pointer;
            font-weight: 700;
        }
        .lab-topo-stage {
            flex: 1;
            min-height: 200px;
            overflow: hidden;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 8px;
            background: hsl(var(--black, 0 0% 4%) / 0.35);
            user-select: none;
        }
        .lab-topo-stage.is-zoomed { cursor: grab; }
        .lab-topo-stage.is-dragging { cursor: grabbing; }
        .lab-topo-stage img {
            max-width: 100%;
            max-height: 300px;
            object-fit: contain;
            transition: transform 0.12s ease, filter 0.2s ease;
        }
        .is-blurred,
        .solutions-are-blurred img {
            filter: blur(14px);
        }
        .lab-task-statement {
            font-size: 0.88rem;
            line-height: 1.5;
            white-space: pre-wrap;
            margin-bottom: 6px;
        }
        .lab-task-stage {
            overflow: hidden;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 8px;
            background: hsl(var(--black, 0 0% 4%) / 0.35);
            user-select: none;
        }
        .lab-task-stage.is-zoomed { cursor: grab; }
        .lab-task-stage.is-dragging { cursor: grabbing; }
        .lab-task-stage img {
            max-width: 100%;
            height: auto;
            display: block;
            transition: transform 0.12s ease, filter 0.2s ease;
        }
        .lab-solution-scroll {
            flex: 1;
            min-height: 0;
            overflow-y: auto;
            padding-right: 4px;
        }
        .lab-solution-empty {
            min-height: 220px;
            display: flex;
            align-items: center;
            justify-content: center;
            opacity: 0.65;
            font-size: 0.9rem;
            text-align: center;
        }
        .lab-solution-card {
            border-radius: 8px;
            border: 1px solid hsl(var(--base) / 0.3);
            background: hsl(var(--black, 0 0% 6%) / 0.45);
            padding: 10px 12px;
            margin-bottom: 10px;
        }
        .lab-solution-card h6 {
            color: hsl(var(--base));
            margin: 0;
        }
        .lab-solution-command {
            margin: 0 0 8px;
            padding: 10px;
            border-radius: 6px;
            background: hsl(var(--black, 0 0% 4%));
            color: hsl(var(--white));
            border: 1px solid hsl(var(--white) / 0.12);
            font-family: monospace;
            font-size: 0.82rem;
            line-height: 1.5;
            white-space: pre-wrap;
            overflow-x: auto;
        }
        .lab-solution-slice {
            width: 100%;
            overflow: hidden;
            border-radius: 6px;
            border: 1px solid hsl(var(--white) / 0.14);
        }
        .lab-solution-slice img { display: block; height: auto; }
        .lab-solution-strip { display: flex; flex-direction: column; gap: 8px; }
        .lab-solution-strip img {
            max-width: 100%;
            border-radius: 6px;
            border: 1px solid hsl(var(--white) / 0.14);
        }
        /* Dark-theme CLI/Notes Modal */
        .lab-modal-backdrop {
            position: fixed;
            inset: 0;
            z-index: 1060;
            background: hsl(var(--black, 0 0% 4%) / 0.78);
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 16px;
        }
        .lab-modal-dialog {
            width: min(740px, 100%);
            max-height: 88vh;
            display: flex;
            flex-direction: column;
            border-radius: 14px;
            border: 1px solid hsl(var(--base) / 0.4);
            background: hsl(var(--black, 220 20% 8%));
            color: hsl(var(--white));
            padding: 18px;
            box-shadow: 0 24px 60px hsl(var(--black, 0 0% 0%) / 0.7);
            overflow-y: auto;
        }
        .lab-modal-dialog h5 { color: hsl(var(--white)); }
        .lab-modal-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            padding-bottom: 10px;
            margin-bottom: 12px;
            border-bottom: 1px solid hsl(var(--white) / 0.12);
        }
        .lab-scratch-tabs { display: flex; gap: 8px; margin-bottom: 12px; }
        .lab-scratch-body { flex: 1; overflow: hidden; display: flex; flex-direction: column; }
        .lab-cli-output {
            height: 280px;
            overflow-y: auto;
            padding: 12px;
            border-radius: 8px 8px 0 0;
            background: hsl(var(--black, 0 0% 4%));
            color: hsl(var(--white));
            border: 1px solid hsl(var(--white) / 0.14);
            border-bottom: 0;
            font-family: monospace;
            font-size: 0.86rem;
            line-height: 1.5;
            white-space: pre-wrap;
        }
        .lab-cli-input-row {
            display: flex;
            align-items: center;
            gap: 8px;
            padding: 10px 12px;
            border-radius: 0 0 8px 8px;
            background: hsl(var(--black, 0 0% 4%));
            border: 1px solid hsl(var(--white) / 0.14);
            border-top-color: hsl(var(--base) / 0.35);
            color: hsl(var(--base));
            font-family: monospace;
        }
        .lab-cli-input {
            flex: 1;
            background: transparent;
            border: 0;
            color: hsl(var(--white));
            font-family: monospace;
            outline: none;
        }
        .lab-notes-textarea {
            width: 100%;
            min-height: 300px;
            background: hsl(var(--white) / 0.05) !important;
            color: hsl(var(--white)) !important;
            border: 1px solid hsl(var(--white) / 0.18) !important;
            resize: vertical;
        }
        .lab-modal-dialog.is-resized {
            max-width: 96vw;
            max-height: 92vh;
            overflow: hidden;
        }
        .lab-modal-dialog.is-resized #labCliPane {
            display: flex;
            flex-direction: column;
            flex: 1;
            min-height: 0;
        }
        .lab-modal-dialog.is-resized .lab-cli-output {
            flex: 1 1 auto;
            height: auto;
            min-height: 0;
        }
        .lab-modal-dialog.is-resized #labNotesPane {
            display: flex;
            flex-direction: column;
            flex: 1;
            min-height: 0;
        }
        .lab-modal-dialog.is-resized .lab-notes-textarea {
            flex: 1 1 auto;
            height: 100%;
            min-height: 0;
            resize: none;
        }
        .lab-scratch-resize {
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
        .lab-scratch-resize:hover {
            opacity: 1;
        }
    </style>
@endpush

@push('script')
    <script>
        (function () {
            const labs = @json($labsPayload);
            const initialLabIndex = Math.max(0, Math.min(labs.length - 1, Number(@json($initialLabIndex ?? 0)) || 0));
            const labSessionUrl = '{{ route('user.exam.lab-session.save', $attendExam->id, false) }}';
            const labVerifyUrl = '{{ route('user.exam.lab.verify', $attendExam->id, false) }}';
            const labUnverifyUrl = '{{ route('user.exam.lab.unverify', $attendExam->id, false) }}';
            const canVerifyLabs = @json($canViewOriginalSource);
            let labSaveInFlight = false, labSaveQueued = null;
            function saveLabPosition(index) {
                if (labSaveInFlight) { labSaveQueued = index; return; }
                labSaveInFlight = true;
                fetch(labSessionUrl, {
                    method: 'POST',
                    keepalive: true,
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrfToken,
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-Exam-Access': examAccessToken,
                        'X-Exam-Access-Expires': String(examAccessExpires)
                    },
                    body: JSON.stringify({ current_question: index })
                }).catch(() => null).finally(() => {
                    labSaveInFlight = false;
                    if (labSaveQueued !== null) { const next = labSaveQueued; labSaveQueued = null; saveLabPosition(next); }
                });
            }
            const showAnswersAllowed = @json($showAnswers);
            const examSecurityEnabled = Boolean(@json($examSecurityEnabled));
            const securityEventUrl = '{{ route('user.exam.security.event', $attendExam->id, false) }}';
            const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || '{{ csrf_token() }}';
            const examAccessToken = @json($examAccessToken);
            const examAccessExpires = @json($examAccessTokenExpires);
            const securityCooldowns = new Map();
            function logSecurityEvent(event, metadata = {}) {
                if (!examSecurityEnabled || !securityEventUrl) return;
                const now = Date.now(), last = securityCooldowns.get(event) || 0;
                if (now - last < 1500) return;
                securityCooldowns.set(event, now);
                fetch(securityEventUrl, {
                    method: 'POST',
                    keepalive: true,
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrfToken,
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-Exam-Access': examAccessToken,
                        'X-Exam-Access-Expires': String(examAccessExpires)
                    },
                    body: JSON.stringify({ event, metadata })
                }).then(async r => { const d = await r.json().catch(() => ({})); if (d?.suspended || d?.account_suspended || (r.status === 403 && d?.redirect_url)) { if (typeof notify === 'function') notify('error', d?.message || '@lang('Your account has been suspended.')'); window.setTimeout(() => { window.location.href = d?.redirect_url || '{{ route('user.authorization') }}'; }, 900); } }).catch(() => null);
            }
            const rootEl = document.getElementById('labSimulatorRoot');
            const currentNumEl = document.getElementById('labCurrentNum');
            const topoNumEl = document.getElementById('labTopoNumber');
            const verifyBadgeEl = document.getElementById('labVerifyBadge');
            const verifyRowEl = document.getElementById('labVerifyRow');
            const taskListEl = document.getElementById('labTaskList');
            const taskZoomLabel = document.getElementById('taskZoomLabel');
            const taskZoomControls = document.getElementById('taskZoomControls');
            const topoStage = document.getElementById('labTopoStage');
            const topoImg = document.getElementById('labTopoImg');
            const topoOrigBtn = document.getElementById('labTopoOriginalBtn');
            const topoZoomLabel = document.getElementById('topoZoomLabel');
            const solScrollEl = document.getElementById('labSolutionScroll');
            const revealedCountEl = document.getElementById('labRevealedCount');
            const prevBtn = document.getElementById('labPrevBtn');
            const nextBtn = document.getElementById('labNextBtn');
            const exitBtn = document.getElementById('labExitBtn');
            const toggleAllBtn = document.getElementById('labToggleAllSolutions');
            const toggleAllLabel = document.getElementById('labToggleAllSolutionsLabel');
            const markReviewBtn = document.getElementById('labMarkReview');
            const solBlurBtn = document.getElementById('labSolutionsBlurBtn');
            const fullscreenBtn = document.getElementById('examFullscreenToggle');
            const navGrid = document.getElementById('labNavGrid');
            const securityOverlay = document.getElementById('examSecurityOverlay');
            const securityOverlayText = document.getElementById('examSecurityText');
            const resumeFromSecurityOverlay = document.getElementById('resumeFromSecurityOverlay');

            let currentIndex = initialLabIndex;
            const labViewedKey = 'dumps_lab_viewed_{{ $attendExam->id }}';
            const labReviewKey = 'dumps_lab_review_{{ $attendExam->id }}';
            const labRevealedKey = 'dumps_lab_revealed_{{ $attendExam->id }}';
            const loadSavedSet = (key, fallback = []) => {
                try {
                    const parsed = JSON.parse(localStorage.getItem(key) || 'null');
                    return Array.isArray(parsed) ? parsed.map(Number).filter(Number.isInteger) : fallback;
                } catch (e) { return fallback; }
            };
            const viewedSet = new Set([...loadSavedSet(labViewedKey, [currentIndex]), currentIndex]);
            const reviewSet = new Set(loadSavedSet(labReviewKey, []));
            const revealedByLab = (() => {
                const map = {};
                try {
                    const parsed = JSON.parse(localStorage.getItem(labRevealedKey) || '{}');
                    if (parsed && typeof parsed === 'object') {
                        Object.entries(parsed).forEach(([k, v]) => {
                            if (Array.isArray(v)) map[Number(k)] = new Set(v.map(Number));
                        });
                    }
                } catch (e) {}
                return map;
            })();
            const saveLabState = () => {
                try {
                    localStorage.setItem(labViewedKey, JSON.stringify([...viewedSet]));
                    localStorage.setItem(labReviewKey, JSON.stringify([...reviewSet]));
                    const revObj = {};
                    Object.entries(revealedByLab).forEach(([k, s]) => { revObj[k] = [...s]; });
                    localStorage.setItem(labRevealedKey, JSON.stringify(revObj));
                } catch (e) {}
            };
            let topoZoom = 1, topoPanX = 0, topoPanY = 0, topoDragging = false, topoStartX = 0, topoStartY = 0;
            let taskZoom = 1, taskPanX = 0, taskPanY = 0, taskDragging = false, taskStartX = 0, taskStartY = 0, taskBlurred = false;
            let solutionsBlurred = false;
            let hasEnteredFullscreen = false, securityNoticeTimer = null, lastScreenCaptureAt = 0;

            function escapeHtml(str) {
                return String(str || '')
                    .replace(/&/g, '&amp;').replace(/</g, '&lt;')
                    .replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#039;');
            }

            function getImages(item, pluralKey, singleKey) {
                const arr = Array.isArray(item?.[pluralKey]) ? item[pluralKey].filter(Boolean) : [];
                return arr.length > 0 ? arr : (item?.[singleKey] ? [item[singleKey]] : []);
            }

            function applyTopoTransform() {
                topoImg.style.transform = `translate(${topoPanX}px, ${topoPanY}px) scale(${topoZoom})`;
                topoStage.classList.toggle('is-zoomed', topoZoom > 1);
                topoZoomLabel.textContent = `${Math.round(topoZoom * 100)}%`;
            }

            function applyTaskTransform() {
                taskZoomLabel.textContent = `${Math.round(taskZoom * 100)}%`;
                taskListEl.querySelectorAll('.lab-task-stage').forEach(stage => {
                    stage.classList.toggle('is-zoomed', taskZoom > 1);
                    const img = stage.querySelector('img');
                    if (img) {
                        img.style.transform = `translate(${taskPanX}px, ${taskPanY}px) scale(${taskZoom})`;
                        img.classList.toggle('is-blurred', taskBlurred);
                    }
                });
            }

            function renderSolutions() {
                const lab = labs[currentIndex];
                const tasks = Array.isArray(lab?.tasks) ? lab.tasks : [];
                const revSet = revealedByLab[currentIndex] || new Set();
                revealedCountEl.textContent = `${revSet.size}/${tasks.length}`;

                if (toggleAllLabel) {
                    toggleAllLabel.textContent = (tasks.length > 0 && revSet.size >= tasks.length)
                        ? '@lang("Hide Answer")' : '@lang("Show Answer")';
                }

                if (!showAnswersAllowed) {
                    solScrollEl.innerHTML = `<div class="lab-solution-empty">@lang('Solutions are disabled for this bank.')</div>`;
                    return;
                }
                if (revSet.size === 0) {
                    solScrollEl.innerHTML = `<div class="lab-solution-empty">@lang('Click a task on the left or "Show Answer" below to view the solution.')</div>`;
                    return;
                }

                let html = '';
                [...revSet].sort((a, b) => a - b).forEach(tIdx => {
                    const task = tasks[tIdx];
                    if (!task) return;
                    const cmdText = (task.commandText || '').trim();
                    const solImgs = getImages(task, 'solutionImages', 'solutionImage');

                    let imgsHtml = '';
                    if (solImgs.length > 0) {
                        const sOrigs = lab.solution_originals?.[tIdx] || [];
                        const origBtn = (i) => sOrigs[i] ? `<div class="lab-original-row"><button type="button" class="btn btn--sm btn-outline--info lab-source-icon-btn" data-source-open data-source-url="${escapeHtml(sOrigs[i])}" data-source-title="@lang('Original Source') - ${escapeHtml(task.label || `Task ${tIdx + 1}`)} - @lang('Solution')" title="@lang('Original Source')" aria-label="@lang('Original Source')"><i class="las la-file-image" aria-hidden="true"></i></button></div>` : '';
                        imgsHtml = `<div class="lab-solution-strip">` + solImgs.map((img, i) => {
                            if (i === 0 && task.solutionSlice && task.solutionWidth && task.solutionHeight) {
                                const s = task.solutionSlice;
                                const imgW = `${(task.solutionWidth / s.width) * 100}%`;
                                const tx = `${(s.x / task.solutionWidth) * -100}%`;
                                const ty = `${(s.y / task.solutionHeight) * -100}%`;
                                return `<div class="lab-solution-slice" style="aspect-ratio: ${s.width} / ${s.height};"><img src="${escapeHtml(img)}" alt="Solution" style="width:${imgW};max-width:none;transform:translate(${tx},${ty});"></div>` + origBtn(i);
                            }
                            return `<img src="${escapeHtml(img)}" alt="Solution ${i + 1}" loading="lazy">` + origBtn(i);
                        }).join('') + `</div>`;
                    }

                    html += `
                        <section class="lab-solution-card">
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <h6>${escapeHtml(task.label || `Task ${tIdx + 1}`)}</h6>
                                ${cmdText ? `<button type="button" class="btn btn--dark btn--sm" data-copy-cmd="${escapeHtml(cmdText)}"><i class="las la-copy"></i> @lang('Copy')</button>` : ''}
                            </div>
                            ${cmdText ? `<pre class="lab-solution-command">${escapeHtml(cmdText)}</pre>` : ''}
                            ${imgsHtml || (!cmdText ? '<p class="mb-0 opacity-75">@lang("No solution attached.")</p>' : '')}
                        </section>
                    `;
                });
                solScrollEl.innerHTML = html;
            }

            const sourceModal = document.getElementById('labSourceModal');
            const sourceModalBox = sourceModal?.querySelector('[data-source-modal-box]');
            const sourceModalTitle = sourceModal?.querySelector('[data-source-modal-title]');
            const sourceModalImg = sourceModal?.querySelector('[data-zoom-image]');
            const sourceModalFrame = sourceModal?.querySelector('.exam-image-frame');
            const sourceModalLoader = sourceModal?.querySelector('[data-image-loader]');

            let sourceModalDisplaySize = null;
            let sourceModalSavedSize = null;

            function fitLabSourceModalToImage() {
                if (sourceModalSavedSize) return;
                if (!sourceModalBox || !sourceModalImg || !sourceModalImg.naturalWidth || !sourceModalImg.naturalHeight) return;
                const head = sourceModalBox.querySelector('.source-modal__head');
                const toolbar = sourceModalBox.querySelector('.exam-image-toolbar');
                const chromeW = 8;
                const chromeH = (head ? head.offsetHeight : 0) + (toolbar ? toolbar.offsetHeight : 50) + 42;
                const maxW = Math.max(200, Math.floor(window.innerWidth * 0.92) - chromeW);
                const maxH = Math.max(160, Math.floor(window.innerHeight * 0.88) - chromeH);
                const openMaxW = Math.min(maxW, Math.max(180, Math.floor(window.innerWidth * 0.25)));
                const openMaxH = Math.min(maxH, Math.max(140, Math.floor(window.innerHeight * 0.30)));
                let targetW;
                if (sourceModalDisplaySize && sourceModalDisplaySize.width > 0) {
                    targetW = Math.min(sourceModalDisplaySize.width, openMaxW);
                    const targetH = targetW * (sourceModalImg.naturalHeight / sourceModalImg.naturalWidth);
                    const hCap = sourceModalDisplaySize.height > 0 ? Math.min(sourceModalDisplaySize.height, openMaxH) : openMaxH;
                    if (targetH > hCap) targetW = hCap * (sourceModalImg.naturalWidth / sourceModalImg.naturalHeight);
                } else {
                    const scale = Math.min(1, openMaxW / sourceModalImg.naturalWidth, openMaxH / sourceModalImg.naturalHeight);
                    targetW = sourceModalImg.naturalWidth * scale;
                }
                sourceModalBox.style.width = Math.round(targetW + chromeW) + 'px';
            }

            function openLabSourceModal(url, title, displaySize) {
                if (!sourceModal || !url) return;
                sourceModalDisplaySize = displaySize || null;
                if (sourceModalTitle) sourceModalTitle.textContent = title || '@lang("Original Source")';
                if (sourceModalImg) {
                    sourceModalImg.onload = null;
                    sourceModalImg.onerror = null;
                    sourceModalImg.removeAttribute('src');
                }
                if (sourceModalBox) {
                    if (sourceModalSavedSize) {
                        sourceModalBox.classList.add('is-resized');
                        sourceModalBox.style.width = Math.min(sourceModalSavedSize.width, Math.floor(window.innerWidth * 0.96)) + 'px';
                        sourceModalBox.style.height = Math.min(sourceModalSavedSize.height, Math.floor(window.innerHeight * 0.92)) + 'px';
                    } else {
                        sourceModalBox.classList.remove('is-dragged');
                        sourceModalBox.classList.remove('is-resized');
                        sourceModalBox.style.left = '';
                        sourceModalBox.style.top = '';
                        sourceModalBox.style.width = '';
                        sourceModalBox.style.height = '';
                    }
                }
                if (sourceModalFrame) {
                    sourceModalFrame.dataset.imageState = 'loading';
                    sourceModalFrame.setAttribute('aria-busy', 'true');
                }
                if (sourceModalLoader) {
                    sourceModalLoader.hidden = false;
                    sourceModalLoader.classList.remove('is-error');
                    const lbl = sourceModalLoader.querySelector('[data-image-loader-label]');
                    if (lbl) lbl.textContent = '@lang("Loading original source")';
                }
                if (sourceModalImg) {
                    sourceModalImg.onload = () => {
                        if (sourceModalFrame) { sourceModalFrame.dataset.imageState = 'ready'; sourceModalFrame.setAttribute('aria-busy', 'false'); }
                        if (sourceModalLoader) sourceModalLoader.hidden = true;
                        requestAnimationFrame(fitLabSourceModalToImage);
                    };
                    sourceModalImg.onerror = () => {
                        if (sourceModalFrame) sourceModalFrame.dataset.imageState = 'error';
                        if (sourceModalLoader) {
                            sourceModalLoader.hidden = false;
                            sourceModalLoader.classList.add('is-error');
                            const lbl = sourceModalLoader.querySelector('[data-image-loader-label]');
                            if (lbl) lbl.textContent = '@lang("Original source could not be loaded")';
                        }
                    };
                    sourceModalImg.src = url;
                    if (sourceModalImg.complete && sourceModalImg.naturalWidth > 0) sourceModalImg.onload();
                }
                sourceModal.hidden = false;
                sourceModal.querySelector('[data-zoom-action="reset"]')?.click();
            }

            function closeLabSourceModal() {
                if (sourceModal) sourceModal.hidden = true;
                if (sourceModalImg) {
                    sourceModalImg.onload = null;
                    sourceModalImg.onerror = null;
                    sourceModalImg.removeAttribute('src');
                }
                if (sourceModalFrame) {
                    sourceModalFrame.dataset.imageState = 'loading';
                    sourceModalFrame.setAttribute('aria-busy', 'true');
                }
                if (sourceModalLoader) {
                    sourceModalLoader.hidden = false;
                    sourceModalLoader.classList.remove('is-error');
                    const lbl = sourceModalLoader.querySelector('[data-image-loader-label]');
                    if (lbl) lbl.textContent = '@lang("Loading original source")';
                }
            }

            function bindOriginalViewers(root) {
                root.querySelectorAll('[data-exam-image-viewer]').forEach(viewer => {
                    if (viewer.dataset.zoomBound) return;
                    viewer.dataset.zoomBound = 'true';
                    let zoom = 1;
                    const output = viewer.querySelector('[data-zoom-level]');
                    const frame = viewer.querySelector('.exam-image-frame');
                    const image = viewer.querySelector('[data-zoom-image]');
                    const loader = frame?.querySelector('[data-image-loader]');
                    const setState = (state, label) => {
                        if (!frame) return;
                        frame.dataset.imageState = state;
                        frame.setAttribute('aria-busy', state === 'loading' ? 'true' : 'false');
                        if (loader) {
                            loader.classList.toggle('is-error', state === 'error');
                            loader.hidden = state === 'ready';
                            const labelNode = loader.querySelector('[data-image-loader-label]');
                            if (labelNode && label) labelNode.textContent = label;
                        }
                    };
                    if (image) {
                        if (image.complete) {
                            image.naturalWidth > 0 ? setState('ready') : setState('error', '@lang("Original source could not be loaded")');
                        } else {
                            setState('loading');
                            image.addEventListener('load', () => setState('ready'), { once: true });
                            image.addEventListener('error', () => setState('error', '@lang("Original source could not be loaded")'), { once: true });
                        }
                    }
                    const update = (prevZoom = zoom) => {
                        let cx = 0.5, cy = 0.5;
                        if (frame && prevZoom > 1 && frame.scrollWidth > 0 && frame.scrollHeight > 0) {
                            cx = (frame.scrollLeft + frame.clientWidth / 2) / frame.scrollWidth;
                            cy = (frame.scrollTop + frame.clientHeight / 2) / frame.scrollHeight;
                        }
                        zoom = Number(zoom.toFixed(2));
                        if (zoom > 1) {
                            if (frame && !frame.dataset.lockedHeight && frame.clientHeight > 0) frame.dataset.lockedHeight = String(frame.clientHeight);
                            if (image && !image.dataset.baseWidth && image.clientWidth > 0) image.dataset.baseWidth = String(image.clientWidth);
                        }
                        viewer.dataset.zoom = String(zoom);
                        viewer.classList.toggle('is-zoomed', zoom > 1);
                        if (output) output.textContent = Math.round(zoom * 100) + '%';
                        if (frame) {
                            if (zoom <= 1) {
                                frame.style.height = ''; frame.style.maxHeight = '';
                                delete frame.dataset.lockedHeight;
                            } else if (frame.dataset.lockedHeight) {
                                frame.style.height = frame.dataset.lockedHeight + 'px';
                                frame.style.maxHeight = frame.dataset.lockedHeight + 'px';
                            }
                        }
                        if (image) {
                            if (zoom <= 1) {
                                image.style.width = ''; image.style.height = ''; image.style.maxWidth = ''; image.style.maxHeight = ''; image.style.margin = ''; image.style.transform = '';
                                delete image.dataset.baseWidth;
                            } else {
                                const baseW = Number(image.dataset.baseWidth) || image.clientWidth;
                                image.style.maxWidth = 'none'; image.style.maxHeight = 'none';
                                image.style.width = Math.round(baseW * zoom) + 'px'; image.style.height = 'auto';
                                image.style.margin = '0 auto'; image.style.transform = 'none';
                            }
                        }
                        if (frame) {
                            if (zoom <= 1) { frame.scrollLeft = 0; frame.scrollTop = 0; }
                            else {
                                requestAnimationFrame(() => {
                                    frame.scrollLeft = Math.max(0, cx * frame.scrollWidth - frame.clientWidth / 2);
                                    frame.scrollTop = Math.max(0, cy * frame.scrollHeight - frame.clientHeight / 2);
                                });
                            }
                        }
                    };
                    viewer.querySelectorAll('[data-zoom-action]').forEach(button => button.addEventListener('click', () => {
                        const prevZoom = zoom;
                        if (button.dataset.zoomAction === 'in') zoom = Math.min(3.5, zoom + 0.1);
                        else if (button.dataset.zoomAction === 'out') zoom = Math.max(1, zoom - 0.1);
                        else zoom = 1;
                        update(prevZoom);
                    }));
                    update();
                });
            }

            if (sourceModal && sourceModalBox) {
                bindOriginalViewers(sourceModal);
                sourceModal.querySelector('[data-source-modal-close]')?.addEventListener('click', closeLabSourceModal);
                document.addEventListener('keydown', e => {
                    if (e.key === 'Escape' && !sourceModal.hidden) closeLabSourceModal();
                });
                const dragHead = sourceModal.querySelector('[data-source-modal-drag]');
                if (dragHead) {
                    let dragState = null;
                    dragHead.addEventListener('pointerdown', e => {
                        if (e.target.closest('button') || e.button !== 0) return;
                        const rect = sourceModalBox.getBoundingClientRect();
                        sourceModalBox.classList.add('is-dragged');
                        sourceModalBox.style.left = rect.left + 'px';
                        sourceModalBox.style.top = rect.top + 'px';
                        dragState = { dx: e.clientX - rect.left, dy: e.clientY - rect.top };
                        dragHead.setPointerCapture(e.pointerId);
                        e.preventDefault();
                    });
                    dragHead.addEventListener('pointermove', e => {
                        if (!dragState) return;
                        const rect = sourceModalBox.getBoundingClientRect();
                        const maxX = Math.max(0, window.innerWidth - rect.width);
                        const maxY = Math.max(0, window.innerHeight - 40);
                        sourceModalBox.style.left = Math.min(Math.max(0, e.clientX - dragState.dx), maxX) + 'px';
                        sourceModalBox.style.top = Math.min(Math.max(0, e.clientY - dragState.dy), maxY) + 'px';
                    });
                    const endDrag = () => { dragState = null; };
                    dragHead.addEventListener('pointerup', endDrag);
                    dragHead.addEventListener('pointercancel', endDrag);
                }
                const resizeGrip = sourceModal.querySelector('[data-source-modal-resize]');
                if (resizeGrip) {
                    let resizeState = null;
                    resizeGrip.addEventListener('pointerdown', e => {
                        if (e.button !== 0) return;
                        const rect = sourceModalBox.getBoundingClientRect();
                        sourceModalBox.classList.add('is-dragged');
                        sourceModalBox.style.left = rect.left + 'px';
                        sourceModalBox.style.top = rect.top + 'px';
                        sourceModalBox.style.width = rect.width + 'px';
                        sourceModalBox.style.height = rect.height + 'px';
                        sourceModalBox.classList.add('is-resized');
                        resizeState = { x: e.clientX, y: e.clientY, w: rect.width, h: rect.height, left: rect.left, top: rect.top };
                        resizeGrip.setPointerCapture(e.pointerId);
                        e.preventDefault();
                    });
                    resizeGrip.addEventListener('pointermove', e => {
                        if (!resizeState) return;
                        const maxW = Math.max(320, Math.min(Math.floor(window.innerWidth * 0.96), window.innerWidth - resizeState.left));
                        const maxH = Math.max(240, Math.min(Math.floor(window.innerHeight * 0.92), window.innerHeight - resizeState.top));
                        sourceModalBox.style.width = Math.round(Math.min(Math.max(320, resizeState.w + e.clientX - resizeState.x), maxW)) + 'px';
                        sourceModalBox.style.height = Math.round(Math.min(Math.max(240, resizeState.h + e.clientY - resizeState.y), maxH)) + 'px';
                    });
                    const endResize = () => {
                        if (resizeState) {
                            const rect = sourceModalBox.getBoundingClientRect();
                            sourceModalSavedSize = { width: Math.round(rect.width), height: Math.round(rect.height) };
                        }
                        resizeState = null;
                    };
                    resizeGrip.addEventListener('pointerup', endResize);
                    resizeGrip.addEventListener('pointercancel', endResize);
                }
            }

            function findLabSourceDisplayRect(btn) {
                let el = null;
                if (btn === topoOrigBtn) {
                    el = topoImg;
                } else {
                    const row = btn.closest('.lab-original-row');
                    let node = row ? row.previousElementSibling : null;
                    while (node && node.tagName !== 'IMG' && !node.querySelector?.('img')) node = node.previousElementSibling;
                    if (node) el = node.tagName === 'IMG' ? node : (node.classList.contains('lab-solution-slice') ? node : (node.querySelector('img') || node));
                }
                if (el) {
                    const r = el.getBoundingClientRect();
                    if (r.width > 0 && r.height > 0) return { width: r.width, height: r.height };
                }
                const box = btn.closest('.lab-pane-box, .exam-question-card');
                if (box) {
                    const r = box.getBoundingClientRect();
                    if (r.width > 0) return { width: r.width, height: 0 };
                }
                return null;
            }

            document.addEventListener('click', e => {
                const btn = e.target.closest('[data-source-open]');
                if (!btn) return;
                openLabSourceModal(btn.dataset.sourceUrl || '', btn.dataset.sourceTitle || '@lang("Original Source")', findLabSourceDisplayRect(btn));
            });

            function renderLabVerify(lab) {
                if (verifyBadgeEl) {
                    verifyBadgeEl.classList.toggle('is-verified', !!lab.verified);
                    verifyBadgeEl.classList.toggle('is-unverified', !lab.verified);
                    verifyBadgeEl.innerHTML = lab.verified
                        ? '<i class="las la-check-circle" aria-hidden="true"></i> @lang("Verified")'
                        : '<i class="las la-exclamation-circle" aria-hidden="true"></i> @lang("Unverified")';
                }
                if (verifyRowEl) {
                    if (!canVerifyLabs) {
                        verifyRowEl.classList.add('d-none');
                        verifyRowEl.innerHTML = '';
                    } else if (lab.verified) {
                        verifyRowEl.classList.remove('d-none');
                        verifyRowEl.innerHTML = `<button type="button" class="btn btn--sm btn-outline--danger" data-lab-unverify><i class="las la-times-circle" aria-hidden="true"></i> @lang("Unverify")</button>`;
                    } else {
                        verifyRowEl.classList.remove('d-none');
                        verifyRowEl.innerHTML = `<button type="button" class="btn btn--sm btn-outline--success" data-lab-verify><i class="las la-check-circle" aria-hidden="true"></i> @lang("Mark as Verified")</button>`;
                    }
                }
                navGrid.querySelectorAll('[data-lab-go]').forEach(btn => {
                    const idx = parseInt(btn.getAttribute('data-lab-go'), 10);
                    btn.classList.toggle('is-verified', !!labs[idx]?.verified);
                });
            }

            verifyRowEl?.addEventListener('click', async e => {
                const unBtn = e.target.closest('[data-lab-unverify]');
                if (unBtn) {
                    const lab = labs[currentIndex];
                    if (!lab || !lab.verified) return;
                    unBtn.disabled = true;
                    try {
                        const response = await fetch(labUnverifyUrl, {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': csrfToken,
                                'X-Requested-With': 'XMLHttpRequest',
                                'X-Exam-Access': examAccessToken,
                                'X-Exam-Access-Expires': String(examAccessExpires)
                            },
                            body: JSON.stringify({ lab_id: lab.id })
                        });
                        const payload = await response.json().catch(() => ({}));
                        if (!response.ok || !payload.success) throw new Error('Unverify failed');
                        lab.verified = false;
                        lab.verified_by_name = '';
                        lab.verified_at_label = '';
                        renderLabVerify(lab);
                        if (typeof notify === 'function') notify('success', '@lang("Lab verification removed.")');
                    } catch (error) {
                        unBtn.disabled = false;
                        if (typeof notify === 'function') notify('error', '@lang("Unable to unverify this lab. Please try again.")');
                    }
                    return;
                }
                const btn = e.target.closest('[data-lab-verify]');
                if (!btn) return;
                const lab = labs[currentIndex];
                if (!lab || lab.verified) return;
                btn.disabled = true;
                try {
                    const response = await fetch(labVerifyUrl, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': csrfToken,
                            'X-Requested-With': 'XMLHttpRequest',
                            'X-Exam-Access': examAccessToken,
                            'X-Exam-Access-Expires': String(examAccessExpires)
                        },
                        body: JSON.stringify({ lab_id: lab.id })
                    });
                    const payload = await response.json().catch(() => ({}));
                    if (!response.ok || !payload.success) throw new Error('Verify failed');
                    lab.verified = true;
                    lab.verified_by_name = payload.verified_by_name || '';
                    lab.verified_at_label = payload.verified_at_label || '';
                    renderLabVerify(lab);
                    if (typeof notify === 'function') notify('success', '@lang("Lab marked as verified.")');
                } catch (error) {
                    btn.disabled = false;
                    if (typeof notify === 'function') notify('error', '@lang("Unable to verify this lab. Please try again.")');
                }
            });

            function renderLab(index) {
                const lab = labs[index];
                if (!lab) return;
                if (lab.locked) {
                    if (typeof notify === 'function') notify('warning', '@lang("Upgrade your subscription plan to unlock this lab.")');
                    return;
                }
                const previousIndex = currentIndex;
                currentIndex = index;
                if (previousIndex !== index) saveLabPosition(index);
                viewedSet.add(index);
                if (!revealedByLab[index]) revealedByLab[index] = new Set();
                saveLabState();

                const labNo = lab.lab_number || (index + 1);
                currentNumEl.textContent = labNo;
                topoNumEl.textContent = labNo;

                topoZoom = 1; topoPanX = 0; topoPanY = 0;
                taskZoom = 1; taskPanX = 0; taskPanY = 0; taskBlurred = false;
                topoImg.classList.remove('is-blurred');
                topoImg.src = lab.topology_image || '';
                topoImg.style.display = lab.topology_image ? 'block' : 'none';
                applyTopoTransform();

                const tasks = Array.isArray(lab.tasks) ? lab.tasks : [];
                let tHtml = '';
                let hasTaskImgs = false;
                tasks.forEach((task, tIdx) => {
                    const stmt = (task.taskText || task.text || '').trim();
                    const tImgs = getImages(task, 'taskImages', 'taskImage');
                    if (tImgs.length > 0) hasTaskImgs = true;
                    const tOrigs = lab.task_originals?.[tIdx] || [];
                    tHtml += `${stmt ? `<div class="lab-task-statement">${escapeHtml(stmt)}</div>` : ''}${tImgs.map((img, imgIdx) => `<div class="lab-task-stage"><img src="${escapeHtml(img)}" alt="Task exhibit" loading="lazy"></div>${tOrigs[imgIdx] ? `<div class="lab-original-row"><button type="button" class="btn btn--sm btn-outline--info lab-source-icon-btn" data-source-open data-source-url="${escapeHtml(tOrigs[imgIdx])}" data-source-title="@lang('Original Source') - ${escapeHtml(task.label || `Task ${tIdx + 1}`)}" title="@lang('Original Source')" aria-label="@lang('Original Source')"><i class="las la-file-image" aria-hidden="true"></i></button></div>` : ''}`).join('')}`;
                });
                taskListEl.innerHTML = tHtml || `<p class="mb-0 opacity-75">@lang('No tasks configured.')</p>`;
                if (taskZoomControls) taskZoomControls.classList.toggle('d-none', !hasTaskImgs);
                applyTaskTransform();

                prevBtn.disabled = index <= 0;
                let hasNext = false;
                for (let i = index + 1; i < labs.length; i++) { if (!labs[i].locked) { hasNext = true; break; } }
                nextBtn.classList.toggle('d-none', !hasNext);
                exitBtn.classList.toggle('d-none', hasNext);
                const isMarked = reviewSet.has(index);
                markReviewBtn.classList.toggle('active', isMarked);
                markReviewBtn.innerHTML = isMarked
                    ? '<i class="las la-flag" aria-hidden="true"></i> @lang("Remove Review Mark")'
                    : '<i class="las la-flag" aria-hidden="true"></i> @lang("Mark for Review")';

                navGrid.querySelectorAll('[data-lab-go]').forEach(btn => {
                    const idx = parseInt(btn.getAttribute('data-lab-go'), 10);
                    btn.classList.toggle('is-current', idx === index);
                    btn.classList.toggle('is-answered', viewedSet.has(idx) && idx !== index);
                    btn.classList.toggle('is-review', reviewSet.has(idx));
                });

                renderLabVerify(lab);
                renderSolutions();
                if (topoOrigBtn) {
                    topoOrigBtn.classList.toggle('d-none', !lab.topology_original);
                    topoOrigBtn.dataset.sourceUrl = lab.topology_original || '';
                }
                if (document.fullscreenElement === rootEl) {
                    rootEl.scrollTo({ top: 0, behavior: 'smooth' });
                } else {
                    const rect = rootEl.getBoundingClientRect();
                    window.scrollTo({ top: Math.max(0, window.scrollY + rect.top - 80), behavior: 'smooth' });
                }
            }

            taskListEl.addEventListener('click', e => {
                const btn = e.target.closest('[data-reveal-task]');
                if (!btn) return;
                const tIdx = parseInt(btn.getAttribute('data-reveal-task'), 10);
                const revSet = revealedByLab[currentIndex] || (revealedByLab[currentIndex] = new Set());
                if (revSet.has(tIdx)) revSet.delete(tIdx);
                else revSet.add(tIdx);
                renderLab(currentIndex);
            });

            solScrollEl.addEventListener('click', e => {
                const copyBtn = e.target.closest('[data-copy-cmd]');
                if (copyBtn) {
                    navigator.clipboard?.writeText(copyBtn.getAttribute('data-copy-cmd'));
                    if (typeof notify === 'function') notify('success', '@lang("Commands copied")');
                }
            });

            toggleAllBtn?.addEventListener('click', () => {
                const tasks = Array.isArray(labs[currentIndex]?.tasks) ? labs[currentIndex].tasks : [];
                const revSet = revealedByLab[currentIndex] || (revealedByLab[currentIndex] = new Set());
                if (revSet.size >= tasks.length) revSet.clear();
                else tasks.forEach((_, i) => revSet.add(i));
                renderLab(currentIndex);
            });

            markReviewBtn.addEventListener('click', () => {
                if (reviewSet.has(currentIndex)) reviewSet.delete(currentIndex);
                else reviewSet.add(currentIndex);
                renderLab(currentIndex);
            });

            solBlurBtn?.addEventListener('click', () => {
                solutionsBlurred = !solutionsBlurred;
                solScrollEl.classList.toggle('solutions-are-blurred', solutionsBlurred);
            });

            prevBtn.addEventListener('click', () => { if (currentIndex > 0) renderLab(currentIndex - 1); });
            nextBtn.addEventListener('click', () => {
                for (let i = currentIndex + 1; i < labs.length; i++) { if (!labs[i].locked) { renderLab(i); break; } }
            });

            document.getElementById('taskZoomIn')?.addEventListener('click', () => { taskZoom = Math.min(3, +(taskZoom + 0.1).toFixed(2)); applyTaskTransform(); });
            document.getElementById('taskZoomOut')?.addEventListener('click', () => {
                taskZoom = Math.max(1, +(taskZoom - 0.1).toFixed(2));
                if (taskZoom === 1) { taskPanX = 0; taskPanY = 0; }
                applyTaskTransform();
            });
            document.getElementById('taskZoomReset')?.addEventListener('click', () => {
                taskZoom = 1; taskPanX = 0; taskPanY = 0; applyTaskTransform();
            });
            document.getElementById('taskBlurBtn')?.addEventListener('click', () => { taskBlurred = !taskBlurred; applyTaskTransform(); });
            taskListEl.addEventListener('mousedown', e => {
                const stage = e.target.closest('.lab-task-stage');
                if (!stage || taskZoom <= 1) return;
                e.preventDefault();
                taskDragging = true; taskStartX = e.clientX - taskPanX; taskStartY = e.clientY - taskPanY;
                stage.classList.add('is-dragging');
            });

            document.getElementById('topoZoomIn')?.addEventListener('click', () => { topoZoom = Math.min(3, +(topoZoom + 0.1).toFixed(2)); applyTopoTransform(); });
            document.getElementById('topoZoomOut')?.addEventListener('click', () => {
                topoZoom = Math.max(1, +(topoZoom - 0.1).toFixed(2));
                if (topoZoom === 1) { topoPanX = 0; topoPanY = 0; }
                applyTopoTransform();
            });
            document.getElementById('topoZoomReset')?.addEventListener('click', () => {
                topoZoom = 1; topoPanX = 0; topoPanY = 0; applyTopoTransform();
            });
            document.getElementById('topoBlurBtn')?.addEventListener('click', () => topoImg.classList.toggle('is-blurred'));
            topoStage.addEventListener('mousedown', e => {
                if (topoZoom <= 1) return;
                e.preventDefault();
                topoDragging = true; topoStartX = e.clientX - topoPanX; topoStartY = e.clientY - topoPanY;
                topoStage.classList.add('is-dragging');
            });
            window.addEventListener('mousemove', e => {
                if (topoDragging) {
                    topoPanX = e.clientX - topoStartX; topoPanY = e.clientY - topoStartY;
                    applyTopoTransform();
                }
                if (taskDragging) {
                    taskPanX = e.clientX - taskStartX; taskPanY = e.clientY - taskStartY;
                    applyTaskTransform();
                }
            });
            window.addEventListener('mouseup', () => {
                if (topoDragging) { topoDragging = false; topoStage.classList.remove('is-dragging'); }
                if (taskDragging) {
                    taskDragging = false;
                    taskListEl.querySelectorAll('.lab-task-stage.is-dragging').forEach(s => s.classList.remove('is-dragging'));
                }
            });

            navGrid.addEventListener('click', e => {
                const goBtn = e.target.closest('[data-lab-go]');
                if (goBtn) { renderLab(parseInt(goBtn.getAttribute('data-lab-go'), 10)); return; }
                if (e.target.closest('[data-lab-locked]') && typeof notify === 'function') {
                    notify('warning', '@lang("Upgrade your plan to unlock all labs.")');
                }
            });

            const examToastWrapperClasses = ['iziToast-wrapper-topRight', 'iziToast-wrapper-topCenter'];
            const syncExamToastWrappers = () => {
                if (!rootEl) return;
                const inFullscreen = document.fullscreenElement === rootEl;
                document.querySelectorAll('.iziToast-wrapper').forEach(wrapper => {
                    if (inFullscreen) { if (wrapper.parentElement !== rootEl) rootEl.appendChild(wrapper); }
                    else if (wrapper.parentElement && wrapper.parentElement !== document.body) document.body.appendChild(wrapper);
                });
                if (!inFullscreen) return;
                examToastWrapperClasses.forEach(positionClass => {
                    if (document.querySelector('.iziToast-wrapper.' + positionClass)) return;
                    const wrapper = document.createElement('div');
                    wrapper.classList.add('iziToast-wrapper', positionClass);
                    rootEl.appendChild(wrapper);
                });
            };

            fullscreenBtn?.addEventListener('click', () => {
                if (!document.fullscreenElement) rootEl.requestFullscreen?.().catch(() => {});
                else document.exitFullscreen?.().catch(() => {});
            });
            document.addEventListener('fullscreenchange', () => {
                syncExamToastWrappers();
                const isFs = document.fullscreenElement === rootEl;
                if (isFs) hasEnteredFullscreen = true;
                else if (examSecurityEnabled && hasEnteredFullscreen) {
                    showSecurityOverlay('fullscreen_exit', false);
                }
                fullscreenBtn?.setAttribute('aria-pressed', isFs ? 'true' : 'false');
                const icon = fullscreenBtn?.querySelector('[data-fullscreen-icon]');
                const label = fullscreenBtn?.querySelector('[data-fullscreen-label]');
                if (icon) icon.className = isFs ? 'las la-compress' : 'las la-expand';
                if (label) label.textContent = isFs ? fullscreenBtn.dataset.exitLabel : fullscreenBtn.dataset.enterLabel;
            });

            function showSecurityOverlay(eventName, temporary = false) {
                if (!examSecurityEnabled || !securityOverlay) return;
                if (securityNoticeTimer) window.clearTimeout(securityNoticeTimer);
                const msgs = {
                    screen_capture: 'Screen capture is restricted to protect exam content.',
                    copy: 'Copying exam content is restricted.',
                    contextmenu: 'Inspection and context-menu actions are restricted.',
                    print_attempt: 'Printing exam content is restricted.',
                    shortcut_attempt: 'This shortcut was blocked while protecting exam content.',
                    window_blur: 'Your lab is paused while the window is not active. Return to continue.',
                    fullscreen_exit: 'Full-screen mode was exited. Return to continue.'
                };
                if (securityOverlayText) securityOverlayText.textContent = msgs[eventName] || 'This exam content is protected.';
                securityOverlay.hidden = false;
                securityOverlay.setAttribute('aria-hidden', 'false');
                requestAnimationFrame(() => securityOverlay.classList.add('is-visible'));
                logSecurityEvent(eventName, {});
                if (temporary) securityNoticeTimer = window.setTimeout(hideSecurityOverlay, 2400);
            }
            function hideSecurityOverlay() {
                if (!securityOverlay) return;
                securityOverlay.classList.remove('is-visible');
                securityOverlay.setAttribute('aria-hidden', 'true');
                securityOverlay.hidden = true;
            }
            resumeFromSecurityOverlay?.addEventListener('click', hideSecurityOverlay);

            if (examSecurityEnabled) {
                document.addEventListener('contextmenu', e => {
                    if (rootEl.contains(e.target)) { e.preventDefault(); showSecurityOverlay('contextmenu', true); }
                }, true);
                document.addEventListener('copy', e => {
                    if (rootEl.contains(e.target) && !e.target.closest('input, textarea, [data-copy-cmd]')) {
                        e.preventDefault(); showSecurityOverlay('copy', true);
                    }
                }, true);
                document.addEventListener('keydown', e => {
                    const key = String(e.key || '').toLowerCase();
                    const isPrt = e.code === 'PrintScreen' || ['printscreen', 'snapshot', 'prtsc'].includes(key);
                    const isWinClip = Boolean(e.metaKey || e.getModifierState?.('OS')) && e.shiftKey && key === 's';
                    if (isPrt || isWinClip) { lastScreenCaptureAt = Date.now(); e.preventDefault(); showSecurityOverlay('screen_capture', false); return; }
                    if ((e.ctrlKey || e.metaKey) && ['p', 's', 'u'].includes(key)) { e.preventDefault(); showSecurityOverlay(key === 'p' ? 'print_attempt' : 'shortcut_attempt', true); }
                    if (e.key === 'F12' || ((e.ctrlKey || e.metaKey) && e.shiftKey && ['i', 'j', 'c'].includes(key))) { e.preventDefault(); showSecurityOverlay('shortcut_attempt', true); }
                }, true);
                document.addEventListener('keyup', e => {
                    const key = String(e.key || '').toLowerCase();
                    if (e.code === 'PrintScreen' || ['printscreen', 'snapshot', 'prtsc'].includes(key)) {
                        lastScreenCaptureAt = Date.now(); e.preventDefault(); showSecurityOverlay('screen_capture', false);
                    }
                }, true);
                window.addEventListener('beforeprint', () => showSecurityOverlay('print_attempt', false));
                window.addEventListener('blur', () => {
                    const isCapture = (Date.now() - lastScreenCaptureAt) < 1500;
                    showSecurityOverlay(isCapture ? 'screen_capture' : 'window_blur', false);
                    lastScreenCaptureAt = 0;
                });
            }

            const backdrop = document.getElementById('labScratchBackdrop');
            const cliPane = document.getElementById('labCliPane');
            const notesPane = document.getElementById('labNotesPane');
            const cliOutput = document.getElementById('labCliOutput');
            const cliPrompt = document.getElementById('labCliPrompt');
            const cliInput = document.getElementById('labCliInput');
            const notesArea = document.getElementById('labNotesTextarea');
            let cliMode = 'user', hostname = 'Router';

            function updatePrompt() {
                cliPrompt.textContent = cliMode === 'user' ? `${hostname}>` : (cliMode === 'priv' ? `${hostname}#` : `${hostname}(config)#`);
            }
            function appendCli(text) { cliOutput.textContent += text + '\n'; cliOutput.scrollTop = cliOutput.scrollHeight; }
            appendCli('Cisco IOS Lab Scratchpad ready. Type "help" for commands.');

            cliInput?.addEventListener('keydown', e => {
                if (e.key !== 'Enter') return;
                const cmd = cliInput.value.trim();
                cliInput.value = '';
                appendCli(`${cliPrompt.textContent} ${cmd}`);
                const lower = cmd.toLowerCase();
                if (!cmd) return;
                if (lower === 'clear') { cliOutput.textContent = ''; return; }
                if (lower === 'help' || lower === '?') appendCli('Available: enable, disable, conf t, exit, end, hostname <name>, show run, clear');
                else if (lower === 'enable' || lower === 'en') { cliMode = 'priv'; updatePrompt(); }
                else if (lower === 'disable') { cliMode = 'user'; updatePrompt(); }
                else if (lower === 'conf t' || lower === 'configure terminal') {
                    if (cliMode === 'priv') { cliMode = 'config'; updatePrompt(); } else appendCli('% Invalid input: enter enable mode first.');
                }
                else if (lower === 'exit' || lower === 'end') { cliMode = cliMode === 'config' ? 'priv' : 'user'; updatePrompt(); }
                else if (lower.startsWith('hostname ') && cliMode === 'config') { hostname = cmd.slice(9).trim() || hostname; updatePrompt(); }
                else if (lower.startsWith('show ')) appendCli(`! Simulated output for: ${cmd}\nhostname ${hostname}\n!`);
                else appendCli(`! Recorded: ${cmd}`);
            });

            document.getElementById('labScratchToggle')?.addEventListener('click', () => {
                notesArea.value = localStorage.getItem(`dumps_lab_notes_${labs[currentIndex]?.id || currentIndex}`) || '';
                backdrop.classList.remove('d-none');
            });
            document.getElementById('labScratchClose')?.addEventListener('click', () => backdrop.classList.add('d-none'));
            notesArea?.addEventListener('input', () => localStorage.setItem(`dumps_lab_notes_${labs[currentIndex]?.id || currentIndex}`, notesArea.value));
            backdrop?.querySelectorAll('[data-scratch-tab]').forEach(tab => {
                tab.addEventListener('click', () => {
                    const isCli = tab.getAttribute('data-scratch-tab') === 'cli';
                    cliPane.classList.toggle('d-none', !isCli);
                    notesPane.classList.toggle('d-none', isCli);
                    backdrop.querySelectorAll('[data-scratch-tab]').forEach(b => {
                        b.classList.toggle('btn--base', b === tab);
                        b.classList.toggle('btn--dark', b !== tab);
                    });
                });
            });

            (() => {
                const dialog = document.getElementById('labScratchDialog');
                const header = document.getElementById('labScratchHeader');
                if (!dialog || !header) return;
                let dragging = false, startX = 0, startY = 0, origLeft = 0, origTop = 0;
                const onStart = (cx, cy) => {
                    const rect = dialog.getBoundingClientRect();
                    dragging = true;
                    startX = cx;
                    startY = cy;
                    origLeft = rect.left;
                    origTop = rect.top;
                    dialog.style.right = 'auto';
                    dialog.style.bottom = 'auto';
                    dialog.style.left = origLeft + 'px';
                    dialog.style.top = origTop + 'px';
                };
                const onMove = (cx, cy) => {
                    if (!dragging) return;
                    const maxLeft = Math.max(8, window.innerWidth - dialog.offsetWidth - 8);
                    const maxTop = Math.max(8, window.innerHeight - dialog.offsetHeight - 8);
                    dialog.style.left = Math.max(8, Math.min(maxLeft, origLeft + (cx - startX))) + 'px';
                    dialog.style.top = Math.max(8, Math.min(maxTop, origTop + (cy - startY))) + 'px';
                };
                const onEnd = () => { dragging = false; };
                header.addEventListener('mousedown', e => {
                    if (e.target.closest('button')) return;
                    e.preventDefault();
                    onStart(e.clientX, e.clientY);
                });
                window.addEventListener('mousemove', e => onMove(e.clientX, e.clientY));
                window.addEventListener('mouseup', onEnd);
                header.addEventListener('touchstart', e => {
                    if (e.target.closest('button') || !e.touches[0]) return;
                    onStart(e.touches[0].clientX, e.touches[0].clientY);
                }, { passive: true });
                window.addEventListener('touchmove', e => {
                    if (dragging && e.touches[0]) onMove(e.touches[0].clientX, e.touches[0].clientY);
                }, { passive: true });
                window.addEventListener('touchend', onEnd);
                const resizeGrip = dialog.querySelector('[data-scratch-resize]');
                if (resizeGrip) {
                    let resizeState = null;
                    resizeGrip.addEventListener('pointerdown', e => {
                        if (e.button !== 0) return;
                        const rect = dialog.getBoundingClientRect();
                        dialog.style.right = 'auto';
                        dialog.style.bottom = 'auto';
                        dialog.style.left = rect.left + 'px';
                        dialog.style.top = rect.top + 'px';
                        dialog.style.width = rect.width + 'px';
                        dialog.style.height = rect.height + 'px';
                        dialog.classList.add('is-resized');
                        resizeState = { x: e.clientX, y: e.clientY, w: rect.width, h: rect.height, left: rect.left, top: rect.top };
                        resizeGrip.setPointerCapture(e.pointerId);
                        e.preventDefault();
                    });
                    resizeGrip.addEventListener('pointermove', e => {
                        if (!resizeState) return;
                        const maxW = Math.max(360, Math.min(Math.floor(window.innerWidth * 0.96), window.innerWidth - resizeState.left));
                        const maxH = Math.max(260, Math.min(Math.floor(window.innerHeight * 0.92), window.innerHeight - resizeState.top));
                        dialog.style.width = Math.round(Math.min(Math.max(360, resizeState.w + e.clientX - resizeState.x), maxW)) + 'px';
                        dialog.style.height = Math.round(Math.min(Math.max(260, resizeState.h + e.clientY - resizeState.y), maxH)) + 'px';
                    });
                    const endResize = () => { resizeState = null; };
                    resizeGrip.addEventListener('pointerup', endResize);
                    resizeGrip.addEventListener('pointercancel', endResize);
                }
            })();

            renderLab(initialLabIndex);
        })();
    </script>
@endpush
