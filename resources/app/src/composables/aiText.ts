/**
 * AI answers arrive as light Markdown (headings, "- " lists, **bold**). This turns them
 * into blocks the page renders itself: no HTML from the AI is ever inserted, and stray
 * asterisks or hashes never show.
 */
export interface Inline {
    text: string;
    strong: boolean;
}

export type Block =
    | { type: 'heading'; content: Inline[] }
    | { type: 'paragraph'; content: Inline[] }
    | { type: 'list'; ordered: boolean; items: Inline[][] };

/** "**Aalto** is *public*" → [{Aalto, strong}, {" is public"}]. */
export function inline(source: string): Inline[] {
    const text = source.replace(/\[([^\]]+)\]\(([^)\s]+)\)/g, (_, label: string, url: string) => (label === url ? url : `${label} (${url})`));
    const parts: Inline[] = [];
    const pattern = /\*\*(.+?)\*\*|__(.+?)__/g;
    let last = 0;

    for (const match of text.matchAll(pattern)) {
        if (match.index! > last) {
            parts.push({ text: text.slice(last, match.index), strong: false });
        }
        parts.push({ text: match[1] ?? match[2] ?? '', strong: true });
        last = match.index! + match[0].length;
    }
    if (last < text.length) {
        parts.push({ text: text.slice(last), strong: false });
    }

    // Single *emphasis* and leftover markers are dropped, keeping the words.
    return parts
        .map((part) => ({ ...part, text: part.text.replace(/(^|\s)[*_]([^*_\n]+)[*_](?=\s|[.,:;!?)]|$)/g, '$1$2').replace(/\*+/g, '') }))
        .filter((part) => part.text !== '');
}

export function formatAiText(source: string): Block[] {
    const blocks: Block[] = [];
    let list: Extract<Block, { type: 'list' }> | null = null;

    for (const raw of source.replace(/\r\n?/g, '\n').split('\n')) {
        const line = raw.trim();

        if (line === '') {
            list = null;
            continue;
        }

        const bullet = /^[-*•]\s+(.*)$/.exec(line);
        const numbered = /^\d+[.)]\s+(.*)$/.exec(line);
        if (bullet || numbered) {
            const ordered = Boolean(numbered);
            if (!list || list.ordered !== ordered) {
                list = { type: 'list', ordered, items: [] };
                blocks.push(list);
            }
            list.items.push(inline((bullet ?? numbered)![1]!));
            continue;
        }

        list = null;
        const hashes = /^#{1,6}\s+(.*)$/.exec(line);
        const boldLine = /^\*\*(.+?)\*\*:?$/.exec(line);
        if (hashes || boldLine) {
            blocks.push({ type: 'heading', content: inline((hashes?.[1] ?? boldLine![1])!.replace(/\*\*/g, '')) });
            continue;
        }

        blocks.push({ type: 'paragraph', content: inline(line) });
    }

    return blocks;
}
