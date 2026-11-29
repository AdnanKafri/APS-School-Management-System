@extends('admin.layouts.v2')
@section('page_title', __('global_grade_visibility.history'))
@section('style')
<link rel="stylesheet" href="{{ asset('assets/admin/css/student-grade-restrictions.css') }}">
<link rel="stylesheet" href="{{ asset('assets/admin/css/global-grade-visibility.css') }}">
@endsection
@section('content')
<section class="sgv ggv ggv-history v2-card">
    <a class="btn btn-outline-secondary mb-3" href="{{ route('admin.student_grade_restrictions.index') }}">{{ __('global_grade_visibility.back') }}</a>
    @if(!$available)<p class="ggv-notice" role="status">{{ __('global_grade_visibility.'.($inactive ? 'inactive' : 'unavailable')) }}</p>@else
    <table class="table sgv-table"><thead><tr>@foreach(['previous','new','actor','date','source','revision'] as $column)<th scope="col">{{ __('global_grade_visibility.'.$column) }}</th>@endforeach</tr></thead>
        <tbody>@forelse($events as $event)<tr>
            <td data-label="{{ __('global_grade_visibility.previous') }}">{{ __('global_grade_visibility.'.($event->previous_enabled === null ? 'initial' : ($event->previous_enabled ? 'on' : 'off'))) }}</td>
            <td data-label="{{ __('global_grade_visibility.new') }}">{{ __('global_grade_visibility.'.($event->new_enabled ? 'on' : 'off')) }}</td>
            <td data-label="{{ __('global_grade_visibility.actor') }}">{{ $actors->get($event->actor_id) ?: __('global_grade_visibility.unknown') }}</td>
            <td data-label="{{ __('global_grade_visibility.date') }}"><time dir="ltr">{{ \Carbon\Carbon::parse($event->created_at, config('app.timezone'))->setTimezone('Asia/Damascus')->format('Y/m/d H:i:s') }}</time></td>
            <td data-label="{{ __('global_grade_visibility.source') }}">{{ $event->source === 'admin.global_grade_visibility' ? __('global_grade_visibility.admin_source') : ($event->source === 'activation' ? __('global_grade_visibility.activation_source') : $event->source) }}</td>
            <td data-label="{{ __('global_grade_visibility.revision') }}"><bdi>{{ $event->new_revision }}</bdi></td>
        </tr>@empty<tr><td colspan="6">{{ __('global_grade_visibility.history_empty') }}</td></tr>@endforelse</tbody>
    </table>
    @if($next)<a class="btn btn-outline-secondary" rel="next" href="{{ route('admin.student_grade_global.history', ['before'=>$next]) }}">{{ __('global_grade_visibility.next') }}</a>@endif
    @endif
</section>
@endsection
