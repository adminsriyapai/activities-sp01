'use strict';

(function () {
    const cfg = window.TEACHER_OVERVIEW_PAGE || {};
    const CLUB_ID = Number(cfg.clubId || 0);
    const STUDENT_COLSPAN = 7;
    const DAILY_COLSPAN = 2;

    const METRIC_META = {
        present: {
            label: 'มา',
            className: 'present',
            iconPath: 'M5 13l4 4L19 7',
        },
        leave: {
            label: 'ลา',
            className: 'leave',
            iconPath: 'M12 8v4l2.5 2.5M21 12a9 9 0 11-18 0 9 9 0 0118 0z',
        },
        absent: {
            label: 'ขาด',
            className: 'absent',
            iconPath: 'M6 18L18 6M6 6l12 12',
        },
        total: {
            label: 'รวม',
            className: 'total',
            iconPath: 'M4 6h16M4 12h16M4 18h16',
        },
        rate: {
            label: 'มาเรียน%',
            className: 'rate',
            iconPath: 'M7 17L17 7M8 7h.01M16 17h.01',
        },
    };

    const esc = (value) => {
        const div = document.createElement('div');
        div.textContent = value == null ? '' : String(value);
        return div.innerHTML;
    };

    const toNumber = (value) => {
        const n = Number(value);
        return Number.isFinite(n) ? n : 0;
    };

    const formatPercent = (value) => `${toNumber(value).toFixed(2)}%`;

    const setStat = (id, value) => {
        const el = document.getElementById(id);
        if (el) el.textContent = String(value);
    };

    const setErrorRow = (message) => {
        const tbody = document.getElementById('overview-all-tbody');
        const dailyBody = document.getElementById('overview-daily-body');
        if (tbody) {
            tbody.innerHTML = `<tr data-mobile-message="1"><td colspan="${STUDENT_COLSPAN}" class="px-4 py-6 text-center text-red-600">${esc(message)}</td></tr>`;
        }
        if (dailyBody) {
            dailyBody.innerHTML = `<tr data-mobile-message="1"><td colspan="${DAILY_COLSPAN}" class="px-4 py-6 text-center text-red-600">${esc(message)}</td></tr>`;
        }
    };

    const getAvatarInitial = (fullName, fallbackStudentId = '') => {
        const compactName = String(fullName || '').replace(/\s+/g, '').trim();
        if (compactName) return compactName.charAt(0).toUpperCase();
        const sid = String(fallbackStudentId || '').trim();
        if (sid) return sid.charAt(0).toUpperCase();
        return '?';
    };

    const normalizeText = (value) => {
        const text = String(value == null ? '' : value).trim();
        return text || '-';
    };

    const buildClassroomLabel = (level, room) => {
        const lvl = normalizeText(level);
        const rm = normalizeText(room);
        if (lvl === '-' && rm === '-') return '-';
        if (lvl === '-') return rm;
        if (rm === '-') return lvl;
        return `${lvl}/${rm}`;
    };

    const buildStudentMeta = ({ number, level, room, studentId }) => {
        const parts = [];
        if (number !== '-') parts.push(`เลขที่ ${number}`);

        const classroom = buildClassroomLabel(level, room);
        if (classroom !== '-') parts.push(classroom);

        if (studentId !== '-') parts.push(`เลขประจำตัว ${studentId}`);
        return parts.join(' • ') || '-';
    };

    const renderMetricChip = (type, value) => {
        const meta = METRIC_META[type] || METRIC_META.total;
        const safeValue = type === 'rate' ? formatPercent(value) : String(toNumber(value));

        return `
            <span class="overview-all-metric-chip overview-all-metric-chip--${meta.className}">
                <span class="overview-all-metric-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="${meta.iconPath}"></path>
                    </svg>
                </span>
                <span class="overview-all-metric-label">${meta.label}</span>
                <span class="overview-all-metric-value">${esc(safeValue)}</span>
            </span>
        `;
    };

    const normalizeRange = () => {
        const startEl = document.getElementById('overview-start-date');
        const endEl = document.getElementById('overview-end-date');
        if (!startEl || !endEl) return null;

        const endValue = String(endEl.value || '').trim();
        const startValue = String(startEl.value || '').trim();

        if (!startValue || !endValue) return null;
        if (startValue > endValue) {
            startEl.value = endValue;
            return { startDate: endValue, endDate: endValue };
        }
        return { startDate: startValue, endDate: endValue };
    };

    const renderStudentRows = (students) => {
        const tbody = document.getElementById('overview-all-tbody');
        if (!tbody) return;

        if (!Array.isArray(students) || students.length === 0) {
            tbody.innerHTML = `<tr data-mobile-message="1"><td colspan="${STUDENT_COLSPAN}" class="px-4 py-6 text-center text-gray-500">ไม่พบข้อมูลภาพรวมในช่วงวันที่ที่เลือก</td></tr>`;
            return;
        }

        tbody.innerHTML = students.map((s) => {
            const totalDays = toNumber(s.total_days);
            const rowClass = totalDays > 0 ? 'hover:bg-gray-50' : 'bg-gray-50/70';
            const name = normalizeText(`${s.prefix || ''}${s.name || ''}`);
            const level = normalizeText(s.level);
            const room = normalizeText(s.room);
            const studentId = normalizeText(s.student_id);
            const number = normalizeText(s.number);
            const metaLine = buildStudentMeta({ number, level, room, studentId });
            const avatar = getAvatarInitial(name, studentId);

            return `
                <tr class="${rowClass} overview-all-student-row" data-mobile-order="${esc(number)}">
                    <td class="px-3 py-2 text-center text-gray-500">${esc(number)}</td>
                    <td class="px-3 py-2">
                        <div class="overview-all-student-cell">
                            <span class="overview-all-avatar">${esc(avatar)}</span>
                            <span class="overview-all-student-text">
                                <span class="overview-all-student-name">${esc(name)}</span>
                                <span class="overview-all-student-meta">${esc(metaLine)}</span>
                            </span>
                        </div>
                    </td>
                    <td class="px-3 py-2 text-center">${renderMetricChip('present', s.present_days)}</td>
                    <td class="px-3 py-2 text-center">${renderMetricChip('leave', s.leave_days)}</td>
                    <td class="px-3 py-2 text-center">${renderMetricChip('absent', s.absent_days)}</td>
                    <td class="px-3 py-2 text-center">${renderMetricChip('total', s.total_days)}</td>
                    <td class="px-3 py-2 text-center">${renderMetricChip('rate', s.present_rate)}</td>
                </tr>
            `;
        }).join('');
    };

    const renderDailyRows = (dailyRows) => {
        const tbody = document.getElementById('overview-daily-body');
        if (!tbody) return;

        if (!Array.isArray(dailyRows) || dailyRows.length === 0) {
            tbody.innerHTML = `<tr data-mobile-message="1"><td colspan="${DAILY_COLSPAN}" class="px-4 py-6 text-center text-gray-500">ไม่พบข้อมูลรายวันในช่วงวันที่ที่เลือก</td></tr>`;
            return;
        }

        tbody.innerHTML = dailyRows.map((row) => `
            <tr class="hover:bg-gray-50">
                <td class="px-3 py-2 text-gray-700">${esc(new Date(`${row.date}T00:00:00`).toLocaleDateString('th-TH'))}</td>
                <td class="px-3 py-2 text-center text-xs font-semibold text-gray-700">
                    <span class="text-green-700">${toNumber(row.present_count)}</span> /
                    <span class="text-yellow-700">${toNumber(row.leave_count)}</span> /
                    <span class="text-red-700">${toNumber(row.absent_count)}</span>
                </td>
            </tr>
        `).join('');
    };

    const refreshResponsiveCards = () => {
        if (window.ResponsiveTableCards && typeof window.ResponsiveTableCards.refresh === 'function') {
            window.ResponsiveTableCards.refresh();
        }
    };

    const loadOverview = async () => {
        const range = normalizeRange();
        if (!range) {
            setErrorRow('กรุณาเลือกช่วงวันที่ให้ครบถ้วน');
            return;
        }
        if (CLUB_ID <= 0) {
            setErrorRow('ไม่พบรหัสชุมนุมของครูผู้ใช้งาน');
            return;
        }

        const tbody = document.getElementById('overview-all-tbody');
        const dailyBody = document.getElementById('overview-daily-body');
        if (tbody) tbody.innerHTML = `<tr data-mobile-message="1"><td colspan="${STUDENT_COLSPAN}" class="px-4 py-6 text-center text-gray-500">กำลังโหลดข้อมูล...</td></tr>`;
        if (dailyBody) dailyBody.innerHTML = `<tr data-mobile-message="1"><td colspan="${DAILY_COLSPAN}" class="px-4 py-6 text-center text-gray-500">กำลังโหลดข้อมูล...</td></tr>`;

        const url = `api/teacher/get_attendance_overview.php?club_id=${CLUB_ID}&start_date=${encodeURIComponent(range.startDate)}&end_date=${encodeURIComponent(range.endDate)}&_=${Date.now()}`;

        try {
            const res = await fetch(url, {
                method: 'GET',
                headers: { 'Accept': 'application/json' },
                credentials: 'same-origin',
                cache: 'no-store',
            });
            const text = await res.text();
            const data = JSON.parse(text);

            if (!res.ok || !data || data.success !== true) {
                const message = (data && data.message) ? String(data.message) : `โหลดข้อมูลไม่สำเร็จ (${res.status})`;
                setErrorRow(message);
                return;
            }

            const overall = data.overall || {};
            setStat('full-ov-total-records', toNumber(overall.total_records));
            setStat('full-ov-present', toNumber(overall.present));
            setStat('full-ov-leave', toNumber(overall.leave));
            setStat('full-ov-absent', toNumber(overall.absent));
            setStat('full-ov-present-rate', formatPercent(overall.present_rate));

            renderStudentRows(Array.isArray(data.students) ? data.students : []);
            renderDailyRows(Array.isArray(data.daily) ? data.daily : []);
            refreshResponsiveCards();
        } catch (error) {
            console.error('loadOverview failed:', error);
            setErrorRow('เกิดข้อผิดพลาดในการโหลดข้อมูลจากเซิร์ฟเวอร์');
        }
    };

    const init = () => {
        const loadBtn = document.getElementById('overview-load-btn');
        const startEl = document.getElementById('overview-start-date');
        const endEl = document.getElementById('overview-end-date');

        if (loadBtn) loadBtn.addEventListener('click', loadOverview);
        if (startEl) startEl.addEventListener('change', loadOverview);
        if (endEl) endEl.addEventListener('change', loadOverview);

        loadOverview();
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init, { once: true });
    } else {
        init();
    }
})();
