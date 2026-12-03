export function createSectionLoader({
    fetchData,
    onLoading,
    onData,
    onError,
    onSettled,
}) {
    let requestId = 0;
    let controller;

    return async function load(parameters = {}) {
        const currentRequest = ++requestId;
        controller?.abort();
        controller = new AbortController();
        const currentController = controller;

        onLoading?.(parameters);

        try {
            const data = await fetchData(parameters, currentController.signal);

            if (currentRequest === requestId) {
                onData?.(data, parameters);
            }
        } catch (error) {
            if (currentRequest === requestId && error?.name !== "AbortError") {
                onError?.(error, parameters);
            }
        } finally {
            if (currentRequest === requestId) {
                controller = undefined;
                onSettled?.(parameters);
            }
        }
    };
}
