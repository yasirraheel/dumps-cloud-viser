<?php

namespace App\Http\Controllers\User;

use App\Constants\Status;
use App\Http\Controllers\Controller;
use App\Models\AttendExam;
use App\Models\Exam;
use App\Models\Lab;
use App\Models\ExamAnswer;
use App\Models\GetCertificateUser;
use App\Models\Question;
use App\Models\User;
use App\Support\ExamRandomizer;
use App\Support\ExamScoreCalculator;
use App\Support\ExamSimulationSettings;
use App\Support\ExamWatermarkSettings;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

class ExamController extends Controller {
    public function start($slug) {
        $exam = Exam::active()->running()->where('slug', $slug)->firstOrFail();
        if ($exam->isLabs()) {
            return $this->startLabsExam($exam);
        }
        $allQuestionIds = $this->orderedQuestionIds($exam);
        abort_if(count($allQuestionIds) < 1, 404, 'This exam has no active questions.');
        $availableQuestionCount = count($allQuestionIds);

        $user = auth()->user();

        if (!$user->plan_id) {
            $notify[] = ['error', 'You do not have any active subscription plan.'];
            return back()->withNotify($notify);
        }

        if (!$user->plan?->allowsExam($exam)) {
            $notify[] = ['error', 'Your current plan does not include this exam bank.'];
            return to_route('pricing')->withNotify($notify);
        }

        if ($user->expired_date < now()->format('Y-m-d')) {
            $notify[] = ['error', 'Your subscription plan has expired. Please renew to continue using the service.'];
            return back()->withNotify($notify);

        }

        if ($user->exam_limit <= 0) {
            $notify[] = ['error', 'You do not have enough credit to perform this action.'];
            return back()->withNotify($notify);
        }

        $allQuestionIds = $this->questionIdsForPlan($exam, $allQuestionIds, $user->plan);
        $questionCount = count($allQuestionIds);
        abort_if($questionCount < 1, 404, 'This exam has no questions available in your current plan.');

        // Every entry from All Exams is a fresh attempt and must pass through settings.
        $pageTitle = 'Exam Settings';
        $examSettings = array_merge($this->defaultExamSettings(), (array) ($user->exam_preferences ?? []));
        $simulationAllowed = $user->plan?->allowsSimulation() ?? false;
        $simulationSettings = ExamSimulationSettings::current();
        if (!$simulationAllowed && ($examSettings['mode'] ?? 'study') === 'simulation') {
            $examSettings['mode'] = 'study';
        }
        return view('Template::user.exams.configure', compact('pageTitle', 'exam', 'questionCount', 'availableQuestionCount', 'examSettings', 'simulationAllowed', 'simulationSettings'));
    }

    public function plain($slug) {
        $exam = Exam::active()->running()->where('slug', $slug)->firstOrFail();
        if ($exam->isLabs()) {
            return $this->startLabsExam($exam);
        }
        $allQuestionIds = $this->orderedQuestionIds($exam);
        abort_if(count($allQuestionIds) < 1, 404, 'This exam has no active questions.');

        $user = auth()->user();
        if (!$user->plan_id) {
            $notify[] = ['error', 'You do not have any active subscription plan.'];
            return back()->withNotify($notify);
        }
        if (!$user->plan?->allowsExam($exam)) {
            $notify[] = ['error', 'Your current plan does not include this exam bank.'];
            return to_route('pricing')->withNotify($notify);
        }
        if ($user->expired_date < now()->format('Y-m-d')) {
            $notify[] = ['error', 'Your subscription plan has expired. Please renew to continue using the service.'];
            return back()->withNotify($notify);
        }

        $allowedIds = $this->questionIdsForPlan($exam, $allQuestionIds, $user->plan);
        abort_if(count($allowedIds) < 1, 404, 'This exam has no questions available in your current plan.');

        $questionsById = Question::with('options')->whereIn('id', $allowedIds)->get()->keyBy('id');
        $questions = collect($allowedIds)->map(fn ($id) => $questionsById->get($id))->filter()->values();
        $pageTitle = $exam->title . ' — Plain Scroll';

        return view('Template::user.exams.plain', compact('pageTitle', 'exam', 'questions'));
    }

    public function resume($id) {
        $attendExam = AttendExam::where('user_id', auth()->id())
            ->where('is_submit', Status::NO)
            ->findOrFail($id);
        $exam = Exam::active()->running()->whereKey($attendExam->exam_id)->firstOrFail();

        return $this->renderAttempt($exam, $attendExam, 'Resume Exam');
    }

    public function take($id) {
        $attendExam = AttendExam::where('user_id', auth()->id())
            ->where('is_submit', Status::NO)
            ->findOrFail($id);
        $exam = Exam::active()->running()->whereKey($attendExam->exam_id)->firstOrFail();

        return $this->renderAttempt($exam, $attendExam, 'Start Exam');
    }

    private function renderAttempt(Exam $exam, AttendExam $attendExam, string $pageTitle) {
        if ($exam->isLabs()) {
            return $this->renderLabsAttempt($exam, $attendExam, $pageTitle);
        }
        $user = auth()->user();
        [$examAccessToken, $examAccessTokenExpires] = $this->examAccessCredentials($attendExam);
        $generalSettings = gs();
        $examSecurityEnabled = (bool) ($generalSettings->exam_security_enabled ?? true);
        $securityWatermarkSettings = ExamWatermarkSettings::current();
        $availableQuestionCount = count($this->orderedQuestionIds($exam));
        $allQuestionIds = $this->attemptQuestionIds($exam, $attendExam);
        // Keep older in-progress attempts resumable with their original admin duration.
        if (!$attendExam->exam_settings) {
            $legacySettings = $this->defaultExamSettings();
            $legacySettings['timer'] = 'legacy_duration';
            $attendExam->exam_settings = $legacySettings;
            if ($attendExam->remaining_seconds === null) {
                $attendExam->remaining_seconds = (int) $exam->duration * 60;
            }
            $attendExam->end_time = null;
            $attendExam->save();
        }

        $flowQuestionIds = $this->flowQuestionIds($allQuestionIds, $attendExam);
        $questionCount = count($flowQuestionIds);
        abort_if($questionCount < 1, 404, 'This exam has no active questions.');
        if ($this->isCustomAttempt($attendExam)) {
            // A custom exam's question set is exactly its saved flow. The
            // primary bank's full size must not render locked bubbles or
            // scale the timer label for questions that are not in this exam.
            $availableQuestionCount = $questionCount;
        }

        $settings = $attendExam->exam_settings
            ? $this->settingsForAttempt($attendExam)
            : array_merge($this->defaultExamSettings(), ['timer' => 'legacy_duration']);
        $showAnswers = (bool) ($settings['include_show_answer'] ?? true)
            && ($user->plan?->hasFeature('answer_explanations') ?? false);
        $showLiveScore = (bool) ($settings['show_score_live'] ?? true);
        $timerLabel = $this->timerLabel($settings, $questionCount, $availableQuestionCount);
        $liveScore = $this->liveScoreForAttempt($exam, $attendExam, $allQuestionIds, $flowQuestionIds, true);
        $isSimulation = ($settings['mode'] ?? 'study') === 'simulation';
        $preventBack = (bool) ($settings['prevent_back'] ?? $isSimulation);
        $sessionIncorrect = [];
        foreach ($isSimulation ? [] : $flowQuestionIds as $flowIndex => $questionId) {
            $result = $liveScore['question_results'][$questionId] ?? [];
            if (!empty($result['answered']) && empty($result['is_correct'])) {
                $sessionIncorrect[] = $flowIndex;
            }
        }

        $verifiedQuestionIds = Question::whereIn('id', $flowQuestionIds)
            ->whereNotNull('verified_at')
            ->pluck('id')
            ->map(fn ($verifiedId) => (string) $verifiedId)
            ->all();
        $sessionVerified = [];
        foreach ($flowQuestionIds as $flowIndex => $questionId) {
            if (in_array((string) $questionId, $verifiedQuestionIds, true)) {
                $sessionVerified[] = $flowIndex;
            }
        }
        $sessionUnverified = array_values(array_diff(array_keys($flowQuestionIds), $sessionVerified));

        $sessionAnswers    = $attendExam->session_answers ?? [];
        $sessionAnswerData = $attendExam->session_answer_data ?? [];
        $sessionIndex      = max(0, min($questionCount - 1, (int) ($attendExam->current_question ?? 0)));
        $sessionAttempted = array_values(array_unique(array_filter(
            array_map('intval', (array) (($attendExam->exam_settings ?? [])['attempted_questions'] ?? [])),
            fn ($index) => $index >= 0 && $index < $questionCount
        )));
        if (!$sessionAttempted && $sessionIndex > 0) {
            $sessionAttempted = range(0, $sessionIndex - 1);
        }
        $sessionRemaining  = $attendExam->remaining_seconds;
        $sessionPaused = (bool) ($attendExam->is_paused ?? false);
        $sessionFlagged    = $this->globalIndicesToFlowIndices((array) ($attendExam->flagged_questions ?? []), $flowQuestionIds, $allQuestionIds);
        // Mark for Review is global per user: a question marked in any
        // bank, custom exam or simulation shows marked everywhere.
        if (\Illuminate\Support\Facades\Schema::hasTable('user_question_marks')) {
            $markedQuestionIds = DB::table('user_question_marks')
                ->where('user_id', $user->id)
                ->whereIn('question_id', $flowQuestionIds)
                ->pluck('question_id')
                ->map(fn ($id) => (string) $id)
                ->all();
            foreach ($flowQuestionIds as $flowIndex => $questionId) {
                if (in_array((string) $questionId, $markedQuestionIds, true)) {
                    $sessionFlagged[] = $flowIndex;
                }
            }
            $sessionFlagged = array_values(array_unique($sessionFlagged));
        }
        $sessionRevealed   = $this->globalIndicesToFlowIndices((array) ($attendExam->revealed_questions ?? []), $flowQuestionIds, $allQuestionIds);
        $sessionCommitted  = $this->globalIndicesToFlowIndices((array) ($attendExam->committed_questions ?? []), $flowQuestionIds, $allQuestionIds);
        $answeredIndexes = [];
        foreach ($flowQuestionIds as $index => $questionId) {
            $hasSavedAnswer = array_key_exists($questionId, $sessionAnswers);
            $hasSavedDragAnswer = !empty($sessionAnswerData[$questionId] ?? []);
            // The live score also counts answers already stored as exam
            // answer rows (for example a retake that keeps previous answers).
            // The nav board must use the same source, otherwise answered
            // questions render unanswered while the score counts them.
            $hasScoredAnswer = !empty($liveScore['question_results'][$questionId]['answered']);
            if ($hasSavedAnswer || $hasSavedDragAnswer || $hasScoredAnswer) {
                $answeredIndexes[] = $index;
            }
        }
        $sessionAttempted = array_values(array_unique(array_merge(
            $sessionAttempted,
            $answeredIndexes,
            $sessionCommitted
        )));
        sort($sessionAttempted);
        $question          = $this->loadQuestionForAttempt($exam, $flowQuestionIds[$sessionIndex], $attendExam);
        $savedAnswer       = $sessionAnswers[(string) $question->id] ?? $sessionAnswers[$question->id] ?? null;
        $savedDragData     = $sessionAnswerData[(string) $question->id] ?? $sessionAnswerData[$question->id] ?? [];
        [$savedAnswer, $savedDragData] = $this->storedAnswerFallback($attendExam, $question, $savedAnswer, (array) $savedDragData);
        $currentGlobalIndex = array_search((string) $question->id, $allQuestionIds, true);
        $isQuestionCommitted = $currentGlobalIndex !== false
            && in_array((int) $currentGlobalIndex, array_map('intval', (array) ($attendExam->committed_questions ?? [])), true);
        $dragFeedback = $isQuestionCommitted && !$isSimulation && $question->question_type === 'drag_drop'
            ? $this->dragDropFeedbackForQuestion($question, $savedDragData)
            : null;

        return view('Template::user.exams.start', compact(
            'pageTitle', 'exam', 'attendExam', 'question', 'questionCount', 'savedAnswer', 'savedDragData',
            'sessionIndex', 'sessionRemaining', 'sessionPaused', 'sessionFlagged', 'sessionRevealed', 'sessionAttempted', 'answeredIndexes',
            'sessionCommitted', 'sessionIncorrect', 'sessionVerified', 'sessionUnverified', 'settings', 'showAnswers', 'showLiveScore', 'timerLabel', 'liveScore', 'dragFeedback', 'availableQuestionCount',
            'examAccessToken', 'examAccessTokenExpires', 'examSecurityEnabled', 'securityWatermarkSettings', 'isSimulation', 'preventBack'
        ));
    }

    private function activeAttempt($id): AttendExam {
        return AttendExam::where('user_id', auth()->id())
            ->where('is_submit', Status::NO)
            ->findOrFail($id);
    }

    private function examAccessCredentials(AttendExam $attempt): array
    {
        $expires = now()->addHours(24)->timestamp;
        $payload = implode('|', [$attempt->id, $attempt->user_id, $expires]);

        return [$this->signExamAccessPayload($payload), $expires];
    }

    private function signExamAccessPayload(string $payload): string
    {
        return hash_hmac('sha256', $payload, (string) config('app.key'));
    }

    private function validateExamAccess(Request $request, AttendExam $attempt): void
    {
        $expires = (int) ($request->header('X-Exam-Access-Expires') ?: $request->input('exam_access_expires'));
        $token = (string) ($request->header('X-Exam-Access') ?: $request->input('exam_access_token'));
        $now = now()->timestamp;
        $payload = implode('|', [$attempt->id, $attempt->user_id, $expires]);

        abort_unless(
            $expires >= $now
            && $expires <= $now + (24 * 60 * 60) + 30
            && $token !== ''
            && hash_equals($this->signExamAccessPayload($payload), $token),
            403,
            'This exam session access token is invalid or expired.'
        );
    }

    private function dragDropFeedbackForQuestion(Question $question, array $submitted): array {
        $data = ExamScoreCalculator::decodeAnswerData($question->answer_data ?? []);
        $slotResults = ExamScoreCalculator::dragDropSlotResults($data, $submitted);

        return [
            'is_correct' => count($slotResults) > 0
                && collect($slotResults)->every(fn ($result) => ($result['status'] ?? null) === 'correct'),
            'correct_matches' => (array) ($data['correctMatches'] ?? []),
            'slot_results' => $slotResults,
        ];
    }

    public function begin(Request $request, $slug) {
        $exam = Exam::active()->running()->where('slug', $slug)->firstOrFail();
        if ($exam->isLabs()) {
            return $this->startLabsExam($exam);
        }
        $allQuestionIds = $this->orderedQuestionIds($exam);
        abort_if(!$allQuestionIds, 404, 'This exam has no active questions.');
        $availableQuestionCount = count($allQuestionIds);

        $user = auth()->user();
        if (!$user->plan_id || $user->expired_date < now()->format('Y-m-d')) {
            $notify[] = ['error', 'Your active subscription is required to start this exam.'];
            return back()->withNotify($notify);
        }

        if (!$user->plan?->allowsExam($exam)) {
            $notify[] = ['error', 'Your current plan does not include this exam bank.'];
            return to_route('pricing')->withNotify($notify);
        }

        if ($user->exam_limit <= 0) {
            $notify[] = ['error', 'You do not have enough credit to perform this action.'];
            return back()->withNotify($notify);
        }

        $allQuestionIds = $this->questionIdsForPlan($exam, $allQuestionIds, $user->plan);
        abort_if(!$allQuestionIds, 404, 'This exam has no questions available in your current plan.');

        $validated = $request->validate([
            'mode' => 'required|in:study,simulation',
            'question_order' => 'required|in:original,random',
            'randomize_options' => 'nullable|boolean',
            'show_score_live' => 'nullable|boolean',
            'include_show_answer' => 'nullable|boolean',
            'timer' => 'required|in:not_timed,ccna_120,90_mins,60_mins,30s_per_q,60s_per_q,90s_per_q',
            'prevent_back' => 'nullable|boolean',
            'simulation_full' => 'nullable|boolean',
        ]);

        if ($validated['mode'] === 'simulation' && !$user->plan?->allowsSimulation()) {
            $notify[] = ['error', 'Simulation mode is not included in your current plan.'];
            return back()->withNotify($notify);
        }

        $settings = [
            'mode' => $validated['mode'],
            'question_order' => $validated['question_order'],
            'randomize_options' => $request->boolean('randomize_options'),
            'show_score_live' => $request->boolean('show_score_live'),
            'include_show_answer' => $request->boolean('include_show_answer'),
            'timer' => $validated['timer'],
            'prevent_back' => $request->boolean('prevent_back'),
            'simulation_full' => $request->boolean('simulation_full'),
        ];
        if ($settings['mode'] === 'simulation') {
            $simulationSettings = ExamSimulationSettings::current();
            $simulationPercent = $settings['simulation_full']
                ? 100
                : random_int($simulationSettings['question_min'], $simulationSettings['question_max']);
            $simulationCount = $settings['simulation_full']
                ? count($allQuestionIds)
                : ($exam->isAggregate()
                    ? random_int($simulationSettings['question_min'], $simulationSettings['question_max'])
                    : max(1, (int) round(count($allQuestionIds) * ($simulationPercent / 100))));

            $settings['question_order'] = $simulationSettings['force_random_questions'] ? 'random' : $validated['question_order'];
            // When the admin does not let the user change an option, the
            // admin default is forced. Randomize options defaults to ON.
            $settings['randomize_options'] = $simulationSettings['allow_randomize_options']
                ? $request->boolean('randomize_options')
                : $simulationSettings['default_randomize_options'];
            $settings['timer'] = $simulationSettings['timer'];
            $settings['prevent_back'] = $simulationSettings['prevent_back'];
            $settings['include_show_answer'] = $simulationSettings['allow_show_answer']
                ? $request->boolean('include_show_answer')
                : $simulationSettings['default_show_answer'];
            $settings['show_score_live'] = $simulationSettings['allow_live_score']
                ? $request->boolean('show_score_live')
                : $simulationSettings['default_live_score'];
            $settings['simulation_percent'] = $simulationPercent;
            $settings['simulation_count'] = min($simulationCount, count($allQuestionIds));
            $orderedIds = array_slice(
                ExamRandomizer::shuffleQuestions($allQuestionIds, $this->questionMetaFor($allQuestionIds)),
                0,
                $settings['simulation_count']
            );
        } else {
            $orderedIds = $settings['question_order'] === 'random'
                ? ExamRandomizer::shuffleQuestions($allQuestionIds, $this->questionMetaFor($allQuestionIds))
                : $allQuestionIds;
        }
        $questionOptions = Question::whereIn('id', $allQuestionIds)
            ->with(['options' => fn ($query) => $query->active()->orderBy('id')])
            ->get()->keyBy(fn ($question) => (string) $question->id);
        $optionOrders = ExamRandomizer::optionOrders(
            array_values(array_unique(array_merge($orderedIds, $allQuestionIds))),
            $questionOptions,
            (bool) $settings['randomize_options']
        );

        $seconds = $this->timerSecondsForAttempt($settings['timer'], count($orderedIds), $availableQuestionCount);
        $attemptId = DB::transaction(function () use ($user, $exam, $settings, $orderedIds, $optionOrders, $seconds) {
            $lockedUser = $user->newQuery()->lockForUpdate()->findOrFail($user->id);
            abort_if($lockedUser->exam_limit <= 0, 422, 'You do not have enough credit to perform this action.');

            $attempt = new AttendExam();
            $attempt->user_id = $lockedUser->id;
            $attempt->exam_id = $exam->id;
            $attempt->start_time = now();
            $attempt->end_time = null;
            $attempt->remaining_seconds = $seconds;
            $attempt->current_question = 0;
            $attempt->exam_settings = $settings;
            $attempt->question_order = $orderedIds;
            $attempt->option_orders = $optionOrders;
            $attempt->save();

            $lockedUser->exam_limit -= 1;
            $lockedUser->exam_preferences = $settings;
            $lockedUser->save();
            return $attempt->id;
        });

        return to_route('user.exam.take', $attemptId);
    }

    public function custom()
    {
        $pageTitle = 'Custom Exam Builder';
        $user = auth()->user();
        $hasActiveSubscription = (bool) ($user->plan_id && (!$user->expired_date || $user->expired_date >= now()->format('Y-m-d')));
        $allowedExams = $this->customAllowedExams($user);
        $simulationAllowed = (bool) ($user->plan?->allowsSimulation());
        $simulationSettings = ExamSimulationSettings::current();
        $examSettings = array_merge($this->defaultExamSettings(), (array) ($user->exam_preferences ?? []));
        if (!$simulationAllowed && ($examSettings['mode'] ?? 'study') === 'simulation') {
            $examSettings['mode'] = 'study';
        }

        $historyPools = $this->customHistoryPools($user, $allowedExams);
        $incorrectPoolCount = count($historyPools['incorrect']);
        $markedPoolCount = count($historyPools['marked']);

        return view('Template::user.exams.custom', compact(
            'pageTitle',
            'allowedExams',
            'examSettings',
            'simulationAllowed',
            'simulationSettings',
            'incorrectPoolCount',
            'markedPoolCount',
            'hasActiveSubscription'
        ));
    }

    public function customPreview(Request $request)
    {
        $user = auth()->user();
        if (!$user->plan_id || ($user->expired_date && $user->expired_date < now()->format('Y-m-d'))) {
            return response()->json([
                'ok' => false,
                'message' => 'Your active subscription is required to build a custom exam.',
            ], 403);
        }

        $validated = $request->validate([
            'exam_ids' => 'nullable|array',
            'exam_ids.*' => 'integer',
            'include_incorrect' => 'nullable|boolean',
            'include_marked' => 'nullable|boolean',
            'exclude_correct' => 'nullable|boolean',
            'keywords' => 'nullable|string|max:500',
            'question_limit' => 'nullable|string|max:16',
        ]);

        $pool = $this->buildCustomQuestionPool($user, $validated);
        $matchedCount = count($pool['question_ids']);
        $limitRaw = trim((string) ($validated['question_limit'] ?? 'all'));
        $finalCount = ($limitRaw !== '' && $limitRaw !== 'all' && is_numeric($limitRaw))
            ? min($matchedCount, max(1, min(500, (int) $limitRaw)))
            : $matchedCount;

        return response()->json([
            'ok' => true,
            'matched_count' => $matchedCount,
            'final_count' => $finalCount,
        ]);
    }

    public function customBegin(Request $request)
    {
        $user = auth()->user();
        if (!$user->plan_id || ($user->expired_date && $user->expired_date < now()->format('Y-m-d'))) {
            $notify[] = ['error', 'Your active subscription is required to start a custom exam.'];
            return back()->withNotify($notify);
        }

        if ($user->exam_limit <= 0) {
            $notify[] = ['error', 'You do not have enough credit to perform this action.'];
            return back()->withNotify($notify);
        }

        $validated = $request->validate([
            'exam_ids' => 'nullable|array',
            'exam_ids.*' => 'integer',
            'include_incorrect' => 'nullable|boolean',
            'include_marked' => 'nullable|boolean',
            'exclude_correct' => 'nullable|boolean',
            'keywords' => 'nullable|string|max:500',
            'question_limit' => 'nullable|string|max:16',
            'mode' => 'required|in:study,simulation',
            'question_order' => 'required|in:original,random',
            'randomize_options' => 'nullable|boolean',
            'show_score_live' => 'nullable|boolean',
            'include_show_answer' => 'nullable|boolean',
            'timer' => 'required|in:not_timed,ccna_120,90_mins,60_mins,30s_per_q,60s_per_q,90s_per_q',
            'prevent_back' => 'nullable|boolean',
            'simulation_full' => 'nullable|boolean',
        ]);

        if ($validated['mode'] === 'simulation' && !$user->plan?->allowsSimulation()) {
            $notify[] = ['error', 'Simulation mode is not included in your current plan.'];
            return back()->withNotify($notify);
        }

        $pool = $this->buildCustomQuestionPool($user, $validated);
        $orderedIds = $pool['question_ids'];
        if (!$orderedIds) {
            $notify[] = ['error', 'No questions matched your custom exam filters. Try selecting more banks or different keywords.'];
            return back()->withInput()->withNotify($notify);
        }

        $primaryExam = $pool['primary_exam'];
        if (!$primaryExam) {
            $notify[] = ['error', 'No accessible exam bank was found in your current plan.'];
            return back()->withNotify($notify);
        }

        $settings = [
            'mode' => $validated['mode'],
            'question_order' => $validated['question_order'],
            'randomize_options' => $request->boolean('randomize_options'),
            'show_score_live' => $request->boolean('show_score_live'),
            'include_show_answer' => $request->boolean('include_show_answer'),
            'timer' => $validated['timer'],
            'is_custom' => true,
            'keywords' => trim((string) ($validated['keywords'] ?? '')),
            'prevent_back' => $request->boolean('prevent_back'),
            'simulation_full' => $request->boolean('simulation_full'),
        ];

        $limitRaw = trim((string) ($validated['question_limit'] ?? 'all'));
        $limitCount = ($limitRaw !== '' && $limitRaw !== 'all' && is_numeric($limitRaw))
            ? max(1, min(500, (int) $limitRaw))
            : null;

        if ($settings['mode'] === 'simulation') {
            $simulationSettings = ExamSimulationSettings::current();
            $settings['question_order'] = $simulationSettings['force_random_questions'] ? 'random' : $validated['question_order'];
            // When the admin does not let the user change an option, the
            // admin default is forced. Randomize options defaults to ON.
            $settings['randomize_options'] = $simulationSettings['allow_randomize_options']
                ? $request->boolean('randomize_options')
                : $simulationSettings['default_randomize_options'];
            $settings['timer'] = $simulationSettings['timer'];
            $settings['prevent_back'] = $simulationSettings['prevent_back'];
            $settings['include_show_answer'] = $simulationSettings['allow_show_answer']
                ? $request->boolean('include_show_answer')
                : $simulationSettings['default_show_answer'];
            $settings['show_score_live'] = $simulationSettings['allow_live_score']
                ? $request->boolean('show_score_live')
                : $simulationSettings['default_live_score'];
        }

        if ($settings['question_order'] === 'random') {
            $orderedIds = ExamRandomizer::shuffleQuestions($orderedIds, $this->questionMetaFor($orderedIds));
        }
        if ($settings['mode'] === 'simulation' && $settings['simulation_full']) {
            $limitCount = null;
        }
        if ($limitCount !== null && $limitCount < count($orderedIds)) {
            $orderedIds = array_slice($orderedIds, 0, $limitCount);
        }

        $settings['custom_title'] = 'Custom Exam (' . count($orderedIds) . ' Qs)';
        $settings['custom_config'] = [
            'bank_ids' => array_values(array_map('intval', (array) ($validated['exam_ids'] ?? []))),
            'bank_titles' => Exam::whereIn('id', (array) ($validated['exam_ids'] ?? []))
                ->pluck('title')->all(),
            'include_incorrect' => !empty($validated['include_incorrect']),
            'include_marked' => !empty($validated['include_marked']),
            'exclude_correct' => !empty($validated['exclude_correct']),
            'keywords' => trim((string) ($validated['keywords'] ?? '')),
            'question_limit' => trim((string) ($validated['question_limit'] ?? 'all')),
        ];

        $questionOptions = Question::whereIn('id', $orderedIds)
            ->with(['options' => fn ($query) => $query->active()->orderBy('id')])
            ->get()->keyBy(fn ($question) => (string) $question->id);
        $optionOrders = ExamRandomizer::optionOrders(
            $orderedIds,
            $questionOptions,
            (bool) $settings['randomize_options']
        );

        $seconds = $this->timerSecondsForAttempt($settings['timer'], count($orderedIds), count($orderedIds));
        $attemptId = DB::transaction(function () use ($user, $primaryExam, $settings, $orderedIds, $optionOrders, $seconds) {
            $lockedUser = $user->newQuery()->lockForUpdate()->findOrFail($user->id);
            abort_if($lockedUser->exam_limit <= 0, 422, 'You do not have enough credit to perform this action.');

            $attempt = new AttendExam();
            $attempt->user_id = $lockedUser->id;
            $attempt->exam_id = $primaryExam->id;
            $attempt->start_time = now();
            $attempt->end_time = null;
            $attempt->remaining_seconds = $seconds;
            $attempt->current_question = 0;
            $attempt->exam_settings = $settings;
            $attempt->question_order = $orderedIds;
            $attempt->option_orders = $optionOrders;
            $attempt->save();

            $lockedUser->exam_limit -= 1;
            $lockedUser->exam_preferences = collect($settings)->except(['is_custom', 'custom_title', 'keywords'])->all();
            $lockedUser->save();
            return $attempt->id;
        });

        return to_route('user.exam.take', $attemptId);
    }

    public function revealAnswer(Request $request, $id, $index) {
        $attempt = $this->activeAttempt($id);
        $this->validateExamAccess($request, $attempt);
        // Server-side enforcement: hiding the button is not enough. The
        // answer is revealed only when this attempt allows Show Answer
        // and the user's plan includes explanations.
        $attemptSettings = $this->settingsForAttempt($attempt);
        abort_if(
            empty($attemptSettings['include_show_answer'])
                || !(auth()->user()?->plan?->hasFeature('answer_explanations') ?? false),
            403,
            'Show Answer is disabled for this attempt.'
        );
        $exam = Exam::active()->running()->whereKey($attempt->exam_id)->firstOrFail();
        $allQuestionIds = $this->attemptQuestionIds($exam, $attempt);
        $flowIds = $this->flowQuestionIds($allQuestionIds, $attempt);
        $index = (int) $index;
        abort_if($index < 0 || $index >= count($flowIds), 404);
        abort_if(
            $this->preventBackForAttempt($attempt) && $index < (int) ($attempt->current_question ?? 0),
            403,
            'Going back to previous questions is not allowed in simulation mode.'
        );

        $questionId = $flowIds[$index];
        $question = $this->loadQuestionForAttempt($exam, $questionId, $attempt);
        $answer = $request->input('answer');
        $answerData = $request->input('answer_data', []);
        $answers = (array) ($attempt->session_answers ?? []);
        $answerDataByQuestion = (array) ($attempt->session_answer_data ?? []);

        if ($question->question_type === 'drag_drop') {
            $decoded = is_string($answerData) ? json_decode($answerData, true) : $answerData;
            $decoded = is_array($decoded) ? $decoded : [];
            $answerDataByQuestion[$questionId] = $decoded;
            if ($decoded) {
                $answers[$questionId] = 1;
            } else {
                unset($answers[$questionId], $answerDataByQuestion[$questionId]);
            }
        } else {
            $values = is_array($answer) ? array_values(array_unique(array_map('intval', $answer))) : (($answer === null || $answer === '') ? [] : [(int) $answer]);
            $validIds = $question->options->pluck('id')->map(fn ($id) => (int) $id)->all();
            abort_if(array_diff($values, $validIds), 422, 'Invalid answer option.');
            abort_if(
                $question->question_type === 'multiple_selection'
                    && count($values) > ExamScoreCalculator::requiredSelectionCount($question),
                422,
                'Too many options selected.'
            );
            if ($values) {
                $answers[$questionId] = $question->question_type === 'multiple_selection' ? $values : $values[0];
            } else {
                unset($answers[$questionId]);
            }
        }

        $globalIndex = array_search($questionId, $allQuestionIds, true);
        $committed = array_map('intval', (array) ($attempt->committed_questions ?? []));
        $revealed = array_map('intval', (array) ($attempt->revealed_questions ?? []));
        if ($globalIndex !== false) {
            $committed[] = (int) $globalIndex;
            $revealed[] = (int) $globalIndex;
        }
        $attempt->session_answers = $answers;
        $attempt->session_answer_data = $answerDataByQuestion;
        $attempt->committed_questions = array_values(array_unique($committed));
        $attempt->revealed_questions = array_values(array_unique($revealed));
        $attempt->current_question = $index;
        $attempt->save();

        $questionScore = ExamScoreCalculator::evaluate(
            collect([$question]),
            [$questionId => $answers[$questionId] ?? null],
            [$questionId => $answerDataByQuestion[$questionId] ?? []],
            [0],
            (float) $exam->pass_percentage
        )['question_results'][$questionId] ?? [];
        $liveScore = $this->liveScoreForAttempt($exam, $attempt, $allQuestionIds, $flowIds);

        return response()->json([
            'success' => true,
            'correct_option_ids' => $questionScore['correct_option_ids'] ?? [],
            'is_correct' => (bool) ($questionScore['is_correct'] ?? false),
            'correct_matches' => $questionScore['correct_matches'] ?? [],
            'explanation' => $question->explanationForDisplayedOptionOrder() ?: '<p>' . __('No explanation has been added yet.') . '</p>',
            'live_score' => !empty($attemptSettings['show_score_live']) ? $liveScore : null,
        ]);
    }

    /**
     * Silent correctness check for one question, used by the runner to
     * refresh the nav colour of a question that was already known to be
     * incorrect (for example in a retake of incorrect questions) at
     * the moment the user leaves that question. Unlike revealAnswer it saves
     * nothing: the attempt is not committed, not revealed, and the
     * response carries no correct option ids or explanation, only
     * whether the submitted selection is correct plus the live score
     * as it would stand with that selection applied.
     */
    public function checkAnswer(Request $request, $id, $index) {
        $attempt = $this->activeAttempt($id);
        $this->validateExamAccess($request, $attempt);
        // Server-side enforcement: simulation attempts never get a
        // correctness check, even if the request is crafted by hand.
        abort_if($this->isSimulationAttempt($attempt), 403, 'Answer checking is disabled in simulation mode.');
        $exam = Exam::active()->running()->whereKey($attempt->exam_id)->firstOrFail();
        $allQuestionIds = $this->attemptQuestionIds($exam, $attempt);
        $flowIds = $this->flowQuestionIds($allQuestionIds, $attempt);
        $index = (int) $index;
        abort_if($index < 0 || $index >= count($flowIds), 404);

        $questionId = $flowIds[$index];
        $question = $this->loadQuestionForAttempt($exam, $questionId, $attempt);

        // Drag-drop questions already re-check through their own
        // confirm endpoint; this check covers option questions only.
        abort_if($question->question_type === 'drag_drop', 422);

        $answer = $request->input('answer');
        $values = is_array($answer) ? array_values(array_unique(array_map('intval', $answer))) : (($answer === null || $answer === '') ? [] : [(int) $answer]);
        $validIds = $question->options->pluck('id')->map(fn ($id) => (int) $id)->all();
        abort_if(array_diff($values, $validIds), 422, 'Invalid answer option.');
        abort_if(
            $question->question_type === 'multiple_selection'
                && count($values) > ExamScoreCalculator::requiredSelectionCount($question),
            422,
            'Too many options selected.'
        );

        $answers = (array) ($attempt->session_answers ?? []);
        if ($values) {
            $answers[$questionId] = $question->question_type === 'multiple_selection' ? $values : $values[0];
        } else {
            unset($answers[$questionId]);
        }

        $answerDataByQuestion = (array) ($attempt->session_answer_data ?? []);
        $questionScore = ExamScoreCalculator::evaluate(
            collect([$question]),
            [$questionId => $answers[$questionId] ?? null],
            [$questionId => $answerDataByQuestion[$questionId] ?? []],
            [0],
            (float) $exam->pass_percentage
        )['question_results'][$questionId] ?? [];

        // Hypothetical live score with this selection applied, computed
        // on the in-memory attempt only; nothing is persisted.
        $attempt->session_answers = $answers;
        $liveScore = $this->liveScoreForAttempt($exam, $attempt, $allQuestionIds, $flowIds);

        return response()->json([
            'success' => true,
            'is_correct' => (bool) ($questionScore['is_correct'] ?? false),
            'answered' => !empty($questionScore['answered']),
            'live_score' => !empty($this->settingsForAttempt($attempt)['show_score_live']) ? $liveScore : null,
        ]);
    }

    public function confirmDragDrop(Request $request, $id, $index) {
        $attempt = $this->activeAttempt($id);
        $this->validateExamAccess($request, $attempt);
        $exam = Exam::active()->running()->whereKey($attempt->exam_id)->firstOrFail();
        $allQuestionIds = $this->attemptQuestionIds($exam, $attempt);
        $flowIds = $this->flowQuestionIds($allQuestionIds, $attempt);
        $index = (int) $index;
        abort_if($index < 0 || $index >= count($flowIds), 404);

        $questionId = (string) $flowIds[$index];
        $question = $this->loadQuestionForAttempt($exam, $questionId, $attempt);
        abort_unless($question->question_type === 'drag_drop', 422, 'This is not a drag-and-drop question.');

        $data = ExamScoreCalculator::decodeAnswerData($question->answer_data ?? []);
        $targets = array_map('strval', array_values((array) ($data['targets'] ?? [])));
        $items = array_map('strval', array_values((array) ($data['items'] ?? [])));
        $submitted = ExamScoreCalculator::decodeAnswerData($request->input('answer_data', []));
        abort_if(!$targets || !$items || !$submitted, 422, 'Place at least one item before confirming.');
        abort_if(count($submitted) > count($targets), 422, 'Too many target matches were submitted.');

        $availableItemCounts = array_count_values($items);
        $usedItemCounts = [];
        $normalizedMatches = [];
        foreach ($submitted as $target => $item) {
            $target = (string) $target;
            abort_unless(in_array($target, $targets, true), 422, 'An invalid target was submitted.');
            abort_unless(is_scalar($item), 422, 'An invalid item was submitted.');
            $item = (string) $item;
            abort_unless(in_array($item, $items, true), 422, 'An invalid item was submitted.');

            $usedItemCounts[$item] = ($usedItemCounts[$item] ?? 0) + 1;
            abort_if($usedItemCounts[$item] > ($availableItemCounts[$item] ?? 0), 422, 'An item cannot be assigned more than once.');
            $normalizedMatches[$target] = $item;
        }

        $globalIndex = array_search($questionId, array_map('strval', $allQuestionIds), true);
        abort_if($globalIndex === false, 404);
        abort_if(
            $this->preventBackForAttempt($attempt) && $index < (int) ($attempt->current_question ?? 0),
            403,
            'Going back to previous questions is not allowed in simulation mode.'
        );
        $committed = array_map('intval', (array) ($attempt->committed_questions ?? []));
        $answers = (array) ($attempt->session_answers ?? []);
        $answerDataByQuestion = (array) ($attempt->session_answer_data ?? []);

        if (in_array((int) $globalIndex, $committed, true)) {
            $existingMatches = (array) ($answerDataByQuestion[$questionId] ?? []);
            ksort($existingMatches);
            $submittedForCompare = $normalizedMatches;
            ksort($submittedForCompare);
            abort_unless($existingMatches === $submittedForCompare, 409, 'This answer has already been confirmed.');
        } else {
            $answerDataByQuestion[$questionId] = $normalizedMatches;
            $answers[$questionId] = 1;
            $committed[] = (int) $globalIndex;

            $attempt->session_answers = $answers;
            $attempt->session_answer_data = $answerDataByQuestion;
            $attempt->committed_questions = array_values(array_unique($committed));
            $attempt->current_question = $index;
            $attempt->save();
        }

        // Server-side enforcement: simulation confirms and locks the
        // matches but returns no correctness feedback at all.
        if ($this->isSimulationAttempt($attempt)) {
            return response()->json([
                'success' => true,
                'confirmed' => true,
            ]);
        }

        $feedback = $this->dragDropFeedbackForQuestion($question, (array) ($answerDataByQuestion[$questionId] ?? $normalizedMatches));

        return response()->json([
            'success' => true,
            'is_correct' => $feedback['is_correct'],
            'correct_matches' => $feedback['correct_matches'],
            'slot_results' => $feedback['slot_results'],
        ]);
    }

    public function question($id, $index) {
        $attendExam = $this->activeAttempt($id);
        $this->validateExamAccess(request(), $attendExam);
        $exam = Exam::active()->running()->whereKey($attendExam->exam_id)->firstOrFail();
        $index = (int) $index;

        $allQuestionIds = $this->attemptQuestionIds($exam, $attendExam);
        $flowQuestionIds = $this->flowQuestionIds($allQuestionIds, $attendExam);
        abort_if($index < 0 || $index >= count($flowQuestionIds), 404);
        abort_if(
            $this->preventBackForAttempt($attendExam) && $index < (int) ($attendExam->current_question ?? 0),
            403,
            'Going back to previous questions is not allowed in simulation mode.'
        );

        $question = $this->loadQuestionForAttempt($exam, $flowQuestionIds[$index], $attendExam);
        $sessionAnswers = $attendExam->session_answers ?? [];
        $sessionAnswerData = $attendExam->session_answer_data ?? [];
        $savedAnswer = $sessionAnswers[(string) $question->id] ?? $sessionAnswers[$question->id] ?? null;
        $savedDragData = $sessionAnswerData[(string) $question->id] ?? $sessionAnswerData[$question->id] ?? [];
        [$savedAnswer, $savedDragData] = $this->storedAnswerFallback($attendExam, $question, $savedAnswer, (array) $savedDragData);
        $questionIndex = $index;
        $globalIndex = array_search((string) $question->id, $allQuestionIds, true);
        $revealed = $globalIndex !== false && in_array((int) $globalIndex, array_map('intval', (array) ($attendExam->revealed_questions ?? [])), true);
        $committed = $globalIndex !== false && in_array((int) $globalIndex, array_map('intval', (array) ($attendExam->committed_questions ?? [])), true);
        $dragFeedback = $committed && !$this->isSimulationAttempt($attendExam) && $question->question_type === 'drag_drop'
            ? $this->dragDropFeedbackForQuestion($question, (array) $savedDragData)
            : null;

        $settings = $attendExam->exam_settings
            ? $this->settingsForAttempt($attendExam)
            : array_merge($this->defaultExamSettings(), ['timer' => 'legacy_duration']);
        $showAnswers = (bool) ($settings['include_show_answer'] ?? true);

        return response()->json([
            'success' => true,
            'index' => $index,
            'question_id' => $question->id,
            'answered' => $savedAnswer !== null || !blank($savedDragData),
            'html' => view('Template::user.exams.partials.question', compact(
                'exam', 'question', 'questionIndex', 'savedAnswer', 'savedDragData', 'revealed', 'showAnswers', 'dragFeedback'
            ) + ['verifyUrl' => route('user.exam.question.verify', $attendExam->id, false), 'unverifyUrl' => route('user.exam.question.unverify', $attendExam->id, false)])->render(),
            'revealed' => $revealed,
            'committed' => $committed,
        ]);
    }

    public function verifyQuestion(Request $request, $id) {
        $user = auth()->user();
        abort_unless((bool) ($user?->can_view_original_source ?? false), 403, 'You are not authorized to verify questions.');
        $attendExam = $this->activeAttempt($id);
        $this->validateExamAccess($request, $attendExam);
        $exam = Exam::active()->running()->whereKey($attendExam->exam_id)->firstOrFail();

        $allQuestionIds = $this->attemptQuestionIds($exam, $attendExam);
        $flowQuestionIds = $this->flowQuestionIds($allQuestionIds, $attendExam);
        $questionId = (string) $request->input('question_id');
        abort_unless(in_array($questionId, $flowQuestionIds, true), 422, 'Invalid question.');

        $question = Question::whereKey($questionId)->firstOrFail();
        if (!$question->verified_at) {
            $question->verified_by = (int) $user->id;
            $question->verified_at = now();
            $question->save();
        }

        $verifier = $question->verified_by
            ? User::whereKey($question->verified_by)->first(['firstname', 'lastname', 'username'])
            : null;
        $verifierName = $verifier
            ? (trim(($verifier->firstname ?? '') . ' ' . ($verifier->lastname ?? '')) ?: ($verifier->username ?? ''))
            : '';

        [$freshAccessToken, $freshAccessExpires] = $this->examAccessCredentials($attendExam);

        return response()->json([
            'success' => true,
            'verified' => true,
            'question_id' => (int) $question->id,
            'verified_by_name' => $verifierName,
            'verified_at_label' => $question->verified_at?->format('d M Y, h:i A'),
            'exam_access_token' => $freshAccessToken,
            'exam_access_expires' => $freshAccessExpires,
            'csrf_token' => csrf_token(),
        ]);
    }

    public function unverifyQuestion(Request $request, $id) {
        $user = auth()->user();
        abort_unless((bool) ($user?->can_view_original_source ?? false), 403, 'You are not authorized to verify questions.');
        $attendExam = $this->activeAttempt($id);
        $this->validateExamAccess($request, $attendExam);
        $exam = Exam::active()->running()->whereKey($attendExam->exam_id)->firstOrFail();

        $allQuestionIds = $this->attemptQuestionIds($exam, $attendExam);
        $flowQuestionIds = $this->flowQuestionIds($allQuestionIds, $attendExam);
        $questionId = (string) $request->input('question_id');
        abort_unless(in_array($questionId, $flowQuestionIds, true), 422, 'Invalid question.');

        $question = Question::whereKey($questionId)->firstOrFail();
        if ($question->verified_at) {
            $question->verified_by = null;
            $question->verified_at = null;
            $question->save();
        }

        [$freshAccessToken, $freshAccessExpires] = $this->examAccessCredentials($attendExam);

        return response()->json([
            'success' => true,
            'verified' => false,
            'question_id' => (int) $question->id,
            'exam_access_token' => $freshAccessToken,
            'exam_access_expires' => $freshAccessExpires,
            'csrf_token' => csrf_token(),
        ]);
    }

    public function saveSession(Request $request, $id) {
        $attendExam = $this->activeAttempt($id);
        $this->validateExamAccess($request, $attendExam);
        $exam = Exam::active()->running()->whereKey($attendExam->exam_id)->firstOrFail();

        $allQuestionIds = $this->attemptQuestionIds($exam, $attendExam);
        $questionIds = $this->flowQuestionIds($allQuestionIds, $attendExam);
        $cleanAnswers = (array) ($attendExam->session_answers ?? []);
        $cleanAnswerData = (array) ($attendExam->session_answer_data ?? []);
        $questionId = $request->input('question_id');
        if ($questionId !== null) {
            $questionId = (string) $questionId;
            abort_unless(in_array($questionId, $questionIds, true), 422, 'Invalid question.');
            $globalIndex = array_search($questionId, $allQuestionIds, true);
            $alreadyCommitted = $globalIndex !== false
                && in_array((int) $globalIndex, array_map('intval', (array) ($attendExam->committed_questions ?? [])), true);
            $flowIndex = array_search($questionId, $questionIds, true);
            $isPreviousQuestion = $this->preventBackForAttempt($attendExam)
                && $flowIndex !== false
                && $flowIndex < (int) ($attendExam->current_question ?? 0);
            if ($alreadyCommitted || $isPreviousQuestion) {
                $questionId = null;
            }
        }
        if ($questionId !== null) {
            $answer = $request->input('answer');
            $hasAnswer = is_array($answer) ? count($answer) > 0 : ($answer !== null && $answer !== '');
            if ($hasAnswer) {
                $cleanAnswers[$questionId] = is_array($answer) ? array_values(array_map('intval', $answer)) : (int) $answer;
            } else {
                unset($cleanAnswers[$questionId]);
            }

            $answerData = $request->input('answer_data');
            if (is_array($answerData) && count($answerData)) {
                $cleanAnswerData[$questionId] = $answerData;
            } else {
                unset($cleanAnswerData[$questionId]);
            }
        }

        $remaining = $request->input('remaining_seconds');
        $lastQuestionIndex = max(0, count($questionIds) - 1);
        $requestedIndex = max(0, min($lastQuestionIndex, (int) $request->input('current_question', 0)));
        if ($this->preventBackForAttempt($attendExam)) {
            $requestedIndex = max($requestedIndex, (int) ($attendExam->current_question ?? 0));
        }
        $attendExam->current_question   = $requestedIndex;
        $attendExam->remaining_seconds  = $remaining === null ? null : max(0, (int) $remaining);
        if ($request->has('is_paused')) {
            $attendExam->is_paused = $request->boolean('is_paused');
        }
        $attendExam->session_answers    = $cleanAnswers;
        $attendExam->session_answer_data= $cleanAnswerData;
        $attemptedQuestions = $request->input('attempted_questions');
        $examSettings = (array) ($attendExam->exam_settings ?? []);
        if (is_array($attemptedQuestions)) {
            $examSettings['attempted_questions'] = array_values(array_unique(array_filter(
                array_map('intval', $attemptedQuestions),
                fn ($index) => $index >= 0 && $index < count($questionIds)
            )));
        } elseif (!array_key_exists('attempted_questions', $examSettings)) {
            $currentIndex = (int) $attendExam->current_question;
            $examSettings['attempted_questions'] = $currentIndex > 0 ? range(0, $currentIndex - 1) : [];
        }
        $attendExam->exam_settings = $examSettings;
        $attendExam->flagged_questions = $this->mergeFlowIndices(
            (array) ($attendExam->flagged_questions ?? []),
            (array) $request->input('flagged_questions', []),
            $questionIds,
            $allQuestionIds
        );
        $attendExam->revealed_questions = $this->mergeFlowIndices(
            (array) ($attendExam->revealed_questions ?? []),
            (array) $request->input('revealed_questions', []),
            $questionIds,
            $allQuestionIds
        );
        $attendExam->committed_questions = $this->mergeFlowIndices(
            (array) ($attendExam->committed_questions ?? []),
            (array) $request->input('committed_questions', []),
            $questionIds,
            $allQuestionIds
        );
        $attendExam->updated_at         = now();
        $attendExam->save();

        if (\Illuminate\Support\Facades\Schema::hasTable('user_question_marks')) {
            $flaggedFlowSet = array_fill_keys(array_map('intval', (array) $request->input('flagged_questions', [])), true);
            foreach ($questionIds as $flowIndex => $questionId) {
                if (isset($flaggedFlowSet[$flowIndex])) {
                    DB::table('user_question_marks')->insertOrIgnore([
                        'user_id' => $attendExam->user_id,
                        'question_id' => (int) $questionId,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                } else {
                    DB::table('user_question_marks')
                        ->where('user_id', $attendExam->user_id)
                        ->where('question_id', (int) $questionId)
                        ->delete();
                }
            }
        }

        [$freshAccessToken, $freshAccessExpires] = $this->examAccessCredentials($attendExam);

        return response()->json([
            'success' => true,
            'remaining_seconds' => $attendExam->remaining_seconds,
            'live_score' => $this->liveScoreForAttempt($exam, $attendExam, $allQuestionIds, $questionIds),
            'saved_at' => $attendExam->updated_at?->toIso8601String(),
            'exam_access_token' => $freshAccessToken,
            'exam_access_expires' => $freshAccessExpires,
            'csrf_token' => csrf_token(),
        ]);
    }

    public function saveLabSession(Request $request, $id)
    {
        $attendExam = $this->activeAttempt($id);
        $this->validateExamAccess($request, $attendExam);
        $exam = Exam::active()->running()->whereKey($attendExam->exam_id)->firstOrFail();
        abort_unless($exam->isLabs(), 422, 'This attempt is not a labs exam.');

        $labs = Lab::query()->orderBy('lab_number')->orderBy('id')->get();
        abort_if($labs->isEmpty(), 404, 'No labs are currently available.');

        $totalLabs = $labs->count();
        $allowedLabCount = auth()->user()?->plan?->questionLimitForExam($exam) ?? $totalLabs;
        $allowedLabCount = max(1, min($totalLabs, (int) $allowedLabCount));
        $lastLabIndex = $allowedLabCount - 1;

        $attendExam->current_question = max(0, min($lastLabIndex, (int) $request->input('current_question', 0)));
        $attendExam->updated_at = now();
        $attendExam->save();

        [$freshAccessToken, $freshAccessExpires] = $this->examAccessCredentials($attendExam);

        return response()->json([
            'success' => true,
            'current_question' => (int) $attendExam->current_question,
            'saved_at' => $attendExam->updated_at?->toIso8601String(),
            'exam_access_token' => $freshAccessToken,
            'exam_access_expires' => $freshAccessExpires,
            'csrf_token' => csrf_token(),
        ]);
    }

    public function verifyLab(Request $request, $id)
    {
        $user = auth()->user();
        abort_unless((bool) ($user?->can_view_original_source ?? false), 403, 'You are not authorized to verify labs.');
        $attendExam = $this->activeAttempt($id);
        $this->validateExamAccess($request, $attendExam);
        $exam = Exam::active()->running()->whereKey($attendExam->exam_id)->firstOrFail();
        abort_unless($exam->isLabs(), 422, 'This attempt is not a labs exam.');

        $labs = Lab::query()->orderBy('lab_number')->orderBy('id')->get();
        abort_if($labs->isEmpty(), 404, 'No labs are currently available.');

        $totalLabs = $labs->count();
        $allowedLabCount = $user->plan?->questionLimitForExam($exam) ?? $totalLabs;
        $allowedLabCount = max(1, min($totalLabs, (int) $allowedLabCount));
        $labId = (string) $request->input('lab_id');
        $lab = $labs->take($allowedLabCount)->firstWhere('id', $labId);
        abort_unless($lab, 422, 'Invalid lab.');

        if (!$lab->verified_at) {
            $lab->verified_by = (int) $user->id;
            $lab->verified_at = now();
            $lab->save();
        }

        $verifier = $lab->verified_by
            ? User::whereKey($lab->verified_by)->first(['firstname', 'lastname', 'username'])
            : null;
        $verifierName = $verifier
            ? (trim(($verifier->firstname ?? '') . ' ' . ($verifier->lastname ?? '')) ?: ($verifier->username ?? ''))
            : '';

        [$freshAccessToken, $freshAccessExpires] = $this->examAccessCredentials($attendExam);

        return response()->json([
            'success' => true,
            'verified' => true,
            'lab_id' => $lab->id,
            'verified_by_name' => $verifierName,
            'verified_at_label' => $lab->verified_at?->format('d M Y, h:i A'),
            'exam_access_token' => $freshAccessToken,
            'exam_access_expires' => $freshAccessExpires,
            'csrf_token' => csrf_token(),
        ]);
    }

    public function unverifyLab(Request $request, $id)
    {
        $user = auth()->user();
        abort_unless((bool) ($user?->can_view_original_source ?? false), 403, 'You are not authorized to verify labs.');
        $attendExam = $this->activeAttempt($id);
        $this->validateExamAccess($request, $attendExam);
        $exam = Exam::active()->running()->whereKey($attendExam->exam_id)->firstOrFail();
        abort_unless($exam->isLabs(), 422, 'This attempt is not a labs exam.');

        $labs = Lab::query()->orderBy('lab_number')->orderBy('id')->get();
        abort_if($labs->isEmpty(), 404, 'No labs are currently available.');

        $totalLabs = $labs->count();
        $allowedLabCount = $user->plan?->questionLimitForExam($exam) ?? $totalLabs;
        $allowedLabCount = max(1, min($totalLabs, (int) $allowedLabCount));
        $labId = (string) $request->input('lab_id');
        $lab = $labs->take($allowedLabCount)->firstWhere('id', $labId);
        abort_unless($lab, 422, 'Invalid lab.');

        if ($lab->verified_at) {
            $lab->verified_by = null;
            $lab->verified_at = null;
            $lab->save();
        }

        [$freshAccessToken, $freshAccessExpires] = $this->examAccessCredentials($attendExam);

        return response()->json([
            'success' => true,
            'verified' => false,
            'lab_id' => $lab->id,
            'exam_access_token' => $freshAccessToken,
            'exam_access_expires' => $freshAccessExpires,
            'csrf_token' => csrf_token(),
        ]);
    }

    public function securityEvent(Request $request, $id)
    {
        $attempt = $this->activeAttempt($id);
        $this->validateExamAccess($request, $attempt);

        // Count only events that can directly expose exam content. Focus, blur,
        // fullscreen and drag events are intentionally not recorded: they are
        // exam-flow signals, not evidence of content copying.
        $violationEvents = [
            'screen_capture', 'contextmenu', 'copy', 'cut', 'paste', 'print_attempt',
        ];
        $auditEvents = ['shortcut_attempt', 'devtools_suspected'];
        $ignoredEvents = ['visibility_hidden', 'window_blur', 'fullscreen_exit', 'dragstart'];
        $allowedEvents = array_merge($violationEvents, $auditEvents, $ignoredEvents);
        $settings = gs();
        if (!(bool) ($settings->exam_security_enabled ?? true)) {
            return response()->json(['success' => true, 'enforced' => false]);
        }

        $currentUser = auth()->user();
        $violationResetAt = $currentUser?->exam_security_violation_reset_at;

        $event = (string) $request->input('event');
        abort_unless(in_array($event, $allowedEvents, true), 422, 'Invalid security event.');

        // Older cached exam pages can still send these events for a short time
        // after deployment. Accept them without creating noisy activity rows.
        if (in_array($event, $ignoredEvents, true)) {
            return response()->json([
                'success' => true,
                'enforced' => true,
                'logged' => false,
                'violation_count' => 0,
                'suspended' => false,
            ]);
        }

        $metadata = $request->input('metadata');
        if (is_array($metadata)) {
            $metadata = json_encode($metadata, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        } else {
            $metadata = substr((string) $metadata, 0, 2000);
        }

        $violationCount = 0;
        $autoSuspended = false;
        DB::transaction(function () use (
            $attempt,
            $event,
            $metadata,
            $request,
            $violationEvents,
            $settings,
            $violationResetAt,
            &$violationCount,
            &$autoSuspended
        ) {
            DB::table('exam_security_events')->insert([
                'attend_exam_id' => $attempt->id,
                'user_id' => auth()->id(),
                'event' => $event,
                'metadata' => $metadata ?: null,
                'ip_address' => $request->ip(),
                'user_agent' => substr((string) $request->userAgent(), 0, 1000),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            if (!in_array($event, $violationEvents, true)) {
                return;
            }

            $violationCount = DB::table('exam_security_events')
                ->where('user_id', auth()->id())
                ->whereIn('event', $violationEvents)
                ->when($violationResetAt, function ($query) use ($violationResetAt) {
                    $query->where('created_at', '>', $violationResetAt);
                })
                ->count();
            $threshold = max(2, (int) ($settings->exam_security_violation_limit ?? 5));
            if ($violationCount < $threshold) {
                return;
            }

            $reason = 'Automated exam security suspension: Account suspended after '
                . $violationCount
                . ' content-protection violations.';
            $autoSuspended = DB::table('users')
                ->where('id', auth()->id())
                ->where('status', Status::USER_ACTIVE)
                ->update([
                    'status' => Status::USER_BAN,
                    'ban_reason' => $reason,
                    'updated_at' => now(),
                ]) > 0;
        });

        return response()->json([
            'success' => true,
            'enforced' => true,
            'logged' => true,
            'violation_count' => $violationCount,
            'suspended' => $autoSuspended,
        ]);
    }

    public function submit(Request $request, $id) {
        $submitExam = $this->activeAttempt($id);
        $this->validateExamAccess($request, $submitExam);
        $exam = Exam::active()->running()->whereKey($submitExam->exam_id)->firstOrFail();

        $allQuestionIds = $this->attemptQuestionIds($exam, $submitExam);
        $flowQuestionIds = $this->flowQuestionIds($allQuestionIds, $submitExam);
        $flowQuestionIdSet = array_fill_keys($flowQuestionIds, true);
        $questionsById = $this->questionQuery($exam, $submitExam)->active()->select([
            'id', 'exam_id', 'title', 'question_type', 'answer_data', 'result_option_id', 'sort_order'
        ])->with('options', function ($q) {
            $q->active()->select(['id', 'question_id', 'title']);
        })->get()->keyBy(fn ($question) => (string) $question->id);
        $flowQuestions = collect($flowQuestionIds)
            ->map(fn ($questionId) => $questionsById->get($questionId))
            ->filter()
            ->values();

        $storedAnswers = array_intersect_key((array) ($submitExam->session_answers ?? []), $flowQuestionIdSet);
        foreach ((array) $request->input('answer', []) as $questionId => $answer) {
            $questionId = (string) $questionId;
            if (!isset($flowQuestionIdSet[$questionId])) {
                continue;
            }
            $hasAnswer = is_array($answer) ? count($answer) > 0 : ($answer !== null && $answer !== '');
            if ($hasAnswer) {
                $storedAnswers[$questionId] = $answer;
            }
        }
        $storedAnswerData = array_intersect_key((array) ($submitExam->session_answer_data ?? []), $flowQuestionIdSet);
        foreach ((array) $request->input('answer_data', []) as $questionId => $answerData) {
            $questionId = (string) $questionId;
            if (!isset($flowQuestionIdSet[$questionId])) {
                continue;
            }
            $decodedAnswerData = ExamScoreCalculator::decodeAnswerData($answerData);
            if ($decodedAnswerData) {
                $storedAnswerData[$questionId] = $decodedAnswerData;
            } else {
                unset($storedAnswerData[$questionId]);
            }
        }
        foreach ($storedAnswerData as $questionId => $answerData) {
            $question = $questionsById->get((string) $questionId);
            $decodedAnswerData = ExamScoreCalculator::decodeAnswerData($answerData);
            if ($question?->question_type === 'drag_drop' && $decodedAnswerData) {
                $storedAnswers[(string) $questionId] = 1;
            } else {
                $storedAnswerData[(string) $questionId] = $decodedAnswerData;
            }
        }
        $storedAnswers = array_intersect_key($storedAnswers, $flowQuestionIdSet);
        $request->merge(['answer' => $storedAnswers, 'answer_data' => $storedAnswerData]);

        $request->validate([
            'answer'   => 'nullable|array',
            'answer.*' => 'nullable',
            'answer_data' => 'nullable|array',
            'answer_data.*' => 'nullable',
        ], [
            'answer.array'      => 'Invalid answer format.',
        ]);

        foreach ($request->input('answer', []) as $questionId => $answer) {
            $question = $questionsById->get((string) $questionId);
            if (!$question) {
                $notify[] = ['error', 'Invalid question submitted.'];
                return back()->withNotify($notify);
            }

            if ($question->question_type === 'drag_drop') {
                $rawSubmitted = $request->input("answer_data.$questionId", []);
                $submitted = is_string($rawSubmitted) ? json_decode($rawSubmitted, true) : $rawSubmitted;
                if (!is_array($submitted)) {
                    return back()->withErrors(['answer' => 'Invalid drag and drop answer.'])->withInput();
                }
                continue;
            }

            $optionIds = is_array($answer) ? $answer : [$answer];
            $valid = $question->options()->whereIn('id', $optionIds)->count() === count(array_unique($optionIds));
            $tooManySelections = $question->question_type === 'multiple_selection'
                && count(array_unique(array_map('intval', $optionIds))) > ExamScoreCalculator::requiredSelectionCount($question);
            if (!$valid || $tooManySelections || ($question->question_type === 'multiple_selection' && count($optionIds) < 1)) {
                return back()->withErrors(['answer' => 'One or more selected options are invalid.'])->withInput();
            }
        }
        $user = auth()->user();

        if (!$user->plan_id) {
            $notify[] = ['error', 'You do not have any active subscription plan.'];
            return back()->withNotify($notify);
        }

        if ($user->expired_date < now()->format('Y-m-d')) {
            $notify[] = ['error', 'Your subscription plan has expired. Please renew to continue using the service.'];
            return back()->withNotify($notify);
        }

        $globalCommitted = array_map('intval', (array) ($submitExam->committed_questions ?? []));
        $flowCommitted = $this->globalIndicesToFlowIndices($globalCommitted, $flowQuestionIds, $allQuestionIds);
        $flowScoreData = ExamScoreCalculator::evaluate(
            $flowQuestions,
            $request->input('answer', []),
            $storedAnswerData,
            $flowCommitted,
            (float) $exam->pass_percentage
        );

        // Replace only target questions that received a new answer. Skipped
        // retake questions retain their previous answer and score.
        $replacementQuestionIds = [];
        foreach ($flowQuestionIds as $questionId) {
            $question = $questionsById->get($questionId);
            $hasChoice = $question?->question_type !== 'drag_drop'
                && isset($storedAnswers[$questionId])
                && (is_array($storedAnswers[$questionId])
                    ? count($storedAnswers[$questionId]) > 0
                    : $storedAnswers[$questionId] !== null && $storedAnswers[$questionId] !== '');
            $hasDragAnswer = $question?->question_type === 'drag_drop'
                && !empty($storedAnswerData[$questionId] ?? []);
            if ($hasChoice || $hasDragAnswer) {
                $replacementQuestionIds[] = $questionId;
            }
        }

        $data = [];
        foreach ($request->input('answer', []) as $questionId => $answer) {
            $question = $questionsById->get((string) $questionId);
            if (!in_array((string) $questionId, $replacementQuestionIds, true)) {
                continue;
            }
            $optionIds = is_array($answer) ? $answer : [$answer];
            foreach ($optionIds as $optionId) {
                $data[] = [
                    'exam_attend_id' => $submitExam->id,
                    'question_id'    => $questionId,
                    'option_id'      => $question->question_type === 'drag_drop' ? 0 : $optionId,
                    'answer_data'    => $question->question_type === 'drag_drop'
                        ? json_encode($storedAnswerData[(string) $questionId] ?? [])
                        : null,
                    'is_correct'     => $flowScoreData['question_results'][(string) $questionId]['is_correct'] ? Status::YES : Status::NO,
                    'created_at'     => now(),
                    'updated_at'     => now(),
                ];
            }
        }

        $scoreQuestionIds = $submitExam->retake_question_ids ? $allQuestionIds : $flowQuestionIds;
        $scoreCommitted = $submitExam->retake_question_ids ? $globalCommitted : $flowCommitted;

        DB::transaction(function () use ($submitExam, $replacementQuestionIds, $data, $exam, $scoreQuestionIds, $scoreCommitted, $questionsById) {
            if ($replacementQuestionIds) {
                $submitExam->examAnswer()->whereIn('question_id', $replacementQuestionIds)->delete();
            }
            if ($data) {
                ExamAnswer::insert($data);
            }

            $scoreQuestions = collect($scoreQuestionIds)
                ->map(fn ($questionId) => $questionsById->get((string) $questionId))
                ->filter()
                ->values();
            $answerRows = $submitExam->examAnswer()->get();
            $aggregateScore = $this->scoreStoredAttempt(
                $scoreQuestions,
                $answerRows,
                $scoreCommitted,
                (float) $exam->pass_percentage
            );
            $this->persistCalculatedResult($submitExam, $answerRows, $aggregateScore);

            $submitExam->retake_question_ids = null;
            $submitExam->session_answers = [];
            $submitExam->session_answer_data = [];
            $submitExam->remaining_seconds = null;
            $submitExam->is_paused = false;
            $submitExam->current_question = 0;
            $submitExam->save();
        });

        return to_route('user.exam.view', $submitExam->id)->withNotify(['success', 'You have successfully submitted the exam.']);

    }

    public function retake($id, $mode)
    {
        abort_unless(in_array($mode, ['all', 'missed', 'incorrect', 'marked'], true), 404);

        $attendExam = AttendExam::where('user_id', auth()->id())->findOrFail($id);
        abort_unless((int) $attendExam->is_submit === Status::YES, 404);

        $exam = Exam::active()->running()->whereKey($attendExam->exam_id)->firstOrFail();

        $availableQuestionCount = count($this->orderedQuestionIds($exam));
        $allQuestionIds = $this->attemptQuestionIds($exam, $attendExam);
        if ($this->isCustomAttempt($attendExam)) {
            $availableQuestionCount = count($allQuestionIds);
        }
        $user = auth()->user();
        if (!$user->plan?->allowsExam($exam)) {
            return to_route('pricing')->withNotify([['error', 'Your current plan does not include this exam bank.']]);
        }
        $allQuestionIds = $this->questionIdsForPlan($exam, $allQuestionIds, $user->plan);
        if (!$allQuestionIds) {
            return back()->withNotify([['error', 'This exam has no questions available in your current plan.']]);
        }
        $questionsById = $this->questionQuery($exam, $attendExam)->active()->select([
            'id', 'exam_id', 'title', 'question_type', 'answer_data', 'result_option_id', 'sort_order'
        ])->with('options', function ($q) {
            $q->active()->select(['id', 'question_id', 'title']);
        })->get()->keyBy(fn ($question) => (string) $question->id);
        $questions = collect($allQuestionIds)
            ->map(fn ($questionId) => $questionsById->get((string) $questionId))
            ->filter()
            ->values();
        $answerRows = $attendExam->examAnswer()->get();

        if ($mode === 'all') {
            $targetIds = $allQuestionIds;
        } elseif ($mode === 'marked') {
            $markedIndices = array_fill_keys(array_map('intval', (array) ($attendExam->flagged_questions ?? [])), true);
            $targetIds = [];
            foreach ($allQuestionIds as $index => $questionId) {
                if (isset($markedIndices[$index])) {
                    $targetIds[] = $questionId;
                }
            }
        } elseif (in_array($mode, ['missed', 'incorrect'], true)) {
            $scoreData = $this->scoreStoredAttempt(
                $questions,
                $answerRows,
                array_map('intval', (array) ($attendExam->committed_questions ?? [])),
                (float) $exam->pass_percentage
            );
            $targetIds = [];
            foreach ($allQuestionIds as $questionId) {
                $result = $scoreData['question_results'][$questionId] ?? [];
                $matchesMode = $mode === 'missed'
                    ? empty($result['answered'])
                    : !empty($result['answered']) && empty($result['is_correct']);
                if ($matchesMode) {
                    $targetIds[] = $questionId;
                }
            }
        }

        if (!$targetIds) {
            $message = match ($mode) {
                'marked' => 'There are no marked questions to retake.',
                'missed' => 'There are no missed questions to retake.',
                'incorrect' => 'There are no incorrect questions to retake.',
                default => 'There are no questions to retake.',
            };
            $notify[] = ['error', $message];
            return back()->withNotify($notify);
        }

        if ($mode === 'all') {
            // Retake All always starts a brand-new attempt for the same exam:
            // the submitted attempt stays untouched in history, and the new
            // attempt opens with every per-question state (answers, commits,
            // reveals, review flags, score) reset to zero. Only the exam
            // settings and the question/option order snapshots carry over,
            // so custom exams keep their exact question set.
            $settings = $attendExam->exam_settings
                ? $this->settingsForAttempt($attendExam)
                : array_merge($this->defaultExamSettings(), ['timer' => 'legacy_duration']);
            // Attempted progress belongs to the old attempt, not the retake.
            unset($settings['attempted_questions']);
            $timer = (string) ($settings['timer'] ?? 'not_timed');
            $remainingSeconds = null;
            if ($timer !== 'not_timed') {
                $fullConfiguredSeconds = $timer === 'legacy_duration'
                    ? ((int) $exam->duration * 60)
                    : ($this->timerSeconds($timer, $availableQuestionCount) ?? ((int) $exam->duration * 60));
                $minimumRetakeSeconds = count($targetIds) * 300; // Minimum 5 minutes per retake question
                $remainingSeconds = max($fullConfiguredSeconds, $minimumRetakeSeconds);
            }

            $newAttempt = new AttendExam();
            $newAttempt->user_id = $attendExam->user_id;
            $newAttempt->exam_id = $exam->id;
            $newAttempt->is_submit = Status::NO;
            $newAttempt->status = Status::EXAM_INITIATE;
            $newAttempt->start_time = now();
            $newAttempt->end_time = null;
            $newAttempt->is_paused = false;
            $newAttempt->remaining_seconds = $remainingSeconds;
            $newAttempt->current_question = 0;
            $newAttempt->exam_settings = $settings;
            $newAttempt->question_order = $attendExam->question_order;
            $newAttempt->option_orders = $attendExam->option_orders;
            $newAttempt->retake_question_ids = null;
            $newAttempt->session_answers = [];
            $newAttempt->session_answer_data = [];
            $newAttempt->committed_questions = [];
            $newAttempt->revealed_questions = [];
            $newAttempt->flagged_questions = [];
            $newAttempt->save();

            return to_route('user.exam.resume', $newAttempt->id);
        }

        $targetGlobalIndices = [];
        foreach ($targetIds as $questionId) {
            $globalIndex = array_search($questionId, $allQuestionIds, true);
            if ($globalIndex !== false) {
                $targetGlobalIndices[] = $globalIndex;
            }
        }
        $preservedCommits = array_values(array_diff(
            array_map('intval', (array) ($attendExam->committed_questions ?? [])),
            $targetGlobalIndices
        ));
        $preservedReveals = array_values(array_diff(
            array_map('intval', (array) ($attendExam->revealed_questions ?? [])),
            $targetGlobalIndices
        ));

        $attendExam->is_submit = Status::NO;
        $attendExam->status = Status::EXAM_INITIATE;
        $attendExam->start_time = now();
        $attendExam->end_time = null;
        $settings = $attendExam->exam_settings
            ? $this->settingsForAttempt($attendExam)
            : array_merge($this->defaultExamSettings(), ['timer' => 'legacy_duration']);
        // Attempted progress belongs to the submitted run, not the retake.
        unset($settings['attempted_questions']);
        $attendExam->exam_settings = $settings;
        $timer = (string) ($settings['timer'] ?? 'not_timed');
        $attendExam->is_paused = false;
        if ($timer === 'not_timed') {
            $attendExam->remaining_seconds = null;
        } else {
            $fullConfiguredSeconds = $timer === 'legacy_duration'
                ? ((int) $exam->duration * 60)
                : ($this->timerSeconds($timer, $availableQuestionCount) ?? ((int) $exam->duration * 60));
            $minimumRetakeSeconds = count($targetIds) * 300; // Minimum 5 minutes per retake question
            $attendExam->remaining_seconds = max($fullConfiguredSeconds, $minimumRetakeSeconds);
        }
        $attendExam->current_question = 0;
        $attendExam->retake_question_ids = $targetIds;
        $attendExam->session_answers = [];
        $attendExam->session_answer_data = [];
        $attendExam->committed_questions = $preservedCommits;
        $attendExam->revealed_questions = $preservedReveals;
        $attendExam->save();

        return to_route('user.exam.resume', $attendExam->id);
    }

    public function history() {
        $user = auth()->user();
        if (!$user->plan?->hasFeature('progress_tracking')) {
            return to_route('pricing')->withNotify([['error', 'Progress tracking is not included in your current plan.']]);
        }

        $pageTitle = 'Exam History';
        $examLogs  = AttendExam::where('user_id', $user->id)->with('exam')->searchable(['exam:title'])->latest()->paginate(getPaginate());

        $attemptIds = $examLogs->getCollection()->pluck('id');
        $questionsByExam = collect();
        foreach ($examLogs->getCollection()->pluck('exam')->filter()->unique('id') as $exam) {
            $questionsByExam->put(
                $exam->id,
                $this->questionQuery($exam)
                    ->active()
                    ->select(['id', 'exam_id', 'question_type', 'answer_data', 'result_option_id', 'sort_order'])
                    ->with('options', function ($query) {
                        $query->active()->select(['id', 'question_id']);
                    })
                    ->orderBy('sort_order')
                    ->orderBy('id')
                    ->get()
                    ->values()
            );
        }
        $answersByAttempt = ExamAnswer::whereIn('exam_attend_id', $attemptIds)->get()->groupBy('exam_attend_id');

        foreach ($examLogs as $examLog) {
            $sourceQuestions = $this->isCustomAttempt($examLog)
                ? $this->questionQuery($examLog->exam, $examLog)
                    ->active()
                    ->select(['id', 'exam_id', 'question_type', 'answer_data', 'result_option_id', 'sort_order'])
                    ->with('options', function ($query) {
                        $query->active()->select(['id', 'question_id']);
                    })
                    ->get()
                    ->values()
                : $questionsByExam->get($examLog->exam_id, collect());
            $questions = $this->questionsForAttempt(
                $examLog->exam,
                $examLog,
                $sourceQuestions
            );
            $answers = $answersByAttempt->get($examLog->id, collect());
            $isCompletedAttempt = (int) $examLog->status === Status::EXAM_COMPLETED;
            $scoreData = $isCompletedAttempt
                ? $this->scoreStoredAttempt(
                    $questions,
                    $answers,
                    array_map('intval', (array) ($examLog->committed_questions ?? [])),
                    (float) ($examLog->exam?->pass_percentage ?? 0)
                )
                : $this->scoreLiveAttempt(
                    $questions,
                    $answers,
                    $examLog,
                    (float) ($examLog->exam?->pass_percentage ?? 0)
                );
            $examLog->setAttribute('score_percentage', $scoreData['percentage']);
            $examLog->setAttribute('passed', $scoreData['passed']);
            $examLog->setAttribute('progress_answered', (int) ($scoreData['answered'] ?? 0));
            $examLog->setAttribute('progress_correct', (int) ($scoreData['correct'] ?? 0));
            $examLog->setAttribute('progress_total', (int) ($scoreData['total_questions'] ?? 0));
            $examLog->setAttribute('is_labs_progress', false);
            if (!$isCompletedAttempt && ($examLog->exam?->exam_type ?? null) === 'labs') {
                $labsTotal = Lab::count();
                $examLog->setAttribute('progress_total', $labsTotal);
                $examLog->setAttribute('progress_answered', min($labsTotal, max(0, (int) ($examLog->current_question ?? 0))));
                $examLog->setAttribute('is_labs_progress', true);
            }
            $examLog->setAttribute('history_start_time', $examLog->start_time ?? $examLog->created_at);
            $examLog->setAttribute(
                'history_end_time',
                $examLog->end_time ?? ((int) $examLog->status === Status::EXAM_COMPLETED ? $examLog->updated_at : null)
            );
            $markedIndices = array_unique(array_map('intval', (array) ($examLog->flagged_questions ?? [])));
            $markedCount = count(array_filter($markedIndices, fn ($index) => $index >= 0 && $index < $questions->count()));
            $incorrectCount = count(array_filter(
                $scoreData['question_results'],
                fn ($result) => !empty($result['answered']) && empty($result['is_correct'])
            ));

            $examLog->setAttribute('config_summary', $this->attemptConfigSummary($examLog, $questions));
            $examLog->setAttribute('retake_question_counts', [
                'all' => $questions->count(),
                'missed' => count(array_filter(
                    $scoreData['question_results'],
                    fn ($result) => empty($result['answered'])
                )),
                'incorrect' => $incorrectCount,
                'marked' => $markedCount,
            ]);
        }

        $historyStats = $this->historyStats($user->id);

        return view('Template::user.exams.history', compact('pageTitle', 'examLogs', 'historyStats'));
    }

    private function attemptConfigSummary(AttendExam $attempt, $questions): array
    {
        $settings = (array) ($attempt->exam_settings ?? []);
        if (empty($settings['is_custom'])) {
            return [];
        }
        $config = (array) ($settings['custom_config'] ?? []);
        $bankTitles = (array) ($config['bank_titles'] ?? []);
        if (!$bankTitles) {
            // Older custom attempts: derive banks from the questions used.
            $bankIds = $questions->pluck('exam_id')->unique()->filter()->all();
            $bankTitles = $bankIds
                ? Exam::whereIn('id', $bankIds)->pluck('title')->all()
                : [];
        }
        $lines = [];
        if ($bankTitles) {
            $lines[] = 'Banks: ' . implode(', ', $bankTitles);
        }
        $pools = [];
        if (!empty($config['include_incorrect'])) {
            $pools[] = 'Incorrect';
        }
        if (!empty($config['include_marked'])) {
            $pools[] = 'Marked / Flagged';
        }
        if (!empty($config['exclude_correct'])) {
            $pools[] = 'Exclude mastered';
        }
        if ($pools) {
            $lines[] = 'Pools: ' . implode(', ', $pools);
        }
        if (!empty($config['keywords'])) {
            $lines[] = 'Keywords: ' . $config['keywords'];
        }
        if (!empty($config['question_limit']) && $config['question_limit'] !== 'all') {
            $lines[] = 'Limit: ' . $config['question_limit'] . ' questions';
        }
        $options = [ucfirst($settings['mode'] ?? 'study') . ' mode'];
        $options[] = ($settings['question_order'] ?? 'original') === 'random' ? 'Random order' : 'Original order';
        if (!empty($settings['randomize_options'])) {
            $options[] = 'Random options';
        }
        if (!empty($settings['prevent_back'])) {
            $options[] = 'Cannot go back';
        }
        if (!empty($settings['simulation_full'])) {
            $options[] = '100% questions';
        }
        if (!empty($settings['show_score_live'])) {
            $options[] = 'Live score';
        }
        if (!empty($settings['include_show_answer'])) {
            $options[] = 'Show Answer';
        }
        $lines[] = implode(' · ', $options);
        return $lines;
    }

    private function historyStats(int $userId): array
    {
        $completedAttempts = AttendExam::where('user_id', $userId)
            ->where('status', Status::EXAM_COMPLETED)
            ->with('exam')
            ->latest()
            ->get();

        if ($completedAttempts->isEmpty()) {
            return [
                'total_attempts' => 0,
                'passed_attempts' => 0,
                'average_score' => 0,
                'overall_progress' => 0,
            ];
        }

        $questionsByExam = collect();
        foreach ($completedAttempts->pluck('exam')->filter()->unique('id') as $exam) {
            $questionsByExam->put(
                $exam->id,
                $this->questionQuery($exam)
                    ->active()
                    ->select(['id', 'exam_id', 'question_type', 'answer_data', 'result_option_id', 'sort_order'])
                    ->with('options', function ($query) {
                        $query->active()->select(['id', 'question_id']);
                    })
                    ->orderBy('sort_order')
                    ->orderBy('id')
                    ->get()
                    ->values()
            );
        }

        $answersByAttempt = ExamAnswer::whereIn('exam_attend_id', $completedAttempts->pluck('id'))
            ->get()
            ->groupBy('exam_attend_id');

        $results = $completedAttempts->map(function ($attempt) use ($questionsByExam, $answersByAttempt) {
            $questions = $this->isCustomAttempt($attempt)
                ? $this->questionQuery($attempt->exam, $attempt)
                    ->active()
                    ->select(['id', 'exam_id', 'question_type', 'answer_data', 'result_option_id', 'sort_order'])
                    ->with('options', function ($query) {
                        $query->active()->select(['id', 'question_id']);
                    })
                    ->get()
                    ->values()
                : $questionsByExam->get($attempt->exam_id, collect());
            $questions = $this->questionsForAttempt(
                $attempt->exam,
                $attempt,
                $questions
            );
            $answers = $answersByAttempt->get($attempt->id, collect());

            if ($questions->isEmpty()) {
                $percentage = (float) ($attempt->pass_percentage ?? 0);
                $passed = $percentage >= (float) ($attempt->exam?->pass_percentage ?? 0);
            } else {
                $scoreData = $this->scoreStoredAttempt(
                    $questions,
                    $answers,
                    array_map('intval', (array) ($attempt->committed_questions ?? [])),
                    (float) ($attempt->exam?->pass_percentage ?? 0)
                );
                $percentage = (float) $scoreData['percentage'];
                $passed = (bool) $scoreData['passed'];
            }

            return [
                'percentage' => $percentage,
                'passed' => $passed,
            ];
        });

        $totalAttempts = $results->count();
        $passedAttempts = $results->where('passed', true)->count();

        return [
            'total_attempts' => $totalAttempts,
            'passed_attempts' => $passedAttempts,
            'average_score' => round((float) $results->avg('percentage'), 2),
            'overall_progress' => $totalAttempts > 0
                ? round(($passedAttempts / $totalAttempts) * 100, 2)
                : 0,
        ];
    }

    public function deleteAttempt($id) {
        $userId = auth()->id();

        DB::transaction(function () use ($id, $userId) {
            $attempt = AttendExam::where('user_id', $userId)
                ->lockForUpdate()
                ->findOrFail($id);

            $attempt->certificateUser()->delete();
            $attempt->examAnswer()->delete();
            $attempt->delete();
        });

        $notify[] = ['success', 'The exam attempt has been deleted.'];
        return to_route('user.exam.history')->withNotify($notify);
    }

    private function orderedQuestionIds(Exam $exam): array
    {
        return $this->questionQuery($exam)
            ->active()
            ->orderBy('sort_order')
            ->orderBy('id')
            ->pluck('id')
            ->map(fn ($id) => (string) $id)
            ->all();
    }

    private function isCustomAttempt(?AttendExam $attempt): bool
    {
        return !empty($attempt?->exam_settings['is_custom']);
    }

    private function questionMetaFor(array $questionIds): array
    {
        return ExamRandomizer::questionMeta(
            Question::whereIn('id', $questionIds)
                ->get(['id', 'exam_id', 'question_no', 'sort_order'])
        );
    }

    private function isSimulationAttempt(?AttendExam $attempt): bool
    {
        return (($attempt?->exam_settings['mode'] ?? 'study') === 'simulation');
    }

    private function preventBackForAttempt(?AttendExam $attempt): bool
    {
        // Available in study mode too, by the user's own choice. Older
        // simulation attempts without the snapshot default to true.
        return (bool) ($attempt?->exam_settings['prevent_back']
            ?? $this->isSimulationAttempt($attempt));
    }

    private function attemptQuestionIds(Exam $exam, AttendExam $attempt, bool $enforceCurrentPlan = true): array
    {
        if ($this->isCustomAttempt($attempt)) {
            $savedOrder = array_values(array_unique(array_filter(
                array_map('strval', (array) ($attempt->question_order ?? [])),
                fn ($id) => $id !== '' && is_numeric($id)
            )));
            if (!$savedOrder) {
                return [];
            }

            $activeQuestions = Question::query()
                ->whereIn('id', array_map('intval', $savedOrder))
                ->active()
                ->get(['id', 'exam_id'])
                ->keyBy(fn ($q) => (string) $q->id);

            $plan = $enforceCurrentPlan ? auth()->user()?->plan : null;
            $allowedExamIds = $plan ? array_fill_keys($plan->accessExamIds(), true) : null;

            return array_values(array_filter($savedOrder, function ($id) use ($activeQuestions, $allowedExamIds) {
                $question = $activeQuestions->get($id);
                if (!$question) {
                    return false;
                }
                if ($allowedExamIds !== null && !isset($allowedExamIds[(int) $question->exam_id])) {
                    return false;
                }
                return true;
            }));
        }

        $questionIds = $this->orderedQuestionIds($exam);
        if ($enforceCurrentPlan) {
            $plan = auth()->user()?->plan;
            if ($plan?->allowsExam($exam)) {
                $questionIds = $this->questionIdsForPlan($exam, $questionIds, $plan);
            }
        }
        $validIds = array_fill_keys($questionIds, true);
        $savedOrder = array_values(array_unique(array_filter(
            array_map('strval', (array) ($attempt->question_order ?? [])),
            fn ($id) => isset($validIds[$id])
        )));

        return $savedOrder ?: $questionIds;
    }

    private function questionsForAttempt(Exam $exam, AttendExam $attempt, Collection $questions): Collection
    {
        $questionsById = $questions->keyBy(fn ($question) => (string) $question->id);
        $questionIds = $this->attemptQuestionIds($exam, $attempt, false);
        if (empty($attempt->question_order)) {
            $plan = auth()->user()?->plan;
            if ($plan?->allowsExam($exam)) {
                $questionIds = $this->questionIdsForPlan($exam, $questionIds, $plan);
            }
        }

        return collect($questionIds)
            ->map(fn ($questionId) => $questionsById->get((string) $questionId))
            ->filter()
            ->values();
    }

    private function questionIdsForPlan(Exam $exam, array $questionIds, $plan): array
    {
        if (!$plan || !$plan->allowsExam($exam)) {
            return [];
        }

        $limit = $plan->questionLimitForExam($exam);
        if (!$limit || $limit >= count($questionIds)) {
            return $questionIds;
        }

        return array_slice($questionIds, 0, $limit);
    }

    private function questionQuery(Exam $exam, ?AttendExam $attempt = null)
    {
        if ($attempt && $this->isCustomAttempt($attempt)) {
            $ids = array_values(array_filter(array_map('intval', (array) ($attempt->question_order ?? []))));
            $query = Question::query()->whereIn('id', $ids ?: [0]);
            if ($ids) {
                $query->orderByRaw('FIELD(id, ' . implode(',', $ids) . ')');
            }
            return $query;
        }

        if (!$exam->isAggregate()) {
            return $exam->questions();
        }

        $sourceIds = $exam->sourceExamIds();
        $query = Question::query()->whereIn('exam_id', $sourceIds);

        if ($sourceIds) {
            $query->orderByRaw('FIELD(exam_id, ' . implode(',', array_map('intval', $sourceIds)) . ')');
        }

        return $query;
    }

    private function flowQuestionIds(array $allQuestionIds, AttendExam $attendExam): array
    {
        $savedOrder = array_map('strval', (array) ($attendExam->question_order ?? []));
        if ($savedOrder) {
            $validIds = array_fill_keys($allQuestionIds, true);
            $savedOrder = array_values(array_unique(array_filter($savedOrder, fn ($id) => isset($validIds[$id]))));
            $allQuestionIds = $savedOrder;
        }

        $retakeIds = array_map('strval', (array) ($attendExam->retake_question_ids ?? []));
        if (!$retakeIds) {
            return $allQuestionIds;
        }

        $retakeSet = array_fill_keys($retakeIds, true);
        return array_values(array_filter($allQuestionIds, fn ($id) => isset($retakeSet[$id])));
    }

    private function defaultExamSettings(): array
    {
        return [
            'mode' => 'study',
            'question_order' => 'original',
            'randomize_options' => false,
            'show_score_live' => true,
            'include_show_answer' => true,
            'timer' => 'not_timed',
            'prevent_back' => false,
            'simulation_full' => false,
        ];
    }

    private function settingsForAttempt(AttendExam $attempt): array
    {
        return array_merge($this->defaultExamSettings(), (array) ($attempt->exam_settings ?? []));
    }

    private function timerSeconds(string $timer, int $questionCount): ?int
    {
        return match ($timer) {
            'ccna_120' => 120 * 60,
            '90_mins' => 90 * 60,
            '60_mins' => 60 * 60,
            '30s_per_q' => $questionCount * 30,
            '60s_per_q' => $questionCount * 60,
            '90s_per_q' => $questionCount * 90,
            default => null,
        };
    }

    private function timerSecondsForAttempt(string $timer, int $allowedQuestionCount, int $availableQuestionCount): ?int
    {
        $seconds = $this->timerSeconds($timer, $allowedQuestionCount);
        if ($seconds === null || $availableQuestionCount < 1 || $allowedQuestionCount >= $availableQuestionCount) {
            return $seconds;
        }

        if (!in_array($timer, ['ccna_120', '90_mins', '60_mins'], true)) {
            return $seconds;
        }

        return max(1, (int) round($seconds * ($allowedQuestionCount / $availableQuestionCount)));
    }

    private function timerLabel(array $settings, int $questionCount, ?int $availableQuestionCount = null): string
    {
        if (($settings['timer'] ?? 'not_timed') === 'legacy_duration') {
            return 'Timed session';
        }
        $timer = (string) ($settings['timer'] ?? 'not_timed');
        $seconds = $availableQuestionCount === null
            ? $this->timerSeconds($timer, $questionCount)
            : $this->timerSecondsForAttempt($timer, $questionCount, $availableQuestionCount);
        if ($seconds === null) {
            return 'Untimed';
        }
        if (in_array($timer, ['30s_per_q', '60s_per_q', '90s_per_q'], true)) {
            return (int) ($seconds / max(1, $questionCount)) . ' sec / question';
        }
        return (int) ($seconds / 60) . ' minutes';
    }

    private function loadQuestionForAttempt(Exam $exam, string $questionId, AttendExam $attempt): Question
    {
        $question = $this->loadQuestionById($exam, $questionId, $attempt);
        $order = (array) (($attempt->option_orders ?? [])[$questionId] ?? []);
        if ($order) {
            $positions = array_flip(array_map('intval', $order));
            $question->setRelation('options', $question->options
                ->sortBy(fn ($option) => $positions[(int) $option->id] ?? PHP_INT_MAX)
                ->values());
        }
        return $question;
    }

    private function storedAnswerFallback(AttendExam $attempt, Question $question, $savedAnswer, array $savedDragData): array
    {
        if ($savedAnswer !== null || !empty($savedDragData)) {
            return [$savedAnswer, $savedDragData];
        }

        // Answers can already exist as stored exam answer rows while the
        // session copy is empty (a retake keeps previous answers and the
        // live score counts them). Surface that same answer in the runner
        // so the selected option, Skip/Next state, and nav board agree
        // with the score instead of showing the question as unanswered.
        $rows = $attempt->examAnswer()->where('question_id', $question->id)->get();
        if ($rows->isEmpty()) {
            return [$savedAnswer, $savedDragData];
        }

        if ($question->question_type === 'drag_drop') {
            $dragData = ExamScoreCalculator::decodeAnswerData($rows->first()?->answer_data);
            return $dragData ? [1, $dragData] : [$savedAnswer, $savedDragData];
        }

        $optionIds = $rows->pluck('option_id')
            ->map(fn ($id) => (int) $id)
            ->filter(fn ($id) => $id > 0)
            ->values()
            ->all();
        if (!$optionIds) {
            return [$savedAnswer, $savedDragData];
        }

        return [
            $question->question_type === 'multiple_selection' ? $optionIds : $optionIds[0],
            $savedDragData,
        ];
    }

    private function liveScoreForAttempt(Exam $exam, AttendExam $attempt, array $allQuestionIds, array $flowQuestionIds, bool $includeQuestionResults = false): array
    {
        $questions = $this->questionQuery($exam, $attempt)->active()
            ->orderBy('sort_order')->orderBy('id')
            ->select(['id', 'exam_id', 'title', 'question_type', 'answer_data', 'result_option_id', 'sort_order'])
            ->with('options', fn ($query) => $query->active()->select(['id', 'question_id', 'title']))
            ->get()->keyBy(fn ($question) => (string) $question->id);
        $globalCommitted = array_map('intval', (array) ($attempt->committed_questions ?? []));
        $committedFlow = $this->globalIndicesToFlowIndices($globalCommitted, $flowQuestionIds, $allQuestionIds);
        $committedIds = [];
        foreach ($committedFlow as $flowIndex) {
            if (isset($flowQuestionIds[$flowIndex])) {
                $committedIds[$flowQuestionIds[$flowIndex]] = true;
            }
        }

        $answers = [];
        $answerData = [];
        foreach ($attempt->examAnswer()->get()->groupBy('question_id') as $questionId => $rows) {
            $question = $questions->get((string) $questionId);
            $ids = $rows->pluck('option_id')->map(fn ($id) => (int) $id)->filter(fn ($id) => $id > 0)->values()->all();
            if ($ids) {
                $answers[(string) $questionId] = count($ids) === 1 ? $ids[0] : $ids;
            }
            if ($question?->question_type === 'drag_drop') {
                $answerData[(string) $questionId] = ExamScoreCalculator::decodeAnswerData($rows->first()?->answer_data);
            }
        }
        $sessionAnswers = (array) ($attempt->session_answers ?? []);
        $sessionData = (array) ($attempt->session_answer_data ?? []);
        // Live scoring must include every answer already saved in the session.
        // The committed list is only used by the calculator for confirmed drag
        // and drop matches. Filtering normal answers by it made the live score
        // ignore answers saved while inline feedback was disabled.
        foreach ($sessionAnswers as $questionId => $answer) {
            $questionId = (string) $questionId;
            if ($questions->has($questionId)) {
                $answers[$questionId] = $answer;
            }
        }
        foreach ($sessionData as $questionId => $data) {
            $questionId = (string) $questionId;
            if ($questions->has($questionId)) {
                $answerData[$questionId] = $data;
            }
        }

        // Match the original CCNA Dumps behavior: selecting an answer on the
        // currently open question does not affect the live score until that
        // question is committed or its answer is revealed.
        $currentIndex = max(0, (int) ($attempt->current_question ?? 0));
        $currentQuestionId = $flowQuestionIds[$currentIndex] ?? null;
        if ($currentQuestionId !== null && !isset($committedIds[$currentQuestionId])) {
            unset($answers[$currentQuestionId], $answerData[$currentQuestionId]);
        }

        $flowQuestions = collect($flowQuestionIds)
            ->map(fn ($questionId) => $questions->get((string) $questionId))
            ->filter()
            ->values();
        $score = ExamScoreCalculator::evaluate(
            $flowQuestions,
            $answers,
            $answerData,
            $committedFlow,
            (float) $exam->pass_percentage
        );
        $sessionAnswers = (array) ($attempt->session_answers ?? []);
        $sessionAnswerData = (array) ($attempt->session_answer_data ?? []);
        $answeredCount = 0;
        $answeredFlowIndices = [];
        foreach ($flowQuestionIds as $flowIdx => $questionId) {
            $hasChoice = array_key_exists($questionId, $sessionAnswers)
                && (is_array($sessionAnswers[$questionId])
                    ? count($sessionAnswers[$questionId]) > 0
                    : $sessionAnswers[$questionId] !== null && $sessionAnswers[$questionId] !== '');
            $hasDragAnswer = !empty($sessionAnswerData[$questionId] ?? []);
            if ($hasChoice || $hasDragAnswer) {
                $answeredCount++;
                $answeredFlowIndices[] = $flowIdx;
            }
        }
        $totalQuestions = (int) $score['total_questions'];
        $attemptedQuestions = array_values(array_unique(array_filter(
            array_map('intval', (array) (($attempt->exam_settings ?? [])['attempted_questions'] ?? [])),
            fn ($index) => $index >= 0 && $index < count($flowQuestionIds)
        )));
        if (!$attemptedQuestions && $currentIndex > 0) {
            $attemptedQuestions = range(0, $currentIndex - 1);
        }
        $attemptedQuestions = array_values(array_unique(array_merge(
            $attemptedQuestions,
            $answeredFlowIndices,
            $committedFlow
        )));
        $progressPercentage = $totalQuestions > 0
            ? round((count($attemptedQuestions) / $totalQuestions) * 100, 2)
            : 0.0;
        $liveScore = [
            'correct' => $score['correct'],
            'total_questions' => $score['total_questions'],
            'percentage' => $score['percentage'],
            'answered' => $answeredCount,
            'attempted' => count($attemptedQuestions),
            'progress_percentage' => $progressPercentage,
            'evaluated' => count($committedIds),
        ];
        if ($includeQuestionResults) {
            $liveScore['question_results'] = $score['question_results'];
        }
        return $liveScore;
    }

    private function globalIndicesToFlowIndices(array $globalIndices, array $flowQuestionIds, array $allQuestionIds): array
    {
        $globalSet = array_fill_keys(array_map('intval', $globalIndices), true);
        $flowIndices = [];
        foreach ($flowQuestionIds as $flowIndex => $questionId) {
            $globalIndex = array_search($questionId, $allQuestionIds, true);
            if ($globalIndex !== false && isset($globalSet[$globalIndex])) {
                $flowIndices[] = $flowIndex;
            }
        }
        return $flowIndices;
    }

    private function mergeFlowIndices(array $existingGlobalIndices, array $incomingFlowIndices, array $flowQuestionIds, array $allQuestionIds): array
    {
        $targetGlobalIndices = [];
        foreach ($flowQuestionIds as $questionId) {
            $globalIndex = array_search($questionId, $allQuestionIds, true);
            if ($globalIndex !== false) {
                $targetGlobalIndices[] = $globalIndex;
            }
        }

        $targetSet = array_fill_keys($targetGlobalIndices, true);
        $merged = array_values(array_filter(
            array_map('intval', $existingGlobalIndices),
            fn ($index) => !isset($targetSet[$index])
        ));
        $incomingSet = array_fill_keys(array_map('intval', $incomingFlowIndices), true);

        foreach ($flowQuestionIds as $flowIndex => $questionId) {
            if (!isset($incomingSet[$flowIndex])) {
                continue;
            }
            $globalIndex = array_search($questionId, $allQuestionIds, true);
            if ($globalIndex !== false) {
                $merged[] = $globalIndex;
            }
        }

        $merged = array_values(array_unique(array_map('intval', $merged)));
        sort($merged);
        return $merged;
    }

    private function loadQuestionById(Exam $exam, string $questionId, ?AttendExam $attempt = null)
    {
        return $this->questionQuery($exam, $attempt)
            ->active()
            ->whereKey($questionId)
            ->select([
                'id', 'exam_id', 'title', 'question_type', 'explanation',
                'duplicate_reference', 'exhibit_image', 'original_source_image', 'cli_snippet',
                'answer_data', 'result_option_id', 'sort_order', 'verified_by', 'verified_at'
            ])
            ->with('options', function ($query) {
                $query->active()->select(['id', 'question_id', 'title']);
            })
            ->firstOrFail();
    }

    private function loadQuestion(Exam $exam, int $index) {
        return $this->questionQuery($exam)
            ->active()
            ->orderBy('sort_order')
            ->orderBy('id')
            ->select([
                'id', 'exam_id', 'title', 'question_type', 'explanation',
                'duplicate_reference', 'exhibit_image', 'original_source_image', 'cli_snippet',
                'answer_data', 'result_option_id', 'sort_order', 'verified_by', 'verified_at'
            ])
            ->with('options', function ($query) {
                $query->active()->select(['id', 'question_id', 'title']);
            })
            ->skip($index)
            ->firstOrFail();
    }


    private function scoreStoredAttempt(Collection $questions, Collection $answerRows, array $committedQuestionIndices, float $passingThreshold): array
    {
        $answers = [];
        $answerData = [];

        foreach ($answerRows->groupBy('question_id') as $questionId => $rows) {
            $selectedOptionIds = $rows->pluck('option_id')->map(fn ($id) => (int) $id)->filter(fn ($id) => $id > 0)->values()->all();
            if ($selectedOptionIds) {
                $answers[(string) $questionId] = count($selectedOptionIds) === 1 ? $selectedOptionIds[0] : $selectedOptionIds;
            }

            $question = $questions->firstWhere('id', (int) $questionId);
            if ($question?->question_type === 'drag_drop') {
                $answerData[(string) $questionId] = ExamScoreCalculator::decodeAnswerData($rows->first()?->answer_data);
            }
        }

        return ExamScoreCalculator::evaluate($questions, $answers, $answerData, $committedQuestionIndices, $passingThreshold);
    }


    private function scoreLiveAttempt(Collection $questions, Collection $answerRows, AttendExam $attempt, float $passingThreshold): array
    {
        $answers = [];
        $answerData = [];

        foreach ($answerRows->groupBy('question_id') as $questionId => $rows) {
            $selectedOptionIds = $rows->pluck('option_id')->map(fn ($id) => (int) $id)->filter(fn ($id) => $id > 0)->values()->all();
            if ($selectedOptionIds) {
                $answers[(string) $questionId] = count($selectedOptionIds) === 1 ? $selectedOptionIds[0] : $selectedOptionIds;
            }

            $question = $questions->firstWhere('id', (int) $questionId);
            if ($question?->question_type === 'drag_drop') {
                $answerData[(string) $questionId] = ExamScoreCalculator::decodeAnswerData($rows->first()?->answer_data);
            }
        }

        foreach ((array) ($attempt->session_answers ?? []) as $questionId => $answer) {
            $answers[(string) $questionId] = $answer;
        }
        foreach ((array) ($attempt->session_answer_data ?? []) as $questionId => $data) {
            $answerData[(string) $questionId] = $data;
        }

        return ExamScoreCalculator::evaluate(
            $questions,
            $answers,
            $answerData,
            array_map('intval', (array) ($attempt->committed_questions ?? [])),
            $passingThreshold
        );
    }
    private function persistCalculatedResult(AttendExam $attendExam, Collection $answerRows, array $scoreData): void
    {
        foreach ($answerRows as $answerRow) {
            $isCorrect = (bool) ($scoreData['question_results'][(string) $answerRow->question_id]['is_correct'] ?? false);
            $answerRow->is_correct = $isCorrect ? Status::YES : Status::NO;
            $answerRow->save();
        }

        $attendExam->is_submit = Status::YES;
        $attendExam->status = Status::EXAM_COMPLETED;
        $attendExam->end_time = $attendExam->end_time ?: now();
        $attendExam->correct_answer = $scoreData['correct'];
        $attendExam->pass_percentage = $scoreData['percentage'];
        $attendExam->save();
    }

    public function view($id) {
        $attendExam = AttendExam::where('user_id', auth()->id())->findOrFail($id);
        $answerRows = $attendExam->examAnswer()->get();
        $isSubmitted = (int) $attendExam->is_submit === Status::YES;

        $exam = Exam::where('id', $attendExam->exam_id)->with('category')->firstOrFail();
        $attemptSettings = $attendExam->exam_settings
            ? $this->settingsForAttempt($attendExam)
            : array_merge($this->defaultExamSettings(), ['timer' => 'legacy_duration']);
        $availableQuestionCount = count($this->orderedQuestionIds($exam));
        $allQuestionIds = $this->attemptQuestionIds($exam, $attendExam);
        $questionIds = $this->flowQuestionIds($allQuestionIds, $attendExam);
        if ($this->isCustomAttempt($attendExam)) {
            $availableQuestionCount = count($questionIds);
        }
        $attemptTimerLabel = !empty($attendExam->retake_question_ids) && $attendExam->remaining_seconds !== null
            ? ((int) ceil($attendExam->remaining_seconds / 60)) . ' minutes'
            : (($attemptSettings['timer'] ?? null) === 'legacy_duration'
                ? (int) $exam->duration . ' minutes'
                : $this->timerLabel($attemptSettings, count($questionIds), $availableQuestionCount));
        $questionsById = $this->questionQuery($exam, $attendExam)
            ->active()
            ->orderBy('sort_order')
            ->orderBy('id')
            ->select(['id', 'exam_id', 'question_type', 'answer_data', 'result_option_id', 'sort_order'])
            ->with('options', function ($query) {
                $query->active()->select(['id', 'question_id']);
            })
            ->get()
            ->keyBy(fn ($question) => (string) $question->id);
        $questions = collect($questionIds)
            ->map(fn ($questionId) => $questionsById->get((string) $questionId))
            ->filter()
            ->values();

        $totalQuestions = $questions->count();
        $scoreData = null;
        if ($isSubmitted) {
            $scoreData = $this->scoreStoredAttempt(
                $questions,
                $answerRows,
                (array) ($attendExam->committed_questions ?? []),
                (float) $exam->pass_percentage
            );

            if ((int) $attendExam->status !== Status::EXAM_COMPLETED) {
                $this->persistCalculatedResult($attendExam, $answerRows, $scoreData);
            }
        }

        $exam->unsetRelation('questions');
        $attendExam->setRelation('exam', $exam);
        $pageTitle = $isSubmitted ? 'Exam Result' : 'Exam in Progress';

        return view('Template::user.exams.view', compact('pageTitle', 'exam', 'attendExam', 'scoreData', 'totalQuestions', 'attemptTimerLabel'));
    }

    public function review($id, $index = 0) {
        $attendExam = AttendExam::where('user_id', auth()->id())->findOrFail($id);
        abort_unless((int) $attendExam->is_submit === Status::YES, 404);

        $exam = Exam::where('id', $attendExam->exam_id)->with('category')->firstOrFail();
        $allQuestionIds = $this->attemptQuestionIds($exam, $attendExam);
        $reviewQuestionIds = $this->flowQuestionIds($allQuestionIds, $attendExam);
        $questionCount = count($reviewQuestionIds);
        $index = (int) $index;
        abort_if($index < 0 || $index >= $questionCount, 404);

        $question = $this->loadQuestionForAttempt($exam, $reviewQuestionIds[$index], $attendExam);
        $answerRows = $attendExam->examAnswer()->where('question_id', $question->id)->get();
        $reviewIndex = array_search((string) $question->id, $reviewQuestionIds, true);
        $committedAtIndex = $reviewIndex !== false && in_array((int) $reviewIndex, array_map('intval', (array) ($attendExam->committed_questions ?? [])), true);
        $scoreData = $this->scoreStoredAttempt(
            collect([$question]),
            $answerRows,
            $committedAtIndex ? [0] : [],
            (float) $exam->pass_percentage
        );
        $questionResult = $scoreData['question_results'][(string) $question->id] ?? [];
        $selectedOptionIds = $answerRows->pluck('option_id')->map(fn ($id) => (int) $id)->filter(fn ($id) => $id > 0)->all();
        $pageTitle = 'Review Exam';

        // Mark for Review shows here too: this attempt's flags plus the
        // user's global marks from every bank, custom exam and simulation.
        $markedIndices = $this->globalIndicesToFlowIndices(
            (array) ($attendExam->flagged_questions ?? []),
            $reviewQuestionIds,
            $allQuestionIds
        );
        if (\Illuminate\Support\Facades\Schema::hasTable('user_question_marks')) {
            $markedQuestionIds = DB::table('user_question_marks')
                ->where('user_id', $attendExam->user_id)
                ->whereIn('question_id', $reviewQuestionIds)
                ->pluck('question_id')
                ->map(fn ($id) => (string) $id)
                ->all();
            foreach ($reviewQuestionIds as $flowIndex => $questionId) {
                if (in_array((string) $questionId, $markedQuestionIds, true)) {
                    $markedIndices[] = $flowIndex;
                }
            }
            $markedIndices = array_values(array_unique($markedIndices));
        }

        // Board colours for every question: correct green, incorrect red.
        $allQuestions = $this->questionQuery($exam, $attendExam)
            ->active()
            ->select(['id', 'exam_id', 'question_type', 'answer_data', 'result_option_id', 'sort_order'])
            ->with('options', fn ($query) => $query->active()->select(['id', 'question_id']))
            ->get()
            ->values();
        $allAnswerRows = $attendExam->examAnswer()->get();
        $allScore = $this->scoreStoredAttempt(
            $allQuestions,
            $allAnswerRows,
            array_map('intval', (array) ($attendExam->committed_questions ?? [])),
            (float) $exam->pass_percentage
        );
        $correctIndices = [];
        $incorrectIndices = [];
        foreach ($reviewQuestionIds as $flowIndex => $questionId) {
            $result = $allScore['question_results'][(string) $questionId] ?? [];
            if (!empty($result['answered']) && !empty($result['is_correct'])) {
                $correctIndices[] = $flowIndex;
            } elseif (!empty($result['answered'])) {
                $incorrectIndices[] = $flowIndex;
            }
        }

        return view('Template::user.exams.review', compact(
            'pageTitle', 'exam', 'attendExam', 'question', 'questionResult', 'selectedOptionIds', 'questionCount', 'index', 'markedIndices', 'correctIndices', 'incorrectIndices'
        ));
    }

    public function certificateDownload($id) {
        $attendExam = AttendExam::completed()->where('user_id', auth()->id())->where('id', $id)->with('exam', 'user')->firstOrFail();

        $user = auth()->user();

        $user = $attendExam->user;
        if (!$user) {
            abort(404);
        }
        if (!$user->plan?->hasFeature('certificate')) {
            return back()->withNotify([['error', 'Completion certificates are not included in your current plan.']]);
        }
        $exam = $attendExam->exam;
        if (!$exam) {
            abort(404);
        }

        $getCertificateData = GetCertificateUser::where('user_id', $user->id)->where('attend_exam_id', $attendExam->id)->first();

        if (!$getCertificateData) {
            $secret                             = getTrx();
            $getCertificateData                 = new GetCertificateUser();
            $getCertificateData->user_id        = $user->id;
            $getCertificateData->attend_exam_id = $attendExam->id;
            $getCertificateData->secret         = $secret;
            $getCertificateData->save();
        }

        $url = gs('verify_url') . '/' . $getCertificateData->secret;

        $qrCodeUrl = certificateQr($url);

        $general = gs();

        $message = "You achieved {$attendExam->pass_percentage}% in your exam. Well done!";

        $qrCode = '<img  src="data:image/png;base64,' . base64_encode(file_get_contents($qrCodeUrl)) . '" />';
        $logoPath = base_path('../' . getFilePath('logoIcon') . '/logo.png');
        $logo   = '<img src="data:image/png;base64,' . base64_encode(file_get_contents($logoPath)) . '" />';

        $certificate = str_replace("{{fullname}}", $user->firstname . ' ' . $user->lastname, $general->certificate_template);
        $certificate = str_replace("{{site_name}}", $general->site_name, $certificate);
        $certificate = str_replace("{{qr_code}}", $qrCode, $certificate);
        $certificate = str_replace("{{site_logo}}", $logo, $certificate);
        $certificate = str_replace("{{exam_category}}", $exam->category?->name ?? $exam->title, $certificate);
        $certificate = str_replace("{{exam_title}}", $exam->title, $certificate);
        $certificate = str_replace("{{exam_score}}", getAmount($attendExam->pass_percentage) . '%', $certificate);
        $certificate = str_replace("{{exam_completion_date}}", showDateTime($exam->created_at, 'F j, Y'), $certificate);
        $certificate = str_replace("{{exam_based_message}}", $message, $certificate);

        $data = [
            'certificate' => $certificate,
        ];

        $pdf = PDF::loadView('certificate_pdf', $data)
            ->setPaper('a4', 'landscape')
            ->setOption('dpi', 110)
            ->setOption('defaultFont', 'sans-serif');

        return response($pdf->output(), 200)
            ->header('Content-Type', 'application/pdf')
            ->header('Content-Disposition', 'attachment; filename="certificate.pdf"');
    }


    private function startLabsExam(Exam $exam)
    {
        $user = auth()->user();

        if (!$user->plan_id) {
            $notify[] = ['error', 'You do not have any active subscription plan.'];
            return back()->withNotify($notify);
        }

        if (!$user->plan?->allowsExam($exam)) {
            $notify[] = ['error', 'Your current plan does not include this exam bank.'];
            return to_route('pricing')->withNotify($notify);
        }

        if ($user->expired_date < now()->format('Y-m-d')) {
            $notify[] = ['error', 'Your subscription plan has expired. Please renew to continue using the service.'];
            return back()->withNotify($notify);
        }

        $labs = Lab::query()->orderBy('lab_number')->orderBy('id')->get();
        abort_if($labs->isEmpty(), 404, 'No labs are currently available.');

        $attendExam = AttendExam::where('user_id', $user->id)
            ->where('exam_id', $exam->id)
            ->where('is_submit', Status::NO)
            ->latest('id')
            ->first();

        if (!$attendExam) {
            if ($user->exam_limit <= 0) {
                $notify[] = ['error', 'You do not have enough credit to perform this action.'];
                return back()->withNotify($notify);
            }

            $totalLabs = $labs->count();
            $allowedLabCount = $user->plan->questionLimitForExam($exam) ?? $totalLabs;
            $allowedLabCount = max(1, min($totalLabs, (int) $allowedLabCount));

            $attendExam = new AttendExam();
            $attendExam->user_id = $user->id;
            $attendExam->exam_id = $exam->id;
            $attendExam->is_submit = Status::NO;
            $attendExam->start_time = now();
            $attendExam->current_question = 0;
            $attendExam->exam_settings = [
                'mode' => 'study',
                'timer' => 'not_timed',
                'include_show_answer' => true,
            ];
            $attendExam->save();

            $user->exam_limit = max(0, (int) $user->exam_limit - 1);
            $user->save();
        }

        return $this->renderLabsAttempt($exam, $attendExam, $exam->title);
    }

    private function renderLabsAttempt(Exam $exam, AttendExam $attendExam, string $pageTitle)
    {
        $user = auth()->user();
        $labs = Lab::query()->orderBy('lab_number')->orderBy('id')->get();
        abort_if($labs->isEmpty(), 404, 'No labs are currently available.');

        $totalLabs = $labs->count();
        $allowedLabCount = $user->plan?->questionLimitForExam($exam) ?? $totalLabs;
        $allowedLabCount = max(1, min($totalLabs, (int) $allowedLabCount));

        [$examAccessToken, $examAccessTokenExpires] = $this->examAccessCredentials($attendExam);
        $generalSettings = gs();
        $examSecurityEnabled = (bool) ($generalSettings->exam_security_enabled ?? true);
        $securityWatermarkSettings = \App\Support\ExamWatermarkSettings::current();
        $showAnswers = (bool) ($exam->show_answers ?? true);

        // Labs resume where the user left off, like every other exam: the saved
        // position lives on the attempt (current_question) and is restored on
        // every load, including a page refresh. Clamped to the unlocked labs.
        $initialLabIndex = max(0, min($allowedLabCount - 1, (int) ($attendExam->current_question ?? 0)));
        $canViewOriginalSource = (bool) ($user?->can_view_original_source ?? false);

        return view('Template::user.exams.labs', compact(
            'pageTitle',
            'exam',
            'attendExam',
            'examAccessToken',
            'examAccessTokenExpires',
            'labs',
            'totalLabs',
            'allowedLabCount',
            'examSecurityEnabled',
            'securityWatermarkSettings',
            'showAnswers',
            'initialLabIndex',
            'canViewOriginalSource'
        ));
    }

    private function customAllowedExams($user)
    {
        $plan = $user?->plan;
        if (!$plan) {
            return collect();
        }

        return Exam::query()
            ->active()
            ->running()
            ->whereNotIn('exam_type', ['category_all', 'labs', 'duplicate_bank'])
            ->whereIn('id', $plan->accessExamIds() ?: [0])
            ->with('category')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->filter(fn ($exam) => $plan->allowsExam($exam))
            ->values();
    }

    private function customHistoryPools($user, $allowedExams): array
    {
        $allowedExamIds = $allowedExams->pluck('id')->map(fn ($id) => (int) $id)->all();
        if (!$allowedExamIds || !$user) {
            return ['incorrect' => [], 'marked' => [], 'correct' => []];
        }

        $attempts = AttendExam::query()
            ->where('user_id', $user->id)
            ->where('is_submit', Status::YES)
            ->with('exam')
            ->latest()
            ->take(20)
            ->get();

        $incorrect = [];
        $marked = [];
        $correct = [];

        foreach ($attempts as $attempt) {
            if (!$attempt->exam) {
                continue;
            }
            $allIds = $this->attemptQuestionIds($attempt->exam, $attempt, true);
            if (!$allIds) {
                continue;
            }

            $flaggedSet = array_fill_keys(array_map('intval', (array) ($attempt->flagged_questions ?? [])), true);
            foreach ($allIds as $idx => $qId) {
                if (isset($flaggedSet[$idx])) {
                    $marked[(string) $qId] = true;
                }
            }

            $questionsById = Question::query()
                ->whereIn('id', array_map('intval', $allIds))
                ->whereIn('exam_id', $allowedExamIds)
                ->active()
                ->select(['id', 'exam_id', 'question_type', 'answer_data', 'result_option_id', 'sort_order'])
                ->with('options', fn ($q) => $q->active()->select(['id', 'question_id']))
                ->get()
                ->keyBy(fn ($q) => (string) $q->id);

            $questions = collect($allIds)->map(fn ($id) => $questionsById->get((string) $id))->filter()->values();
            if ($questions->isEmpty()) {
                continue;
            }

            $scoreData = $this->scoreStoredAttempt(
                $questions,
                $attempt->examAnswer()->get(),
                array_map('intval', (array) ($attempt->committed_questions ?? [])),
                (float) $attempt->exam->pass_percentage
            );

            foreach ($scoreData['question_results'] ?? [] as $qId => $result) {
                if (!empty($result['answered'])) {
                    if (!empty($result['is_correct'])) {
                        $correct[(string) $qId] = true;
                    } else {
                        $incorrect[(string) $qId] = true;
                    }
                }
            }
        }

        return [
            'incorrect' => array_keys($incorrect),
            'marked' => array_keys($marked),
            'correct' => array_keys($correct),
        ];
    }

    private function buildCustomQuestionPool($user, array $filters): array
    {
        $allowedExams = $this->customAllowedExams($user);
        if ($allowedExams->isEmpty()) {
            return ['question_ids' => [], 'primary_exam' => null];
        }

        $plan = $user->plan;
        $allowedMap = $allowedExams->keyBy(fn ($exam) => (int) $exam->id);
        $selectedExamIds = array_values(array_filter(
            array_map('intval', (array) ($filters['exam_ids'] ?? [])),
            fn ($id) => $allowedMap->has($id)
        ));

        $includeIncorrect = !empty($filters['include_incorrect']);
        $includeMarked = !empty($filters['include_marked']);
        $excludeCorrect = !empty($filters['exclude_correct']);
        $keywordsRaw = trim((string) ($filters['keywords'] ?? ''));

        $candidateIds = [];
        $historyPools = ($includeIncorrect || $includeMarked || $excludeCorrect)
            ? $this->customHistoryPools($user, $allowedExams)
            : ['incorrect' => [], 'marked' => [], 'correct' => []];

        if ($selectedExamIds) {
            foreach ($selectedExamIds as $examId) {
                $exam = $allowedMap->get($examId);
                if (!$exam) {
                    continue;
                }
                $ids = $this->questionIdsForPlan($exam, $this->orderedQuestionIds($exam), $plan);
                foreach ($ids as $id) {
                    $candidateIds[(string) $id] = true;
                }
            }
        }

        if ($includeIncorrect) {
            foreach ($historyPools['incorrect'] as $id) {
                $candidateIds[(string) $id] = true;
            }
        }

        if ($includeMarked) {
            foreach ($historyPools['marked'] as $id) {
                $candidateIds[(string) $id] = true;
            }
        }

        // If user entered keywords without picking specific banks/pools, search across all allowed banks.
        if (!$selectedExamIds && !$includeIncorrect && !$includeMarked && $keywordsRaw !== '') {
            foreach ($allowedExams as $exam) {
                $ids = $this->questionIdsForPlan($exam, $this->orderedQuestionIds($exam), $plan);
                foreach ($ids as $id) {
                    $candidateIds[(string) $id] = true;
                }
            }
        }

        if (!$candidateIds) {
            return ['question_ids' => [], 'primary_exam' => $allowedExams->first()];
        }

        $orderedCandidateIds = array_map('intval', array_keys($candidateIds));
        $questions = Question::query()
            ->whereIn('id', $orderedCandidateIds)
            ->active()
            ->with(['options' => fn ($q) => $q->active()->select(['id', 'question_id', 'title'])])
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get(['id', 'exam_id', 'title', 'sort_order', 'answer_data']);

        $keywordGroups = $this->parseKeywordGroups($keywordsRaw);
        $correctSet = $excludeCorrect ? array_fill_keys($historyPools['correct'], true) : [];
        $seenKeys = [];
        $finalIds = [];
        $matchedExamIds = [];

        foreach ($questions as $question) {
            $qId = (string) $question->id;
            if ($excludeCorrect && isset($correctSet[$qId])) {
                continue;
            }

            if ($keywordGroups && !$this->questionMatchesKeywordGroups($question, $keywordGroups)) {
                continue;
            }

            $dedupKey = $this->customQuestionDedupKey($question);
            if (isset($seenKeys[$dedupKey])) {
                continue;
            }
            $seenKeys[$dedupKey] = true;
            $finalIds[] = $qId;
            $matchedExamIds[(int) $question->exam_id] = true;
        }

        $primaryExam = count($matchedExamIds) === 1
            ? $allowedMap->get(array_key_first($matchedExamIds))
            : ($selectedExamIds ? $allowedMap->get($selectedExamIds[0]) : $allowedExams->first());

        return [
            'question_ids' => $finalIds,
            'primary_exam' => $primaryExam ?: $allowedExams->first(),
        ];
    }

    private function parseKeywordGroups(string $query): array
    {
        if (trim($query) === '') {
            return [];
        }

        $rawGroups = preg_split('/[,;\r\n]+/', mb_strtolower($query)) ?: [];
        $groups = [];
        foreach ($rawGroups as $group) {
            $normalized = $this->normalizeSearchText($group);
            if ($normalized !== '') {
                $terms = array_values(array_filter(explode(' ', $normalized)));
                if ($terms) {
                    $groups[] = $terms;
                }
            }
        }

        return $groups;
    }

    private function questionMatchesKeywordGroups(Question $question, array $groups): bool
    {
        $parts = [
            (string) $question->id,
            strip_tags((string) $question->title),
        ];
        foreach ($question->options as $option) {
            $parts[] = strip_tags((string) $option->title);
        }
        $haystack = $this->normalizeSearchText(implode(' ', $parts));
        if ($haystack === '') {
            return false;
        }

        foreach ($groups as $terms) {
            $allTermsMatch = true;
            foreach ($terms as $term) {
                $escaped = preg_quote($term, '/');
                if (!preg_match('/(?:^| )' . $escaped . '(?: |$)/u', $haystack)) {
                    $allTermsMatch = false;
                    break;
                }
            }
            if ($allTermsMatch) {
                return true;
            }
        }

        return false;
    }

    private function customQuestionDedupKey(Question $question): string
    {
        // Title alone is not identity: different drag-and-drop questions
        // share generic titles. Options and answer data must match too,
        // so only true copies (Duplicate bank) collapse into one.
        $prompt = preg_replace('/\bchoose\s+(one|two|all)\s+answers?\b/i', ' ', strip_tags((string) $question->title));
        $normalized = $this->normalizeSearchText((string) $prompt);
        if ($normalized === '') {
            return 'id:' . $question->id;
        }
        $optionTitles = $question->options
            ->map(fn ($option) => $this->normalizeSearchText((string) $option->title))
            ->sort()
            ->implode('|');
        $answerData = $question->answer_data;
        $answerData = is_string($answerData) ? $answerData : json_encode($answerData);
        return 'prompt:' . md5($normalized . '::' . $optionTitles . '::' . $this->normalizeSearchText((string) $answerData));
    }

    private function normalizeSearchText(string $value): string
    {
        $value = mb_strtolower(strip_tags($value));
        $value = preg_replace('/[^a-z0-9]+/u', ' ', $value) ?? '';
        return trim(preg_replace('/\s+/u', ' ', $value) ?? '');
    }
}
