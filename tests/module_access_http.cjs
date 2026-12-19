
const assert = require('node:assert/strict');
const { spawn } = require('node:child_process');
const { php } = require('./qa/runtime.cjs');

async function run() {
    const base = 'http://127.0.0.1:18739';
    const server = spawn(php, ['-S', '127.0.0.1:18739', 'tests/qa/access_gate_fixture.php'], {
        stdio: ['ignore', 'ignore', 'pipe'],
    });
    try {
        await new Promise((resolve, reject) => {
            const timeout = setTimeout(() => reject(Error('PHP server failed to start')), 4000);
            server.stderr.on('data', chunk => {
                if (chunk.toString().includes('Development Server')) {
                    clearTimeout(timeout);
                    resolve();
                }
            });
            server.on('error', error => {
                clearTimeout(timeout);
                reject(error);
            });
        });
        for (const [route, method, status] of [
            ['laptop.php', 'GET', 200],
            ['stock_in.php', 'GET', 403],
            ['due_products.php', 'POST', 403],
            ['company_admins_logs.php', 'GET', 403],
            ['unlisted.php', 'GET', 403],
            ['dashboard.php', 'GET', 200],
            ['requisition_invoice_save.php', 'POST', 403],
        ]) {
            const response = await fetch(base + '/' + route, { method });
            assert.equal(response.status, status, route);
            if (method === 'POST') assert.equal((await response.json()).success, false);
        }

        const guest = await fetch(base + '/Inventory/dashboard.php?guest', { headers: { Accept: 'text/html' } });
        assert.equal(guest.status, 401);
        assert.match(guest.headers.get('cache-control'), /no-store/);
        const html = await guest.text();
        assert.match(html, /role="dialog"/);
        assert.match(html, /You have to login first\./);
        assert.match(html, /href="\/Inventory\/login\.php"/);
        assert.doesNotMatch(html, /Allowed/);

        const backgroundRequest = await fetch(base + '/Inventory/dashboard.php?guest', {
            headers: { Accept: 'application/json' },
        });
        assert.equal(backgroundRequest.status, 401);
        assert.match(backgroundRequest.headers.get('content-type'), /^text\/plain/);
        assert.equal(await backgroundRequest.text(), 'Please sign in to access the inventory.');

        assert.equal((await fetch(base + '/Inventory/login.php?guest')).status, 200);
        console.log('PASS: guest login dialog, background request and public login; existing module permissions.');
    } finally {
        server.kill();
    }
}

run().catch(error => {
    console.error(error);
    process.exitCode = 1;
});
