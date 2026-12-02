const fs = require('fs');
const path = require('path');

console.log('Testing Journey Integration across pages...');

// 1. Check sidebar.php
const sidebar = fs.readFileSync(path.join(__dirname, '../sidebar.php'), 'utf8');
if (!/<a href="product_journey\.php"(?:(?!<\/a>)[\s\S])*?<span>Product History<\/span>/.test(sidebar)) {
    console.error('FAIL: sidebar.php missing the Product History link to Product Journey');
    process.exit(1);
}
console.log('PASS: sidebar.php links Product History to Product Journey');

// 2. Check stock_in_details.php
const stockIn = fs.readFileSync(path.join(__dirname, '../stock_in_details.php'), 'utf8');
if (!stockIn.includes('product_journey.php?search=')) {
    console.error('FAIL: stock_in_details.php missing product_journey link');
    process.exit(1);
}
console.log('PASS: stock_in_details.php contains Product Journey link');

// 3. Check purchase_history.php
const purchaseHist = fs.readFileSync(path.join(__dirname, '../purchase_history.php'), 'utf8');
if (!purchaseHist.includes('product_journey.php?search=')) {
    console.error('FAIL: purchase_history.php missing product_journey link');
    process.exit(1);
}
console.log('PASS: purchase_history.php contains Product Journey link');

// 4. Check category_template.php
const catTemplate = fs.readFileSync(path.join(__dirname, '../category_template.php'), 'utf8');
if (!catTemplate.includes('product_journey.php?search=')) {
    console.error('FAIL: category_template.php missing product_journey link');
    process.exit(1);
}
console.log('PASS: category_template.php contains Product Journey link');

console.log('All Journey Integration checks passed successfully!');
