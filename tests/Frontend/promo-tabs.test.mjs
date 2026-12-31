import assert from "node:assert/strict";
import test from "node:test";
import promoTabs from "../../resources/js/pages/promo/tabs.js";

test("Home and End jump to the first and last tab", () => {
    const tabs = promoTabs("x", ["a", "b", "c"]);
    tabs.$nextTick = () => {};
    tabs.last();
    assert.equal(tabs.tab, "c");
    tabs.first();
    assert.equal(tabs.tab, "a");
});
