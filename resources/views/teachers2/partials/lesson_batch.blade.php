@php
    $mode = $lessonBatchOptions['rooms']->count() > 1 && in_array(old('bulk_mode'), ['selected', 'all'], true) ? old('bulk_mode') : 'current';
    $chosen = (array) old('bulk_rooms', [$room->id]);
    $operation = old('bulk_operation_id');
    $warning = session('lesson_batch_warning');
@endphp
<section class="lesson-batch" data-lesson-batch dir="rtl"
     data-total="{{ $lessonBatchOptions['rooms']->count() }}"
     data-count-format="{{ __('lesson_batch.count', ['count' => '{count}']) }}"
     data-empty="{{ __('lesson_batch.empty') }}"
     @if (old('bulk_operation_id') || $warning) data-reopen @endif>
    <input type="hidden" name="bulk_operation_id" value="{{ is_string($operation) && \Illuminate\Support\Str::isUuid($operation) && !$errors->has('bulk_operation_id') ? $operation : \Illuminate\Support\Str::uuid() }}">
    <input type="hidden" name="bulk_year" value="{{ $lessonBatchOptions['year'] }}">
    <input type="hidden" name="bulk_term" value="{{ $lessonBatchOptions['term'] }}">
    <input type="hidden" name="bulk_eligible" value="{{ $lessonBatchOptions['rooms']->keys()->implode(',') }}">
    <fieldset class="lesson-batch__modes">
        <legend>{{ __('lesson_batch.destinations') }}</legend>
        <label><input type="radio" name="bulk_mode" value="current" {{ $mode === 'current' ? 'checked' : '' }}> <span>{{ __('lesson_batch.current') }} <small>({{ $room->name }})</small></span></label>
        @if ($lessonBatchOptions['rooms']->count() > 1)
            <label><input type="radio" name="bulk_mode" value="selected" {{ $mode === 'selected' ? 'checked' : '' }} aria-controls="lesson-batch-rooms"> <span>{{ __('lesson_batch.selected') }}</span></label>
            <label><input type="radio" name="bulk_mode" value="all" {{ $mode === 'all' ? 'checked' : '' }}> <span>{{ __('lesson_batch.all') }}</span></label>
        @endif
    </fieldset>
    <fieldset class="lesson-batch__rooms" id="lesson-batch-rooms" aria-label="{{ __('lesson_batch.selected') }}" @if ($mode !== 'selected') hidden disabled @endif>
        @foreach ($lessonBatchOptions['rooms'] as $destination)
            <label>
                <input type="checkbox" name="bulk_rooms[]" value="{{ $destination->id }}" {{ in_array($destination->id, $chosen) ? 'checked' : '' }}>
                <span>{{ $destination->name }} @if ((int) $destination->id === (int) $room->id)<small>({{ __('lesson_batch.current_badge') }})</small>@endif</span>
            </label>
        @endforeach
    </fieldset>
    <p class="lesson-batch__count" data-batch-count role="status" @if ($mode === 'current') hidden @endif></p>
    @if (old('bulk_operation_id') && $errors->any())
        <section class="lesson-batch__notice" role="alert">
            <ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </section>
    @endif
    @if ($warning)
        <section class="lesson-batch__notice" data-batch-warning role="alert">
            <p>{{ __('lesson_batch.warning') }}</p>
            <ul>@foreach ($warning['matches'] as $match)<li>{{ $match }}</li>@endforeach</ul>
            <button type="button" class="lc-cancel" data-batch-review>{{ __('lesson_batch.review') }}</button>
        </section>
    @endif
</section>
