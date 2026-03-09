/**
 * Universal Club Registration System — Admin Panel JS
 * Vanilla JS — PHP API Backend
 * Clean Version: Sidebar Layout + Full Management Features
 */

'use strict';

// ============================================
// State
// ============================================
const AdminState = {
    csrfToken: '',
    config: null,
    branding: null,
    themeColors: null,
    clubs: [],
    places: [],
    teachers: [],
    students: [],
    isOpen: true,
    allowStudentCancel: true,
    isManuallyEnabled: true, // New state for switch
    terms: [],
    activeTerm: null,
    // Custom Tag Input State
    tagSelected: new Set(), // Set of Student IDs
    // filters
    filterLevel: 'all',
    filterRoom: 'all',
    filterStatus: 'all',
    filterStudentStatus: 'all',
    searchQuery: '',
    currentPage: 1,
    selectedForAdd: [],
    clubSearchQuery: '',
    clubStatusFilter: 'all',
    clubLevelFilter: 'all',
    clubCapacityFilter: 'all',
    clubSelectedPlaceIds: [],
    teacherSearchQuery: '',
    teacherClubFilter: 'all',
    teacherCurrentPage: 1,
    teacherPerPage: 10,
    attendanceSearchQuery: '',
    attendanceCardsCache: [],
    placesSearchQuery: '',
    placesFilterStatus: 'all',
    placesFilterUsage: 'all',
    placesCurrentPage: 1,
    placesPerPage: 10,
    dashboardLevelCapacity: null,
    bookingVersion: 0,
    clubsReloadedAt: 0,
    realtimePollingTimer: null,
    realtimePollingToken: 0,
    realtimeClient: null,
    loadClubsPromise: null
};
const createRealtimeSocket = window.createRealtimeSocket;
let uploadFeedbackResolver = null;
let brandingInputsBound = false;
let themeColorInputsBound = false;
const BRANDING_UPLOAD_LIMIT_BYTES = 5 * 1024 * 1024;

function getBrandingDefaults() {
    const fallback = window.APP_BRANDING || {};
    return {
        system_name: String(fallback.systemName || 'ระบบเลือกกิจกรรมชุมนุม'),
        school_name: String(fallback.schoolName || 'โรงเรียนศรียาภัย'),
        site_logo: String(fallback.siteLogo || 'SP_LOGO-1536x1536-1.png'),
        site_favicon: String(fallback.siteFavicon || 'SP_LOGO-1536x1536-1.png')
    };
}

function normalizeBrandingForUI(branding) {
    const defaults = getBrandingDefaults();
    const raw = branding && typeof branding === 'object' ? branding : {};
    const system_name = String(raw.system_name || '').trim() || defaults.system_name;
    const school_name = String(raw.school_name || '').trim() || defaults.school_name;
    const site_logo = String(raw.site_logo || '').trim() || defaults.site_logo;
    const site_favicon = String(raw.site_favicon || '').trim() || defaults.site_favicon;
    return { system_name, school_name, site_logo, site_favicon };
}

function normalizeHexColorForUI(value, fallback = '#ff8a00') {
    const normalize = (input) => {
        let raw = String(input || '').trim();
        if (!raw) return '';
        if (raw.startsWith('#')) raw = raw.slice(1);
        raw = raw.toUpperCase();
        if (/^[0-9A-F]{3}$/.test(raw)) {
            raw = `${raw[0]}${raw[0]}${raw[1]}${raw[1]}${raw[2]}${raw[2]}`;
        }
        if (!/^[0-9A-F]{6}$/.test(raw)) return '';
        return `#${raw.toLowerCase()}`;
    };

    const normalizedFallback = normalize(fallback) || '#ff8a00';
    return normalize(value) || normalizedFallback;
}

function getThemeColorDefaults() {
    const fallback = window.APP_BRANDING?.themeColors || {};
    return {
        theme_primary_color: normalizeHexColorForUI(fallback.theme_primary_color || '#ff8a00', '#ff8a00'),
        theme_secondary_color: normalizeHexColorForUI(fallback.theme_secondary_color || '#ff5f6d', '#ff5f6d'),
        theme_button_color: normalizeHexColorForUI(fallback.theme_button_color || '#1d4ed8', '#1d4ed8'),
        theme_badge_color: normalizeHexColorForUI(fallback.theme_badge_color || '#16a34a', '#16a34a'),
        theme_progress_color: normalizeHexColorForUI(fallback.theme_progress_color || '#ff7605', '#ff7605')
    };
}

function normalizeThemeColorsForUI(themeColors) {
    const defaults = getThemeColorDefaults();
    const raw = themeColors && typeof themeColors === 'object' ? themeColors : {};
    return {
        theme_primary_color: normalizeHexColorForUI(raw.theme_primary_color, defaults.theme_primary_color),
        theme_secondary_color: normalizeHexColorForUI(raw.theme_secondary_color, defaults.theme_secondary_color),
        theme_button_color: normalizeHexColorForUI(raw.theme_button_color, defaults.theme_button_color),
        theme_badge_color: normalizeHexColorForUI(raw.theme_badge_color, defaults.theme_badge_color),
        theme_progress_color: normalizeHexColorForUI(raw.theme_progress_color, defaults.theme_progress_color)
    };
}

function applyThemeColorCssVars(themeColorsInput) {
    const themeColors = normalizeThemeColorsForUI(themeColorsInput || AdminState.themeColors || getThemeColorDefaults());
    const root = document.documentElement;
    root.style.setProperty('--site-primary-color', themeColors.theme_primary_color);
    root.style.setProperty('--site-secondary-color', themeColors.theme_secondary_color);
    root.style.setProperty('--site-button-color', themeColors.theme_button_color);
    root.style.setProperty('--site-badge-color', themeColors.theme_badge_color);
    root.style.setProperty('--site-progress-color', themeColors.theme_progress_color);
}

function applyThemeColorsUI(themeColorsInput) {
    const themeColors = normalizeThemeColorsForUI(themeColorsInput || AdminState.themeColors || getThemeColorDefaults());
    const ids = {
        theme_primary_color: 'config-theme-primary-color',
        theme_secondary_color: 'config-theme-secondary-color',
        theme_button_color: 'config-theme-button-color',
        theme_badge_color: 'config-theme-badge-color',
        theme_progress_color: 'config-theme-progress-color'
    };

    Object.entries(ids).forEach(([key, inputId]) => {
        const input = document.getElementById(inputId);
        if (!input) return;
        if (document.activeElement !== input) {
            input.value = normalizeHexColorForUI(themeColors[key], getThemeColorDefaults()[key]);
        }
    });

    applyThemeColorCssVars(themeColors);
}

function bindThemeColorInputs() {
    if (themeColorInputsBound) return;
    themeColorInputsBound = true;

    const map = {
        theme_primary_color: 'config-theme-primary-color',
        theme_secondary_color: 'config-theme-secondary-color',
        theme_button_color: 'config-theme-button-color',
        theme_badge_color: 'config-theme-badge-color',
        theme_progress_color: 'config-theme-progress-color'
    };

    Object.entries(map).forEach(([key, inputId]) => {
        const input = document.getElementById(inputId);
        if (!input) return;
        input.addEventListener('input', () => {
            const merged = {
                ...(AdminState.themeColors || getThemeColorDefaults()),
                [key]: normalizeHexColorForUI(input.value, getThemeColorDefaults()[key])
            };
            AdminState.themeColors = normalizeThemeColorsForUI(merged);
            applyThemeColorsUI(AdminState.themeColors);
        });
    });
}
function isSupportedBrandingImageFile(file) {
    if (!file) return false;
    const allowedMime = ['image/png', 'image/jpeg', 'image/webp', 'image/gif'];
    const mime = String(file.type || '').toLowerCase();
    if (allowedMime.includes(mime)) return true;
    const name = String(file.name || '').toLowerCase();
    return /\.(png|jpe?g|webp|gif)$/i.test(name);
}

function formatBytes(bytes) {
    const size = Number(bytes || 0);
    if (!Number.isFinite(size) || size <= 0) return '0 B';
    const units = ['B', 'KB', 'MB', 'GB'];
    let index = 0;
    let value = size;
    while (value >= 1024 && index < units.length - 1) {
        value /= 1024;
        index += 1;
    }
    return `${value.toFixed(index === 0 ? 0 : 1)} ${units[index]}`;
}

function getBrandingAssetElements(type) {
    const isLogo = type === 'logo';
    return {
        input: document.getElementById(isLogo ? 'config-site-logo-file' : 'config-site-favicon-file'),
        preview: document.getElementById(isLogo ? 'config-logo-preview' : 'config-favicon-preview'),
        status: document.getElementById(isLogo ? 'config-logo-upload-status' : 'config-favicon-upload-status'),
        clearBtn: document.getElementById(isLogo ? 'config-logo-clear-btn' : 'config-favicon-clear-btn'),
        pathInput: document.getElementById(isLogo ? 'config-site-logo' : 'config-site-favicon'),
        fallback: isLogo ? getBrandingDefaults().site_logo : getBrandingDefaults().site_favicon,
        label: isLogo ? 'โลโก้' : 'Favicon'
    };
}

function revokePreviewObjectUrl(imageEl) {
    if (!imageEl || !imageEl.dataset.objectUrl) return;
    URL.revokeObjectURL(imageEl.dataset.objectUrl);
    delete imageEl.dataset.objectUrl;
}

function clearBrandingFileSelection(type) {
    const els = getBrandingAssetElements(type);
    if (els.input) {
        els.input.value = '';
    }
    revokePreviewObjectUrl(els.preview);
}

function updateBrandingUploadStatus(type, brandingInput = null) {
    const branding = normalizeBrandingForUI(brandingInput || AdminState.branding || getBrandingDefaults());
    const els = getBrandingAssetElements(type);
    const selectedFile = els.input?.files?.[0] || null;
    const currentPath = type === 'logo' ? branding.site_logo : branding.site_favicon;

    if (els.status) {
        if (selectedFile) {
            els.status.className = 'text-xs text-emerald-600 break-all';
            els.status.textContent = `เลือกไฟล์ใหม่: ${selectedFile.name} (${formatBytes(selectedFile.size)})`;
        } else if (currentPath) {
            els.status.className = 'text-xs text-gray-500 break-all';
            els.status.textContent = `ไฟล์ปัจจุบัน: ${currentPath}`;
        } else {
            els.status.className = 'text-xs text-gray-500 break-all';
            els.status.textContent = 'ยังไม่ได้กำหนดไฟล์';
        }
    }
    if (els.clearBtn) {
        els.clearBtn.classList.toggle('hidden', !selectedFile);
    }
}

function renderHeaderBrandMeta(brandingInput = null) {
    const branding = normalizeBrandingForUI(brandingInput || AdminState.branding || getBrandingDefaults());
    const schoolNameEl = document.getElementById('header-school-name');
    const termEl = document.getElementById('header-term-label');
    const dividerEl = document.getElementById('header-meta-divider');

    if (schoolNameEl) schoolNameEl.textContent = branding.school_name;

    const fallbackTerm = String(window.APP_BRANDING?.activeTermLabel || '').trim();
    const termLabel = AdminState.activeTerm ? formatTermLabel(AdminState.activeTerm) : fallbackTerm;

    if (termEl) {
        termEl.textContent = termLabel;
        termEl.classList.toggle('hidden', termLabel === '');
    }
    if (dividerEl) dividerEl.classList.toggle('hidden', termLabel === '');
}

function applyBrandingUI(brandingInput) {
    const branding = normalizeBrandingForUI(brandingInput);
    document.title = `${branding.system_name} - Admin Panel`;

    const systemNameInput = document.getElementById('config-system-name');
    const schoolNameInput = document.getElementById('config-school-name');
    const logoInput = document.getElementById('config-site-logo');
    const faviconInput = document.getElementById('config-site-favicon');

    if (systemNameInput && document.activeElement !== systemNameInput) systemNameInput.value = branding.system_name;
    if (schoolNameInput && document.activeElement !== schoolNameInput) schoolNameInput.value = branding.school_name;
    if (logoInput && document.activeElement !== logoInput) logoInput.value = branding.site_logo;
    if (faviconInput && document.activeElement !== faviconInput) faviconInput.value = branding.site_favicon;

    const logoFileInput = document.getElementById('config-site-logo-file');
    const faviconFileInput = document.getElementById('config-site-favicon-file');
    const hasPendingLogo = !!(logoFileInput?.files?.[0]);
    const hasPendingFavicon = !!(faviconFileInput?.files?.[0]);

    const logoPreview = document.getElementById('config-logo-preview');
    if (logoPreview && !hasPendingLogo) {
        logoPreview.onerror = () => {
            logoPreview.onerror = null;
            logoPreview.src = getBrandingDefaults().site_logo;
        };
        logoPreview.src = branding.site_logo;
    }

    const faviconPreview = document.getElementById('config-favicon-preview');
    if (faviconPreview && !hasPendingFavicon) {
        faviconPreview.onerror = () => {
            faviconPreview.onerror = null;
            faviconPreview.src = getBrandingDefaults().site_favicon;
        };
        faviconPreview.src = branding.site_favicon;
    }

    const headerLogo = document.getElementById('brand-logo-header');
    if (headerLogo) {
        headerLogo.onerror = () => {
            headerLogo.onerror = null;
            headerLogo.src = getBrandingDefaults().site_logo;
        };
        headerLogo.src = branding.site_logo;
    }

    const faviconLink = document.querySelector('link[rel="icon"]');
    if (faviconLink) faviconLink.setAttribute('href', branding.site_favicon);

    const pageTitleEl = document.getElementById('page-title');
    if (pageTitleEl) {
        const current = String(pageTitleEl.textContent || '').trim();
        if (current.includes(' - ')) {
            const parts = current.split(' - ');
            const suffix = parts.slice(1).join(' - ').trim();
            pageTitleEl.textContent = suffix ? `${branding.system_name} - ${suffix}` : branding.system_name;
        } else if (!current) {
            pageTitleEl.textContent = branding.system_name;
        }
    }

    updateBrandingUploadStatus('logo', branding);
    updateBrandingUploadStatus('favicon', branding);
    renderHeaderBrandMeta(branding);
}

function bindBrandingInputs() {
    if (brandingInputsBound) return;
    brandingInputsBound = true;

    const logoInput = document.getElementById('config-site-logo');
    const faviconInput = document.getElementById('config-site-favicon');

    if (logoInput) {
        logoInput.addEventListener('input', () => {
            applyBrandingUI({
                ...(AdminState.branding || getBrandingDefaults()),
                site_logo: logoInput.value
            });
        });
    }
    if (faviconInput) {
        faviconInput.addEventListener('input', () => {
            applyBrandingUI({
                ...(AdminState.branding || getBrandingDefaults()),
                site_favicon: faviconInput.value
            });
        });
    }
}

window.triggerBrandingFile = function (type) {
    const els = getBrandingAssetElements(type);
    if (els.input) {
        els.input.click();
    }
};

window.handleBrandingFileChange = function (type, inputEl) {
    const els = getBrandingAssetElements(type);
    const file = inputEl?.files?.[0] || null;
    if (!file) {
        clearBrandingFileSelection(type);
        applyBrandingUI(AdminState.branding);
        return;
    }

    if (file.size > BRANDING_UPLOAD_LIMIT_BYTES) {
        clearBrandingFileSelection(type);
        Swal.fire('ไฟล์ใหญ่เกินไป', 'รองรับไฟล์รูปภาพไม่เกิน 5MB', 'warning');
        applyBrandingUI(AdminState.branding);
        return;
    }
    if (!isSupportedBrandingImageFile(file)) {
        clearBrandingFileSelection(type);
        Swal.fire('ชนิดไฟล์ไม่รองรับ', 'กรุณาเลือกไฟล์ PNG, JPG, WEBP หรือ GIF', 'warning');
        applyBrandingUI(AdminState.branding);
        return;
    }

    if (els.preview) {
        revokePreviewObjectUrl(els.preview);
        const objectUrl = URL.createObjectURL(file);
        els.preview.dataset.objectUrl = objectUrl;
        els.preview.src = objectUrl;
    }
    updateBrandingUploadStatus(type, AdminState.branding);
};

window.clearBrandingFile = function (type) {
    clearBrandingFileSelection(type);
    applyBrandingUI(AdminState.branding);
};

// ============================================
// Utility
// ============================================
function esc(str) {
    if (str === null || str === undefined) return '';
    const div = document.createElement('div');
    div.textContent = String(str);
    return div.innerHTML;
}

function formatThaiLevel(levelValue) {
    const raw = String(levelValue ?? '').trim();
    if (!raw || raw === '-') return '-';
    const normalized = raw.replace(/^ม\.?/u, '').trim();
    if (!normalized) return '-';
    return `ม.${normalized}`;
}

function formatClassroomLabel(levelValue, roomValue) {
    const level = formatThaiLevel(levelValue);
    const room = String(roomValue ?? '').trim();
    if (!room || room === '-') return level;
    return `${level}/${room}`;
}


function splitTeacherNames(rawTeacherNames) {
    return String(rawTeacherNames || '')
        .split(/[|,]/)
        .map((name) => name.trim())
        .filter(Boolean);
}

function formatTeacherNamesMultiline(rawTeacherNames) {
    const names = splitTeacherNames(rawTeacherNames);
    if (names.length === 0) return '-';
    return names.map((name) => esc(name)).join('<br>');
}

function formatTermLabel(term) {
    if (!term) return '-';
    const no = Number(term.term_no || 0);
    const year = Number(term.academic_year || 0);
    return `ภาคเรียนที่ ${no} ปีการศึกษา ${year}`;
}

function renderAcademicTermsUI() {
    const activeSelect = document.getElementById('active-term-select');
    const resetSelect = document.getElementById('reset-term-select');
    const deleteSelect = document.getElementById('delete-term-select');
    const activeMeta = document.getElementById('active-term-meta');
    const yearInput = document.getElementById('create-term-year');

    const terms = Array.isArray(AdminState.terms) ? AdminState.terms : [];
    const activeId = Number(AdminState.activeTerm?.id || 0);

    const optionsHtml = terms.length === 0
        ? '<option value="">-</option>'
        : terms.map((term) => {
            const id = Number(term.id || 0);
            const label = esc(term.label || formatTermLabel(term));
            return `<option value="${id}">${label}</option>`;
        }).join('');

    if (activeSelect) {
        activeSelect.innerHTML = optionsHtml;
        if (activeId > 0) {
            activeSelect.value = String(activeId);
        }
    }
    if (resetSelect) {
        resetSelect.innerHTML = optionsHtml;
        if (activeId > 0) {
            resetSelect.value = String(activeId);
        }
    }
    if (deleteSelect) {
        deleteSelect.innerHTML = optionsHtml;
        const deleteTarget = terms.find((term) => Number(term.id || 0) !== activeId) || terms[0] || null;
        if (deleteTarget) {
            deleteSelect.value = String(deleteTarget.id || '');
        }
    }

    if (activeMeta) {
        if (AdminState.activeTerm) {
            activeMeta.textContent = `ปัจจุบัน: ${formatTermLabel(AdminState.activeTerm)}`;
        } else {
            activeMeta.textContent = 'ยังไม่พบข้อมูลภาคเรียน';
        }
    }

    if (yearInput && !yearInput.value) {
        const defaultYear = Number(AdminState.activeTerm?.academic_year || 0) || (new Date().getFullYear() + 543);
        yearInput.value = String(defaultYear);
    }

    renderHeaderBrandMeta();
}

// ============================================
// Sidebar Toggle & Logout
// ============================================
window.toggleSidebar = function () {
    const sidebar = document.getElementById('admin-sidebar');
    const overlay = document.getElementById('sidebar-overlay');
    if (sidebar) sidebar.classList.toggle('open');
    if (overlay) overlay.classList.toggle('hidden');
};

window.adminLogout = function () {
    Swal.fire({
        title: 'ต้องการออกจากระบบ?',
        icon: 'question',
        showCancelButton: true,
        confirmButtonText: 'ออกจากระบบ',
        cancelButtonText: 'ยกเลิก'
    }).then(async (result) => {
        if (result.isConfirmed) {
            try {
                const res = await apiFetch('api/logout.php', { method: 'POST' });
                if (res.success) {
                    window.location.href = 'index.php';
                } else {
                    Swal.fire('Error', res.message || 'Logout failed', 'error');
                }
            } catch (e) {
                console.error(e);
                window.location.reload(); // Fallback
            }
        }
    });
};

async function apiFetch(url, options = {}) {
    const defaultHeaders = { 'Content-Type': 'application/json' };
    if (AdminState.csrfToken) {
        defaultHeaders['X-CSRF-TOKEN'] = AdminState.csrfToken;
    }
    options.headers = { ...defaultHeaders, ...(options.headers || {}) };
    try {
        let fetchUrl = url;
        const method = String(options.method || 'GET').toUpperCase();
        if (method === 'GET') {
            const separator = fetchUrl.includes('?') ? '&' : '?';
            fetchUrl += `${separator}_=${Date.now()}`;
        }
        const res = await fetch(fetchUrl, options);

        // Handle Auth Errors (401/403)
        if (res.status === 401 || res.status === 403) {
            Swal.fire({
                icon: 'error',
                title: 'Session Expired',
                text: 'กรุณาเข้าสู่ระบบใหม่',
                showConfirmButton: false,
                timer: 1500
            }).then(() => {
                window.location.href = 'index.php';
            });
            return { success: false, message: 'Unauthorized' };
        }

        if (res.headers.get('content-type')?.includes('text/csv')) return null;

        const text = await res.text();
        try {
            return JSON.parse(text);
        } catch (e) {
            console.error('Invalid JSON response:', text);
            return { success: false, message: 'Server Error (Invalid JSON): ' + text.substring(0, 100) };
        }
    } catch (err) {
        console.error('API Error:', err);
        return { success: false, message: 'เกิดข้อผิดพลาดในการเชื่อมต่อ: ' + err.message };
    }
}

// ============================================
// Init
// ============================================
async function adminInit() {
    // Get CSRF
    const session = await apiFetch('api/session.php');
    if (session.success) {
        AdminState.csrfToken = session.csrf_token || '';
    }

    setupFilters();
    setupPlacesFilters();
    ensureTeacherControls();
    setupTeacherSearch();
    renderStatsCards([]);

    // Parallel Load
    await Promise.all([
        loadConfig(),
        loadClubs(),
        loadPlaces(),
        loadTeachers(),
        loadStudentList()
    ]);

    initAdminAttendanceDefaults();

    // Default View
    showAdminView('dashboard');
    startAdminRealtimePolling();

    document.getElementById('admin-loading').classList.add('hidden');
}

window.viewStudentDetails = async function (id) {
    const s = AdminState.students.find(x => x.student_id == id);
    if (!s) return;

    Swal.fire({
        title: `${s.prefix}${s.name}`,
        html: `
            <div class="text-left space-y-2 text-sm">
                <p><strong>รหัส:</strong> ${s.student_id}</p>
                <p><strong>เพศ:</strong> ${s.gender === 'female' ? 'หญิง' : 'ชาย'}</p>
                <p><strong>ระดับชั้น:</strong> ${s.level} / ${s.room} เลขที่ ${toNum(s.number) > 0 ? s.number : '-'}</p>
                <p><strong>สถานะนักเรียน:</strong> ${esc(s.status_label || s.status || '-')}</p>
                <p><strong>entry_date:</strong> ${s.entry_date || '-'}</p>
                <p><strong>ชุมนุม:</strong> ${s.table_label || 'ยังไม่จอง'}</p>
                <p><strong>สถานะ:</strong> ${s.table_id ? '<span class="text-green-600">จองแล้ว</span>' : '<span class="text-red-500">ยังไม่จอง</span>'}</p>
                ${s.booked_at ? `<p class="text-xs text-gray-500">จองเมื่อ: ${new Date(s.booked_at).toLocaleString('th-TH')}</p>` : ''}
            </div>
        `,
        confirmButtonText: 'ปิด'
    });
}

function setupPlacesFilters() {
    let debounce = null;
    const searchInput = document.getElementById('places-search');
    if (searchInput) {
        searchInput.addEventListener('input', (e) => {
            clearTimeout(debounce);
            debounce = setTimeout(() => {
                AdminState.placesSearchQuery = (e.target.value || '').trim();
                AdminState.placesCurrentPage = 1;
                renderPlaceList();
            }, 300);
        });
    }
    const filterStatus = document.getElementById('places-filter-status');
    if (filterStatus) {
        filterStatus.addEventListener('change', (e) => {
            AdminState.placesFilterStatus = e.target.value;
            AdminState.placesCurrentPage = 1;
            renderPlaceList();
        });
    }
    const filterUsage = document.getElementById('places-filter-usage');
    if (filterUsage) {
        filterUsage.addEventListener('change', (e) => {
            AdminState.placesFilterUsage = e.target.value;
            AdminState.placesCurrentPage = 1;
            renderPlaceList();
        });
    }
}

function setupFilters() {
    let debounce = null;
    const searchInput = document.getElementById('admin-search');
    if (searchInput) {
        searchInput.addEventListener('input', (e) => {
            clearTimeout(debounce);
            debounce = setTimeout(() => {
                AdminState.searchQuery = e.target.value.trim();
                AdminState.currentPage = 1;
                loadStudentList();
            }, 400);
        });
    }

    const filterLevel = document.getElementById('admin-filter-level');
    if (filterLevel) {
        filterLevel.addEventListener('change', (e) => {
            AdminState.filterLevel = e.target.value;
            AdminState.filterRoom = 'all';
            AdminState.currentPage = 1;
            loadStudentList();
        });
    }

    const filterRoom = document.getElementById('admin-filter-room');
    if (filterRoom) {
        filterRoom.addEventListener('change', (e) => {
            AdminState.filterRoom = e.target.value;
            AdminState.currentPage = 1;
            loadStudentList();
        });
    }

    const filterStatus = document.getElementById('admin-filter-status');
    if (filterStatus) {
        filterStatus.addEventListener('change', (e) => {
            AdminState.filterStatus = e.target.value;
            AdminState.currentPage = 1;
            loadStudentList();
        });
    }

    const filterStudentStatus = document.getElementById('admin-filter-student-status');
    if (filterStudentStatus) {
        filterStudentStatus.addEventListener('change', (e) => {
            AdminState.filterStudentStatus = e.target.value;
            AdminState.currentPage = 1;
            loadStudentList();
        });
    }
}

function ensureTeacherControls() {
    const view = document.getElementById('view-teachers');
    if (!view) return;

    const tableCard = document.getElementById('teacher-panel-card')
        || view.querySelector('.bg-white.rounded-xl.shadow-sm.border.border-gray-100.overflow-hidden');
    if (!tableCard) return;

    if (!document.getElementById('teacher-search') || !document.getElementById('teacher-club-filter')) {
        let searchBlock = document.getElementById('teacher-controls-card');
        if (!searchBlock) {
            searchBlock = document.createElement('div');
            searchBlock.id = 'teacher-controls-card';
            searchBlock.className = 'bg-white rounded-xl shadow-sm border border-gray-100 p-4 mb-4';
            tableCard.parentNode.insertBefore(searchBlock, tableCard);
        }
        searchBlock.innerHTML = `
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-3 items-end">
                <div class="relative lg:col-span-2">
                    <label class="block text-xs font-semibold text-gray-500 mb-1.5">ค้นหาข้อมูลครู</label>
                    <svg class="absolute left-3 top-[33px] w-4 h-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path>
                    </svg>
                    <input type="text" id="teacher-search" placeholder="ชื่อครู, รหัสครู, เลขประชาชน, ชื่อชุมนุม..."
                        class="w-full pl-9 pr-4 py-2.5 bg-gray-50 border border-gray-200 rounded-lg text-sm focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 outline-none transition">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-500 mb-1.5">ตัวกรองสถานะชุมนุม</label>
                    <select id="teacher-club-filter"
                        class="w-full px-3 py-2.5 bg-gray-50 border border-gray-200 rounded-lg text-sm focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 outline-none transition">
                        <option value="all">ทั้งหมด</option>
                        <option value="has_club">มีชุมนุมแล้ว</option>
                        <option value="no_club">ยังไม่มีชุมนุม</option>
                    </select>
                </div>
            </div>
        `;
    }

    if (!document.getElementById('teacher-info-bar')) {
        const infoBar = document.createElement('div');
        infoBar.id = 'teacher-info-bar';
        infoBar.className = 'bg-indigo-50/50 px-6 py-2 border-b border-gray-100 text-sm text-indigo-900';
        infoBar.textContent = 'กำลังโหลดข้อมูลครู...';
        tableCard.insertBefore(infoBar, tableCard.firstChild);
    }

    if (!document.getElementById('teacher-list-cards') || !document.getElementById('teacher-list-tbody')) {
        const listWrap = document.createElement('div');
        listWrap.innerHTML = `
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="bg-slate-100/80 border-b border-slate-200 text-[11px] uppercase text-slate-600 font-semibold tracking-wider">
                            <th class="px-6 py-4 w-16">ลำดับ</th>
                            <th class="px-6 py-4 w-32">รหัสครู</th>
                            <th class="px-6 py-4 min-w-[220px]">ชื่อครู</th>
                            <th class="px-6 py-4 w-44">เลขประชาชน</th>
                            <th class="px-6 py-4 w-36">สถานะชุมนุม</th>
                            <th class="px-6 py-4 min-w-[280px]">ชุมนุมที่รับผิดชอบ</th>
                            <th class="px-6 py-4 w-44 text-center">จัดการ</th>
                        </tr>
                    </thead>
                    <tbody id="teacher-list-tbody" class="divide-y divide-slate-100"></tbody>
                </table>
            </div>
            <div id="teacher-list-cards" class="hidden"></div>
        `;
        const infoBar = document.getElementById('teacher-info-bar');
        if (infoBar && infoBar.nextSibling) {
            tableCard.insertBefore(listWrap, infoBar.nextSibling);
        } else {
            tableCard.appendChild(listWrap);
        }
    }

    if (!document.getElementById('teacher-empty')) {
        const empty = document.createElement('div');
        empty.id = 'teacher-empty';
        empty.className = 'hidden py-12 text-center text-gray-400';
        empty.innerHTML = '<p class="text-sm">ยังไม่มีข้อมูลครู</p>';
        tableCard.appendChild(empty);
    }

    if (!document.getElementById('teacher-pagination')) {
        const pagination = document.createElement('div');
        pagination.id = 'teacher-pagination';
        pagination.className = 'bg-white px-6 py-4 border-t border-gray-100 flex items-center justify-between hidden';
        tableCard.appendChild(pagination);
    }
}

function setupTeacherSearch() {
    ensureTeacherControls();
    const input = document.getElementById('teacher-search');
    if (input) {
        if (input.value !== AdminState.teacherSearchQuery) {
            input.value = AdminState.teacherSearchQuery;
        }
        if (input.dataset.bound !== '1') {
            input.dataset.bound = '1';
            input.addEventListener('input', (e) => {
                AdminState.teacherSearchQuery = e.target.value.trim();
                AdminState.teacherCurrentPage = 1;
                renderTeacherTable();
            });
        }
    }

    const clubFilter = document.getElementById('teacher-club-filter');
    if (clubFilter) {
        if (clubFilter.value !== AdminState.teacherClubFilter) {
            clubFilter.value = AdminState.teacherClubFilter;
        }
        if (clubFilter.dataset.bound !== '1') {
            clubFilter.dataset.bound = '1';
            clubFilter.addEventListener('change', (e) => {
                AdminState.teacherClubFilter = String(e.target.value || 'all');
                AdminState.teacherCurrentPage = 1;
                renderTeacherTable();
            });
        }
    }
}

// ============================================
// Navigation
// ============================================
window.showAdminView = function (viewName) {
    // Hide all view sections
    document.querySelectorAll('.view-section').forEach(el => el.classList.add('hidden'));
    // Show selected
    const view = document.getElementById(`view-${viewName}`);
    if (view) view.classList.remove('hidden');

    // Sidebar Active State
    document.querySelectorAll('.sidebar-link').forEach(el => {
        el.classList.remove('active');
        el.classList.add('text-gray-600');
    });

    const navItem = document.getElementById(`nav-${viewName}`);
    if (navItem) {
        navItem.classList.add('active');
        navItem.classList.remove('text-gray-600');
    }

    // Header Title
    const titles = {
        'dashboard': 'Dashboard',
        'clubs': 'จัดการชุมนุม',
        'teachers': 'จัดการครูที่ปรึกษา',
        'students': 'จัดการนักเรียน',
        'places': 'จัดการสถานที่เรียน',
        'attendance': 'สรุปรายงานกิจกรรม',
        'system': 'ตั้งค่าระบบ'
    };
    const titleEl = document.getElementById('page-title');
    if (titleEl) {
        const branding = normalizeBrandingForUI(AdminState.branding);
        const sectionTitle = titles[viewName] || 'Admin Panel';
        titleEl.textContent = `${branding.system_name} - ${sectionTitle}`;
    }

    // Auto-close sidebar on mobile
    if (window.innerWidth < 1024) {
        const sidebar = document.getElementById('admin-sidebar');
        const overlay = document.getElementById('sidebar-overlay');
        if (sidebar) sidebar.classList.remove('open');
        if (overlay) overlay.classList.add('hidden');
    }

    // Lazy Load
    if (viewName === 'teachers') {
        ensureTeacherControls();
        setupTeacherSearch();
        loadTeachers();
    }
    if (viewName === 'dashboard' || viewName === 'clubs') {
        loadClubs();
    }
    if (viewName === 'system') {
        renderSystemStatus();
        renderAcademicTermsUI();
        loadConfig();
    }
    if (viewName === 'places') {
        loadPlaces();
    }
    if (viewName === 'attendance') window.loadAdminAttendanceOverview();
}

function isAdminLiveCountViewActive() {
    const dashboardView = document.getElementById('view-dashboard');
    if (dashboardView && !dashboardView.classList.contains('hidden')) {
        return true;
    }
    const clubsView = document.getElementById('view-clubs');
    if (clubsView && !clubsView.classList.contains('hidden')) {
        return true;
    }
    return false;
}

function stopAdminRealtimePolling() {
    if (AdminState.realtimePollingTimer) {
        clearTimeout(AdminState.realtimePollingTimer);
        AdminState.realtimePollingTimer = null;
    }
    if (AdminState.realtimeClient && typeof AdminState.realtimeClient.stop === 'function') {
        AdminState.realtimeClient.stop();
    }
    AdminState.realtimeClient = null;
}

function applyAdminRealtimeSystemState(heartbeat) {
    if (Number.isFinite(Number(heartbeat.version))) {
        AdminState.bookingVersion = Number(heartbeat.version);
    }

    const nextIsOpen = heartbeat.is_open !== false;
    const nextIsEnabled = heartbeat.is_enabled !== false;
    const hadOpenChange = AdminState.isOpen !== nextIsOpen;
    const hadEnabledChange = AdminState.isManuallyEnabled !== nextIsEnabled;

    AdminState.isOpen = nextIsOpen;
    AdminState.isManuallyEnabled = nextIsEnabled;
    AdminState.allowStudentCancel = heartbeat.allow_student_cancel !== false;

    if (!AdminState.config || typeof AdminState.config !== 'object') {
        AdminState.config = {};
    }
    AdminState.config.start_datetime = String(heartbeat.start_datetime || '');
    AdminState.config.end_datetime = String(heartbeat.end_datetime || '');
    AdminState.config.allow_student_cancel = AdminState.allowStudentCancel;

    if (hadOpenChange || hadEnabledChange || !document.hidden) {
        renderSystemStatus();
        const systemView = document.getElementById('view-system');
        if (systemView && !systemView.classList.contains('hidden')) {
            renderScheduleInfo(AdminState.config);
        }
    }
}

function applyAdminRealtimeClubCounts(payload) {
    if (!Array.isArray(AdminState.clubs)) return false;
    const counts = payload && typeof payload.club_counts === 'object' && payload.club_counts !== null
        ? payload.club_counts
        : null;
    if (!counts) return false;

    let changed = false;
    AdminState.clubs.forEach((club) => {
        const clubId = toNum(club && club.id);
        if (clubId <= 0) return;

        const rawCount = Object.prototype.hasOwnProperty.call(counts, String(clubId))
            ? counts[String(clubId)]
            : (Object.prototype.hasOwnProperty.call(counts, clubId) ? counts[clubId] : undefined);
        if (rawCount === undefined) return;

        const parsedCount = Number(rawCount);
        if (!Number.isFinite(parsedCount)) return;
        const nextCount = Math.max(0, parsedCount);
        const prevCount = Math.max(0, toNum(club.current_members || club.student_count));
        if (nextCount !== prevCount) {
            club.current_members = nextCount;
            club.student_count = nextCount;
            changed = true;
        }
    });

    if (changed && isAdminLiveCountViewActive()) {
        renderClubList();
        renderStatsCards(AdminState.clubs);
    }

    return changed;
}

async function runAdminRealtimeSync(forceFull = false) {
    const viewActive = isAdminLiveCountViewActive();
    if (!viewActive && !forceFull) return;

    if (!forceFull) {
        const beforeVersion = Number(AdminState.bookingVersion || 0);
        const heartbeat = await apiFetch(`api/booking_version.php?v=${encodeURIComponent(String(beforeVersion))}`);
        if (heartbeat && heartbeat.success) {
            applyAdminRealtimeSystemState(heartbeat);
            const versionChanged = Boolean(heartbeat.changed) || (Number(AdminState.bookingVersion || 0) !== beforeVersion);
            if (!versionChanged) {
                return;
            }
        }
    }

    if (viewActive) {
        await loadClubs();
    }
}

function getAdminRealtimeConfig() {
    const rawConfig = window.APP_REALTIME || {};
    const realtimeConfig = { ...rawConfig };

    // Keep admin updates responsive even when websocket falls back to polling.
    const parsedMin = Number(realtimeConfig.fallbackMinMs);
    const parsedMax = Number(realtimeConfig.fallbackMaxMs);
    const safeMin = Number.isFinite(parsedMin) && parsedMin > 0 ? parsedMin : 20000;
    const safeMax = Number.isFinite(parsedMax) && parsedMax > 0 ? parsedMax : 30000;
    const cappedMin = Math.min(safeMin, 3000);
    const cappedMax = Math.min(safeMax, 5000);

    realtimeConfig.fallbackMinMs = Math.max(1000, Math.min(cappedMin, cappedMax));
    realtimeConfig.fallbackMaxMs = Math.max(realtimeConfig.fallbackMinMs, cappedMax);

    return realtimeConfig;
}

function startAdminRealtimePolling() {
    stopAdminRealtimePolling();

    const realtimeConfig = getAdminRealtimeConfig();
    if (typeof createRealtimeSocket === 'function') {
        AdminState.realtimeClient = createRealtimeSocket(realtimeConfig, {
            name: 'admin-dashboard',
            onFallbackPoll: async () => {
                await runAdminRealtimeSync(false);
            },
            onMessage: async (payload) => {
                if (!payload || typeof payload !== 'object') return;
                const eventType = String(payload.type || '').toLowerCase();
                if (eventType === 'pong') return;
                if (eventType === 'booking_update') {
                    const previousVersion = Number(AdminState.bookingVersion || 0);
                    applyAdminRealtimeSystemState(payload);
                    const appliedDelta = applyAdminRealtimeClubCounts(payload);

                    const incomingVersion = Number(payload.version || 0);
                    const dashboardView = document.getElementById('view-dashboard');
                    const dashboardVisible = Boolean(dashboardView && !dashboardView.classList.contains('hidden'));
                    const shouldReload = dashboardVisible
                        || Boolean(payload.meta_changed)
                        || (!appliedDelta && (Boolean(payload.changed) || (incomingVersion > previousVersion)));
                    if (shouldReload && isAdminLiveCountViewActive()) {
                        await loadClubs();
                    }
                }
            },
            onError: (err) => {
                console.warn('Admin realtime socket error:', err);
            },
        });
        AdminState.realtimeClient.start();
    } else {
        const minMs = Number(realtimeConfig.fallbackMinMs || 20000);
        const maxMs = Number(realtimeConfig.fallbackMaxMs || 30000);
        const runLoop = async () => {
            await runAdminRealtimeSync(false);
            const delay = minMs + Math.floor(Math.random() * Math.max(1, (maxMs - minMs + 1)));
            AdminState.realtimePollingTimer = setTimeout(runLoop, delay);
        };
        runLoop();
    }
}

// ============================================
// Data Loading
// ============================================
async function loadConfig() {
    const data = await apiFetch('api/admin/config.php');
    if (data.success) {
        AdminState.config = data.config;
        AdminState.branding = normalizeBrandingForUI(data.branding);
        AdminState.themeColors = normalizeThemeColorsForUI(data.theme_colors);
        AdminState.terms = Array.isArray(data.terms) ? data.terms : [];
        AdminState.activeTerm = data.active_term || null;
        AdminState.isOpen = data.config.isOpen;
        AdminState.allowStudentCancel = data.config.allow_student_cancel !== false;
        // Parse raw DB value for switch state (default to 1 if missing)
        const raw = data.raw && data.raw.is_open !== undefined ? parseInt(data.raw.is_open) : 1;
        AdminState.isManuallyEnabled = raw === 1;
        renderSystemStatus();

        // Populate schedule datetime inputs from saved config
        const startInput = document.getElementById('config-start-datetime');
        const endInput = document.getElementById('config-end-datetime');
        const allowCancelInput = document.getElementById('config-allow-student-cancel');
        if (startInput) startInput.value = data.config.start_datetime || '';
        if (endInput) endInput.value = data.config.end_datetime || '';
        if (allowCancelInput) allowCancelInput.checked = AdminState.allowStudentCancel;

        // Show current schedule info under the status
        renderScheduleInfo(data.config);
        applyBrandingUI(AdminState.branding);
        applyThemeColorsUI(AdminState.themeColors);
        bindBrandingInputs();
        bindThemeColorInputs();
        renderAcademicTermsUI();
    }
}

function renderScheduleInfo(config) {
    let infoEl = document.getElementById('schedule-info-display');
    if (!infoEl) return;

    const start = config.start_datetime || '';
    const end = config.end_datetime || '';

    if (!start && !end) {
        infoEl.innerHTML = '<p class="text-sm text-gray-400 italic">ยังไม่ได้ตั้งเวลาเปิด-ปิด (เปิดตลอดเมื่อเปิดสวิตช์)</p>';
        return;
    }

    const formatDT = (dt) => {
        if (!dt) return '-';
        try {
            const d = new Date(dt);
            return d.toLocaleString('th-TH', {
                day: 'numeric', month: 'short', year: 'numeric',
                hour: '2-digit', minute: '2-digit'
            });
        } catch { return dt; }
    };

    const now = new Date();
    const startDate = start ? new Date(start) : null;
    const endDate = end ? new Date(end) : null;

    let statusText = '';
    let statusColor = 'text-gray-500';
    if (endDate && now > endDate) {
        statusText = '(สิ้นสุดแล้ว)';
        statusColor = 'text-red-500 font-semibold';
    } else if (startDate && now < startDate) {
        statusText = '(ยังไม่เริ่ม)';
        statusColor = 'text-orange-500 font-semibold';
    } else if (startDate && endDate) {
        statusText = '(อยู่ในช่วงเวลา)';
        statusColor = 'text-green-600 font-semibold';
    }

    infoEl.innerHTML = `
        <div class="flex items-center gap-2 text-sm">
            <svg class="w-4 h-4 text-indigo-400 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"></path></svg>
            <span class="text-gray-600">เริ่ม: <strong>${formatDT(start)}</strong></span>
        </div>
        <div class="flex items-center gap-2 text-sm mt-1">
            <svg class="w-4 h-4 text-indigo-400 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
            <span class="text-gray-600">สิ้นสุด: <strong>${formatDT(end)}</strong></span>
            <span class="${statusColor}">${statusText}</span>
        </div>
    `;
}

async function loadClubs() {
    if (AdminState.loadClubsPromise) {
        return AdminState.loadClubsPromise;
    }

    AdminState.loadClubsPromise = (async () => {
        const data = await apiFetch('api/admin/clubs.php');
        if (!data || !data.success) {
            AdminState.clubs = [];
            AdminState.dashboardLevelCapacity = null;
            renderClubList();
            renderStatsCards([]);
            return;
        }

        if (Number.isFinite(Number(data.version))) {
            AdminState.bookingVersion = Number(data.version);
        }

        AdminState.clubs = Array.isArray(data.clubs) ? data.clubs : [];
        AdminState.dashboardLevelCapacity = data.level_capacity_summary && typeof data.level_capacity_summary === 'object'
            ? data.level_capacity_summary
            : null;
        AdminState.clubsReloadedAt = Date.now();
        renderClubList();
        renderStatsCards(AdminState.clubs);
        if (document.getElementById('view-attendance') && !document.getElementById('view-attendance').classList.contains('hidden')) {
            window.loadAdminAttendanceOverview();
        }
    })();

    try {
        await AdminState.loadClubsPromise;
    } finally {
        AdminState.loadClubsPromise = null;
    }
}

async function loadPlaces() {
    const data = await apiFetch('api/admin/places.php?t=' + Date.now());
    if (!data.success) {
        return;
    }
    AdminState.places = Array.isArray(data.places) ? data.places : [];
    renderPlaceList();
    renderPlaceOptions();
}

function getSelectedClubPlaceIds() {
    return Array.from(new Set((AdminState.clubSelectedPlaceIds || []).map((id) => toNum(id)).filter((id) => id > 0)));
}

function setSelectedClubPlaceIds(placeIds) {
    AdminState.clubSelectedPlaceIds = Array.from(new Set((Array.isArray(placeIds) ? placeIds : []).map((id) => toNum(id)).filter((id) => id > 0)));
    renderPlaceOptions();
}

function renderSelectedClubPlaces() {
    const root = document.getElementById('club-selected-places');
    const helper = document.getElementById('club-place-helper');
    if (!root) return;

    const selectedIds = getSelectedClubPlaceIds();
    if (selectedIds.length === 0) {
        root.innerHTML = '<span class="text-sm text-gray-500">ยังไม่ได้เลือกห้องเรียน</span>';
        if (helper) {
            helper.textContent = 'เลือกจากรายการแล้วกดเพิ่มห้องได้หลายครั้ง ระบบจะบันทึกทุกห้องที่เลือกไว้ให้ชุมนุมนี้';
        }
        return;
    }

    root.innerHTML = selectedIds.map((placeId) => {
        const place = (AdminState.places || []).find((item) => toNum(item.id) === placeId);
        const placeName = place?.place_name || `ห้อง #${placeId}`;
        return `
            <span class="inline-flex items-center gap-2 rounded-lg border border-emerald-200 bg-white px-2.5 py-1.5 text-xs font-semibold text-emerald-700 shadow-sm">
                <span>${esc(placeName)}</span>
                <button type="button" onclick="removeClubPlaceSelection(${placeId})" class="text-emerald-500 hover:text-rose-600 font-bold leading-none" aria-label="ลบห้องเรียน">&times;</button>
            </span>
        `;
    }).join('');

    if (helper) {
        helper.textContent = `เลือกห้องไว้แล้ว ${selectedIds.length} ห้อง สามารถเพิ่มห้องจากรายการต่อได้ และถ้าพิมพ์สถานที่เอง ระบบจะบันทึกเพิ่มให้อีก 1 ห้องตอนกดบันทึก`;
    }
}

window.addClubPlaceSelection = function () {
    const select = document.getElementById('club-place-id');
    if (!select) return;

    const placeId = toNum(select.value);
    if (placeId <= 0) return;

    const selectedIds = getSelectedClubPlaceIds();
    if (!selectedIds.includes(placeId)) {
        selectedIds.push(placeId);
        AdminState.clubSelectedPlaceIds = selectedIds;
    }

    select.value = '';
    renderPlaceOptions();
};

window.removeClubPlaceSelection = function (placeId) {
    AdminState.clubSelectedPlaceIds = getSelectedClubPlaceIds().filter((id) => id !== toNum(placeId));
    renderPlaceOptions();
};

function renderPlaceOptions(selectedId = null) {
    const select = document.getElementById('club-place-id');
    if (!select) return;

    const selectedIds = new Set(getSelectedClubPlaceIds());
    const normalizedSelected = selectedId == null ? '' : String(selectedId);
    const options = ['<option value="">-- เลือกสถานที่ --</option>']
        .concat((AdminState.places || [])
            .filter((p) => (toNum(p.is_active) === 1 || selectedIds.has(toNum(p.id)) || String(p.id) === normalizedSelected) && !selectedIds.has(toNum(p.id)))
            .map((p) => `<option value="${toNum(p.id)}">${esc(p.place_name || '')}</option>`));

    select.innerHTML = options.join('');
    if (normalizedSelected) {
        select.value = normalizedSelected;
    }
    renderSelectedClubPlaces();
}

function renderPlaceList() {
    const root = document.getElementById('admin-places-list');
    const infoBar = document.getElementById('places-info-bar');
    if (!root) return;

    const allPlaces = Array.isArray(AdminState.places) ? AdminState.places : [];
    const q = (AdminState.placesSearchQuery || '').toLowerCase().replace(/\s+/g, '');
    const filterStatus = AdminState.placesFilterStatus || 'all';
    const filterUsage = AdminState.placesFilterUsage || 'all';

    let filtered = allPlaces.filter((p) => {
        if (q) {
            const name = String(p.place_name || '').toLowerCase().replace(/\s+/g, '');
            if (!name.includes(q)) return false;
        }
        if (filterStatus === 'active' && toNum(p.is_active) !== 1) return false;
        if (filterStatus === 'inactive' && toNum(p.is_active) === 1) return false;
        const clubsCount = toNum(p.clubs_count);
        if (filterUsage === 'used' && clubsCount === 0) return false;
        if (filterUsage === 'unused' && clubsCount > 0) return false;
        return true;
    });

    const perPage = AdminState.placesPerPage || 10;
    const totalFiltered = filtered.length;
    const totalPages = Math.max(1, Math.ceil(totalFiltered / perPage));
    let page = Math.min(AdminState.placesCurrentPage || 1, totalPages);
    if (page < 1) page = 1;
    AdminState.placesCurrentPage = page;

    const start = (page - 1) * perPage;
    const pagePlaces = filtered.slice(start, start + perPage);

    if (infoBar) {
        infoBar.textContent = totalFiltered === 0
            ? 'ไม่พบข้อมูล'
            : `แสดง ${start + 1}-${Math.min(start + perPage, totalFiltered)} จาก ${totalFiltered} รายการ`;
    }

    if (pagePlaces.length === 0) {
        root.innerHTML = '<tr><td colspan="5" class="px-4 py-6 text-center text-sm text-gray-500">' +
            (allPlaces.length === 0 ? 'ยังไม่มีข้อมูลสถานที่' : 'ไม่พบข้อมูลที่ตรงกับตัวค้นหา หรือตัวกรอง') + '</td></tr>';
        renderPlacesPagination({ page: 1, total_pages: 1 });
        return;
    }

    root.innerHTML = pagePlaces.map((p, idx) => {
        const isActive = toNum(p.is_active) === 1;
        const statusBadge = isActive
            ? '<span class="inline-flex px-2 py-1 rounded-full bg-emerald-100 text-emerald-700 text-xs font-semibold">เปิดใช้งาน</span>'
            : '<span class="inline-flex px-2 py-1 rounded-full bg-slate-100 text-slate-600 text-xs font-semibold">ปิดใช้งาน</span>';
        const rowNum = start + idx + 1;
        return `
            <tr class="hover:bg-slate-50/80 transition">
                <td class="px-4 py-3 text-sm text-slate-500">${rowNum}</td>
                <td class="px-4 py-3">
                    <p class="font-semibold text-slate-800">${esc(p.place_name || '-')}</p>
                </td>
                <td class="px-4 py-3 text-center">${statusBadge}</td>
                <td class="px-4 py-3 text-center font-semibold text-slate-700">${toNum(p.clubs_count)}</td>
                <td class="px-4 py-3 text-center">
                    <div class="inline-flex items-center gap-1.5">
                        <button onclick="openPlaceForm(${toNum(p.id)})" class="px-2.5 py-1.5 rounded-lg bg-white border border-slate-200 text-xs text-slate-700 hover:bg-slate-100">แก้ไข</button>
                        <button onclick="deletePlace(${toNum(p.id)})" class="px-2.5 py-1.5 rounded-lg bg-red-50 border border-red-100 text-xs text-red-600 hover:bg-red-100">ลบ</button>
                    </div>
                </td>
            </tr>
        `;
    }).join('');

    renderPlacesPagination({ page, total_pages: totalPages, total: totalFiltered });
}

function renderPlacesPagination(pagination) {
    const el = document.getElementById('places-pagination');
    if (!el) return;
    if (!pagination || pagination.total_pages <= 1) {
        el.classList.add('hidden');
        el.innerHTML = '';
        return;
    }
    el.classList.remove('hidden');
    el.innerHTML = `
        <div class="text-xs text-gray-500">หน้า ${pagination.page} / ${pagination.total_pages}</div>
        <div class="flex gap-2">
            <button onclick="goToPlacesPage(${pagination.page - 1})" ${pagination.page <= 1 ? 'disabled' : ''} class="px-3 py-1 text-xs border rounded disabled:opacity-30 hover:bg-gray-50">ย้อนกลับ</button>
            <button onclick="goToPlacesPage(${pagination.page + 1})" ${pagination.page >= pagination.total_pages ? 'disabled' : ''} class="px-3 py-1 text-xs border rounded disabled:opacity-30 hover:bg-gray-50">ถัดไป</button>
        </div>
    `;
}

window.goToPlacesPage = function (p) {
    if (p < 1) return;
    AdminState.placesCurrentPage = p;
    renderPlaceList();
};

window.openPlaceForm = async function (id = 0) {
    let title = 'เพิ่มสถานที่';
    let value = '';
    let isActive = true;

    if (id) {
        const place = (AdminState.places || []).find((p) => toNum(p.id) === toNum(id));
        if (!place) return;
        title = 'แก้ไขสถานที่';
        value = place.place_name || '';
        isActive = toNum(place.is_active) === 1;
    }

    const result = await Swal.fire({
        title,
        html: `
            <div class="space-y-3 text-left">
                <div>
                    <label class="text-sm text-gray-600">ชื่อสถานที่</label>
                    <input id="place-name-input" class="w-full mt-1 px-3 py-2 border rounded-lg text-sm" value="${esc(value)}" />
                </div>
                <label class="flex items-center gap-2 text-sm text-gray-700">
                    <input id="place-active-input" type="checkbox" class="h-4 w-4 text-indigo-600 rounded" ${isActive ? 'checked' : ''} />
                    เปิดใช้งาน
                </label>
            </div>
        `,
        showCancelButton: true,
        confirmButtonText: 'บันทึก',
        cancelButtonText: 'ยกเลิก',
        preConfirm: () => {
            const placeName = document.getElementById('place-name-input')?.value?.trim() || '';
            const active = document.getElementById('place-active-input')?.checked ? 1 : 0;
            if (!placeName) {
                Swal.showValidationMessage('กรุณาระบุชื่อสถานที่');
                return false;
            }
            return { placeName, active };
        },
    });

    if (!result.isConfirmed || !result.value) return;

    const payload = id
        ? { action: 'update', id, place_name: result.value.placeName, is_active: result.value.active }
        : { action: 'create', place_name: result.value.placeName };

    const res = await apiFetch('api/admin/places.php', {
        method: 'POST',
        body: JSON.stringify(payload),
    });

    if (!res.success) {
        Swal.fire('Error', res.message || 'ไม่สามารถบันทึกสถานที่ได้', 'error');
        return;
    }

    await loadPlaces();
    Swal.fire('สำเร็จ', res.message || 'บันทึกสถานที่เรียบร้อย', 'success');
};

window.deletePlace = async function (id) {
    const place = (AdminState.places || []).find((p) => toNum(p.id) === toNum(id));
    if (!place) return;

    const confirm = await Swal.fire({
        title: 'ยืนยันการลบสถานที่?',
        text: `${place.place_name} จะถูกนำออกจากรายการสถานที่`,
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#dc2626',
        confirmButtonText: 'ลบสถานที่',
        cancelButtonText: 'ยกเลิก',
    });
    if (!confirm.isConfirmed) return;

    const res = await apiFetch('api/admin/places.php', {
        method: 'POST',
        body: JSON.stringify({ action: 'delete', id }),
    });

    if (!res.success) {
        Swal.fire('Error', res.message || 'ลบสถานที่ไม่สำเร็จ', 'error');
        return;
    }

    await loadPlaces();
    Swal.fire('สำเร็จ', res.message || 'ลบสถานที่เรียบร้อย', 'success');
};

function initAdminAttendanceDefaults() {
    const endEl = document.getElementById('admin-attendance-end');
    const startEl = document.getElementById('admin-attendance-start');
    const searchEl = document.getElementById('admin-attendance-search');
    if (!endEl || !startEl) return;

    const today = new Date().toISOString().slice(0, 10);
    endEl.value = today;
    startEl.value = `${today.slice(0, 8)}01`;
    if (!startEl.dataset.bound) {
        startEl.dataset.bound = '1';
        startEl.addEventListener('change', () => {
            if (document.getElementById('view-attendance') && !document.getElementById('view-attendance').classList.contains('hidden')) {
                window.loadAdminAttendanceOverview();
            }
        });
    }
    if (!endEl.dataset.bound) {
        endEl.dataset.bound = '1';
        endEl.addEventListener('change', () => {
            if (document.getElementById('view-attendance') && !document.getElementById('view-attendance').classList.contains('hidden')) {
                window.loadAdminAttendanceOverview();
            }
        });
    }
    if (searchEl) {
        if (AdminState.attendanceSearchQuery && !searchEl.value) {
            searchEl.value = AdminState.attendanceSearchQuery;
        }
        if (!searchEl.dataset.bound) {
            searchEl.dataset.bound = '1';
            searchEl.addEventListener('input', () => {
                AdminState.attendanceSearchQuery = (searchEl.value || '').trim();
                applyAdminAttendanceSearchFilter();
            });
        }
    }
}

function getAdminAttendanceRange() {
    const startEl = document.getElementById('admin-attendance-start');
    const endEl = document.getElementById('admin-attendance-end');
    if (!startEl || !endEl) return null;

    let startDate = startEl.value || '';
    let endDate = endEl.value || '';

    if (!endDate) {
        endDate = new Date().toISOString().slice(0, 10);
        endEl.value = endDate;
    }
    if (!startDate) {
        startDate = `${endDate.slice(0, 8)}01`;
        startEl.value = startDate;
    }
    if (startDate > endDate) {
        const tmp = startDate;
        startDate = endDate;
        endDate = tmp;
        startEl.value = startDate;
        endEl.value = endDate;
    }
    return { startDate, endDate };
}

function setAdminOverviewStat(id, value) {
    const el = document.getElementById(id);
    if (el) el.textContent = String(value);
}

function toNum(v) {
    const n = Number(v);
    return Number.isFinite(n) ? n : 0;
}

function toPercent(v) {
    return `${toNum(v).toFixed(2)}%`;
}

function formatAttendanceTimes(v) {
    return `${toNum(v)} ครั้ง`;
}

function formatClubCount(v) {
    return `${toNum(v)} ชุมนุม`;
}

let adminAttendanceReportChart = null;

function destroyAdminAttendanceReportChart() {
    if (adminAttendanceReportChart && typeof adminAttendanceReportChart.destroy === 'function') {
        adminAttendanceReportChart.destroy();
    }
    adminAttendanceReportChart = null;
}

function updateAdminReportSummary(cards) {
    const safeCards = Array.isArray(cards) ? cards : [];
    const totalClubs = safeCards.length;
    let submittedCount = 0;
    let imageCount = 0;

    safeCards.forEach((card) => {
        const isSubmitted = Number(card?.report_submitted) === 1 || toNum(card?.report_count) > 0;
        const hasImage = Number(card?.has_image_report) === 1;
        if (isSubmitted) submittedCount += 1;
        if (hasImage) imageCount += 1;
    });

    const pendingCount = Math.max(0, totalClubs - submittedCount);
    const imageMeta = totalClubs > 0
        ? `คิดเป็น ${(imageCount * 100 / totalClubs).toFixed(2)}% ของชุมนุมที่แสดง`
        : 'ยังไม่มีข้อมูลในช่วงวันที่นี้';
    const submittedMeta = totalClubs > 0
        ? `จากทั้งหมด ${formatClubCount(totalClubs)}`
        : 'ยังไม่มีข้อมูลในช่วงวันที่นี้';

    setAdminOverviewStat('admin-report-image-count', formatClubCount(imageCount));
    setAdminOverviewStat('admin-report-image-meta', imageMeta);
    setAdminOverviewStat('admin-report-submitted-count', formatClubCount(submittedCount));
    setAdminOverviewStat('admin-report-submitted-meta', submittedMeta);
    setAdminOverviewStat('admin-report-pending-count', `ยังไม่ส่ง ${formatClubCount(pendingCount)}`);
    setAdminOverviewStat(
        'admin-report-status-caption',
        totalClubs > 0
            ? `ส่งแล้ว ${formatClubCount(submittedCount)} | ยังไม่ส่ง ${formatClubCount(pendingCount)}`
            : 'ส่งรายงานแล้ว เทียบกับ ยังไม่ส่งรายงาน'
    );

    const chartEl = document.getElementById('admin-report-status-chart');
    if (!chartEl) return;

    destroyAdminAttendanceReportChart();

    if (totalClubs <= 0) {
        chartEl.innerHTML = '<div class="min-h-[220px] flex items-center justify-center text-sm text-slate-400">ไม่มีข้อมูลสำหรับแสดงแผนภูมิ</div>';
        return;
    }

    if (!window.ApexCharts) {
        chartEl.innerHTML = `
            <div class="min-h-[220px] flex flex-col items-center justify-center gap-2 text-sm text-slate-500">
                <div>ส่งรายงานแล้ว ${formatClubCount(submittedCount)}</div>
                <div>ยังไม่ส่งรายงาน ${formatClubCount(pendingCount)}</div>
            </div>
        `;
        return;
    }

    chartEl.innerHTML = '';
    adminAttendanceReportChart = new ApexCharts(chartEl, {
        series: [submittedCount, pendingCount],
        chart: {
            type: 'donut',
            height: 240,
            toolbar: { show: false }
        },
        labels: ['ส่งรายงานแล้ว', 'ยังไม่ส่งรายงาน'],
        colors: ['#10b981', '#f43f5e'],
        legend: {
            position: 'bottom',
            horizontalAlign: 'center',
            fontFamily: 'inherit'
        },
        dataLabels: { enabled: false },
        stroke: { width: 0 },
        plotOptions: {
            pie: {
                donut: {
                    size: '68%',
                    labels: {
                        show: true,
                        name: {
                            show: true,
                            offsetY: 16,
                            color: '#64748b'
                        },
                        value: {
                            show: true,
                            offsetY: -12,
                            fontSize: '28px',
                            fontWeight: 800,
                            color: '#0f172a',
                            formatter: (value) => `${Math.round(toNum(value))}`
                        },
                        total: {
                            show: true,
                            label: 'รวม',
                            color: '#64748b',
                            formatter: () => formatClubCount(totalClubs)
                        }
                    }
                }
            }
        },
        tooltip: {
            y: {
                formatter: (value) => formatClubCount(value)
            }
        },
        responsive: [{
            breakpoint: 640,
            options: {
                chart: { height: 220 }
            }
        }]
    });
    adminAttendanceReportChart.render();
}

const ATTENDANCE_TOTAL_SESSIONS = 20;
const PASS_THRESHOLD_PERCENT = 80;
const PASS_MIN_PRESENT_COUNT = Math.ceil((ATTENDANCE_TOTAL_SESSIONS * PASS_THRESHOLD_PERCENT) / 100);

function formatThaiDate(dateValue) {
    if (!dateValue) return '-';
    try {
        return new Date(`${dateValue}T00:00:00`).toLocaleDateString('th-TH', {
            day: '2-digit',
            month: 'short',
            year: 'numeric'
        });
    } catch {
        return String(dateValue);
    }
}

function formatThaiDateTime(dateValue) {
    if (!dateValue) return '-';
    try {
        const d = new Date(String(dateValue).replace(' ', 'T'));
        if (Number.isNaN(d.getTime())) return '-';
        return d.toLocaleString('th-TH', {
            day: '2-digit',
            month: 'short',
            year: 'numeric',
            hour: '2-digit',
            minute: '2-digit'
        });
    } catch {
        return '-';
    }
}

function resolveReportImagePath(path) {
    const value = typeof path === 'string' ? path.trim() : '';
    if (!value) return '';
    if (/^https?:\/\/via\.placeholder\.com/i.test(value)) return '';
    return value;
}

function toMultilineHtml(text) {
    const safe = esc(text || '');
    if (!safe.trim()) return '<span class="text-gray-400 italic">ไม่มีรายละเอียด</span>';
    return safe.replace(/\r?\n/g, '<br>');
}

function bindAdminAttendanceCardActions(cardsEl) {
    if (!cardsEl || cardsEl.dataset.boundAction === '1') return;
    cardsEl.dataset.boundAction = '1';

    const openFromTrigger = (trigger) => {
        if (!trigger) return;
        const clubId = toNum(trigger.getAttribute('data-club-id'));
        const clubName = trigger.getAttribute('data-club-name') || '';
        if (clubId > 0) {
            window.openAdminAttendanceDetail(clubId, clubName);
        }
    };

    cardsEl.addEventListener('click', (event) => {
        if (event.target.closest('[data-export-attendance-club-pdf]')) return;
        const trigger = event.target.closest('[data-open-attendance-detail]');
        openFromTrigger(trigger);
    });

    cardsEl.addEventListener('keydown', (event) => {
        if (event.key !== 'Enter' && event.key !== ' ') return;
        if (event.target.closest('[data-export-attendance-club-pdf]')) return;
        const trigger = event.target.closest('[data-open-attendance-detail]');
        if (!trigger) return;
        event.preventDefault();
        openFromTrigger(trigger);
    });
}

function getAdminAttendanceSearchQuery() {
    const searchEl = document.getElementById('admin-attendance-search');
    const query = searchEl
        ? (searchEl.value || '').trim()
        : (AdminState.attendanceSearchQuery || '').trim();
    AdminState.attendanceSearchQuery = query;
    return query;
}

function filterAdminAttendanceCards(cards, query) {
    const needle = (query || '').trim().toLowerCase();
    if (!needle) return cards;

    return cards.filter((card) => {
        const haystack = [
            card.club_id,
            card.club_name,
            card.teacher_name,
            card.place
        ].map((v) => String(v == null ? '' : v).toLowerCase()).join(' ');
        return haystack.includes(needle);
    });
}

function updateAdminAttendanceSearchMeta(totalCards, filteredCards, query) {
    const metaEl = document.getElementById('admin-attendance-search-meta');
    if (!metaEl) return;

    if (totalCards <= 0) {
        metaEl.textContent = '';
        return;
    }
    if (!query) {
        metaEl.textContent = `ทั้งหมด ${toNum(totalCards)} ชุมนุม`;
        return;
    }
    metaEl.textContent = `ผลการค้นหา "${query}" : ${toNum(filteredCards)} จาก ${toNum(totalCards)} ชุมนุม`;
}

function renderAdminAttendanceCards(cardsEl, cards, query = '') {
    if (!cardsEl) return;
    if (!Array.isArray(cards) || cards.length === 0) {
        const emptyText = query
            ? `ไม่พบชุมนุมที่ตรงกับคำค้นหา "${esc(query)}"`
            : 'ไม่พบข้อมูลชุมนุมในช่วงวันที่ที่เลือก';
        cardsEl.innerHTML = `<div class="bg-white rounded-2xl border border-gray-100 p-8 text-center text-gray-500">${emptyText}</div>`;
        return;
    }

    cardsEl.innerHTML = cards.map((c) => {
        const rate = Math.max(0, Math.min(100, toNum(c.present_rate)));
        const reportSubmitted = Number(c.report_submitted) === 1 || toNum(c.report_count) > 0;
        const hasImageReport = Number(c.has_image_report) === 1;
        const rateBarClass = rate >= PASS_THRESHOLD_PERCENT
            ? 'from-emerald-500 to-green-500'
            : rate >= 60
                ? 'from-amber-500 to-yellow-500'
                : 'from-rose-500 to-red-500';
        const cardToneClass = reportSubmitted
            ? 'border-emerald-200 bg-emerald-50/30'
            : 'border-rose-200 bg-rose-50/20';
        const railToneClass = reportSubmitted
            ? 'from-emerald-500 via-teal-500 to-cyan-500'
            : 'from-rose-500 via-red-500 to-orange-500';
        const reportBadge = reportSubmitted
            ? `<span class="text-[10px] px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-700 font-semibold">ส่งรายงานแล้ว</span>`
            : `<span class="text-[10px] px-2 py-0.5 rounded-full bg-rose-100 text-rose-700 font-semibold">ยังไม่ส่งรายงาน</span>`;
        const imageBadge = hasImageReport
            ? `<span class="text-[10px] px-2 py-0.5 rounded-full bg-sky-100 text-sky-700 font-semibold">มีรูปแนบ</span>`
            : `<span class="text-[10px] px-2 py-0.5 rounded-full bg-slate-100 text-slate-600 font-semibold">ไม่มีรูปแนบ</span>`;

        return `
            <article
                class="group relative overflow-hidden rounded-2xl border ${cardToneClass} shadow-sm hover:shadow-xl transition-all duration-300 cursor-pointer focus-within:ring-2 focus-within:ring-indigo-400"
                data-open-attendance-detail="1"
                data-club-id="${toNum(c.club_id)}"
                data-club-name="${esc(c.club_name || '')}"
                tabindex="0"
                role="button"
            >
                <div class="absolute inset-y-0 left-0 w-1.5 bg-gradient-to-b ${railToneClass}"></div>
                <div class="p-5 pl-6 flex flex-col 2xl:flex-row 2xl:items-center 2xl:justify-between gap-4">
                    <div class="min-w-0 2xl:max-w-[40%]">
                        <div class="flex items-center gap-2 flex-wrap">
                            <span class="inline-flex items-center justify-center rounded-full bg-indigo-50 text-indigo-700 text-xs font-bold px-2.5 py-1">#${toNum(c.club_id)}</span>
                            <h3 class="text-base sm:text-lg font-bold text-slate-800 truncate">${esc(c.club_name || '-')}</h3>
                            ${Number(c.is_active) === 1
                                ? '<span class="text-[10px] px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-700 font-semibold">เปิดใช้งาน</span>'
                                : '<span class="text-[10px] px-2 py-0.5 rounded-full bg-rose-100 text-rose-700 font-semibold">ปิดใช้งาน</span>'
                            }
                            ${reportBadge}
                            ${imageBadge}
                        </div>

                        <div class="mt-3 grid grid-cols-1 sm:grid-cols-2 gap-2 text-xs text-slate-600">
                            <p class="sm:col-span-2">ครูที่ปรึกษา: <span class="block font-semibold text-slate-700 leading-5">${formatTeacherNamesMultiline(c.teacher_name)}</span></p>
                            <p>สถานที่: <span class="font-semibold text-slate-700">${esc(c.place || '-')}</span></p>
                            <p>สมาชิก: <span class="font-semibold text-slate-700">${toNum(c.member_count)}</span> / ${toNum(c.max_seats)}</p>
                            <p>อัปเดตล่าสุด: <span class="font-semibold text-slate-700">${c.last_date ? esc(formatThaiDate(c.last_date)) : '-'}</span></p>
                            <p>สถานะรายงาน: <span class="font-semibold ${reportSubmitted ? 'text-emerald-700' : 'text-rose-700'}">${reportSubmitted ? 'ส่งแล้ว' : 'ยังไม่ส่ง'}</span></p>
                            <p>วันที่รายงาน: <span class="font-semibold text-slate-700">${c.last_report_date ? esc(formatThaiDate(c.last_report_date)) : '-'}</span></p>
                            <p>เวลาส่งรายงาน: <span class="font-semibold text-slate-700">${c.report_submitted_at ? esc(formatThaiDateTime(c.report_submitted_at)) : '-'}</span></p>
                            <p>จำนวนครั้งที่ส่ง: <span class="font-semibold text-slate-700">${toNum(c.report_count)}</span></p>
                        </div>

                        <div class="mt-4">
                            <div class="flex items-center justify-between text-[11px] text-slate-500 mb-1">
                                <span>อัตราการมาเรียน</span>
                                <span class="font-bold text-slate-700">${toPercent(rate)}</span>
                            </div>
                            <div class="h-2.5 rounded-full bg-slate-100 overflow-hidden">
                                <div class="h-full rounded-full bg-gradient-to-r ${rateBarClass}" style="width:${rate}%"></div>
                            </div>
                        </div>
                    </div>

                    <div class="w-full 2xl:w-auto 2xl:min-w-[560px]">
                        <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-2">
                            <div class="rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 text-center">
                                <p class="text-[10px] text-slate-500">รวมบันทึก</p>
                                <p class="text-base font-bold text-slate-800">${formatAttendanceTimes(c.total_records)}</p>
                            </div>
                            <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-3 py-2 text-center">
                                <p class="text-[10px] text-emerald-700">มา</p>
                                <p class="text-base font-bold text-emerald-800">${formatAttendanceTimes(c.present_count)}</p>
                            </div>
                            <div class="rounded-xl border border-yellow-200 bg-yellow-50 px-3 py-2 text-center">
                                <p class="text-[10px] text-yellow-700">ลา</p>
                                <p class="text-base font-bold text-yellow-800">${formatAttendanceTimes(c.leave_count)}</p>
                            </div>
                            <div class="rounded-xl border border-rose-200 bg-rose-50 px-3 py-2 text-center">
                                <p class="text-[10px] text-rose-700">ขาด</p>
                                <p class="text-base font-bold text-rose-800">${formatAttendanceTimes(c.absent_count)}</p>
                            </div>
                            <div class="rounded-xl border border-indigo-200 bg-indigo-50 px-3 py-2 text-center">
                                <p class="text-[10px] text-indigo-700">มาเรียน%</p>
                                <p class="text-base font-bold text-indigo-800">${toPercent(c.present_rate)}</p>
                            </div>
                        </div>
                        <div class="mt-3 flex flex-wrap items-center justify-end gap-2">
                            <button
                                type="button"
                                data-export-attendance-club-pdf="1"
                                onclick="event.stopPropagation(); exportAdminAttendanceClubPdf(${toNum(c.club_id)})"
                                class="inline-flex items-center gap-1 text-xs font-semibold text-emerald-700 bg-emerald-50 border border-emerald-200 rounded-lg px-3 py-1.5 hover:bg-emerald-100 transition"
                            >
                                Export PDF (รายชุมนุม)</button>
                            <span class="inline-flex items-center gap-1 text-xs font-semibold text-indigo-700 bg-indigo-50 border border-indigo-200 rounded-lg px-3 py-1.5">
                                คลิกเพื่อดูรายละเอียดรายงาน
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"></path>
                                </svg>
                            </span>
                        </div>
                    </div>
                </div>
            </article>
        `;
    }).join('');
}

function applyAdminAttendanceSearchFilter() {
    const cardsEl = document.getElementById('admin-attendance-cards');
    if (!cardsEl) return;

    const allCards = Array.isArray(AdminState.attendanceCardsCache) ? AdminState.attendanceCardsCache : [];
    const query = getAdminAttendanceSearchQuery();
    const filteredCards = filterAdminAttendanceCards(allCards, query);

    updateAdminReportSummary(filteredCards);
    renderAdminAttendanceCards(cardsEl, filteredCards, query);
    updateAdminAttendanceSearchMeta(allCards.length, filteredCards.length, query);
}

function renderAttendanceDetailError(message) {
    const studentsEl = document.getElementById('attendance-detail-students');
    const dailyEl = document.getElementById('attendance-detail-daily');
    const safe = esc(message || 'โหลดข้อมูลไม่สำเร็จ');

    if (studentsEl) {
        studentsEl.innerHTML = `<tr><td colspan="7" class="px-3 py-6 text-center text-red-600">${safe}</td></tr>`;
    }
    if (dailyEl) {
        dailyEl.innerHTML = `<tr><td colspan="5" class="px-3 py-6 text-center text-red-600">${safe}</td></tr>`;
    }
}

function renderActivityReportsList(payload) {
    const reportsEl = document.getElementById('attendance-detail-reports');
    if (!reportsEl) return;

    if (!payload || !payload.success) {
        reportsEl.innerHTML = `
            <div class="rounded-lg border border-red-200 bg-red-50 p-4 text-sm text-red-700 text-center">
                โหลดรายงานกิจกรรมไม่สำเร็จ: ${esc((payload && payload.message) || 'Unknown error')}
            </div>
        `;
        return;
    }

    const reports = Array.isArray(payload.reports) ? payload.reports : [];
    if (reports.length === 0) {
        reportsEl.innerHTML = `
            <div class="rounded-lg border border-gray-100 bg-gray-50 p-4 text-sm text-gray-500 text-center">
                ชุมนุมนี้ยังไม่ส่งรายงานกิจกรรม
            </div>
        `;
        return;
    }

    reportsEl.innerHTML = reports.map((r) => {
        const img1 = resolveReportImagePath(r.image1_path);
        const img2 = resolveReportImagePath(r.image2_path);
        const images = [img1, img2].filter(Boolean);

        return `
            <article class="rounded-xl border border-slate-200 bg-slate-50/60 p-3 sm:p-4">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div class="inline-flex items-center gap-2">
                        <span class="inline-flex rounded-full bg-indigo-100 text-indigo-700 text-xs font-semibold px-2.5 py-1">
                            วันที่ ${esc(formatThaiDate(r.activity_date))}
                        </span>
                        <span class="text-xs text-slate-500">
                            บันทึกล่าสุด: ${esc(formatThaiDateTime(r.created_at))}
                        </span>
                    </div>
                </div>

                <div class="mt-2 text-sm text-slate-700 leading-relaxed">
                    ${toMultilineHtml(r.notes)}
                </div>

                <div class="mt-3 grid grid-cols-1 sm:grid-cols-2 gap-3">
                    ${images.length > 0
                        ? images.map((src, idx) => `
                            <a href="${esc(src)}" target="_blank" rel="noopener noreferrer" class="block group">
                                <div class="relative rounded-lg overflow-hidden border border-slate-200 bg-white">
                                    <img src="${esc(src)}" alt="ภาพกิจกรรม ${idx + 1}" class="w-full h-44 object-cover group-hover:scale-[1.02] transition" onerror="this.onerror=null;this.src='assets/no-image.svg'">
                                    <div class="absolute inset-x-0 bottom-0 bg-gradient-to-t from-black/45 to-transparent text-white text-xs px-2 py-1">
                                        ภาพกิจกรรม ${idx + 1}
                                    </div>
                                </div>
                            </a>
                        `).join('')
                        : '<div class="sm:col-span-2 rounded-lg border border-dashed border-slate-300 bg-white p-4 text-xs text-slate-500 text-center">ไม่มีรูปภาพในรายงานนี้</div>'
                    }
                </div>
            </article>
        `;
    }).join('');
}

function ensureAttendancePdfRuntime() {
    if (!window.jspdf || typeof window.jspdf.jsPDF !== 'function' || typeof window.html2canvas !== 'function') {
        throw new Error('ไม่พบโมดูลสร้าง PDF');
    }
}

function formatTeacherNamesPlain(rawValue) {
    return String(rawValue || '')
        .split(/[\r\n,]+/g)
        .map((item) => item.trim())
        .filter(Boolean)
        .join(', ') || '-';
}

function buildAttendancePdfHost(html) {
    const host = document.createElement('section');
    host.style.position = 'fixed';
    host.style.left = '-10000px';
    host.style.top = '0';
    host.style.zIndex = '-1';
    host.style.width = '1120px';
    host.style.background = '#ffffff';
    host.style.color = '#0f172a';
    host.style.fontFamily = "'Sarabun', 'TH Sarabun New', sans-serif";
    host.style.padding = '24px';
    host.style.boxSizing = 'border-box';
    host.innerHTML = html;
    document.body.appendChild(host);
    return host;
}

async function exportAttendanceHostToPdf(host, fileName) {
    ensureAttendancePdfRuntime();
    const { jsPDF } = window.jspdf;
    const canvas = await window.html2canvas(host, {
        scale: 2,
        backgroundColor: '#ffffff',
        useCORS: true,
        allowTaint: true,
        logging: false,
        windowWidth: host.scrollWidth,
        windowHeight: host.scrollHeight,
    });

    const imgData = canvas.toDataURL('image/png');
    const pdf = new jsPDF('p', 'mm', 'a4');
    const pageWidth = pdf.internal.pageSize.getWidth();
    const pageHeight = pdf.internal.pageSize.getHeight();
    const margin = 10;
    const innerHeight = pageHeight - (margin * 2);
    const renderWidth = pageWidth - (margin * 2);
    const renderHeight = (canvas.height * renderWidth) / canvas.width;

    let offsetY = 0;
    let firstPage = true;
    while (offsetY < renderHeight) {
        if (!firstPage) {
            pdf.addPage();
        }
        pdf.addImage(imgData, 'PNG', margin, margin - offsetY, renderWidth, renderHeight, undefined, 'FAST');
        offsetY += innerHeight;
        firstPage = false;
    }

    pdf.save(fileName);
}

function buildAttendanceSummaryTiles(overall) {
    return `
        <div style="display:grid;grid-template-columns:repeat(5,minmax(0,1fr));gap:10px;margin:14px 0 18px;">
            <div style="border:1px solid #e2e8f0;border-radius:12px;padding:10px;background:#f8fafc;"><div style="font-size:12px;color:#64748b;">จำนวนบันทึกทั้งหมด</div><div style="font-size:22px;font-weight:700;color:#0f172a;">${formatAttendanceTimes(overall.total_records)}</div></div>
            <div style="border:1px solid #bbf7d0;border-radius:12px;padding:10px;background:#f0fdf4;"><div style="font-size:12px;color:#15803d;">มาเรียน</div><div style="font-size:22px;font-weight:700;color:#166534;">${formatAttendanceTimes(overall.present)}</div></div>
            <div style="border:1px solid #fde68a;border-radius:12px;padding:10px;background:#fffbeb;"><div style="font-size:12px;color:#a16207;">ลา</div><div style="font-size:22px;font-weight:700;color:#92400e;">${formatAttendanceTimes(overall.leave)}</div></div>
            <div style="border:1px solid #fecaca;border-radius:12px;padding:10px;background:#fef2f2;"><div style="font-size:12px;color:#b91c1c;">ขาด</div><div style="font-size:22px;font-weight:700;color:#991b1b;">${formatAttendanceTimes(overall.absent)}</div></div>
            <div style="border:1px solid #c7d2fe;border-radius:12px;padding:10px;background:#eef2ff;"><div style="font-size:12px;color:#4338ca;">อัตรามาเรียน</div><div style="font-size:22px;font-weight:700;color:#3730a3;">${toPercent(overall.present_rate)}</div></div>
        </div>
    `;
}

function buildAllAttendanceRows(cards) {
    if (!Array.isArray(cards) || cards.length === 0) {
        return '<tr><td colspan="11" style="padding:12px;border:1px solid #e2e8f0;text-align:center;color:#64748b;">ไม่พบข้อมูลในช่วงวันที่ที่เลือก</td></tr>';
    }
    return cards.map((card, idx) => {
        const statusText = Number(card.report_submitted) === 1 || toNum(card.report_count) > 0 ? 'ส่งแล้ว' : 'ยังไม่ส่ง';
        return `
            <tr>
                <td style="padding:8px;border:1px solid #e2e8f0;text-align:center;">${idx + 1}</td>
                <td style="padding:8px;border:1px solid #e2e8f0;">${esc(card.club_name || '-')}</td>
                <td style="padding:8px;border:1px solid #e2e8f0;">${esc(formatTeacherNamesPlain(card.teacher_name))}</td>
                <td style="padding:8px;border:1px solid #e2e8f0;">${esc(card.place || '-')}</td>
                <td style="padding:8px;border:1px solid #e2e8f0;text-align:center;">${toNum(card.member_count)} / ${toNum(card.max_seats)}</td>
                <td style="padding:8px;border:1px solid #e2e8f0;text-align:center;">${formatAttendanceTimes(card.present_count)}</td>
                <td style="padding:8px;border:1px solid #e2e8f0;text-align:center;">${formatAttendanceTimes(card.leave_count)}</td>
                <td style="padding:8px;border:1px solid #e2e8f0;text-align:center;">${formatAttendanceTimes(card.absent_count)}</td>
                <td style="padding:8px;border:1px solid #e2e8f0;text-align:center;">${formatAttendanceTimes(card.total_records)}</td>
                <td style="padding:8px;border:1px solid #e2e8f0;text-align:center;">${toPercent(card.present_rate)}</td>
                <td style="padding:8px;border:1px solid #e2e8f0;text-align:center;">${statusText}</td>
            </tr>
        `;
    }).join('');
}

function buildClubStudentsRows(students) {
    if (!Array.isArray(students) || students.length === 0) {
        return '<tr><td colspan="8" style="padding:12px;border:1px solid #e2e8f0;text-align:center;color:#64748b;">ไม่พบข้อมูลรายนักเรียน</td></tr>';
    }
    return students.map((student, idx) => {
        const fullName = `${student.prefix || ''}${student.name || ''}`.trim() || '-';
        return `
            <tr>
                <td style="padding:8px;border:1px solid #e2e8f0;text-align:center;">${idx + 1}</td>
                <td style="padding:8px;border:1px solid #e2e8f0;">${esc(student.student_id || '-')}</td>
                <td style="padding:8px;border:1px solid #e2e8f0;">${esc(fullName)}</td>
                <td style="padding:8px;border:1px solid #e2e8f0;text-align:center;">${esc(student.level || '-')}</td>
                <td style="padding:8px;border:1px solid #e2e8f0;text-align:center;">${esc(student.room || '-')}</td>
                <td style="padding:8px;border:1px solid #e2e8f0;text-align:center;">${toNum(student.present_days)}</td>
                <td style="padding:8px;border:1px solid #e2e8f0;text-align:center;">${toNum(student.leave_days)}</td>
                <td style="padding:8px;border:1px solid #e2e8f0;text-align:center;">${toNum(student.absent_days)}</td>
            </tr>
        `;
    }).join('');
}

function buildClubDailyRows(dailyRows) {
    if (!Array.isArray(dailyRows) || dailyRows.length === 0) {
        return '<tr><td colspan="5" style="padding:12px;border:1px solid #e2e8f0;text-align:center;color:#64748b;">ไม่พบข้อมูลรายวัน</td></tr>';
    }
    return dailyRows.map((daily) => `
        <tr>
            <td style="padding:8px;border:1px solid #e2e8f0;">${esc(formatThaiDate(daily.date))}</td>
            <td style="padding:8px;border:1px solid #e2e8f0;text-align:center;">${formatAttendanceTimes(daily.present_count)}</td>
            <td style="padding:8px;border:1px solid #e2e8f0;text-align:center;">${formatAttendanceTimes(daily.leave_count)}</td>
            <td style="padding:8px;border:1px solid #e2e8f0;text-align:center;">${formatAttendanceTimes(daily.absent_count)}</td>
            <td style="padding:8px;border:1px solid #e2e8f0;text-align:center;">${formatAttendanceTimes(daily.total_count)}</td>
        </tr>
    `).join('');
}

window.exportAdminAttendanceAllPdf = async function exportAdminAttendanceAllPdf() {
    const range = getAdminAttendanceRange();
    if (!range) return;

    Swal.fire({
        title: 'กำลังสร้าง PDF',
        text: 'โปรดรอสักครู่...',
        allowOutsideClick: false,
        didOpen: () => Swal.showLoading(),
    });

    try {
        const res = await apiFetch(`api/admin/attendance_cards.php?start_date=${encodeURIComponent(range.startDate)}&end_date=${encodeURIComponent(range.endDate)}&t=${Date.now()}`);
        if (!res.success) {
            throw new Error(res.message || 'โหลดข้อมูลรายชุมนุมไม่สำเร็จ');
        }

        const cards = Array.isArray(res.cards) ? res.cards : [];
        if (cards.length === 0) {
            throw new Error('ไม่พบข้อมูลรายงานในช่วงวันที่ที่เลือก');
        }
        ensureAttendancePdfRuntime();
        const { jsPDF } = window.jspdf;
        const pdf = new jsPDF('p', 'mm', 'a4');
        const failedClubs = [];
        let renderedPages = 0;

        for (let i = 0; i < cards.length; i += 1) {
            const card = cards[i] || {};
            Swal.update({
                title: 'กำลังสร้าง PDF',
                text: `กำลังประมวลผลรายงาน ${i + 1}/${cards.length} : ${String(card.club_name || `ชุมนุม ${i + 1}`)}`,
            });

            try {
                const pageData = await fetchAdminClubReportPageData(card, range);
                await appendAdminClubReportPageToPdf(pdf, pageData, renderedPages === 0);
                renderedPages += 1;
            } catch (error) {
                failedClubs.push(String(card.club_name || `Club ${toNum(card.club_id)}`));
                console.error('skip club in all-export:', card, error);
            }
        }

        if (renderedPages === 0) {
            throw new Error('ไม่สามารถสร้างรายงานรายชุมนุมได้เลย');
        }

        pdf.save(`club_report_all_${range.startDate}_${range.endDate}.pdf`);

        if (failedClubs.length > 0) {
            Swal.fire(
                'สำเร็จบางส่วน',
                `สร้าง PDF ได้ ${renderedPages} ชุมนุม และข้าม ${failedClubs.length} ชุมนุมที่ข้อมูลไม่ครบ`,
                'warning'
            );
            return;
        }

        Swal.fire('สำเร็จ', 'Export PDF รวมทุกชุมนุมเรียบร้อยแล้ว', 'success');
    } catch (error) {
        Swal.fire('ผิดพลาด', error.message || 'Export PDF ไม่สำเร็จ', 'error');
    }
};

async function fetchAdminClubReportPageData(cardInput, range) {
    const card = cardInput && typeof cardInput === 'object' ? cardInput : {};
    const clubIdNum = toNum(card.club_id);
    if (clubIdNum <= 0) {
        throw new Error('ไม่พบรหัสชุมนุม');
    }

    const reportRes = await apiFetch(`api/admin/activity_reports.php?club_id=${clubIdNum}&start_date=${encodeURIComponent(range.startDate)}&end_date=${encodeURIComponent(range.endDate)}&t=${Date.now()}`);
    if (!reportRes.success) {
        throw new Error(reportRes.message || 'โหลดข้อมูลรายงานกิจกรรมไม่สำเร็จ');
    }

    const reports = Array.isArray(reportRes.reports) ? reportRes.reports : [];
    const latestReport = reports[0] || null;
    const rawReportDate = latestReport ? String(latestReport.activity_date || '').trim() : '';
    const reportDate = /^\d{4}-\d{2}-\d{2}$/.test(rawReportDate) ? rawReportDate : '';

    let clubName = String(card.club_name || `ชุมนุม ${clubIdNum}`);
    let students = [];

    if (reportDate) {
        const overviewRes = await apiFetch(
            `api/admin/attendance_overview.php?club_id=${clubIdNum}&start_date=${encodeURIComponent(reportDate)}&end_date=${encodeURIComponent(reportDate)}&t=${Date.now()}`
        );
        if (!overviewRes.success) {
            throw new Error(overviewRes.message || 'โหลดข้อมูลการมาเรียนรายชุมนุมไม่สำเร็จ');
        }

        const club = overviewRes.club || {};
        clubName = String(club.name || clubName);
        students = Array.isArray(overviewRes.students) ? overviewRes.students : [];
    }

    const evaluationEndDate = reportDate || range.endDate;
    const overviewAllRes = await apiFetch(
        `api/admin/attendance_overview.php?club_id=${clubIdNum}&start_date=1900-01-01&end_date=${encodeURIComponent(evaluationEndDate)}&t=${Date.now()}`
    );
    if (!overviewAllRes.success) {
        throw new Error(overviewAllRes.message || 'ไม่สามารถคำนวณผลผ่าน/ไม่ผ่านได้');
    }

    const summaryClub = overviewAllRes.club || {};
    clubName = String(summaryClub.name || clubName);
    const summaryStudents = Array.isArray(overviewAllRes.students) ? overviewAllRes.students : [];
    const totalCount = summaryStudents.length > 0
        ? summaryStudents.length
        : Math.max(toNum(card.member_count), students.length);

    let passCount = 0;
    let failCount = 0;
    summaryStudents.forEach((student) => {
        const presentDays = toNum(student.present_days);
        if (presentDays >= PASS_MIN_PRESENT_COUNT) passCount += 1;
        else failCount += 1;
    });
    if (summaryStudents.length === 0) {
        failCount = totalCount;
    }
    const passRate = totalCount > 0 ? ((passCount / totalCount) * 100).toFixed(2) : '0.00';

    const advisorRaw = String(card.teacher_name || '').trim();
    const advisorNames = advisorRaw
        ? advisorRaw.split(/[|,]/).map((item) => item.trim()).filter(Boolean)
        : [];
    const advisorNamesHtml = advisorNames.length > 0 ? advisorNames.map((name) => esc(name)).join('<br>') : '-';

    const noteSource = latestReport ? String(latestReport.notes || '').trim() : '';
    const mergedNotes = noteSource || 'ยังไม่ส่งรายงานกิจกรรม';
    const limitedNotes = mergedNotes.length > 1200 ? `${mergedNotes.slice(0, 1200)}...` : mergedNotes;
    const notesHtml = esc(limitedNotes).replace(/\r?\n/g, '<br>');

    const reportImg1 = latestReport ? resolveReportImagePath(String(latestReport.image1_path || '')) : '';
    const reportImg2 = latestReport ? resolveReportImagePath(String(latestReport.image2_path || '')) : '';
    const img1Src = reportImg1 || 'assets/no-image.svg';
    const img2Src = reportImg2 || 'assets/no-image.svg';

    const branding = window.APP_BRANDING || {};
    return {
        clubId: clubIdNum,
        clubName,
        schoolName: String(branding.schoolName || '-'),
        termLabel: String(branding.activeTermLabel || '-'),
        totalCount,
        passCount,
        failCount,
        passRate,
        advisorNamesHtml,
        reportDate,
        notesHtml,
        img1Src,
        img2Src,
        hasReport: Boolean(latestReport),
    };
}

function buildAdminClubReportPageHtml(pageData) {
    const clubTitle = esc(pageData.clubName || `ชุมนุม ${toNum(pageData.clubId)}`);
    const schoolLine = esc(pageData.schoolName || '-');
    const termLine = esc(pageData.termLabel || '-');
    const passFailLine = `ผ่าน ${toNum(pageData.passCount)} คน | ไม่ผ่าน ${toNum(pageData.failCount)} คน | อัตราผ่าน ${pageData.passRate || '0.00'}%`;
    const reportDateLabel = pageData.reportDate ? formatThaiDate(pageData.reportDate) : '-';

    return `
        <div style="width:794px;height:1123px;box-sizing:border-box;background:#efefef;padding:22px;font-family:'Sarabun',sans-serif;color:#000;overflow:hidden;">
            <div style="height:100%;background:#efefef;display:flex;flex-direction:column;">
                <div style="text-align:center;line-height:1.45;margin-bottom:12px;">
                    <div style="font-size:34px;font-weight:800;">กิจกรรมชุมนุม ${clubTitle}</div>
                    <div style="font-size:24px;font-weight:700;margin-top:6px;">${schoolLine}</div>
                    <div style="font-size:22px;font-weight:700;margin-top:5px;">${termLine}</div>
                    <div style="font-size:22px;font-weight:700;margin-top:5px;">จำนวนนักเรียน ${toNum(pageData.totalCount)} คน</div>
                    <div style="font-size:18px;font-weight:700;margin-top:6px;">${esc(passFailLine)}</div>
                    <div style="font-size:16px;font-weight:600;margin-top:5px;line-height:1.35;">ครูที่ปรึกษา:<br>${pageData.advisorNamesHtml || '-'}</div>
                    <div style="font-size:15px;font-weight:500;margin-top:5px;">วันที่รายงาน: ${esc(reportDateLabel)}</div>
                </div>

                <div style="margin-top:4px;margin-bottom:8px;padding:10px 12px;border:1px solid #111;background:#fff;font-size:14px;line-height:1.45;max-height:88px;overflow:hidden;">
                    ${pageData.notesHtml || '-'}
                </div>

                <div style="display:flex;flex-direction:column;gap:12px;flex:1;min-height:0;">
                    <div style="flex:1;min-height:0;background:#fff;border:1px solid #111;padding:8px;display:flex;align-items:center;justify-content:center;">
                        <img src="${esc(pageData.img1Src || 'assets/no-image.svg')}" style="max-width:100%;max-height:100%;width:auto;height:auto;object-fit:contain;" onerror="this.onerror=null;this.src='assets/no-image.svg'">
                    </div>
                    <div style="flex:1;min-height:0;background:#fff;border:1px solid #111;padding:8px;display:flex;align-items:center;justify-content:center;">
                        <img src="${esc(pageData.img2Src || 'assets/no-image.svg')}" style="max-width:100%;max-height:100%;width:auto;height:auto;object-fit:contain;" onerror="this.onerror=null;this.src='assets/no-image.svg'">
                    </div>
                </div>
            </div>
        </div>
    `;
}

async function appendAdminClubReportPageToPdf(pdf, pageData, isFirstPage = false) {
    if (!pdf || typeof pdf.addImage !== 'function') {
        throw new Error('ไม่พบอินสแตนซ์ PDF ที่ใช้งานได้');
    }

    const host = document.createElement('section');
    host.style.position = 'fixed';
    host.style.left = '-10000px';
    host.style.top = '0';
    host.style.zIndex = '-1';
    host.innerHTML = buildAdminClubReportPageHtml(pageData);
    document.body.appendChild(host);

    try {
        const canvas = await window.html2canvas(host, {
            useCORS: true,
            scale: 2,
            backgroundColor: '#f8fafc',
        });
        const imgData = canvas.toDataURL('image/jpeg', 0.95);
        const pageWidth = pdf.internal.pageSize.getWidth();
        const pageHeight = pdf.internal.pageSize.getHeight();

        if (!isFirstPage) {
            pdf.addPage();
        }
        pdf.addImage(imgData, 'JPEG', 0, 0, pageWidth, pageHeight);
    } finally {
        host.remove();
    }
}

window.exportAdminAttendanceClubPdf = async function exportAdminAttendanceClubPdf(clubId) {
    const clubIdNum = toNum(clubId);
    if (clubIdNum <= 0) return;

    const range = getAdminAttendanceRange();
    if (!range) return;

    Swal.fire({
        title: 'กำลังสร้าง PDF',
        text: 'โปรดรอสักครู่...',
        allowOutsideClick: false,
        didOpen: () => Swal.showLoading(),
    });

    try {
        const card = (AdminState.attendanceCardsCache || []).find((item) => toNum(item.club_id) === clubIdNum) || { club_id: clubIdNum };
        const pageData = await fetchAdminClubReportPageData(card, range);
        if (!pageData.hasReport) {
            throw new Error('ชุมนุมนี้ยังไม่ส่งรายงานกิจกรรม จึงยังไม่สามารถส่งออก PDF แบบรายชุมนุมได้');
        }

        ensureAttendancePdfRuntime();
        const { jsPDF } = window.jspdf;
        const pdf = new jsPDF('p', 'mm', 'a4');
        await appendAdminClubReportPageToPdf(pdf, pageData, true);
        pdf.save(`club_report_${clubIdNum}_${pageData.reportDate}.pdf`);

        Swal.fire('สำเร็จ', 'Export PDF รายชุมนุมเรียบร้อยแล้ว', 'success');
    } catch (error) {
        Swal.fire('ผิดพลาด', error.message || 'Export PDF ไม่สำเร็จ', 'error');
    }
};

window.loadAdminAttendanceOverview = async function loadAdminAttendanceOverview() {
    const cardsEl = document.getElementById('admin-attendance-cards');
    if (!cardsEl) return;
    bindAdminAttendanceCardActions(cardsEl);

    const range = getAdminAttendanceRange();
    if (!range) return;

    AdminState.attendanceCardsCache = [];
    updateAdminAttendanceSearchMeta(0, 0, '');
    updateAdminReportSummary([]);
    cardsEl.innerHTML = `
        <div class="bg-white rounded-2xl border border-gray-100 p-8 text-center text-gray-500">
            กำลังโหลดข้อมูลรายชุมนุม...
        </div>
    `;

    const res = await apiFetch(`api/admin/attendance_cards.php?start_date=${encodeURIComponent(range.startDate)}&end_date=${encodeURIComponent(range.endDate)}&t=${Date.now()}`);
    if (!res.success) {
        updateAdminReportSummary([]);
        cardsEl.innerHTML = `<div class="bg-white rounded-2xl border border-red-200 p-8 text-center text-red-600">โหลดข้อมูลไม่สำเร็จ: ${esc(res.message || 'Unknown error')}</div>`;
        updateAdminAttendanceSearchMeta(0, 0, '');
        return;
    }

    AdminState.attendanceCardsCache = (Array.isArray(res.cards) ? res.cards : [])
        .slice()
        .sort((a, b) => toNum(a?.club_id) - toNum(b?.club_id));
    applyAdminAttendanceSearchFilter();
};

window.openAdminAttendanceDetail = async function openAdminAttendanceDetail(clubId, clubName = '') {
    const modal = document.getElementById('attendance-detail-modal');
    const titleEl = document.getElementById('attendance-detail-title');
    const subtitleEl = document.getElementById('attendance-detail-subtitle');
    const loadingEl = document.getElementById('attendance-detail-loading');
    const studentsEl = document.getElementById('attendance-detail-students');
    const dailyEl = document.getElementById('attendance-detail-daily');
    const reportsEl = document.getElementById('attendance-detail-reports');

    if (!modal || !titleEl || !subtitleEl || !studentsEl || !dailyEl || !reportsEl || clubId <= 0) return;

    const range = getAdminAttendanceRange();
    if (!range) return;

    titleEl.textContent = `รายละเอียดการมาเรียน: ${clubName || `ชุมนุม #${clubId}`}`;
    subtitleEl.textContent = `ช่วงวันที่ ${formatThaiDate(range.startDate)} - ${formatThaiDate(range.endDate)}`;

    setAdminOverviewStat('detail-ov-total', formatAttendanceTimes(0));
    setAdminOverviewStat('detail-ov-present', formatAttendanceTimes(0));
    setAdminOverviewStat('detail-ov-leave', formatAttendanceTimes(0));
    setAdminOverviewStat('detail-ov-absent', formatAttendanceTimes(0));
    setAdminOverviewStat('detail-ov-rate', '0%');
    studentsEl.innerHTML = '';
    dailyEl.innerHTML = '';
    reportsEl.innerHTML = `
        <div class="rounded-lg border border-gray-100 bg-gray-50 p-4 text-sm text-gray-500 text-center">
            กำลังโหลดรายงานกิจกรรม...
        </div>
    `;

    if (loadingEl) {
        loadingEl.classList.remove('hidden');
        loadingEl.textContent = 'กำลังโหลดรายงาน...';
    }

    modal.classList.remove('hidden');
    document.body.classList.add('overflow-hidden');

    const [res, reportRes] = await Promise.all([
        apiFetch(`api/admin/attendance_overview.php?club_id=${clubId}&start_date=${encodeURIComponent(range.startDate)}&end_date=${encodeURIComponent(range.endDate)}&t=${Date.now()}`),
        apiFetch(`api/admin/activity_reports.php?club_id=${clubId}&start_date=${encodeURIComponent(range.startDate)}&end_date=${encodeURIComponent(range.endDate)}&t=${Date.now()}`)
    ]);

    if (loadingEl) loadingEl.classList.add('hidden');
    renderActivityReportsList(reportRes);

    if (!res.success) {
        subtitleEl.textContent = `เกิดข้อผิดพลาด: ${res.message || 'โหลดข้อมูลไม่สำเร็จ'}`;
        renderAttendanceDetailError(res.message || 'โหลดข้อมูลไม่สำเร็จ');
        return;
    }

    const club = res.club || {};
    const students = Array.isArray(res.students) ? res.students : [];
    const daily = Array.isArray(res.daily) ? res.daily : [];
    const overall = res.overall || {};
    const reportSubmitted = reportRes && reportRes.success && toNum(reportRes.report_submitted) === 1;

    titleEl.textContent = `รายละเอียดการมาเรียน: ${club.name || clubName || `ชุมนุม #${clubId}`}`;
    subtitleEl.textContent = `ช่วงวันที่ ${formatThaiDate(range.startDate)} - ${formatThaiDate(range.endDate)} | สมาชิก ${students.length} คน | สถานะรายงาน: ${reportSubmitted ? 'ส่งแล้ว' : 'ยังไม่ส่ง'}`;

    setAdminOverviewStat('detail-ov-total', formatAttendanceTimes(overall.total_records));
    setAdminOverviewStat('detail-ov-present', formatAttendanceTimes(overall.present));
    setAdminOverviewStat('detail-ov-leave', formatAttendanceTimes(overall.leave));
    setAdminOverviewStat('detail-ov-absent', formatAttendanceTimes(overall.absent));
    setAdminOverviewStat('detail-ov-rate', toPercent(overall.present_rate));

    if (students.length === 0) {
        studentsEl.innerHTML = '<tr><td colspan="7" class="px-3 py-6 text-center text-gray-500">ไม่มีข้อมูลสมาชิกหรือยังไม่มีการบันทึกในช่วงวันที่นี้</td></tr>';
    } else {
        studentsEl.innerHTML = students.map((s, idx) => {
            const fullName = `${s.prefix || ''}${s.name || ''}`.trim();
            const classroom = `${s.level || '-'} / ${s.room || '-'}`;
            const number = s.number || '-';
            return `
                <tr class="hover:bg-indigo-50/40 transition">
                    <td class="px-3 py-2 text-gray-500">${idx + 1}</td>
                    <td class="px-3 py-2">
                        <p class="font-medium text-gray-800">${esc(fullName || '-')}</p>
                        <p class="text-[11px] text-gray-500">รหัส ${esc(s.student_id || '-')} | ${esc(classroom)} | เลขที่ ${esc(number)}</p>
                    </td>
                    <td class="px-3 py-2 text-center font-semibold text-green-700">${formatAttendanceTimes(s.present_days)}</td>
                    <td class="px-3 py-2 text-center font-semibold text-yellow-700">${formatAttendanceTimes(s.leave_days)}</td>
                    <td class="px-3 py-2 text-center font-semibold text-rose-700">${formatAttendanceTimes(s.absent_days)}</td>
                    <td class="px-3 py-2 text-center font-semibold text-gray-700">${formatAttendanceTimes(s.total_days)}</td>
                    <td class="px-3 py-2 text-center font-semibold text-indigo-700">${toPercent(s.present_rate)}</td>
                </tr>
            `;
        }).join('');
    }

    if (daily.length === 0) {
        dailyEl.innerHTML = '<tr><td colspan="5" class="px-3 py-6 text-center text-gray-500">ไม่พบข้อมูลการบันทึกรายวันในช่วงวันที่นี้</td></tr>';
    } else {
        dailyEl.innerHTML = daily.map((d) => `
            <tr class="hover:bg-indigo-50/40 transition">
                <td class="px-3 py-2 text-gray-700 whitespace-nowrap">${esc(formatThaiDate(d.date))}</td>
                <td class="px-3 py-2 text-center font-semibold text-green-700">${formatAttendanceTimes(d.present_count)}</td>
                <td class="px-3 py-2 text-center font-semibold text-yellow-700">${formatAttendanceTimes(d.leave_count)}</td>
                <td class="px-3 py-2 text-center font-semibold text-rose-700">${formatAttendanceTimes(d.absent_count)}</td>
                <td class="px-3 py-2 text-center font-semibold text-gray-700">${formatAttendanceTimes(d.total_count)}</td>
            </tr>
        `).join('');
    }
};

window.closeAdminAttendanceDetail = function closeAdminAttendanceDetail() {
    const modal = document.getElementById('attendance-detail-modal');
    if (modal) modal.classList.add('hidden');
    document.body.classList.remove('overflow-hidden');
};

if (!window.__attendanceDetailEscBound) {
    window.__attendanceDetailEscBound = true;
    document.addEventListener('keydown', (event) => {
        if (event.key !== 'Escape') return;
        const modal = document.getElementById('attendance-detail-modal');
        if (modal && !modal.classList.contains('hidden')) {
            window.closeAdminAttendanceDetail();
        }
    });
}

async function loadTeachers() {
    const data = await apiFetch('api/admin/teachers.php?t=' + Date.now());
    if (data.success) {
        AdminState.teachers = Array.isArray(data.teachers) ? data.teachers : [];
    } else {
        AdminState.teachers = [];
    }
    renderTeacherTable();
}

async function loadStudentList() {
    const params = new URLSearchParams({
        level: AdminState.filterLevel,
        room: AdminState.filterRoom,
        status: AdminState.filterStatus,
        student_status: AdminState.filterStudentStatus,
        q: AdminState.searchQuery,
        page: AdminState.currentPage,
        per_page: 10,
    });

    const data = await apiFetch(`api/admin/students.php?${params}&t=${Date.now()}`);
    if (!data.success) return;

    AdminState.students = data.students;
    renderStudentTable(data.students, data.pagination, data.filtered_stats, data.available_rooms);
}

// ============================================
// Render: Dashboard & Stats
// ============================================
function renderSystemStatus() {
    const iconDiv = document.getElementById('system-status-icon');
    const text = document.getElementById('system-status-text');
    const btn = document.getElementById('system-toggle-btn');
    const dot = document.getElementById('system-toggle-dot');
    const badge = document.getElementById('header-status-badge');
    const headerText = document.getElementById('header-status-text');

    // 1. Toggle Button (Based on Manual Status)
    if (AdminState.isManuallyEnabled) {
        if (btn) { btn.classList.remove('bg-gray-300'); btn.classList.add('bg-green-500'); }
        if (dot) { dot.classList.remove('translate-x-1'); dot.classList.add('translate-x-7'); }
    } else {
        if (btn) { btn.classList.remove('bg-green-500'); btn.classList.add('bg-gray-300'); }
        if (dot) { dot.classList.remove('translate-x-7'); dot.classList.add('translate-x-1'); }
    }

    // 2. Status Display (Based on Effective Status & Manual Status)
    if (AdminState.isOpen) {
        // OPEN
        if (iconDiv) iconDiv.className = 'w-12 h-12 rounded-full flex items-center justify-center bg-green-100 text-green-600';
        if (text) text.textContent = 'เปิดให้นักเรียนจองได้ตามปกติ';
        if (badge) badge.className = 'hidden sm:flex items-center gap-1.5 px-3 py-1.5 rounded-full text-xs font-semibold bg-green-100 text-green-700';
        if (headerText) headerText.textContent = 'ระบบเปิด';
        if (iconDiv) iconDiv.innerHTML = '<svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path></svg>';
    } else {
        // CLOSED (Check why)
        if (AdminState.isManuallyEnabled) {
            // Enabled but Waiting for Time
            if (iconDiv) iconDiv.className = 'w-12 h-12 rounded-full flex items-center justify-center bg-orange-100 text-orange-600';
            if (text) text.textContent = 'รอเปิดตามเวลาที่กำหนด';
            if (badge) badge.className = 'hidden sm:flex items-center gap-1.5 px-3 py-1.5 rounded-full text-xs font-semibold bg-orange-100 text-orange-700';
            if (headerText) headerText.textContent = 'รอเปิดระบบ';
            if (iconDiv) iconDiv.innerHTML = '<svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>';
        } else {
            // Manually Closed
            if (iconDiv) iconDiv.className = 'w-12 h-12 rounded-full flex items-center justify-center bg-red-100 text-red-600';
            if (text) text.textContent = 'ปิดระบบการจองชั่วคราว';
            if (badge) badge.className = 'hidden sm:flex items-center gap-1.5 px-3 py-1.5 rounded-full text-xs font-semibold bg-red-100 text-red-700';
            if (headerText) headerText.textContent = 'ระบบปิด';
            if (iconDiv) iconDiv.innerHTML = '<svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>';
        }
    }
}

function renderStatsCards(clubs) {
    const grid = document.getElementById('admin-stats-grid');
    if (!grid) return;

    const safeClubs = Array.isArray(clubs) ? clubs : [];
    const totalClubs = safeClubs.length;
    const totalSeats = safeClubs.reduce((sum, c) => sum + Math.max(0, toNum(c && c.max_seats)), 0);
    const totalBookedRaw = safeClubs.reduce((sum, c) => {
        const direct = toNum(c && c.current_members);
        const fallback = toNum(c && c.student_count);
        return sum + Math.max(0, direct || fallback);
    }, 0);
    const totalBooked = Math.max(0, Math.min(totalBookedRaw, totalSeats || totalBookedRaw));
    const availableSeats = Math.max(0, totalSeats - totalBooked);
    const percentValue = totalSeats > 0 ? (totalBooked / totalSeats) * 100 : 0;
    const percent = percentValue.toFixed(1);

    grid.innerHTML = `
        <div class="bg-indigo-600 text-white p-6 rounded-xl shadow-lg relative overflow-hidden">
            <h3 class="text-indigo-100 text-sm font-medium">จำนวนชุมนุมทั้งหมด</h3>
            <p class="text-4xl font-bold mt-2">${totalClubs}</p>
            <div class="absolute right-0 bottom-0 opacity-10 transform translate-x-3 translate-y-3"><svg class="w-24 h-24" fill="currentColor" viewBox="0 0 20 20"><path d="M13 6a3 3 0 11-6 0 3 3 0 016 0zM18 8a2 2 0 11-4 0 2 2 0 014 0zM14 15a4 4 0 00-8 0v3h8v-3zM6 8a2 2 0 11-4 0 2 2 0 014 0zM16 18v-3a5.972 5.972 0 00-.75-2.906A3.005 3.005 0 0119 15v3h-3zM4.75 12.094A5.973 5.973 0 004 15v3H1v-3a3 3 0 013.75-2.906z"></path></svg></div>
        </div>
        <div class="bg-orange-500 text-white p-6 rounded-xl shadow-lg relative overflow-hidden">
            <h3 class="text-orange-100 text-sm font-medium">ที่นั่งจองแล้ว</h3>
            <p class="text-4xl font-bold mt-2">${totalBooked} <span class="text-lg font-normal opacity-80">/ ${totalSeats}</span></p>
            <div class="absolute right-0 bottom-0 opacity-10 transform translate-x-3 translate-y-3"><svg class="w-24 h-24" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M10 9a3 3 0 100-6 3 3 0 000 6zm-7 9a7 7 0 1114 0H3z" clip-rule="evenodd"></path></svg></div>
        </div>
        <div class="bg-emerald-500 text-white p-6 rounded-xl shadow-lg relative overflow-hidden">
             <h3 class="text-emerald-100 text-sm font-medium">อัตราการจอง</h3>
             <p class="text-4xl font-bold mt-2">${percent}%</p>
             <div class="absolute right-0 bottom-0 opacity-10 transform translate-x-3 translate-y-3"><svg class="w-24 h-24" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M12 7a1 1 0 110-2h5a1 1 0 011 1v5a1 1 0 11-2 0V8.414l-4.293 4.293a1 1 0 01-1.414 0L8 10.414l-4.293 4.293a1 1 0 01-1.414-1.414l5-5a1 1 0 011.414 0L11 10.586 14.586 7H12z" clip-rule="evenodd"></path></svg></div>
        </div>
        <div class="bg-white p-6 rounded-xl shadow-sm border border-gray-100 flex flex-col justify-center">
            <p class="text-sm text-gray-500 mb-1">ที่นั่งว่าง</p>
            <p class="text-4xl font-bold text-gray-800 mt-2">${availableSeats}</p>
            <div class="mt-1 text-xs text-gray-500">พร้อมรับนักเรียนเพิ่ม</div>
        </div>
    `;

    renderCharts(safeClubs, totalBooked, totalSeats, AdminState.dashboardLevelCapacity);
    renderLevelCapacityInsights(AdminState.dashboardLevelCapacity);
}

function renderCharts(clubs, totalBooked, totalSeats, levelCapacitySummary = null) {
    const chartDiv = document.getElementById('admin-charts-grid');
    if (!chartDiv) return;

    const safeClubs = Array.isArray(clubs) ? clubs : [];
    if (!window.ApexCharts) {
        chartDiv.innerHTML = `
            <div class="bg-white p-6 rounded-xl shadow-sm border border-gray-100 text-sm text-gray-500">
                ไม่สามารถโหลดกราฟได้ในขณะนี้ (ApexCharts ไม่พร้อมใช้งาน)
            </div>
        `;
        return;
    }

    chartDiv.innerHTML = '<div class="grid grid-cols-1 lg:grid-cols-2 gap-6"><div id="chart-occupancy" class="bg-white p-4 rounded-xl shadow-sm border border-gray-100"></div><div id="chart-levels" class="bg-white p-4 rounded-xl shadow-sm border border-gray-100"></div></div>';

    new ApexCharts(document.getElementById('chart-occupancy'), {
        series: [Math.max(0, toNum(totalBooked)), Math.max(0, toNum(totalSeats) - toNum(totalBooked))],
        chart: { type: 'donut', height: 300 },
        labels: ['จองแล้ว', 'ว่าง'],
        colors: ['#6366f1', '#e2e8f0'],
        title: { text: 'สัดส่วนการจอง', align: 'center' }
    }).render();

    const levelContainer = document.getElementById('chart-levels');
    if (!levelContainer) return;

    const levelRows = Array.isArray(levelCapacitySummary && levelCapacitySummary.levels)
        ? levelCapacitySummary.levels
        : [];

    if (levelRows.length > 0) {
        const labels = levelRows.map((row) => String(row.level || '-'));
        const unbookedSeries = levelRows.map((row) => Math.max(0, toNum(row.students_unbooked)));
        const remainingSeries = levelRows.map((row) => Math.max(0, toNum(row.total_remaining_seats)));

        new ApexCharts(levelContainer, {
            series: [
                { name: 'นักเรียนยังไม่จอง', data: unbookedSeries },
                { name: 'ที่นั่งคงเหลือ', data: remainingSeries },
            ],
            chart: { type: 'bar', height: 300, toolbar: { show: false } },
            plotOptions: { bar: { borderRadius: 6, columnWidth: '48%' } },
            colors: ['#f97316', '#22c55e'],
            xaxis: { categories: labels },
            dataLabels: { enabled: false },
            title: { text: 'ความเพียงพอที่นั่งต่อระดับชั้น', align: 'center' },
            legend: { position: 'top', horizontalAlign: 'center' },
        }).render();
        return;
    }

    const byLevel = {};
    safeClubs.forEach((club) => {
        const raw = String(club && club.level_required || 'all').trim();
        const levelLabel = (!raw || raw === 'all') ? 'ทุกระดับชั้น' : raw;
        const booked = Math.max(0, toNum(club && (club.current_members || club.student_count)));
        byLevel[levelLabel] = (byLevel[levelLabel] || 0) + booked;
    });

    const levelLabels = Object.keys(byLevel);
    const levelSeries = levelLabels.map((label) => byLevel[label]);
    if (levelLabels.length === 0) {
        levelContainer.innerHTML = `
            <div class="h-[300px] flex items-center justify-center text-sm text-gray-400">
                ยังไม่มีข้อมูลสำหรับแสดงกราฟระดับชั้น
            </div>
        `;
        return;
    }

    new ApexCharts(levelContainer, {
        series: [{
            name: 'จำนวนนักเรียน',
            data: levelSeries
        }],
        chart: { type: 'bar', height: 300, toolbar: { show: false } },
        plotOptions: { bar: { borderRadius: 6, distributed: true } },
        colors: ['#22c55e', '#14b8a6', '#3b82f6', '#6366f1', '#8b5cf6', '#f59e0b'],
        xaxis: { categories: levelLabels },
        dataLabels: { enabled: false },
        title: { text: 'การจองแยกตามระดับชั้นที่รับ', align: 'center' },
        legend: { show: false }
    }).render();
}

function renderLevelCapacityInsights(levelCapacitySummary = null) {
    const container = document.getElementById('admin-level-capacity-insights');
    if (!container) return;

    const levelRows = Array.isArray(levelCapacitySummary && levelCapacitySummary.levels)
        ? levelCapacitySummary.levels
        : [];
    if (levelRows.length === 0) {
        container.innerHTML = `
            <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-6 text-sm text-gray-500">
                ยังไม่มีข้อมูลเพียงพอ/ไม่เพียงพอแยกระดับชั้นในขณะนี้
            </div>
        `;
        return;
    }

    const totals = levelCapacitySummary && typeof levelCapacitySummary.totals === 'object'
        ? levelCapacitySummary.totals
        : {};
    const meta = levelCapacitySummary && typeof levelCapacitySummary.meta === 'object'
        ? levelCapacitySummary.meta
        : {};

    const formatInt = (value) => Math.max(0, Math.round(toNum(value))).toLocaleString('th-TH');
    const sufficientCount = Math.max(0, toNum(totals.levels_sufficient_now));
    const insufficientCount = Math.max(0, toNum(totals.levels_insufficient_now));
    const unbookedTotal = Math.max(0, toNum(totals.students_unbooked));
    const activeClubsTotal = Math.max(0, toNum(totals.active_clubs_total));
    const shortageTotal = Math.max(0, toNum(totals.total_shortage_now));

    container.innerHTML = `
        <section class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
            <div class="px-5 py-4 border-b border-gray-100">
                <h3 class="text-base font-bold text-gray-800">สนเทศความเพียงพอชุมนุมรายระดับชั้น</h3>
                <p class="text-xs text-gray-500 mt-1">ตรวจว่าชุมนุมที่เปิดรับในแต่ละระดับชั้น มีที่นั่งคงเหลือพอสำหรับนักเรียนที่ยังไม่จองหรือไม่</p>
            </div>

            <div class="px-5 py-4 grid grid-cols-2 lg:grid-cols-4 gap-3 border-b border-gray-100 bg-gray-50/60">
                <div class="rounded-lg border border-emerald-200 bg-emerald-50 px-3 py-2">
                    <p class="text-[11px] text-emerald-700 font-semibold">ระดับชั้นที่เพียงพอ</p>
                    <p class="text-xl font-bold text-emerald-800 mt-1">${formatInt(sufficientCount)}</p>
                </div>
                <div class="rounded-lg border border-rose-200 bg-rose-50 px-3 py-2">
                    <p class="text-[11px] text-rose-700 font-semibold">ระดับชั้นที่ไม่เพียงพอ</p>
                    <p class="text-xl font-bold text-rose-800 mt-1">${formatInt(insufficientCount)}</p>
                </div>
                <div class="rounded-lg border border-orange-200 bg-orange-50 px-3 py-2">
                    <p class="text-[11px] text-orange-700 font-semibold">นักเรียนยังไม่จองรวม</p>
                    <p class="text-xl font-bold text-orange-800 mt-1">${formatInt(unbookedTotal)}</p>
                </div>
                <div class="rounded-lg border border-indigo-200 bg-indigo-50 px-3 py-2">
                    <p class="text-[11px] text-indigo-700 font-semibold">ชุมนุมที่เปิดรับ</p>
                    <p class="text-xl font-bold text-indigo-800 mt-1">${formatInt(activeClubsTotal)}</p>
                </div>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full min-w-[980px] text-sm text-left">
                    <thead class="bg-gray-50 text-xs uppercase text-gray-500 font-semibold">
                        <tr>
                            <th class="px-4 py-3">ระดับชั้น</th>
                            <th class="px-4 py-3 text-center">นักเรียนทั้งหมด</th>
                            <th class="px-4 py-3 text-center">จองแล้ว</th>
                            <th class="px-4 py-3 text-center">ยังไม่จอง</th>
                            <th class="px-4 py-3 text-center">ชุมนุมที่เปิดรับ</th>
                            <th class="px-4 py-3 text-center">ที่นั่งรวมที่รับระดับนี้</th>
                            <th class="px-4 py-3 text-center">ที่นั่งคงเหลือปัจจุบัน</th>
                            <th class="px-4 py-3 text-center">สถานะความเพียงพอ</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        ${levelRows.map((row) => {
        const level = String(row.level || '-');
        const studentsTotal = Math.max(0, toNum(row.students_total));
        const studentsBooked = Math.max(0, toNum(row.students_booked));
        const studentsUnbooked = Math.max(0, toNum(row.students_unbooked));
        const openClubsCount = Math.max(0, toNum(row.open_clubs_count));
        const totalOpenSeats = Math.max(0, toNum(row.total_open_seats));
        const remainingSeats = Math.max(0, toNum(row.total_remaining_seats));
        const isSufficient = toNum(row.sufficient_now) === 1;
        const shortageNow = Math.max(0, toNum(row.shortage_now));
        const surplusNow = Math.max(0, toNum(row.surplus_now));
        const coverage = Math.max(0, toNum(row.remaining_coverage_percent));
        const coverageWidth = Math.min(100, coverage);
        const openClubNames = Array.isArray(row.open_club_names) ? row.open_club_names : [];
        const cleanedClubNames = openClubNames
            .map((name) => String(name || '').trim())
            .filter((name) => name !== '');
        const previewNames = cleanedClubNames.slice(0, 3).join(', ');
        const extraNames = Math.max(0, cleanedClubNames.length - 3);
        const clubNamesLabel = cleanedClubNames.length === 0
            ? '-'
            : `${previewNames}${extraNames > 0 ? ` และอีก ${extraNames} ชุมนุม` : ''}`;
        const clubNamesTitle = cleanedClubNames.length > 0 ? ` title="${esc(cleanedClubNames.join(', '))}"` : '';

        return `
                            <tr class="${isSufficient ? 'bg-emerald-50/25' : 'bg-rose-50/25'}">
                                <td class="px-4 py-3 font-semibold text-gray-800">${esc(level)}</td>
                                <td class="px-4 py-3 text-center text-gray-700">${formatInt(studentsTotal)}</td>
                                <td class="px-4 py-3 text-center text-emerald-700 font-semibold">${formatInt(studentsBooked)}</td>
                                <td class="px-4 py-3 text-center text-orange-700 font-semibold">${formatInt(studentsUnbooked)}</td>
                                <td class="px-4 py-3 text-center text-gray-700">
                                    <div class="font-semibold">${formatInt(openClubsCount)}</div>
                                    <div class="text-[11px] text-gray-500 mt-0.5 truncate"${clubNamesTitle}>${esc(clubNamesLabel)}</div>
                                </td>
                                <td class="px-4 py-3 text-center text-gray-700 font-semibold">${formatInt(totalOpenSeats)}</td>
                                <td class="px-4 py-3 text-center text-indigo-700 font-semibold">${formatInt(remainingSeats)}</td>
                                <td class="px-4 py-3">
                                    <div class="flex flex-col items-center">
                                        <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-semibold ${isSufficient ? 'bg-emerald-100 text-emerald-700' : 'bg-rose-100 text-rose-700'}">
                                            ${isSufficient ? `เพียงพอ (+${formatInt(surplusNow)})` : `ไม่พอ (-${formatInt(shortageNow)})`}
                                        </span>
                                        <div class="w-full max-w-[160px] mt-2">
                                            <div class="h-1.5 rounded-full bg-gray-100 overflow-hidden">
                                                <div class="h-full ${isSufficient ? 'bg-emerald-500' : 'bg-rose-500'}" style="width:${coverageWidth}%"></div>
                                            </div>
                                            <div class="text-[10px] text-gray-500 text-center mt-1">รองรับได้ ${coverage.toFixed(1)}% ของที่ยังไม่จอง</div>
                                        </div>
                                    </div>
                                </td>
                            </tr>
        `;
    }).join('')}
                    </tbody>
                </table>
            </div>

            <div class="px-5 py-3 border-t border-gray-100 bg-amber-50 text-[11px] text-amber-800">
                <div class="font-semibold">สรุปการวิเคราะห์: ${shortageTotal > 0 ? `ยังขาดที่นั่งอย่างน้อย ${formatInt(shortageTotal)} ที่นั่ง` : 'ภาพรวมระดับชั้นเพียงพอในปัจจุบัน'}</div>
                <div class="mt-0.5">${esc(String(meta.note || 'ข้อมูลนี้เป็นมุมมองเชิงสนเทศสำหรับวางแผนเพิ่ม/ปรับชุมนุมตามระดับชั้น'))}</div>
            </div>
        </section>
    `;
}

// ============================================
// Render: Club List
// ============================================
function normalizeClubSearchText(value) {
    return String(value || '').toLowerCase().replace(/\s+/g, '').trim();
}

function clubMatchesLevelFilter(club, levelFilter) {
    const levelRequired = String(club?.level_required || 'all').trim().toLowerCase();
    if (levelFilter === 'all') return true;
    if (levelFilter === 'all_levels') return levelRequired === 'all';
    if (levelFilter === 'm123') return levelRequired === 'ม.1,ม.2,ม.3';
    if (levelFilter === 'm456') return levelRequired === 'ม.4,ม.5,ม.6';
    return true;
}

function getClubFilterSummaryParts(statusFilter, levelFilter, capacityFilter, query) {
    const parts = [];
    if (statusFilter === 'active') parts.push('สถานะ: เปิดรับ');
    if (statusFilter === 'inactive') parts.push('สถานะ: ปิดรับ');
    if (levelFilter === 'all_levels') parts.push('ระดับชั้น: ทุกระดับชั้น');
    if (levelFilter === 'm123') parts.push('ระดับชั้น: ม.1-ม.3');
    if (levelFilter === 'm456') parts.push('ระดับชั้น: ม.4-ม.6');
    if (capacityFilter === 'available') parts.push('ความจุ: ยังไม่เต็ม');
    if (capacityFilter === 'full') parts.push('ความจุ: เต็มแล้ว');
    if (query) parts.push(`คำค้นหา: "${query}"`);
    return parts;
}

function setupClubFilters() {
    const searchInput = document.getElementById('club-search');
    if (searchInput) {
        if (searchInput.value !== AdminState.clubSearchQuery) {
            searchInput.value = AdminState.clubSearchQuery;
        }
        if (searchInput.dataset.bound !== '1') {
            searchInput.dataset.bound = '1';
            searchInput.addEventListener('input', (e) => {
                AdminState.clubSearchQuery = String(e.target.value || '').trim();
                renderClubList();
            });
        }
    }

    const statusFilter = document.getElementById('club-status-filter');
    if (statusFilter) {
        if (statusFilter.value !== AdminState.clubStatusFilter) {
            statusFilter.value = AdminState.clubStatusFilter;
        }
        if (statusFilter.dataset.bound !== '1') {
            statusFilter.dataset.bound = '1';
            statusFilter.addEventListener('change', (e) => {
                AdminState.clubStatusFilter = String(e.target.value || 'all');
                renderClubList();
            });
        }
    }

    const levelFilter = document.getElementById('club-level-filter');
    if (levelFilter) {
        if (levelFilter.value !== AdminState.clubLevelFilter) {
            levelFilter.value = AdminState.clubLevelFilter;
        }
        if (levelFilter.dataset.bound !== '1') {
            levelFilter.dataset.bound = '1';
            levelFilter.addEventListener('change', (e) => {
                AdminState.clubLevelFilter = String(e.target.value || 'all');
                renderClubList();
            });
        }
    }

    const capacityFilter = document.getElementById('club-capacity-filter');
    if (capacityFilter) {
        if (capacityFilter.value !== AdminState.clubCapacityFilter) {
            capacityFilter.value = AdminState.clubCapacityFilter;
        }
        if (capacityFilter.dataset.bound !== '1') {
            capacityFilter.dataset.bound = '1';
            capacityFilter.addEventListener('change', (e) => {
                AdminState.clubCapacityFilter = String(e.target.value || 'all');
                renderClubList();
            });
        }
    }
}

function renderClubList() {
    const container = document.getElementById('admin-club-list');
    const infoBar = document.getElementById('club-info-bar');
    if (!container) return;
    setupClubFilters();

    const totalClubs = Array.isArray(AdminState.clubs) ? AdminState.clubs.length : 0;
    const query = normalizeClubSearchText(AdminState.clubSearchQuery);
    const statusFilter = String(AdminState.clubStatusFilter || 'all');
    const levelFilter = String(AdminState.clubLevelFilter || 'all');
    const capacityFilter = String(AdminState.clubCapacityFilter || 'all');

    if (totalClubs === 0) {
        if (infoBar) {
            infoBar.textContent = 'ยังไม่มีข้อมูลชุมนุมในระบบ';
        }
        container.innerHTML = `<div class="col-span-full text-center py-12 bg-white rounded-xl border-2 border-dashed border-gray-200">ยังไม่มีชุมนุม</div>`;
        return;
    }

    const filteredClubs = AdminState.clubs.filter((club) => {
        const count = Math.max(0, toNum(club.current_members || club.student_count));
        const maxSeats = Math.max(0, toNum(club.max_seats));
        const isFull = maxSeats > 0 && count >= maxSeats;
        const isActive = toNum(club.is_active) === 1;
        const teacherInline = splitTeacherNames(club.teacher_name).join(', ') || '-';
        const levelReq = club.level_required === 'all' ? 'ทุกระดับชั้น' : club.level_required;
        const haystack = normalizeClubSearchText([
            club.id,
            club.name,
            club.description,
            teacherInline,
            club.place,
            levelReq,
        ].join(' '));

        if (query && !haystack.includes(query)) return false;
        if (statusFilter === 'active' && !isActive) return false;
        if (statusFilter === 'inactive' && isActive) return false;
        if (!clubMatchesLevelFilter(club, levelFilter)) return false;
        if (capacityFilter === 'available' && isFull) return false;
        if (capacityFilter === 'full' && !isFull) return false;
        return true;
    });

    const filterSummary = getClubFilterSummaryParts(statusFilter, levelFilter, capacityFilter, AdminState.clubSearchQuery);
    if (infoBar) {
        infoBar.textContent = filteredClubs.length === totalClubs
            ? `แสดงทั้งหมด ${totalClubs} ชุมนุม${filterSummary.length ? ' | ' + filterSummary.join(' | ') : ''}`
            : `แสดง ${filteredClubs.length} จาก ${totalClubs} ชุมนุม${filterSummary.length ? ' | ' + filterSummary.join(' | ') : ''}`;
    }

    if (filteredClubs.length === 0) {
        container.innerHTML = `<div class="col-span-full text-center py-12 bg-white rounded-xl border-2 border-dashed border-gray-200">ไม่พบชุมนุมที่ตรงกับคำค้นหา หรือตัวกรองที่เลือก</div>`;
        return;
    }

    container.innerHTML = filteredClubs.map(club => {
        const count = Math.max(0, toNum(club.current_members || club.student_count));
        const maxSeats = Math.max(0, toNum(club.max_seats));
        const percent = maxSeats > 0 ? Math.min(100, Math.round((count / maxSeats) * 100)) : 0;
        const isFull = maxSeats > 0 && count >= maxSeats;
        const isActive = toNum(club.is_active) === 1;
        const levelReq = club.level_required === 'all' ? 'ทุกระดับชั้น' : club.level_required;
        const teacherInline = splitTeacherNames(club.teacher_name).join(', ') || '-';

        return `
            <div class="bg-white rounded-xl shadow-sm border border-gray-100 hover:shadow-md transition overflow-hidden">
                <div class="p-5">
                    <div class="mb-3">
                        <div class="flex items-center gap-2">
                             <span class="w-7 h-7 rounded-full bg-indigo-50 text-indigo-600 flex items-center justify-center text-xs font-bold shrink-0">${club.id}</span>
                             <div class="flex-1 min-w-0">
                                 <h3 class="font-bold text-gray-800 pr-1 break-words leading-snug">${esc(club.name)}</h3>
                             </div>
                        </div>
                        <div class="mt-3 grid grid-cols-[auto_1fr] items-center gap-2">
                            <span id="club-status-badge-${club.id}" class="px-2 py-0.5 rounded-full text-[10px] font-semibold whitespace-nowrap ${isActive ? 'bg-emerald-100 text-emerald-700' : 'bg-rose-100 text-rose-700'}">${isActive ? 'เปิดรับ' : 'ปิดรับ'}</span>
                            <div class="min-w-0">
                                <div class="flex flex-wrap items-center justify-end gap-2 pl-2">
                                    <label class="inline-flex items-center gap-2 cursor-pointer select-none whitespace-nowrap">
                                        <input
                                            type="checkbox"
                                            class="sr-only peer"
                                            ${isActive ? 'checked' : ''}
                                            onchange="toggleClubRegistrationSwitch(this, ${club.id})"
                                        >
                                        <span class="relative w-11 h-6 rounded-full bg-slate-300 peer-checked:bg-emerald-500 transition-colors before:content-[''] before:absolute before:top-0.5 before:left-0.5 before:w-5 before:h-5 before:bg-white before:rounded-full before:shadow before:transition-transform peer-checked:before:translate-x-5"></span>
                                        <span id="club-status-label-${club.id}" class="text-[11px] font-semibold whitespace-nowrap ${isActive ? 'text-emerald-700' : 'text-slate-500'}">${isActive ? 'เปิดรับ' : 'ปิดรับ'}</span>
                                    </label>
                                    <button onclick="openClubForm(${club.id})" class="p-1 text-gray-400 hover:text-indigo-600 transition shrink-0"><svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"></path></svg></button>
                                    <button onclick="deleteClub(${club.id})" class="p-1 text-gray-400 hover:text-red-600 transition shrink-0"><svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path></svg></button>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="space-y-2 mb-4 text-xs text-gray-500">
                        <div class="flex items-center gap-2">
                            <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"></path></svg>
                            <div class="flex-1 min-w-0 break-words leading-relaxed">${esc(teacherInline)}</div>
                        </div>
                        <div class="flex items-center gap-2">
                            <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"></path><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"></path></svg>
                            <div class="flex-1 min-w-0 break-words leading-relaxed">${esc(club.place || '-')}</div>
                        </div>
                        <div class="flex items-center gap-2">
                            <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                            <div class="flex-1 min-w-0 break-words leading-relaxed">${esc(levelReq)}</div>
                        </div>
                    </div>
                    <div>
                        <div class="flex justify-between text-[10px] mb-1">
                            <span class="${isFull ? 'text-red-500 font-bold' : 'text-gray-500'}">${count} / ${maxSeats} คน</span>
                            <span>${percent}%</span>
                        </div>
                        <div class="w-full bg-gray-100 rounded-full h-1.5 overflow-hidden">
                            <div class="h-full rounded-full ${isFull ? 'bg-red-500' : 'bg-indigo-500'}" style="width: ${percent}%"></div>
                        </div>
                    </div>
                </div>
                <button onclick="viewClubStudents(${club.id}, '${esc(club.name)}')" class="w-full py-2.5 bg-gray-50 hover:bg-indigo-50 text-indigo-600 text-xs font-bold border-t border-gray-100 transition-colors">ดูรายชื่อสมาชิก</button>
            </div>
        `;
    }).join('');
}

// ============================================
// Render: Teachers & Students
// ============================================
function normalizeTeacherClubName(value) {
    const clubName = String(value || '').trim();
    if (!clubName) return '';
    if (clubName === '-') return '';
    if (clubName.toLowerCase() === 'null') return '';
    return clubName;
}

function teacherHasClub(teacher) {
    const clubId = toNum(teacher && teacher.club_id);
    const clubName = normalizeTeacherClubName(teacher && teacher.club_name);
    return clubId > 0 || !!clubName;
}

function renderTeacherTable() {
    ensureTeacherControls();
    setupTeacherSearch();

    const tbody = document.getElementById('teacher-list-tbody');
    const listEl = document.getElementById('teacher-list-cards');
    const emptyEl = document.getElementById('teacher-empty');
    const infoEl = document.getElementById('teacher-info-bar');
    const searchInput = document.getElementById('teacher-search');
    const clubFilterEl = document.getElementById('teacher-club-filter');
    if (!listEl && !tbody) return;

    if (searchInput && searchInput.value !== AdminState.teacherSearchQuery) {
        searchInput.value = AdminState.teacherSearchQuery;
    }
    if (clubFilterEl && clubFilterEl.value !== AdminState.teacherClubFilter) {
        clubFilterEl.value = AdminState.teacherClubFilter;
    }

    const query = (AdminState.teacherSearchQuery || '').toLowerCase().trim();
    const teacherClubFilter = String(AdminState.teacherClubFilter || 'all');

    const allTeachers = Array.isArray(AdminState.teachers) ? AdminState.teachers : [];
    const hasClubCount = allTeachers.filter(teacherHasClub).length;
    const noClubCount = Math.max(0, allTeachers.length - hasClubCount);

    const filteredTeachers = allTeachers.filter((t) => {
        const hasClub = teacherHasClub(t);

        if (teacherClubFilter === 'has_club' && !hasClub) return false;
        if (teacherClubFilter === 'no_club' && hasClub) return false;

        if (!query) return true;
        const haystack = [
            t.tc_id,
            t.name,
            t.tc_citizen_id,
            t.club_name
        ].map(v => String(v || '').toLowerCase());
        return haystack.some(v => v.includes(query));
    });

    const perPage = Math.max(1, toNum(AdminState.teacherPerPage) || 10);
    const totalItems = filteredTeachers.length;
    const totalPages = Math.max(1, Math.ceil(totalItems / perPage));

    if (AdminState.teacherCurrentPage > totalPages) AdminState.teacherCurrentPage = totalPages;
    if (AdminState.teacherCurrentPage < 1) AdminState.teacherCurrentPage = 1;

    const page = AdminState.teacherCurrentPage;
    const start = (page - 1) * perPage;
    const pageRows = filteredTeachers.slice(start, start + perPage);
    const shownFrom = totalItems > 0 ? start + 1 : 0;
    const shownTo = start + pageRows.length;

    if (infoEl) {
        const filterLabel = teacherClubFilter === 'has_club'
            ? 'มีชุมนุมแล้ว'
            : teacherClubFilter === 'no_club'
                ? 'ยังไม่มีชุมนุม'
                : 'ทั้งหมด';
        const queryText = query ? ` | คำค้นหา: "${esc(AdminState.teacherSearchQuery)}"` : '';
        infoEl.innerHTML = `
            ทั้งหมด <span class="font-bold">${allTeachers.length}</span> คน
            | มีชุมนุมแล้ว <span class="font-bold text-emerald-700">${hasClubCount}</span> คน
            | ยังไม่มีชุมนุม <span class="font-bold text-amber-700">${noClubCount}</span> คน
            | ฟิลเตอร์ <span class="font-bold">${filterLabel}</span>
            | แสดง <span class="font-bold">${shownFrom}-${shownTo}</span>${queryText}
        `;
    }

    if (totalItems === 0) {
        if (listEl) listEl.innerHTML = '';
        if (tbody) tbody.innerHTML = '';
        if (emptyEl) {
            const emptyTextEl = emptyEl.querySelector('p');
            if (emptyTextEl) {
                if (query) {
                    emptyTextEl.textContent = 'ไม่พบข้อมูลครูที่ตรงกับคำค้นหา';
                } else if (teacherClubFilter === 'has_club') {
                    emptyTextEl.textContent = 'ไม่พบครูที่มีชุมนุม';
                } else if (teacherClubFilter === 'no_club') {
                    emptyTextEl.textContent = 'ไม่พบครูที่ยังไม่มีชุมนุม';
                } else {
                    emptyTextEl.textContent = 'ยังไม่มีข้อมูลครู';
                }
            }
            emptyEl.classList.remove('hidden');
        }
        renderTeacherPagination(totalItems, totalPages, page, shownFrom, shownTo);
        return;
    }

    if (emptyEl) emptyEl.classList.add('hidden');

    const teacherRows = pageRows.map((t, index) => {
        const hasClub = teacherHasClub(t);
        const clubNameRaw = normalizeTeacherClubName(t && t.club_name);
        const clubName = clubNameRaw || (hasClub ? 'มีชุมนุมแล้ว (ยังไม่ระบุชื่อชุมนุม)' : 'ยังไม่ได้กำหนดชุมนุม');
        const citizenDigits = String(t && t.tc_citizen_id || '').replace(/\D+/g, '');
        const citizenMasked = citizenDigits
            ? `${citizenDigits.slice(0, 1)}${'*'.repeat(Math.max(1, citizenDigits.length - 5))}${citizenDigits.slice(-4)}`
            : '-';
        const rowNumber = start + index + 1;
        const rowTone = hasClub ? 'bg-emerald-50/55 hover:bg-emerald-50' : 'bg-amber-50/60 hover:bg-amber-50';
        const rowBorder = hasClub ? 'border-emerald-400' : 'border-amber-400';
        const statusBadgeClass = hasClub
            ? 'bg-emerald-100 text-emerald-700 border border-emerald-200'
            : 'bg-amber-100 text-amber-700 border border-amber-200';

        const tableRowHtml = `
            <tr class="${rowTone} transition-colors">
                <td class="px-6 py-4 border-l-4 ${rowBorder}">
                    <span class="inline-flex items-center justify-center w-8 h-8 rounded-full text-xs font-bold ${hasClub ? 'bg-emerald-100 text-emerald-700' : 'bg-amber-100 text-amber-700'}">${rowNumber}</span>
                </td>
                <td class="px-6 py-4">
                    <span class="inline-flex px-2.5 py-1 rounded-lg bg-slate-100 text-slate-700 text-xs font-semibold">${esc(t.tc_id || '-')}</span>
                </td>
                <td class="px-6 py-4">
                    <p class="text-sm font-semibold text-slate-800">${esc(t.name || '-')}</p>
                </td>
                <td class="px-6 py-4">
                    <p class="text-sm font-medium text-slate-600 tracking-wide">${esc(citizenMasked)}</p>
                </td>
                <td class="px-6 py-4">
                    <span class="inline-flex items-center rounded-full px-3 py-1 text-xs font-bold whitespace-nowrap ${statusBadgeClass}">
                        ${hasClub ? 'มีชุมนุมแล้ว' : 'ยังไม่มีชุมนุม'}
                    </span>
                </td>
                <td class="px-6 py-4">
                    <p class="text-sm font-medium ${hasClub ? 'text-emerald-800' : 'text-amber-800'} break-words">${esc(clubName)}</p>
                </td>
                <td class="px-6 py-4 text-center">
                    <div class="flex justify-center gap-2">
                        <button onclick="openTeacherForm(${t.id})" class="text-indigo-600 bg-indigo-50 px-3 py-1.5 rounded-lg hover:bg-indigo-100 text-xs font-bold transition">แก้ไข</button>
                        <button onclick="deleteTeacher(${t.id})" class="text-red-600 bg-red-50 px-3 py-1.5 rounded-lg hover:bg-red-100 text-xs font-bold transition">ลบ</button>
                    </div>
                </td>
            </tr>
        `;

        const cardHtml = `
            <article class="group relative overflow-hidden rounded-2xl border border-slate-200 bg-gradient-to-br from-white via-slate-50 to-indigo-50/40 shadow-sm hover:shadow-md transition">
                <div class="absolute right-0 top-0 h-24 w-24 rounded-bl-[40px] ${hasClub ? 'bg-emerald-100/70' : 'bg-amber-100/70'}"></div>
                <div class="relative p-4 sm:p-5">
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <p class="text-[11px] uppercase tracking-[0.14em] text-slate-400 font-semibold">ครูที่ปรึกษา #${rowNumber}</p>
                            <h3 class="mt-1 text-base sm:text-lg font-semibold text-slate-800 leading-tight break-words">${esc(t.name || '-')}</h3>
                        </div>
                        <span class="inline-flex items-center rounded-full px-3 py-1 text-[11px] font-bold whitespace-nowrap ${hasClub ? 'bg-emerald-100 text-emerald-700' : 'bg-amber-100 text-amber-700'}">
                            ${hasClub ? 'มีชุมนุมแล้ว' : 'ยังไม่มีชุมนุม'}
                        </span>
                    </div>

                    <div class="mt-3 grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                        <div class="rounded-xl border border-slate-200 bg-white/80 p-2.5">
                            <p class="text-[11px] text-slate-500 font-semibold">รหัสครู</p>
                            <p class="mt-1 text-sm font-semibold text-slate-800">${esc(t.tc_id || '-')}</p>
                        </div>
                        <div class="rounded-xl border border-slate-200 bg-white/80 p-2.5">
                            <p class="text-[11px] text-slate-500 font-semibold">เลขประชาชน</p>
                            <p class="mt-1 text-sm font-semibold text-slate-700 tracking-wide">${esc(citizenMasked)}</p>
                        </div>
                    </div>

                    <div class="mt-3 rounded-xl border border-indigo-100 bg-white/85 p-3">
                        <p class="text-[11px] font-semibold text-indigo-500">ชุมนุมที่รับผิดชอบ</p>
                        <p class="mt-1 text-sm font-semibold text-indigo-700 break-words">${esc(clubName)}</p>
                    </div>

                    <div class="mt-4 flex items-center justify-end gap-2">
                        <button onclick="openTeacherForm(${t.id})" class="text-indigo-600 bg-indigo-50 px-3 py-1.5 rounded-lg hover:bg-indigo-100 text-xs font-bold transition">แก้ไข</button>
                        <button onclick="deleteTeacher(${t.id})" class="text-red-600 bg-red-50 px-3 py-1.5 rounded-lg hover:bg-red-100 text-xs font-bold transition">ลบ</button>
                    </div>
                </div>
            </article>
        `;
        return { tableRowHtml, cardHtml };
    });

    if (tbody) {
        tbody.innerHTML = teacherRows.map((row) => row.tableRowHtml).join('');
    }
    if (listEl) {
        listEl.innerHTML = teacherRows.map((row) => row.cardHtml).join('');
    }

    renderTeacherPagination(totalItems, totalPages, page, shownFrom, shownTo);
}

function renderTeacherPagination(totalItems, totalPages, page, shownFrom, shownTo) {
    ensureTeacherControls();
    const el = document.getElementById('teacher-pagination');
    if (!el) return;

    if (totalItems <= 0 || totalPages <= 1) {
        el.classList.add('hidden');
        return;
    }

    el.classList.remove('hidden');
    el.innerHTML = `
        <div class="text-xs text-gray-500">แสดง ${shownFrom}-${shownTo} จาก ${totalItems} รายการ (หน้า ${page}/${totalPages})</div>
        <div class="flex gap-2">
            <button onclick="goToTeacherPage(${page - 1})" ${page <= 1 ? 'disabled' : ''} class="px-3 py-1 text-xs border rounded disabled:opacity-30">ย้อนกลับ</button>
            <button onclick="goToTeacherPage(${page + 1})" ${page >= totalPages ? 'disabled' : ''} class="px-3 py-1 text-xs border rounded disabled:opacity-30">ถัดไป</button>
        </div>
    `;
}

window.goToTeacherPage = function (page) {
    AdminState.teacherCurrentPage = Math.max(1, toNum(page) || 1);
    renderTeacherTable();
};

function renderStudentTable(students, pagination, stats, rooms) {
    const tbody = document.getElementById('admin-student-tbody');
    const info = document.getElementById('admin-info-bar');
    if (!tbody) return;

    // Populate Room Filter
    const filterRoom = document.getElementById('admin-filter-room');
    if (filterRoom && rooms) {
        const currentVal = AdminState.filterRoom;
        // Keep "All" option
        let html = '<option value="all">ทุกห้อง</option>';
        rooms.forEach(r => {
            html += `<option value="${r}">ห้อง ${r}</option>`;
        });
        filterRoom.innerHTML = html;
        filterRoom.value = currentVal;
    }
    const bookingFilter = document.getElementById('admin-filter-status');
    if (bookingFilter) {
        bookingFilter.value = AdminState.filterStatus || 'all';
    }
    const studentStatusFilter = document.getElementById('admin-filter-student-status');
    if (studentStatusFilter) {
        studentStatusFilter.value = AdminState.filterStudentStatus || 'all';
    }

    if (info) {
        info.innerHTML = `พบ <span class="font-bold">${pagination.total_items}</span> คน | นับเลขที่ <span class="text-indigo-700 font-bold">${toNum(stats.numbered)}</span> | จองแล้ว <span class="text-green-600 font-bold">${stats.booked}</span> | ยังไม่จอง <span class="text-red-600 font-bold">${stats.unbooked}</span>`;
    }

    const statusBadge = (statusKey) => {
        const map = {
            active: 'bg-emerald-100 text-emerald-700',
            moved_in: 'bg-cyan-100 text-cyan-700',
            moved_out: 'bg-amber-100 text-amber-700',
            resigned: 'bg-rose-100 text-rose-700',
            graduated: 'bg-slate-200 text-slate-700',
        };
        return map[statusKey] || 'bg-gray-100 text-gray-700';
    };

    tbody.innerHTML = students.map(s => `
        <tr class="hover:bg-gray-50 border-b border-gray-50">
            <td class="px-6 py-4 text-sm text-gray-900">${esc(s.student_id)}</td>
            <td class="px-6 py-4 text-sm text-gray-800 font-medium">${esc(s.prefix)}${esc(s.name)}</td>
            <td class="px-6 py-4">
                <span class="px-2 py-0.5 rounded text-[10px] font-bold ${s.gender === 'female' ? 'bg-pink-100 text-pink-700' : 'bg-blue-100 text-blue-700'}">${s.gender === 'female' ? 'หญิง' : 'ชาย'}</span>
            </td>
            <td class="px-6 py-4 text-sm text-gray-500">${esc(s.level)} / ${toNum(s.room)} / <span class="${toNum(s.number) > 0 ? 'text-gray-700 font-semibold' : 'text-gray-400'}">${toNum(s.number) > 0 ? toNum(s.number) : '-'}</span></td>
            <td class="px-6 py-4">
                <span class="px-2 py-0.5 rounded text-[10px] font-bold ${statusBadge(s.status)}">${esc(s.status_label || s.status || '-')}</span>
            </td>
            <td class="px-6 py-4">
                ${s.table_id ? `<span class="px-2 py-0.5 rounded text-[10px] bg-green-100 text-green-700 font-bold">จองแล้ว</span>` : `<span class="px-2 py-0.5 rounded text-[10px] bg-gray-100 text-gray-500 font-bold">ยังไม่จอง</span>`}
            </td>
            <td class="px-6 py-4"><span class="text-xs text-indigo-600 font-medium cursor-help" onclick="viewStudentDetails('${s.student_id}')">${esc(s.table_label || '-')}</span></td>
            <td class="px-6 py-4 text-center">
                <div class="flex justify-center gap-2">
                    <button onclick="openStudentForm('${s.student_id}')" class="text-indigo-600 bg-indigo-50 px-3 py-1 rounded hover:bg-indigo-100 text-xs font-bold transition">แก้ไข</button>
                    <button onclick="deleteStudent('${s.student_id}', '${esc(s.name)}')" class="text-red-600 bg-red-50 px-3 py-1 rounded hover:bg-red-100 text-xs font-bold transition">ลบ</button>
                </div>
            </td>
        </tr>
    `).join('');

    renderPagination(pagination);
}

function renderPagination(pagination) {
    const el = document.getElementById('admin-pagination');
    if (!el || pagination.total_pages <= 1) { if (el) el.classList.add('hidden'); return; }
    el.classList.remove('hidden');
    el.innerHTML = `
        <div class="text-xs text-gray-500">หน้า ${pagination.page} / ${pagination.total_pages}</div>
        <div class="flex gap-2">
            <button onclick="goToPage(${pagination.page - 1})" ${pagination.page <= 1 ? 'disabled' : ''} class="px-3 py-1 text-xs border rounded disabled:opacity-30">ย้อนกลับ</button>
            <button onclick="goToPage(${pagination.page + 1})" ${pagination.page >= pagination.total_pages ? 'disabled' : ''} class="px-3 py-1 text-xs border rounded disabled:opacity-30">ถัดไป</button>
        </div>
    `;
}

// ============================================
// Actions: Teachers
// ============================================
window.openTeacherForm = function (id = null) {
    const modal = document.getElementById('teacher-form-modal');
    const title = document.getElementById('teacher-form-title');
    const form = document.getElementById('teacher-form');
    form.reset();
    document.getElementById('teacher-id').value = '';

    if (id) {
        const t = AdminState.teachers.find(t => t.id == id);
        if (t) {
            title.textContent = 'แก้ไขข้อมูลครู';
            document.getElementById('teacher-id').value = t.id;
            document.getElementById('teacher-tc-id').value = t.tc_id || '';
            document.getElementById('teacher-tc-citizen-id').value = t.tc_citizen_id || '';
            document.getElementById('teacher-name').value = t.name;
        }
    } else {
        title.textContent = 'เพิ่มครูใหม่';
    }
    modal.classList.remove('hidden');
}

window.closeTeacherForm = () => document.getElementById('teacher-form-modal').classList.add('hidden');

window.handleTeacherFormSubmit = async function (e) {
    e.preventDefault();
    const id = document.getElementById('teacher-id').value;
    const body = {
        action: id ? 'update' : 'create',
        id: id,
        tc_id: document.getElementById('teacher-tc-id').value,
        tc_citizen_id: document.getElementById('teacher-tc-citizen-id').value,
        name: document.getElementById('teacher-name').value
    };

    const res = await apiFetch('api/admin/teachers.php', { method: 'POST', body: JSON.stringify(body) });
    if (res.success) {
        Swal.fire('สำเร็จ', res.message, 'success');
        closeTeacherForm();
        loadTeachers();
    } else {
        Swal.fire('Error', res.message, 'error');
    }
}

window.deleteTeacher = async function (id) {
    const t = AdminState.teachers.find(x => x.id == id);
    const name = t ? t.name : 'Unknown';

    const confirm = await Swal.fire({
        title: `ลบครู ${name}?`,
        text: "การกระทำนี้ไม่สามารถย้อนกลับได้",
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#d33',
        cancelButtonColor: '#3085d6',
        confirmButtonText: 'ลบเลย'
    });

    if (confirm.isConfirmed) {
        const res = await apiFetch('api/admin/teachers.php', {
            method: 'POST',
            body: JSON.stringify({ action: 'delete', id: id })
        });

        if (res.success) {
            Swal.fire('Deleted!', 'ลบข้อมูลเรียบร้อยแล้ว', 'success');
            loadTeachers();
        } else {
            Swal.fire('Error', res.message, 'error');
        }
    }
}

window.resetTeacherPassword = async function (id) {
    const t = AdminState.teachers.find(x => x.id == id);
    if (!t) return;
    const name = t.name;

    const confirm = await Swal.fire({
        title: `รีเซ็ตรหัสผ่าน ${name}?`,
        text: "รหัสผ่านจะถูกตั้งเป็น '1234'",
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'รีเซ็ต'
    });

    if (confirm.isConfirmed) {
        const body = {
            action: 'update',
            id: id,
            name: name,
            password: '1234',
            username: t.username,
            club_id: t.club_id
        };

        const res = await apiFetch('api/admin/teachers.php', { method: 'POST', body: JSON.stringify(body) });
        if (res.success) Swal.fire('สำเร็จ', 'รีเซ็ตรหัสผ่านเป็น 1234 แล้ว', 'success');
    }
}


// ============================================
// Actions: Students (CRUD)
// ============================================

window.openStudentForm = async function (id = null) {
    const modal = document.getElementById('student-form-modal');
    const title = document.getElementById('student-form-title');
    const form = document.getElementById('student-form');
    form.reset();

    const prefixInput = document.getElementById('student-prefix');
    const genderInput = document.getElementById('student-gender');
    if (prefixInput && genderInput && !prefixInput.dataset.genderSyncBound) {
        prefixInput.addEventListener('change', () => {
            const prefixVal = String(prefixInput.value || '').trim();
            if (prefixVal === 'เด็กหญิง' || prefixVal === 'นางสาว') {
                genderInput.value = 'female';
            } else if (prefixVal === 'เด็กชาย' || prefixVal === 'นาย') {
                genderInput.value = 'male';
            }
        });
        prefixInput.dataset.genderSyncBound = '1';
    }

    // Populate Club Options
    const clubSelect = document.getElementById('student-club');
    // Filter clubs available for selection (active ones)
    clubSelect.innerHTML = '<option value="">-- ไม่ระบุ (ยังไม่จอง) --</option>' +
        AdminState.clubs
            .filter(c => c.is_active || c.id === (id ? getStudentClubId(id) : -1))
            .map(c => `<option value="${c.id}">${esc(c.name)} (${c.id})</option>`).join('');

    if (id) {
        // Edit Mode
        title.textContent = 'แก้ไขข้อมูลนักเรียน';
        document.getElementById('student-action').value = 'update';
        document.getElementById('student-old-id').value = id;
        document.getElementById('student-club-wrapper').classList.remove('hidden');

        // Fetch student details or find in current list (might be incomplete if paginated)
        // Better to fetch specific student data if needed, but for now use what we have or fetch
        // Since we don't have getStudent API, we rely on finding in current list or fetch filtered
        let student = AdminState.students.find(s => s.student_id == id);

        if (!student) {
            // If not in current page list, try to fetch via search specific
            Swal.fire({
                title: 'กำลังโหลด...',
                allowOutsideClick: false,
                didOpen: () => { Swal.showLoading() }
            });
            const res = await apiFetch(`api/admin/students.php?q=${id}`);
            Swal.close();
            if (res.success && res.students.length > 0) {
                student = res.students[0];
            }
        }

        if (student) {
            document.getElementById('student-id').value = student.student_id;
            document.getElementById('student-citizen').value = student.citizen_id || '';
            document.getElementById('student-prefix').value = student.prefix || 'เด็กชาย';
            document.getElementById('student-gender').value = student.gender || 'male';
            document.getElementById('student-status').value = student.status || 'active';
            document.getElementById('student-entry-date').value = student.entry_date || '';
            document.getElementById('student-name').value = student.name;
            document.getElementById('student-level').value = student.level;
            document.getElementById('student-room').value = student.room;
            document.getElementById('student-number').value = student.number;
            document.getElementById('student-club').value = student.table_id || '';
        } else {
            Swal.fire('Error', 'ไม่พบข้อมูลนักเรียน', 'error');
            return;
        }

    } else {
        // Create Mode
        title.textContent = 'เพิ่มข้อมูลนักเรียน';
        document.getElementById('student-action').value = 'create';
        document.getElementById('student-old-id').value = '';
        document.getElementById('student-prefix').value = 'เด็กชาย';
        document.getElementById('student-gender').value = 'male';
        document.getElementById('student-status').value = 'active';
        document.getElementById('student-entry-date').value = '';
        document.getElementById('student-level').value = 'ม.1'; // Default
        document.getElementById('student-club-wrapper').classList.add('hidden');
    }

    modal.classList.remove('hidden');
}

function getStudentClubId(studentId) {
    const s = AdminState.students.find(x => x.student_id == studentId);
    return s ? s.table_id : null;
}

window.closeStudentForm = () => document.getElementById('student-form-modal').classList.add('hidden');

window.handleStudentFormSubmit = async function (e) {
    e.preventDefault();
    const action = document.getElementById('student-action').value;

    const clubIdVal = document.getElementById('student-club').value;
    const roomVal = document.getElementById('student-room').value;
    const numberVal = document.getElementById('student-number').value;

    const body = {
        action: action,
        old_student_id: document.getElementById('student-old-id').value,
        student_id: document.getElementById('student-id').value.trim(),
        citizen_id: document.getElementById('student-citizen').value.trim(),
        prefix: document.getElementById('student-prefix').value,
        gender: document.getElementById('student-gender').value,
        student_status: document.getElementById('student-status').value,
        entry_date: document.getElementById('student-entry-date').value,
        name: document.getElementById('student-name').value.trim(),
        level: document.getElementById('student-level').value,
        room: roomVal ? parseInt(roomVal) : 0,
        number: numberVal ? parseInt(numberVal) : 0,
        club_id: clubIdVal ? parseInt(clubIdVal) : 0
    };

    const res = await apiFetch('api/admin/students.php', { method: 'POST', body: JSON.stringify(body) });
    if (res.success) {
        Swal.fire('สำเร็จ', res.message, 'success');
        closeStudentForm();
        loadStudentList(); // Reload
    } else {
        Swal.fire('Error', res.message, 'error');
    }
}

window.deleteStudent = async function (id, name) {
    const confirm = await Swal.fire({
        title: `ลบนักเรียน ${name}?`,
        text: "การกระทำนี้จะลบประวัติการจองทั้งหมดของนักเรียนคนนี้ด้วย",
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#d33',
        cancelButtonColor: '#3085d6',
        confirmButtonText: 'ลบเลย'
    });

    if (confirm.isConfirmed) {
        const res = await apiFetch('api/admin/students.php', {
            method: 'POST',
            body: JSON.stringify({ action: 'delete', student_id: id })
        });

        if (res.success) {
            Swal.fire('Deleted!', 'ลบข้อมูลเรียบร้อยแล้ว', 'success');
            loadStudentList(AdminState.currentPage);
        } else {
            Swal.fire('Error', res.message, 'error');
        }
    }
}

window.deleteAllStudents = async function () {
    const countRes = await apiFetch(`api/admin/students.php?level=all&room=all&status=all&student_status=all&q=&page=1&per_page=1&t=${Date.now()}`);
    if (!countRes.success) {
        Swal.fire('Error', countRes.message || 'ไม่สามารถตรวจสอบจำนวนนักเรียนได้', 'error');
        return;
    }

    const totalStudents = Math.max(0, toNum(countRes.pagination?.total_items));
    if (totalStudents <= 0) {
        Swal.fire('ไม่มีข้อมูล', 'ขณะนี้ไม่มีข้อมูลนักเรียนในระบบ', 'info');
        return;
    }

    const firstConfirm = await Swal.fire({
        title: 'ลบข้อมูลนักเรียนทั้งหมด?',
        html: `ระบบจะลบนักเรียน <strong>${totalStudents}</strong> คนออกจากฐานข้อมูล พร้อมล้างข้อมูลการจอง การเช็กชื่อ และรายการค้างที่เกี่ยวข้องทั้งหมด<br>การกระทำนี้ย้อนกลับไม่ได้`,
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#dc2626',
        cancelButtonColor: '#64748b',
        confirmButtonText: 'ดำเนินการต่อ',
        cancelButtonText: 'ยกเลิก'
    });
    if (!firstConfirm.isConfirmed) return;

    const typedConfirm = await Swal.fire({
        title: 'ยืนยันอีกครั้ง',
        html: 'พิมพ์ <strong>DELETE</strong> เพื่อยืนยันการลบข้อมูลนักเรียนทั้งหมด',
        input: 'text',
        inputPlaceholder: 'พิมพ์ DELETE',
        inputAttributes: {
            autocapitalize: 'off',
            autocorrect: 'off',
            spellcheck: 'false'
        },
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#dc2626',
        cancelButtonColor: '#64748b',
        confirmButtonText: 'ลบทั้งหมด',
        cancelButtonText: 'ยกเลิก',
        inputValidator: (value) => {
            if (String(value || '').trim().toUpperCase() !== 'DELETE') {
                return 'กรุณาพิมพ์ DELETE ให้ถูกต้อง';
            }
            return null;
        }
    });
    if (!typedConfirm.isConfirmed) return;

    const res = await apiFetch('api/admin/students.php', {
        method: 'POST',
        body: JSON.stringify({
            action: 'delete_all',
            confirm_text: String(typedConfirm.value || '').trim()
        })
    });

    if (!res.success) {
        Swal.fire('Error', res.message || 'ลบข้อมูลนักเรียนทั้งหมดไม่สำเร็จ', 'error');
        return;
    }

    AdminState.currentPage = 1;
    await Promise.all([loadClubs(), loadStudentList()]);
    if (document.getElementById('view-attendance') && !document.getElementById('view-attendance').classList.contains('hidden')) {
        await window.loadAdminAttendanceOverview();
    }
    Swal.fire('สำเร็จ', res.message || 'ลบข้อมูลนักเรียนทั้งหมดเรียบร้อย', 'success');
}


window.goToPage = (p) => { AdminState.currentPage = p; loadStudentList(); }

// ============================================
// Actions: Clubs
// ============================================
function normalizeClubLevelToken(token) {
    const raw = String(token ?? '').trim();
    if (!raw || raw === '-') return null;

    const m = raw.match(/^(?:ม\.?|m\.?)([1-6])$/iu) || raw.match(/^([1-6])$/);
    if (!m) return null;
    return `ม.${m[1]}`;
}

function parseClubLevelPreset(levelRequiredRaw) {
    const raw = String(levelRequiredRaw || '').trim();
    if (!raw || raw.toLowerCase() === 'all') return 'all';

    const tokens = raw
        .split(/[|,/]/)
        .map((part) => normalizeClubLevelToken(part))
        .filter(Boolean);

    if (tokens.length === 0) return 'all';

    const unique = Array.from(new Set(tokens));
    const lowerSet = new Set(['ม.1', 'ม.2', 'ม.3']);
    const upperSet = new Set(['ม.4', 'ม.5', 'ม.6']);
    const isLowerOnly = unique.every((level) => lowerSet.has(level));
    if (isLowerOnly) return 'm123';
    const isUpperOnly = unique.every((level) => upperSet.has(level));
    if (isUpperOnly) return 'm456';
    return 'all';
}

function presetToLevelRequired(presetRaw) {
    const preset = String(presetRaw || '').trim().toLowerCase();
    if (preset === 'm123') return 'ม.1,ม.2,ม.3';
    if (preset === 'm456') return 'ม.4,ม.5,ม.6';
    return 'all';
}

function getClubTeacherCountFromForm() {
    const names = Array.from(document.querySelectorAll('#teacher-inputs input[name="teacher[]"]'))
        .map((input) => String(input.value || '').trim())
        .filter(Boolean);

    return Array.from(new Set(names)).length;
}

function calculateAutoClubSeatsByTeacherCount(teacherCount) {
    const count = Math.max(0, toNum(teacherCount));
    if (count <= 0) return 0;
    if (count === 1) return 25;
    return count * 20;
}

window.refreshClubSeatPreview = function () {
    const seatInput = document.getElementById('club-seats');
    const helper = document.getElementById('club-seat-helper');
    const manualToggle = document.getElementById('club-seat-manual-toggle');
    const manualInput = document.getElementById('club-manual-seats');
    const teacherCount = getClubTeacherCountFromForm();
    const autoSeats = calculateAutoClubSeatsByTeacherCount(teacherCount);

    if (seatInput) {
        if (teacherCount <= 0) {
            seatInput.value = 'อัตโนมัติ: ยังไม่ได้เลือกครูที่ปรึกษา';
        } else if (teacherCount === 1) {
            seatInput.value = 'อัตโนมัติ 25 คน (ครู 1 คน)';
        } else {
            seatInput.value = `อัตโนมัติ ${autoSeats} คน (ครู ${teacherCount} คน)`;
        }
    }

    if (!helper) {
        return;
    }

    if (manualToggle && manualToggle.checked) {
        const manualSeats = toNum(manualInput && manualInput.value);
        helper.textContent = manualSeats > 0
            ? `กำลังใช้ค่า manual ${manualSeats} คน ระบบจะไม่คำนวณทับจนกว่าจะปิดโหมดนี้`
            : 'กำลังใช้โหมด manual กรุณาระบุจำนวนที่รับได้';
        return;
    }

    if (teacherCount <= 0) {
        helper.textContent = 'ระบบจะคำนวณจำนวนรับให้อัตโนมัติหลังจากเลือกครูที่ปรึกษา';
    } else if (teacherCount === 1) {
        helper.textContent = 'สูตรอัตโนมัติใหม่: ครูที่ปรึกษา 1 คน รับได้ 25 คน';
    } else {
        helper.textContent = `ตั้งแต่ครู 2 คนขึ้นไป ใช้สูตรเดิม 20 คนต่อครู (${teacherCount} คน = ${autoSeats} คน)`;
    }
};

window.toggleClubSeatMode = function () {
    const manualToggle = document.getElementById('club-seat-manual-toggle');
    const manualWrap = document.getElementById('club-manual-seat-wrap');
    const manualInput = document.getElementById('club-manual-seats');
    const isManual = !!(manualToggle && manualToggle.checked);

    if (manualWrap) {
        manualWrap.classList.toggle('hidden', !isManual);
    }
    if (manualInput) {
        manualInput.disabled = !isManual;
        manualInput.required = isManual;
    }

    refreshClubSeatPreview();
};

window.removeTeacherSearchField = function (buttonEl) {
    const row = buttonEl ? buttonEl.closest('.teacher-search-row') : null;
    if (row) {
        row.remove();
    }
    refreshClubSeatPreview();
};

window.openClubForm = async function (id = null) {
    // Ensure teachers are loaded for searchable dropdown
    if (!AdminState.teachers || AdminState.teachers.length === 0) {
        const data = await apiFetch('api/admin/teachers.php?t=' + Date.now());
        if (data.success) AdminState.teachers = data.teachers;
    }
    if (!AdminState.places || AdminState.places.length === 0) {
        await loadPlaces();
    }

    const modal = document.getElementById('club-form-modal');
    const title = document.getElementById('club-form-title');
    const subtitle = document.getElementById('club-form-subtitle');
    const form = document.getElementById('club-form');
    form.reset();
    document.getElementById('club-id').value = '';
    setSelectedClubPlaceIds([]);
    const seatInput = document.getElementById('club-seats');
    const manualSeatToggle = document.getElementById('club-seat-manual-toggle');
    const manualSeatInput = document.getElementById('club-manual-seats');
    if (seatInput) seatInput.value = 'อัตโนมัติ: ครู 1 คน = 25 คน, ครู 2 คนขึ้นไป = 20 คนต่อครู';
    if (manualSeatToggle) manualSeatToggle.checked = false;
    if (manualSeatInput) manualSeatInput.value = '';
    const descriptionInput = document.getElementById('club-description');
    if (descriptionInput) descriptionInput.value = '';

    // Reset teacher inputs
    const tWrapper = document.getElementById('teacher-inputs');
    tWrapper.innerHTML = '';

    if (id) {
        const club = AdminState.clubs.find(c => c.id == id);
        if (club) {
            title.textContent = 'แก้ไขข้อมูลชุมนุม';
            if (subtitle) subtitle.textContent = 'อัปเดตรายละเอียดชุมนุม ครูที่ปรึกษา ระดับชั้น และสถานที่เรียน';
            document.getElementById('club-id').value = club.id;
            document.getElementById('club-name').value = club.name;
            if (descriptionInput) descriptionInput.value = club.description || '';
            const clubPlaceIds = Array.isArray(club.place_ids) && club.place_ids.length > 0
                ? club.place_ids
                : (club.place_id ? [club.place_id] : []);
            document.getElementById('club-place').value = clubPlaceIds.length === 0 ? (club.place || '') : '';
            setSelectedClubPlaceIds(clubPlaceIds);
            if (manualSeatToggle) manualSeatToggle.checked = club.seat_mode === 'manual' || club.manual_max_seats != null;
            if (manualSeatInput) manualSeatInput.value = club.manual_max_seats != null ? toNum(club.manual_max_seats) : '';
            document.getElementById('club-active').checked = !!club.is_active;

            const preset = parseClubLevelPreset(club.level_required || 'all');
            const presetRadio = document.querySelector(`input[name="level_preset"][value="${preset}"]`);
            if (presetRadio) presetRadio.checked = true;

            // Teachers — load existing names into searchable fields
            const tArray = (club.teacher_name || '').split(/[|,]/).map(t => t.trim()).filter(Boolean);
            if (tArray.length > 0) {
                tArray.forEach(name => addTeacherSearchField(name));
            } else {
                addTeacherSearchField();
            }
        }
    } else {
        title.textContent = 'เพิ่มชุมนุมใหม่';
        if (subtitle) subtitle.textContent = 'กำหนดข้อมูลชุมนุม ครูที่ปรึกษา ระดับชั้น และสถานที่เรียนให้ครบ';
        const allPreset = document.querySelector('input[name="level_preset"][value="all"]');
        if (allPreset) allPreset.checked = true;
        addTeacherSearchField(); // Start with one empty field
    }
    toggleClubSeatMode();
    if (modal._hideTimer) {
        clearTimeout(modal._hideTimer);
        modal._hideTimer = null;
    }
    modal.classList.remove('hidden');
    requestAnimationFrame(() => modal.classList.add('modal-visible'));
}

// Searchable teacher dropdown field
window.addTeacherSearchField = function (selectedName = '') {
    const wrapper = document.getElementById('teacher-inputs');
    const count = wrapper.querySelectorAll('.teacher-search-row').length;
    if (count >= 4) {
        Swal.fire({ toast: true, position: 'top-end', icon: 'warning', title: 'สูงสุด 4 คน', showConfirmButton: false, timer: 1500 });
        return;
    }

    const row = document.createElement('div');
    row.className = 'teacher-search-row';
    const uid = 'ts-' + Date.now() + '-' + count;
    row.innerHTML = `
        <div class="flex-1 relative">
            <span class="teacher-search-leading" aria-hidden="true">
                <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-4.3-4.3m1.3-5.2a6.5 6.5 0 11-13 0 6.5 6.5 0 0113 0z"></path>
                </svg>
            </span>
            <input type="text" class="teacher-search-input w-full text-sm" 
                   placeholder="พิมพ์ชื่อครูเพื่อค้นหา..." autocomplete="off" data-uid="${uid}" value="${esc(selectedName)}">
            <input type="hidden" name="teacher[]" value="${esc(selectedName)}">
            <div class="teacher-search-dropdown hidden absolute left-0 right-0 top-full mt-1 bg-white border border-gray-200 rounded-lg shadow-lg max-h-48 overflow-y-auto z-50" data-uid="${uid}"></div>
        </div>
        <button type="button" onclick="removeTeacherSearchField(this)" class="teacher-search-remove" aria-label="ลบครูที่ปรึกษา">
            <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
            </svg>
        </button>
    `;

    wrapper.appendChild(row);
    refreshClubSeatPreview();

    // Setup search behavior
    const input = row.querySelector('.teacher-search-input');
    const hidden = row.querySelector('input[name="teacher[]"]');
    const dropdown = row.querySelector('.teacher-search-dropdown');

    input.addEventListener('input', function () {
        const query = this.value.toLowerCase().trim();
        hidden.value = this.value.trim(); // Allow free text too
        refreshClubSeatPreview();

        if (query.length < 1) {
            dropdown.classList.add('hidden');
            return;
        }

        // Filter teachers from AdminState
        const matches = (AdminState.teachers || []).filter(t =>
            t.name.toLowerCase().includes(query) ||
            (t.tc_id && t.tc_id.toLowerCase().includes(query))
        ).slice(0, 10);

        if (matches.length === 0) {
            dropdown.innerHTML = '<div class="p-3 text-sm text-gray-400 text-center">ไม่พบข้อมูลครู</div>';
        } else {
            dropdown.innerHTML = matches.map(t => `
                <div class="teacher-option p-2.5 hover:bg-indigo-50 cursor-pointer flex justify-between items-center border-b border-gray-50 last:border-0 transition" data-name="${esc(t.name)}" data-id="${t.id}">
                    <div>
                        <div class="text-sm font-medium text-gray-800">${esc(t.name)}</div>
                        <div class="text-xs text-gray-400">${esc(t.tc_id || '-')} ${t.club_name ? '• ' + esc(t.club_name) : ''}</div>
                    </div>
                    <svg class="w-4 h-4 text-gray-300" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"></path></svg>
                </div>
            `).join('');

            // Click handler for each option
            dropdown.querySelectorAll('.teacher-option').forEach(opt => {
                opt.addEventListener('click', () => {
                    input.value = opt.dataset.name;
                    hidden.value = opt.dataset.name;
                    dropdown.classList.add('hidden');
                    refreshClubSeatPreview();
                    input.classList.add('ring-2', 'ring-green-300', 'border-green-400');
                    setTimeout(() => input.classList.remove('ring-2', 'ring-green-300', 'border-green-400'), 1500);
                });
            });
        }
        dropdown.classList.remove('hidden');
    });

    // Close dropdown when clicking outside
    input.addEventListener('blur', () => {
        setTimeout(() => dropdown.classList.add('hidden'), 200);
    });
    input.addEventListener('focus', () => {
        if (input.value.trim().length >= 1) input.dispatchEvent(new Event('input'));
    });
}

window.closeClubForm = () => {
    const modal = document.getElementById('club-form-modal');
    if (!modal) return;

    if (modal._hideTimer) {
        clearTimeout(modal._hideTimer);
        modal._hideTimer = null;
    }

    modal.classList.remove('modal-visible');
    modal._hideTimer = setTimeout(() => {
        modal.classList.add('hidden');
        modal._hideTimer = null;
    }, 220);
};

window.handleClubFormSubmit = async function (e) {
    e.preventDefault();
    const id = document.getElementById('club-id').value;
    const teachers = Array.from(document.querySelectorAll('input[name="teacher[]"]')).map(i => i.value.trim()).filter(Boolean);
    const levelPreset = document.querySelector('input[name="level_preset"]:checked')?.value || 'all';
    const manualSeatToggle = document.getElementById('club-seat-manual-toggle');
    const manualSeatInput = document.getElementById('club-manual-seats');
    const isManualSeat = !!(manualSeatToggle && manualSeatToggle.checked);
    let manualMaxSeats = null;

    if (isManualSeat) {
        manualMaxSeats = parseInt(manualSeatInput?.value || '', 10);
        if (!Number.isInteger(manualMaxSeats) || manualMaxSeats <= 0) {
            Swal.fire('ข้อมูลไม่ครบ', 'กรุณาระบุจำนวนรับสมาชิกแบบกำหนดเองให้ถูกต้อง', 'warning');
            if (manualSeatInput) manualSeatInput.focus();
            return;
        }
    }

    const placeSelect = document.getElementById('club-place-id');
    const selectedPlaceIds = getSelectedClubPlaceIds();
    const pendingPlaceId = toNum(placeSelect?.value || 0);
    if (pendingPlaceId > 0 && !selectedPlaceIds.includes(pendingPlaceId)) {
        selectedPlaceIds.push(pendingPlaceId);
    }

    const body = {
        action: id ? 'update' : 'create',
        id: id,
        name: document.getElementById('club-name').value,
        description: document.getElementById('club-description')?.value || '',
        place_id: pendingPlaceId > 0 ? pendingPlaceId : '',
        place_ids: selectedPlaceIds,
        place: document.getElementById('club-place').value,
        teacher_name: teachers.join('|'),
        level_required: presetToLevelRequired(levelPreset),
        is_active: document.getElementById('club-active').checked ? 1 : 0,
        seat_mode: isManualSeat ? 'manual' : 'auto',
        manual_max_seats: isManualSeat ? manualMaxSeats : null
    };

    const res = await apiFetch('api/admin/clubs.php', { method: 'POST', body: JSON.stringify(body) });
    if (res.success) {
        Swal.fire('สำเร็จ', 'บันทึกข้อมูลแล้ว', 'success');
        closeClubForm(); loadClubs();
    } else {
        Swal.fire('Error', res.message, 'error');
    }
}

window.deleteClub = async function (id) {
    const resConfirm = await Swal.fire({ title: 'ยืนยันการลบ?', text: 'ข้อมูลสมาชิกในชุมนุมจะถูกลบออกด้วย', icon: 'warning', showCancelButton: true, confirmButtonColor: '#d33' });
    if (resConfirm.isConfirmed) {
        const res = await apiFetch('api/admin/clubs.php', { method: 'POST', body: JSON.stringify({ action: 'delete', id: id }) });
        if (res.success) { loadClubs(); Swal.fire('ลบแล้ว', 'ลบชุมนุมเรียบร้อย', 'success'); }
    }
}

function updateClubRegistrationUiState(id, isActive) {
    const labelEl = document.getElementById(`club-status-label-${id}`);
    const badgeEl = document.getElementById(`club-status-badge-${id}`);

    if (labelEl) {
        labelEl.textContent = isActive ? 'เปิดรับ' : 'ปิดรับ';
        labelEl.classList.toggle('text-emerald-700', isActive);
        labelEl.classList.toggle('text-slate-500', !isActive);
    }

    if (badgeEl) {
        badgeEl.textContent = isActive ? 'เปิดรับ' : 'ปิดรับ';
        badgeEl.classList.toggle('bg-emerald-100', isActive);
        badgeEl.classList.toggle('text-emerald-700', isActive);
        badgeEl.classList.toggle('bg-rose-100', !isActive);
        badgeEl.classList.toggle('text-rose-700', !isActive);
    }
}

window.toggleClubRegistrationSwitch = async function (checkboxEl, id) {
    if (!checkboxEl) return;
    const club = (AdminState.clubs || []).find((c) => toNum(c.id) === toNum(id));
    if (!club) {
        checkboxEl.checked = !checkboxEl.checked;
        return;
    }

    const shouldOpen = !!checkboxEl.checked;
    const prevActive = toNum(club.is_active) === 1;
    const nextActive = shouldOpen ? 1 : 0;

    // Optimistic UI update (AJAX, no page reload)
    club.is_active = nextActive;
    updateClubRegistrationUiState(id, shouldOpen);
    checkboxEl.disabled = true;

    const res = await apiFetch('api/admin/clubs.php', {
        method: 'POST',
        body: JSON.stringify({
            action: 'toggle_active',
            id,
            is_active: nextActive,
        }),
    });

    checkboxEl.disabled = false;
    if (!res.success) {
        checkboxEl.checked = prevActive;
        club.is_active = prevActive ? 1 : 0;
        updateClubRegistrationUiState(id, prevActive);
        Swal.fire('Error', res.message || 'อัปเดตสถานะไม่สำเร็จ', 'error');
        return;
    }

    // Keep state in sync for other views that depend on club active status.
    club.is_active = nextActive;
};

// ============================================
// Actions: Club Members
// ============================================
window.viewClubStudents = async function (clubId, clubName) {
    const body = document.getElementById('admin-modal-body');
    const title = document.getElementById('admin-modal-title');
    const seatInfo = document.getElementById('admin-modal-seat-info');
    title.textContent = clubName;
    body.innerHTML = '<div class="flex justify-center p-8"><div class="spinner"></div></div>';
    document.getElementById('admin-table-modal').classList.remove('hidden');

    // Reset Tag State
    AdminState.tagSelected.clear();
    updateTagUI();

    // Setup Tag Input Logic
    setupTagInput(clubId);

    const res = await apiFetch(`api/admin/students.php?club_id=${clubId}&status=booked&per_page=100`);
    if (res.success) {
        seatInfo.textContent = `สมาชิก: ${res.students.length} คน`;
        if (res.students.length > 0) {
            body.innerHTML = `
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 pb-20">
                    ${res.students.map(m => `
                        <div class="flex items-center justify-between p-3 bg-white border border-gray-100 rounded-lg shadow-sm hover:shadow-md transition group">
                            <div class="text-sm">
                                <div class="font-bold text-gray-800">${esc(m.name)}</div>
                                <div class="text-[10px] text-gray-500 font-mono">${esc(m.student_id)} • ${esc(formatClassroomLabel(m.level, m.room))}</div>
                            </div>
                            <button onclick="removeMember('${m.student_id}', ${clubId})" class="text-red-500 hover:text-red-700 bg-red-50 hover:bg-red-100 p-1.5 rounded-lg transition" title="นำออก">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"></path></svg>
                            </button>
                        </div>
                    `).join('')}
                </div>
            `;
        } else {
            body.innerHTML = `
                <div class="flex flex-col items-center justify-center py-12 text-gray-400">
                    <svg class="w-16 h-16 mb-4 text-gray-200" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"></path></svg>
                    <p>ยังไม่มีสมาชิกในชุมนุมนี้</p>
                </div>
            `;
        }

        // Add Clear Button at bottom
        const footer = document.createElement('div');
        footer.className = "mt-4 pt-4 border-t";
        footer.innerHTML = `
             <button onclick="clearTable(${clubId})" class="w-full py-2 text-red-600 bg-red-50 hover:bg-red-100 rounded-lg text-xs font-bold transition">ล้างรายชื่อทั้งหมดออกจากชุมนุม</button>
        `;
        body.appendChild(footer);
    }
}

// --- Custom Tag Input Logic ---

function setupTagInput(clubId) {
    const input = document.getElementById('tag-search-input');
    const resultsDiv = document.getElementById('tag-search-results');

    // Store clubId on input for reference
    input.dataset.clubId = clubId;

    // Debounce timer
    let debounceTimer;

    // Input Handler
    input.oninput = (e) => {
        const query = e.target.value.toLowerCase().trim();

        if (query.length < 1) {
            resultsDiv.classList.add('hidden');
            return;
        }

        clearTimeout(debounceTimer);
        debounceTimer = setTimeout(async () => {
            resultsDiv.innerHTML = '<div class="p-3 text-sm text-gray-400 text-center"><i class="fas fa-spinner fa-spin"></i> กำลังค้นหา...</div>';
            resultsDiv.classList.remove('hidden');

            // Call API
            const params = new URLSearchParams({
                q: query,
                status: 'unbooked', // Only show students available for adding
                per_page: 20
            });

            try {
                const res = await apiFetch(`api/admin/students.php?${params}`);
                if (res.success) {
                    // Initialize cache if needed
                    if (!AdminState.searchCache) AdminState.searchCache = new Map();

                    // Filter out already selected
                    const matches = res.students.filter(s => !AdminState.tagSelected.has(s.student_id));

                    // Add to cache for display
                    matches.forEach(s => AdminState.searchCache.set(s.student_id, s));

                    if (matches.length > 0) {
                        renderTagResults(matches, resultsDiv);
                    } else {
                        resultsDiv.innerHTML = '<div class="p-3 text-sm text-gray-400 text-center">ไม่พบข้อมูล</div>';
                    }
                } else {
                    resultsDiv.innerHTML = '<div class="p-3 text-sm text-red-400 text-center">เกิดข้อผิดพลาด</div>';
                }
            } catch (err) {
                console.error(err);
                resultsDiv.innerHTML = '<div class="p-3 text-sm text-red-400 text-center">เกิดข้อผิดพลาดในการเชื่อมต่อ</div>';
            }
        }, 300);
    };

    // Close on click outside
    document.addEventListener('click', (e) => {
        if (!input.parentElement.parentElement.contains(e.target)) {
            resultsDiv.classList.add('hidden');
        }
    });
}

function renderTagResults(matches, container) {
    container.innerHTML = matches.map(item => {
        if (item.type === 'room') {
            return `
                <div onclick="selectRoom('${item.room}')" class="p-3 hover:bg-orange-50 cursor-pointer border-b border-orange-100 flex items-center gap-2 text-orange-700 font-bold">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"></path></svg>
                    ${item.label}
                </div>
            `;
        } else {
            // Student
            // Normalize level/room label and avoid duplicate prefix.
            const levelDisplay = formatClassroomLabel(item.level, item.room);

            return `
                <div onclick="selectStudent('${item.student_id}')" class="p-2 hover:bg-gray-50 cursor-pointer flex justify-between items-center group">
                    <div>
                        <div class="text-sm font-bold text-gray-700 group-hover:text-indigo-600">${esc(item.name)}</div>
                        <div class="text-xs text-gray-400">${esc(item.student_id)} • ${esc(levelDisplay)}</div>
                    </div>
                    <div class="text-xs text-gray-300 group-hover:text-indigo-400">+ เพิ่ม</div>
                </div>
            `;
        }
    }).join('');
}

window.selectStudent = function (studentId) {
    if (AdminState.tagSelected.has(studentId)) return;
    AdminState.tagSelected.add(studentId);
    updateTagUI();

    // KEEP SEARCH OPEN & FOCUS
    const input = document.getElementById('tag-search-input');
    input.focus();

    // Remove selected item from dropdown visually
    const items = document.querySelectorAll('#tag-search-results > div');
    const targetText = studentId; // Identify by ID in text

    // Defer removal to allow click event to propagate before element is detached
    setTimeout(() => {
        items.forEach(el => {
            if (el.textContent.includes(targetText)) {
                el.remove();
            }
        });

        // Check if any results left
        const remaining = document.querySelectorAll('#tag-search-results > div').length;
        if (remaining === 0) {
            document.getElementById('tag-search-results').classList.add('hidden');
        }
    }, 0);

    // If no items left, hide? Or show "Searching..." if user types? 
    // Actually, simply re-triggering the search with current value might be smoother
    // but might flicker. Let's just remove the element for now.

    // Ideally, we should filter the cached results and re-render
    // But direct DOM manipulation is faster for "removing one item"

    // Check if any results left
    const remaining = document.querySelectorAll('#tag-search-results > div').length;
    if (remaining === 0) {
        document.getElementById('tag-search-results').classList.add('hidden');
    }
}

window.selectRoom = function (room) {
    const students = AdminState.students.filter(s => !s.table_id && s.room == room);
    students.forEach(s => AdminState.tagSelected.add(s.student_id));
    updateTagUI();

    // KEEP SEARCH OPEN
    const input = document.getElementById('tag-search-input');
    input.focus();
    // input.value = ''; // Optional: clear input after room select? User might want to select another room.
    // Let's clear input for room selection as it selects MANY
    input.value = '';
    document.getElementById('tag-search-results').classList.add('hidden'); // Close for room because it's a bulk action

    Swal.fire({
        toast: true,
        position: 'top-end',
        icon: 'success',
        title: `เลือกนักเรียนห้อง ${room} ทั้งหมดแล้ว`,
        showConfirmButton: false,
        timer: 1500
    });
}

function updateTagUI() {
    const container = document.getElementById('selected-tags-container');
    const countSpan = document.getElementById('selected-count');
    const btn = document.getElementById('btn-batch-add');
    // Initialize cache if needed
    if (!AdminState.searchCache) AdminState.searchCache = new Map();

    container.innerHTML = Array.from(AdminState.tagSelected).map(sid => {
        // Check main list OR search cache
        const s = AdminState.students.find(st => st.student_id === sid) || AdminState.searchCache.get(sid);
        return `
            <div class="tag-item inline-flex items-center gap-1 px-2 py-1 rounded bg-orange-100 text-orange-800 text-xs font-medium border border-orange-200">
                <span>${s ? s.name : sid}</span>
                <button onclick="removeTag('${sid}')" class="tag-remove text-orange-400 hover:text-orange-600 p-0.5 rounded-full transition outline-none">
                    <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
                </button>
            </div>
        `;
    }).join('');

    const count = AdminState.tagSelected.size;
    countSpan.textContent = count;
    btn.disabled = count === 0;

    // Adjust input placeholder
    document.getElementById('tag-search-input').placeholder = count > 0 ? 'เพิ่มอีก...' : 'พิมพ์ชื่อ, รหัสนักเรียน หรือ ห้อง...';
}

window.removeTag = function (studentId) {
    AdminState.tagSelected.delete(studentId);
    updateTagUI();
}

window.batchAddMembers = async function () {
    const clubId = document.getElementById('tag-search-input').dataset.clubId;
    const studentIds = Array.from(AdminState.tagSelected);

    if (studentIds.length === 0) return;

    const res = await apiFetch('api/admin/manage.php', {
        method: 'POST',
        body: JSON.stringify({ action: 'add_members_batch', student_ids: studentIds, table_id: clubId })
    });

    if (res.success) {
        Swal.fire({
            icon: 'success',
            title: 'สำเร็จ',
            text: `เพิ่มนักเรียน ${studentIds.length} คน เรียบร้อย`,
            timer: 1500,
            showConfirmButton: false
        });

        // Reset selection
        AdminState.tagSelected.clear();
        updateTagUI();

        // Refresh list
        viewClubStudents(clubId, document.getElementById('admin-modal-title').textContent);
        loadClubs();
        loadStudentList(); // Refresh main list status
    } else {
        Swal.fire('Error', res.message, 'error');
    }
}

window.removeMember = async function (sid, cid) {
    const res = await apiFetch('api/admin/manage.php', { method: 'POST', body: JSON.stringify({ action: 'remove_member', student_id: sid }) });
    if (res.success) { viewClubStudents(cid, document.getElementById('admin-modal-title').textContent); loadClubs(); }
}

window.clearTable = async function (cid) {
    if (!(await Swal.fire({ title: 'ล้างรายชื่อ?', icon: 'warning', showCancelButton: true })).isConfirmed) return;
    const res = await apiFetch('api/admin/manage.php', { method: 'POST', body: JSON.stringify({ action: 'clear_table', table_id: cid }) });
    if (res.success) { closeAdminTableModal(); loadClubs(); }
}

window.closeAdminTableModal = () => document.getElementById('admin-table-modal').classList.add('hidden');

// [Duplicate Code Removed]

// ============================================
// Actions: System & Import
// ============================================
window.toggleSystem = async function () {
    const newState = !AdminState.isManuallyEnabled;
    const res = await apiFetch('api/admin/config.php', { method: 'POST', body: JSON.stringify({ action: 'toggle', isOpen: newState }) });
    if (res.success) {
        AdminState.isManuallyEnabled = newState;
        // Reload config to update effective status
        loadConfig();
    }
}

window.showConfigModal = () => {
    const cfg = AdminState.config;
    const branding = normalizeBrandingForUI(AdminState.branding);
    const themeColors = normalizeThemeColorsForUI(AdminState.themeColors);
    if (cfg) {
        document.getElementById('config-start-datetime').value = cfg.start_datetime || '';
        document.getElementById('config-end-datetime').value = cfg.end_datetime || '';
        document.getElementById('config-m3').value = cfg.m3_quota || 0;
        document.getElementById('config-m6').value = cfg.m6_quota || 0;
        const allowCancelInput = document.getElementById('config-allow-student-cancel');
        if (allowCancelInput) allowCancelInput.checked = cfg.allow_student_cancel !== false;
    }
    const systemNameInput = document.getElementById('config-system-name');
    const schoolNameInput = document.getElementById('config-school-name');
    const logoInput = document.getElementById('config-site-logo');
    const faviconInput = document.getElementById('config-site-favicon');
    if (systemNameInput) systemNameInput.value = branding.system_name;
    if (schoolNameInput) schoolNameInput.value = branding.school_name;
    if (logoInput) logoInput.value = branding.site_logo;
    if (faviconInput) faviconInput.value = branding.site_favicon;
    applyBrandingUI(branding);
    applyThemeColorsUI(themeColors);
    document.getElementById('config-modal').classList.remove('hidden');
}

window.closeConfigModal = () => document.getElementById('config-modal').classList.add('hidden');

async function uploadBrandingAsset(assetType, file) {
    const formData = new FormData();
    formData.append('action', 'upload_branding_asset');
    formData.append('asset_type', assetType);
    formData.append('asset', file);

    const headers = {};
    if (AdminState.csrfToken) {
        headers['X-CSRF-TOKEN'] = AdminState.csrfToken;
    }

    try {
        const response = await fetch('api/admin/config.php', {
            method: 'POST',
            headers,
            body: formData
        });
        const text = await response.text();
        let payload = null;
        try {
            payload = JSON.parse(text);
        } catch (e) {
            return {
                success: false,
                message: `Server Error (Invalid JSON): ${text.substring(0, 120)}`
            };
        }
        if (!response.ok || !payload?.success) {
            return {
                success: false,
                message: payload?.message || `อัปโหลด${assetType === 'logo' ? 'โลโก้' : 'favicon'}ไม่สำเร็จ`
            };
        }
        return {
            success: true,
            path: String(payload.path || '')
        };
    } catch (error) {
        return {
            success: false,
            message: `เชื่อมต่อเซิร์ฟเวอร์ไม่สำเร็จ: ${error.message}`
        };
    }
}

window.saveConfig = async function () {
    const systemName = document.getElementById('config-system-name')?.value || '';
    const schoolName = document.getElementById('config-school-name')?.value || '';
    let siteLogo = document.getElementById('config-site-logo')?.value || '';
    let siteFavicon = document.getElementById('config-site-favicon')?.value || '';
    const themeColors = normalizeThemeColorsForUI({
        theme_primary_color: document.getElementById('config-theme-primary-color')?.value || '',
        theme_secondary_color: document.getElementById('config-theme-secondary-color')?.value || '',
        theme_button_color: document.getElementById('config-theme-button-color')?.value || '',
        theme_badge_color: document.getElementById('config-theme-badge-color')?.value || '',
        theme_progress_color: document.getElementById('config-theme-progress-color')?.value || ''
    });

    const logoFile = document.getElementById('config-site-logo-file')?.files?.[0] || null;
    const faviconFile = document.getElementById('config-site-favicon-file')?.files?.[0] || null;
    const uploads = [
        logoFile ? { type: 'logo', file: logoFile } : null,
        faviconFile ? { type: 'favicon', file: faviconFile } : null
    ].filter(Boolean);

    if (uploads.length > 0) {
        Swal.fire({
            title: 'กำลังอัปโหลดรูปภาพ',
            text: 'ระบบกำลังปรับขนาดรูปอัตโนมัติ...',
            allowOutsideClick: false,
            didOpen: () => Swal.showLoading()
        });

        for (const upload of uploads) {
            const uploadRes = await uploadBrandingAsset(upload.type, upload.file);
            if (!uploadRes.success || !uploadRes.path) {
                Swal.fire('อัปโหลดไม่สำเร็จ', uploadRes.message || 'ไม่สามารถอัปโหลดรูปได้', 'error');
                return;
            }
            if (upload.type === 'logo') {
                siteLogo = uploadRes.path;
                const logoPathInput = document.getElementById('config-site-logo');
                if (logoPathInput) logoPathInput.value = siteLogo;
            } else {
                siteFavicon = uploadRes.path;
                const faviconPathInput = document.getElementById('config-site-favicon');
                if (faviconPathInput) faviconPathInput.value = siteFavicon;
            }
        }
    }

    const body = {
        action: 'update',
        config: {
            start_datetime: document.getElementById('config-start-datetime').value,
            end_datetime: document.getElementById('config-end-datetime').value,
            m3_quota: document.getElementById('config-m3').value,
            m6_quota: document.getElementById('config-m6').value,
            allow_student_cancel: Boolean(document.getElementById('config-allow-student-cancel')?.checked),
            system_name: systemName,
            school_name: schoolName,
            site_logo: siteLogo,
            site_favicon: siteFavicon,
            theme_primary_color: themeColors.theme_primary_color,
            theme_secondary_color: themeColors.theme_secondary_color,
            theme_button_color: themeColors.theme_button_color,
            theme_badge_color: themeColors.theme_badge_color,
            theme_progress_color: themeColors.theme_progress_color
        }
    };

    const res = await apiFetch('api/admin/config.php', { method: 'POST', body: JSON.stringify(body) });
    if (res.success) {
        clearBrandingFileSelection('logo');
        clearBrandingFileSelection('favicon');
        await loadConfig();
        Swal.fire('Saved', 'บันทึกเรียบร้อย', 'success');
    } else {
        Swal.fire('Error', res.message || 'บันทึกการตั้งค่าไม่สำเร็จ', 'error');
    }
}

window.resetSystem = async function () {
    window.resetSelectedTermData();
}

window.createAcademicTerm = async function () {
    const termNo = Number(document.getElementById('create-term-no')?.value || 0);
    const academicYear = Number(document.getElementById('create-term-year')?.value || 0);
    const setActive = !!document.getElementById('create-term-set-active')?.checked;

    if (termNo < 1 || termNo > 3 || academicYear < 2400) {
        Swal.fire('Invalid data', 'Please enter a valid term and academic year.', 'warning');
        return;
    }

    const res = await apiFetch('api/admin/config.php', {
        method: 'POST',
        body: JSON.stringify({
            action: 'create_term',
            term_no: termNo,
            academic_year: academicYear,
            set_active: setActive
        })
    });

    if (!res.success) {
        Swal.fire('Error', res.message || 'Cannot create term.', 'error');
        return;
    }

    await loadConfig();
    if (setActive) {
        await Promise.all([loadClubs(), loadTeachers(), loadStudentList(), loadPlaces()]);
    }
    Swal.fire('Done', res.message || 'Term created.', 'success');
}

window.deleteAcademicTerm = async function () {
    const termId = Number(document.getElementById('delete-term-select')?.value || 0);
    if (termId <= 0) {
        Swal.fire('ข้อมูลไม่ถูกต้อง', 'กรุณาเลือกภาคเรียนที่ต้องการลบ', 'warning');
        return;
    }

    const selected = (AdminState.terms || []).find((term) => Number(term.id) === termId);
    const selectedLabel = selected?.label || formatTermLabel(selected);
    const isActive = Number(AdminState.activeTerm?.id || 0) === termId;

    const confirmed = await Swal.fire({
        title: 'ลบภาคเรียนออกจากระบบ?',
        html: isActive
            ? `ภาคเรียน <strong>${esc(selectedLabel)}</strong> จะถูกลบออกจากระบบทั้งหมด<br>ระบบจะสลับไปยังภาคเรียนอื่นให้อัตโนมัติก่อนลบ`
            : `ภาคเรียน <strong>${esc(selectedLabel)}</strong> จะถูกลบออกจากระบบทั้งหมด`,
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#dc2626',
        cancelButtonColor: '#64748b',
        confirmButtonText: 'ดำเนินการต่อ',
        cancelButtonText: 'ยกเลิก'
    });
    if (!confirmed.isConfirmed) return;

    const typedConfirm = await Swal.fire({
        title: 'ยืนยันการลบภาคเรียน',
        html: 'พิมพ์ <strong>DELETE</strong> เพื่อยืนยันการลบภาคเรียน/ปีการศึกษา',
        input: 'text',
        inputPlaceholder: 'พิมพ์ DELETE',
        inputAttributes: {
            autocapitalize: 'off',
            autocorrect: 'off',
            spellcheck: 'false'
        },
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#dc2626',
        cancelButtonColor: '#64748b',
        confirmButtonText: 'ลบภาคเรียน',
        cancelButtonText: 'ยกเลิก',
        inputValidator: (value) => {
            if (String(value || '').trim().toUpperCase() !== 'DELETE') {
                return 'กรุณาพิมพ์ DELETE ให้ถูกต้อง';
            }
            return null;
        }
    });
    if (!typedConfirm.isConfirmed) return;

    const res = await apiFetch('api/admin/config.php', {
        method: 'POST',
        body: JSON.stringify({
            action: 'delete_term',
            term_id: termId
        })
    });

    if (!res.success) {
        Swal.fire('Error', res.message || 'Cannot delete term.', 'error');
        return;
    }

    await loadConfig();
    await Promise.all([loadClubs(), loadTeachers(), loadStudentList(), loadPlaces()]);
    if (document.getElementById('view-attendance') && !document.getElementById('view-attendance').classList.contains('hidden')) {
        await window.loadAdminAttendanceOverview();
    }
    Swal.fire('Done', res.message || 'Term deleted.', 'success');
}

window.switchAcademicTerm = async function () {
    const termId = Number(document.getElementById('active-term-select')?.value || 0);
    if (termId <= 0) {
        Swal.fire('Invalid data', 'Please select a term.', 'warning');
        return;
    }

    const selected = (AdminState.terms || []).find(t => Number(t.id) === termId);
    const selectedLabel = selected?.label || formatTermLabel(selected);
    const confirmed = await Swal.fire({
        title: 'Switch active term?',
        html: `System data will switch to <strong>${esc(selectedLabel)}</strong>.`,
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#059669',
        confirmButtonText: 'Switch',
        cancelButtonText: 'Cancel'
    });
    if (!confirmed.isConfirmed) return;

    Swal.fire({
        title: 'Switching term...',
        text: 'Saving current data and loading selected term.',
        allowOutsideClick: false,
        didOpen: () => Swal.showLoading()
    });

    const res = await apiFetch('api/admin/config.php', {
        method: 'POST',
        body: JSON.stringify({ action: 'switch_term', term_id: termId })
    });

    if (!res.success) {
        Swal.fire('Error', res.message || 'Cannot switch term.', 'error');
        return;
    }

    await Promise.all([loadConfig(), loadClubs(), loadTeachers(), loadStudentList(), loadPlaces()]);
    if (document.getElementById('view-attendance') && !document.getElementById('view-attendance').classList.contains('hidden')) {
        await window.loadAdminAttendanceOverview();
    }
    Swal.fire('Done', res.message || 'Term switched.', 'success');
}

window.resetSelectedTermData = async function () {
    const termId = Number(document.getElementById('reset-term-select')?.value || 0);
    if (termId <= 0) {
        Swal.fire('Invalid data', 'Please select a term to clear.', 'warning');
        return;
    }

    const selected = (AdminState.terms || []).find(t => Number(t.id) === termId);
    const selectedLabel = selected?.label || formatTermLabel(selected);
    const confirmed = await Swal.fire({
        title: 'Clear term data?',
        html: `All data in <strong>${esc(selectedLabel)}</strong> will be deleted.<br>This action cannot be undone.`,
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#dc2626',
        confirmButtonText: 'Clear data',
        cancelButtonText: 'Cancel'
    });
    if (!confirmed.isConfirmed) return;

    const res = await apiFetch('api/admin/system.php', {
        method: 'POST',
        body: JSON.stringify({ action: 'reset_term_data', term_id: termId })
    });

    if (!res.success) {
        Swal.fire('Error', res.message || 'Cannot clear term data.', 'error');
        return;
    }

    await Promise.all([loadConfig(), loadClubs(), loadTeachers(), loadStudentList()]);
    if (document.getElementById('view-attendance') && !document.getElementById('view-attendance').classList.contains('hidden')) {
        await window.loadAdminAttendanceOverview();
    }
    Swal.fire('Done', res.message || 'Term data cleared.', 'success');
}

// Imports
async function getCsrf() {
    const r = await fetch('api/session.php');
    const d = await r.json();
    return d.csrf_token;
}

function showUploadLoadingOverlay(title = 'กำลังอัปโหลดไฟล์', detail = 'กำลังตรวจสอบและนำเข้าข้อมูล โปรดรอสักครู่...') {
    const overlay = document.getElementById('upload-loading-overlay');
    if (!overlay) return;
    const cardEl = document.getElementById('upload-loading-card');
    const liveEl = document.getElementById('upload-loading-live');
    const panelEl = document.getElementById('upload-feedback-panel');
    const titleEl = document.getElementById('upload-loading-title');
    const detailEl = document.getElementById('upload-loading-detail');
    const bodyEl = document.getElementById('upload-feedback-body');
    const closeBtn = document.getElementById('upload-feedback-close-btn');

    if (cardEl) cardEl.classList.remove('is-feedback');
    if (liveEl) liveEl.classList.remove('hidden');
    if (panelEl) panelEl.classList.add('hidden');
    if (titleEl) titleEl.textContent = title;
    if (detailEl) detailEl.textContent = detail;
    if (bodyEl) bodyEl.innerHTML = '';
    if (closeBtn) closeBtn.onclick = null;
    overlay.classList.remove('hidden');
}

function hideUploadLoadingOverlay() {
    const overlay = document.getElementById('upload-loading-overlay');
    if (!overlay) return;

    const cardEl = document.getElementById('upload-loading-card');
    const liveEl = document.getElementById('upload-loading-live');
    const panelEl = document.getElementById('upload-feedback-panel');
    const bodyEl = document.getElementById('upload-feedback-body');
    const closeBtn = document.getElementById('upload-feedback-close-btn');

    if (cardEl) cardEl.classList.remove('is-feedback');
    if (liveEl) liveEl.classList.remove('hidden');
    if (panelEl) panelEl.classList.add('hidden');
    if (bodyEl) bodyEl.innerHTML = '';
    if (closeBtn) closeBtn.onclick = null;
    overlay.classList.add('hidden');

    if (typeof uploadFeedbackResolver === 'function') {
        const resolve = uploadFeedbackResolver;
        uploadFeedbackResolver = null;
        resolve();
    }
}

async function uploadImportFile(url, formData) {
    const token = await getCsrf();
    const res = await fetch(url, {
        method: 'POST',
        headers: { 'X-CSRF-Token': token },
        body: formData
    });

    const raw = await res.text();
    let data = null;
    try {
        data = raw ? JSON.parse(raw) : {};
    } catch (e) {
        const err = new Error('รูปแบบข้อมูลตอบกลับไม่ถูกต้อง (JSON)');
        err.payload = { success: false, message: 'รูปแบบข้อมูลตอบกลับไม่ถูกต้อง (JSON)' };
        throw err;
    }

    if (!res.ok) {
        const err = new Error(data.message || `เกิดข้อผิดพลาดจากเซิร์ฟเวอร์ (${res.status})`);
        err.payload = data;
        err.status = res.status;
        throw err;
    }

    return data;
}

function renderImportDetailList(title, items, toneClass) {
    if (!Array.isArray(items) || items.length === 0) return '';
    return `
        <div class="mt-3 rounded-lg border border-gray-100 bg-gray-50 p-3">
            <p class="text-sm font-semibold ${toneClass}">${title} (${items.length})</p>
            <ul class="mt-1 text-xs text-gray-700 list-disc pl-5 space-y-1 max-h-40 overflow-y-auto">
                ${items.map((item) => `<li>${esc(item)}</li>`).join('')}
            </ul>
        </div>
    `;
}

function buildImportFeedbackView(data, successTitle = 'สำเร็จ') {
    const payload = data && typeof data === 'object' ? data : {};
    const message = payload.message || 'ดำเนินการเสร็จสิ้น';
    const stats = payload.stats && typeof payload.stats === 'object' ? payload.stats : null;
    const errorDetails = Array.isArray(payload.error_details) ? payload.error_details : [];
    const warningDetails = Array.isArray(payload.warning_details) ? payload.warning_details : [];
    const expectedColumns = Array.isArray(payload.expected_columns) ? payload.expected_columns : [];
    const requiredColumns = Array.isArray(payload.required_columns) ? payload.required_columns : [];
    const optionalColumns = Array.isArray(payload.optional_columns) ? payload.optional_columns : [];

    const hasDetails = errorDetails.length > 0 || warningDetails.length > 0 || expectedColumns.length > 0 || requiredColumns.length > 0 || optionalColumns.length > 0;
    const hasErrors = errorDetails.length > 0 || payload.success === false;
    const hasWarnings = warningDetails.length > 0;

    let html = `<div class="text-left"><p class="text-sm text-gray-700">${esc(message)}</p>`;
    if (stats) {
        html += `
            <div class="mt-2 text-xs text-gray-600 grid grid-cols-2 gap-1">
                ${stats.inserted !== undefined ? `<p>เพิ่มใหม่: <span class="font-semibold">${toNum(stats.inserted)}</span></p>` : ''}
                ${stats.updated !== undefined ? `<p>อัปเดต: <span class="font-semibold">${toNum(stats.updated)}</span></p>` : ''}
                ${stats.skipped !== undefined ? `<p>ข้าม: <span class="font-semibold">${toNum(stats.skipped)}</span></p>` : ''}
                ${stats.errors !== undefined ? `<p>ผิดพลาด: <span class="font-semibold">${toNum(stats.errors)}</span></p>` : ''}
            </div>
        `;
    }
    if (expectedColumns.length > 0) {
        html += `<p class="text-xs text-gray-600 mt-2">คอลัมน์ที่ต้องมี: <span class="font-semibold">${esc(expectedColumns.join(', '))}</span></p>`;
    }
    if (requiredColumns.length > 0) {
        html += `<p class="text-xs text-gray-600 mt-2">คอลัมน์หลัก: <span class="font-semibold">${esc(requiredColumns.join(', '))}</span></p>`;
    }
    if (optionalColumns.length > 0) {
        html += `<p class="text-xs text-gray-600 mt-1">คอลัมน์เสริม: <span class="font-semibold">${esc(optionalColumns.join(', '))}</span></p>`;
    }
    html += renderImportDetailList('รายการที่ผิดพลาด', errorDetails, 'text-red-600');
    html += renderImportDetailList('คำเตือน', warningDetails, 'text-amber-600');
    html += '</div>';

    const title = payload.success
        ? (hasDetails ? 'นำเข้าเสร็จสิ้น' : successTitle)
        : 'นำเข้าไม่สำเร็จ';
    const icon = payload.success
        ? ((hasErrors || hasWarnings) ? 'warning' : 'success')
        : 'error';

    return {
        icon,
        title,
        html,
        hasDetails
    };
}

function showImportFeedbackInOverlay(view) {
    const overlay = document.getElementById('upload-loading-overlay');
    const cardEl = document.getElementById('upload-loading-card');
    const liveEl = document.getElementById('upload-loading-live');
    const panelEl = document.getElementById('upload-feedback-panel');
    const titleWrapEl = document.getElementById('upload-feedback-title-wrap');
    const titleEl = document.getElementById('upload-feedback-title');
    const bodyEl = document.getElementById('upload-feedback-body');
    const closeBtn = document.getElementById('upload-feedback-close-btn');

    if (!overlay || !liveEl || !panelEl || !titleWrapEl || !titleEl || !bodyEl || !closeBtn) {
        return null;
    }

    const toneMap = {
        success: {
            wrapClass: 'rounded-lg px-3 py-2 mb-3 bg-emerald-50 border border-emerald-200',
            titleClass: 'text-sm font-semibold text-emerald-700'
        },
        warning: {
            wrapClass: 'rounded-lg px-3 py-2 mb-3 bg-amber-50 border border-amber-200',
            titleClass: 'text-sm font-semibold text-amber-700'
        },
        error: {
            wrapClass: 'rounded-lg px-3 py-2 mb-3 bg-rose-50 border border-rose-200',
            titleClass: 'text-sm font-semibold text-rose-700'
        }
    };
    const tone = toneMap[view.icon] || toneMap.success;

    if (cardEl) cardEl.classList.add('is-feedback');
    titleWrapEl.className = tone.wrapClass;
    titleEl.className = tone.titleClass;
    titleEl.textContent = view.title;
    bodyEl.innerHTML = view.html;

    liveEl.classList.add('hidden');
    panelEl.classList.remove('hidden');
    overlay.classList.remove('hidden');

    return new Promise((resolve) => {
        uploadFeedbackResolver = resolve;
        closeBtn.onclick = () => hideUploadLoadingOverlay();
    });
}

function showImportFeedback(data, successTitle = 'สำเร็จ') {
    const view = buildImportFeedbackView(data, successTitle);
    const overlay = document.getElementById('upload-loading-overlay');
    const usingOverlay = overlay && !overlay.classList.contains('hidden');
    if (usingOverlay) {
        const rendered = showImportFeedbackInOverlay(view);
        if (rendered) return rendered;
    }

    return Swal.fire({
        icon: view.icon,
        title: view.title,
        html: view.html,
        width: view.hasDetails ? 760 : 520,
        confirmButtonText: 'ปิด'
    });
}

// ============================================
// File Import Utilities
// ============================================
window.handleFileSelect = function (input) {
    if (input.files && input.files[0]) {
        const file = input.files[0];
        document.getElementById('import-filename').textContent = file.name;
        document.getElementById('file-info').classList.remove('hidden');
        document.getElementById('import-submit-btn').disabled = false;
    }
};

window.handleDropFile = function (e) {
    e.preventDefault();
    e.currentTarget.classList.remove('border-blue-500', 'bg-blue-50');
    const dt = e.dataTransfer;
    if (dt.files && dt.files[0]) {
        document.getElementById('import-file-input').files = dt.files;
        handleFileSelect(document.getElementById('import-file-input'));
    }
};

window.clearImportFile = function (e) {
    e && e.stopPropagation();
    document.getElementById('import-file-input').value = '';
    document.getElementById('file-info').classList.add('hidden');
    document.getElementById('import-submit-btn').disabled = true;
};

window.downloadTemplate = function () {
    const rows = [
        'student_id,citizen_id,prefix,gender,status,entry_date,name,level,room,number',
        '10001,1100000000001,เด็กชาย,male,active,2026-05-01,ตัวอย่าง ทดสอบ,ม.1,1,1',
        '40001,1400000000001,นางสาว,female,moved_in,2026-05-10,ตัวอย่าง สี่,ม.4,1,0',
    ];
    const csv = rows.join('\n');
    const blob = new Blob(['\ufeff' + csv], { type: 'text/csv;charset=utf-8;' });
    const a = document.createElement('a');
    a.href = URL.createObjectURL(blob);
    a.download = 'student_import_template.csv';
    a.click();
};

window.downloadClubTemplate = function () {
    const csv = 'name,teacher_name,level_required,max_seats,place\nBoard Game,ครูA|ครูB,ม.1|ม.2|ม.3,30,ห้อง 301\n';
    const blob = new Blob(['\ufeff' + csv], { type: 'text/csv;charset=utf-8;' });
    const a = document.createElement('a');
    a.href = URL.createObjectURL(blob);
    a.download = 'club_import_template.csv';
    a.click();
};

window.downloadTeacherTemplate = function () {
    const rows = [
        'tc_id,tc_citizen_id,name,club_name',
        'T12345,1234567890123,ครูสมชาย ใจดี,',
        'T12346,1234567890124,ครูสมหญิง รักเรียน,Board Game',
    ];
    const csv = rows.join('\n');
    const blob = new Blob(['\ufeff' + csv], { type: 'text/csv;charset=utf-8;' });
    const a = document.createElement('a');
    a.href = URL.createObjectURL(blob);
    a.download = 'teacher_import_template.csv';
    a.click();
};

const PASTE_IMPORT_CONFIGS = {
    teachers: {
        title: 'เพิ่มข้อมูลครูที่ปรึกษาจาก Google Sheet',
        description: 'รองรับการวางหลายบรรทัดจาก Google Sheet',
        columns: ['tc_id', 'tc_citizen_id', 'name', 'club_name'],
        hint: 'คอลัมน์ club_name ไม่บังคับ (ถ้ายังไม่กำหนดชุมนุมให้เว้นว่างได้)',
        endpoint: 'api/admin/import_teachers.php',
        loadingTitle: 'กำลังนำเข้าครูที่ปรึกษา',
        loadingDetail: 'กำลังแปลงข้อมูลจากการวางและบันทึกเข้าระบบ...',
        onSuccess: async () => { await loadTeachers(); },
        includeStudentMode: false,
    },
    students: {
        title: 'เพิ่มข้อมูลนักเรียนจาก Google Sheet',
        description: 'วางข้อมูลตามลำดับคอลัมน์ของนักเรียน',
        columns: ['student_id', 'citizen_id', 'prefix', 'gender', 'status', 'entry_date', 'name', 'level', 'room', 'number'],
        hint: 'status: active/moved_in/moved_out/resigned/graduated | gender: male/female | prefix: เด็กชาย/นาย/เด็กหญิง/นางสาว',
        endpoint: 'api/admin/import_students.php',
        loadingTitle: 'กำลังนำเข้าข้อมูลนักเรียน',
        loadingDetail: 'กำลังตรวจสอบข้อมูลนักเรียนและบันทึกเข้าระบบ...',
        onSuccess: async () => { await loadStudentList(); },
        includeStudentMode: true,
    },
    clubs: {
        title: 'เพิ่มข้อมูลชุมนุมจาก Google Sheet',
        description: 'รองรับการวางข้อมูลชุมนุมหลายรายการพร้อมกัน',
        columns: ['name', 'teacher_name', 'level_required', 'max_seats', 'place'],
        hint: 'teacher_name ใช้ | คั่นหลายชื่อ และ level_required ใช้ได้เฉพาะ ม.1|ม.2|ม.3 หรือ ม.4|ม.5|ม.6 หรือ all',
        endpoint: 'api/admin/import_clubs.php',
        loadingTitle: 'กำลังนำเข้าข้อมูลชุมนุม',
        loadingDetail: 'กำลังบันทึกชุมนุมและเชื่อมโยงข้อมูลครูที่ปรึกษา...',
        onSuccess: async () => { await Promise.all([loadClubs(), loadTeachers(), loadPlaces()]); },
        includeStudentMode: false,
    },
    places: {
        title: 'เพิ่มข้อมูลสถานที่เรียนชุมนุมจาก Google Sheet',
        description: 'วางอย่างน้อย 1 คอลัมน์ คือชื่อสถานที่',
        columns: ['place_name', 'is_active'],
        hint: 'is_active ไม่บังคับ (1 = เปิดใช้งาน, 0 = ปิดใช้งาน)',
        endpoint: 'api/admin/import_places.php',
        loadingTitle: 'กำลังนำเข้าข้อมูลสถานที่',
        loadingDetail: 'กำลังเพิ่มข้อมูลสถานที่เรียนชุมนุมเข้าสู่ระบบ...',
        onSuccess: async () => { await loadPlaces(); },
        includeStudentMode: false,
    },
};

function normalizePasteValue(value) {
    return String(value ?? '').trim();
}

function parsePastedRows(rawText) {
    const text = String(rawText || '').replace(/\r\n/g, '\n').replace(/\r/g, '\n').trim();
    if (!text) return [];
    return text
        .split('\n')
        .map((line) => line.split('\t').map((cell) => normalizePasteValue(cell)))
        .filter((row) => row.some((cell) => cell !== ''));
}

function toHeaderKey(value) {
    return String(value || '').trim().toLowerCase().replace(/\s+/g, '');
}

function isHeaderRow(row, columns) {
    if (!Array.isArray(row) || row.length === 0) return false;
    const expected = columns.map(toHeaderKey);
    const current = row.map(toHeaderKey);
    const compareLength = Math.min(expected.length, current.length);
    if (compareLength === 0) return false;

    let matched = 0;
    for (let i = 0; i < compareLength; i++) {
        if (current[i] === expected[i]) matched += 1;
    }

    const threshold = Math.min(2, expected.length, compareLength);
    return matched >= threshold || matched === expected.length;
}

function normalizePasteRowsByColumns(rows, columns) {
    if (!Array.isArray(rows) || rows.length === 0) return [];
    const normalized = rows.slice();
    if (isHeaderRow(normalized[0], columns)) {
        normalized.shift();
    }

    return normalized
        .map((row) => columns.map((_, idx) => normalizePasteValue(row[idx])))
        .filter((row) => row.some((cell) => cell !== ''));
}

function toCsvCell(value) {
    const text = String(value ?? '');
    if (/[",\n]/.test(text)) {
        return `"${text.replace(/"/g, '""')}"`;
    }
    return text;
}

function buildCsvText(columns, rows) {
    const csvRows = [columns.join(',')];
    rows.forEach((row) => {
        csvRows.push(row.map((cell) => toCsvCell(cell)).join(','));
    });
    return csvRows.join('\n');
}

window.openPasteImportModal = function (type) {
    const config = PASTE_IMPORT_CONFIGS[type];
    if (!config) return;

    const modal = document.getElementById('paste-import-modal');
    const typeInput = document.getElementById('paste-import-type');
    const titleEl = document.getElementById('paste-import-title');
    const descriptionEl = document.getElementById('paste-import-description');
    const columnsEl = document.getElementById('paste-import-columns');
    const hintEl = document.getElementById('paste-import-hint');
    const textEl = document.getElementById('paste-import-text');
    const studentModeEl = document.getElementById('paste-import-student-mode');

    if (!modal || !typeInput || !titleEl || !descriptionEl || !columnsEl || !hintEl || !textEl || !studentModeEl) {
        Swal.fire('Error', 'ไม่พบองค์ประกอบหน้าจอนำเข้าข้อมูล', 'error');
        return;
    }

    typeInput.value = type;
    titleEl.textContent = config.title;
    descriptionEl.textContent = config.description;
    columnsEl.textContent = config.columns.join(' | ');
    hintEl.textContent = config.hint;
    textEl.value = '';
    studentModeEl.classList.toggle('hidden', !config.includeStudentMode);

    const modeSkip = document.querySelector('input[name="paste_import_mode"][value="skip"]');
    if (modeSkip) modeSkip.checked = true;

    modal.classList.remove('hidden');
    setTimeout(() => textEl.focus(), 50);
};

window.closePasteImportModal = function () {
    const modal = document.getElementById('paste-import-modal');
    if (modal) modal.classList.add('hidden');
};

window.submitPasteImport = async function () {
    const type = String(document.getElementById('paste-import-type')?.value || '').trim();
    const config = PASTE_IMPORT_CONFIGS[type];
    if (!config) {
        Swal.fire('Error', 'ไม่พบประเภทข้อมูลที่ต้องการนำเข้า', 'error');
        return;
    }

    const textEl = document.getElementById('paste-import-text');
    const submitBtn = document.getElementById('paste-import-submit-btn');
    const rawText = textEl ? textEl.value : '';

    const rawRows = parsePastedRows(rawText);
    if (rawRows.length === 0) {
        Swal.fire('ข้อมูลไม่ครบ', 'กรุณาวางข้อมูลจาก Google Sheet ก่อน', 'warning');
        return;
    }

    const mappedRows = normalizePasteRowsByColumns(rawRows, config.columns);
    if (mappedRows.length === 0) {
        Swal.fire('ข้อมูลไม่ถูกต้อง', 'ไม่พบข้อมูลสำหรับนำเข้า กรุณาตรวจสอบคอลัมน์ที่วาง', 'warning');
        return;
    }

    const csvText = buildCsvText(config.columns, mappedRows);
    const formData = new FormData();
    const filename = `${type}_paste_import_${Date.now()}.csv`;
    const csvBlob = new Blob(['\ufeff' + csvText], { type: 'text/csv;charset=utf-8;' });
    formData.append('file', csvBlob, filename);

    if (config.includeStudentMode) {
        const mode = document.querySelector('input[name="paste_import_mode"]:checked')?.value || 'skip';
        formData.append('mode', mode);
    }

    if (submitBtn) submitBtn.disabled = true;
    showUploadLoadingOverlay(config.loadingTitle, config.loadingDetail);

    try {
        const data = await uploadImportFile(config.endpoint, formData);
        await showImportFeedback(data);
        if (data.success) {
            closePasteImportModal();
            if (typeof config.onSuccess === 'function') {
                await config.onSuccess();
            }
        }
    } catch (e) {
        if (e && e.payload) {
            await showImportFeedback(e.payload);
        } else {
            Swal.fire('Error', e.message || 'เกิดข้อผิดพลาดในการนำเข้าข้อมูล', 'error');
        }
    } finally {
        hideUploadLoadingOverlay();
        if (submitBtn) submitBtn.disabled = false;
    }
};

window.openTeacherImportModal = function () {
    Swal.fire({
        title: 'นำเข้าครูที่ปรึกษา (CSV)',
        html: `
            <p class="text-sm text-gray-500 mb-3">คอลัมน์หลัก: <b>tc_id, tc_citizen_id, name</b></p>
            <p class="text-sm text-gray-500 mb-3">คอลัมน์เสริม: <b>club_name</b> (เว้นว่างได้)</p>
            <input type="file" id="swal-teacher-file" accept=".csv" class="w-full text-sm border rounded-lg p-2">
            <p class="text-xs text-gray-400 mt-2">* ถ้ายังไม่มีชุมนุม ให้เว้น club_name ไว้ แล้วครูสามารถสร้างชุมนุมเองภายหลังได้</p>
        `,
        showCancelButton: true,
        confirmButtonText: 'นำเข้า',
        cancelButtonText: 'ยกเลิก',
        preConfirm: () => {
            const file = document.getElementById('swal-teacher-file').files[0];
            if (!file) { Swal.showValidationMessage('กรุณาเลือกไฟล์'); return false; }
            return file;
        }
    }).then(async (result) => {
        if (result.isConfirmed && result.value) {
            const formData = new FormData();
            formData.append('file', result.value);
            showUploadLoadingOverlay('กำลังนำเข้าครูที่ปรึกษา', 'กำลังตรวจสอบข้อมูลครูและบันทึกเข้าระบบ...');
            try {
                const data = await uploadImportFile('api/admin/import_teachers.php', formData);
                await showImportFeedback(data);
                if (data.success) loadTeachers();
            } catch (e) {
                if (e && e.payload) {
                    await showImportFeedback(e.payload);
                } else {
                    Swal.fire('Error', e.message || 'เกิดข้อผิดพลาดในการนำเข้า', 'error');
                }
            } finally {
                hideUploadLoadingOverlay();
            }
        }
    });
};

window.showImportModal = () => document.getElementById('import-modal').classList.remove('hidden');
window.closeImportModal = () => document.getElementById('import-modal').classList.add('hidden');

window.submitImport = async function () {
    const file = document.getElementById('import-file-input').files[0];
    if (!file) return;
    const formData = new FormData();
    formData.append('file', file);
    formData.append('mode', document.querySelector('input[name="import_mode"]:checked').value);

    showUploadLoadingOverlay('กำลังนำเข้าข้อมูลนักเรียน', 'กำลังตรวจสอบไฟล์และอัปเดตข้อมูลนักเรียน...');
    try {
        const data = await uploadImportFile('api/admin/import_students.php', formData);
        await showImportFeedback(data);
        if (data.success) {
            closeImportModal();
            loadStudentList();
        }
    } catch (e) {
        if (e && e.payload) {
            await showImportFeedback(e.payload);
        } else {
            Swal.fire('Error', e.message || 'เกิดข้อผิดพลาดในการนำเข้า', 'error');
        }
    } finally {
        hideUploadLoadingOverlay();
    }
}

window.openClubImportModal = () => document.getElementById('club-import-modal').classList.remove('hidden');
window.closeClubImportModal = () => document.getElementById('club-import-modal').classList.add('hidden');

window.submitClubImport = async function () {
    const file = document.getElementById('club-import-file').files[0];
    if (!file) return;
    const formData = new FormData();
    formData.append('file', file);

    showUploadLoadingOverlay('กำลังนำเข้าข้อมูลชุมนุม', 'กำลังบันทึกชุมนุมและเชื่อมโยงครูที่ปรึกษา...');
    try {
        const data = await uploadImportFile('api/admin/import_clubs.php', formData);
        await showImportFeedback(data);
        if (data.success) {
            closeClubImportModal();
            loadClubs();
            loadTeachers();
        }
    } catch (e) {
        if (e && e.payload) {
            await showImportFeedback(e.payload);
        } else {
            Swal.fire('Error', e.message || 'เกิดข้อผิดพลาดในการนำเข้า', 'error');
        }
    } finally {
        hideUploadLoadingOverlay();
    }
}

// Exports
window.exportClubsExcel = function () {
    window.location.href = `api/admin/export_clubs_members.php?t=${Date.now()}`;
}

let __excelJsReadyPromise = null;
async function ensureExcelJsRuntime() {
    if (window.ExcelJS && typeof window.ExcelJS.Workbook === 'function') {
        return;
    }
    if (!__excelJsReadyPromise) {
        __excelJsReadyPromise = new Promise((resolve, reject) => {
            const script = document.createElement('script');
            script.src = 'https://cdn.jsdelivr.net/npm/exceljs@4.4.0/dist/exceljs.min.js';
            script.async = true;
            script.onload = () => resolve();
            script.onerror = () => reject(new Error('โหลด ExcelJS ไม่สำเร็จ'));
            document.head.appendChild(script);
        }).finally(() => {
            if (!(window.ExcelJS && typeof window.ExcelJS.Workbook === 'function')) {
                __excelJsReadyPromise = null;
            }
        });
    }
    await __excelJsReadyPromise;
    if (!(window.ExcelJS && typeof window.ExcelJS.Workbook === 'function')) {
        throw new Error('ไม่พบโมดูล ExcelJS');
    }
}

window.exportExcel = async function () {
    try {
        await ensureExcelJsRuntime();

        const perPage = 1000;
        let page = 1;
        let totalPages = 1;
        const allStudents = [];

        while (page <= totalPages) {
            const params = new URLSearchParams({
                page: String(page),
                per_page: String(perPage),
                level: String(AdminState.filterLevel || 'all'),
                room: String(AdminState.filterRoom || 'all'),
                status: String(AdminState.filterStatus || 'all'),
                student_status: String(AdminState.filterStudentStatus || 'all'),
                q: String(AdminState.searchQuery || ''),
            });

            const res = await apiFetch(`api/admin/students.php?${params.toString()}`);
            if (!res.success) {
                throw new Error(res.message || 'โหลดข้อมูลนักเรียนไม่สำเร็จ');
            }

            const rows = Array.isArray(res.students) ? res.students : [];
            allStudents.push(...rows);
            totalPages = Math.max(1, toNum(res.pagination && res.pagination.total_pages));
            page += 1;
        }

        const workbook = new window.ExcelJS.Workbook();
        const worksheet = workbook.addWorksheet('Students');

        worksheet.columns = [
            { header: 'เลขประจำตัวนักเรียน', key: 'student_id', width: 18 },
            { header: 'คำนำหน้า', key: 'prefix', width: 12 },
            { header: 'ชื่อ-สกุล', key: 'name', width: 36 },
            { header: 'เลขประจำตัวประชาชน', key: 'citizen_id', width: 22 },
            { header: 'ระดับชั้น', key: 'level', width: 12 },
            { header: 'ห้อง', key: 'room', width: 8 },
            { header: 'เลขที่', key: 'number', width: 8 },
            { header: 'ชื่อกิจกรรมชุมนุม', key: 'club_name', width: 40 },
        ];

        allStudents.forEach((s) => {
            worksheet.addRow({
                student_id: String(s.student_id || ''),
                prefix: String(s.prefix || ''),
                name: String(s.name || ''),
                citizen_id: String(s.citizen_id || ''),
                level: String(s.level || ''),
                room: String(s.room || ''),
                number: String(s.number || ''),
                club_name: String(s.table_label || s.club_name || ''),
            });
        });

        worksheet.eachRow({ includeEmpty: true }, (row, rowNumber) => {
            row.font = {
                name: 'Angsana New',
                size: 16,
                bold: rowNumber === 1,
            };
            row.height = 24;
            row.alignment = { vertical: 'middle', horizontal: 'left' };
        });

        worksheet.getColumn(8).alignment = { wrapText: true, vertical: 'middle', horizontal: 'left' };
        worksheet.views = [{ state: 'frozen', ySplit: 1 }];

        const buffer = await workbook.xlsx.writeBuffer();
        const blob = new Blob([buffer], {
            type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        });
        const url = URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url;
        a.download = `Students_Export_${new Date().toISOString().slice(0, 10)}.xlsx`;
        document.body.appendChild(a);
        a.click();
        a.remove();
        setTimeout(() => URL.revokeObjectURL(url), 1500);
    } catch (error) {
        Swal.fire('Error', error.message || 'Export Excel ไม่สำเร็จ', 'error');
    }
}

window.exportTablesPDF = () => Swal.fire('Info', 'ระบบกำลังส่งออก PDF (6 ใบต่อหน้า)...', 'info');

window.exportTablesPDF = async function () {
    const { jsPDF } = window.jspdf;
    const branding = normalizeBrandingForUI(AdminState.branding);
    const schoolName = branding.school_name || 'โรงเรียนศรียาภัย';
    Swal.fire({
        title: 'กำลังสร้างไฟล์ PDF',
        text: 'โปรดรอสักครู่...',
        icon: 'info',
        allowOutsideClick: false,
        didOpen: () => Swal.showLoading()
    });

    try {
        const res = await apiFetch('api/admin/students.php?per_page=10000&status=booked');
        if (!res.success) throw new Error(res.message);

        const students = res.students;
        if (students.length === 0) {
            Swal.fire('Info', 'ไม่มีข้อมูลนักเรียนที่จองแล้ว', 'info');
            return;
        }

        const pdf = new jsPDF('p', 'mm', 'a4');
        const cardW = 95;
        const cardH = 93;
        const marginX = (210 - (cardW * 2)) / 2;
        const marginY = (297 - (cardH * 3)) / 2;

        for (let i = 0; i < students.length; i++) {
            const s = students[i];
            const pageIndex = Math.floor(i / 6);
            if (i > 0 && i % 6 === 0) pdf.addPage();

            const posInPage = i % 6;
            const col = posInPage % 2;
            const row = Math.floor(posInPage / 2);

            const x = marginX + (col * cardW);
            const y = marginY + (row * cardH);

            // Card Border
            pdf.setDrawColor(200);
            pdf.rect(x, y, cardW, cardH);

            // Header Area
            pdf.setFillColor(249, 250, 251);
            pdf.rect(x + 0.5, y + 0.5, cardW - 1, 15, 'F');

            // Text - Use a known PDF font or just default (Sarabun would need loading, but we use standard for now)
            pdf.setFontSize(10);
            pdf.setTextColor(100);
            pdf.text('ใบลงทะเบียนกิจกรรมชุมนุม', x + 5, y + 8);
            pdf.text('ปีการศึกษา 2568', x + cardW - 5, y + 8, { align: 'right' });

            // Student Info
            pdf.setTextColor(0);
            pdf.setFontSize(12);
            pdf.setFont(undefined, 'bold');
            pdf.text(`${s.prefix}${s.name}`, x + 5, y + 25);

            pdf.setFontSize(10);
            pdf.setFont(undefined, 'normal');
            pdf.text(`เลขประจำตัว: ${s.student_id}`, x + 5, y + 32);
            const classroomLabel = formatClassroomLabel(s.level, s.room);
            pdf.text(`ชั้น: ${classroomLabel}  เลขที่: ${s.number}`, x + 5, y + 37);

            // Club Box
            pdf.setFillColor(243, 244, 246);
            pdf.roundedRect(x + 5, y + 45, cardW - 10, 25, 2, 2, 'F');

            pdf.setFontSize(9);
            pdf.setTextColor(100);
            pdf.text('ชื่อชุมนุมที่เลือก:', x + 8, y + 51);

            pdf.setTextColor(79, 70, 229); // Indigo
            pdf.setFontSize(14);
            pdf.setFont(undefined, 'bold');
            pdf.text(s.table_label || 'ยังไม่ได้ระบุ', x + 8, y + 62, { maxWidth: cardW - 16 });

            // Footer
            pdf.setTextColor(150);
            pdf.setFontSize(8);
            pdf.setFont(undefined, 'normal');
            pdf.text(schoolName, x + 5, y + cardH - 5);
            pdf.text(new Date().toLocaleDateString('th-TH'), x + cardW - 5, y + cardH - 5, { align: 'right' });
        }

        pdf.save(`Activity_Cards_${new Date().toISOString().slice(0, 10)}.pdf`);
        Swal.fire('สำเร็จ', 'สร้างไฟล์ PDF เรียบร้อยแล้ว', 'success');
    } catch (err) {
        console.error(err);
        Swal.fire('Error', 'ไม่สามารถสร้าง PDF ได้: ' + err.message, 'error');
    }
}

// ============================================
// Migration / System Update
// ============================================
window.runMigration = async function () {
    const confirm = await Swal.fire({
        title: 'ยืนยันการอัปเดตฐานข้อมูล?',
        text: "ระบบจะทำการสร้างตารางและคอลัมน์ที่ขาดหายไป (ข้อมูลเดิมจะไม่หาย)",
        icon: 'info',
        showCancelButton: true,
        confirmButtonText: 'อัปเดตเลย',
        confirmButtonColor: '#4f46e5'
    });

    if (confirm.isConfirmed) {
        Swal.fire({
            title: 'กำลังอัปเดต...',
            allowOutsideClick: false,
            didOpen: () => { Swal.showLoading() }
        });

        try {
            const res = await apiFetch('api/admin/migrate.php', { method: 'POST' });
            if (res.success) {
                Swal.fire('สำเร็จ', res.message, 'success');
            } else {
                Swal.fire('Error', res.message, 'error');
            }
        } catch (e) {
            Swal.fire('Error', 'เกิดข้อผิดพลาด: ' + e.message, 'error');
        }
    }
}

document.addEventListener('DOMContentLoaded', adminInit);
window.addEventListener('beforeunload', stopAdminRealtimePolling);

