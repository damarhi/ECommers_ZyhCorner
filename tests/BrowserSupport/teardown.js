import { rmSync } from 'node:fs';
import { basename, dirname, resolve } from 'node:path';
import { tmpdir } from 'node:os';

export default async function teardown() {
    const runtime = process.env.ZYH_BROWSER_RUNTIME;
    if (!runtime || !basename(runtime).startsWith('zyh-corner-playwright-') || resolve(dirname(runtime)) !== resolve(tmpdir())) {
        throw new Error('Refusing unsafe browser runtime cleanup.');
    }
    rmSync(runtime, { recursive: true, force: true, maxRetries: 3, retryDelay: 100 });
}
