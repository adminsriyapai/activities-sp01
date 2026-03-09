'use strict';

const V = window.__JSVER || Date.now();
const { apiFetch } = await import(`./api.js?v=${V}`);
const { State } = await import(`./state.js?v=${V}`);

const cfg = window.TEACHER_DASHBOARD || {};
const CLUB_ID = parseInt(cfg.clubId || 0, 10);
const CLUB_NAME = cfg.clubName || '';
const CLUB_MAX_SEATS = parseInt(cfg.clubMaxSeats || 0, 10);
const TEACHER_NAME = cfg.teacherName || '';
const TEACHER_ID = parseInt(cfg.teacherId || 0, 10);
const CREATOR_TEACHER_ID = parseInt(cfg.creatorTeacherId || 0, 10);
const SCHOOL_NAME = cfg.schoolName || '';
const TERM_LABEL = cfg.termLabel || '';
const REGISTRATION_OPEN = cfg.registrationOpen !== undefined ? Boolean(cfg.registrationOpen) : true;
const CAN_MANAGE_CLUB = cfg.canManageClub !== undefined ? Boolean(cfg.canManageClub) : Boolean(CLUB_ID > 0);
const SEATS_PER_TEACHER = parseInt(cfg.seatsPerTeacher || 20, 10);
const NO_IMAGE_SRC = 'assets/no-image.svg';
const MEMBER_POLL_BASE_MS = 3000;
const MEMBER_POLL_JITTER_MS = 2000;
const createRealtimeSocket = window.createRealtimeSocket;

const STATUS_ORDER = ['present', 'leave', 'absent'];
const STATUS_META = {
    present: { label: 'มา' },
    leave: { label: 'ลา' },
    absent: { label: 'ขาด' },
};
const STATUS_ICON_PATH = {
    present: 'M5 13l4 4L19 7',
    leave: 'M20 12H4',
    absent: 'M6 18L18 6M6 6l12 12',
};
const ATTENDANCE_TOTAL_SESSIONS = 20;
const PASS_THRESHOLD_PERCENT = 80;
const PASS_MIN_PRESENT_COUNT = Math.ceil((ATTENDANCE_TOTAL_SESSIONS * PASS_THRESHOLD_PERCENT) / 100);

let currentView = 'members';
let currentStudents = [];
let currentAttendance = {};
let currentReport = {};
let setupContext = null;
let advisorSelection = new Set();
let advisorAvailableTeachers = [];
let advisorDropdownBound = false;
let memberAddSelected = new Map();
let memberAddCandidates = [];
let memberAddSearchSeq = 0;
let memberAddSearchTimer = null;
let memberAddDropdownBound = false;
let memberListVersion = 0;
let memberPollingToken = 0;
let memberPollingTimer = null;
let memberRealtimeClient = null;
let memberRealtimeRefreshPromise = null;
let teacherViewRealtimeRefreshPromise = null;
let teacherViewRealtimeRefreshPending = false;
let setupRealtimeClient = null;
let setupRealtimeRefreshPromise = null;
let setupFallbackTimer = null;
let setupPickerModalType = null;
const SIDEBAR_COLLAPSE_KEY = 'teacherSidebarCollapsed';
const THAI_M_PREFIX = '\u0e21.';
const LEVEL_PRESET_OPTIONS = [
    {
        value: 'm123',
        title: `${THAI_M_PREFIX}1, ${THAI_M_PREFIX}2, ${THAI_M_PREFIX}3`,
        desc: 'Lower Secondary',
    },
    {
        value: 'm456',
        title: `${THAI_M_PREFIX}4, ${THAI_M_PREFIX}5, ${THAI_M_PREFIX}6`,
        desc: 'Upper Secondary',
    },
    {
        value: 'all',
        title: `${THAI_M_PREFIX}1, ${THAI_M_PREFIX}2, ${THAI_M_PREFIX}3, ${THAI_M_PREFIX}4, ${THAI_M_PREFIX}5, ${THAI_M_PREFIX}6`,
        desc: 'All Levels',
    },
];

const esc = (value) => {
    const div = document.createElement('div');
    div.textContent = value == null ? '' : String(value);
    return div.innerHTML;
};

function normalizeThaiLevelToken(token) {
    const raw = String(token ?? '').trim();
    if (!raw || raw === '-') return null;
    const m = raw.match(/([1-6])/);
    if (!m) return null;
    return m[1];
}

function parseLevelPresetFromRequired(levelRequiredRaw) {
    const raw = String(levelRequiredRaw || '').trim();
    if (!raw || raw.toLowerCase() === 'all') return 'all';

    const tokens = raw
        .split(/[|,/]/)
        .map((part) => normalizeThaiLevelToken(part))
        .filter(Boolean);
    if (tokens.length === 0) return 'all';

    const unique = Array.from(new Set(tokens));
    const lowerSet = new Set(['1', '2', '3']);
    const upperSet = new Set(['4', '5', '6']);
    if (unique.every((level) => lowerSet.has(level))) return 'm123';
    if (unique.every((level) => upperSet.has(level))) return 'm456';
    return 'all';
}

function levelPresetToRequired(presetRaw) {
    const preset = String(presetRaw || '').trim().toLowerCase();
    if (preset === 'm123') return '1,2,3';
    if (preset === 'm456') return '4,5,6';
    return 'all';
}

const toNumber = (value) => {
    const n = Number(value);
    return Number.isFinite(n) ? n : 0;
};

const formatPercent = (value) => `${toNumber(value).toFixed(2)}%`;
const OVERVIEW_METRIC_META = {
    present: { label: 'มา', className: 'present', iconPath: 'M5 13l4 4L19 7' },
    leave: { label: 'ลา', className: 'leave', iconPath: 'M12 8v4l2.5 2.5M21 12a9 9 0 11-18 0 9 9 0 0118 0z' },
    absent: { label: 'ขาด', className: 'absent', iconPath: 'M6 18L18 6M6 6l12 12' },
    total: { label: 'รวม', className: 'total', iconPath: 'M4 6h16M4 12h16M4 18h16' },
    rate: { label: 'มาเรียน%', className: 'rate', iconPath: 'M7 17L17 7M8 7h.01M16 17h.01' },
};
const Toast = Swal.mixin({
    toast: true,
    position: 'top-end',
    showConfirmButton: false,
    timer: 2400,
    timerProgressBar: true
});

function showToast(icon, title) {
    Toast.fire({ icon, title });
}

function getTeacherRealtimeConfig() {
    const rawConfig = window.APP_REALTIME || {};
    const realtimeConfig = { ...rawConfig };

    // Teacher view needs faster fallback polling when websocket is unavailable.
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

function setButtonLoading(buttonId, isLoading, loadingText = 'Loading...') {
    if (!buttonId) return;
    const btn = document.getElementById(buttonId);
    if (!btn) return;

    if (isLoading) {
        if (!btn.dataset.originalHtml) btn.dataset.originalHtml = btn.innerHTML;
        btn.disabled = true;
        btn.setAttribute('aria-busy', 'true');
        btn.innerHTML = `
            <span class="inline-flex items-center gap-2">
                <svg class="w-4 h-4 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                    <circle cx="12" cy="12" r="9" stroke="currentColor" stroke-width="3" opacity="0.25"></circle>
                    <path d="M21 12a9 9 0 0 0-9-9" stroke="currentColor" stroke-width="3"></path>
                </svg>
                <span>${esc(loadingText)}</span>
            </span>`;
        return;
    }

    btn.disabled = false;
    btn.removeAttribute('aria-busy');
    if (btn.dataset.originalHtml) {
        btn.innerHTML = btn.dataset.originalHtml;
        delete btn.dataset.originalHtml;
    }
}

function buildTableSkeleton(colCount, rowCount = 6, cellClass = 'px-4 py-3') {
    const cols = Math.max(1, Number(colCount) || 1);
    const rows = Math.max(1, Number(rowCount) || 1);
    return Array.from({ length: rows }).map(() => `
        <tr class="table-skeleton-row">
            ${Array.from({ length: cols }).map(() => `
                <td class="${cellClass}">
                    <span class="table-skeleton-line"></span>
                </td>
            `).join('')}
        </tr>
    `).join('');
}

function normalizeAttendanceStatus(value, fallback = 'present') {
    const raw = String(value || '').trim().toLowerCase();
    if (raw === 'late') return 'present';
    return STATUS_META[raw] ? raw : fallback;
}

function formatBookedDateTime(value) {
    if (value == null) return '-';
    const raw = String(value).trim();
    if (!raw) return '-';
    const dt = new Date(raw.replace(' ', 'T'));
    if (Number.isNaN(dt.getTime())) return raw;
    return dt.toLocaleString('th-TH', {
        year: 'numeric',
        month: '2-digit',
        day: '2-digit',
        hour: '2-digit',
        minute: '2-digit'
    });
}

function getStudentAvatarInitial(fullName, fallbackStudentId = '') {
    const compactName = String(fullName || '').replace(/\s+/g, '').trim();
    if (compactName !== '') {
        return compactName.charAt(0).toUpperCase();
    }

    const sid = String(fallbackStudentId || '').trim();
    if (sid !== '') {
        return sid.charAt(0).toUpperCase();
    }
    return '?';
}

function renderOverviewMetricChip(type, value) {
    const meta = OVERVIEW_METRIC_META[type] || OVERVIEW_METRIC_META.total;
    const safeValue = type === 'rate' ? formatPercent(value) : String(toNumber(value));
    return `
        <span class="overview-metric-chip overview-metric-chip--${meta.className}">
            <span class="overview-metric-chip-icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="${meta.iconPath}"></path>
                </svg>
            </span>
            <span class="overview-metric-chip-label">${meta.label}</span>
            <span class="overview-metric-chip-value">${esc(safeValue)}</span>
        </span>
    `;
}

function pad2(num) {
    return String(num).padStart(2, '0');
}

function formatDateInputLocal(date) {
    if (!(date instanceof Date) || Number.isNaN(date.getTime())) return '';
    return `${date.getFullYear()}-${pad2(date.getMonth() + 1)}-${pad2(date.getDate())}`;
}

function parseDateInputLocal(dateStr) {
    if (typeof dateStr !== 'string' || !/^\d{4}-\d{2}-\d{2}$/.test(dateStr)) return null;
    const [y, m, d] = dateStr.split('-').map((v) => Number(v));
    if (!Number.isFinite(y) || !Number.isFinite(m) || !Number.isFinite(d)) return null;
    const dt = new Date(y, m - 1, d);
    if (dt.getFullYear() !== y || (dt.getMonth() + 1) !== m || dt.getDate() !== d) return null;
    return dt;
}

function getTodayLocalDate() {
    return formatDateInputLocal(new Date());
}

function addDaysToDateInput(dateStr, offsetDays) {
    const base = parseDateInputLocal(dateStr) || new Date();
    base.setDate(base.getDate() + Number(offsetDays || 0));
    return formatDateInputLocal(base);
}

function getIsoWeek(dateStr) {
    const date = new Date(`${dateStr}T00:00:00`);
    if (Number.isNaN(date.getTime())) return 0;
    date.setHours(0, 0, 0, 0);
    date.setDate(date.getDate() + 3 - ((date.getDay() + 6) % 7));
    const week1 = new Date(date.getFullYear(), 0, 4);
    return 1 + Math.round((((date - week1) / 86400000) - 3 + ((week1.getDay() + 6) % 7)) / 7);
}

function setDashboardDate(dateStr) {
    const safeDate = typeof dateStr === 'string' ? dateStr : '';
    const topDateInput = document.getElementById('activity-date');
    if (topDateInput && topDateInput.value !== safeDate) topDateInput.value = safeDate;
}

function selectedDate() {
    return document.getElementById('activity-date')?.value || '';
}

function updateDateLabels() {
    const date = selectedDate();
    const week = getIsoWeek(date);

    const dateLabel = document.getElementById('date-label');
    const attendanceDateLabel = document.getElementById('attendance-date-label');

    const d = new Date(`${date}T00:00:00`);
    const dateText = Number.isNaN(d.getTime()) ? 'วันที่ -' : `วันที่ ${d.toLocaleDateString('th-TH')}`;
    if (dateLabel) dateLabel.textContent = dateText;
    if (attendanceDateLabel) attendanceDateLabel.textContent = dateText;

    return week;
}

window.setTodayDate = async () => {
    const today = getTodayLocalDate();
    setDashboardDate(today);
    setOverviewDefaultsByDate(today);
    updateDateLabels();
    if (currentView !== 'members') {
        await loadTeacherAttendanceViews(currentView);
    }
};

window.shiftAttendanceDate = async (offsetDays) => {
    const base = selectedDate() || getTodayLocalDate();
    const next = addDaysToDateInput(base, offsetDays);
    setDashboardDate(next);
    setOverviewDefaultsByDate(next);
    updateDateLabels();
    if (currentView !== 'members') {
        await loadTeacherAttendanceViews(currentView);
    }
};

function updateSeatCounters(memberCount) {
    const safeCount = Number.isFinite(memberCount) ? memberCount : 0;
    const remain = String(Math.max(0, CLUB_MAX_SEATS - safeCount));
    const count = String(safeCount);
    document.querySelectorAll('#member-count-value,[data-member-count]').forEach((el) => {
        el.textContent = count;
    });
    document.querySelectorAll('#remaining-seats-value,[data-remaining-seats]').forEach((el) => {
        el.textContent = remain;
    });
}

function applyTeacherRealtimeSeatCount(payload) {
    if (!payload || typeof payload !== 'object') return false;
    const counts = (typeof payload.club_counts === 'object' && payload.club_counts !== null)
        ? payload.club_counts
        : null;
    if (!counts) return false;

    const rawCount = Object.prototype.hasOwnProperty.call(counts, String(CLUB_ID))
        ? counts[String(CLUB_ID)]
        : (Object.prototype.hasOwnProperty.call(counts, CLUB_ID) ? counts[CLUB_ID] : undefined);
    if (rawCount === undefined) return false;

    const parsed = Number(rawCount);
    if (!Number.isFinite(parsed)) return false;
    const maxSeats = Number.isFinite(CLUB_MAX_SEATS) && CLUB_MAX_SEATS > 0 ? CLUB_MAX_SEATS : Number.MAX_SAFE_INTEGER;
    const normalized = Math.max(0, Math.min(maxSeats, parsed));
    updateSeatCounters(normalized);
    return true;
}

function showRegistrationClosedAlert(actionLabel = 'เพิ่ม/ลบสมาชิก') {
    return Swal.fire({
        icon: 'warning',
        title: 'ระบบลงทะเบียนปิด',
        text: `ขณะนี้ระบบลงทะเบียนปิดอยู่ จึงไม่สามารถ${actionLabel}ได้`,
        confirmButtonText: 'ปิด'
    });
}

function canManageMembers(actionLabel = 'เพิ่ม/ลบสมาชิก') {
    if (REGISTRATION_OPEN) return true;
    showRegistrationClosedAlert(actionLabel);
    return false;
}

function buildMemberSearchText(student) {
    return [
        student.student_id,
        student.prefix,
        student.name,
        student.level,
        student.room,
        student.number,
        `${student.level || ''}/${student.room || ''}/${student.number || ''}`,
        `ห้อง${student.room || ''}`,
        `เลขที่${student.number || ''}`
    ].map((v) => String(v == null ? '' : v).toLowerCase()).join(' ');
}

function renderMemberAddSelectedList() {
    const root = document.getElementById('teacher-add-selected-list');
    if (!root) return;

    const selected = Array.from(memberAddSelected.values());
    if (selected.length === 0) {
        root.innerHTML = '<span class="text-sm text-gray-500">ยังไม่ได้เลือกนักเรียน</span>';
        return;
    }

    root.innerHTML = selected.map((s) => {
        const sid = String(s.student_id || '').trim();
        const label = `${s.level || '-'} / ${s.room || '-'} / ${s.number || '-'}`;
        return `
            <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full border border-indigo-200 bg-indigo-50 text-indigo-700 text-xs font-medium">
                <span class="truncate max-w-[220px]">${esc(sid)} - ${esc((s.prefix || '') + (s.name || ''))} (${esc(label)})</span>
                <button type="button" data-student-id="${esc(sid)}" class="text-indigo-500 hover:text-indigo-700" onclick="removeSelectedStudentToAdd(this.dataset.studentId)" aria-label="Remove student">&times;</button>
            </span>
        `;
    }).join('');
}

function renderMemberAddOptions() {
    const listEl = document.getElementById('teacher-add-student-results');
    const inputEl = document.getElementById('teacher-add-student-search');
    if (!listEl || !inputEl) return;

    const query = (inputEl.value || '').trim().toLowerCase();
    const students = memberAddCandidates
        .filter((s) => !memberAddSelected.has(String(s.student_id || '').trim()))
        .filter((s) => !query || buildMemberSearchText(s).includes(query))
        .slice(0, 80);

    if (students.length === 0) {
        listEl.innerHTML = `<div class="px-3 py-3 text-sm text-gray-500">${query ? 'ไม่พบนักเรียนที่ค้นหา' : 'ไม่มีนักเรียนให้เลือกเพิ่ม'}</div>`;
        return;
    }

    listEl.innerHTML = students.map((s) => {
        const sid = String(s.student_id || '').trim();
        return `
            <button type="button" data-student-id="${esc(sid)}" class="w-full text-left px-3 py-2.5 hover:bg-indigo-50 transition border-b border-gray-100 last:border-b-0" onclick="selectStudentToAdd(this.dataset.studentId)">
                <p class="text-sm font-semibold text-gray-800">${esc(sid)} - ${esc((s.prefix || '') + (s.name || ''))}</p>
                <p class="text-xs text-gray-500">${esc(s.level || '-')} / ${esc(s.room || '-')} / ${esc(s.number || '-')}</p>
            </button>
        `;
    }).join('');
}

function bindMemberAddDropdownOutsideClose() {
    if (memberAddDropdownBound) return;
    memberAddDropdownBound = true;

    document.addEventListener('click', (event) => {
        const picker = document.getElementById('teacher-student-picker');
        if (picker && !picker.contains(event.target)) {
            document.getElementById('teacher-add-student-results')?.classList.add('hidden');
        }
    });
}

async function fetchMemberAddCandidates(query = '') {
    const listEl = document.getElementById('teacher-add-student-results');
    if (!listEl || CLUB_ID <= 0) return;

    const searchQuery = (query || '').trim();
    const seq = ++memberAddSearchSeq;

    listEl.innerHTML = '<div class="px-3 py-3 text-sm text-gray-500">กำลังค้นหานักเรียน...</div>';
    const res = await apiFetch(`api/teacher/search_students.php?club_id=${CLUB_ID}&q=${encodeURIComponent(searchQuery)}&limit=80`);
    if (seq !== memberAddSearchSeq) return;

    if (!res.success) {
        listEl.innerHTML = `<div class="px-3 py-3 text-sm text-red-600">โหลดข้อมูลไม่สำเร็จ: ${esc(res.message || 'Unknown error')}</div>`;
        return;
    }

    memberAddCandidates = Array.isArray(res.students) ? res.students : [];
    renderMemberAddOptions();
}

window.openTeacherStudentDropdown = async () => {
    if (!REGISTRATION_OPEN) return;
    const listEl = document.getElementById('teacher-add-student-results');
    const inputEl = document.getElementById('teacher-add-student-search');
    if (!listEl || !inputEl) return;

    listEl.classList.remove('hidden');
    await fetchMemberAddCandidates(inputEl.value || '');
};

window.toggleTeacherStudentDropdown = async () => {
    if (!REGISTRATION_OPEN) return;
    const listEl = document.getElementById('teacher-add-student-results');
    if (!listEl) return;
    if (listEl.classList.contains('hidden')) {
        await window.openTeacherStudentDropdown();
        return;
    }
    listEl.classList.add('hidden');
};

window.onTeacherStudentSearchInput = () => {
    if (!REGISTRATION_OPEN) return;
    const listEl = document.getElementById('teacher-add-student-results');
    const inputEl = document.getElementById('teacher-add-student-search');
    if (!listEl || !inputEl) return;

    listEl.classList.remove('hidden');
    if (memberAddSearchTimer) {
        clearTimeout(memberAddSearchTimer);
    }
    memberAddSearchTimer = setTimeout(() => {
        fetchMemberAddCandidates(inputEl.value || '');
    }, 220);
};

window.selectStudentToAdd = (studentId) => {
    const sid = String(studentId || '').trim();
    if (!sid) return;

    const found = memberAddCandidates.find((s) => String(s.student_id || '').trim() === sid);
    if (!found) return;

    memberAddSelected.set(sid, found);
    renderMemberAddSelectedList();
    renderMemberAddOptions();
};

window.removeSelectedStudentToAdd = (studentId) => {
    const sid = String(studentId || '').trim();
    if (!sid) return;
    memberAddSelected.delete(sid);
    renderMemberAddSelectedList();
    renderMemberAddOptions();
};

window.clearSelectedStudentsToAdd = () => {
    memberAddSelected.clear();
    renderMemberAddSelectedList();
    renderMemberAddOptions();
};

function renderMemberAddErrorList(errors) {
    if (!Array.isArray(errors) || errors.length === 0) return '';
    const preview = errors.slice(0, 12).map((msg) => `<li>${esc(msg)}</li>`).join('');
    const remain = errors.length > 12 ? `<li>... และอีก ${errors.length - 12} รายการ</li>` : '';
    return `
        <div class="mt-3 rounded-lg border border-amber-200 bg-amber-50 p-3">
            <p class="text-sm font-semibold text-amber-700">รายการที่ไม่สามารถเพิ่มได้ (${errors.length})</p>
            <ul class="mt-1 text-xs text-amber-800 list-disc pl-5 space-y-1 max-h-36 overflow-y-auto">
                ${preview}${remain}
            </ul>
        </div>
    `;
}

window.addSelectedStudentsToClub = async () => {
    if (!canManageMembers('เพิ่มสมาชิก')) return;

    const studentIds = Array.from(memberAddSelected.keys());
    if (studentIds.length === 0) {
        Swal.fire('แจ้งเตือน', 'กรุณาเลือกนักเรียนก่อนเพิ่มสมาชิก', 'warning');
        return;
    }

    const confirm = await Swal.fire({
        title: 'ยืนยันการเพิ่มสมาชิก?',
        text: `ต้องการเพิ่มนักเรียน ${studentIds.length} คน เข้าชุมนุมหรือไม่`,
        icon: 'question',
        showCancelButton: true,
        confirmButtonText: 'เพิ่มสมาชิก',
        cancelButtonText: 'ยกเลิก',
        confirmButtonColor: '#4f46e5',
    });
    if (!confirm.isConfirmed) return;

    const res = await apiFetch('api/teacher/add_students.php', {
        method: 'POST',
        body: JSON.stringify({ club_id: CLUB_ID, student_ids: studentIds }),
    });

    const errors = Array.isArray(res.errors) ? res.errors : [];
    if (!res.success) {
        await Swal.fire({
            icon: 'error',
            title: 'เพิ่มสมาชิกไม่สำเร็จ',
            html: `<div class="text-left"><p>${esc(res.message || 'ไม่สามารถเพิ่มสมาชิกได้')}</p>${renderMemberAddErrorList(errors)}</div>`,
            width: 680,
        });
        await fetchMemberAddCandidates(document.getElementById('teacher-add-student-search')?.value || '');
        return;
    }

    const inserted = toNumber(res.inserted);
    const requested = Math.max(inserted, toNumber(res.requested || studentIds.length));
    const failed = Math.max(0, requested - inserted);
    const addedIds = Array.isArray(res.added_student_ids) ? res.added_student_ids.map((id) => String(id)) : [];
    addedIds.forEach((sid) => memberAddSelected.delete(sid));
    renderMemberAddSelectedList();

    await loadMembers();
    if (currentView !== 'members') await loadTeacherAttendanceViews(currentView);
    await fetchMemberAddCandidates(document.getElementById('teacher-add-student-search')?.value || '');

    await Swal.fire({
        icon: failed > 0 ? 'warning' : 'success',
        title: failed > 0 ? 'เพิ่มสมาชิกบางส่วน' : 'เพิ่มสมาชิกสำเร็จ',
        html: `<div class="text-left">
            <p>${esc(res.message || '')}</p>
            <p class="text-sm text-gray-600 mt-1">สำเร็จ ${inserted} คน / ไม่สำเร็จ ${failed} คน</p>
            ${renderMemberAddErrorList(errors)}
        </div>`,
        width: 680,
    });
};

function resolveImagePath(path) {
    const value = typeof path === 'string' ? path.trim() : '';
    if (!value) return NO_IMAGE_SRC;
    if (/^https?:\/\/via\.placeholder\.com/i.test(value)) return NO_IMAGE_SRC;
    return value;
}

function setReportFileName(slot, name) {
    const targetId = slot === 'image2' ? 'report-file-name-2' : 'report-file-name-1';
    const el = document.getElementById(targetId);
    if (!el) return;
    const value = String(name || '').trim();
    el.textContent = value || 'ยังไม่เลือกไฟล์';
}

function refreshReportFileNames() {
    const file1 = document.getElementById('input-img1')?.files?.[0]?.name || '';
    const file2 = document.getElementById('input-img2')?.files?.[0]?.name || '';
    setReportFileName('image1', file1);
    setReportFileName('image2', file2);
}

function hasSubmittedReport(report = currentReport) {
    if (!report || typeof report !== 'object') return false;
    if (toNumber(report.id) > 0) return true;
    if (toNumber(report.report_submitted) === 1) return true;
    const notes = String(report.notes || '').trim();
    const img1 = String(report.image1_path || '').trim();
    const img2 = String(report.image2_path || '').trim();
    return notes !== '' || img1 !== '' || img2 !== '';
}

function updateReportSubmissionState() {
    const submitted = hasSubmittedReport();
    const statusEl = document.getElementById('report-submission-status');
    const notesEl = document.getElementById('report-notes');
    const input1 = document.getElementById('input-img1');
    const input2 = document.getElementById('input-img2');
    const saveBtn = document.getElementById('report-save-btn');

    if (statusEl) {
        if (submitted) {
            const dateLabel = String(currentReport.activity_date || '').trim();
            const submittedAt = String(currentReport.created_at || '').trim();
            const thaiDate = dateLabel ? new Date(`${dateLabel}T00:00:00`).toLocaleDateString('th-TH') : '';
            const submittedAtLabel = submittedAt ? formatBookedDateTime(submittedAt) : '';
            const suffix = submittedAtLabel || thaiDate;
            statusEl.className = 'report-submission-status is-submitted';
            statusEl.textContent = suffix
                ? `มีรายงานล่าสุด (${suffix}) สามารถแก้ไขและบันทึกซ้ำได้ ข้อมูลใหม่จะแทนที่ข้อมูลเดิมทันที`
                : 'มีรายงานล่าสุด สามารถแก้ไขและบันทึกซ้ำได้ ข้อมูลใหม่จะแทนที่ข้อมูลเดิมทันที';
        } else {
            statusEl.className = 'report-submission-status is-pending';
            statusEl.textContent = 'ยังไม่มีรายงานกิจกรรม สามารถบันทึกได้ทันที';
        }
    }

    if (notesEl) notesEl.readOnly = false;
    if (input1) input1.disabled = false;
    if (input2) input2.disabled = false;
    if (saveBtn) {
        saveBtn.disabled = false;
        saveBtn.title = '';
    }

    document.querySelectorAll('.report-dropzone[data-input-id]').forEach((zone) => {
        zone.classList.remove('is-readonly');
        zone.setAttribute('aria-disabled', 'false');
        zone.tabIndex = 0;
    });
}

function bindReportDropzones() {
    document.querySelectorAll('.report-dropzone[data-input-id][data-preview-id]').forEach((zone) => {
        const inputId = zone.getAttribute('data-input-id') || '';
        const previewId = zone.getAttribute('data-preview-id') || '';
        const inputEl = document.getElementById(inputId);
        if (!inputEl) return;

        const openPicker = () => {
            if (inputEl.disabled) return;
            inputEl.click();
        };
        zone.addEventListener('click', openPicker);
        zone.addEventListener('keydown', (event) => {
            if (event.key === 'Enter' || event.key === ' ') {
                event.preventDefault();
                openPicker();
            }
        });

        ['dragenter', 'dragover'].forEach((evt) => {
            zone.addEventListener(evt, (event) => {
                event.preventDefault();
                zone.classList.add('is-dragover');
            });
        });

        ['dragleave', 'dragend', 'drop'].forEach((evt) => {
            zone.addEventListener(evt, () => {
                zone.classList.remove('is-dragover');
            });
        });

        zone.addEventListener('drop', (event) => {
            event.preventDefault();
            if (inputEl.disabled) return;
            const files = event.dataTransfer?.files;
            if (!files || files.length === 0) return;
            const imageFile = Array.from(files).find((file) => /^image\//i.test(file.type));
            if (!imageFile) return;

            try {
                const dt = new DataTransfer();
                dt.items.add(imageFile);
                inputEl.files = dt.files;
                window.previewImage(inputEl, previewId);
            } catch (error) {
                const img = document.getElementById(previewId);
                if (img) {
                    const reader = new FileReader();
                    reader.onload = (e) => { img.src = String(e.target?.result || NO_IMAGE_SRC); };
                    reader.readAsDataURL(imageFile);
                }
            }

            setReportFileName(inputId === 'input-img2' ? 'image2' : 'image1', imageFile.name);
        });
    });
}

function updateAttendanceSummary() {
    const stats = { present: 0, absent: 0, leave: 0 };
    Object.values(currentAttendance).forEach((status) => {
        if (stats[status] !== undefined) stats[status] += 1;
    });

    const total = stats.present + stats.absent + stats.leave;
    const rate = total > 0 ? (stats.present / total) * 100 : 0;

    const map = [
        ['att-present', stats.present],
        ['att-absent', stats.absent],
        ['att-leave', stats.leave],
        ['att-rate', `${rate.toFixed(2)}%`],
    ];
    map.forEach(([id, value]) => {
        const el = document.getElementById(id);
        if (el) el.textContent = String(value);
    });

    const bar = document.getElementById('att-rate-bar');
    if (bar) {
        bar.style.width = `${Math.max(0, Math.min(100, rate))}%`;
    }

    const wrap = bar?.closest('.teacher-att-rate-wrap');
    if (wrap) {
        wrap.setAttribute('aria-valuenow', String(rate.toFixed(2)));
    }
}

function getAttendanceButtonClass(status, isSelected, hasDivider) {
    const base = `att-btn status-${status} ${hasDivider ? 'is-divider' : ''}`;
    return `${base} ${isSelected ? 'is-active' : 'is-inactive'}`;
}

function renderAttendanceButtons(studentId, selectedStatus) {
    const sid = esc(studentId);
    return `
        <div class="inline-flex rounded-lg border border-gray-200 overflow-hidden bg-white">
            ${STATUS_ORDER.map((status, idx) => {
                const hasDivider = idx < STATUS_ORDER.length - 1;
                const isSelected = selectedStatus === status;
                const label = STATUS_META[status]?.label || status;
                const className = getAttendanceButtonClass(status, isSelected, hasDivider);
                const iconPath = STATUS_ICON_PATH[status] || 'M12 6v12';
                return `
                    <button type="button" title="${label}" aria-label="${label}" class="${className}" data-sid="${sid}" data-status="${status}" data-divider="${hasDivider ? '1' : '0'}" onclick="setAttendanceStatus(this)">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="${iconPath}"></path>
                        </svg>
                        <span class="att-label" aria-hidden="true">${label}</span>
                        <span class="sr-only">${label}</span>
                    </button>
                `;
            }).join('')}
        </div>
    `;
}

function repaintAttendanceButtonsForStudent(studentId) {
    const sid = String(studentId || '');
    if (!sid) return;
    const normalizedStatus = normalizeAttendanceStatus(currentAttendance[sid], 'present');
    currentAttendance[sid] = normalizedStatus;

    document.querySelectorAll('.att-btn').forEach((btn) => {
        if ((btn.dataset.sid || '') !== sid) return;
        const status = btn.dataset.status || 'present';
        const isSelected = normalizedStatus === status;
        const hasDivider = btn.dataset.divider === '1';
        btn.className = getAttendanceButtonClass(status, isSelected, hasDivider);
    });

    document.querySelectorAll('#attendance-tbody tr[data-sid]').forEach((row) => {
        if ((row.dataset.sid || '') !== sid) return;
        row.dataset.attStatus = normalizedStatus;
    });
}

function setOverviewStat(id, value) {
    const el = document.getElementById(id);
    if (el) el.textContent = String(value);
}

function setOverviewDefaultsByDate(dateStr) {
    const safeDate = dateStr || getTodayLocalDate();
    const endEl = document.getElementById('overview-end-date');
    const startEl = document.getElementById('overview-start-date');
    if (!endEl || !startEl) return;

    endEl.value = safeDate;
    const monthStart = `${safeDate.slice(0, 8)}01`;
    if (!startEl.value || startEl.value > endEl.value) {
        startEl.value = monthStart;
    }
}

function normalizeOverviewRange() {
    const startEl = document.getElementById('overview-start-date');
    const endEl = document.getElementById('overview-end-date');
    if (!startEl || !endEl) return null;

    let startDate = startEl.value || '';
    let endDate = endEl.value || '';

    if (!endDate) {
        endDate = selectedDate() || getTodayLocalDate();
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

function getSetupPlaces() {
    return Array.isArray(setupContext?.places) ? setupContext.places : [];
}

function getSetupTeachers() {
    return Array.isArray(setupContext?.available_teachers) ? setupContext.available_teachers : [];
}

function getSetupTeacherById(teacherId) {
    return getSetupTeachers().find((t) => toNumber(t.id) === toNumber(teacherId)) || null;
}

function getSetupSelectedPlaceIdsArray() {
    if (!setupContext?.selectedPlaceIds || !(setupContext.selectedPlaceIds instanceof Set)) {
        return [];
    }
    return Array.from(setupContext.selectedPlaceIds)
        .map((id) => toNumber(id))
        .filter((id) => id > 0);
}

function getSetupSelectedPlaces() {
    const placeById = new Map(getSetupPlaces().map((p) => [toNumber(p.id), p]));
    return getSetupSelectedPlaceIdsArray()
        .map((id) => placeById.get(id) || { id, place_name: `Room #${id}` })
        .filter(Boolean);
}

function getSetupEffectiveTeacherCount() {
    const selectedCount = setupContext?.selectedTeacherIds?.size || 0;
    const currentClubTeacherCount = toNumber(setupContext?.teacher?.club_id) > 0
        ? Math.max(1, Array.isArray(setupContext?.advisor_teachers) ? setupContext.advisor_teachers.length : 0)
        : 0;

    if (currentClubTeacherCount > 0) {
        return currentClubTeacherCount;
    }

    return 1 + selectedCount;
}

function getSetupSelectedPlaceDisplay() {
    const names = getSetupSelectedPlaces()
        .map((place) => String(place.place_name || '').trim())
        .filter(Boolean);

    return names.length > 0 ? names.join(' | ') : '-';
}

function getSetupMaxPlaceLimit() {
    return Math.max(1, Math.min(3, getSetupEffectiveTeacherCount()));
}

function trimSetupSelectedPlacesToLimit() {
    if (!setupContext) return false;
    if (!setupContext.selectedPlaceIds || !(setupContext.selectedPlaceIds instanceof Set)) {
        setupContext.selectedPlaceIds = new Set();
    }

    const selectedIds = getSetupSelectedPlaceIdsArray();
    const limit = getSetupMaxPlaceLimit();
    if (selectedIds.length <= limit) {
        return false;
    }

    setupContext.selectedPlaceIds = new Set(selectedIds.slice(0, limit));
    return true;
}

function ensureSetupPickerModal() {
    let modal = document.getElementById('setup-picker-modal');
    if (modal) return modal;

    modal = document.createElement('div');
    modal.id = 'setup-picker-modal';
    modal.className = 'hidden fixed inset-0 z-50';
    modal.innerHTML = `
        <div class="absolute inset-0 bg-slate-900/45 backdrop-blur-[1px]" onclick="closeSetupPickerModal()"></div>
        <div class="absolute inset-x-0 bottom-0 sm:inset-0 sm:flex sm:items-center sm:justify-center p-0 sm:p-4">
            <div id="setup-picker-modal-panel" class="w-full sm:max-w-2xl h-[78vh] sm:h-[88vh] bg-white rounded-t-2xl sm:rounded-2xl shadow-2xl border border-gray-100 overflow-hidden overscroll-contain flex flex-col">
                <div class="px-4 py-3 border-b border-gray-100 bg-slate-50">
                    <div class="flex items-center justify-between gap-3">
                        <div class="min-w-0">
                            <h4 id="setup-picker-modal-title" class="text-base font-bold text-gray-800 truncate">เลือกข้อมูล</h4>
                            <p id="setup-picker-modal-summary" class="text-xs text-gray-500 mt-0.5"></p>
                        </div>
                        <button type="button" class="inline-flex h-9 w-9 items-center justify-center rounded-lg border border-gray-200 bg-white text-gray-500 hover:text-gray-700 hover:border-gray-300" onclick="closeSetupPickerModal()" aria-label="Close picker">
                            <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 6l12 12M18 6L6 18"></path>
                            </svg>
                        </button>
                    </div>
                    <div class="relative mt-3">
                        <span id="setup-picker-modal-search-icon" class="absolute inset-y-0 left-0 pl-3 flex items-center text-gray-400">
                            <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor">
                                <circle cx="11" cy="11" r="7"></circle>
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-4.3-4.3"></path>
                            </svg>
                        </span>
                        <input id="setup-picker-modal-search" type="text" autocomplete="off" oninput="onSetupPickerModalSearchInput()" class="w-full rounded-xl border-2 border-indigo-200 bg-white pl-10 pr-3 py-2.5 text-sm shadow-sm focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 outline-none" placeholder="ค้นหา...">
                    </div>
                    <div class="mt-2">
                        <p id="setup-picker-modal-selected-label" class="text-[11px] font-semibold text-gray-600 mb-1.5">รายการที่เลือกแล้ว</p>
                        <div id="setup-picker-modal-selected-preview" class="min-h-[36px] rounded-lg border border-dashed border-gray-300 bg-white/90 px-2.5 py-2 flex flex-wrap items-center gap-1.5"></div>
                    </div>
                </div>
                <div id="setup-picker-modal-results" class="flex-1 min-h-0 overflow-y-auto overscroll-contain p-3 sm:p-4 bg-slate-50"></div>
                <div class="px-4 py-3 border-t border-gray-100 bg-white flex items-center justify-between gap-2">
                    <p class="text-xs text-gray-500">แตะรายการเพื่อเลือกหรือยกเลิก</p>
                    <button type="button" class="inline-flex items-center gap-2 px-4 py-2 rounded-lg bg-indigo-600 text-white text-sm font-semibold hover:bg-indigo-700 transition" onclick="closeSetupPickerModal()">
                        เสร็จสิ้น
                    </button>
                </div>
            </div>
        </div>
    `;

    document.body.appendChild(modal);

    modal.addEventListener('click', (event) => {
        const panel = document.getElementById('setup-picker-modal-panel');
        if (panel && panel.contains(event.target)) return;
        if (event.target === modal) {
            window.closeSetupPickerModal();
        }
    });

    return modal;
}

function renderSetupCapacityHint() {
    const el = document.getElementById('setup-capacity-hint');
    if (!el) return;

    const totalTeachers = getSetupEffectiveTeacherCount();
    const selectedTeacherCount = Math.max(0, totalTeachers - 1);
    const totalSeats = totalTeachers * SEATS_PER_TEACHER;
    trimSetupSelectedPlacesToLimit();
    const selectedRoomCount = getSetupSelectedPlaceIdsArray().length;
    const maxRooms = getSetupMaxPlaceLimit();
    const helperText = selectedTeacherCount === 0
        ? 'เพิ่มครูที่ปรึกษาร่วมได้ หากต้องการเพิ่มจำนวนรับสมาชิกและสิทธิ์เลือกห้องเรียน'
        : 'ระบบคำนวณจำนวนรับอัตโนมัติตามจำนวนครูที่ปรึกษา และจำกัดห้องตามจำนวนครู';

    el.innerHTML = `
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
            <div class="rounded-xl border border-indigo-100 bg-white/80 px-3 py-2.5">
                <p class="text-[11px] font-semibold text-indigo-600 uppercase tracking-wide inline-flex items-center gap-1.5">
                    <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"></path>
                        <circle cx="8.5" cy="7" r="3"></circle>
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 8v6M23 11h-6"></path>
                    </svg>
                    ครูที่ปรึกษา
                </p>
                <p class="mt-1 text-lg font-bold text-gray-800">${totalTeachers} คน</p>
            </div>
            <div class="rounded-xl border border-blue-100 bg-white/80 px-3 py-2.5">
                <p class="text-[11px] font-semibold text-blue-600 uppercase tracking-wide inline-flex items-center gap-1.5">
                    <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5V9H2v11h5"></path>
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 20h6M9 4h6m-3 0v16"></path>
                    </svg>
                    รับสมาชิกสูงสุด
                </p>
                <p class="mt-1 text-lg font-bold text-gray-800">${totalSeats} คน</p>
            </div>
            <div class="rounded-xl border border-emerald-100 bg-white/80 px-3 py-2.5">
                <p class="text-[11px] font-semibold text-emerald-600 uppercase tracking-wide inline-flex items-center gap-1.5">
                    <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 21h18M5 21V7l7-4 7 4v14"></path>
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 9h1m4 0h1m-6 4h1m4 0h1"></path>
                    </svg>
                    ห้องเรียน
                </p>
                <p class="mt-1 text-lg font-bold text-gray-800">${selectedRoomCount}/${maxRooms}</p>
            </div>
        </div>
        <p class="mt-2 text-xs text-indigo-700">${helperText}</p>
    `;
}

function renderSetupSelectedTeachers() {
    const root = document.getElementById('setup-selected-teachers');
    if (!root) return;

    const selectedIds = Array.from(setupContext?.selectedTeacherIds || []);
    if (selectedIds.length === 0) {
        root.innerHTML = `
            <span class="inline-flex items-center gap-2 text-sm text-gray-500">
                <svg class="w-4 h-4 text-indigo-400" viewBox="0 0 24 24" fill="none" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"></path>
                    <circle cx="8.5" cy="7" r="3"></circle>
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 8v6M23 11h-6"></path>
                </svg>
                ยังไม่ได้เลือกครูที่ปรึกษาเพิ่ม
            </span>
        `;
        return;
    }

    root.innerHTML = selectedIds
        .map((teacherId) => getSetupTeacherById(teacherId))
        .filter(Boolean)
        .map((teacher) => `
            <span class="inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-full border border-indigo-200 bg-white text-indigo-700 text-xs font-semibold shadow-sm">
                <svg class="w-3.5 h-3.5 text-indigo-500" viewBox="0 0 24 24" fill="none" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"></path>
                    <circle cx="8.5" cy="7" r="3"></circle>
                </svg>
                <span class="truncate max-w-[180px]">${esc(teacher.name || '')}</span>
                <button type="button" class="inline-flex h-5 w-5 items-center justify-center rounded-full text-indigo-500 hover:bg-indigo-100 hover:text-indigo-700" onclick="removeSetupTeacher(${toNumber(teacher.id)})" aria-label="Remove teacher">&times;</button>
            </span>
        `)
        .join('');
}

function renderSetupSelectedPlaces() {
    const root = document.getElementById('setup-selected-places');
    const helperEl = document.getElementById('setup-place-helper');
    if (!root) return;

    const selectedPlaces = getSetupSelectedPlaces();
    if (selectedPlaces.length === 0) {
        root.innerHTML = `
            <span class="inline-flex items-center gap-2 text-sm text-gray-500">
                <svg class="w-4 h-4 text-emerald-500" viewBox="0 0 24 24" fill="none" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 21s7-4.35 7-11a7 7 0 10-14 0c0 6.65 7 11 7 11z"></path>
                    <circle cx="12" cy="10" r="2.5"></circle>
                </svg>
                ยังไม่ได้เลือกห้องเรียน
            </span>
        `;
        if (helperEl) {
            helperEl.textContent = `เลือกได้สูงสุด ${getSetupMaxPlaceLimit()} ห้อง และห้องที่มีชุมนุมอื่นใช้แล้วจะไม่แสดงในรายการค้นหา`;
        }
        return;
    }

    root.innerHTML = selectedPlaces
        .map((place) => `
            <span class="inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-full border border-emerald-200 bg-white text-emerald-700 text-xs font-semibold shadow-sm">
                <svg class="w-3.5 h-3.5 text-emerald-600" viewBox="0 0 24 24" fill="none" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 21s7-4.35 7-11a7 7 0 10-14 0c0 6.65 7 11 7 11z"></path>
                    <circle cx="12" cy="10" r="2.5"></circle>
                </svg>
                <span class="truncate max-w-[220px]">${esc(place.place_name || '')}</span>
                <button type="button" class="inline-flex h-5 w-5 items-center justify-center rounded-full text-emerald-600 hover:bg-emerald-100 hover:text-emerald-800" onclick="removeSetupPlace(${toNumber(place.id)})" aria-label="Remove place">&times;</button>
            </span>
        `)
        .join('');

    if (helperEl) {
        helperEl.textContent = `เลือกแล้ว ${selectedPlaces.length}/${getSetupMaxPlaceLimit()} ห้อง และห้องที่มีชุมนุมอื่นใช้แล้วจะไม่แสดงในรายการค้นหา`;
    }
}

function renderSetupTeacherOptions() {
    const listEl = document.getElementById('setup-picker-modal-results');
    if (!listEl || setupPickerModalType !== 'teacher') return;

    const query = (document.getElementById('setup-picker-modal-search')?.value || '').trim().toLowerCase();
    const selectedIds = setupContext?.selectedTeacherIds || new Set();
    const teachers = getSetupTeachers()
        .filter((t) => {
            if (!query) return true;
            return `${(t.name || '').toLowerCase()} ${(t.tc_id || '').toLowerCase()}`.includes(query);
        })
        .sort((a, b) => {
            const aSelected = selectedIds.has(toNumber(a.id)) ? 1 : 0;
            const bSelected = selectedIds.has(toNumber(b.id)) ? 1 : 0;
            if (aSelected !== bSelected) return bSelected - aSelected;
            return String(a.name || '').localeCompare(String(b.name || ''), 'th');
        })
        .slice(0, 120);

    if (teachers.length === 0) {
        listEl.innerHTML = '<div class="rounded-xl border border-dashed border-gray-300 bg-white px-4 py-6 text-sm text-gray-500 text-center">ไม่พบครูตามคำค้นหา</div>';
        return;
    }

    listEl.innerHTML = teachers.map((t) => `
        <button type="button" class="w-full text-left px-3 py-2.5 rounded-xl transition border shadow-sm mb-2 last:mb-0 flex items-center gap-2.5 ${selectedIds.has(toNumber(t.id)) ? 'bg-indigo-50 border-indigo-200' : 'bg-white border-gray-100 hover:bg-indigo-50'}" onclick="toggleSetupTeacherSelection(${toNumber(t.id)})">
            <span class="inline-flex h-8 w-8 items-center justify-center rounded-lg bg-indigo-100 text-indigo-600">
                <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"></path>
                    <circle cx="8.5" cy="7" r="3"></circle>
                </svg>
            </span>
            <span class="min-w-0 flex-1">
                <p class="text-sm font-medium text-gray-800 truncate">${esc(t.name || '')}</p>
                <p class="text-xs text-gray-500">รหัสครู ${esc(t.tc_id || '-')}</p>
            </span>
            <span class="text-[10px] font-semibold ${selectedIds.has(toNumber(t.id)) ? 'text-rose-600' : 'text-indigo-600'}">${selectedIds.has(toNumber(t.id)) ? 'เอาออก' : 'เลือก'}</span>
        </button>
    `).join('');
}

function renderSetupPlaceOptions() {
    const listEl = document.getElementById('setup-picker-modal-results');
    if (!listEl || setupPickerModalType !== 'place') return;

    const selectedIds = setupContext?.selectedPlaceIds || new Set();
    const query = (document.getElementById('setup-picker-modal-search')?.value || '').trim().toLowerCase();
    const maxRooms = getSetupMaxPlaceLimit();
    const places = getSetupPlaces()
        .filter((p) => {
            const id = toNumber(p.id);
            if (selectedIds.has(id)) return true;
            return toNumber(p.is_available) === 1;
        })
        .filter((p) => !query || (p.place_name || '').toLowerCase().includes(query))
        .sort((a, b) => {
            const aSelected = selectedIds.has(toNumber(a.id)) ? 1 : 0;
            const bSelected = selectedIds.has(toNumber(b.id)) ? 1 : 0;
            if (aSelected !== bSelected) return bSelected - aSelected;
            return String(a.place_name || '').localeCompare(String(b.place_name || ''), 'th');
        })
        .slice(0, 160);

    if (places.length === 0) {
        listEl.innerHTML = '<div class="rounded-xl border border-dashed border-gray-300 bg-white px-4 py-6 text-sm text-gray-500 text-center">ไม่พบห้องตามคำค้นหา</div>';
        return;
    }

    listEl.innerHTML = places.map((p) => `
        <button type="button" class="w-full text-left px-3 py-2.5 rounded-xl transition border shadow-sm mb-2 last:mb-0 flex items-center gap-2.5 ${selectedIds.has(toNumber(p.id)) ? 'bg-emerald-50 border-emerald-200' : 'bg-white border-gray-100 hover:bg-emerald-50'} ${(!selectedIds.has(toNumber(p.id)) && selectedIds.size >= maxRooms) ? 'opacity-65' : ''}" onclick="toggleSetupPlaceSelection(${toNumber(p.id)})">
            <span class="inline-flex h-8 w-8 items-center justify-center rounded-lg bg-emerald-100 text-emerald-600">
                <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 21s7-4.35 7-11a7 7 0 10-14 0c0 6.65 7 11 7 11z"></path>
                    <circle cx="12" cy="10" r="2.5"></circle>
                </svg>
            </span>
            <span class="min-w-0 flex-1 text-sm text-gray-700 truncate">${esc(p.place_name || '')}</span>
            <span class="text-[10px] font-semibold ${selectedIds.has(toNumber(p.id)) ? 'text-rose-600' : (selectedIds.size >= maxRooms ? 'text-amber-700' : 'text-emerald-700')}">${selectedIds.has(toNumber(p.id)) ? 'เอาออก' : (selectedIds.size >= maxRooms ? 'เต็มโควตา' : 'เลือก')}</span>
        </button>
    `).join('');
}

function renderSetupPickerModalHeader() {
    const titleEl = document.getElementById('setup-picker-modal-title');
    const summaryEl = document.getElementById('setup-picker-modal-summary');
    const searchEl = document.getElementById('setup-picker-modal-search');
    const iconEl = document.getElementById('setup-picker-modal-search-icon');
    const selectedLabelEl = document.getElementById('setup-picker-modal-selected-label');
    if (!titleEl || !summaryEl || !searchEl || !iconEl || !selectedLabelEl) return;

    if (setupPickerModalType === 'teacher') {
        const selectedCount = setupContext?.selectedTeacherIds?.size || 0;
        titleEl.textContent = 'เลือกครูที่ปรึกษาร่วม';
        summaryEl.textContent = `เลือกแล้ว ${selectedCount} คน`;
        selectedLabelEl.textContent = 'ครูที่เลือกแล้ว';
        searchEl.placeholder = 'พิมพ์ชื่อครูหรือรหัสครู';
        searchEl.classList.remove('border-emerald-200', 'focus:ring-emerald-500', 'focus:border-emerald-500');
        searchEl.classList.add('border-indigo-200', 'focus:ring-indigo-500', 'focus:border-indigo-500');
        iconEl.classList.remove('text-emerald-500');
        iconEl.classList.add('text-indigo-500');
        return;
    }

    const selectedRoomCount = getSetupSelectedPlaceIdsArray().length;
    const maxRooms = getSetupMaxPlaceLimit();
    titleEl.textContent = 'เลือกห้องเรียน';
    summaryEl.textContent = `เลือกแล้ว ${selectedRoomCount}/${maxRooms} ห้อง`;
    selectedLabelEl.textContent = 'ห้องที่เลือกแล้ว';
    searchEl.placeholder = 'พิมพ์ค้นหาห้องเรียน';
    searchEl.classList.remove('border-indigo-200', 'focus:ring-indigo-500', 'focus:border-indigo-500');
    searchEl.classList.add('border-emerald-200', 'focus:ring-emerald-500', 'focus:border-emerald-500');
    iconEl.classList.remove('text-indigo-500');
    iconEl.classList.add('text-emerald-500');
}

function renderSetupPickerSelectedPreview() {
    const previewEl = document.getElementById('setup-picker-modal-selected-preview');
    if (!previewEl || !setupContext || !setupPickerModalType) return;

    if (setupPickerModalType === 'teacher') {
        const selected = Array.from(setupContext.selectedTeacherIds || [])
            .map((id) => getSetupTeacherById(id))
            .filter(Boolean);
        if (selected.length === 0) {
            previewEl.innerHTML = '<span class="text-xs text-gray-400">ยังไม่ได้เลือกครู</span>';
            return;
        }
        previewEl.innerHTML = selected.map((teacher) => `
            <button type="button" onclick="toggleSetupTeacherSelection(${toNumber(teacher.id)})" class="inline-flex items-center gap-1 px-2 py-1 rounded-full border border-indigo-200 bg-indigo-50 text-indigo-700 text-xs font-semibold hover:bg-indigo-100 transition">
                <span class="truncate max-w-[140px]">${esc(teacher.name || '')}</span>
                <span aria-hidden="true">&times;</span>
            </button>
        `).join('');
        return;
    }

    const selectedPlaces = getSetupSelectedPlaces();
    if (selectedPlaces.length === 0) {
        previewEl.innerHTML = '<span class="text-xs text-gray-400">ยังไม่ได้เลือกห้องเรียน</span>';
        return;
    }
    previewEl.innerHTML = selectedPlaces.map((place) => `
        <button type="button" onclick="toggleSetupPlaceSelection(${toNumber(place.id)})" class="inline-flex items-center gap-1 px-2 py-1 rounded-full border border-emerald-200 bg-emerald-50 text-emerald-700 text-xs font-semibold hover:bg-emerald-100 transition">
            <span class="truncate max-w-[160px]">${esc(place.place_name || '')}</span>
            <span aria-hidden="true">&times;</span>
        </button>
    `).join('');
}

function openSetupPickerModal(type) {
    if (!setupContext) return;
    setupPickerModalType = type === 'place' ? 'place' : 'teacher';

    const modal = ensureSetupPickerModal();
    const searchEl = document.getElementById('setup-picker-modal-search');
    if (searchEl) searchEl.value = '';

    renderSetupPickerModalHeader();
    renderSetupPickerSelectedPreview();
    if (setupPickerModalType === 'teacher') {
        renderSetupTeacherOptions();
    } else {
        renderSetupPlaceOptions();
    }

    modal.classList.remove('hidden');
    document.body.classList.add('overflow-hidden');
    setTimeout(() => searchEl?.focus(), 0);
}

window.closeSetupPickerModal = () => {
    const modal = document.getElementById('setup-picker-modal');
    if (modal) modal.classList.add('hidden');
    document.body.classList.remove('overflow-hidden');
    setupPickerModalType = null;
    renderSetupSelectedTeachers();
    renderSetupSelectedPlaces();
    renderSetupCapacityHint();
};

window.openSetupTeacherPickerModal = () => openSetupPickerModal('teacher');
window.openSetupPlacePickerModal = () => openSetupPickerModal('place');

window.onSetupPickerModalSearchInput = () => {
    if (setupPickerModalType === 'teacher') {
        renderSetupTeacherOptions();
    } else if (setupPickerModalType === 'place') {
        renderSetupPlaceOptions();
    }
};

window.openSetupPlaceDropdown = () => window.openSetupPlacePickerModal();
window.toggleSetupPlaceDropdown = () => window.openSetupPlacePickerModal();
window.onSetupPlaceSearchInput = () => window.onSetupPickerModalSearchInput();
window.openSetupTeacherDropdown = () => window.openSetupTeacherPickerModal();
window.onSetupTeacherSearchInput = () => window.onSetupPickerModalSearchInput();

document.addEventListener('keydown', (event) => {
    if (event.key !== 'Escape') return;
    if (!setupPickerModalType) return;
    window.closeSetupPickerModal();
});

window.toggleSetupTeacherSelection = (teacherId) => {
    const id = toNumber(teacherId);
    if (id <= 0) return;
    if (setupContext?.selectedTeacherIds?.has(id)) {
        window.removeSetupTeacher(id);
    } else {
        window.addSetupTeacher(id);
    }
    renderSetupPickerModalHeader();
    renderSetupPickerSelectedPreview();
};

window.toggleSetupPlaceSelection = (placeId) => {
    const id = toNumber(placeId);
    if (id <= 0) return;
    if (setupContext?.selectedPlaceIds?.has(id)) {
        window.removeSetupPlace(id);
    } else {
        window.selectSetupPlace(id);
    }
    renderSetupPickerModalHeader();
    renderSetupPickerSelectedPreview();
};

window.selectSetupPlace = (placeId) => {
    if (!setupContext) return;
    if (!setupContext.selectedPlaceIds || !(setupContext.selectedPlaceIds instanceof Set)) {
        setupContext.selectedPlaceIds = new Set();
    }

    const safePlaceId = toNumber(placeId);
    if (safePlaceId <= 0) return;
    if (setupContext.selectedPlaceIds.has(safePlaceId)) return;

    const maxRooms = getSetupMaxPlaceLimit();
    if (setupContext.selectedPlaceIds.size >= maxRooms) {
        Swal.fire('เลือกห้องครบแล้ว', `จำนวนห้องสูงสุดตามจำนวนครูคือ ${maxRooms} ห้อง`, 'info');
        return;
    }

    const place = getSetupPlaces().find((p) => toNumber(p.id) === safePlaceId);
    if (!place || toNumber(place.is_available) !== 1) {
        Swal.fire('ห้องไม่พร้อมใช้งาน', 'ห้องนี้ถูกเลือกโดยชุมนุมอื่นแล้ว กรุณาเลือกห้องใหม่', 'warning');
        return;
    }

    setupContext.selectedPlaceIds.add(safePlaceId);
    const inputEl = document.getElementById('setup-picker-modal-search');
    if (setupPickerModalType === 'place' && inputEl) inputEl.value = '';

    renderSetupSelectedPlaces();
    renderSetupCapacityHint();
    renderSetupPlaceOptions();
    renderSetupPickerSelectedPreview();
};

window.removeSetupPlace = (placeId) => {
    if (!setupContext?.selectedPlaceIds) return;
    setupContext.selectedPlaceIds.delete(toNumber(placeId));
    renderSetupSelectedPlaces();
    renderSetupCapacityHint();
    renderSetupPlaceOptions();
    renderSetupPickerSelectedPreview();
};

window.addSetupTeacher = (teacherId) => {
    if (!setupContext) return;
    if (!setupContext.selectedTeacherIds) setupContext.selectedTeacherIds = new Set();
    setupContext.selectedTeacherIds.add(toNumber(teacherId));

    const inputEl = document.getElementById('setup-picker-modal-search');
    if (setupPickerModalType === 'teacher' && inputEl) inputEl.value = '';

    renderSetupSelectedTeachers();
    renderSetupTeacherOptions();
    renderSetupCapacityHint();
    renderSetupSelectedPlaces();
    renderSetupPlaceOptions();
    renderSetupPickerSelectedPreview();
};

window.removeSetupTeacher = (teacherId) => {
    if (!setupContext?.selectedTeacherIds) return;
    setupContext.selectedTeacherIds.delete(toNumber(teacherId));
    renderSetupSelectedTeachers();
    renderSetupTeacherOptions();
    renderSetupCapacityHint();
    renderSetupSelectedPlaces();
    renderSetupPlaceOptions();
    renderSetupPickerSelectedPreview();
};

function renderClubSetupForm() {
    const root = document.getElementById('club-setup-root');
    if (!root || !setupContext) return;
    if (setupPickerModalType) {
        window.closeSetupPickerModal();
    }

    const places = getSetupPlaces();
    const availablePlaceCount = places.filter((p) => toNumber(p.is_available) === 1).length;
    if (!setupContext.levelPreset) {
        setupContext.levelPreset = parseLevelPresetFromRequired(setupContext.club?.level_required || 'all');
    }
    if (!setupContext.selectedTeacherIds) {
        setupContext.selectedTeacherIds = new Set();
    }
    if (!setupContext.selectedPlaceIds || !(setupContext.selectedPlaceIds instanceof Set)) {
        const seedPlaceIds = Array.isArray(setupContext.club?.place_ids)
            ? setupContext.club.place_ids.map((id) => toNumber(id)).filter((id) => id > 0)
            : [];
        setupContext.selectedPlaceIds = new Set(seedPlaceIds);
    }

    root.innerHTML = `
        <div class="space-y-4 sm:space-y-5">
            <div class="rounded-2xl border border-indigo-100 bg-white p-4 sm:p-5 shadow-sm">
                <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                    <div class="flex items-start gap-3">
                        <span class="inline-flex h-11 w-11 items-center justify-center rounded-xl bg-indigo-600 text-white shadow-md shadow-indigo-200">
                            <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6v12m6-6H6"></path>
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 3h10a2 2 0 012 2v14a2 2 0 01-2 2H7a2 2 0 01-2-2V5a2 2 0 012-2z"></path>
                            </svg>
                        </span>
                        <div>
                            <h3 class="text-base sm:text-lg font-bold text-gray-800">สร้างชุมนุมใหม่</h3>
                            <p class="text-sm text-gray-600 mt-1">กรอกข้อมูลให้ครบ แล้วเลือกระดับชั้น ห้องเรียน และครูที่ปรึกษาร่วมตามต้องการ</p>
                        </div>
                    </div>
                    <div class="grid grid-cols-2 gap-2 w-full sm:w-auto sm:min-w-[230px]">
                        <div class="rounded-xl border border-emerald-100 bg-white/90 px-3 py-2">
                            <p class="text-[10px] uppercase tracking-wide font-semibold text-emerald-600">ห้องว่าง</p>
                            <p class="text-sm font-bold text-emerald-700">${availablePlaceCount} ห้อง</p>
                        </div>
                        <div class="rounded-xl border border-indigo-100 bg-white/90 px-3 py-2">
                            <p class="text-[10px] uppercase tracking-wide font-semibold text-indigo-600">โควตาห้อง</p>
                            <p class="text-sm font-bold text-indigo-700">สูงสุด 3 ห้อง</p>
                        </div>
                    </div>
                </div>
            </div>

            <div class="grid grid-cols-1 xl:grid-cols-2 gap-4">
                <div class="space-y-4">
                    <section class="rounded-2xl border border-gray-100 bg-white p-4 sm:p-5 shadow-sm">
                        <h4 class="text-sm font-bold text-gray-800 inline-flex items-center gap-2">
                            <svg class="w-4 h-4 text-indigo-600" viewBox="0 0 24 24" fill="none" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6M7 4h10a2 2 0 012 2v12a2 2 0 01-2 2H7a2 2 0 01-2-2V6a2 2 0 012-2z"></path>
                            </svg>
                            ข้อมูลชุมนุม
                        </h4>
                        <div class="mt-3 space-y-3.5">
                            <div>
                                <label class="block text-sm font-semibold text-gray-700 mb-2">ชื่อชุมนุม <span class="text-red-500">*</span></label>
                                <div class="relative">
                                    <span class="absolute inset-y-0 left-0 pl-3 flex items-center text-gray-400">
                                        <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 7h16M4 12h16M4 17h10"></path>
                                        </svg>
                                    </span>
                                    <input id="setup-club-name" type="text" class="w-full rounded-xl border border-gray-300 bg-white pl-10 pr-3 py-2.5 text-sm focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 outline-none" placeholder="เช่น ชุมนุมคอมพิวเตอร์">
                                </div>
                            </div>
                            <div>
                                <label class="block text-sm font-semibold text-gray-700 mb-2">รายละเอียดชุมนุม</label>
                                <div class="relative">
                                    <span class="absolute left-3 top-3 text-gray-400">
                                        <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 10h8m-8 4h5M7 4h10a2 2 0 012 2v12a2 2 0 01-2 2H7a2 2 0 01-2-2V6a2 2 0 012-2z"></path>
                                        </svg>
                                    </span>
                                    <textarea id="setup-club-description" rows="4" class="w-full rounded-xl border border-gray-300 bg-white pl-10 pr-3 py-2.5 text-sm focus:ring-2 focus:ring-indigo-500 focus:border-indigo-500 outline-none resize-y" placeholder="บอกรายละเอียดกิจกรรมชุมนุม"></textarea>
                                </div>
                            </div>
                        </div>
                    </section>

                    <section class="rounded-2xl border border-gray-100 bg-white p-4 sm:p-5 shadow-sm">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <h4 class="text-sm font-bold text-gray-800 inline-flex items-center gap-2">
                                <svg class="w-4 h-4 text-orange-500" viewBox="0 0 24 24" fill="none" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v8m-4-4h8"></path>
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16v12H4z"></path>
                                </svg>
                                ระดับชั้นที่รับ
                            </h4>
                            <span class="text-xs font-semibold px-2.5 py-1 rounded-full border border-orange-200 bg-orange-50 text-orange-700">
                                เลือกแล้ว 1 รูปแบบ
                            </span>
                        </div>
                        <p class="mt-1 text-xs text-gray-500">เลือกรูปแบบระดับชั้นที่รับได้ 1 แบบจาก 3 ตัวเลือก</p>
                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5 mt-3">
                            ${LEVEL_PRESET_OPTIONS.map((preset) => `
                                <label data-level-preset="${preset.value}" class="group relative flex items-center justify-between gap-2.5 px-3 py-2.5 rounded-xl border text-sm transition cursor-pointer ${setupContext.levelPreset === preset.value ? 'border-orange-300 bg-orange-50 text-orange-700 shadow-sm' : 'border-gray-200 bg-gray-50/70 text-gray-700 hover:border-orange-300 hover:bg-orange-50/60'}">
                                    <span class="font-semibold inline-flex items-start gap-2">
                                        <span class="setup-level-preset-icon inline-flex h-6 w-6 items-center justify-center rounded-lg ${setupContext.levelPreset === preset.value ? 'bg-orange-100 text-orange-600' : 'bg-white text-gray-400 border border-gray-200'}">
                                            <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 12l4 4L19 6"></path>
                                            </svg>
                                        </span>
                                        <span class="inline-grid gap-0.5">
                                            <span>${preset.title}</span>
                                            <span class="text-[11px] font-medium text-gray-500">${preset.desc}</span>
                                        </span>
                                    </span>
                                    <input type="radio" name="setup-level-preset" class="h-4 w-4 text-orange-600 border-gray-300 focus:ring-orange-500" ${setupContext.levelPreset === preset.value ? 'checked' : ''} onchange="setSetupLevelPreset('${preset.value}')">
                                </label>
                            `).join('')}
                        </div>
                    </section>
                </div>

                <div class="space-y-4">
                    <section class="rounded-2xl border border-indigo-100 bg-indigo-50/40 p-4 sm:p-5 shadow-sm">
                        <div class="flex flex-wrap items-center justify-between gap-2 mb-2">
                            <label class="block text-sm font-bold text-gray-800 inline-flex items-center gap-2">
                                <svg class="w-4 h-4 text-indigo-600" viewBox="0 0 24 24" fill="none" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"></path>
                                    <circle cx="8.5" cy="7" r="3"></circle>
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 8v6M23 11h-6"></path>
                                </svg>
                                ครูที่ปรึกษาร่วม (ไม่บังคับ)
                            </label>
                            <span class="text-xs text-indigo-700 bg-white px-2.5 py-1 rounded-full border border-indigo-200">จำนวนรับ = ${SEATS_PER_TEACHER} x จำนวนครู</span>
                        </div>
                        <div id="setup-teacher-picker" class="relative space-y-2.5">
                            <p class="text-[11px] font-semibold text-indigo-700 inline-flex items-center gap-1.5">
                                <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 6L9 17l-5-5"></path>
                                </svg>
                                รายการครูที่เลือกแล้ว
                            </p>
                            <div id="setup-selected-teachers" class="min-h-[50px] rounded-xl border border-dashed border-indigo-200 bg-indigo-50/40 px-3 py-2 flex flex-wrap items-center gap-2"></div>
                            <p class="text-[11px] font-semibold text-indigo-700 inline-flex items-center gap-1.5">
                                <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor">
                                    <circle cx="11" cy="11" r="7"></circle>
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-4.3-4.3"></path>
                                </svg>
                                เลือกจากหน้าต่างป๊อปอัป
                            </p>
                            <button type="button" onclick="openSetupTeacherPickerModal()" class="w-full inline-flex items-center justify-between gap-2 rounded-xl border-2 border-indigo-200 bg-white px-3 py-2.5 text-sm font-medium text-indigo-700 shadow-sm hover:bg-indigo-50 hover:border-indigo-300 transition">
                                <span class="inline-flex items-center gap-2">
                                    <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"></path>
                                        <circle cx="8.5" cy="7" r="3"></circle>
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 8v6M23 11h-6"></path>
                                    </svg>
                                    เปิดรายการครูที่ปรึกษา
                                </span>
                                <span class="inline-flex items-center gap-1 text-xs text-indigo-500">
                                    เลือก
                                    <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"></path>
                                    </svg>
                                </span>
                            </button>
                        </div>
                    </section>

                    <section class="rounded-2xl border border-emerald-100 bg-emerald-50/40 p-4 sm:p-5 shadow-sm">
                        <div class="flex flex-wrap items-center justify-between gap-2 mb-2">
                            <label class="block text-sm font-bold text-gray-800 inline-flex items-center gap-2">
                                <svg class="w-4 h-4 text-emerald-600" viewBox="0 0 24 24" fill="none" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 21s7-4.35 7-11a7 7 0 10-14 0c0 6.65 7 11 7 11z"></path>
                                    <circle cx="12" cy="10" r="2.5"></circle>
                                </svg>
                                สถานที่เรียน (เลือกได้หลายห้อง)
                            </label>
                            <span class="text-xs text-emerald-700 bg-white px-2.5 py-1 rounded-full border border-emerald-200">ห้องว่าง ${availablePlaceCount}</span>
                        </div>
                        <div id="setup-place-picker" class="relative space-y-2.5">
                            <p class="text-[11px] font-semibold text-emerald-700 inline-flex items-center gap-1.5">
                                <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 6L9 17l-5-5"></path>
                                </svg>
                                รายการห้องที่เลือกแล้ว
                            </p>
                            <div id="setup-selected-places" class="min-h-[50px] rounded-xl border border-dashed border-emerald-200 bg-emerald-50/40 px-3 py-2 flex flex-wrap items-center gap-2"></div>
                            <p class="text-[11px] font-semibold text-emerald-700 inline-flex items-center gap-1.5">
                                <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor">
                                    <circle cx="11" cy="11" r="7"></circle>
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-4.3-4.3"></path>
                                </svg>
                                เลือกจากหน้าต่างป๊อปอัป
                            </p>
                            <button type="button" onclick="openSetupPlacePickerModal()" class="w-full inline-flex items-center justify-between gap-2 rounded-xl border-2 border-emerald-200 bg-white px-3 py-2.5 text-sm font-medium text-emerald-700 shadow-sm hover:bg-emerald-50 hover:border-emerald-300 transition">
                                <span class="inline-flex items-center gap-2">
                                    <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 21s7-4.35 7-11a7 7 0 10-14 0c0 6.65 7 11 7 11z"></path>
                                        <circle cx="12" cy="10" r="2.5"></circle>
                                    </svg>
                                    เปิดรายการห้องเรียน
                                </span>
                                <span class="inline-flex items-center gap-1 text-xs text-emerald-500">
                                    เลือก
                                    <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"></path>
                                    </svg>
                                </span>
                            </button>
                        </div>
                        <p class="mt-2 text-xs text-emerald-700">เลือกได้สูงสุดตามจำนวนครู และไม่เกิน 3 ห้อง</p>
                    </section>
                </div>
            </div>

            <div id="setup-capacity-hint" class="rounded-2xl border border-indigo-100 bg-indigo-50/70 px-3.5 py-3.5 sm:px-4 sm:py-4"></div>

            <div class="flex flex-col gap-2.5 sm:flex-row sm:items-center sm:justify-between">
                <p class="text-xs text-gray-500">ข้อมูลห้องและครูจะอัปเดตแบบเรียลไทม์ เพื่อป้องกันการเลือกซ้ำซ้อน</p>
                <button type="button" onclick="submitClubSetup()" class="w-full sm:w-auto inline-flex items-center justify-center gap-2 px-5 py-3 rounded-xl bg-indigo-600 text-white hover:bg-indigo-700 text-sm font-semibold shadow-sm transition">
                    <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 5v14m7-7H5"></path>
                    </svg>
                    สร้างชุมนุม
                </button>
            </div>
        </div>
    `;

    renderSetupSelectedTeachers();
    renderSetupTeacherOptions();
    renderSetupSelectedPlaces();
    renderSetupPlaceOptions();
    renderSetupCapacityHint();
    renderSetupPickerModalHeader();
    renderSetupPickerSelectedPreview();
}
window.toggleSetupTeacher = (teacherId, checked) => {
    if (checked) window.addSetupTeacher(teacherId);
    else window.removeSetupTeacher(teacherId);
};

window.setSetupLevelPreset = (preset) => {
    if (!setupContext) return;
    const nextPreset = String(preset || '').trim().toLowerCase();
    const allowed = new Set(['m123', 'm456', 'all']);
    setupContext.levelPreset = allowed.has(nextPreset) ? nextPreset : 'all';

    document.querySelectorAll('label[data-level-preset]').forEach((labelEl) => {
        const isActive = String(labelEl.dataset.levelPreset || '') === setupContext.levelPreset;
        labelEl.classList.toggle('border-orange-300', isActive);
        labelEl.classList.toggle('bg-orange-50', isActive);
        labelEl.classList.toggle('text-orange-700', isActive);
        labelEl.classList.toggle('shadow-sm', isActive);
        labelEl.classList.toggle('border-gray-200', !isActive);
        labelEl.classList.toggle('bg-gray-50/70', !isActive);
        labelEl.classList.toggle('text-gray-700', !isActive);

        const iconEl = labelEl.querySelector('.setup-level-preset-icon');
        if (!iconEl) return;
        iconEl.classList.toggle('bg-orange-100', isActive);
        iconEl.classList.toggle('text-orange-600', isActive);
        iconEl.classList.toggle('bg-white', !isActive);
        iconEl.classList.toggle('text-gray-400', !isActive);
        iconEl.classList.toggle('border', !isActive);
        iconEl.classList.toggle('border-gray-200', !isActive);
    });
};

async function loadClubSetupContext() {
    const root = document.getElementById('club-setup-root');
    if (!root) return;

    root.innerHTML = '<div class="text-sm text-gray-500">กำลังโหลดข้อมูล...</div>';
    const res = await apiFetch('api/teacher/club_setup.php');
    if (!res.success) {
        root.innerHTML = `<div class="text-sm text-red-600">โหลดข้อมูลไม่สำเร็จ: ${esc(res.message || 'Unknown error')}</div>`;
        return;
    }

    if (toNumber(res.teacher?.club_id) > 0) {
        window.location.reload();
        return;
    }

    setupContext = {
        ...res,
        selectedTeacherIds: new Set(),
        levelPreset: parseLevelPresetFromRequired(res.club?.level_required || 'all'),
        selectedPlaceIds: new Set(),
    };
    renderClubSetupForm();
}

window.submitClubSetup = async () => {
    if (!setupContext) return;

    const name = document.getElementById('setup-club-name')?.value?.trim() || '';
    const description = document.getElementById('setup-club-description')?.value?.trim() || '';
    const placeIds = getSetupSelectedPlaceIdsArray();
    const levelRequired = levelPresetToRequired(setupContext.levelPreset || 'all');
    const coTeacherIds = Array.from(setupContext.selectedTeacherIds || []);

    if (!name) {
        Swal.fire('Error', 'กรุณาระบุชื่อชุมนุม', 'error');
        return;
    }

    if (placeIds.length <= 0) {
        Swal.fire('Error', 'กรุณาเลือกห้องเรียนอย่างน้อย 1 ห้อง', 'error');
        return;
    }

    const teacherCount = 1 + coTeacherIds.length;
    const maxPlaceLimit = Math.max(1, Math.min(3, teacherCount));
    if (placeIds.length > maxPlaceLimit) {
        Swal.fire('Error', `จำนวนห้องเรียนเกินสิทธิ์ตามจำนวนครู (สูงสุด ${maxPlaceLimit} ห้อง)`, 'error');
        return;
    }

    const res = await apiFetch('api/teacher/club_setup.php', {
        method: 'POST',
        body: JSON.stringify({
            action: 'create',
            name,
            description,
            level_required: levelRequired,
            place_ids: placeIds,
            co_teacher_ids: coTeacherIds,
        }),
    });

    if (!res.success) {
        Swal.fire('Error', res.message || 'สร้างชุมนุมไม่สำเร็จ', 'error');
        return;
    }

    await Swal.fire('สำเร็จ', res.message || 'สร้างชุมนุมเรียบร้อย', 'success');
    window.location.reload();
};

function applySetupRealtimeContext(nextContext) {
    if (!setupContext || !nextContext) return;

    setupContext.places = Array.isArray(nextContext.places) ? nextContext.places : [];
    setupContext.available_teachers = Array.isArray(nextContext.available_teachers) ? nextContext.available_teachers : [];

    const availableTeacherIds = new Set(setupContext.available_teachers.map((t) => toNumber(t.id)).filter((id) => id > 0));
    if (setupContext.selectedTeacherIds && setupContext.selectedTeacherIds instanceof Set) {
        const nextSelectedTeachers = Array.from(setupContext.selectedTeacherIds).filter((id) => availableTeacherIds.has(toNumber(id)));
        setupContext.selectedTeacherIds = new Set(nextSelectedTeachers);
    }

    const placeById = new Map(setupContext.places.map((p) => [toNumber(p.id), p]));
    if (setupContext.selectedPlaceIds && setupContext.selectedPlaceIds instanceof Set) {
        const nextSelectedPlaces = Array.from(setupContext.selectedPlaceIds).filter((id) => {
            const place = placeById.get(toNumber(id));
            return Boolean(place) && toNumber(place.is_available) === 1;
        });
        setupContext.selectedPlaceIds = new Set(nextSelectedPlaces);
    }

    renderSetupSelectedTeachers();
    renderSetupTeacherOptions();
    renderSetupSelectedPlaces();
    renderSetupPlaceOptions();
    renderSetupCapacityHint();
}

function enqueueSetupRealtimeRefresh() {
    if (setupRealtimeRefreshPromise) {
        return setupRealtimeRefreshPromise;
    }

    setupRealtimeRefreshPromise = (async () => {
        const res = await apiFetch('api/teacher/club_setup.php');
        if (!res || !res.success) return;

        if (toNumber(res.teacher?.club_id) > 0) {
            window.location.reload();
            return;
        }

        applySetupRealtimeContext(res);
    })()
        .catch((err) => {
            console.warn('Setup realtime refresh failed:', err);
        })
        .finally(() => {
            setupRealtimeRefreshPromise = null;
        });

    return setupRealtimeRefreshPromise;
}

function stopSetupRealtimeSync() {
    if (setupRealtimeClient && typeof setupRealtimeClient.stop === 'function') {
        setupRealtimeClient.stop();
    }
    setupRealtimeClient = null;

    if (setupFallbackTimer) {
        clearTimeout(setupFallbackTimer);
        setupFallbackTimer = null;
    }
}

function startSetupRealtimeSync() {
    stopSetupRealtimeSync();
    const realtimeConfig = getTeacherRealtimeConfig();
    const minMs = Number(realtimeConfig.fallbackMinMs || 3000);
    const maxMs = Number(realtimeConfig.fallbackMaxMs || 5000);
    const nextDelay = () => minMs + Math.floor(Math.random() * Math.max(1, (maxMs - minMs + 1)));

    if (typeof createRealtimeSocket === 'function') {
        setupRealtimeClient = createRealtimeSocket(realtimeConfig, {
            name: 'teacher-setup',
            onFallbackPoll: async () => {
                if (document.hidden) return;
                await enqueueSetupRealtimeRefresh();
            },
            onMessage: async (payload) => {
                if (!payload || typeof payload !== 'object') return;
                const eventType = String(payload.type || '').toLowerCase();
                if (eventType === 'pong') return;
                if (eventType === 'booking_update' && !document.hidden) {
                    await enqueueSetupRealtimeRefresh();
                }
            },
            onError: (err) => {
                console.warn('Teacher setup realtime socket error:', err);
            }
        });
        setupRealtimeClient.start();
        return;
    }

    const loop = async () => {
        if (document.hidden) {
            setupFallbackTimer = setTimeout(loop, nextDelay());
            return;
        }
        await enqueueSetupRealtimeRefresh();
        setupFallbackTimer = setTimeout(loop, nextDelay());
    };
    setupFallbackTimer = setTimeout(loop, nextDelay());
}

async function loadAdvisorModalData() {
    const res = await apiFetch('api/teacher/club_setup.php');
    if (!res.success) {
        Swal.fire('Error', res.message || 'โหลดข้อมูลไม่สำเร็จ', 'error');
        return null;
    }
    return res;
}

function getAdvisorTeacherById(teacherId) {
    return advisorAvailableTeachers.find((t) => toNumber(t.id) === toNumber(teacherId)) || null;
}

function bindAdvisorDropdownOutsideClose() {
    if (advisorDropdownBound) return;
    advisorDropdownBound = true;
}

function renderAdvisorSelectionHint() {
    const hintEl = document.getElementById('advisor-selection-hint');
    const count = advisorSelection.size;
    if (hintEl) {
        hintEl.textContent = count > 0 ? `เลือกแล้ว ${count} คน` : 'ยังไม่ได้เลือก';
    }

    const clearBtn = document.getElementById('advisor-clear-selection-btn');
    if (clearBtn) {
        clearBtn.disabled = count === 0 || !REGISTRATION_OPEN;
    }
}

function applyAdvisorManageState() {
    const searchEl = document.getElementById('advisor-search');
    const saveEl = document.getElementById('advisor-save-btn');
    const clearSelectionEl = document.getElementById('advisor-clear-selection-btn');
    const noteEl = document.getElementById('advisor-manage-note');
    const isClosed = !REGISTRATION_OPEN;

    if (searchEl) {
        searchEl.disabled = isClosed;
    }

    if (saveEl) {
        saveEl.disabled = isClosed;
        saveEl.classList.toggle('opacity-60', isClosed);
        saveEl.classList.toggle('cursor-not-allowed', isClosed);
    }

    if (clearSelectionEl) {
        clearSelectionEl.disabled = isClosed || advisorSelection.size === 0;
    }

    if (noteEl) {
        if (isClosed) {
            noteEl.className = 'text-xs text-red-600 font-semibold';
            noteEl.textContent = 'ขณะนี้ระบบปิดลงทะเบียน ไม่สามารถเพิ่มหรือลบครูที่ปรึกษาได้';
        } else {
            noteEl.className = 'text-xs text-indigo-700 font-semibold';
            noteEl.textContent = 'สามารถเพิ่มหรือลบครูที่ปรึกษาได้ในช่วงเปิดระบบลงทะเบียน';
        }
    }
}

function renderAdvisorSelectedTeachers() {
    const root = document.getElementById('advisor-selected-list');
    if (!root) return;

    const selectedIds = Array.from(advisorSelection || []);
    if (selectedIds.length === 0) {
        root.innerHTML = '<span class="text-sm text-gray-500">ยังไม่ได้เลือกครูที่จะเพิ่ม</span>';
        applyAdvisorManageState();
        return;
    }

    root.innerHTML = selectedIds
        .map((teacherId) => getAdvisorTeacherById(teacherId))
        .filter(Boolean)
        .map((teacher) => `
            <div class="w-full sm:w-auto inline-flex items-center justify-between gap-2 px-2.5 py-1.5 rounded-lg border border-indigo-200 bg-indigo-50 text-indigo-700 text-xs font-medium">
                <span class="truncate max-w-[220px]">${esc(teacher.name || '')}</span>
                <span class="text-[10px] text-indigo-500">${esc(teacher.tc_id || '')}</span>
                <button type="button" class="text-indigo-500 hover:text-rose-600 font-bold" onclick="removeAdvisorCandidate(${toNumber(teacher.id)})" aria-label="Remove advisor">&times;</button>
            </div>
        `)
        .join('');
    applyAdvisorManageState();
}

function renderAdvisorOptions() {
    const listEl = document.getElementById('advisor-results');
    const inputEl = document.getElementById('advisor-search');
    const countEl = document.getElementById('advisor-results-count');
    if (!listEl || !inputEl) return;

    if (!REGISTRATION_OPEN) {
        if (countEl) countEl.textContent = 'พบ 0 คน';
        listEl.innerHTML = '<div class="px-3 py-3 text-sm text-red-600">ระบบปิดลงทะเบียนอยู่ ไม่สามารถเพิ่มครูที่ปรึกษาได้</div>';
        return;
    }

    const query = (inputEl.value || '').trim().toLowerCase();
    const items = (advisorAvailableTeachers || [])
        .filter((t) => !advisorSelection.has(toNumber(t.id)))
        .filter((t) => {
            if (!query) return true;
            const text = `${(t.name || '').toLowerCase()} ${(t.tc_id || '').toLowerCase()}`;
            return text.includes(query);
        })
        .slice(0, 80);

    if (countEl) {
        countEl.textContent = `พบ ${items.length} คน`;
    }

    if (items.length === 0) {
        listEl.innerHTML = advisorAvailableTeachers.length === 0
            ? '<div class="px-3 py-3 text-sm text-gray-500">ไม่มีครูว่างสำหรับเพิ่มในขณะนี้</div>'
            : '<div class="px-3 py-3 text-sm text-gray-500">ไม่พบครูที่ค้นหา</div>';
        return;
    }

    listEl.innerHTML = items.map((t) => `
        <button type="button" data-advisor-id="${toNumber(t.id)}" class="w-full text-left px-3 py-2.5 hover:bg-indigo-50 transition border-b border-gray-100 last:border-b-0 flex items-center justify-between gap-2" onclick="addAdvisorCandidate(${toNumber(t.id)})">
            <span>
                <p class="text-sm font-medium text-gray-800">${esc(t.name || '')}</p>
                <p class="text-xs text-gray-500">${esc(t.tc_id || '')}</p>
            </span>
            <span class="shrink-0 inline-flex items-center px-2 py-1 rounded-md bg-indigo-100 text-indigo-700 text-[11px] font-semibold">เลือก</span>
        </button>
    `).join('');
}

function populateAdvisorManager(data) {
    advisorSelection = new Set();

    const currentEl = document.getElementById('advisor-current-list');
    const current = Array.isArray(data?.advisor_teachers) ? data.advisor_teachers : [];
    const available = Array.isArray(data?.available_teachers) ? data.available_teachers : [];
    advisorAvailableTeachers = available;

    const currentCountEl = document.getElementById('advisor-current-count');
    if (currentCountEl) {
        currentCountEl.textContent = `${current.length} คน`;
    }

    if (currentEl) {
        currentEl.innerHTML = current.length === 0
            ? '<div class="text-gray-500 text-sm rounded-lg border border-dashed border-gray-200 p-3 text-center">ยังไม่มีครูที่ปรึกษา</div>'
            : current.map((t) => `
                <div class="rounded-lg border ${toNumber(t.id) === TEACHER_ID ? 'border-indigo-200 bg-indigo-50/70' : 'border-gray-200 bg-white'} p-2.5 flex items-center justify-between gap-3">
                    <div class="min-w-0">
                        <p class="text-sm font-semibold text-gray-800 truncate">${esc(t.name || '')}</p>
                        <p class="text-xs text-gray-500">รหัสครู ${esc(t.tc_id || '-')}</p>
                    </div>
                    <div class="shrink-0 flex items-center gap-2">
                        ${toNumber(t.id) === CREATOR_TEACHER_ID
                            ? '<span class="text-[10px] px-2 py-1 rounded-md bg-indigo-100 text-indigo-700 font-semibold">ผู้สร้าง</span>'
                            : (toNumber(t.id) === TEACHER_ID
                                ? '<span class="text-[10px] px-2 py-1 rounded-md bg-slate-100 text-slate-700 font-semibold">คุณ</span>'
                                : '')
                        }
                        ${toNumber(t.id) === TEACHER_ID
                            ? ''
                            : (REGISTRATION_OPEN
                                ? `<button type="button" class="px-2.5 py-1.5 rounded-md border border-rose-200 bg-rose-50 text-rose-700 text-xs font-semibold hover:bg-rose-100" data-id="${toNumber(t.id)}" data-name="${esc(t.name || '')}" onclick="promptRemoveAdvisor(this.dataset.id, this.dataset.name)">ลบออก</button>`
                                : '<span class="text-[10px] px-2 py-1 rounded-md bg-gray-100 text-gray-500 font-semibold">แก้ไขไม่ได้</span>')
                        }
                    </div>
                </div>
            `).join('');
    }

    const inputEl = document.getElementById('advisor-search');
    if (inputEl) inputEl.value = '';
    applyAdvisorManageState();
    renderAdvisorSelectedTeachers();
    renderAdvisorOptions();
    renderAdvisorSelectionHint();
    bindAdvisorDropdownOutsideClose();
}

window.openAdvisorDropdown = () => {
    const listEl = document.getElementById('advisor-results');
    if (!listEl) return;
    renderAdvisorOptions();
    listEl.classList.remove('hidden');
};

window.toggleAdvisorDropdown = () => {
    const inputEl = document.getElementById('advisor-search');
    if (inputEl) inputEl.focus();
    window.openAdvisorDropdown();
};

window.onAdvisorSearchInput = () => {
    renderAdvisorOptions();
    document.getElementById('advisor-results')?.classList.remove('hidden');
};

window.addAdvisorCandidate = (teacherId) => {
    if (!REGISTRATION_OPEN) {
        Swal.fire('Error', 'ระบบปิดลงทะเบียนอยู่ ไม่สามารถเพิ่มครูที่ปรึกษาได้', 'error');
        return;
    }

    const id = toNumber(teacherId);
    if (id <= 0) return;
    advisorSelection.add(id);

    renderAdvisorSelectedTeachers();
    renderAdvisorOptions();
    renderAdvisorSelectionHint();
};

window.removeAdvisorCandidate = (teacherId) => {
    advisorSelection.delete(toNumber(teacherId));
    renderAdvisorSelectedTeachers();
    renderAdvisorOptions();
    renderAdvisorSelectionHint();
};

window.clearAdvisorCandidates = () => {
    advisorSelection = new Set();
    renderAdvisorSelectedTeachers();
    renderAdvisorOptions();
    renderAdvisorSelectionHint();
};

window.promptRemoveAdvisor = async (teacherId, teacherName = '') => {
    const id = toNumber(teacherId);
    if (id <= 0 || id === TEACHER_ID) return;

    if (!REGISTRATION_OPEN) {
        Swal.fire('Error', 'ระบบปิดลงทะเบียนอยู่ ไม่สามารถลบครูที่ปรึกษาได้', 'error');
        return;
    }

    const name = String(teacherName || '').trim() || 'ครูที่เลือก';
    const confirm = await Swal.fire({
        icon: 'warning',
        title: 'ยืนยันการลบครูที่ปรึกษา',
        text: `ต้องการลบ ${name} ออกจากชุมนุมใช่หรือไม่`,
        showCancelButton: true,
        confirmButtonText: 'ลบออก',
        cancelButtonText: 'ยกเลิก',
        confirmButtonColor: '#dc2626',
    });
    if (!confirm.isConfirmed) return;

    const res = await apiFetch('api/teacher/club_setup.php', {
        method: 'POST',
        body: JSON.stringify({
            action: 'remove_advisors',
            teacher_ids: [id],
        }),
    });

    if (!res.success) {
        Swal.fire('Error', res.message || 'ลบครูที่ปรึกษาไม่สำเร็จ', 'error');
        return;
    }

    await Swal.fire('สำเร็จ', res.message || 'ลบครูที่ปรึกษาเรียบร้อย', 'success');
    window.location.reload();
};

window.openClubNameModal = async () => {
    if (!CAN_MANAGE_CLUB) return;
    const modal = document.getElementById('club-name-modal');
    const input = document.getElementById('club-name-edit-input');
    const titleEl = document.getElementById('club-context-title');
    if (!modal || !input) return;

    try {
        const contextRes = await apiFetch('api/teacher/club_setup.php');
        if (!contextRes.success || !contextRes.club) {
            throw new Error(contextRes.message || 'โหลดข้อมูลชุมนุมไม่สำเร็จ');
        }

        const club = contextRes.club || {};
        const selectedPlaceIds = Array.isArray(club.place_ids)
            ? club.place_ids.map((id) => toNumber(id)).filter((id) => id > 0)
            : [];

        setupContext = {
            ...contextRes,
            selectedTeacherIds: new Set(),
            selectedPlaceIds: new Set(selectedPlaceIds),
            levelPreset: parseLevelPresetFromRequired(club.level_required || 'all'),
        };

        input.value = String(club.name || titleEl?.textContent || CLUB_NAME || '').trim();
        renderSetupSelectedPlaces();
        populateAdvisorManager(contextRes);
        modal.classList.remove('hidden');
        setTimeout(() => {
            input.focus();
            input.select();
        }, 0);
    } catch (error) {
        Swal.fire('เกิดข้อผิดพลาด', error.message || 'โหลดข้อมูลชุมนุมไม่สำเร็จ', 'error');
    }
};

window.closeClubNameModal = () => {
    if (setupPickerModalType === 'place') {
        window.closeSetupPickerModal();
    }
    advisorSelection = new Set();
    advisorAvailableTeachers = [];
    document.getElementById('club-name-modal')?.classList.add('hidden');
};

window.saveClubName = async () => {
    if (!CAN_MANAGE_CLUB) return;

    const input = document.getElementById('club-name-edit-input');
    const titleEl = document.getElementById('club-context-title');
    const summaryNameEl = document.getElementById('teacher-summary-club-name');
    const placeEl = document.getElementById('club-context-place');
    if (!input || !titleEl) return;

    const nextName = String(input.value || '').trim();
    const currentName = String(titleEl.textContent || '').trim();
    const selectedPlaceIds = getSetupSelectedPlaceIdsArray();

    if (!nextName) {
        Swal.fire('Error', 'กรุณาระบุชื่อชุมนุม', 'error');
        input.focus();
        return;
    }
    if (selectedPlaceIds.length === 0) {
        Swal.fire('Error', 'กรุณาเลือกห้องเรียนอย่างน้อย 1 ห้อง', 'error');
        return;
    }
    if (nextName === currentName && selectedPlaceIds.join(',') === (Array.isArray(setupContext?.club?.place_ids) ? setupContext.club.place_ids.map((id) => toNumber(id)).filter((id) => id > 0).join(',') : '')) {
        window.closeClubNameModal();
        return;
    }

    try {
        setButtonLoading('club-name-save-btn', true, 'กำลังบันทึก...');

        if (!setupContext?.club) {
            const contextRes = await apiFetch('api/teacher/club_setup.php');
            if (!contextRes.success || !contextRes.club) {
                throw new Error(contextRes.message || 'โหลดข้อมูลชุมนุมไม่สำเร็จ');
            }
            setupContext = {
                ...contextRes,
                selectedTeacherIds: new Set(),
                selectedPlaceIds: new Set(Array.isArray(contextRes.club.place_ids) ? contextRes.club.place_ids.map((id) => toNumber(id)).filter((id) => id > 0) : []),
                levelPreset: parseLevelPresetFromRequired(contextRes.club.level_required || 'all'),
            };
        }

        const club = setupContext.club || {};
        const updateRes = await apiFetch('api/teacher/club_setup.php', {
            method: 'POST',
            body: JSON.stringify({
                action: 'update_club',
                name: nextName,
                description: String(club.description || ''),
                level_required: club.level_required || 'all',
                place_ids: selectedPlaceIds,
            }),
        });

        if (!updateRes.success) {
            throw new Error(updateRes.message || 'บันทึกข้อมูลชุมนุมไม่สำเร็จ');
        }

        titleEl.textContent = nextName;
        if (summaryNameEl) summaryNameEl.textContent = nextName;
        if (placeEl) placeEl.textContent = getSetupSelectedPlaceDisplay();
        if (window.TEACHER_DASHBOARD && typeof window.TEACHER_DASHBOARD === 'object') {
            window.TEACHER_DASHBOARD.clubName = nextName;
        }
        if (setupContext?.club) {
            setupContext.club.name = nextName;
            setupContext.club.place_ids = selectedPlaceIds;
            setupContext.club.place = getSetupSelectedPlaceDisplay();
        }

        window.closeClubNameModal();
        showToast('success', updateRes.message || 'บันทึกข้อมูลชุมนุมเรียบร้อย');
    } catch (error) {
        Swal.fire('เกิดข้อผิดพลาด', error.message || 'บันทึกข้อมูลชุมนุมไม่สำเร็จ', 'error');
    } finally {
        setButtonLoading('club-name-save-btn', false);
    }
};

window.openAdvisorModal = async () => {
    await window.openClubNameModal();
    const panel = document.getElementById('club-advisor-manage-panel');
    if (panel) {
        panel.scrollIntoView({ block: 'start', behavior: 'smooth' });
    }
    window.openAdvisorDropdown();
};

window.closeAdvisorModal = () => {
    window.closeClubNameModal();
};

window.toggleAdvisorCandidate = (teacherId, checked) => {
    if (checked) window.addAdvisorCandidate(teacherId);
    else window.removeAdvisorCandidate(teacherId);
};

window.addSelectedAdvisors = async () => {
    if (!REGISTRATION_OPEN) {
        Swal.fire('Error', 'ระบบปิดลงทะเบียนอยู่ ไม่สามารถเพิ่มครูที่ปรึกษาได้', 'error');
        return;
    }

    const ids = Array.from(advisorSelection);
    if (ids.length === 0) {
        Swal.fire('Error', 'กรุณาเลือกครูที่จะเพิ่ม', 'error');
        return;
    }

    const res = await apiFetch('api/teacher/club_setup.php', {
        method: 'POST',
        body: JSON.stringify({
            action: 'add_advisors',
            teacher_ids: ids,
        }),
    });

    if (!res.success) {
        Swal.fire('Error', res.message || 'เพิ่มครูที่ปรึกษาไม่สำเร็จ', 'error');
        return;
    }

    await Swal.fire('สำเร็จ', res.message || 'เพิ่มครูที่ปรึกษาเรียบร้อย', 'success');
    window.location.reload();
};

window.setAttendanceStatus = (btn) => {
    const sid = btn.dataset.sid || '';
    const status = normalizeAttendanceStatus(btn.dataset.status, 'present');
    if (!sid) return;
    currentAttendance[sid] = status;
    repaintAttendanceButtonsForStudent(sid);
    updateAttendanceSummary();
};

window.markAllPresent = () => {
    if (!Array.isArray(currentStudents) || currentStudents.length === 0) return;
    currentStudents.forEach((student) => {
        const sid = String(student.student_id || '');
        if (sid) currentAttendance[sid] = 'present';
    });
    currentStudents.forEach((student) => repaintAttendanceButtonsForStudent(student.student_id));
    updateAttendanceSummary();
};

window.logout = async () => {
    await apiFetch('api/logout.php', { method: 'POST' });
    window.location.href = 'index.php';
};

window.toggleTeacherSidebar = () => {
    document.getElementById('teacher-sidebar')?.classList.toggle('open');
    document.getElementById('sidebar-overlay')?.classList.toggle('hidden');
};

function applySidebarCollapse(collapsed) {
    if (window.innerWidth < 1024) return;
    document.body.classList.toggle('sidebar-collapsed', Boolean(collapsed));
    const toggleBtn = document.getElementById('sidebar-collapse-toggle');
    if (toggleBtn) {
        toggleBtn.setAttribute('aria-expanded', String(!collapsed));
        toggleBtn.innerHTML = collapsed
            ? '<svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"></path></svg>'
            : '<svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"></path></svg>';
    }
}

window.toggleTeacherSidebarCollapse = () => {
    if (window.innerWidth < 1024) return;
    const nextCollapsed = !document.body.classList.contains('sidebar-collapsed');
    applySidebarCollapse(nextCollapsed);
    try {
        localStorage.setItem(SIDEBAR_COLLAPSE_KEY, nextCollapsed ? '1' : '0');
    } catch (error) {
        console.warn('Unable to persist sidebar state:', error);
    }
};

function initSidebarCollapseState() {
    if (window.innerWidth < 1024) return;
    let collapsed = false;
    try {
        collapsed = localStorage.getItem(SIDEBAR_COLLAPSE_KEY) === '1';
    } catch (error) {
        collapsed = false;
    }
    applySidebarCollapse(collapsed);
}

function closeSidebarOnMobile() {
    if (window.innerWidth < 1024) {
        document.getElementById('teacher-sidebar')?.classList.remove('open');
        document.getElementById('sidebar-overlay')?.classList.add('hidden');
    }
}

function stopMembersRealtimePolling() {
    memberPollingToken += 1;
    if (memberPollingTimer) {
        clearTimeout(memberPollingTimer);
        memberPollingTimer = null;
    }
    if (memberRealtimeClient && typeof memberRealtimeClient.stop === 'function') {
        memberRealtimeClient.stop();
    }
    memberRealtimeClient = null;
    memberRealtimeRefreshPromise = null;
    teacherViewRealtimeRefreshPromise = null;
    teacherViewRealtimeRefreshPending = false;
}

function scheduleMembersRealtimePoll(token, baseDelay = MEMBER_POLL_BASE_MS) {
    const jitter = Math.floor(Math.random() * MEMBER_POLL_JITTER_MS);
    memberPollingTimer = setTimeout(() => {
        if (token !== memberPollingToken) return;
        runMembersRealtimePoll(token);
    }, baseDelay + jitter);
}

function enqueueMembersRealtimeRefresh() {
    if (memberRealtimeRefreshPromise) {
        return memberRealtimeRefreshPromise;
    }

    memberRealtimeRefreshPromise = (async () => {
        if (document.hidden) return;
        if (currentView !== 'members') return;
        await loadMembers({ showLoading: false, useVersionGuard: true });
    })().finally(() => {
        memberRealtimeRefreshPromise = null;
    });

    return memberRealtimeRefreshPromise;
}

function enqueueTeacherViewRealtimeRefresh() {
    teacherViewRealtimeRefreshPending = true;
    if (teacherViewRealtimeRefreshPromise) {
        return teacherViewRealtimeRefreshPromise;
    }

    teacherViewRealtimeRefreshPromise = (async () => {
        while (teacherViewRealtimeRefreshPending) {
            teacherViewRealtimeRefreshPending = false;
            if (document.hidden || currentView === 'members') {
                continue;
            }
            await loadTeacherAttendanceViews(currentView);
        }
    })().finally(() => {
        teacherViewRealtimeRefreshPromise = null;
    });

    return teacherViewRealtimeRefreshPromise;
}

async function runMembersRealtimePoll(token) {
    if (token !== memberPollingToken) return;

    if (document.hidden) {
        scheduleMembersRealtimePoll(token, MEMBER_POLL_BASE_MS);
        return;
    }

    try {
        if (currentView === 'members') {
            await enqueueMembersRealtimeRefresh();
        } else {
            await enqueueTeacherViewRealtimeRefresh();
        }
    } finally {
        if (token === memberPollingToken) {
            scheduleMembersRealtimePoll(token);
        }
    }
}

function startMembersRealtimePolling() {
    stopMembersRealtimePolling();
    if (CLUB_ID <= 0) return;

    const realtimeConfig = getTeacherRealtimeConfig();
    if (typeof createRealtimeSocket === 'function') {
        memberRealtimeClient = createRealtimeSocket(realtimeConfig, {
            name: 'teacher-members',
            onFallbackPoll: async () => {
                if (document.hidden) return;
                if (currentView === 'members') {
                    await enqueueMembersRealtimeRefresh();
                } else {
                    await enqueueTeacherViewRealtimeRefresh();
                }
            },
            onMessage: async (payload) => {
                if (!payload || typeof payload !== 'object') return;
                const eventType = String(payload.type || '').toLowerCase();
                if (eventType === 'pong') return;
                if (eventType === 'booking_update' && !document.hidden) {
                    const changedClubIds = Array.isArray(payload.changed_club_ids)
                        ? payload.changed_club_ids.map((id) => toNumber(id)).filter((id) => id > 0)
                        : [];
                    if (changedClubIds.length > 0 && !changedClubIds.includes(CLUB_ID)) {
                        return;
                    }

                    applyTeacherRealtimeSeatCount(payload);

                    if (currentView === 'members') {
                        const incomingVersion = toNumber(payload.version);
                        if (incomingVersion > 0 && incomingVersion <= memberListVersion) {
                            return;
                        }
                        await enqueueMembersRealtimeRefresh();
                        return;
                    }

                    await enqueueTeacherViewRealtimeRefresh();
                }
            },
            onError: (err) => {
                console.warn('Teacher realtime socket error:', err);
            }
        });
        memberRealtimeClient.start();
        return;
    }

    memberPollingToken += 1;
    const token = memberPollingToken;
    scheduleMembersRealtimePoll(token, MEMBER_POLL_BASE_MS);
}

async function loadTeacherAttendanceViews(viewName = currentView) {
    if (viewName === 'overview') {
        await loadAttendanceOverview();
        return;
    }
    await loadAttendanceAndReport();
}

async function showTeacherView(view) {
    currentView = view;

    document.querySelectorAll('.teacher-view').forEach((el) => el.classList.add('hidden'));
    document.getElementById(`view-${view}`)?.classList.remove('hidden');

    ['members', 'attendance', 'overview', 'report'].forEach((name) => {
        const btn = document.getElementById(`menu-${name}`);
        if (btn) {
            if (name === view) {
                btn.classList.add('active');
                btn.setAttribute('aria-current', 'page');
            } else {
                btn.classList.remove('active');
                btn.removeAttribute('aria-current');
            }
        }
    });

    if (view === 'members') {
        await loadMembers({ showLoading: true, useVersionGuard: true });
    } else {
        await loadTeacherAttendanceViews(view);
    }

    startMembersRealtimePolling();

    closeSidebarOnMobile();
}
window.showTeacherView = showTeacherView;

async function refreshCurrentView() {
    if (currentView === 'members') {
        await loadMembers({ showLoading: true, useVersionGuard: false });
        return;
    }

    await loadTeacherAttendanceViews(currentView);
}
window.refreshCurrentView = refreshCurrentView;

async function loadCsrfToken() {
    const session = await apiFetch('api/session.php');
    if (session.success && session.csrf_token) {
        State.csrfToken = session.csrf_token;
    }
}

async function loadMembers(options = {}) {
    const { showLoading = true, useVersionGuard = true } = options || {};
    const tbody = document.getElementById('member-table-body');
    if (!tbody) return;

    if (showLoading) {
        tbody.innerHTML = buildTableSkeleton(5, 6, 'px-5 py-3');
    }

    const versionQuery = (useVersionGuard && memberListVersion > 0)
        ? `&v=${encodeURIComponent(String(memberListVersion))}`
        : '';
    const res = await apiFetch(`api/teacher/get_members.php?club_id=${CLUB_ID}${versionQuery}`);
    if (!res.success) {
        if (showLoading || currentStudents.length === 0) {
            tbody.innerHTML = `<tr><td colspan="5" class="px-5 py-8 text-center text-red-600">โหลดข้อมูลไม่สำเร็จ: ${esc(res.message || 'Unknown error')}</td></tr>`;
        }
        console.error('loadMembers failed:', res.message || 'Unknown error');
        return;
    }

    if (Number.isFinite(Number(res.version))) {
        memberListVersion = Number(res.version);
    }
    if (res.unchanged) {
        if (showLoading) {
            updateSeatCounters(currentStudents.length);
            renderMemberTableRows(tbody, currentStudents);
        }
        return;
    }

    currentStudents = Array.isArray(res.students) ? res.students : [];
    updateSeatCounters(currentStudents.length);
    renderMemberTableRows(tbody, currentStudents);
}
window.loadMembers = loadMembers;

function renderMemberTableRows(tbody, students) {
    if (!tbody) return;
    const safeStudents = Array.isArray(students) ? students : [];

    if (safeStudents.length === 0) {
        tbody.innerHTML = '<tr><td colspan="5" class="px-5 py-8 text-center text-gray-500">ยังไม่มีสมาชิกในชุมนุม</td></tr>';
        return;
    }

    const removeBtnClass = REGISTRATION_OPEN
        ? 'btn btn-danger btn-sm btn-icon'
        : 'btn btn-sm btn-icon bg-gray-100 text-gray-400 cursor-not-allowed';
    const removeDisabled = REGISTRATION_OPEN ? '' : 'disabled';

    tbody.innerHTML = safeStudents.map((s, idx) => `
        <tr class="hover:bg-gray-50">
            <td class="px-5 py-3 text-sm text-gray-500 member-order-cell">
                <span class="member-order-index">${idx + 1}</span>
                <div class="member-mobile-identity" aria-hidden="true">
                    <span class="member-mobile-avatar">${esc(getStudentAvatarInitial(`${s.prefix || ''}${s.name || ''}`, s.student_id || ''))}</span>
                    <span class="member-mobile-text">
                        <span class="member-mobile-name">${esc(`${s.prefix || ''}${(s.prefix || '') && (s.name || '') ? ' ' : ''}${s.name || (s.student_id || '-')}`)}</span>
                        <span class="member-mobile-meta">${esc(`เลขที่ ${s.number || '-'} • ${s.level || '-'}/${s.room || '-'} • เลขประจำตัว ${s.student_id || '-'}`)}</span>
                    </span>
                </div>
            </td>
            <td class="px-5 py-3 text-sm font-semibold text-gray-800">${esc(s.student_id)}</td>
            <td class="px-5 py-3 text-sm text-gray-700"><span class="text-gray-400 mr-1">${esc(s.prefix || '')}</span>${esc(s.name)}</td>
            <td class="px-5 py-3 text-sm text-gray-500">${esc(s.level)}/${esc(s.room)} เลขที่ ${esc(s.number)}</td>
            <td class="px-5 py-3 text-center">
                <button onclick="kickStudent('${esc(s.student_id)}', '${esc(s.name)}')" class="${removeBtnClass}" ${removeDisabled} title="นำออก" aria-label="นำออก">
                    <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 7h12M9 7v10m6-10v10M10 4h4l1 2H9l1-2z"></path>
                    </svg>
                    <span class="sr-only">นำออก</span>
                </button>
            </td>
        </tr>
    `).join('');
}

async function loadAttendanceAndReport() {
    const tbody = document.getElementById('attendance-tbody');
    if (!tbody) return;

    const date = selectedDate();
    const week = updateDateLabels();
    if (!date || week <= 0) {
        tbody.innerHTML = '<tr><td colspan="9" class="px-4 py-8 text-center text-red-600">กรุณาเลือกวันที่ให้ถูกต้อง</td></tr>';
        return;
    }

    tbody.innerHTML = buildTableSkeleton(9, 8, 'px-4 py-3');

    const [resMembers, resAtt] = await Promise.all([
        apiFetch(`api/teacher/get_members.php?club_id=${CLUB_ID}`),
        apiFetch(`api/teacher/get_attendance.php?club_id=${CLUB_ID}&date=${encodeURIComponent(date)}`),
    ]);

    if (!resMembers.success) {
        tbody.innerHTML = `<tr><td colspan="9" class="px-4 py-8 text-center text-red-600">โหลดข้อมูลไม่สำเร็จ: ${esc(resMembers.message || 'Unknown error')}</td></tr>`;
        return;
    }

    if (Number.isFinite(Number(resMembers.version))) {
        memberListVersion = Number(resMembers.version);
    }
    currentStudents = Array.isArray(resMembers.students) ? resMembers.students : [];
    updateSeatCounters(currentStudents.length);

    if (resAtt && resAtt.success && resAtt.meta && typeof resAtt.meta.date === 'string' && resAtt.meta.date) {
        setDashboardDate(resAtt.meta.date);
        updateDateLabels();
    }

    const loadedAttendance = (resAtt && resAtt.success && resAtt.attendance && typeof resAtt.attendance === 'object')
        ? resAtt.attendance
        : {};

    currentAttendance = {};
    currentStudents.forEach((student) => {
        const sid = String(student.student_id || '');
        if (!sid) return;
        currentAttendance[sid] = normalizeAttendanceStatus(loadedAttendance[sid], 'present');
    });

    currentReport = (resAtt && resAtt.success && resAtt.report) ? resAtt.report : {};

    if (currentStudents.length === 0) {
        tbody.innerHTML = '<tr><td colspan="9" class="px-4 py-8 text-center text-gray-500">ไม่พบสมาชิกในชุมนุม</td></tr>';
    } else {
        tbody.innerHTML = currentStudents.map((s, idx) => {
            const sidRaw = String(s.student_id || '');
            const sidLabel = sidRaw || '-';
            const prefixLabel = String(s.prefix || '').trim();
            const nameLabel = String(s.name || '').trim();
            const fullNameLabel = `${prefixLabel}${prefixLabel !== '' && nameLabel !== '' ? ' ' : ''}${nameLabel}`.trim() || sidLabel;
            const levelLabel = String(s.level || '-');
            const roomLabel = String(s.room || '-');
            const numberLabel = String(s.number || '-');
            const levelRoomLabel = (levelLabel !== '-' && roomLabel !== '-')
                ? `${levelLabel}/${roomLabel}`
                : (levelLabel !== '-' ? levelLabel : (roomLabel !== '-' ? roomLabel : '-'));
            const mobileMetaLabel = `เลขที่ ${numberLabel} • ${levelRoomLabel} • เลขประจำตัว ${sidLabel}`;
            const avatarInitial = getStudentAvatarInitial(fullNameLabel, sidLabel);
            const rowStatus = currentAttendance[sidRaw] || 'present';

            return `
                <tr class="hover:bg-gray-50 transition-colors duration-200"
                    data-sid="${esc(sidRaw)}"
                    data-att-status="${esc(rowStatus)}">
                    <td class="px-4 py-3 text-center text-gray-500 attendance-order-cell">
                        <span class="attendance-order-index">${idx + 1}</span>
                        <div class="attendance-mobile-identity" aria-hidden="true">
                            <span class="attendance-mobile-avatar">${esc(avatarInitial)}</span>
                            <span class="attendance-mobile-text">
                                <span class="attendance-mobile-name">${esc(fullNameLabel)}</span>
                                <span class="attendance-mobile-meta">${esc(mobileMetaLabel)}</span>
                            </span>
                        </div>
                    </td>
                    <td class="px-4 py-3 text-gray-700 whitespace-nowrap">${esc(sidLabel)}</td>
                    <td class="px-4 py-3 text-gray-700 whitespace-nowrap">${esc(prefixLabel || '-')}</td>
                    <td class="px-4 py-3 text-gray-800 whitespace-nowrap">${esc(nameLabel || '-')}</td>
                    <td class="px-4 py-3 text-center text-gray-700 whitespace-nowrap">${esc(levelLabel)}</td>
                    <td class="px-4 py-3 text-center text-gray-700 whitespace-nowrap">${esc(roomLabel)}</td>
                    <td class="px-4 py-3 text-center text-gray-700 whitespace-nowrap">${esc(numberLabel)}</td>
                    <td class="px-4 py-3 text-gray-500 whitespace-nowrap">${esc(formatBookedDateTime(s.booked_at))}</td>
                    <td class="px-4 py-3 text-center">
                        ${renderAttendanceButtons(s.student_id, rowStatus)}
                    </td>
                </tr>
            `;
        }).join('');
    }

    const notesEl = document.getElementById('report-notes');
    if (notesEl) notesEl.value = currentReport.notes || '';

    const preview1 = document.getElementById('preview-img1');
    const preview2 = document.getElementById('preview-img2');
    if (preview1) {
        preview1.onerror = () => {
            preview1.onerror = null;
            preview1.src = NO_IMAGE_SRC;
        };
        preview1.src = resolveImagePath(currentReport.image1_path);
    }
    if (preview2) {
        preview2.onerror = () => {
            preview2.onerror = null;
            preview2.src = NO_IMAGE_SRC;
        };
        preview2.src = resolveImagePath(currentReport.image2_path);
    }

    const input1 = document.getElementById('input-img1');
    const input2 = document.getElementById('input-img2');
    if (input1) input1.value = '';
    if (input2) input2.value = '';
    refreshReportFileNames();
    updateReportSubmissionState();

    updateAttendanceSummary();
}

async function loadAttendanceOverview() {
    const tbody = document.getElementById('overview-tbody');
    const dailyBody = document.getElementById('overview-daily-body');
    if (!tbody || !dailyBody) return;

    const range = normalizeOverviewRange();
    if (!range) return;

    tbody.innerHTML = buildTableSkeleton(7, 6, 'px-3 py-2');
    dailyBody.innerHTML = buildTableSkeleton(2, 5, 'px-3 py-2');

    const res = await apiFetch(`api/teacher/get_attendance_overview.php?club_id=${CLUB_ID}&start_date=${encodeURIComponent(range.startDate)}&end_date=${encodeURIComponent(range.endDate)}`);
    if (!res.success) {
        tbody.innerHTML = `<tr><td colspan="7" class="px-4 py-6 text-center text-red-600">โหลดภาพรวมไม่สำเร็จ: ${esc(res.message || 'Unknown error')}</td></tr>`;
        dailyBody.innerHTML = '<tr><td colspan="2" class="px-4 py-6 text-center text-red-600">ไม่สามารถโหลดข้อมูลรายวันได้</td></tr>';
        return;
    }

    const overall = res.overall || {};
    setOverviewStat('ov-total-records', toNumber(overall.total_records));
    setOverviewStat('ov-present', toNumber(overall.present));
    setOverviewStat('ov-leave', toNumber(overall.leave));
    setOverviewStat('ov-absent', toNumber(overall.absent));
    setOverviewStat('ov-present-rate', formatPercent(overall.present_rate));

    const students = Array.isArray(res.students) ? res.students : [];
    const studentsWithAttendance = students.filter((s) => toNumber(s.total_days) > 0);
    if (studentsWithAttendance.length === 0) {
        tbody.innerHTML = '<tr><td colspan="7" class="px-4 py-6 text-center text-gray-500">ไม่พบข้อมูลการมาเรียนในช่วงวันที่นี้</td></tr>';
    } else {
        tbody.innerHTML = studentsWithAttendance.map((s) => `
            <tr class="hover:bg-gray-50 teacher-overview-student-row" data-mobile-order="${esc(s.number || '-')}">
                <td class="px-3 py-2 text-center text-gray-500">${esc(s.number || '-')}</td>
                <td class="px-3 py-2">
                    <div class="overview-student-cell">
                        <span class="overview-student-avatar">${esc(getStudentAvatarInitial(`${s.prefix || ''}${s.name || ''}`, s.student_id || ''))}</span>
                        <span class="overview-student-text">
                            <span class="overview-student-name">${esc(`${s.prefix || ''}${s.name || ''}`)}</span>
                            <span class="overview-student-id">${esc(s.student_id || '')}</span>
                        </span>
                    </div>
                </td>
                <td class="px-3 py-2 text-center text-green-700 font-semibold">${renderOverviewMetricChip('present', s.present_days)}</td>
                <td class="px-3 py-2 text-center text-yellow-700 font-semibold">${renderOverviewMetricChip('leave', s.leave_days)}</td>
                <td class="px-3 py-2 text-center text-red-700 font-semibold">${renderOverviewMetricChip('absent', s.absent_days)}</td>
                <td class="px-3 py-2 text-center text-gray-700 font-semibold">${renderOverviewMetricChip('total', s.total_days)}</td>
                <td class="px-3 py-2 text-center text-indigo-700 font-semibold">${renderOverviewMetricChip('rate', s.present_rate)}</td>
            </tr>
        `).join('');
    }

    const dailyRows = Array.isArray(res.daily) ? res.daily : [];
    if (dailyRows.length === 0) {
        dailyBody.innerHTML = '<tr><td colspan="2" class="px-4 py-6 text-center text-gray-500">ไม่พบข้อมูลรายวันในช่วงวันที่นี้</td></tr>';
    } else {
        dailyBody.innerHTML = dailyRows.map((row) => `
            <tr class="hover:bg-gray-50">
                <td class="px-3 py-2 text-gray-700">${esc(new Date(`${row.date}T00:00:00`).toLocaleDateString('th-TH'))}</td>
                <td class="px-3 py-2 text-center text-xs font-semibold text-gray-700">
                    <span class="text-green-700">${toNumber(row.present_count)}</span> /
                    <span class="text-yellow-700">${toNumber(row.leave_count)}</span> /
                    <span class="text-red-700">${toNumber(row.absent_count)}</span>
                </td>
            </tr>
        `).join('');
    }
}
window.loadAttendanceOverview = loadAttendanceOverview;

function collectAttendanceData() {
    const payload = {};
    currentStudents.forEach((student) => {
        const sid = String(student.student_id || '');
        if (!sid) return;
        payload[sid] = currentAttendance[sid] || 'present';
    });
    return payload;
}

async function saveData(mode, triggerButtonId = null) {
    const date = selectedDate();
    const week = updateDateLabels();
    if (!date || week <= 0) {
        Swal.fire('Error', 'กรุณาเลือกวันที่ก่อนบันทึก', 'error');
        return;
    }

    const formData = new FormData();
    formData.append('club_id', String(CLUB_ID));
    formData.append('week', String(week));
    formData.append('date', date);
    formData.append('save_mode', mode);
    formData.append('attendance', JSON.stringify(collectAttendanceData()));
    formData.append('notes', document.getElementById('report-notes')?.value || '');

    const file1 = document.getElementById('input-img1')?.files?.[0];
    const file2 = document.getElementById('input-img2')?.files?.[0];
    if (file1) formData.append('image1', file1);
    if (file2) formData.append('image2', file2);

    const headers = {};
    if (State.csrfToken) headers['X-CSRF-TOKEN'] = State.csrfToken;

    try {
        setButtonLoading(triggerButtonId, true, 'กำลังบันทึก...');
        const response = await fetch('api/teacher/save_attendance.php', { method: 'POST', headers, body: formData });
        const raw = await response.text();
        let res = null;
        try {
            res = JSON.parse(raw);
        } catch (err) {
            throw new Error('Server returned invalid JSON response');
        }
        if (!res.success) throw new Error(res.message || 'บันทึกไม่สำเร็จ');

        await loadTeacherAttendanceViews(currentView);

        showToast('success', mode === 'report' ? 'บันทึกรายงานกิจกรรมเรียบร้อย (อัปเดตข้อมูลล่าสุดแล้ว)' : 'บันทึกเวลาเรียนรายวันเรียบร้อย');
    } catch (e) {
        Swal.fire('เกิดข้อผิดพลาด', e.message || 'บันทึกไม่สำเร็จ', 'error');
    } finally {
        setButtonLoading(triggerButtonId, false);
    }
}

window.saveAttendanceOnly = async () => saveData('attendance', 'attendance-save-btn');
window.saveReportData = async () => saveData('report', 'report-save-btn');

window.deleteDailyRecord = async (deleteMode = 'all') => {
    const date = selectedDate();
    const week = updateDateLabels();
    if (!date || week <= 0) {
        Swal.fire('Error', 'กรุณาเลือกวันที่ก่อน', 'error');
        return;
    }

    const mode = (deleteMode === 'attendance' || deleteMode === 'report') ? deleteMode : 'all';
    const modeLabel = mode === 'report'
        ? 'รายงานกิจกรรม'
        : (mode === 'attendance' ? 'เวลาเรียนรายวัน' : 'เวลาเรียนและรายงานกิจกรรม');

    const confirm = await Swal.fire({
        title: 'ยืนยันการลบ?',
        text: `ต้องการลบข้อมูล ${modeLabel} ของวันที่ ${new Date(`${date}T00:00:00`).toLocaleDateString('th-TH')} หรือไม่`,
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'ลบข้อมูล',
        cancelButtonText: 'ยกเลิก',
        confirmButtonColor: '#dc2626',
    });
    if (!confirm.isConfirmed) return;

    const res = await apiFetch('api/teacher/delete_daily_record.php', {
        method: 'POST',
        body: JSON.stringify({
            club_id: CLUB_ID,
            date,
            delete_mode: mode,
        }),
    });

    if (!res.success) {
        Swal.fire('Error', res.message || 'ลบข้อมูลไม่สำเร็จ', 'error');
        return;
    }

    await loadAttendanceAndReport();
    await loadTeacherAttendanceViews(currentView);

    showToast('success', res.message || 'ลบข้อมูลเรียบร้อยแล้ว');
};

window.previewImage = (input, imgId) => {
    if (!input.files || !input.files[0]) return;
    const reader = new FileReader();
    reader.onload = (e) => {
        const img = document.getElementById(imgId);
        if (img) img.src = e.target.result;
    };
    reader.readAsDataURL(input.files[0]);
    if (input.id === 'input-img1') setReportFileName('image1', input.files[0].name || '');
    if (input.id === 'input-img2') setReportFileName('image2', input.files[0].name || '');
};

window.kickStudent = async (studentId, studentName) => {
    if (!canManageMembers('นำสมาชิกออก')) return;

    const confirm = await Swal.fire({
        title: 'ยืนยันการนำออก?',
        text: `ต้องการนำ ${studentName} ออกจากชุมนุมหรือไม่`,
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'นำออก',
        cancelButtonText: 'ยกเลิก',
        confirmButtonColor: '#dc2626',
    });
    if (!confirm.isConfirmed) return;

    const res = await apiFetch('api/teacher/remove_student.php', {
        method: 'POST',
        body: JSON.stringify({ student_id: studentId, club_id: CLUB_ID }),
    });
    if (!res.success) {
        Swal.fire('Error', res.message || 'ดำเนินการไม่สำเร็จ', 'error');
        return;
    }

    await loadMembers();
    if (currentView !== 'members') await loadTeacherAttendanceViews(currentView);
    Swal.fire('สำเร็จ', 'นำสมาชิกออกจากชุมนุมเรียบร้อย', 'success');
};

// Backward compatibility with previous single-input button.
window.addStudentToClub = async () => window.addSelectedStudentsToClub();

window.exportReportPDF = async () => {
    const { jsPDF } = window.jspdf;
    const date = selectedDate();
    if (!date) {
        Swal.fire('Error', 'กรุณาเลือกวันที่ก่อนส่งออก PDF', 'error');
        return;
    }

    setButtonLoading('report-export-btn', true, 'กำลังสร้าง PDF...');
    Swal.fire({
        title: 'กำลังสร้างไฟล์ PDF',
        text: 'ระบบกำลังรวบรวมข้อมูลล่าสุด...',
        allowOutsideClick: false,
        didOpen: () => Swal.showLoading(),
    });

    try {
        const [resMembers, resAtt] = await Promise.all([
            apiFetch(`api/teacher/get_members.php?club_id=${CLUB_ID}`),
            apiFetch(`api/teacher/get_attendance.php?club_id=${CLUB_ID}&date=${encodeURIComponent(date)}`),
        ]);

        if (!resMembers.success) {
            throw new Error(resMembers.message || 'โหลดรายชื่อสมาชิกไม่สำเร็จ');
        }
        if (!resAtt.success) {
            throw new Error(resAtt.message || 'โหลดข้อมูลเวลาเรียนไม่สำเร็จ');
        }

        const students = Array.isArray(resMembers.students) ? resMembers.students : [];
        const report = (resAtt.report && typeof resAtt.report === 'object') ? resAtt.report : {};
        if (!hasSubmittedReport(report)) {
            throw new Error('ยังไม่ได้ส่งรายงานกิจกรรม จึงไม่สามารถส่งออก PDF ได้');
        }

        const reportDate = String(report.activity_date || date || '').trim();
        const evaluationEndDate = /^\d{4}-\d{2}-\d{2}$/.test(reportDate) ? reportDate : date;
        const resOverview = await apiFetch(
            `api/teacher/get_attendance_overview.php?club_id=${CLUB_ID}&start_date=1900-01-01&end_date=${encodeURIComponent(evaluationEndDate)}`
        );
        if (!resOverview.success) {
            throw new Error(resOverview.message || 'ไม่สามารถคำนวณผลผ่าน/ไม่ผ่านได้');
        }

        if (Number.isFinite(Number(resMembers.version))) {
            memberListVersion = Number(resMembers.version);
        }

        currentStudents = students;
        updateSeatCounters(currentStudents.length);
        const overviewStudents = Array.isArray(resOverview.students) ? resOverview.students : [];
        const presentDaysMap = new Map(
            overviewStudents.map((student) => [String(student.student_id || ''), toNumber(student.present_days)])
        );

        let passCount = 0;
        let failCount = 0;
        students.forEach((student) => {
            const sid = String(student.student_id || '');
            const presentDays = presentDaysMap.get(sid) || 0;
            if (presentDays >= PASS_MIN_PRESENT_COUNT) passCount += 1;
            else failCount += 1;
        });
        const totalCount = students.length;
        const passRate = totalCount > 0 ? ((passCount / totalCount) * 100).toFixed(2) : '0.00';
        const thaiDate = reportDate ? new Date(`${reportDate}T00:00:00`).toLocaleDateString('th-TH') : '-';

        const advisorRaw = String(cfg.clubTeacherNames || TEACHER_NAME || '').trim();
        const advisorNames = advisorRaw
            ? advisorRaw.split(/[|,]/).map((x) => x.trim()).filter(Boolean)
            : [];
        const advisorNamesHtml = advisorNames.length > 0
            ? advisorNames.map((name) => esc(name)).join('<br>')
            : '-';

        const mergedNotes = String(report.notes || '').trim() || '-';
        const limitedNotes = mergedNotes.length > 1200 ? `${mergedNotes.slice(0, 1200)}...` : mergedNotes;
        const notesHtml = esc(limitedNotes).replace(/\n/g, '<br>');

        const reportImg1 = resolveImagePath(String(report.image1_path || ''));
        const reportImg2 = resolveImagePath(String(report.image2_path || ''));
        const img1Src = reportImg1;
        const img2Src = reportImg2;

        const schoolLine = esc(SCHOOL_NAME || '-');
        const termLine = esc(TERM_LABEL || '-');
        const headerClubTitle = esc(CLUB_NAME || '-');
        const passFailLine = `ผ่าน ${passCount} คน | ไม่ผ่าน ${failCount} คน | อัตราผ่าน ${passRate}%`;

        const html = `
            <div id="report-print" style="width:794px;height:1123px;box-sizing:border-box;background:#efefef;padding:22px;font-family:'Sarabun',sans-serif;position:absolute;top:-9999px;left:-9999px;color:#000;overflow:hidden;">
                <div style="height:100%;background:#efefef;display:flex;flex-direction:column;">
                    <div style="text-align:center;line-height:1.45;margin-bottom:12px;">
                        <div style="font-size:34px;font-weight:800;">กิจกรรมชุมนุม ${headerClubTitle}</div>
                        <div style="font-size:24px;font-weight:700;margin-top:6px;">${schoolLine}</div>
                        <div style="font-size:22px;font-weight:700;margin-top:5px;">${termLine}</div>
                        <div style="font-size:22px;font-weight:700;margin-top:5px;">จำนวนนักเรียน ${totalCount} คน</div>
                        <div style="font-size:18px;font-weight:700;margin-top:6px;">${esc(passFailLine)}</div>
                        <div style="font-size:16px;font-weight:600;margin-top:5px;line-height:1.35;">ครูที่ปรึกษา:<br>${advisorNamesHtml}</div>
                        <div style="font-size:15px;font-weight:500;margin-top:5px;">วันที่รายงาน: ${esc(thaiDate)}</div>
                    </div>

                    <div style="margin-top:4px;margin-bottom:8px;padding:10px 12px;border:1px solid #111;background:#fff;font-size:14px;line-height:1.45;max-height:88px;overflow:hidden;">
                        ${notesHtml}
                    </div>

                    <div style="display:flex;flex-direction:column;gap:12px;flex:1;min-height:0;">
                        <div style="flex:1;min-height:0;background:#fff;border:1px solid #111;padding:8px;display:flex;align-items:center;justify-content:center;">
                            <img src="${esc(img1Src || NO_IMAGE_SRC)}" style="max-width:100%;max-height:100%;width:auto;height:auto;object-fit:contain;" onerror="this.onerror=null;this.src='${NO_IMAGE_SRC}'">
                        </div>
                        <div style="flex:1;min-height:0;background:#fff;border:1px solid #111;padding:8px;display:flex;align-items:center;justify-content:center;">
                            <img src="${esc(img2Src || NO_IMAGE_SRC)}" style="max-width:100%;max-height:100%;width:auto;height:auto;object-fit:contain;" onerror="this.onerror=null;this.src='${NO_IMAGE_SRC}'">
                        </div>
                    </div>
                </div>
            </div>
        `;

        document.body.insertAdjacentHTML('beforeend', html);
        if (!window.html2canvas) {
            await new Promise((resolve) => {
                const script = document.createElement('script');
                script.src = 'https://html2canvas.hertzen.com/dist/html2canvas.min.js';
                script.onload = resolve;
                document.head.appendChild(script);
            });
        }

        const element = document.getElementById('report-print');
        const canvas = await html2canvas(element, { useCORS: true, scale: 2, backgroundColor: '#f8fafc' });
        const imgData = canvas.toDataURL('image/jpeg', 0.95);
        const pdf = new jsPDF('p', 'mm', 'a4');
        const pageWidth = pdf.internal.pageSize.getWidth();
        const pageHeight = pdf.internal.pageSize.getHeight();
        pdf.addImage(imgData, 'JPEG', 0, 0, pageWidth, pageHeight);
        pdf.save(`club_report_${CLUB_ID}_${reportDate || date}.pdf`);

        Swal.close();
        showToast('success', 'ส่งออก PDF เรียบร้อย');
    } catch (e) {
        Swal.fire('Error', `สร้าง PDF ไม่สำเร็จ: ${e.message}`, 'error');
    } finally {
        document.getElementById('report-print')?.remove();
        setButtonLoading('report-export-btn', false);
    }
};

async function initDashboard() {
    await loadCsrfToken();
    bindReportDropzones();
    refreshReportFileNames();
    initSidebarCollapseState();
    window.addEventListener('resize', () => {
        if (window.innerWidth < 1024) {
            document.body.classList.remove('sidebar-collapsed');
        } else {
            initSidebarCollapseState();
        }
    }, { passive: true });

    if (CLUB_ID <= 0) {
        await loadClubSetupContext();
        startSetupRealtimeSync();
        document.addEventListener('visibilitychange', () => {
            if (!document.hidden) {
                enqueueSetupRealtimeRefresh();
            }
        });
        return;
    }

    const today = getTodayLocalDate();
    setDashboardDate(today);
    setOverviewDefaultsByDate(today);
    updateDateLabels();

    const dateInput = document.getElementById('activity-date');
    if (dateInput) {
        dateInput.addEventListener('change', async () => {
            setDashboardDate(dateInput.value || '');
            setOverviewDefaultsByDate(selectedDate());
            updateDateLabels();
            if (currentView !== 'members') {
                await loadTeacherAttendanceViews(currentView);
            }
        });
    }

    bindMemberAddDropdownOutsideClose();
    renderMemberAddSelectedList();

    const addStudentSearchInput = document.getElementById('teacher-add-student-search');
    if (addStudentSearchInput) {
        addStudentSearchInput.addEventListener('keydown', async (event) => {
            if (event.key !== 'Enter') return;
            event.preventDefault();

            const firstOption = document.querySelector('#teacher-add-student-results button[data-student-id]');
            if (firstOption) {
                const sid = String(firstOption.getAttribute('data-student-id') || '').trim();
                if (sid) {
                    window.selectStudentToAdd(sid);
                    return;
                }
            }

            await window.addSelectedStudentsToClub();
        });
    }

    const advisorSearchInput = document.getElementById('advisor-search');
    if (advisorSearchInput) {
        advisorSearchInput.addEventListener('keydown', (event) => {
            if (event.key !== 'Enter') return;
            event.preventDefault();

            const firstOption = document.querySelector('#advisor-results button');
            if (firstOption) firstOption.click();
        });
    }

    const overviewStartInput = document.getElementById('overview-start-date');
    const overviewEndInput = document.getElementById('overview-end-date');
    if (overviewStartInput) {
        overviewStartInput.addEventListener('change', async () => {
            if (currentView === 'overview') await loadAttendanceOverview();
        });
    }
    if (overviewEndInput) {
        overviewEndInput.addEventListener('change', async () => {
            if (currentView === 'overview') await loadAttendanceOverview();
        });
    }

    document.addEventListener('visibilitychange', () => {
        if (document.hidden) {
            stopMembersRealtimePolling();
            return;
        }
        if (currentView === 'members') {
            enqueueMembersRealtimeRefresh();
        } else {
            enqueueTeacherViewRealtimeRefresh();
        }
        startMembersRealtimePolling();
    });

    await showTeacherView('attendance');
}

initDashboard();


