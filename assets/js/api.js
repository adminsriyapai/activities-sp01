const V = window.__JSVER || Date.now();
const { State } = await import(`./state.js?v=${V}`);

/** Fetch wrapper with CSRF */
export async function apiFetch(url, options = {}) {
    const requestOptions = { ...options };
    const skipAuthReload = Boolean(requestOptions.skipAuthReload);
    const defaultHeaders = { 'Content-Type': 'application/json' };
    if (State.csrfToken) {
        defaultHeaders['X-CSRF-TOKEN'] = State.csrfToken;
    }
    requestOptions.headers = { ...defaultHeaders, ...(requestOptions.headers || {}) };
    delete requestOptions.skipAuthReload;

    try {
        // Add cache busting for GET requests
        if (!requestOptions.method || requestOptions.method === 'GET') {
            const separator = url.includes('?') ? '&' : '?';
            url += `${separator}_=${Date.now()}`;
        }

        const res = await fetch(url, requestOptions);

        // Handle Auth Errors (401/403)
        if ((res.status === 401 || res.status === 403) && !skipAuthReload) {
            // If session expired on public page, just reload to clear state/show guest
            window.location.reload();
            return { success: false, message: 'Unauthorized' };
        }

        const text = await res.text();
        try {
            return JSON.parse(text);
        } catch (parseErr) {
            console.error('Invalid JSON response:', text.slice(0, 300));
            return { success: false, message: 'Server returned invalid JSON response' };
        }
    } catch (err) {
        console.error('API Error:', err);
        return { success: false, message: 'เกิดข้อผิดพลาดในการเชื่อมต่อ' };
    }
}
