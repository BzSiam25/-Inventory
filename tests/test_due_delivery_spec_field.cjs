const fs = require('fs');
const path = require('path');
const assert = require('assert');

const dueTrackingPath = path.join(__dirname, '..', 'js', 'due-tracking.js');
const dueTrackingContent = fs.readFileSync(dueTrackingPath, 'utf8');

console.log('Testing Task 2: Specification field in due-tracking.js...');

assert(
    dueTrackingContent.includes("'specification'") || dueTrackingContent.includes('"specification"'),
    'due-tracking.js must define specification field'
);

assert(
    dueTrackingContent.includes('[unit_specs]'),
    'due-tracking.js must submit specification fields per device'
);

assert(
    /Core i5|RAM|SSD|specification/i.test(dueTrackingContent),
    'due-tracking.js should provide a specification placeholder or label'
);

console.log('PASS: Specification field found in due-tracking.js.');
