<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Exam;
use App\Models\Lab;
use Illuminate\Http\Request;

class ManageLabController extends Controller
{
    public function index()
    {
        $pageTitle = 'Manage Labs';
        $labs = Lab::query()->orderBy('lab_number')->orderBy('id')->get();
        $labsExam = Exam::query()->where('exam_type', 'labs')->first();
        return view('admin.labs.index', compact('pageTitle', 'labs', 'labsExam'));
    }

    public function form($id = null)
    {
        $lab = $id ? Lab::findOrFail($id) : null;
        $pageTitle = $lab ? 'Edit Lab #' . $lab->lab_number : 'Add New Lab';
        $nextLabNumber = ((int) Lab::query()->max('lab_number')) + 1;
        return view('admin.labs.form', compact('pageTitle', 'lab', 'nextLabNumber'));
    }

    public function store(Request $request, $id = null)
    {
        $request->validate([
            'lab_number' => 'required|integer|min:1',
            'title' => 'required|string|max:255',
            'item_label' => 'nullable|string|max:255',
            'topology_file' => 'nullable|image|mimes:jpeg,jpg,png,webp|max:10240',
            'tasks_json' => 'nullable|string',
        ]);

        $lab = $id ? Lab::findOrFail($id) : new Lab();
        if (!$id) {
            $lab->id = 'lab-custom-' . time() . '-' . random_int(100, 999);
        }

        $lab->lab_number = (int) $request->lab_number;
        $lab->title = trim((string) $request->title);
        $lab->item_label = trim((string) ($request->item_label ?: 'Complete the tasks below'));

        $assetsDir = base_path('../lab_assets');
        if (!is_dir($assetsDir)) {
            @mkdir($assetsDir, 0755, true);
        }

        if ($request->hasFile('topology_file')) {
            $file = $request->file('topology_file');
            $filename = 'lab_topo_' . time() . '_' . preg_replace('/[^a-zA-Z0-9._-]/', '_', $file->getClientOriginalName());
            $file->move($assetsDir, $filename);
            $lab->topology_image = '/lab_assets/' . $filename;
        } elseif ($request->filled('topology_image')) {
            $lab->topology_image = trim((string) $request->topology_image);
        }

        $tasks = [];
        if ($request->filled('tasks_json')) {
            $decoded = json_decode((string) $request->tasks_json, true);
            if (is_array($decoded)) {
                $tasks = array_values($decoded);
            }
        } elseif ($request->has('tasks') && is_array($request->tasks)) {
            foreach ($request->tasks as $idx => $t) {
                $taskImages = array_values(array_filter(array_map('trim', explode("\n", (string) ($t['task_images_text'] ?? '')))));
                $solImages = array_values(array_filter(array_map('trim', explode("\n", (string) ($t['solution_images_text'] ?? '')))));

                if ($request->hasFile("tasks.$idx.task_image_upload")) {
                    $f = $request->file("tasks.$idx.task_image_upload");
                    $fn = 'lab_task_' . time() . '_' . $idx . '_' . preg_replace('/[^a-zA-Z0-9._-]/', '_', $f->getClientOriginalName());
                    $f->move($assetsDir, $fn);
                    $taskImages[] = '/lab_assets/' . $fn;
                }
                if ($request->hasFile("tasks.$idx.solution_image_upload")) {
                    $f = $request->file("tasks.$idx.solution_image_upload");
                    $fn = 'lab_sol_' . time() . '_' . $idx . '_' . preg_replace('/[^a-zA-Z0-9._-]/', '_', $f->getClientOriginalName());
                    $f->move($assetsDir, $fn);
                    $solImages[] = '/lab_assets/' . $fn;
                }

                $tasks[] = [
                    'id' => $t['id'] ?? ('lab-task-' . time() . '-' . $idx),
                    'label' => trim((string) ($t['label'] ?? ('Task ' . ($idx + 1)))),
                    'text' => (string) ($t['text'] ?? ''),
                    'taskText' => (string) ($t['text'] ?? ''),
                    'taskImage' => $taskImages[0] ?? '',
                    'taskImages' => $taskImages,
                    'commandText' => (string) ($t['commandText'] ?? ''),
                    'solutionImage' => $solImages[0] ?? '',
                    'solutionImages' => $solImages,
                ];
            }
        }

        $lab->tasks = $tasks;
        $lab->save();

        $this->syncLabExamCount();

        $notify[] = ['success', $id ? 'Lab updated successfully' : 'Lab created successfully'];
        return to_route('admin.exams.labs.index')->withNotify($notify);
    }

    public function delete($id)
    {
        $lab = Lab::findOrFail($id);
        $lab->delete();
        $this->syncLabExamCount();

        $notify[] = ['success', 'Lab deleted successfully'];
        return back()->withNotify($notify);
    }

    private function syncLabExamCount(): void
    {
        $count = Lab::query()->count();
        Exam::query()->where('exam_type', 'labs')->update(['question_quantity' => $count]);
    }
}
