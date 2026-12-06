const { spawn, spawnSync } = require('node:child_process');
const fs = require('node:fs');
const path = require('node:path');
const { php } = require('./runtime.cjs');

process.chdir(path.resolve(__dirname, '../..'));
const browserOnly = process.argv.includes('--browser');
const results = [];
let aborted = false;
const output = path.resolve('test-results');
const temp = path.join(output, 'qa-tmp');
const env = {
    ...process.env,
    PHP_BINARY: php,
    INVENTORY_JOURNEY_TEST_DB: process.env.DB_DATABASE,
    SERVICE_PRINT_FIXTURE: path.join(temp, 'inventory-service-print.html'),
    TMPDIR: temp,
    TEMP: temp,
    TMP: temp,
};

function setup(executable, args, destination) {
    const result = spawnSync(executable, args, { env, encoding: 'utf8', maxBuffer: 12 * 1024 * 1024 });
    if (result.status !== 0) {
        throw new Error(`QA prerequisite failed: ${args.join(' ')}\n${result.error || result.stderr || result.stdout}`);
    }
    if (destination) fs.writeFileSync(destination, result.stdout);
}

function test(name, executable, args) {
    return new Promise(resolve => {
        const child = spawn(executable, args, { env, windowsHide: true, stdio: ['ignore', 'pipe', 'pipe'] });
        const chunks = [];
        let timedOut = false;
        const timer = setTimeout(() => { timedOut = true; child.kill(); }, 90_000);
        child.stdout.on('data', chunk => chunks.push(chunk));
        child.stderr.on('data', chunk => chunks.push(chunk));
        child.on('error', error => chunks.push(Buffer.from(error.message)));
        child.on('close', code => {
            clearTimeout(timer);
            const log = Buffer.concat(chunks).toString();
            fs.writeFileSync(path.join(output, `qa-${name}.log`), log);
            const passed = code === 0 && !timedOut;
            results.push({ name, passed });
            console.log(`${passed ? 'PASS' : 'FAIL'} ${name}${timedOut ? ' (timeout)' : ''}`);
            if (!passed && log) console.error(log.trim());
            resolve(passed);
        });
    });
}

function prepareBrowserFixtures() {
    const assets = {
        'bootstrap-due.css': 'bootstrap/dist/css/bootstrap.min.css',
        'bootstrap-access.js': 'bootstrap/dist/js/bootstrap.bundle.min.js',
        'typing-jquery.js': 'jquery/dist/jquery.min.js',
        'all-table-datatables.js': 'datatables.net/js/jquery.dataTables.min.js',
    };
    for (const [file, dependency] of Object.entries(assets)) {
        fs.copyFileSync(require.resolve(dependency), path.join(output, file));
    }
    fs.copyFileSync(path.join(output, 'bootstrap-due.css'), path.join(temp, 'inventory-service-bootstrap.css'));

    const pages = {
        'ui-dashboard.html': 'dashboard',
        'ui-upload.html': 'upload',
        'ui-logged.html': 'logged-home',
        'ui-guest.html': 'guest-home',
        'profile-page.html': 'profile',
        'company-access.html': 'company-access',
        'column-modal-page.html': 'column-modal',
        'old_stock_in-flow.html': 'old-stock',
        'all-table-page.html': 'all-table',
        'all-table-laptop.html': 'all-table-laptop',
        'server-add.html': 'server-add',
        'printer-add.html': 'printer-add',
    };
    for (const [file, page] of Object.entries(pages)) {
        setup(php, ['tests/qa/render.php', page], path.join(output, file));
    }
    setup(php, ['tests/qa/render.php', 'dashboard'], path.join(temp, 'inventory-sidebar-check.html'));
    setup(php, ['tests/qa/render.php', 'returns'], path.join(temp, 'inventory-return-render.html'));
    setup(php, ['tests/qa/render.php', 'service-form'], path.join(temp, 'inventory-service-form.html'));
    setup(php, ['tests/render_product_journey_fixture.php'], path.join(output, 'journey-qa.json'));
}

async function main() {
    setup(php, ['tests/qa/schema.php', 'check']);
    fs.mkdirSync(temp, { recursive: true });
    const files = fs.readdirSync('tests').sort();
    if (browserOnly) {
        setup(php, ['tests/asset_view_fields.php']);
        setup(php, ['tests/service_requisitions_integration.php']);
    } else {
        await test('lint', php, ['tools/checks/lint.php']);
        const helperFiles = /^(company_access_router|render_.*|stock_count_endpoint|return_stock_detachment|stock_model_options)\.php$/;
        for (const file of files.filter(file => file.endsWith('.php') && !helperFiles.test(file))) {
            await test(file, php, [`tests/${file}`]);
        }
        for (const mode of ['empty', 'invalid', 'legacy-admin', 'removed', 'super']) {
            await test(`module_access-${mode}`, php, ['tests/module_access.php', mode]);
        }
        setup(php, ['tests/qa/schema.php', 'legacy-add']);
        try {
            await test('return_stock_detachment.php', php, ['tests/return_stock_detachment.php']);
            await test('stock_model_options.php', php, ['tests/stock_model_options.php']);
            await test('stock_model_options-stock', php, ['tests/stock_model_options.php', 'stock']);
        } finally {
            setup(php, ['tests/qa/schema.php', 'legacy-remove']);
        }
    }

    prepareBrowserFixtures();
    await test('company_access_http.cjs', process.execPath, ['tests/company_access_http.cjs']);
    const scripts = files.filter(file => file.endsWith('.cjs') && file !== 'company_access_http.cjs');
    const concurrent = scripts.filter(file => file !== 'all_data_scrap.cjs');
    await test('all_data_scrap.cjs', process.execPath, ['tests/all_data_scrap.cjs']);
    await Promise.all(Array.from({ length: 3 }, async () => {
        while (concurrent.length) {
            const file = concurrent.shift();
            await test(file, process.execPath, [`tests/${file}`]);
        }
    }));

    for (const mode of ['manage-fields', 'journey', 'all-table', 'upload']) {
        await test(mode, process.execPath, ['tests/qa/workflow_ui.cjs', mode]);
    }
    if (!browserOnly) {
        await test('stock-count-consistency', process.env.PYTHON_BINARY || (process.platform === 'win32' ? 'python' : 'python3'), ['tests/stock_count_consistency.py']);
        await test('live-custody', process.execPath, ['tests/qa/custody-live-e2e.cjs']);
    }
}

main().catch(error => {
    aborted = true;
    console.error(error.message);
    process.exitCode = 1;
}).finally(() => {
    const failures = results.filter(result => !result.passed);
    console.log(`QA ${aborted ? 'incomplete' : 'totals'}: ${results.length - failures.length} passed, ${failures.length} failed`);
    if (failures.length) process.exitCode = 1;
});
