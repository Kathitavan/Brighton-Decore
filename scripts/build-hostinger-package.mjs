// scripts/build-hostinger-package.mjs
// Assembles the Hostinger Premium deployment directory (hostinger-deploy/)
import fs from 'fs';
import path from 'path';
import { fileURLToPath } from 'url';

const __filename = fileURLToPath(import.meta.url);
const __dirname = path.dirname(__filename);
const rootDir = path.resolve(__dirname, '..');

const distDir = path.join(rootDir, 'dist');
const backendPublicApi = path.join(rootDir, 'backend', 'public_api');
const backendPrivate = path.join(rootDir, 'backend', 'private');
const databaseDir = path.join(rootDir, 'database');
const outDir = path.join(rootDir, 'hostinger-deploy');

if (!fs.existsSync(distDir)) {
  console.error('Error: dist/ not found. Run "npm run build" first.');
  process.exit(1);
}

// Clean previous package
if (fs.existsSync(outDir)) {
  fs.rmSync(outDir, { recursive: true, force: true });
}

const publicHtmlOut = path.join(outDir, 'public_html');
const apiOut = path.join(publicHtmlOut, 'api');
const privateOut = path.join(outDir, 'brighton_private');
const dbOut = path.join(outDir, 'database');

fs.mkdirSync(publicHtmlOut, { recursive: true });
fs.mkdirSync(apiOut, { recursive: true });
fs.mkdirSync(privateOut, { recursive: true });
fs.mkdirSync(dbOut, { recursive: true });

// 1. Copy compiled Vite frontend + public assets (.htaccess, robots.txt, sitemap.xml, favicon.png)
fs.cpSync(distDir, publicHtmlOut, { recursive: true });

// 2. Copy PHP API endpoints into public_html/api/
fs.cpSync(backendPublicApi, apiOut, { recursive: true });

// 3. Copy private PHP core, vendor/phpmailer, .env.example, storage/logs into brighton_private/
// Explicitly skip any local .env or *.log files so secrets are never packaged
fs.cpSync(backendPrivate, privateOut, {
  recursive: true,
  filter: (src) => {
    const base = path.basename(src);
    if (base === '.env' || base.endsWith('.log')) return false;
    return true;
  },
});

// Ensure empty logs dir exists with .htaccess protection
const logsOut = path.join(privateOut, 'storage', 'logs');
fs.mkdirSync(logsOut, { recursive: true });

// 4. Copy SQL database schema
fs.cpSync(databaseDir, dbOut, { recursive: true });

// 5. Also include .env.example at root of deploy package for quick reference
fs.copyFileSync(path.join(rootDir, '.env.example'), path.join(outDir, '.env.example'));

console.log('✅ Hostinger deployment package created at: hostinger-deploy/');
console.log('   ├── public_html/        (upload contents into Hostinger public_html/)');
console.log('   │   ├── index.html, assets/, favicon.png, robots.txt, sitemap.xml, .htaccess');
console.log('   │   └── api/            (PHP 8.2+ REST endpoints + .htaccess)');
console.log('   ├── brighton_private/   (upload OUTSIDE public_html/, next to public_html/)');
console.log('   │   └── .env.example, config/, src/, vendor/phpmailer/, storage/logs/');
console.log('   └── database/           (import schema.sql in phpMyAdmin)');
