@forelse ($exams as $exam)
    @php
        $activePlan = auth()->user()?->plan;
        $allowedQuestions = $activePlan?->questionLimitForExam($exam);
        $canAccessExam = $activePlan
            && (!auth()->user()->expired_date || auth()->user()->expired_date >= now()->format('Y-m-d'))
            && $activePlan->allowsExam($exam)
            && $allowedQuestions > 0;
        $examUrl = $canAccessExam ? route('user.exam.start', $exam->slug) : route('pricing') . '#pricing-plans';
    @endphp
    <div class="col-md-6 col-xl-3">
        <div class="exam-view wow fadeInDown" data-wow-delay="0.3s">
            <div class="exam-view-thumb">
                <img src="{{ getImage(getFilePath('exam') . '/' . $exam->image, getFileSize('exam')) }}" alt="{{ __($exam->title) }}">
            </div>
            <div class="exam-view-body">
                <div class="exam-view-duration mb-3">
                    <span class="value">{{ ($exam->isAggregate() || $exam->isLabs()) ? $exam->activeQuestionCount() : $exam->active_questions_count }} @lang($exam->isLabs() ? 'Labs' : 'Questions')</span>
                    <span aria-hidden="true">·</span>
                    <span class="value">{{ getAmount($exam->pass_percentage) }}% @lang('Pass Mark')</span>
                </div>
                <h5 class="exam-view-title">
                    <a href="{{ $examUrl }}" title="{{ __($exam->title) }}">{{ __($exam->title) }}</a>
                </h5>
                <div class="flex-between">
                    <span class="exam-view-category">{{ __($exam?->category?->name ?? '') }}</span>
                    @if ($exam->start_at < now())
                        <a href="{{ $examUrl }}" class="btn btn--base btn--md exam-start-link {{ $canAccessExam ? '' : 'is-locked' }}" @if (!$canAccessExam) title="@lang('This exam is locked for your current plan')" @endif>
                            @if (!$canAccessExam)
                                <i class="las la-lock" aria-hidden="true"></i>
                            @endif
                            <span>
                                @if ($canAccessExam)
                                    @lang('Start Now')
                                @else
                                    @auth
                                        @lang('Upgrade Plan')
                                    @else
                                        @lang('View Plans')
                                    @endauth
                                @endif
                            </span>
                            @if ($canAccessExam)
                            <span class="icon ms-2">
                                <svg class="transform transition-transform duration-300 group-hover:translate-x-[10px]"
                                     xmlns="http://www.w3.org/2000/svg" width="22" height="16" viewBox="0 0 26 16"
                                     fill="none">
                                    <path
                                          d="M25.1922 8.6582C25.5908 8.2759 25.604 7.64287 25.2217 7.2443L18.9917 0.749164C18.6093 0.35059 17.9763 0.337402 17.5777 0.719708C17.1792 1.10201 17.166 1.73504 17.5483 2.13361L23.0861 7.90707L17.3126 13.4449C16.9141 13.8272 16.9009 14.4602 17.2832 14.8588C17.6655 15.2573 18.2985 15.2705 18.6971 14.8882L25.1922 8.6582ZM0.479171 8.43631L24.4792 8.93631L24.5208 6.93674L0.520829 6.43674L0.479171 8.43631Z"
                                          fill="currentColor"></path>
                                </svg>
                            </span>
                            @endif
                        </a>
                    @endif
                </div>
            </div>
        </div>
    </div>
@empty
    <div class="col-lg-4">
        <div class="empty__data">
            <div class="empty__data__inner">
                <svg xmlns="http://www.w3.org/2000/svg" width="52" height="52" viewBox="0 0 24 24" fill="none"
                     class="injected-svg"
                     data-src="https://cdn.hugeicons.com/icons/file-not-found-stroke-standard.svg?v=1.0.1"
                     xmlns:xlink="http://www.w3.org/1999/xlink" role="img" color="currentColor">
                    <path d="M15 15C13.8954 15 13 15.8954 13 17V22" stroke="currentColor" stroke-width="1.5"
                          stroke-linejoin="round"></path>
                    <path d="M2 2L22 22" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"
                          stroke-linejoin="round"></path>
                    <path
                          d="M6.02496 2H17.9969C19.1014 2 19.9969 2.89543 19.9969 4V15.0145L19.5052 15.5052M4.02496 3.99688L4 19.9984C3.99828 21.1042 4.89421 22.0015 6 22.0015H12.9955L17.5031 17.5031"
                          stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"></path>
                </svg>
                <h4>@lang('No Exam Found')</h4>
            </div>
        </div>
    </div>
@endforelse
