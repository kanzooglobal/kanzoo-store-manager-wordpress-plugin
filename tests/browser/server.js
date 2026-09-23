// Throwaway static + mock-REST server so the real portal can run in a browser.
const http = require('http');
const fs = require('fs');
const path = require('path');
const { execFileSync } = require('child_process');
const productsMock = require('./products-mock.js');

const PLUGIN = path.resolve(__dirname, '..', '..');
const SCRATCH = __dirname;

const TYPES = { '.css':'text/css', '.js':'text/javascript', '.svg':'image/svg+xml', '.html':'text/html; charset=utf-8', '.json':'application/json' };

const dashboard = {
  data: {
    stats: { products: 128, ordersToFulfil: 7, lowStock: 4, outOfStock: 2 },
    revenue: productsMock.headline('last_30_days'),
    canSeeOrders: true,
    canSeeInventory: true,
    recentOrders: [
      { id: 1048, number: '1048', customer: 'John Smith', date: '2026-09-21T14:12:00+00:00', total: 245.5, status: 'processing', statusLabel: 'Processing' },
      { id: 1047, number: '1047', customer: 'Amanda Lee', date: '2026-09-21T09:02:00+00:00', total: 118, status: 'completed', statusLabel: 'Completed' },
      { id: 1046, number: '1046', customer: '<img src=x onerror=alert(1)>', date: '2026-09-20T17:40:00+00:00', total: 397.25, status: 'on-hold', statusLabel: 'On hold' },
      { id: 1045, number: '1045', customer: 'Guest', date: '2026-09-20T11:15:00+00:00', total: 62, status: 'failed', statusLabel: 'Failed' }
    ],
    inventoryAlerts: [
      { id: 12, parentId: 10, name: 'Classic T-Shirt — Black, M', sku: 'CT-BLK-M', quantity: 2, status: 'instock', image: '', severity: 'low' },
      { id: 22, parentId: 0, name: 'Leather Wallet', sku: 'LW-BRN', quantity: 0, status: 'outofstock', image: '', severity: 'out' }
    ]
  },
  meta: { generatedAt: new Date().toISOString() }
};

const profile = {
  data: { id: 7, username: 'sarah', firstName: 'Sarah', lastName: 'Hale', displayName: 'Sarah Hale', email: 'sarah@example.com', avatar: '', roleLabel: 'Store Manager', isAdmin: false }
};

// Several copies of the harness can run side by side on different ports.
const PORT = Number(process.env.KZSM_PORT || 8765);

const API_PREFIX = '/wp-json/kanzoo-store-manager/v1/';

http.createServer(async (req, res) => {
  const url = new URL(req.url, `http://localhost:${PORT}`);
  const p = url.pathname;

  if (p.startsWith(API_PREFIX) && p !== API_PREFIX + 'dashboard' && !p.startsWith(API_PREFIX + 'profile')) {
    const route = p.slice(API_PREFIX.length).replace(/\/$/, '');
    let body = {};

    if (req.method !== 'GET' && req.method !== 'DELETE') {
      const chunks = [];
      for await (const chunk of req) chunks.push(chunk);
      const raw = Buffer.concat(chunks).toString('utf8');
      // A file upload is multipart, not JSON; the mock reads the parts itself.
      if (raw) { try { body = JSON.parse(raw); } catch (e) { body = { __raw: raw }; } }
    }

    if (route === '__reset') { productsMock.reset(); res.writeHead(200, {'Content-Type':'application/json'}); return res.end('{"data":{"reset":true}}'); }

    const handled = productsMock.handle(req.method, route, url.searchParams, body);

    if (handled) {
      res.writeHead(handled.status, {'Content-Type':'application/json'});
      return res.end(JSON.stringify(handled.payload));
    }

    res.writeHead(404, {'Content-Type':'application/json'});
    return res.end(JSON.stringify({ code: 'rest_no_route', message: 'No route was found matching the URL.', data: { status: 404 } }));
  }

  if (p.startsWith('/wp-json/kanzoo-store-manager/v1/dashboard')) {
    res.writeHead(200, {'Content-Type':'application/json'});
    return res.end(JSON.stringify(dashboard));
  }
  if (p.startsWith('/wp-json/kanzoo-store-manager/v1/profile')) {
    res.writeHead(200, {'Content-Type':'application/json'});
    return res.end(JSON.stringify(profile));
  }
  if (p.startsWith('/plugin/')) {
    const file = path.join(PLUGIN, p.replace('/plugin/', ''));
    if (fs.existsSync(file) && fs.statSync(file).isFile()) {
      res.writeHead(200, {'Content-Type': TYPES[path.extname(file)] || 'application/octet-stream'});
      return res.end(fs.readFileSync(file));
    }
    res.writeHead(404); return res.end('not found');
  }
  if (p === '/manage' || p.startsWith('/manage/')) {
    const portalPath = p.replace(/^\/manage/, '') || '/';
    let html;
    try {
      // ?accent= renders the portal under a chosen brand colour, so a suite can
      // check the promise that branding cannot make the portal unreadable
      // against the colours most likely to break it.
      const accent = /^#[0-9a-fA-F]{3,6}$/.test(url.searchParams.get('accent') || '') ? url.searchParams.get('accent') : '';
      html = execFileSync('php', [path.join(SCRATCH, 'wp-shim.php'), portalPath], {
        encoding: 'utf8',
        env: { ...process.env, KZSM_TEST_ACCENT: accent },
      });
    } catch (e) {
      res.writeHead(500); return res.end(String(e));
    }
    res.writeHead(200, {'Content-Type':'text/html; charset=utf-8'});
    return res.end(html);
  }
  res.writeHead(404, {'Content-Type':'text/html'});
  res.end('<h1>not the portal</h1>');
}).listen(PORT, () => console.log(`listening on ${PORT}`));
