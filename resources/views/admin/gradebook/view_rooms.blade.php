@extends('admin.gradebook.layout')
@section('page_title', __('gradebook_ui.sections'))
@section('page_subtitle', __('gradebook_ui.by_subject'))
@section('breadcrumbs')
    @include('admin.gradebook.partials.breadcrumbs', ['items'=>[['label'=>__('gradebook_ui.review'), 'url'=>route('admin.gradebook.view_options')], ['label'=>__('gradebook_ui.classes'), 'url'=>route('admin.gradebook.view_classes_subject')], ['label'=>__('gradebook_ui.sections')]]])
@endsection
@section('gradebook-content')
    <div class="mb-3">
        <a class="btn btn-primary" href="{{ route('admin.gradebook.class_reports.show', $classId) }}">{{ __('gradebook_report.title') }}</a>
    </div>
    @include('admin.gradebook.partials.rooms', ['destinationRoute'=>'admin.gradebook.view_subjects', 'destinationLabel'=>__('gradebook_ui.subjects')])
@endsection
