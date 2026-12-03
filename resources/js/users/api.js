import { apiFetch } from "../utils/api.js";

export class UserManagementApiError extends Error {
    constructor(message, { status = 0, errors = {}, data = null } = {}) {
        super(message);
        this.name = "UserManagementApiError";
        this.status = status;
        this.errors = errors;
        this.data = data;
    }
}

async function request(path, options = {}) {
    const { response, data } = await apiFetch(path, options);

    if (!response.ok || data?.success === false) {
        throw new UserManagementApiError(
            data?.message ?? "Permintaan tidak dapat diproses.",
            {
                status: response.status,
                errors: data?.errors ?? {},
                data,
            },
        );
    }

    return data?.data;
}

export function fetchAccounts({ signal } = {}) {
    return request("/api/users", { signal });
}

export function fetchAccount(userId, { signal } = {}) {
    return request(`/api/users/${encodeURIComponent(userId)}`, { signal });
}

export function fetchInactiveEmployees({ signal } = {}) {
    return request("/api/employees/inactive", { signal });
}

export function createAccount({ account, employee }, { signal } = {}) {
    return request("/api/users", {
        method: "POST",
        body: { ...account, employee },
        signal,
    });
}

export function reactivateEmployee(employeeId, { account, employee }, { signal } = {}) {
    return request(`/api/employees/${encodeURIComponent(employeeId)}/reactivate`, {
        method: "POST",
        body: { ...account, employee },
        signal,
    });
}

export function resignAccount(userId, { signal } = {}) {
    return request(`/api/users/${encodeURIComponent(userId)}/resign`, {
        method: "POST",
        signal,
    });
}
