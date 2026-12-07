const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const { execFileSync } = require('node:child_process');
const { chromium } = require('playwright');

const root = path.join(__dirname, '..');
const xampp = 'C:/xampp/php/php.exe';
const php = process.env.PHP_BINARY || (fs.existsSync(xampp) ? xampp : 'php');
const edge = 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe';
const executablePath = process.env.BROWSER_EXECUTABLE || (fs.existsSync(edge) ? edge : undefined);

async function run() {
    const fixture = (...args) => JSON.parse(execFileSync(php, [path.join(__dirname, 'render_product_journey_fixture.php'), ...args], {
        cwd: root, encoding: 'utf8', maxBuffer: 1024 * 1024,
    }));
    const { html, tag } = fixture();
    const historical = fixture('--old-tag');
    const reused = fixture('--reused-tag');
    const pages = new Map([[tag, html], [historical.oldTag, historical.html], [reused.oldTag, reused.html]]);

    const browser = await chromium.launch({ headless: true, executablePath });
    try {
        const page = await browser.newPage({ viewport: { width: 1280, height: 900 } });
        await page.clock.install();
        const errors = [];
        page.on('pageerror', error => errors.push(error.message));
        let liveCustody = null;
        await page.route('**/*', async route => {
            const url = new URL(route.request().url());
            if (url.origin !== 'http://journey-qa.test') return route.fulfill({ body: '' });
            if (url.pathname === '/product_journey.php') {
                if (url.searchParams.has('live_custody')) {
                    return route.fulfill(liveCustody
                        ? { json: liveCustody }
                        : { status: 503, json: {} });
                }
                return route.fulfill({ contentType: 'text/html; charset=utf-8', body: pages.get(url.searchParams.get('search')) || html });
            }
            if (['/css/product_journey.css', '/js/product_journey.js'].includes(url.pathname)) {
                return route.fulfill({ path: path.join(root, url.pathname.slice(1)) });
            }
            return route.fulfill({ body: '' });
        });
        await page.goto('http://journey-qa.test/product_journey.php?search=' + encodeURIComponent(tag));
        await page.getByRole('heading', { name: 'Product Journey', exact: true }).waitFor();
        assert.equal(await page.locator('input[name="search"]').inputValue(), tag);
        assert.match(await page.locator('.asset-hero-card').innerText(), /QA Journey Laptop/);
        assert.equal(await page.getByRole('dialog', { name: 'Asset transferred' }).count(), 0);

        const timeline = page.locator('#journey-panel-journey');
        assert.equal(await timeline.isVisible(), true);
        assert.deepEqual(await timeline.locator('.journey-usage-notes li').allTextContents(), [
            'QA first usage note',
            'QA second usage note',
        ]);
        const titles = await timeline.locator('.timeline-card h6').allTextContents();
        assert.deepEqual(titles.slice(0, 5), ['Asset Registration', 'Return to IT', 'Stock Reassignment', 'Internal Transfer', 'Office Transfer']);
        const office = timeline.locator('.timeline-card').filter({ has: page.getByRole('heading', { name: 'Office Transfer', exact: true }) });
        const officeFrom = office.getByRole('region', { name: 'From', exact: true });
        const officeTo = office.getByRole('region', { name: 'To', exact: true });
        for (const value of ['HO', 'QA Internal Recipient', '99000002', 'QA Officer', 'QA Section', 'QA Department', '02 Oct 2026', '05 Oct 2026', '3 days']) {
            assert.equal(await officeFrom.getByText(value, { exact: true }).count(), 1, `Office From card is missing ${value}`);
        }
        for (const value of ['KTL', 'QA Office Recipient', '99000003', 'QA Office Officer', 'QA Office Section', 'QA Office Department', '05 Oct 2026']) {
            assert.equal(await officeTo.getByText(value, { exact: true }).count(), 1, `Office To card is missing ${value}`);
        }
        const desktopFrom = await officeFrom.boundingBox();
        const desktopTo = await officeTo.boundingBox();
        assert.ok(Math.abs(desktopFrom.y - desktopTo.y) < 1 && desktopTo.x > desktopFrom.x, 'Desktop cards should be side by side');
        const reassignment = timeline.locator('.timeline-card').filter({ has: page.getByRole('heading', { name: 'Stock Reassignment', exact: true }) });
        const stockFrom = reassignment.getByRole('region', { name: 'From', exact: true });
        const stockTo = reassignment.getByRole('region', { name: 'To', exact: true });
        assert.equal(await stockFrom.getByText('IT Store', { exact: true }).count(), 1);
        assert.equal(await stockFrom.getByText('Same day', { exact: true }).count(), 1);
        for (const value of ['QA Stock Recipient', '99000004', 'QA Stock Officer', 'QA Stock Section', 'QA Stock Department']) {
            assert.equal(await stockTo.getByText(value, { exact: true }).count(), 1, `Stock Reassignment To card is missing ${value}`);
        }
        const returned = timeline.locator('.timeline-card').filter({ has: page.getByRole('heading', { name: 'Return to IT', exact: true }) });
        const heldFrom = returned.getByText('Held From', { exact: true });
        assert.equal(await heldFrom.locator('xpath=following-sibling::dd').innerText(), 'Not recorded');

        const initialCustody = page.waitForResponse(response => response.url().includes('live_custody='));
        await page.getByRole('tab', { name: 'Asset Details' }).click();
        await initialCustody;
        const details = page.locator('#journey-panel-details');
        assert.match(await details.innerText(), /QA Office Recipient/);
        assert.match(await details.innerText(), /QA CPU/);
        assert.equal(await timeline.isVisible(), false);
        const received = details.locator('#journeyCustodyReceivedOn time');
        assert.equal(await received.getAttribute('datetime'), '2026-10-05');
        const card = details.locator('#journeyCustodyCard');
        liveCustody = {
            html: (await card.innerHTML()).replaceAll('2026-10-05', '2026-10-08')
                .replace('05 Oct 2026', '08 Oct 2026').replace('QA Office Recipient', 'QA New Recipient'),
            holder: 'QA New Recipient',
        };
        await page.clock.fastForward(10000);
        await details.getByText('08 Oct 2026', { exact: true }).waitFor();
        assert.equal(await received.getAttribute('datetime'), '2026-10-08');
        assert.match(await card.innerText(), /QA New Recipient/);
        assert.equal(await page.locator('#journeyCustodyOverview').innerText(), 'QA New Recipient');
        await page.getByRole('tab', { name: 'Journey', exact: true }).click();
        assert.equal(await timeline.locator('.journey-usage-notes').isVisible(), true);
        await page.setViewportSize({ width: 390, height: 844 });
        const mobileFrom = await officeFrom.boundingBox();
        const mobileTo = await officeTo.boundingBox();
        assert.ok(mobileTo.y >= mobileFrom.y + mobileFrom.height, 'Mobile cards should stack');
        assert.ok(mobileTo.x + mobileTo.width <= 390, 'Transfer card should fit the mobile viewport');
        assert.deepEqual(errors, []);

        liveCustody = null;
        await page.emulateMedia({ reducedMotion: 'no-preference' });
        await page.goto('http://journey-qa.test/product_journey.php?search=' + encodeURIComponent(historical.oldTag));
        const notice = page.getByRole('dialog', { name: 'Asset transferred' });
        await notice.waitFor();
        assert.equal(await notice.evaluate(dialog => getComputedStyle(dialog).animationName), 'journey-retag-enter');
        await notice.evaluate(dialog => Promise.all(dialog.getAnimations().map(animation => animation.finished)));
        for (const [width, height] of [[390, 844], [1280, 900], [320, 280]]) {
            await page.setViewportSize({ width, height });
            const box = await notice.boundingBox();
            assert.ok(Math.abs(box.x + box.width / 2 - width / 2) < 1, 'Popup must be horizontally centered');
            assert.ok(Math.abs(box.y + box.height / 2 - height / 2) < 1, 'Popup must be vertically centered');
            const source = await notice.locator('.journey-retag-source').boundingBox();
            const destination = await notice.locator('.journey-retag-destination').boundingBox();
            if (width > 410) {
                assert.ok(box.width <= 461 && box.height < 280, `Desktop popup should stay compact (got ${box.width} × ${box.height})`);
                assert.ok(destination.x > source.x + source.width, 'Destination should sit beside the previous tag on desktop');
            } else {
                assert.ok(destination.y > source.y + source.height, 'Destination should sit below the previous tag on mobile');
            }
        }
        await page.emulateMedia({ reducedMotion: 'reduce' });
        assert.equal(await notice.evaluate(dialog => getComputedStyle(dialog).animationName), 'none');
        await page.setViewportSize({ width: 390, height: 844 });
        assert.equal(await notice.getByText(historical.oldTag, { exact: true }).count(), 1);
        assert.equal(await notice.locator('[data-current-office]').innerText(), 'KTL');
        assert.equal(await notice.locator('[data-current-tag]').innerText(), historical.tag);
        liveCustody = { html: '', holder: 'QA New Recipient', current_asset: { company: 'STML', tag: 'STML-UI-LATEST' } };
        await page.clock.fastForward(10000);
        await notice.getByText('STML-UI-LATEST', { exact: true }).waitFor();
        assert.equal(await notice.locator('[data-current-office]').innerText(), 'STML');
        await notice.getByRole('button', { name: 'View Journey' }).click();
        await notice.waitFor({ state: 'hidden' });
        const registration = timeline.locator('.timeline-card').filter({ has: page.getByRole('heading', { name: 'Asset Registration', exact: true }) });
        assert.equal(await registration.getByText('HO', { exact: true }).count(), 1);
        assert.equal(await registration.getByText(historical.oldTag, { exact: true }).count(), 1);
        assert.equal(await registration.getByText('Not recorded', { exact: true }).count(), 1);
        await page.goto('http://journey-qa.test/product_journey.php?search=' + encodeURIComponent(historical.oldTag));
        await notice.getByRole('button', { name: 'Close', exact: true }).click();
        await notice.waitFor({ state: 'hidden' });
        await page.goto('http://journey-qa.test/product_journey.php?search=' + encodeURIComponent(reused.oldTag));
        const choices = page.getByRole('link', { name: 'View Journey' });
        assert.equal(await choices.count(), 2, 'A reused tag must list both devices');
        assert.ok((await choices.first().getAttribute('href')).includes('asset='));
        assert.notEqual(await choices.first().getAttribute('href'), await choices.last().getAttribute('href'));

        for (const [repairFirst, expected] of [
            [false, ['Internal Transfer', 'Repair & Maintenance', 'Office Transfer']],
            [true, ['Repair & Maintenance', 'Internal Transfer', 'Office Transfer']],
        ]) {
            liveCustody = null;
            const scenario = fixture('--ho-lp-140', ...(repairFirst ? ['--repair-first'] : []));
            assert.equal(scenario.oldTag, 'HO-LP-140');
            pages.set(scenario.oldTag, scenario.html);
            await page.goto('http://journey-qa.test/product_journey.php?search=HO-LP-140');
            await notice.getByRole('button', { name: 'View Journey' }).click();
            const sameDay = timeline.locator('.timeline-card').filter({ has: page.locator('time[datetime^="2026-10-05T"]') });
            assert.deepEqual(await sameDay.locator('h6').allTextContents(), expected);
            const times = await sameDay.locator('time').evaluateAll(nodes => nodes.map(node => node.dateTime));
            assert.deepEqual(times, (repairFirst ? ['08:00:00', '09:00:00', '11:00:00'] : ['09:00:00', '10:00:00', '11:00:00'])
                .map(time => '2026-10-05T' + time));
            const backdated = timeline.locator('.timeline-card').filter({ hasText: 'QA backdated repair' });
            assert.equal(await backdated.locator('time').getAttribute('datetime'), '2026-10-04');
            assert.match(await backdated.innerText(), /Recorded at 06 Oct 2026, 15:00:00/);
            const eventDates = await timeline.locator('.timeline-card time').evaluateAll(nodes => nodes.map(node => node.dateTime));
            assert.ok(eventDates.indexOf('2026-10-04') < eventDates.indexOf(times[0]));
        }
        for (const category of ['Laptop', 'Printer']) {
            const registered = fixture('--registration-user', ...(category === 'Printer' ? ['--printer'] : []));
            pages.set(registered.tag, registered.html);
            await page.goto('http://journey-qa.test/product_journey.php?search=' + encodeURIComponent(registered.tag));
            for (const value of [category, 'QA Original Stock User', '00990001', 'QA Original Designation',
                'QA Original Section', 'QA Original Department', 'Head Office']) {
                assert.equal(await registration.getByText(value, { exact: true }).count(), 1, `${category}: missing ${value}`);
            }
            assert.doesNotMatch(await registration.innerText(), /QA Later Stock User|QA Office Recipient/);
        }

        const blank = fixture('--ho-dc-22');
        assert.equal(blank.oldTag, 'HO-DC-22');
        pages.set(blank.oldTag, blank.html);
        await page.goto('http://journey-qa.test/product_journey.php?search=HO-DC-22');
        await notice.getByRole('button', { name: 'View Journey' }).click();
        assert.equal(await registration.getByText('HO-DC-22', { exact: true }).count(), 1);
        assert.equal(await timeline.getByRole('heading', { name: 'Requisition Initiated' }).count(), 0);
        assert.doesNotMatch(await timeline.innerText(), /QA unrelated purpose/);

        const linked = fixture('--linked-requisition');
        pages.set(linked.tag, linked.html);
        await page.goto('http://journey-qa.test/product_journey.php?search=' + encodeURIComponent(linked.tag));
        const requisition = timeline.locator('.timeline-card').filter({
            has: page.getByRole('heading', { name: 'Requisition Initiated', exact: true }),
        });
        assert.equal(await requisition.getByText(linked.requisitionId, { exact: true }).count(), 1);
        assert.equal(await requisition.getByText('QA verified item purpose', { exact: true }).count(), 1);
        assert.doesNotMatch(await requisition.innerText(), /QA unrelated purpose/);
        assert.equal(await timeline.locator('.timeline-card h6').first().innerText(), 'Requisition Initiated');
        assert.deepEqual(errors, []);
        console.log('PASS: Product Journey lifecycle and registration; HO-DC-22 blank requisition match rejected; valid linked requisition and exact item shown; fixtures rolled back.');
    } finally {
        await browser.close();
    }
}

run().catch(error => {
    console.error(error);
    process.exitCode = 1;
});
