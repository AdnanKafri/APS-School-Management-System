@extends('admin.layouts.v2')
@section('page_title', __('student_grade_visibility.history_title'))
@section('page_subtitle', trim($student->first_name.' '.$student->last_name))
@section('style')<link rel="stylesheet" href="{{ asset('assets/admin/css/student-grade-restrictions.css') }}">@endsection
@section('content')
<section class="sgv v2-card p-3">
    <a href="{{ route('admin.student_grade_restrictions.index') }}" class="btn btn-outline-secondary mb-3">{{ __('student_grade_visibility.back') }}</a>
    <p>{{ __('student_grade_visibility.identifier') }}: <bdi>{{ $student->public_record_number ?: __('student_grade_visibility.missing') }}</bdi></p>
    @if(!$available)<p class="alert alert-danger" role="alert">{{ __('student_grade_visibility.unavailable') }}</p>@else
        <p>{{ __('student_grade_visibility.individual') }}: <strong>{{ __('student_grade_visibility.'.($state['restricted'] ? 'restricted' : 'unrestricted')) }}</strong></p>
        <table class="table sgv-table"><thead><tr><th scope="col">{{ __('student_grade_visibility.previous') }}</th><th scope="col">{{ __('student_grade_visibility.new') }}</th><th scope="col">{{ __('student_grade_visibility.actor') }}</th><th scope="col">{{ __('student_grade_visibility.date') }}</th><th scope="col">{{ __('student_grade_visibility.source') }}</th></tr></thead>
        <tbody>@forelse($events as $event)<tr>
            <td data-label="{{ __('student_grade_visibility.previous') }}">{{ __('student_grade_visibility.'.($event->previous_restricted ? 'restricted' : 'unrestricted')) }}</td>
            <td data-label="{{ __('student_grade_visibility.new') }}">{{ __('student_grade_visibility.'.($event->new_restricted ? 'restricted' : 'unrestricted')) }}</td>
            <td data-label="{{ __('student_grade_visibility.actor') }}">{{ $event->actor_name ?: __('student_grade_visibility.missing') }}</td>
            <td data-label="{{ __('student_grade_visibility.date') }}"><time dir="ltr">{{ \Carbon\Carbon::parse($event->created_at, config('app.timezone'))->setTimezone('Asia/Damascus')->format('Y/m/d H:i:s') }}</time></td>
            <td data-label="{{ __('student_grade_visibility.source') }}">{{ $event->source === 'admin.grade_visibility' ? __('student_grade_visibility.admin_source') : $event->source }}</td>
        </tr>@empty<tr><td colspan="5" class="text-center py-4">{{ __('student_grade_visibility.empty_history') }}</td></tr>@endforelse</tbody></table>
        {{ $events->links() }}
    @endif
</section>
@endsection
