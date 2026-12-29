import { LOAD_FAILED, SESSION_EXPIRED } from './http';

const isGeneric = (message) => message === LOAD_FAILED || message === true;
const isSession = (message) => message === SESSION_EXPIRED;
const groupOf = (el) => el?.closest?.('[data-failure-group]')?.dataset.failureGroup ?? 'page';

/**
 * Failed data sections of a page, per group (the page, or a tab marked data-failure-group). A section whose request
 * failed with the generic message registers its retry under an id; sections that share one request share the id,
 * so a retry runs once. Sections and banners find their group from the element they sit in.
 */
export function createFailures() {
    return {
        groups: {},
        sessions: {},

        sync(group, id, message, retry) {
            // Expired sessions are counted apart: they are never retried, the page offers Login once instead.
            if (!this.sessions[group]) this.sessions[group] = {};
            if (isSession(message)) this.sessions[group][id] = true;
            else delete this.sessions[group][id];

            if (!isGeneric(message)) return this.clear(group, id);

            // Read the group back after creating it: only the reactive proxy notifies the sections watching it.
            if (!this.groups[group]) this.groups[group] = {};
            this.groups[group][id] = retry;
        },

        clear(group, id) { if (this.groups[group]) delete this.groups[group][id]; },

        count(group) { return Object.keys(this.groups[group] ?? {}).length; },

        /** True when several sections of the group failed, so one banner replaces the per-section ones. */
        merged(el) { return this.count(groupOf(el)) > 1; },

        failedLabels(el, labels) {
            return Object.keys(this.groups[groupOf(el)] ?? {}).map((id) => labels[id] ?? id);
        },

        isSession(message) { return isSession(message); },

        /** Only the generic failure is worth retrying; no access (403) and expired session (401) are not. */
        retryable(message) { return isGeneric(message); },

        /** Pages with an early session notice consolidate even a single expired request. */
        sessionMerged(el) {
            const count = Object.keys(this.sessions[groupOf(el)] ?? {}).length;
            return count > (el?.closest?.('[data-early-session-notice]') ? 0 : 1);
        },

        /** Whether a section shows its own error: always, except the generic or session one while its group's banner is up. */
        visible(message, el) {
            return Boolean(message) && !(isGeneric(message) && this.merged(el)) && !(isSession(message) && this.sessionMerged(el));
        },

        retryAll(el) { Object.values({ ...this.groups[groupOf(el)] }).forEach((retry) => retry()); },
    };
}

/** x-failure="{ id, error, retry }" keeps one section's failure registered while its error is the generic one. */
export default function registerFailures(Alpine) {
    Alpine.store('failures', createFailures());

    Alpine.directive('failure', (el, { expression }, { evaluateLater, effect, cleanup }) => {
        const read = evaluateLater(expression);
        const group = groupOf(el);
        let id = null;
        effect(() => read(({ id: next, error, retry }) => {
            id = next;
            // After the running flush: Alpine does not re-run an effect that already ran in the same flush, so a
            // registration made now would not reach the sections evaluated earlier in it.
            queueMicrotask(() => Alpine.store('failures').sync(group, next, error, retry));
        }));
        cleanup(() => id && Alpine.store('failures').clear(group, id));
    });
}
