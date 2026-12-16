(function () {
    'use strict';
    var picker = document.querySelector('#demoModal4 [data-lesson-batch]');
    if (!picker) return;
    var form = picker.closest('form');
    var rooms = picker.querySelector('#lesson-batch-rooms');
    var count = picker.querySelector('[data-batch-count]');
    var warning = picker.querySelector('[data-batch-warning]');
    var confirm = form.querySelector('[data-batch-confirm]');

    function render() {
        var choice = picker.querySelector('input[name="bulk_mode"]:checked');
        var mode = choice ? choice.value : 'current';
        rooms.hidden = rooms.disabled = mode !== 'selected';
        var total = mode === 'all' ? Number(picker.dataset.total) : rooms.querySelectorAll('input:checked').length;
        count.hidden = mode === 'current';
        count.textContent = total ? picker.dataset.countFormat.replace('{count}', total) : picker.dataset.empty;
    }

    function review() {
        if (warning) warning.hidden = true;
        if (confirm) confirm.hidden = confirm.disabled = true;
    }

    form.addEventListener('change', function () { review(); render(); });
    form.addEventListener('input', review);
    picker.addEventListener('click', function (event) {
        if (!event.target.closest('[data-batch-review]')) return;
        review();
        form.querySelector('#saveButton').focus();
    });
    render();
    if (picker.hasAttribute('data-reopen') && window.jQuery && window.jQuery.fn.modal) {
        window.jQuery('#demoModal4').modal('show');
    }
})();
