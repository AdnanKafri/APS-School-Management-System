@extends('admin.layouts.v2')
@section('page_title', __('student_grade_visibility.title'))
@section('style')
<link rel="stylesheet" href="{{ asset('assets/admin/css/student-grade-restrictions.css') }}">
<link rel="stylesheet" href="{{ asset('assets/admin/css/global-grade-visibility.css') }}">
@endsection
@section('content')
<div class="sgv" id="sgv-page" data-update-url="{{ route('admin.student_grade_restrictions.update') }}" data-sections-url="{{ route('admin.student_grade_restrictions.sections') }}">
    @include('admin.student_grade_restrictions.global_control')
    @if(session('grade_visibility_success'))<div class="alert alert-success" role="status">{{ session('grade_visibility_success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger" role="alert"><ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
    @if(!$activeYear)<div class="alert alert-danger" role="alert">{{ __('student_grade_visibility.year_unavailable') }}</div>@elseif(!$available)<div class="alert alert-danger" role="alert">{{ __('student_grade_visibility.unavailable') }}</div>@endif
    <div id="sgv-feedback" class="alert alert-danger" role="alert" hidden></div>
    <noscript><p class="alert alert-warning">{{ __('student_grade_visibility.javascript') }}</p></noscript>
    <section class="v2-card sgv-search-card">
        <form method="get" action="{{ route('admin.student_grade_restrictions.index') }}" role="search">
            <div class="sgv-filters">
            <div><label for="sgv-search">{{ __('student_grade_visibility.search_label') }}</label><input id="sgv-search" name="search" type="search" maxlength="120" class="form-control" value="{{ $filters['search'] ?? '' }}" placeholder="{{ __('student_grade_visibility.search') }}"></div>
            <div><label for="sgv-class">{{ __('student_grade_visibility.class') }}</label><select id="sgv-class" class="form-control" name="class_id"><option value="">{{ __('student_grade_visibility.all_classes') }}</option>@foreach($classes as $class)<option value="{{ $class->id }}" {{ (string)($filters['class_id'] ?? '') === (string)$class->id ? 'selected' : '' }}>{{ $class->name }}</option>@endforeach</select></div>
            <div><label for="sgv-section">{{ __('student_grade_visibility.section') }}</label><select id="sgv-section" class="form-control" name="room_id" {{ empty($filters['class_id']) || $sections->isEmpty() ? 'disabled' : '' }}><option value="">{{ __('student_grade_visibility.all_sections') }}</option>@foreach($sections as $section)<option value="{{ $section->id }}" {{ (string)($filters['room_id'] ?? '') === (string)$section->id ? 'selected' : '' }}>{{ $section->name }}</option>@endforeach</select><small class="text-muted" id="sgv-section-help" role="status">{{ empty($filters['class_id']) ? __('student_grade_visibility.choose_class') : ($sections->isEmpty() ? __('student_grade_visibility.no_sections') : '') }}</small></div>
            </div>
            <div class="sgv-filter-footer">
                <div class="sgv-filter-actions"><button class="btn btn-primary" type="submit">{{ __('student_grade_visibility.filter') }}</button><a class="btn btn-outline-secondary" href="{{ route('admin.student_grade_restrictions.index') }}">{{ __('student_grade_visibility.reset') }}</a></div>
                <div class="sgv-page-size"><label for="sgv-per-page">{{ __('student_grade_visibility.per_page') }}</label><select id="sgv-per-page" name="per_page" class="form-control">@foreach([25,50,100,200] as $size)<option value="{{ $size }}" {{ (int)($filters['per_page'] ?? 25) === $size ? 'selected' : '' }}>{{ $size }}</option>@endforeach</select></div>
            </div>
        </form>
    </section>
    <section class="v2-card sgv-results-card">
        <div class="sgv-toolbar">
            <label class="sgv-check"><input type="checkbox" id="sgv-select-visible" {{ !$available || $students->isEmpty() ? 'disabled' : '' }}> {{ __('student_grade_visibility.select_visible') }}</label>
            <span id="sgv-selected" role="status" aria-live="polite">{{ __('student_grade_visibility.selected', ['count'=>0]) }}</span>
            <button type="button" class="btn btn-danger sgv-bulk" data-restricted="1" disabled>{{ __('student_grade_visibility.block') }}</button>
            <button type="button" class="btn btn-outline-success sgv-bulk" data-restricted="0" disabled>{{ __('student_grade_visibility.unblock') }}</button>
        </div>
        <div class="sgv-list-meta"><span>{{ __('student_grade_visibility.total', ['count'=>$students->total()]) }}</span><span>{{ __('student_grade_visibility.active_year') }}: <bdi>{{ optional($activeYear)->name ?: __('student_grade_visibility.no_year') }}</bdi></span></div>
        <table class="table sgv-table">
            <thead><tr><th scope="col"><span class="sr-only">{{ __('student_grade_visibility.select_visible') }}</span></th><th scope="col">{{ __('student_grade_visibility.student') }}</th><th scope="col">{{ __('student_grade_visibility.placement') }}</th><th scope="col">{{ __('student_grade_visibility.individual') }}</th><th scope="col">{{ __('student_grade_visibility.actions') }}</th></tr></thead>
            <tbody>@forelse($students as $student)
                @php
                    $state = $available ? $states[$student->id] : null;
                    $name = trim($student->first_name.' '.$student->last_name);
                    $contexts = $enrollments->get($student->id, collect());
                @endphp
                <tr>
                    <td><label class="sgv-check"><input type="checkbox" class="sgv-student" value="{{ $student->id }}" data-revision="{{ $state['revision'] ?? '' }}" data-name="{{ $name }}" aria-label="{{ __('student_grade_visibility.select_student', ['name'=>$name]) }}" {{ !$available ? 'disabled' : '' }}></label></td>
                    <td data-label="{{ __('student_grade_visibility.student') }}"><strong>{{ $name }}</strong><small class="d-block text-muted">{{ __('student_grade_visibility.identifier') }}: <bdi>{{ $student->public_record_number ?: __('student_grade_visibility.missing') }}</bdi></small></td>
                    <td data-label="{{ __('student_grade_visibility.placement') }}">@forelse($contexts as $context)<span class="d-block">{{ $context->class_name }} / {{ $context->room_name }}</span>@empty<span class="text-warning">{{ __('student_grade_visibility.context_unavailable') }}</span>@endforelse @if($contexts->count() > 1)<small class="text-warning">{{ __('student_grade_visibility.multiple_enrollments') }}</small>@endif</td>
                    <td data-label="{{ __('student_grade_visibility.individual') }}">@if($available)<span class="sgv-state {{ $state['restricted'] ? 'sgv-state-blocked' : 'sgv-state-open' }}">{{ __('student_grade_visibility.'.($state['restricted'] ? 'restricted' : 'unrestricted')) }}</span>@if($state['updated_at'])<small class="sgv-modified">{{ $actors->get($state['updated_by']) ?: __('student_grade_visibility.missing') }} <time dir="ltr">{{ \Carbon\Carbon::parse($state['updated_at'], config('app.timezone'))->setTimezone('Asia/Damascus')->format('Y/m/d H:i') }}</time></small>@endif @else{{ __('student_grade_visibility.missing') }}@endif</td>
                    <td><div class="sgv-row-actions">@if($available)<button type="button" class="btn btn-sm {{ $state['restricted'] ? 'btn-outline-success' : 'btn-outline-danger' }} sgv-individual" data-student="{{ $student->id }}" data-restricted="{{ $state['restricted'] ? '0' : '1' }}">{{ __('student_grade_visibility.'.($state['restricted'] ? 'unblock' : 'block')) }}</button>@endif<a class="sgv-history" href="{{ route('admin.student_grade_restrictions.history', $student->id) }}" aria-label="{{ __('student_grade_visibility.history_for', ['name'=>$name]) }}">{{ __('student_grade_visibility.history_short') }}</a></div></td>
                </tr>
            @empty<tr><td colspan="5" class="text-center py-4">{{ __('student_grade_visibility.empty') }}</td></tr>@endforelse</tbody>
        </table>
        {{ $students->links() }}
    </section>
    <div class="modal fade" id="sgv-confirm-modal" tabindex="-1" role="dialog" aria-modal="true" aria-labelledby="sgv-confirm-title" data-backdrop="static" data-keyboard="false">
        <div class="modal-dialog modal-dialog-centered"><form id="sgv-change-form" class="modal-content">@csrf
            <div class="modal-header"><h5 class="modal-title" id="sgv-confirm-title">{{ __('student_grade_visibility.confirm_title') }}</h5></div>
            <div class="modal-body"><p class="sgv-confirm-summary"><strong id="sgv-action-label"></strong><span id="sgv-confirm-count"></span></p><p class="text-muted small mb-0">{{ __('student_grade_visibility.confirm_hint') }}</p><div id="sgv-change-error" class="alert alert-danger mt-3" role="alert" hidden></div></div>
            <div class="modal-footer"><button type="button" id="sgv-cancel" class="btn btn-secondary">{{ __('student_grade_visibility.cancel') }}</button><button type="submit" id="sgv-confirm" class="btn btn-primary">{{ __('student_grade_visibility.confirm') }}</button></div>
        </form></div>
    </div>
    @php
        $labels = \Illuminate\Support\Arr::only(__('student_grade_visibility'), ['selected','block','unblock','invalid_batch','invalid_operation','confirm','cancel','saving','retry','uncertain','refresh','conflict','validation','unavailable','forbidden','session_expired','loading','all_sections','choose_class','no_sections','section_error']);
    @endphp
    <script type="application/json" id="sgv-labels">@json($labels)</script>
</div>
@endsection
@section('js')
<script src="{{ asset('assets/admin/js/student-grade-restrictions.js') }}" defer></script>
<script src="{{ asset('assets/admin/js/global-grade-visibility.js') }}" defer></script>
@endsection
