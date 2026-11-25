import { describe, expect, it } from 'vitest';
import { formatAiText } from '@/composables/aiText';

describe('formatAiText', () => {
    it('turns light Markdown into headings, lists and bold, with no stray stars or link syntax', () => {
        const blocks = formatAiText('**University Overviews**\n* **Aalto University (Finland):** A public institution, [aalto.fi](https://www.aalto.fi).\n* **Aarhus:** *Note:* on hold.\n\n## Differences\n1. Size\n\n*Important:* check the official list.');

        expect(blocks).toEqual([
            { type: 'heading', content: [{ text: 'University Overviews', strong: false }] },
            { type: 'list', ordered: false, items: [
                [{ text: 'Aalto University (Finland):', strong: true }, { text: ' A public institution, aalto.fi (https://www.aalto.fi).', strong: false }],
                [{ text: 'Aarhus:', strong: true }, { text: ' Note: on hold.', strong: false }],
            ] },
            { type: 'heading', content: [{ text: 'Differences', strong: false }] },
            { type: 'list', ordered: true, items: [[{ text: 'Size', strong: false }]] },
            { type: 'paragraph', content: [{ text: 'Important: check the official list.', strong: false }] },
        ]);
        expect(JSON.stringify(blocks)).not.toContain('*');
    });
});
