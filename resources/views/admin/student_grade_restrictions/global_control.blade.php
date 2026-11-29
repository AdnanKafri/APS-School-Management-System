<section class="v2-card ggv" id="ggv-control" aria-labelledby="ggv-title" data-status-url="{{ route('admin.student_grade_global.status') }}" data-update-url="{{ route('admin.student_grade_global.update') }}">
    <div class="ggv-heading">
        <div><h2 id="ggv-title">{{ __('global_grade_visibility.title') }}</h2><p>{{ __('global_grade_visibility.scope') }}</p></div>
        <button type="button" id="ggv-switch" class="btn btn-outline-primary" role="switch" aria-checked="{{ $globalStatus['stored'] && $globalStatus['stored']['enabled'] ? 'true' : 'false' }}" aria-describedby="ggv-mode ggv-emergency" {{ !$globalStatus['mutable'] ? 'disabled' : '' }}>{{ __('global_grade_visibility.switch') }}: <span id="ggv-switch-state">{{ __('global_grade_visibility.'.($globalStatus['stored'] ? ($globalStatus['stored']['enabled'] ? 'on' : 'off') : 'unknown')) }}</span></button>
    </div>
    <dl class="ggv-states">
        <div><dt>{{ __('global_grade_visibility.stored') }}</dt><dd id="ggv-stored">{{ __('global_grade_visibility.'.($globalStatus['stored'] ? ($globalStatus['stored']['enabled'] ? 'on' : 'off') : 'unknown')) }}</dd></div>
        <div><dt>{{ __('global_grade_visibility.effective') }}</dt><dd id="ggv-effective">{{ __('global_grade_visibility.'.($globalStatus['effective'] ? 'on' : 'off')) }}</dd></div>
        <div><dt>{{ __('global_grade_visibility.last_change') }}</dt><dd id="ggv-actor">{{ $globalStatus['actor_name'] ?: __('global_grade_visibility.unknown') }}</dd><dd><time id="ggv-time" dir="ltr">{{ $globalStatus['stored'] ? \Carbon\Carbon::parse($globalStatus['stored']['updated_at'], config('app.timezone'))->setTimezone('Asia/Damascus')->format('Y/m/d H:i:s') : '' }}</time></dd></div>
    </dl>
    <p id="ggv-mode" class="ggv-notice" role="status" {{ $globalStatus['mode'] === 'database' && $globalStatus['available'] ? 'hidden' : '' }}>{{ __('global_grade_visibility.'.($globalStatus['mode'] === 'legacy' ? 'inactive' : 'unavailable')) }}</p>
    <p id="ggv-emergency" class="ggv-notice" {{ !$globalStatus['emergency_denied'] ? 'hidden' : '' }}>{{ __('global_grade_visibility.emergency') }}</p>
    <div class="ggv-links"><a href="{{ route('admin.student_grade_global.history') }}">{{ __('global_grade_visibility.history') }}</a><button type="button" class="btn btn-sm btn-outline-secondary" id="ggv-refresh">{{ __('global_grade_visibility.refresh') }}</button></div>
    <div id="ggv-feedback" role="status" aria-live="polite" hidden></div>
    <div class="modal fade" id="ggv-modal" tabindex="-1" role="dialog" aria-modal="true" aria-labelledby="ggv-modal-title" data-backdrop="static" data-keyboard="false">
        <div class="modal-dialog modal-dialog-centered"><form id="ggv-form" class="modal-content">@csrf
            <div class="modal-header"><h3 class="modal-title" id="ggv-modal-title">{{ __('global_grade_visibility.confirm_title') }}</h3></div>
            <div class="modal-body"><p id="ggv-confirm-text"></p><div id="ggv-error" class="alert alert-danger" role="alert" hidden></div></div>
            <div class="modal-footer"><button type="button" id="ggv-cancel" class="btn btn-secondary">{{ __('global_grade_visibility.cancel') }}</button><button type="submit" id="ggv-confirm" class="btn btn-primary">{{ __('global_grade_visibility.confirm') }}</button></div>
        </form></div>
    </div>
    <script type="application/json" id="ggv-initial">@json($globalStatus)</script>
    <script type="application/json" id="ggv-labels">@json(__('global_grade_visibility'))</script>
</section>
