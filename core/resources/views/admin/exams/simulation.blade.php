@extends('admin.layouts.app')

@section('panel')
    <div class="row gy-4">
        <div class="col-xl-8">
            <div class="card h-100">
                <div class="card-header">
                    <h5 class="card-title mb-1">@lang('Simulation mode configuration')</h5>
                    <p class="text-muted small mb-0">@lang('These rules control which simulation options are available to users. Plan access still controls whether simulation mode can be opened.')</p>
                </div>
                <form action="{{ route('admin.exams.simulation.settings') }}" method="POST">
                    @csrf
                    <div class="card-body">
                        <div class="form-group">
                            <label class="fw-bold" for="simulationTimer">@lang('Simulation timer')</label>
                            <p class="text-muted small mb-2">@lang('The timer selected here is applied to every new simulation attempt.')</p>
                            <select class="form-control" id="simulationTimer" name="timer" required>
                                @foreach ($timerLabels as $value => $label)
                                    <option value="{{ $value }}" @selected(old('timer', $settings['timer']) === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div class="row">
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label class="fw-bold" for="questionMin">@lang('Minimum simulation range')</label>
                                    <div class="input-group">
                                        <input class="form-control" type="number" id="questionMin" name="question_min" min="1" max="100" value="{{ old('question_min', $settings['question_min']) }}" required>
                                        <span class="input-group-text">%</span>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label class="fw-bold" for="questionMax">@lang('Maximum simulation range')</label>
                                    <div class="input-group">
                                        <input class="form-control" type="number" id="questionMax" name="question_max" min="1" max="100" value="{{ old('question_max', $settings['question_max']) }}" required>
                                        <span class="input-group-text">%</span>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <p class="text-muted small mt-n2">@lang('A random value in this range is used for normal banks. The same range is used as the question-count range for the All Questions bank, capped by the available pool.')</p>

                        <div class="list-group mt-4">
                            <div class="list-group-item">
                                <div class="form--switch base justify-content-start flex-nowrap">
                                    <input class="form-check-input" type="checkbox" id="forceRandomQuestions" name="force_random_questions" value="1" @checked(old('force_random_questions', $settings['force_random_questions']))>
                                    <label class="form-check-label" for="forceRandomQuestions">@lang('Force random question order')</label>
                                </div>
                                <p class="text-muted small mb-0 mt-2">@lang('When enabled, users cannot switch simulation questions back to original order.')</p>
                            </div>
                            <div class="list-group-item">
                                <div class="form--switch base justify-content-start flex-nowrap">
                                    <input class="form-check-input" type="checkbox" id="allowRandomizeOptions" name="allow_randomize_options" value="1" @checked(old('allow_randomize_options', $settings['allow_randomize_options']))>
                                    <label class="form-check-label" for="allowRandomizeOptions">@lang('Allow user to change: randomize answer options')</label>
                                </div>
                                <p class="text-muted small mb-0 mt-2">@lang('Users can choose whether answer options are shuffled for a simulation attempt.')</p>
                                <div class="form--switch base justify-content-start flex-nowrap mt-3">
                                    <input class="form-check-input" type="checkbox" id="defaultRandomizeOptions" name="default_randomize_options" value="1" @checked(old('default_randomize_options', $settings['default_randomize_options']))>
                                    <label class="form-check-label" for="defaultRandomizeOptions">@lang('Randomize answer options by default')</label>
                                </div>
                                <p class="text-muted small mb-0 mt-2">@lang('Simulation attempts start with shuffled answer options. When users are not allowed to change it, this default is forced.')</p>
                            </div>
                            <div class="list-group-item">
                                <div class="form--switch base justify-content-start flex-nowrap">
                                    <input class="form-check-input" type="checkbox" id="allowLiveScore" name="allow_live_score" value="1" @checked(old('allow_live_score', $settings['allow_live_score']))>
                                    <label class="form-check-label" for="allowLiveScore">@lang('Allow user to change: live score and percentage')</label>
                                </div>
                                <p class="text-muted small mb-0 mt-2">@lang('Users can choose whether the running score is visible during simulation.')</p>
                                <div class="form--switch base justify-content-start flex-nowrap mt-3">
                                    <input class="form-check-input" type="checkbox" id="defaultLiveScore" name="default_live_score" value="1" @checked(old('default_live_score', $settings['default_live_score']))>
                                    <label class="form-check-label" for="defaultLiveScore">@lang('Show live score by default')</label>
                                </div>
                                <p class="text-muted small mb-0 mt-2">@lang('Simulation attempts start with the running score visible. When users are not allowed to change it, this default is forced.')</p>
                            </div>
                            <div class="list-group-item">
                                <div class="form--switch base justify-content-start flex-nowrap">
                                    <input class="form-check-input" type="checkbox" id="allowShowAnswer" name="allow_show_answer" value="1" @checked(old('allow_show_answer', $settings['allow_show_answer']))>
                                    <label class="form-check-label" for="allowShowAnswer">@lang('Allow user to change: show answer button')</label>
                                </div>
                                <p class="text-muted small mb-0 mt-2">@lang('Users can reveal answers only when this option is enabled and their plan includes explanations.')</p>
                                <div class="form--switch base justify-content-start flex-nowrap mt-3">
                                    <input class="form-check-input" type="checkbox" id="defaultShowAnswer" name="default_show_answer" value="1" @checked(old('default_show_answer', $settings['default_show_answer']))>
                                    <label class="form-check-label" for="defaultShowAnswer">@lang('Include Show Answer button by default')</label>
                                </div>
                                <p class="text-muted small mb-0 mt-2">@lang('Simulation attempts start with the Show Answer button included. When users are not allowed to change it, this default is forced.')</p>
                            </div>
                            <div class="list-group-item">
                                <div class="form--switch base justify-content-start flex-nowrap">
                                    <input class="form-check-input" type="checkbox" id="preventBack" name="prevent_back" value="1" @checked(old('prevent_back', $settings['prevent_back']))>
                                    <label class="form-check-label" for="preventBack">@lang('Prevent going back to previous questions')</label>
                                </div>
                                <p class="text-muted small mb-0 mt-2">@lang('In simulation, once a user moves to the next question they cannot return to previous questions. The Previous button is hidden and board bubbles are display only.')</p>
                            </div>
                        </div>
                    </div>
                    <div class="card-footer">
                        <button type="submit" class="btn btn--primary w-100 h-45">
                            <i class="las la-save"></i> @lang('Save simulation settings')
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <div class="col-xl-4">
            <div class="card h-100">
                <div class="card-header">
                    <h5 class="card-title mb-0">@lang('Current simulation rules')</h5>
                </div>
                <div class="card-body">
                    <ul class="list-group list-group-flush">
                        <li class="list-group-item px-0 d-flex justify-content-between gap-3">
                            <span>@lang('Timer')</span><strong>{{ $timerLabels[$settings['timer']] }}</strong>
                        </li>
                        <li class="list-group-item px-0 d-flex justify-content-between gap-3">
                            <span>@lang('Question range')</span><strong>{{ $settings['question_min'] }}%–{{ $settings['question_max'] }}%</strong>
                        </li>
                        <li class="list-group-item px-0 d-flex justify-content-between gap-3">
                            <span>@lang('Random order')</span><strong>{{ $settings['force_random_questions'] ? __('Forced') : __('User choice') }}</strong>
                        </li>
                        <li class="list-group-item px-0 d-flex justify-content-between gap-3">
                            <span>@lang('Random options')</span><strong>{{ $settings['default_randomize_options'] ? __('Default on') : __('Default off') }} · {{ $settings['allow_randomize_options'] ? __('User choice') : __('Locked') }}</strong>
                        </li>
                        <li class="list-group-item px-0 d-flex justify-content-between gap-3">
                            <span>@lang('Live score')</span><strong>{{ $settings['default_live_score'] ? __('Default on') : __('Default off') }} · {{ $settings['allow_live_score'] ? __('User choice') : __('Locked') }}</strong>
                        </li>
                        <li class="list-group-item px-0 d-flex justify-content-between gap-3">
                            <span>@lang('Going back')</span><strong>{{ $settings['prevent_back'] ? __('Not allowed') : __('Allowed') }}</strong>
                        </li>
                        <li class="list-group-item px-0 d-flex justify-content-between gap-3">
                            <span>@lang('Show Answer')</span><strong>{{ $settings['default_show_answer'] ? __('Default on') : __('Default off') }} · {{ $settings['allow_show_answer'] ? __('User choice') : __('Locked') }}</strong>
                        </li>
                    </ul>
                    <div class="alert alert--info mt-4 mb-0">
                        @lang('Changes apply to new simulation attempts. Existing attempts keep the rules saved when they started.')
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
