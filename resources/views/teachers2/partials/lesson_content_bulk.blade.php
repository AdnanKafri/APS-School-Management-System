<details id="lc-bulk-files" dir="rtl"
         data-transfer="{{ route('teacher.lesson_content.bulk.transfer', $lecture_id->id) }}"
         data-release="{{ route('teacher.lesson_content.bulk.release', $lecture_id->id) }}"
         data-invalid-type="{{ __('lesson_content.invalid_type') }}"
         data-formats="{{ implode(',',array_keys(app(\App\Services\LessonContentFileTypes::class)->formats())) }}"
         data-options="{{ route('teacher.lesson_content.bulk.options', $lecture_id->id) }}"
         data-review="{{ route('teacher.lesson_content.bulk.review', $lecture_id->id) }}"
         data-publish="{{ route('teacher.lesson_content.bulk.publish', $lecture_id->id) }}"
         data-status="{{ route('teacher.lesson_content.bulk.status', [$lecture_id->id, '00000000-0000-0000-0000-000000000000']) }}"
         data-copy="{{ json_encode(__('lesson_content_bulk'), JSON_UNESCAPED_UNICODE) }}">
    <summary>{{ __('lesson_content_bulk.destinations') }}</summary>
    <fieldset data-lcb-modes>
        <legend class="sr-only">{{ __('lesson_content_bulk.destinations') }}</legend>
        <label><input type="radio" name="lc_bulk_mode" value="current" checked> {{ __('lesson_content_bulk.current') }}</label>
        <label><input type="radio" name="lc_bulk_mode" value="selected" disabled> {{ __('lesson_content_bulk.selected') }}</label>
        <label><input type="radio" name="lc_bulk_mode" value="all" disabled> {{ __('lesson_content_bulk.all') }}</label>
    </fieldset>
    <section data-lcb-selection hidden>
        <fieldset data-lcb-rooms aria-label="{{ __('lesson_content_bulk.destinations') }}"></fieldset>
        <section data-lcb-targets aria-label="{{ __('lesson_content_bulk.target') }}" tabindex="0"></section>
        <button type="button" class="lc-bulk-button" data-lcb-review>{{ __('lesson_content_bulk.review') }}</button>
    </section>
    <section data-lcb-reviewed hidden tabindex="-1">
        <h3>{{ __('lesson_content_bulk.review') }}</h3>
        <p data-lcb-summary></p>
        <ul data-lcb-result tabindex="0" aria-label="{{ __('lesson_content_bulk.destinations') }}"></ul>
        <button type="button" class="lc-bulk-button" data-lcb-confirm>{{ __('lesson_content_bulk.confirm') }}</button>
    </section>
    <p data-lcb-message role="status" aria-live="polite"></p>
    <button type="button" class="lc-bulk-button lc-bulk-secondary" data-lcb-status hidden>{{ __('lesson_content_bulk.status') }}</button>
    <button type="button" class="lc-bulk-button lc-bulk-secondary" data-lcb-reload hidden>{{ __('lesson_content_bulk.reload') }}</button>
    <button type="button" class="lc-bulk-button lc-bulk-secondary" data-lcb-restart hidden>{{ __('lesson_content_bulk.restart') }}</button>
</details>
