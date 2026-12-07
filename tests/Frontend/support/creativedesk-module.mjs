import { readFile } from 'node:fs/promises';
import vm from 'node:vm';

const root = new URL('../../../resources/js/pages/creativedesk/', import.meta.url);

/**
 * Loads a module from resources/js/pages/creativedesk with its relative, extension-less imports (as Vite resolves them).
 * `globals` adds browser stand-ins (document, fetch) for modules that read them.
 * `stubs` maps bare specifiers (e.g. 'alpinejs') to synthetic module source strings for unit tests.
 */
export async function loadCreativeDeskModule(path, globals = {}, stubs = {}) {
    const context = vm.createContext({ URLSearchParams, ...globals });
    const cache = new Map();

    async function load(url) {
        if (cache.has(url.href)) return cache.get(url.href);

        const module = new vm.SourceTextModule(await readFile(url, 'utf8'), { context, identifier: url.href });
        cache.set(url.href, module);

        return module;
    }

    async function loadStub(specifier) {
        const key = `stub:${specifier}`;
        if (cache.has(key)) return cache.get(key);

        const module = new vm.SourceTextModule(stubs[specifier], { context, identifier: key });
        cache.set(key, module);

        return module;
    }

    const module = await load(new URL(path, root));
    await module.link((specifier, referencing) => {
        if (!specifier.startsWith('.')) {
            if (Object.hasOwn(stubs, specifier)) return loadStub(specifier);

            throw new Error(`Unexpected import: ${specifier}`);
        }

        return load(new URL(`${specifier}.js`, referencing.identifier));
    });
    await module.evaluate();

    return module.namespace;
}

// Values built inside the vm context have another prototype; compare them as plain data.
export const plain = (value) => JSON.parse(JSON.stringify(value));
