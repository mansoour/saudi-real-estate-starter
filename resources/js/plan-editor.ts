/**
 * The plan editor in Admin → Projects: a grid staff paint cell by cell with plots, streets (with
 * their width), commercial roads and amenities (park, mosque…), adding, removing or filling whole
 * rows and columns. The grid goes to the server as JSON in the form's `layout` field; the page and
 * the PDF draw the plan from it (App\Models\Project::planDrawing).
 *
 * Cell codes: '' bare ground, 'p' a plot, 's20' a 20 m street, 'r36' a 36 m commercial road, or
 * an amenity name.
 */
type Line = { type: 'row' | 'col'; index: number } | null;

export function planEditor(config: { cells: string[][]; plots: number; max: number; widths: number[] }) {
    const copy = (cells: string[][]) => cells.map(row => [...row]);

    return {
        cells: copy(config.cells),
        plots: config.plots,
        max: config.max,
        widths: config.widths,
        tool: 'p',
        width: 20,
        painting: false,
        history: [] as string[][][],
        line: null as Line,
        generator: { across: 3, down: 2, perRow: 4 },

        get rows(): number { return this.cells.length; },
        get cols(): number { return this.cells[0]?.length ?? 0; },
        get json(): string { return JSON.stringify({ cells: this.cells }); },
        get capacity(): number { return this.cells.flat().filter(cell => cell === 'p').length; },
        /** The code the current tool paints. */
        get code(): string {
            if (this.tool === 'street') { return `s${this.width}`; }
            if (this.tool === 'road') { return `r${this.width}`; }
            return this.tool;
        },

        /** The colour class of a cell, matching the drawn plan. */
        cellClass(cell: string): string {
            if (cell === '') { return 'is-ground'; }
            if (cell === 'p') { return 'is-plot'; }
            if (/^[sr]\d+$/.test(cell)) { return cell[0] === 'r' ? 'is-road' : 'is-street'; }
            return `is-${cell}`;
        },
        /** The short text inside a cell: a street's width. */
        cellText(cell: string): string { return /^[sr]\d+$/.test(cell) ? cell.slice(1) : ''; },

        remember() {
            this.history.push(copy(this.cells));
            if (this.history.length > 50) { this.history.shift(); }
        },
        undo() {
            const last = this.history.pop();
            if (last) { this.cells = last; this.line = null; }
        },

        paint(row: number, col: number) {
            if (this.cells[row] && this.cells[row][col] !== this.code) { this.cells[row][col] = this.code; }
        },
        start(event: PointerEvent, row: number, col: number) {
            event.preventDefault();
            // Touch keeps the pointer on the first cell; let go of it so moving paints the others.
            (event.target as Element).releasePointerCapture?.(event.pointerId);
            this.remember();
            this.painting = true;
            this.paint(row, col);
        },
        move(event: PointerEvent) {
            if (!this.painting) { return; }
            const target = document.elementFromPoint(event.clientX, event.clientY) as HTMLElement | null;
            const row = target?.dataset.row;
            const col = target?.dataset.col;
            if (row !== undefined && col !== undefined) { this.paint(Number(row), Number(col)); }
        },
        stop() { this.painting = false; },

        pick(type: 'row' | 'col', index: number) {
            this.line = this.line && this.line.type === type && this.line.index === index ? null : { type, index };
        },
        isPicked(type: 'row' | 'col', index: number): boolean {
            return this.line !== null && this.line.type === type && this.line.index === index;
        },
        /** Adds a line of bare ground before or after the picked one (or at the end). */
        insert(where: 'before' | 'after', type?: 'row' | 'col') {
            const kind = type ?? this.line?.type ?? 'row';
            const index = this.line && this.line.type === kind ? this.line.index : (kind === 'row' ? this.rows - 1 : this.cols - 1);
            const at = where === 'before' ? index : index + 1;
            if (kind === 'row') {
                if (this.rows >= this.max) { return; }
                this.remember();
                this.cells.splice(at, 0, Array(this.cols).fill(''));
            } else {
                if (this.cols >= this.max) { return; }
                this.remember();
                this.cells.forEach(row => row.splice(at, 0, ''));
            }
            if (this.line && this.line.type === kind) { this.line = { type: kind, index: at }; }
        },
        /** Paints the whole picked line with the current tool: a street across in one go. */
        fill() {
            if (!this.line) { return; }
            this.remember();
            const { type, index } = this.line;
            if (type === 'row') { this.cells[index] = Array(this.cols).fill(this.code); } else { this.cells.forEach(row => { row[index] = this.code; }); }
        },
        remove() {
            if (!this.line) { return; }
            const { type, index } = this.line;
            if ((type === 'row' && this.rows <= 1) || (type === 'col' && this.cols <= 1)) { return; }
            this.remember();
            if (type === 'row') { this.cells.splice(index, 1); } else { this.cells.forEach(row => row.splice(index, 1)); }
            this.line = null;
        },
        clear(message: string) {
            if (!window.confirm(message)) { return; }
            this.remember();
            this.cells = this.cells.map(row => row.map(() => ''));
        },

        /**
         * Starts again from blocks: blocks across and down, each two rows of plots, a 20 m street
         * above and between the rows of blocks, 15 m streets between blocks and a 36 m commercial
         * road at the bottom. Staff then repaint what differs.
         */
        generate(message: string) {
            if (!window.confirm(message)) { return; }
            const across = Math.max(1, Math.min(8, Number(this.generator.across) || 1));
            const down = Math.max(1, Math.min(8, Number(this.generator.down) || 1));
            const perRow = Math.max(1, Math.min(8, Number(this.generator.perRow) || 1));
            const cols = Math.min(this.max, across * perRow + across - 1);
            const line = (code: string) => Array(cols).fill(code);
            const blockRow = () => {
                const row: string[] = [];
                for (let block = 0; block < across; block++) {
                    if (block > 0) { row.push('s15'); }
                    row.push(...Array(perRow).fill('p'));
                }
                return row.slice(0, cols);
            };
            const cells = [line('s20')];
            for (let row = 0; row < down; row++) {
                cells.push(blockRow(), blockRow(), line(row === down - 1 ? 'r36' : 's20'));
            }
            this.remember();
            this.cells = cells.slice(0, this.max);
            this.line = null;
        },
    };
}
