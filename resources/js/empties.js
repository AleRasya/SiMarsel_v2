const groupOf = (el) => el?.closest?.('[data-empty-group]')?.dataset.emptyGroup ?? 'page';

/**
 * Sections of a page (per data-empty-group) whose request succeeded with an empty result. When several are empty
 * the filter is the same reason for all of them, so the page explains it once and the sections stay quiet;
 * a single empty section keeps its own message.
 */
export function createEmpties() {
    return {
        groups: {},

        sync(group, id, empty) {
            // Read the group back after creating it: only the reactive proxy notifies the sections watching it.
            if (!this.groups[group]) this.groups[group] = {};
            if (empty) this.groups[group][id] = true;
            else delete this.groups[group][id];
        },

        clear(group, id) { if (this.groups[group]) delete this.groups[group][id]; },

        count(group) { return Object.keys(this.groups[group] ?? {}).length; },

        /** True when several sections of the group are empty, so one notice replaces the per-section ones. */
        merged(el) { return this.count(groupOf(el)) > 1; },
    };
}

/** x-empty="{ id, empty }" keeps one section's empty result registered while `empty` is true. */
export default function registerEmpties(Alpine) {
    Alpine.store('empties', createEmpties());

    Alpine.directive('empty', (el, { expression }, { evaluateLater, effect, cleanup }) => {
        const read = evaluateLater(expression);
        const group = groupOf(el);
        let id = null;
        effect(() => read(({ id: next, empty }) => {
            id = next;
            queueMicrotask(() => Alpine.store('empties').sync(group, next, Boolean(empty)));
        }));
        cleanup(() => id && Alpine.store('empties').clear(group, id));
    });
}
