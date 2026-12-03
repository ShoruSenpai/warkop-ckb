export function stockStatus(material) {
    const currentStock = Number(material.current_stock);
    const hasMinimum =
        material.minimum_stock !== null &&
        material.minimum_stock !== undefined &&
        Number.isFinite(Number(material.minimum_stock));
    const minimumStock = hasMinimum ? Number(material.minimum_stock) : null;

    if (currentStock <= 0) {
        return { label: "Habis", severity: "empty", minimumStock };
    }

    if (hasMinimum && currentStock <= minimumStock) {
        return { label: "Menipis", severity: "low", minimumStock };
    }

    return { label: "Aman", severity: "safe", minimumStock };
}

export function lowestStock(materials, limit = 5) {
    return [...materials]
        .sort((left, right) => {
            const stockDifference =
                Number(left.current_stock) - Number(right.current_stock);
            return (
                stockDifference ||
                String(left.name).localeCompare(String(right.name), "id")
            );
        })
        .slice(0, limit);
}
