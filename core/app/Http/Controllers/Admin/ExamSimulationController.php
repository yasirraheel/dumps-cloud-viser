<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\ExamSimulationSettings;
use Illuminate\Http\Request;

class ExamSimulationController extends Controller
{
    public function index()
    {
        $pageTitle = 'Simulation Mode Settings';
        $settings = ExamSimulationSettings::current();
        $timerLabels = [
            'ccna_120' => __('120 minutes'),
            '90_mins' => __('90 minutes'),
            '60_mins' => __('60 minutes'),
            '30s_per_q' => __('30 seconds per question'),
            '60s_per_q' => __('60 seconds per question'),
            '90s_per_q' => __('90 seconds per question'),
        ];

        return view('admin.exams.simulation', compact('pageTitle', 'settings', 'timerLabels'));
    }

    public function updateSettings(Request $request)
    {
        $validated = $request->validate([
            'timer' => 'required|in:' . implode(',', ExamSimulationSettings::TIMER_OPTIONS),
            'question_min' => 'required|integer|min:1|max:100',
            'question_max' => 'required|integer|min:1|max:100',
        ]);

        if ((int) $validated['question_min'] > (int) $validated['question_max']) {
            return back()
                ->withErrors(['question_max' => 'The maximum question range must be greater than or equal to the minimum.'])
                ->withInput();
        }

        $settings = ExamSimulationSettings::normalize([
            'timer' => $validated['timer'],
            'question_min' => $validated['question_min'],
            'question_max' => $validated['question_max'],
            'force_random_questions' => $request->boolean('force_random_questions'),
            'allow_randomize_options' => $request->boolean('allow_randomize_options'),
            'allow_live_score' => $request->boolean('allow_live_score'),
            'allow_show_answer' => $request->boolean('allow_show_answer'),
            'default_randomize_options' => $request->boolean('default_randomize_options'),
            'default_live_score' => $request->boolean('default_live_score'),
            'default_show_answer' => $request->boolean('default_show_answer'),
            'prevent_back' => $request->boolean('prevent_back'),
        ]);

        $general = gs();
        $general->exam_simulation_settings = $settings;
        $general->save();

        $notify[] = ['success', 'Simulation mode settings updated successfully.'];
        return back()->withNotify($notify);
    }
}
