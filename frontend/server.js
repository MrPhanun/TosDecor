/**
 * Tos Decor web client server.
 * - Serves the static storefront + staff workspace from /public
 * - Proxies /api/* to the Laravel backend so the browser stays same-origin (no CORS)
 */
const express = require('express');
const http = require('http');
const path = require('path');

const PORT = process.env.PORT || 3100;
const API = new URL(process.env.API_URL || 'http://127.0.0.1:8100');

const app = express();
app.disable('x-powered-by');
app.use((_req, res, next) => {
  res.setHeader('X-Content-Type-Options', 'nosniff');
  res.setHeader('X-Frame-Options', 'SAMEORIGIN');
  res.setHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
  next();
});

app.use('/api', (req, res) => {
  const proxyReq = http.request(
    { hostname: API.hostname, port: API.port || 80, path: '/api' + req.url, method: req.method, headers: { ...req.headers, host: API.host, accept: 'application/json' } },
    (proxyRes) => { res.writeHead(proxyRes.statusCode, proxyRes.headers); proxyRes.pipe(res); }
  );
  proxyReq.on('error', () => res.status(502).json({ message: 'Cannot reach the shop API. Is the Laravel server running on ' + API.origin + '?' }));
  req.pipe(proxyReq);
});

// let the Tos Decor mobile app (Flutter in Chrome) load product pictures
app.use((_req, res, next) => { res.setHeader('Access-Control-Allow-Origin', '*'); next(); });
app.use(express.static(path.join(__dirname, 'public'), { extensions: ['html'] }));
app.listen(PORT, () => console.log(`Tos Decor  ->  http://localhost:${PORT}   (API: ${API.origin})`));
