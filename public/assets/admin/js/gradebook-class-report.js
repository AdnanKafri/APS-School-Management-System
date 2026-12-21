(() => {
    'use strict';
    const root = document.querySelector('[data-gbr]');
    if (!root) return;
    const tabs = [...root.querySelectorAll('[role=tab]')];
    if (!tabs.length) return;
    const rtl = getComputedStyle(root).direction === 'rtl';
    tabs.forEach((tab, index) => {
        tab.addEventListener('click', () => {
            tabs.forEach(button => {
                button.tabIndex = button === tab ? 0 : -1;
                button.setAttribute('aria-selected', String(button === tab));
                document.getElementById(button.getAttribute('aria-controls')).hidden = button !== tab;
            });
        });
        tab.addEventListener('keydown', event => {
            const step = rtl ? -1 : 1;
            const next = {ArrowRight:index+step, ArrowLeft:index-step, Home:0, End:tabs.length-1}[event.key];
            if (next === undefined) return;
            event.preventDefault();
            const target = tabs[(next+tabs.length)%tabs.length];
            target.focus();
            target.click();
        });
    });
    const gradeRoom = root.querySelector('[data-grade-room]');
    const selectSection = () => root.querySelectorAll('[data-grade-panel]').forEach(panel => {
        panel.hidden = panel.dataset.gradePanel !== gradeRoom.value;
    });
    gradeRoom.addEventListener('change', selectSection);
    selectSection();
    const stats = root.querySelector('[data-gbr-stats]');
    const statsRoom = stats.querySelector('[data-stat-room]');
    if (statsRoom) {
        const subject = stats.querySelector('[data-stat-subject]');
        const assessment = stats.querySelector('[data-stat-assessment]');
        const type = stats.querySelector('[data-stat-type]');
        const rows = [...stats.querySelectorAll('[data-stat-row]')];
        stats.addEventListener('change', () => {
            let visible = 0;
            rows.forEach(row => {
                row.hidden = row.dataset.room !== statsRoom.value
                    || (subject.value !== '' && row.dataset.subject !== subject.value)
                    || (assessment.value && row.dataset.assessment !== assessment.value)
                    || (type.value !== '' && row.dataset.type !== type.value);
                if (!row.hidden) visible++;
            });
            stats.querySelector('[data-stat-empty]').hidden = visible !== 0;
        });
    }

    const ranking = root.querySelector('[data-gbr-rank]');
    const data = ranking.querySelector('[data-rank-data]');
    if (!data) return;
    const model = JSON.parse(data.textContent);
    const room = ranking.querySelector('[data-rank-room]');
    const scope = ranking.querySelector('[data-rank-scope]');
    const method = ranking.querySelector('[data-rank-method]');
    const exclusions = ranking.querySelector('[data-exclusions]');
    const tbody = ranking.querySelector('[data-rank-rows]');
    const show = value => value === null ? '—' : String(Number(value.toFixed(4)));
    const form = ranking.querySelector('form');
    const [type,item,limit] = ['type','item','limit'].map(name => form.elements.namedItem(name));
    const preview = ranking.querySelector('[data-preview]');
    const relevant = (select, visible) => {
        select.closest('label').hidden = !visible;
        select.disabled = !visible;
    };
    let tables = [];
    const update = () => {
        const overall = type.value === 'overall';
        relevant(method, overall);
        relevant(scope, overall);
        relevant(item, !overall);
        ranking.querySelector('[data-separate]').hidden = type.value !== 'assessment';
        let sets;
        if (overall) {
            sets = [{label:'', lists:model.rankings[scope.value][method.value]}];
        } else {
            const previous = item.value;
            item.replaceChildren(new Option(model.labels[type.value+'All'], 'all'));
            ranking.querySelector('[data-item-label]').textContent = model.labels[type.value];
            const entries = Object.entries(model.sets[type.value]).filter(([,set]) =>
                room.value === 'each' || Object.prototype.hasOwnProperty.call(set.lists,room.value));
            entries.forEach(([key,set]) => item.add(new Option(set.label,key,false,key === previous)));
            sets = entries.filter(([key]) => item.value === 'all' || item.value === key).map(([,set]) => set);
        }
        tables = [];
        preview.replaceChildren();
        sets.forEach(set => Object.entries(set.lists).forEach(([key,rows]) => {
            if (room.value === 'each' ? key === 'class' : key !== room.value) return;
            const label = [set.label,model.rooms[key] || model.labels.class].filter(Boolean).join(' · ');
            preview.add(new Option(label,tables.length));
            tables.push(rows);
        }));
        relevant(preview,tables.length > 1 || (tables.length === 1 && (room.value === 'each' || (!overall && item.value === 'all'))));
        form.querySelector('button').disabled = !tables.length;
        render();
    };
    const render = () => {
        const selected = tables[preview.selectedIndex] || [];
        const list = type.value === 'overall' ? selected : selected.map(
            ([id,rank,earned,maximum,percent,recorded,offered,scored]) =>
                ({...model.people[id],rank,earned,maximum,percent,recorded,offered,scored})
        );
        const rows = limit.value === 'all' ? list : list.filter(row => row.rank !== null && row.rank <= Number(limit.value));
        const fragment = document.createDocumentFragment();
        if (exclusions) exclusions.hidden = !item.disabled || scope.value !== 'academic';
        rows.forEach(row => {
            const tr = document.createElement('tr');
            if (row.rank === 1) tr.className = 'gbr-leading';
            const values = [row.rank ?? '—', row.name, model.rooms[row.room],
                row.maximum ? show(row.earned) : '—', row.maximum ? show(row.maximum) : '—',
                row.percent === null ? '—' : row.percent.toFixed(2) + '%', row.recorded + ' / ' + row.offered];
            values.forEach((value, i) => {
                const td = document.createElement(i === 1 ? 'th' : 'td');
                if (i === 1) td.scope = 'row';
                if (i === 5 || i === 6) td.dir = 'ltr';
                td.textContent = value;
                if (i === 6 && (row.recorded < row.offered || row.scored < row.recorded)) {
                    const warning = document.createElement('small');
                    warning.textContent = model.incomplete;
                    td.appendChild(warning);
                }
                tr.appendChild(td);
            });
            fragment.appendChild(tr);
        });
        tbody.textContent = '';
        tbody.appendChild(fragment);
        ranking.querySelector('[data-rank-empty]').hidden = rows.length > 0;
        ranking.querySelector('[data-rank-live]').textContent = [type,room,item,scope,method,preview,limit].filter(el => !el.disabled).map(el => el.options[el.selectedIndex].text).join(' · ');
    };
    form.addEventListener('change', event => event.target === limit ? render() : update());
    preview.addEventListener('change',render);
    update();
})();
