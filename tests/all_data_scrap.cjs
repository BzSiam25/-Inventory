const assert = require('node:assert/strict');
const { execFileSync } = require('node:child_process');
const { php } = require('./qa/runtime.cjs');

function render(mode) {
    return execFileSync(php, ['tests/qa/render.php', `scrap-${mode}`], { encoding: 'utf8' });
}

for (const mode of ['super', 'restricted']) {
    const html = render(mode);
    const match = html.match(/window\.__allDataConfig\s*=\s*([\s\S]*?);\s*<\/script>/);
    assert.ok(match, 'Scrap failed to render');
    const { columns, rows } = JSON.parse(match[1]);
    const company = columns.findIndex(column => column.key === 'company_code');
    assert.ok(rows.some(row => row.includes('HO-QA-SCRAP')), 'Synthetic HO scrap not shown');
    assert.ok(rows.every(row => row[company] === 'HO'), 'Company scope leaked');
    assert.ok(!html.includes('id="btn-delete-all"'), 'Unsafe archive bulk deletion shown');
}
assert.equal(JSON.parse(render('guard')).success, false);
console.log('PASS: Scrap renders for HO, restricted account cannot switch company, and archive bulk deletion is blocked.');
