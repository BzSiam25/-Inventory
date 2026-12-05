const fs = require('node:fs');

const xamppPhp = 'C:/xampp/php/php.exe';
const edge = 'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe';

exports.php = process.env.PHP_BINARY || (fs.existsSync(xamppPhp) ? xamppPhp : 'php');
exports.browserExecutable = process.env.BROWSER_EXECUTABLE || (fs.existsSync(edge) ? edge : undefined);
