import { spawn, spawnSync } from 'node:child_process';
import { existsSync } from 'node:fs';

const php = process.env.PHP_BINARY || 'php';
if (!existsSync('public/build/manifest.json')) {
    throw new Error('Browser tests require actual built Laravel assets: run npm run build first.');
}
const setup = spawnSync(php, ['tests/BrowserSupport/setup.php'], { env: process.env, stdio: 'inherit', timeout: 20000, killSignal: 'SIGKILL' });
if (setup.error) throw setup.error;
if (setup.status !== 0) process.exit(setup.status || 1);
const server = spawn(php, ['-S', '127.0.0.1:8765', 'tests/BrowserSupport/router.php'], { env: process.env, stdio: 'inherit' });
server.on('error', error => { throw error; });
for (const signal of ['SIGINT', 'SIGTERM']) {
    process.on(signal, () => { server.kill(); });
}
server.on('exit', code => process.exit(code || 0));
