const fs = require('fs');
const path = require('path');
const assert = require('assert');

const reqPhpPath = path.join(__dirname, '..', 'product_requisition.php');
const editReqPhpPath = path.join(__dirname, '..', 'edit_product_req.php');

const reqContent = fs.readFileSync(reqPhpPath, 'utf8');
const editReqContent = fs.readFileSync(editReqPhpPath, 'utf8');

console.log('Testing Task 1: Requisition Section 3 Brand/Model UI...');

// 1. Check product_requisition.php
assert(
    reqContent.includes('<label class="form-label">Brand/Model</label>') ||
    reqContent.includes('<label class="form-label">Brand / Model</label>'),
    'product_requisition.php must contain Brand/Model label'
);

assert(
    /placeholder="[^"]*(?:Dell|HP|Brand)[^"]*"/i.test(reqContent),
    'product_requisition.php must contain Brand/Model placeholder'
);

// 2. Check edit_product_req.php
assert(
    editReqContent.includes('<label class="form-label">Brand/Model</label>') ||
    editReqContent.includes('<label class="form-label">Brand / Model</label>'),
    'edit_product_req.php must contain Brand/Model label'
);

console.log('PASS: Requisition UI contains Brand/Model labels and placeholders.');
