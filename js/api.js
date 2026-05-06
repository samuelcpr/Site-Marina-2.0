const API_BASE = "/api";

async function apiRequest(path, options = {}) {
    const controller = new AbortController();
    const hasCustomTimeout = Object.prototype.hasOwnProperty.call(
        options,
        "timeoutMs",
    );
    const timeoutMs = hasCustomTimeout ? Number(options.timeoutMs) : 15000;
    const timeoutId =
        timeoutMs > 0 ? setTimeout(() => controller.abort(), timeoutMs) : null;

    const { timeoutMs: _timeoutMs, ...fetchOptions } = options;

    try {
        const res = await fetch(`${API_BASE}/${path}`.replace(/\/+$/, ""), {
            credentials: "include",
            headers: {
                "Content-Type": "application/json",
                ...(options.headers || {}),
            },
            signal: controller.signal,
            ...fetchOptions,
        });
        if (timeoutId) clearTimeout(timeoutId);

        if (!res.ok) {
            const text = await res.text();
            let message = `API Error ${res.status}: ${res.statusText}`;

            try {
                const parsed = JSON.parse(text);
                if (parsed?.message) {
                    message = parsed.message;
                }
            } catch {
                if (text) {
                    message = `${message} - ${text.substring(0, 200)}`;
                }
            }

            console.error(
                "API Error:",
                res.status,
                res.statusText,
                text.substring(0, 200),
            );
            throw new Error(message);
        }

        const data = await res.json().catch((e) => {
            console.error("JSON parse error:", e);
            throw new Error("Resposta inválida da API");
        });
        return data;
    } catch (error) {
        if (timeoutId) clearTimeout(timeoutId);
        if (error.name === "AbortError") {
            throw new Error(
                "Timeout: A requisição demorou muito para responder",
            );
        }
        throw error;
    }
}

async function apiGet(path, options = {}) {
    return apiRequest(path, { method: "GET", ...options });
}

async function apiPost(path, body, options = {}) {
    return apiRequest(path, {
        method: "POST",
        body: JSON.stringify(body || {}),
        ...options,
    });
}

async function apiPut(path, body, options = {}) {
    return apiRequest(path, {
        method: "PUT",
        body: JSON.stringify(body || {}),
        ...options,
    });
}

async function apiDelete(path, options = {}) {
    return apiRequest(path, { method: "DELETE", ...options });
}

async function apiUpload(path, file, fields = {}) {
    const form = new FormData();
    form.append("file", file);
    Object.entries(fields || {}).forEach(([key, value]) => {
        if (value === undefined || value === null || value === "") return;
        form.append(key, value);
    });
    const res = await fetch(`${API_BASE}/${path}`, {
        method: "POST",
        body: form,
        credentials: "include",
        headers: {
            Accept: "application/json",
            "X-Requested-With": "XMLHttpRequest",
        },
    });
    const text = await res.text();
    let data = {};
    try {
        data = text ? JSON.parse(text) : {};
    } catch {
        data = {};
    }

    if (!res.ok) {
        const fallback = text
            ? `Erro no upload (${res.status}): ${text.substring(0, 180)}`
            : `Erro no upload (${res.status})`;
        throw new Error(data.message || fallback);
    }
    if (
        !data ||
        data.success !== true ||
        typeof data.url !== "string" ||
        !data.url.trim()
    ) {
        throw new Error(data.message || "Resposta invalida do servidor no upload");
    }
    return data;
}
