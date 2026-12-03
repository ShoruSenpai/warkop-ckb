export function lastSevenBusinessDates(now = new Date()) {
    const parts = new Intl.DateTimeFormat("en-CA", {
        timeZone: "Asia/Jakarta",
        year: "numeric",
        month: "2-digit",
        day: "2-digit",
    }).formatToParts(now);
    const values = Object.fromEntries(
        parts.map(({ type, value }) => [type, value]),
    );
    const today = new Date(
        Date.UTC(
            Number(values.year),
            Number(values.month) - 1,
            Number(values.day),
        ),
    );
    const start = new Date(today.getTime() - 6 * 24 * 60 * 60 * 1000);
    const format = (date) => date.toISOString().slice(0, 10);

    return { startDate: format(start), endDate: format(today) };
}
