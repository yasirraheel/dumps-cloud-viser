@extends('admin.layouts.app')

@section('panel')
    @php
        $tasks = old('tasks') ?: (is_array($lab?->tasks) && count($lab->tasks) ? $lab->tasks : [
            ['id' => '', 'label' => 'Task 1', 'text' => '', 'taskImages' => [], 'commandText' => '', 'solutionImages' => []]
        ]);
    @endphp
    <div class="row">
        <div class="col-lg-12">
            <form action="{{ route('admin.exams.labs.store', $lab?->id) }}" method="POST" enctype="multipart/form-data">
                @csrf
                <div class="card b-radius--10 mb-4">
                    <div class="card-header">
                        <h5 class="card-title mb-0">@lang('Lab Details')</h5>
                    </div>
                    <div class="card-body">
                        <div class="row">
                            <div class="col-md-3 mb-3">
                                <label>@lang('Lab Number')</label>
                                <input type="number" name="lab_number" class="form-control" min="1"
                                    value="{{ old('lab_number', $lab?->lab_number ?? $nextLabNumber) }}" required>
                            </div>
                            <div class="col-md-5 mb-3">
                                <label>@lang('Lab Title')</label>
                                <input type="text" name="title" class="form-control"
                                    value="{{ old('title', $lab?->title) }}" required>
                            </div>
                            <div class="col-md-4 mb-3">
                                <label>@lang('Item Label / Subtitle')</label>
                                <input type="text" name="item_label" class="form-control"
                                    value="{{ old('item_label', $lab?->item_label ?? 'Complete the tasks below') }}">
                            </div>
                            <div class="col-md-6 mb-3">
                                <label>@lang('Topology Image Path')</label>
                                <input type="text" name="topology_image" class="form-control"
                                    value="{{ old('topology_image', $lab?->topology_image) }}" placeholder="/lab_assets/...">
                            </div>
                            <div class="col-md-6 mb-3">
                                <label>@lang('Upload New Topology Image (Optional)')</label>
                                <input type="file" name="topology_file" class="form-control" accept="image/*">
                            </div>
                        </div>
                    </div>
                </div>

                <div class="card b-radius--10 mb-4">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <h5 class="card-title mb-0">@lang('Tasks & Solutions')</h5>
                        <button type="button" class="btn btn-sm btn-outline--primary" id="addLabTaskBtn">
                            <i class="las la-plus"></i> @lang('Add Task')
                        </button>
                    </div>
                    <div class="card-body" id="labTasksContainer">
                        @foreach ($tasks as $idx => $t)
                            @php
                                $tImgs = $t['taskImages'] ?? (!empty($t['taskImage']) ? [$t['taskImage']] : []);
                                $sImgs = $t['solutionImages'] ?? (!empty($t['solutionImage']) ? [$t['solutionImage']] : []);
                                $tText = $t['taskText'] ?? ($t['text'] ?? '');
                            @endphp
                            <div class="border rounded p-3 mb-3 lab-task-item" data-task-index="{{ $idx }}">
                                <div class="d-flex justify-content-between align-items-center mb-2">
                                    <strong>@lang('Task') #{{ $idx + 1 }}</strong>
                                    <button type="button" class="btn btn-sm btn-outline--danger remove-task-btn">
                                        <i class="la la-trash"></i> @lang('Remove')
                                    </button>
                                </div>
                                <input type="hidden" name="tasks[{{ $idx }}][id]" value="{{ $t['id'] ?? '' }}">
                                <div class="row">
                                    <div class="col-md-4 mb-2">
                                        <label>@lang('Task Label')</label>
                                        <input type="text" name="tasks[{{ $idx }}][label]" class="form-control" value="{{ $t['label'] ?? ('Task ' . ($idx + 1)) }}">
                                    </div>
                                    <div class="col-md-8 mb-2">
                                        <label>@lang('Task Statement')</label>
                                        <textarea name="tasks[{{ $idx }}][text]" class="form-control" rows="2">{{ $tText }}</textarea>
                                    </div>
                                    <div class="col-md-6 mb-2">
                                        <label>@lang('Task Exhibit Image Paths (one per line)')</label>
                                        <textarea name="tasks[{{ $idx }}][task_images_text]" class="form-control" rows="2">{{ implode("\n", (array) $tImgs) }}</textarea>
                                        <input type="file" name="tasks[{{ $idx }}][task_image_upload]" class="form-control mt-1" accept="image/*">
                                    </div>
                                    <div class="col-md-6 mb-2">
                                        <label>@lang('Solution Exhibit Image Paths (one per line)')</label>
                                        <textarea name="tasks[{{ $idx }}][solution_images_text]" class="form-control" rows="2">{{ implode("\n", (array) $sImgs) }}</textarea>
                                        <input type="file" name="tasks[{{ $idx }}][solution_image_upload]" class="form-control mt-1" accept="image/*">
                                    </div>
                                    <div class="col-md-12">
                                        <label>@lang('Written CLI Solution Commands')</label>
                                        <textarea name="tasks[{{ $idx }}][commandText]" class="form-control" rows="4" style="font-family:monospace;">{{ $t['commandText'] ?? '' }}</textarea>
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>

                <button type="submit" class="btn btn--primary w-100 h-45">@lang('Save Lab')</button>
            </form>
        </div>
    </div>
@endsection

@push('breadcrumb-plugins')
    <a href="{{ route('admin.exams.labs.index') }}" class="btn btn-sm btn-outline--dark">
        <i class="la la-undo"></i> @lang('Back')
    </a>
@endpush

@push('script')
    <script>
        (function () {
            const container = document.getElementById('labTasksContainer');
            document.getElementById('addLabTaskBtn')?.addEventListener('click', function () {
                const idx = container.querySelectorAll('.lab-task-item').length;
                const div = document.createElement('div');
                div.className = 'border rounded p-3 mb-3 lab-task-item';
                div.innerHTML = `
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <strong>Task #${idx + 1}</strong>
                        <button type="button" class="btn btn-sm btn-outline--danger remove-task-btn"><i class="la la-trash"></i> Remove</button>
                    </div>
                    <div class="row">
                        <div class="col-md-4 mb-2"><label>Task Label</label><input type="text" name="tasks[${idx}][label]" class="form-control" value="Task ${idx + 1}"></div>
                        <div class="col-md-8 mb-2"><label>Task Statement</label><textarea name="tasks[${idx}][text]" class="form-control" rows="2"></textarea></div>
                        <div class="col-md-6 mb-2"><label>Task Exhibit Image Paths (one per line)</label><textarea name="tasks[${idx}][task_images_text]" class="form-control" rows="2"></textarea><input type="file" name="tasks[${idx}][task_image_upload]" class="form-control mt-1" accept="image/*"></div>
                        <div class="col-md-6 mb-2"><label>Solution Exhibit Image Paths (one per line)</label><textarea name="tasks[${idx}][solution_images_text]" class="form-control" rows="2"></textarea><input type="file" name="tasks[${idx}][solution_image_upload]" class="form-control mt-1" accept="image/*"></div>
                        <div class="col-md-12"><label>Written CLI Solution Commands</label><textarea name="tasks[${idx}][commandText]" class="form-control" rows="4" style="font-family:monospace;"></textarea></div>
                    </div>`;
                container.appendChild(div);
            });
            container?.addEventListener('click', function (e) {
                const btn = e.target.closest('.remove-task-btn');
                if (btn && container.querySelectorAll('.lab-task-item').length > 1) {
                    btn.closest('.lab-task-item').remove();
                }
            });
        })();
    </script>
@endpush
