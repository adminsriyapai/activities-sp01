// Dynamic version from PHP (prevents caching)
const V = window.__JSVER || Date.now();

// Dynamic imports with cache busting
const { State } = await import(`./state.js?v=${V}`);
const { apiFetch } = await import(`./api.js?v=${V}`);
const { togglePassword } = await import(`./utils.js?v=${V}`);
const {
    renderHeader,
    renderBanners,
    renderStudentInfo,
    renderStats,
    renderClubGrid,
    openClubModal,
    closeClubModal,
    confirmBooking,
    cancelBooking
} = await import(`./components.js?v=${V}`);
const createRealtimeSocket = window.createRealtimeSocket;

// ============================================
// Global functions for inline HTML handlers
// ============================================
window.togglePassword = togglePassword;
window.openClubModal = openClubModal;
window.closeClubModal = closeClubModal;
window.confirmBooking = confirmBooking;
window.cancelBooking = cancelBooking;
window.handleLogout = handleLogout;
window.showView = showView;
window.goHome = goHome;

// ============================================
// View Management
// ============================================
const LOGIN_MODAL_TRANSITION_MS = 320;
let loginModalTimer = null;

function clearLoginModalTimer() {
    if (loginModalTimer) {
        clearTimeout(loginModalTimer);
        loginModalTimer = null;
    }
}

function openLoginModal() {
    const loginView = document.getElementById('login-view');
    const dashboardView = document.getElementById('dashboard-view');
    if (!loginView) return;

    clearLoginModalTimer();
    if (dashboardView) dashboardView.classList.remove('hidden');

    loginView.classList.remove('hidden');
    loginView.classList.remove('login-modal-closing');
    // Force reflow so transition always plays when opening.
    void loginView.offsetWidth;
    loginView.classList.add('login-modal-visible');
    document.body.classList.add('login-modal-open');

    loginModalTimer = setTimeout(() => {
        loginModalTimer = null;
    }, LOGIN_MODAL_TRANSITION_MS);

    const studentIdInput = document.getElementById('login-student-id');
    if (studentIdInput instanceof HTMLElement) {
        setTimeout(() => {
            if (loginView.classList.contains('login-modal-visible')) {
                studentIdInput.focus();
            }
        }, 120);
    }
}

function closeLoginModal() {
    const loginView = document.getElementById('login-view');
    if (!loginView) return;

    clearLoginModalTimer();
    if (loginView.classList.contains('hidden')) {
        document.body.classList.remove('login-modal-open');
        return;
    }

    loginView.classList.remove('login-modal-visible');
    loginView.classList.add('login-modal-closing');

    loginModalTimer = setTimeout(() => {
        loginView.classList.add('hidden');
        loginView.classList.remove('login-modal-closing');
        document.body.classList.remove('login-modal-open');
        loginModalTimer = null;
    }, LOGIN_MODAL_TRANSITION_MS);
}

function showView(viewName) {
    const dashboardView = document.getElementById('dashboard-view');

    if (viewName === 'login') {
        openLoginModal();
        return;
    }

    closeLoginModal();

    if (viewName === 'dashboard') {
        if (dashboardView) dashboardView.classList.remove('hidden');
        loadDashboard();
    }
}

// ============================================
// Initialization
// ============================================
async function init() {
    // Check session and start clubs prefetch in parallel.
    const sessionPromise = apiFetch('api/session.php');
    State.prefetchedClubsPromise = apiFetch('api/clubs.php');
    const sessionData = await sessionPromise;

    if (sessionData.success) {
        State.csrfToken = sessionData.csrf_token || '';

        if (sessionData.logged_in && sessionData.user) {
            State.user = sessionData.user;

            // Admin redirect
            if (State.user.type === 'admin') {
                window.location.href = 'admin.php';
                return;
            }

            // Teacher redirect
            if (State.user.type === 'teacher') {
                window.location.href = 'teacher.php';
                return;
            }
        }
    }

    // Hide loading
    const loadingOverlay = document.getElementById('loading-overlay');
    if (loadingOverlay) loadingOverlay.classList.add('hidden');

    // Search Listener (Dual Inputs)
    setupSearchSynchronization();

    // Show dashboard (it handles guest/user state)
    showView('dashboard');
}

// ============================================
// Login Logic
// ============================================
const loginLoadingOverlay = document.getElementById('login-loading-overlay');
function showLoginLoadingOverlay() {
    if (loginLoadingOverlay) loginLoadingOverlay.classList.remove('hidden');
}
function hideLoginLoadingOverlay() {
    if (loginLoadingOverlay) loginLoadingOverlay.classList.add('hidden');
}

const loginForm = document.getElementById('login-form');
if (loginForm) {
    loginForm.addEventListener('submit', async (e) => {
        e.preventDefault();
        showLoginLoadingOverlay();

        try {
            const studentId = document.getElementById('login-student-id').value.trim();
            const cardId = document.getElementById('login-card-id').value.trim();
            const rememberMe = Boolean(document.getElementById('remember-me')?.checked);

            // Admin check (if 'admin' OR not a number)
            if (studentId === 'admin' || isNaN(studentId)) {
                const data = await apiFetch('api/login.php', {
                    method: 'POST',
                    skipAuthReload: true,
                    body: JSON.stringify({ username: studentId, password: cardId, remember_me: rememberMe }),
                });

                if (data.success) {
                    State.csrfToken = data.csrf_token || '';
                    window.location.href = 'admin.php';
                    return;
                }

                Swal.fire({
                    icon: 'error',
                    title: '\u0e40\u0e02\u0e49\u0e32\u0e2a\u0e39\u0e48\u0e23\u0e30\u0e1a\u0e1a\u0e44\u0e21\u0e48\u0e2a\u0e33\u0e40\u0e23\u0e47\u0e08',
                    text: data.message || '\u0e02\u0e49\u0e2d\u0e21\u0e39\u0e25\u0e44\u0e21\u0e48\u0e16\u0e39\u0e01\u0e15\u0e49\u0e2d\u0e07',
                    confirmButtonText: '\u0e25\u0e2d\u0e07\u0e43\u0e2b\u0e21\u0e48',
                    confirmButtonColor: '#f97316',
                });
                return;
            }

            // Student login
            const data = await apiFetch('api/login.php', {
                method: 'POST',
                skipAuthReload: true,
                body: JSON.stringify({ student_id: studentId, citizen_id: cardId, remember_me: rememberMe }),
            });

            if (data.success) {
                State.user = data.user;
                State.csrfToken = data.csrf_token || '';

                if (State.user.type === 'teacher') {
                    window.location.href = 'teacher.php';
                    return;
                }

                showView('dashboard');
            } else {
                Swal.fire({
                    icon: 'error',
                    title: '\u0e40\u0e02\u0e49\u0e32\u0e2a\u0e39\u0e48\u0e23\u0e30\u0e1a\u0e1a\u0e44\u0e21\u0e48\u0e2a\u0e33\u0e40\u0e23\u0e47\u0e08',
                    text: data.message || '\u0e02\u0e49\u0e2d\u0e21\u0e39\u0e25\u0e40\u0e02\u0e49\u0e32\u0e2a\u0e39\u0e48\u0e23\u0e30\u0e1a\u0e1a\u0e44\u0e21\u0e48\u0e16\u0e39\u0e01\u0e15\u0e49\u0e2d\u0e07',
                    confirmButtonText: '\u0e25\u0e2d\u0e07\u0e43\u0e2b\u0e21\u0e48',
                    confirmButtonColor: '#f97316',
                });
            }
        } catch (error) {
            Swal.fire({
                icon: 'error',
                title: '\u0e40\u0e01\u0e34\u0e14\u0e02\u0e49\u0e2d\u0e1c\u0e34\u0e14\u0e1e\u0e25\u0e32\u0e14',
                text: '\u0e44\u0e21\u0e48\u0e2a\u0e32\u0e21\u0e32\u0e23\u0e16\u0e40\u0e0a\u0e37\u0e48\u0e2d\u0e21\u0e15\u0e48\u0e2d\u0e23\u0e30\u0e1a\u0e1a\u0e44\u0e14\u0e49 \u0e42\u0e1b\u0e23\u0e14\u0e25\u0e2d\u0e07\u0e43\u0e2b\u0e21\u0e48',
                confirmButtonColor: '#f97316',
            });
        } finally {
            hideLoginLoadingOverlay();
        }
    });

    // Validating Enter Key Support
    document.querySelectorAll('#login-form input').forEach(input => {
        input.addEventListener('keypress', (e) => {
            if (e.key === 'Enter') {
                e.preventDefault();
                loginForm.dispatchEvent(new Event('submit'));
            }
        });
    });
}

document.addEventListener('keydown', (e) => {
    if (e.key !== 'Escape') return;
    const loginView = document.getElementById('login-view');
    if (!loginView || loginView.classList.contains('hidden')) return;
    showView('dashboard');
});


// ============================================
// Logout Logic
// ============================================
async function handleLogout() {
    await apiFetch('api/logout.php', { method: 'POST' });
    State.user = null;
    State.csrfToken = ''; // Will be refreshed
    showView('dashboard');

    // Refresh CSRF
    const sessionData = await apiFetch('api/session.php');
    if (sessionData.success) State.csrfToken = sessionData.csrf_token || '';
}

// ============================================
// Dashboard Logic
// ============================================
async function loadDashboard() {
    let data = State.prefetchedClubsData;
    if (!data && State.prefetchedClubsPromise) {
        try {
            data = await State.prefetchedClubsPromise;
        } catch (e) {
            data = null;
        }
    }
    if (!data) {
        data = await apiFetch('api/clubs.php');
    }
    State.prefetchedClubsData = null;
    State.prefetchedClubsPromise = null;

    if (!data.success) {
        Swal.fire('Error', data.message || 'โหลดข้อมูลไม่สำเร็จ', 'error');
        return;
    }

    State.clubs = data.clubs;
    State.stats = data.stats;
    State.lastStatsStr = JSON.stringify(data.stats || {});
    State.bookingVersion = Number.isFinite(Number(data.version)) ? Number(data.version) : 0;
    State.isOpen = data.is_open !== false; // default true
    State.isEnabled = data.is_enabled !== false; // manual toggle state
    State.allowStudentCancel = data.allow_student_cancel !== false;
    State.startDatetime = data.start_datetime || '';
    State.endDatetime = data.end_datetime || '';

    renderHeader();
    renderBanners();
    renderStudentInfo();
    renderStats();
    renderClubGrid();

    // Start/update countdown
    startCountdown();

    // Start polling
    startPolling();
}

// ============================================
// Flip Clock Countdown
// ============================================
let countdownTimer = null;
const FLIP_HALF_MS = 450;
const FLIP_TOTAL_MS = (FLIP_HALF_MS * 2) + 20;

function parseServerDateTime(value) {
    const raw = String(value || '').trim();
    if (!raw) return null;

    const normalized = raw.replace(' ', 'T');
    let date = new Date(normalized);
    if (!Number.isNaN(date.getTime())) return date;

    const m = raw.match(/^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2})(?::(\d{2}))?$/);
    if (!m) return null;
    date = new Date(
        Number(m[1]),
        Number(m[2]) - 1,
        Number(m[3]),
        Number(m[4]),
        Number(m[5]),
        Number(m[6] || 0),
        0
    );
    return Number.isNaN(date.getTime()) ? null : date;
}

async function goHome() {
    const modal = document.getElementById('table-modal');
    if (modal && !modal.classList.contains('hidden')) {
        await closeClubModal();
    }

    showView('dashboard');

    const heroSearch = document.getElementById('hero-search');
    const contentSearch = document.getElementById('content-search');
    State.searchQuery = '';
    State.activeFilter = 'all';
    if (heroSearch) heroSearch.value = '';
    if (contentSearch) contentSearch.value = '';

    window.scrollTo({ top: 0, behavior: 'smooth' });
}

function scheduleCountdownTick() {
    if (countdownTimer) clearTimeout(countdownTimer);
    const nowMs = Date.now();
    const delay = 1000 - (nowMs % 1000);
    countdownTimer = setTimeout(() => {
        updateCountdown(true);
        scheduleCountdownTick();
    }, delay);
}

function startCountdown() {
    if (countdownTimer) clearTimeout(countdownTimer);
    const container = document.getElementById('countdown-container');
    const label = document.getElementById('countdown-label');
    if (!container || !label) return;
    updateCountdown(false); // first paint: no flip animation
    scheduleCountdownTick();
}

function updateCountdown(animate = true) {
    const container = document.getElementById('countdown-container');
    const label = document.getElementById('countdown-label');
    if (!container || !label) return;

    const now = new Date();
    let targetTime = null;
    let labelText = '';

    if (!State.isOpen && State.startDatetime) {
        // System closed, countdown to open
        const start = parseServerDateTime(State.startDatetime);
        if (!start) {
            container.classList.add('hidden');
            return;
        }
        if (start > now) {
            targetTime = start;
            labelText = 'ระบบลงทะเบียนชุมนุมจะเปิดใน';
        }
    }

    if (!targetTime && State.isOpen && State.endDatetime) {
        // System open, countdown to close
        const end = parseServerDateTime(State.endDatetime);
        if (!end) {
            container.classList.add('hidden');
            return;
        }
        if (end > now) {
            targetTime = end;
            labelText = 'ระบบลงทะเบียนชุมนุมจะปิดใน';
        }
    }

    if (!targetTime) {
        container.classList.add('hidden');
        return;
    }

    container.classList.remove('hidden');
    label.textContent = labelText;

    const diff = Math.max(0, targetTime - now);
    const days = Math.floor(diff / (1000 * 60 * 60 * 24));
    const hours = Math.floor((diff % (1000 * 60 * 60 * 24)) / (1000 * 60 * 60));
    const minutes = Math.floor((diff % (1000 * 60 * 60)) / (1000 * 60));
    const seconds = Math.floor((diff % (1000 * 60)) / 1000);

    flipTo('flip-days', String(days), animate);
    flipTo('flip-hours', String(hours).padStart(2, '0'), animate);
    flipTo('flip-minutes', String(minutes).padStart(2, '0'), animate);
    flipTo('flip-seconds', String(seconds).padStart(2, '0'), animate);
}

function flipTo(cardId, newVal, animate = true) {
    const card = document.getElementById(cardId);
    if (!card) return;

    const topHalf = card.querySelector('.top span');
    const bottomHalf = card.querySelector('.bottom span');

    if (!topHalf || !bottomHalf) return;

    const currentVal = String(card.dataset.value || topHalf.textContent || '');
    const initialized = card.dataset.initialized === '1';

    if (!initialized || !animate) {
        topHalf.textContent = newVal;
        bottomHalf.textContent = newVal;
        card.dataset.value = newVal;
        card.dataset.initialized = '1';
        card.dataset.flipping = '0';
        card.querySelectorAll('.top-flip, .bottom-flip').forEach((el) => el.remove());
        card.classList.remove('flip');
        return;
    }

    if (currentVal === newVal) return; // No change, no flip

    // Remove old animation elements
    card.querySelectorAll('.top-flip, .bottom-flip').forEach(el => el.remove());
    card.classList.remove('flip');

    // Create top-flip (shows OLD value, flips down)
    const topFlip = document.createElement('div');
    topFlip.className = 'top-flip';
    topFlip.innerHTML = `<span>${currentVal}</span>`;

    // Create bottom-flip (shows NEW value, unfolds)
    const bottomFlip = document.createElement('div');
    bottomFlip.className = 'bottom-flip';
    bottomFlip.innerHTML = `<span>${newVal}</span>`;

    // Update the static layers
    // Top: Becomes NEW immediately (revealed when top-flip moves)
    // Bottom: Stays OLD until animation ends (covered by bottom-flip)
    topHalf.textContent = newVal;
    card.dataset.value = newVal;
    card.dataset.flipping = '1';

    card.appendChild(topFlip);
    card.appendChild(bottomFlip);

    // Force reflow then flip
    void card.offsetWidth;
    card.classList.add('flip');

    // Cleanup after one full flip cycle
    setTimeout(() => {
        bottomHalf.textContent = newVal; // Update bottom to NEW now
        topHalf.textContent = newVal;
        topFlip.remove();
        bottomFlip.remove();
        card.classList.remove('flip');
        card.dataset.flipping = '0';
    }, FLIP_TOTAL_MS);
}

document.addEventListener('visibilitychange', () => {
    if (!document.hidden) {
        updateCountdown(false);
    }
});

// ============================================
// Polling
// ============================================
function refreshOpenModalSeatInfo() {
    const modal = document.getElementById('table-modal');
    if (!modal || modal.classList.contains('hidden')) return;
    const selectedClubId = Number(State.selectedClub || 0);
    if (!selectedClubId || !Array.isArray(State.clubs)) return;
    const selected = State.clubs.find((club) => Number(club.id) === selectedClubId);
    if (!selected) return;
    const seatInfo = document.getElementById('modal-seat-info');
    if (!seatInfo) return;
    const remaining = Math.max(0, Number(selected.max_seats || 0) - Number(selected.student_count || 0));
    seatInfo.textContent = `Open seats: ${remaining}`;
}

function applyRealtimeSystemState(payload) {
    const newIsOpen = payload.is_open !== false;
    const prevIsOpen = State.isOpen;
    State.isOpen = newIsOpen;
    State.isEnabled = payload.is_enabled !== false;
    State.allowStudentCancel = payload.allow_student_cancel !== false;
    State.startDatetime = payload.start_datetime || '';
    State.endDatetime = payload.end_datetime || '';
    if (Number.isFinite(Number(payload.version))) {
        State.bookingVersion = Number(payload.version);
    }

    if (prevIsOpen !== undefined && prevIsOpen !== newIsOpen) {
        startCountdown();
    }
}

function applyRealtimeClubsPayload(data) {
    applyRealtimeSystemState(data);
    State.clubs = Array.isArray(data.clubs) ? data.clubs : [];
    const newStatsStr = JSON.stringify(data.stats || {});
    if (newStatsStr !== State.lastStatsStr) {
        State.stats = data.stats;
        State.lastStatsStr = newStatsStr;
        renderStats();
    }
    renderBanners();
    renderClubGrid();
    renderStudentInfo();
    refreshOpenModalSeatInfo();
    State.lastFullSyncAt = Date.now();
}

function applyRealtimeClubCounts(payload) {
    if (!Array.isArray(State.clubs)) return false;
    const counts = payload && typeof payload.club_counts === 'object' && payload.club_counts !== null
        ? payload.club_counts
        : null;
    if (!counts) return false;

    let changed = false;
    State.clubs.forEach((club) => {
        const clubId = Number(club && club.id);
        if (!Number.isFinite(clubId) || clubId <= 0) return;

        const rawCount = Object.prototype.hasOwnProperty.call(counts, String(clubId))
            ? counts[String(clubId)]
            : (Object.prototype.hasOwnProperty.call(counts, clubId) ? counts[clubId] : undefined);
        if (rawCount === undefined) return;

        const parsedCount = Number(rawCount);
        if (!Number.isFinite(parsedCount)) return;
        const maxSeats = Math.max(0, Number(club.max_seats || 0));
        const normalizedCount = Math.max(0, Math.min(maxSeats, parsedCount));
        const prevCount = Math.max(0, Number(club.student_count || 0));

        if (normalizedCount !== prevCount) {
            club.student_count = normalizedCount;
            club.is_full = normalizedCount >= maxSeats;
            changed = true;
        }
    });

    if (changed) {
        renderStats();
        renderClubGrid();
        refreshOpenModalSeatInfo();
    }
    return changed;
}

let realtimeSyncPromise = null;
let realtimeSyncForceFull = false;

function enqueueRealtimeSync(forceFull = false) {
    if (forceFull) {
        realtimeSyncForceFull = true;
    }
    if (realtimeSyncPromise) {
        return realtimeSyncPromise;
    }

    realtimeSyncPromise = (async () => {
        const runForce = realtimeSyncForceFull;
        realtimeSyncForceFull = false;
        await runRealtimeFallbackPoll(runForce);
    })()
        .finally(() => {
            realtimeSyncPromise = null;
            if (realtimeSyncForceFull) {
                enqueueRealtimeSync(false);
            }
        });

    return realtimeSyncPromise;
}

async function runRealtimeFallbackPoll(forceFull = false) {
    const FULL_SYNC_EVERY_MS = 5000;
    try {
        if (!forceFull) {
            const heartbeat = await apiFetch(`api/booking_version.php?v=${encodeURIComponent(String(State.bookingVersion || 0))}`);
            if (heartbeat && heartbeat.success) {
                const beforeVersion = Number(State.bookingVersion || 0);
                applyRealtimeSystemState(heartbeat);

                const versionChanged = Boolean(heartbeat.changed) || (Number(State.bookingVersion || 0) !== beforeVersion);

                if (!versionChanged) {
                    renderBanners();
                    renderStudentInfo();
                    const modal = document.getElementById('table-modal');
                    const modalOpen = Boolean(modal && !modal.classList.contains('hidden'));
                    const lastFullSyncAt = Number(State.lastFullSyncAt || 0);
                    if (modalOpen || (Date.now() - lastFullSyncAt) >= FULL_SYNC_EVERY_MS) {
                        const forced = await apiFetch('api/clubs.php');
                        if (forced && forced.success) {
                            applyRealtimeClubsPayload(forced);
                        }
                    }
                    return;
                }
            }
        }

        const data = await apiFetch('api/clubs.php');
        if (data && data.success) {
            applyRealtimeClubsPayload(data);
        }
    } catch (err) {
        console.error('Realtime fallback poll failed:', err);
    }
}

function startPolling() {
    stopPolling();
    State.lastFullSyncAt = Date.now();

    const realtimeConfig = window.APP_REALTIME || {};

    if (typeof createRealtimeSocket === 'function') {
        State.realtimeClient = createRealtimeSocket(realtimeConfig, {
            name: 'public-dashboard',
            onFallbackPoll: async () => {
                await enqueueRealtimeSync(false);
            },
            onMessage: async (payload) => {
                if (!payload || typeof payload !== 'object') return;
                const eventType = String(payload.type || '').toLowerCase();
                if (eventType === 'pong') return;
                if (eventType === 'booking_update') {
                    const previousVersion = Number(State.bookingVersion || 0);
                    applyRealtimeSystemState(payload);
                    const appliedDelta = applyRealtimeClubCounts(payload);
                    renderBanners();
                    renderStudentInfo();
                    refreshOpenModalSeatInfo();

                    const incomingVersion = Number(payload.version || 0);
                    const versionAdvanced = incomingVersion > previousVersion;
                    const requiresFullSync = Boolean(payload.meta_changed) || (!appliedDelta && versionAdvanced);
                    if (requiresFullSync) {
                        await enqueueRealtimeSync(true);
                    }
                }
            },
            onError: (err) => {
                console.warn('Realtime socket error:', err);
            },
        });
        State.realtimeClient.start();
    } else {
        const minMs = Number(realtimeConfig.fallbackMinMs || 20000);
        const maxMs = Number(realtimeConfig.fallbackMaxMs || 30000);
        const runFallbackLoop = async () => {
            await enqueueRealtimeSync(false);
            const delay = minMs + Math.floor(Math.random() * Math.max(1, (maxMs - minMs + 1)));
            State.pollingInterval = setTimeout(runFallbackLoop, delay);
        };
        runFallbackLoop();
    }
}

function stopPolling() {
    if (State.realtimeClient && typeof State.realtimeClient.stop === 'function') {
        State.realtimeClient.stop();
    }
    State.realtimeClient = null;
    if (State.pollingInterval) {
        clearTimeout(State.pollingInterval);
        State.pollingInterval = null;
    }
    realtimeSyncForceFull = false;
    realtimeSyncPromise = null;
}

// ============================================
// Search Logic
// ============================================
function setupSearchSynchronization() {
    const heroSearch = document.getElementById('hero-search');
    const contentSearch = document.getElementById('content-search');

    const handleSearch = (e) => {
        const query = e.target.value;
        State.searchQuery = query; // Update global state

        // Sync values
        if (heroSearch && heroSearch !== e.target) heroSearch.value = query;
        if (contentSearch && contentSearch !== e.target) contentSearch.value = query;

        // Debounce render? Or just render.
        renderClubGrid();
    };

    if (heroSearch) heroSearch.addEventListener('input', handleSearch);
    if (contentSearch) contentSearch.addEventListener('input', handleSearch);
}

// Start App
init();
