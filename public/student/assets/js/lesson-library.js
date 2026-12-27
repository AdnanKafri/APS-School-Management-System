(() => {
    'use strict';
    const dialog = document.getElementById('sl-viewer');
    if (!dialog || !dialog.showModal) return;
    const stage = dialog.querySelector('section');
    const status = dialog.querySelector('[role=status]');
    const separate = dialog.querySelector('[data-pdf]');
    const fallback = 'المعاينة غير متاحة. يمكنك تنزيل الملف وفتحه على جهازك.';
    let opener;
    dialog.querySelector('button').onclick = () => dialog.close();
    dialog.addEventListener('close', () => {
        stage.querySelectorAll('audio,video').forEach(player => {
            player.pause();
            player.removeAttribute('src');
            player.load();
        });
        stage.replaceChildren();
        opener.focus({preventScroll:true});
    });
    document.querySelectorAll('.sl-files li').forEach(card => {
        const link = card.querySelector('.sl-preview');
        if (!link) return;
        const thumb = card.querySelector('img');
        if (thumb) {
            thumb.onerror = () => thumb.remove();
            if (thumb.complete && !thumb.naturalWidth) thumb.remove();
        }
        link.addEventListener('click', event => {
            if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
            event.preventDefault();
            opener = link;
            const kind = card.dataset.kind;
            const name = card.querySelector('bdi').textContent;
            dialog.querySelector('bdi').textContent = name;
            dialog.querySelector('[download]').href = card.querySelector('.sl-download').href;
            separate.hidden = kind !== 'pdf';
            if (!separate.hidden) separate.href = link.href;
            else separate.removeAttribute('href');
            status.textContent = fallback;
            dialog.showModal();
            if (kind === 'pdf' && !navigator.pdfViewerEnabled) return;
            const tag = {image:'img',pdf:'iframe',video:'video',audio:'audio'}[kind];
            if (!tag) return;
            const media = document.createElement(tag);
            media.title = name;
            status.textContent = 'جارٍ فتح الملف…';
            const loaded = () => { if (stage.contains(media)) status.textContent = ''; };
            media.onerror = () => {
                if (stage.contains(media)) {
                    media.remove();
                    status.textContent = fallback;
                }
            };
            if (kind === 'audio' || kind === 'video') {
                media.controls = true;
                media.preload = 'metadata';
                media.onloadedmetadata = loaded;
            } else media.onload = loaded;
            if (kind === 'image') media.alt = name;
            stage.replaceChildren(media);
            media.src = link.href + (kind === 'pdf' ? '#view=FitH' : '');
        });
        if (thumb) {
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'sl-type';
            button.setAttribute('aria-label', 'معاينة '+card.querySelector('bdi').textContent);
            button.onclick = () => link.click();
            const tile = thumb.parentNode;
            button.append(...tile.childNodes);
            tile.replaceWith(button);
        }
    });
})();
