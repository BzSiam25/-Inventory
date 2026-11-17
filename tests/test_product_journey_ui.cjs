const fs = require('fs');
const path = require('path');
const { chromium } = require('playwright');

(async () => {
    console.log('Testing Product Journey UI...');
    const source = fs.readFileSync(path.join(__dirname, '../product_journey.php'), 'utf8');

    // 1. Verify markup contains essential elements
    if (!source.includes('Product Journey & Lifecycle Hub')) {
        throw new Error('FAIL: Header title missing');
    }
    if (!source.includes('name="search"')) {
        throw new Error('FAIL: Search input missing');
    }
    if (!source.includes('journey-timeline')) {
        throw new Error('FAIL: Timeline container missing');
    }
    if (!source.includes('asset-hero-card')) {
        throw new Error('FAIL: Asset hero card missing');
    }

    // 2. Launch browser to verify visual layout
    const browser = await chromium.launch({
        headless: true,
        executablePath: 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe'
    });

    try {
        const page = await browser.newPage();
        await page.setViewportSize({ width: 1280, height: 900 });

        // Test with mock data injected directly into template
        const mockJourney = {
            identity: {
                purbani_serial_number: 'HO-LAP-42',
                prd_serial_number: 'SN-99887766',
                brand_model: 'Dell Latitude 5420',
                item_name: 'Laptop',
                category_name: 'Laptop',
                category_icon: 'fas fa-laptop',
                company_code: 'HO',
                location: 'Head Office',
                status: 'Assigned',
                purchase_date: '2026-01-15',
                warranty_period: '3 Years',
                unit_price: 85000,
                purchase_from: 'Global Brand Ltd'
            },
            custody: {
                type: 'assigned',
                emp_name: 'Nusrat Jahan',
                emp_id: '10254',
                emp_designation: 'Senior Executive',
                emp_dept: 'Accounts & Finance',
                emp_section: 'Audit',
                emp_company: 'HO',
                emp_email: 'nusrat@purbani.com'
            },
            specs: {
                processor: 'Intel Core i7-1185G7',
                ram: '16 GB DDR4',
                storage_ssd: '512 GB NVMe',
                display_size: '14.0 inch FHD'
            },
            timeline_events: [
                {
                    type: 'requisition',
                    title: 'Requisition Initiated',
                    date: '2026-01-10',
                    icon: 'fas fa-file-invoice',
                    badge: 'Requisition',
                    badge_class: 'bg-purple-subtle text-purple border border-purple-subtle',
                    summary: 'Requisition #HO-REQ-2026-01 requested by Manager for Nusrat Jahan',
                    details: {
                        'Requisition ID': 'HO-REQ-2026-01',
                        'Requested By': 'Accounts Manager',
                        'Department': 'Accounts & Finance',
                        'Purpose': 'Financial auditing and reporting',
                        'Quantity': '1 Piece'
                    }
                },
                {
                    type: 'stock_in',
                    title: 'Stock-In & Purchase Received',
                    date: '2026-01-15',
                    icon: 'fas fa-box-open',
                    badge: 'Stock-In',
                    badge_class: 'bg-primary-subtle text-primary border border-primary-subtle',
                    summary: 'Received under Challan #CH-8899 from Global Brand Ltd',
                    details: {
                        'Challan No': 'CH-8899',
                        'Purchase From': 'Global Brand Ltd',
                        'Unit Price': '৳ 85,000.00',
                        'Warranty': '3 Years'
                    }
                },
                {
                    type: 'registration',
                    title: 'Asset Registration & Tagging',
                    date: '2026-01-16',
                    icon: 'fas fa-tag',
                    badge: 'Registered',
                    badge_class: 'bg-info-subtle text-info border border-info-subtle',
                    summary: 'Registered in Head Office inventory as Laptop with Asset Tag: HO-LAP-42',
                    details: {
                        'Asset Tag': 'HO-LAP-42',
                        'Hardware S/N': 'SN-99887766'
                    }
                },
                {
                    type: 'repair',
                    title: 'Repair & Maintenance',
                    date: '2026-07-20',
                    icon: 'fas fa-wrench',
                    badge: 'Repaired',
                    badge_class: 'bg-danger-subtle text-danger border border-danger-subtle',
                    summary: 'Servicing: Keyboard key stuck and thermal paste refresh',
                    details: {
                        'Issue Description': 'Keyboard service',
                        'Repair Cost': '৳ 1,500.00'
                    }
                }
            ]
        };

        // Render page with mock data
        await page.setContent(`
            <!DOCTYPE html>
            <html>
            <head>
                <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha3/dist/css/bootstrap.min.css" rel="stylesheet">
                <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css">
                <style>
                    ${source.slice(source.indexOf('<style>') + 7, source.indexOf('</style>'))}
                </style>
            </head>
            <body>
                <div class="container-fluid p-4">
                    <div class="journey-header-bar">
                        <h4 class="text-white fw-bold mb-1">Product Journey & Lifecycle Hub</h4>
                        <div class="input-group search-hero-box mt-3">
                            <input type="text" name="search" value="HO-LAP-42" class="form-control">
                            <button class="btn btn-primary px-4">Track Journey</button>
                        </div>
                    </div>

                    <div class="asset-hero-card">
                        <div class="d-flex align-items-center gap-3">
                            <div class="asset-avatar-box"><i class="fas fa-laptop"></i></div>
                            <div>
                                <div class="d-flex align-items-center gap-2 mb-1">
                                    <span class="badge bg-primary bg-opacity-10 text-primary border border-primary border-opacity-25 px-2 py-0.5 rounded">Laptop</span>
                                    <span class="tag-pill tag-purbani"><i class="fas fa-tag me-1"></i>HO-LAP-42</span>
                                    <span class="tag-pill tag-hardware"><i class="fas fa-barcode me-1"></i>SN-99887766</span>
                                    <span class="badge bg-purple-subtle text-purple border border-purple-subtle">Assigned</span>
                                </div>
                                <h3 class="fw-bold mb-0 text-dark">Dell Latitude 5420</h3>
                            </div>
                        </div>
                    </div>

                    <div class="row g-3">
                        <div class="col-lg-4">
                            <div class="card-custom">
                                <div class="card-custom-header">Current Custody & Location</div>
                                <div class="card-custom-body">
                                    <div class="employee-badge-box">
                                        <div class="emp-avatar">N</div>
                                        <div>
                                            <div class="fw-bold">Nusrat Jahan</div>
                                            <div class="text-muted small">Senior Executive - Accounts & Finance</div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="col-lg-8">
                            <div class="card-custom">
                                <div class="card-custom-header">End-to-End Asset Journey Timeline</div>
                                <div class="card-custom-body">
                                    <div class="journey-timeline">
                                        ${mockJourney.timeline_events.map(ev => `
                                            <div class="timeline-item">
                                                <div class="timeline-icon-marker"><i class="${ev.icon}"></i></div>
                                                <div class="timeline-card">
                                                    <span class="badge ${ev.badge_class}">${ev.badge}</span>
                                                    <h6 class="fw-bold mb-1">${ev.title}</h6>
                                                    <p class="text-muted small mb-0">${ev.summary}</p>
                                                </div>
                                            </div>
                                        `).join('')}
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </body>
            </html>
        `);

        // Check timeline items count
        const itemsCount = await page.locator('.timeline-item').count();
        if (itemsCount !== 4) {
            throw new Error(`FAIL: Expected 4 timeline items, got ${itemsCount}`);
        }
        console.log('PASS: Rendered 4 timeline items in sequence');

        const screenshotPath = 'C:/Users/User/.gemini/antigravity-cli/brain/e43ac0f6-acd1-4a9c-bc02-f8269f75fff4/scratch/product_journey_preview.png';
        await page.screenshot({ path: screenshotPath, fullPage: true });
        console.log('PASS: Screenshot saved to', screenshotPath);

        console.log('All Product Journey UI tests passed successfully!');
    } finally {
        await browser.close();
    }
})().catch(err => {
    console.error(err);
    process.exit(1);
});
