<?php

namespace App\Http\Controllers\Admin;

use App\Constants\Status;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\ExamWatermarkSettings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ExamSecurityController extends Controller
{
    public const VIOLATION_EVENTS = [
        'screen_capture',
        'contextmenu',
        'copy',
        'cut',
        'paste',
        'print_attempt',
    ];

    public const AUDIT_EVENTS = [
        'shortcut_attempt',
        'devtools_suspected',
    ];

    public const IGNORED_EVENTS = [
        'visibility_hidden',
        'window_blur',
        'fullscreen_exit',
        'dragstart',
    ];

    public function index(Request $request)
    {
        $pageTitle = 'Exam Security Monitor';
        $settings = gs();
        $watermarkSettings = ExamWatermarkSettings::current();
        $events = DB::table('exam_security_events as security_events')
            ->leftJoin('users', 'users.id', '=', 'security_events.user_id')
            ->leftJoin('attend_exams', 'attend_exams.id', '=', 'security_events.attend_exam_id')
            ->leftJoin('exams', 'exams.id', '=', 'attend_exams.exam_id')
            ->select([
                'security_events.*',
                'users.username',
                'users.firstname',
                'users.lastname',
                'users.email',
                'users.status as user_status',
                'exams.title as exam_title',
            ])
            ->whereIn('security_events.event', array_merge(self::VIOLATION_EVENTS, self::AUDIT_EVENTS))
            ->when($request->filled('search'), function ($query) use ($request) {
                $search = '%' . trim($request->input('search')) . '%';
                $query->where(function ($nested) use ($search) {
                    $nested->where('users.username', 'like', $search)
                        ->orWhere('users.email', 'like', $search)
                        ->orWhere('users.firstname', 'like', $search)
                        ->orWhere('users.lastname', 'like', $search);
                });
            })
            ->when($request->filled('event') && in_array($request->input('event'), array_merge(self::VIOLATION_EVENTS, self::AUDIT_EVENTS, self::IGNORED_EVENTS), true), function ($query) use ($request) {
                $query->where('security_events.event', $request->input('event'));
            })
            ->orderByDesc('security_events.id')
            ->paginate(getPaginate())
            ->withQueryString();

        $userIds = $events->getCollection()->pluck('user_id')->filter()->unique()->values();
        $violationCounts = $userIds->isEmpty()
            ? collect()
            : DB::table('exam_security_events as counted_events')
                ->leftJoin('users as counted_users', 'counted_users.id', '=', 'counted_events.user_id')
                ->whereIn('counted_events.user_id', $userIds)
                ->whereIn('counted_events.event', self::VIOLATION_EVENTS)
                ->where(function ($query) {
                    $query->whereNull('counted_users.exam_security_violation_reset_at')
                        ->orWhereColumn('counted_events.created_at', '>', 'counted_users.exam_security_violation_reset_at');
                })
                ->select('counted_events.user_id', DB::raw('COUNT(*) as total'))
                ->groupBy('counted_events.user_id')
                ->pluck('total', 'counted_events.user_id');

        $events->getCollection()->transform(function ($event) use ($violationCounts) {
            $event->violation_count = (int) ($violationCounts[$event->user_id] ?? 0);
            return $event;
        });

        $totalViolations = DB::table('exam_security_events as current_events')
            ->leftJoin('users as current_users', 'current_users.id', '=', 'current_events.user_id')
            ->whereIn('current_events.event', self::VIOLATION_EVENTS)
            ->where(function ($query) {
                $query->whereNull('current_users.exam_security_violation_reset_at')
                    ->orWhereColumn('current_events.created_at', '>', 'current_users.exam_security_violation_reset_at');
            })
            ->count();
        $affectedUsers = DB::table('exam_security_events as current_events')
            ->leftJoin('users as current_users', 'current_users.id', '=', 'current_events.user_id')
            ->whereIn('current_events.event', self::VIOLATION_EVENTS)
            ->where(function ($query) {
                $query->whereNull('current_users.exam_security_violation_reset_at')
                    ->orWhereColumn('current_events.created_at', '>', 'current_users.exam_security_violation_reset_at');
            })
            ->distinct('current_events.user_id')
            ->count('current_events.user_id');
        $suspendedUsers = User::where('status', Status::USER_BAN)
            ->where('ban_reason', 'like', 'Automated exam security suspension%')
            ->count();

        $eventOptions = array_merge(self::VIOLATION_EVENTS, self::AUDIT_EVENTS);

        return view('admin.exams.security', compact(
            'pageTitle',
            'settings',
            'events',
            'totalViolations',
            'affectedUsers',
            'suspendedUsers',
            'eventOptions',
            'watermarkSettings'
        ));
    }

    public function updateSettings(Request $request)
    {
        $request->validate([
            'exam_security_violation_limit' => 'required|integer|min:2|max:100',
            'watermark_line_1' => 'nullable|string|max:180',
            'watermark_line_2' => 'nullable|string|max:180',
            'watermark_line_3' => 'nullable|string|max:180',
            'watermark_opacity' => 'required|integer|min:5|max:40',
            'watermark_density' => 'required|integer|min:1|max:8',
        ]);

        $settings = gs();
        $settings->exam_security_enabled = $request->boolean('exam_security_enabled');
        $settings->exam_security_violation_limit = (int) $request->input('exam_security_violation_limit');
        $settings->exam_watermark_settings = ExamWatermarkSettings::normalize([
            'enabled' => $request->boolean('watermark_enabled'),
            'lines' => [
                $request->input('watermark_line_1'),
                $request->input('watermark_line_2'),
                $request->input('watermark_line_3'),
            ],
            'opacity' => (int) $request->input('watermark_opacity'),
            'density' => (int) $request->input('watermark_density'),
        ]);
        $settings->save();

        $notify[] = ['success', 'Exam security settings updated successfully.'];
        return back()->withNotify($notify);
    }
}
