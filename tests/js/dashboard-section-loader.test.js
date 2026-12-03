import assert from "node:assert/strict";
import test from "node:test";
import { createSectionLoader } from "../../resources/js/dashboard/section-loader.js";

function deferred() {
    let resolve;
    const promise = new Promise((done) => {
        resolve = done;
    });

    return { promise, resolve };
}

test("a filter group loads only its own dashboard section", async () => {
    const calls = { kpis: [], sales: [], products: [] };
    const loader = (key) =>
        createSectionLoader({
            fetchData: async (params) => {
                calls[key].push(params);
                return params;
            },
        });
    const kpis = loader("kpis");
    const sales = loader("sales");
    const products = loader("products");

    await kpis({ period: "week" });

    assert.deepEqual(calls.kpis, [{ period: "week" }]);
    assert.deepEqual(calls.sales, []);
    assert.deepEqual(calls.products, []);
});

test("each KPI and chart filter has a separate request loader", async () => {
    const calls = { kpis: 0, sales: 0, products: 0 };
    const loaders = Object.fromEntries(
        Object.keys(calls).map((key) => [
            key,
            createSectionLoader({
                fetchData: async () => {
                    calls[key] += 1;
                },
            }),
        ]),
    );

    await loaders.products({ period: "year" });
    assert.deepEqual(calls, { kpis: 0, sales: 0, products: 1 });

    await loaders.sales({ period: "today" });
    assert.deepEqual(calls, { kpis: 0, sales: 1, products: 1 });

    await loaders.kpis({ period: "week" });
    assert.deepEqual(calls, { kpis: 1, sales: 1, products: 1 });
});

test("a newer filter response wins when requests finish out of order", async () => {
    const firstResponse = deferred();
    const rendered = [];
    let requestCount = 0;
    const load = createSectionLoader({
        fetchData: () => (requestCount++ === 0 ? firstResponse.promise : Promise.resolve("new")),
        onData: (data) => rendered.push(data),
    });

    const first = load({ period: "week" });
    await load({ period: "month" });
    firstResponse.resolve("old");
    await first;

    assert.deepEqual(rendered, ["new"]);
});

test("one section error is reported only to that section", async () => {
    const errors = [];
    const failing = createSectionLoader({
        fetchData: async () => {
            throw new Error("network");
        },
        onError: (error) => errors.push(error.message),
    });
    const successful = createSectionLoader({
        fetchData: async () => "loaded",
        onData: (data) => errors.push(data),
    });

    await Promise.all([failing(), successful()]);

    assert.deepEqual(errors, ["network", "loaded"]);
});
