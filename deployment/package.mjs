import { cpSync, existsSync, mkdirSync, mkdtempSync, readdirSync, rmSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { dirname, join, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { spawnSync } from 'node:child_process';

const root = resolve(dirname(fileURLToPath(import.meta.url)), '..');
const output = resolve(process.argv[2] || join(tmpdir(), `zyh-release-${Date.now()}`));
if (output === root || output.startsWith(root + '\\') || output.startsWith(root + '/')) {
    throw new Error('Output must be outside the project to avoid recursive copies.');
}
if (existsSync(output)) throw new Error('Output already exists; choose a new directory.');
if (!existsSync(join(root, 'public/build/manifest.json'))) throw new Error('Run npm ci and npm run build first.');
const staging = mkdtempSync(join(tmpdir(), 'zyh-package-'));
try {
    for (const name of ['app', 'config', 'lang', 'resources', 'routes']) cpSync(join(root, name), join(staging, name), { recursive: true });
    mkdirSync(join(staging, 'bootstrap'), { recursive: true });
    for (const name of readdirSync(join(root, 'bootstrap'))) {
        if (name !== 'cache') cpSync(join(root, 'bootstrap', name), join(staging, 'bootstrap', name), { recursive: true });
    }
    cpSync(join(root, 'database/migrations'), join(staging, 'database/migrations'), { recursive: true });
    cpSync(join(root, 'public'), join(staging, 'public'), {
        recursive: true,
        filter: path => !['storage', 'uploads', 'hot'].some(name => path === join(root, 'public', name)),
    });
    for (const name of ['artisan', 'composer.json', 'composer.lock']) cpSync(join(root, name), join(staging, name));
    cpSync(join(root, 'deployment/production.env.example'), join(staging, '.env.example'));
    for (const dir of ['bootstrap/cache', 'storage/app/private', 'storage/app/public', 'storage/framework/cache/data', 'storage/framework/sessions', 'storage/framework/views', 'storage/logs']) {
        mkdirSync(join(staging, dir), { recursive: true });
    }
    const result = spawnSync('composer', ['install', '--no-dev', '--prefer-dist', '--optimize-autoloader', '--no-interaction', '--no-scripts'], {
        cwd: staging, stdio: 'inherit', shell: process.platform === 'win32',
    });
    if (result.status !== 0) throw new Error('Production dependency installation failed.');
    cpSync(staging, output, { recursive: true });
    console.log(`Deployment directory: ${output}`);
    console.log('No .env, local uploads, tests, docs, node_modules or local caches included.');
} finally {
    rmSync(staging, { recursive: true, force: true });
}
