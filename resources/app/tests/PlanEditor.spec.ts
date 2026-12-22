import { afterEach, describe, expect, it, vi } from 'vitest';
import { planEditor } from '../../js/plan-editor';

const make = (cells: string[][]) => planEditor({ cells, plots: 0, max: 40, widths: [12, 15, 20, 36] });

describe('Plan editor', () => {
    afterEach(() => vi.restoreAllMocks());

    it('paints streets with their width and counts the plot cells', () => {
        const editor = make([['', '', ''], ['', '', '']]);
        editor.tool = 'p';
        editor.paint(0, 0);
        editor.paint(0, 1);
        editor.tool = 'street';
        editor.width = 15;
        editor.paint(1, 2);
        editor.tool = 'road';
        editor.width = 36;
        editor.paint(1, 0);

        expect(editor.cells).toEqual([['p', 'p', ''], ['r36', '', 's15']]);
        expect(editor.capacity).toBe(2);
        expect(JSON.parse(editor.json)).toEqual({ cells: editor.cells });
    });

    it('inserts, fills and deletes whole rows and columns, and undoes each step', () => {
        const editor = make([['p', 'p'], ['p', 'p']]);
        editor.pick('row', 0);
        editor.insert('after');
        expect(editor.rows).toBe(3);
        expect(editor.line).toEqual({ type: 'row', index: 1 });

        editor.tool = 'street';
        editor.width = 20;
        editor.fill();
        expect(editor.cells[1]).toEqual(['s20', 's20']);

        editor.pick('col', 1);
        editor.tool = 'park';
        editor.fill();
        expect(editor.cells.map(row => row[1])).toEqual(['park', 'park', 'park']);

        editor.remove();
        expect(editor.cols).toBe(1);
        editor.undo();
        expect(editor.cols).toBe(2);
        editor.undo();
        editor.undo();
        editor.undo();
        expect(editor.cells).toEqual([['p', 'p'], ['p', 'p']]);
    });

    it('does not grow past the largest grid or delete the last line', () => {
        const editor = planEditor({ cells: [['p']], plots: 0, max: 2, widths: [20] });
        editor.insert('after', 'row');
        editor.insert('after', 'row');
        expect(editor.rows).toBe(2);
        editor.pick('col', 0);
        editor.remove();
        expect(editor.cols).toBe(1);
    });

    it('lays out blocks between streets when staff start from blocks', () => {
        vi.spyOn(window, 'confirm').mockReturnValue(true);
        const editor = make([['']]);
        editor.generator = { across: 2, down: 1, perRow: 3 };
        editor.generate('Replace?');

        expect(editor.cells).toEqual([
            Array(7).fill('s20'),
            ['p', 'p', 'p', 's15', 'p', 'p', 'p'],
            ['p', 'p', 'p', 's15', 'p', 'p', 'p'],
            Array(7).fill('r36'),
        ]);
        expect(editor.capacity).toBe(12);
    });
});
