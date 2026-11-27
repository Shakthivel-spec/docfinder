/**
 * Responsive tables: below `md` every `.table` becomes a list of labelled rows (see app.css).
 * The labels come from the column headings, so views need no extra markup. The first cell is the row's
 * title (no label); columns whose heading is empty or screen-reader-only (row actions) get no label either.
 */
export function enhanceTables(root = document) {
    root.querySelectorAll('table.table').forEach((table) => {
        const heads = [...table.querySelectorAll('thead th')].map((th) => {
            if (th.querySelector('.sr-only')) return '';
            return th.textContent.trim();
        });

        table.querySelectorAll('tbody tr').forEach((row) => {
            [...row.children].forEach((cell, index) => {
                if (cell.tagName !== 'TD' || cell.hasAttribute('data-label') || cell.hasAttribute('data-primary')) return;
                if (index === 0) {
                    cell.setAttribute('data-primary', '');
                } else if (heads[index]) {
                    cell.setAttribute('data-label', heads[index]);
                }
            });
        });
    });
}
