const http = require('node:http');

async function startDocumentServer(handle) {
    const server = http.createServer(async (request, response) => {
        try {
            const url = new URL(request.url, 'http://127.0.0.1');
            const chunks = [];
            for await (const chunk of request) chunks.push(chunk);
            const fields = new URLSearchParams(Buffer.concat(chunks).toString());
            const { status = 200, headers = {}, html = '' } = await handle(request.method, url, fields);
            response.writeHead(status, { 'Content-Type': 'text/html; charset=utf-8', ...headers });
            response.end(html);
        } catch (error) {
            console.error(error);
            response.writeHead(500);
            response.end('QA document handler failed');
        }
    });
    await new Promise((resolve, reject) => {
        server.once('error', reject);
        server.listen(0, '127.0.0.1', resolve);
    });
    return {
        origin: `http://127.0.0.1:${server.address().port}`,
        close: () => new Promise(resolve => server.close(resolve)),
    };
}

module.exports = { startDocumentServer };
