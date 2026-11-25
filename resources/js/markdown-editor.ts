/**
 * The Markdown editor (admin blog and community posts): a toolbar (headings, bold, italic,
 * strikethrough, code, link, lists, quote, table), Ctrl/⌘+B, +I and +K, and a preview the
 * server renders exactly like the public page. Markdown cannot carry raw HTML (the server
 * escapes it), so the editor stays safe. With `draftKey`, unsent text is kept in this browser
 * until the form is sent; with `submitOnEnter`, Ctrl/⌘+Enter sends the form.
 */
type Action = 'h2' | 'h3' | 'bold' | 'italic' | 'strike' | 'code' | 'link' | 'ul' | 'ol' | 'quote' | 'table';

interface EditorOptions {
    draftKey?: string;
    submitOnEnter?: boolean;
}

function storage(): Storage | null {
    try {
        return window.localStorage;
    } catch {
        return null;
    }
}

const TABLE = '\n| | |\n| --- | --- |\n| | |\n';

export function markdownEditor(previewUrl: string, options: EditorOptions = {}) {
    return {
        tab: 'write' as 'write' | 'preview',
        preview: '',
        loading: false,
        failed: false,
        length: 0,
        restored: false,

        init() {
            const area = this.area;
            const drafts = options.draftKey ? storage() : null;
            const saved = drafts?.getItem(`draft:${options.draftKey}`);
            if (saved && !area.value.trim()) {
                area.value = saved;
                this.restored = true;
            }
            this.length = area.value.length;
            area.addEventListener('input', () => {
                this.length = area.value.length;
                try {
                    if (area.value.trim()) drafts?.setItem(`draft:${options.draftKey}`, area.value);
                    else drafts?.removeItem(`draft:${options.draftKey}`);
                } catch {
                    // Storage full or blocked: the draft is simply not kept.
                }
            });
            area.form?.addEventListener('submit', () => {
                try {
                    drafts?.removeItem(`draft:${options.draftKey}`);
                } catch {
                    // Nothing to clear.
                }
            });
        },

        get area(): HTMLTextAreaElement {
            return (this as unknown as { $refs: { area: HTMLTextAreaElement } }).$refs.area;
        },

        apply(action: Action) {
            const area = this.area;
            const { selectionStart: start, selectionEnd: end, value } = area;
            const selected = value.slice(start, end);
            let insert = selected;
            let from = start;
            let to = end;

            if (action === 'bold' || action === 'italic' || action === 'strike') {
                const mark = { bold: '**', italic: '_', strike: '~~' }[action];
                insert = `${mark}${selected || ''}${mark}`;
            } else if (action === 'code') {
                insert = selected.includes('\n') ? `\n\`\`\`\n${selected}\n\`\`\`\n` : `\`${selected}\``;
            } else if (action === 'link') {
                insert = `[${selected || ''}](https://)`;
            } else if (action === 'table') {
                insert = `${selected}${TABLE}`;
            } else {
                // Line actions apply to every selected line, from the start of the first one.
                from = value.lastIndexOf('\n', start - 1) + 1;
                const prefix = { h2: '## ', h3: '### ', ul: '- ', ol: '1. ', quote: '> ' }[action];
                insert = value
                    .slice(from, end)
                    .split('\n')
                    .map((line, index) => (action === 'ol' ? `${index + 1}. ` : prefix) + line.replace(/^(#{1,6} |[-*] |\d+\. |> )/, ''))
                    .join('\n');
                to = end;
            }

            area.focus();
            area.setRangeText(insert, from, to, 'end');
            if (!selected && (action === 'bold' || action === 'italic' || action === 'strike' || action === 'code')) {
                const caret = area.selectionEnd - ({ bold: 2, italic: 1, strike: 2, code: 1 } as Record<string, number>)[action];
                area.setSelectionRange(caret, caret);
            }
            area.dispatchEvent(new Event('input', { bubbles: true }));
        },

        keys(event: KeyboardEvent) {
            if (!(event.ctrlKey || event.metaKey)) {
                return;
            }
            if (event.key === 'Enter' && options.submitOnEnter) {
                event.preventDefault();
                this.area.form?.requestSubmit();
                return;
            }
            const action = ({ b: 'bold', i: 'italic', k: 'link' } as Record<string, Action>)[event.key.toLowerCase()];
            if (action) {
                event.preventDefault();
                this.apply(action);
            }
        },

        async showPreview() {
            this.tab = 'preview';
            this.loading = true;
            this.failed = false;

            try {
                const token = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '';
                const response = await fetch(previewUrl, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': token },
                    body: JSON.stringify({ body: this.area.value }),
                });
                if (!response.ok) {
                    throw new Error(String(response.status));
                }
                this.preview = ((await response.json()) as { html: string }).html;
            } catch {
                this.failed = true;
            } finally {
                this.loading = false;
            }
        },
    };
}
