const fs = require('fs');
const os = require('os');
const path = require('path');
const {chromium} = require('playwright');
const {startDocumentServer} = require('./qa/document-server.cjs');

(async () => {
    const browser = await chromium.launch({headless:true, executablePath:require('./qa/runtime.cjs').browserExecutable});
    let server;
    try {
        const page = await browser.newPage({viewport:{width:1366,height:900}});
        const html = fs.readFileSync(path.join(os.tmpdir(), 'inventory-service-form.html'), 'utf8');
        const printHtml = fs.readFileSync(path.join(os.tmpdir(), 'inventory-service-print.html'), 'utf8');
        server = await startDocumentServer((method, url, fields) => {
            if (url.pathname === '/print_service_req.php') return { html: printHtml };
            if (url.pathname !== '/service_requisition.php') return { status: 404 };
            if (method !== 'POST') return { html };
            if (!fields.get('csrf') || !fields.get('items[0][item_name]') || !fields.get('items[0][purpose_reason]')) {
                throw Error('Save omitted required fields');
            }
            return { status: 303, headers: { Location: '/print_service_req.php?req_id=HO-Service-2026-01' } };
        });
        await page.route('**/*', async route => {
            const url = new URL(route.request().url());
            if (url.pathname === '/service_requisition.php' && url.searchParams.has('lookup')) {
            const lookup = url.searchParams.get('lookup');
            const employeeId = url.searchParams.get('q');
            if(['employee','employee_assets'].includes(lookup)&&employeeId==='111')await new Promise(resolve=>setTimeout(resolve,700));
            if(['employee','employee_assets'].includes(lookup)&&employeeId==='99999')return route.fulfill({status:422,contentType:'application/json',body:JSON.stringify({success:false,message:'Employee not found in this company.'})});
            const employee={name:'Fixture User '+employeeId,designation:'Officer',department:'IT',section:'IT',date_of_joining:'2023-01-01'};
            const assignedAsset={id:employeeId==='456'?92:91,item_name:employeeId==='456'?'Laptop':'Scanner',brand_model:employeeId==='456'?'Dell Latitude':'Canon Lide 120',category_display:'Laptop',purbani_serial_number:employeeId==='456'?'HO-LTP-92':'HO-SCN-91',prd_serial_number:employeeId==='456'?'SN-92':'SN-91',present_condition:'Good',emp_id:employeeId,employee_name:employee.name};
            const data = lookup === 'employee_assets'
                ? {success:true,employee,assets:employeeId==='00000'?[]:[assignedAsset]}
                : lookup === 'employee'
                    ? {success:true,employee}
                    : {success:true,assets:[{id:91,item_name:'Scanner',brand_model:'Canon Lide 120',purbani_serial_number:'HO-SCN-91',prd_serial_number:'SN-91',emp_id:'123',employee_name:'Fixture User'}]};
            return route.fulfill({contentType:'application/json',body:JSON.stringify(data)});
            }
            if(url.hostname==='cdn.jsdelivr.net'&&url.pathname.endsWith('bootstrap.min.css'))return route.fulfill({contentType:'text/css',body:fs.readFileSync(path.join(os.tmpdir(),'inventory-service-bootstrap.css'))});
            if(url.pathname.startsWith('/img/')){const local=path.join(process.cwd(),url.pathname.slice(1));if(fs.existsSync(local))return route.fulfill({contentType:'image/png',body:fs.readFileSync(local)});}
            if (url.origin === server.origin && ['/print_service_req.php', '/service_requisition.php'].includes(url.pathname)) return route.continue();
            if (url.pathname.startsWith('/js/') || url.pathname.startsWith('/css/')) {
                const local = path.join(process.cwd(), url.pathname.slice(1));
                if (fs.existsSync(local)) return route.fulfill({contentType:url.pathname.endsWith('.css')?'text/css':'text/javascript',body:fs.readFileSync(local)});
            }
            return route.fulfill({body:''});
        });
        const errors = [];
        page.on('pageerror', error => errors.push(error.message));
        await page.goto(server.origin + '/service_requisition.php');
        await page.locator('.service-item').waitFor();
        if((await page.locator('.service-heading').boundingBox()).y>100)throw Error('Form starts below sidebar');
        await page.locator('[name="emp_id"]').fill('12345');
        await page.waitForFunction(()=>document.querySelector('[name="requested_by"]').value==='Fixture User 12345');
        for(const [field,value] of Object.entries({designation:'Officer',department:'IT',section:'IT',emp_join_date:'2023-01-01'})){
            if(await page.locator(`[name="${field}"]`).inputValue()!==value)throw Error('Automatic requester field missing: '+field);
        }
        await page.locator('[name="emp_id"]').fill('111');
        await page.locator('[name="emp_id"]').press('Enter');
        await page.locator('[name="emp_id"]').fill('222');
        await page.waitForFunction(()=>document.querySelector('[name="requested_by"]').value==='Fixture User 222');
        await page.waitForTimeout(750);
        if(await page.locator('[name="requested_by"]').inputValue()!=='Fixture User 222')throw Error('Old lookup overwrote current requester');
        await page.locator('[name="emp_id"]').fill('99999');
        await page.getByText('Employee not found in this company.',{exact:true}).waitFor();
        if(await page.locator('[name="department"]').inputValue()!=='')throw Error('Invalid ID retained previous requester');
        await page.locator('[name="emp_id"]').fill('12345');
        await page.waitForFunction(()=>document.querySelector('[name="requested_by"]').value==='Fixture User 12345');
        if (await page.locator('[name="department"]').inputValue() !== 'IT') throw new Error('Requester department not filled');
        await page.getByRole('button',{name:'Find Device',exact:true}).click();
        await page.locator('[data-results] option[value="91"]').waitFor({state:'attached'});
        await page.locator('[data-results]').selectOption('91');
        await page.waitForFunction(()=>document.querySelector('[name="items[0][user_required_for]"]').value==='Fixture User 123');
        if (await page.locator('[name="items[0][asset_id]"]').inputValue() !== '91' || await page.locator('[name="items[0][beneficiary_department]"]').inputValue() !== 'IT' || await page.locator('[name="items[0][beneficiary_designation]"]').inputValue() !== 'Officer') throw new Error('Selected asset or device user details missing');
        await page.locator('[name="items[0][beneficiary_emp_id]"]').fill('456');
        await page.waitForFunction(()=>document.querySelector('[name="items[0][user_required_for]"]').value==='Fixture User 456');
        if(await page.locator('[name="items[0][beneficiary_section]"]').inputValue()!=='IT')throw Error('Device user ID did not fill section');
        await page.locator('[data-assigned-devices]').selectOption('92');
        await page.waitForFunction(()=>document.querySelector('[name="items[0][asset_id]"]').value==='92');
        if(await page.locator('[name="items[0][item_name]"]').inputValue()!=='Laptop Dell Latitude')throw Error('Assigned device selection did not fill the item details');
        if(!await page.getByText('Asset tag: HO-LTP-92',{exact:false}).count())throw Error('Selected assigned device details were not shown');
        await page.locator('[name="items[0][beneficiary_emp_id]"]').fill('00000');
        await page.waitForFunction(()=>document.querySelector('[name="items[0][user_required_for]"]').value==='Fixture User 00000');
        if(await page.locator('[name="items[0][asset_id]"]').inputValue()!=='0')throw Error('Changing device user retained an asset assigned to the previous employee');
        if(await page.locator('[name="requested_by"]').inputValue()!=='Fixture User 12345')throw Error('Device user lookup replaced requester');
        await page.locator('[name="items[0][beneficiary_emp_id]"]').fill('456');
        await page.waitForFunction(()=>document.querySelector('[name="items[0][user_required_for]"]').value==='Fixture User 456');
        await page.locator('[data-assigned-devices]').selectOption('92');
        if (!await page.locator('[name="items[0][quantity]"]').evaluate(input=>input.readOnly)) throw new Error('Linked device allows multiple units');
        await page.locator('[name="items[0][purpose_reason]"]').fill('Old motherboard damaged');
        await page.getByRole('button',{name:'+ Add Item',exact:true}).click();
        if (await page.locator('.service-item').count() !== 2) throw new Error('Add item failed');
        await page.locator('.service-item').last().getByRole('button',{name:'Remove',exact:true}).click();
        await page.locator('[name="required_type"]').selectOption('Others');
        if (!await page.locator('[name="other_type"]').evaluate(input=>input.required)) throw new Error('Other type missing validation');
        await page.locator('[name="required_type"]').selectOption('Hardware');
        await page.locator('.service-main').evaluate(element=>{element.scrollTop=element.scrollHeight;});
        const menuBounds=await page.locator('#mainSidebar').boundingBox();
        if(Math.abs(menuBounds.y)>1||Math.abs(menuBounds.height-900)>1)throw new Error('Sidebar moves or loses viewport height when form scrolls');
        const formScroll=await page.locator('.service-main').evaluate(element=>element.scrollTop);
        await page.locator('#mainSidebar').evaluate(element=>{element.scrollTop=element.scrollHeight;});
        if(await page.locator('.service-main').evaluate(element=>element.scrollTop)!==formScroll)throw new Error('Menu scroll changes form position');
        await page.screenshot({path:path.join(os.tmpdir(),'inventory-service-form.png'),fullPage:true});
        await page.setViewportSize({width:390,height:844});
        if (await page.evaluate(()=>document.documentElement.scrollWidth>window.innerWidth+2)) throw new Error('Mobile form overflows');
        await page.setViewportSize({width:900,height:1200});
        await page.getByRole('button',{name:'Save & Print',exact:true}).click();
        await page.waitForURL('**/print_service_req.php?req_id=HO-Service-2026-01');
        await page.screenshot({path:path.join(os.tmpdir(),'inventory-service-print-screen.png'),fullPage:true});
        if(!await page.locator('.header-table').count()||!await page.locator('.form-table').count()||!await page.getByText('SECTION 2 – Beneficiary Details',{exact:false}).count())throw Error('Print page does not use the standard requisition layout');
        await page.emulateMedia({media:'print'});
        if(!await page.locator('.hide-on-print').first().isHidden())throw Error('Beneficiary section did not follow the standard printed layout');
        if(!await page.getByText('Repair motherboard',{exact:true}).count())throw new Error('Saved service details missing from print');
        await page.screenshot({path:path.join(os.tmpdir(),'inventory-service-print.png'),fullPage:true});
        if (errors.length) throw new Error(errors.join('\n'));
        console.log('PASS: real rendered service form, requester and asset lookup, item controls, validation and mobile width.');
    } finally {
        await browser.close();
        if (server) await server.close();
    }
})().catch(error => { console.error(error.message); process.exit(1); });
