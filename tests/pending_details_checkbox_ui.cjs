const fs = require('fs');

// Verify pending_details.php has checkbox markup and logic
const content = fs.readFileSync('pending_details.php', 'utf8');

if (!content.includes('check-all-units')) {
    console.error('FAIL: check-all-units not found in pending_details.php');
    process.exit(1);
}

if (!content.includes('unit-select-check')) {
    console.error('FAIL: unit-select-check not found in pending_details.php');
    process.exit(1);
}

if (!content.includes('updateCardSelectionState')) {
    console.error('FAIL: updateCardSelectionState not found in pending_details.php');
    process.exit(1);
}

if (!content.includes('btn-save-label')) {
    console.error('FAIL: btn-save-label not found in pending_details.php');
    process.exit(1);
}

console.log('PASS: pending_details checkbox markup and selection script verified.');
