import { readFile } from 'node:fs/promises';
import vm from 'node:vm';

const root = new URL('../../../resources/js/pages/creativedesk/', import.meta.url);

/**
 * Loads a module from resources/js/pages/creativedesk with its relative, extension-less imports (as Vite resolves them).
 * `globals` adds browser stand-ins (document, fetch) for modules that read them.
 */
export async function loadCreativeDeskModule(path, globals = {}) {
    const context = vm.createContext({ URLSearchParams, ...globals });
    const cache = new Map();

    async function load(url) {
        if (cache.has(url.href)) return cache.get(url.href);

        const module = new vm.SourceTextModule(await readFile(url, 'utf8'), { context, identifier: url.href });
        cache.set(url.href, module);

        return module;
    }

    const module = await load(new URL(path, root));
    await module.link((specifier, referencing) => {
        if (!specifier.startsWith('.')) throw new Error(`Unexpected import: ${specifier}`);

        return load(new URL(`${specifier}.js`, referencing.identifier));
    });
    await module.evaluate();

    return module.namespace;
}

// Values built inside the vm context have another prototype; compare them as plain data.
export const plain = (value) => JSON.parse(JSON.stringify(value));
