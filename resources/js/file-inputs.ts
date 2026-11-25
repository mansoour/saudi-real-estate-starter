/**
 * Every file field of the website and administration, alike: a box to click or drop files on,
 * saying what can be chosen, and as soon as files are chosen a preview (pictures shown, other
 * files by name and size) with a note that nothing is saved until the form is, and a way to
 * clear the choice. Fields added later (repeating rows) are enhanced as they appear. The text
 * comes from the page (<meta name="saas-file-labels">) so it follows the site language.
 */
type Labels = { choose: string; choose_many: string; drop: string; clear: string; unsaved: string };

const ICON = '<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 13v8"/><path d="M4 14.899A7 7 0 1 1 15.71 8h1.79a4.5 4.5 0 0 1 2.5 8.242"/><path d="m8 17 4-4 4 4"/></svg>';
const DOC = '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7Z"/><path d="M14 2v4a2 2 0 0 0 2 2h4"/></svg>';

/** What the accept attribute allows, as people say it: "PNG, JPG, WebP". */
const TYPE_NAMES: Record<string, string> = {
    'image/png': 'PNG', '.png': 'PNG', 'image/jpeg': 'JPG', '.jpg': 'JPG', '.jpeg': 'JPG', 'image/webp': 'WebP', '.webp': 'WebP',
    'image/x-icon': 'ICO', '.ico': 'ICO', 'image/svg+xml': 'SVG', 'application/pdf': 'PDF', '.pdf': 'PDF',
    'text/csv': 'CSV', '.csv': 'CSV', 'application/zip': 'ZIP', '.zip': 'ZIP', 'application/json': 'JSON', '.json': 'JSON',
    '.html': 'HTML', '.htm': 'HTML', '.txt': 'TXT',
};

function labels(): Labels {
    try {
        return JSON.parse(document.querySelector<HTMLMetaElement>('meta[name="saas-file-labels"]')?.content ?? '');
    } catch {
        return { choose: 'Choose a file', choose_many: 'Choose files', drop: 'or drag it here', clear: 'Clear', unsaved: 'Not saved yet: save the form to keep it.' };
    }
}

function types(accept: string): string {
    return [...new Set(accept.split(',').map((type) => TYPE_NAMES[type.trim().toLowerCase()]).filter(Boolean))].join(', ');
}

function size(bytes: number): string {
    return bytes >= 1048576 ? `${(bytes / 1048576).toFixed(1)} MB` : `${Math.max(1, Math.round(bytes / 1024))} KB`;
}

function enhance(input: HTMLInputElement): void {
    if (input.dataset.fileUi) {
        return;
    }
    input.dataset.fileUi = '1';
    const text = labels();

    const box = document.createElement('div');
    box.className = 'file-field';
    // The field's own spacing moves to the box around it.
    input.classList.forEach((name) => { if (/^(mt|mb|my)-/.test(name)) box.classList.add(name); });
    input.parentNode?.insertBefore(box, input);

    const zone = document.createElement('label');
    zone.className = 'file-field-zone';
    zone.innerHTML = `<span class="file-field-icon">${ICON}</span><span class="file-field-text"><span class="file-field-title"></span><span class="file-field-hint"></span></span>`;
    zone.querySelector('.file-field-title')!.textContent = input.multiple ? text.choose_many : text.choose;
    const allowed = types(input.accept);
    zone.querySelector('.file-field-hint')!.textContent = allowed ? `${text.drop} · ${allowed}` : text.drop;
    zone.prepend(input);
    input.classList.add('file-field-input');
    box.appendChild(zone);

    const preview = document.createElement('div');
    preview.className = 'file-field-preview';
    preview.hidden = true;
    box.appendChild(preview);

    let urls: string[] = [];
    const render = () => {
        urls.forEach((url) => URL.revokeObjectURL(url));
        urls = [];
        preview.replaceChildren();
        const files = [...(input.files ?? [])];
        preview.hidden = files.length === 0;
        zone.classList.toggle('has-files', files.length > 0);
        if (files.length === 0) {
            return;
        }

        const list = document.createElement('div');
        list.className = 'file-field-items';
        files.forEach((file) => {
            const item = document.createElement('figure');
            item.className = 'file-field-item';
            if (file.type.startsWith('image/')) {
                const url = URL.createObjectURL(file);
                urls.push(url);
                const img = document.createElement('img');
                img.src = url;
                img.alt = '';
                item.appendChild(img);
            } else {
                item.insertAdjacentHTML('beforeend', `<span class="file-field-doc">${DOC}</span>`);
            }
            const caption = document.createElement('figcaption');
            caption.textContent = `${file.name} · ${size(file.size)}`;
            item.appendChild(caption);
            list.appendChild(item);
        });

        const footer = document.createElement('div');
        footer.className = 'file-field-footer';
        const note = document.createElement('span');
        note.textContent = text.unsaved;
        const clear = document.createElement('button');
        clear.type = 'button';
        clear.className = 'file-field-clear';
        clear.textContent = text.clear;
        clear.addEventListener('click', () => {
            input.value = '';
            input.dispatchEvent(new Event('change', { bubbles: true }));
        });
        footer.append(note, clear);
        preview.append(list, footer);
    };
    input.addEventListener('change', render);

    // Files dropped on the box are chosen as if picked (one only, unless several are allowed).
    zone.addEventListener('dragover', (event) => {
        event.preventDefault();
        zone.classList.add('is-dragging');
    });
    zone.addEventListener('dragleave', () => zone.classList.remove('is-dragging'));
    zone.addEventListener('drop', (event) => {
        event.preventDefault();
        zone.classList.remove('is-dragging');
        const dropped = [...(event.dataTransfer?.files ?? [])];
        if (dropped.length === 0) {
            return;
        }
        const chosen = new DataTransfer();
        (input.multiple ? dropped : dropped.slice(0, 1)).forEach((file) => chosen.items.add(file));
        input.files = chosen.files;
        input.dispatchEvent(new Event('change', { bubbles: true }));
    });
}

export function enhanceFileInputs(root: ParentNode = document): void {
    root.querySelectorAll<HTMLInputElement>('input[type="file"]:not([data-file-ui])').forEach(enhance);
}

/** Enhances file fields added after the page loaded (rows added in a form). */
export function watchFileInputs(): void {
    new MutationObserver((changes) => changes.forEach((change) => change.addedNodes.forEach((node) => {
        if (node instanceof HTMLInputElement && node.type === 'file') {
            enhance(node);
        } else if (node instanceof Element) {
            enhanceFileInputs(node);
        }
    }))).observe(document.body, { childList: true, subtree: true });
}
