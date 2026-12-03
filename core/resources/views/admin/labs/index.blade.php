@extends('admin.layouts.app')

@section('panel')
    <div class="row">
        <div class="col-lg-12">
            <div class="card b-radius--10">
                <div class="card-body p-0">
                    <div class="table-responsive--md table-responsive">
                        <table class="table table--light style--two">
                            <thead>
                                <tr>
                                    <th>@lang('Lab #')</th>
                                    <th>@lang('Title')</th>
                                    <th>@lang('Topology')</th>
                                    <th>@lang('Tasks')</th>
                                    <th>@lang('Action')</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($labs as $lab)
                                    @php $tasks = is_array($lab->tasks) ? $lab->tasks : []; @endphp
                                    <tr>
                                        <td><span class="fw-bold">#{{ $lab->lab_number }}</span></td>
                                        <td>
                                            <span class="fw-bold d-block">{{ __($lab->title) }}</span>
                                            <small class="text-muted">{{ __($lab->item_label) }}</small>
                                        </td>
                                        <td>
                                            @if ($lab->topology_image)
                                                <img src="{{ $lab->topology_image }}" alt="Topology" style="height:44px;border-radius:6px;object-fit:cover;">
                                            @else
                                                <span class="badge badge--warning">@lang('None')</span>
                                            @endif
                                        </td>
                                        <td><span class="badge badge--primary">{{ count($tasks) }}</span></td>
                                        <td>
                                            <div class="button--group">
                                                <a href="{{ route('admin.exams.labs.edit', $lab->id) }}" class="btn btn-sm btn-outline--primary">
                                                    <i class="la la-pencil"></i> @lang('Edit')
                                                </a>
                                                <button type="button" class="btn btn-sm btn-outline--danger confirmationBtn"
                                                    data-question="@lang('Are you sure to delete this lab?')"
                                                    data-action="{{ route('admin.exams.labs.delete', $lab->id) }}">
                                                    <i class="la la-trash"></i> @lang('Delete')
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td class="text-muted text-center" colspan="100%">{{ __($emptyMessage ?? 'No labs found') }}</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <x-confirmation-modal />
@endsection

@push('breadcrumb-plugins')
    @if ($labsExam)
        <a href="{{ route('admin.exams.add', $labsExam->id) }}" class="btn btn-sm btn-outline--info">
            <i class="las la-cog"></i> @lang('Lab Exam Settings')
        </a>
    @endif
    <a href="{{ route('admin.exams.labs.create') }}" class="btn btn-sm btn-outline--primary">
        <i class="las la-plus"></i> @lang('Add New Lab')
    </a>
@endpush
