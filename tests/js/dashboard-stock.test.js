import assert from "node:assert/strict";
import test from "node:test";
import { lowestStock, stockStatus } from "../../resources/js/dashboard/stock.js";

test("zero stock is empty even when no minimum is configured", () => {
    assert.deepEqual(stockStatus({ current_stock: 0, minimum_stock: null }), {
        label: "Habis",
        severity: "empty",
        minimumStock: null,
    });
});

test("stock at or below the configured minimum is low", () => {
    assert.equal(stockStatus({ current_stock: 4, minimum_stock: 5 }).severity, "low");
    assert.equal(stockStatus({ current_stock: 5, minimum_stock: 5 }).severity, "low");
});

test("stock above the minimum or with no minimum is safe", () => {
    assert.equal(stockStatus({ current_stock: 6, minimum_stock: 5 }).severity, "safe");
    assert.equal(stockStatus({ current_stock: 6, minimum_stock: null }).severity, "safe");
});

test("lowestStock sorts ascending, preserves zero, and limits the result", () => {
    const materials = [
        { name: "Kopi", current_stock: 8 },
        { name: "Gula", current_stock: 0 },
        { name: "Susu", current_stock: 3 },
        { name: "Cokelat", current_stock: 1 },
        { name: "Teh", current_stock: 7 },
        { name: "Air", current_stock: 2 },
    ];

    assert.deepEqual(lowestStock(materials).map(({ name }) => name), [
        "Gula",
        "Cokelat",
        "Air",
        "Susu",
        "Teh",
    ]);
    assert.equal(materials.length, 6);
});
