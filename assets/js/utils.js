/** Prevent XSS - escape HTML */
export function esc(str) {
    if (str === null || str === undefined) return '';
    const div = document.createElement('div');
    div.textContent = String(str);
    return div.innerHTML;
}

/** Toggle Password Visibility */
export function togglePassword(inputId, btn) {
    const input = document.getElementById(inputId);
    const isPassword = input.type === 'password';
    input.type = isPassword ? 'text' : 'password';
    btn.innerHTML = isPassword
        ? '<svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.878 9.878L3 3m6.878 6.878L21 21"></path></svg>'
        : '<svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"></path><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"></path></svg>';
}
/**
 * Normalize level string to a standard format (e.g., 'ม.1', 'm1', '1' -> '1')
 * @param {string|number} val 
 * @returns {string} Normalized level string ('1', '2', '3', '4', '5', '6') or original
 */
export function normalizeLevel(val) {
    if (!val) return '';
    const s = String(val).trim().toLowerCase();

    // Check for "m1"-"m6" or "ม.1"-"ม.6" or just "1"-"6"
    const match = s.match(/(?:m|ม\.?)?([1-6])/);
    if (match) {
        return match[1];
    }

    return s;
}
